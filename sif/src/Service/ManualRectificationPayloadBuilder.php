<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualRectificationPayloadBuilder
{
    public function forOriginalInvoice(array $invoice, array $input, ?array $originalAeat = null): array
    {
        $reason = strtoupper($this->requiredString($input, ['reason', 'motiu'], 'rectification reason'));
        $mode = $this->mode($this->requiredString($input, ['mode', 'mode_rectificacio'], 'rectification mode'));
        $numVisible = $this->requiredString($invoice, ['NUM_VISIBLE'], 'original invoice number');
        $sourceId = (int) ($invoice['ID'] ?? 0);
        $totals = $this->fiscalTotals($invoice, $input, $originalAeat);
        $amount = $totals['total'];
        $billing = $this->billing($invoice, $input, $mode);

        $payload = [
            'idempotency_key' => $this->idempotencyKey($numVisible, $mode, $reason, $amount, $input),
            'series' => 'R',
            'year' => (int) ($input['year'] ?? $invoice['ANY_FACT'] ?? date('Y')),
            'type' => strtoupper($this->optionalString($input, ['type', 'tipus_factura'], 'R1')),
            'source_channel' => 'INTRANET',
            'created_by' => $this->optionalString($input, ['created_by', 'user', 'usuari']),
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
            'relations' => [[
                'source_type' => 'RECTIFICATIVA',
                'source_id' => $sourceId > 0 ? $sourceId : null,
                'relation_type' => 'RECTIFIES',
                // A fiscal cross-invoice link never grants participant visibility.
                // Student/company visibility is resolved from the original origin relations.
                'visible_alumne' => 0,
            ]],
            'rectification' => [
                'mode' => $mode,
                'reason' => $reason,
                'original_invoice_uuid' => (string) ($invoice['UUID_FACTURA'] ?? ''),
                'original_invoice_number' => $numVisible,
            ],
        ];

        if (($totals['exemption_reason'] ?? null) !== null) {
            $payload['totals']['exemption_reason'] = $totals['exemption_reason'];
            $payload['lines'][0]['exemption_reason'] = $totals['exemption_reason'];
        }

        $hasAeatHeader = array_key_exists('aeat_header', $input);
        $hasAeatFields = array_key_exists('aeat_fields', $input);
        if ($hasAeatHeader !== $hasAeatFields) {
            throw SifException::validation('Incomplete server-side AEAT rectification block');
        }

        if ($hasAeatHeader) {
            if (!is_array($input['aeat_header']) || !is_array($input['aeat_fields'])) {
                throw SifException::validation('Invalid server-side AEAT rectification block');
            }
            $payload['aeat_header'] = $input['aeat_header'];
            $payload['aeat_fields'] = $input['aeat_fields'];
        } elseif ($originalAeat !== null) {
            $payload += $this->officialAeatPayload(
                $invoice,
                $input,
                $originalAeat,
                $mode,
                $reason,
                $numVisible,
                $totals
            );
        }

        return $payload;
    }

    private function officialAeatPayload(
        array $invoice,
        array $input,
        array $originalAeat,
        string $mode,
        string $reason,
        string $numVisible,
        array $tax
    ): array {
        if (($originalAeat['type'] ?? null) !== 'RegistroAlta'
            || !is_array($originalAeat['header'] ?? null)
            || !is_array($originalAeat['record'] ?? null)
        ) {
            throw SifException::validation('Original invoice has no valid immutable AEAT alta snapshot');
        }

        $record = $originalAeat['record'];
        $identity = $record['IDFactura'] ?? null;
        if (!is_array($identity)) {
            throw SifException::validation('Original AEAT invoice identity is missing');
        }

        foreach (['IDEmisorFactura', 'NumSerieFactura', 'FechaExpedicionFactura'] as $field) {
            if (!is_string($identity[$field] ?? null) || trim($identity[$field]) === '') {
                throw SifException::validation('Original AEAT invoice identity is incomplete');
            }
        }

        $fields = $record;
        foreach ([
            'IDVersion',
            'IDFactura',
            'RefExterna',
            'NombreRazonEmisor',
            'Subsanacion',
            'RechazoPrevio',
            'TipoFactura',
            'TipoRectificativa',
            'FacturasRectificadas',
            'FacturasSustituidas',
            'ImporteRectificacion',
            'DescripcionOperacion',
            'Destinatarios',
            'Desglose',
            'CuotaTotal',
            'ImporteTotal',
            'Encadenamiento',
            'FechaHoraHusoGenRegistro',
            'TipoHuella',
            'Huella',
        ] as $field) {
            unset($fields[$field]);
        }

        $fields['TipoRectificativa'] = $mode === 'SUBSTITUCIO' ? 'S' : 'I';
        $fields['FacturasRectificadas'] = [
            'IDFacturaRectificada' => [[
                'IDEmisorFactura' => trim($identity['IDEmisorFactura']),
                'NumSerieFactura' => trim($identity['NumSerieFactura']),
                'FechaExpedicionFactura' => trim($identity['FechaExpedicionFactura']),
            ]],
        ];

        if ($mode === 'SUBSTITUCIO') {
            $fields['ImporteRectificacion'] = $this->rectifiedAmounts($invoice, $record);
        }

        $fields['DescripcionOperacion'] = $this->aeatDescription($input, $reason, $numVisible);
        $fields['Desglose'] = $this->aeatDesglose($input, $record, $tax);

        return [
            'aeat_fields' => $fields,
            'aeat_header' => $originalAeat['header'],
        ];
    }

    private function aeatDesglose(array $input, array $originalRecord, array $tax): array
    {
        if (array_key_exists('aeat_desglose', $input)) {
            if (!is_array($input['aeat_desglose'])
                || !is_array($input['aeat_desglose']['DetalleDesglose'] ?? null)
                || $input['aeat_desglose']['DetalleDesglose'] === []
            ) {
                throw SifException::validation('Invalid explicit AEAT rectification breakdown');
            }

            return $input['aeat_desglose'];
        }

        $details = $this->originalDetails($originalRecord);
        if (count($details) !== 1) {
            throw SifException::validation(
                'Original invoice has multiple or missing AEAT tax breakdowns; aeat_desglose is required'
            );
        }

        $original = $details[0];
        if (!is_array($original)) {
            throw SifException::validation('Invalid original AEAT tax breakdown');
        }

        if (array_key_exists('BaseImponibleACoste', $original)
            || array_key_exists('TipoRecargoEquivalencia', $original)
            || array_key_exists('CuotaRecargoEquivalencia', $original)
        ) {
            throw SifException::validation(
                'Original AEAT tax breakdown requires explicit aeat_desglose for rectification'
            );
        }

        $detail = [];
        foreach ([
            'Impuesto',
            'ClaveRegimen',
            'CalificacionOperacion',
            'OperacionExenta',
            'TipoImpositivo',
        ] as $field) {
            if (array_key_exists($field, $original)) {
                $detail[$field] = $original[$field];
            }
        }

        $detail['BaseImponibleOimporteNoSujeto'] = $tax['taxable_base'];

        if (array_key_exists('CuotaRepercutida', $original)) {
            $detail['CuotaRepercutida'] = $tax['iva_import'];
        }

        return ['DetalleDesglose' => [$detail]];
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
            'BaseRectificada' => $base,
            'CuotaRectificada' => $quota,
        ];

        $recargo = $this->sumOriginalField($details, 'CuotaRecargoEquivalencia', false);
        if ($recargo !== null) {
            $result['CuotaRecargoRectificado'] = $recargo;
        }

        return $result;
    }

    private function taxData(array $invoice, array $input, string $total, ?array $originalAeat): array
    {
        $regime = strtoupper(trim((string) (
            $this->optional($input, ['iva_regim']) ?? ($invoice['IVA_REGIM'] ?? 'EXEMPT')
        )));
        if ($regime === '') {
            $regime = 'EXEMPT';
        }

        $pctRaw = $this->optional($input, ['iva_pct']) ?? ($invoice['IVA_PCT'] ?? '0.00');
        if (!is_numeric($pctRaw)) {
            throw SifException::validation('Invalid rectification VAT percentage');
        }
        $pct = number_format((float) $pctRaw, 2, '.', '');

        $baseRaw = $this->optional($input, ['taxable_base', 'base_imposable']);
        $vatRaw = $this->optional($input, ['iva_import', 'quota_iva']);

        $base = $baseRaw === null ? null : $this->money($baseRaw, 'rectification taxable base');
        $vat = $vatRaw === null ? null : $this->money($vatRaw, 'rectification VAT amount');

        if ($base === null && $vat === null) {
            if ($regime === 'EXEMPT' || abs((float) $pct) < 0.005) {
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

        if ($exemptionReason === null && $originalAeat !== null) {
            $details = $this->originalDetails((array) ($originalAeat['record'] ?? []));
            if (count($details) === 1 && is_array($details[0])) {
                $candidate = $details[0]['OperacionExenta'] ?? null;
                if (is_string($candidate) && trim($candidate) !== '') {
                    $exemptionReason = strtoupper(trim($candidate));
                }
            }
        }

        return [
            'taxable_base' => $base,
            'iva_import' => $vat,
            'iva_pct' => $pct,
            'iva_regim' => $regime,
            'exemption_reason' => $exemptionReason === null ? null : strtoupper($exemptionReason),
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

    private function aeatDescription(array $input, string $reason, string $numVisible): string
    {
        $description = $this->optionalString(
            $input,
            ['aeat_description', 'concept', 'concepte'],
            'Rectificacio factura ' . $numVisible . ': ' . $reason
        );

        if ($description === null || mb_strlen($description, 'UTF-8') > 500) {
            throw SifException::validation('Invalid AEAT rectification description');
        }

        return $description;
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
            if (abs((float) $totals['total']) < 0.005) {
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

    private function money(mixed $value, string $label = 'rectification monetary value'): string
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
