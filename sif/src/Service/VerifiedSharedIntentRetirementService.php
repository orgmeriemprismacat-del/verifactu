<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** GRUP/PACK recovery preserves earlier fiscal coverage and confirmed receipts. */
final class VerifiedSharedIntentRetirementService
{
    public function retire(\PDO $db, array $proof, string $actor, bool $apply = false, ?ExpiredRedsysRecoveryProof $automated = null): array
    {
        return (new VerifiedIntentRetirementService(true))->retire($db, $proof, $actor, $apply, $automated);
    }
}

