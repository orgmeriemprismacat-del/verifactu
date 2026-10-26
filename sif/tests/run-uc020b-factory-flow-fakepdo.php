<?php

declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/Support/Uc020bProjectionFlowPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionServiceFactory as Factory;

const FLOW_REQUEST='uc020b:factory:original:01';
const FLOW_ACTOR=['actor_id'=>'operator','roles'=>['FIXTURE_OPERATOR'],'source_channel'=>'INTERNAL_API'];
$pass=0;$fail=0;
function check(bool $condition,string $message):void{
    global $pass,$fail;
    if($condition){++$pass;echo '[PASS] '.$message.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$message.PHP_EOL);}
}
function blocked(int $code,callable $fn,string $message):void{
    try{$fn();check(false,$message);}
    catch(SifException $e){check($e->getCode()===$code,$message.' ('.$e->getCode().')');}
}
function fixture():array{
    $sif=new Uc020bProjectionFlowPdo('SIF');$web=new Uc020bProjectionFlowPdo('WEB');
    $actions=['inspect','bind-approved-amount','prepare','acknowledge','complete','reconcile','reconcile-notification'];
    $codes=[];foreach($actions as $key=>$action)$codes[$action]='UC020B_FIXTURE_'.$key;
    $sif->grants=array_fill_keys(array_values($codes),true);
    $policy=['roles_by_action'=>array_fill_keys($actions,['FIXTURE_OPERATOR']),
        'grant_codes_by_action'=>$codes,'pending_operation_statuses'=>['PENDING_VALIDATION']];
    $state=(object)['proposal'=>null,'allow'=>true,'fresh'=>true,'consent'=>true,'fence'=>true,'template'=>true,
        'quote'=>['confirmed'=>true,'discount'=>'20.00','gross'=>'100.00','net'=>'80.00',
            'offer_type'=>'SENSITIVE','outcome'=>'APPROVED','revision'=>'fixture:revision:1','rule_version'=>'fixture-v1']];
    // Synthetic independent authorities only; never installed in config/private.
    $hooks=[
        'authorize_case'=>static fn($actor,$case,$op,$context)=>$state->allow&&$actor==='operator',
        'no_economic_effects'=>static fn()=>true,
        'resolve_quote'=>static fn()=>$state->quote,
        'verify_fresh_quote'=>static function($db,$case,$op,$proposal)use($state):bool{
            if(!$state->fresh||$proposal['proposed_net']!==$state->quote['net']
                ||$proposal['quote_revision']!==$state->quote['revision'])return false;
            $state->proposal=$proposal;return true;
        },
        'verify_consent'=>static fn($actor,$id,$proposal,$proof)=>$state->consent
            &&$actor==='operator'&&$id===FLOW_REQUEST&&$proof==='synthetic-proof:'.hash('sha256',$id.'|'.$proposal['proposal_fingerprint']),
        'payment_fence'=>static fn()=>$state->fence,
        'resolve_fresh_proposal'=>static fn()=>$state->proposal,
        'notification'=>['template_code'=>'COURSE_PRICE_UPDATED_ALUMNE','template_version'=>'synthetic-v1',
            'approve_template'=>static fn($code,$version,$case)=>$state->template
                &&$code==='COURSE_PRICE_UPDATED_ALUMNE'&&$version==='synthetic-v1'],
    ];
    return [$sif,$web,$policy,$hooks,$state];
}
function action(array $f,string $action,?string $proof=null):array{
    [$sif,$web,$policy,$hooks]=$f;
    $request=['action'=>$action,'uuid_validation'=>Uc020bProjectionFlowPdo::CASE_ID,'request_id'=>FLOW_REQUEST];
    if($proof!==null)$request['proof']=$proof;
    return Factory::compose($sif,$web,FLOW_ACTOR,$request,$policy,$hooks)->handle($sif,$web,FLOW_ACTOR,$request);
}
function ready(array $f):void{
    if($f[0]->data['case']['STATUS']==='APPROVED')action($f,'bind-approved-amount');
    action($f,'prepare');
    $proof='synthetic-proof:'.hash('sha256',FLOW_REQUEST.'|'.$f[4]->proposal['proposal_fingerprint']);
    action($f,'acknowledge',$proof);
}

$f=fixture();[$sif,$web]=$f;
blocked(409,fn()=>action($f,'inspect'),'approved case requires durable bound amount');
check($sif->writes===0&&$web->writes===0,'inspection remains read-only');
$bound=action($f,'bind-approved-amount');
check($bound['status']==='APPROVED_AMOUNT_BOUND'&&$bound['request_id']===FLOW_REQUEST
    &&$bound['commercial_applied']===false&&$bound['payment_enabled']===false,'real factory connects approved binder without a commercial write');
check($sif->data['case']['RESULT_DISCOUNT_AMOUNT']==='20.00'&&$web->writes===0,'only approved SIF amount persisted');
$replay=action($f,'bind-approved-amount');
check($replay['idempotency_reused']===true&&$sif->writes===1,'binder replay does not duplicate mutation');
$preview=action($f,'inspect');
check($preview['proposed_net']==='80.00'&&$sif->writes===1&&$web->writes===0,'preview works after amount binding and adds no writes');
$prepared=action($f,'prepare');
check($prepared['status']==='WAITING_RECONFIRMATION'&&$web->writes===0,'real journal prepared before any WEB change');
$proof='synthetic-proof:'.hash('sha256',FLOW_REQUEST.'|'.$f[4]->proposal['proposal_fingerprint']);
$confirmed=action($f,'acknowledge',$proof);
check($confirmed['status']==='READY_FOR_WEB'&&$web->writes===0,'real consent/reconfirmation keeps WEB pending');
$done=action($f,'complete');
check($done['status']==='DONE'&&$done['request_id']===FLOW_REQUEST&&$done['payment_enabled']===false,'real WEB CAS and SIF finalizer complete through factory');
check($web->writes===2&&$web->data['receipt']!==null&&$sif->data['review']['STATUS']==='DONE'
    &&$sif->data['projection']['STATUS']==='DONE','one WEB update and receipt, both SIF journals DONE');
check($sif->data['outbox']===[],'complete never implicitly enqueues notification');
$writes=[$sif->writes,$web->writes];$again=action($f,'reconcile');
check($again['idempotency_reused']===true&&[$sif->writes,$web->writes]===$writes,'DONE reconciliation repeats no mutation');
$notice=action($f,'reconcile-notification');
check($notice['status']==='NOTIFICATION_RECORDED'&&$notice['uuid_validation']===Uc020bProjectionFlowPdo::CASE_ID
    &&$notice['notification_delivery_performed']===false&&count($sif->data['outbox'])===1,'explicit authorized notification uses real outbox repository');
$noticeAgain=action($f,'reconcile-notification');
check($noticeAgain['request_id']===FLOW_REQUEST&&count($sif->data['outbox'])===1&&$web->writes===2,'notification replay is idempotent without WEB CAS');

foreach(['bind-approved-amount','reconcile-notification'] as $name){
    $bad=$f;$bad[0]=new Uc020bProjectionFlowPdo('SIF');$bad[0]->data=$sif->data;
    $bad[0]->grants=$sif->grants;$bad[0]->grants[$bad[2]['grant_codes_by_action'][$name]]=false;
    blocked(403,fn()=>action($bad,$name),'own case grant required for '.$name);
}
$noPolicy=$f;unset($noPolicy[3]['notification']);
blocked(503,fn()=>action($noPolicy,'reconcile-notification'),'outbox omitted until explicit template policy installed');
$f[4]->template=false;$count=count($sif->data['outbox']);
blocked(409,fn()=>action($f,'reconcile-notification'),'per-case template approval remains mandatory');
check(count($sif->data['outbox'])===$count,'denied template never enqueues');
foreach([[],['template_code'=>'COURSE_PRICE_UPDATED_ALUMNE','template_version'=>'invented'],true] as $policy){
    $bad=$f;$bad[3]['notification']=$policy;
    blocked(503,fn()=>action($bad,'reconcile-notification'),'incomplete notification provider rejected');
}

foreach(['prepare','execute','fetchAll'] as $mode){
    $fault=fixture();$fault[1]->failSql='FROM inscripcions';$fault[1]->readFailure=$mode;
    blocked(503,fn()=>action($fault,'bind-approved-amount'),'binder WEB '.$mode.' failure stops composition');
    check($fault[0]->data['case']['RESULT_DISCOUNT_AMOUNT']===null&&!$fault[0]->active&&$fault[1]->writes===0,'failed quote binding rolls back without WEB writes');
}
foreach(['before','after'] as $mode){
    $fault=fixture();$fault[0]->commitFailure=$mode;
    blocked(409,fn()=>action($fault,'bind-approved-amount'),'uncertain amount COMMIT requires recovery');
    $r=action($fault,'bind-approved-amount');
    check($r['idempotency_reused']===($mode==='after')&&$fault[1]->writes===0,'same case recovers actual durable binder outcome');
}
$fault=fixture();$fault[4]->allow=false;
blocked(403,fn()=>action($fault,'bind-approved-amount'),'independent private authorization is required in addition to grant');
check($fault[0]->writes===0&&$fault[1]->writes===0,'private authority denial has no writes');
$fault=fixture();ready($fault);$fault[4]->fence=false;
blocked(503,fn()=>action($fault,'complete'),'private all-channel fence still required');
check($fault[1]->writes===0,'unverified fence cannot start WEB CAS');
$fault=fixture();ready($fault);$fault[1]->commitFailure='after';
blocked(409,fn()=>action($fault,'complete'),'durable WEB commit with lost acknowledgement cannot report success');
check($fault[1]->data['receipt']!==null&&$fault[0]->data['projection']['STATUS']==='READY_FOR_WEB','durable WEB retained while SIF stays recoverable');
$r=action($fault,'reconcile');
check($r['status']==='DONE'&&$fault[1]->writes===2,'reconcile finalizes durable receipt without a second WEB write');
foreach(['AP','ORDINARY'] as $offer){
    $denied=fixture();$denied[0]->data['case']['STATUS']='REJECTED';
    $payload=json_decode($denied[0]->data['review']['PAYLOAD_JSON'],true,32,JSON_THROW_ON_ERROR);
    $payload['decision']='REJECTED';$raw=json_encode($payload,JSON_THROW_ON_ERROR);
    $denied[0]->data['review']['PAYLOAD_JSON']=$raw;$denied[0]->data['review']['PAYLOAD_HASH']=hash('sha256',$raw);
    $denied[4]->quote=array_replace($denied[4]->quote,['outcome'=>'REJECTED','offer_type'=>$offer,
        'net'=>$offer==='AP'?'90.00':'100.00','discount'=>$offer==='AP'?'10.00':'0.00']);
    blocked(409,fn()=>action($denied,'bind-approved-amount'),'rejected '.$offer.' case never binds an approved amount');
    ready($denied);$done=action($denied,'complete');$notice=action($denied,'reconcile-notification');
    check($done['status']==='DONE'&&$notice['status']==='NOTIFICATION_RECORDED'
        &&$denied[1]->data['web']['TIPUS_DESC']===($offer==='AP'?1:0)
        &&$denied[1]->data['web']['A_PAGAR']===$denied[4]->quote['net'],
        'real factory preserves denied '.$offer.' proposal, consent and neutral notice');
}
$missing=fixture();unset($missing[2]['roles_by_action']['bind-approved-amount'],$missing[2]['grant_codes_by_action']['bind-approved-amount']);
blocked(403,fn()=>action($missing,'bind-approved-amount'),'no role or grant is inferred for the new binder action');
$fault=fixture();$fault[1]->data['web']['A_PAGAR']='79.99';
blocked(409,fn()=>action($fault,'bind-approved-amount'),'WEB drift prevents amount binding');
check($fault[0]->data['case']['RESULT_DISCOUNT_AMOUNT']===null,'drift leaves approved amount untouched');
$fault=fixture();$fault[3]['no_economic_effects']=static fn()=>false;
blocked(409,fn()=>action($fault,'bind-approved-amount'),'private no-effects authority still mandatory');
foreach([['outcome'=>'REJECTED'],['offer_type'=>'AP'],['revision'=>null],['extra'=>'untrusted'],
    ['gross'=>100],['rule_version'=>'foreign-version']] as $changes){
    $fault=fixture();$fault[4]->quote=array_replace($fault[4]->quote,$changes);
    blocked(503,fn()=>action($fault,'bind-approved-amount'),'malformed or nonapproved binding quote rejected');
    check($fault[0]->writes===0&&$fault[1]->writes===0,'invalid quote causes no mutation');
}
echo 'UC020b real factory flow: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail?1:0);
