<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\{RecordFactory, XmlCodec};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalQueueRepository;

/**
 * Server-owned AEAT facts for a NEW subsanation of an immutable invoice.
 * DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01; AEAT validations 1.2.2 §6.1.
 * No remote calls, repairs, queue transitions or inference from an unattempted job.
 */
final class FiscalSubsanationAeatState
{
    public const PROTOCOL_VERSION = 'UC031_AEAT_STATE_V2';

    public function resolve(\PDO $db, array $invoice, array $previous, bool $forUpdate = true): array
    {
        return $this->history($db, $invoice, $previous, $forUpdate, false);
    }

    /**
     * Revalidate the certified historical prefix after its correction exists.
     * This is not a producer entry: NEW commands still require the actual latest
     * invoice record through resolve(). Later queue entries cannot grant proof.
     */
    public function resolveTerminalPrefix(\PDO $db, array $invoice, array $previous): array
    {
        return $this->history($db, $invoice, $previous, false, true);
    }

    private function history(\PDO $db, array $invoice, array $previous, bool $forUpdate, bool $prefix): array
    {
        $this->transaction($db, $forUpdate);
        $uuid = $invoice['UUID_FACTURA'] ?? null;
        if (!is_string($uuid) || $uuid === '' || ($previous['UUID_FACTURA'] ?? null) !== $uuid) {
            throw SifException::conflict('Subsanation AEAT history has no matching invoice');
        }
        $endOrder = $prefix ? $this->positive($previous['FISCAL_ORDER'] ?? null) : null;
        $records = $db->prepare('SELECT * FROM factura_registres WHERE UUID_FACTURA = ?'
            . ($prefix ? ' AND FISCAL_ORDER <= ?' : '') . ' ORDER BY FISCAL_ORDER'
            . ($forUpdate ? ' FOR UPDATE' : ''));
        $records->execute($prefix ? [$uuid, $endOrder] : [$uuid]);
        $history = $records->fetchAll(\PDO::FETCH_ASSOC);
        $latest = $history === [] ? null : $history[count($history) - 1];
        if (!is_array($latest)
            || $this->positive($latest['ID'] ?? null) !== $this->positive($previous['ID'] ?? null)
            || $this->positive($latest['FISCAL_ORDER'] ?? null) !== $this->positive($previous['FISCAL_ORDER'] ?? null)
            || ($latest['HASH_FACT'] ?? null) !== ($previous['HASH_FACT'] ?? null)
            || ($latest['ESTAT_AEAT'] ?? null) !== ($previous['ESTAT_AEAT'] ?? null)) {
            throw SifException::conflict('Subsanation AEAT history changed before confirmation');
        }
        $queues = $db->prepare('SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ? ORDER BY ID'
            . ($forUpdate ? ' FOR UPDATE' : ''));
        $queues->execute([$uuid]);
        $byOrder = [];
        foreach ($queues->fetchAll(\PDO::FETCH_ASSOC) as $queue) {
            $payload = $this->json($queue['PAYLOAD_JSON'] ?? null, 'queue payload');
            $order = $this->positive($payload['fiscal_order'] ?? null);
            if ($prefix && $order > $endOrder) continue;
            if (($payload['uuid_factura'] ?? null) !== $uuid || isset($byOrder[$order])) {
                throw SifException::conflict('Subsanation queue history is ambiguous');
            }
            $byOrder[$order] = $queue;
        }
        if (count($byOrder) !== count($history)) {
            throw SifException::conflict('Subsanation queue history is incomplete');
        }

        $identity = null;
        $environment = null;
        $exists = false;
        $proofs = [];
        foreach ($history as $index => $record) {
            $type = $record['TIPUS_REGISTRE'] ?? null;
            if (($index === 0 && $type !== 'ALTA') || ($index > 0 && $type !== 'SUBSANACIO')) {
                throw SifException::conflict('Subsanation requires an unambiguous alta and correction history');
            }
            $order = $this->positive($record['FISCAL_ORDER'] ?? null);
            if (!isset($byOrder[$order])) {
                throw SifException::conflict('Subsanation record has no unique queue entry');
            }
            $proof = $this->terminalProof($db, $record, $byOrder[$order], $forUpdate);
            $payload = $this->json($record['PAYLOAD_JSON'] ?? null, 'record payload');
            try {
                $currentIdentity = (new RecordFactory())->identity($payload['aeat']);
            } catch (\InvalidArgumentException | \TypeError $error) {
                throw SifException::conflict('Subsanation history has an invalid invoice identity');
            }
            if (($identity !== null && $currentIdentity !== $identity)
                || ($environment !== null && $proof['environment'] !== $environment)) {
                throw SifException::conflict('Subsanation history crosses invoice identities or AEAT environments');
            }
            // A duplicate response does not expose the remote version/state in
            // the current parser. Neither absence nor a corrective S/S follows.
            if ($proof['duplicate']) {
                throw SifException::conflict('Duplicate AEAT outcome requires reconciliation before subsanation');
            }
            $identity = $currentIdentity;
            $environment = $proof['environment'];
            if (in_array($proof['status'], ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)) {
                $exists = true;
            }
            $proofs[] = $proof;
        }
        $terminal = $proofs[count($proofs) - 1];
        if (($previous['QUEUE_STATUS'] ?? null) !== $terminal['queue_status']
            || ($previous['QUEUE_ATTEMPTS'] ?? null) !== $terminal['queue_attempts']) {
            throw SifException::conflict('Subsanation delivery state changed before confirmation');
        }
        $presence = $exists ? 'EXISTS' : 'ABSENT';
        $kinds = self::allowedKinds($terminal['status'], $terminal['record_type'], $presence);
        return [
            'protocol_version' => self::PROTOCOL_VERSION,
            'remote_presence' => $presence,
            'recommended_kind' => $kinds[0],
            'allowed_kinds' => $kinds,
            'latest_terminal' => $terminal,
            'history_sha256' => (new PayloadIdempotencyValidator())->calculateHash($proofs),
        ];
    }

    /**
     * Read-only terminal certificate input. With forUpdate=false this method
     * never emits FOR UPDATE or acquires a claim/advisory lock (metrics use it).
     * Anchors are checked against the persisted ledger; external evidence files
     * are not read and a local successful check is not an AEAT environment test.
     */
    public function terminalProof(\PDO $db, array $record, array $queue, bool $forUpdate = false,
        bool $allowRejectedCancellation = false): array
    {
        $this->transaction($db, $forUpdate);
        $recordId = $this->positive($record['ID'] ?? null);
        $queueId = $this->positive($queue['ID'] ?? null);
        $suffix = $forUpdate ? ' FOR UPDATE' : '';
        $select = $db->prepare('SELECT * FROM factura_registres WHERE ID = ? LIMIT 1' . $suffix);
        $select->execute([$recordId]);
        $storedRecord = $select->fetch(\PDO::FETCH_ASSOC);
        $select = $db->prepare('SELECT * FROM fiscal_queue WHERE ID = ? LIMIT 1' . $suffix);
        $select->execute([$queueId]);
        $storedQueue = $select->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($storedRecord) || !is_array($storedQueue)) {
            throw SifException::conflict('Subsanation terminal references a missing record or queue');
        }
        foreach (['UUID_FACTURA', 'FISCAL_ORDER', 'HASH_FACT', 'ESTAT_AEAT', 'TIPUS_REGISTRE'] as $key) {
            if ((string) ($record[$key] ?? '') !== (string) ($storedRecord[$key] ?? '')) {
                throw SifException::conflict('Subsanation terminal record changed during verification');
            }
        }
        foreach (['UUID_FACTURA', 'STATUS', 'ATTEMPTS'] as $key) {
            if ((string) ($queue[$key] ?? '') !== (string) ($storedQueue[$key] ?? '')) {
                throw SifException::conflict('Subsanation terminal queue changed during verification');
            }
        }
        $record = $storedRecord;
        $queue = $storedQueue;
        $status = $record['ESTAT_AEAT'] ?? null;
        $queueStatus = $queue['STATUS'] ?? null;
        $rejectedCancellation = $allowRejectedCancellation
            && ($record['TIPUS_REGISTRE'] ?? null) === 'ANULACIO'
            && $status === 'REJECTED';
        if ((!in_array($record['TIPUS_REGISTRE'] ?? null, ['ALTA', 'SUBSANACIO'], true)
                && !$rejectedCancellation)
            || !in_array($status, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)
            || $queueStatus !== ($status === 'REJECTED' ? 'DEAD_LETTER' : 'SENT')) {
            throw SifException::conflict('Subsanation requires a known, reconciled terminal AEAT delivery');
        }
        $attempts = $this->positive($queue['ATTEMPTS'] ?? null);
        $payload = $this->json($queue['PAYLOAD_JSON'] ?? null, 'queue payload');
        $expectedType = $rejectedCancellation ? 'RegistroAnulacion' : 'RegistroAlta';
        if (!is_array($payload['aeat'] ?? null)
            || ($payload['aeat']['type'] ?? null) !== $expectedType
            || ($payload['uuid_factura'] ?? null) !== ($record['UUID_FACTURA'] ?? null)) {
            throw SifException::conflict('Subsanation terminal has no immutable alta payload');
        }
        $attemptQuery = $db->prepare('SELECT * FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = ?'
            . ' ORDER BY ATTEMPT_NO DESC, ID DESC LIMIT 2' . $suffix);
        $attemptQuery->execute([$queueId]);
        $attempt = $attemptQuery->fetch(\PDO::FETCH_ASSOC);
        $runnerUp = $attemptQuery->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($attempt)) {
            throw SifException::conflict('Subsanation terminal has no persisted submission attempt');
        }
        AeatLatestSubmissionAttemptGuard::assertUnambiguousMaximum($attempt, is_array($runnerUp) ? $runnerUp : null);
        $this->positive($attempt['ID'] ?? null);
        AeatReconciliationRecordGuard::assertTuple($queue, $attempt, $payload, $record);
        (new FiscalQueueRepository())->assertImmutablePayload($db, $queue, new PayloadIdempotencyValidator());
        if (($attempt['STATUS'] ?? null) !== $status
            || $this->positive($attempt['ATTEMPT_NO'] ?? null) !== $attempts
            || !is_string($attempt['FINISHED_AT'] ?? null) || trim($attempt['FINISHED_AT']) === ''
            || !is_string($attempt['UUID_ATTEMPT'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $attempt['UUID_ATTEMPT']) !== 1) {
            throw SifException::conflict('Subsanation latest attempt does not prove the recorded terminal state');
        }
        $response = $this->json($attempt['RESPONSE_JSON'] ?? null, 'attempt response');
        $recordResponse = $this->json($record['AEAT_RESPONSE_JSON'] ?? null, 'record response');
        $hashes = new PayloadIdempotencyValidator();
        if (!hash_equals($hashes->calculateHash($recordResponse), $hashes->calculateHash($response))
            || !is_string($response['estado_registro'] ?? null)
            || !is_bool($response['duplicate'] ?? null)) {
            throw SifException::conflict('Subsanation record and terminal response evidence do not match');
        }
        AeatTerminalResponseConsistency::assertConsistent($attempt, $response);
        $environment = $attempt['ENVIRONMENT'] ?? null;
        $releaseId = $attempt['RELEASE_ID'] ?? null;
        if (($attempt['ENDPOINT_CODE'] ?? null) !== 'AEAT_WORKER'
            || !in_array($environment, ['preproduction', 'production'], true)
            || ($environment === 'preproduction' && $releaseId !== null && $releaseId !== '')
            || ($environment === 'production' && (!is_string($releaseId)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D', $releaseId) !== 1))) {
            throw SifException::conflict('Subsanation terminal has inconsistent AEAT transport provenance');
        }
        $evidenceId = $attempt['EVIDENCE_ID'] ?? null;
        $responseHash = $attempt['EVIDENCE_RESPONSE_SHA256'] ?? null;
        if (!is_string($evidenceId) || preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{24}$/D', $evidenceId) !== 1
            || !is_string($responseHash) || preg_match('/^[a-f0-9]{64}$/D', $responseHash) !== 1
            || $this->positive($attempt['EVIDENCE_HTTP_STATUS'] ?? null) !== 200
            || ($response['evidence_id'] ?? null) !== $evidenceId
            || ($response['response_sha256'] ?? null) !== $responseHash
            || ($response['evidence_http_status'] ?? null) !== 200) {
            throw SifException::conflict('Subsanation terminal is missing anchored HTTP 200 response evidence');
        }
        try {
            $xml = (new XmlCodec())->request($payload['aeat']);
        } catch (\InvalidArgumentException | \RuntimeException $error) {
            throw SifException::conflict('Subsanation terminal has invalid immutable AEAT XML');
        }
        $requestHash = hash('sha256', $xml);
        if (!is_string($attempt['REQUEST_HASH'] ?? null)
            || !hash_equals($requestHash, $attempt['REQUEST_HASH'])
            || (($record['XML_PAYLOAD'] ?? null) !== null
                && (!is_string($record['XML_PAYLOAD'])
                    || !hash_equals($requestHash, hash('sha256', $record['XML_PAYLOAD']))))) {
            throw SifException::conflict('Subsanation terminal request differs from the immutable registration');
        }
        return [
            'record_id' => $recordId, 'queue_id' => $queueId,
            'fiscal_order' => $this->positive($record['FISCAL_ORDER'] ?? null),
            'record_hash' => $record['HASH_FACT'], 'record_type' => $record['TIPUS_REGISTRE'],
            'status' => $status, 'queue_status' => $queueStatus, 'queue_attempts' => $attempts,
            'attempt_uuid' => $attempt['UUID_ATTEMPT'], 'attempt_no' => $attempts,
            'request_hash' => $requestHash, 'response_sha256' => $responseHash,
            'evidence_id' => $evidenceId, 'environment' => $environment,
            'release_id' => $releaseId === '' ? null : $releaseId,
            'payload_sha256' => $hashes->calculateHash($payload),
            'response_json_sha256' => $hashes->calculateHash($response),
            'duplicate' => $response['duplicate'],
        ];
    }

    /** Recomputed by the transition guard; never trust a client-supplied allowlist. */
    public static function allowedKinds(string $status, string $recordType, string $presence): array
    {
        if ($presence === 'EXISTS' && in_array($status, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)
            && in_array($recordType, ['ALTA', 'SUBSANACIO'], true)) {
            return ['SUBSANACION'];
        }
        if ($status === 'REJECTED' && $presence === 'ABSENT'
            && in_array($recordType, ['ALTA', 'SUBSANACIO'], true)) {
            return ['SIN_REGISTRO_PREVIO'];
        }
        if ($status === 'REJECTED' && $presence === 'EXISTS' && $recordType === 'SUBSANACIO') {
            return ['SUBSANACION_RECHAZADA', 'RECHAZO_PREVIO'];
        }
        throw SifException::conflict('Subsanation mode requires proved remote registration or rejection');
    }

    private function transaction(\PDO $db, bool $forUpdate): void
    {
        if ($forUpdate && !$db->inTransaction()) {
            throw SifException::conflict('Subsanation AEAT proof requires the command transaction');
        }
    }

    private function json(mixed $value, string $label): array
    {
        try {
            $decoded = is_string($value) ? json_decode($value, true, 64, JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException) {
            throw SifException::conflict('Invalid subsanation ' . $label);
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw SifException::conflict('Missing subsanation ' . $label);
        }
        return $decoded;
    }

    private function positive(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) {
            throw SifException::conflict('Invalid subsanation evidence identifier or attempt count');
        }
        $digits = (string) $value;
        $max = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::conflict('Subsanation evidence identifier exceeds the supported integer range');
        }
        return (int) $digits;
    }
}
