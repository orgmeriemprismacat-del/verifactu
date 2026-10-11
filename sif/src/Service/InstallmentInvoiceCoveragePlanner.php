<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only allocation of ONE confirmed receipt to existing fiscal coverage.
 *
 * Authoritative caller obligations:
 * - lock the enrollment/operation and obtain the complete effective invoice
 *   family from SIF (including corrections/rectifications);
 * - sum only valid, non-duplicated, previously confirmed CHARGE allocations;
 * - reject replay by the receipt's real idempotency identity before planning;
 * - independently classify legal invoice obligation and billing party.
 *
 * Never turns enrollment/course completion or an unpaid due into an invoice.
 * A plan is not an issued invoice, bank receipt or fiscal record.
 */
final class InstallmentInvoiceCoveragePlanner
{
    /**
     * @param list<array{uuid_factura:string,total:string,paid:string}> $issuedInvoices
     * @return array<string, mixed>
     */
    public function plan(
        string $contractTotal,
        string $paidBefore,
        string $receiptAmount,
        array $issuedInvoices
    ): array {
        $total = $this->cents($contractTotal);
        $paid = $this->cents($paidBefore);
        $receipt = $this->cents($receiptAmount);
        if ($total <= 0 || $receipt <= 0 || $paid > $total
            || $receipt > $total - $paid
        ) {
            throw SifException::conflict(
                'Confirmed receipt exceeds the available commercial balance'
            );
        }

        $rows = [];
        $unique = [];
        $totalInvoiced = 0;
        $totalAllocated = 0;
        foreach ($issuedInvoices as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid SIF invoice coverage entry');
            }
            $uuid = strtolower(trim((string) ($row['uuid_factura'] ?? '')));
            if ($uuid === '' || isset($unique[$uuid])) {
                throw SifException::conflict('Missing or duplicated SIF invoice reference');
            }
            $unique[$uuid] = true;
            $amount = $this->cents($row['total'] ?? null);
            $alreadyPaid = $this->cents($row['paid'] ?? null);
            if ($amount <= 0 || $alreadyPaid > $amount) {
                throw SifException::conflict('Invalid SIF invoice amount or allocated payment');
            }
            $totalInvoiced += $amount;
            $totalAllocated += $alreadyPaid;
            $rows[] = [
                'uuid_factura' => $uuid,
                'open_cents' => $amount - $alreadyPaid,
            ];
        }

        // Existing invoices and their prior payment allocations must describe
        // the SAME economic scope as the commercial obligation; never guess
        // from an incomplete batch of invoices or an unrelated invoice family.
        if ($totalInvoiced > $total || $totalAllocated !== $paid) {
            throw SifException::conflict(
                'Issued invoice family and confirmed receipts require reconciliation'
            );
        }

        $remaining = $receipt;
        $existing = [];
        foreach ($rows as $row) {
            if ($remaining === 0) {
                break;
            }
            $amount = min($remaining, $row['open_cents']);
            if ($amount === 0) {
                continue;
            }
            $existing[] = [
                'uuid_factura' => $row['uuid_factura'],
                'amount' => $this->money($amount),
            ];
            $remaining -= $amount;
        }

        // The unbilled remainder is a NEW invoice for this receipt only,
        // never the complete outstanding contract balance.
        if ($totalInvoiced + $remaining > $total) {
            throw SifException::conflict('Installment would be invoiced twice');
        }

        return [
            'receipt_amount' => $this->money($receipt),
            'allocations_on_issued_invoices' => $existing,
            'issue_new_invoice' => $remaining > 0,
            'new_invoice_amount' => $this->money($remaining),
            'pending_commercial_after' => $this->money($total - $paid - $receipt),
            'covered_by_invoices_before' => $this->money($totalInvoiced),
            'coverage_status' => $remaining > 0
                ? ($existing === [] ? 'ISSUE_RECEIPT_INVOICE' : 'ALLOCATE_AND_ISSUE_REMAINDER')
                : 'ALLOCATE_ONLY',
        ];
    }

    private function cents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1
        ) {
            throw SifException::validation('Invalid exact EUR amount in invoice coverage');
        }
        [$euros, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100
            + (int) str_pad($decimal, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

