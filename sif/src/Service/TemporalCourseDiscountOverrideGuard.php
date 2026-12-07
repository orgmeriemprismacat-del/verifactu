<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020c: a caller-supplied discount file is not allowed to replace a
 * WEB-frozen automatic temporary offer. This also closes legacy manual/CLI
 * paths that accept explicit discount snapshots for unrelated promotions.
 *
 * The immutable source is resolved by LegacyCourseSnapshotRepository from
 * course_enrollment_temporal_snapshot and validated by
 * TemporalCourseSnapshotPolicy. Do not infer a new discount from the caller.
 */
final class TemporalCourseDiscountOverrideGuard
{
    public static function assertAllowed(array $snapshot, ?array $override): void
    {
        if ($override === null) {
            return;
        }

        $inscription = $snapshot['inscription'] ?? null;
        $discount = $snapshot['discount'] ?? null;

        // Reject even if a future reader loses the frozen discount: the
        // enrollment's persisted type alone is sufficient to fail closed.
        $type = is_array($inscription) ? (int) ($inscription['TIPUS_DESC'] ?? 0) : 0;
        $frozenOrigin = is_array($discount)
            ? (string) ($discount['origin'] ?? '')
            : '';

        if (($type >= 11 && $type <= 99)
            || $frozenOrigin === 'PROMOCIO_TEMPORAL') {
            throw SifException::conflict(
                'WEB-frozen temporal course discount cannot be overridden by a caller'
            );
        }
    }
}
