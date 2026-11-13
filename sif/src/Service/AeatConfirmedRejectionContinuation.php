<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Scheduling-only exception for a proved, line-specific AEAT rejection.
 *
 * The original REJECTED/DEAD_LETTER and its OPEN incident remain untouched.
 * This does not repair an invoice, authorize a retry or certify AEAT acceptance.
 * An unknown result, duplicate, technical failure or missing evidence blocks.
 *
 * Deliberately DEV/AEAT TEST only until the real protocol sequence is verified.
 */
final class AeatConfirmedRejectionContinuation
{
    /** First reviewed individual-validation case. Expand only by decision + AEAT test. */
    private const ELIGIBLE_ERROR_CODES = ['1239'];

    public function enabled(): bool
    {
        return getenv('SIF_AEAT_REJECTED_CONTINUE_ENABLED') === '1'
            && getenv('SIF_ENV') === 'development'
            && getenv('SIF_AEAT_MODE') === 'test'
            && getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') === '1';
    }

    public function allows(\PDO $db, array $queue): bool
    {
        if (!$this->enabled() || ($queue['STATUS'] ?? null) !== 'DEAD_LETTER'
            || ($queue['AEAT_ERROR_CODE'] ?? null) !== '1239'
            || !is_string($queue['SENT_AT'] ?? null) || trim($queue['SENT_AT']) === ''
            || ($queue['LOCKED_AT'] ?? null) !== null || ($queue['CLAIM_TOKEN'] ?? null) !== null
            || ($queue['NEXT_RETRY_AT'] ?? null) !== null) {
            return false;
        }

        $queueId = $this->positive($queue['ID'] ?? null);
        $attempts = $this->positive($queue['ATTEMPTS'] ?? null);
        if ($queueId === null || $attempts === null) return false;

        try {
            $payload = json_decode((string) ($queue['PAYLOAD_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        if (!is_array($payload) || array_is_list($payload)
            || !is_string($payload['uuid_factura'] ?? null)
            || $payload['uuid_factura'] !== ($queue['UUID_FACTURA'] ?? null)) {
            return false;
        }
        $order = $this->positive($payload['fiscal_order'] ?? null);
        if ($order === null) return false;

        // A terminal rejection is not just a DEAD_LETTER status. Reuse UC031's
        // anchored last-attempt, immutable-XML, response and hash-chain guards.
        $stmt = $db->prepare('SELECT * FROM factura_registres
            WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ? LIMIT 2');
        $stmt->execute([$queue['UUID_FACTURA'], $order]);
        $records = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($records) !== 1) return false;

        try {
            $proof = (new FiscalSubsanationAeatState())->terminalProof($db, $records[0], $queue);
        } catch (SifException $error) {
            // Invalid/missing fiscal evidence is a blocked head, NOT a
            // positive rejection proof. Never mask infrastructure failures.
            if (in_array($error->getCode(), [409, 422], true)) return false;
            throw $error;
        }

        if (($proof['status'] ?? null) !== 'REJECTED'
            || ($proof['queue_status'] ?? null) !== 'DEAD_LETTER'
            || ($proof['environment'] ?? null) !== 'preproduction'
            || ($proof['record_type'] ?? null) === 'ANULACIO'
            || ($proof['duplicate'] ?? null) !== false
            || ($proof['queue_attempts'] ?? null) !== $attempts) {
            return false;
        }

        $stmt = $db->prepare('SELECT ERROR_CODE, RESPONSE_JSON FROM aeat_submission_attempt
            WHERE UUID_ATTEMPT = ? AND FISCAL_QUEUE_ID = ? LIMIT 2');
        $stmt->execute([$proof['attempt_uuid'], $queueId]);
        $attemptRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($attemptRows) !== 1) return false;
        try {
            $response = json_decode((string) ($attemptRows[0]['RESPONSE_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        $code = $response['error_code'] ?? null;
        if (!is_string($code) || !in_array($code, self::ELIGIBLE_ERROR_CODES, true)
            || ($queue['AEAT_ERROR_CODE'] ?? null) !== $code
            || ($attemptRows[0]['ERROR_CODE'] ?? null) !== $code
            || ($response['estado_registro'] ?? null) !== 'Incorrecto'
            || ($response['duplicate'] ?? null) !== false
            || ($response['requires_review'] ?? null) !== true) {
            return false;
        }

        // The incident must be durable and still actionable. Never make a
        // rejected record disappear from operational follow-up by skipping it.
        $stmt = $db->prepare("SELECT ESTAT FROM errors_verifactu
            WHERE IDEMPOTENCY_KEY = ? AND RESOURCE_TYPE = 'FISCAL_QUEUE'
              AND RESOURCE_ID = ? AND TIPUS_INCIDENCIA = 'AEAT_REJECTED'
            LIMIT 2");
        $stmt->execute(['AEAT_REJECTED|QUEUE:' . $queueId, (string) $queueId]);
        $incidents = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return count($incidents) === 1
            && in_array($incidents[0]['ESTAT'] ?? null, ['OPEN', 'IN_PROGRESS'], true);
    }

    private function positive(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        $raw = (string) $value;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1) return null;
        $max = (string) PHP_INT_MAX;
        if (strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) return null;
        return (int) $raw;
    }
}
