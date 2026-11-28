<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * #2039 candidate: read-only fiscal delivery planning. No authorization,
 * outbox write, claim or SMTP. A future producer MUST recheck under a
 * common invoice lock shared with UC049 manual enqueue before writing.
 */
final class GiftFiscalDeliveryPlanner
{
    public const TEMPLATE = 'GIFT_FISCAL_INVOICE';
    public const POLICY = 'REGAL_PAY_FISCAL_DELIVERY_V1';

    public function inspect(\PDO $db, string $invoiceUuid, ?string $dispatchUuid = null): array
    {
        $proof = (new GiftFiscalDeliveryEvidence())->inspect($db, $invoiceUuid);
        if ($proof['delivery_scope'] === 'BUYER_SCOPE') {
            return self::plan($proof, [], []);
        }
        // Capture existing direct invoice/payment notifications, including
        // earlier policies and different contacts; unknown types block.
        // No personal addresses, PDFs or PAYLOAD_JSON need to leave this query.
        $notices = $this->rows($db, "SELECT UUID_NOTIFICATION, TEMPLATE_CODE,
            TEMPLATE_VERSION, RECIPIENT_TYPE, RECIPIENT_HASH, UUID_FACTURA,
            UUID_PAYMENT, IDEMPOTENCY_KEY, STATUS
            FROM notification_outbox
            WHERE UUID_FACTURA=? OR UUID_PAYMENT=?
            LIMIT 101", [$invoiceUuid, $proof['payment_uuid']]);
        if ($dispatchUuid !== null) {
            // Dispatch must reconcile the full history except its exact own
            // committed row. The composer checks that row against the rebuilt
            // candidate and its atomic enqueue audit, never just a UUID.
            if (count($notices)>100) throw SifException::conflict('REGAL fiscal history exceeds safe bound');
            $own = array_values(array_filter($notices, static fn(array $r): bool =>
                ($r['UUID_NOTIFICATION'] ?? null) === $dispatchUuid));
            if (count($own)!==1 || ($own[0]['TEMPLATE_CODE'] ?? null)!==self::TEMPLATE
                || !in_array($own[0]['STATUS'] ?? null,['PENDING','SENDING'],true)) {
                throw SifException::conflict('REGAL fiscal dispatch identity not unique or sendable');
            }
            $notices = array_values(array_filter($notices, static fn(array $r): bool =>
                ($r['UUID_NOTIFICATION'] ?? null) !== $dispatchUuid));
        }
        $documents = $this->rows($db, "SELECT ID, UUID_FACTURA, TIPUS, ESTAT, HASH_FITXER
            FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' LIMIT 2", [$invoiceUuid]);
        // This is a conservative preflight only. Separate reads can become
        // stale; never use the result as a durable enqueue authorization.
        return self::plan($proof, $notices, $documents);
    }

    /** Pure decision. A proposed message is not an authorized outbox row. */
    public static function plan(array $proof, array $notices, array $documents): array
    {
        $result = ['send_allowed'=>false, 'enqueue_allowed'=>false, 'message'=>null];
        foreach (['invoice_uuid','payment_uuid','intent_uuid'] as $field) {
            if (!is_string($proof[$field] ?? null)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $proof[$field]) !== 1) {
                throw SifException::conflict('REGAL fiscal plan identity missing');
            }
        }
        foreach (['fiscal_recipient_hash','buyer_hash','confirmation_sha256','alta_sha256'] as $field) {
            if (!is_string($proof[$field] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $proof[$field]) !== 1) {
                throw SifException::conflict('REGAL fiscal plan fingerprint missing');
            }
        }
        if (($proof['evidence_policy'] ?? null) !== GiftCheckoutFiscalEvidence::POLICY
            || ($proof['send_allowed'] ?? null) !== false) {
            throw SifException::conflict('REGAL fiscal plan provenance invalid');
        }
        $same = hash_equals($proof['buyer_hash'], $proof['fiscal_recipient_hash']);
        if (($proof['delivery_scope'] ?? null) !== ($same ? 'BUYER_SCOPE' : 'SEPARATE_REQUIRED')) {
            throw SifException::conflict('REGAL fiscal plan scope inconsistent');
        }
        if ($same) {
            // Not proof of delivery: the commercial attachment/ACK must be
            // independently established before declaring the invoice sent.
            return ['state'=>'BUYER_SCOPE'] + $result;
        }
        if (count($notices) > 100) return ['state'=>'REVIEW_REQUIRED'] + $result;
        $key = self::key($proof);
        $own = [];
        $commercial = [];
        foreach ($notices as $row) {
            if (!is_array($row)) return ['state'=>'REVIEW_REQUIRED'] + $result;
            $code = $row['TEMPLATE_CODE'] ?? null;
            // Only the exact buyer-scoped original and card-only resend
            // are known commercial types. A different or corrupt buyer
            // hash may conceal a fiscal attachment and must block.
            if (in_array($code, ['GIFT_PAYMENT_CONFIRMED','GIFT_CARD_RESEND'], true)
                && ($row['TEMPLATE_VERSION'] ?? null) === 'v1'
                && ($row['RECIPIENT_TYPE'] ?? null) === 'COMPRADOR'
                && ($row['UUID_FACTURA'] ?? null) === $proof['invoice_uuid']
                && ($row['UUID_PAYMENT'] ?? null) === $proof['payment_uuid']
                && ($row['RECIPIENT_HASH'] ?? null) === $proof['buyer_hash']) {
                if ($code === 'GIFT_PAYMENT_CONFIRMED') $commercial[] = $row;
                continue;
            }
            if ($code === self::TEMPLATE
                && ($row['TEMPLATE_VERSION'] ?? null) === 'v1'
                && ($row['RECIPIENT_TYPE'] ?? null) === 'FISCAL_CONTACT'
                && ($row['UUID_FACTURA'] ?? null) === $proof['invoice_uuid']
                && ($row['UUID_PAYMENT'] ?? null) === $proof['payment_uuid']
                && ($row['RECIPIENT_HASH'] ?? null) === $proof['fiscal_recipient_hash']
                && ($row['IDEMPOTENCY_KEY'] ?? null) === $key) {
                $own[] = $row;
                continue;
            }
            // Existing UC049 (even cancelled/QA), another fiscal policy,
            // unknown template or malformed row always needs reconciliation.
            return ['state'=>'EXISTING_NOTIFICATION_REVIEW'] + $result;
        }
        if (count($commercial) > 1 || count($own) > 1) return ['state'=>'REVIEW_REQUIRED'] + $result;
        if ($own !== []) {
            // Never report SENT or automatically retry from raw outbox state.
            return ['state'=>match ($own[0]['STATUS'] ?? null) {
                'PENDING'=>'EXISTING_PENDING',
                'SENDING'=>'AMBIGUOUS_REVIEW',
                'SENT'=>'ACCEPTANCE_REVIEW',
                default=>'EXISTING_NOTIFICATION_REVIEW',
            }] + $result;
        }
        if ($documents === []) return ['state'=>'WAITING_PDF'] + $result;
        if (count($documents) !== 1 || !is_array($documents[0])) {
            return ['state'=>'REVIEW_REQUIRED'] + $result;
        }
        $document = $documents[0];
        if (($document['UUID_FACTURA'] ?? null) !== $proof['invoice_uuid']
            || ($document['TIPUS'] ?? null) !== 'PDF') {
            return ['state'=>'REVIEW_REQUIRED'] + $result;
        }
        if (!in_array($document['ESTAT'] ?? null, ['READY','ARCHIVED'], true)) {
            return ['state'=>'WAITING_PDF'] + $result;
        }
        $id = $document['ID'] ?? null;
        $hash = $document['HASH_FITXER'] ?? null;
        if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id) !== 1
            || (int)$id > 2147483647 || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D',$hash) !== 1) {
            return ['state'=>'REVIEW_REQUIRED'] + $result;
        }
        $result['message'] = [
            'idempotency_key'=>$key, 'template_code'=>self::TEMPLATE,
            'template_version'=>'v1', 'recipient_type'=>'FISCAL_CONTACT',
            'recipient_hash'=>$proof['fiscal_recipient_hash'],
            'uuid_factura'=>$proof['invoice_uuid'], 'uuid_payment'=>$proof['payment_uuid'],
            'correlation_id'=>$key,
            'payload'=>[
                'purpose'=>self::POLICY, 'intent_uuid'=>$proof['intent_uuid'],
                'document_id'=>(int)$id, 'document_sha256'=>$hash,
                'confirmation_sha256'=>$proof['confirmation_sha256'],
                'alta_sha256'=>$proof['alta_sha256'],
                'recipient_policy'=>self::POLICY,
            ],
        ];
        // READY is only metadata; PDF bytes, authorization, duplicate fence
        // and atomic audit are still required. No writing path in this class.
        return ['state'=>'CANDIDATE_REQUIRES_AUTHORIZATION'] + $result;
    }

    private static function key(array $proof): string
    {
        return 'UC017|FISCAL|' . hash('sha256', self::POLICY . '|'
            . $proof['invoice_uuid'] . '|' . $proof['fiscal_recipient_hash']);
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || $stmt->execute($params) !== true) {
            throw SifException::unavailable('REGAL fiscal plan lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000','02000'], true)) {
            throw SifException::unavailable('REGAL fiscal plan lookup unavailable');
        }
        return $rows;
    }
}
