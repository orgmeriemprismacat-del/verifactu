<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;

/**
 * Protect an ordinary manual receipt against a SECOND distinct external alias
 * of the same identity type on new-key replay. The original payment row is
 * already locked by the repository's external receipt lookup.
 *
 * SELECT only; aliases are still claimed by PaymentRepository under savepoint.
 */
final class Uc002ManualReceiptAliasConsistency
{
    public static function assert(PDO $db, array $payload, string $uuidPayment): void
    {
        if (!$db->inTransaction() || $uuidPayment === '') {
            throw SifException::conflict('UC002 receipt alias inspection requires locked transaction');
        }
        $stmt = $db->prepare('SELECT RECEIPT_TYPE, RECEIPT_VALUE
            FROM payment_external_receipt_claim
            WHERE UUID_PAYMENT = ? ORDER BY RECEIPT_TYPE, RECEIPT_VALUE
            LIMIT 51 FOR UPDATE');
        if (!$stmt instanceof PDOStatement || $stmt->execute([$uuidPayment]) !== true) {
            throw SifException::conflict('UC002 confirmed receipt aliases cannot be verified');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 50) {
            throw SifException::conflict('UC002 original receipt has ambiguous alias history');
        }
        $original = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['RECEIPT_TYPE'] ?? null)
                || !is_string($row['RECEIPT_VALUE'] ?? null)) {
                throw SifException::conflict('UC002 receipt alias data is not trustworthy');
            }
            $type = match ($row['RECEIPT_TYPE']) {
                'BANK_REFERENCE', 'BANK_REF' => 'BANK_REFERENCE',
                'PROVIDER_REF' => 'PROVIDER_REF',
                'DS_ORDER' => 'DS_ORDER',
                default => throw SifException::conflict('UC002 unknown receipt alias type'),
            };
            $value = trim($row['RECEIPT_VALUE']);
            if ($value === '' || (isset($original[$type]) && $original[$type] !== $value)) {
                throw SifException::conflict('UC002 original receipt has conflicting aliases');
            }
            $original[$type] = $value;
        }
        foreach (['reference'=>'BANK_REFERENCE','provider_ref'=>'PROVIDER_REF','ds_order'=>'DS_ORDER'] as $key=>$type) {
            $incoming = $payload[$key] ?? null;
            if ($incoming === null || $incoming === '') continue;
            if (!is_string($incoming) || trim($incoming) === '') {
                throw SifException::conflict('UC002 invalid incoming receipt alias');
            }
            $value = trim($incoming);
            if (isset($original[$type]) && $original[$type] !== $value) {
                throw SifException::conflict('UC002 manual receipt cannot claim a second different external identity');
            }
        }
    }
}
