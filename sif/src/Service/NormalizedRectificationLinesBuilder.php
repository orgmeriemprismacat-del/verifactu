<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Explicit business/tax line contract for mixed-tax and multi-component
 * rectifications. Never accepts native AEAT structures or guesses per-line tax.
 */
final class NormalizedRectificationLinesBuilder
{
    private const FIELDS = [
        'concept', 'detail', 'taxable_base', 'iva_regim', 'iva_pct', 'iva_import',
        'total', 'exemption_reason', 'tax_code', 'tax_regime_key', 'tax_qualification',
        'import_base', 'discount_amount',
    ];
    private const EXEMPTIONS = ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'];
    private const TAXABLE = ['GENERAL', 'TAXABLE', 'VAT', 'SUBJECT'];

    public function build(mixed $input, array $totals, int $sourceInvoiceId, array $rawFiscal): array
    {
        // Guard BEFORE accepting the legacy header normalizer's number_format().
        // Precision must not be rounded from 3+ decimals in a fiscal correction.
        foreach (['import_base', 'taxable_base', 'iva_import', 'total', 'iva_pct'] as $field) {
            $this->money($rawFiscal[$field] ?? null, "raw fiscal header {$field}");
        }
        if (!is_array($input) || !array_is_list($input) || $input === [] || count($input) > 100) {
            throw SifException::validation('Normalized rectification fiscal_lines must be a non-empty list of at most 100 lines');
        }
        $lines = [];
        $sums = ['import_base' => 0, 'discount' => 0, 'taxable_base' => 0, 'iva_import' => 0, 'total' => 0];
        $classifications = [];

        foreach ($input as $index => $item) {
            if (!is_array($item) || array_diff(array_keys($item), self::FIELDS) !== []) {
                throw SifException::validation("Invalid normalized rectification fiscal line {$index}");
            }

            $concept = trim((string) ($item['concept'] ?? ''));
            if ($concept === '' || mb_strlen($concept, 'UTF-8') > 180) {
                throw SifException::validation("Invalid rectification concept on line {$index}");
            }
            $detail = $item['detail'] ?? null;
            if ($detail !== null && !is_string($detail)) {
                throw SifException::validation("Invalid rectification detail on line {$index}");
            }

            $regime = strtoupper(trim((string) ($item['iva_regim'] ?? '')));
            $base = $this->money($item['taxable_base'] ?? null, "line {$index} taxable_base");
            $gross=$base;$discount='0.00';
            if(array_key_exists('import_base',$item)||array_key_exists('discount_amount',$item)){
                $gross=$this->money($item['import_base']??null,"line {$index} gross");
                $discount=$this->money($item['discount_amount']??null,"line {$index} discount");
                if($this->cents($gross)-$this->cents($discount)!==$this->cents($base)
                    ||$this->cents($discount)<0)throw SifException::validation('Original rectification discount differs from taxable base');
            }
            $vat = $this->money($item['iva_import'] ?? null, "line {$index} iva_import");
            $total = $this->money($item['total'] ?? null, "line {$index} total");
            $rate = $this->money($item['iva_pct'] ?? null, "line {$index} iva_pct");
            if ($this->cents($base) + $this->cents($vat) !== $this->cents($total)) {
                throw SifException::validation("Rectification line {$index} base + IVA does not match total");
            }

            $taxCode = $this->twoDigits($item['tax_code'] ?? null, "line {$index} tax_code");
            $regimeKey = $this->twoDigits($item['tax_regime_key'] ?? null, "line {$index} tax_regime_key");
            $exemption = strtoupper(trim((string) ($item['exemption_reason'] ?? '')));
            $qualification = strtoupper(trim((string) ($item['tax_qualification'] ?? '')));

            if ($regime === 'EXEMPT') {
                if (!in_array($exemption, self::EXEMPTIONS, true) || $qualification !== '' ||
                    $rate !== '0.00' || $vat !== '0.00') {
                    throw SifException::validation("Exempt rectification line {$index} requires explicit E1-E8 and zero VAT");
                }
            } elseif (in_array($regime, self::TAXABLE, true)) {
                if ($exemption !== '' || !in_array($qualification, ['S1', 'S2'], true) ||
                    $this->cents($rate) > 10000) {
                    throw SifException::validation("Taxable rectification line {$index} requires explicit S1/S2 and valid VAT");
                }
            } else {
                // N1/N2 and other regimes need a separately audited persistence contract.
                throw SifException::validation("Unsupported normalized IVA regime on rectification line {$index}");
            }

            $line = [
                'concept' => $concept,
                'detail' => $detail,
                'quantity' => '1.00',
                'unit_price' => $gross,
                'base' => $gross,
                'import_base' => $gross,
                'discount_amount' => $discount,
                'taxable_base' => $base,
                'iva_regim' => $regime,
                'iva_pct' => $rate,
                'iva_import' => $vat,
                'total' => $total,
                'source_type' => 'RECTIFICATIVA',
                'source_id' => $sourceInvoiceId > 0 ? $sourceInvoiceId : null,
                'tax_code' => $taxCode,
                'tax_regime_key' => $regimeKey,
            ];
            if ($regime === 'EXEMPT') {
                $line['exemption_reason'] = $exemption;
            } else {
                $line['tax_qualification'] = $qualification;
            }
            $lines[] = $line;
            $sums['import_base'] += $this->cents($gross);
            $sums['discount'] += $this->cents($discount);
            $sums['taxable_base'] += $this->cents($base);
            $sums['iva_import'] += $this->cents($vat);
            $sums['total'] += $this->cents($total);
            $classifications[] = implode('|', [
                $taxCode, $regimeKey, $regime, $rate, $exemption, $qualification,
            ]);
        }

        foreach ($sums as $field => $sum) {
            if ($sum !== $this->cents($this->money($totals[$field] ?? ($field==='discount'?'0.00':null), "header {$field}"))) {
                throw SifException::validation("Normalized rectification lines do not match fiscal header {$field}");
            }
        }

        $headerRegime = strtoupper(trim((string) ($totals['iva_regim'] ?? '')));
        if (count(array_unique($classifications)) > 1) {
            if ($headerRegime !== 'MIXED' || $this->money($totals['iva_pct'] ?? null, 'header iva_pct') !== '0.00' ||
                trim((string) ($totals['exemption_reason'] ?? '')) !== '') {
                throw SifException::validation('Mixed rectification requires MIXED fiscal header without a header exemption');
            }
        } else {
            if ($headerRegime !== $lines[0]['iva_regim'] ||
                ($headerRegime === 'EXEMPT' && strtoupper(trim((string) ($totals['exemption_reason'] ?? ''))) !== $lines[0]['exemption_reason'])) {
                throw SifException::validation('Rectification line fiscal classification disagrees with fiscal header');
            }
        }
        return $lines;
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation("Invalid {$label}: use decimal strings with at most 2 places");
        }
        $raw = (string) $value;
        if (preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation("Invalid {$label}: precision or amount is unsupported");
        }
        $negative = str_starts_with($raw, '-');
        $parts = explode('.', ltrim($raw, '-'), 2);
        $normalized = $parts[0] . '.' . str_pad($parts[1] ?? '', 2, '0');
        return $negative && $normalized !== '0.00' ? '-' . $normalized : $normalized;
    }

    private function cents(string $money): int
    {
        $negative = str_starts_with($money, '-');
        $parts = explode('.', ltrim($money, '-'));
        $total = ((int) $parts[0]) * 100 + (int) ($parts[1] ?? '0');
        return $negative ? -$total : $total;
    }

    private function twoDigits(mixed $value, string $label): string
    {
        if (!is_string($value) || preg_match('/^[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation("Missing or invalid normalized {$label}");
        }
        return $value;
    }
}

