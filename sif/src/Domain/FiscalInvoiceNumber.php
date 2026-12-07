<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

/**
 * Canonical visible SIF invoice number: SERIES + YEAR + '/' + NUM_SEQ.
 *
 * The sequence is an integer, not a zero-padded display identifier.
 * Never apply this formatter retroactively to already issued invoices:
 * their frozen identifiers remain the fiscal source of truth.
 */
final class FiscalInvoiceNumber
{
    public static function format(string $series, int $year, int $sequence): string
    {
        return sprintf('%s%d/%d', $series, $year, $sequence);
    }
}
