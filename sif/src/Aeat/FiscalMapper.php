<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;

/**
 * Single mapping authority from immutable fiscal snapshot -> native AEAT fields.
 */
final class FiscalMapper
{
    private const EXEMPTIONS = ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'];
    private const NON_SUBJECT = ['N1', 'N2'];
    private const RECTIFICATION_TYPES = ['R1', 'R2', 'R3', 'R4', 'R5'];

    public function map(array $snapshot): array
    {
        if (($snapshot['version'] ?? null) !== 1) {
            throw SifException::validation('Unsupported immutable fiscal snapshot version');
        }

        $invoice = $this->requiredArray($snapshot, 'invoice');
        $issuer = $this->issuer($this->requiredArray($snapshot, 'issuer'));
        $system = $this->system($this->requiredArray($snapshot, 'system'));

        $type = strtoupper($this->requiredString($invoice, 'type', 'invoice type'));
        if (!in_array($type, ['F1', 'F2', ...self::RECTIFICATION_TYPES], true)) {
            throw SifException::validation('Unsupported AEAT invoice type');
        }

        $issuedDate = $this->issuedDate(
            $this->requiredString($invoice, 'issued_at', 'invoice issue timestamp')
        );
        $number = $this->requiredString($invoice, 'number', 'invoice number');
        $billing = $this->billing($this->requiredArray($invoice, 'billing'), $type !== 'F2');
        $totals = $this->requiredArray($invoice, 'totals');
        $lines = $this->requiredArray($invoice, 'lines');

        $details = $this->desglose($lines, $totals);
        $fields = [
            'IDFactura' => [
                'IDEmisorFactura' => $issuer['nif'],
                'NumSerieFactura' => $number,
                'FechaExpedicionFactura' => $issuedDate,
            ],
            'NombreRazonEmisor' => $issuer['name'],
            'TipoFactura' => $type,
        ];

        foreach ($this->rectificationFields($type, $invoice['rectification'] ?? null, $issuer, $issuedDate)
            as $key => $value) {
            $fields[$key] = $value;
        }

        if (($invoice['operation_date'] ?? null) !== null && $invoice['operation_date'] !== '') {
            $operationDate = $this->date((string) $invoice['operation_date'], 'operation date');
            if ($this->dateKey($operationDate) > $this->dateKey($issuedDate)) {
                throw SifException::validation('AEAT operation date cannot be after invoice issue date');
            }
            $fields['FechaOperacion'] = $operationDate;
        }

        $fields['DescripcionOperacion'] = $this->description($invoice, $lines);

        if ($type !== 'F2') {
            $fields['Destinatarios'] = [
                'IDDestinatario' => [[
                    'NombreRazon' => $billing['name'],
                    ...$billing['identifier'],
                ]],
            ];
        }

        $fields['Desglose'] = ['DetalleDesglose' => $details];
        $fields['CuotaTotal'] = $this->money($totals['iva_import'] ?? '0.00', 'total VAT');
        $fields['ImporteTotal'] = $this->money($totals['total'] ?? null, 'invoice total');
        $fields['SistemaInformatico'] = [
            'NombreRazon' => $system['producer_name'],
            'NIF' => $system['producer_nif'],
            'NombreSistemaInformatico' => $system['name'],
            'IdSistemaInformatico' => $system['id'],
            'Version' => $system['version'],
            'NumeroInstalacion' => $system['installation_id'],
            'TipoUsoPosibleSoloVerifactu' => 'S',
            'TipoUsoPosibleMultiOT' => 'N',
            'IndicadorMultiplesOT' => 'N',
        ];

        return [
            'aeat_header' => [
                'ObligadoEmision' => [
                    'NombreRazon' => $issuer['name'],
                    'NIF' => $issuer['nif'],
                ],
            ],
            'aeat_fields' => $fields,
        ];
    }

    /** Read-only validation with the same issuer/system mapping as ALTA. */
    public function assertQualifiedRuntimeIdentity(array $identity): void
    {
        $this->issuer($this->requiredArray($identity, 'issuer'));
        $this->system($this->requiredArray($identity, 'system'));
    }

    /** Validate composition with the same tax rules used for official mapping. */
    public function assertQualifiedInvoiceLines(array $lines, array $totals): void
    {
        $this->desglose($lines, $totals);
    }

    private function desglose(array $lines, array $totals): array
    {
        if ($lines === [] || !array_is_list($lines)) {
            throw SifException::validation('Fiscal snapshot requires a non-empty line list');
        }

        $groups = [];
        $baseCents = 0;
        $quotaCents = 0;

        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation("Invalid fiscal line {$index}");
            }

            $base = $this->money(
                $line['taxable_base'] ?? $line['base'] ?? null,
                "line {$index} taxable base"
            );
            $baseLineCents = $this->cents($base);
            $regime = strtoupper(trim((string) ($line['iva_regim'] ?? '')));
            $taxCode = $this->twoDigitCode($line['tax_code'] ?? '01', "line {$index} tax code");
            $regimeKey = $this->twoDigitCode(
                $line['tax_regime_key'] ?? '01',
                "line {$index} tax regime key"
            );

            $detail = [
                'Impuesto' => $taxCode,
                'ClaveRegimen' => $regimeKey,
            ];

            if ($regime === 'EXEMPT') {
                $reason = strtoupper(trim((string) ($line['exemption_reason'] ?? '')));
                if (!in_array($reason, self::EXEMPTIONS, true)) {
                    throw SifException::validation(
                        "Exempt fiscal line {$index} requires AEAT exemption E1-E8"
                    );
                }
                $this->assertZeroTax($line, $index);
                $detail['OperacionExenta'] = $reason;
                $groupKey = implode('|', [$taxCode, $regimeKey, 'EXEMPT', $reason]);
                $lineQuotaCents = 0;
            } elseif (in_array($regime, ['TAXABLE', 'SUBJECT', 'VAT', 'GENERAL'], true)) {
                $reason = trim((string) ($line['exemption_reason'] ?? ''));
                if ($reason !== '') {
                    throw SifException::validation(
                        "Taxable fiscal line {$index} must not contain an exemption reason"
                    );
                }
                $qualification = strtoupper(trim((string) ($line['tax_qualification'] ?? 'S1')));
                if (!in_array($qualification, ['S1', 'S2'], true)) {
                    throw SifException::validation("Invalid AEAT tax qualification on line {$index}");
                }
                $rate = $this->percentage(
                    $line['iva_pct'] ?? null,
                    "line {$index} VAT rate"
                );
                $quota = $this->money(
                    $line['iva_import'] ?? null,
                    "line {$index} VAT amount"
                );
                $lineQuotaCents = $this->cents($quota);
                $detail['CalificacionOperacion'] = $qualification;
                $detail['TipoImpositivo'] = $rate;
                $detail['CuotaRepercutida'] = $quota;
                $groupKey = implode('|', [$taxCode, $regimeKey, 'TAXABLE', $qualification, $rate]);
            } elseif (in_array($regime, ['NOT_SUBJECT', 'NON_SUBJECT'], true)) {
                $reason = strtoupper(trim((string) (
                    $line['non_subject_reason']
                    ?? $line['exemption_reason']
                    ?? ''
                )));
                if (!in_array($reason, self::NON_SUBJECT, true)) {
                    throw SifException::validation(
                        "Non-subject fiscal line {$index} requires AEAT reason N1 or N2"
                    );
                }
                $this->assertZeroTax($line, $index);
                $detail['CalificacionOperacion'] = $reason;
                $groupKey = implode('|', [$taxCode, $regimeKey, 'NOT_SUBJECT', $reason]);
                $lineQuotaCents = 0;
            } else {
                throw SifException::validation("Unsupported IVA regime on fiscal line {$index}");
            }

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'detail' => $detail,
                    'base_cents' => 0,
                    'quota_cents' => 0,
                ];
            }
            $groups[$groupKey]['base_cents'] += $baseLineCents;
            $groups[$groupKey]['quota_cents'] += $lineQuotaCents;
            $baseCents += $baseLineCents;
            $quotaCents += $lineQuotaCents;
        }

        if (count($groups) > 12) {
            throw SifException::validation('AEAT Desglose exceeds the maximum of 12 fiscal details');
        }

        $expectedBase = $this->cents(
            $this->money($totals['taxable_base'] ?? null, 'invoice taxable base')
        );
        $expectedQuota = $this->cents(
            $this->money($totals['iva_import'] ?? '0.00', 'invoice VAT amount')
        );

        if ($baseCents !== $expectedBase) {
            throw SifException::validation('AEAT Desglose base does not match immutable invoice totals');
        }
        if ($quotaCents !== $expectedQuota) {
            throw SifException::validation('AEAT Desglose VAT does not match immutable invoice totals');
        }

        $result = [];
        foreach ($groups as $group) {
            $detail = $group['detail'];
            $detail['BaseImponibleOimporteNoSujeto'] = $this->fromCents($group['base_cents']);
            if (isset($detail['CuotaRepercutida'])) {
                $detail['CuotaRepercutida'] = $this->fromCents($group['quota_cents']);
            }
            $result[] = $detail;
        }

        return $result;
    }

    private function rectificationFields(
        string $type,
        mixed $rectification,
        array $issuer,
        string $issuedDate
    ): array {
        $isRectification = in_array($type, self::RECTIFICATION_TYPES, true);

        if (!$isRectification) {
            if ($rectification !== null && $rectification !== []) {
                throw SifException::validation(
                    'Ordinary invoice cannot contain rectification metadata'
                );
            }
            return [];
        }

        if (!is_array($rectification)) {
            throw SifException::validation('Rectification invoice requires immutable rectification metadata');
        }

        $modeInput = strtoupper(trim((string) ($rectification['mode'] ?? '')));
        $mode = match ($modeInput) {
            'I', 'INCREMENTAL', 'DIFERENCIES', 'DIFERENCIAS' => 'I',
            'S', 'SUBSTITUTIVA', 'SUBSTITUCIO', 'SUSTITUCION' => 'S',
            default => throw SifException::validation('Invalid AEAT rectification mode'),
        };

        $invoices = $rectification['invoices'] ?? null;
        if (!is_array($invoices) || $invoices === [] || !array_is_list($invoices)) {
            throw SifException::validation('Rectification requires at least one rectified invoice');
        }

        $ids = [];
        foreach ($invoices as $index => $original) {
            if (!is_array($original)) {
                throw SifException::validation("Invalid rectified invoice identity {$index}");
            }
            $nif = strtoupper(trim((string) ($original['issuer_nif'] ?? $issuer['nif'])));
            if ($nif !== $issuer['nif']) {
                throw SifException::validation('Rectification cannot reference a different invoice issuer');
            }
            $number = trim((string) ($original['number'] ?? ''));
            if ($number === '') {
                throw SifException::validation("Missing rectified invoice number {$index}");
            }
            $date = $this->date((string) ($original['issue_date'] ?? ''), "rectified invoice date {$index}");
            if ($this->dateKey($date) > $this->dateKey($issuedDate)) {
                throw SifException::validation('Rectified invoice date cannot be after rectification issue date');
            }
            $ids[] = [
                'IDEmisorFactura' => $nif,
                'NumSerieFactura' => $number,
                'FechaExpedicionFactura' => $date,
            ];
        }

        $result = [
            'TipoRectificativa' => $mode,
            'FacturasRectificadas' => ['IDFacturaRectificada' => $ids],
        ];

        if ($mode === 'S') {
            $amounts = $rectification['original_amounts'] ?? null;
            if (!is_array($amounts)) {
                throw SifException::validation(
                    'Substitutive rectification requires original rectified amounts'
                );
            }
            $result['ImporteRectificacion'] = [
                'BaseRectificada' => $this->money(
                    $amounts['taxable_base'] ?? $amounts['base'] ?? null,
                    'rectified original taxable base'
                ),
                'CuotaRectificada' => $this->money(
                    $amounts['iva_import'] ?? $amounts['tax'] ?? '0.00',
                    'rectified original VAT'
                ),
            ];
            if (array_key_exists('surcharge_import', $amounts)) {
                $result['ImporteRectificacion']['CuotaRecargoRectificado'] = $this->money(
                    $amounts['surcharge_import'],
                    'rectified original equivalence surcharge'
                );
            }
        }

        return $result;
    }

    private function issuer(array $issuer): array
    {
        $name = $this->requiredString($issuer, 'name', 'issuer name');
        $nif = strtoupper($this->requiredString($issuer, 'nif', 'issuer NIF'));
        $this->textLength($name, 120, 'issuer name');
        $this->nif($nif, 'issuer NIF');

        return ['name' => $name, 'nif' => $nif];
    }

    private function system(array $system): array
    {
        $result = [
            'producer_name' => $this->requiredString($system, 'producer_name', 'system producer name'),
            'producer_nif' => strtoupper($this->requiredString($system, 'producer_nif', 'system producer NIF')),
            'name' => $this->requiredString($system, 'name', 'AEAT system name'),
            'id' => $this->requiredString($system, 'id', 'AEAT system id'),
            'version' => $this->requiredString($system, 'version', 'AEAT system version'),
            'installation_id' => $this->requiredString($system, 'installation_id', 'AEAT installation id'),
        ];

        $this->textLength($result['producer_name'], 120, 'system producer name');
        $this->nif($result['producer_nif'], 'system producer NIF');
        $this->textLength($result['name'], 30, 'AEAT system name');
        $this->textLength($result['id'], 2, 'AEAT system id');
        $this->textLength($result['version'], 50, 'AEAT system version');
        $this->textLength($result['installation_id'], 100, 'AEAT installation id');

        return $result;
    }

    private function billing(array $billing, bool $identifyRecipient): array
    {
        $name = $this->requiredString($billing, 'name', 'billing name');
        $this->textLength($name, 120, 'billing name');

        if (!$identifyRecipient) {
            // F2 omits Destinatarios. Preserve its pre-UC087 billing shape
            // checks without adding foreign-document classification to it.
            $nif = strtoupper($this->requiredString($billing, 'nif', 'billing NIF'));
            $this->nif($nif, 'billing NIF');
            return ['name' => $name, 'identifier' => ['NIF' => $nif]];
        }

        // Only the classified, frozen recipient identity enters AEAT.
        // Do not infer document type from postal/fiscal country.
        return [
            'name' => $name,
            'identifier' => FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing),
        ];
    }

    private function description(array $invoice, array $lines): string
    {
        $description = trim((string) ($invoice['description'] ?? ''));

        if ($description === '') {
            $concepts = [];
            foreach ($lines as $line) {
                if (!is_array($line)) {
                    continue;
                }
                $concept = trim((string) ($line['concept'] ?? ''));
                if ($concept !== '' && !in_array($concept, $concepts, true)) {
                    $concepts[] = $concept;
                }
            }
            $description = implode(' · ', $concepts);
        }

        if ($description === '') {
            throw SifException::validation('AEAT operation description cannot be empty');
        }
        $this->textLength($description, 500, 'AEAT operation description');

        return $description;
    }

    private function issuedDate(string $timestamp): string
    {
        try {
            $date = new \DateTimeImmutable($timestamp);
        } catch (\Throwable) {
            throw SifException::validation('Invalid immutable invoice issue timestamp');
        }

        return $date->format('d-m-Y');
    }

    private function date(string $value, string $label): string
    {
        $value = trim($value);
        $formats = ['!d-m-Y', '!Y-m-d', '!Y-m-d H:i:s', '!Y-m-d H:i:s.u'];

        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            ) {
                return $date->format('d-m-Y');
            }
        }

        throw SifException::validation("Invalid {$label}");
    }

    private function dateKey(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!d-m-Y', $date);
        if ($parsed === false) {
            throw SifException::validation('Invalid AEAT date');
        }

        return $parsed->format('Y-m-d');
    }

    private function assertZeroTax(array $line, int $index): void
    {
        $rate = $this->percentage($line['iva_pct'] ?? '0.00', "line {$index} VAT rate");
        $quota = $this->money($line['iva_import'] ?? '0.00', "line {$index} VAT amount");

        if ($rate !== '0.00' || $quota !== '0.00') {
            throw SifException::validation(
                "Exempt/non-subject fiscal line {$index} must have zero VAT rate and amount"
            );
        }
    }

    private function twoDigitCode(mixed $value, string $label): string
    {
        $code = trim((string) $value);
        if (preg_match('/^\\d{2}$/D', $code) !== 1) {
            throw SifException::validation("Invalid {$label}");
        }

        return $code;
    }

    private function percentage(mixed $value, string $label): string
    {
        $money = $this->money($value, $label);
        $basisPoints = $this->cents($money);
        if ($basisPoints < 0 || $basisPoints > 10000) {
            throw SifException::validation("Invalid {$label}");
        }

        return $money;
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation("Invalid {$label}: exact decimal expected");
        }
        $raw = trim((string) $value);
        // Maintain the AEAT 12-digit euro range without rounding subcents.
        if (preg_match('/^-?(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation("Invalid {$label}: exact cents required");
        }
        return $this->fromCents($this->cents($raw));
    }

    private function cents(string $money): int
    {
        $negative = str_starts_with($money, '-');
        $absolute = $negative ? substr($money, 1) : $money;
        [$whole, $fraction] = array_pad(explode('.', $absolute, 2), 2, '');
        $cents = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        return $negative ? -$cents : $cents;
    }

    private function fromCents(int $cents): string
    {
        $negative = $cents < 0;
        $absolute = abs($cents);
        return ($negative ? '-' : '') . intdiv($absolute, 100) . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private function requiredArray(array $value, string $key): array
    {
        if (!array_key_exists($key, $value) || !is_array($value[$key])) {
            throw SifException::validation("Missing immutable fiscal snapshot block {$key}");
        }

        return $value[$key];
    }

    private function requiredString(array $value, string $key, string $label): string
    {
        $string = trim((string) ($value[$key] ?? ''));
        if ($string === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $string;
    }

    private function textLength(string $value, int $max, string $label): void
    {
        // UC069/087: use the AEAT character limit on hosts lacking mbstring.
        // Reject malformed UTF-8 rather than letting an invalid XML name pass.
        $length = preg_match('//u', $value) === 1
            ? (function_exists('mb_strlen')
                ? mb_strlen($value, 'UTF-8')
                : preg_match_all('/./us', $value))
            : false;
        if (!is_int($length)) {
            throw SifException::validation("{$label} contains invalid UTF-8");
        }
        if ($length > $max) {
            // Preserve the existing error contract for overlength AEAT text.
            throw SifException::validation("{$label} exceeds AEAT maximum length");
        }
    }

    private function nif(string $value, string $label): void
    {
        if (preg_match('/^[A-Z0-9]{9}$/D', $value) !== 1) {
            throw SifException::validation("Invalid {$label}");
        }
    }
}
