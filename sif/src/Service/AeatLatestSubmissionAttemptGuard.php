<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Latest AEAT attempt is ordered by (ATTEMPT_NO DESC, ID DESC).
 *
 * MAX(ATTEMPT_NO) alone is ambiguous: the schema guarantees uniqueness per
 * (FACTURA_REGISTRE_ID, ATTEMPT_NO), not per fiscal queue. A corrupted queue
 * can therefore contain two attempts with the same number. Never reconcile
 * either one merely because it shares that maximum number.
 */
final class AeatLatestSubmissionAttemptGuard
{
    public static function assertLatest(\PDO $db, int $queueId, array $selected): void
    {
        $stmt = $db->prepare(
            'SELECT ID, UUID_ATTEMPT, ATTEMPT_NO
             FROM aeat_submission_attempt
             WHERE FISCAL_QUEUE_ID = ?
             ORDER BY ATTEMPT_NO DESC, ID DESC
             LIMIT 2 FOR UPDATE'
        );
        $stmt->execute([$queueId]);
        $latest = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($latest)) {
            throw SifException::conflict('AEAT reconciliation has no latest submission attempt');
        }
        $runnerUp = $stmt->fetch(\PDO::FETCH_ASSOC);
        self::assertUnambiguousMaximum($latest, is_array($runnerUp) ? $runnerUp : null);
        self::assertIdentity($selected, $latest);
    }

    /**
     * Both rows can share the maximum number because the physical uniqueness
     * constraint is on (FACTURA_REGISTRE_ID, ATTEMPT_NO), not fiscal_queue.
     * In that case even the row with the greatest ID must remain in REVIEW.
     */
    public static function assertUnambiguousMaximum(array $latest, ?array $runnerUp): void
    {
        if ($runnerUp === null) {
            return;
        }
        $latestNo = self::positiveInteger($latest['ATTEMPT_NO'] ?? null);
        $runnerUpNo = self::positiveInteger($runnerUp['ATTEMPT_NO'] ?? null);
        // Fail closed on an invalid second row or a contradictory ordering.
        // Attempt numbers are canonical decimal strings, never floats.
        if ($latestNo === null || $runnerUpNo === null
            || strlen($runnerUpNo) > strlen($latestNo)
            || (strlen($runnerUpNo) === strlen($latestNo)
                && strcmp($runnerUpNo, $latestNo) >= 0)
        ) {
            throw SifException::conflict('AEAT latest submission attempt number is ambiguous');
        }
    }

    /**
     * Pure identity comparison for offline regression tests.
     * No silent retry, no queue writes and no AEAT calls.
     */
    public static function assertIdentity(array $selected, array $latest): void
    {
        $selectedUuid = strtolower(trim((string) ($selected['UUID_ATTEMPT'] ?? '')));
        $latestUuid = strtolower(trim((string) ($latest['UUID_ATTEMPT'] ?? '')));
        $selectedId = self::positiveInteger($selected['ID'] ?? null);
        $latestId = self::positiveInteger($latest['ID'] ?? null);
        $selectedNo = self::positiveInteger($selected['ATTEMPT_NO'] ?? null);
        $latestNo = self::positiveInteger($latest['ATTEMPT_NO'] ?? null);

        if ($selectedUuid === '' || $latestUuid === ''
            || !hash_equals($selectedUuid, $latestUuid)
            || $selectedId === null || $latestId === null || $selectedId !== $latestId
            || $selectedNo === null || $latestNo === null || $selectedNo !== $latestNo
        ) {
            throw SifException::conflict('Only the latest AEAT submission attempt can reconcile a review job');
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
        $digits = ltrim($value, '0');
        return $digits === '' ? null : $digits;
    }
}
