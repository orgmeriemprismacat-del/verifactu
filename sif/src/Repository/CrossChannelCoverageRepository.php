<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class CrossChannelCoverageRepository
{
    public function findByInscriptionIds(\PDO $db, array $inscriptionIds): array
    {
        $ids = [];
        foreach ($inscriptionIds as $value) {
            if (is_string($value) && ctype_digit($value)) {
                $value = (int) $value;
            }
            if (!is_int($value) || $value <= 0) {
                throw SifException::validation('Cross-channel coverage requires positive inscription ids');
            }
            $ids[$value] = true;
        }

        $ids = array_keys($ids);
        sort($ids, SORT_NUMERIC);

        if ($ids === []) {
            throw SifException::validation('Cross-channel coverage requires inscription ids');
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare(
            "SELECT fr.SOURCE_ID, fr.UUID_FACTURA, fr.RELATION_TYPE,
                    f.IDEMPOTENCY_KEY, f.NUM_VISIBLE, f.SOURCE_CHANNEL,
                    f.ESTAT_FACTURA, f.ESTAT_COBRAMENT, f.ESTAT_AEAT,
                    f.EMESA_ABANS_COBRAMENT, f.TIPUS_SERIE, f.TIPUS_FACTURA,
                    f.TOTAL, f.BILLING_NIF_CIF,
                    ibpc.ID AS UC004_COVERAGE_ID,
                    ibpc.IDEMPOTENCY_KEY AS UC004_COVERAGE_KEY
             FROM fact_rels fr
             JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
             LEFT JOIN invoice_before_payment_coverage ibpc
               ON ibpc.SOURCE_TYPE = 'INSCRIPCIO'
              AND ibpc.SOURCE_ID = fr.SOURCE_ID
              AND ibpc.UUID_FACTURA = fr.UUID_FACTURA
             WHERE fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.RELATION_TYPE = 'ORIGIN'
               AND fr.SOURCE_ID IN (" . $placeholders . ")
             ORDER BY fr.SOURCE_ID ASC, f.CREATED_AT ASC, fr.ID ASC"
        );
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }
}
