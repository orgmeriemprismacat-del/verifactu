<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only fiscal gate for the sole AEAT warning code 2004.
 *
 * AEAT validation document v1.2.2 section 4.3.1 exempts the
 * FechaHoraHusoGenRegistro warning from mandatory subsanation.
 * The register remains ACCEPTED_WITH_ERRORS, with its incident OPEN.
 *
 * This is NOT a generic ACK for any other warning. Requires the exact
 * immutable, AEAT-confirmed ALTA, anchored HTTP 200 response, no duplicate,
 * invoice/queue/attempt consistency and preserved private fiscal PDF (the
 * separate CoursePaymentFiscalMailAttachment guard checks PDF/recipient).
 */
final class AeatTimeWarningMailEligibility
{
    public const WARNING_CODE = '2004';

    public function allows(\PDO $db, string $invoiceUuid): bool
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('AEAT 2004 mail eligibility requires committed fiscal reads');
        }
        $uuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Invalid 2004 mail invoice identity');
        }
        $query = $db->prepare(
            'SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ? ORDER BY ID DESC LIMIT 2'
        );
        if (!$query instanceof \PDOStatement || !$query->execute([$uuid])) {
            throw SifException::unavailable('AEAT 2004 mail queue unavailable');
        }
        $queues = $query->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($queues) || $queues === []) {
            return false;
        }
        $queue = $queues[0];
        if (!is_array($queue)
            || ($queue['STATUS'] ?? null) !== 'SENT'
            || (string) ($queue['AEAT_ERROR_CODE'] ?? '') !== self::WARNING_CODE
            || ($queue['UUID_FACTURA'] ?? null) !== $uuid
            || ($queue['LOCKED_AT'] ?? null) !== null
            || ($queue['CLAIM_TOKEN'] ?? null) !== null) {
            return false;
        }

        $payload = $this->json($queue['PAYLOAD_JSON'] ?? null);
        $order = $payload['fiscal_order'] ?? null;
        if (!is_array($payload)
            || !is_int($order) && !is_string($order)
            || preg_match('/^[1-9][0-9]*$/D', (string) $order) !== 1
            || ($payload['uuid_factura'] ?? null) !== $uuid
            || ($payload['record_type'] ?? null) !== 'ALTA'
            || ($payload['aeat']['type'] ?? null) !== 'RegistroAlta') {
            return false;
        }

        $stmt = $db->prepare(
            'SELECT * FROM factura_registres WHERE UUID_FACTURA = ?
             AND FISCAL_ORDER = ? LIMIT 2'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid, $order])) {
            throw SifException::unavailable('AEAT 2004 immutable record unavailable');
        }
        $records = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($records) || count($records) !== 1) {
            return false;
        }
        $record = $records[0];
        if (($record['TIPUS_REGISTRE'] ?? null) !== 'ALTA'
            || ($record['ESTAT_AEAT'] ?? null) !== 'ACCEPTED_WITH_ERRORS') {
            return false;
        }

        // The canonical terminal verifier checks the frozen hash chain, XML,
        // attempt record tuple, request hash, HTTP 200 and persisted evidence.
        // A forged queue status/error code cannot authorize an email.
        try {
            $proof = (new FiscalSubsanationAeatState())->terminalProof(
                $db, $record, $queue, false
            );
        } catch (SifException $exception) {
            if (in_array($exception->getCode(), [409, 422], true)) return false;
            throw $exception;
        } catch (\JsonException | \InvalidArgumentException $exception) {
            return false;
        }
        if (($proof['record_type'] ?? null) !== 'ALTA'
            || ($proof['status'] ?? null) !== 'ACCEPTED_WITH_ERRORS'
            || ($proof['queue_status'] ?? null) !== 'SENT'
            || ($proof['duplicate'] ?? null) !== false
            || (string) ($proof['queue_id'] ?? '') !== (string) ($queue['ID'] ?? '')) {
            return false;
        }

        $stmt = $db->prepare(
            'SELECT STATUS, ERROR_CODE, RESPONSE_CODE, RESPONSE_CSV, RESPONSE_JSON
             FROM aeat_submission_attempt
             WHERE UUID_ATTEMPT = ? AND FISCAL_QUEUE_ID = ? LIMIT 2'
        );
        if (!$stmt instanceof \PDOStatement
            || !$stmt->execute([$proof['attempt_uuid'], $queue['ID']])) {
            throw SifException::unavailable('AEAT 2004 last attempt unavailable');
        }
        $attempts = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($attempts) || count($attempts) !== 1) {
            return false;
        }
        $attempt = $attempts[0];
        $response = $this->json($attempt['RESPONSE_JSON'] ?? null);
        if (!is_array($response)
            || ($attempt['STATUS'] ?? null) !== 'ACCEPTED_WITH_ERRORS'
            || ($attempt['ERROR_CODE'] ?? null) !== self::WARNING_CODE
            || ($attempt['RESPONSE_CODE'] ?? null) !== 'AceptadoConErrores'
            || !is_string($attempt['RESPONSE_CSV'] ?? null)
            || trim($attempt['RESPONSE_CSV']) === ''
            || ($response['error_code'] ?? null) !== self::WARNING_CODE
            || ($response['estado_registro'] ?? null) !== 'AceptadoConErrores'
            || ($response['duplicate'] ?? null) !== false
            || !is_string($response['csv'] ?? null)
            || !hash_equals($attempt['RESPONSE_CSV'], $response['csv'])) {
            return false;
        }

        // No earlier UNCERTAIN/STARTED/other terminal attempt may be silently
        // eclipsed by a later 2004 response.
        $earlier = $db->prepare(
            "SELECT ID FROM aeat_submission_attempt
             WHERE FISCAL_QUEUE_ID = ? AND UUID_ATTEMPT <> ?
               AND (STATUS IS NULL OR STATUS <> 'FAILED') LIMIT 1"
        );
        if (!$earlier instanceof \PDOStatement
            || !$earlier->execute([$queue['ID'], $proof['attempt_uuid']])) {
            throw SifException::unavailable('AEAT 2004 attempt history unavailable');
        }
        return $earlier->fetchColumn() === false;
    }

    private function json(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') return null;
        try {
            $result = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            return null;
        }
        return is_array($result) && !array_is_list($result) ? $result : null;
    }
}
