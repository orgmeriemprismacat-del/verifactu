<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoicePayloadBuilder
{
    private ?string $expectedIssuerNif;

    public function __construct(
        ?string $expectedIssuerNif = null,
        private bool $requireIssuer = false
    ) {
        $expectedIssuerNif = strtoupper(trim((string) ($expectedIssuerNif ?? '')));
        $this->expectedIssuerNif = $expectedIssuerNif === '' ? null : $expectedIssuerNif;

        if ($this->requireIssuer && $this->expectedIssuerNif === null) {
            throw new \InvalidArgumentException(
                'Historical single-issuer policy requires an expected issuer NIF'
            );
        }
    }

    public function build(array $input): array
    {
        $this->assertCriticalAliasesConsistent($input);

        $numVisible = strtoupper($this->requiredString(
            $input,
            ['num_visible', 'num_factura'],
            'historical invoice visible number'
        ));
        $this->assertMaxLength($numVisible, 30, 'historical invoice visible number');
        $parsed = $this->parseVisibleNumber($numVisible);

        $payload = $input;
        $payload['num_visible'] = $numVisible;
        $payload['series'] = strtoupper($this->optionalString($input, ['series', 'tipus_serie'], $parsed['series']));
        $this->assertHistoricalSeries($payload['series']);
        $year = $this->optional($input, ['year', 'any_fact']);
        $payload['year'] = $year === null
            ? $parsed['year']
            : $this->positiveInteger($year, 'historical invoice year', 9999);
        $numSeq = $this->optional($input, ['num_seq', 'numero', 'num']);
        $payload['num_seq'] = $numSeq === null
            ? $parsed['num_seq']
            : $this->positiveInteger($numSeq, 'historical invoice sequence', 2147483647);
        $this->assertVisibleNumberConsistency($payload, $parsed);

        $explicitType = $this->optionalString($input, ['type', 'tipus_factura']);
        if ($explicitType === null && $payload['series'] === 'R') {
            throw SifException::validation(
                'Historical rectifying invoice requires explicit type R1-R5'
            );
        }
        $payload['type'] = strtoupper($explicitType ?? 'F1');
        $this->assertInvoiceType($payload['type']);
        $this->assertSeriesTypeConsistency($payload['series'], $payload['type']);
        $payload['idempotency_key'] = $this->idempotencyKey($input, $numVisible);
        $this->assertMaxLength($payload['idempotency_key'], 100, 'historical invoice idempotency key');
        $payload['source_channel'] = 'MIGRACIO';
        $payload['source_type'] = 'HISTORIC_WEB_FACTURES';
        $payload['created_by'] = $this->optionalString($input, ['created_by', 'user', 'usuari'], 'historic-migration');
        $this->assertMaxLength($payload['created_by'], 80, 'historical invoice created_by');
        $payload['invoice_status'] = 'HISTORICAL';
        $payload['aeat_status'] = 'NO_VERIFACTU';
        $payload['payment_status'] = strtoupper(
            $this->optionalString($input, ['payment_status', 'estat_cobrament'], 'UNKNOWN')
        );
        $this->assertPaymentStatus($payload['payment_status']);
        $payload['legacy_e_fact'] = $this->optionalFlag(
            $input,
            ['legacy_e_fact', 'e_fact', 'E_FACT'],
            0,
            'historical invoice E_FACT'
        );
        $payload['emesa_abans_cobrament'] = $payload['legacy_e_fact'];
        $payload['issue_date'] = $this->normalizeDate(
            $this->requiredString($input, ['issue_date', 'data_emissio'], 'historical invoice issue date'),
            'historical invoice issue date'
        );
        $this->assertIssueYearConsistency($payload['year'], $payload['issue_date']);
        $operationDate = $this->optionalString($input, ['operation_date', 'data_operacio']);
        $payload['operation_date'] = $operationDate === null
            ? null
            : $this->normalizeDate($operationDate, 'historical invoice operation date');
        $paymentDate = $this->optionalString($input, ['payment_date', 'data_pagament']);
        $payload['payment_date'] = $paymentDate === null
            ? null
            : $this->normalizeDate($paymentDate, 'historical invoice payment date');
        $payload['issuer'] = $this->issuer($input);
        $this->assertIssuerPolicy($payload['issuer']);
        $payload['operation_description'] = $this->optionalString(
            $input,
            ['operation_description', 'descripcio_operacio']
        );
        $payload['billing'] = $this->billing($input);
        $payload['totals'] = $this->totals($input);
        $payload['lines'] = $this->lines($input);
        $this->assertTotalsMatchLines($payload['totals'], $payload['lines']);
        $payload['relations'] = $this->relations($input);
        $payload['legacy_id'] = $this->historicalLegacyId($payload['relations']);

        $declaredLegacyId = $this->optionalPositiveInt(
            $input,
            ['legacy_id', 'source_id', 'id_factura_web']
        );
        if ($declaredLegacyId !== null && $declaredLegacyId !== $payload['legacy_id']) {
            throw SifException::validation(
                'Conflicting historical invoice legacy source aliases'
            );
        }

        $historicalRelatedInvoice = $this->historicalRelatedInvoice(
            $payload['relations']
        );
        $declaredRelatedInvoice = $this->optionalPositiveInt(
            $input,
            ['factura_relacionada']
        );
        if ($declaredRelatedInvoice !== null
            && $declaredRelatedInvoice !== $historicalRelatedInvoice
        ) {
            throw SifException::validation(
                'Conflicting historical invoice related-invoice lineage'
            );
        }
        if ($payload['series'] === 'R' && $historicalRelatedInvoice === null) {
            throw SifException::validation(
                'Historical rectifying invoice requires legacy related invoice lineage'
            );
        }

        if (array_key_exists('document', $input) && $input['document'] !== null) {
            if (!is_array($input['document'])) {
                throw SifException::validation('Invalid historical invoice document');
            }

            $payload['document'] = $this->document($input['document']);
        }

        return $payload;
    }

    private function parseVisibleNumber(string $numVisible): array
    {
        if (preg_match('/^([A-Z])(\d{4})\/0*(\d+)$/', strtoupper($numVisible), $matches) !== 1) {
            throw SifException::validation('Invalid historical invoice visible number');
        }

        $year = (int) $matches[2];
        $numSeq = (int) $matches[3];
        if ($year <= 0 || $numSeq <= 0) {
            throw SifException::validation('Invalid historical invoice year or sequence');
        }

        return [
            'series' => $matches[1],
            'year' => $year,
            'num_seq' => $numSeq,
        ];
    }

    private function assertVisibleNumberConsistency(array $payload, array $parsed): void
    {
        if ($payload['series'] !== $parsed['series']
            || $payload['year'] !== $parsed['year']
            || $payload['num_seq'] !== $parsed['num_seq']
        ) {
            throw SifException::validation('Historical invoice number components do not match num_visible');
        }
    }

    private function idempotencyKey(array $input, string $numVisible): string
    {
        $explicit = $this->optionalString($input, ['idempotency_key']);
        if ($explicit !== null) {
            return $explicit;
        }

        return 'HISTORIC|FACT:' . $this->keyPart($numVisible);
    }

    private function lines(array $input): array
    {
        $lines = $this->requiredArray($input, ['lines'], 'historical invoice lines');
        if ($lines === []) {
            throw SifException::validation('Historical invoice requires at least one line');
        }

        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation("Invalid historical invoice line {$index}");
            }

            $concept = $this->requiredString($line, ['concept'], "historical invoice line {$index} concept");
            $this->assertMaxLength($concept, 180, "historical invoice line {$index} concept");
            $line['concept'] = $concept;

            foreach ([
                'discount_origin' => 30,
                'discount_mode' => 30,
                'discount_code' => 80,
                'discount_text' => 180,
                'discount_internal_reason' => 255,
            ] as $field => $maxLength) {
                $value = $this->optionalString($line, [$field]);
                if ($value !== null) {
                    $this->assertMaxLength(
                        $value,
                        $maxLength,
                        "historical invoice line {$index} {$field}"
                    );
                }
                $line[$field] = $value;
            }

            $sourceType = $this->optionalString($line, ['source_type']);
            if ($sourceType !== null) {
                $sourceType = strtoupper($sourceType);
                $this->assertMaxLength(
                    $sourceType,
                    30,
                    "historical invoice line {$index} source type"
                );
            }
            $line['source_type'] = $sourceType;
            $line['source_id'] = $this->optionalPositiveInt($line, ['source_id']);
            $line['discount_id'] = $this->optionalPositiveInt($line, ['discount_id']);
            $line['quantity'] = $this->decimal(
                $line['quantity'] ?? null,
                "historical invoice line {$index} quantity"
            );
            $line['unit_price'] = $this->decimal(
                $line['unit_price'] ?? null,
                "historical invoice line {$index} unit price"
            );

            $base = $line['import_base'] ?? $line['base'] ?? null;
            $line['import_base'] = $this->decimal(
                $base,
                "historical invoice line {$index} import base"
            );
            $line['base'] = $line['import_base'];
            $line['discount_amount'] = $this->decimal(
                $line['discount_amount'] ?? '0.00',
                "historical invoice line {$index} discount amount"
            );
            if (array_key_exists('discount_pct', $line)
                && $line['discount_pct'] !== null
                && $line['discount_pct'] !== ''
            ) {
                $line['discount_pct'] = $this->decimal(
                    $line['discount_pct'],
                    "historical invoice line {$index} discount pct",
                    5
                );
            }

            $taxableBase = $line['taxable_base'] ?? $line['base'] ?? null;
            $line['taxable_base'] = $this->decimal(
                $taxableBase,
                "historical invoice line {$index} taxable base"
            );
            $line['total'] = $this->decimal(
                $line['total'] ?? null,
                "historical invoice line {$index} total"
            );
            $line = $this->normalizeFiscalBlock($line);
            $this->assertLineArithmetic($line, $index);
            $lines[$index] = $line;
        }

        return $lines;
    }

    private function billing(array $input): array
    {
        $billing = $this->requiredArray($input, ['billing'], 'historical invoice billing');
        $name = $this->requiredString($billing, ['name'], 'historical invoice billing name');
        $nif = $this->requiredString($billing, ['nif'], 'historical invoice billing nif');
        $nif = strtoupper($nif);
        $this->assertMaxLength($name, 180, 'historical invoice billing name');
        $this->assertMaxLength($nif, 20, 'historical invoice billing nif');
        $billing['name'] = $name;
        $billing['nif'] = $nif;

        foreach ([
            'address' => 180,
            'cp' => 10,
            'city' => 120,
            'province' => 120,
            'email' => 180,
        ] as $field => $maxLength) {
            $value = $this->optionalString($billing, [$field]);
            if ($value !== null) {
                $this->assertMaxLength(
                    $value,
                    $maxLength,
                    "historical invoice billing {$field}"
                );
            }
            $billing[$field] = $value;
        }

        if (isset($billing['country']) && trim((string) $billing['country']) !== '') {
            $country = strtoupper(trim((string) $billing['country']));
            if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
                throw SifException::validation('Invalid historical invoice billing country');
            }
            $billing['country'] = $country;
        }

        return $billing;
    }

    private function totals(array $input): array
    {
        $totals = $this->requiredArray($input, ['totals'], 'historical invoice totals');
        foreach (['import_base', 'taxable_base', 'total'] as $field) {
            $totals[$field] = $this->decimal(
                $totals[$field] ?? null,
                "historical invoice total {$field}"
            );
        }

        $totals['discount'] = $this->decimal(
            $totals['discount'] ?? '0.00',
            'historical invoice total discount'
        );

        return $this->normalizeFiscalBlock($totals);
    }

    private function issuer(array $input): ?array
    {
        $issuer = $this->optional($input, ['issuer']);
        if ($issuer !== null) {
            if (!is_array($issuer)) {
                throw SifException::validation('Invalid historical invoice issuer');
            }

            $nif = strtoupper($this->requiredString($issuer, ['nif'], 'historical invoice issuer nif'));
            $name = $this->optionalString($issuer, ['name']);

            $topNif = $this->optionalString($input, ['issuer_nif', 'emissor_nif']);
            $topName = $this->optionalString($input, ['issuer_name', 'emissor_nom']);
            if ($topNif !== null && strtoupper($topNif) !== $nif) {
                throw SifException::validation(
                    'Conflicting historical invoice issuer NIF aliases'
                );
            }
            if ($topName !== null && $name !== null && $topName !== $name) {
                throw SifException::validation(
                    'Conflicting historical invoice issuer name aliases'
                );
            }

            $this->assertMaxLength($nif, 20, 'historical invoice issuer nif');
            if ($name !== null) {
                $this->assertMaxLength($name, 180, 'historical invoice issuer name');
            }

            return ['nif' => $nif, 'name' => $name];
        }

        $nif = $this->optionalString($input, ['issuer_nif', 'emissor_nif']);
        $nif = $nif === null ? null : strtoupper($nif);
        $name = $this->optionalString($input, ['issuer_name', 'emissor_nom']);
        if ($nif === null && $name === null) {
            return null;
        }
        if ($nif === null) {
            throw SifException::validation('Missing historical invoice issuer nif');
        }

        $this->assertMaxLength($nif, 20, 'historical invoice issuer nif');
        if ($name !== null) {
            $this->assertMaxLength($name, 180, 'historical invoice issuer name');
        }

        return ['nif' => $nif, 'name' => $name];
    }

    private function assertIssuerPolicy(?array $issuer): void
    {
        if ($issuer === null) {
            if ($this->requireIssuer) {
                throw SifException::validation(
                    'Historical invoice requires explicit issuer NIF in single-issuer mode'
                );
            }
            return;
        }

        if ($this->expectedIssuerNif === null) {
            return;
        }

        $requested = strtoupper(trim((string) ($issuer['nif'] ?? '')));
        if ($requested !== $this->expectedIssuerNif) {
            throw SifException::conflict(
                'Historical invoice issuer does not match the configured single issuer'
            );
        }
    }

    private function normalizeFiscalBlock(array $block): array
    {
        $block['iva_regim'] = strtoupper(trim((string) (
            $block['iva_regim'] ?? 'EXEMPT'
        )));
        if ($block['iva_regim'] === '') {
            $block['iva_regim'] = 'EXEMPT';
        }
        $this->assertMaxLength(
            $block['iva_regim'],
            20,
            'historical invoice iva regime'
        );
        $block['iva_pct'] = $this->decimal(
            $block['iva_pct'] ?? '0.00',
            'historical invoice iva pct',
            5
        );
        $block['iva_import'] = $this->decimal(
            $block['iva_import'] ?? '0.00',
            'historical invoice iva import'
        );

        $inversion = $this->optional($block, ['inversion_subjecte_passiu', 'inversio_subjecte_passiu']);
        if ($inversion !== null && !in_array($inversion, [0, 1, '0', '1', false, true], true)) {
            throw SifException::validation('Invalid historical reverse-charge flag');
        }
        $block['inversion_subjecte_passiu'] = $inversion === null ? 0 : ((int) (bool) $inversion);

        $block['exemption_reason'] = $this->optionalString(
            $block,
            ['exemption_reason', 'causa_exempcio_no_subjecta']
        );
        if ($block['exemption_reason'] !== null) {
            $block['exemption_reason'] = strtoupper($block['exemption_reason']);
            if (!in_array($block['exemption_reason'], ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'], true)) {
                throw SifException::validation('Invalid historical invoice exemption reason');
            }
            if (strtoupper(trim((string) ($block['iva_regim'] ?? ''))) !== 'EXEMPT') {
                throw SifException::validation('Historical exemption reason requires EXEMPT IVA regime');
            }
        }

        foreach ([
            'rec_equivalence_pct' => ['rec_equivalence_pct', 'recarrec_equivalencia_pct'],
            'rec_equivalence_import' => ['rec_equivalence_import', 'recarrec_equivalencia_import'],
        ] as $canonical => $keys) {
            $value = $this->optional($block, $keys);
            if ($value !== null && $value !== '') {
                $block[$canonical] = $this->decimal(
                    $value,
                    "historical invoice {$canonical}",
                    $canonical === 'rec_equivalence_pct' ? 5 : 12
                );
            } else {
                $block[$canonical] = null;
            }
        }

        return $block;
    }

    private function assertLineArithmetic(array $line, int $index): void
    {
        $quantity = (float) $line['quantity'];
        $unitPrice = (float) $line['unit_price'];

        $expectedImportBase = (int) round(
            $quantity * $unitPrice * 100,
            0,
            PHP_ROUND_HALF_UP
        );
        $importBase = $this->toCents($line['import_base']);
        if ($expectedImportBase !== $importBase) {
            throw SifException::validation(
                "Historical invoice line {$index} quantity times unit price does not match import base"
            );
        }

        $discount = $this->toCents($line['discount_amount'] ?? '0.00');
        $taxableBase = $this->toCents($line['taxable_base']);
        if ($importBase - $discount !== $taxableBase) {
            throw SifException::validation(
                "Historical invoice line {$index} import base minus discount does not match taxable base"
            );
        }

        $vat = $this->toCents($line['iva_import'] ?? '0.00');
        $recargo = $this->toCents($line['rec_equivalence_import'] ?? '0.00');
        $total = $this->toCents($line['total']);
        if ($taxableBase + $vat + $recargo !== $total) {
            throw SifException::validation(
                "Historical invoice line {$index} taxable base plus taxes does not match total"
            );
        }
    }

    private function decimal(
        mixed $value,
        string $label,
        int $precision = 12,
        int $scale = 2
    ): string {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation("Invalid {$label}");
        }

        $raw = trim((string) $value);
        if (preg_match('/^-?\\d+(?:\\.\\d{1,' . $scale . '})?$/D', $raw) !== 1) {
            throw SifException::validation(
                "Invalid {$label}: maximum scale is {$scale} decimal places"
            );
        }

        $unsigned = ltrim($raw, '-');
        [$integer, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $integer = ltrim($integer, '0');
        $integerDigits = $integer === '' ? 1 : strlen($integer);
        if ($integerDigits > ($precision - $scale)) {
            throw SifException::validation(
                "Invalid {$label}: exceeds DECIMAL({$precision},{$scale}) range"
            );
        }

        $normalized = number_format((float) $raw, $scale, '.', '');
        if ($normalized === '-' . str_repeat('0', max(1, $precision - $scale))
            || (float) $normalized == 0.0
        ) {
            return number_format(0, $scale, '.', '');
        }

        return $normalized;
    }

    private function assertMaxLength(string $value, int $maxLength, string $label): void
    {
        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            throw SifException::validation("Invalid {$label}: maximum length is {$maxLength}");
        }
    }

    private function assertNumeric(mixed $value, string $label): void
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            throw SifException::validation("Invalid {$label}");
        }
    }

    private function assertIssueYearConsistency(int $year, string $issueDate): void
    {
        $issueYear = (int) substr($issueDate, 0, 4);
        if ($issueYear !== $year) {
            throw SifException::validation(
                'Historical invoice issue date year does not match invoice number year'
            );
        }
    }

    private function assertHistoricalSeries(string $series): void
    {
        if (!in_array($series, ['A', 'R'], true)) {
            throw SifException::validation('Invalid historical invoice series');
        }
    }

    private function assertSeriesTypeConsistency(string $series, string $type): void
    {
        $ordinary = in_array($type, ['F1', 'F2'], true);
        if (($series === 'A') !== $ordinary) {
            throw SifException::validation(
                'Historical invoice series does not match invoice type'
            );
        }
    }

    private function assertTotalsMatchLines(array $totals, array $lines): void
    {
        $sums = [
            'import_base' => 0,
            'discount' => 0,
            'taxable_base' => 0,
            'iva_import' => 0,
            'rec_equivalence_import' => 0,
            'total' => 0,
        ];

        foreach ($lines as $line) {
            $sums['import_base'] += $this->toCents($line['import_base'] ?? $line['base'] ?? null);
            $sums['discount'] += $this->toCents($line['discount_amount'] ?? '0.00');
            $sums['taxable_base'] += $this->toCents($line['taxable_base'] ?? $line['base'] ?? null);
            $sums['iva_import'] += $this->toCents($line['iva_import'] ?? '0.00');
            $sums['rec_equivalence_import'] += $this->toCents(
                $line['rec_equivalence_import'] ?? '0.00'
            );
            $sums['total'] += $this->toCents($line['total'] ?? null);
        }

        $expected = [
            'import_base' => $this->toCents($totals['import_base'] ?? null),
            'discount' => $this->toCents($totals['discount'] ?? '0.00'),
            'taxable_base' => $this->toCents($totals['taxable_base'] ?? null),
            'iva_import' => $this->toCents($totals['iva_import'] ?? '0.00'),
            'rec_equivalence_import' => $this->toCents(
                $totals['rec_equivalence_import'] ?? '0.00'
            ),
            'total' => $this->toCents($totals['total'] ?? null),
        ];

        foreach ($expected as $field => $value) {
            if ($sums[$field] !== $value) {
                throw SifException::validation(
                    "Historical invoice {$field} does not match line totals"
                );
            }
        }
    }

    private function toCents(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid historical invoice monetary value');
        }

        return (int) round((float) $value * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function assertInvoiceType(string $type): void
    {
        if (!in_array(strtoupper($type), ['F1', 'F2', 'R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Invalid historical invoice type');
        }
    }

    private function normalizeDate(string $value, string $label): string
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format($format) === $value
            ) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        throw SifException::validation("Invalid {$label}");
    }

    private function relations(array $input): array
    {
        $relations = $this->optional($input, ['relations']);
        if (is_array($relations) && $relations !== []) {
            foreach ($relations as $index => $relation) {
                if (!is_array($relation)) {
                    throw SifException::validation("Invalid historical invoice relation {$index}");
                }

                $sourceType = strtoupper($this->requiredString(
                    $relation,
                    ['source_type'],
                    "historical invoice relation {$index} source type"
                ));
                $this->assertMaxLength(
                    $sourceType,
                    30,
                    "historical invoice relation {$index} source type"
                );
                $relationType = strtoupper($this->optionalString(
                    $relation,
                    ['relation_type'],
                    'HISTORIC_LINK'
                ));
                $this->assertMaxLength(
                    $relationType,
                    30,
                    "historical invoice relation {$index} relation type"
                );
                $visible = $this->optionalInt($relation, ['visible_alumne']) ?? 0;
                if (!in_array($visible, [0, 1], true)) {
                    throw SifException::validation("Invalid historical invoice relation {$index} visibility");
                }

                $dsOrder = $this->optionalString($relation, ['ds_order']);
                if ($dsOrder !== null) {
                    $this->assertMaxLength(
                        $dsOrder,
                        40,
                        "historical invoice relation {$index} ds_order"
                    );
                }

                $relations[$index]['source_type'] = $sourceType;
                $relations[$index]['relation_type'] = $relationType;
                $relations[$index]['source_id'] = $this->optionalPositiveInt($relation, ['source_id']);
                $relations[$index]['factura_relacionada'] = $this->optionalPositiveInt($relation, ['factura_relacionada']);
                $relations[$index]['idpag'] = $this->optionalPositiveInt($relation, ['idpag']);
                $relations[$index]['ds_order'] = $dsOrder;
                $relations[$index]['visible_alumne'] = $visible;
            }

            return $relations;
        }
        if ($relations !== null && !is_array($relations)) {
            throw SifException::validation('Invalid historical invoice relations');
        }

        return [[
            'source_type' => 'HISTORIC_WEB_FACTURES',
            'source_id' => $this->optionalPositiveInt($input, ['legacy_id', 'source_id', 'id_factura_web']),
            'relation_type' => 'HISTORIC_LINK',
            'factura_relacionada' => $this->optionalPositiveInt($input, ['factura_relacionada']),
            'visible_alumne' => $this->optionalInt($input, ['visible_alumne']) ?? 0,
        ]];
    }

    private function historicalRelatedInvoice(array $relations): ?int
    {
        foreach ($relations as $relation) {
            if (!is_array($relation)
                || strtoupper(trim((string) ($relation['source_type'] ?? '')))
                    !== 'HISTORIC_WEB_FACTURES'
            ) {
                continue;
            }

            $value = $relation['factura_relacionada'] ?? null;
            return is_int($value) && $value > 0 ? $value : null;
        }

        return null;
    }

    private function historicalLegacyId(array $relations): int
    {
        $legacyId = null;
        $matches = 0;

        foreach ($relations as $relation) {
            if (!is_array($relation)
                || strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'HISTORIC_WEB_FACTURES'
            ) {
                continue;
            }

            $matches++;
            $sourceId = $relation['source_id'] ?? null;
            if (!is_int($sourceId) || $sourceId <= 0) {
                throw SifException::validation(
                    'Historical invoice requires a positive HISTORIC_WEB_FACTURES source_id'
                );
            }

            if ($legacyId !== null && $legacyId !== $sourceId) {
                throw SifException::validation(
                    'Historical invoice must reference exactly one legacy web.factures row'
                );
            }
            $legacyId = $sourceId;
        }

        if ($matches !== 1 || $legacyId === null) {
            throw SifException::validation(
                'Historical invoice must contain exactly one HISTORIC_WEB_FACTURES source relation'
            );
        }

        return $legacyId;
    }

    private function document(array $document): array
    {
        $type = strtoupper($this->requiredString($document, ['type', 'tipus'], 'historical document type'));
        $path = $this->requiredString($document, ['path', 'path_fitxer'], 'historical document path');
        $hash = strtolower($this->requiredString($document, ['hash', 'hash_fitxer'], 'historical document hash'));

        if (!in_array($type, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid historical document type');
        }

        if (strlen($path) > 255 || preg_match('/^[0-9a-f]{64}$/', $hash) !== 1) {
            throw SifException::validation('Invalid historical document metadata');
        }

        $status = strtoupper(
            $this->optionalString($document, ['status', 'estat'], 'ARCHIVED')
        );
        if (!in_array($status, ['CREATED', 'READY', 'ARCHIVED'], true)) {
            throw SifException::validation('Invalid historical document status');
        }

        return [
            'type' => $type,
            'path' => $path,
            'hash' => $hash,
            'status' => $status,
        ];
    }

    private function assertCriticalAliasesConsistent(array $input): void
    {
        $this->assertStringAliasesConsistent(
            $input,
            ['num_visible', 'num_factura'],
            'historical invoice visible number',
            true
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['series', 'tipus_serie'],
            'historical invoice series',
            true
        );
        $this->assertIntegerAliasesConsistent(
            $input,
            ['year', 'any_fact'],
            'historical invoice year'
        );
        $this->assertIntegerAliasesConsistent(
            $input,
            ['num_seq', 'numero', 'num'],
            'historical invoice sequence'
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['type', 'tipus_factura'],
            'historical invoice type',
            true
        );
        $this->assertDateAliasesConsistent(
            $input,
            ['issue_date', 'data_emissio'],
            'historical invoice issue date'
        );
        $this->assertDateAliasesConsistent(
            $input,
            ['operation_date', 'data_operacio'],
            'historical invoice operation date'
        );
        $this->assertDateAliasesConsistent(
            $input,
            ['payment_date', 'data_pagament'],
            'historical invoice payment date'
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['payment_status', 'estat_cobrament'],
            'historical invoice payment status',
            true
        );
        $this->assertFlagAliasesConsistent(
            $input,
            ['legacy_e_fact', 'e_fact', 'E_FACT'],
            'historical invoice E_FACT'
        );
        $this->assertIntegerAliasesConsistent(
            $input,
            ['legacy_id', 'source_id', 'id_factura_web'],
            'historical invoice legacy source ID'
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['created_by', 'user', 'usuari'],
            'historical invoice created_by'
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['operation_description', 'descripcio_operacio'],
            'historical invoice operation description'
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['issuer_nif', 'emissor_nif'],
            'historical invoice issuer NIF',
            true
        );
        $this->assertStringAliasesConsistent(
            $input,
            ['issuer_name', 'emissor_nom'],
            'historical invoice issuer name'
        );
    }

    private function assertStringAliasesConsistent(
        array $data,
        array $keys,
        string $label,
        bool $uppercase = false
    ): void {
        $values = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)
                || $data[$key] === null
                || trim((string) $data[$key]) === ''
            ) {
                continue;
            }

            $value = trim((string) $data[$key]);
            if ($uppercase) {
                $value = strtoupper($value);
            }
            $values[$value] = true;
        }

        if (count($values) > 1) {
            throw SifException::validation("Conflicting {$label} aliases");
        }
    }

    private function assertIntegerAliasesConsistent(
        array $data,
        array $keys,
        string $label
    ): void {
        $values = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)
                || $data[$key] === null
                || $data[$key] === ''
            ) {
                continue;
            }

            $value = $this->positiveInteger(
                $data[$key],
                $label,
                $label === 'historical invoice year' ? 9999 : 2147483647
            );
            $values[$value] = true;
        }

        if (count($values) > 1) {
            throw SifException::validation("Conflicting {$label} aliases");
        }
    }

    private function assertDateAliasesConsistent(
        array $data,
        array $keys,
        string $label
    ): void {
        $values = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)
                || $data[$key] === null
                || trim((string) $data[$key]) === ''
            ) {
                continue;
            }

            $values[$this->normalizeDate(trim((string) $data[$key]), $label)] = true;
        }

        if (count($values) > 1) {
            throw SifException::validation("Conflicting {$label} aliases");
        }
    }

    private function assertFlagAliasesConsistent(
        array $data,
        array $keys,
        string $label
    ): void {
        $values = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)
                || $data[$key] === null
                || $data[$key] === ''
            ) {
                continue;
            }

            $value = $data[$key];
            if (!in_array($value, [0, 1, '0', '1', false, true], true)) {
                throw SifException::validation("Invalid {$label}");
            }
            $values[(int) (bool) $value] = true;
        }

        if (count($values) > 1) {
            throw SifException::validation("Conflicting {$label} aliases");
        }
    }

    private function requiredArray(array $data, array $keys, string $label): array
    {
        $value = $this->optional($data, $keys);
        if (!is_array($value)) {
            throw SifException::validation("Missing {$label}");
        }

        return $value;
    }

    private function requiredString(array $data, array $keys, string $label): string
    {
        $value = $this->optionalString($data, $keys);
        if ($value === null) {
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

    private function optionalFlag(
        array $data,
        array $keys,
        int $default,
        string $label
    ): int {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            return $default;
        }

        if (!in_array($value, [0, 1, '0', '1', false, true], true)) {
            throw SifException::validation("Invalid {$label}");
        }

        return (int) (bool) $value;
    }

    private function assertPaymentStatus(string $status): void
    {
        if (!in_array($status, [
            'UNKNOWN',
            'PENDING',
            'PARTIAL',
            'PAID',
            'OVERPAID',
            'PARTIALLY_REFUNDED',
            'REFUNDED',
        ], true)) {
            throw SifException::validation('Invalid historical invoice payment status');
        }
    }

    private function positiveInteger(mixed $value, string $label, int $max): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && preg_match('/^\d+$/D', $value) === 1) {
            $integer = (int) $value;
        } else {
            throw SifException::validation("Invalid {$label}");
        }

        if ($integer <= 0 || $integer > $max) {
            throw SifException::validation("Invalid {$label}");
        }

        return $integer;
    }

    private function optionalPositiveInt(array $data, array $keys): ?int
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            return null;
        }

        return $this->positiveInteger($value, 'historical relation value', 2147483647);
    }

    private function optionalInt(array $data, array $keys): ?int
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\\d+$/D', $value) === 1) {
            return (int) $value;
        }

        throw SifException::validation('Invalid historical relation integer value');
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
