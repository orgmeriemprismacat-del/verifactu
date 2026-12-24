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
    public const TERMINAL_RELEASED=false;

    private static function authorize(PDO $db,array $config,array $actor,bool $write):void
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('TPV reconciliation role required');
        if($write&&!self::enabled())throw SifException::unavailable('Manual workspace TPV queue recovery disabled');
    }

    private static function enabled():bool
    {
        return self::TERMINAL_RELEASED&&getenv('SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')==='1'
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
        if(in_array($state,['QUEUED','PROCESSING','RETRY'],true))return $state;
        $sum=0;$invoices=[];
        foreach($allocations as $a){
            if(!in_array($a['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                ||($a['TIPUS_FACTURA']??null)!=='F1'||($a['ESTAT_FACTURA']??null)!=='ISSUED'
                ||!is_string($a['UUID_FACTURA']??null)||isset($invoices[$a['UUID_FACTURA']]))
                return 'REVIEW_REQUIRED';
            try{$n=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);}catch(\Throwable){return 'REVIEW_REQUIRED';}
            if($n<=0)return 'REVIEW_REQUIRED';
            $sum+=$n;$invoices[$a['UUID_FACTURA']]=true;
        }
        $amount=ManualLinkedSettlementPolicy::cents($e['amount']);
        if($state==='PROCESSED'){
            return ($job['UUID_PAYMENT']??null)===$p['UUID_PAYMENT']&&isset($invoices[$job['UUID_FACTURA']??''])
                &&$sum===$amount?'PROCESSED':'REVIEW_REQUIRED';
        }
        if($sum>$amount)return 'REVIEW_REQUIRED';
        if($sum===$amount)return 'RECEIPT_WITH_FISCAL_RESULT';
        if($sum===0)return 'RECEIPT_WITHOUT_FISCAL_RESULT';
        return 'RECEIPT_PARTIALLY_INVOICED';
    }

    private function observe(PDO $db,array $scope,string $order,bool $locked=false):array
    {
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
        $job=(new RedsysCallbackQueueRepository(new UuidGenerator()))->findByNotificationId($db,$e['notification_id']);
        if($job!==null&&($job['UUID_INTENT']??null)!==$e['uuid_intent'])return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];
        $state=$job===null?'SIGNED_WITHOUT_JOB':(string)$job['STATUS'];
        if(!in_array($state,['SIGNED_WITHOUT_JOB','QUEUED','PROCESSING','RETRY','PROCESSED','INCIDENT'],true))
            return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];
        // Never restore a queue if any CHARGE already claims the order.
        $payments=[];$repo=new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator());
        foreach(['ds_order','reference','provider_ref'] as $key){
            $payment=$repo->findByExternalReceipt($db,[$key=>$order],$locked);
            if($payment!==null)$payments[(string)$payment['UUID_PAYMENT']]=$payment;
        }
        ksort($payments,SORT_STRING);
        $allocations=[];
        if(count($payments)===1){
            $q=$db->prepare('SELECT a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.TIPUS_FACTURA,f.ESTAT_FACTURA
                FROM payment_allocation a LEFT JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA
                WHERE a.UUID_PAYMENT=? ORDER BY a.ID LIMIT 501'.($locked?' FOR UPDATE':''));
            $q->execute([array_key_first($payments)]);$allocations=$q->fetchAll(PDO::FETCH_ASSOC);
        }
        $state=count($allocations)>500?'REVIEW_REQUIRED':self::receiptState($e,$order,$state,$payments,$allocations,$job);
        $can=$state==='SIGNED_WITHOUT_JOB' &&$payments===[]&&in_array($intent['STATUS'],['CREATED','PENDING','VALIDATED'],true)
            &&ManualLinkedSettlementPolicy::cents($e['amount'])<=ManualLinkedSettlementPolicy::cents($scope['net'])-ManualLinkedSettlementPolicy::cents($scope['paid']);
        return ['state'=>$state,'amount'=>$e['amount'],'execution_available'=>$can&&self::enabled(),
            'fingerprint'=>hash('sha256',json_encode([$scope,$e,$state,array_keys($payments),$allocations],JSON_THROW_ON_ERROR)),
            'evidence'=>$e,'job'=>$job,'can_enqueue'=>$can];
    }
    private static function projection(array $data):array
    {
        return ['ok'=>true,'status'=>'TPV_WORKSPACE_STATUS','state'=>$data['state'],'amount'=>$data['amount']??null,
            'execution_available'=>$data['execution_available'],'fingerprint'=>$data['execution_available']?($data['fingerprint']??null):null,
            'simulation'=>true,'payment_registered'=>false];
    }

    public function inspect(PDO $db,PDO $web,array $config,array $actor,int $anchor,array $collection):array
    {
        self::authorize($db,$config,$actor,false);
        $collection=ManualLinkedSettlementPolicy::request($collection);
        if($collection['mode']!=='TPV')throw SifException::validation('TPV order is required');
        $obs=(new ManualLinkedSettlementReader())->read($web,$db,$anchor,$collection);
        return self::projection($this->observe($db,$obs['scope'],$collection['reference']));
    }

    /** Only the missing original job may be queued. Existing, processing,
     * incident and processed jobs retain their canonical owner and state. */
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
            if($db->inTransaction()||$db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false||!$db->beginTransaction())
                throw SifException::unavailable('TPV recovery transaction unavailable');
            try{
                SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,$ids);
                foreach($ids as $id)TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
                $fresh=count($ids)===1?$reader->readLockedCourse($web,$db,$anchor,$collection):$reader->readLockedShared($web,$db,$anchor,$collection,$ids);
                if($fresh['scope']!==$obs['scope']||($fresh['plan']['receipt']??null)!==null)
                    throw SifException::conflict('TPV purchase or receipt already changed');
                $data=$this->observe($db,$fresh['scope'],$order,true);
                if(($data['can_enqueue']??false)!==true||!hash_equals($fingerprint,$data['fingerprint']))
                    throw SifException::conflict('TPV recovery preview changed; inspect original job');
                $e=$data['evidence'];
                $job=(new RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue($db,$e['notification_id'],$e['uuid_intent']);
                if(($job['UUID_INTENT']??null)!==$e['uuid_intent']||($job['STATUS']??null)!=='QUEUED')
                    throw SifException::conflict('Canonical TPV queue job changed');
                (new SifAuditEventRepository())->append($db,[
                    'request_id'=>$actor['request_id'],'correlation_id'=>$job['UUID_JOB'],'action'=>'TPV_QUEUE_RECOVERY',
                    'result'=>'SUCCEEDED','resource_type'=>'REDSYS_CALLBACK_JOB','resource_id'=>$job['UUID_JOB'],
                    'source_environment'=>'DEVELOPMENT','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                    'reason_code'=>'MANUAL_WORKSPACE_TPV_RECOVERY','changeset'=>['intent'=>$e['uuid_intent'],'idpag'=>$e['idpag'],'signed_hash'=>$e['signed_hash']]
                ]);
                if(!$db->commit())throw SifException::unavailable('TPV queue ACK uncertain; inspect original order');
            }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        }finally{RedsysOrderCriticalSection::release($db,$lock);}
        return $this->inspect($db,$web,$config,$actor,$anchor,$collection);
    }
}
