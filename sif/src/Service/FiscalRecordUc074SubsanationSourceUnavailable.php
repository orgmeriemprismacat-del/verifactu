<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Production default until the owning UC can prove corrected_fields against
 * an authoritative versioned source. No heuristic/guessing or external XML.
 */
final class FiscalRecordUc074SubsanationSourceUnavailable
    implements FiscalRecordUc074SubsanationSourceVerifier
{
    public function assertAuthoritative(
        \PDO $db,
        array $invoice,
        array $previousFiscalRecord,
        array $input
    ): void {
        throw SifException::unavailable(
            'UC-074 subsanation requires an authoritative corrected-fields source'
        );
    }
}
