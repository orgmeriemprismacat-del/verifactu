<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;

/** Internal receipt of a settled gift purchase; not a card or fiscal delivery. */
final class GiftPaymentResguardService
{
    public const CODE = 'GIFT_PAYMENT_RESGUARD';

    public static function eligible(array $snapshot): bool
    {
        return in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            && getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') === '1'
            && is_array($snapshot['confirmed_billing'] ?? null)
            && is_array($snapshot['confirmed_gift_scope'] ?? null)
            && is_array($snapshot['fiscal_checkout_evidence'] ?? null);
    }

    public static function message(string $order, int $giftId, string $payment, string $buyerNotice): array
    {
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) || $giftId < 1
            || !self::uuid($payment) || !self::uuid($buyerNotice)) {
            throw new \RuntimeException('REGAL resguard identity invalid');
        }
        return [
            'idempotency_key' => 'NOTIFY|' . self::CODE . '|ORDER:' . $order,
            'template_code' => self::CODE, 'template_version' => 'v1',
            'recipient_type' => 'RESGUARD',
            'recipient_hash' => hash('sha256', PaymentResguardCopyPolicy::RECIPIENT),
            'uuid_factura' => null, 'uuid_payment' => $payment,
            'correlation_id' => 'REDSYS|' . $order,
            'payload' => [
                'source_type' => 'REGAL', 'ds_order' => $order,
                'gift_id' => $giftId, 'buyer_notification_uuid' => $buyerNotice,
            ],
        ];
    }

    public function prepare(PDO $db, array $row): array
    {
        $p = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($p) || !is_string($p['ds_order'] ?? null)
            || !is_int($p['gift_id'] ?? null) || !is_string($p['buyer_notification_uuid'] ?? null)) {
            throw new \RuntimeException('REGAL resguard payload invalid');
        }
        $order = $p['ds_order'];
        $giftId = $p['gift_id'];
        $payment = (string) ($row['UUID_PAYMENT'] ?? '');
        $expected = self::message($order, $giftId, $payment, $p['buyer_notification_uuid']);
        foreach ([
            'IDEMPOTENCY_KEY' => 'idempotency_key', 'TEMPLATE_CODE' => 'template_code',
            'TEMPLATE_VERSION' => 'template_version', 'RECIPIENT_TYPE' => 'recipient_type',
            'RECIPIENT_HASH' => 'recipient_hash', 'CORRELATION_ID' => 'correlation_id',
            'UUID_PAYMENT' => 'uuid_payment',
        ] as $key => $field) {
            if (($row[$key] ?? null) !== $expected[$field]) {
                throw new \RuntimeException('REGAL resguard envelope mismatch');
            }
        }
        $expectedPayload = $expected['payload'];
        ksort($p); ksort($expectedPayload);
        if ($p !== $expectedPayload || !empty($row['UUID_FACTURA'])) {
            throw new \RuntimeException('REGAL resguard payload mismatch');
        }
        $repo = new NotificationOutboxRepository(new UuidGenerator());
        $buyer = $repo->findByIdempotencyKey($db, 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:' . $order);
        $bp = json_decode((string) ($buyer['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        $invoice = (string) ($buyer['UUID_FACTURA'] ?? '');
        $entitlement = $bp['uuid_entitlement'] ?? null;
        if (!is_array($buyer) || !is_array($bp) || !self::uuid($invoice) || !is_string($entitlement) || !self::uuid($entitlement)
            || ($buyer['UUID_NOTIFICATION'] ?? null) !== $p['buyer_notification_uuid']
            || ($buyer['TEMPLATE_CODE'] ?? null) !== 'GIFT_PAYMENT_CONFIRMED'
            || ($buyer['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($buyer['RECIPIENT_TYPE'] ?? null) !== 'COMPRADOR'
            || ($buyer['UUID_PAYMENT'] ?? null) !== $payment
            || ($buyer['CORRELATION_ID'] ?? null) !== 'REDSYS|' . $order
            || ($bp['source_type'] ?? null) !== 'REGAL'
            || ($bp['ds_order'] ?? null) !== $order || ($bp['gift_id'] ?? null) !== $giftId) {
            throw new \RuntimeException('REGAL buyer notice mismatch');
        }
        $intents = new RedsysPaymentIntentRepository();
        $status = (new RedsysGiftPaymentStatusService(
            $intents, new RedsysNotificationRepository(), new RedsysCallbackQueueRepository(new UuidGenerator())
        ))->status($db, $order, $giftId);
        if (($status['status'] ?? null) === 'PROCESSING') {
            return ['ready' => false, 'reason' => 'WAIT_SETTLEMENT'];
        }
        if (($status['status'] ?? null) !== 'CONFIRMED' || ($status['queue_status'] ?? null) !== 'PROCESSED'
            || ($status['uuid_payment'] ?? null) !== $payment || ($status['uuid_factura'] ?? null) !== $invoice) {
            throw new \RuntimeException('REGAL resguard settlement not proven');
        }
        $q = $db->prepare("SELECT e.RULE_SNAPSHOT_JSON, e.FACE_VALUE, e.CURRENCY AS right_currency,
            o.UUID_OPERATION, o.SOURCE_TYPE, o.SOURCE_ID, o.OPERATION_TYPE, o.STATUS AS operation_status,
            o.UUID_FACTURA, o.UUID_PAYMENT, o.NET_AMOUNT, o.CURRENCY AS operation_currency,
            p.TIPUS_MOVIMENT, p.ESTAT, p.METODE, p.DS_ORDER, p.IMPORT, p.DATA_MOVIMENT,
            i.SOURCE_TYPE AS intent_source, i.SOURCE_ID AS intent_source_id, i.DS_ORDER AS intent_order,
            i.EXPECTED_AMOUNT, i.CURRENCY AS intent_currency, i.SNAPSHOT_JSON
            FROM commercial_entitlement e
            JOIN commercial_operation o ON o.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
            JOIN payment_transaction p ON p.UUID_PAYMENT = o.UUID_PAYMENT
            JOIN redsys_payment_intent i ON i.UUID_INTENT = o.UUID_INTENT
            WHERE e.UUID_ENTITLEMENT = ? AND e.ENTITLEMENT_TYPE = 'GIFT' LIMIT 2");
        if (!$q || !$q->execute([$entitlement])) throw new \RuntimeException('REGAL resguard evidence unavailable');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || $q->errorCode() !== '00000') throw new \RuntimeException('REGAL resguard evidence ambiguous');
        $o = $rows[0];
        $snapshot = json_decode((string) $o['SNAPSHOT_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $rule = json_decode((string) $o['RULE_SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
        $gift = $snapshot['gift'] ?? null;
        if (!is_array($gift) || !is_array($rule) || !is_array($snapshot['fiscal_checkout_evidence'] ?? null)
            || $o['SOURCE_TYPE'] !== 'REGAL' || $o['OPERATION_TYPE'] !== 'GIFT_PURCHASE'
            || (string) $o['SOURCE_ID'] !== (string) $giftId
            || !in_array($o['operation_status'], ['PAID', 'INVOICED', 'COMPLETED'], true)
            || $o['UUID_FACTURA'] !== $invoice || $o['UUID_PAYMENT'] !== $payment
            || $o['TIPUS_MOVIMENT'] !== 'CHARGE' || $o['ESTAT'] !== 'CONFIRMED' || $o['METODE'] !== 'REDSYS'
            || $o['DS_ORDER'] !== $order || $o['intent_order'] !== $order
            || $o['intent_source'] !== 'REGAL' || (string) $o['intent_source_id'] !== (string) $giftId
            || (string) ($gift['ID'] ?? '') !== (string) $giftId
            || (string) ($rule['legacy_gift_id'] ?? '') !== (string) $giftId
            || ($snapshot['operation']['uuid'] ?? null) !== $o['UUID_OPERATION']
            || !is_string($gift['MAILC'] ?? null)
            || !filter_var(strtolower(trim($gift['MAILC'])), FILTER_VALIDATE_EMAIL)
            || !hash_equals((string) ($buyer['RECIPIENT_HASH'] ?? ''), hash('sha256', strtolower(trim($gift['MAILC']))))) {
            throw new \RuntimeException('REGAL resguard origin mismatch');
        }
        GiftCheckoutFiscalEvidence::assertLinked($db, $snapshot, $snapshot['fiscal_checkout_evidence']);
        $cents = DecimalAmount::cents($o['IMPORT']);
        if ($cents <= 0) throw new \RuntimeException('REGAL resguard amount invalid');
        foreach ([$o['FACE_VALUE'], $o['NET_AMOUNT'], $o['EXPECTED_AMOUNT'], $gift['IMPORT'] ?? null] as $amount) {
            if (is_float($amount) || DecimalAmount::cents($amount) !== $cents) throw new \RuntimeException('REGAL resguard amount mismatch');
        }
        foreach (['right_currency', 'operation_currency', 'intent_currency'] as $field) {
            if ($o[$field] !== 'EUR') throw new \RuntimeException('REGAL resguard currency mismatch');
        }
        // Render solely operational metadata. No buyer PDF, fiscal data,
        // personal dedication, bearer token, or redemption code is read into the message.
        return self::render($order, $giftId, (string) ($gift['NOM_CURS'] ?? ''), DecimalAmount::format($cents), (string) $o['DATA_MOVIMENT']);
    }

    public static function render(string $order, int $giftId, string $title, string $amount, string $date): array
    {
        if (trim($title) === '' || trim($date) === '' || $giftId < 1) throw new \RuntimeException('REGAL resguard metadata missing');
        $subject = 'Resguard intern · Pagament REGAL confirmat';
        $lines = ['Pagament REGAL confirmat.', 'Referència de comanda: ' . $order,
            'ID intern del regal: ' . $giftId, 'Curs o val regal: ' . $title,
            'Import: ' . $amount . ' EUR', 'Data del cobrament: ' . $date,
            'Aquest resguard no és una factura ni una targeta regal.'];
        $html = '<!doctype html><html lang="ca"><body><h2>' . $subject . '</h2>';
        foreach ($lines as $line) $html .= '<p>' . htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        return ['ready' => true, 'to' => PaymentResguardCopyPolicy::RECIPIENT, 'subject' => $subject,
            'text' => implode("\n", $lines), 'html' => $html . '</body></html>', 'attachments' => [],
            'archive_payment_copy' => false, 'dev_qa_banner' => 'ORIGINAL_PAYMENT'];
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value) === 1;
    }
}
