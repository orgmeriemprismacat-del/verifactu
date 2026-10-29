<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Allocate an already-approved contract discount across individual receipts.
 *
 * Every installment is net money received, never another discount decision.
 * Cumulative half-up rounding keeps all invoice bases/discounts additive:
 * sum(line.base) = contract gross and sum(line.discount) = approved discount.
 * No floats; works up to the DECIMAL(12,2) SIF contract limit.
 *
 * Pure calculation only: it does not authorize issuing a fiscal invoice.
 */
final class CourseInstallmentDiscountAllocator
{
    public function allocate(
        string $grossTotal,
        string $discountTotal,
        string $netTotal,
        string $paidBefore,
        string $receiptAmount
    ): array {
        $gross = $this->cents($grossTotal);
        $discount = $this->cents($discountTotal);
        $net = $this->cents($netTotal);
        $before = $this->cents($paidBefore);
        $receipt = $this->cents($receiptAmount);

        if ($gross <= 0 || $net <= 0 || $discount < 0
            || $gross - $discount !== $net
            || $receipt <= 0 || $before >= $net
            || $receipt > $net - $before
        ) {
            throw SifException::conflict('Course installment discount conflicts with the approved commercial amount.');
        }

        $discountBefore = $this->mulDivHalfUp($discount, $before, $net);
        $discountAfter = $this->mulDivHalfUp($discount, $before + $receipt, $net);
        $allocatedDiscount = $discountAfter - $discountBefore;
        $allocatedBase = $receipt + $allocatedDiscount;

        return [
            'import_base' => $this->money($allocatedBase),
            'discount_amount' => $this->money($allocatedDiscount),
            'total' => $this->money($receipt),
            'contract_gross' => $this->money($gross),
            'contract_discount' => $this->money($discount),
            'contract_total' => $this->money($net),
        ];
    }

    /**
     * Reusable integer-cents proportional share, including zero allocations.
     * The same overflow-safe half-up rule underpins the overall cumulative
     * installment discount and the per-component cumulative shares.
     */
    public function prorateCents(int $a, int $b, int $c): int
    {
        return $this->mulDivHalfUp($a, $b, $c);
    }

    /** Round a*b/c to nearest cent without an overflowing intermediate product. */
    private function mulDivHalfUp(int $a, int $b, int $c): int
    {
        if ($c <= 0 || $a < 0 || $b < 0 || $b > $c) {
            throw SifException::validation('Invalid installment discount division.');
        }

        $whole = intdiv($a, $c) * $b;
        $remainderA = $a % $c;
        $quotient = 0;
        $remainder = 0;
        $bits = decbin($b);
        for ($i = 0, $length = strlen($bits); $i < $length; ++$i) {
            $quotient *= 2;
            $remainder *= 2;
            if ($remainder >= $c) {
                ++$quotient;
                $remainder -= $c;
            }
            if ($bits[$i] === '1') {
                $remainder += $remainderA;
                if ($remainder >= $c) {
                    ++$quotient;
                    $remainder -= $c;
                }
            }
        }

        return $whole + $quotient + ($remainder * 2 >= $c ? 1 : 0);
    }

    private function cents(string $amount): int
    {
        $raw = trim($amount);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid course installment decimal EUR amount.');
        }
        [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

