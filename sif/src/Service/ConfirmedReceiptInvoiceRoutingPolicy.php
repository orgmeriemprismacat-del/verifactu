<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fiscal routing for one CONFIRMED receipt, across one commercial obligation.
 *
 * The coverage snapshot must originate in a LOCKED SIF transaction and include
 * only valid, non-rectified invoice coverage allocated to this obligation.
 * The prior paid amount must be the authoritative reconciled SIF total.
 * This policy never writes a payment or an invoice: the orchestrating worker
 * must recheck, persist atomically, and replay by immutable receipt identity.
 */
final class ConfirmedReceiptInvoiceRoutingPolicy
{
    /**
     * @param list<array{uuid_factura:string,issue_order:int,covered_amount:string,allocated_before:string}> $issuedCoverage
     * @return array{receipt_amount:string,paid_after:string,pending_payment_after:string,fiscal_action:string,invoice_allocations:list<array{uuid_factura:string,amount:string}>,new_invoice_amount:?string,invoice_idempotency_key:?string,existing_coverage_total:string,unbilled_contract_after:string}
     */
    public function plan(
        string $contractTotal,
        string $paidBefore,
        string $receiptAmount,
        array $issuedCoverage,
        int $idpag,
        string $receiptReference,
        string $fiscalTiming = 'ON_RECEIPT',
        int $closedHistoricalCents = 0
    ): array {
        $total = $this->cents($contractTotal);
        $paid = $this->cents($paidBefore);
        $receipt = $this->cents($receiptAmount);
        $receiptReference = trim($receiptReference);

        if ($idpag <= 0 || $receiptReference === '' || strlen($receiptReference) > 120) {
            throw SifException::validation('Confirmed receipt requires immutable IDPAG and external receipt reference');
        }
        if (!in_array($fiscalTiming, ['ON_RECEIPT', 'PREINVOICE_REQUIRED'], true)) {
            throw SifException::validation('Unapproved fiscal timing mode');
        }
        if ($total <= 0 || $paid >= $total || $receipt <= 0 || $receipt > $total - $paid) {
            throw SifException::conflict('Receipt exceeds the commercial balance confirmed by the SIF');
        }

        $rows = [];
        $seenInvoices = [];
        $seenOrder = [];
        // Closed historical coverage has no native fiscal order; it can
        // consume existing coverage only, never receive a new allocation.
        if ($closedHistoricalCents < 0 || $closedHistoricalCents > $paid
            || $closedHistoricalCents > $total) {
            throw SifException::conflict('Invalid reconciled historical course coverage');
        }
        $sumCovered = $closedHistoricalCents;
        $sumPreviouslyAllocated = $closedHistoricalCents;
        foreach ($issuedCoverage as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid fiscal invoice coverage');
            }
            $uuid = $row['uuid_factura'] ?? null;
            if (!is_string($uuid) ||
                preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $uuid) !== 1) {
                throw SifException::validation('Invoice coverage requires a canonical UUID');
            }
            $uuid = strtolower($uuid);
            $order = $row['issue_order'] ?? null;
            if (!is_int($order) || $order < 1) {
                throw SifException::validation('Invoice coverage requires immutable issue order');
            }
            if (isset($seenInvoices[$uuid]) || isset($seenOrder[$order])) {
                throw SifException::conflict('Duplicate or ambiguous invoice coverage');
            }
            $seenInvoices[$uuid] = true;
            $seenOrder[$order] = true;
            $covered = $this->cents($row['covered_amount'] ?? null);
            $allocated = $this->cents($row['allocated_before'] ?? null);
            if ($covered <= 0 || $allocated > $covered) {
                throw SifException::conflict('Previously allocated money exceeds an invoice coverage');
            }
            $sumCovered += $covered;
            $sumPreviouslyAllocated += $allocated;
            if ($sumCovered > $total || $sumPreviouslyAllocated > $paid) {
                throw SifException::conflict('Previous invoices or receipts exceed this commercial obligation');
            }
            $rows[] = [
                'uuid_factura' => $uuid,
                'issue_order' => $order,
                'available' => $covered - $allocated,
            ];
        }

        if ($sumPreviouslyAllocated !== $paid) {
            throw SifException::conflict('Historic receipts and issued invoices are not reconciled; review before invoicing');
        }

        usort($rows, static fn (array $a, array $b): int => $a['issue_order'] <=> $b['issue_order']);
        $remaining = $receipt;
        $allocations = [];
        foreach ($rows as $row) {
            if ($remaining === 0) {
                break;
            }
            $assigned = min($remaining, $row['available']);
            if ($assigned === 0) {
                continue;
            }
            $allocations[] = ['uuid_factura' => $row['uuid_factura'], 'amount' => $this->amount($assigned)];
            $remaining -= $assigned;
        }

        if ($remaining > 0 && $fiscalTiming === 'PREINVOICE_REQUIRED') {
            throw SifException::conflict('Recipient requires prior invoice; uncovered confirmed money needs fiscal review');
        }
        if ($sumCovered + $remaining > $total) {
            throw SifException::conflict('A new invoice would duplicate already invoiced contract coverage');
        }

        $fiscalAction = $remaining === 0
            ? 'REGISTER_COLLECTION_ON_ISSUED_INVOICES'
            : ($allocations === [] ? 'ISSUE_INVOICE_FOR_UNBILLED_RECEIPT' : 'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER');
        $newKey = $remaining === 0 ? null
            : 'SIF|ISSUE|IDPAG:' . $idpag . '|RECEIPT:' . hash('sha256', $receiptReference);
        return [
            'receipt_amount' => $this->amount($receipt),
            'paid_after' => $this->amount($paid + $receipt),
            'pending_payment_after' => $this->amount($total - $paid - $receipt),
            'fiscal_action' => $fiscalAction,
            'invoice_allocations' => $allocations,
            'new_invoice_amount' => $remaining === 0 ? null : $this->amount($remaining),
            'invoice_idempotency_key' => $newKey,
            'existing_coverage_total' => $this->amount($sumCovered),
            'unbilled_contract_after' => $this->amount($total - $sumCovered - $remaining),
        ];
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) ||
            preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Expected exact EUR amount without float or rounding');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

