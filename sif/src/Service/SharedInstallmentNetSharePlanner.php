<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure proportional partition of a NEW uncovered PACK/GRUP invoice amount.
 *
 * Inputs MUST come from locked SIF commercial lines and their immutable,
 * reconciled materializations. Allocations are based on currently unbilled
 * NET capacity, not gross invoice rows or the WEB paid projection.
 * Largest-remainder distribution is stable by commercial line order.
 */
final class SharedInstallmentNetSharePlanner
{
    /**
     * @param list<array{uuid_line:string,ordinal:int,net_amount:string,covered_before:string}> $lines
     * @return array<string,string> UUID_LINE => exact new net amount, including zero shares
     */
    public function plan(array $lines, string $uncoveredInvoiceAmount): array
    {
        if ($lines === [] || count($lines) > 500 || !array_is_list($lines)) {
            throw SifException::validation('Shared installment requires a bounded commercial line set');
        }
        $requested = $this->cents($uncoveredInvoiceAmount);
        if ($requested <= 0) {
            throw SifException::validation('Shared installment amount must be positive');
        }

        $remaining = [];
        $totalAvailable = 0;
        foreach ($lines as $index => $line) {
            if (!is_array($line) || ($line['ordinal'] ?? null) !== $index + 1
                || !is_string($line['uuid_line'] ?? null)) {
                throw SifException::conflict('Shared installment commercial line order is untrusted');
            }
            $uuid = strtolower($line['uuid_line']);
            if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid)
                || isset($remaining[$uuid])) {
                throw SifException::conflict('Repeated or invalid shared commercial UUID');
            }
            $net = $this->cents($line['net_amount'] ?? null);
            $covered = $this->cents($line['covered_before'] ?? null);
            if (($net<=0&&($line['native_closed']??false)!==true) || $covered > $net) {
                throw SifException::conflict('Commercial line has invalid previous fiscal coverage');
            }
            $available = $net - $covered;
            $totalAvailable += $available;
            $remaining[$uuid] = [
                'capacity' => $available, 'cents' => 0, 'remainder' => 0, 'ordinal' => $index,
            ];
        }
        if ($requested > $totalAvailable) {
            throw SifException::conflict('New shared invoice exceeds unbilled commercial capacity');
        }

        $allocated = 0;
        foreach ($remaining as &$share) {
            // PHP 64-bit safe: both operands are capped to 7 integral EUR
            // digits, and the required amount is bounded by total available.
            $numerator = $requested * $share['capacity'];
            $share['cents'] = intdiv($numerator, $totalAvailable);
            $share['remainder'] = $numerator % $totalAvailable;
            $allocated += $share['cents'];
        }
        unset($share);

        $left = $requested - $allocated;
        $ranked = array_keys($remaining);
        usort($ranked, static function (string $a, string $b) use ($remaining): int {
            return ($remaining[$b]['remainder'] <=> $remaining[$a]['remainder'])
                ?: ($remaining[$a]['ordinal'] <=> $remaining[$b]['ordinal']);
        });
        if ($left >= count($ranked)) {
            throw SifException::conflict('Shared cents distribution has an impossible remainder');
        }
        for ($i = 0; $i < $left; ++$i) {
            ++$remaining[$ranked[$i]]['cents'];
        }

        $out = [];
        $sum = 0;
        foreach ($remaining as $uuid => $share) {
            if ($share['cents'] > $share['capacity']) {
                throw SifException::conflict('Shared cent distribution exceeds one commercial line');
            }
            $sum += $share['cents'];
            $out[$uuid] = $this->money($share['cents']);
        }
        if ($sum !== $requested) {
            throw SifException::conflict('Shared commercial shares do not conserve invoice money');
        }
        return $out;
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared installment amount must have exact supported cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
