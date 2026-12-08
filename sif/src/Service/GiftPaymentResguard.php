<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * An internal receipt is NOT a copy of the buyer's MIME message. The latter
 * contains a bearer credential in the card PDF. Never read or render that PDF
 * here, nor copy arbitrary buyer snapshot fields into the internal message.
 */
final class GiftPaymentResguard
{
    public const CODE = 'GIFT_PAYMENT_RESGUARD';
    public const ROLE = 'RESGUARD';

    public static function key(string $order): string
    {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw new \RuntimeException('Invalid gift receipt order');
        }
        return 'NOTIFY|' . self::CODE . '|ORDER:' . $order;
    }

    /** DEV sends only to QA; PRE/PROD preserve independent, credential-free archive. */
    public static function smtpAllowed(): bool
    {
        return getenv('SIF_ENV') === 'development'
            || (getenv('SIF_ENV') === 'preproduction'
                && PaymentResguardCopyPolicy::shouldArchive('preproduction', true))
            || (getenv('SIF_ENV') === 'production'
                && PrivatePaymentNotificationWorker::giftSmtpReady()
                && PaymentResguardCopyPolicy::shouldArchive('production', true));
    }

    public static function command(string $order, int $giftId, string $invoice, string $payment): array
    {
        if ($giftId <= 0 || !self::uuid($invoice) || !self::uuid($payment)) {
            throw new \RuntimeException('Invalid gift receipt identity');
        }
        return [
            'idempotency_key' => self::key($order),
            'template_code' => self::CODE,
            'template_version' => 'v1',
            'recipient_type' => self::ROLE,
            'recipient_hash' => hash('sha256', PaymentResguardCopyPolicy::RECIPIENT),
            'uuid_factura' => $invoice,
            'uuid_payment' => $payment,
            'correlation_id' => 'REDSYS|' . $order,
            'payload' => ['source_type' => 'REGAL', 'gift_id' => $giftId, 'ds_order' => $order],
        ];
    }

    public function prepare(\PDO $sif, array $row): array
    {
        $p = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($p) || count($p) !== 3 || ($p['source_type'] ?? null) !== 'REGAL'
            || !is_int($p['gift_id'] ?? null) || !is_string($p['ds_order'] ?? null)) {
            throw new \RuntimeException('Invalid gift receipt payload');
        }
        $order = $p['ds_order'];
        $invoice = (string) ($row['UUID_FACTURA'] ?? '');
        $payment = (string) ($row['UUID_PAYMENT'] ?? '');
        $command = self::command($order, $p['gift_id'], $invoice, $payment);
        foreach (['idempotency_key', 'template_code', 'template_version', 'recipient_type',
            'recipient_hash', 'uuid_factura', 'uuid_payment', 'correlation_id'] as $field) {
            if (($row[strtoupper($field)] ?? null) !== $command[$field]) {
                throw new \RuntimeException('Gift receipt envelope mismatch');
            }
        }

        // Reconcile the independent internal role with the immutable buyer
        // command produced in the same purchase transaction, not live WEB.
        $buyer = (new NotificationOutboxRepository(new UuidGenerator()))
            ->findByIdempotencyKey($sif, 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:' . $order);
        $bp = json_decode((string) ($buyer['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($buyer) || !is_array($bp)
            || ($buyer['TEMPLATE_CODE'] ?? null) !== 'GIFT_PAYMENT_CONFIRMED'
            || ($buyer['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($buyer['RECIPIENT_TYPE'] ?? null) !== 'COMPRADOR'
            || ($buyer['UUID_FACTURA'] ?? null) !== $invoice
            || ($buyer['UUID_PAYMENT'] ?? null) !== $payment
            || ($buyer['CORRELATION_ID'] ?? null) !== $command['correlation_id']
            || ($bp['source_type'] ?? null) !== 'REGAL'
            || ($bp['gift_id'] ?? null) !== $p['gift_id']
            || ($bp['ds_order'] ?? null) !== $order
            || !self::uuid((string) ($bp['uuid_entitlement'] ?? ''))) {
            throw new \RuntimeException('Gift receipt purchase identity mismatch');
        }

        $status = (new RedsysGiftPaymentStatusService(
            new RedsysPaymentIntentRepository(), new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator())
        ))->status($sif, $order, $p['gift_id']);
        if (!self::settlementReady($status, $invoice, $payment)) {
            return ['ready' => false, 'reason' => 'WAIT_SETTLEMENT'];
        }

        // Match the entitlement, commercial operation, intent and bank charge.
        // Neither the mail payload nor live WEB is evidence of the purchase.
        $stmt = $sif->prepare("SELECT e.RULE_SNAPSHOT_JSON, e.FACE_VALUE, e.CURRENCY AS right_currency, e.CODE_HASH, e.EXPIRES_AT,
            o.UUID_OPERATION, o.SOURCE_TYPE, o.SOURCE_ID, o.OPERATION_TYPE, o.STATUS AS operation_status,
            o.UUID_FACTURA, o.UUID_PAYMENT, o.NET_AMOUNT, o.CURRENCY AS operation_currency,
            p.TIPUS_MOVIMENT, p.ESTAT, p.METODE, p.DS_ORDER, p.IMPORT, p.DATA_MOVIMENT, f.NUM_VISIBLE,
            i.SOURCE_TYPE AS intent_source, i.SOURCE_ID AS intent_source_id, i.DS_ORDER AS intent_order,
            i.EXPECTED_AMOUNT, i.CURRENCY AS intent_currency, i.SNAPSHOT_JSON
            FROM commercial_entitlement e
            JOIN commercial_operation o ON o.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
            JOIN payment_transaction p ON p.UUID_PAYMENT = o.UUID_PAYMENT
            JOIN factura f ON f.UUID_FACTURA = o.UUID_FACTURA
            JOIN redsys_payment_intent i ON i.UUID_INTENT = o.UUID_INTENT
            WHERE e.UUID_ENTITLEMENT = ? AND e.ENTITLEMENT_TYPE = 'GIFT' LIMIT 2");
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$bp['uuid_entitlement']])) {
            throw new \RuntimeException('Gift receipt purchase lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || $stmt->errorCode() !== '00000') {
            throw new \RuntimeException('Gift receipt purchase evidence ambiguous');
        }
        $o = $rows[0];
        $snapshot = json_decode((string) $o['SNAPSHOT_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $rule = json_decode((string) $o['RULE_SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
        $gift = $snapshot['gift'] ?? null;
        if (!is_array($gift) || !is_array($rule)
            || $o['SOURCE_TYPE'] !== 'REGAL' || $o['OPERATION_TYPE'] !== 'GIFT_PURCHASE'
            || (string) $o['SOURCE_ID'] !== (string) $p['gift_id']
            || !in_array($o['operation_status'], ['PAID', 'INVOICED', 'COMPLETED'], true)
            || $o['UUID_FACTURA'] !== $invoice || $o['UUID_PAYMENT'] !== $payment
            || $o['TIPUS_MOVIMENT'] !== 'CHARGE' || $o['ESTAT'] !== 'CONFIRMED' || $o['METODE'] !== 'REDSYS'
            || $o['DS_ORDER'] !== $order || $o['intent_order'] !== $order
            || $o['intent_source'] !== 'REGAL' || (string) $o['intent_source_id'] !== (string) $p['gift_id']
            || (string) ($gift['ID'] ?? '') !== (string) $p['gift_id']
            || (string) ($rule['legacy_gift_id'] ?? '') !== (string) $p['gift_id']
            || ($snapshot['operation']['uuid'] ?? null) !== $o['UUID_OPERATION']
            || !is_string($gift['MAILC'] ?? null)
            || !filter_var(strtolower(trim($gift['MAILC'])), FILTER_VALIDATE_EMAIL)
            || !hash_equals((string) ($buyer['RECIPIENT_HASH'] ?? ''), hash('sha256', strtolower(trim($gift['MAILC']))))) {
            throw new \RuntimeException('Gift receipt purchase origin mismatch');
        }
        // Missing historical provenance is a manual review, never a backfill.
        $evidence = $snapshot['fiscal_checkout_evidence'] ?? null;
        if (!is_array($evidence)) {
            throw new \RuntimeException('Gift receipt authenticated checkout evidence missing');
        }
        GiftCheckoutFiscalEvidence::assertLinked($sif, $snapshot, $evidence);
        foreach (['right_currency', 'operation_currency', 'intent_currency'] as $field) {
            if ($o[$field] !== 'EUR') {
                throw new \RuntimeException('Gift receipt currency mismatch');
            }
        }
        $amount = self::confirmedAmount($o['IMPORT'], [
            $o['FACE_VALUE'], $o['NET_AMOUNT'], $o['EXPECTED_AMOUNT'], $gift['IMPORT'] ?? null,
        ]);
        // Only enrich the already verified purchase with frozen contact and
        // commercial text; the code itself is never passed to the renderer.
        $code = $gift['CODI'] ?? null;
        if (!is_string($code) || trim($code) === ''
            || !hash_equals((string) $o['CODE_HASH'], hash('sha256', trim($code)))) {
            throw new \RuntimeException('Gift receipt credential provenance mismatch');
        }
        $safe = static fn(mixed $value): string => OriginalPaymentMailTemplate::giftResguardField($value, $code);
        $paidAt = '';
        $expiry = '';
        try {
            $movement = $o['DATA_MOVIMENT'] ?? null;
            $expectedExpiry = GiftValidityPolicy::expiryFromMovement($movement);
            $paidAt = (new \DateTimeImmutable(substr($movement, 0, 19),
                new \DateTimeZone('Europe/Madrid')))->format('d/m/Y H:i:s');
            if (is_string($o['EXPIRES_AT'] ?? null)
                && substr($o['EXPIRES_AT'], 0, 19) === $expectedExpiry) {
                $expiry = (new \DateTimeImmutable($expectedExpiry, new \DateTimeZone('UTC')))
                    ->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('d/m/Y H:i:s');
            }
        } catch (\Prisma\Sif\Exception\SifException $error) {
            // Missing/invalid historic dates must not invent a date or block
            // an otherwise proven payment receipt.
        }
        $number = (string) ($o['NUM_VISIBLE'] ?? '');
        if ($number !== (string) ($bp['num_visible'] ?? '')) {
            $number = ''; // Do not display an uncorroborated fiscal reference.
        }
        return self::render($order, $p['gift_id'], $amount,
            $safe($gift['NOMC'] ?? null), $safe($gift['NOM_CURS'] ?? null),
            $safe($paidAt), $safe($number), $safe($expiry));
    }

    /** Only an in-progress valid callback may be postponed without a claim. */
    public static function settlementReady(array $status, string $invoice, string $payment): bool
    {
        if (($status['status'] ?? null) === 'PROCESSING') {
            return false;
        }
        if (($status['status'] ?? null) !== 'CONFIRMED'
            || ($status['queue_status'] ?? null) !== 'PROCESSED'
            || ($status['uuid_factura'] ?? null) !== $invoice
            || ($status['uuid_payment'] ?? null) !== $payment) {
            throw new \RuntimeException('Gift receipt settlement not proven');
        }
        return true;
    }

    /** No floating-point coercion and no rounding of conflicting evidence. */
    public static function confirmedAmount(mixed $charge, array $amounts): string
    {
        if ((!is_string($charge) && !is_int($charge)) || DecimalAmount::cents($charge) <= 0) {
            throw new \RuntimeException('Gift receipt amount invalid');
        }
        $cents = DecimalAmount::cents($charge);
        foreach ($amounts as $amount) {
            if ((!is_string($amount) && !is_int($amount)) || DecimalAmount::cents($amount) !== $cents) {
                throw new \RuntimeException('Gift receipt amount mismatch');
            }
        }
        return DecimalAmount::format($cents);
    }

    /** Receives only explicit presentation fields, never a buyer message or card. */
    public static function render(
        string $order, int $giftId, string $amount,
        string $buyer = '', string $course = '', string $paidAt = '',
        string $invoice = '', string $expiry = ''
    ): array {
        self::key($order);
        return ['ready' => true, 'to' => PaymentResguardCopyPolicy::RECIPIENT]
            + OriginalPaymentMailTemplate::giftResguard(
                $order, $giftId, $amount, $buyer, $course, $paidAt, $invoice, $expiry
            ) + [
                'attachments' => [],
                'archive_payment_copy' => false,
                'dev_qa_banner' => 'ORIGINAL_PAYMENT',
            ];
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value) === 1;
    }
}
