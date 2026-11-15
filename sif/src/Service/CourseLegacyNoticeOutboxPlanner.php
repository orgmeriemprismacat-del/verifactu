<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Independent, bounded postcommit/outcome reconciliation.
 * Reads already-verified Redsys/CHARGE/F1 or signed declined callbacks and
 * stages recipient-scoped outbox items ONLY. Never modifies payment, fiscal,
 * Redsys queue, WEB, SMTP or documents.
 *
 * Private rollout cutoff is required: do not backfill historically sent
 * original WEB mail when importing legacy records.
 */
final class CourseLegacyNoticeOutboxPlanner
{
    private NotificationOutboxRepository $outbox;

    public function __construct(?NotificationOutboxRepository $outbox = null)
    {
        $this->outbox = $outbox ?? new NotificationOutboxRepository(new UuidGenerator());
    }

    /** @return array<string,int|bool|string> */
    public function run(\PDO $sif, string $startAt, bool $apply = false, int $limit = 20): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || ($apply && getenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED') !== '1')
            || $sif->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $limit < 1 || $limit > 30
            || !CourseLegacyNoticePolicy::validCutoff($startAt)) {
            throw SifException::forbidden('Course legacy notices require a bounded DEV postcommit cutoff');
        }
        $schema = $sif->query('SELECT DATABASE()');
        if (!$schema instanceof \PDOStatement || $schema->fetchColumn() !== 'sif_dev') {
            throw SifException::forbidden('Legacy notice planner is restricted to sif_dev');
        }
        $counts = [
            'ok' => true, 'read_only' => !$apply, 'status' => $apply ? 'ENQUEUE' : 'INSPECT',
            'scanned_confirmed' => 0, 'scanned_denied' => 0,
            'eligible_messages' => 0, 'enqueued' => 0, 'reused' => 0,
            'review' => 0,
        ];
        // Reconcile an incomplete legacy recipient set, not only its first
        // role. This also covers a manual partial migration/recovery without
        // endlessly rescanning fully emitted orders ahead of new candidates.
        // The canonical course mail is an immutable ownership witness.
        // Nothing is staged from an unconfirmed bank callback or stale WEB.
        $confirmed = $this->rows($sif,
            "SELECT n.UUID_NOTIFICATION, n.PAYLOAD_JSON, n.RECIPIENT_HASH,
                    n.UUID_FACTURA, n.UUID_PAYMENT, n.IDEMPOTENCY_KEY, n.CORRELATION_ID,
                    i.DS_ORDER, i.IDPAG, i.SOURCE_ID, i.SNAPSHOT_JSON, i.EXPECTED_AMOUNT,
                    f.NUM_VISIBLE, f.ESTAT_FACTURA, l.UUID_PAYMENT AS LINK_PAYMENT,
                    l.UUID_FACTURA AS LINK_INVOICE, p.ESTAT AS CHARGE_STATUS,
                    p.TIPUS_MOVIMENT, p.IMPORT AS CHARGE_AMOUNT,
                    p.DS_ORDER AS CHARGE_ORDER, p.IDPAG AS CHARGE_IDPAG,
                    bank.SIGNATURE_VALID, bank.RESPONSE_CODE, bank.STATUS AS BANK_STATUS,
                    bank.IMPORT AS BANK_AMOUNT
             FROM notification_outbox n
             JOIN redsys_payment_intent i ON i.DS_ORDER =
                    JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.ds_order'))
             JOIN redsys_notifications bank ON bank.DS_ORDER = i.DS_ORDER
                 AND BINARY bank.DS_ORDER = BINARY i.DS_ORDER
             JOIN course_payment_fiscal_link l ON l.DS_ORDER = i.DS_ORDER
                 AND BINARY l.DS_ORDER = BINARY i.DS_ORDER
             JOIN payment_transaction p ON p.UUID_PAYMENT = l.UUID_PAYMENT
             JOIN factura f ON f.UUID_FACTURA = l.UUID_FACTURA
             WHERE n.TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED'
               AND n.CREATED_AT >= ?
               AND i.CREATED_AT >= ?
               AND n.STATUS IN ('PENDING','SENDING','SENT','FAILED')
               AND i.SOURCE_TYPE = 'CURS'
               AND (
                   NOT EXISTS (
                       SELECT 1 FROM notification_outbox staged
                       WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                           CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_GESTIO|ORDER:', i.DS_ORDER)
                   )
                   OR NOT EXISTS (
                       SELECT 1 FROM notification_outbox staged
                       WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                           CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_SUPORT|ORDER:', i.DS_ORDER)
                   )
                   OR NOT EXISTS (
                       SELECT 1 FROM notification_outbox staged
                       WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                           CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_RESGUARD|ORDER:', i.DS_ORDER)
                   )
                   OR (
                       JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.inscription."INSC CURS"')) = 'M'
                       AND JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.payment_status')) = 'PAID'
                       AND JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.remaining_after')) = '0.00'
                       AND NOT EXISTS (
                           SELECT 1 FROM notification_outbox staged
                           WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                               CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_MOROSITAT|ORDER:', i.DS_ORDER)
                       )
                   )
               )
               AND EXISTS (
                   SELECT 1 FROM payment_allocation pa
                   WHERE pa.UUID_FACTURA = l.UUID_FACTURA
                     AND pa.UUID_PAYMENT = l.UUID_PAYMENT
               )
             ORDER BY n.ID ASC LIMIT " . $limit, [$startAt,$startAt]);
        foreach ($confirmed as $row) {
            ++$counts['scanned_confirmed'];
            try {
                [$snapshot,$payload] = $this->assertAccepted($sif,$row);
                $codes = CourseLegacyNoticePolicy::forAccepted($snapshot,$payload);
                $messages = $this->messages($row['DS_ORDER'],'ACCEPTED',$codes,
                    $snapshot, [
                        'source_notification_uuid' => (string)$row['UUID_NOTIFICATION'],
                        'uuid_factura' => (string)$row['UUID_FACTURA'],
                        'uuid_payment' => (string)$row['UUID_PAYMENT'],
                    ]);
            } catch (\Throwable) {
                ++$counts['review'];
                // A bad candidate never authorizes a mutation, nor a skipped
                // recipient filled in from mutable WEB data.
                continue;
            }
            // An INSERT/COMMIT error must not be disguised as a skipped
            // candidate; stop the cron and show an operational failure.
            $this->stage($sif,$messages,$apply,$counts);
        }

        // Redsys stores signed failed authorizations as STATUS=ERROR without
        // creating a CHARGE or callback-queue worker. These are NOT invoices.
        // Select by original intent creation after rollout cutoff; historic
        // denied mail may already have been sent by WEB.
        $denied = $this->rows($sif,
            "SELECT n.ID AS BANK_ID, n.DS_ORDER, n.STATUS AS BANK_STATUS,
                    n.RESPONSE_CODE, n.SIGNATURE_VALID, n.IMPORT AS BANK_AMOUNT,
                    i.SOURCE_ID, i.IDPAG, i.SNAPSHOT_JSON, i.EXPECTED_AMOUNT
             FROM redsys_notifications n
             JOIN redsys_payment_intent i ON i.DS_ORDER = n.DS_ORDER
                 AND BINARY i.DS_ORDER = BINARY n.DS_ORDER
             WHERE i.SOURCE_TYPE = 'CURS' AND i.CREATED_AT >= ?
               AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
               AND (CAST(n.RESPONSE_CODE AS UNSIGNED) BETWEEN 101 AND 299
                    OR n.RESPONSE_CODE IN ('9754', '9915'))
               AND (
                   NOT EXISTS (
                       SELECT 1 FROM notification_outbox staged
                       WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                           CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_DENEGAT_GESTIO|ORDER:', i.DS_ORDER)
                   )
                   OR NOT EXISTS (
                       SELECT 1 FROM notification_outbox staged
                       WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                           CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_DENEGAT_RESGUARD|ORDER:', i.DS_ORDER)
                   )
                   OR NOT EXISTS (
                       SELECT 1 FROM notification_outbox staged
                       WHERE BINARY staged.IDEMPOTENCY_KEY = BINARY
                           CONCAT('NOTIFY|COURSE_LEGACY|COURSE_TPV_DENEGAT_COMPRADOR|ORDER:', i.DS_ORDER)
                   )
               )
               AND NOT EXISTS (
                   SELECT 1 FROM payment_transaction p WHERE p.DS_ORDER = n.DS_ORDER
               )
               AND NOT EXISTS (
                   SELECT 1 FROM course_payment_fiscal_link l WHERE l.DS_ORDER = n.DS_ORDER
               )
             ORDER BY n.ID ASC LIMIT " . $limit, [$startAt]);
        foreach ($denied as $row) {
            ++$counts['scanned_denied'];
            try {
                $snapshot = $this->assertDenied($row);
                $messages = $this->messages($row['DS_ORDER'],'DENIED',
                    CourseLegacyNoticePolicy::forDenied(),$snapshot,[
                        'source_bank_id'=>(int)$row['BANK_ID'],
                    ]);
            } catch (\Throwable) {
                ++$counts['review'];
                continue;
            }
            $this->stage($sif,$messages,$apply,$counts);
        }
        if ($counts['review'] > 0) {
            // A partial scan is not a clean success: the operator must inspect
            // source inconsistencies before promoting this batch.
            $counts['ok'] = false;
            $counts['status'] = 'REVIEW_REQUIRED';
        }
        return $counts;
    }

    /**
     * Fast path for one already-committed, signed CURS bank refusal.
     * Does no SMTP and touches no Redsys/CHARGE/fiscal state. The ordinary
     * Comvive planner remains the durable recovery path if the HTTP worker
     * terminates after acknowledging Redsys.
     *
     * @return list<string> UUID_NOTIFICATION for the buyer and archive only.
     */
    public function enqueueDeniedAfterCommit(\PDO $sif, string $order, string $startAt): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED') !== '1'
            || $sif->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !CourseLegacyNoticePolicy::validCutoff($startAt)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::forbidden('Immediate course denial notice requires an approved DEV cutoff');
        }
        $schema = $sif->query('SELECT DATABASE()');
        if (!$schema instanceof \PDOStatement || $schema->fetchColumn() !== 'sif_dev') {
            throw SifException::forbidden('Immediate denial notice requires sif_dev');
        }
        $found = $this->rows($sif,
            "SELECT n.ID AS BANK_ID, n.DS_ORDER, n.STATUS AS BANK_STATUS,
                    n.RESPONSE_CODE, n.SIGNATURE_VALID, n.IMPORT AS BANK_AMOUNT,
                    i.SOURCE_ID, i.IDPAG, i.SNAPSHOT_JSON, i.EXPECTED_AMOUNT
             FROM redsys_notifications n
             JOIN redsys_payment_intent i ON i.DS_ORDER = n.DS_ORDER
                 AND BINARY i.DS_ORDER = BINARY n.DS_ORDER
             WHERE n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?
               AND i.SOURCE_TYPE = 'CURS' AND i.CREATED_AT >= ?
               AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
               AND (CAST(n.RESPONSE_CODE AS UNSIGNED) BETWEEN 101 AND 299
                    OR n.RESPONSE_CODE IN ('9754', '9915'))
               AND NOT EXISTS (
                   SELECT 1 FROM payment_transaction p WHERE p.DS_ORDER = n.DS_ORDER
               )
               AND NOT EXISTS (
                   SELECT 1 FROM course_payment_fiscal_link l WHERE l.DS_ORDER = n.DS_ORDER
               )
             LIMIT 2", [$order, $order, $startAt]);
        if ($found === []) {
            return [];
        }
        if (count($found) !== 1) {
            throw SifException::conflict('Immediate denied bank receipt is ambiguous');
        }
        $snapshot = $this->assertDenied($found[0]);
        // Only the two explicitly requested notifications are dispatched
        // immediately. Gestio is still covered by the normal legacy planner.
        $messages = $this->messages($order, 'DENIED', [
            'COURSE_TPV_DENEGAT_COMPRADOR',
            'COURSE_TPV_DENEGAT_RESGUARD',
        ], $snapshot, ['source_bank_id' => (int) $found[0]['BANK_ID']]);
        $counts = ['eligible_messages' => 0, 'enqueued' => 0, 'reused' => 0];
        $this->stage($sif, $messages, true, $counts);
        $uuids = [];
        foreach ($messages as $message) {
            $saved = $this->outbox->findByIdempotencyKey(
                $sif, (string) $message['idempotency_key']
            );
            if (!is_array($saved)
                || ($saved['TEMPLATE_CODE'] ?? null) !== $message['template_code']
                || !is_string($saved['UUID_NOTIFICATION'] ?? null)
                || !\Prisma\Sif\Service\PrivatePaymentNotificationWorker::validNotificationUuid(
                    $saved['UUID_NOTIFICATION']
                )) {
                throw SifException::unavailable('Immediate denied notice outbox identity unavailable');
            }
            $uuids[] = $saved['UUID_NOTIFICATION'];
        }
        return $uuids;
    }

    /** @return array{0:array,1:array} */
    private function assertAccepted(\PDO $sif, array $row): array
    {
        $order=(string)($row['DS_ORDER']??'');
        $payload=json_decode((string)($row['PAYLOAD_JSON']??''),true);
        $snapshot=json_decode((string)($row['SNAPSHOT_JSON']??''),true);
        if (!is_array($snapshot) || !is_array($payload)
            || !in_array(($payload['source_type']??null),['CURS'],true)
            || !in_array(($row['BANK_STATUS']??null),['VALIDATED'],true)
            || (int)($row['SIGNATURE_VALID']??0)!==1
            || !ctype_digit((string)($row['RESPONSE_CODE']??''))
            || (int)$row['RESPONSE_CODE']>99
            || ($row['ESTAT_FACTURA']??null)!=='ISSUED'
            || ($row['CHARGE_STATUS']??null)!=='CONFIRMED'
            || ($row['TIPUS_MOVIMENT']??null)!=='CHARGE'
            || ($row['CHARGE_ORDER']??null)!==$order
            || (string)($row['CHARGE_IDPAG']??'')!==(string)($row['IDPAG']??'')
            || ($row['LINK_PAYMENT']??null)!==($row['UUID_PAYMENT']??null)
            || ($row['LINK_INVOICE']??null)!==($row['UUID_FACTURA']??null)
            || ($payload['num_visible']??null)!==($row['NUM_VISIBLE']??null)
            || ($payload['ds_order']??null)!==$order
            || ($row['IDEMPOTENCY_KEY']??null)!=='NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:'.$order
            || ($row['CORRELATION_ID']??null)!=='REDSYS|'.$order
            || (string)($payload['idpag']??'')!==(string)($row['IDPAG']??'')
            || (string)($payload['inscription_id']??'')!==(string)($row['SOURCE_ID']??'')
            || (string)($snapshot['inscription']['ID']??'')!==(string)($row['SOURCE_ID']??'')
            || (string)($snapshot['payment']['idpag']??'')!==(string)($row['IDPAG']??'')
            || CourseLegacyNoticePolicy::cents($payload['payment_amount']??null)
                !== CourseLegacyNoticePolicy::cents($row['CHARGE_AMOUNT']??null)
            || CourseLegacyNoticePolicy::cents($row['BANK_AMOUNT']??null) <= 0
            || CourseLegacyNoticePolicy::cents($row['BANK_AMOUNT']??null)
                !== CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT']??null)
            || CourseLegacyNoticePolicy::cents($row['BANK_AMOUNT']??null)
                !== CourseLegacyNoticePolicy::cents($payload['payment_amount']??null)
        ) {
            throw SifException::conflict('Course legacy internal notice lacks original bank/fiscal identity');
        }
        CoursePaymentBillingRecipient::resolveFromSif(
            $sif, $payload, (string) ($row['RECIPIENT_HASH'] ?? '')
        );
        return [$snapshot,$payload];
    }

    /** @return array<string,mixed> */
    private function assertDenied(array $row): array
    {
        $snapshot=json_decode((string)($row['SNAPSHOT_JSON']??''),true);
        $response=(string)($row['RESPONSE_CODE']??'');
        if (!is_array($snapshot)
            || ($row['BANK_STATUS']??null)!=='ERROR'
            || (int)($row['SIGNATURE_VALID']??0)!==1
            || !CourseLegacyNoticePolicy::isFinalPaymentDenialCode($response)
            || !ctype_digit($response) || (int)$response<100
            || (int)$response>9999
            || (int)($row['BANK_ID']??0)<1
            || (string)($row['SOURCE_ID']??'')!==(string)($snapshot['inscription']['ID']??'')
            || (string)($row['IDPAG']??'')!==(string)($snapshot['payment']['idpag']??'')
            || CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT']??null) <= 0
            || CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT']??null)
                !== CourseLegacyNoticePolicy::cents($row['BANK_AMOUNT']??null)
            || CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT']??null)
                !== CourseLegacyNoticePolicy::cents($snapshot['payment']['amount']??null)) {
            throw SifException::conflict('Signed declined course receipt is inconsistent');
        }
        return $snapshot;
    }

    /** @return list<array<string,mixed>> */
    private function messages(string $order,string $event,array $codes,array $snapshot,array $source): array
    {
        $messages=[];
        foreach ($codes as $code) {
            if (CourseLegacyNoticePolicy::eventFor($code)!==$event) {
                throw SifException::validation('Notice/event role mismatch');
            }
            $recipient=CourseLegacyNoticePolicy::recipient($code,$snapshot);
            $payload=[
                'source' => 'SIGNED_REDSYS_SIF',
                'event' => $event,
                'ds_order' => $order,
                'recipient_role' => $recipient['type'],
            ];
            if ($event==='ACCEPTED') {
                $payload['source_notification_uuid']=$source['source_notification_uuid'];
            } else {
                $payload['source_bank_id']=$source['source_bank_id'];
            }
            $messages[]=[
                'idempotency_key'=>CourseLegacyNoticePolicy::key($code,$order),
                'template_code'=>$code,
                'template_version'=>'v1',
                'recipient_type'=>$recipient['type'],
                'recipient_hash'=>hash('sha256',$recipient['email']),
                'uuid_factura'=>$source['uuid_factura']??null,
                'uuid_payment'=>$source['uuid_payment']??null,
                'correlation_id'=>'REDSYS|'.$order,
                'payload'=>$payload,
            ];
        }
        return $messages;
    }

    /** @param list<array<string,mixed>> $messages */
    private function stage(\PDO $sif,array $messages,bool $apply,array &$counts): void
    {
        $counts['eligible_messages']+=count($messages);
        if (!$apply || !$messages) return;
        if (!$sif->beginTransaction()) {
            throw SifException::unavailable('Legacy notice outbox transaction unavailable');
        }
        try {
            $created=0;
            $reused=0;
            foreach ($messages as $message) {
                $result=$this->outbox->enqueue($sif,$message);
                if (($result['idempotency_reused']??false)===true) ++$reused;
                else ++$created;
            }
            if (!$sif->commit()) {
                throw SifException::unavailable('Legacy notice outbox commit was not confirmed');
            }
            $counts['reused']+=$reused;
            $counts['enqueued']+=$created;
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }

    /** @return list<array<string,mixed>> */
    private function rows(\PDO $db,string $sql,array $params): array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw SifException::unavailable('Legacy notice source SQL unavailable');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(),['00000','02000'],true)) {
            throw SifException::unavailable('Legacy notice source SQL fetch unavailable');
        }
        return $rows;
    }
}
