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
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Independent free-line return requires exact fiscal history and authorized monetary application');}
    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}
    private static function rows(PDO $db,string $sql,array $args):array{return InvoicePaymentLinkService::rows($db,$sql,$args);}
    private static function one(PDO $db,string $sql,array $args):array
    {$r=InvoicePaymentLinkService::one($db,$sql,$args);self::need(is_array($r));return $r;}
    public static function ownsCase(PDO $db,string $case):bool
    {return self::rows($db,"SELECT case_id FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name=? LIMIT 1",[$case,self::REVIEW])!==[];}

    /** An exclusive cash receipt on a one-line independent invoice. No
     * synthetic enrollment, personal certificate, credit or proportional split. */
    public static function lockedDirect(PDO $db,string $root,string $payment):array
    {
        $top=IndependentInvoiceCompensationOwner::topology($db,$root);
        self::need(SpecialistRecipientRectificationLines::isIndependentFree($top['frozen'],$top['invoice'])&&count($top['lines'])===1
            &&self::rows($db,'SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$root])===[]
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? OR UUID_FACTURA=? FOR UPDATE',[$payment,$root])===[]);
        $p=Fac044OriginalTpvReturn::lockedReceipt($db,$payment);
        $a=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        self::need($p['IDPAG']===null&&count($a)===1&&$a[0]['UUID_FACTURA']===$root&&$a[0]['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
            &&Money::cents($a[0]['IMPORT_ASSIGNAT'])===Money::cents($p['IMPORT'])&&Money::cents($p['IMPORT'])<=$top['total']);
        return $p;
    }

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
        $applications=[];$returned=[];$charges=[];$paid=array_fill_keys(array_keys($top['lines']),0);
        foreach(self::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,a.IMPORT_ASSIGNAT FROM payment_allocation a
            JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID FOR UPDATE",[$root]) as $p){
            if($p['TIPUS_MOVIMENT']==='COMPENSATION'){
                $a=IndependentInvoiceCompensationOwner::prior($db,$p['UUID_PAYMENT']);
                self::need($a['invoice']===$root&&$a['kind']==='FREE_LINE'&&isset($paid[$a['line']])
                    &&!isset($applications[$a['payment']])&&$a['cents']===Money::cents($p['IMPORT_ASSIGNAT']));
                $applications[$a['payment']]=$a;$paid[$a['line']]+=$a['cents'];
            }elseif($p['TIPUS_MOVIMENT']==='CHARGE'){
                self::need(count($top['lines'])===1&&$charges===[]);
                $charge=self::lockedDirect($db,$root,$p['UUID_PAYMENT']);
                $line=array_key_first($top['lines']);$n=Money::cents($charge['IMPORT']);
                self::need($n===Money::cents($p['IMPORT_ASSIGNAT']));$charges[$p['UUID_PAYMENT']]=$charge;$paid[$line]+=$n;
            }elseif($p['TIPUS_MOVIMENT']==='REFUND'){
                $total=0;
                foreach(IndependentInvoiceRefundLedger::forInvoice($db,$p['UUID_PAYMENT'],$root) as $r){
                    if($r['application']===null){
                        self::need(count($top['lines'])===1&&Fac044OriginalTpvReturn::independentPart($r['part']));
                        $key=$r['part']['origin_payment_uuids'][0];$line=array_key_first($top['lines']);
                    }else{
                        self::need($r['application']['kind']==='FREE_LINE'&&isset($paid[$r['application']['line']]));
                        $key=$r['application']['payment'];$line=$r['application']['line'];
                    }
                    $returned[$key]=($returned[$key]??0)+$r['cents'];
                    $paid[$line]-=$r['cents'];$total+=$r['cents'];
                }
                self::need($total===Money::cents($p['IMPORT_ASSIGNAT']));
            }else self::need(false);
        }
        self::need($charges===[]||$applications===[]);
        foreach($returned as $pay=>$cents)self::need(isset($applications[$pay])?$cents<=$applications[$pay]['cents']:
            (isset($charges[$pay])&&$cents<=Money::cents($charges[$pay]['IMPORT'])));
        $targets=[];$ordinal=0;
        foreach($top['lines'] as $line=>$l){
            $current=Money::cents($state['lines'][$ordinal]['total']);
            self::need($current>=0&&$current<=$l['cents']&&$paid[$line]>=0&&$paid[$line]<=$l['cents']);
            $targets[++$ordinal]=['line'=>$line,'current'=>$current,'excess'=>max(0,$paid[$line]-$current)];
        }
        return compact('top','state','applications','returned','targets','charges');
    }

    /** Called after the successful UC005 classification/confirmation audit in
     * the same transaction. Do not publish a second case for an open line. */
    public static function publish(PDO $db,array $invoice,array $payload,string $rectifying):void
    {
        if(!isset($payload['specialist_line_correction'])||!UsocEntityRefundOwner::selected()||!ManualLinkedRuntime::fenceEnabled())return;
        $root=$invoice['UUID_FACTURA'];
        $f=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$root);
        if(!SpecialistRecipientRectificationLines::isIndependentFree($f['payload'],$invoice))return;
        $types=self::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? AND p.TIPUS_MOVIMENT IN ('COMPENSATION','CHARGE') FOR UPDATE",[$root]);
        if($types===[])return;
        $cash=array_values(array_filter($types,static fn($r)=>$r['TIPUS_MOVIMENT']==='CHARGE'));
        // Preserve the existing compensation path. Only an exclusive native
        // cash receipt qualifies for the new independent return contract.
        if($cash!==[]&&count($cash)!==count($types))self::need(false); // Preserve mixed-credit review.
        if($cash!==[]&&(count($types)!==1||count($f['payload']['lines'])!==1))return;
        if($cash!==[]){try{self::lockedDirect($db,$root,$cash[0]['UUID_PAYMENT']);}catch(\DomainException|SifException){return;}}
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
            if($a['charges']!==[])$proof['direct_receipt']=array_key_first($a['charges']);
            $case=(new UuidGenerator())->generate();$billing=$a['top']['frozen']['billing'];
            $display=['reference'=>$rect['NUM_VISIBLE'],'student'=>$billing['name'],'dni'=>$billing['nif'],
                'course'=>$a['top']['frozen']['lines'][$ordinal-1]['concept'],'course_code'=>'UC004','origin'=>'Rectificació',
                'enrollment_ids'=>[],'uc004_entity_account'=>true,'reason'=>$a['charges']!==[]?'Retorn de factura manual independent':'Retorn de compensació de línia lliure','fiscal_status'=>'RECTIFIED',
                'invoices'=>[['number'=>$invoice['NUM_VISIBLE'],'type'=>$invoice['TIPUS_FACTURA'],'related'=>null,'cents'=>Money::cents($invoice['TOTAL'])],
                    ['number'=>$rect['NUM_VISIBLE'],'type'=>$rect['TIPUS_FACTURA'],'related'=>$invoice['NUM_VISIBLE'],'cents'=>Money::cents($rect['TOTAL'])]],'charges'=>[]];
            foreach($a['applications'] as $app)if($app['line']===$t['line']){
                $p=self::one($db,'SELECT DATA_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=?',[$app['payment']]);
                $display['charges'][]=['reference'=>$app['payment'],'owner'=>'Titular del crèdit','method'=>'COMPENSACIO','cents'=>$app['cents'],'date'=>$p['DATA_MOVIMENT']];
            }
            if($a['charges']!==[]){
                foreach($a['charges'] as $uuid=>$p)$display['charges'][]=['reference'=>$p['DS_ORDER']?:$p['REFERENCIA_BANCARIA'],
                    'owner'=>'Cobrament original identificat','method'=>$p['METODE'],'cents'=>Money::cents($p['IMPORT']),'date'=>$p['DATA_MOVIMENT']];
                $display['direct_receipt_return']=true;
                $display['original_tpv_available']=reset($a['charges'])['METODE']==='REDSYS';
            }
            $db->prepare("INSERT INTO pending_refund_case(case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents) VALUES(?,?,?,?,'REVIEW',?,0,0,0)")
                ->execute([$case,$key,hex2bin(self::hash($proof)),json_encode($display,JSON_THROW_ON_ERROR),$t['excess']]);
            $db->prepare('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)')->execute([$case,$actor]);
            self::event($db,$case,1,$actor,$actor,self::REVIEW,($a['charges']!==[]?'Retorn de factura manual pendent d’autorització':'Retorn de compensació pendent d’autorització'),$proof);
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
    private static function scope(PDO $db,string $case,string $actor,int $version,?array $account=null):array
    {
        $origin=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name=?",[$case,self::REVIEW]);
        $proof=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::need(($proof['schema']??null)===self::SCHEMA);
        $a=$account??self::account($db,$proof['root']);$t=$a['targets'][$proof['ordinal']]??null;
        $c=self::one($db,'SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',[$case,$actor]);
        $requested=(int)$c['requested_cents'];$confirmed=(int)$c['confirmed_cents'];$auth=(int)$c['authorized_cents'];
        self::need($a['top']['invoice']['UUID_FACTURA']===$proof['root']&&(int)$c['version']===$version&&hash_equals($c['input_hash'],hex2bin(self::hash($proof)))
            &&hash_equals($c['origin_key'],hash('sha256','UC004|INDEPENDENT|'.$proof['root'].'|'.$proof['line'].'|'.$proof['rectifying'],true))
            &&$proof['snapshot']===$a['top']['hash']&&isset($a['state']['history'][$proof['rectifying']])
            &&$requested===$proof['cents']&&is_array($t)&&$t['line']===$proof['line']&&$t['excess']===$requested-$confirmed
            &&(isset($proof['direct_receipt'])?array_keys($a['charges'])===[$proof['direct_receipt']]:$a['charges']===[])
            &&self::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? FOR UPDATE',[$case])===[]);
        return [$c,$proof,$a,$t];
    }

    /** Resolve all signed slices to distinct authorized cases, not a single
     * anchor case's owner. Only transfer with explicit consent may combine
     * different holders. One physical receipt, one payment, one transaction. */
    public static function handleLocked(PDO $db,array $cmd,string $actor,?array $evidence):array
    {
        $case=$cmd['case_id'];$name=$cmd['name'];
        if($cmd['action']==='multiline_entity_authorize'){
            [$c,$proof,$a,$t]=self::scope($db,$case,$actor,$cmd['version']);
            $requested=(int)$c['requested_cents'];$confirmed=(int)$c['confirmed_cents'];$auth=(int)$c['authorized_cents'];
            self::need($c['state']==='REVIEW'&&$confirmed===0&&$auth===0&&is_string($cmd['reason']??null)
                &&mb_strlen(trim($cmd['reason']))>=12&&mb_strlen($cmd['reason'])<=850);
            self::move($db,$c,$actor,$name,'uc004_independent_authorized',$cmd['reason'],['schema'=>self::SCHEMA,'cents'=>$requested],'AUTHORIZED',$requested,0);
            return ['ok'=>true,'status'=>'AUTHORIZED'];
        }
        throw SifException::conflict('Independent receipts require the unified specialist owner');
    }

    /** Resolve all signed applications before writing. A case may span many
     * independent credits, but a specific application appears only once. */
    public static function prepareBatch(PDO $db,array $evidence,string $actor):array
    {
        $parts=RefundRegistrationSourceResolver::selectKind($evidence,'FREE')['allocations'];
        $byRoot=[];$accounts=[];$items=[];$used=[];
        foreach($parts as $part)$byRoot[$part['uuid_factura']][]=$part;
        ksort($byRoot,SORT_STRING);
        foreach($byRoot as $root=>$rootParts)$accounts[$root]=self::account($db,$root);
        foreach($byRoot as $root=>$rootParts){
            $a=$accounts[$root];
            usort($rootParts,static fn($x,$y)=>[$x['uc004_entity_line'],RefundRegistrationSourceResolver::applicationIdentity($x)]
                <=>[$y['uc004_entity_line'],RefundRegistrationSourceResolver::applicationIdentity($y)]);
            foreach($rootParts as $part){
                $ordinal=$part['uc004_entity_line'];
                $rows=self::rows($db,"SELECT c.case_id,c.version FROM pending_refund_case c
                    JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
                    JOIN pending_refund_access a ON a.case_id=c.case_id
                    WHERE a.actor_id=? AND e.action_name=? AND c.state IN ('AUTHORIZED','PARTIAL')
                    AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.root'))=?
                    AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.ordinal'))=? ORDER BY c.case_id FOR UPDATE",
                    [$actor,self::REVIEW,$root,(string)$ordinal]);
                self::need(count($rows)===1);
                $id=$rows[0]['case_id'];$version=(int)$rows[0]['version'];
                [$c,$proof,$a,$t]=self::scope($db,$id,$actor,$version,$a);
                $auth=(int)$c['authorized_cents'];$confirmed=(int)$c['confirmed_cents'];
                self::need($auth===(int)$c['requested_cents']&&$auth>$confirmed&&(int)$c['reserved_cents']===$auth-$confirmed
                    &&$proof['ordinal']===$ordinal);
                $direct=isset($proof['direct_receipt']);
                self::need($direct?Fac044OriginalTpvReturn::independentPart($part)&&Fac044OriginalTpvReturn::receiptDestination($evidence['beneficiary']['type']??null)
                    &&$part['origin_payment_uuids']===[$proof['direct_receipt']]&&isset($a['charges'][$proof['direct_receipt']]):
                    $part['owner_ref']==='NIF:'.$a['top']['nif']&&!Fac044OriginalTpvReturn::independentPart($part));
                $approval=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=2 AND action_name='uc004_independent_authorized' FOR UPDATE",[$id]);
                $approved=json_decode($approval['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                self::need(($approved['schema']??null)===self::SCHEMA&&($approved['cents']??null)===$auth);
                $apps=array_filter($a['applications'],static fn($app)=>$app['line']===$proof['line']);
                $app=null;
                if(!$direct){
                    $app=IndependentInvoiceRefundLedger::select($apps,$a['returned'],$part,$evidence);
                    self::need(!isset($used[$app['payment']]));$used[$app['payment']]=true;
                    IndependentInvoiceRefundLedger::assertBacking($db,$app,$part);
                }else{
                    Fac044OriginalTpvReturn::assertEvidence($evidence);
                    $payment=$proof['direct_receipt'];
                    $charge=self::lockedDirect($db,$root,$payment);
                    self::need(!isset($used[$payment])&&$charge['DATA_MOVIMENT']<=$evidence['settled_at']
                        &&Money::cents($charge['IMPORT'])-($a['returned'][$payment]??0)>=RefundRegistrationSourceResolver::cents($part['amount']));
                    $used[$payment]=true;
                }
                $amount=RefundRegistrationSourceResolver::cents($part['amount']);
                $items[$id]??=['case'=>$c,'proof'=>$proof,'before'=>$t['excess'],'cents'=>0,'remaining'=>$auth-$confirmed,'slices'=>[]];
                $items[$id]['cents']+=$amount;$items[$id]['remaining']-=$amount;
                self::need($items[$id]['remaining']>=0&&$items[$id]['cents']<=$t['excess']);
                $items[$id]['slices'][]=['case'=>$id,'application'=>$app,'cents'=>$amount,'part'=>$part];
            }
        }
        ksort($items,SORT_STRING);return $items;
    }

    public static function completeBatch(PDO $db,array $items,array $records,string $actor,string $name,array $observations=[]):array
    {
        $after=[];$proofs=[];
        foreach($items as $id=>$item){
            $c=$item['case'];$proof=$item['proof'];$root=$proof['root'];
            $a=$after[$root]??=self::account($db,$root);
            self::need($a['targets'][$proof['ordinal']]['excess']===$item['before']-$item['cents']);
            $returns=array_values(array_filter($records,static fn($r)=>$r['case']===$id));
            self::need(count($returns)===count($item['slices'])&&array_sum(array_column($returns,'cents'))===$item['cents']);
            $state=$item['remaining']===0?'COMPLETED':'PARTIAL';
            $event=['schema'=>self::SCHEMA,'returns'=>$returns];
            self::move($db,$c,$actor,$name,self::RETURNED,'Retorn extern acreditat conjunt'.PendingRefundCases::observationSuffix($observations[$id]??''),$event,
                $state,(int)$c['authorized_cents'],(int)$c['confirmed_cents']+$item['cents']);
            $proofs[$id]=['version'=>(int)$c['version']+1,'action'=>self::RETURNED,'event'=>$event];
        }
        return $proofs;
    }

    public static function assertRoute(PDO $db,array $payload):void
    {
        if(!UsocEntityRefundOwner::selected()||strtoupper((string)($payload['movement_type']??''))!=='REFUND')return;
        foreach($payload['allocations']??[] as $part){
            $root=$part['uuid_factura']??null;if(!is_string($root)||$root==='')continue;
            if(self::rows($db,"SELECT case_id FROM pending_refund_event WHERE version=1 AND action_name=?
                AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.root'))=? LIMIT 1 FOR UPDATE",[self::REVIEW,$root])!==[])
                self::need(Fac044SpecialistReceipt::owns($db,$root,$payload));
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
                $e=json_decode($row['allocation_json'],true,32,JSON_THROW_ON_ERROR);
                $returns=$e['returns']??[$e['return']];$payment=$returns[0]['payment'];
                self::need($e['schema']===self::SCHEMA&&$returns!==[]&&!isset($seen[$payment]));
                $actual=array_values(array_filter(IndependentInvoiceRefundLedger::readAll($db,$payment),static fn($r)=>$r['case']===$case));
                self::need(self::hash($actual)===self::hash($returns));
                foreach($returns as $r){
                    self::need($r['payment']===$payment&&$r['case']===$case&&(
                        isset($proof['direct_receipt'])?($r['application']===null&&Fac044OriginalTpvReturn::independentPart($r['part'])
                            &&$r['part']['uuid_factura']===$proof['root']&&$r['part']['origin_payment_uuids']===[$proof['direct_receipt']]):
                        ($r['application']['invoice']===$proof['root']&&$r['application']['line']===$proof['line']&&$r['application']['hash']===$proof['snapshot'])));
                    $sum+=$r['cents'];
                }
                $seen[$payment]=true;
            }
            return $sum===$confirmed&&$sum>0?'ACKNOWLEDGED':'REVIEW';
        }catch(\Throwable){return 'REVIEW';}
    }
}
