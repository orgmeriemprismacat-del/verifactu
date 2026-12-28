<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount as Money;
use Prisma\Sif\Domain\PendingRefundCasePolicy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Domain\PaymentStatusCalculator;

/** FAC044 for a non-native invoice made only of independent free lines.
 * The exact signed ordinal and application own the return, not IDPAG.
 * Cash/mixed unallocated receipts require their own attribution evidence. */
final class IndependentInvoicePendingRefund
{
    private const SCHEMA='FAC044_INDEPENDENT_COMPENSATION_RETURN_V1';
    private const REVIEW='uc004_independent_review';
    private const RETURNED='uc004_independent_return';
    private static ?array $active=null;
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Independent free-line return requires exact fiscal history and authorized monetary application');}
    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}
    private static function rows(PDO $db,string $sql,array $args):array{return InvoicePaymentLinkService::rows($db,$sql,$args);}
    private static function one(PDO $db,string $sql,array $args):array
    {$r=InvoicePaymentLinkService::one($db,$sql,$args);self::need(is_array($r));return $r;}
    public static function ownsCase(PDO $db,string $case):bool
    {return self::rows($db,"SELECT case_id FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name=? LIMIT 1",[$case,self::REVIEW])!==[];}

    /** All materialized invoice receipts must be assigned, including previous
     * independent refunds. A header payment cannot be guessed onto a line. */
    private static function account(PDO $db,string $root):array
    {
        self::need($db->inTransaction()&&UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled());
        $top=IndependentInvoiceCompensationOwner::topology($db,$root);
        self::need(SpecialistRecipientRectificationLines::isIndependentFree($top['frozen'],$top['invoice'])
            &&self::rows($db,'SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$root])===[]
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA=? FOR UPDATE',[$root])===[]);
        InvoicePaymentReservationGuard::assertAvailable($db,$root);
        $state=SpecialistRectificationHistory::state($db,$top['invoice'],$top['frozen'],$top['frozen']['aeat']??[],true);
        $applications=[];$returned=[];$paid=array_fill_keys(array_keys($top['lines']),0);
        foreach(self::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,a.IMPORT_ASSIGNAT FROM payment_allocation a
            JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID FOR UPDATE",[$root]) as $p){
            if($p['TIPUS_MOVIMENT']==='COMPENSATION'){
                $a=IndependentInvoiceCompensationOwner::prior($db,$p['UUID_PAYMENT']);
                self::need($a['invoice']===$root&&$a['kind']==='FREE_LINE'&&isset($paid[$a['line']])
                    &&!isset($applications[$a['payment']])&&$a['cents']===Money::cents($p['IMPORT_ASSIGNAT']));
                $applications[$a['payment']]=$a;$paid[$a['line']]+=$a['cents'];
            }elseif($p['TIPUS_MOVIMENT']==='REFUND'){
                $r=IndependentInvoiceRefundLedger::read($db,$p['UUID_PAYMENT']);
                self::need(is_array($r)&&$r['application']['invoice']===$root&&$r['application']['kind']==='FREE_LINE'
                    &&isset($paid[$r['application']['line']])&&$r['cents']===Money::cents($p['IMPORT_ASSIGNAT']));
                $key=$r['application']['payment'];$returned[$key]=($returned[$key]??0)+$r['cents'];
                $paid[$r['application']['line']]-=$r['cents'];
            }else self::need(false);
        }
        foreach($returned as $pay=>$cents)self::need(isset($applications[$pay])&&$cents<=$applications[$pay]['cents']);
        $targets=[];$ordinal=0;
        foreach($top['lines'] as $line=>$l){
            $current=Money::cents($state['lines'][$ordinal]['total']);
            self::need($current>=0&&$current<=$l['cents']&&$paid[$line]>=0&&$paid[$line]<=$l['cents']);
            $targets[++$ordinal]=['line'=>$line,'current'=>$current,'excess'=>max(0,$paid[$line]-$current)];
        }
        return compact('top','state','applications','returned','targets');
    }

    /** Called after the successful UC005 classification/confirmation audit in
     * the same transaction. Do not publish a second case for an open line. */
    public static function publish(PDO $db,array $invoice,array $payload,string $rectifying):void
    {
        if(!isset($payload['specialist_line_correction'])||!UsocEntityRefundOwner::selected()||!ManualLinkedRuntime::fenceEnabled())return;
        $root=$invoice['UUID_FACTURA'];
        $f=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$root);
        if(!SpecialistRecipientRectificationLines::isIndependentFree($f['payload'],$invoice))return;
        if(self::rows($db,"SELECT p.UUID_PAYMENT FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='COMPENSATION' LIMIT 1 FOR UPDATE",[$root])===[])return;
        $a=self::account($db,$root);
        self::need(isset($a['state']['history'][$rectifying]));
        $actor=$payload['created_by']??null;
        $rect=self::one($db,'SELECT NUM_VISIBLE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$rectifying]);
        foreach($payload['specialist_line_correction']['scope']??[] as $scope){
            $ordinal=$scope['line_index'];$t=$a['targets'][$ordinal];
            if($t['excess']===0)continue;
            self::need(getenv('SIF_PENDING_REFUNDS_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
                &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'&&is_string($actor)&&$actor!=='');
            self::need(self::rows($db,"SELECT c.case_id FROM pending_refund_case c JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
                WHERE e.action_name=? AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.root'))=?
                AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.line'))=? AND c.state NOT IN ('COMPLETED','CANCELLED') FOR UPDATE",
                [self::REVIEW,$root,(string)$t['line']])===[]);
            $key=hash('sha256','UC004|INDEPENDENT|'.$root.'|'.$t['line'].'|'.$rectifying,true);
            $proof=['schema'=>self::SCHEMA,'root'=>$root,'line'=>$t['line'],'ordinal'=>$ordinal,
                'rectifying'=>$rectifying,'snapshot'=>$a['top']['hash'],'cents'=>$t['excess']];
            $case=(new UuidGenerator())->generate();$billing=$a['top']['frozen']['billing'];
            $display=['reference'=>$rect['NUM_VISIBLE'],'student'=>$billing['name'],'dni'=>$billing['nif'],
                'course'=>$a['top']['frozen']['lines'][$ordinal-1]['concept'],'course_code'=>'UC004','origin'=>'Rectificació',
                'enrollment_ids'=>[],'uc004_entity_account'=>true,'reason'=>'Retorn de compensació de línia lliure','fiscal_status'=>'RECTIFIED',
                'invoices'=>[['number'=>$invoice['NUM_VISIBLE'],'type'=>$invoice['TIPUS_FACTURA'],'related'=>null,'cents'=>Money::cents($invoice['TOTAL'])],
                    ['number'=>$rect['NUM_VISIBLE'],'type'=>$rect['TIPUS_FACTURA'],'related'=>$invoice['NUM_VISIBLE'],'cents'=>Money::cents($rect['TOTAL'])]],'charges'=>[]];
            foreach($a['applications'] as $app)if($app['line']===$t['line']){
                $p=self::one($db,'SELECT DATA_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=?',[$app['payment']]);
                $display['charges'][]=['reference'=>$app['payment'],'owner'=>'Titular del crèdit','method'=>'COMPENSACIO','cents'=>$app['cents'],'date'=>$p['DATA_MOVIMENT']];
            }
            $db->prepare("INSERT INTO pending_refund_case(case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents) VALUES(?,?,?,?,'REVIEW',?,0,0,0)")
                ->execute([$case,$key,hex2bin(self::hash($proof)),json_encode($display,JSON_THROW_ON_ERROR),$t['excess']]);
            $db->prepare('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)')->execute([$case,$actor]);
            self::event($db,$case,1,$actor,$actor,self::REVIEW,'Retorn de compensació pendent d’autorització',$proof);
        }
    }

    private static function event(PDO $db,string $case,int $v,string $actor,string $name,string $action,string $reason,array $proof):void
    {$q=$db->prepare('INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json) VALUES(?,?,?,?,?,?,?)');
     $q->execute([$case,$v,$actor,$name,$action,$reason,json_encode($proof,JSON_THROW_ON_ERROR)]);self::need($q->rowCount()===1);}

    private static function move(PDO $db,array $c,string $actor,string $name,string $action,string $reason,array $proof,string $state,int $auth,int $confirmed):void
    {
        $reserved=$auth-$confirmed;
        PendingRefundCasePolicy::project($state,(int)$c['requested_cents'],$auth,$confirmed,$reserved);
        $q=$db->prepare('UPDATE pending_refund_case SET version=version+1,state=?,authorized_cents=?,confirmed_cents=?,reserved_cents=? WHERE case_id=? AND version=?');
        $q->execute([$state,$auth,$confirmed,$reserved,$c['case_id'],$c['version']]);self::need($q->rowCount()===1);
        self::event($db,$c['case_id'],(int)$c['version']+1,$actor,$name,$action,$reason,$proof);
    }

    /** Called by the existing FAC044 route after ACL, evidence import and
     * receipt-claim verification. The case and invoice locks stay until COMMIT. */
    public static function handleLocked(PDO $db,array $cmd,string $actor,?array $evidence):array
    {
        $case=$cmd['case_id'];$name=$cmd['name'];
        $origin=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name=?",[$case,self::REVIEW]);
        $proof=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::need(($proof['schema']??null)===self::SCHEMA);
        $a=self::account($db,$proof['root']);$t=$a['targets'][$proof['ordinal']]??null;
        $c=self::one($db,'SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',[$case,$actor]);
        $requested=(int)$c['requested_cents'];$confirmed=(int)$c['confirmed_cents'];$auth=(int)$c['authorized_cents'];
        self::need((int)$c['version']===$cmd['version']&&hash_equals($c['input_hash'],hex2bin(self::hash($proof)))
            &&hash_equals($c['origin_key'],hash('sha256','UC004|INDEPENDENT|'.$proof['root'].'|'.$proof['line'].'|'.$proof['rectifying'],true))
            &&$proof['snapshot']===$a['top']['hash']&&isset($a['state']['history'][$proof['rectifying']])
            &&$requested===$proof['cents']&&is_array($t)&&$t['line']===$proof['line']&&$t['excess']===$requested-$confirmed
            &&self::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? FOR UPDATE',[$case])===[]);
        if($cmd['action']==='multiline_entity_authorize'){
            self::need($c['state']==='REVIEW'&&$confirmed===0&&$auth===0&&is_string($cmd['reason']??null)
                &&mb_strlen(trim($cmd['reason']))>=12&&mb_strlen($cmd['reason'])<=850);
            self::move($db,$c,$actor,$name,'uc004_independent_authorized',$cmd['reason'],['schema'=>self::SCHEMA,'cents'=>$requested],'AUTHORIZED',$requested,0);
            return ['ok'=>true,'status'=>'AUTHORIZED'];
        }
        self::need(is_array($evidence)&&in_array($c['state'],['AUTHORIZED','PARTIAL'],true)&&$auth===$requested
            &&(int)$c['reserved_cents']===$auth-$confirmed);
        $plan=(new RefundRegistrationSourceResolver())->receiptPlan($evidence);
        RefundRegistrationTransitionalScope::assertPlan($evidence,$plan);
        self::need(count($plan['parts'])===1);
        $part=$plan['parts'][0];
        self::need(($part['uc004_entity_line']??null)===$proof['ordinal']&&($part['source_enrollment_id']??null)===null
            &&$part['uuid_factura']===$proof['root']&&$part['owner_ref']==='NIF:'.$a['top']['nif']);
        $apps=array_filter($a['applications'],static fn($app)=>$app['line']===$proof['line']);
        $app=IndependentInvoiceRefundLedger::select($apps,$a['returned'],$part,$evidence);
        IndependentInvoiceRefundLedger::assertBacking($db,$app,$part);
        $amount=RefundRegistrationSourceResolver::cents($plan['amount']);$remaining=$auth-$confirmed-$amount;
        self::need($remaining>=0&&$amount<=$t['excess']);
        $hash=self::hash([$case,$cmd['version'],$actor,$evidence['evidence_id'],$evidence['source_evidence_sha256'],$app,$amount,$remaining]);
        if($cmd['action']==='multiline_entity_preview_receipt')return ['ok'=>true,'status'=>'PREVIEW','preview_hash'=>$hash,
            'cents'=>$amount,'remaining'=>$remaining,'beneficiary'=>$evidence['beneficiary']['name'],'reference'=>$evidence['reference'],'date'=>$evidence['settled_at']];
        self::need(is_string($cmd['preview_hash']??null)&&hash_equals($hash,$cmd['preview_hash'])&&self::$active===null);
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        self::$active=[$db,$proof['root']];
        try{
            $result=$writer->registerPaymentInTransaction($db,[
                'idempotency_key'=>'FAC044|FREE|'.hash('sha256',$case.'|'.$evidence['evidence_id']),
                'movement_type'=>'REFUND','method'=>'TRANSFERENCIA','source_channel'=>'INTRANET','amount'=>$evidence['amount'],
                'movement_date'=>$evidence['settled_at'],'provider_ref'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],
                'allocations'=>$plan['allocations'],'notes'=>'FAC044 independent free-line verified external refund']);
        }finally{self::$active=null;}
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $pay=$result['uuid_payment'];$record=IndependentInvoiceRefundLedger::append($db,$pay,$app,$amount,$evidence,$case);
        $after=self::account($db,$proof['root']);self::need($after['targets'][$proof['ordinal']]['excess']===$t['excess']-$amount);
        $state=$remaining===0?'COMPLETED':'PARTIAL';
        self::move($db,$c,$actor,$name,self::RETURNED,'Retorn bancari acreditat',['schema'=>self::SCHEMA,'return'=>$record],$state,$auth,$confirmed+$amount);
        return ['ok'=>true,'status'=>$state];
    }

    public static function assertRoute(PDO $db,array $payload):void
    {
        if(!UsocEntityRefundOwner::selected()||strtoupper((string)($payload['movement_type']??''))!=='REFUND')return;
        foreach($payload['allocations']??[] as $part){
            $root=$part['uuid_factura']??null;if(!is_string($root)||$root==='')continue;
            if(self::rows($db,"SELECT case_id FROM pending_refund_event WHERE version=1 AND action_name=?
                AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.root'))=? LIMIT 1 FOR UPDATE",[self::REVIEW,$root])!==[])
                self::need(self::$active===[$db,$root]&&count($payload['allocations'])===1&&!array_key_exists('source_enrollment_id',$payload));
        }
    }

    public static function projectionStatus(PDO $db,string $case,int $version,int $confirmed):string
    {
        try{
            $origin=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name=?",[$case,self::REVIEW]);
            $proof=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            self::need(($proof['schema']??null)===self::SCHEMA);
            $sum=0;$seen=[];
            foreach(self::rows($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND action_name=? AND version<=? ORDER BY version",[$case,self::RETURNED,$version]) as $row){
                $e=json_decode($row['allocation_json'],true,32,JSON_THROW_ON_ERROR);$r=$e['return'];
                self::need($e['schema']===self::SCHEMA&&$r['case']===$case&&$r['application']['invoice']===$proof['root']&&$r['application']['line']===$proof['line']
                    &&$r['application']['hash']===$proof['snapshot']&&!isset($seen[$r['payment']])
                    &&self::hash(IndependentInvoiceRefundLedger::read($db,$r['payment'])??[])===self::hash($r));
                $seen[$r['payment']]=true;$sum+=$r['cents'];
            }
            return $sum===$confirmed&&$sum>0?'ACKNOWLEDGED':'REVIEW';
        }catch(\Throwable){return 'REVIEW';}
    }
}
