<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Authoritative, server-side business-source verification for UC-074.
 *
 * The implementation belongs to the producer of the business operation.
 * A caller-provided reason, operation ID or confirmation is never evidence.
 * Called inside the locked invoice transaction before audit persistence.
 */
interface FiscalNoEffectSourceVerifier
{
    /**
     * @param array<string, mixed> $invoice Locked SIF original invoice.
     * @param array<string, mixed> $fiscalRecord Locked immutable fiscal record.
     * @param array<string, mixed> $classification UC-074 classification.
     * @return array<string, mixed> Authoritative source evidence.
     */
    public function verify(
        \PDO $db,
        array $invoice,
        array $fiscalRecord,
        array $classification
    ): array;
}
