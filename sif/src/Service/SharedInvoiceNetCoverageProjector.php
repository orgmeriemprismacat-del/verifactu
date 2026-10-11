<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure reconciliation of immutable fiscal product/discount lines into
 * positive NET economic coverage partitions assignable to enrollment funds.
 *
 * Negative discount lines are never given their own enrollment payment.
 * The caller must supply SIF-locked fiscal lines and authoritative paid
 * amounts by product line, with approved discount attribution evidence.
 */
final class SharedInvoiceNetCoverageProjector
{
    /**
     * @param list<array{id:int,id_insc:?int,total:string}> $products Positive fiscal product lines
     * @param list<array{id:int,total:string}> $discountLines Negative fiscal discount lines
     * @param array<int,string> $discountByProduct Product line ID => positive discount attributed
     * @param array<int,string> $paidByProduct Product line ID => confirmed net fund allocations
     * @return list<array{uuid_factura:string,invoice_line_id:int,id_insc:?int,total:string,line_total:string,paid_before:string}>
     */
    public function project(
        string $uuidFactura,
        string $fiscalNetTotal,
        string $invoiceAllocatedBefore,
        array $products,
        array $discountLines,
        array $discountByProduct,
        array $paidByProduct
    ): array {
        if (preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $uuidFactura) !== 1
            || $products === []) {
            throw SifException::validation('Invoice UUID and fiscal product lines required');
        }
        $uuidFactura = strtolower($uuidFactura);
        $fiscalNet = $this->cents($fiscalNetTotal);
        $allocatedBefore = $this->cents($invoiceAllocatedBefore);
        if ($fiscalNet <= 0 || $allocatedBefore > $fiscalNet) {
            throw SifException::conflict('Invalid net fiscal invoice or paid amount');
        }

        $seen = [];
        $gross = 0;
        $discountAttributed = 0;
        $paid = 0;
        $netSum = 0;
        $result = [];
        foreach ($products as $row) {
            if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] <= 0) {
                throw SifException::validation('Invalid frozen product fiscal line');
            }
            $id = $row['id'];
            $insc = $row['id_insc'] ?? null;
            if (isset($seen[$id]) || ($insc !== null && (!is_int($insc) || $insc <= 0))) {
                throw SifException::conflict('Duplicated product line or invalid inscription');
            }
            $seen[$id] = true;
            if (!array_key_exists($id, $paidByProduct)) {
                throw SifException::conflict('Missing reconciled SIF paid amount for product line');
            }
            $lineGross = $this->cents($row['total'] ?? null);
            $lineDiscount = $this->cents($discountByProduct[$id] ?? '0.00');
            $linePaid = $this->cents($paidByProduct[$id]);
            $lineNet = $lineGross - $lineDiscount;
            if ($lineNet <= 0 || $linePaid > $lineNet) {
                throw SifException::conflict('Net product line has negative or exhausted coverage');
            }
            $gross += $lineGross;
            $discountAttributed += $lineDiscount;
            $paid += $linePaid;
            $netSum += $lineNet;
            $result[] = [
                'uuid_factura' => $uuidFactura,
                'invoice_line_id' => $id,
                'id_insc' => $insc,
                'total' => $this->money($lineNet),
                'line_total' => $this->money($lineNet),
                'paid_before' => $this->money($linePaid),
            ];
        }

        $discountTotal = 0;
        foreach ($discountLines as $row) {
            if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] <= 0
                || isset($seen[$row['id']])) {
                throw SifException::conflict('Duplicated fiscal discount line');
            }
            $seen[$row['id']] = true;
            $raw = $row['total'] ?? null;
            if (!is_string($raw) || !str_starts_with($raw, '-')) {
                throw SifException::validation('Fiscal discount must be an explicit negative line');
            }
            $value = $this->cents(substr($raw, 1));
            if ($value <= 0) {
                throw SifException::validation('Fiscal discount must be positive in absolute value');
            }
            $discountTotal += $value;
        }

        foreach (array_keys($discountByProduct) as $id) {
            if (!isset($seen[$id]) || !in_array($id, array_column($products, 'id'), true)) {
                throw SifException::conflict('Orphan discount attribution');
            }
        }
        foreach (array_keys($paidByProduct) as $id) {
            if (!in_array($id, array_column($products, 'id'), true)) {
                throw SifException::conflict('Orphan paid-line attribution');
            }
        }
        if ($gross - $discountTotal !== $fiscalNet
            || $discountAttributed !== $discountTotal
            || $netSum !== $fiscalNet
            || $paid !== $allocatedBefore) {
            throw SifException::conflict('Fiscal discount, net coverage and SIF paid amounts do not reconcile');
        }

        return $result;
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Expected exact positive/zero EUR decimal');
        }
        [$whole, $part] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
