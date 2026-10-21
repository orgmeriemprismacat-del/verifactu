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
    }
}
