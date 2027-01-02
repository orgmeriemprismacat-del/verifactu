<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

final class CancellationQaWorker
{
    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private \Closure $compose,
        private ?NotificationMailTransportInterface $transport=null,
        private bool $pre=false
    ) {}

    private function guard(PDO $db): void
    {
        if ($db->inTransaction()) throw new \LogicException('Unexpected transaction');
        if (!$this->pre) {
            if (getenv('SIF_ENV')!=='development' || getenv('INTRA_CANCELLATION_2008_QA')!=='1')
                throw new \LogicException('DEV QA only');
            return;
        }
        if (PHP_SAPI!=='cli' || getenv('SIF_ENV')!=='preproduction'
            || !TransitionalBusinessRuntime::individualCancellation()
            || ($this->transport && (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
                || !CourseLegacyNoticePolicy::smtpRecipientPolicyReady())))
            throw new \LogicException('PRE cancellation delivery unavailable');
        TransitionalCronEnvironment::assertConnectedSif($db);
    }

    private function read(PDO $db,string $uuid): array
    {
        $q=$db->prepare('SELECT UUID_NOTIFICATION,IDEMPOTENCY_KEY,TEMPLATE_CODE,TEMPLATE_VERSION,
            RECIPIENT_TYPE,RECIPIENT_HASH,PAYLOAD_JSON,STATUS,CORRELATION_ID, NEXT_ATTEMPT_AT
            FROM notification_outbox WHERE UUID_NOTIFICATION=? AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL LIMIT 2');
        $q->execute([$uuid]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['UUID_NOTIFICATION']!==$uuid
            || !str_starts_with($rows[0]['IDEMPOTENCY_KEY'],'NOTIFY|ENROLLMENT_CANCELLATION|')) {
            throw new \RuntimeException('Cancellation notification unavailable');
        }
        return $rows[0];
    }

    /**
     * Bounded discovery for the private DEV and PRE runners. It
     * only selects due #2008 notices with a completed canonical cancellation.
     * Each row still passes processOne and its existing delivery claim/recheck.
     */
    public function processPending(PDO $db, int $limit = 20): array
    {
        $this->guard($db);
        if ($limit < 1 || $limit > 50) throw new \LogicException('Invalid batch size');
        // Never consume a mixed or unrestricted outbox. The request ID and
        // template are independently rechecked by the existing composer.
        $scope=$this->pre ? " AND JSON_UNQUOTE(JSON_EXTRACT(o.PAYLOAD_JSON,'$.environment'))='preproduction'" : '';
        $q = $db->prepare("SELECT o.UUID_NOTIFICATION FROM notification_outbox o
            JOIN enrollment_cancellation_case c ON c.CORRELATION_ID=o.CORRELATION_ID AND c.STATE='COMPLETED'
            WHERE o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL
              AND o.STATUS='PENDING' AND o.TEMPLATE_VERSION='v1' $scope
              AND o.TEMPLATE_CODE IN ('ENROLLMENT_CANCELLATION_RESULT','INTRA_BAIXA_ALUMNE','INTRA_BAIXA_TUTOR')
              AND o.IDEMPOTENCY_KEY LIKE 'NOTIFY|ENROLLMENT_CANCELLATION|CANCEL-%'
              AND (o.NEXT_ATTEMPT_AT IS NULL OR o.NEXT_ATTEMPT_AT<=?)
            ORDER BY o.NEXT_ATTEMPT_AT,o.UUID_NOTIFICATION LIMIT ".$limit);
        $now=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s');
        $q->execute([$now]);
        $rows = $q->fetchAll(PDO::FETCH_COLUMN);
        // Existing ordinary notices remain discoverable before the optional
        // specialist journal migration. No public/test-recipient gate changes.
        if (is_array($rows)&&count($rows)<$limit&&getenv($this->pre?'SIF_CANCELLATION_2008_PAID':'INTRA_CANCELLATION_2008_PAID')==='1') {
            $table=$db->query("SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='individual_specialist_cancellation'")->fetchColumn();
            if ((int)$table===1) {
                $q=$db->prepare("SELECT o.UUID_NOTIFICATION FROM notification_outbox o
                    WHERE o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL
                    AND o.STATUS='PENDING' AND o.TEMPLATE_VERSION='v1' $scope
                    AND o.TEMPLATE_CODE IN ('INTRA_SPECIALIST_BAIXA_TUTOR','INTRA_SPECIALIST_BAIXA_ALUMNE')
                    AND o.IDEMPOTENCY_KEY LIKE 'NOTIFY|ENROLLMENT_CANCELLATION|SPECIALIST-%'
                    AND EXISTS (SELECT 1 FROM individual_specialist_cancellation j
                      WHERE j.enrollment_id=JSON_UNQUOTE(JSON_EXTRACT(o.PAYLOAD_JSON,'$.enrollment_id'))
                        AND j.ack_json IS NOT NULL
                        AND CONCAT('CANCELLATION|',JSON_UNQUOTE(JSON_EXTRACT(j.approval_json,'$.request')))=o.CORRELATION_ID)
                    AND (o.NEXT_ATTEMPT_AT IS NULL OR o.NEXT_ATTEMPT_AT<=?)
                    ORDER BY o.NEXT_ATTEMPT_AT,o.UUID_NOTIFICATION LIMIT ".($limit-count($rows)));
                $q->execute([$now]);$rows=array_merge($rows,$q->fetchAll(PDO::FETCH_COLUMN));
            }
        }
        if (!is_array($rows) || count($rows)>$limit || count(array_unique($rows))!==count($rows)) {
            throw new \RuntimeException('Cancellation batch selection ambiguous');
        }
        $counts = [];
        foreach ($rows as $uuid) {
            try {
                if (!is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)) {
                    throw new \RuntimeException('Invalid cancellation notification identity');
                }
                $status = $this->processOne($db,$uuid);
                if (!in_array($status,['READY','SENT','NOT_DUE','FAILED_PRE_SEND','AMBIGUOUS_REVIEW'],true)) {
                    $status='REVIEW_REQUIRED';
                }
            } catch (\Throwable) {
                $status='REVIEW_REQUIRED';
            }
            $counts[$status]=($counts[$status]??0)+1;
        }
        return ['selected'=>count($rows),'counts'=>$counts];
    }

    public function processOne(PDO $db,string $uuid): string
    {
        $this->guard($db);
        $row=$this->read($db,$uuid);
        if ($row['STATUS']!=='PENDING') return $row['STATUS'];
        if ($row['NEXT_ATTEMPT_AT']!==null && $row['NEXT_ATTEMPT_AT']>
            (new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s')) return 'NOT_DUE';
        $mail=($this->compose)($row);
        if (!$this->transport) return 'READY';
        $recipient=$this->pre ? ($mail['to']??null) : getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        if (!is_string($recipient) || !filter_var($recipient,FILTER_VALIDATE_EMAIL)
            || ($this->pre ? !hash_equals($row['RECIPIENT_HASH'],hash('sha256',$recipient))
                : (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1' || getenv('INTRA_CANCELLATION_2008_QA_SMTP')!=='1')))
            throw new \RuntimeException('Cancellation transport disabled');
        $claim=$this->delivery->claim($db,$uuid,'SMTP',$row['RECIPIENT_HASH'],$row['TEMPLATE_CODE']);
        if (($claim['should_send']??false)!==true) return $claim['reason']??'REVIEW_REQUIRED';
        $attempt=$claim['uuid_delivery_attempt'];
        try {
            $this->guard($db);
            $current=$this->read($db,$uuid);
            if ($current['STATUS']!=='SENDING') return 'REVIEW_REQUIRED';
            $current['STATUS']='PENDING'; // Compare all other fields against the prepared row.
            if ($current!==$row || ($this->compose)($current)!==$mail) throw new \RuntimeException('Changed');
        } catch (\Throwable) {
            $this->delivery->complete($db,$uuid,$attempt,false,null,'PRE_SEND_CONFLICT');
            return 'FAILED_PRE_SEND';
        }
        try {
            $ref=$this->transport->send(['to'=>$recipient,'subject'=>($this->pre?'':'['.$mail['target'].'] ').$mail['subject'],
                'html'=>$mail['html'],'text'=>strip_tags($mail['html'])],$row['IDEMPOTENCY_KEY']);
            $this->delivery->complete($db,$uuid,$attempt,true,$ref);
            return 'SENT';
        } catch (\Throwable) {
            // Provider may already have accepted. Never automatically retry.
            return 'AMBIGUOUS_REVIEW';
        }
    }
}
