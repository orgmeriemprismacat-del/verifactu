<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Release fence: reject until an authoritative operation-specific verifier
 * is installed by the owning UC and tested with its actual data source.
 */
final class FiscalNoEffectSourceUnavailableVerifier implements FiscalNoEffectSourceVerifier
{
    public function verify(
        \PDO $db,
        array $invoice,
        array $fiscalRecord,
        array $classification
    ): array {
        throw SifException::conflict(
            'UC-074 requires authoritative business-operation evidence before NO_FISCAL_EFFECT approval'
        );
    }
}
