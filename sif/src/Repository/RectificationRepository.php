<?php

namespace Prisma\Sif\Repository;

final class RectificationRepository
{
    public function linkRectification(\PDO $db, string $uuidRectification, string $uuidOriginal, array $input): void
    {
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertAvailable($db,$uuidOriginal);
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
