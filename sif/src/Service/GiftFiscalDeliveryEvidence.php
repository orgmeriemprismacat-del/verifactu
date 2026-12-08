<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * REGAL PAY provenance for an already issued invoice. Internal read-only
 * candidate for #2039, NOT permission to send or a UC069 confirmation.
 * Independent of card availability, expiry, consumption and commercial SMTP.
 */
final class GiftFiscalDeliveryEvidence
{
    /** No raw addresses, code, snapshot or PDF bytes in the returned proof. */
    public function inspect(\PDO $db, string $invoiceUuid): array
    {
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !self::uuid($invoiceUuid)) {
            throw SifException::conflict('REGAL fiscal evidence requires committed invoice identity');
        }
        $origin = $this->one($db, "SELECT o.UUID_OPERATION, o.UUID_FACTURA, o.UUID_PAYMENT,
            o.SOURCE_TYPE, o.SOURCE_ID, o.OPERATION_TYPE, o.STATUS AS operation_status,
            o.NET_AMOUNT, o.CURRENCY AS operation_currency,
            p.TIPUS_MOVIMENT, p.ESTAT, p.METODE, p.DS_ORDER, p.IMPORT,
            i.UUID_INTENT, i.DS_ORDER AS intent_order, i.SOURCE_TYPE AS intent_source,
            i.SOURCE_ID AS intent_source_id, i.IDPAG, i.STATUS AS intent_status,
            i.EXPECTED_AMOUNT, i.CURRENCY AS intent_currency, i.SNAPSHOT_JSON,
            e.UUID_ENTITLEMENT, e.CODE_HASH, e.FACE_VALUE, e.CURRENCY AS entitlement_currency,
            e.RULE_SNAPSHOT_JSON
            FROM commercial_operation o
            JOIN payment_transaction p ON p.UUID_PAYMENT=o.UUID_PAYMENT
            JOIN redsys_payment_intent i ON i.UUID_INTENT=o.UUID_INTENT
            JOIN commercial_entitlement e ON e.ORIGIN_UUID_OPERATION=o.UUID_OPERATION
            WHERE o.UUID_FACTURA=? AND o.SOURCE_TYPE='REGAL' AND e.ENTITLEMENT_TYPE='GIFT' LIMIT 2", [$invoiceUuid]);
        $current = $this->one($db, 'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO,
            BILLING_NIF_CIF, BILLING_EMAIL FROM factura WHERE UUID_FACTURA=? LIMIT 2', [$invoiceUuid]);
        $relation = $this->one($db, 'SELECT SOURCE_TYPE, SOURCE_ID FROM fact_rels
            WHERE UUID_FACTURA=? LIMIT 2', [$invoiceUuid]);
        $frozen = (new InvoiceDocumentSnapshotRepository())->loadFrozen($db, $invoiceUuid);
        try {
            $snapshot = json_decode((string) ($origin['SNAPSHOT_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
            $rule = json_decode((string) ($origin['RULE_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('REGAL fiscal evidence JSON invalid');
        }
        if (!is_array($rule)) {
            throw SifException::conflict('REGAL fiscal evidence entitlement rule missing');
        }
        $origin['entitlement_rule'] = $rule;
        if (!is_array($snapshot) || !is_array($snapshot['fiscal_checkout_evidence'] ?? null)) {
            throw SifException::conflict('REGAL checkout provenance missing');
        }
        GiftCheckoutFiscalEvidence::assertLinked($db, $snapshot, $snapshot['fiscal_checkout_evidence']);
        // Inspect every allocation on this CHARGE, not merely the matching
        // invoice join: a foreign or excess allocation must invalidate proof.
        $stmt = $db->prepare('SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
            FROM payment_allocation WHERE UUID_PAYMENT=?');
        if (!$stmt || !$stmt->execute([$origin['UUID_PAYMENT']])) {
            throw SifException::unavailable('REGAL fiscal allocations unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000','02000'], true)) {
            throw SifException::unavailable('REGAL fiscal allocations unavailable');
        }
        $origin['IMPORT_ASSIGNAT'] = DecimalAmount::format(self::assertAllocations(
            $rows, $invoiceUuid, self::cents($origin['IMPORT'] ?? null)
        ));
        $proof = self::assertBound($invoiceUuid, $origin, $snapshot, $current, $relation, $frozen);
        // Intent STATUS remains PENDING after settlement in this repository.
        // PROCESSED is the callback queue state, not the intent state.
        // Reuse the authoritative status service (signed bank evidence,
        // queue result and both committed UUIDs), rather than infer from CHARGE.
        $status = (new RedsysGiftPaymentStatusService(
            new RedsysPaymentIntentRepository(), new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator())
        ))->status($db, $origin['DS_ORDER'], (int) $origin['SOURCE_ID']);
        self::assertSettlement($status, $invoiceUuid, $proof['payment_uuid'], $origin['DS_ORDER']);
        // The public payment-status service deliberately supports historical
        // notifications without a signed-evidence journal. That compatibility
        // is not authority for this new automatic fiscal delivery policy.
        $receipt = $this->one($db, "SELECT e.PAYLOAD_HASH AS evidence_hash,
            e.IMPORT AS evidence_amount, e.RESPONSE_CODE AS evidence_response,
            e.STATUS AS evidence_status, n.PAYLOAD_HASH AS notification_hash,
            n.IMPORT AS notification_amount, n.RESPONSE_CODE AS notification_response,
            n.STATUS AS notification_status, n.SIGNATURE_VALID
            FROM redsys_signed_callback_evidence e
            JOIN redsys_notifications n ON n.DS_ORDER=e.DS_ORDER
                AND BINARY n.DS_ORDER=BINARY e.DS_ORDER
            WHERE e.DS_ORDER=? AND BINARY e.DS_ORDER=BINARY ? LIMIT 2",
            [$origin['DS_ORDER'], $origin['DS_ORDER']]);
        self::assertSignedReceipt($receipt, self::cents($origin['IMPORT']));
        return $proof;
    }

    /** Pure binding check; caller must separately authenticate journal and ALTA. */
    public static function assertBound(string $invoiceUuid, array $origin, array $snapshot,
        array $current, array $relation, array $frozen): array
    {
        $gift = $snapshot['gift'] ?? null;
        $scope = $snapshot['confirmed_gift_scope'] ?? null;
        $billing = $snapshot['confirmed_billing'] ?? null;
        $altaBilling = $frozen['payload']['billing'] ?? null;
        $evidence = $snapshot['fiscal_checkout_evidence'] ?? null;
        $id = $origin['SOURCE_ID'] ?? null;
        $order = $origin['DS_ORDER'] ?? null;
        if (!self::uuid($invoiceUuid)
            || ($origin['UUID_FACTURA'] ?? null) !== $invoiceUuid
            || !self::uuid($origin['UUID_PAYMENT'] ?? null)
            || !self::uuid($origin['UUID_OPERATION'] ?? null)
            || !self::uuid($origin['UUID_INTENT'] ?? null)
            || !self::uuid($origin['UUID_ENTITLEMENT'] ?? null)
            || ($origin['SOURCE_TYPE'] ?? null) !== 'REGAL'
            || ($origin['OPERATION_TYPE'] ?? null) !== 'GIFT_PURCHASE'
            || !in_array($origin['operation_status'] ?? null, ['PAID','INVOICED','COMPLETED'], true)
            || ($origin['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($origin['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($origin['METODE'] ?? null) !== 'REDSYS'
            || !is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || ($origin['intent_order'] ?? null) !== $order
            || ($origin['intent_source'] ?? null) !== 'REGAL'
            || !array_key_exists('IDPAG', $origin) || $origin['IDPAG'] !== null
            || ($origin['intent_status'] ?? null) !== 'PENDING'
            || (!is_string($id) && !is_int($id)) || preg_match('/^[1-9][0-9]*$/D', (string) $id) !== 1
            || (string) ($origin['intent_source_id'] ?? '') !== (string) $id
            || !is_array($origin['entitlement_rule'] ?? null)
            || (string) ($origin['entitlement_rule']['legacy_gift_id'] ?? '') !== (string) $id
            || ($relation['SOURCE_TYPE'] ?? null) !== 'REGAL'
            || (string) ($relation['SOURCE_ID'] ?? '') !== (string) $id
            || ($snapshot['operation']['uuid'] ?? null) !== $origin['UUID_OPERATION']
            || !is_array($gift) || (string) ($gift['ID'] ?? '') !== (string) $id
            || !is_array($scope) || (string) ($scope['gift_id'] ?? '') !== (string) $id
            || !is_string($gift['CODI'] ?? null) || trim($gift['CODI']) === ''
            || !is_string($origin['CODE_HASH'] ?? null)
            || !hash_equals(hash('sha256', trim($gift['CODI'])), $origin['CODE_HASH'])
            || ($scope['code_sha256'] ?? null) !== $origin['CODE_HASH']
            || !is_array($billing) || !is_array($altaBilling) || !is_array($evidence)) {
            throw SifException::conflict('REGAL invoice purchase evidence mismatch');
        }
        GiftCheckoutFiscalEvidence::assertSnapshot($snapshot, $evidence);
        foreach (['operation_currency','intent_currency','entitlement_currency'] as $field) {
            if (($origin[$field] ?? null) !== 'EUR') {
                throw SifException::conflict('REGAL fiscal currency mismatch');
            }
        }
        $cents = self::cents($origin['IMPORT'] ?? null);
        foreach ([$origin['NET_AMOUNT'] ?? null, $origin['EXPECTED_AMOUNT'] ?? null,
            $origin['FACE_VALUE'] ?? null, $origin['IMPORT_ASSIGNAT'] ?? null,
            $gift['IMPORT'] ?? null, $scope['amount'] ?? null,
            $frozen['payload']['totals']['total'] ?? null] as $amount) {
            if (self::cents($amount) !== $cents) {
                throw SifException::conflict('REGAL fiscal payment allocation mismatch');
            }
        }
        // Compare all confirmed fiscal fields, preserving types and values.
        // Object-key order is irrelevant; missing or changed fields fail closed.
        ksort($billing, SORT_STRING);
        ksort($altaBilling, SORT_STRING);
        if ($billing !== $altaBilling || ($frozen['payload']['type'] ?? null) !== 'F1') {
            throw SifException::conflict('REGAL PAY billing differs from immutable ALTA');
        }
        $email = self::email($billing['email'] ?? null);
        $buyer = self::email($gift['MAILC'] ?? null);
        if (GiftFiscalDeliveryPolicy::isInternalArchive($email)) {
            throw SifException::conflict('REGAL fiscal recipient is reserved for internal resguard');
        }
        Uc049FiscalAttachmentRecipientGuard::assertMatches($current, $frozen, $invoiceUuid, $email);
        return [
            'invoice_uuid' => $invoiceUuid,
            'payment_uuid' => $origin['UUID_PAYMENT'],
            'intent_uuid' => $origin['UUID_INTENT'],
            'ds_order' => $order,
            'gift_id' => (string) $id,
            'fiscal_recipient_hash' => hash('sha256', $email),
            'buyer_hash' => hash('sha256', $buyer),
            'delivery_scope' => hash_equals($email, $buyer) ? 'BUYER_SCOPE' : 'SEPARATE_REQUIRED',
            'confirmation_sha256' => $evidence['confirmation_sha256'],
            'alta_sha256' => $frozen['record']['hash'],
            'evidence_policy' => GiftCheckoutFiscalEvidence::POLICY,
            'send_allowed' => false,
        ];
    }

    /** Status service result must bind the exact fiscal and commercial settlement. */
    public static function assertSettlement(array $status, string $invoice, string $payment, string $order): void
    {
        if (($status['status'] ?? null) !== 'CONFIRMED'
            || ($status['queue_status'] ?? null) !== 'PROCESSED'
            || ($status['uuid_factura'] ?? null) !== $invoice
            || ($status['uuid_payment'] ?? null) !== $payment
            || ($status['ds_order'] ?? null) !== $order) {
            throw SifException::conflict('REGAL fiscal settlement is not confirmed');
        }
    }

    /** New automatic fiscal delivery needs positive, matching signed custody. */
    public static function assertSignedReceipt(array $receipt, int $chargeCents): void
    {
        $hash = $receipt['evidence_hash'] ?? null;
        $notificationHash = $receipt['notification_hash'] ?? null;
        $response = $receipt['evidence_response'] ?? null;
        if ($chargeCents <= 0
            || ($receipt['evidence_status'] ?? null) !== 'CAPTURED'
            || ($receipt['notification_status'] ?? null) !== 'VALIDATED'
            || !in_array($receipt['SIGNATURE_VALID'] ?? null, [1, '1', true], true)
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_string($notificationHash) || !hash_equals($hash, $notificationHash)
            || !is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || (int) $response > 99
            || ($receipt['notification_response'] ?? null) !== $response
            || self::cents($receipt['evidence_amount'] ?? null) !== $chargeCents
            || self::cents($receipt['notification_amount'] ?? null) !== $chargeCents) {
            throw SifException::conflict('REGAL fiscal signed bank receipt missing or inconsistent');
        }
    }

    /** Full committed CHARGE ledger; split lines are allowed, foreign rows are not. */
    public static function assertAllocations(array $rows, string $invoiceUuid, int $cents): int
    {
        if (!self::uuid($invoiceUuid) || $rows === [] || $cents <= 0) {
            throw SifException::conflict('REGAL fiscal allocation missing');
        }
        $sum = 0;
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['UUID_FACTURA'] ?? null) !== $invoiceUuid
                || ($row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT') {
                throw SifException::conflict('REGAL fiscal foreign allocation');
            }
            $value = self::cents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($value > $cents - $sum) {
                throw SifException::conflict('REGAL fiscal allocation exceeds CHARGE');
            }
            $sum += $value;
        }
        if ($sum !== $cents) {
            throw SifException::conflict('REGAL fiscal allocation differs from CHARGE');
        }
        return $sum;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) === 1;
    }

    private static function email(mixed $value): string
    {
        if (!is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value)
            || !filter_var(trim($value), FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('REGAL fiscal email evidence unavailable');
        }
        return strtolower(trim($value));
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::conflict('REGAL fiscal amount unavailable');
        }
        try { $cents = DecimalAmount::cents($value); }
        catch (\InvalidArgumentException) {
            throw SifException::conflict('REGAL fiscal amount unavailable');
        }
        if ($cents <= 0) {
            throw SifException::conflict('REGAL fiscal amount unavailable');
        }
        return $cents;
    }

    private function one(\PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || $stmt->execute($args) !== true) {
            throw SifException::unavailable('REGAL fiscal evidence read unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($stmt->errorCode() !== '00000' || count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('REGAL fiscal evidence missing or ambiguous');
        }
        return $rows[0];
    }
}
