<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Central AEAT mapper. It only reads the invoice/lines already persisted inside
 * the same transaction, so channel payloads cannot forge the official record.
 */
final class AeatInvoiceRecordMapper
{
    public function __construct(
        private string $issuerNif,
        private string $issuerName,
        private array $systemInformation,
        private ?string $defaultExemptionReason = null
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
        $this->defaultExemptionReason = $this->normaliseOptional($this->defaultExemptionReason);

        if ($this->issuerNif === '' || $this->issuerNif === 'G00000000' || $this->issuerName === '') {
            throw new \RuntimeException('Official AEAT mapper requires a configured issuer');
        }

        $this->assertSystemInformation();
    }

    public static function fromEnvironment(): self
    {
        return new self(
            (string) (getenv('SIF_ISSUER_NIF') ?: ''),
            (string) (getenv('SIF_ISSUER_NAME') ?: ''),
            [
                'system_name' => (string) (getenv('SIF_AEAT_SYSTEM_NAME') ?: ''),
                'system_id' => (string) (getenv('SIF_AEAT_SYSTEM_ID') ?: ''),
                'system_version' => (string) (getenv('SIF_AEAT_SYSTEM_VERSION') ?: ''),
                'installation_id' => (string) (getenv('SIF_AEAT_INSTALLATION_ID') ?: ''),
            ],
            getenv('SIF_AEAT_DEFAULT_EXEMPTION_REASON') ?: null
        );
    }

    /**
     * @return array{header:array,fields:array,snapshot:array}
     */
    public function mapPersisted(\PDO $db, string $uuidFactura): array
    {
        $invoice = $this->loadInvoice($db, $uuidFactura);
        $lines = $this->loadLines($db, $uuidFactura);

        if ($lines === []) {
            throw SifException::conflict('Official AEAT record requires persisted invoice lines');
        }

        $type = strtoupper((string) $invoice['TIPUS_FACTURA']);
        if (!in_array($type, ['F1', 'F2', 'R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Invoice type is outside the supported SIF scope');
        }

        $fields = [
            'IDFactura' => [
                'IDEmisorFactura' => $this->issuerNif,
                'NumSerieFactura' => (string) $invoice['NUM_VISIBLE'],
                'FechaExpedicionFactura' => $this->issueDate((string) $invoice['DATA_EMISSIO']),
            ],
            'NombreRazonEmisor' => $this->issuerName,
            'TipoFactura' => $type,
            'DescripcionOperacion' => $this->description($lines),
        ];

        if ($type !== 'F2') {
            $fields['Destinatarios'] = [
                'IDDestinatario' => [[
                    'NombreRazon' => (string) $invoice['BILLING_NOM_RAO'],
                    'NIF' => strtoupper(trim((string) $invoice['BILLING_NIF_CIF'])),
                ]],
            ];
        }

        if (str_starts_with($type, 'R')) {
            $rectification = $this->rectification($db, $uuidFactura);
            $fields['TipoRectificativa'] = $rectification['mode'] === 'SUBSTITUCIO' ? 'S' : 'I';
            $fields['FacturasRectificadas'] = [
                'IDFacturaRectificada' => [[
                    'IDEmisorFactura' => $this->issuerNif,
                    'NumSerieFactura' => (string) $rectification['NUM_VISIBLE'],
                    'FechaExpedicionFactura' => $this->issueDate((string) $rectification['DATA_EMISSIO']),
                ]],
            ];
            if ($fields['TipoRectificativa'] === 'S') {
                $fields['ImporteRectificacion'] = [
                    'BaseRectificada' => $this->money((string) $rectification['BASE_IMPOSABLE']),
                    'CuotaRectificada' => $this->money((string) $rectification['IVA_IMPORT']),
                    'CuotaRecargoRectificado' => '0.00',
                ];
            }
        }

        if (!empty($invoice['DATA_OPERACIO'])) {
            $fields['FechaOperacion'] = $this->issueDate((string) $invoice['DATA_OPERACIO']);
        }

        $fields['Desglose'] = ['DetalleDesglose' => $this->breakdown(
            $lines,
            $this->normaliseOptional($invoice['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? null)
                ?? $this->defaultExemptionReason
        )];
        $fields['CuotaTotal'] = $this->money((string) $invoice['IVA_IMPORT']);
        $fields['ImporteTotal'] = $this->money((string) $invoice['TOTAL']);
        $fields['SistemaInformatico'] = $this->systemBlock();

        return [
            'header' => [
                'ObligadoEmision' => [
                    'NombreRazon' => $this->issuerName,
                    'NIF' => $this->issuerNif,
                ],
            ],
            'fields' => $fields,
            'snapshot' => [
                'invoice' => $invoice,
                'lines' => $lines,
            ],
        ];
    }

    private function loadInvoice(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare('SELECT * FROM factura WHERE UUID_FACTURA = ? LIMIT 1');
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::notFound('Persisted invoice not found for AEAT mapping');
        }

        return $row;
    }

    private function loadLines(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE ASC, ID ASC'
        );
        $stmt->execute([$uuidFactura]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    private function rectification(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT r.MODE_RECTIFICACIO, o.NUM_VISIBLE, o.DATA_EMISSIO, o.BASE_IMPOSABLE, o.IVA_IMPORT
             FROM factura_rectificacio r
             INNER JOIN factura o ON o.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA
             WHERE r.UUID_FACTURA_RECTIFICATIVA = ?
             LIMIT 1'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict(
                'Rectifying invoice must be linked to the original before the AEAT record is frozen'
            );
        }

        $row['mode'] = strtoupper(trim((string) $row['MODE_RECTIFICACIO']));
        if (!in_array($row['mode'], ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw SifException::validation('Unknown persisted rectification mode');
        }

        return $row;
    }

    private function breakdown(array $lines, ?string $invoiceExemptionReason = null): array
    {
        $groups = [];

        foreach ($lines as $line) {
            $regime = strtoupper(trim((string) ($line['IVA_REGIM'] ?? '')));
            $rate = $this->money((string) ($line['IVA_PCT'] ?? '0.00'));
            $exemption = $this->normaliseOptional($line['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? null)
                ?? $invoiceExemptionReason
                ?? $this->defaultExemptionReason;

            if ($regime === 'EXEMPT') {
                if ($exemption === null || !in_array($exemption, ['E1', 'E2', 'E3', 'E4', 'E5', 'E6'], true)) {
                    throw SifException::validation(
                        'Exempt invoice line requires an explicit AEAT exemption reason E1-E6'
                    );
                }
                $key = 'EXEMPT|' . $exemption;
                $groups[$key] ??= [
                    'Impuesto' => '01',
                    'ClaveRegimen' => '01',
                    'OperacionExenta' => $exemption,
                    'BaseImponibleOimporteNoSujeto' => '0.00',
                ];
                $groups[$key]['BaseImponibleOimporteNoSujeto'] = $this->addMoney(
                    $groups[$key]['BaseImponibleOimporteNoSujeto'],
                    (string) $line['BASE_IMPOSABLE']
                );
                continue;
            }

            if (!in_array($regime, ['SUBJECT', 'IVA', 'TAXABLE'], true)) {
                throw SifException::validation(
                    'Unsupported IVA regime for official AEAT mapping: ' . $regime
                );
            }

            $key = 'SUBJECT|' . $rate;
            $groups[$key] ??= [
                'Impuesto' => '01',
                'ClaveRegimen' => '01',
                'CalificacionOperacion' => 'S1',
                'TipoImpositivo' => $rate,
                'BaseImponibleOimporteNoSujeto' => '0.00',
                'CuotaRepercutida' => '0.00',
            ];
            $groups[$key]['BaseImponibleOimporteNoSujeto'] = $this->addMoney(
                $groups[$key]['BaseImponibleOimporteNoSujeto'],
                (string) $line['BASE_IMPOSABLE']
            );
            $groups[$key]['CuotaRepercutida'] = $this->addMoney(
                $groups[$key]['CuotaRepercutida'],
                (string) $line['IVA_IMPORT']
            );
        }

        return array_values($groups);
    }

    private function description(array $lines): string
    {
        $parts = [];
        foreach ($lines as $line) {
            $value = trim((string) ($line['CONCEPTE'] ?? ''));
            if ($value !== '' && !in_array($value, $parts, true)) {
                $parts[] = $value;
            }
        }
        $description = implode(' / ', $parts);
        if ($description === '') {
            throw SifException::validation('AEAT operation description is empty');
        }

        return mb_substr($description, 0, 500, 'UTF-8');
    }

    private function systemBlock(): array
    {
        return [
            'NombreRazon' => $this->issuerName,
            'NIF' => $this->issuerNif,
            'NombreSistemaInformatico' => trim((string) $this->systemInformation['system_name']),
            'IdSistemaInformatico' => strtoupper(trim((string) $this->systemInformation['system_id'])),
            'Version' => trim((string) $this->systemInformation['system_version']),
            'NumeroInstalacion' => trim((string) $this->systemInformation['installation_id']),
            'TipoUsoPosibleSoloVerifactu' => 'S',
            'TipoUsoPosibleMultiOT' => 'N',
            'IndicadorMultiplesOT' => 'N',
        ];
    }

    private function assertSystemInformation(): void
    {
        foreach (['system_name', 'system_id', 'system_version', 'installation_id'] as $key) {
            if (trim((string) ($this->systemInformation[$key] ?? '')) === '') {
                throw new \RuntimeException('Incomplete server-side SIF identity for AEAT mapping');
            }
        }

        $rawSystemId = trim((string) $this->systemInformation['system_id']);
        $systemId = strtoupper($rawSystemId);
        if ($rawSystemId !== $systemId || preg_match('/^[A-Z0-9]{2}$/D', $systemId) !== 1) {
            throw new \RuntimeException(
                'IdSistemaInformatico must contain exactly two uppercase letters/digits'
            );
        }
        $this->systemInformation['system_id'] = $systemId;
    }

    private function issueDate(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value)
            ?: \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date) {
            throw SifException::validation('Invalid persisted invoice date for AEAT');
        }

        return $date->format('d-m-Y');
    }

    private function money(string $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid persisted monetary amount for AEAT');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function addMoney(string $left, string $right): string
    {
        return number_format(((float) $left) + ((float) $right), 2, '.', '');
    }

    private function normaliseOptional(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = strtoupper(trim((string) $value));

        return $value === '' ? null : $value;
    }
}
