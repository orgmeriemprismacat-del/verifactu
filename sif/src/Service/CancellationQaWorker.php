<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

final class CancellationQaWorker
{
    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private \Closure $compose,
        private ?NotificationMailTransportInterface $transport=null
    ) {}

    private function read(PDO $db,string $uuid): array
    {
        $q=$db->prepare('SELECT UUID_NOTIFICATION,IDEMPOTENCY_KEY,TEMPLATE_CODE,TEMPLATE_VERSION,
            RECIPIENT_TYPE,RECIPIENT_HASH,PAYLOAD_JSON,STATUS,CORRELATION_ID, NEXT_ATTEMPT_AT
            FROM notification_outbox WHERE UUID_NOTIFICATION=? AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL LIMIT 2');
        if (!$q || !$q->execute([$uuid])) throw new \RuntimeException('Cancellation notification lookup failed');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['UUID_NOTIFICATION']!==$uuid
            || !str_starts_with($rows[0]['IDEMPOTENCY_KEY'],'NOTIFY|ENROLLMENT_CANCELLATION|')) {
            throw new \RuntimeException('Cancellation notification unavailable');
        }
        $row=$rows[0];
        $payload=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $request=$payload['request_id']??null;
        $enrollment=$payload['enrollment_id']??null;
        if (!is_string($request) || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)
            || !is_int($enrollment) || $enrollment<=0 || $row['CORRELATION_ID']!=='CANCELLATION|'.$request
            || $row['TEMPLATE_VERSION']!=='v1'
            || !in_array($row['TEMPLATE_CODE'],['ENROLLMENT_CANCELLATION_RESULT','INTRA_BAIXA_ALUMNE','INTRA_BAIXA_TUTOR'],true)) {
            throw new \RuntimeException('Cancellation notification scope invalid');
        }
        $case=$db->prepare("SELECT STATE,COMPLETED_AT FROM enrollment_cancellation_case WHERE REQUEST_ID=? AND ENROLLMENT_ID=? LIMIT 2");
        if (!$case || !$case->execute([$request,$enrollment])) throw new \RuntimeException('Cancellation lookup failed');
        $cases=$case->fetchAll(PDO::FETCH_ASSOC);
        if (count($cases)!==1 || $cases[0]['STATE']!=='COMPLETED') {
            throw new \RuntimeException('Cancellation not confirmed in SIF');
        }
        $row['completion_at']=$cases[0]['COMPLETED_AT'];
        return $row;
    }

    /**
     * Bounded, deterministic discovery for the private QA scheduler. It
     * only selects due #2008 notices with a completed canonical cancellation.
     * Each row still passes processOne and its existing delivery claim/recheck.
     */
    public function processPending(PDO $db, int $limit = 20): array
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_CANCELLATION_2008_QA') !== '1'
            || $db->inTransaction() || $limit < 1 || $limit > 50) {
            throw new \LogicException('DEV QA batch only');
        }
        // Never consume a mixed or unrestricted outbox. The request ID and
        // template are independently rechecked by the existing composer.
        $q = $db->prepare("SELECT o.UUID_NOTIFICATION FROM notification_outbox o
            JOIN enrollment_cancellation_case c ON c.CORRELATION_ID=o.CORRELATION_ID AND c.STATE='COMPLETED'
            WHERE o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL
              AND o.STATUS='PENDING' AND o.TEMPLATE_VERSION='v1'
              AND o.TEMPLATE_CODE IN ('ENROLLMENT_CANCELLATION_RESULT','INTRA_BAIXA_ALUMNE','INTRA_BAIXA_TUTOR')
              AND o.IDEMPOTENCY_KEY LIKE 'NOTIFY|ENROLLMENT_CANCELLATION|CANCEL-%'
              AND (o.NEXT_ATTEMPT_AT IS NULL OR o.NEXT_ATTEMPT_AT<=?)
            ORDER BY o.NEXT_ATTEMPT_AT,o.UUID_NOTIFICATION LIMIT ".$limit);
        $q->execute([(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s')]);
        $rows = $q->fetchAll(PDO::FETCH_COLUMN);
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
                if (!in_array($status,['READY','SENT','NOT_DUE','FAILED_PRE_SEND','AMBIGUOUS_REVIEW','ACCEPTED_UNRECORDED_REVIEW'],true)) {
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
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_CANCELLATION_2008_QA')!=='1'
            || $db->inTransaction()) throw new \LogicException('DEV QA only');
        $row=$this->read($db,$uuid);
        if ($row['STATUS']!=='PENDING') return $row['STATUS'];
        if ($row['NEXT_ATTEMPT_AT']!==null && $row['NEXT_ATTEMPT_AT']>
            (new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s')) return 'NOT_DUE';
        try { $mail=($this->compose)($row); }
        catch (\Throwable) { return 'REVIEW_REQUIRED'; }
        if (!$this->transport) return 'READY';
        $qa=getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1' || getenv('INTRA_CANCELLATION_2008_QA_SMTP')!=='1'
            || !filter_var($qa,FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('QA transport disabled');
        $claim=$this->delivery->claim($db,$uuid);
        if (($claim['should_send']??false)!==true) return $claim['reason']??'REVIEW_REQUIRED';
        $attempt=$claim['uuid_delivery_attempt'];
        try {
            $current=$this->read($db,$uuid);
            if ($current['STATUS']!=='SENDING') return 'REVIEW_REQUIRED';
            $current['STATUS']='PENDING'; // Compare all other fields against the prepared row.
            if ($current!==$row || ($this->compose)($current)!==$mail) throw new \RuntimeException('Changed');
        } catch (\Throwable) {
            $this->delivery->complete($db,$uuid,$attempt,false,null,'PRE_SEND_CONFLICT');
            return 'FAILED_PRE_SEND';
        }
        try {
            $ref=$this->transport->send(['to'=>$qa,'subject'=>'['.$mail['target'].'] '.$mail['subject'],
                'html'=>$mail['html'],'text'=>trim(html_entity_decode(strip_tags(str_replace(
                    ['</p>','</div>','<br>','<br />'], "\n", $mail['html'])), ENT_QUOTES|ENT_HTML5, 'UTF-8')),
                'attachments'=>[], 'archive_payment_copy'=>false],$row['IDEMPOTENCY_KEY']);
            if (trim($ref)==='' || strlen($ref)>120 || preg_match('/[[:cntrl:]]/',$ref)) {
                return 'AMBIGUOUS_REVIEW';
            }
        } catch (\Throwable) {
            // Provider may already have accepted. Never automatically retry.
            return 'AMBIGUOUS_REVIEW';
        }
        try {
            $result=$this->delivery->complete($db,$uuid,$attempt,true,$ref);
            return ($result['status']??null)==='SENT'?'SENT':'REVIEW_REQUIRED';
        } catch (\Throwable) {
            return 'ACCEPTED_UNRECORDED_REVIEW';
        }
    }
    /** Private operator recovery: only confirmed cases, original template and
     * proven pre-transport failures; uncertain SMTP is never requeued. */
    public function requeuePreSend(PDO $db,string $uuid,string $operator,string $reason): array
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_CANCELLATION_2008_QA')!=='1'
            || $db->inTransaction()) throw new \LogicException('DEV QA only');
        $row=$this->read($db,$uuid);
        if ($row['STATUS']!=='FAILED') throw new \RuntimeException('Pre-send failure required');
        $row['STATUS']='PENDING';
        ($this->compose)($row);
        return (new NotificationPreSendRetryService())->requeue($db,$uuid,$operator,$reason);
    }

    /** Evidence-only acceptance reconciliation, never calls transport. */
    public function reconcileAccepted(PDO $db,string $uuid,string $attempt,string $operator,string $providerRef,string $evidenceRef): array
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_CANCELLATION_2008_QA')!=='1'
            || $db->inTransaction()) throw new \LogicException('DEV QA only');
        $this->read($db,$uuid);
        return (new NotificationManualAcceptanceReconciliationService())
            ->markAccepted($db,$uuid,$attempt,$operator,$providerRef,$evidenceRef);
    }

}
