<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * UC017/049 #2039: read-only candidate for linking PAY confirmation to the
 * committed gift purchase and immutable ALTA. NOT mail authorization.
 * Does not resolve addresses for transport, access PDF bytes or enqueue.
 * A future authorized producer must revalidate under its own concurrency fence.
 */
final class GiftFiscalDeliveryEvidenceReader
{
    public function inspect(\PDO $db, string $order, string $invoice, string $payment, string $entitlement): array
    {
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::unavailable('REGAL fiscal evidence requires committed reads');
        }
        foreach ([$invoice, $payment, $entitlement] as $uuid) {
            if (preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid) !== 1) {
                throw SifException::validation('REGAL fiscal evidence identity invalid');
            }
        }
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::validation('REGAL fiscal evidence order invalid');
        }
        // Query by order, not caller-selected fiscal recipient or mutable WEB data.
        $rows = self::rows($db, "SELECT i.SOURCE_TYPE AS intent_source, i.SOURCE_ID AS intent_source_id,
            i.EXPECTED_AMOUNT, i.CURRENCY AS intent_currency, i.SNAPSHOT_JSON,
            o.UUID_OPERATION, o.SOURCE_TYPE, o.SOURCE_ID, o.OPERATION_TYPE, o.STATUS AS operation_status,
            o.UUID_FACTURA, o.UUID_PAYMENT, o.NET_AMOUNT, o.CURRENCY AS operation_currency,
            p.TIPUS_MOVIMENT, p.ESTAT, p.DS_ORDER, p.IMPORT,
            e.UUID_ENTITLEMENT, e.CODE_HASH, e.FACE_VALUE, e.CURRENCY AS entitlement_currency,
            e.RULE_SNAPSHOT_JSON
            FROM redsys_payment_intent i
            JOIN commercial_operation o ON o.UUID_INTENT = i.UUID_INTENT
            JOIN payment_transaction p ON p.UUID_PAYMENT = o.UUID_PAYMENT
            JOIN commercial_entitlement e ON e.ORIGIN_UUID_OPERATION = o.UUID_OPERATION
            WHERE i.DS_ORDER = ? AND e.ENTITLEMENT_TYPE = 'GIFT' LIMIT 2", [$order]);
        $row = $rows[0] ?? null;
        if (count($rows) !== 1 || !is_array($row)
            || ($row['intent_source'] ?? null) !== 'REGAL'
            || ($row['SOURCE_TYPE'] ?? null) !== 'REGAL'
            || ($row['OPERATION_TYPE'] ?? null) !== 'GIFT_PURCHASE'
            || !in_array($row['operation_status'] ?? null, ['PAID','INVOICED','COMPLETED'], true)
            || ($row['UUID_FACTURA'] ?? null) !== $invoice
            || ($row['UUID_PAYMENT'] ?? null) !== $payment
            || ($row['UUID_ENTITLEMENT'] ?? null) !== $entitlement
            || ($row['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($row['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($row['DS_ORDER'] ?? null) !== $order) {
            throw SifException::conflict('REGAL fiscal evidence purchase identity mismatch');
        }
        try {
            $snapshot = json_decode((string) $row['SNAPSHOT_JSON'], true, 64, JSON_THROW_ON_ERROR);
            $rule = json_decode((string) $row['RULE_SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('REGAL fiscal evidence snapshot invalid');
        }
        $gift = $snapshot['gift'] ?? null;
        $scope = $snapshot['confirmed_gift_scope'] ?? null;
        $evidence = $snapshot['fiscal_checkout_evidence'] ?? null;
        if (!is_array($gift) || !is_array($scope) || !is_array($evidence) || !is_array($rule)) {
            throw SifException::conflict('REGAL fiscal evidence requires original PAY confirmation');
        }
        $giftId = $scope['gift_id'] ?? null;
        $code = $gift['CODI'] ?? null;
        if (!is_int($giftId) || $giftId <= 0
            || (string) ($gift['ID'] ?? '') !== (string) $giftId
            || (string) ($row['SOURCE_ID'] ?? '') !== (string) $giftId
            || (string) ($row['intent_source_id'] ?? '') !== (string) $giftId
            || (string) ($rule['legacy_gift_id'] ?? '') !== (string) $giftId
            || ($snapshot['operation']['uuid'] ?? null) !== ($row['UUID_OPERATION'] ?? null)
            || !is_string($code) || trim($code) === ''
            || !is_string($scope['code_sha256'] ?? null)
            || !hash_equals(hash('sha256', trim($code)), $scope['code_sha256'])
            || !hash_equals($scope['code_sha256'], (string) ($row['CODE_HASH'] ?? ''))) {
            throw SifException::conflict('REGAL fiscal evidence gift scope mismatch');
        }
        GiftCheckoutFiscalEvidence::assertLinked($db, $snapshot, $evidence);
        $amount = self::positiveCents($scope['amount'] ?? null);
        foreach ([$gift['IMPORT'] ?? null, $row['EXPECTED_AMOUNT'], $row['NET_AMOUNT'], $row['IMPORT'], $row['FACE_VALUE']] as $value) {
            if (self::positiveCents($value) !== $amount) {
                throw SifException::conflict('REGAL fiscal evidence amount mismatch');
            }
        }
        foreach (['intent_currency','operation_currency','entitlement_currency'] as $field) {
            if (($row[$field] ?? null) !== 'EUR') {
                throw SifException::conflict('REGAL fiscal evidence currency mismatch');
            }
        }
        $allocations = self::rows($db, 'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
            FROM payment_allocation WHERE UUID_PAYMENT = ?', [$payment]);
        self::assertAllocations($allocations, $invoice, $amount);
        $frozen = (new InvoiceDocumentSnapshotRepository())->loadFrozen($db, $invoice);
        $billing = $frozen['payload']['billing'] ?? null;
        self::assertBilling($snapshot['confirmed_billing'] ?? null, $billing);
        if (($frozen['invoice']['type'] ?? null) !== 'F1'
            || self::positiveCents($frozen['payload']['totals']['total'] ?? null) !== $amount) {
            throw SifException::conflict('REGAL fiscal evidence ALTA amount or type mismatch');
        }
        $current = self::rows($db, 'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL
            FROM factura WHERE UUID_FACTURA = ? LIMIT 2', [$invoice]);
        if (count($current) !== 1) {
            throw SifException::conflict('REGAL fiscal evidence invoice unavailable');
        }
        $email = strtolower(trim($billing['email']));
        Uc049FiscalAttachmentRecipientGuard::assertMatches($current[0], $frozen, $invoice, $email);
        $buyer = strtolower(trim((string) ($gift['MAILC'] ?? '')));
        if (!filter_var($buyer, FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('REGAL fiscal evidence buyer unavailable');
        }
        return [
            'state' => 'PAY_ALTA_CHARGE_LINKED',
            'delivery_scope' => hash_equals($buyer, $email) ? 'BUYER_SCOPE' : 'SEPARATE_REQUIRED',
            'invoice_uuid' => $invoice,
            'recipient_sha256' => hash('sha256', $email),
            'alta_sha256' => $frozen['record']['hash'],
            'confirmation_sha256' => $evidence['confirmation_sha256'],
            'mailbox_authorization' => 'NOT_PROVEN',
            'send_allowed' => false,
        ];
    }

    /** Compare confirmed fiscal fields, not just email; key order is irrelevant. */
    public static function assertBilling(mixed $confirmed, mixed $alta): void
    {
        if (!is_array($confirmed) || !is_array($alta)) {
            throw SifException::conflict('REGAL fiscal evidence billing missing');
        }
        foreach (['name','nif','address','cp','city','province','country','email','id_type','id_country'] as $field) {
            $a = $confirmed[$field] ?? null;
            $b = $alta[$field] ?? null;
            if (in_array($field, ['id_type','id_country'], true) && $a === null && $b === null) {
                continue;
            }
            if (!is_string($a) || !is_string($b) || $a !== $b
                || ($field !== 'province' && trim($a) === '')) {
                throw SifException::conflict('REGAL fiscal evidence billing differs from ALTA');
            }
        }
        if (!filter_var($confirmed['email'], FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('REGAL fiscal evidence fiscal email invalid');
        }
    }

    public static function assertAllocations(array $rows, string $invoice, int $cents): void
    {
        if ($rows === [] || $cents <= 0) {
            throw SifException::conflict('REGAL fiscal evidence allocation missing');
        }
        $sum = 0;
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['UUID_FACTURA'] ?? null) !== $invoice
                || ($row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT') {
                throw SifException::conflict('REGAL fiscal evidence foreign allocation');
            }
            $value = self::positiveCents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($value > $cents - $sum) {
                throw SifException::conflict('REGAL fiscal evidence allocation exceeds CHARGE');
            }
            $sum += $value;
        }
        if ($sum !== $cents) {
            throw SifException::conflict('REGAL fiscal evidence allocation differs from CHARGE');
        }
    }

    private static function positiveCents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', (string) $value) !== 1) {
            throw SifException::conflict('REGAL fiscal evidence amount invalid');
        }
        try { $cents = DecimalAmount::cents($value); }
        catch (\InvalidArgumentException) {
            throw SifException::conflict('REGAL fiscal evidence amount invalid');
        }
        if ($cents <= 0) {
            throw SifException::conflict('REGAL fiscal evidence amount invalid');
        }
        return $cents;
    }

    private static function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) {
            throw SifException::unavailable('REGAL fiscal evidence read unavailable');
        }
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
