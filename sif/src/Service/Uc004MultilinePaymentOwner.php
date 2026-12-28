<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** The native debtor receipt owns its fiscal allocation; only its M slices
 * own enrollment funds. No client can create this process-local capability. */
final class Uc004MultilinePaymentOwner
{
    private static ?array $active=null;

    public static function owns(PDO $db,string $uuid):bool
    {
        return self::$active!==null&&self::$active['db']===$db&&(isset(self::$active['roots'][$uuid])||(self::$active['uuid']??null)===$uuid);
    }

    public static function assertRoute(PDO $db,array $payload):void
    {
        foreach($payload['allocations']??[] as $allocation){
            $uuid=$allocation['uuid_factura']??null;
            if(is_string($uuid)&&Journal::discover($db,$uuid)!==null&&!self::owns($db,$uuid))
                throw SifException::conflict('UC004 multiline requires its native receipt owner');
        }
        if(isset($payload['uc004_multiline_targets'])&&self::$active===null)
            throw SifException::conflict('UC004 target allocation belongs to the receipt owner');
    }

    public static function memberIds(array $targets):array
    {
        $ids=[];
        foreach($targets as $t)if($t['kind']==='MEMBER')$ids[]=$t['id_insc'];
        sort($ids,SORT_NUMERIC);return $ids;
    }

    /** Called only by authenticated bank reconciliation or the signed Redsys
     * invoice terminal, inside its already-authorized owning transaction. */
    public static function charge(PDO $db,PaymentService $payments,array $payload,?array $explicit=null,?PDO $web=null,?array $direct=null,?callable $afterPersist=null):array
    {
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
            throw SifException::unavailable('UC004 multiline settlement fence unavailable');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $alloc=$payload['allocations']??[];
        $uuid=$alloc[0]['uuid_factura']??null;
        $amount=Uc004MultilineEconomicPlan::cents($payload['amount']??null);
        if(!is_string($uuid)||count($alloc)!==1||!in_array($alloc[0]['allocation_type']??null,$direct===null?['INVOICE_PAYMENT']:['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
            ||Uc004MultilineEconomicPlan::cents($alloc[0]['amount']??null)!==$amount
            ||($payload['movement_type']??null)!=='CHARGE'||!in_array($payload['method']??null,['TRANSFERENCIA','REDSYS'],true)
            ||($direct===null&&(!empty($payload['idpag'])||!empty($payload['inscription_id'])||!empty($payload['enrollment_allocations']))))
            throw SifException::conflict('UC004 requires one independently verified debtor receipt');
        $discovered=Journal::discover($db,$uuid);
        if($discovered===null)throw SifException::conflict('UC004 multiline origin unavailable');
        foreach(self::memberIds($discovered) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        $journal=new Journal();
        $account=$journal->account($db,$uuid);
        if($account['targets']!==$discovered)throw SifException::conflict('UC004 target topology changed');
        if($direct!==null){
            $id=$direct['id_insc'];$idpag=$direct['idpag'];
            if(($payload['idpag']??null)!==$idpag||($account['targets']['M:'.$id]['idpag']??null)!==$idpag
                ||(isset($payload['inscription_id'])&&$payload['inscription_id']!==$id))
                throw SifException::conflict('UC004 direct member identity changed');
            $explicit=['M:'.$id=>$amount];
            if($web===null){
                $order=$payload['ds_order']??null;
                if(($payload['source_channel']??null)!=='REDSYS'||!is_string($order)||($payload['method']??null)!=='REDSYS')
                    throw SifException::conflict('UC004 requires a signed direct receipt');
                $intent=(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($db,$order,true);
                $frozen=json_decode((string)($intent['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
                $notification=InvoicePaymentLinkService::one($db,'SELECT STATUS,SIGNATURE_VALID,IDPAG,IMPORT FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$order]);
                $source=$intent['SOURCE_TYPE']??null;
                $usoc=$source==='USOC_ALUMNE'&&($frozen['payment']['uc004_student_collection']??null)==='V7';
                if(($source!=='CURS'&&!$usoc)||(int)($intent['SOURCE_ID']??0)!==$id||(int)($intent['IDPAG']??0)!==$idpag
                    ||($intent['CURRENCY']??null)!=='EUR'||Uc004MultilineEconomicPlan::cents((string)$intent['EXPECTED_AMOUNT'])!==$amount
                    ||($frozen['payment']['before_payment_invoice_uuid']??null)!==$uuid
                    ||($notification['STATUS']??null)!=='VALIDATED'||(int)($notification['SIGNATURE_VALID']??0)!==1
                    ||(int)$notification['IDPAG']!==$idpag||Uc004MultilineEconomicPlan::cents((string)$notification['IMPORT'])!==$amount)
                    throw SifException::conflict('UC004 signed direct receipt evidence changed');
                if($usoc){
                    Uc004MultilineUsocQuota::assertCardBinding($db,$account,$id,$frozen);
                    $direct['usoc']=$frozen;
                }elseif(isset($frozen['payment']['uc004_student_collection'])){
                    throw SifException::conflict('UC004 USOC card source changed');
                }
                $direct['net']=Uc004MultilineEconomicPlan::cents($frozen['payment']['contract_total']??$frozen['inscription']['A_PAGAR']??null);
                $direct['paid']=Uc004MultilineEconomicPlan::cents($frozen['payment']['paid_before']??'0.00');
            }
        }
        $repository=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $existing=$repository->findByIdempotencyKey($db,$payload['idempotency_key'],true)
            ??$repository->findByExternalReceipt($db,$payload,true);
        $event=null;
        if($existing!==null){
            foreach($account['events'] as $e)if($e['uuid']===$existing['UUID_PAYMENT'])$event=$e;
            if(($event['kind']??null)!=='CHARGE'||$event['amount']!==$amount||($explicit!==null&&$event['allocations']!==$explicit))
                throw SifException::conflict('UC004 receipt replay lacks exact native attribution');
            $split=$event['allocations'];
        }else{
            if($direct!==null){
                Uc004MultilineMemberAccount::assertMember($db,$account,$direct['id_insc'],$direct['idpag'],$direct['net'],$direct['paid']);
                if($web===null)Uc004MultilineWebProjection::assertAcknowledged($db,$account,$direct['id_insc'],$direct['idpag'],$direct['net'],$direct['paid'],$payload['ds_order'],$direct['usoc']??null);
            }
            if($web!==null){
                $families=Uc004MultilineCommercialBinding::linkedFamilies($db,$account);
                if($families!==[]){
                    if($direct!==null||($payload['method']??null)!=='TRANSFERENCIA'||($payload['source_channel']??null)!=='INTRANET')
                        throw SifException::conflict('UC004 specialist receipt must use its member owner');
                    Uc004MultilineWebProjection::assertEntityRemainder($db,$web,$account);
                }else Uc004MultilineWebProjection::assertCurrent($db,$web,$account);
            }
            elseif($direct===null)throw SifException::conflict('UC004 requires verified WEB projection before new collection');
            $split=Uc004MultilineEconomicPlan::charge($account['targets'],$account['state']['balances'],$account['state']['paid'],$amount,$explicit);
        }
        $payload['uc004_multiline_targets']=$split;
        self::$active=['db'=>$db,'uuid'=>$uuid];
        try{
            return $payments->registerPaymentInTransaction($db,$payload,function(PDO $tx,array $command,array $created)use($account,$uuid,$journal,$split,$amount,$event,$afterPersist):void{
                if(($created['idempotency_reused']??false)===true){
                    if($event===null||$created['uuid_payment']!==$event['uuid'])
                        throw SifException::conflict('UC004 unexpected native receipt reuse');
                    self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,$event)['state']);
                    if($afterPersist!==null)$afterPersist($tx,$command,$created);
                    return;
                }
                $funds=new EnrollmentFundMovementRepository(new UuidGenerator());
                $order=0;
                foreach($split as $key=>$part){
                    if($account['targets'][$key]['kind']!=='MEMBER')continue;
                    $id=$account['targets'][$key]['id_insc'];
                    $funds->insertOrReuseExternalAllocation($tx,[
                        'idempotency_key'=>'UC004|MULTILINE|'.$created['uuid_payment'].'|'.$id,
                        'order'=>++$order,'uuid_payment'=>$created['uuid_payment'],'uuid_factura'=>$uuid,
                        'invoice_line_id'=>$account['course_line_id'],'id_insc'=>$id,
                        'amount'=>GroupedUc004Coverage::money($part),'correlation_id'=>$created['uuid_payment']]);
                }
                self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,['kind'=>'CHARGE','uuid'=>$created['uuid_payment'],'amount'=>$amount,'allocations'=>$split])['state']);
                if($afterPersist!==null)$afterPersist($tx,$command,$created);
            });
        }finally{self::$active=null;}
    }
    /** Discover each immutable root once; a receipt must not repeat an invoice
     * allocation. Lock the union of enrollments in canonical FLOW order. */
    private static function roots(PDO $db,array $payload):array
    {
        $roots=[];$seen=[];$ambiguous=false;
        foreach($payload['allocations']??[] as $r){
            $uuid=$r['uuid_factura']??null;
            if(!is_string($uuid)){$ambiguous=true;continue;}
            if(isset($seen[$uuid]))$ambiguous=true;
            $seen[$uuid]=true;
            $targets=Journal::discover($db,$uuid);
            if($targets!==null)$roots[$uuid]=['targets'=>$targets,'amount'=>Uc004MultilineEconomicPlan::cents($r['amount']??null)];
        }
        if($roots!==[]&&$ambiguous)throw SifException::conflict('UC004 receipt has ambiguous fiscal allocations');
        ksort($roots,SORT_STRING);
        return $roots;
    }

    private static function lockRoots(PDO $db,array $roots):array
    {
        $members=[];
        foreach($roots as $uuid=>$root)foreach(self::memberIds($root['targets']) as $id){
            if(isset($members[$id]))throw SifException::conflict('UC004 receipt repeats a member across fiscal origins');
            $members[$id]=$uuid;
        }
        ksort($members,SORT_NUMERIC);
        foreach(array_keys($members) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        foreach($roots as $uuid=>&$root){
            $root['before']=(new Journal())->account($db,$uuid);
            if($root['before']['targets']!==$root['targets'])throw SifException::conflict('UC004 target topology changed');
        }
        unset($root);
        return $roots;
    }

    /** Authenticated bank adapter has frozen the exact invoice selectors
     * behind the edition ingress fence. Each debtor allocation is independent;
     * the central PaymentService still checks a single fiscal recipient. */
    public static function registerBankCharge(PDO $db,PaymentService $payments,array $payload,PDO $web):array
    {
        $roots=self::roots($db,$payload);
        if(count($roots)<2||count($roots)!==count($payload['allocations'])||!$db->inTransaction()
            ||self::$active!==null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()
            ||($payload['movement_type']??null)!=='CHARGE'||($payload['method']??null)!=='TRANSFERENCIA'
            ||($payload['source_channel']??null)!=='INTRANET'||!empty($payload['idpag'])||!empty($payload['enrollment_allocations'])
            ||array_sum(array_column($roots,'amount'))!==Uc004MultilineEconomicPlan::cents($payload['amount']))
            throw SifException::conflict('UC004 bank receipt needs exclusively verified multiline debtor allocations');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $roots=self::lockRoots($db,$roots);
        foreach($payload['allocations'] as $r)if(($r['allocation_type']??null)!=='INVOICE_PAYMENT')
            throw SifException::conflict('UC004 invalid bank allocation type');
        $repository=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $existing=$repository->findByIdempotencyKey($db,$payload['idempotency_key'],true)
            ??$repository->findByExternalReceipt($db,$payload,true);
        foreach($roots as $uuid=>&$root){
            $a=$root['before'];
            if($existing!==null){
                $event=null;
                foreach($a['events'] as $e)if($e['uuid']===$existing['UUID_PAYMENT'])$event=$e;
                if(($event['kind']??null)!=='CHARGE'||$event['amount']!==$root['amount'])
                    throw SifException::conflict('UC004 bank replay lacks exact native attribution');
                $root['event']=$event;
            }else{
                if(Uc004MultilineCommercialBinding::linkedFamilies($db,$a)!==[])
                    Uc004MultilineWebProjection::assertEntityRemainder($db,$web,$a);
                else Uc004MultilineWebProjection::assertCurrent($db,$web,$a);
                $root['split']=Uc004MultilineEconomicPlan::charge($a['targets'],$a['state']['balances'],$a['state']['paid'],$root['amount']);
            }
        }
        unset($root);
        self::$active=['db'=>$db,'roots'=>$roots,'kind'=>'BANK'];
        try{
            return $payments->registerPaymentInTransaction($db,$payload,function(PDO $tx,array $command,array $created)use($roots):void{
                $journal=new Journal();$funds=new EnrollmentFundMovementRepository(new UuidGenerator());$order=0;
                foreach($roots as $uuid=>$root){
                    $a=$root['before'];$payment=$created['uuid_payment'];
                    if(($created['idempotency_reused']??false)===true){
                        if(($root['event']['uuid']??null)!==$payment)throw SifException::conflict('UC004 unexpected bank receipt reuse');
                        $event=$root['event'];
                    }else{
                        if(isset($root['event']))throw SifException::conflict('UC004 bank receipt replay changed');
                        foreach($root['split'] as $key=>$part){
                            if($a['targets'][$key]['kind']!=='MEMBER')continue;
                            $id=$a['targets'][$key]['id_insc'];
                            $funds->insertOrReuseExternalAllocation($tx,[
                                'idempotency_key'=>'UC004|MULTILINE|'.$payment.'|'.$id,
                                'order'=>++$order,'uuid_payment'=>$payment,'uuid_factura'=>$uuid,
                                'invoice_line_id'=>$a['course_line_id'],'id_insc'=>$id,
                                'amount'=>GroupedUc004Coverage::money($part),'correlation_id'=>$payment]);
                        }
                        $event=['kind'=>'CHARGE','uuid'=>$payment,'amount'=>$root['amount'],'allocations'=>$root['split']];
                    }
                    self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,$event)['state']);
                    unset(self::$active['roots'][$uuid]['before']);
                }
            });
        }finally{self::$active=null;}
    }

    /** Existing PACK/GRUP owner has already verified the full commercial
     * receipt plan and payer. Preserve its lots/ownership, journal every
     * affected fiscal share atomically (including mixed legacy invoices). */
    public static function registerSharedCharge(PDO $db,PaymentService $payments,array $payload,array $attributions,string $kind,string $operation,callable $persist):array
    {
        $roots=self::roots($db,$payload);
        if($roots===[]){
            return $payments->registerPaymentInTransaction($db,$payload,$persist);
        }
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'
            ||!ManualLinkedRuntime::fenceEnabled()||!in_array($kind,['PACK','GRUP'],true)||($payload['movement_type']??null)!=='CHARGE')
            throw SifException::conflict('UC004 shared receipt requires verified multiline origins');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $idpag=$payload['idpag']??null;
        $roots=self::lockRoots($db,$roots);
        $op=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$operation]);
        if(!is_int($idpag)||$idpag<=0||($op['SOURCE_TYPE']??null)!==($kind==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE')
            ||($kind==='GRUP'?$op['SOURCE_ID']!=='IDPAG:'.$idpag:!preg_match('/^IDPAG:'.$idpag.'\|PACK:[1-9][0-9]*$/D',$op['SOURCE_ID'])))
            throw SifException::conflict('UC004 shared commercial ownership changed');
        foreach($roots as $uuid=>&$root){
            $a=$root['before'];$split=[];
            $members=Uc004MultilineCommercialBinding::assertLinked($db,$a,$operation,$kind,$idpag);
            Uc004MultilineCommercialBinding::linkedFamilies($db,$a);
            Uc004MultilineWebProjection::assertSharedAcknowledged($db,$a);
            foreach($attributions as $r){
                if(($r['uuid_factura']??null)!==$uuid)continue;
                $id=$r['id_insc'];$key='M:'.$id;
                if(isset($split[$key])||!isset($members[$id])||($a['targets'][$key]['idpag']??null)!==$idpag
                    ||(int)$r['invoice_line_id']!==$a['course_line_id'])
                    throw SifException::conflict('UC004 specialist attribution does not match member');
                $split[$key]=Uc004MultilineEconomicPlan::cents($r['amount']);
            }
            $root['split']=Uc004MultilineEconomicPlan::charge($a['targets'],$a['state']['balances'],$a['state']['paid'],$root['amount'],$split);
            foreach($root['split'] as $key=>$part)Uc004MultilineWebProjection::assertNativeFunds($db,$a,$a['targets'][$key]['id_insc']);
        }
        unset($root);
        self::$active=['db'=>$db,'roots'=>$roots,'kind'=>'SHARED'];
        try{
            return $payments->registerPaymentInTransaction($db,$payload,function(PDO $tx,array $command,array $created)use($persist):void{
                if(($created['idempotency_reused']??true)!==false)throw SifException::conflict('UC004 shared receipt requires original native replay');
                $persist($tx,$command,$created);
                self::appendSharedCharge($tx,$created['uuid_payment']);
                (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$created['uuid_payment']);
            });
        }finally{self::$active=null;}
    }

    /** Joint external receipt is authorized only by the in-transaction
     * custody plan. Sum all local family/member slices before writing one
     * event per fiscal root. No specialist may create its own CHARGE. */
    public static function registerJointExternalCharge(PDO $db,PaymentService $payments,array $payload,array $families,callable $persist):array
    {
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()
            ||($payload['movement_type']??null)!=='CHARGE'||($payload['method']??null)!=='REDSYS'||($payload['source_channel']??null)!=='RECONCILIATION'
            ||($payload['idpag']??null)!==null||!ManualExternalTpvInvoiceReceipt::activeJoint($db,$payload,$families))
            throw SifException::conflict('UC004 joint external custody unavailable');
        $roots=self::lockRoots($db,self::roots($db,$payload));$direct=[];$splits=[];
        foreach($families as $part){
            if(isset($part['entity_direct']))continue;
            $scope=$part['scope'];
            if(isset($part['native_direct'])){
                $d=$part['native_direct'];$u=$d['root'];$a=$roots[$u]['before']??null;
                if(!$a||$a['hash']!==$d['snapshot_hash']||$a['course_line_id']!==$d['line'])
                    throw SifException::conflict('UC004 direct member root changed');
                $owners=Uc004MultilineCommercialBinding::memberFamilies($db,$a);
                foreach($d['split'] as $key=>$n){$id=$a['targets'][$key]['id_insc']??null;
                    if(!is_int($id)||isset($owners[$id])||isset($splits[$u][$key])||($a['targets'][$key]['idpag']??null)!==$scope['shared_idpag'])
                        throw SifException::conflict('UC004 direct receipt conflicts with specialist ownership');
                    $splits[$u][$key]=$n;$direct[]=['root'=>$u,'id'=>$id,'line'=>$d['line'],'amount'=>$n];
                }
                continue;
            }
            foreach($part['native']['attributions'] as $r){
                $u=$r['uuid_factura'];if(!isset($roots[$u]))continue;$a=$roots[$u]['before'];$id=$r['id_insc'];$key='M:'.$id;
                $members=Uc004MultilineCommercialBinding::assertLinked($db,$a,$scope['uuid_operation'],$scope['kind'],$scope['shared_idpag']);
                if(!isset($members[$id])||isset($splits[$u][$key])||($a['targets'][$key]['idpag']??null)!==$scope['shared_idpag']||$a['course_line_id']!==$r['invoice_line_id'])
                    throw SifException::conflict('UC004 joint specialist member attribution changed');
                $splits[$u][$key]=Uc004MultilineEconomicPlan::cents($r['amount']);
            }
        }
        foreach($roots as $u=>&$root){
            $a=$root['before'];
            Uc004MultilineWebProjection::assertSharedAcknowledged($db,$a);
            $root['split']=Uc004MultilineEconomicPlan::charge($a['targets'],$a['state']['balances'],$a['state']['paid'],$root['amount'],$splits[$u]??[]);
            foreach($root['split'] as $key=>$n)Uc004MultilineWebProjection::assertNativeFunds($db,$a,$a['targets'][$key]['id_insc']);
        }
        unset($root);
        self::$active=['db'=>$db,'roots'=>$roots,'kind'=>'JOINT_EXTERNAL'];
        try{return $payments->registerPaymentInTransaction($db,$payload,static function(PDO $tx,array $command,array $created)use($roots,$direct,$persist):void{
            if(($created['idempotency_reused']??true)!==false)throw SifException::conflict('UC004 joint external receipt already exists');
            $persist($tx,$command,$created);
            $payment=$created['uuid_payment'];$funds=new EnrollmentFundMovementRepository(new UuidGenerator());$journal=new Journal();
            $q=$tx->prepare('SELECT COALESCE(MAX(ORDRE),0) FROM enrollment_fund_movement WHERE UUID_PAYMENT=?');$q->execute([$payment]);$ordinal=(int)$q->fetchColumn();
            foreach($direct as $d)$funds->insertOrReuseExternalAllocation($tx,[
                'idempotency_key'=>'UC004|MULTILINE|'.$payment.'|'.$d['id'],'order'=>++$ordinal,'uuid_payment'=>$payment,'uuid_factura'=>$d['root'],
                'invoice_line_id'=>$d['line'],'id_insc'=>$d['id'],'amount'=>GroupedUc004Coverage::money($d['amount']),'correlation_id'=>$payment]);
            foreach($roots as $uuid=>$root){
                self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,['kind'=>'CHARGE','uuid'=>$payment,'amount'=>$root['amount'],'allocations'=>$root['split']])['state']);
                unset(self::$active['roots'][$uuid]['before']);
            }
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$payment);
        });}finally{self::$active=null;}
    }

    /** Called after all specialist lots and ownership rows exist, just before
     * the standard complete-charge integrity guard. No intermediate commit. */
    public static function appendSharedCharge(PDO $db,string $payment):void
    {
        if(self::$active===null||self::$active['db']!==$db||(self::$active['kind']??null)!=='SHARED')return;
        if(isset(self::$active['appended'])){
            if(self::$active['appended']!==$payment)throw SifException::conflict('UC004 shared settlement changed payment');
            return;
        }
        $journal=new Journal();
        foreach(self::$active['roots'] as $uuid=>$root){
            self::refreshStatus($db,$uuid,$journal->append($db,$uuid,['kind'=>'CHARGE','uuid'=>$payment,
                'amount'=>$root['amount'],'allocations'=>$root['split']])['state']);
            unset(self::$active['roots'][$uuid]['before']);
        }
        self::$active['appended']=$payment;
    }

    /** Apply an existing monetary credit exactly once to a member slice. */
    public static function compensate(PDO $db,array $a,array $credit,array $payload,?array $existing,callable $persist):array
    {
        if(!$db->inTransaction()||self::$active!==null)throw SifException::conflict('UC004 compensation owner unavailable');
        $uuid=$a['uuid'];$target='M:'.($payload['target_enrollment_id']??'');
        $amount=Uc004MultilineEconomicPlan::cents($payload['amount']);
        $split=[$target=>$amount];
        if($existing===null)$split=Uc004MultilineCreditOwner::application($db,$a,$credit,$payload);
        else{
            $event=array_column($a['events'],null,'uuid')[$existing['UUID_PAYMENT']]??null;
            if($event===null||$event['kind']!=='COMPENSATION'||$event['credit_uuid']!==$credit['UUID_CREDIT']
                ||$event['amount']!==$amount||$event['allocations']!==$split)
                throw SifException::conflict('UC004 compensation replay differs');
        }
        self::$active=['db'=>$db,'roots'=>[$uuid=>['before'=>$a]],'kind'=>'COMPENSATION'];
        try{
            $result=$persist();
            if($existing===null){
                if(($result['idempotency_reused']??true)!==false)throw SifException::conflict('UC004 compensation concurrent replay');
                $event=['kind'=>'COMPENSATION','uuid'=>$result['uuid_payment'],'credit_uuid'=>$credit['UUID_CREDIT'],'amount'=>$amount,'allocations'=>$split];
                self::refreshStatus($db,$uuid,(new Journal())->append($db,$uuid,$event)['state']);
            }
            return $result+['uc004_projection_required'=>true];
        }finally{self::$active=null;}
    }

    /** Native UC028/FAC044 confirmed refund: the original evidence and
     * reservation workflow owns the exit. Each V7 origin owns only its part. */
    public static function registerMemberRefund(PDO $db,PaymentService $payments,array $payload,array $parts,callable $persist,array $entitySlices=[],array $specialistAmounts=[]):array
    {
        $roots=self::roots($db,$payload);
        if($roots===[]){
            if($entitySlices!==[])throw SifException::conflict('UC004 entity receipt lacks native owner');
            if($specialistAmounts!==[])self::assertSpecialistScope($db,$payload,$parts,$specialistAmounts);
            return $payments->registerPaymentInTransaction($db,$payload,$persist);
        }
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'
            ||!ManualLinkedRuntime::fenceEnabled()||($payload['movement_type']??null)!=='REFUND')
            throw SifException::conflict('UC004 member return requires native fiscal origins');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $roots=self::lockRoots($db,$roots);
        $sums=$specialistAmounts;
        foreach($specialistAmounts as $root=>$cents)if(isset($roots[$root])||!Fac044SpecialistReceipt::owns($db,$root,$payload))
            throw SifException::conflict('Independent specialist overlaps native fiscal root');
        foreach($parts as $part){
            $uuid=$part['uuid_factura']??null;
            $amount=Uc004MultilineEconomicPlan::cents($part['amount']??null);
            if(!is_string($uuid)||$amount<=0)throw SifException::conflict('UC004 invalid return part');
            $sums[$uuid]=($sums[$uuid]??0)+$amount;
            if(!isset($roots[$uuid]))continue; // existing FAC044 owner verifies legacy/credit parts
            $id=$part['source_enrollment_id']??null;$key='M:'.$id;
            $a=$roots[$uuid]['before'];
            if(($part['uuid_credit']??null)!==null||!isset($a['targets'][$key])
                ||isset($roots[$uuid]['parts'][$key])||$amount>$a['state']['excess'][$key])
                throw SifException::conflict('UC004 refund exceeds this corrected member or has indirect ownership');
            $roots[$uuid]['parts'][$key]=$part;
        }
        foreach($entitySlices as $uuid=>$slices){
            if(!isset($roots[$uuid]))throw SifException::conflict('UC004 entity refund lacks native fiscal root');
            $a=$roots[$uuid]['before'];
            $slices=Uc004MultilineEconomicPlan::refundBatch($a,$slices);
            foreach($slices as $slice){
                if(($a['targets'][$slice['target']]['kind']??null)!=='ENTITY')
                    throw SifException::conflict('UC004 entity refund cannot consume member funds');
                $sums[$uuid]=($sums[$uuid]??0)+$slice['amount'];
            }
            $roots[$uuid]['entity_refunds']=$slices;
        }
        $expected=[];
        foreach($payload['allocations'] as $r)$expected[$r['uuid_factura']]=Uc004MultilineEconomicPlan::cents($r['amount']);
        ksort($expected);ksort($sums);
        if($expected!==$sums||array_sum($sums)!==Uc004MultilineEconomicPlan::cents($payload['amount']??null))
            throw SifException::conflict('UC004 refund fiscal/member scope incomplete');
        self::$active=['db'=>$db,'roots'=>$roots,'kind'=>'REFUND'];
        try{
            return $payments->registerPaymentInTransaction($db,$payload,function(PDO $tx,array $command,array $created)use($roots,$persist):void{
                if(($created['idempotency_reused']??true)!==false)throw SifException::conflict('UC004 refund requires original native replay');
                // The native callback may verify the newly created exit. Its
                // previous native receipts are frozen under the same locks.
                $persist($tx,$command,$created);
                $journal=new Journal();
                foreach($roots as $uuid=>$root){
                    $refunds=$root['entity_refunds']??[];
                    foreach($root['parts']??[] as $target=>$part){
                        $rows=InvoicePaymentLinkService::rows($tx,"SELECT p.IMPORT AS CONSUMED_IMPORT,m.*
                            FROM enrollment_fund_movement x JOIN enrollment_fund_movement_provenance p ON p.UUID_MOVEMENT=x.UUID_MOVEMENT
                            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
                            WHERE x.UUID_PAYMENT=? AND x.UUID_FACTURA=? AND x.ID_INSC_ORIGEN=? AND x.MOVEMENT_TYPE='REFUND_EXIT'
                            AND p.RELATION_TYPE='CONSUMES' FOR UPDATE",[$created['uuid_payment'],$uuid,$part['source_enrollment_id']]);
                        $byCharge=[];
                        foreach($rows as $r){
                            $charge=$r['UUID_PAYMENT'];
                            if($r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'){
                                if(!in_array($charge,$part['origin_payment_uuids'],true))throw SifException::conflict('UC004 unapproved refund root');
                            }elseif($r['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'){
                                // The owning UC028 workflow already verified its signed monetary DAG and reservation.
                                $creditIds=array_column($part['credit_ownership_bindings']??[],'uuid_credit');
                                if(!in_array($r['UUID_CREDIT'],$creditIds,true)||!isset($root['before']['state']['roots'][$charge][$target]))
                                    throw SifException::conflict('UC004 unapproved indirect refund root');
                            }else throw SifException::conflict('UC004 refund source requires specialized owner');
                            $byCharge[$charge]=($byCharge[$charge]??0)+Uc004MultilineEconomicPlan::cents((string)$r['CONSUMED_IMPORT']);
                        }
                        if(array_sum($byCharge)!==Uc004MultilineEconomicPlan::cents($part['amount']))throw SifException::conflict('UC004 refund sources incomplete');
                        ksort($byCharge);
                        foreach($byCharge as $charge=>$amount)$refunds[]=['target'=>$target,'charge_uuid'=>$charge,'amount'=>$amount];
                    }
                    $refunds=Uc004MultilineEconomicPlan::refundBatch($root['before'],$refunds);
                    self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,['kind'=>'REFUND','uuid'=>$created['uuid_payment'],'amount'=>$root['amount'],'refunds'=>$refunds])['state']);
                    unset(self::$active['roots'][$uuid]['before']);
                }
            });
        }finally{self::$active=null;}
    }

    private static function assertSpecialistScope(PDO $db,array $payload,array $parts,array $amounts):void
    {
        foreach($amounts as $root=>$cents)if(!Fac044SpecialistReceipt::owns($db,$root,$payload))
            throw SifException::conflict('Independent specialist payment lacks its verified owner');
        foreach($parts as $p){
            if(isset($amounts[$p['uuid_factura']]))throw SifException::conflict('Independent specialist overlaps member account');
            $root=$p['uuid_factura'];$sums[$root]=($sums[$root]??0)+Uc004MultilineEconomicPlan::cents($p['amount']);
        }
        $sums=($sums??[])+$amounts;$expected=[];
        foreach($payload['allocations'] as $r)$expected[$r['uuid_factura']]=Uc004MultilineEconomicPlan::cents($r['amount']);
        ksort($sums);ksort($expected);
        if($sums!==$expected||array_sum($sums)!==Uc004MultilineEconomicPlan::cents($payload['amount']))
            throw SifException::conflict('Independent specialist payment does not conserve the whole receipt');
    }

    /** Earlier verified charge/return facts during the exact active callback. */
    public static function previousAccount(PDO $db,string $uuid):?array
    {
        return self::owns($db,$uuid)?(self::$active['roots'][$uuid]['before']??self::$active['before']??null):null;
    }

    /** Mutable collection projection only; never modify fiscal totals. */
    public static function refreshStatus(PDO $db,string $uuid,array $state):void
    {
        if(!$db->inTransaction())throw SifException::conflict('UC004 status requires native transaction');
        $charged=0;$returned=0;
        foreach($state['roots'] as $slices)foreach($slices as $slice){$charged+=$slice['charged'];$returned+=$slice['returned'];}
        $pending=array_sum($state['pending']);$excess=array_sum($state['excess']);
        $total=array_sum(array_column($state['balances'],'total'));
        // Conversion to credit is not a cash refund. Keep that debit in
        // the net balance, without counting it as a registered return.
        $creditCreated=$state['credit_created']??0;
        $status=(new PaymentStatusCalculator())->calculate(GroupedUc004Coverage::money($total),
            GroupedUc004Coverage::money($charged-$creditCreated),GroupedUc004Coverage::money($returned-$creditCreated));
        // A surplus on one line cannot conceal another line's unpaid debt.
        if($pending>0&&$excess>0&&$returned===0)$status='PARTIAL';
        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT=? WHERE UUID_FACTURA=?')->execute([$status,$uuid]);
        $netCash=0;
        foreach($state['roots'] as $pay=>$slices){
            $p=InvoicePaymentLinkService::one($db,'SELECT TIPUS_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=?',[$pay]);
            if(($p['TIPUS_MOVIMENT']??null)==='CHARGE')foreach($slices as $slice)$netCash+=$slice['charged']-$slice['returned'];
        }
        if($pending===0&&$total>0&&$netCash>=$total){
            $q=$db->prepare("SELECT MAX(p.DATA_MOVIMENT) FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE a.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED'");
            $q->execute([$uuid]);$date=$q->fetchColumn();
            if(!is_string($date)||$date==='')return; // settlement wholly by compensation has no bank date
            $db->prepare('UPDATE factura SET DATA_PAGAMENT=? WHERE UUID_FACTURA=? AND DATA_PAGAMENT IS NULL')->execute([$date,$uuid]);
        }
    }

    /** One independently imported external return, one PaymentService UUID.
     * Each fiscal root retains its own case-authorized free-line slices. */
    public static function refundEntities(PDO $db,array $accounts,array $evidence,array $partsByRoot,string $scopeId):array
    {
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()
            ||$accounts===[]||array_keys($accounts)!==array_keys($partsByRoot))
            throw SifException::conflict('UC004 entity refund owner unavailable');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $allocations=[];$events=[];$amount=0;$roots=[];
        foreach($accounts as $uuid=>$account){
            if($uuid!==$account['uuid'])throw SifException::conflict('UC004 refund fiscal scope changed');
            $parts=Uc004MultilineEconomicPlan::refundBatch($account,$partsByRoot[$uuid]);$sum=0;
            foreach($parts as $part){
                if(($account['targets'][$part['target']]['kind']??null)!=='ENTITY')
                    throw SifException::conflict('UC004 entity return cannot consume enrollment funds');
                $sum+=$part['amount'];
            }
            InvoicePaymentReservationGuard::assertAvailable($db,$uuid);
            $allocations[]=['uuid_factura'=>$uuid,'amount'=>GroupedUc004Coverage::money($sum),'allocation_type'=>'INVOICE_REFUND'];
            $events[$uuid]=['kind'=>'REFUND','amount'=>$sum,'refunds'=>$parts];
            $roots[$uuid]=['before'=>$account];$amount+=$sum;
        }
        if($amount!==Uc004MultilineEconomicPlan::cents($evidence['amount']))
            throw SifException::conflict('UC004 entity returns do not conserve the verified receipt');
        $payments=new PaymentService(new \Prisma\Sif\Database\TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        self::$active=['db'=>$db,'roots'=>$roots,'kind'=>'ENTITY_REFUND'];
        try{
            return $payments->registerPaymentInTransaction($db,[
                'idempotency_key'=>'FAC044|UC004|'.hash('sha256',$scopeId.'|'.$evidence['evidence_id']),
                'movement_type'=>'REFUND','method'=>$evidence['method'],'source_channel'=>'INTRANET',
                'amount'=>$evidence['amount'],'movement_date'=>$evidence['settled_at'],
                'provider_ref'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],
                'allocations'=>$allocations,'notes'=>'FAC044 UC004 entity lines verified return',
            ],function(PDO $tx,array $command,array $created)use($events):void{
                if(($created['idempotency_reused']??true)!==false)throw SifException::conflict('UC004 receipt already registered; consult original cases');
                $journal=new Journal();
                foreach($events as $uuid=>$event){
                    $event['uuid']=$created['uuid_payment'];
                    self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,$event)['state']);
                    unset(self::$active['roots'][$uuid]['before']);
                }
            });
        }finally{self::$active=null;}
    }
}
