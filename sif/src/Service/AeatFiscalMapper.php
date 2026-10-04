<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Central fiscal mapper.
 *
 * The only input used to build aeat_fields is the sealed fiscal_snapshot
 * created here from the already validated invoice payload. Callers may still
 * provide aeat_header (transport/issuer metadata), but free-form aeat_fields
 * are never trusted as final output.
 */
final class AeatFiscalMapper
{
    public function sealAndMap(array $payload): array
    {
        $snapshot = $this->seal($payload);
        $this->validateSnapshot($snapshot);
        $payload['fiscal_snapshot'] = $snapshot;

        $header = isset($payload['aeat_header']) && is_array($payload['aeat_header'])
            ? $payload['aeat_header']
            : $this->defaultHeader();

        if (!$this->shouldBuildAeatFields($payload, $header)) {
            unset($payload['aeat_fields']);

            return $payload;
        }

        $this->assertCompleteIssuerHeader($header);
        $payload['aeat_header'] = $header;
        $payload['aeat_fields'] = $this->map($snapshot);

        return $payload;
    }

    public function seal(array $payload): array
    {
        foreach (['type', 'billing', 'totals', 'lines'] as $key) {
            if (!array_key_exists($key, $payload)) {
                throw SifException::validation("Cannot seal fiscal snapshot without {$key}");
            }
        }

        $legacyFields = is_array($payload['aeat_fields'] ?? null) ? $payload['aeat_fields'] : [];

        $snapshot = [
            'version' => 1,
            'type' => strtoupper(trim((string) $payload['type'])),
            'billing' => $this->copyArray($payload['billing'], 'billing'),
            'totals' => $this->normalizeTaxBlock($this->copyArray($payload['totals'], 'totals')),
            'lines' => $this->copyLines($payload['lines']),
            'operation_date' => $this->optionalDate(
                $payload['operation_date'] ?? $payload['issue_date'] ?? $legacyFields['FechaOperacion'] ?? null
            ),
            'description' => $this->description($payload, $legacyFields),
            'rectification' => $this->rectificationSnapshot($payload, $legacyFields),
            'system' => $this->systemSnapshot($legacyFields),
        ];

        $snapshot['snapshot_hash'] = hash(
            'sha256',
            json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );

        return $snapshot;
    }

    public function map(array $snapshot): array
    {
        $this->validateSnapshot($snapshot);

        $fields = [
            'DescripcionOperacion' => (string) $snapshot['description'],
            'Desglose' => $this->desglose($snapshot['lines']),
        ];

        if ($snapshot['operation_date'] !== null) {
            $fields['FechaOperacion'] = $this->toAeatDate($snapshot['operation_date']);
        }

        if ($snapshot['system'] !== null) {
            $fields['SistemaInformatico'] = $snapshot['system'];
        }

        $rectification = $snapshot['rectification'];
        if ($rectification !== null) {
            if (!is_array($rectification['invoices'] ?? null)) {
                throw SifException::validation(
                    'Official AEAT rectification requires immutable original invoice identity'
                );
            }
            $fields['TipoRectificativa'] = $rectification['type'];
            $fields['FacturasRectificadas'] = $rectification['invoices'];
            if ($rectification['amounts'] !== null) {
                $fields['ImporteRectificacion'] = $rectification['amounts'];
            }
        }

        return $fields;
    }

    private function validateSnapshot(array $snapshot): void
    {
        $type = strtoupper(trim((string) ($snapshot['type'] ?? '')));
        if (!in_array($type, ['F1', 'F2', 'R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Unsupported invoice type in fiscal snapshot');
        }

        $isRectification = str_starts_with($type, 'R');
        if ($isRectification !== is_array($snapshot['rectification'] ?? null)) {
            throw SifException::validation(
                $isRectification
                    ? 'Rectifying invoice requires immutable rectification metadata'
                    : 'Ordinary invoice cannot contain rectification metadata'
            );
        }

        if (!is_array($snapshot['lines'] ?? null) || $snapshot['lines'] === []) {
            throw SifException::validation('Fiscal snapshot requires at least one line');
        }

        $lineBase = 0;
        $lineVat = 0;
        $lineTotal = 0;
        foreach ($snapshot['lines'] as $index => $line) {
            $this->validateTaxLine($line, $index);
            $lineBase += $this->toCents($line['taxable_base'] ?? $line['base'] ?? 0);
            $lineVat += $this->toCents($line['iva_import'] ?? 0);
            $lineTotal += $this->toCents($line['total'] ?? 0);
        }

        $totals = $snapshot['totals'];
        if ($lineBase !== $this->toCents($totals['taxable_base'] ?? 0)
            || $lineVat !== $this->toCents($totals['iva_import'] ?? 0)
            || $lineTotal !== $this->toCents($totals['total'] ?? 0)
        ) {
            throw SifException::validation('Fiscal snapshot totals do not match fiscal lines');
        }
    }

    private function validateTaxLine(array $line, int $index): void
    {
        $regime = strtoupper(trim((string) ($line['iva_regim'] ?? '')));
        $base = $line['taxable_base'] ?? $line['base'] ?? null;
        $total = $line['total'] ?? null;
        $vat = $line['iva_import'] ?? '0.00';

        foreach ([$base, $total, $vat] as $value) {
            if (!is_numeric($value)) {
                throw SifException::validation("Invalid fiscal amount in line {$index}");
            }
        }

        if ($regime === 'EXEMPT') {
            $reason = strtoupper(trim((string) ($line['exemption_reason'] ?? '')));
            if (!in_array($reason, ['E1', 'E2', 'E3', 'E4', 'E5', 'E6'], true)) {
                throw SifException::validation(
                    "EXEMPT fiscal line {$index} requires a valid AEAT exemption reason"
                );
            }
            if ($this->toCents($vat) !== 0 || abs((float) ($line['iva_pct'] ?? 0)) > 0.0001) {
                throw SifException::validation("Exempt fiscal line {$index} cannot carry VAT");
            }
            return;
        }

        $pct = $line['iva_pct'] ?? null;
        if (!is_numeric($pct)) {
            throw SifException::validation("Taxable fiscal line {$index} requires iva_pct");
        }

        if ($this->toCents($base) + $this->toCents($vat) !== $this->toCents($total)) {
            throw SifException::validation("Taxable fiscal line {$index} base plus VAT must equal total");
        }
    }

    private function desglose(array $lines): array
    {
        $groups = [];

        foreach ($lines as $line) {
            $regime = strtoupper(trim((string) ($line['iva_regim'] ?? '')));
            $reason = strtoupper(trim((string) ($line['exemption_reason'] ?? '')));
            $pct = number_format((float) ($line['iva_pct'] ?? 0), 2, '.', '');
            $key = implode('|', [$regime, $reason, $pct]);

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'regime' => $regime,
                    'reason' => $reason,
                    'pct' => $pct,
                    'base' => 0,
                    'vat' => 0,
                ];
            }

            $groups[$key]['base'] += $this->toCents($line['taxable_base'] ?? $line['base']);
            $groups[$key]['vat'] += $this->toCents($line['iva_import'] ?? 0);
        }

        $details = [];
        foreach ($groups as $group) {
            $detail = [
                'Impuesto' => '01',
                'ClaveRegimen' => '01',
            ];

            if ($group['regime'] === 'EXEMPT') {
                $detail['OperacionExenta'] = $group['reason'];
                $detail['BaseImponibleOimporteNoSujeto'] = $this->fromCents($group['base']);
            } else {
                $detail['CalificacionOperacion'] = 'S1';
                $detail['TipoImpositivo'] = $group['pct'];
                $detail['BaseImponibleOimporteNoSujeto'] = $this->fromCents($group['base']);
                $detail['CuotaRepercutida'] = $this->fromCents($group['vat']);
            }

            $details[] = $detail;
        }

        return ['DetalleDesglose' => $details];
    }

    private function rectificationSnapshot(array $payload, array $legacyFields): ?array
    {
        $type = strtoupper(trim((string) $payload['type']));
        if (!str_starts_with($type, 'R')) {
            return null;
        }

        $context = is_array($payload['rectification'] ?? null)
            ? $payload['rectification']
            : [];

        $kind = strtoupper(trim((string) ($legacyFields['TipoRectificativa'] ?? '')));
        $invoices = $legacyFields['FacturasRectificadas'] ?? null;
        if (in_array($kind, ['I', 'S'], true) && is_array($invoices)) {
            $amounts = $legacyFields['ImporteRectificacion'] ?? null;
            if ($kind === 'S' && !is_array($amounts)) {
                throw SifException::validation('Substitution rectification requires ImporteRectificacion');
            }

            return [
                'type' => $kind,
                'invoices' => $invoices,
                'amounts' => is_array($amounts) ? $amounts : null,
                'reason' => $context['reason'] ?? null,
                'original_invoice_uuid' => $context['original_invoice_uuid'] ?? null,
                'original_invoice_number' => $context['original_invoice_number'] ?? null,
            ];
        }

        $mode = strtoupper(trim((string) ($context['mode'] ?? '')));
        if (!in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw SifException::validation(
                'Rectifying invoice requires immutable rectification context before sealing'
            );
        }

        return [
            'type' => $mode === 'SUBSTITUCIO' ? 'S' : 'I',
            'invoices' => null,
            'amounts' => null,
            'reason' => $context['reason'] ?? null,
            'original_invoice_uuid' => $context['original_invoice_uuid'] ?? null,
            'original_invoice_number' => $context['original_invoice_number'] ?? null,
        ];
    }

    private function systemSnapshot(array $legacyFields): ?array
    {
        $system = $legacyFields['SistemaInformatico'] ?? null;
        if (is_array($system)) {
            return $system;
        }

        $issuerNif = strtoupper(trim((string) getenv('SIF_ISSUER_NIF')));
        $issuerName = trim((string) getenv('SIF_ISSUER_NAME'));
        $systemName = trim((string) getenv('SIF_AEAT_SYSTEM_NAME'));
        $systemId = strtoupper(trim((string) getenv('SIF_AEAT_SYSTEM_ID')));
        $systemVersion = trim((string) getenv('SIF_AEAT_SYSTEM_VERSION'));
        $installationId = trim((string) getenv('SIF_AEAT_INSTALLATION_ID'));

        if ($issuerNif === '' || $issuerName === '' || $systemName === '' || $systemId === ''
            || $systemVersion === '' || $installationId === '') {
            return null;
        }

        if (preg_match('/^[A-Z0-9]{2}$/D', $systemId) !== 1) {
            throw SifException::validation('Invalid SIF system id in fiscal snapshot');
        }

        return [
            'NombreRazon' => $issuerName,
            'NIF' => $issuerNif,
            'NombreSistemaInformatico' => $systemName,
            'IdSistemaInformatico' => $systemId,
            'Version' => $systemVersion,
            'NumeroInstalacion' => $installationId,
            'TipoUsoPosibleSoloVerifactu' => 'S',
            'TipoUsoPosibleMultiOT' => 'N',
            'IndicadorMultiplesOT' => 'N',
        ];
    }

    private function description(array $payload, array $legacyFields): string
    {
        $value = $legacyFields['DescripcionOperacion']
            ?? $payload['description']
            ?? $payload['lines'][0]['concept']
            ?? 'Servei de formacio';

        $value = trim((string) $value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > 500) {
            throw SifException::validation('Invalid fiscal operation description');
        }

        return $value;
    }

    private function optionalDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $value = substr(trim((string) $value), 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw SifException::validation('Invalid fiscal operation date');
        }

        return $value;
    }

    private function toAeatDate(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('d-m-Y');
    }

    private function copyArray(mixed $value, string $label): array
    {
        if (!is_array($value)) {
            throw SifException::validation("Invalid {$label} fiscal snapshot block");
        }
        return $value;
    }

    private function copyLines(mixed $value): array
    {
        if (!is_array($value) || $value === []) {
            throw SifException::validation('Invalid fiscal snapshot lines');
        }

        $lines = [];
        foreach ($value as $line) {
            if (!is_array($line)) {
                throw SifException::validation('Invalid fiscal snapshot line');
            }
            $lines[] = $this->normalizeTaxBlock($line);
        }

        return $lines;
    }

    /**
     * PrisMa's training activity has an accredited E1 exemption policy.
     * Legacy builders may still provide only iva_regim=EXEMPT; normalize that
     * business fact before the immutable fiscal snapshot is sealed.
     */
    private function normalizeTaxBlock(array $block): array
    {
        $regime = strtoupper(trim((string) ($block['iva_regim'] ?? '')));
        $reason = trim((string) ($block['exemption_reason'] ?? ''));

        if ($regime === 'EXEMPT' && $reason === '') {
            $block['exemption_reason'] = 'E1';
        }

        return $block;
    }

    private function shouldBuildAeatFields(array $payload, array $header): bool
    {
        return array_key_exists('aeat_fields', $payload)
            || array_key_exists('aeat_header', $payload)
            || $this->hasCompleteIssuerHeader($header);
    }

    private function hasCompleteIssuerHeader(array $header): bool
    {
        $issuer = $header['ObligadoEmision'] ?? null;

        return is_array($issuer)
            && trim((string) ($issuer['NIF'] ?? '')) !== ''
            && trim((string) ($issuer['NombreRazon'] ?? '')) !== '';
    }

    private function assertCompleteIssuerHeader(array $header): void
    {
        if (!$this->hasCompleteIssuerHeader($header)) {
            throw SifException::validation(
                'AEAT mapping requires a complete ObligadoEmision issuer header'
            );
        }
    }

    private function defaultHeader(): array
    {
        $nif = trim((string) getenv('SIF_ISSUER_NIF'));
        $name = trim((string) getenv('SIF_ISSUER_NAME'));
        if ($nif === '' || $name === '') {
            return [];
        }

        return ['ObligadoEmision' => ['NombreRazon' => $name, 'NIF' => $nif]];
    }

    private function toCents(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid fiscal monetary value');
        }

        return (int) round((float) $value * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function fromCents(int $value): string
    {
        return number_format($value / 100, 2, '.', '');
    }
}
