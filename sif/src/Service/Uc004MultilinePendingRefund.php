<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PendingRefundCasePolicy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Independent FAC044 case; no synthetic enrollment, lot or WEB debit. */
final class Uc004MultilinePendingRefund
{
    private const SCHEMA='FAC044_UC004_ENTITY_LINE_V1';
    public static function handles(mixed $action):bool{return in_array($action,['multiline_entity_authorize','multiline_entity_preview_receipt','multiline_entity_confirm_receipt'],true);}
    public static function available(array $config):bool
    {
        return getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()
            &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            &&($config['env']??null)==='development'&&($config['aeat']['send_enabled']??null)===false
            &&($config['documents']['fiscal_qr_enabled']??null)===false;
    }

    private static function need(bool $ok):void
    {
        if(!$ok)throw SifException::conflict('UC004 entity line refund requires verified independent account');
    }
    private static function one(PDO $db,string $sql,array $args):array
    {
        $row=InvoicePaymentLinkService::one($db,$sql,$args);self::need(is_array($row));return $row;
    }

    /** Native confirmed correction publishes a review case in the same commit.
     * Prior unresolved returns must be settled before opening another case for
     * that same target; do not make a second reservation of its excess. */
    public static function publish(PDO $db,string $root,string $rectifying,string $actor):void
    {
        $account=(new Journal())->account($db,$root);
        $latest=null;foreach($account['events'] as $event)if($event['kind']==='CORRECTION')$latest=$event['uuid'];
        if($latest!==$rectifying)return;
        $last=$account['state']['last_correction'];
        $header=self::one($db,'SELECT NUM_VISIBLE,TIPUS_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$root]);
        $rect=self::one($db,'SELECT NUM_VISIBLE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$rectifying]);
        foreach($account['targets'] as $target=>$t){
            if($t['kind']!=='ENTITY'||($account['state']['excess'][$target]??0)<=0||$last['before'][$target]===$last['after'][$target])continue;
            $previousExcess=max(0,$account['state']['paid'][$target]-$last['before'][$target]['total']);
            if($previousExcess>0&&$previousExcess<$account['state']['excess'][$target])throw SifException::conflict('Resolve prior free-line return before another reduction');
            $key=hash('sha256','UC004|ENTITY|'.$root.'|'.$target.'|'.$rectifying,true);
            $existing=InvoicePaymentLinkService::one($db,'SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key]);
            if($existing!==null)continue; // exact native replay
            self::need(getenv('SIF_PENDING_REFUNDS_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
                &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'&&$actor!=='');
            $open=InvoicePaymentLinkService::rows($db,"SELECT c.case_id FROM pending_refund_case c JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
                WHERE e.action_name='uc004_entity_review' AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.root'))=?
                AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.target'))=? AND c.state NOT IN ('COMPLETED','CANCELLED') FOR UPDATE",[$root,$target]);
            self::need($open===[]);
            $amount=$account['state']['excess'][$target];$line=$account['lines'][$t['line_order']-1];$billing=$account['billing'];
            $proof=['schema'=>self::SCHEMA,'root'=>$root,'target'=>$target,'rectifying'=>$rectifying,'snapshot'=>$account['hash'],'cents'=>$amount];
            $case=(new UuidGenerator())->generate();
            $display=['reference'=>$rect['NUM_VISIBLE'],'student'=>$billing['name'],'dni'=>$billing['nif'],
                'course'=>$line['concept'],'course_code'=>'UC004','origin'=>'Rectificació','enrollment_ids'=>[],
                'uc004_entity_account'=>true,'reason'=>'Retorn de línia lliure · factura abans de pagar','fiscal_status'=>'RECTIFIED',
                'invoices'=>[['number'=>$header['NUM_VISIBLE'],'type'=>$header['TIPUS_FACTURA'],'related'=>null,'cents'=>array_sum(array_column($account['targets'],'total'))],
                    ['number'=>$rect['NUM_VISIBLE'],'type'=>$rect['TIPUS_FACTURA'],'related'=>$header['NUM_VISIBLE'],'cents'=>$last['total']]],
                'charges'=>[]];
            foreach($account['state']['roots'] as $uuid=>$parts){
                if(!isset($parts[$target]))continue;
                $p=self::one($db,"SELECT METODE,DS_ORDER,DATA_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE",[$uuid]);
                $display['charges'][]=['reference'=>$p['DS_ORDER']?:$uuid,'owner'=>'Entitat','method'=>$p['METODE'],'cents'=>$parts[$target]['charged'],'date'=>$p['DATA_MOVIMENT']];
            }
            $db->prepare("INSERT INTO pending_refund_case(case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents) VALUES(?,?,?,?,'REVIEW',?,0,0,0)")
                ->execute([$case,$key,hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true),json_encode($display,JSON_THROW_ON_ERROR),$amount]);
            $db->prepare('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,0,0)')->execute([$case,$actor]);
            self::event($db,$case,1,$actor,$actor,'uc004_entity_review','Retorn de línia lliure pendent d’autorització',$proof);
        }
    }

    private static function event(PDO $db,string $case,int $version,string $actor,string $name,string $action,string $reason,array $proof):void
    {
        $q=$db->prepare('INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$case,$version,$actor,$name,$action,$reason,json_encode($proof,JSON_THROW_ON_ERROR)]);self::need($q->rowCount()===1);
    }

    private static function scope(PDO $db,string $case,string $actor,int $version):array
    {
        $origin=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='uc004_entity_review'",[$case]);
        $proof=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::need(($proof['schema']??null)===self::SCHEMA);
        // Preserve the original V1 hash contract even when MySQL JSON
        // changes object key ordering during storage.
        self::need(count($proof)===6&&count(array_intersect(['schema','root','target','rectifying','snapshot','cents'],array_keys($proof)))===6);
        $proof=['schema'=>$proof['schema'],'root'=>$proof['root'],'target'=>$proof['target'],
            'rectifying'=>$proof['rectifying'],'snapshot'=>$proof['snapshot'],'cents'=>$proof['cents']];
        $discovered=Journal::discover($db,$proof['root']);self::need(is_array($discovered));
        foreach(Uc004MultilinePaymentOwner::memberIds($discovered) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        $account=(new Journal())->account($db,$proof['root']);
        $c=self::one($db,'SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON c.case_id=a.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',[$case,$actor]);
        self::need((int)$c['version']===$version&&hash_equals($c['input_hash'],hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true))
            &&hash_equals($account['hash'],$proof['snapshot'])&&($account['targets'][$proof['target']]['kind']??null)==='ENTITY'
            &&(int)$c['requested_cents']===$proof['cents']&&($account['state']['excess'][$proof['target']]??-1)===$proof['cents']-(int)$c['confirmed_cents']);
        $correction=false;foreach($account['events'] as $e)if($e['kind']==='CORRECTION'&&$e['uuid']===$proof['rectifying'])$correction=true;
        self::need($correction);
        self::need(InvoicePaymentLinkService::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? FOR UPDATE',[$case])===[]);
        return [$c,$proof,$account];
    }

    /** Resolve every receipt slice to an existing authorized case of the
     * same debtor. Lock all members before reading any fiscal account. */
    private static function batch(PDO $db,array $evidence,?string $anchor,string $actor,?int $version):array
    {
        $parts=[];$members=[];$accounts=[];$cases=[];$ownerRefs=[];$anchorFound=$anchor===null;
        if(isset($evidence['redsys_origin']))IndependentInvoiceRefundLedger::assertTpvOrigin($db,$evidence);
        self::need(in_array($evidence['beneficiary']['type']??null,['PERSON','ENTITY'],true)&&in_array($evidence['method'],['TRANSFERENCIA','REDSYS'],true));
        foreach($evidence['allocations'] as $part){
            $root=$part['uuid_factura'];$target='E:'.($part['uc004_entity_line']??'');
            self::need($part['source_enrollment_id']===null&&$part['owner_type']==='ENTITY'
                &&($part['ownership_basis']==='DIRECT'||$evidence['method']==='TRANSFERENCIA')
                &&$part['uuid_credit']===null&&!isset($part['credit_ownership_bindings'])&&count($part['origin_payment_uuids'])===1);
            IndependentInvoiceRefundLedger::assertOwnerRight($part,$evidence['beneficiary']);
            if(isset($ownerRefs[$root]))self::need($ownerRefs[$root]===$part['owner_ref']);
            $ownerRefs[$root]=$part['owner_ref'];
            $parts[$root][]=['target'=>$target,'charge_uuid'=>$part['origin_payment_uuids'][0],
                'amount'=>Uc004MultilineEconomicPlan::cents($part['amount'])];
        }
        ksort($parts,SORT_STRING);
        foreach($parts as $root=>$slices){
            $topology=Journal::discover($db,$root);self::need(is_array($topology));
            foreach(Uc004MultilinePaymentOwner::memberIds($topology) as $id){
                self::need(!isset($members[$id])||$members[$id]===$root);$members[$id]=$root;
            }
        }
        ksort($members,SORT_NUMERIC);
        foreach(array_keys($members) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        foreach($parts as $root=>$slices){
            $byTarget=[];
            foreach($slices as $slice)$byTarget[$slice['target']][]=$slice;
            ksort($byTarget,SORT_STRING);
            foreach($byTarget as $target=>$targetSlices){
                $rows=InvoicePaymentLinkService::rows($db,"SELECT c.case_id,c.version FROM pending_refund_case c
                    JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
                    JOIN pending_refund_access a ON a.case_id=c.case_id
                    WHERE a.actor_id=? AND e.action_name='uc004_entity_review' AND c.state IN ('AUTHORIZED','PARTIAL')
                    AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.root'))=?
                    AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.target'))=? ORDER BY c.case_id FOR UPDATE",[$actor,$root,$target]);
                self::need(count($rows)===1);
                $id=$rows[0]['case_id'];$v=(int)$rows[0]['version'];
                if($id===$anchor){self::need($v===$version);$anchorFound=true;}
                [$c,$proof,$account]=self::scope($db,$id,$actor,$v);
                self::need($proof['root']===$root&&$proof['target']===$target
                    &&'NIF:'.strtoupper(trim($account['billing']['nif']))===$ownerRefs[$root]);
                $authorized=(int)$c['authorized_cents'];$confirmed=(int)$c['confirmed_cents'];
                $due=$authorized-$confirmed;
                self::need($due>0&&(int)$c['reserved_cents']===$due);
                $approval=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=2 AND action_name='uc004_entity_authorized' FOR UPDATE",[$id]);
                $authorization=json_decode($approval['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                self::need(($authorization['schema']??null)===self::SCHEMA&&($authorization['cents']??null)===$authorized);
                $amount=array_sum(array_column($targetSlices,'amount'));
                self::need($authorized===(int)$c['requested_cents']&&$amount>0&&$amount<=$due);
                $accounts[$root]=$account;
                $c['input_hash']=bin2hex($c['input_hash']);$c['origin_key']=bin2hex($c['origin_key']);
                $cases[$id]=['case'=>$c,'root'=>$root,'target'=>$target,'parts'=>$targetSlices,'cents'=>$amount,'remaining'=>$due-$amount];
            }
            $parts[$root]=Uc004MultilineEconomicPlan::refundBatch($accounts[$root],$slices);
        }
        self::need($anchorFound&&array_sum(array_column($cases,'cents'))===Uc004MultilineEconomicPlan::cents($evidence['amount']));
        ksort($cases,SORT_STRING);
        return [$accounts,$parts,$cases];
    }

    /** Resolve the entity share of the very same signed receipt, not a
     * second import or another external payment. The member owner already
     * holds its own reservation. Preview hashes include these case versions. */
    public static function lockMixedFlow(PDO $db,array $evidence,string $decision,string $actor):void
    {
        self::need(preg_match('/^FAC044:([0-9a-f-]{36})$/D',$decision,$m)===1);
        $ids=[];
        foreach(InvoicePaymentLinkService::rows($db,'SELECT DISTINCT l.enrollment_id FROM pending_refund_lot l
            JOIN pending_refund_access a ON a.case_id=l.case_id WHERE l.case_id=? AND a.actor_id=? AND a.can_manage=1',[$m[1],$actor]) as $r)
            $ids[(int)$r['enrollment_id']]=true;
        self::need($ids!==[]);
        foreach($evidence['allocations'] as $p){
            if(RefundRegistrationSourceResolver::kind($p)==='USOC')$ids[$p['source_enrollment_id']]=true;
            $topology=Journal::discover($db,$p['uuid_factura']);
            if($topology!==null)foreach(Uc004MultilinePaymentOwner::memberIds($topology) as $id)$ids[$id]=true;
        }
        ksort($ids,SORT_NUMERIC);
        foreach(array_keys($ids) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
    }

    public static function mixedScope(PDO $db,array $config,array $evidence,string $actor):array
    {
        $entity=RefundRegistrationSourceResolver::selectKind($evidence,'NATIVE');
        if($entity['allocations']===[])return [];
        self::need(self::available($config)&&getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')==='1'
            &&$actor!=='');
        [, $parts,$cases]=self::batch($db,$entity,null,$actor,null);
        $result=[];
        foreach($cases as $id=>$item)$result[$id]=['case'=>$item['case'],'root'=>$item['root'],'target'=>$item['target'],
            'parts'=>$item['parts'],'cents'=>$item['cents'],'remaining'=>$item['remaining']];
        return ['parts'=>$parts,'cases'=>$result];
    }

    /** Called after both fiscal target journals have been persisted in the same
     * still-open SIF transaction. There is only one real REFUND UUID. */
    public static function completeMixed(PDO $db,array $scope,array $evidence,string $actor,string $payment):array
    {
        $proof=[];
        foreach($scope['cases']??[] as $id=>$item){
            $c=$item['case'];$remain=$item['remaining'];
            self::need((int)$c['reserved_cents']===(int)$c['authorized_cents']-(int)$c['confirmed_cents']
                &&$remain===(int)$c['reserved_cents']-$item['cents']&&$remain>=0);
            $refunds=array_values(array_filter($scope['parts'][$item['root']],static fn($r)=>$r['target']===$item['target']));
            $event=['schema'=>self::SCHEMA,'uuid_payment'=>$payment,'target'=>$item['target'],'refunds'=>$refunds,
                'cents'=>$item['cents'],'evidence_id'=>$evidence['evidence_id'],'digest'=>$evidence['source_evidence_sha256']];
            self::transition($db,$c,$actor,$actor,'uc004_entity_return','Retorn extern acreditat conjunt',
                $event,$remain===0?'COMPLETED':'PARTIAL',(int)$c['authorized_cents'],(int)$c['confirmed_cents']+$item['cents'],$remain);
            $proof[$id]=['root'=>$item['root'],'version'=>(int)$c['version']+1,'event'=>$event];
        }
        return $proof;
    }

    public static function verifyMixed(PDO $db,array $evidence,string $payment,array $proof):void
    {
        $entity=RefundRegistrationSourceResolver::selectKind($evidence,'NATIVE');
        if($entity['allocations']===[]){self::need($proof===[]);return;}
        self::need($proof!==[]);
        $actual=[];$expected=[];$roots=[];$ownerRefs=[];
        foreach($entity['allocations'] as $part){
            IndependentInvoiceRefundLedger::assertOwnerRight($part,$evidence['beneficiary']);
            if(isset($ownerRefs[$part['uuid_factura']]))self::need($ownerRefs[$part['uuid_factura']]===$part['owner_ref']);
            $ownerRefs[$part['uuid_factura']]=$part['owner_ref'];
            $key=$part['uuid_factura'].'|E:'.$part['uc004_entity_line'].'|'.$part['origin_payment_uuids'][0];
            self::need(!isset($expected[$key]));
            $expected[$key]=RefundRegistrationSourceResolver::cents($part['amount']);
        }
        foreach($proof as $case=>$item){
            $r=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=? AND action_name='uc004_entity_return' FOR UPDATE",[$case,$item['version']]);
            $event=json_decode($r['allocation_json'],true,32,JSON_THROW_ON_ERROR);
            $hash=new RefundRegistrationJournal();
            self::need(hash_equals($hash->hash($event),$hash->hash($item['event']))&&($event['schema']??null)===self::SCHEMA
                &&$event['uuid_payment']===$payment&&$event['evidence_id']===$evidence['evidence_id']&&$event['digest']===$evidence['source_evidence_sha256']);
            $origin=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='uc004_entity_review'",[$case]);
            $original=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            self::need($original['root']===$item['root']&&$original['target']===$event['target']);
            $account=$roots[$item['root']]??=(new Journal())->account($db,$item['root']);
            self::need('NIF:'.strtoupper(trim($account['billing']['nif']))===($ownerRefs[$item['root']]??null));
            $journalEvent=null;
            foreach($account['events'] as $e)if($e['kind']==='REFUND'&&$e['uuid']===$payment)$journalEvent=$e;
            self::need(is_array($journalEvent));
            $slices=array_values(array_filter($journalEvent['refunds'],static fn($r)=>$r['target']===$event['target']));
            self::need(hash_equals($hash->hash($slices),$hash->hash($event['refunds']))&&array_sum(array_column($slices,'amount'))===$event['cents']);
            foreach($slices as $slice){
                $key=$item['root'].'|'.$slice['target'].'|'.$slice['charge_uuid'];
                self::need(!isset($actual[$key]));$actual[$key]=$slice['amount'];
            }
        }
        ksort($actual);ksort($expected);self::need($actual===$expected);
    }

    public static function handle(PDO $db,array $config,array $identity,array $cmd):array
    {
        self::need(self::available($config)&&self::handles($cmd['action']??null)&&CourseReceiptOwnershipJournal::uuid($cmd['case_id']??null)
            &&is_int($cmd['version']??null)&&$cmd['version']>0&&is_string($cmd['name']??null)&&trim($cmd['name'])!=='');
        $actor=$identity['actor_id'];$case=$cmd['case_id'];$version=$cmd['version'];$action=$cmd['action'];
        $refundConfig=RefundRegistrationConfiguration::fromEnvironment($config);$policy=$refundConfig['refund_registration']??[];
        self::need(($policy['enabled']??false)===true&&($policy['transitional_only']??false)===true
            &&array_intersect($identity['roles'],array_map('strtoupper',$policy['write_roles']??[]))!==[]);
        $claim=null;$evidence=null;
        try{
            if($action!=='multiline_entity_authorize'){
                self::need(getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')==='1');
                $digest=$cmd['digest']??null;self::need(is_string($digest)&&preg_match('/^[a-f0-9]{64}$/D',$digest)===1);
                $claim=RefundRegistrationReceiptClaim::acquire($db,'DEVELOPMENT',$digest);
                $id=RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$digest);self::need(is_string($id));
                $evidence=(new RefundRegistrationEvidenceSource($refundConfig))->load($id);
                self::need($evidence['source_evidence_sha256']===$digest);
            }
            return (new TransactionRunner($db))->run(function(PDO $tx)use($cmd,$actor,$case,$version,$action,$evidence,$refundConfig,$identity):array{
                if($evidence!==null&&RefundRegistrationSourceResolver::specialist($evidence)['allocations']!==[])
                    return Fac044SpecialistReceipt::handleLocked($tx,$refundConfig,$identity,$cmd,$evidence);
                if(IndependentInvoicePendingRefund::ownsCase($tx,$case))
                    return IndependentInvoicePendingRefund::handleLocked($tx,$cmd,$actor,$evidence);
                if($action==='multiline_entity_authorize'){
                    [$c,$proof,$account]=self::scope($tx,$case,$actor,$version);
                    $authorized=(int)$c['authorized_cents'];$confirmed=(int)$c['confirmed_cents'];$requested=(int)$c['requested_cents'];
                    self::need($c['state']==='REVIEW'&&$authorized===0&&$confirmed===0&&is_string($cmd['reason']??null)&&mb_strlen(trim($cmd['reason']))>=12&&mb_strlen($cmd['reason'])<=850);
                    self::transition($tx,$c,$actor,$cmd['name'],'uc004_entity_authorized',$cmd['reason'],['schema'=>self::SCHEMA,'cents'=>$requested],'AUTHORIZED',$requested,0,$requested);
                    return ['ok'=>true,'status'=>'AUTHORIZED'];
                }
                [$accounts,$parts,$cases]=self::batch($tx,$evidence,$case,$actor,$version);
                $summary=[];
                foreach($cases as $id=>$item){
                    $display=json_decode($item['case']['display_json'],true,16,JSON_THROW_ON_ERROR);
                    $summary[]=['case_id'=>$id,'version'=>(int)$item['case']['version'],'root'=>$item['root'],
                        'target'=>$item['target'],'reference'=>$display['reference'],'cents'=>$item['cents'],'remaining'=>$item['remaining']];
                }
                $hash=hash('sha256',json_encode([$actor,$evidence['evidence_id'],$evidence['source_evidence_sha256'],$summary,$parts],JSON_THROW_ON_ERROR));
                if($action==='multiline_entity_preview_receipt')return ['ok'=>true,'status'=>'PREVIEW','preview_hash'=>$hash,
                    'cents'=>array_sum(array_column($summary,'cents')),'remaining'=>array_sum(array_column($summary,'remaining')),
                    'cases'=>$summary,'beneficiary'=>$evidence['beneficiary']['name'],'reference'=>$evidence['reference'],'date'=>$evidence['settled_at']];
                self::need(is_string($cmd['preview_hash']??null)&&hash_equals($hash,$cmd['preview_hash']));
                $scopeId=count($cases)===1?$case:hash('sha256',implode('|',array_keys($cases)));
                $payment=Uc004MultilinePaymentOwner::refundEntities($tx,$accounts,$evidence,$parts,$scopeId);
                foreach($cases as $id=>$item){
                    $c=$item['case'];$remain=$item['remaining'];$state=$remain===0?'COMPLETED':'PARTIAL';
                    $refunds=array_values(array_filter($parts[$item['root']],static fn($r)=>$r['target']===$item['target']));
                    self::transition($tx,$c,$actor,$cmd['name'],'uc004_entity_return','Retorn extern acreditat',
                        ['schema'=>self::SCHEMA,'uuid_payment'=>$payment['uuid_payment'],'target'=>$item['target'],
                        'refunds'=>$refunds,'cents'=>$item['cents'],'evidence_id'=>$evidence['evidence_id'],'digest'=>$evidence['source_evidence_sha256']],
                        $state,(int)$c['authorized_cents'],(int)$c['confirmed_cents']+$item['cents'],$remain);
                }
                return ['ok'=>true,'status'=>$cases[$case]['remaining']===0?'COMPLETED':'PARTIAL','cases'=>$summary];

            });
        }finally{if($claim!==null)RefundRegistrationReceiptClaim::release($db,$claim);}
    }

    private static function transition(PDO $db,array $c,string $actor,string $name,string $action,string $reason,array $proof,string $state,int $authorized,int $confirmed,int $reserved):void
    {
        PendingRefundCasePolicy::project($state,(int)$c['requested_cents'],$authorized,$confirmed,$reserved);
        $v=(int)$c['version']+1;
        $q=$db->prepare('UPDATE pending_refund_case SET version=?,state=?,authorized_cents=?,confirmed_cents=?,reserved_cents=? WHERE case_id=? AND version=?');
        $q->execute([$v,$state,$authorized,$confirmed,$reserved,$c['case_id'],$c['version']]);self::need($q->rowCount()===1);
        self::event($db,$c['case_id'],$v,$actor,$name,$action,$reason,$proof);
    }

    public static function projectionStatus(PDO $db,string $case,int $version,int $confirmed):string
    {
        try{
            if(IndependentInvoicePendingRefund::ownsCase($db,$case))return IndependentInvoicePendingRefund::projectionStatus($db,$case,$version,$confirmed);
            $p=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='uc004_entity_review'",[$case]);
            $proof=json_decode($p['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            $events=InvoicePaymentLinkService::rows($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND action_name='uc004_entity_return' AND version<=? ORDER BY version",[$case,$version]);
            $sum=0;$seen=[];
            foreach($events as $row){
                $e=json_decode($row['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                self::need($e['schema']===self::SCHEMA&&!isset($seen[$e['uuid_payment']]));
                $seen[$e['uuid_payment']]=true;
                $native=self::one($db,"SELECT EVENT_JSON FROM uc004_multiline_economic_event WHERE UUID_FACTURA=? AND EVENT_UUID=? AND EVENT_KIND='REFUND'",[$proof['root'],$e['uuid_payment']]);
                $data=json_decode($native['EVENT_JSON'],true,16,JSON_THROW_ON_ERROR);
                $expected=$e['refunds']??[['target'=>$proof['target'],'charge_uuid'=>$e['charge'],'amount'=>$e['cents']]];
                $actual=array_values(array_filter($data['refunds'],static fn($r)=>$r['target']===$proof['target']));
                self::need((new PayloadIdempotencyValidator())->calculateHash($actual)===(new PayloadIdempotencyValidator())->calculateHash($expected)&&array_sum(array_column($actual,'amount'))===$e['cents']
                    &&RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$e['digest'])===$e['evidence_id']);
                $sum+=$e['cents'];
            }
            return $sum===$confirmed&&$sum>0?'ACKNOWLEDGED':'REVIEW';
        }catch(\Throwable){return 'REVIEW';}
    }
}
