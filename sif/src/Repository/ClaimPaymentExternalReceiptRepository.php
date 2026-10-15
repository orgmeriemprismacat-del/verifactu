<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

final class ClaimPaymentExternalReceiptRepository
{
    private const COLUMNS = [
        'BANK_REFERENCE' => 'REFERENCIA_BANCARIA',
        'DS_ORDER' => 'DS_ORDER',
        'PROVIDER_REF' => 'PROVIDER_REF',
    ];

    public function findUnique(
        \PDO $db,
        string $type,
        string $externalReceiptId,
        bool $forUpdate = false
    ): ?array {
        $type = strtoupper(trim($type));
        $externalReceiptId = trim($externalReceiptId);

        if (!isset(self::COLUMNS[$type])) {
            throw SifException::validation('Invalid external receipt type');
        }
        if ($externalReceiptId === '') {
            throw SifException::validation('Missing external receipt id');
        }

        $sql = 'SELECT * FROM payment_transaction WHERE '
            . self::COLUMNS[$type]
            . ' = ? ORDER BY ID LIMIT 2';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$externalReceiptId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) > 1) {
            throw SifException::conflict(
                'External receipt matches more than one payment transaction'
            );
        }

        return $rows[0] ?? null;
    }

    public function allocatedAmountForInvoice(
        \PDO $db,
        string $uuidPayment,
        string $uuidFactura
    ): string {
        $stmt = $db->prepare(
            'SELECT COALESCE(SUM(IMPORT_ASSIGNAT), 0)
             FROM payment_allocation
             WHERE UUID_PAYMENT = ?
               AND UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidPayment, $uuidFactura]);

        $cents = StrictMoneyCents::parse((string) $stmt->fetchColumn());
        if ($cents <= 0) {
            throw SifException::conflict(
                'External receipt is already linked to a different invoice'
            );
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
