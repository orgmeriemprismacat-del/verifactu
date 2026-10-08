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
        $marker = "\nSIF {$numVisible} {$estatCobrament} {$uuidFactura}";

        $legacyDb->prepare(
            'UPDATE inscripcions
             SET FACTURA_RELACIONADA = COALESCE(FACTURA_RELACIONADA, ?),
                 OBSERVACIONS = CASE
                     WHEN LOCATE(?, COALESCE(OBSERVACIONS, \'\')) > 0 THEN OBSERVACIONS
                     ELSE CONCAT(COALESCE(OBSERVACIONS, \'\'), ?)
                 END
             WHERE ID = ?'
        )->execute([
            $facturaRelacionada,
            $uuidFactura,
            $marker,
            $idInsc,
        ]);
    }

    public function syncGiftSummary(
        \PDO $legacyDb,
        int $giftId,
        string $uuidFactura,
        string $numVisible,
        string $estatCobrament
    ): void {
        $marker = "\nSIF {$numVisible} {$estatCobrament} {$uuidFactura}";

        $legacyDb->prepare(
            'UPDATE regal
             SET OBSERVACIONS = CASE
                 WHEN LOCATE(?, COALESCE(OBSERVACIONS, \'\')) > 0 THEN OBSERVACIONS
                 ELSE CONCAT(COALESCE(OBSERVACIONS, \'\'), ?)
             END
             WHERE ID = ?'
        )->execute([
            $uuidFactura,
            $marker,
            $giftId,
        ]);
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
                       AND (`DATA PAG` IS NULL OR `DATA PAG` = '')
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

    public function activatePaidGroupMorosos(\PDO $legacyDb, int $idpag): void
    {
        $legacyDb->prepare(
            "UPDATE inscripcions
             SET `INSC CURS` = '1'
             WHERE IDPAG = ?
               AND TIPUS_INSC = 'G'
               AND `INSC CURS` = 'M'"
        )->execute([$idpag]);
    }

    public function syncPackFullPayment(
        \PDO $legacyDb,
        int $idInsc,
        string $movementDate
    ): void {
        $legacyDb->prepare(
            "UPDATE inscripcions
             SET PAGAMENT = A_PAGAR,
                 `DATA PAG` = CASE
                     WHEN `DATA PAG` IS NULL OR `DATA PAG` = '' THEN ?
                     ELSE `DATA PAG`
                 END,
                 `INSC CURS` = CASE
                     WHEN `INSC CURS` = 'M' THEN '1'
                     ELSE `INSC CURS`
                 END
             WHERE ID = ? AND TIPUS_INSC = 'P'"
        )->execute([$movementDate, $idInsc]);
    }
}
