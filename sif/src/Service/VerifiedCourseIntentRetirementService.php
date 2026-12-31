<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** CURS/USOC administrative recovery; shared receipts use their separate facade. */
final class VerifiedCourseIntentRetirementService
{
    public function retire(\PDO $db, array $proof, string $actor, bool $apply = false, ?ExpiredRedsysRecoveryProof $automated = null): array
    {
        return (new VerifiedIntentRetirementService())->retire($db, $proof, $actor, $apply, $automated);
    }
}

