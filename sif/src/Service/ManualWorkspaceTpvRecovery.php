<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Recover only the original signed receipt's canonical queue job. No manual
 * CHARGE, fiscal payload, callback signature, or queue lease is fabricated. */
final class ManualWorkspaceTpvRecovery
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;

    private static function authorize(PDO $db,array $config,array $actor,bool $write):void
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed,static fn($v)=>$v!=='')))throw SifException::forbidden('TPV reconciliation role required');
        if($write&&!self::enabled())throw SifException::unavailable('Manual workspace TPV queue recovery disabled');
    }

    private static function enabled():bool
    {
        return (self::TERMINAL_RELEASED||ManualLinkedRuntime::writeEnabled('TPV'))&&getenv('SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')==='1'
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }

    /** All identity and amounts originate in the signed notification and
     * frozen intent. A shared recipient subset is not a full-family receipt. */
    public static function evidence(array $scope,array $intent,array $notification,array $signed,string $order):array
    {
        if(($intent['DS_ORDER']??null)!==$order||($notification['DS_ORDER']??null)!==$order
            ||($signed['DS_ORDER']??null)!==$order||($intent['SOURCE_TYPE']??null)!==($scope['kind']??null)
            ||(string)($intent['IDPAG']??'')!==(string)$scope['idpag']
            ||(string)($notification['IDPAG']??'')!==(string)$scope['idpag']
            ||($notification['STATUS']??null)!=='VALIDATED'||(int)($notification['SIGNATURE_VALID']??0)!==1
            ||($signed['STATUS']??null)!=='CAPTURED'||($signed['PAYLOAD_HASH']??null)!==($notification['PAYLOAD_HASH']??null)
            ||!is_string($signed['PAYLOAD_HASH']??null)||!preg_match('/^[a-f0-9]{64}$/D',$signed['PAYLOAD_HASH'])
            ||($signed['IMPORT']??null)!==($notification['IMPORT']??null)
            ||($signed['RESPONSE_CODE']??null)!==($notification['RESPONSE_CODE']??null)
            ||!ctype_digit((string)($notification['RESPONSE_CODE']??''))||(int)$notification['RESPONSE_CODE']>99
            ||($intent['CURRENCY']??null)!=='EUR'||($notification['CURRENCY_CODE']??null)!=='978'
            ||(string)($notification['TERMINAL']??'')!==(string)($intent['TERMINAL']??'')
            ||!in_array($intent['STATUS']??null,['CREATED','PENDING','VALIDATED','PAID','PROCESSED','CONFIRMED'],true))
            throw SifException::conflict('Original signed TPV receipt is not reconciled');
        if(!is_string($intent['UUID_INTENT']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$intent['UUID_INTENT'])
            ||(int)($notification['ID']??0)<=0)throw SifException::conflict('Invalid signed receipt identity');
        $amount=$notification['IMPORT'];
        if($amount!==($intent['EXPECTED_AMOUNT']??null)||ManualLinkedSettlementPolicy::cents($amount)<=0)
            throw SifException::conflict('TPV amount differs from frozen intent');
        $snapshot=json_decode((string)($intent['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        if(!is_array($snapshot)||!is_array($snapshot['payment']??null)
            ||(string)($snapshot['payment']['idpag']??'')!==(string)$scope['idpag']
            ||($snapshot['payment']['amount']??null)!==$amount)
            throw SifException::conflict('Original frozen TPV scope unavailable');
        // UC088 has its own recipient-specific owner even if the
        // snapshot happens to contain every original enrollment.
        foreach(['recipient_payment_scope','confirmed_recipient_payment_scope','selected_inscription_ids','recipient_key'] as $field)
            if(array_key_exists($field,$snapshot)||array_key_exists($field,$snapshot['payment']))
                throw SifException::conflict('Recipient-scoped TPV requires its original owner');
        $ids=[];
        if($scope['kind']==='CURS'){
            $ids[]=(int)($snapshot['inscription']['ID']??0);
            if((string)($intent['SOURCE_ID']??'')!==(string)$ids[0])
                throw SifException::conflict('TPV course source differs');
        }else{
            if(!is_array($snapshot['items']??null)||!array_is_list($snapshot['items'])
                ||count($snapshot['items'])>500)throw SifException::conflict('TPV shared members unavailable');
            foreach($snapshot['items'] as $item){
                if((string)($item['inscription']['IDPAG']??'')!==(string)$scope['idpag'])
                    throw SifException::conflict('TPV shared member belongs to another purchase');
                $ids[]=(int)($item['inscription']['ID']??0);
            }
        }
        sort($ids,SORT_NUMERIC);
        if($ids!==$scope['member_ids']||count(array_unique($ids))!==count($ids)||in_array(0,$ids,true))
            throw SifException::conflict('TPV frozen members differ from selected purchase');
        return ['amount'=>$amount,'member_ids'=>$ids,'idpag'=>$scope['idpag'],'type'=>$scope['kind'],
            'notification_id'=>(int)$notification['ID'],'uuid_intent'=>$intent['UUID_INTENT'],
            'signed_hash'=>$signed['PAYLOAD_HASH'],'snapshot_hash'=>hash('sha256',$intent['SNAPSHOT_JSON'])];
    }

    /** Never replay a known receipt as a new charge, even if its queue ACK
     * is missing. Fiscal absence and a real existing allocation are distinct. */
    public static function receiptState(array $e,string $order,string $state,array $payments,array $allocations,?array $job):string
    {
        if(count($payments)!==1)return $payments===[]&&$state!=='PROCESSED'?$state:'REVIEW_REQUIRED';
        $p=array_values($payments)[0];
        if(($p['DS_ORDER']??null)!==$order||($p['METODE']??null)!=='REDSYS'
            ||($p['TIPUS_MOVIMENT']??null)!=='CHARGE'||($p['ESTAT']??null)!=='CONFIRMED'
            ||(string)($p['IDPAG']??'')!==(string)$e['idpag']
            ||($p['IMPORT']??null)!==$e['amount'])return 'REVIEW_REQUIRED';
        if($state==='PROCESSING')return $state;
        $sum=0;$invoices=[];
        foreach($allocations as $a){
            if(!in_array($a['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                ||($a['TIPUS_FACTURA']??null)!=='F1'||($a['ESTAT_FACTURA']??null)!=='ISSUED'
                ||(int)($a['OWNED']??0)!==1||(int)($a['FISCAL_ALTA']??0)!==1
                ||!is_string($a['UUID_FACTURA']??null)
                ||(isset($invoices[$a['UUID_FACTURA']])&&$invoices[$a['UUID_FACTURA']]!==$a['TIPUS_ASSIGNACIO']))
                return 'REVIEW_REQUIRED';
            try{$n=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);}catch(\Throwable){return 'REVIEW_REQUIRED';}
            if($n<=0)return 'REVIEW_REQUIRED';
            $sum+=$n;$invoices[$a['UUID_FACTURA']]=$a['TIPUS_ASSIGNACIO'];
        }
        $amount=ManualLinkedSettlementPolicy::cents($e['amount']);
        if($state==='PROCESSED'){
            return ($job['UUID_PAYMENT']??null)===$p['UUID_PAYMENT']&&isset($invoices[$job['UUID_FACTURA']??''])
                &&$sum===$amount?'PROCESSED':'REVIEW_REQUIRED';
        }
        if($sum>$amount)return 'REVIEW_REQUIRED';
        if($sum===$amount)return 'RECEIPT_WITH_FISCAL_RESULT';
        if(in_array($state,['QUEUED','RETRY'],true))return $state;
        if($sum===0)return 'RECEIPT_WITHOUT_FISCAL_RESULT';
        return 'RECEIPT_PARTIALLY_INVOICED';
    }

    /** One explicit retry of the original incident is admissible only when
     * neither economic/fiscal result nor a worker lease exists. */
    public static function retryableIncident(?array $job,array $e):bool
    {
        if($job===null||($job['STATUS']??null)!=='INCIDENT'
            ||($job['UUID_INTENT']??null)!==$e['uuid_intent']
            ||(int)($job['NOTIFICATION_ID']??0)!==$e['notification_id']
            ||(int)($job['ID']??0)<1||(int)($job['ATTEMPTS']??0)<1
            ||!is_string($job['UUID_JOB']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$job['UUID_JOB']))
            return false;
        foreach(['UUID_FACTURA','UUID_PAYMENT','LOCKED_AT','LOCKED_BY','RESULT_JSON','PROCESSED_AT'] as $field)
            if(!array_key_exists($field,$job)||$job[$field]!==null)return false;
        return true;
    }

    private function observe(PDO $db,PDO $web,array $config,int $anchor,array $scope,string $order,?array $lockedIds=null):array
    {
        $locked=$lockedIds!==null;
        $external=ManualExternalTpvReceipt::inspect($db,$scope,$order);if($external!==null)return $external;
        $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order,$locked);
        $notification=(new RedsysNotificationRepository())->findByDsOrder($db,$order,$locked);
        if(!$intent||!$notification)return ['state'=>'NOT_VERIFIED','execution_available'=>false];
        $q=$db->prepare('SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence
            WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 2'.($locked?' FOR UPDATE':''));
        $q->execute([$order,$order]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];
        try{
            (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
            $e=self::evidence($scope,$intent,$notification,$rows[0],$order);
        }catch(SifException|\DomainException|\JsonException){return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];}
        $job=(new RedsysCallbackQueueRepository(new UuidGenerator()))->findByNotificationId($db,$e['notification_id'],$locked);
        if($job!==null&&($job['UUID_INTENT']??null)!==$e['uuid_intent'])return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];
        $state=$job===null?'SIGNED_WITHOUT_JOB':(string)$job['STATUS'];
        if(!in_array($state,['SIGNED_WITHOUT_JOB','QUEUED','PROCESSING','RETRY','PROCESSED','INCIDENT'],true))
            return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];
        // Never restore a queue if any CHARGE already claims the order.
        $payments=[];$repo=new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator());
        try {
            foreach(['ds_order','reference','provider_ref'] as $key){
                $payment=$repo->findByExternalReceipt($db,[$key=>$order],$locked);
                if($payment!==null)$payments[(string)$payment['UUID_PAYMENT']]=$payment;
            }
        } catch(SifException $error) {
            if($error->getCode()!==409)throw $error;
            return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];
        }
        ksort($payments,SORT_STRING);
        $allocations=[];
        if(count($payments)===1){
            $marks=implode(',',array_fill(0,count($e['member_ids']),'?'));
            $q=$db->prepare("SELECT a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.TIPUS_FACTURA,f.ESTAT_FACTURA,
                EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA AND r.IDPAG=?
                    AND r.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND r.SOURCE_ID IN ($marks))
                AND NOT EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA
                    AND r.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT')
                    AND (r.IDPAG IS NULL OR r.IDPAG<>? OR r.SOURCE_ID IS NULL OR r.SOURCE_ID NOT IN ($marks))) AS OWNED,
                (SELECT COUNT(*) FROM factura_registres g WHERE g.UUID_FACTURA=a.UUID_FACTURA AND g.TIPUS_REGISTRE='ALTA') AS FISCAL_ALTA
                FROM payment_allocation a LEFT JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA
                WHERE a.UUID_PAYMENT=? ORDER BY a.ID LIMIT 501".($locked?' FOR UPDATE':''));
            $q->execute([$e['idpag'],...$e['member_ids'],$e['idpag'],...$e['member_ids'],array_key_first($payments)]);$allocations=$q->fetchAll(PDO::FETCH_ASSOC);
        }
        $state=count($allocations)>500?'REVIEW_REQUIRED':self::receiptState($e,$order,$state,$payments,$allocations,$job);
        $acknowledged=false;$ack=null;$ackReview=false;
        if($state==='PROCESSED'&&count($payments)===1&&$job!==null){
            $manifest=json_decode((string)($job['RESULT_JSON']??''),true);
            try{
                if(!is_array($manifest)||(new RedsysWorkerResultClassifier())->classify($manifest)!=='PROCESSED'
                    ||($manifest['uuid_payment']??null)!==$job['UUID_PAYMENT']
                    ||($manifest['uuid_factura']??null)!==$job['UUID_FACTURA'])$state='REVIEW_REQUIRED';
            }catch(\UnexpectedValueException){$state='REVIEW_REQUIRED';}
            if($state==='PROCESSED'&&($manifest['completion_mode']??null)===ManualHistoricalTpvHandoff::ACK_MODE){
                $acknowledged=ManualHistoricalTpvHandoff::acknowledgementRecorded($db,$e,reset($payments),$allocations,$job);
                if(!$acknowledged)$state='REVIEW_REQUIRED';
            }
        }
        // Already complete fiscal result: no queue re-enqueue, no worker
        // replay, no new payment or F1. Verify the original full ledger.
        if($state==='RECEIPT_WITH_FISCAL_RESULT'&&($job===null||in_array($job['STATUS'],['INCIDENT','QUEUED','RETRY'],true))){
            try{
                $ack=ManualHistoricalTpvHandoff::prepareAcknowledgement($db,$web,$anchor,$order,$lockedIds);
                if($ack['scope']!==$scope||$ack['proof']['uuid_payment']!==array_key_first($payments)
                    ||$ack['proof']['uuid_intent']!==$e['uuid_intent']||$ack['proof']['signed_hash']!==$e['signed_hash']
                    ||$ack['proof']['uuid_job']!==($job['UUID_JOB']??null)
                    ||$ack['proof']['job_status']!==($job['STATUS']??null))
                    throw SifException::conflict('Original TPV ACK preview differs');
            }catch(SifException|\DomainException|\JsonException){$ack=null;$ackReview=true;}
        }
        $clear=$payments===[]&&in_array($intent['STATUS'],['CREATED','PENDING','VALIDATED'],true)
            &&ManualLinkedSettlementPolicy::cents($e['amount'])<=ManualLinkedSettlementPolicy::cents($scope['net'])-ManualLinkedSettlementPolicy::cents($scope['paid']);
        $action=$clear&&$state==='SIGNED_WITHOUT_JOB'?'ENQUEUE_MISSING_JOB':null;
        if($clear&&$state==='INCIDENT'&&self::retryableIncident($job,$e)){
            // One audited manual re-arm per job. Another incident belongs to
            // the reconciliation circuit rather than an unbounded retry loop.
            $audit=$db->prepare("SELECT UUID_EVENT FROM sif_audit_event
                WHERE RESOURCE_TYPE='REDSYS_CALLBACK_JOB' AND RESOURCE_ID=? AND ACTION='TPV_QUEUE_INCIDENT_RETRY'
                AND RESULT='SUCCEEDED' LIMIT 1".($locked?' FOR UPDATE':''));
            $audit->execute([$job['UUID_JOB']]);
            if($audit->fetchColumn()===false)$action='RETRY_ORIGINAL_INCIDENT';
        }
        $can=$action!==null;
        if($ack!==null)$action='ACK_EXISTING_FISCAL_RESULT';
        return ['state'=>$state,'amount'=>$e['amount'],'execution_available'=>self::enabled()
                &&($can||($ack!==null&&ManualHistoricalTpvHandoff::enabled($config))),
            'fingerprint'=>hash('sha256',json_encode([$scope,$e,$state,array_keys($payments),$allocations,$action,
                $job['UUID_JOB']??null,$job['ATTEMPTS']??null,$job['UPDATED_AT']??null,$ack['fingerprint']??null],JSON_THROW_ON_ERROR)),
            'evidence'=>$e,'job'=>$job,'can_enqueue'=>$can,'ack'=>$ack,'acknowledgement_recovered'=>$acknowledged,
            'acknowledgement_review_required'=>$ackReview,'recovery_action'=>$action];
    }
    private static function projection(array $data):array
    {
        return ['ok'=>true,'status'=>'TPV_WORKSPACE_STATUS','state'=>$data['state'],'amount'=>$data['amount']??null,
            'execution_available'=>$data['execution_available'],'fingerprint'=>$data['execution_available']?($data['fingerprint']??null):null,
            'recovery_action'=>$data['recovery_action']??null,'acknowledgement_recovered'=>$data['acknowledgement_recovered']??false,
            'acknowledgement_review_required'=>$data['acknowledgement_review_required']??false,
            'simulation'=>true,'payment_registered'=>false,'invoice_created'=>false];
    }

    public function inspect(PDO $db,PDO $web,array $config,array $actor,int $anchor,array $collection):array
    {
        self::authorize($db,$config,$actor,false);
        $collection=ManualLinkedSettlementPolicy::request($collection);
        if($collection['mode']!=='TPV')throw SifException::validation('TPV order is required');
        $obs=(new ManualLinkedSettlementReader())->read($web,$db,$anchor,$collection);
        $data=$this->observe($db,$web,$config,$anchor,$obs['scope'],$collection['reference']);
        if(!self::matchesPlan($data,$obs['plan'])||!self::matchesDeclaredAmount($collection,$data)){$data['execution_available']=false; $data['fingerprint']=null;}
        return self::projection($data);
    }

    public static function matchesDeclaredAmount(array $collection,array $data):bool
    {
        return !isset($collection['amount'])||($data['amount']??null)===$collection['amount'];
    }

    /** Preview and terminal must agree about materialization. A missing
     * queue task is not permission to replay a payment seen by the ledger. */
    public static function matchesPlan(array $data,array $plan):bool
    {
        return match($data['recovery_action']??null){
            'ACK_EXISTING_FISCAL_RESULT'=>($plan['action']??null)==='ALREADY_INVOICED'
                &&($plan['receipt']['method']??null)==='REDSYS'
                &&($plan['receipt']['attribution_state']??null)==='RECONCILED_ORIGINAL_LOTS'
                &&($plan['receipt']['unreconciled']??null)==='0.00'
                &&($plan['receipt']['total']??null)===($data['amount']??null),
            'ENQUEUE_MISSING_JOB','RETRY_ORIGINAL_INCIDENT'=>array_key_exists('receipt',$plan)&&$plan['receipt']===null,
            default=>false,
        };
    }

    /** Recover the original task. Only unmaterialized receipts return to
     * the worker; fully covered receipts take the separate ACK-only branch. */
    public function enqueue(PDO $db,PDO $web,array $config,array $actor,int $anchor,array $collection,string $fingerprint):array
    {
        self::authorize($db,$config,$actor,true);
        $collection=ManualLinkedSettlementPolicy::request($collection);
        if($collection['mode']!=='TPV'||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))
            throw SifException::validation('Original TPV preview required');
        $reader=new ManualLinkedSettlementReader();
        $obs=$reader->read($web,$db,$anchor,$collection);$ids=$obs['scope']['member_ids'];$order=$collection['reference'];
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            CourseCancellationIngressFence::withIdpag($db,$web,(int)$obs['scope']['idpag'],function()use($db,$web,$config,$actor,$anchor,$collection,$fingerprint,$reader,$obs,$ids,$order){
            if($db->inTransaction()||$db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false||!$db->beginTransaction())
                throw SifException::unavailable('TPV recovery transaction unavailable');
            try{
                SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,$ids);
                foreach($ids as $id)TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
                $fresh=count($ids)===1?$reader->readLockedCourse($web,$db,$anchor,$collection):$reader->readLockedShared($web,$db,$anchor,$collection,$ids);
                if($fresh['scope']!==$obs['scope']||($fresh['plan']['receipt']??null)!==($obs['plan']['receipt']??null))
                    throw SifException::conflict('TPV purchase or receipt already changed');
                $data=$this->observe($db,$web,$config,$anchor,$fresh['scope'],$order,$ids);
                if(!self::matchesPlan($data,$fresh['plan'])||($data['execution_available']??false)!==true
                    ||!is_string($data['fingerprint']??null)||!hash_equals($fingerprint,$data['fingerprint']))
                    throw SifException::conflict('TPV recovery preview changed; inspect original job');
                if(($data['recovery_action']??null)==='ACK_EXISTING_FISCAL_RESULT'){
                    if(($fresh['plan']['action']??null)!=='ALREADY_INVOICED'||!is_array($data['ack']??null)
                        ||!ManualHistoricalTpvHandoff::enabled($config))
                        throw SifException::conflict('Original TPV ACK is not admissible');
                    ManualHistoricalTpvHandoff::acknowledgeExisting($db,$config,$data['ack'],$actor);
                }else{
                    if(($fresh['plan']['receipt']??null)!==null||($data['can_enqueue']??false)!==true)
                        throw SifException::conflict('Original TPV queue replay forbidden for materialized payment');
                    $e=$data['evidence'];
                    $queue=new RedsysCallbackQueueRepository(new UuidGenerator());
                    $retry=$data['recovery_action']==='RETRY_ORIGINAL_INCIDENT';
                    $job=$retry?$queue->retryVerifiedUnmaterializedIncident($db,$data['job']):
                        $queue->enqueue($db,$e['notification_id'],$e['uuid_intent']);
                    if(($job['UUID_INTENT']??null)!==$e['uuid_intent']||($job['STATUS']??null)!==($retry?'RETRY':'QUEUED')
                        ||($retry&&$job['UUID_JOB']!==$data['job']['UUID_JOB']))
                        throw SifException::conflict('Canonical TPV queue job changed');
                    (new SifAuditEventRepository())->append($db,[
                        'request_id'=>$actor['request_id'],'correlation_id'=>$job['UUID_JOB'],'action'=>$retry?'TPV_QUEUE_INCIDENT_RETRY':'TPV_QUEUE_RECOVERY',
                        'result'=>'SUCCEEDED','resource_type'=>'REDSYS_CALLBACK_JOB','resource_id'=>$job['UUID_JOB'],
                        'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                        'reason_code'=>'MANUAL_WORKSPACE_TPV_RECOVERY','changeset'=>['intent'=>$e['uuid_intent'],'idpag'=>$e['idpag'],'signed_hash'=>$e['signed_hash'],'recovery_action'=>$data['recovery_action'],'attempts'=>(int)$job['ATTEMPTS']]
                    ]);
                }
                if(!$db->commit())throw SifException::unavailable('TPV queue ACK uncertain; inspect original order');
            }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
            },null,$obs['scope']['kind']==='CURS'?$anchor:null);
        }finally{RedsysOrderCriticalSection::release($db,$lock);}
        return $this->inspect($db,$web,$config,$actor,$anchor,$collection);
    }
}
