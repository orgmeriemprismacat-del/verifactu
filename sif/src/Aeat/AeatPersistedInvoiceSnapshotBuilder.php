<?php

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Exception\SifException;

/**
 * Rebuilds AEAT invoice fields from persisted immutable SIF rows.
 *
 * Used for subsanation: the browser/intranet never supplies raw corrected AEAT fields.
 */
final class AeatPersistedInvoiceSnapshotBuilder
{
    public function correctedFields(\PDO $db, array $invoice): array
    {
        $uuid = trim((string) ($invoice['UUID_FACTURA'] ?? ''));
        if ($uuid === '') {
            throw SifException::validation('Persisted invoice UUID is missing');
        }

        $payload = $this->businessPayload($db, $invoice);
        $mapped = AeatInvoiceRecordMapper::fromEnvironment()->map($payload);
        $fields = $mapped['fields'];

        $issueDate = new \DateTimeImmutable((string) $invoice['DATA_EMISSIO']);
        $fields['IDFactura'] = [
            'IDEmisorFactura' => $mapped['header']['ObligadoEmision']['NIF'],
            'NumSerieFactura' => (string) $invoice['NUM_VISIBLE'],
            'FechaExpedicionFactura' => $issueDate->format('d-m-Y'),
        ];
        $fields['NombreRazonEmisor'] = $mapped['header']['ObligadoEmision']['NombreRazon'];
        $fields['TipoFactura'] = (string) $invoice['TIPUS_FACTURA'];
        $fields['CuotaTotal'] = $this->money($invoice['IVA_IMPORT'] ?? '0.00');
        $fields['ImporteTotal'] = $this->money($invoice['TOTAL'] ?? null);

        return $fields;
    }

    private function businessPayload(\PDO $db, array $invoice): array
    {
        $uuid = (string) $invoice['UUID_FACTURA'];
        $stmt = $db->prepare(
            'SELECT * FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE ASC, ID ASC'
        );
        $stmt->execute([$uuid]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            throw SifException::conflict('Persisted invoice has no immutable lines');
        }

        $lines = [];
        foreach ($rows as $row) {
            $lines[] = [
                'concept' => (string) $row['CONCEPTE'],
                'detail' => $row['DETALL'],
                'quantity' => (string) $row['QUANTITAT'],
                'unit_price' => (string) $row['PREU_UNITARI'],
                'base' => (string) $row['BASE_IMPOSABLE'],
                'import_base' => (string) $row['IMPORT_BASE'],
                'discount_amount' => (string) $row['DESC_IMPORT'],
                'taxable_base' => (string) $row['BASE_IMPOSABLE'],
                'iva_regim' => (string) $row['IVA_REGIM'],
                'iva_pct' => (string) $row['IVA_PCT'],
                'iva_import' => (string) $row['IVA_IMPORT'],
                'exemption_reason' => $row['CAUSA_EXEMPCIO_NO_SUBJECTA'],
                'total' => (string) $row['TOTAL'],
                'source_type' => $row['SOURCE_TYPE'],
                'source_id' => $row['SOURCE_ID'],
            ];
        }

        $payload = [
            'type' => (string) $invoice['TIPUS_FACTURA'],
            'billing' => [
                'name' => (string) $invoice['BILLING_NOM_RAO'],
                'nif' => (string) $invoice['BILLING_NIF_CIF'],
                'address' => $invoice['BILLING_ADRECA'],
                'cp' => $invoice['BILLING_CP'],
                'city' => $invoice['BILLING_POBLACIO'],
                'province' => $invoice['BILLING_PROVINCIA'],
                'country' => $invoice['BILLING_PAIS'],
                'email' => $invoice['BILLING_EMAIL'],
            ],
            'totals' => [
                'import_base' => (string) $invoice['IMPORT_BASE'],
                'discount' => (string) $invoice['DESC_IMPORT'],
                'taxable_base' => (string) $invoice['BASE_IMPOSABLE'],
                'iva_regim' => (string) $invoice['IVA_REGIM'],
                'iva_pct' => (string) $invoice['IVA_PCT'],
                'iva_import' => (string) $invoice['IVA_IMPORT'],
                'exemption_reason' => $invoice['CAUSA_EXEMPCIO_NO_SUBJECTA'],
                'total' => (string) $invoice['TOTAL'],
            ],
            'lines' => $lines,
        ];

        if (!empty($invoice['DATA_OPERACIO'])) {
            $payload['operation_date'] = (string) $invoice['DATA_OPERACIO'];
        }

        if (str_starts_with(strtoupper((string) $invoice['TIPUS_FACTURA']), 'R')) {
            $payload['rectification'] = $this->rectification($db, $uuid);
        }

        return $payload;
    }

    private function rectification(\PDO $db, string $uuidRectification): array
    {
        $stmt = $db->prepare(
            'SELECT fr.MODE_RECTIFICACIO, orig.NUM_VISIBLE, orig.DATA_EMISSIO,
                    orig.BASE_IMPOSABLE, orig.IVA_IMPORT
             FROM factura_rectificacio fr
             JOIN factura orig ON orig.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICADA
             WHERE fr.UUID_FACTURA_RECTIFICATIVA = ?
             ORDER BY fr.ID ASC'
        );
        $stmt->execute([$uuidRectification]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            throw SifException::conflict(
                'Rectifying invoice is missing immutable original-invoice relation'
            );
        }

        $mode = strtoupper(trim((string) $rows[0]['MODE_RECTIFICACIO']));
        $invoices = [];
        $base = 0;
        $quota = 0;
        foreach ($rows as $row) {
            if (strtoupper(trim((string) $row['MODE_RECTIFICACIO'])) !== $mode) {
                throw SifException::conflict('Rectifying invoice contains inconsistent modes');
            }
            $invoices[] = [
                'number' => (string) $row['NUM_VISIBLE'],
                'issue_date' => (string) $row['DATA_EMISSIO'],
            ];
            $base += $this->toCents((string) $row['BASE_IMPOSABLE']);
            $quota += $this->toCents((string) $row['IVA_IMPORT']);
        }

        return [
            'mode' => $mode,
            'invoices' => $invoices,
            'base_rectified' => number_format($base / 100, 2, '.', ''),
            'quota_rectified' => number_format($quota / 100, 2, '.', ''),
        ];
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Persisted invoice contains invalid fiscal amount');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function toCents(string $value): int
    {
        return (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }
}
