<?php

namespace Prisma\Sif\Repository;

final class RectificationRepository
{
    public function linkRectification(\PDO $db, string $uuidRectification, string $uuidOriginal, array $input): void
    {
        $db->prepare(
            'INSERT INTO factura_rectificacio (
                UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO, DETAILS
            ) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE MOTIU = MOTIU'
        )->execute([
            $uuidRectification,
            $uuidOriginal,
            strtoupper(trim((string) $input['reason'])),
            strtoupper(trim((string) $input['mode'])),
            $input['details'] ?? $input['detail'] ?? null,
        ]);
    }

    /**
     * Copies only the business/visibility scope of the original invoice.
     *
     * Payment identifiers and invoice-line links deliberately stay on the original:
     * a rectification is a new fiscal document, not another representation of the
     * original charge. VISIBLE_ALUMNE is preserved so group/company invoices do
     * not become student-visible accidentally.
     */
    public function inheritTraceabilityRelations(
        \PDO $db,
        string $uuidRectification,
        string $uuidOriginal
    ): void {
        $select = $db->prepare(
            "SELECT FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID, VISIBLE_ALUMNE
             FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND NOT (SOURCE_TYPE = 'RECTIFICATIVA' AND RELATION_TYPE = 'RECTIFIES')
             ORDER BY ID ASC"
        );
        $select->execute([$uuidOriginal]);

        $exists = $db->prepare(
            "SELECT COUNT(*)
             FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = ?
               AND RELATION_TYPE = 'RECTIFICATION_SCOPE'
               AND ((SOURCE_ID = ?) OR (SOURCE_ID IS NULL AND ? IS NULL))
               AND ((FACTURA_RELACIONADA = ?) OR (FACTURA_RELACIONADA IS NULL AND ? IS NULL))
               AND VISIBLE_ALUMNE = ?"
        );
        $insert = $db->prepare(
            "INSERT INTO fact_rels (
                UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID,
                ID_FACTURA_LINIA, RELATION_TYPE, IDPAG, DS_ORDER, VISIBLE_ALUMNE
            ) VALUES (?, ?, ?, ?, NULL, 'RECTIFICATION_SCOPE', NULL, NULL, ?)"
        );

        while (($relation = $select->fetch(\PDO::FETCH_ASSOC)) !== false) {
            $sourceType = strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? '')));
            $sourceId = $relation['SOURCE_ID'] ?? null;
            $legacyInvoice = $relation['FACTURA_RELACIONADA'] ?? null;

            if ($sourceType === '' || ($sourceId === null && $legacyInvoice === null)) {
                continue;
            }

            $exists->execute([
                $uuidRectification,
                $sourceType,
                $sourceId,
                $sourceId,
                $legacyInvoice,
                $legacyInvoice,
                (int) ($relation['VISIBLE_ALUMNE'] ?? 0),
            ]);
            if ((int) $exists->fetchColumn() > 0) {
                continue;
            }

            $insert->execute([
                $uuidRectification,
                $legacyInvoice,
                $sourceType,
                $sourceId,
                (int) ($relation['VISIBLE_ALUMNE'] ?? 0),
            ]);
        }
    }

    public function latestOfficialAeatAlta(\PDO $db, string $uuidFactura): ?array
    {
        $stmt = $db->prepare(
            'SELECT PAYLOAD_JSON
             FROM factura_registres
             WHERE UUID_FACTURA = ?
             ORDER BY FISCAL_ORDER DESC'
        );
        $stmt->execute([$uuidFactura]);

        while (($json = $stmt->fetchColumn()) !== false) {
            try {
                $payload = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new \RuntimeException(
                    'Stored fiscal record JSON is invalid for rectification.',
                    0,
                    $exception
                );
            }

            $aeat = $payload['aeat'] ?? null;
            if (is_array($aeat) && ($aeat['type'] ?? null) === 'RegistroAlta') {
                return $aeat;
            }
        }

        return null;
    }

    public function markOriginalRectified(\PDO $db, string $uuidOriginal): void
    {
        $db->prepare('UPDATE factura SET ESTAT_FACTURA = \'RECTIFIED\' WHERE UUID_FACTURA = ?')
            ->execute([$uuidOriginal]);
    }
}
