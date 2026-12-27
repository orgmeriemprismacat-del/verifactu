<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\DebtClaimCaseRepository;

final class DebtClaimNotificationService
{
    public const FINAL_ARCHIVE = 'resguard.gestio@formacio.prisma.cat';
    public function __construct(
        private NotificationOutboxRepository $outbox
    ) {
    }

    public function enqueue(
        \PDO $db,
        array $case,
        array $event
    ): array {
        $uuidCase = $this->uuid(
            $case['UUID_CASE'] ?? null,
            'case UUID'
        );
        $uuidEvent = $this->uuid(
            $event['UUID_EVENT'] ?? null,
            'event UUID'
        );
        if (!$db->inTransaction() || ($case['STATE']??null)!=='OPEN'
            || ($event['UUID_CASE']??null)!==$uuidCase || ($event['EVENT_TYPE']??null)!=='NOTICE'
            || ($event['RESULT']??null)!=='REQUESTED') {
            throw SifException::conflict('Debt claim notice requires an open case and its transactional requested event');
        }
        $stage = strtoupper(trim((string) (
            $event['STAGE'] ?? ''
        )));
        if (!in_array(
            $stage,
            ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'],
            true
        )) {
            throw SifException::validation(
                'Invalid debt claim notification stage'
            );
        }

        $recipientHash = strtolower(trim((string) (
            $case['PAYER_KEY_HASH'] ?? ''
        )));
        if (preg_match('/^[a-f0-9]{64}$/D', $recipientHash) !== 1) {
            throw SifException::validation(
                'Debt claim notification requires canonical payer identity'
            );
        }

        $recipientType = strtoupper(trim((string) (
            $case['PAYER_TYPE'] ?? 'LEGACY_PAYER'
        )));
        if ($recipientType === '') {
            $recipientType = 'LEGACY_PAYER';
        }

        $eventPayload = json_decode(
            (string) ($event['PAYLOAD_JSON'] ?? '{}'),
            true
        );
        if (!is_array($eventPayload) || ($eventPayload['stage']??null)!==$stage
            || ($eventPayload['source_type']??null)!==($case['SOURCE_TYPE']??null)
            || ($eventPayload['source_id']??null)!==($case['SOURCE_ID']??null)
            || !is_string($eventPayload['payer_key_hash']??null)
            || strtolower(trim($eventPayload['payer_key_hash']))!==$recipientHash) {
            throw SifException::conflict('Debt claim notification source differs');
        }
        $reasonCode = strtoupper(trim((string) (
            $eventPayload['reason_code']
                ?? $case['REASON_CODE']
                ?? 'LEGACY_CLAIM_NOTICE'
        )));

        return $this->outbox->enqueue($db, [
            'idempotency_key' => 'NOTIFY|UC012|' . $uuidEvent,
            'template_code' => 'UC012_DEBT_CLAIM_' . $stage,
            'template_version' => 'v1',
            'recipient_type' => $recipientType,
            'recipient_hash' => $recipientHash,
            'correlation_id' => (string) $case['CORRELATION_ID'],
            'uuid_factura' => $case['UUID_FACTURA'] ?? null,
            'payload' => [
                'source_type' => (string) $case['SOURCE_TYPE'],
                'source_id' => (string) $case['SOURCE_ID'],
                'uuid_case' => $uuidCase,
                'uuid_event' => $uuidEvent,
                'stage' => $stage,
                'policy_version' => (string) $case['POLICY_VERSION'],
                'reason_code' => $reasonCode,
                'recipient_resolution' => 'LEGACY_WRITER_AT_DELIVERY',
                'contains_raw_recipient' => false,
            ],
        ]);
    }

    /** The existing UC012 outbox is the sole communication journal.
     * One key per actual destination/template pair, including the original
     * separate copies. No email, URL, credentials or body in SIF payloads. */
    public function enqueueFinalBundle(\PDO $db,array $case,array $event): array
    {
        if(!$db->inTransaction()) throw new \LogicException('FINAL bundle requires caller transaction');
        $plan=$this->finalDestinations($case,$event);
        if(($event['RESULT']??null)==='APPLIED'){
            // An acknowledged FINAL replay must recover only the exact
            // immutable bundle; the ordinary enqueuer admits REQUESTED only.
            $bundle=[];
            foreach($plan as $destination=>[$type,$hash]){
                $key='NOTIFY|UC012|'.$event['UUID_EVENT'].($destination==='PRIMARY'?'':'|'.$destination);
                $q=$db->prepare('SELECT * FROM notification_outbox WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE');
                $q->execute([$key]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
                if(count($rows)!==1||$rows[0]['STATUS']!=='SENT'||$this->assertFinalEnvelope($rows[0],$case,$event)!==$destination)
                    throw SifException::conflict('FINAL applied notification replay differs');
                $bundle[$destination]=['uuid_notification'=>$rows[0]['UUID_NOTIFICATION'],'status'=>'SENT'];
            }
            return $bundle;
        }
        $bundle=['PRIMARY'=>$this->enqueue($db,$case,$event)];
        foreach($plan as $destination=>[$type,$hash]){
            if($destination==='PRIMARY') continue;
            $bundle[$destination]=$this->outbox->enqueue($db,[
                'idempotency_key'=>'NOTIFY|UC012|'.$event['UUID_EVENT'].'|'.$destination,
                'template_code'=>'UC012_DEBT_CLAIM_FINAL_'.$destination,
                'template_version'=>'v1','recipient_type'=>$type,'recipient_hash'=>$hash,
                'correlation_id'=>$case['CORRELATION_ID'],'uuid_factura'=>$case['UUID_FACTURA']??null,
                'payload'=>['source_type'=>$case['SOURCE_TYPE'],'source_id'=>$case['SOURCE_ID'],
                    'uuid_case'=>$case['UUID_CASE'],'uuid_event'=>$event['UUID_EVENT'],'stage'=>'FINAL',
                    'policy_version'=>$case['POLICY_VERSION'],'destination'=>$destination,
                    'recipient_resolution'=>'LEGACY_WRITER_AT_DELIVERY','contains_raw_recipient'=>false],
            ]);
        }
        return $bundle;
    }

    /** Immutable recipient plan owned by the post-academic FINAL journal.
     * The primary keeps the existing UC012 case payer key, not an email hash. */
    private function finalDestinations(array $case,array $event): array
    {
        $p=json_decode((string)($event['PAYLOAD_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        if(($event['STAGE']??null)!=='FINAL'||($event['EVENT_TYPE']??null)!=='NOTICE'
            ||($event['UUID_CASE']??null)!==($case['UUID_CASE']??null)||($case['SOURCE_TYPE']??null)!=='LEGACY_INSCRIPTION'
            ||!in_array($p['target']??null,['M','X'],true)||($p['source_id']??null)!==$case['SOURCE_ID']
            ||($p['payer_type']??null)!==$case['PAYER_TYPE']||($p['payer_key_hash']??null)!==$case['PAYER_KEY_HASH']
            ||!array_key_exists('tutor_hash',$p))
            throw SifException::conflict('FINAL communication journal differs');
        $nativePack=$case['PAYER_TYPE']==='PACK'&&($p['specialist_owner']??null)==='PACK'
            &&preg_match('/^SPECIALIST-[a-f0-9]{32}$/D',$p['specialist_request_id']??'')===1
            &&preg_match('/^[a-f0-9]{64}$/D',$p['specialist_approval_hash']??'')===1
            &&TransitionalCourseTerms::cents((string)($p['paid_amount']??''))===0;
        if($p['target']==='X'&&((!$nativePack&&($case['PAYER_TYPE']!=='INDIVIDUAL'
            ||!preg_match('/^CANCEL-[a-f0-9]{32}$/D',$p['uc006_request_id']??'')))
            ||TransitionalCourseTerms::cents((string)($p['paid_amount']??''))>=TransitionalCourseTerms::cents((string)($p['total_due']??''))))
            throw SifException::conflict('FINAL X communication requires bound UC006 cancellation case');
        // Original FAC027 resguard, independent of the primary and tutor.
        // #2219 must resolve/validate the approved mailbox at delivery.
        $archive=hash('sha256',self::FINAL_ARCHIVE);
        $targets=['PRIMARY'=>[$case['PAYER_TYPE'],$case['PAYER_KEY_HASH']],
            'RESGUARD'=>['GESTIO',$archive]];
        if($p['tutor_hash']!==null){
            if(!in_array($case['PAYER_TYPE'],['INDIVIDUAL','PACK'],true)||!is_string($p['tutor_hash'])||!preg_match('/^[a-f0-9]{64}$/D',$p['tutor_hash']))
                throw SifException::conflict('FINAL tutor plan invalid');
            $targets['TUTOR']=['TUTOR',$p['tutor_hash']];
            $targets['RESGUARD_TUTOR']=['GESTIO',$archive];
        }
        return $targets;
    }

    /** Shared check for both delivery and reconciliation, including exact
     * per-destination idempotency key and immutable case/event identity. */
    public function assertFinalEnvelope(array $row,array $case,array $event): string
    {
        $targets=$this->finalDestinations($case,$event);
        $p=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        foreach($targets as $destination=>[$type,$hash]){
            $suffix=$destination==='PRIMARY'?'':'|'.$destination;
            $code='UC012_DEBT_CLAIM_FINAL'.($destination==='PRIMARY'?'':'_'.$destination);
            if($row['IDEMPOTENCY_KEY']!=='NOTIFY|UC012|'.$event['UUID_EVENT'].$suffix) continue;
            if($row['TEMPLATE_CODE']!==$code||$row['TEMPLATE_VERSION']!=='v1'||$row['RECIPIENT_TYPE']!==$type
                ||!hash_equals($hash,$row['RECIPIENT_HASH'])||$row['CORRELATION_ID']!==$case['CORRELATION_ID']
                ||$row['UUID_FACTURA']!==$case['UUID_FACTURA']||($p['uuid_event']??null)!==$event['UUID_EVENT']
                ||($p['uuid_case']??null)!==$case['UUID_CASE']||($p['source_id']??null)!==$case['SOURCE_ID']
                ||($p['source_type']??null)!==$case['SOURCE_TYPE']||($p['policy_version']??null)!==$case['POLICY_VERSION']
                ||($p['stage']??null)!=='FINAL'||($p['contains_raw_recipient']??null)!==false
                ||($p['recipient_resolution']??null)!=='LEGACY_WRITER_AT_DELIVERY'
                ||($destination==='PRIMARY'?array_key_exists('destination',$p):($p['destination']??null)!==$destination))
                throw SifException::conflict('FINAL delivery identity differs');
            return $destination;
        }
        throw SifException::conflict('FINAL delivery key differs');
    }

    /** Entry point for the #2219 owner after its existing delivery service
     * records real acknowledgements. No transport, caller-supplied acceptance
     * or retry is performed here. Lock journal and all rows together; never
     * mark APPLIED from only the primary receipt. */
    public function reconcileFinalDelivery(\PDO $db,DebtClaimCaseRepository $cases,string $uuidEvent): array
    {
        if(getenv('SIF_ENV')!=='development'||$db->inTransaction()) throw SifException::conflict('FINAL reconciliation unavailable');
        $uuidEvent=$this->uuid($uuidEvent,'event UUID');
        $db->beginTransaction();
        try {
            $event=$cases->findEventByUuid($db,$uuidEvent);
            if(!$event) throw SifException::notFound('FINAL event not found');
            $case=$cases->findByUuid($db,$event['UUID_CASE'],true);
            $event=$cases->findEventByUuid($db,$uuidEvent,true);
            if(!$case||!$event||!in_array($case['STATE'],['OPEN','CLOSED'],true)||!in_array($event['RESULT'],['REQUESTED','APPLIED'],true))
                throw SifException::conflict('FINAL case requires reconciliation');
            $targets=$this->finalDestinations($case,$event);
            $receipts=[];$states=[];
            foreach($targets as $destination=>[$type,$hash]){
                $suffix=$destination==='PRIMARY'?'':'|'.$destination;
                $q=$db->prepare('SELECT * FROM notification_outbox WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE');
                $q->execute(['NOTIFY|UC012|'.$uuidEvent.$suffix]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
                if(count($rows)!==1) throw SifException::conflict('FINAL bundle incomplete');
                $row=$rows[0];
                if($this->assertFinalEnvelope($row,$case,$event)!==$destination)
                    throw SifException::conflict('FINAL delivery destination differs');
                $states[$destination]=$row['STATUS'];
                if($row['STATUS']!=='SENT') continue;
                $q=$db->prepare("SELECT UUID_DELIVERY_ATTEMPT,PROVIDER_REF,FINISHED_AT FROM notification_delivery_attempt
                    WHERE UUID_NOTIFICATION=? AND STATUS='SENT' LIMIT 2 FOR UPDATE");
                $q->execute([$row['UUID_NOTIFICATION']]);$attempts=$q->fetchAll(\PDO::FETCH_ASSOC);
                if(count($attempts)!==1||trim((string)$attempts[0]['PROVIDER_REF'])===''||$attempts[0]['FINISHED_AT']===null)
                    throw SifException::conflict('FINAL SENT has no unique delivery acknowledgement');
                $receipts[$destination]=['uuid_notification'=>$row['UUID_NOTIFICATION'],'uuid_delivery_attempt'=>$attempts[0]['UUID_DELIVERY_ATTEMPT']];
            }
            if(count($receipts)!==count($targets)){
                if($event['RESULT']==='APPLIED'||$case['STATE']==='CLOSED')
                    throw SifException::conflict('FINAL historical bundle has missing delivery receipts');
                $db->commit();
                return ['status'=>'COMMUNICATION_PENDING','destinations'=>$states];
            }
            $done=$cases->completeNotice($db,$uuidEvent,true,['delivery_status'=>'SENT','destinations'=>$receipts],
                (new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u'));
            $db->commit();
            return ['status'=>$done['RESULT'],'destinations'=>$states];
        } finally { if($db->inTransaction()) $db->rollBack(); }
    }

    private function uuid(mixed $value, string $label): string
    {
        $value = strtolower(trim((string) $value));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $value
        ) !== 1) {
            throw SifException::validation(
                'Invalid debt claim notification ' . $label
            );
        }

        return $value;
    }
}
