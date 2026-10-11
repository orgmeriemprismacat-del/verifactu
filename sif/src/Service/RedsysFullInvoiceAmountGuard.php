<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/**
 * Fail-closed guard for legacy handlers that can only emit a FULL invoice.
 *
 * It is not the installment settlement planner. For GROUP, a partial receipt
 * without an already-linked full invoice must be routed to the new coverage
 * allocator before this restriction can be removed.
 */
final class RedsysFullInvoiceAmountGuard
{
    public function assertExactReceiptCoverage(
        mixed $invoiceTotal,
        mixed $receiptAmount,
        string $sourceType
    ): void {
        $totalCents = $this->positiveCents($invoiceTotal, $sourceType);
        $receiptCents = $this->positiveCents($receiptAmount, $sourceType);

        if ($totalCents !== $receiptCents) {
            throw SifException::conflict(
                $sourceType . ' first-receipt invoice coverage differs from confirmed payment; '
                . 'partial settlement needs explicit per-invoice allocation'
            );
        }
    }

    public function canonicalNotificationAmount(mixed $amount, string $sourceType): string
    {
        $cents = $this->positiveCents($amount, $sourceType);

        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function positiveCents(mixed $raw, string $sourceType): int
    {
        // Do not round a float or accept scientific notation in a fiscal amount.
        if (!is_string($raw) && !is_int($raw)) {
            throw SifException::validation($sourceType . ' monetary amount must be an exact decimal');
        }

        $cents = StrictMoneyCents::parse((string) $raw);
        if ($cents <= 0) {
            throw SifException::validation($sourceType . ' monetary amount must be positive');
        }

        return $cents;
    }
}
