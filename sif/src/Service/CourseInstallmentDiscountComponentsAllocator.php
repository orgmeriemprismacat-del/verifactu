<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Cumulative distribution of an already APPROVED list of commercial discount
 * components (family, affiliation, promotion etc.) across a receipt invoice.
 *
 * Does not validate discount eligibility or exclusivity: the frozen server
 * snapshot must come from the trusted price/discount decision. We keep the
 * final component as the rounding residue for exact global reconciliation.
 */
final class CourseInstallmentDiscountComponentsAllocator
{
    public function allocate(
        array $contractComponents,
        string $contractNet,
        string $paidBefore,
        string $receiptAmount,
        string $invoiceDiscountAmount,
        string $contractDiscountAmount
    ): array {
        if ($contractComponents === [] || count($contractComponents) > 20) {
            throw SifException::validation('Expected approved discount components');
        }
        $approvedTotal = $this->cents($contractDiscountAmount);
        $invoiceTotal = $this->cents($invoiceDiscountAmount);
        $net = $this->cents($contractNet);
        $before = $this->cents($paidBefore);
        $receipt = $this->cents($receiptAmount);
        if ($approvedTotal <= 0 || $net <= 0 || $receipt <= 0
            || $before >= $net || $receipt > $net - $before) {
            throw SifException::validation('Invalid cumulative course discount installment');
        }

        $sum = 0;
        $amounts = [];
        foreach ($contractComponents as $component) {
            if (!is_array($component)
                || trim((string) ($component['origin'] ?? '')) === ''
                || trim((string) ($component['text'] ?? '')) === ''
            ) {
                throw SifException::validation('Each discount component must have approved origin and text');
            }
            $amount = $this->cents((string) ($component['amount'] ?? ''));
            $sum += $amount;
            $amounts[] = $amount;
        }
        if ($sum !== $approvedTotal) {
            throw SifException::conflict('Approved discount components do not sum to the frozen contract discount');
        }

        $math = new CourseInstallmentDiscountAllocator();
        $discountBefore = $math->prorateCents($approvedTotal, $before, $net);
        $discountAfter = $math->prorateCents($approvedTotal, $before + $receipt, $net);
        if ($discountAfter - $discountBefore !== $invoiceTotal) {
            throw SifException::conflict('Invoice discount does not match the cumulative approved contract discount');
        }

        // Allocate at TWO cumulative checkpoints and subtract. Rounded
        // independent component slices can overallocate the last component
        // across several 0.01 EUR receipts (even when each receipt balances).
        // Ordered proportional cumulative targets are monotone, capped at
        // each original component and sum to the fiscal discount at all times.
        $allocatedBefore = $this->cumulativeComponents($amounts, $discountBefore, $math);
        $allocatedAfter = $this->cumulativeComponents($amounts, $discountAfter, $math);
        $lines = [];
        $allocatedNow = 0;
        foreach ($contractComponents as $index => $component) {
            $slice = $allocatedAfter[$index] - $allocatedBefore[$index];
            if ($slice < 0 || $slice > $amounts[$index]) {
                throw SifException::conflict('Non-monotone course discount component');
            }
            $allocatedNow += $slice;
            if ($slice === 0) {
                continue; // A legitimate zero-cent slice needs no fiscal row.
            }
            $component['amount'] = $this->money($slice);
            $lines[] = $component;
        }
        if ($allocatedNow !== $invoiceTotal) {
            throw SifException::conflict('Invoice discount component allocation is not fully reconciled');
        }

        return $lines;
    }

    /**
     * Exact, monotone ordered apportionment of the already-rounded global
     * cumulative discount. Each step uses the remaining approved weights.
     * Unlike independent half-up components, this never exceeds a component's
     * contract cap at an intermediate cumulative payment.
     *
     * @param list<int> $amounts
     * @return list<int>
     */
    private function cumulativeComponents(
        array $amounts,
        int $totalAllocated,
        CourseInstallmentDiscountAllocator $math
    ): array {
        $available = array_sum($amounts);
        if ($available < 1 || $totalAllocated < 0 || $totalAllocated > $available) {
            throw SifException::conflict('Invalid cumulative component discount budget');
        }
        $remaining = $totalAllocated;
        $shares = [];
        $lastIndex = count($amounts) - 1;
        foreach ($amounts as $index => $full) {
            $current = $index === $lastIndex
                ? $remaining
                : (($full === 0 || $remaining === 0)
                    ? 0
                    : $math->prorateCents($full, $remaining, $available));
            if ($current < 0 || $current > $full || $current > $remaining) {
                throw SifException::conflict('Invalid cumulative course component cap');
            }
            $shares[] = $current;
            $available -= $full;
            $remaining -= $current;
        }
        if ($remaining !== 0) {
            throw SifException::conflict('Cumulative course discount conservation failed');
        }
        return $shares;
    }

    private function cents(string $money): int
    {
        $money = trim($money);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $money) !== 1) {
            throw SifException::validation('Invalid approved discount component amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

