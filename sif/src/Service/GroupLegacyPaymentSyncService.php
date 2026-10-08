<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class GroupLegacyPaymentSyncService
{
    public function sync(
        \PDO $legacyDb,
        int $idpag,
        string $amount,
        string $dsOrder,
        string $movementDate
    ): array {
        if ($idpag <= 0 || !is_numeric($amount) || (float) $amount <= 0) {
            throw SifException::validation('Invalid group legacy payment sync input');
        }

        $marker = 'SIF_PAYMENT|' . $dsOrder;
        $stmt = $legacyDb->prepare(
            "SELECT ID, A_PAGAR, PAGAMENT, pag_observacions
             FROM inscripcions
             WHERE IDPAG = ?
               AND TIPUS_INSC = 'G'
               AND (\`INSC CURS\` IN ('0','1','M'))
             ORDER BY ID"
        );
        $stmt->execute([$idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            throw SifException::conflict('Group legacy rows not found for payment sync');
        }

        foreach ($rows as $row) {
            if (str_contains((string) ($row['pag_observacions'] ?? ''), $marker)) {
                return ['ok' => true, 'idempotency_reused' => true];
            }
        }

        $remaining = (int) round((float) $amount * 100);
        $owns = !$legacyDb->inTransaction();
        if ($owns) {
            $legacyDb->beginTransaction();
        }

        try {
            foreach ($rows as $row) {
                if ($remaining <= 0) {
                    break;
                }
                $total = (int) round((float) $row['A_PAGAR'] * 100);
                $paid = (int) round((float) $row['PAGAMENT'] * 100);
                $pending = max(0, $total - $paid);
                if ($pending <= 0) {
                    continue;
                }

                $apply = min($remaining, $pending);
                $newPaid = $paid + $apply;
                $observations = trim((string) ($row['pag_observacions'] ?? ''));
                $observations = trim($observations . ' ' . $marker);

                $upd = $legacyDb->prepare(
                    "UPDATE inscripcions
                     SET PAGAMENT = ?,
                         pag_observacions = ?,
                         \`DATA PAG\` = CASE
                             WHEN ? >= A_PAGAR THEN COALESCE(NULLIF(\`DATA PAG\`, ''), ?)
                             ELSE \`DATA PAG\`
                         END,
                         \`INSC CURS\` = CASE
                             WHEN ? >= A_PAGAR AND \`INSC CURS\` = 'M' THEN '1'
                             ELSE \`INSC CURS\`
                         END
                     WHERE ID = ?"
                );
                $newPaidAmount = number_format($newPaid / 100, 2, '.', '');
                $upd->execute([
                    $newPaidAmount,
                    $observations,
                    $newPaidAmount,
                    $movementDate,
                    $newPaidAmount,
                    (int) $row['ID'],
                ]);

                $remaining -= $apply;
            }

            if ($remaining !== 0) {
                throw SifException::conflict('Group payment exceeds legacy pending balance');
            }

            if ($owns) {
                $legacyDb->commit();
            }
        } catch (\Throwable $exception) {
            if ($owns && $legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $exception;
        }

        return ['ok' => true, 'idempotency_reused' => false];
    }
}
