<?php
declare(strict_types=1);
require dirname(__DIR__).'/InvoiceTreatmentWorkflow.php';
$uuid='11111111-1111-4111-8111-111111111111';$proposal='22222222-2222-4222-8222-222222222222';$decision='33333333-3333-4333-8333-333333333333';$r='44444444-4444-4444-8444-444444444444';
$correction=['amount'=>'120.00','mode'=>'SUBSTITUCIO','reason'=>'RECIPIENT_CORRECTION','billing'=>['name'=>'Corrected','nif'=>'12345678Z'],'fiscal'=>['total'=>'120.00']];
$phase='NONE';$requests=[];$lost=false;$deny=false;$executed=false;$badPreview=false;$remoteExecution=null;
$view=function($id)use(&$deny,&$executed,$decision,$r){if($deny)return ['ok'=>false,'_http_status'=>403];return ['ok'=>true,'invoice'=>['uuid_factura'=>$id],'fiscal_correction_decision'=>['event_uuid'=>$decision,'executed'=>$executed,'execution'=>['uuid_factura_rectificativa'=>$r]]];};
$gateway=function($p)use(&$requests,&$phase,&$lost,&$badPreview,&$remoteExecution,$proposal,$decision,$correction,$uuid,$r){$requests[]=$p;switch($p['action']){
 case 'propose_recipient_correction':$phase='PROPOSED';return ['ok'=>true,'state'=>$phase,'proposal_uuid'=>$proposal,'classification'=>['invoice_type'=>'R4','rectification_mode'=>'SUBSTITUCIO'],'totals'=>['total'=>'120.00']];
 case 'approve_proposal':$phase='APPROVED';return ['ok'=>true,'state'=>$phase,'proposal_uuid'=>$proposal,'decision_event_uuid'=>$decision,'correction'=>$correction];
 case 'proposal_status':return $phase==='NONE'?['ok'=>true,'state'=>'NONE']:['ok'=>true,'state'=>$phase,'proposal_uuid'=>$proposal,'decision_event_uuid'=>$decision,'correction'=>$correction]+($remoteExecution===null?[]:['execution'=>$remoteExecution]);
 case 'preview':if($badPreview)return ['ok'=>false,'_http_status'=>409];return ['ok'=>true,'uuid_factura_rectificada'=>$uuid,'fingerprint'=>str_repeat('a',64),'totals'=>['total'=>'120.00'],'fiscal_effect'=>['amount'=>'0.00','refund_amount'=>null]];
 case 'confirm':if($lost)throw new RuntimeException('Response lost',502);return ['ok'=>true,'uuid_factura_rectificada'=>$uuid,'uuid_factura'=>$r,'num_visible'=>'R2026/1','document_status'=>'PENDING'];
 default:throw new RuntimeException('Unexpected request');
}};
$state=[];$pass=0;$fail=0;
function check(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function reject(callable $fn,int $code,string $name):void{try{$fn();check(false,$name);}catch(RuntimeException|InvalidArgumentException $e){check($e->getCode()===$code,$name);}}
$run=function($action,$extra=[],$execute=true)use($uuid,&$state,$view,$gateway){return InvoiceTreatmentWorkflow::dispatch($uuid,array_merge(['action'=>$action,'uuid_factura'=>$uuid],in_array($action,['approve','preview','confirm'],true)?['view_token'=>$state['view_token']??'']:[],$extra),$state,$view,$gateway,$execute);};
check($run('context')['state']==='NONE','context has no fiscal action');
reject(fn()=>$run('confirm',['confirmed'=>true]),409,'no confirm before approval/preview');
$run('propose',['billing'=>['name'=>'Corrected'],'facts'=>'Fets sintètics documentats']);
check(end($requests)['action']==='propose_recipient_correction'&&!isset(end($requests)['classification']),'browser cannot choose fiscal type/mode/amount');
reject(fn()=>$run('approve',['confirmed'=>false]),422,'explicit approval required');
$approved=$run('approve',['confirmed'=>true]);check($approved['state']==='APPROVED','server approval accepted');
check(!isset($approved['correction'],$approved['decision_event_uuid'],$approved['proposal_uuid']),'private snapshots and IDs stay out of browser response');
$oldView=$state['view_token'];$run('status');$count=count($requests);reject(fn()=>$run('approve',['confirmed'=>true,'view_token'=>$oldView]),409,'stale tab cannot approve a different displayed proposal');check(count($requests)===$count,'stale view never reaches fiscal gateway');
reject(fn()=>$run('preview',[],false),403,'separate UC005 execution gate');
$run('preview');check(end($requests)['correction']===$correction&&end($requests)['classification_event_uuid']===$decision,'preview uses only server-held approved snapshot');
reject(fn()=>$run('confirm',['confirmed'=>true,'expected_fingerprint'=>str_repeat('b',64)]),422,'browser fingerprint injection rejected');
$state['preview_expires_at']=time()-1;reject(fn()=>$run('confirm',['confirmed'=>true]),409,'preview expiry enforced');
$run('preview');$badPreview=true;reject(fn()=>$run('preview'),409,'failed refresh invalidates previous preview');
reject(fn()=>$run('confirm',['confirmed'=>true]),409,'stale previous preview cannot confirm');$badPreview=false;
$run('preview');$lost=true;reject(fn()=>$run('confirm',['confirmed'=>true]),502,'lost response is surfaced');check($state['phase']==='UNKNOWN','uncertain result is retained');
$count=count($requests);reject(fn()=>$run('preview'),409,'must inspect status before retry');check(count($requests)===$count,'no blind fiscal retry');
$executed=true;check($run('status')['state']==='COMMITTED','status recovers the correlated committed result');
$count=count($requests);check($run('confirm',['confirmed'=>true])['state']==='COMMITTED'&&count($requests)===$count,'double confirm never re-sends after known success');
$deny=true;$count=count($requests);reject(fn()=>$run('status'),403,'per-invoice permission rechecked on recovery');check(count($requests)===$count,'denied object never reaches fiscal gateway');
$deny=false;$executed=false;$remoteExecution=['decision_event_uuid'=>$decision,'audit_event_uuid'=>'55555555-5555-4555-8555-555555555555','result'=>'SUCCEEDED','uuid_factura_rectificativa'=>$r];
check($run('status')['state']==='COMMITTED','proposal-specific recovery works independently of latest read execution');
$count=count($requests);check($run('confirm',['confirmed'=>true])['state']==='COMMITTED'&&count($requests)===$count,'proposal-specific recovery prevents another confirm');
check(!isset($run('status')['execution']['decision_event_uuid']),'recovery keeps fiscal decision identifier private');
$state['phase']='UNKNOWN';$remoteExecution['decision_event_uuid']='66666666-6666-4666-8666-666666666666';
reject(fn()=>$run('status'),502,'a mismatched execution cannot mark this proposal committed');
check($state['phase']==='UNKNOWN','invalid recovery cannot clear uncertain state');
$remoteExecution['decision_event_uuid']=$decision;$remoteExecution['result']='REQUESTED';
reject(fn()=>$run('status'),502,'requested audit is not committed execution');
echo "Invoice treatment workflow: $pass passed, $fail failed (gateway fixtures; no HTTP/SIF issue)\n";exit($fail?1:0);
