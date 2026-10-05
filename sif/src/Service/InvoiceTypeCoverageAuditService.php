<?php

namespace Prisma\Sif\Service;

final class InvoiceTypeCoverageAuditService
{
    public function audit(\PDO $db): array
    {
        $rows = $db->query(
            'SELECT TIPUS_FACTURA, COUNT(*) AS TOTAL
             FROM factura
             GROUP BY TIPUS_FACTURA
             ORDER BY TIPUS_FACTURA'
        )->fetchAll(\PDO::FETCH_ASSOC);

        $counts = [];
        foreach ($rows as $row) {
            $type = strtoupper(trim((string) ($row['TIPUS_FACTURA'] ?? '')));
            if ($type === '') {
                $type = '(BLANK)';
            }

            $counts[$type] = ($counts[$type] ?? 0) + (int) ($row['TOTAL'] ?? 0);
        }

        $f3Count = (int) ($counts['F3'] ?? 0);
        $examples = [];

        if ($f3Count > 0) {
            $examples = $db->query(
                "SELECT UUID_FACTURA, NUM_VISIBLE, DATA_EMISSIO, SOURCE_CHANNEL, ESTAT_FACTURA, ESTAT_AEAT
                 FROM factura
                 WHERE UPPER(TRIM(TIPUS_FACTURA)) = 'F3'
                 ORDER BY DATA_EMISSIO ASC, ID ASC
                 LIMIT 20"
            )->fetchAll(\PDO::FETCH_ASSOC);
        }

        return [
            'scope' => 'SIF_FACTURA_TABLE',
            'total_invoices' => array_sum($counts),
            'counts_by_type' => $counts,
            'f3_count' => $f3Count,
            'f3_absent' => $f3Count === 0,
            'f3_examples' => $examples,
        ];
    }
}
