<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Consume the available exact NET capacity in numeric enrollment order.
 *
 * Unlike the legacy proportional installment planner, this policy cannot
 * give money to a later enrollment before the earlier one is fully covered.
 * Works with locked commercial rows (net_amount / covered_before) and
 * existing invoice product rows loaded under the same SIF transaction.
 *
 * No fiscal data or ownership is derived from the browser.
 */
final class SharedEnrollmentOrderedNetSharePlanner
{
    /**
     * @param list<array{uuid_line:string,ordinal:int,id_insc:int,net_amount:string,covered_before:string}> $lines
     * @return array<string,string> UUID_LINE => exact amount, including zeros
     */
    public function plan(array $lines, string $amount): array
    {
        if ($lines === [] || count($lines) > 500 || !array_is_list($lines)) {
            throw SifException::validation('Ordered shared receipt needs bounded frozen enrollment lines');
        }
        $needed = $this->cents($amount);
        if ($needed <= 0) {
            throw SifException::validation('Ordered shared receipt amount must be positive');
        }
        $caps = [];
        $seen = [];
        $available = 0;
        foreach ($lines as $position => $line) {
            $uuid = strtolower(trim((string) ($line['uuid_line'] ?? '')));
            $insc = $line['id_insc'] ?? null;
            $ordinal = $line['ordinal'] ?? null;
            if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1
                || !is_int($insc) || $insc < 1
                || !is_int($ordinal) || $ordinal !== $position + 1
                || isset($seen[$uuid])) {
                throw SifException::conflict('Untrusted or duplicated ordered shared enrollment coverage');
            }
            $seen[$uuid] = true;
            $net = $this->cents($line['net_amount'] ?? null);
            $paid = $this->cents($line['covered_before'] ?? null);
            if (($net<=0&&($line['native_closed']??false)!==true) || $paid > $net) {
                throw SifException::conflict('Ordered shared enrollment net balance is inconsistent');
            }
            $room = $net - $paid;
            $available += $room;
            $caps[] = [
                'uuid' => $uuid,
                'id_insc' => $insc,
                'ordinal' => $ordinal,
                'remaining' => $room,
            ];
        }
        if ($needed > $available) {
            throw SifException::conflict('Ordered shared receipt exceeds original enrollment capacities');
        }

        usort($caps, static fn (array $a, array $b): int =>
            ($a['id_insc'] <=> $b['id_insc'])
            ?: ($a['ordinal'] <=> $b['ordinal'])
            ?: strcmp($a['uuid'], $b['uuid'])
        );
        $result = [];
        foreach ($caps as $cap) {
            $value = min($cap['remaining'], $needed);
            $needed -= $value;
            $result[$cap['uuid']] = $this->money($value);
        }
        if ($needed !== 0) {
            throw SifException::conflict('Ordered shared net allocation is incomplete');
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Ordered shared amounts need exact safe-range EUR cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
