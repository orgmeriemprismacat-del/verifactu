<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * DEC-UC088: required SIF-side legal recipient eligibility check.
 *
 * Implementations must verify the confirmed payment recipient is legally
 * eligible for EVERY selected enrollment and its fiscal classification,
 * using server-owned records and the signed PAY checkout scope.
 * Never implement this with an unconditional true or client boolean.
 *
 * The staging writer has NO default implementation; without an explicitly
 * wired, reviewed verifier its transaction cannot proceed.
 */
interface PackRecipientFiscalEligibilityVerifier
{
    /**
     * @param array<string,mixed> $signedPackSnapshot
     * @param array<string,mixed> $rawConfirmation
     * @param list<array<string,mixed>> $completeLockedLines
     * @return array{source:string,authorization_ref:string,evidence_sha256:string}
     */
    public function assertEligible(
        PDO $db, string $uuidOperation, int $idpag,
        array $signedPackSnapshot,
        array $rawConfirmation,
        array $completeLockedLines
    ): array;
}
