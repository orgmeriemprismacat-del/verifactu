<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalQueueRepository;

/**
 * Keep either reconciliation path bound to the exact frozen fiscal register.
 *
 * An FK from aeat_submission_attempt to factura_registres is not sufficient:
 * it can still point to a *different*, otherwise valid registration record.
 * Run this guard inside the existing REVIEW transaction, before any mutation.
 */
final class AeatReconciliationRecordGuard
{
    public static function assertBound(
        \PDO $db,
        FiscalQueueRepository $queue,
        array $queueItem,
        array $attempt,
        array $payload
    ): void {
        $recordId = self::positiveInteger($attempt['FACTURA_REGISTRE_ID'] ?? null);
        if ($recordId === null) {
            throw SifException::conflict('AEAT attempt has no valid frozen fiscal record reference');
        }

        // The queue is locked by reviewForUpdate() already. Lock the exact
        // attempt-linked record as well, not an arbitrary UUID/order match.
        $stmt = $db->prepare(
            'SELECT ID, UUID_FACTURA, FISCAL_ORDER
             FROM factura_registres
             WHERE ID = ?
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$recordId]);
        $record = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            throw SifException::conflict('AEAT attempt references a missing fiscal registration');
        }
        self::assertTuple($queueItem, $attempt, $payload, $record);

        // Reverify the same canonical frozen payload and hash-chain that the
        // worker checks before sending; no SOAP or writes are performed here.
        // Do not catch PDOException: an infrastructure fault must not be
        // misrepresented as a fiscal-content conflict.
        $queue->assertImmutablePayload($db, $queueItem, new PayloadIdempotencyValidator());
    }

    /**
     * Pure contract, testable without PDO or network.
     * IDs may arrive as MySQL string numerals or PHP integers.
     */
    public static function assertTuple(
        array $queueItem,
        array $attempt,
        array $payload,
        array $record
    ): void {
        $queueId = self::positiveInteger($queueItem['ID'] ?? null);
        $attemptQueueId = self::positiveInteger($attempt['FISCAL_QUEUE_ID'] ?? null);
        $recordId = self::positiveInteger($record['ID'] ?? null);
        $attemptRecordId = self::positiveInteger($attempt['FACTURA_REGISTRE_ID'] ?? null);
        $fiscalOrder = self::positiveInteger($payload['fiscal_order'] ?? null);
        $recordOrder = self::positiveInteger($record['FISCAL_ORDER'] ?? null);
        $invoiceUuid = strtolower(trim((string) ($queueItem['UUID_FACTURA'] ?? '')));
        $recordUuid = strtolower(trim((string) ($record['UUID_FACTURA'] ?? '')));

        if ($queueId === null || $attemptQueueId === null || $queueId !== $attemptQueueId
            || $recordId === null || $attemptRecordId === null || $recordId !== $attemptRecordId
            || $fiscalOrder === null || $recordOrder === null || $fiscalOrder !== $recordOrder
            || $invoiceUuid === '' || $recordUuid === '' || !hash_equals($invoiceUuid, $recordUuid)
        ) {
            throw SifException::conflict('AEAT attempt is not bound to the queued fiscal registration');
        }
    }

    private static function positiveInteger(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '' || !ctype_digit($value)) {
            return null;
        }
        $normalized = ltrim($value, '0');
        return $normalized === '' ? null : $normalized;
    }
}
