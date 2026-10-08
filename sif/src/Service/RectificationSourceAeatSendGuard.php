<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class RectificationSourceAeatSendGuard
{
    public function assertSendable(\PDO $db, string $uuidRectification): void
    {
        $uuidRectification = strtolower(trim($uuidRectification));
        if ($uuidRectification === '') {
            throw SifException::validation(
                'Rectification UUID is required for AEAT source validation'
            );
        }

        $stmt = $db->prepare(
            "SELECT r.UUID_FACTURA_RECTIFICADA,
                    f.ESTAT_AEAT AS INVOICE_AEAT,
                    (
                        SELECT fr.ESTAT_AEAT
                        FROM factura_registres fr
                        WHERE fr.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA
                        ORDER BY fr.FISCAL_ORDER DESC
                        LIMIT 1
                    ) AS RECORD_AEAT
             FROM factura_rectificacio r
             LEFT JOIN factura f
               ON f.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA
             WHERE r.UUID_FACTURA_RECTIFICATIVA = ?
             LIMIT 1"
        );
        $stmt->execute([$uuidRectification]);
        $source = $stmt->fetch(\PDO::FETCH_ASSOC);

        // Not every fiscal record belongs to UC-005. Only enforce this guard
        // when an explicit factura_rectificacio dependency exists.
        if ($source === false) {
            return;
        }

        $originalUuid = strtolower(trim((string) (
            $source['UUID_FACTURA_RECTIFICADA'] ?? ''
        )));
        $invoiceAeat = strtoupper(trim((string) ($source['INVOICE_AEAT'] ?? '')));
        $recordAeat = strtoupper(trim((string) ($source['RECORD_AEAT'] ?? '')));

        if ($originalUuid === '' || $invoiceAeat === '' || $recordAeat === '') {
            throw SifException::conflict(
                'Rectification source AEAT state is unavailable'
            );
        }

        if (!hash_equals($invoiceAeat, $recordAeat)) {
            throw SifException::conflict(
                'Rectification source AEAT state is divergent'
            );
        }

        if (!in_array($invoiceAeat, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)) {
            throw SifException::conflict(
                'Rectification source must be accepted by AEAT before sending the rectification'
            );
        }
    }
}
