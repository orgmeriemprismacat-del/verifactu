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

        $totals = $this->fiscalTotals($invoice, $input, $originalAeat);
        $amount = $totals['total'];
        $reason = strtoupper($this->requiredString($input, ['reason', 'motiu'], 'rectification reason'));
        $mode = $this->mode($this->requiredString($input, ['mode', 'mode_rectificacio'], 'rectification mode'));
        $numVisible = $this->requiredString($invoice, ['NUM_VISIBLE'], 'original invoice number');
        $sourceId = (int) ($invoice['ID'] ?? 0);
        $billing = $this->billing($invoice, $input, $mode);

        $taxInput = $input;
        $taxInput['iva_regim'] = $totals['iva_regim'];
        $taxInput['iva_pct'] = $totals['iva_pct'];
        $taxInput['taxable_base'] = $totals['taxable_base'];
        $taxInput['iva_import'] = $totals['iva_import'];
        if (array_key_exists('exemption_reason', $totals)) {
            $taxInput['exemption_reason'] = $totals['exemption_reason'];
        }
        $tax = $this->taxData($invoice, $taxInput, $amount, $originalAeat);

        $payload = [
            'idempotency_key' => $this->idempotencyKey($numVisible, $mode, $reason, $amount, $input),
            'series' => 'R',
            'type' => strtoupper($this->optionalString($input, ['type', 'tipus_factura'], 'R1')),
            'source_channel' => 'INTRANET',
            'source_type' => 'RECTIFICATIVA',
            'created_by' => $this->optionalString($input, ['created_by', 'user', 'usuari']),
            'operation_description' => $this->optionalString(
                $input,
                ['operation_description', 'aeat_description', 'concept', 'concepte'],
                'Rectificacio factura ' . $numVisible . ': ' . $reason
            ),
            'billing' => $billing,
            'totals' => $totals,
            'lines' => [[
                'concept' => $this->optionalString(
                    $input,
                    ['concept', 'concepte'],
                    'Rectificacio factura ' . $numVisible
                ),
                'detail' => $this->optionalString($input, ['detail', 'details', 'detall'], $reason . ' / ' . $mode),
                'quantity' => '1.00',
                'unit_price' => $totals['import_base'],
                'base' => $totals['import_base'],
                'import_base' => $totals['import_base'],
                'discount_amount' => '0.00',
                'taxable_base' => $totals['taxable_base'],
                'iva_regim' => $totals['iva_regim'],
                'iva_pct' => $totals['iva_pct'],
                'iva_import' => $totals['iva_import'],
                'total' => $totals['total'],
                'source_type' => 'RECTIFICATIVA',
                'source_id' => $sourceId > 0 ? $sourceId : null,
            ]],
            'rectification' => $this->rectificationSnapshot(
                $invoice,
                $originalAeat,
                $mode,
                $reason
            ),
            'relations' => [[
                'source_type' => 'RECTIFICATIVA',
                'source_id' => $sourceId > 0 ? $sourceId : null,
                'relation_type' => 'RECTIFIES',
                // A fiscal cross-invoice link never grants participant visibility.
                // Student/company visibility is resolved from the original origin relations.
                'visible_alumne' => 0,
            ]],
        ];

        if (($totals['exemption_reason'] ?? null) !== null) {
            $payload['totals']['exemption_reason'] = $totals['exemption_reason'];
            $payload['lines'][0]['exemption_reason'] = $totals['exemption_reason'];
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
        string $mode,
        string $reason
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
            'reason' => $reason,
            'original_invoice_uuid' => (string) ($invoice['UUID_FACTURA'] ?? ''),
            'original_invoice_number' => $this->requiredString(
                $invoice,
                ['NUM_VISIBLE'],
                'original invoice number'
            ),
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
        $pct = $this->money($pctRaw, 'rectification VAT percentage');

        $baseRaw = $this->optional($input, ['taxable_base', 'base_imposable']);
        $vatRaw = $this->optional($input, ['iva_import', 'quota_iva']);

        $base = $baseRaw === null ? null : $this->money($baseRaw, 'rectification taxable base');
        $vat = $vatRaw === null ? null : $this->money($vatRaw, 'rectification VAT amount');

        if ($base === null && $vat === null) {
            if (in_array($regime, ['EXEMPT', 'NOT_SUBJECT', 'NON_SUBJECT'], true)
                || $this->toCents($pct) === 0
            ) {
                $base = $total;
                $vat = '0.00';
            } else {
                $totalCents = $this->toCents($total);
                $pctBasisPoints = $this->toCents($pct);
                $denominator = 10000 + $pctBasisPoints;
                if ($denominator <= 0) {
                    throw SifException::validation('Invalid rectification VAT percentage');
                }

                $baseCents = $this->roundedDivide(
                    $totalCents * 10000,
                    $denominator
                );
                $base = $this->fromCents($baseCents);
                $vat = $this->fromCents($totalCents - $baseCents);
            }
        } elseif ($base === null) {
            $base = $this->fromCents(
                $this->toCents($total) - $this->toCents($vat)
            );
        } elseif ($vat === null) {
            $vat = $this->fromCents(
                $this->toCents($total) - $this->toCents($base)
            );
        }

        if ($this->toCents($base) + $this->toCents($vat) !== $this->toCents($total)) {
            throw SifException::validation('Rectification taxable base and VAT do not match total');
        }

        $exemptionReason = null;
        if (in_array($regime, ['EXEMPT', 'NOT_SUBJECT', 'NON_SUBJECT'], true)) {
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

    private function billing(array $invoice, array $input, string $mode): array
    {
        $original = [
            'name' => $this->requiredString($invoice, ['BILLING_NOM_RAO'], 'billing name'),
            'nif' => $this->requiredString($invoice, ['BILLING_NIF_CIF'], 'billing NIF'),
            'address' => $invoice['BILLING_ADRECA'] ?? null,
            'cp' => $invoice['BILLING_CP'] ?? null,
            'city' => $invoice['BILLING_POBLACIO'] ?? null,
            'province' => $invoice['BILLING_PROVINCIA'] ?? null,
            'country' => $invoice['BILLING_PAIS'] ?? 'ES',
            'email' => $invoice['BILLING_EMAIL'] ?? null,
        ];

        $correction = $input['billing'] ?? null;
        if ($correction === null) {
            return $original;
        }
        if (!is_array($correction)) {
            throw SifException::validation('Invalid rectification billing block');
        }
        if ($mode !== 'SUBSTITUCIO') {
            throw SifException::validation('Billing data can only be corrected in SUBSTITUCIO mode');
        }

        $aliases = [
            'name' => ['name', 'nom_rao', 'billing_name'],
            'nif' => ['nif', 'nif_cif', 'billing_nif'],
            'address' => ['address', 'adreca'],
            'cp' => ['cp', 'postal_code'],
            'city' => ['city', 'poblacio'],
            'province' => ['province', 'provincia'],
            'country' => ['country', 'pais'],
            'email' => ['email', 'correu'],
        ];

        $result = $original;
        foreach ($aliases as $target => $keys) {
            $value = $this->optional($correction, $keys);
            if ($value === null) {
                continue;
            }

            $result[$target] = trim((string) $value);
        }

        if ($result['name'] === '' || $result['nif'] === '') {
            throw SifException::validation('Corrected billing requires name and NIF');
        }

        return $result;
    }

    private function fiscalTotals(array $invoice, array $input, ?array $originalAeat = null): array
    {
        $explicit = $input['fiscal'] ?? null;
        if ($explicit !== null) {
            if (!is_array($explicit)) {
                throw SifException::validation('Invalid rectification fiscal block');
            }

            $totals = [
                'import_base' => $this->money($this->required($explicit, ['import_base'], 'rectification fiscal import_base')),
                'discount' => '0.00',
                'taxable_base' => $this->money($this->required($explicit, ['taxable_base'], 'rectification fiscal taxable_base')),
                'iva_regim' => strtoupper($this->requiredString($explicit, ['iva_regim'], 'rectification IVA regime')),
                'iva_pct' => $this->money($this->required($explicit, ['iva_pct'], 'rectification IVA percentage')),
                'iva_import' => $this->money($this->required($explicit, ['iva_import'], 'rectification IVA amount')),
                'total' => $this->money($this->required($explicit, ['total'], 'rectification fiscal total')),
            ];

            $exemptionReason = $this->optionalString($explicit, ['exemption_reason', 'causa_exempcio_no_subjecta']);
            if ($exemptionReason !== null) {
                $totals['exemption_reason'] = strtoupper($exemptionReason);
            }

            $this->assertFiscalConsistency($totals);
            if ($this->toCents($totals['total']) === 0) {
                throw SifException::validation('Invalid rectification amount');
            }

            $requestedAmount = $this->optional($input, ['amount', 'import']);
            if ($requestedAmount !== null && $this->money($requestedAmount) !== $totals['total']) {
                throw SifException::validation('Rectification amount does not match fiscal total');
            }

            return $totals;
        }

        $amount = $this->amount($this->required($input, ['amount', 'import'], 'rectification amount'));
        $ivaRegim = strtoupper(trim((string) ($invoice['IVA_REGIM'] ?? 'EXEMPT')));
        $ivaPct = $this->money($invoice['IVA_PCT'] ?? '0.00');
        $ivaImport = $this->money($invoice['IVA_IMPORT'] ?? '0.00');

        if ($ivaRegim !== 'EXEMPT' || $ivaPct !== '0.00' || $ivaImport !== '0.00') {
            throw SifException::validation(
                'Taxed rectification requires an explicit fiscal block; amount alone is ambiguous'
            );
        }

        $totals = [
            'import_base' => $amount,
            'discount' => '0.00',
            'taxable_base' => $amount,
            'iva_regim' => $ivaRegim,
            'iva_pct' => $ivaPct,
            'iva_import' => '0.00',
            'total' => $amount,
        ];

        $exemptionReason = $this->optionalString(
            $invoice,
            ['CAUSA_EXEMPCIO_NO_SUBJECTA']
        );

        if ($exemptionReason === null && $originalAeat !== null) {
            $details = $this->originalDetails((array) ($originalAeat['record'] ?? []));
            if (count($details) === 1 && is_array($details[0])) {
                $candidate = $details[0]['OperacionExenta'] ?? null;
                if (is_string($candidate) && trim($candidate) !== '') {
                    $exemptionReason = strtoupper(trim($candidate));
                }
            }
        }

        if ($exemptionReason !== null) {
            $totals['exemption_reason'] = strtoupper($exemptionReason);
        }

        return $totals;
    }

    private function assertFiscalConsistency(array $totals): void
    {
        $base = $this->toCents($totals['taxable_base']);
        $tax = $this->toCents($totals['iva_import']);
        $total = $this->toCents($totals['total']);

        if (abs(($base + $tax) - $total) > 1) {
            throw SifException::validation('Rectification fiscal total is inconsistent with taxable base and IVA');
        }

        if ($totals['iva_regim'] === 'EXEMPT') {
            if ($totals['iva_pct'] !== '0.00' || $totals['iva_import'] !== '0.00') {
                throw SifException::validation('EXEMPT rectification cannot carry IVA percentage or amount');
            }
        }
    }

    private function idempotencyKey(string $numVisible, string $mode, string $reason, string $amount, array $input): string
    {
        $reference = $this->optionalString($input, ['reference', 'referencia']);
        if ($reference !== null) {
            return $this->boundedIdempotencyKey(
                'RECTIFICATIVA|REF:' . $this->keyPart($reference)
            );
        }

        return $this->boundedIdempotencyKey(
            'RECTIFICATIVA'
                . '|FACT:' . $this->keyPart($numVisible)
                . '|MODE:' . $this->keyPart($mode)
                . '|MOTIU:' . $this->keyPart($reason)
                . '|IMPORT:' . $amount
        );
    }

    private function boundedIdempotencyKey(string $candidate): string
    {
        if (strlen($candidate) <= 100) {
            return $candidate;
        }

        return 'RECTIFICATIVA|SHA256:' . hash('sha256', $candidate);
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
        if ($this->toCents($amount) === 0) {
            throw SifException::validation('Invalid rectification amount');
        }

        return $amount;
    }

    private function money(mixed $value, string $label = 'rectification monetary value'): string
    {
        return $this->fromCents($this->decimalToCents($value, $label));
    }

    private function moneyOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return $this->money($value);
        } catch (SifException) {
            return null;
        }
    }

    private function toCents(mixed $value): int
    {
        return $this->decimalToCents($value, 'rectification monetary value');
    }

    private function decimalToCents(mixed $value, string $label): int
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw SifException::validation('Invalid ' . $label);
        }

        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^([+-]?)(\\d{1,10})(?:\\.(\\d{1,2}))?$/D', $text, $match) !== 1) {
            throw SifException::validation('Invalid ' . $label);
        }

        $whole = (int) $match[2];
        $decimals = str_pad((string) ($match[3] ?? ''), 2, '0');
        $cents = ($whole * 100) + (int) substr($decimals, 0, 2);

        return ($match[1] ?? '') === '-' ? -$cents : $cents;
    }

    private function fromCents(int $value): string
    {
        $negative = $value < 0;
        $absolute = abs($value);
        $formatted = intdiv($absolute, 100)
            . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        if ($absolute === 0) {
            return $formatted;
        }

        return ($negative ? '-' : '') . $formatted;
    }

    private function roundedDivide(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw SifException::validation('Invalid rectification fiscal divisor');
        }

        $negative = $numerator < 0;
        $absolute = abs($numerator);
        $quotient = intdiv($absolute + intdiv($denominator, 2), $denominator);

        return $negative ? -$quotient : $quotient;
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
