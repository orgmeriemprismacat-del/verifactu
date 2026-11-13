<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only proof that one AEAT terminal rejection is KNOWN, not uncertain.
 *
 * The fiscal record remains REJECTED, its queue row remains DEAD_LETTER,
 * and the incident remains managed independently by the SIF intranet.
 * This proof is used by queue discovery, claim and preflight, never to resend.
 */
final class AeatDefinitiveRejectionContinuationProof
{
    public function assertContinuable(\PDO $db, array $queue): void
    {
        $id = filter_var($queue['ID'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        $uuid = $queue['UUID_FACTURA'] ?? null;
        if ($id === false || !is_int($id)
            || !is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1
            || ($queue['STATUS'] ?? null) !== 'DEAD_LETTER'
            || $queue['LOCKED_AT'] !== null
            || $queue['CLAIM_TOKEN'] !== null
        ) {
            throw SifException::conflict('AEAT rejection is not an immutable terminal queue item');
        }

        $payload = $this->object($queue['PAYLOAD_JSON'] ?? null);
        $order = $payload['fiscal_order'] ?? null;
        if ((!is_string($order) && !is_int($order))
            || preg_match('/^[1-9][0-9]*$/D', (string) $order) !== 1
            || ($payload['uuid_factura'] ?? null) !== $uuid
            || !is_array($payload['aeat'] ?? null)
        ) {
            throw SifException::conflict('AEAT rejected queue has no frozen fiscal identity');
        }

        $stmt = $db->prepare('SELECT * FROM factura_registres
            WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ? LIMIT 2');
        $stmt->execute([$uuid, $order]);
        $records = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($records) !== 1 || ($records[0]['ESTAT_AEAT'] ?? null) !== 'REJECTED') {
            throw SifException::conflict('AEAT rejected queue has no unique rejected record');
        }

        // Reuse the UC031 canonical terminal verifier. It cross-checks the
        // immutable payload and fiscal hash, exact attempt-to-record tuple,
        // latest attempt, HTTP 200, anchored request/response hashes, remote
        // line result and environment. Optional cancellation support is only
        // used for a rejected cancellation, not for subsanation generation.
        $proof = (new FiscalSubsanationAeatState())->terminalProof(
            $db, $records[0], $queue, false, true
        );
        if (($proof['status'] ?? null) !== 'REJECTED'
            || ($proof['queue_status'] ?? null) !== 'DEAD_LETTER'
            || ($proof['duplicate'] ?? null) !== false
            || (string) ($proof['queue_id'] ?? '') !== (string) $id
            || ($proof['environment'] ?? null) !== $this->expectedEnvironment()
        ) {
            throw SifException::conflict('AEAT rejection is not a proven definitive result');
        }

        // An earlier UNCERTAIN/STARTED (or an older terminal response) may
        // mean a different remote state was already received. Only preceding
        // attempts explicitly certified FAILED/not-sent can coexist with a
        // definitive latest rejection. Never auto-continue ambiguous history.
        $earlier = $db->prepare("SELECT ID FROM aeat_submission_attempt
            WHERE FISCAL_QUEUE_ID = ? AND UUID_ATTEMPT <> ?
              AND (STATUS IS NULL OR STATUS <> 'FAILED') LIMIT 1");
        $earlier->execute([$id, $proof['attempt_uuid']]);
        if ($earlier->fetchColumn() !== false) {
            throw SifException::conflict('AEAT earlier delivery history is not conclusively not-sent');
        }

        // A definitive AEAT rejection must contain an actionable remote error.
        // Cross-check all independent DB projections without exposing the
        // error text, which may include a student's NIF and legal name.
        $response = $this->object($records[0]['AEAT_RESPONSE_JSON'] ?? null);
        $code = $response['error_code'] ?? null;
        if (!is_string($code) || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $code) !== 1
            || ($response['estado_registro'] ?? null) !== 'Incorrecto'
            || ($response['duplicate'] ?? null) !== false
            || !is_string($queue['AEAT_ERROR_CODE'] ?? null)
            || !hash_equals($code, $queue['AEAT_ERROR_CODE'])
        ) {
            throw SifException::conflict('AEAT definitive rejection error projections do not match');
        }
        $attempt = $db->prepare('SELECT ERROR_CODE FROM aeat_submission_attempt
            WHERE UUID_ATTEMPT = ? AND FISCAL_QUEUE_ID = ? LIMIT 2');
        $attempt->execute([$proof['attempt_uuid'], $id]);
        $errors = $attempt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($errors) !== 1
            || !is_string($errors[0]['ERROR_CODE'] ?? null)
            || !hash_equals($code, $errors[0]['ERROR_CODE'])) {
            throw SifException::conflict('AEAT definitive rejection attempt error is inconsistent');
        }

        // No continuation without the fiscal incident and its durable
        // opening journal. The rejection remains visible and actionable.
        $incident = $db->prepare("SELECT ID FROM errors_verifactu
            WHERE RESOURCE_TYPE = 'FISCAL_QUEUE' AND RESOURCE_ID = ?
              AND UUID_FACTURA = ? AND TIPUS_INCIDENCIA = 'AEAT_REJECTED'
              AND IDEMPOTENCY_KEY = ? LIMIT 2");
        $incident->execute([(string) $id, $uuid, 'AEAT_REJECTED|QUEUE:' . $id]);
        $incidents = $incident->fetchAll(\PDO::FETCH_ASSOC);
        if (count($incidents) !== 1
            || filter_var($incidents[0]['ID'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]) === false) {
            throw SifException::conflict('AEAT rejection has no unique fiscal incident');
        }
        $incidentId = (int) $incidents[0]['ID'];
        $journal = $db->prepare("SELECT ID FROM sif_incident_action
            WHERE INCIDENT_ID = ? AND ACTION_TYPE = 'OPEN' LIMIT 2");
        $journal->execute([$incidentId]);
        if (count($journal->fetchAll(\PDO::FETCH_ASSOC)) !== 1) {
            throw SifException::conflict('AEAT rejection incident has no opening journal');
        }

        // The operational alert is created atomically with the terminal queue
        // and incident. If absent or duplicated, do not silently skip the head.
        $alert = $db->prepare("SELECT AFTER_SNAPSHOT_JSON FROM operational_event
            WHERE OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT'
              AND SOURCE_TYPE = 'FISCAL_QUEUE' AND SOURCE_ID = ?
              AND REASON_CODE = 'AEAT_REJECTED' LIMIT 2");
        $alert->execute([(string) $id]);
        $alerts = $alert->fetchAll(\PDO::FETCH_ASSOC);
        if (count($alerts) !== 1) {
            throw SifException::conflict('AEAT rejection has no unique operational alert');
        }
        $link = $this->object($alerts[0]['AFTER_SNAPSHOT_JSON'] ?? null);
        if ((string) ($link['incident_id'] ?? '') !== (string) $incidentId
            || ($link['type'] ?? null) !== 'AEAT_REJECTED') {
            throw SifException::conflict('AEAT rejection alert does not identify its incident');
        }
    }

    private function object(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            throw SifException::conflict('AEAT rejected evidence JSON is unavailable');
        }
        try {
            $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('AEAT rejected evidence JSON is invalid');
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw SifException::conflict('AEAT rejected evidence object is invalid');
        }
        return $decoded;
    }

    private function expectedEnvironment(): string
    {
        $mode = getenv('SIF_AEAT_MODE') ?: getenv('SIF_AEAT_TRANSPORT_MODE');
        return match ($mode) {
            'test' => 'preproduction',
            'production' => 'production',
            default => throw SifException::unavailable(
                'AEAT transport environment is not configured for terminal proof'
            ),
        };
    }
}
