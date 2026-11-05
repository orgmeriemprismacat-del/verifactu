<?php

declare(strict_types=1);

/**
 * The existing generic ISSUE_AND_PAY flow may issue a full prepared invoice;
 * it cannot create an uncovered UC-023 partial F1 without verified fiscal
 * source/receipt evidence and atomic course coverage. Never fall back.
 */
final class Uc023FirstFractionIssueGuard
{
    public static function assertGenericIssueAllowed(array $input, array $draft): void
    {
        $invoice = $draft['invoice_payload'] ?? [];
        if ((array_key_exists('is_installment', $input) && $input['is_installment'] !== false)
            || ($draft['is_installment'] ?? false) === true
            || ($draft['allocation_type'] ?? null) === 'INSTALLMENT_PAYMENT'
            || ($invoice['payment']['allocation_type'] ?? null) === 'INSTALLMENT_PAYMENT'
            || array_key_exists('course_receipt_existing_allocations', is_array($invoice) ? $invoice : [])
        ) {
            throw new \LogicException(
                'Primera fracció sense factura: cal emissor fiscal UC-023 verificat, no ISSUE_AND_PAY genèric',
                409
            );
        }

        // The trusted server draft says there is NO pre-existing SIF invoice.
        // A new invoice issued together with the confirmed receipt must not
        // silently cover an unpaid balance larger than that receipt when the
        // browser omits is_installment. Full pre-issued invoices and their
        // partial collections belong to the existing-invoice path instead.
        if (($draft['no_sif_invoice_confirmed'] ?? false) === true) {
            $totals = is_array($invoice) ? ($invoice['totals'] ?? null) : null;
            $invoiceCents = is_array($totals) ? self::cents($totals['total'] ?? null) : null;
            $receiptCents = self::cents($input['amount'] ?? null);
            if ($invoiceCents === null || $invoiceCents <= 0
                || $receiptCents === null || $receiptCents !== $invoiceCents
            ) {
                throw new \LogicException(
                    'Factura nova i rebut no coincideixen: cal el circuit UC-023 per a una primera fracció',
                    409
                );
            }
        }
    }

    /** Strict decimal cents, no float conversion or unbounded integer casts. */
    private static function cents(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', $raw, $parts) !== 1) {
            return null;
        }
        $cents = (int) $parts[1] * 100
            + (int) str_pad($parts[2] ?? '', 2, '0', STR_PAD_RIGHT);
        return $cents > 0 ? $cents : null;
    }
}
