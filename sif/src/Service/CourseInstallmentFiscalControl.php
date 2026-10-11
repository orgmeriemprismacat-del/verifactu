<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020/UC-023: a commercial price is NOT the amount of a receipt.
 *
 * This class does not issue fiscal records. It classifies a proposed receipt
 * so callers cannot convert each installment into an unrelated full invoice.
 * Monetary values are decimal EUR strings (no binary floating-point input).
 */
final class CourseInstallmentFiscalControl
{
    public function decide(
        string $contractTotal,
        string $paidBefore,
        string $receiptAmount,
        ?string $issuedInvoiceUuid = null,
        ?string $issuedInvoiceTotal = null,
        ?string $reconciledPriorFractionInvoices = null
    ): array {
        $total = $this->cents($contractTotal);
        $paid = $this->cents($paidBefore);
        $receipt = $this->cents($receiptAmount);

        if ($total <= 0 || $paid < 0 || $paid >= $total || $receipt <= 0
            || $receipt > $total - $paid
        ) {
            throw SifException::conflict('Course installment exceeds the authoritative outstanding balance');
        }

        $uuid = trim((string) $issuedInvoiceUuid);
        if ($uuid !== '') {
            if ($issuedInvoiceTotal === null || $this->cents($issuedInvoiceTotal) !== $total) {
                throw SifException::conflict('Existing invoice does not cover the full commercial obligation');
            }
            $action = 'REGISTER_PAYMENT_ON_EXISTING_INVOICE';
        } elseif ($reconciledPriorFractionInvoices !== null
            && $this->cents($reconciledPriorFractionInvoices) === $paid
        ) {
            // Previous partial invoices are already reconciled: they must not
            // prohibit a new invoice for the newly confirmed, uncovered receipt.
            $action = 'ISSUE_INVOICE_FOR_CONFIRMED_UNCOVERED_FRACTION';
        } elseif ($paid > 0) {
            // Previous legacy payments without proven invoice coverage are
            // ambiguous and cannot be invoiced again until reconciled.
            $action = 'RECONCILE_EXISTING_ADVANCES';
        } else {
            // Depends on operation date, exemption/tax regime and fiscal decision.
            // Creating a full F1 for an advance is NOT authorized by this decision.
            $action = 'CLASSIFY_ADVANCE_OR_UPFRONT_INVOICE';
        }

        $after = $paid + $receipt;

        return [
            'contract_total' => $this->money($total),
            'paid_before' => $this->money($paid),
            'receipt_amount' => $this->money($receipt),
            'paid_after' => $this->money($after),
            'pending_after' => $this->money($total - $after),
            'payment_status_after' => $after === $total ? 'PAID' : 'PARTIALLY_PAID',
            'fiscal_action' => $action,
            'uuid_factura' => $uuid === '' ? null : $uuid,
            'issue_new_invoice' => $action === 'ISSUE_INVOICE_FOR_CONFIRMED_UNCOVERED_FRACTION',
            'invoice_amount' => $action === 'ISSUE_INVOICE_FOR_CONFIRMED_UNCOVERED_FRACTION'
                ? $this->money($receipt) : null,
        ];
    }

    private function cents(string $amount): int
    {
        $value = trim($amount);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid installment EUR amount');
        }

        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
        return $cents;
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

