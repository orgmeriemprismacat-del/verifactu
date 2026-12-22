<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\DebtClaimCaseRepository;

/**
 * UC012 reminder-only delivery. The authenticated lifecycle owns the outbox
 * reservation and completion; never pass these rows to the generic worker.
 * A transport exception is ambiguous, not a proven failure before SMTP.
 */
final class DebtClaimReminderDeliveryWorker
{
    public const CODES = ['UC012_DEBT_CLAIM_FIRST', 'UC012_DEBT_CLAIM_COURSE_END', 'UC012_DEBT_CLAIM_DEFAULTER'];

    public function __construct(
        private PDO $db,
        private DebtClaimCaseRepository $cases,
        private DebtClaimLifecycleService $lifecycle,
        private DebtClaimReminderSource $source,
        private \IntranetDebtClaimReminderMail $mail,
        private ?NotificationMailTransportInterface $transport = null
    ) {}

    private function envelope(string $uuid): array
    {
        $q = $this->db->prepare('SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=? LIMIT 2');
        $q->execute([$uuid]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || !in_array($rows[0]['TEMPLATE_CODE'], self::CODES, true)) {
            throw new \DomainException('UC012 reminder unavailable');
        }
        $row = $rows[0];
        $payload = json_decode($row['PAYLOAD_JSON'], true, 16, JSON_THROW_ON_ERROR);
        $case = $this->cases->findByUuid($this->db, (string)($payload['uuid_case']??''));
        $event = $this->cases->findEventByUuid($this->db, (string)($payload['uuid_event']??''));
        if (!$case || !$event || $case['UUID_CASE']!==$event['UUID_CASE']
            || $case['SOURCE_TYPE']!=='LEGACY_INSCRIPTION'
            || $row['TEMPLATE_CODE']!=='UC012_DEBT_CLAIM_'.$event['STAGE']
            || ($payload['source_id']??null)!==$case['SOURCE_ID']
            || ($payload['recipient_resolution']??null)!=='LEGACY_WRITER_AT_DELIVERY'
            || ($payload['contains_raw_recipient']??null)!==false) {
            throw new \DomainException('UC012 reminder scope changed');
        }
        return [$row, $case, $event];
    }

    /** Only UUID and mode come from the trusted signed command. No personal
     * facts, destination, amount, link or SMTP overrides are accepted.
     * Dry run never claims or returns the invitation/recipient to HTTP.
     */
    public function process(array $actor, string $uuid, string $stage, bool $reconcile = false): array
    {
        $this->lifecycle->assertReminderDeliveryAccess($actor);
        if (!in_array('UC012_DEBT_CLAIM_'.$stage,self::CODES,true) || getenv('SIF_ENV')!=='development' || $this->db->inTransaction()
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)) {
            throw new \DomainException('DEV reminder only');
        }
        [$row,$case,$event] = $this->envelope($uuid);
        if ($event['STAGE']!==$stage) throw new \DomainException('UC012 stage mismatch');
        $status = (string)$row['STATUS'];
        if ($reconcile) {
            if ($stage!=='DEFAULTER' || $this->transport!==null || $status!=='SENT')
                throw new \DomainException('Only a confirmed acceptance can be reconciled');
            return $this->source->withScope((string)$case['SOURCE_ID'],function () use ($actor,$uuid) {
                [$row,$case,$event]=$this->envelope($uuid);
                return ['status'=>$this->reconcileAccepted($actor,$row,$case,$event),'uuid_notification'=>$uuid];
            },true);
        }
        if ($status!=='PENDING') {
            // SENT with an uncompleted event requires operator reconciliation,
            // not a second SMTP call or an invented acknowledgement.
            return ['status'=>$status==='SENT' && $event['RESULT']!=='APPLIED'
                ? 'ACCEPTED_UNRECORDED_REVIEW' : $status, 'uuid_notification'=>$uuid];
        }
        return $this->source->withScope((string)$case['SOURCE_ID'], function () use ($actor,$uuid,$stage) {
            [$row,$case,$event] = $this->envelope($uuid);
            if ($event['STAGE']!==$stage) throw new \DomainException('UC012 stage mismatch');
            if ($row['STATUS']!=='PENDING') return ['status'=>$row['STATUS']==='SENT' && $event['RESULT']!=='APPLIED'
                ? 'ACCEPTED_UNRECORDED_REVIEW' : $row['STATUS'],'uuid_notification'=>$uuid];
            if ($case['STATE']!=='OPEN') {
                if ($this->transport===null) return ['status'=>'CASE_CLOSED','uuid_notification'=>$uuid];
                $claim=$this->lifecycle->claimNotificationDelivery($actor,$uuid);
                return ['status'=>$claim['status'],'uuid_notification'=>$uuid];
            }
            // Preview the genuine PENDING envelope without returning
            // personal information or a bearer token in the response.
            [$facts,$url] = $this->source->read($case,$event);
            $this->mail->previewCommitted($row,$case,$event,$facts);
            if ($this->transport===null) return ['status'=>'READY','uuid_notification'=>$uuid];

            if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1') throw new \DomainException('SMTP unavailable');
            $claim = $this->lifecycle->claimNotificationDelivery($actor,$uuid);
            if (($claim['should_send']??false)!==true) {
                return ['status'=>$claim['status'],'uuid_notification'=>$uuid];
            }
            $attempt = (string)$claim['uuid_delivery_attempt'];
            $completion = ['uuid_notification'=>$uuid,'uuid_delivery_attempt'=>$attempt];
            $eventUuid=$event['UUID_EVENT'];
            $key=$row['IDEMPOTENCY_KEY'];
            $outcome=self::dispatch(
                function () use ($uuid,$stage,$eventUuid,$key): array {
                    [$row,$case,$event] = $this->envelope($uuid);
                    if ($event['STAGE']!==$stage || $event['UUID_EVENT']!==$eventUuid || $row['IDEMPOTENCY_KEY']!==$key) {
                        throw new \DomainException('UC012 envelope changed after claim');
                    }
                    [$facts,$url] = $this->source->read($case,$event);
                    $message = $this->mail->prepare($row,$case,$event,$facts,$url);
                    $message['archive_payment_copy']=false;
                    $message['reply_to']='gestio@prisma.cat';
                    $qa=strtolower(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT')));
                    if (getenv('SIF_ENV')!=='development' || getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
                        || !filter_var($qa,FILTER_VALIDATE_EMAIL)
                        || $qa===strtolower($message['to'])
                        || in_array($qa,['resguard.gestio@prisma.cat','gestio@prisma.cat','secretaria@prisma.cat'],true)) {
                        throw new \DomainException('SMTP unavailable');
                    }
                    return $message;
                },
                fn(array $message): string=>$this->transport->send($message,$key),
                fn(bool $accepted,?string $ref,?string $error): array=>$this->lifecycle->completeNotificationDelivery(
                    $actor,$completion+['accepted'=>$accepted,'provider_ref'=>$ref,'error_code'=>$error]),
                fn(): array=>$this->lifecycle->completeNotice($actor,[
                    'uuid_event'=>$eventUuid,'accepted'=>true,'result'=>[
                        'uuid_notification'=>$uuid,'uuid_delivery_attempt'=>$attempt,
                        'delivery_mode'=>'QA_ONLY','delivery_status'=>'SENT',
                    ],
                ])
            );
            if ($outcome==='SENT' && $stage==='DEFAULTER') {
                try {
                    [$row,$case,$event]=$this->envelope($uuid);
                    $outcome=$this->reconcileAccepted($actor,$row,$case,$event);
                } catch (\Throwable) { $outcome='ACCEPTED_UNPROJECTED_REVIEW'; }
            }
            return ['status'=>$outcome,'uuid_notification'=>$uuid];
        });
    }

    /** Testable sequence after durable claim; no direct HTTP or SMTP route. */
    private static function dispatch(\Closure $prepare,\Closure $send,\Closure $complete,\Closure $notice): string
    {
        try {
            $message=$prepare();
        } catch (\Throwable) {
            try {
                $done=$complete(false,null,'PRE_SEND_CONFLICT');
                return ($done['status']??null)==='FAILED'?'FAILED_PRE_SEND':'REVIEW_REQUIRED';
            } catch (\Throwable) {
                return 'REVIEW_REQUIRED';
            }
        }
        try {
            $ref=$send($message);
            if (trim($ref)==='' || strlen($ref)>117 || preg_match('/[[:cntrl:]]/',$ref)) {
                return 'AMBIGUOUS_REVIEW';
            }
        } catch (\Throwable) {
            return 'AMBIGUOUS_REVIEW';
        }
        try {
            $done=$complete(true,'QA:'.$ref,null);
            if (($done['status']??null)!=='SENT') return 'REVIEW_REQUIRED';
            return ($notice()['event']['result']??null)==='APPLIED'?'SENT':'ACCEPTED_UNRECORDED_REVIEW';
        } catch (\Throwable) {
            return 'ACCEPTED_UNRECORDED_REVIEW';
        }
    }
    /** Repair only the original durable QA acceptance; cannot create or send a notice. */
    private function reconcileAccepted(array $actor,array $row,array $case,array $event): string
    {
        if ($row['STATUS']!=='SENT' || $event['STAGE']!=='DEFAULTER')
            throw new \DomainException('No confirmed defaulter acceptance');
        $q=$this->db->prepare("SELECT UUID_DELIVERY_ATTEMPT,PROVIDER_REF FROM notification_delivery_attempt
            WHERE UUID_NOTIFICATION=? AND CHANNEL='SMTP' AND STATUS='SENT' LIMIT 2");
        $q->execute([$row['UUID_NOTIFICATION']]);
        $attempts=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($attempts)!==1 || !str_starts_with((string)$attempts[0]['PROVIDER_REF'],'QA:'))
            throw new \DomainException('No unique confirmed QA attempt');
        $result=['uuid_notification'=>$row['UUID_NOTIFICATION'],'uuid_delivery_attempt'=>$attempts[0]['UUID_DELIVERY_ATTEMPT'],
            'delivery_mode'=>'QA_ONLY','delivery_status'=>'SENT'];
        if (!in_array($event['RESULT'],['REQUESTED','APPLIED'],true))
            throw new \DomainException('Notice already has incompatible result');
        $this->lifecycle->completeNotice($actor,['uuid_event'=>$event['UUID_EVENT'],'accepted'=>true,'result'=>$result]);
        $event=$this->cases->findEventByUuid($this->db,(string)$event['UUID_EVENT']);
        $this->source->projectDefaulter($case,$event);
        return 'QA_ACCEPTED_PROJECTED';
    }

}
