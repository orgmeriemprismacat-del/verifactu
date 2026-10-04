<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualRectificationPayloadBuilder
{
    public function forOriginalInvoice(array $invoice, array $input, ?array $originalAeat = null): array
    {
        if (array_key_exists('aeat_desglose', $input)
            || array_key_exists('aeat_fields', $input)
            || array_key_exists('aeat_header', $input)
        ) {
            throw SifException::validation(
                'Native AEAT rectification fields are not accepted; provide normalized fiscal data'
            );
        }

        $amount = $this->amount($this->required($input, ['amount', 'import'], 'rectification amount'));
        $reason = strtoupper($this->requiredString($input, ['reason', 'motiu'], 'rectification reason'));
        $mode = $this->mode($this->requiredString($input, ['mode', 'mode_rectificacio'], 'rectification mode'));
        $numVisible = $this->requiredString($invoice, ['NUM_VISIBLE'], 'original invoice number');
        $sourceId = (int) ($invoice['ID'] ?? 0);
        $tax = $this->taxData($invoice, $input, $amount, $originalAeat);

        $payload = [
            'idempotency_key' => $this->idempotencyKey($numVisible, $mode, $reason, $amount, $input),
            'series' => 'R',
            'year' => (int) ($input['year'] ?? $invoice['ANY_FACT'] ?? date('Y')),
            'type' => strtoupper($this->optionalString($input, ['type', 'tipus_factura'], 'R1')),
            'source_channel' => 'INTRANET',
            'source_type' => 'RECTIFICATIVA',
            'created_by' => $this->optionalString($input, ['created_by', 'user', 'usuari']),
            'operation_description' => $this->optionalString(
                $input,
                ['operation_description', 'aeat_description', 'concept', 'concepte'],
                'Rectificacio factura ' . $numVisible . ': ' . $reason
            ),
            'billing' => $this->billing($invoice),
            'totals' => [
                'import_base' => $tax['taxable_base'],
                'discount' => '0.00',
                'taxable_base' => $tax['taxable_base'],
                'iva_regim' => $tax['iva_regim'],
                'iva_pct' => $tax['iva_pct'],
                'iva_import' => $tax['iva_import'],
                'total' => $amount,
            ],
            'lines' => [[
                'concept' => $this->optionalString(
                    $input,
                    ['concept', 'concepte'],
                    'Rectificacio factura ' . $numVisible
                ),
                'detail' => $this->optionalString($input, ['detail', 'details', 'detall'], $reason . ' / ' . $mode),
                'quantity' => '1.00',
                'unit_price' => $tax['taxable_base'],
                'base' => $tax['taxable_base'],
                'import_base' => $tax['taxable_base'],
                'discount_amount' => '0.00',
                'taxable_base' => $tax['taxable_base'],
                'iva_regim' => $tax['iva_regim'],
                'iva_pct' => $tax['iva_pct'],
                'iva_import' => $tax['iva_import'],
                'total' => $amount,
                'source_type' => 'RECTIFICATIVA',
                'source_id' => $sourceId > 0 ? $sourceId : null,
            ]],
            'rectification' => $this->rectificationSnapshot(
                $invoice,
                $originalAeat,
                $mode
            ),
            'relations' => [[
                'source_type' => 'RECTIFICATIVA',
                'source_id' => $sourceId > 0 ? $sourceId : null,
                'relation_type' => 'RECTIFIES',
                'visible_alumne' => 1,
            ]],
        ];

        if ($tax['exemption_reason'] !== null) {
            $payload['totals']['exemption_reason'] = $tax['exemption_reason'];
            $payload['lines'][0]['exemption_reason'] = $tax['exemption_reason'];
        }
        foreach (['tax_code', 'tax_regime_key', 'tax_qualification'] as $field) {
            if ($tax[$field] !== null) {
                $payload['lines'][0][$field] = $tax[$field];
            }
        }

        return $payload;
    }

    private function rectificationSnapshot(
        array $invoice,
        ?array $originalAeat,
        string $mode
    ): array {
        $record = $originalAeat === null ? null : $this->officialOriginalRecord($originalAeat);
        $identity = is_array($record) ? ($record['IDFactura'] ?? null) : null;

        if (is_array($identity)) {
            foreach (['IDEmisorFactura', 'NumSerieFactura', 'FechaExpedicionFactura'] as $field) {
                if (!is_string($identity[$field] ?? null) || trim($identity[$field]) === '') {
                    throw SifException::validation('Original AEAT invoice identity is incomplete');
                }
            }
            $original = [
                'issuer_nif' => strtoupper(trim($identity['IDEmisorFactura'])),
                'number' => trim($identity['NumSerieFactura']),
                'issue_date' => trim($identity['FechaExpedicionFactura']),
            ];
        } else {
            $original = [
                'number' => $this->requiredString($invoice, ['NUM_VISIBLE'], 'original invoice number'),
                'issue_date' => $this->requiredString(
                    $invoice,
                    ['DATA_EMISSIO'],
                    'original invoice issue date'
                ),
            ];
        }

        $snapshot = [
            'mode' => $mode,
            'invoices' => [$original],
        ];

        if ($mode === 'SUBSTITUCIO') {
            if (is_array($record)) {
                $snapshot['original_amounts'] = $this->rectifiedAmounts($invoice, $record);
            } else {
                $snapshot['original_amounts'] = [
                    'taxable_base' => $this->money(
                        $invoice['BASE_IMPOSABLE'] ?? null,
                        'original invoice taxable base'
                    ),
                    'iva_import' => $this->money(
                        $invoice['IVA_IMPORT'] ?? '0.00',
                        'original invoice VAT amount'
                    ),
                ];
            }
        }

        return $snapshot;
    }

    private function officialOriginalRecord(array $originalAeat): array
    {
        if (($originalAeat['type'] ?? null) !== 'RegistroAlta'
            || !is_array($originalAeat['record'] ?? null)
        ) {
            throw SifException::validation('Original invoice has no valid immutable AEAT alta snapshot');
        }

        return $originalAeat['record'];
    }

    private function rectifiedAmounts(array $invoice, array $originalRecord): array
    {
        $details = $this->originalDetails($originalRecord);

        $base = $this->moneyOrNull($invoice['BASE_IMPOSABLE'] ?? null);
        if ($base === null) {
            $base = $this->sumOriginalField($details, 'BaseImponibleOimporteNoSujeto');
        }

        $quota = $this->moneyOrNull($invoice['IVA_IMPORT'] ?? null);
        if ($quota === null) {
            $quota = $this->sumOriginalField($details, 'CuotaRepercutida');
        }

        if ($base === null || $quota === null) {
            throw SifException::validation('Original rectified base and tax quota are required');
        }

        $result = [
            'taxable_base' => $base,
            'iva_import' => $quota,
        ];

        $recargo = $this->sumOriginalField($details, 'CuotaRecargoEquivalencia', false);
        if ($recargo !== null) {
            $result['surcharge_import'] = $recargo;
        }

        return $result;
    }

    private function taxData(array $invoice, array $input, string $total, ?array $originalAeat): array
    {
        $originalDetail = null;
        if ($originalAeat !== null) {
            $record = $this->officialOriginalRecord($originalAeat);
            $details = $this->originalDetails($record);
            if (count($details) !== 1 || !is_array($details[0])) {
                throw SifException::validation(
                    'Original invoice has multiple or missing AEAT tax breakdowns; normalized rectification lines are required'
                );
            }
            $originalDetail = $details[0];
        }

        $explicitRegime = $this->optional($input, ['iva_regim']);
        if ($explicitRegime !== null) {
            $regime = strtoupper(trim((string) $explicitRegime));
        } elseif (is_array($originalDetail)) {
            $qualification = strtoupper(trim((string) ($originalDetail['CalificacionOperacion'] ?? '')));
            if (isset($originalDetail['OperacionExenta'])) {
                $regime = 'EXEMPT';
            } elseif (in_array($qualification, ['N1', 'N2'], true)) {
                $regime = 'NOT_SUBJECT';
            } elseif (in_array($qualification, ['S1', 'S2'], true)) {
                $regime = 'TAXABLE';
            } else {
                $regime = strtoupper(trim((string) ($invoice['IVA_REGIM'] ?? 'EXEMPT')));
            }
        } else {
            $regime = strtoupper(trim((string) ($invoice['IVA_REGIM'] ?? 'EXEMPT')));
        }
        if ($regime === '') {
            $regime = 'EXEMPT';
        }

        $pctRaw = $this->optional($input, ['iva_pct'])
            ?? ($originalDetail['TipoImpositivo'] ?? null)
            ?? ($invoice['IVA_PCT'] ?? '0.00');
        if (!is_numeric($pctRaw)) {
            throw SifException::validation('Invalid rectification VAT percentage');
        }
        $pct = number_format((float) $pctRaw, 2, '.', '');

        $baseRaw = $this->optional($input, ['taxable_base', 'base_imposable']);
        $vatRaw = $this->optional($input, ['iva_import', 'quota_iva']);

        $base = $baseRaw === null ? null : $this->money($baseRaw, 'rectification taxable base');
        $vat = $vatRaw === null ? null : $this->money($vatRaw, 'rectification VAT amount');

        if ($base === null && $vat === null) {
            if (in_array($regime, ['EXEMPT', 'NOT_SUBJECT', 'NON_SUBJECT'], true)
                || abs((float) $pct) < 0.005
            ) {
                $base = $total;
                $vat = '0.00';
            } else {
                $baseFloat = (float) $total / (1 + ((float) $pct / 100));
                $base = number_format($baseFloat, 2, '.', '');
                $vat = number_format((float) $total - (float) $base, 2, '.', '');
            }
        } elseif ($base === null) {
            $base = number_format((float) $total - (float) $vat, 2, '.', '');
        } elseif ($vat === null) {
            $vat = number_format((float) $total - (float) $base, 2, '.', '');
        }

        if ($this->toCents($base) + $this->toCents($vat) !== $this->toCents($total)) {
            throw SifException::validation('Rectification taxable base and VAT do not match total');
        }

        $exemptionReason = $this->optionalString(
            $input,
            ['exemption_reason', 'causa_exempcio']
        ) ?? $this->optionalString(
            $invoice,
            ['CAUSA_EXEMPCIO_NO_SUBJECTA']
        );

        if ($exemptionReason === null && is_array($originalDetail)) {
            $candidate = $originalDetail['OperacionExenta']
                ?? $originalDetail['CalificacionOperacion']
                ?? null;
            if (is_string($candidate)
                && in_array(strtoupper(trim($candidate)), ['E1','E2','E3','E4','E5','E6','E7','E8','N1','N2'], true)
            ) {
                $exemptionReason = strtoupper(trim($candidate));
            }
        }

        $taxQualification = $this->optionalString($input, ['tax_qualification']);
        if ($taxQualification === null && is_array($originalDetail)) {
            $candidate = strtoupper(trim((string) ($originalDetail['CalificacionOperacion'] ?? '')));
            if (in_array($candidate, ['S1', 'S2'], true)) {
                $taxQualification = $candidate;
            }
        }

        return [
            'taxable_base' => $base,
            'iva_import' => $vat,
            'iva_pct' => $pct,
            'iva_regim' => $regime,
            'exemption_reason' => $exemptionReason === null ? null : strtoupper($exemptionReason),
            'tax_code' => $this->optionalString($input, ['tax_code'])
                ?? (is_array($originalDetail) ? ($originalDetail['Impuesto'] ?? null) : null),
            'tax_regime_key' => $this->optionalString($input, ['tax_regime_key'])
                ?? (is_array($originalDetail) ? ($originalDetail['ClaveRegimen'] ?? null) : null),
            'tax_qualification' => $taxQualification === null ? null : strtoupper($taxQualification),
        ];
    }

    private function originalDetails(array $record): array
    {
        $details = $record['Desglose']['DetalleDesglose'] ?? [];
        if (!is_array($details) || $details === []) {
            return [];
        }

        return array_is_list($details) ? $details : [$details];
    }

    private function sumOriginalField(array $details, string $field, bool $zeroWhenMissing = true): ?string
    {
        $found = false;
        $cents = 0;

        foreach ($details as $detail) {
            if (!is_array($detail) || !array_key_exists($field, $detail)) {
                continue;
            }
            if (!is_numeric($detail[$field])) {
                throw SifException::validation('Invalid original AEAT rectification amount');
            }
            $found = true;
            $cents += $this->toCents($detail[$field]);
        }

        if (!$found) {
            return $zeroWhenMissing ? '0.00' : null;
        }

        return $this->fromCents($cents);
    }

    private function billing(array $invoice): array
    {
        return [
            'name' => $this->requiredString($invoice, ['BILLING_NOM_RAO'], 'billing name'),
            'nif' => $this->requiredString($invoice, ['BILLING_NIF_CIF'], 'billing NIF'),
            'address' => $invoice['BILLING_ADRECA'] ?? null,
            'cp' => $invoice['BILLING_CP'] ?? null,
            'city' => $invoice['BILLING_POBLACIO'] ?? null,
            'province' => $invoice['BILLING_PROVINCIA'] ?? null,
            'country' => $invoice['BILLING_PAIS'] ?? 'ES',
            'email' => $invoice['BILLING_EMAIL'] ?? null,
        ];
    }

    private function idempotencyKey(string $numVisible, string $mode, string $reason, string $amount, array $input): string
    {
        $reference = $this->optionalString($input, ['reference', 'referencia']);
        if ($reference !== null) {
            return 'RECTIFICATIVA|REF:' . $this->keyPart($reference);
        }

        return 'RECTIFICATIVA'
            . '|FACT:' . $this->keyPart($numVisible)
            . '|MODE:' . $this->keyPart($mode)
            . '|MOTIU:' . $this->keyPart($reason)
            . '|IMPORT:' . $amount;
    }

    private function mode(string $value): string
    {
        $mode = strtoupper(trim($value));
        if (!in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw SifException::validation('Invalid rectification mode');
        }

        return $mode;
    }

    private function amount(mixed $value): string
    {
        $amount = $this->money($value, 'rectification amount');
        if (abs((float) $amount) < 0.005) {
            throw SifException::validation('Invalid rectification amount');
        }

        return $amount;
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid ' . $label);
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function moneyOrNull(mixed $value): ?string
    {
        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : null;
    }

    private function toCents(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid rectification monetary value');
        }

        return (int) round((float) $value * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function fromCents(int $value): string
    {
        return number_format($value / 100, 2, '.', '');
    }

    private function requiredString(array $data, array $keys, string $label): string
    {
        $value = $this->required($data, $keys, $label);
        $string = trim((string) $value);
        if ($string === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $string;
    }

    private function required(array $data, array $keys, string $label): mixed
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $value;
    }

    private function optionalString(array $data, array $keys, ?string $default = null): ?string
    {
        $value = $this->optional($data, $keys);
        if ($value === null) {
            return $default;
        }

        $string = trim((string) $value);

        return $string === '' ? $default : $string;
    }

    private function optional(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }
        }

        return null;
    }

    private function keyPart(string $value): string
    {
        $part = trim($value);
        $part = preg_replace('/\s+/', '_', $part);

        if ($part === null || $part === '') {
            return 'NULL';
        }

        return $part;
    }
}
