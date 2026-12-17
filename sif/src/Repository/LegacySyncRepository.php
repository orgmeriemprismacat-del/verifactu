<?php

namespace Prisma\Sif\Repository;

final class LegacySyncRepository
{
    public function syncInscripcioSummary(
        \PDO $legacyDb,
        int $idInsc,
        ?int $facturaRelacionada,
        string $uuidFactura,
        string $numVisible,
        string $estatCobrament
    ): void {
        // Use the full state marker as deduplication key: the same invoice may
        // legitimately progress through PARTIAL, PAID and REFUNDED.
        $marker = "\nSIF {$numVisible} {$estatCobrament} {$uuidFactura}";

        $stmt = $legacyDb->prepare(
            'UPDATE inscripcions
             SET FACTURA_RELACIONADA = CASE
                     WHEN FACTURA_RELACIONADA IS NULL OR FACTURA_RELACIONADA = 0
                     THEN COALESCE(?, FACTURA_RELACIONADA)
                     ELSE FACTURA_RELACIONADA
                 END,
                 OBSERVACIONS = CASE
                     WHEN LOCATE(?, COALESCE(OBSERVACIONS, \'\')) > 0 THEN OBSERVACIONS
                     ELSE CONCAT(COALESCE(OBSERVACIONS, \'\'), ?)
                 END
             WHERE ID = ?'
        );
        if ($stmt === false || !$stmt->execute([
            $facturaRelacionada,
            $marker,
            $marker,
            $idInsc,
        ])) {
            throw \Prisma\Sif\Exception\SifException::unavailable('UC-047 WEB enrollment summary update failed');
        }
    }

    public function syncGiftSummary(
        \PDO $legacyDb,
        int $giftId,
        string $uuidFactura,
        string $numVisible,
        string $estatCobrament
    ): void {
        $marker = "\nSIF {$numVisible} {$estatCobrament} {$uuidFactura}";

        $stmt = $legacyDb->prepare(
            'UPDATE regal
             SET OBSERVACIONS = CASE
                 WHEN LOCATE(?, COALESCE(OBSERVACIONS, \'\')) > 0 THEN OBSERVACIONS
                 ELSE CONCAT(COALESCE(OBSERVACIONS, \'\'), ?)
             END
             WHERE ID = ?'
        );
        if ($stmt === false || !$stmt->execute([
            $marker,
            $marker,
            $giftId,
        ])) {
            throw \Prisma\Sif\Exception\SifException::unavailable('UC-047 WEB gift summary update failed');
        }
    }

    public function groupPaymentState(\PDO $legacyDb, int $idInsc): ?array
    {
        $stmt = $legacyDb->prepare(
            "SELECT ID, IDPAG, A_PAGAR, PAGAMENT, `INSC CURS`
             FROM inscripcions
             WHERE ID = ? AND TIPUS_INSC = 'G'
             FOR UPDATE"
        );
        $stmt->execute([$idInsc]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    // WEB inscripcions.`DATA PAG` is nullable DATETIME: testing against ''
    // can raise SQLSTATE HY000/1525 in strict MySQL. Test only for NULL and
    // preserve the existing first settlement date.
    public function syncGroupPaymentTarget(
        \PDO $legacyDb,
        int $idInsc,
        string $targetPaid,
        string $movementDate
    ): void {
        $legacyDb->prepare(
            "UPDATE inscripcions
             SET PAGAMENT = ?,
                 `DATA PAG` = CASE
                     WHEN CAST(? AS DECIMAL(12,2)) >= CAST(A_PAGAR AS DECIMAL(12,2))
                       AND `DATA PAG` IS NULL
                     THEN ?
                     ELSE `DATA PAG`
                 END
             WHERE ID = ? AND TIPUS_INSC = 'G'"
        )->execute([
            $targetPaid,
            $targetPaid,
            $movementDate,
            $idInsc,
        ]);
    }

    public function activatePaidGroupMorosos(\PDO $legacyDb, int $idpag, ?array $lockedIds = null): void
    {
        $args = [$idpag];
        $scope = '';
        if ($lockedIds !== null) {
            if (!$legacyDb->inTransaction() || $lockedIds === [] || count($lockedIds) > 200) {
                throw \Prisma\Sif\Exception\SifException::conflict('GROUP activation requires locked enrollment scope');
            }
            foreach ($lockedIds as $id) {
                if (!is_int($id) || $id <= 0 || $id > 2147483647) {
                    throw \Prisma\Sif\Exception\SifException::conflict('Invalid GROUP activation identity');
                }
                $args[] = $id;
            }
            $scope = ' AND ID IN (' . implode(',', array_fill(0, count($lockedIds), '?')) . ')';
        }
        $stmt = $legacyDb->prepare(
            "UPDATE inscripcions
             SET `INSC CURS` = '1'
             WHERE IDPAG = ?
               AND TIPUS_INSC = 'G'
               AND `INSC CURS` = 'M'" . $scope
        );
        if (!$stmt->execute($args) && $lockedIds !== null) {
            throw \Prisma\Sif\Exception\SifException::conflict('Scoped GROUP activation failed');
        }
    }

    /** Lock the PACK WEB row before any SIF ledger read. */
    public function packPaymentState(\PDO $legacyDb, int $idInsc): ?array
    {
        $stmt = $legacyDb->prepare(
            "SELECT ID, IDPAG, A_PAGAR, PAGAMENT, TIPUS_INSC, `INSC CURS`
             FROM inscripcions WHERE ID = ? AND TIPUS_INSC = 'P' FOR UPDATE"
        );
        $stmt->execute([$idInsc]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Call only after a locked WEB row and the fresh verified SIF full amount
     * have been checked by LegacySyncService. No implicit PAGAMENT=A_PAGAR.
     */
    public function syncVerifiedPackTarget(
        \PDO $legacyDb,
        int $idInsc,
        string $target,
        string $movementDate
    ): void {
        $stmt = $legacyDb->prepare(
            "UPDATE inscripcions
             SET PAGAMENT = ?,
                 `DATA PAG` = CASE WHEN `DATA PAG` IS NULL
                     THEN ? ELSE `DATA PAG` END,
                 `INSC CURS` = CASE WHEN `INSC CURS` = 'M' THEN '1' ELSE `INSC CURS` END
             WHERE ID = ? AND TIPUS_INSC = 'P'
               AND CAST(A_PAGAR AS DECIMAL(12,2)) = CAST(? AS DECIMAL(12,2))
               AND CAST(PAGAMENT AS DECIMAL(12,2)) <= CAST(? AS DECIMAL(12,2))"
        );
        if (!$stmt->execute([$target, $movementDate, $idInsc, $target, $target])
            || $stmt->rowCount() !== 1) {
            throw \Prisma\Sif\Exception\SifException::conflict('PACK verified projection lost its WEB row');
        }
    }

    /** Old standalone direct full-payment update is unsafe on callback replay. */
    public function syncPackFullPayment(\PDO $legacyDb, int $idInsc, string $movementDate): void
    {
        throw \Prisma\Sif\Exception\SifException::conflict(
            'Unsafe standalone PACK legacy payment projection disabled: use verified SIF funds'
        );
    }

}
