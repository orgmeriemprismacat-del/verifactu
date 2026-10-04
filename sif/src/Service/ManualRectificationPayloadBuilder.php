<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualRectificationPayloadBuilder
{
    public function forOriginalInvoice(array $invoice, array $input, ?array $originalAeat = null): array
    {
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
            'created_by' => $this->optionalString($input, ['created_by', 'user', 'usuari']),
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

        if ($originalAeat !== null) {
            $payload += $this->officialAeatPayload(
                $invoice,
                $input,
                $originalAeat,
                $mode,
                $reason,
                $numVisible,
                $tax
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
