<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Receipt priority on the COMPLETE locked commercial obligation, including
 * enrollments still lacking ANY issued invoice.
 *
 * Check after fiscal materialization, before CHARGE. A route which pays
 * a later issued invoice before an earlier unbilled enrollment fails closed
 * instead of silently redefining the agreed enrollment order.
 */
final class SharedOrderedReceiptCommercialGuard
{
    /**
     * @param list<array<string,mixed>> $commercialLines  From locked installment coverage
     * @param list<array<string,mixed>> $fiscalRows       Original funds per invoice line
     * @param list<array<string,mixed>> $attributions     Planned new CHARGE lots
     */
    public function assertConsistent(
        array $commercialLines,
        array $fiscalRows,
        array $attributions,
        string $receiptAmount
    ): void {
        $remaining = $this->cents($receiptAmount);
        if ($remaining <= 0 || $commercialLines === [] || $fiscalRows === []
            || $attributions === []) {
            throw SifException::conflict('Ordered commercial receipt lacks complete locked coverage');
        }

        $caps = [];
        $uuidSet = [];
        $index = 0;
        foreach ($commercialLines as $row) {
            ++$index;
            $id = $row['id_insc'] ?? null;
            $uuid = strtolower((string) ($row['uuid_line'] ?? ''));
            if (!is_int($id) || $id <= 0
                || ($row['ordinal'] ?? null) !== $index
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1
                || isset($uuidSet[$uuid])) {
                throw SifException::conflict('Untrusted commercial-line order or enrollment identity');
            }
            $uuidSet[$uuid] = true;
            $net = $this->cents($row['net_amount'] ?? null);
            if (($net<=0&&($row['native_closed']??false)!==true)) {
                throw SifException::conflict('Invalid commercial net enrolled capacity');
            }
            $caps[$id] = ($caps[$id] ?? 0) + $net;
        }

        $paid = [];
        foreach ($fiscalRows as $row) {
            $id = $row['id_insc'] ?? null;
            if (!is_int($id) || $id <= 0 || !isset($caps[$id])) {
                throw SifException::conflict('Locked fiscal line is foreign to commercial enrollment');
            }
            $paid[$id] = ($paid[$id] ?? 0)
                + $this->cents($row['paid_before'] ?? null);
        }
        $expected = [];
        ksort($caps, SORT_NUMERIC);
        foreach ($caps as $id => $net) {
            $previous = $paid[$id] ?? 0;
            if ($previous > $net) {
                throw SifException::conflict('Confirmed enrollment money exceeds commercial net');
            }
            $allocation = min($net - $previous, $remaining);
            if ($allocation > 0) {
                $expected[$id] = $allocation;
                $remaining -= $allocation;
            }
        }
        if ($remaining !== 0) {
            throw SifException::conflict('Receipt exceeds full commercial enrollment obligation');
        }

        $actual = [];
        foreach ($attributions as $row) {
            $id = $row['id_insc'] ?? null;
            if (!is_int($id) || $id <= 0 || !isset($caps[$id])) {
                throw SifException::conflict('New fund attribution has foreign commercial enrollment');
            }
            $value = $this->cents($row['amount'] ?? null);
            if ($value <= 0) {
                throw SifException::conflict('New enrollment fund attribution must be positive');
            }
            $actual[$id] = ($actual[$id] ?? 0) + $value;
        }
        ksort($actual, SORT_NUMERIC);
        if ($actual !== $expected) {
            throw SifException::conflict(
                'Mixed receipt routes money past an earlier unbilled or unpaid enrollment'
            );
        }
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared commercial money requires exact decimal cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
