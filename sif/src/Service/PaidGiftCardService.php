<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;

/**
 * Internal consumer boundary. Never call from the browser or a return URL.
 * The caller resolves the current buyer email and supplies a trusted renderer.
 */
final class PaidGiftCardService
{
    public function __construct(private GiftCardCustody $custody)
    {
    }

    /**
     * @param callable(array): string $render receives only the frozen card fields.
     */
    public function prepare(\PDO $db, string $notificationUuid, string $buyerEmail, callable $render, bool $allowCreate = true, bool $includeBuyerSubjectCode = false): ?array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Gift card generation requires committed purchase data');
        }
        $this->assertUuid($notificationUuid);
        $notice = $this->one($db, 'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?', [$notificationUuid]);
        $payload = json_decode((string) ($notice['PAYLOAD_JSON'] ?? ''), true);
        $uuid = (string) ($payload['uuid_entitlement'] ?? '');
        $this->assertUuid($uuid);
        $lock = 'uc017_card_' . $uuid;
        $locked = $this->one($db, 'SELECT GET_LOCK(?, 10) AS acquired', [$lock]);
        if ((string) ($locked['acquired'] ?? '') !== '1') {
            throw new \RuntimeException('Gift card custody lock unavailable');
        }

        try {
            // Re-read the committed identities under the per-entitlement lock.
            $notice = $this->one($db, 'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?', [$notificationUuid]);
            $payload = json_decode((string) ($notice['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
            $giftId = $payload['gift_id'] ?? null;
            $order = (string) ($payload['ds_order'] ?? '');
            $invoice = (string) ($notice['UUID_FACTURA'] ?? '');
            $payment = (string) ($notice['UUID_PAYMENT'] ?? '');
            $this->assertUuid($invoice);
            $this->assertUuid($payment);

            $email = strtolower(trim($buyerEmail));
            if (($notice['TEMPLATE_CODE'] ?? null) !== 'GIFT_PAYMENT_CONFIRMED'
                || ($notice['RECIPIENT_TYPE'] ?? null) !== 'COMPRADOR'
                || ($payload['source_type'] ?? null) !== 'REGAL'
                || ($payload['uuid_entitlement'] ?? null) !== $uuid
                || !is_int($giftId) || $giftId < 1
                || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
                || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || !hash_equals((string) ($notice['RECIPIENT_HASH'] ?? ''), hash('sha256', $email))) {
                throw new \RuntimeException('Gift notification authorization mismatch');
            }

            $origin = $this->one($db, "SELECT e.CODE_HASH, e.STATUS AS entitlement_status,
                e.EXPIRES_AT, e.FACE_VALUE, e.CURRENCY AS entitlement_currency,
                e.RULE_SNAPSHOT_JSON, e.ORIGIN_UUID_OPERATION,
                o.SOURCE_TYPE, o.SOURCE_ID, o.OPERATION_TYPE, o.STATUS AS operation_status,
                o.UUID_FACTURA, o.UUID_PAYMENT, o.NET_AMOUNT, o.CURRENCY AS operation_currency,
                p.TIPUS_MOVIMENT, p.ESTAT, p.DS_ORDER, p.IMPORT, p.DATA_MOVIMENT,
                i.SOURCE_TYPE AS intent_source, i.SOURCE_ID AS intent_source_id,
                i.DS_ORDER AS intent_order, i.EXPECTED_AMOUNT, i.CURRENCY AS intent_currency,
                i.SNAPSHOT_JSON
                FROM commercial_entitlement e
                JOIN commercial_operation o ON o.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
                JOIN payment_transaction p ON p.UUID_PAYMENT = o.UUID_PAYMENT
                JOIN redsys_payment_intent i ON i.UUID_INTENT = o.UUID_INTENT
                WHERE e.UUID_ENTITLEMENT = ? AND e.ENTITLEMENT_TYPE = 'GIFT'", [$uuid]);

            $snapshot = json_decode((string) ($origin['SNAPSHOT_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
            $rule = json_decode((string) ($origin['RULE_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
            $gift = $snapshot['gift'] ?? null;

            if (!is_array($gift) || !is_array($rule)
                || ($origin['SOURCE_TYPE'] ?? null) !== 'REGAL'
                || ($origin['OPERATION_TYPE'] ?? null) !== 'GIFT_PURCHASE'
                || (string) ($origin['SOURCE_ID'] ?? '') !== (string) $giftId
                || !in_array($origin['operation_status'] ?? null, ['PAID', 'INVOICED', 'COMPLETED'], true)
                || !in_array($origin['entitlement_status'] ?? null, ['ACTIVE', 'ISSUED'], true)
                || ($origin['UUID_FACTURA'] ?? null) !== $invoice
                || ($origin['UUID_PAYMENT'] ?? null) !== $payment
                || ($origin['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
                || ($origin['ESTAT'] ?? null) !== 'CONFIRMED'
                || ($origin['DS_ORDER'] ?? null) !== $order
                || ($origin['intent_order'] ?? null) !== $order
                || ($origin['intent_source'] ?? null) !== 'REGAL'
                || (string) ($origin['intent_source_id'] ?? '') !== (string) $giftId
                || (string) ($gift['ID'] ?? '') !== (string) $giftId
                || (string) ($rule['legacy_gift_id'] ?? '') !== (string) $giftId
                || ($snapshot['operation']['uuid'] ?? null) !== ($origin['ORIGIN_UUID_OPERATION'] ?? null)
                || !hash_equals((string) ($origin['CODE_HASH'] ?? ''), hash('sha256', trim((string) ($gift['CODI'] ?? ''))))
                || !hash_equals($email, strtolower(trim((string) ($gift['MAILC'] ?? ''))))
                || strtoupper(trim((string) ($gift['CCURS'] ?? ''))) !== ($rule['legacy_course_code'] ?? null)) {
                throw new \RuntimeException('Gift purchase cannot authorize a card');
            }
            if (is_float($origin['FACE_VALUE'])) {
                throw new \RuntimeException('Gift card amount lost decimal precision');
            }
            $cents = DecimalAmount::cents($origin['FACE_VALUE']);
            if ($cents <= 0) {
                throw new \RuntimeException('Gift card amount is invalid');
            }
            foreach ([$origin['NET_AMOUNT'], $origin['IMPORT'], $origin['EXPECTED_AMOUNT'], $gift['IMPORT'] ?? null] as $amount) {
                if (is_float($amount) || DecimalAmount::cents($amount) !== $cents) {
                    throw new \RuntimeException('Gift purchase amount mismatch');
                }
            }
            foreach (['entitlement_currency', 'operation_currency', 'intent_currency'] as $field) {
                if (($origin[$field] ?? null) !== 'EUR') {
                    throw new \RuntimeException('Gift purchase currency mismatch');
                }
            }
            $expires = trim((string) ($origin['EXPIRES_AT'] ?? ''));
            if (GiftValidityPolicy::isUnavailable($origin['EXPIRES_AT'] ?? null)) {
                throw new \RuntimeException('Gift card entitlement validity unavailable or expired');
            }

            $card = self::cardFields($gift);
            // Hash only the immutable intent, never publish its contents in
            // metadata, logs, outbox, filenames or HTTP responses.
            if (array_key_exists('web_gift_card', $snapshot)) {
                if (!is_array($snapshot['web_gift_card'])) {
                    throw new \RuntimeException('Gift WEB card proof invalid');
                }
                // The paid, authorized consumer only reads the exact PDF pinned
                // before payment. Missing or divergent files never fall back to render.
                $result = (new WebGiftCardHttpsClient())
                    ->download($giftId, WebGiftCardReservationCustody::fields($gift), $snapshot['web_gift_card'], [
                        'uuid_payment'=>$payment,'uuid_invoice'=>$invoice,
                        'uuid_entitlement'=>$uuid,'uuid_notification'=>$notificationUuid,
                    ]);
            } else {
                // Preserve previous intents and their original SIF custody.
                $result = $this->custody->getOrCreate(
                    $uuid, hash('sha256', $origin['SNAPSHOT_JSON']),
                    static fn (): string => $render($card), $allowCreate
                );
            }
            if ($result !== null) {
                $result['expires_at'] = $expires !== '' ? $expires : null;
                $result['buyer_name'] = is_string($gift['NOMC'] ?? null) ? trim($gift['NOMC']) : '';
                $result['course_title'] = $card['course_title'];
                $result['amount'] = DecimalAmount::format($cents);
                $result['ds_order'] = $order;
                $result['purchase_date'] = (string) $origin['DATA_MOVIMENT'];
                // Only the private purchase composer opts in; never expose in custody metadata or recovery API.
                if ($includeBuyerSubjectCode) $result['buyer_subject_code'] = $card['code'];
            }
            return $result;
        } finally {
            $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
            if (!$stmt || !$stmt->execute([$lock]) || (string) $stmt->fetchColumn() !== '1') {
                throw new \RuntimeException('Gift card custody lock release uncertain');
            }
        }
    }

    public static function cardFields(array $gift): array
    {
        $style = $gift['ESTIL'] ?? null;
        if ((!is_int($style) && !is_string($style))
            || preg_match('/^[1-9][0-9]?$/D', (string) $style) !== 1
            || !array_key_exists('DEDICATORIA', $gift)) {
            throw new \RuntimeException('Gift card personalization requires reconciliation');
        }
        foreach (['CCURS', 'NOM_CURS', 'DESTI', 'ORIGEN', 'CODI'] as $field) {
            if (!is_string($gift[$field] ?? null)) {
                throw new \RuntimeException('Incomplete frozen gift card fields');
            }
        }
        if (trim($gift['CODI']) === '' || trim($gift['CCURS']) === '' || trim($gift['NOM_CURS']) === '') {
            throw new \RuntimeException('Incomplete frozen gift card identity');
        }
        if ($gift['DEDICATORIA'] !== null && !is_string($gift['DEDICATORIA'])) {
            throw new \RuntimeException('Invalid gift dedication');
        }
        return [
            'course_code' => $gift['CCURS'],
            'course_title' => $gift['NOM_CURS'],
            'style' => 'estil-' . $style,
            'recipient' => $gift['DESTI'],
            'dedication' => $gift['DEDICATORIA'] ?? '',
            'sender' => $gift['ORIGEN'],
            'code' => trim($gift['CODI']),
        ];
    }

    private function assertUuid(string $uuid): void
    {
        if (preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw new \RuntimeException('Invalid gift notification identity');
        }
    }

    private function one(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw new \RuntimeException('Gift card authority could not be read');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new \RuntimeException('Gift card authority not found');
        }
        return $row;
    }
}
