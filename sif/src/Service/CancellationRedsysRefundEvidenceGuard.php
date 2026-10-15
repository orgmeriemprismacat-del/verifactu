<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-006: an operator declaration is not bank/provider evidence.
 * Until a trusted Redsys refund confirmation can be verified, fail closed.
 */
final class CancellationRedsysRefundEvidenceGuard
{
    public function assertExecutable(array $decision): void
    {
        if (($decision['refund_method'] ?? null) !== 'REDSYS'
            || ($decision['return_amount'] ?? '0.00') === '0.00'
        ) {
            return;
        }

        throw SifException::conflict(
            'Cancellation Redsys refund requires authoritative provider evidence; operator confirmation alone cannot register a REFUND'
        );
    }
}
