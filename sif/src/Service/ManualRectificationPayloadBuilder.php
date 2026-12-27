<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class ManualRectificationPayloadBuilder
{
    private FiscalYearResolver $fiscalYears;

    public function __construct(?FiscalYearResolver $fiscalYears = null)
    {
        $this->fiscalYears = $fiscalYears ?? new FiscalYearResolver();
    }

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
        $billing = $this->billing($invoice, $input, $mode, $originalAeat);

        $hasNormalizedLines = array_key_exists('fiscal_lines', $input);
        if ($hasNormalizedLines && (
            !is_array($input['fiscal'] ?? null)
            || $originalAeat === null
            || $this->optionalString($input, ['reference', 'referencia']) === null
            || $this->optionalString($input, ['type', 'tipus_factura']) === null
        )) {
            throw SifException::validation(
                'Explicit fiscal_lines require fiscal totals, immutable original AEAT alta, type and unique reference'
            );
        }

        if ($hasNormalizedLines) {
            $sourceType = strtoupper(trim((string) ($originalAeat['record']['TipoFactura'] ?? '')));
            if ($sourceType !== 'F1') {
                throw SifException::validation(
                    'Normalized fiscal_lines are only supported for a verified F1 original'
                );
            }
        }

        $taxInput = $input;
        $taxInput['iva_regim'] = $totals['iva_regim'];
        $taxInput['iva_pct'] = $totals['iva_pct'];
        $taxInput['taxable_base'] = $totals['taxable_base'];
        $taxInput['iva_import'] = $totals['iva_import'];
        if (array_key_exists('exemption_reason', $totals)) {
            $taxInput['exemption_reason'] = $totals['exemption_reason'];
        }
        $tax = $hasNormalizedLines ? null
            : $this->taxData($invoice, $taxInput, $amount, $originalAeat);
        if($hasNormalizedLines&&$mode==='SUBSTITUCIO'&&$reason==='RECIPIENT_CORRECTION'){
            // Same fiscal total, gross and net: preserve the original line
            // discounts rather than manufacturing a zero-discount tax base.
            $discount=$this->toCents($totals['import_base'])-$this->toCents($totals['taxable_base']);
            if($discount<0)throw SifException::validation('Original recipient-correction discount is inconsistent');
            $totals['discount']=$this->fromCents($discount);
        }
        $normalizedLines = $hasNormalizedLines
            ? (new NormalizedRectificationLinesBuilder())->build(
                $input['fiscal_lines'], $totals, $sourceId, $input['fiscal']
            )
            : null;

        $payload = [
            'idempotency_key' => $this->idempotencyKey($numVisible, $mode, $reason, $amount, $input),
            'series' => 'R',
            'year' => $this->fiscalYears->resolveNewInvoiceYear(
                $input['fiscal_year'] ?? $input['year'] ?? null
            ),
            'type' => strtoupper($this->optionalString($input, ['type', 'tipus_factura'], 'R1')),
            'operation_date' => $this->originalOperationDate($invoice, $originalAeat),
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
            'lines' => $normalizedLines ?? [[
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

        if ($normalizedLines === null) {
            if (($totals['exemption_reason'] ?? null) !== null) {
                $payload['totals']['exemption_reason'] = $totals['exemption_reason'];
                $payload['lines'][0]['exemption_reason'] = $totals['exemption_reason'];
            }

            foreach (['tax_code', 'tax_regime_key', 'tax_qualification'] as $field) {
                if ($tax[$field] !== null) {
                    $payload['lines'][0][$field] = $tax[$field];
                }
            }
        }

        return $payload;
    }

    private function originalOperationDate(array $invoice, ?array $originalAeat): string
    {
        $normalize = static function (mixed $value): string {
            if (!is_string($value) || trim($value) === '') {
                throw SifException::validation('Original operation date is unavailable');
            }
            $value = trim($value);
            foreach (['!d-m-Y','!Y-m-d','!Y-m-d H:i:s','!Y-m-d H:i:s.u'] as $format) {
                $date = \DateTimeImmutable::createFromFormat($format,$value);
                $errors = \DateTimeImmutable::getLastErrors();
                if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                    return $date->format('Y-m-d');
                }
            }
            throw SifException::validation('Original operation date is invalid');
        };
        $stored = $invoice['DATA_OPERACIO'] ?? null;
        if ($originalAeat !== null) {
            $record = $this->officialOriginalRecord($originalAeat);
            // An omitted FechaOperacion on the original represents its issue date.
            // Never substitute the new rectification's date or client input.
            $source = array_key_exists('FechaOperacion',$record)
                ? $record['FechaOperacion'] : ($record['IDFactura']['FechaExpedicionFactura'] ?? null);
            $date = $normalize($source);
            if ($stored !== null && $stored !== '' && $normalize($stored) !== $date) {
                throw SifException::conflict('Stored operation date differs from immutable original AEAT');
            }
            return $date;
        }
        return $normalize($stored !== null && $stored !== '' ? $stored : ($invoice['DATA_EMISSIO'] ?? null));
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

        // An AEAT alta snapshot must describe exactly the SIF invoice being rectified.
        // Mixing the immutable record of another invoice corrupts FacturasRectificadas.
        if (is_array($record)) {
            $invoiceNumber = $this->requiredString($invoice, ['NUM_VISIBLE'], 'original invoice number');
            $invoiceDate = $this->requiredString($invoice, ['DATA_EMISSIO'], 'original invoice issue date');
            try {
                $expectedDate = (new \DateTimeImmutable($invoiceDate))->format('d-m-Y');
            } catch (\Throwable) {
                throw SifException::validation('Original SIF invoice issue date is invalid');
            }
            if ($original['number'] !== $invoiceNumber || $original['issue_date'] !== $expectedDate) {
                throw SifException::validation('Immutable original AEAT identity does not match SIF invoice');
            }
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

        // The immutable AEAT alta is authoritative: never let mutable invoice columns
        // silently override the BaseRectificada/CuotaRectificada reported to AEAT.
        if ($details === []) {
            throw SifException::validation('Original AEAT tax breakdown is missing');
        }
        $base = $this->sumOriginalField($details, 'BaseImponibleOimporteNoSujeto', false);
        $quota = $this->sumOriginalField($details, 'CuotaRepercutida');
        if ($base === null || $quota === null) {
            throw SifException::validation('Original AEAT rectified base and tax quota are required');
        }
        foreach (['BASE_IMPOSABLE' => $base, 'IVA_IMPORT' => $quota] as $column => $officialValue) {
            $storedValue = $this->moneyOrNull($invoice[$column] ?? null);
            if ($storedValue !== null && $storedValue !== $officialValue) {
                throw SifException::validation(
                    'Original SIF fiscal amount does not match immutable AEAT alta: ' . $column
                );
            }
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

    private function billing(array $invoice, array $input, string $mode, ?array $originalAeat = null): array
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

        // Classification comes from the original immutable AEAT choice, never
        // from the postal country or today's client profile. Invoice identity
        // and date are also checked by rectificationSnapshot before returning.
        if ($originalAeat !== null) {
            $record = $this->officialOriginalRecord($originalAeat);
            $recipients = $record['Destinatarios']['IDDestinatario'] ?? null;
            if ($recipients !== null) {
                if (!is_array($recipients) || !array_is_list($recipients)
                    || count($recipients) !== 1 || !is_array($recipients[0])) {
                    throw SifException::validation('Original fiscal recipient is ambiguous');
                }
                $recipient = $recipients[0];
                $hasNif = array_key_exists('NIF', $recipient);
                $hasOther = array_key_exists('IDOtro', $recipient);
                if ($hasNif === $hasOther) {
                    throw SifException::validation('Original fiscal recipient identification is ambiguous');
                }
                if ($hasNif) {
                    if (!is_string($recipient['NIF'])
                        || strtoupper(trim($recipient['NIF'])) !== strtoupper(trim($original['nif']))) {
                        throw SifException::validation('Original fiscal recipient differs from invoice');
                    }
                    $original['id_type'] = 'NIF';
                } else {
                    $other = $recipient['IDOtro'];
                    if (!is_array($other) || !is_string($other['ID'] ?? null)
                        || $other['ID'] !== $original['nif']
                        || !is_string($other['IDType'] ?? null)
                        || !is_string($other['CodigoPais'] ?? null)) {
                        throw SifException::validation('Original foreign recipient differs from invoice');
                    }
                    $original['id_type'] = $other['IDType'];
                    $original['id_country'] = $other['CodigoPais'];
                }
            }
        }

        $correction = $input['billing'] ?? null;
        if ($correction === null) {
            return $this->checkedIdentification($original);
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
            'id_type' => ['id_type'],
            'id_country' => ['id_country'],
        ];

        $result = $original;
        foreach ($aliases as $target => $keys) {
            $value = $this->optional($correction, $keys);
            if ($value === null) {
                continue;
            }

            if (in_array($target, ['id_type', 'id_country'], true) && !is_string($value)) {
                throw SifException::validation('Invalid corrected fiscal identification ' . $target);
            }

            $result[$target] = trim((string) $value);
            if (in_array($target, ['id_type', 'id_country'], true)) {
                $result[$target] = strtoupper($result[$target]);
            }
        }

        if ($result['name'] === '' || $result['nif'] === '') {
            throw SifException::validation('Corrected billing requires name and NIF');
        }
        if (($result['id_type'] ?? null) === 'NIF' && !array_key_exists('id_country', $correction)) {
            unset($result['id_country']);
        }

        return $this->checkedIdentification($result);
    }

    private function checkedIdentification(array $billing): array
    {
        if (array_key_exists('id_type', $billing) || array_key_exists('id_country', $billing)) {
            FiscalRecipientIdentificationBoundary::assertReadyToIssue($billing);
        }
        return $billing;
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
                'iva_pct' => $this->percentage($this->required($explicit, ['iva_pct'], 'rectification IVA percentage')),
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
        $ivaPct = $this->percentage($invoice['IVA_PCT'] ?? '0.00');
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
        if ($this->toCents($amount) === 0) {
            throw SifException::validation('Invalid rectification amount');
        }

        return $amount;
    }

    // DEC-SIF-2026-10-12: validate the original value BEFORE formatting.
    // DecimalAmount also serves non-fiscal callers and accepts floats, so the
    // invoice boundary must explicitly reject them instead of laundering them.
    private function money(mixed $value, string $label = 'rectification monetary value'): string
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid ' . $label . ': exact decimal string or integer required');
        }

        try {
            return DecimalAmount::normalize($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid ' . $label . ': at most two decimal places required');
        }
    }

    private function moneyOrNull(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : $this->money($value);
    }

    private function toCents(mixed $value): int
    {
        return DecimalAmount::cents($this->money($value));
    }

    private function fromCents(int $value): string
    {
        return DecimalAmount::format($value);
    }

    // Percentages are not monetary inputs. Preserve the existing percentage
    // contract; this patch does not apply the monetary decimal limit to rates.
    private function percentage(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid rectification IVA percentage');
        }

        return number_format((float) $value, 2, '.', '');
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

