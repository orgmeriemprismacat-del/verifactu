<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-023: fiscal planning for a CONFIRMED installment, without side effects.
 *
 * Every call must use a locked, authoritative SIF ledger snapshot. Retries of a
 * previously recorded receipt must resolve its existing invoice/payment first.
 * This is not a substitute for InvoiceService or fiscal authorization.
 */
final class CourseInstallmentInvoicePolicy
{
    /**
     * @return array<string, int|string|bool|null>
     */
    public function plan(
        string $contractTotal,
        string $paidBefore,
        string $invoicedAdvancesBefore,
        string $receiptAmount,
        int $idpag,
        string $receiptReference,
        bool $serviceNotYetProvided,
        ?string $existingFullInvoiceUuid = null,
        ?string $existingFullInvoiceTotal = null
    ): array {
        $total = $this->cents($contractTotal);
        $paid = $this->cents($paidBefore);
        $invoiced = $this->cents($invoicedAdvancesBefore);
        $receipt = $this->cents($receiptAmount);
        $existingInvoice = trim((string) $existingFullInvoiceUuid);
        $receiptReference = trim($receiptReference);

        if ($idpag < 1 || $receiptReference === '' || strlen($receiptReference) > 120) {
            throw SifException::validation('A confirmed installment needs a stable receipt reference and IDPAG');
        }
        if ($total <= 0 || $paid < 0 || $paid >= $total || $receipt <= 0 || $receipt > $total - $paid) {
            throw SifException::conflict('Receipt exceeds the authoritative outstanding course balance');
        }
        if ($invoiced > $paid) {
            throw SifException::conflict('Invoice advances exceed confirmed preceding payments');
        }

        $common = [
            'contract_total' => $this->amount($total),
            'receipt_amount' => $this->amount($receipt),
            'paid_after' => $this->amount($paid + $receipt),
            'pending_after' => $this->amount($total - $paid - $receipt),
        ];

        if ($existingInvoice !== '') {
            if ($existingFullInvoiceTotal === null
                || $this->cents($existingFullInvoiceTotal) !== $total
                || $invoiced !== 0
            ) {
                throw SifException::conflict('Invoice coverage is ambiguous or does not match the course total');
            }

            return $common + [
                'fiscal_action' => 'REGISTER_COLLECTION_ON_ISSUED_INVOICE',
                'issue_new_invoice' => false,
                'invoice_amount' => null,
                'uuid_factura' => $existingInvoice,
                'invoice_idempotency_key' => null,
            ];
        }

        if ($existingFullInvoiceTotal !== null) {
            throw SifException::conflict('Invoice total without a verified invoice reference');
        }
        // Academic progress must not by itself turn a confirmed,
        // previously uninvoiced receipt into an impossible invoice.
        // Whether this is an advance or a payment for an already supplied
        // exempt course remains a fiscal classification, not a blocker.
        if ($invoiced !== $paid) {
            throw SifException::conflict('Prior confirmed receipts and advance invoices are not reconciled');
        }

        // The receipt identity, not the HTTP request or invoice sequence, drives
        // fiscal idempotency. Same bank/callback event -> same issuing command.
        // Callers must still verify the legal obligation, billing party and
        // existing SIF invoice coverage before executing this planning result.
        return $common + [
            'fiscal_action' => $serviceNotYetProvided
                ? 'ISSUE_ADVANCE_INVOICE'
                : 'ISSUE_INSTALLMENT_INVOICE',
            'issue_new_invoice' => true,
            'invoice_amount' => $this->amount($receipt),
            'uuid_factura' => null,
            'invoice_idempotency_key' => 'UC023|RECEIPT|IDPAG:' . $idpag
                . '|RECEIPT:' . hash('sha256', $receiptReference),
        ];
    }

    /**
     * Evaluate academic progression independently of fiscal obligation.
     * No receipt => no automatic per-installment invoice for a private
     * exempt-education consumer, even on completion. An explicit statutory
     * or recipient obligation must be evidenced by the calling fiscal policy.
     * This decision never authorizes postponing a legally required invoice.
     *
     * @return array{fiscal_action: string, issue_new_invoice: bool, debt_pending: string}
     */
    public function unpaidObligation(
        string $contractTotal,
        string $confirmedPaid,
        bool $invoiceLegallyRequiredNow
    ): array {
        $total = $this->cents($contractTotal);
        $paid = $this->cents($confirmedPaid);
        if ($total <= 0 || $paid < 0 || $paid > $total) {
            throw SifException::conflict('Course invoice timing has an invalid confirmed balance');
        }
        $pending = $total - $paid;

        return [
            'fiscal_action' => $pending === 0
                ? 'NO_OUTSTANDING_DEBT'
                : ($invoiceLegallyRequiredNow ? 'REQUIRES_EARLY_INVOICE_REVIEW' : 'KEEP_UNINVOICED_DEBT'),
            'issue_new_invoice' => false,
            'debt_pending' => $this->amount($pending),
        ];
    }

    private function cents(string $money): int
    {
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', trim($money)) !== 1) {
            throw SifException::validation('Invalid EUR amount for installment invoicing');
        }
        [$euros, $decimals] = array_pad(explode('.', trim($money), 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0', STR_PAD_RIGHT);
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

