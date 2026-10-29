<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class LegacyCourseInvoicePayloadBuilder
{
    private FiscalYearResolver $fiscalYears;

    public function __construct(?FiscalYearResolver $fiscalYears = null)
    {
        $this->fiscalYears = $fiscalYears ?? new FiscalYearResolver();
    }

    public function build(array $snapshot): array
    {
        $inscription = $this->requiredArray($snapshot, 'inscription');
        $course = $this->requiredArray($snapshot, 'course');
        // Signed intents and recovery jobs may reach this builder without
        // re-reading WEB. Never issue NET-only or forged fiscal lines for a
        // frozen temporal promotion, even if an upstream guard regresses.
        TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot);

        $inscriptionId = (int) $this->required($inscription, ['ID', 'id'], 'inscription.ID');
        if ($inscriptionId <= 0) {
            throw SifException::validation('Invalid inscription.ID');
        }

        $academicYear = (int) $this->required($inscription, ['ANY', 'any', 'year'], 'inscription.ANY');
        if ($academicYear <= 0) {
            throw SifException::validation('Invalid inscription.ANY');
        }
        $fiscalYear = $this->fiscalYears->currentIssueYear();

        $month = $this->month($this->required($inscription, ['MES', 'mes'], 'inscription.MES'));
        $courseCode = $this->requiredString($inscription, ['CURS', 'curs'], 'inscription.CURS');
        $courseTitle = $this->requiredString($course, ['NOM_CURS', 'nom_curs', 'title'], 'course.NOM_CURS');
        $amount = $this->amount($snapshot, $inscription);
        $amounts = $this->lineAmounts($snapshot, $inscription, $amount);

        $payload = [
            'idempotency_key' => 'LEGACY|CURS|INSCRIPCIO:' . $inscriptionId,
            'series' => 'A',
            'year' => $fiscalYear,
            'type' => 'F1',
            'source_channel' => 'REDSYS',
            'created_by' => 'redsys-curs-normal',
            'billing' => isset($snapshot['confirmed_billing'])
                ? $this->confirmedBilling($snapshot['confirmed_billing'])
                : $this->billing($inscription),
            'totals' => $this->totals($amounts),
            'lines' => [
                $this->line(
                    $inscription,
                    $course,
                    $inscriptionId,
                    $academicYear,
                    $month,
                    $courseCode,
                    $courseTitle,
                    $amounts
                ),
            ],
            'relations' => [
                $this->relation($inscription, $inscriptionId),
            ],
        ];

        $operation = $snapshot['operation'] ?? null;
        if (is_array($operation)) {
            $uuidOperation = trim((string) ($operation['uuid'] ?? ''));
            if ($uuidOperation !== '') {
                $payload['uuid_operation'] = $uuidOperation;
            }

            $uuidOperationLine = trim((string) ($operation['line_uuid'] ?? ''));
            if ($uuidOperationLine !== '') {
                $payload['lines'][0]['uuid_operation_line'] = $uuidOperationLine;
            }
        }

        // If a trusted commercial decision contains several cumulative
        // discount components, preserve each as its own negative fiscal line.
        // Never silently collapse independently approved reductions/codes.
        $components = null;
        $discount = $snapshot['discount'] ?? null;
        if (is_array($discount) && isset($discount['components'])) {
            if (!is_array($discount['components'])
                || !is_array($snapshot['payment'] ?? null)
            ) {
                throw SifException::validation('Stacked discounts require a frozen trusted payment snapshot');
            }
            $payment = $snapshot['payment'];
            $contractNet = $payment['contract_total'] ?? $amount;
            $paidBefore = $payment['paid_before'] ?? '0.00';
            if (!isset($payment['contract_total']) && (string) $paidBefore !== '0.00') {
                throw SifException::conflict('Cannot allocate discount components without contract total');
            }
            $components = (new CourseInstallmentDiscountComponentsAllocator())->allocate(
                $discount['components'],
                (string) $contractNet,
                (string) $paidBefore,
                $amount,
                (string) $amounts['discount_amount'],
                (string) ($discount['amount'] ?? '')
            );
        }

        return (new InvoiceDiscountLineSplitter())->split($payload, $components);
    }

    private function confirmedBilling(mixed $billing): array
    {
        if (!is_array($billing)) {
            throw SifException::validation('Invalid frozen UC014 invoice recipient');
        }
        // The original confirmed payload is already validated at signed API intake.
        // Recheck required fields on every fiscal issuance/replay.
        foreach (['name', 'nif', 'address', 'cp', 'city', 'country', 'email'] as $field) {
            if (!is_string($billing[$field] ?? null)
                || trim($billing[$field]) === '') {
                throw SifException::validation('Incomplete frozen UC014 invoice recipient');
            }
        }
        return $billing;
    }

    private function billing(array $inscription): array
    {
        $name = trim($this->requiredString($inscription, ['NOM', 'nom'], 'inscription.NOM')
            . ' '
            . $this->optionalString($inscription, ['COGNOMS', 'cognoms'], ''));

        if ($name === '') {
            throw SifException::validation('Missing billing name');
        }

        return [
            'name' => $name,
            'nif' => $this->requiredString($inscription, ['DNI', 'dni', 'nif'], 'inscription.DNI'),
            'address' => $this->optionalString($inscription, ['ADRECA', 'adreca', 'address']),
            'cp' => $this->optionalString($inscription, ['Codi_Postal', 'CODI_POSTAL', 'cp']),
            'city' => $this->optionalString($inscription, ['Poblacio', 'POBLACIO', 'poblacio', 'city']),
            'province' => $this->optionalString($inscription, ['Provincia', 'PROVINCIA', 'province']),
            'country' => $this->optionalString($inscription, ['Pais', 'PAIS', 'country'], 'ES'),
            'email' => $this->optionalString($inscription, ['CORREU', 'correu', 'email']),
        ];
    }

    private function totals(array $amounts): array
    {
        return [
            'import_base' => $amounts['import_base'],
            'discount' => $amounts['discount_amount'],
            'taxable_base' => $amounts['total'],
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $amounts['total'],
        ];
    }

    private function line(
        array $inscription,
        array $course,
        int $inscriptionId,
        int $year,
        string $month,
        string $courseCode,
        string $courseTitle,
        array $amounts
    ): array {
        $line = [
            'concept' => $this->concept($courseCode, $courseTitle),
            'detail' => $this->detail($inscription, $course, $courseCode, $year, $month, $amounts['total']),
            'quantity' => '1.00',
            'unit_price' => $amounts['import_base'],
            'base' => $amounts['import_base'],
            'import_base' => $amounts['import_base'],
            'discount_amount' => $amounts['discount_amount'],
            'taxable_base' => $amounts['total'],
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $amounts['total'],
            'source_type' => 'INSCRIPCIO',
            'source_id' => $inscriptionId,
        ];

        if ($this->cents($amounts['discount_amount']) > 0) {
            $line = array_replace($line, $this->discountFields($amounts['discount'] ?? []));
        }

        return $line;
    }

    private function relation(array $inscription, int $inscriptionId): array
    {
        $relation = [
            'source_type' => 'INSCRIPCIO',
            'source_id' => $inscriptionId,
            'visible_alumne' => 1,
        ];

        $facturaRelacionada = $this->optional($inscription, ['FACTURA_RELACIONADA', 'factura_relacionada']);
        if ($facturaRelacionada !== null && $facturaRelacionada !== '') {
            $relation['factura_relacionada'] = (int) $facturaRelacionada;
        }

        return $relation;
    }

    private function concept(string $courseCode, string $courseTitle): string
    {
        if (ctype_alpha($courseCode)) {
            return 'Curs ' . $courseTitle;
        }

        return $courseTitle;
    }

    private function detail(
        array $inscription,
        array $course,
        string $courseCode,
        int $year,
        string $month,
        string $amount
    ): string {
        if (ctype_alpha($courseCode)) {
            $detail = 'Convocatoria ' . $month . ' ' . $year;
        } else {
            $startDate = $this->optionalString($course, ['DATAI', 'datai', 'start_date'], $month . ' ' . $year);
            $detail = 'Convocatoria ' . $startDate;
        }

        if ($this->isFractionalPayment($inscription, $amount)) {
            $detail .= '. Pagament fraccionat';
        }

        // E1 in the XML is not a replacement for the explicit legal wording
        // already shown to PrisMa students on exempt-course invoices.
        $detail .= ". Operació exempta d'IVA segons l'article 20.Uno.9 de la Llei 37/1992.";

        return $detail;
    }

    private function amount(array $snapshot, array $inscription): string
    {
        $payment = $snapshot['payment'] ?? [];
        if (!is_array($payment)) {
            throw SifException::validation('Invalid payment snapshot');
        }

        $value = $this->optional($payment, ['amount', 'IMPORT', 'import', 'import_pagament', 'current_amount']);
        if ($value === null || $value === '') {
            $value = $this->optional($snapshot, ['amount', 'import_pagament', 'current_amount']);
        }
        if ($value === null || $value === '') {
            throw SifException::validation('Missing payment.amount');
        }

        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Course receipt amount must be an exact decimal');
        }
        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation(
                'Invalid course payment amount; receipt must have exact cents'
            );
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100
            + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        if ($cents <= 0) {
            throw SifException::validation('Course receipt amount must be positive');
        }

        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function lineAmounts(array $snapshot, array $inscription, string $total): array
    {
        $discount = $this->discountSnapshot($snapshot, $inscription);
        if ($discount === null) {
            return [
                'import_base' => $total,
                'discount_amount' => '0.00',
                'total' => $total,
            ];
        }

        // An installment invoice must contain only this confirmed receipt.
        // The discount in the frozen snapshot belongs to the WHOLE course:
        // calculate this invoice's proportional slice from cumulative receipts.
        // The final installment absorbs only the rounding remainder.
        $payment = $snapshot['payment'] ?? [];
        if (is_array($payment) && isset($payment['contract_total'])) {
            $base = $this->optional($discount, ['base', 'IMPORT_BASE', 'import_base', 'BASE']);
            $reduction = $this->optional($discount, ['amount', 'DESC_IMPORT', 'discount_amount']);
            if ($base === null || $reduction === null || !isset($payment['paid_before'])) {
                throw SifException::conflict('Discounted installment lacks frozen contract and prior receipt amounts');
            }
            $amounts = (new CourseInstallmentDiscountAllocator())->allocate(
                (string) $base,
                (string) $reduction,
                (string) $payment['contract_total'],
                (string) $payment['paid_before'],
                $total
            );
            $amounts['discount'] = $discount;
            return $amounts;
        }

        $discountAmountInput = $this->optional($discount, ['amount', 'DESC_IMPORT', 'discount_amount']);
        $baseInput = $this->optional($discount, ['base', 'IMPORT_BASE', 'import_base', 'BASE']);

        if ($discountAmountInput === null || $discountAmountInput === '') {
            if ($baseInput === null || $baseInput === '') {
                throw SifException::validation('Missing course discount amount');
            }
            $base = $this->positiveMoney($baseInput, 'Invalid course discount base');
            $discountAmount = DecimalAmount::format($this->cents($base) - $this->cents($total));
        } else {
            $discountAmount = $this->money($discountAmountInput);
            $base = $baseInput === null || $baseInput === ''
                ? DecimalAmount::format($this->cents($total) + $this->cents($discountAmount))
                : $this->positiveMoney($baseInput, 'Invalid course discount base');
        }

        $baseCents = $this->cents($base);
        $discountCents = $this->cents($discountAmount);
        $totalCents = $this->cents($total);
        if ($discountCents < 0 || $baseCents < $totalCents) {
            throw SifException::validation('Invalid course discount snapshot');
        }
        if ($baseCents - $discountCents !== $totalCents) {
            throw SifException::validation('Course discount snapshot does not match payment amount');
        }

        return [
            'import_base' => $base,
            'discount_amount' => $discountAmount,
            'total' => $total,
            'discount' => $discount,
        ];
    }

    private function discountSnapshot(array $snapshot, array $inscription): ?array
    {
        $discount = $snapshot['discount'] ?? null;
        if (is_array($discount)) {
            return $discount;
        }

        $base = $this->optional($inscription, ['IMPORT_BASE', 'import_base', 'BASE', 'base', 'PREU_BASE', 'preu_base'])
            ?? $this->optional($snapshot, ['IMPORT_BASE', 'import_base', 'BASE', 'base']);
        $amount = $this->optional($inscription, ['DESC_IMPORT', 'discount_amount', 'DESCOMPTE', 'descompte'])
            ?? $this->optional($snapshot, ['DESC_IMPORT', 'discount_amount', 'DESCOMPTE', 'descompte']);
        $code = $this->optional($inscription, ['DESC_CODI_PROMO', 'CODI_DESCOMPTE', 'PROMO_CODE', 'promo_code'])
            ?? $this->optional($snapshot, ['DESC_CODI_PROMO', 'CODI_DESCOMPTE', 'PROMO_CODE', 'promo_code']);
        $id = $this->optional($inscription, ['DESC_ID', 'discount_id'])
            ?? $this->optional($snapshot, ['DESC_ID', 'discount_id']);
        $pct = $this->optional($inscription, ['DESC_PCT', 'discount_pct', 'PERCENTATGE'])
            ?? $this->optional($snapshot, ['DESC_PCT', 'discount_pct', 'PERCENTATGE']);

        if ($base === null && $amount === null && $code === null && $id === null && $pct === null) {
            return null;
        }

        return [
            'origin' => $this->optionalString($inscription, ['DESC_ORIGEN', 'discount_origin'])
                ?? ($code === null || $code === '' ? 'PROMOCIO_TEMPORAL' : 'CODI_PROMO'),
            'mode' => $this->optionalString($inscription, ['DESC_MODE', 'discount_mode'], $pct === null ? 'AMOUNT' : 'PERCENT'),
            'code' => $code,
            'id' => $id,
            'pct' => $pct,
            'amount' => $amount,
            'base' => $base,
            'text' => $this->optionalString($inscription, ['DESC_TEXT', 'discount_text'], 'Descompte promocional aplicat'),
            'internal_reason' => $this->optionalString(
                $inscription,
                ['DESC_MOTIU_INTERN', 'discount_internal_reason'],
                'Snapshot de descompte validat abans de Redsys'
            ),
        ];
    }

    private function discountFields(array $discount): array
    {
        $fields = [
            'discount_origin' => $this->optionalString($discount, ['origin', 'DESC_ORIGEN'], 'CODI_PROMO'),
            'discount_mode' => $this->optionalString($discount, ['mode', 'DESC_MODE'], 'AMOUNT'),
            'discount_text' => $this->optionalString($discount, ['text', 'DESC_TEXT'], 'Descompte promocional aplicat'),
            'discount_internal_reason' => $this->optionalString(
                $discount,
                ['internal_reason', 'DESC_MOTIU_INTERN'],
                'Snapshot de descompte validat abans de Redsys'
            ),
        ];

        $id = $this->optional($discount, ['id', 'DESC_ID', 'discount_id']);
        if ($id !== null && $id !== '') {
            if (!is_numeric($id) || (int) $id <= 0) {
                throw SifException::validation('Invalid course discount ID');
            }

            $fields['discount_id'] = (int) $id;
        }

        $code = $this->optionalString($discount, ['code', 'DESC_CODI_PROMO', 'CODI_DESCOMPTE', 'promo_code']);
        if ($code !== null) {
            $fields['discount_code'] = $code;
        }

        $pct = $this->optional($discount, ['pct', 'DESC_PCT', 'discount_pct', 'PERCENTATGE']);
        if ($pct !== null && $pct !== '') {
            $fields['discount_pct'] = $this->money($pct);
        }

        return $fields;
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        $amount = $this->money($value);
        if ($this->cents($amount) <= 0) {
            throw SifException::validation($message);
        }
        return $amount;
    }

    private function money(mixed $value): string
    {
        return DecimalAmount::format($this->cents($value));
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid course monetary input type');
        }
        try {
            return DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation('Invalid course monetary amount: exact cents required');
        }
    }

    private function isFractionalPayment(array $inscription, string $amount): bool
    {
        $fraccio = $this->optional($inscription, ['FRACCIO', 'fraccio']);
        if ($this->truthy($fraccio)) {
            return true;
        }

        $total = $this->optional($inscription, ['A_PAGAR', 'a_pagar']);
        if ($total === null || $total === '') {
            return false;
        }

        return $this->cents($total) > $this->cents($amount);
    }

    private function month(mixed $value): string
    {
        if (is_numeric($value)) {
            return str_pad((string) (int) $value, 2, '0', STR_PAD_LEFT);
        }

        $month = trim((string) $value);
        if ($month === '') {
            throw SifException::validation('Invalid inscription.MES');
        }

        return $month;
    }

    private function requiredArray(array $data, string $key): array
    {
        if (!array_key_exists($key, $data) || !is_array($data[$key])) {
            throw SifException::validation("Missing snapshot {$key}");
        }

        return $data[$key];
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
        if ($value === null || $value === '') {
            return $default;
        }

        return trim((string) $value);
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

    private function truthy(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (float) $value !== 0.0;
        }

        return true;
    }
}

