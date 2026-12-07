<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-016: materialize the accepted GRUP price and its discount per enrollment.
 *
 * The commercial stager must run FIRST on the original one-net-line-per-member
 * payload. Only the invoice issuer receives these expanded fiscal rows.
 * A negative discount row has no enrollment origin or operation-line UUID.
 */
final class GroupInvoiceDiscountLineSplitter
{
    public function split(array $payload): array
    {
        if (($payload['source_type'] ?? null) !== 'GRUP'
            || !is_array($payload['lines'] ?? null)
            || !array_is_list($payload['lines'])
            || $payload['lines'] === []
            || !is_array($payload['totals'] ?? null)) {
            throw SifException::validation('GRUP fiscal split requires original participant lines');
        }

        $splitter = new InvoiceDiscountLineSplitter();
        $expanded = [];
        $seen = [];
        $gross = $discount = $net = 0;
        foreach ($payload['lines'] as $line) {
            if (!is_array($line) || ($line['source_type'] ?? null) !== 'INSCRIPCIO'
                || !isset($line['source_id'], $line['uuid_operation_line'])
                || preg_match('/^[1-9][0-9]*$/D', (string) $line['source_id']) !== 1
                || trim((string) $line['uuid_operation_line']) === ''
                || isset($seen[(string) $line['source_id']])) {
                throw SifException::conflict('GRUP fiscal split needs one linked line per enrollment');
            }
            $seen[(string) $line['source_id']] = true;

            $base = $this->cents($line['import_base'] ?? null);
            $rebate = $this->cents($line['discount_amount'] ?? null);
            $total = $this->cents($line['total'] ?? null);
            if ($base <= 0 || $rebate < 0 || $total <= 0 || $base - $rebate !== $total) {
                throw SifException::conflict('GRUP original price, discount and net do not reconcile');
            }
            $gross += $base;
            $discount += $rebate;
            $net += $total;

            $single = $splitter->split([
                'lines' => [$line],
                'totals' => [
                    'import_base' => $this->money($base),
                    'discount' => $this->money($rebate),
                    'total' => $this->money($total),
                ],
            ]);
            array_push($expanded, ...$single['lines']);
        }

        if ($gross !== $this->cents($payload['totals']['import_base'] ?? null)
            || $discount !== $this->cents($payload['totals']['discount'] ?? null)
            || $net !== $this->cents($payload['totals']['total'] ?? null)) {
            throw SifException::conflict('GRUP line sums differ from the original fiscal header');
        }
        $payload['lines'] = $expanded;
        // Verify the exact product/discount pairing used later for NET links.
        $this->linkedNetByProductIndex($payload);
        return $payload;
    }

    /**
     * Exact per-enrollment NET amounts, keyed by the positive invoice-row index.
     * Called before persistence; never link a gross course amount as paid NET.
     *
     * @return array<int,string>
     */
    public function linkedNetByProductIndex(array $payload): array
    {
        if (($payload['source_type'] ?? null) !== 'GRUP'
            || !is_array($payload['lines'] ?? null)
            || !array_is_list($payload['lines'])
            || $payload['lines'] === []) {
            throw SifException::validation('Invalid separated GRUP fiscal lines');
        }
        $nets = [];
        $seen = [];
        $grossSum = $discountSum = 0;
        $pendingIndex = null;

        foreach ($payload['lines'] as $index => $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid GRUP fiscal row');
            }
            if (($row['source_type'] ?? null) === 'INSCRIPCIO') {
                $sourceId = $row['source_id'] ?? null;
                $uuid = trim((string) ($row['uuid_operation_line'] ?? ''));
                $amount = $this->cents($row['total'] ?? null);
                if ((!is_int($sourceId) && !is_string($sourceId))
                    || preg_match('/^[1-9][0-9]*$/D', (string) $sourceId) !== 1
                    || isset($seen[(string) $sourceId])
                    || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', strtolower($uuid)) !== 1
                    || $amount <= 0 || (string) ($row['quantity'] ?? '') !== '1.00'
                    || $this->cents($row['import_base'] ?? null) !== $amount
                    || $this->cents($row['base'] ?? null) !== $amount
                    || $this->cents($row['taxable_base'] ?? null) !== $amount
                    || $this->cents($row['unit_price'] ?? null) !== $amount
                    || $this->cents($row['discount_amount'] ?? null) !== 0) {
                    throw SifException::conflict('GRUP product fiscal row is not a linked gross enrollment');
                }
                $seen[(string) $sourceId] = true;
                $pendingIndex = $index;
                $nets[$index] = $amount;
                $grossSum += $amount;
                continue;
            }

            // One negative, unattributed discount immediately after its course.
            // The next course may have no discount, but never two for one member.
            $reduction = $this->signedCents($row['total'] ?? null);
            if ($pendingIndex === null || $reduction >= 0
                || isset($row['source_type']) || isset($row['source_id'])
                || trim((string) ($row['uuid_operation_line'] ?? '')) !== ''
                || (string) ($row['quantity'] ?? '') !== '1.00'
                || $this->cents($row['import_base'] ?? null) !== 0
                || $this->cents($row['base'] ?? null) !== 0
                || $this->cents($row['discount_amount'] ?? null) !== -$reduction
                || $this->signedCents($row['taxable_base'] ?? null) !== $reduction
                || $this->signedCents($row['unit_price'] ?? null) !== $reduction
                || $nets[$pendingIndex] + $reduction <= 0) {
                throw SifException::conflict('GRUP discount is not a valid one-member negative fiscal row');
            }
            $nets[$pendingIndex] += $reduction;
            $discountSum -= $reduction;
            $pendingIndex = null;
        }

        $netSum = array_sum($nets);
        if ($nets === [] || $netSum <= 0
            || $grossSum !== $this->cents($payload['totals']['import_base'] ?? null)
            || $discountSum !== $this->cents($payload['totals']['discount'] ?? null)
            || $netSum !== $this->cents($payload['totals']['total'] ?? null)
            || $netSum !== $this->cents($payload['totals']['taxable_base'] ?? null)
            || $grossSum - $discountSum !== $netSum) {
            throw SifException::conflict('GRUP separated rows and fiscal totals do not reconcile');
        }
        return array_map(fn (int $cents): string => $this->money($cents), $nets);
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('GRUP amount must be an exact positive-decimal string');
        }
        [$whole, $fraction] = explode('.', $value, 2);
        return (int) $whole * 100 + (int) $fraction;
    }

    private function signedCents(mixed $value): int
    {
        if (!is_string($value) || !str_starts_with($value, '-')) {
            throw SifException::validation('GRUP adjustment must be negative');
        }
        return -$this->cents(substr($value, 1));
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
