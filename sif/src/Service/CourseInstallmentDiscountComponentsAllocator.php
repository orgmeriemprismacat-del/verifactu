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
        if ($approvedTotal <= 0 || $invoiceTotal <= 0) {
            throw SifException::validation('Expected positive approved discount');
        }

        $sum = 0;
        foreach ($contractComponents as $component) {
            if (!is_array($component)
                || trim((string) ($component['origin'] ?? '')) === ''
                || trim((string) ($component['text'] ?? '')) === ''
            ) {
                throw SifException::validation('Each discount component must have approved origin and text');
            }
            $sum += $this->cents((string) ($component['amount'] ?? ''));
        }
        if ($sum !== $approvedTotal) {
            throw SifException::conflict('Approved discount components do not sum to the frozen contract discount');
        }

        $remaining = $invoiceTotal;
        $lines = [];
        foreach ($contractComponents as $index => $component) {
            $full = $this->cents((string) $component['amount']);
            if ($index === count($contractComponents) - 1) {
                $current = $remaining;
                $remaining = 0;
            } else {
                // The approved net is the same for every component; its
                // independent cumulative slice uses exact integer cents.
                $share = (new CourseInstallmentDiscountAllocator())->allocate(
                    $this->money($this->cents($contractNet) + $full),
                    $this->money($full),
                    $contractNet,
                    $paidBefore,
                    $receiptAmount
                );
                $current = $this->cents($share['discount_amount']);
                $remaining -= $current;
            }
            if ($current < 0 || $current > $full || $remaining < 0) {
                throw SifException::conflict('Discount component allocation needs reconciliation of rounding history');
            }
            if ($current === 0) {
                continue;
            }
            $component['amount'] = $this->money($current);
            $lines[] = $component;
        }
        if ($remaining !== 0) {
            // The final component consumes all residual approved discount.
            // For one component this is also exactly the invoice discount.
            throw SifException::conflict('Invoice discount component allocation is not fully reconciled');
        }
        return $lines;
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

