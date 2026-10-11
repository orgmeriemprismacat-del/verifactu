<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure breakdown of NEW, not-yet-invoiced fiscal coverage for a PACK/GROUP.
 *
 * All rows must originate in one frozen and approved commercial price snapshot.
 * "invoiced_before" is fiscal coverage, NOT previous cash received. The new
 * invoice's net portions are supplied by a separately authorized settlement
 * of a confirmed receipt and not inferred from participant totals.
 *
 * Does not choose legal tax treatment, issue an invoice, create CHARGEs,
 * read the browser, or decide which participant has the right to a refund.
 */
final class GroupedInstallmentDiscountAllocationPlanner
{
    /**
     * @param list<array{
     *   id_insc:int,
     *   gross_total:string,
     *   discount_total:string,
     *   net_total:string,
     *   invoiced_before:string,
     *   new_invoice_amount:string
     * }> $participants
     * @return array{
     *   contract_net:string,invoice_net:string,
     *   invoice_gross:string,invoice_discount:string,
     *   participants:list<array<string,int|string>>
     * }
     */
    public function plan(array $participants, string $contractNet, string $newInvoiceAmount): array
    {
        if ($participants === []) {
            throw SifException::validation('Grouped invoice requires frozen participants');
        }

        $contractCents = $this->cents($contractNet);
        $expectedCents = $this->cents($newInvoiceAmount);
        if ($contractCents <= 0 || $expectedCents <= 0 || $expectedCents > $contractCents) {
            throw SifException::conflict('Grouped new invoice total is not a valid commercial amount');
        }

        $allocator = new CourseInstallmentDiscountAllocator();
        $seen = [];
        $contractSum = 0;
        $netSum = 0;
        $baseSum = 0;
        $discountSum = 0;
        $rows = [];

        foreach ($participants as $participant) {
            if (!is_array($participant)) {
                throw SifException::validation('Invalid frozen participant row');
            }
            $idInsc = $participant['id_insc'] ?? null;
            if (!is_int($idInsc) || $idInsc < 1 || isset($seen[$idInsc])) {
                throw SifException::conflict('Grouped invoice requires unique positive participant IDs');
            }
            $seen[$idInsc] = true;

            foreach (['gross_total','discount_total','net_total','invoiced_before','new_invoice_amount'] as $field) {
                if (!isset($participant[$field]) || !is_string($participant[$field])) {
                    throw SifException::validation('Missing exact frozen participant amount: ' . $field);
                }
            }

            $gross = $this->cents($participant['gross_total']);
            $discount = $this->cents($participant['discount_total']);
            $net = $this->cents($participant['net_total']);
            $before = $this->cents($participant['invoiced_before']);
            $new = $this->cents($participant['new_invoice_amount']);

            if ($gross <= 0 || $net <= 0 || $discount > $gross
                || $gross - $discount !== $net || $before > $net
                || $new > $net - $before) {
                throw SifException::conflict('Participant fiscal coverage or approved discount is inconsistent');
            }

            if ($contractSum > $contractCents - $net || $netSum > $expectedCents - $new) {
                throw SifException::conflict('Grouped participants exceed the frozen totals');
            }
            $contractSum += $net;
            $netSum += $new;

            if ($new === 0) {
                continue; // Already-invoiced participants must not be invoiced again.
            }

            $slice = $allocator->allocate(
                $participant['gross_total'],
                $participant['discount_total'],
                $participant['net_total'],
                $participant['invoiced_before'],
                $participant['new_invoice_amount']
            );
            $sliceBase = $this->cents($slice['import_base']);
            $sliceDiscount = $this->cents($slice['discount_amount']);
            if ($sliceBase < $sliceDiscount || $sliceBase - $sliceDiscount !== $new) {
                throw SifException::conflict('Grouped fiscal product and discount slices do not reconcile');
            }

            if ($sliceBase > PHP_INT_MAX - $baseSum
                || $sliceDiscount > PHP_INT_MAX - $discountSum) {
                throw SifException::validation('Grouped cumulative fiscal totals exceed supported range');
            }
            $baseSum += $sliceBase;
            $discountSum += $sliceDiscount;
            $rows[] = [
                'id_insc' => $idInsc,
                'import_base' => $slice['import_base'],
                'discount_amount' => $slice['discount_amount'],
                'total' => $slice['total'],
                'invoiced_before' => $participant['invoiced_before'],
                'invoiced_after' => $this->money($before + $new),
            ];
        }

        if ($contractSum !== $contractCents || $netSum !== $expectedCents
            || $baseSum - $discountSum !== $expectedCents || $rows === []) {
            throw SifException::conflict('Grouped fiscal portions are incomplete or inconsistent');
        }

        usort($rows, static fn (array $a, array $b): int => $a['id_insc'] <=> $b['id_insc']);

        return [
            'contract_net' => $this->money($contractCents),
            'invoice_net' => $this->money($expectedCents),
            'invoice_gross' => $this->money($baseSum),
            'invoice_discount' => $this->money($discountSum),
            'participants' => $rows,
        ];
    }

    private function cents(string $raw): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Grouped fiscal amount must be exact decimal EUR');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
