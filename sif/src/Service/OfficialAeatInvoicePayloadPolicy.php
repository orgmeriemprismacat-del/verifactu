<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class OfficialAeatInvoicePayloadPolicy
{
    public function __construct(
        private string $issuerNif,
        private string $issuerName,
        private bool $requireOfficialAeatSnapshot = false,
        private array $systemInformation = [],
        private bool $deriveIfMissing = false
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
    }

    public function prepare(array $payload): array
    {
        if (!array_key_exists('aeat_fields', $payload)) {
            if (!$this->requireOfficialAeatSnapshot) {
                return $payload;
            }
            if (!$this->deriveIfMissing) {
                throw SifException::validation(
                    'Official AEAT snapshot is required for invoice issue in this environment'
                );
            }

            $payload['aeat_fields'] = $this->deriveFields($payload);
        }

        if ($this->issuerNif === '' || $this->issuerName === '' || $this->issuerNif === 'G00000000') {
            throw new \RuntimeException(
                'Configured non-placeholder SIF issuer is required for official AEAT payloads'
            );
        }

        if (!is_array($payload['aeat_fields'])) {
            throw SifException::validation('Invalid AEAT fields');
        }

        $header = $payload['aeat_header'] ?? [];
        if (!is_array($header)) {
            throw SifException::validation('Invalid AEAT header');
        }

        $header['ObligadoEmision'] = [
            'NIF' => $this->issuerNif,
            'NombreRazon' => $this->issuerName,
        ];
        $payload['aeat_header'] = $header;
        $serverSystem = $this->serverSystemInformation();
        if ($serverSystem !== null) {
            $payload['aeat_fields']['SistemaInformatico'] = $serverSystem;
        }

        if ($this->requireOfficialAeatSnapshot && $this->deriveIfMissing) {
            $this->assertDerivedSnapshotShape($payload);
        }

        return $payload;
    }

    private function deriveFields(array $payload): array
    {
        $lines = $payload['lines'] ?? null;
        $totals = $payload['totals'] ?? null;
        if (!is_array($lines) || $lines === [] || !is_array($totals)) {
            throw SifException::validation(
                'Official AEAT derivation requires invoice lines and totals'
            );
        }

        $descriptionParts = [];
        $breakdown = [];

        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation(
                    'Official AEAT derivation found an invalid invoice line'
                );
            }

            $concept = trim((string) ($line['concept'] ?? ''));
            if ($concept !== '') {
                $descriptionParts[$concept] = true;
            }

            $regime = strtoupper(trim((string) ($line['iva_regim'] ?? '')));
            $reason = strtoupper(trim((string) ($line['exemption_reason'] ?? '')));
            if ($regime !== 'EXEMPT' || !in_array($reason, [
                'E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8',
            ], true)) {
                throw SifException::validation(
                    'Automatic official AEAT derivation only supports explicit EXEMPT invoice lines'
                );
            }

            try {
                $baseCents = DecimalAmount::cents(
                    $line['taxable_base'] ?? $line['base'] ?? null
                );
            } catch (\InvalidArgumentException) {
                throw SifException::validation(
                    'Invalid AEAT exempt taxable base on invoice line ' . $index
                );
            }

            if ($baseCents < 0) {
                throw SifException::validation(
                    'Automatic AEAT derivation does not support negative ordinary invoice lines'
                );
            }

            $breakdown[$reason] = ($breakdown[$reason] ?? 0) + $baseCents;
        }

        try {
            $headerBase = DecimalAmount::cents($totals['taxable_base'] ?? null);
            $headerVat = DecimalAmount::cents($totals['iva_import'] ?? '0.00');
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid AEAT invoice totals');
        }

        if ($headerVat !== 0 || array_sum($breakdown) !== $headerBase) {
            throw SifException::validation(
                'AEAT exempt breakdown does not reconcile with invoice totals'
            );
        }

        $details = [];
        foreach ($breakdown as $reason => $baseCents) {
            $details[] = [
                'Impuesto' => '01',
                'OperacionExenta' => $reason,
                'BaseImponibleOimporteNoSujeto' => DecimalAmount::format($baseCents),
            ];
        }

        $description = trim(implode(' / ', array_keys($descriptionParts)));
        if ($description === '') {
            $description = 'Operació de formació';
        }
        $description = mb_substr($description, 0, 500, 'UTF-8');

        return [
            'DescripcionOperacion' => $description,
            'Desglose' => [
                'DetalleDesglose' => $details,
            ],
        ];
    }

    private function assertDerivedSnapshotShape(array $payload): void
    {
        $header = $payload['aeat_header'] ?? null;
        $fields = $payload['aeat_fields'] ?? null;
        $billing = $payload['billing'] ?? null;
        $totals = $payload['totals'] ?? null;

        if (
            !is_array($header)
            || !is_array($fields)
            || !is_array($billing)
            || !is_array($totals)
        ) {
            throw SifException::validation(
                'Official AEAT prevalidation requires complete invoice payload'
            );
        }

        $recipientName = trim((string) ($billing['name'] ?? ''));
        $recipientNif = trim((string) ($billing['nif'] ?? ''));
        if ($recipientName === '' || $recipientNif === '') {
            throw SifException::validation(
                'Official AEAT prevalidation requires invoice recipient identity'
            );
        }

        try {
            $issuedAt = new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            );
            $candidate = $fields;
            $candidate['IDFactura'] = [
                'IDEmisorFactura' => $this->issuerNif,
                'NumSerieFactura' => 'UC013-PREVALIDATION',
                'FechaExpedicionFactura' => $issuedAt->format('d-m-Y'),
            ];
            $candidate['NombreRazonEmisor'] = $this->issuerName;
            $candidate['TipoFactura'] = (string) ($payload['type'] ?? 'F1');
            $candidate['CuotaTotal'] = DecimalAmount::normalize(
                $totals['iva_import'] ?? '0.00'
            );
            $candidate['ImporteTotal'] = DecimalAmount::normalize(
                $totals['total'] ?? null
            );
            $candidate['Destinatarios'] = [
                'IDDestinatario' => [[
                    'NombreRazon' => $recipientName,
                    'NIF' => $recipientNif,
                ]],
            ];
            unset($candidate['Subsanacion'], $candidate['RechazoPrevio']);

            (new RecordFactory())->freeze(
                'RegistroAlta',
                $header,
                $candidate,
                null,
                $issuedAt
            );
        } catch (SifException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw SifException::validation(
                'Derived official AEAT payload does not pass local XSD validation'
            );
        }
    }

    private function serverSystemInformation(): ?array
    {
        $systemName = trim((string) ($this->systemInformation['system_name'] ?? ''));
        $systemId = trim((string) ($this->systemInformation['system_id'] ?? ''));
        $systemVersion = trim((string) ($this->systemInformation['system_version'] ?? ''));
        $installationId = trim((string) ($this->systemInformation['installation_id'] ?? ''));

        $configured =
            $systemName !== ''
            || $systemId !== ''
            || $systemVersion !== ''
            || $installationId !== '';

        if (!$configured && !$this->requireOfficialAeatSnapshot) {
            return null;
        }

        if ($systemName === '' || $systemId === '' || $systemVersion === '' || $installationId === '') {
            throw new \RuntimeException(
                'Complete server-side SIF identity is required for official AEAT payloads'
            );
        }

        return [
            'NombreRazon' => $this->issuerName,
            'NIF' => $this->issuerNif,
            'NombreSistemaInformatico' => $systemName,
            'IdSistemaInformatico' => $systemId,
            'Version' => $systemVersion,
            'NumeroInstalacion' => $installationId,
            'TipoUsoPosibleSoloVerifactu' => 'S',
            'TipoUsoPosibleMultiOT' => 'N',
            'IndicadorMultiplesOT' => 'N',
        ];
    }
}
