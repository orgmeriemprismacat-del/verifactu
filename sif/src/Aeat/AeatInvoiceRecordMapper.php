<?php

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Exception\SifException;

/**
 * Central, server-side mapper from the immutable invoice payload to AEAT RegistroAlta fields.
 *
 * The business channels (Redsys, intranet, packs, gifts, groups, USOC, invoice-before-payment)
 * must never build or override aeat_fields themselves in PREPRODUCTION/PRODUCTION.
 */
final class AeatInvoiceRecordMapper
{
    public function __construct(
        private string $issuerNif,
        private string $issuerName,
        private string $systemName,
        private string $systemId,
        private string $systemVersion,
        private string $installationId,
        private ?string $defaultExemptionReason = null
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
        $this->systemName = trim($this->systemName);
        $this->systemId = strtoupper(trim($this->systemId));
        $this->systemVersion = trim($this->systemVersion);
        $this->installationId = trim($this->installationId);
        $this->defaultExemptionReason = $this->nullableUpper($this->defaultExemptionReason);
    }

    public static function fromEnvironment(): self
    {
        return new self(
            (string) (getenv('SIF_ISSUER_NIF') ?: ''),
            (string) (getenv('SIF_ISSUER_NAME') ?: ''),
            (string) (getenv('SIF_AEAT_SYSTEM_NAME') ?: ''),
            (string) (getenv('SIF_AEAT_SYSTEM_ID') ?: ''),
            (string) (getenv('SIF_AEAT_SYSTEM_VERSION') ?: ''),
            (string) (getenv('SIF_AEAT_INSTALLATION_ID') ?: ''),
            getenv('SIF_AEAT_DEFAULT_EXEMPTION_REASON') !== false
                ? (string) getenv('SIF_AEAT_DEFAULT_EXEMPTION_REASON')
                : null
        );
    }

    /**
     * @return array{header: array, fields: array}
     */
    public function map(array $payload): array
    {
        $this->assertSystemIdentity();

        $type = strtoupper(trim((string) ($payload['type'] ?? '')));
        if ($type === 'F3') {
            throw SifException::validation('F3 is not supported by the SIF PrisMa functional scope');
        }
        if (!in_array($type, ['F1', 'F2', 'R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Unsupported AEAT invoice type');
        }

        $billing = $payload['billing'] ?? null;
        $totals = $payload['totals'] ?? null;
        $lines = $payload['lines'] ?? null;
        if (!is_array($billing) || !is_array($totals) || !is_array($lines) || $lines === []) {
            throw SifException::validation('Immutable invoice snapshot is incomplete for AEAT mapping');
        }

        $fields = [
            'DescripcionOperacion' => $this->description($payload),
        ];

        $recipient = $this->recipient($billing);
        if (in_array($type, ['F1', 'R1', 'R2', 'R3', 'R4'], true)) {
            if ($recipient === null) {
                throw SifException::validation(
                    'AEAT F1/R1-R4 invoice requires at least one recipient'
                );
            }
            $fields['Destinatarios'] = ['IDDestinatario' => [$recipient]];
        } elseif (in_array($type, ['F2', 'R5'], true)) {
            // AEAT explicitly forbids Destinatarios for simplified invoices F2/R5.
        }

        if (str_starts_with($type, 'R')) {
            $fields += $this->rectificationFields($payload);
        } elseif (isset($payload['rectification'])) {
            throw SifException::validation('Rectification metadata is only valid for R1-R5 invoices');
        }

        $fields['Desglose'] = [
            'DetalleDesglose' => $this->breakdown($payload),
        ];
        $fields['SistemaInformatico'] = $this->systemInformation();

        $externalReference = trim((string) ($payload['external_reference'] ?? ''));
        if ($externalReference !== '') {
            $fields['RefExterna'] = mb_substr($externalReference, 0, 60, 'UTF-8');
        }

        if (isset($payload['operation_date']) && trim((string) $payload['operation_date']) !== '') {
            $fields['FechaOperacion'] = $this->date((string) $payload['operation_date'], 'operation date');
        }

        return [
            'header' => [
                'ObligadoEmision' => [
                    'NombreRazon' => $this->issuerName,
                    'NIF' => $this->issuerNif,
                ],
            ],
            'fields' => $fields,
        ];
    }

    private function breakdown(array $payload): array
    {
        $totals = $payload['totals'];
        $groups = [];

        foreach ($payload['lines'] as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation("Invalid immutable invoice line {$index} for AEAT mapping");
            }

            $regime = strtoupper(trim((string) ($line['iva_regim'] ?? $totals['iva_regim'] ?? '')));
            $tax = strtoupper(trim((string) ($line['tax_code'] ?? $totals['tax_code'] ?? '01')));
            $regimeKey = strtoupper(trim((string) (
                $line['clave_regimen'] ?? $totals['clave_regimen'] ?? '01'
            )));

            // Current PrisMa fiscal scope is Spanish VAT (Impuesto 01), general
            // regime key 01. Other AEAT regimes remain fail-closed until a use
            // case, accounting rule and test vector explicitly activate them.
            if ($tax !== '01' || $regimeKey !== '01') {
                throw SifException::validation(
                    "AEAT tax/regime on line {$index} is outside the approved PrisMa fiscal scope"
                );
            }
            $base = $this->money(
                $line['taxable_base'] ?? $line['base'] ?? null,
                "AEAT taxable base line {$index}"
            );
            $quota = $this->money(
                $line['iva_import'] ?? '0.00',
                "AEAT tax quota line {$index}"
            );

            if (in_array($regime, ['EXEMPT', 'EXENTA', 'EXEMPTA'], true)) {
                $reason = $this->nullableUpper(
                    $line['exemption_reason'] ?? $totals['exemption_reason'] ?? $this->defaultExemptionReason
                );
                if ($reason === null || !in_array($reason, ['E1','E4','E5','E6'], true)) {
                    throw SifException::validation(
                        "AEAT exempt line {$index} requires an exemption reason compatible with IVA/ClaveRegimen 01"
                    );
                }
                if ($this->toCents($quota) !== 0) {
                    throw SifException::validation("AEAT exempt line {$index} cannot carry tax quota");
                }
                $detail = [
                    'Impuesto' => $tax,
                    'ClaveRegimen' => $regimeKey,
                    'OperacionExenta' => $reason,
                    'BaseImponibleOimporteNoSujeto' => $base,
                ];
            } elseif (in_array($regime, ['NOT_SUBJECT', 'NO_SUBJECT', 'NON_SUBJECT', 'NO_SUJETA'], true)) {
                $qualification = $this->nullableUpper(
                    $line['tax_qualification'] ?? $totals['tax_qualification'] ?? null
                );
                if (!in_array($qualification, ['N1', 'N2'], true)) {
                    throw SifException::validation(
                        "AEAT non-subject line {$index} requires tax_qualification N1 or N2"
                    );
                }
                if ($this->toCents($quota) !== 0) {
                    throw SifException::validation("AEAT non-subject line {$index} cannot carry tax quota");
                }
                $detail = [
                    'Impuesto' => $tax,
                    'ClaveRegimen' => $regimeKey,
                    'CalificacionOperacion' => $qualification,
                    'BaseImponibleOimporteNoSujeto' => $base,
                ];
            } else {
                $qualification = $this->nullableUpper(
                    $line['tax_qualification'] ?? $totals['tax_qualification'] ?? 'S1'
                );
                if (!in_array($qualification, ['S1', 'S2'], true)) {
                    throw SifException::validation(
                        "AEAT taxable line {$index} requires tax_qualification S1 or S2"
                    );
                }
                $rate = $this->rate(
                    $line['iva_pct'] ?? $totals['iva_pct'] ?? null,
                    "AEAT tax rate line {$index}"
                );
                $allowedRates = ['0.00', '2.00', '4.00', '7.50', '10.00', '21.00'];
                if (!in_array($rate, $allowedRates, true)) {
                    throw SifException::validation(
                        "AEAT IVA rate on line {$index} is not enabled for the current fiscal scope"
                    );
                }
                if ($qualification === 'S2') {
                    if (!in_array(strtoupper((string) $payload['type']), ['F1','R1','R2','R3','R4'], true)
                        || $rate !== '0.00' || $this->toCents($quota) !== 0) {
                        throw SifException::validation(
                            "AEAT S2 qualification on line {$index} is incompatible with invoice type/rate/quota"
                        );
                    }
                } else {
                    $expectedQuota = (int) round(
                        $this->toCents($base) * ((float) $rate / 100),
                        0,
                        PHP_ROUND_HALF_UP
                    );
                    if (abs($expectedQuota - $this->toCents($quota)) > 1) {
                        throw SifException::validation(
                            "AEAT tax quota on line {$index} does not match base and rate"
                        );
                    }
                }
                $detail = [
                    'Impuesto' => $tax,
                    'ClaveRegimen' => $regimeKey,
                    'CalificacionOperacion' => $qualification,
                    'TipoImpositivo' => $rate,
                    'BaseImponibleOimporteNoSujeto' => $base,
                    'CuotaRepercutida' => $quota,
                ];
            }

            $key = json_encode(array_diff_key($detail, ['BaseImponibleOimporteNoSujeto' => true, 'CuotaRepercutida' => true]),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (!isset($groups[$key])) {
                $groups[$key] = $detail;
            } else {
                $groups[$key]['BaseImponibleOimporteNoSujeto'] = $this->addMoney(
                    $groups[$key]['BaseImponibleOimporteNoSujeto'],
                    $base
                );
                if (array_key_exists('CuotaRepercutida', $detail)) {
                    $groups[$key]['CuotaRepercutida'] = $this->addMoney(
                        $groups[$key]['CuotaRepercutida'] ?? '0.00',
                        $quota
                    );
                }
            }
        }

        $details = array_values($groups);
        if ($details === [] || count($details) > 12) {
            throw SifException::validation('AEAT Desglose must contain between 1 and 12 fiscal details');
        }

        $baseCents = 0;
        $quotaCents = 0;
        foreach ($details as $detail) {
            $baseCents += $this->toCents($detail['BaseImponibleOimporteNoSujeto']);
            $quotaCents += $this->toCents($detail['CuotaRepercutida'] ?? '0.00');
        }
        if ($baseCents !== $this->toCents($this->money(
            $totals['taxable_base'] ?? null,
            'AEAT invoice taxable base'
        ))) {
            throw SifException::validation('AEAT Desglose base does not match immutable invoice total');
        }
        if ($quotaCents !== $this->toCents($this->money(
            $totals['iva_import'] ?? '0.00',
            'AEAT invoice tax quota'
        ))) {
            throw SifException::validation('AEAT Desglose tax quota does not match immutable invoice total');
        }

        $invoiceTotal = $this->toCents($this->money(
            $totals['total'] ?? null,
            'AEAT invoice total'
        ));
        if ($baseCents + $quotaCents !== $invoiceTotal) {
            throw SifException::validation(
                'AEAT invoice total does not equal taxable/non-subject base plus tax quota in the approved scope'
            );
        }
        if (strtoupper((string) $payload['type']) === 'F2' && abs($invoiceTotal) > 300000) {
            throw SifException::validation(
                'AEAT F2 simplified invoice exceeds the supported 3000 EUR threshold'
            );
        }

        return $details;
    }

    private function rectificationFields(array $payload): array
    {
        $rectification = $payload['rectification'] ?? null;
        if (!is_array($rectification)) {
            throw SifException::validation('Rectifying invoice requires immutable rectification metadata');
        }

        $mode = strtoupper(trim((string) ($rectification['mode'] ?? '')));
        $mode = match ($mode) {
            'DIFERENCIES', 'DIFERENCIAS', 'INCREMENTAL', 'I' => 'I',
            'SUBSTITUCIO', 'SUSTITUCION', 'SUSTITUTIVA', 'S' => 'S',
            default => '',
        };
        if ($mode === '') {
            throw SifException::validation('Rectifying invoice requires mode I or S');
        }

        $invoices = $rectification['invoices'] ?? null;
        if (!is_array($invoices) || $invoices === [] || count($invoices) > 1000) {
            throw SifException::validation('Rectifying invoice requires 1..1000 original invoices');
        }

        $ids = [];
        foreach ($invoices as $index => $invoice) {
            if (!is_array($invoice)) {
                throw SifException::validation("Invalid rectified invoice {$index}");
            }
            $issuer = strtoupper(trim((string) ($invoice['issuer_nif'] ?? $this->issuerNif)));
            $number = trim((string) ($invoice['number'] ?? $invoice['num_visible'] ?? ''));
            if ($issuer === '' || $number === '') {
                throw SifException::validation("Incomplete rectified invoice {$index}");
            }
            $ids[] = [
                'IDEmisorFactura' => $issuer,
                'NumSerieFactura' => $number,
                'FechaExpedicionFactura' => $this->date(
                    (string) ($invoice['issue_date'] ?? ''),
                    "rectified invoice {$index} issue date"
                ),
            ];
        }

        $fields = [
            'TipoRectificativa' => $mode,
            'FacturasRectificadas' => ['IDFacturaRectificada' => $ids],
        ];

        if ($mode === 'S') {
            $fields['ImporteRectificacion'] = [
                'BaseRectificada' => $this->money(
                    $rectification['base_rectified'] ?? null,
                    'rectified base amount'
                ),
                'CuotaRectificada' => $this->money(
                    $rectification['quota_rectified'] ?? null,
                    'rectified tax quota'
                ),
            ];
            if (array_key_exists('surcharge_rectified', $rectification)) {
                $fields['ImporteRectificacion']['CuotaRecargoRectificado'] = $this->money(
                    $rectification['surcharge_rectified'],
                    'rectified surcharge quota'
                );
            }
        }

        return $fields;
    }

    private function recipient(array $billing): ?array
    {
        $name = trim((string) ($billing['name'] ?? ''));
        $nif = strtoupper(trim((string) ($billing['nif'] ?? '')));
        if ($name === '' && $nif === '') {
            return null;
        }
        if ($name === '' || $nif === '') {
            throw SifException::validation('Incomplete AEAT recipient identity');
        }

        return [
            'NombreRazon' => mb_substr($name, 0, 120, 'UTF-8'),
            'NIF' => $nif,
        ];
    }

    private function description(array $payload): string
    {
        $explicit = trim((string) ($payload['fiscal_description'] ?? ''));
        if ($explicit !== '') {
            return mb_substr($explicit, 0, 500, 'UTF-8');
        }

        $parts = [];
        foreach ($payload['lines'] ?? [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $concept = trim((string) ($line['concept'] ?? ''));
            if ($concept !== '') {
                $parts[$concept] = true;
            }
        }
        $description = implode('; ', array_keys($parts));
        if ($description === '') {
            $description = 'Prestacio facturada per Associacio PrisMa';
        }

        return mb_substr($description, 0, 500, 'UTF-8');
    }

    private function systemInformation(): array
    {
        return [
            'NombreRazon' => $this->issuerName,
            'NIF' => $this->issuerNif,
            'NombreSistemaInformatico' => $this->systemName,
            'IdSistemaInformatico' => $this->systemId,
            'Version' => $this->systemVersion,
            'NumeroInstalacion' => $this->installationId,
            'TipoUsoPosibleSoloVerifactu' => 'S',
            'TipoUsoPosibleMultiOT' => 'N',
            'IndicadorMultiplesOT' => 'N',
        ];
    }

    private function assertSystemIdentity(): void
    {
        if ($this->issuerNif === '' || $this->issuerNif === 'G00000000' || $this->issuerName === '') {
            throw new \RuntimeException('Configured non-placeholder SIF issuer is required for AEAT mapping');
        }
        if ($this->systemName === '' || mb_strlen($this->systemName, 'UTF-8') > 30) {
            throw new \RuntimeException('AEAT system name is missing or exceeds 30 characters');
        }
        if (preg_match('/^[A-Z0-9]{2}$/D', $this->systemId) !== 1) {
            throw new \RuntimeException('AEAT system id must contain exactly two uppercase letters/digits');
        }
        if ($this->systemVersion === '' || mb_strlen($this->systemVersion, 'UTF-8') > 50) {
            throw new \RuntimeException('AEAT system version is missing or exceeds 50 characters');
        }
        if ($this->installationId === '' || mb_strlen($this->installationId, 'UTF-8') > 100) {
            throw new \RuntimeException('AEAT installation id is missing or exceeds 100 characters');
        }
    }

    private function date(string $value, string $label): string
    {
        $value = trim($value);
        if ($value === '') {
            throw SifException::validation("Missing {$label}");
        }

        foreach (['!d-m-Y', '!Y-m-d', '!Y-m-d H:i:s', '!Y-m-d\\TH:i:sP'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false) {
                $errors = \DateTimeImmutable::getLastErrors();
                if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                    return $date->format('d-m-Y');
                }
            }
        }

        throw SifException::validation("Invalid {$label}");
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation("Invalid {$label}");
        }
        $number = (float) $value;
        if (!is_finite($number) || abs($number) > 999999999999.99) {
            throw SifException::validation("Invalid {$label}");
        }

        return number_format($number, 2, '.', '');
    }

    private function rate(mixed $value, string $label): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation("Invalid {$label}");
        }
        $number = (float) $value;
        if ($number < 0 || $number > 99.99) {
            throw SifException::validation("Invalid {$label}");
        }

        return number_format($number, 2, '.', '');
    }

    private function addMoney(string $left, string $right): string
    {
        return number_format(($this->toCents($left) + $this->toCents($right)) / 100, 2, '.', '');
    }

    private function toCents(string $value): int
    {
        return (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function nullableUpper(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = strtoupper(trim((string) $value));

        return $value === '' ? null : $value;
    }
}
