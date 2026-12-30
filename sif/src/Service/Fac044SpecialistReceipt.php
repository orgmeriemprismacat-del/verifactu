<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as NativeJournal;

/** One signed physical receipt, one payment, separate fiscal and monetary
 * owners. The member portion always uses the existing UC028/FAC044 reserve
 * and WEB-ACK workflow; no synthetic enrollment is made for USOC/free lines. */
final class Fac044SpecialistReceipt
{
    private static ?array $active=null;

    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('FAC044 mixed receipt requires all authorized fiscal and monetary owners');}

    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}

    public static function owns(PDO $db,string $root,array $payload):bool
    {
        return self::$active!==null&&self::$active['db']===$db&&isset(self::$active['roots'][$root])
            &&($payload['movement_type']??null)==='REFUND'&&($payload['allocations']??null)===self::$active['allocations']
            &&($payload['idempotency_key']??null)===self::$active['key']&&!array_key_exists('source_enrollment_id',$payload);
    }

    /** Lock all enrollment flows before any specialist fiscal/case lock. */
    public static function lockFlows(PDO $db,array $evidence):void
    {
        $ids=[];
        foreach($evidence['allocations'] as $p){
            if(RefundRegistrationSourceResolver::kind($p)==='USOC')$ids[$p['source_enrollment_id']]=true;
            $native=NativeJournal::discover($db,$p['uuid_factura']);
            if($native!==null)foreach(Uc004MultilinePaymentOwner::memberIds($native) as $id)$ids[$id]=true;
        }
        ksort($ids,SORT_NUMERIC);
        foreach(array_keys($ids) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
    }

    public static function prepare(PDO $db,array $config,array $identity,array $evidence):array
    {
        if(RefundRegistrationSourceResolver::specialist($evidence)['allocations']===[])return [];
        self::need($db->inTransaction()&&Uc004MultilinePendingRefund::available($config)
            &&getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')==='1'
            &&($config['refund_registration']['enabled']??false)===true
            &&($config['refund_registration']['transitional_only']??false)===true
            &&array_intersect(array_map('strtoupper',$identity['roles']??[]),array_map('strtoupper',$config['refund_registration']['write_roles']??[]))!==[]);
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        RefundRegistrationTransitionalScope::assertPlan($evidence,(new RefundRegistrationSourceResolver())->receiptPlan($evidence));
        IndependentInvoiceRefundLedger::assertTpvOrigin($db,$evidence);
        $free=IndependentInvoicePendingRefund::prepareBatch($db,$evidence,$identity['actor_id']);
        $usoc=(new UsocEntityPendingRefund($db,$config))->prepareBatch($identity,$evidence);
        self::need(array_intersect_key($free,$usoc)===[]);
        $scope=['free'=>$free,'usoc'=>$usoc];
        self::slices($scope,$evidence);return $scope;
    }

    /** Signed parts and locked scope have exact one-to-one coverage.
     * Distinct allocations may refer to a single case but never a single
     * application twice, nor one case to multiple targets. */
    public static function slices(array $scope,array $evidence):array
    {
        $items=($scope['free']??[])+($scope['usoc']??[]);ksort($items,SORT_STRING);
        $slices=[];$expected=[];$actual=[];$used=[];
        foreach(RefundRegistrationSourceResolver::specialist($evidence)['allocations'] as $p)$expected[]=self::hash($p);
        foreach($items as $case=>$item){
            self::need(($item['case']['case_id']??null)===$case&&is_int($item['cents'])&&$item['cents']>0
                &&$item['remaining']>=0&&$item['cents']+$item['remaining']===(int)$item['case']['reserved_cents']);
            $sum=0;
            foreach($item['slices'] as $s){
                self::need($s['case']===$case&&$s['cents']===RefundRegistrationSourceResolver::cents($s['part']['amount'])
                    &&$s['cents']>0&&($s['part']['uuid_factura']??null)===($item['proof']['root']??$item['root']??null));
                if($s['application']!==null){
                    $key=$s['application']['payment'];self::need(!isset($used[$key]));$used[$key]=true;
                }
                $sum+=$s['cents'];$slices[]=$s;$actual[]=self::hash($s['part']);
            }
            self::need($sum===$item['cents']);
        }
        sort($expected,SORT_STRING);sort($actual,SORT_STRING);self::need($expected===$actual);
        return $slices;
    }

    public static function amounts(array $scope,array $evidence):array
    {
        $sums=[];
        foreach(self::slices($scope,$evidence) as $s){
            $root=$s['part']['uuid_factura'];$sums[$root]=($sums[$root]??0)+$s['cents'];
        }
        ksort($sums,SORT_STRING);return $sums;
    }

    /** Capability restricted to this validated receipt and writer call. */
    public static function write(PDO $db,array $scope,array $evidence,array $payload,callable $writer):array
    {
        if($scope===[])return $writer();
        self::need($db->inTransaction()&&self::$active===null&&ManualLinkedRuntime::fenceEnabled()
            &&$payload['allocations']===(new RefundRegistrationSourceResolver())->receiptPlan($evidence)['allocations']
            &&$payload['amount']===$evidence['amount']&&$payload['method']===$evidence['method']);
        $roots=self::amounts($scope,$evidence);
        self::$active=['db'=>$db,'roots'=>$roots,'allocations'=>$payload['allocations'],'key'=>$payload['idempotency_key']];
        try{return $writer();}finally{self::$active=null;}
    }

    /** After the single payment and any native/member journals, settle each
     * authorized specialist case once, with every application in its event. */
    public static function complete(PDO $db,array $config,array $scope,array $evidence,string $actor,string $name,string $payment,array $observations=[]):array
    {
        if($scope===[])return [];
        $records=IndependentInvoiceRefundLedger::appendMixed($db,$payment,self::slices($scope,$evidence),$evidence);
        $proof=IndependentInvoicePendingRefund::completeBatch($db,$scope['free'],$records,$actor,$name,$observations)
            +(new UsocEntityPendingRefund($db,$config))->completeBatch($scope['usoc'],$records,$actor,$name,$observations);
        ksort($proof,SORT_STRING);self::verify($db,$evidence,$payment,$proof);return $proof;
    }

    /** Replay checks the immutable journal AND each actual case event, with
     * exact per-case grouping. Never look only at a header payment total. */
    public static function verify(PDO $db,array $evidence,string $payment,array $proof):void
    {
        $parts=RefundRegistrationSourceResolver::specialist($evidence)['allocations'];
        if($parts===[]){self::need($proof===[]);return;}
        $records=IndependentInvoiceRefundLedger::readAll($db,$payment);
        $expected=array_map([self::class,'hash'],$parts);$actual=[];$byCase=[];
        foreach($records as $r){
            self::need($r['evidence_id']===$evidence['evidence_id']&&$r['digest']===$evidence['source_evidence_sha256']
                &&$r['payment']===$payment);
            $actual[]=self::hash($r['part']);$byCase[$r['case']][]=$r;
        }
        sort($expected,SORT_STRING);sort($actual,SORT_STRING);self::need($expected===$actual);
        ksort($byCase,SORT_STRING);ksort($proof,SORT_STRING);self::need(array_keys($byCase)===array_keys($proof));
        foreach($byCase as $id=>$returns){
            $item=$proof[$id];$kind=RefundRegistrationSourceResolver::kind($returns[0]['part']);
            $action=$kind==='FREE'?'uc004_independent_return':'usoc_entity_return';
            self::need($item['action']===$action&&is_int($item['version'])&&$item['version']>1);
            $event=InvoicePaymentLinkService::one($db,'SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=? AND action_name=? FOR UPDATE',
                [$id,$item['version'],$action]);
            self::need(is_array($event));
            $review=$kind==='FREE'?'uc004_independent_review':'usoc_entity_review';
            $origin=InvoicePaymentLinkService::one($db,'SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name=? FOR UPDATE',[$id,$review]);
            self::need(is_array($origin));
            $target=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            foreach($returns as $r){
                if($kind==='FREE'){
                    self::need(($target['schema']??null)==='FAC044_INDEPENDENT_COMPENSATION_RETURN_V1'
                        &&$target['root']===$r['part']['uuid_factura']&&$target['ordinal']===$r['part']['uc004_entity_line']
                        &&(isset($target['direct_receipt'])?($r['application']===null&&Fac044OriginalTpvReturn::independentPart($r['part'])
                            &&$r['part']['origin_payment_uuids']===[$target['direct_receipt']]):
                            ($target['line']===$r['application']['line']&&$target['snapshot']===$r['application']['hash'])));
                }else{
                    self::need(($target['schema']??null)==='FAC044_USOC_ENTITY_V1'
                        &&$target['invoice_uuid']===$r['part']['uuid_factura']&&$target['enrollment_id']===$r['part']['source_enrollment_id']);
                }
            }
            $data=json_decode($event['allocation_json'],true,64,JSON_THROW_ON_ERROR);
            self::need(self::hash($data)===self::hash($item['event'])&&self::hash($returns)===self::hash($data['returns']));
        }
    }

    /** Only canonical, immutable validation inputs are hashed. PDO case
     * rows contain binary origin/input hashes and are not JSON documents. */
    public static function snapshot(array $scope):array
    {
        $out=[];
        foreach(($scope['free']??[])+($scope['usoc']??[]) as $id=>$item){
            $c=$item['case'];$ctx=$item['context']??[];
            $out[$id]=['case'=>$id,'version'=>(int)$c['version'],'state'=>$c['state'],
                'origin'=>bin2hex($c['origin_key']),'input'=>bin2hex($c['input_hash']),
                'requested'=>(int)$c['requested_cents'],'authorized'=>(int)$c['authorized_cents'],
                'confirmed'=>(int)$c['confirmed_cents'],'reserved'=>(int)$c['reserved_cents'],
                'proof'=>$item['proof']??$ctx['proof'],'fiscal'=>$ctx['fiscal']??null,'decision'=>$ctx['decision']??null,
                'before'=>$item['before']??[$ctx['account']['paid_cents'],$ctx['account']['available_cents'],$ctx['account']['compensated_cents']],
                'slices'=>$item['slices'],'cents'=>$item['cents'],'remaining'=>$item['remaining']];
        }
        ksort($out,SORT_STRING);return $out;
    }

    public static function summary(array $scope,array $native):array
    {
        $summary=[];
        foreach(($scope['free']??[])+($scope['usoc']??[])+($native['cases']??[]) as $id=>$item){
            $display=json_decode($item['case']['display_json'],true,16,JSON_THROW_ON_ERROR);
            $summary[$id]=['case_id'=>$id,'version'=>(int)$item['case']['version'],'root'=>$item['proof']['root']??$item['root'],
                'target'=>$item['target']??(isset($item['proof'])?'E:'.$item['proof']['ordinal']:'USOC'),
                'reference'=>$display['reference'],'cents'=>$item['cents'],'remaining'=>$item['remaining']];
        }
        ksort($summary,SORT_STRING);return array_values($summary);
    }

    /** No member parts: use the same receipt from either specialist anchor.
     * Receipts containing a member part must start in its FAC044 lot case,
     * because only that path can capture the fenced WEB baseline and ACK. */
    public static function handleLocked(PDO $db,array $config,array $identity,array $cmd,array $evidence):array
    {
        self::need(RefundRegistrationSourceResolver::memberCents($evidence)===0);
        self::lockFlows($db,$evidence);
        $scope=self::prepare($db,$config,$identity,$evidence);
        self::need($scope!==[]);
        $native=Uc004MultilinePendingRefund::mixedScope($db,$config,$evidence,$identity['actor_id']);
        $summary=self::summary($scope,$native);$anchor=null;
        foreach($summary as $row)if($row['case_id']===$cmd['case_id'])$anchor=$row;
        $amount=RefundRegistrationSourceResolver::cents($evidence['amount']);
        self::need($anchor!==null&&$anchor['version']===$cmd['version']&&array_sum(array_column($summary,'cents'))===$amount);
        $observation=PendingRefundCases::returnObservation($cmd['observation']??null);
        $hash=self::hash([$identity['actor_id'],$cmd['case_id'],$evidence['evidence_id'],$evidence['source_evidence_sha256'],self::snapshot($scope),$native,$summary,...($observation===''?[]:[$observation])]);
        if(in_array($cmd['action'],['entity_preview_receipt','multiline_entity_preview_receipt'],true))
            return ['ok'=>true,'status'=>'PREVIEW','preview_hash'=>$hash,'cents'=>$amount,'remaining'=>array_sum(array_column($summary,'remaining')),
                'cases'=>$summary,'beneficiary'=>$evidence['beneficiary']['name'],'reference'=>$evidence['reference'],'date'=>$evidence['settled_at']];
        self::need(in_array($cmd['action'],['entity_confirm_receipt','multiline_entity_confirm_receipt'],true)
            &&is_string($cmd['preview_hash']??null)&&hash_equals($hash,$cmd['preview_hash']));
        $payload=['idempotency_key'=>'FAC044|MIXED|'.hash('sha256',$evidence['evidence_id']),
            'movement_type'=>'REFUND','method'=>$evidence['method'],'source_channel'=>'INTRANET','amount'=>$evidence['amount'],
            'movement_date'=>$evidence['settled_at'],'provider_ref'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],
            'bank'=>$evidence['bank'],'allocations'=>(new RefundRegistrationSourceResolver())->receiptPlan($evidence)['allocations'],
            'notes'=>'FAC044 specialist verified external refund'];
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        $result=self::write($db,$scope,$evidence,$payload,fn()=>Uc004MultilinePaymentOwner::registerMemberRefund($db,$writer,$payload,[],
            static function(PDO $tx,array $actual,array $created):void{self::need(($created['idempotency_reused']??true)===false);},
            $native['parts']??[],self::amounts($scope,$evidence)));
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $observations=[$cmd['case_id']=>$observation];
        self::complete($db,$config,$scope,$evidence,$identity['actor_id'],$cmd['name'],$result['uuid_payment'],$observations);
        $np=Uc004MultilinePendingRefund::completeMixed($db,$native,$evidence,$identity['actor_id'],$result['uuid_payment'],$observations);
        Uc004MultilinePendingRefund::verifyMixed($db,$evidence,$result['uuid_payment'],$np);
        return ['ok'=>true,'status'=>$anchor['remaining']===0?'COMPLETED':'PARTIAL','cases'=>$summary];
    }
}
