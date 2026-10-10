<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure projection of one GROUP_PAYMENT's incremental amount over immutable
 * group invoice lines. Mirrors LegacySyncService's ascending ID_INSC fill
 * order, but does not mutate any database or attribute a payment by itself.
 *
 * Callers MUST obtain frozen invoice-line totals and SIF paid totals inside
 * their own validated transaction. This class does not validate their origin.
 */
final class GroupPaymentAllocationPlanner
{
    /**
     * @param array<int, array{id_insc:int|string, amount:string}> $invoiceLines
     * @return array{invoice_total:string,paid_before:string,paid_after:string,payment_amount:string,allocations:array<int,array{id_insc:int,amount:string,attributed_before:string,attributed_after:string}>}
     */
    public function plan(array $invoiceLines, string $paidBefore, string $paidAfter): array
    {
        if ($invoiceLines === []) {
            throw SifException::validation('Group allocation plan requires invoice lines');
        }

        $lines = [];
        $invoiceTotal = 0;
        foreach ($invoiceLines as $line) {
            if (!is_array($line)) {
                throw SifException::validation('Invalid group invoice line');
            }
            $rawId = $line['id_insc'] ?? null;
            if ((!is_int($rawId) && !is_string($rawId))
                || !preg_match('/^[1-9][0-9]*$/D', (string) $rawId)
                || filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            ) {
                throw SifException::validation('Invalid group invoice inscription ID');
            }
            $id = (int) $rawId;
            if (isset($lines[$id])) {
                throw SifException::conflict('Duplicate group invoice inscription ID');
            }
            $value = $line['amount'] ?? null;
            if (!is_string($value)) {
                throw SifException::validation('Group invoice line amount must be an exact decimal string');
            }
            $due = $this->cents($value);
            if ($due <= 0) {
                throw SifException::validation('Group invoice line amount must be positive');
            }
            if ($invoiceTotal > PHP_INT_MAX - $due) {
                throw SifException::validation('Group invoice total exceeds supported range');
            }
            $invoiceTotal += $due;
            $lines[$id] = $due;
        }

        ksort($lines, SORT_NUMERIC);
        $before = $this->cents($paidBefore);
        $after = $this->cents($paidAfter);
        if ($after < $before || $after > $invoiceTotal) {
            throw SifException::conflict('Invalid group payment interval or excess payment');
        }

        $remainingBefore = $before;
        $remainingAfter = $after;
        $allocations = [];
        $allocated = 0;
        foreach ($lines as $id => $due) {
            $targetBefore = min($due, $remainingBefore);
            $targetAfter = min($due, $remainingAfter);
            $remainingBefore -= $targetBefore;
            $remainingAfter -= $targetAfter;
            $delta = $targetAfter - $targetBefore;
            if ($delta < 0) {
                throw SifException::conflict('Group payment cannot reverse an allocation');
            }
            if ($delta === 0) {
                continue;
            }
            $allocated += $delta;
            $allocations[] = [
                'id_insc' => $id,
                'amount' => $this->money($delta),
                'attributed_before' => $this->money($targetBefore),
                'attributed_after' => $this->money($targetAfter),
            ];
        }

        if ($allocated !== $after - $before || $remainingAfter !== 0) {
            throw SifException::conflict('Group payment allocation invariant failed');
        }

        return [
            'invoice_total' => $this->money($invoiceTotal),
            'paid_before' => $this->money($before),
            'paid_after' => $this->money($after),
            'payment_amount' => $this->money($allocated),
            'allocations' => $allocations,
        ];
    }

    private function cents(string $amount): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount)) {
            throw SifException::validation('Invalid group exact decimal amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
