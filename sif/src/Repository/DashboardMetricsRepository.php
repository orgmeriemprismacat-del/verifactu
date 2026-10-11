<?php

namespace Prisma\Sif\Repository;

final class DashboardMetricsRepository
{
    /** Aggregate counts only: no sums of money across invoices and payments. */
    public function snapshot(\PDO $db): array
    {
        return [
            'invoices_by_type_status' => $this->rows($db,
                'SELECT TIPUS_FACTURA AS invoice_type, ESTAT_FACTURA AS status, COUNT(*) AS total
                 FROM factura GROUP BY TIPUS_FACTURA, ESTAT_FACTURA'),
            'invoices_by_payment_status' => $this->rows($db,
                'SELECT ESTAT_COBRAMENT AS status, COUNT(*) AS total
                 FROM factura GROUP BY ESTAT_COBRAMENT'),
            'payment_events_by_type_status' => $this->rows($db,
                'SELECT TIPUS_MOVIMENT AS movement_type, ESTAT AS status, COUNT(*) AS total
                 FROM payment_transaction GROUP BY TIPUS_MOVIMENT, ESTAT'),
            'redsys_intents_by_status' => $this->rows($db,
                'SELECT STATUS AS status, COUNT(*) AS total
                 FROM redsys_payment_intent GROUP BY STATUS'),
            'redsys_callback_queue_by_status' => $this->rows($db,
                'SELECT STATUS AS status, COUNT(*) AS total
                 FROM redsys_callback_queue GROUP BY STATUS'),
            'incidents' => (new IncidentRepository())->summary($db),
            'aeat' => (new AeatOperationsReadRepository())->summary($db),
            'basis' => [
                'no_monetary_totals' => true,
                'no_cross_domain_joins' => true,
                'financial_movements_not_equal_to_fiscal_rectifications' => true,
            ],
        ];
    }

    private function rows(\PDO $db, string $query): array
    {
        $rows = $db->query($query)->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(static function (array $row): array {
            if (isset($row['total'])) {
                $row['total'] = (int) $row['total'];
            }
            return $row;
        }, $rows);
    }
}
