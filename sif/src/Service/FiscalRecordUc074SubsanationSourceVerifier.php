<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Authoritative server-side verification of corrected fields proposed for a
 * UC-074 approved fiscal subsanation. Must read its owning business source.
 *
 * The caller-supplied corrected_fields array is NEVER evidence by itself.
 */
interface FiscalRecordUc074SubsanationSourceVerifier
{
    public function assertAuthoritative(
        \PDO $db,
        array $invoice,
        array $previousFiscalRecord,
        array $input
    ): void;
}
