<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Durable, immutable command/intent link for a single recipient checkout. */
final class SharedRecipientPaymentRequestRepository
{
    public function findByRequestKey(PDO $db, string $key, bool $lock = true): ?array
    {
        return $this->one($db, 'REQUEST_KEY', $key, $lock);
    }

    public function findByDsOrder(PDO $db, string $order, bool $lock = true): ?array
    {
        return $this->one($db, 'DS_ORDER', $order, $lock);
    }

    public function insert(PDO $db, array $row): void
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Recipient payment request requires an active SIF transaction');
        }
        $stmt = $db->prepare('INSERT INTO shared_recipient_payment_request
            (REQUEST_KEY,REQUEST_SHA256,UUID_OPERATION,UUID_INTENT,DS_ORDER,IDPAG,
             SOURCE_TYPE,RECIPIENT_KEY,AMOUNT,SNAPSHOT_SHA256,STATUS)
            VALUES (?,?,?,?,?,?,?,?,?,?,\'PENDING\')');
        if ($stmt === false || !$stmt->execute([
            $row['request_key'], $row['request_sha256'], $row['uuid_operation'],
            $row['uuid_intent'], $row['ds_order'], $row['idpag'], $row['source_type'],
            $row['recipient_key'], $row['amount'], $row['snapshot_sha256'],
        ])) {
            throw SifException::unavailable('Recipient payment request could not be persisted');
        }
    }

    private function one(PDO $db, string $column, string $value, bool $lock): ?array
    {
        if ($lock && !$db->inTransaction()) {
            throw SifException::conflict('Recipient payment request read requires a SIF transaction');
        }
        // $column is selected exclusively by the two fixed methods above.
        $stmt = $db->prepare('SELECT * FROM shared_recipient_payment_request WHERE '
            . $column . ' = ?' . ($lock ? ' FOR UPDATE' : ''));
        if ($stmt === false || !$stmt->execute([$value])) {
            throw SifException::unavailable('Recipient payment request is unavailable');
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('Recipient payment request could not be read');
            }
            return null;
        }
        if (!is_array($row)) throw SifException::unavailable('Recipient payment request is malformed');
        return $row;
    }
}
