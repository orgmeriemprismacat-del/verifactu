<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * PURE construction of the NEW (uncovered) part of one PACK/GRUP F1.
 * The caller must supply SIF-locked commercial lines, previous fiscal
 * materializations and a reviewed per-line partition of the new receipt.
 *
 * The manifest's NET linked amounts are deliberately separate from gross
 * positive fiscal lines; InvoiceRepository's legacy one-product discount
 * shortcut MUST NOT be used for multi-product invoices.
 */
final class SharedInstallmentFiscalLineBuilder
{
    /**
     * @param list<array<string,mixed>> $commercialLines
     * Required per row: uuid_line, ordinal, id_insc, recipient_key, description,
     * gross_amount, discount_amount, net_amount, tax_regime, exemption_reason,
     * discount_materialized_before (verified against persisted fiscal rows).
     * If discounted: discount_origin, discount_text (accredited SIF snapshot).
     * @param array<string,string> $fiscalCoveredBefore UUID_LINE => exact net
     * @param array<string,string> $newNetByLine UUID_LINE => new net share
     * @return array{totals:array<string,string>,lines:list<array<string,mixed>>,
     *  net_line_links:list<array{uuid_operation_line:string,id_insc:int,net_amount:string,fiscal_line_index:int}>}
     */
    /**
     * Produce both the exact per-line NET distribution and its fiscal rows
     * from one consistent, already-locked SIF coverage snapshot.
     *
     * @param list<array<string,mixed>> $commercialLines Same as build(), plus
     *   covered_before for each UUID_LINE, verified against immutable links.
     * @return array<string,mixed>
     */
    public function buildFromLockedCoverage(
        array $commercialLines,
        string $uncoveredInvoiceAmount,
        string $recipientKey
    ): array {
        return $this->buildWithLockedCoverage(
            $commercialLines, $uncoveredInvoiceAmount, $recipientKey, false
        );
    }

    /**
     * PACK/GRUP confirmed-receipt mode: invoice only the uncovered receipt
     * amount, assigning fiscal NET coverage in the approved ID_INSC order.
     * This is distinct from the older proportional partition contract.
     */
    public function buildOrderedFromLockedCoverage(
        array $commercialLines,
        string $uncoveredInvoiceAmount,
        string $recipientKey
    ): array {
        return $this->buildWithLockedCoverage(
            $commercialLines, $uncoveredInvoiceAmount, $recipientKey, true
        );
    }

    private function buildWithLockedCoverage(
        array $commercialLines,
        string $uncoveredInvoiceAmount,
        string $recipientKey,
        bool $ordered
    ): array {
        $plannerRows = [];
        $covered = [];
        foreach ($commercialLines as $row) {
            if (!is_array($row) || !is_string($row['uuid_line'] ?? null)
                || !is_string($row['covered_before'] ?? null)) {
                throw SifException::validation('Incomplete locked shared commercial coverage');
            }
            $uuid = strtolower($row['uuid_line']);
            if (isset($covered[$uuid])) {
                throw SifException::conflict('Duplicate locked shared commercial line');
            }
            $covered[$uuid] = $row['covered_before'];
            $plannerRows[] = [
                'uuid_line' => $uuid,
                'ordinal' => $row['ordinal'] ?? null,
                'id_insc' => $row['id_insc'] ?? null,
                'net_amount' => $row['net_amount'] ?? null,
                'covered_before' => $row['covered_before'],
            ];
        }
        $planner = $ordered
            ? new SharedEnrollmentOrderedNetSharePlanner()
            : new SharedInstallmentNetSharePlanner();
        $newNet = $planner->plan($plannerRows, $uncoveredInvoiceAmount);
        $result = $this->build(
            $commercialLines, $covered, $newNet, $uncoveredInvoiceAmount, $recipientKey
        );
        // This mapping must be passed unchanged to the invoice repository's
        // explicit NET materialization path, never regenerated from gross.
        $result['shared_net_line_links'] = $result['net_line_links'];
        return $result;
    }

    public function build(
        array $commercialLines,
        array $fiscalCoveredBefore,
        array $newNetByLine,
        string $uncoveredInvoiceAmount,
        string $recipientKey
    ): array {
        $receipt = $this->cents($uncoveredInvoiceAmount);
        if ($receipt <= 0 || $commercialLines === [] || trim($recipientKey) === '') {
            throw SifException::validation('Shared installment requires a positive fiscal remainder and recipient');
        }

        $lines = [];
        $links = [];
        $seen = [];
        $grossSum = 0;
        $discountSum = 0;
        $netSum = 0;
        $ordinal = 0;

        foreach ($commercialLines as $row) {
            ++$ordinal;
            if (!is_array($row)) {
                throw SifException::validation('Invalid frozen commercial installment line');
            }
            $uuid = strtolower(trim((string) ($row['uuid_line'] ?? '')));
            $idInsc = $row['id_insc'] ?? null;
            $concept = trim((string) ($row['description'] ?? ''));
            if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1
                || isset($seen[$uuid]) || (int) ($row['ordinal'] ?? 0) !== $ordinal
                || !is_int($idInsc) || $idInsc <= 0
                || (string) ($row['recipient_key'] ?? '') !== $recipientKey
                || $concept === ''
                || (string) ($row['tax_regime'] ?? '') !== 'EXEMPT'
                || (string) ($row['exemption_reason'] ?? '') !== 'E1') {
                throw SifException::conflict('Shared commercial line has non-reconciled fiscal scope');
            }
            $seen[$uuid] = true;
            if (!array_key_exists($uuid, $fiscalCoveredBefore)) {
                throw SifException::conflict('Missing immutable previous fiscal coverage for commercial line');
            }

            $gross = $this->cents($row['gross_amount'] ?? null);
            $discount = $this->cents($row['discount_amount'] ?? null);
            $net = $this->cents($row['net_amount'] ?? null);
            $previous = $this->cents($fiscalCoveredBefore[$uuid]);
            $new = $this->cents($newNetByLine[$uuid] ?? '0.00');
            if($net===0&&($row['native_closed']??false)===true){
                if($gross!==$discount||$previous!==0||$new!==0
                    ||$this->cents($row['discount_materialized_before']??null)!==$discount)
                    throw SifException::conflict('Closed UC004 member has nonzero fiscal remainder');
                continue;
            }
            if ($net <= 0 || $gross - $discount !== $net || $previous > $net
                || $new > $net - $previous) {
                throw SifException::conflict('Installment exceeds a frozen net commercial line');
            }
            if ($new === 0) {
                continue;
            }

            // Cumulative floor allocation: earlier and later installments
            // cannot use the same discount cent; the final one closes exactly.
            // Monetary parser caps values so the integer product cannot overflow.
            $previousDiscount = intdiv($discount * $previous, $net);
            // Historic discount materialization is an independent SIF fact,
            // NOT reconstructible merely from the total already invoiced.
            // Fail closed for a legacy fraction with a different apportionment.
            if (!array_key_exists('discount_materialized_before', $row)
                || $this->cents($row['discount_materialized_before']) !== $previousDiscount) {
                throw SifException::conflict(
                    'Prior shared discount attribution is not reconciled with immutable fiscal lines'
                );
            }
            $nextDiscount = intdiv($discount * ($previous + $new), $net);
            $thisDiscount = $nextDiscount - $previousDiscount;
            $thisGross = $new + $thisDiscount;
            $grossSum += $thisGross;
            $discountSum += $thisDiscount;
            $netSum += $new;

            $lineIndex = count($lines);
            $lines[] = [
                'concept' => $concept,
                'detail' => 'Fraccio fiscal del curs o pack/grup',
                'quantity' => '1.00',
                'unit_price' => $this->money($thisGross),
                'base' => $this->money($thisGross),
                'import_base' => $this->money($thisGross),
                'discount_amount' => '0.00',
                'taxable_base' => $this->money($thisGross),
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $this->money($thisGross),
                'source_type' => 'INSCRIPCIO',
                'source_id' => $idInsc,
                'uuid_operation_line' => $uuid,
            ];
            $links[] = [
                'uuid_operation_line' => $uuid,
                'id_insc' => $idInsc,
                'net_amount' => $this->money($new),
                'fiscal_line_index' => $lineIndex,
            ];

            if ($thisDiscount > 0) {
                $origin = trim((string) ($row['discount_origin'] ?? ''));
                $description = trim((string) ($row['discount_text'] ?? ''));
                if ($origin === '' || $description === '' || strlen($origin) > 30
                    || strlen($description) > 165) {
                    throw SifException::conflict('Discount installment requires its frozen commercial provenance');
                }
                $negative = '-' . $this->money($thisDiscount);
                $lines[] = [
                    'concept' => $description,
                    'detail' => 'Descompte: ' . $origin,
                    'quantity' => '1.00',
                    'unit_price' => $negative,
                    'base' => '0.00',
                    'import_base' => '0.00',
                    'discount_origin' => $origin,
                    'discount_mode' => 'AMOUNT',
                    'discount_amount' => $this->money($thisDiscount),
                    'discount_text' => $description,
                    'taxable_base' => $negative,
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => $negative,
                ];
            }
        }

        foreach (array_keys($newNetByLine) as $key) {
            if (!isset($seen[strtolower((string) $key)])) {
                throw SifException::conflict('New invoice allocation references an unrelated commercial line');
            }
        }
        foreach (array_keys($fiscalCoveredBefore) as $key) {
            if (!isset($seen[strtolower((string) $key)])) {
                throw SifException::conflict('Orphan previous fiscal coverage');
            }
        }
        if ($netSum !== $receipt || $grossSum - $discountSum !== $receipt
            || $links === []) {
            throw SifException::conflict('New invoice and reviewed commercial distribution differ');
        }
        return [
            'totals' => [
                'import_base' => $this->money($grossSum),
                'discount' => $this->money($discountSum),
                'taxable_base' => $this->money($receipt),
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $this->money($receipt),
            ],
            'lines' => $lines,
            'net_line_links' => $links,
        ];
    }

    private function cents(mixed $value): int
    {
        // 7 integral digits: (amount cents)^2 stays inside PHP 64-bit range
        // for exact cumulative allocation without floats / BCMath.
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Expected exact EUR cents within safe installment range');
        }
        [$whole, $part] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
