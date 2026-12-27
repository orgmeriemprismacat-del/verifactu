<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Exact-cent receipt priority across ALL locked invoice lines (old + new).
 *
 * Post-invoice guarded check, not a substitute for the pre-issuance fiscal
 * route or verified commercial-line materialization. Prevents paying a later
 * enrollment when an earlier materialized enrollment still has a balance.
 */
final class SharedOrderedReceiptAttributionGuard
{
    /**
     * @param list<array<string,mixed>> $frozenCoverage
     * @param list<array<string,mixed>> $attributions
     */
    public function assertConsistent(
        array $frozenCoverage, array $attributions, string $receiptAmount
    ): void {
        $pending = $this->cents($receiptAmount);
        if ($pending <= 0 || $frozenCoverage === [] || $attributions === []) {
            throw SifException::conflict('Ordered mixed receipt lacks positive frozen coverage');
        }
        $rows = [];
        $seen = [];
        foreach ($frozenCoverage as $row) {
            $uuid = strtolower((string) ($row['uuid_factura'] ?? ''));
            $line = $row['invoice_line_id'] ?? null;
            $insc = $row['id_insc'] ?? null;
            if (!is_int($line) || $line <= 0 || !is_int($insc) || $insc <= 0
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1) {
                throw SifException::conflict('Ordered receipt has an invalid frozen fiscal source');
            }
            $key = $uuid . '|' . $line . '|' . $insc;
            if (isset($seen[$key])) {
                throw SifException::conflict('Ordered receipt has duplicate frozen fiscal coverage');
            }
            $seen[$key] = true;
            $total = $this->cents($row['total'] ?? null);
            $paid = $this->cents($row['paid_before'] ?? null);
            if (($total<=0&&($row['native_closed']??false)!==true) || $paid > $total) {
                throw SifException::conflict('Ordered receipt fiscal line has corrupt previous coverage');
            }
            $rows[] = [
                'key' => $key, 'id_insc' => $insc,
                'invoice_line_id' => $line, 'uuid_factura' => $uuid,
                'due' => $total - $paid,
            ];
        }
        usort($rows, static fn (array $a, array $b): int =>
            ($a['id_insc'] <=> $b['id_insc'])
            ?: ($a['invoice_line_id'] <=> $b['invoice_line_id'])
            ?: strcmp($a['uuid_factura'], $b['uuid_factura'])
        );
        $expected = [];
        foreach ($rows as $row) {
            $part = min($pending, $row['due']);
            if ($part > 0) {
                $expected[$row['key']] = $part;
                $pending -= $part;
            }
        }
        if ($pending !== 0) {
            throw SifException::conflict('Ordered mixed receipt exceeds locked fiscal balances');
        }

        $actual = [];
        foreach ($attributions as $row) {
            $uuid = strtolower((string) ($row['uuid_factura'] ?? ''));
            $line = $row['invoice_line_id'] ?? null;
            $insc = $row['id_insc'] ?? null;
            if (!is_int($line) || $line <= 0 || !is_int($insc) || $insc <= 0) {
                throw SifException::conflict('Ordered mixed receipt has an invalid attribution identity');
            }
            $key = $uuid . '|' . $line . '|' . $insc;
            if (!isset($seen[$key]) || isset($actual[$key])) {
                throw SifException::conflict('Ordered mixed receipt has foreign or duplicated attribution');
            }
            $amount = $this->cents($row['amount'] ?? null);
            if ($amount <= 0) {
                throw SifException::conflict('Ordered mixed receipt cannot attribute zero funds');
            }
            $actual[$key] = $amount;
        }
        ksort($expected, SORT_STRING);
        ksort($actual, SORT_STRING);
        if ($actual !== $expected) {
            throw SifException::conflict(
                'Mixed PACK/GRUP fund assignment skips an earlier pending enrollment'
            );
        }
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Ordered mixed receipt requires exact decimal cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
