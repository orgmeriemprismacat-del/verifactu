<?php
declare(strict_types=1);
require __DIR__.'/Support/RectificationCompositionFixture.php';
if (!method_exists(Prisma\Sif\Service\FiscalCorrectionClassifier::class,'approvedRectificationContext')) {fwrite(STDERR,"NO EXECUTAT: current UC074 approval-context owner is required.\n");exit(2);}
use Prisma\Sif\Service\FiscalCorrectionClassifier;
$state=[];$pass=0;$fail=0;
function ctxCheck(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function ctxReject(callable $f,int $code,string $name):void{try{$f();ctxCheck(false,$name);}catch(RuntimeException|InvalidArgumentException $e){ctxCheck($e->getCode()===$code,$name);}}
$run=function(string $action,array $extra=[])use(&$state,$uuid,&$actor,$reader,$gateway){return InvoiceTreatmentWorkflow::dispatch($uuid,array_merge(['uuid_factura'=>$uuid,'action'=>$action],in_array($action,['approve','preview','confirm'],true)?['view_token'=>$state['view_token']??'']:[],$extra),$state,fn($u)=>$reader->view($actor,$u),$gateway,true);};
ctxCheck($run('load_approved')['state']==='NONE','no existing approval does not invent a fiscal proposal');
foreach(['R1','R3','R4'] as $type){foreach(['DIFERENCIES','SUBSTITUCIO'] as $mode){
    $input=['amount'=>$mode==='DIFERENCIES'?'-20.00':'100.00','reason'=>'PREAPPROVED_CASE','mode'=>$mode,'reference'=>'APPROVED-CONTEXT-TEST-'.$type.'-'.$mode];
    // Technical fixture of a prior explicit UC074 approval, not a legal cause mapping.
    $approved=$classifier->approveRectification($actor,$uuid,$input,['reason_code'=>'PREAPPROVED_CASE','invoice_type'=>$type,'rectification_mode'=>$mode]);
    $loaded=$run('load_approved');
    ctxCheck($loaded['state']==='APPROVED'&&$loaded['context_kind']==='APPROVED_RECTIFICATION',"$type $mode canonical approval consumed");
    ctxCheck(!isset($loaded['correction'],$loaded['decision_event_uuid'],$loaded['approval_context_uuid']),"$type $mode snapshot and IDs remain private");
    $preview=$run('preview');
    ctxCheck($preview['state']==='PREVIEWED'&&$preview['preview']['totals']['total']===$input['amount'],"$type $mode actual command preview");
    ctxCheck($preview['preview']['fiscal_effect']['amount']==='-20.00',"$type $mode effect is not a bank refund");
    ctxCheck($run('status')['state']==='APPROVED'&&end($requests)['classification_event_uuid']===$approved['decision_event_uuid'],"$type $mode status pins the selected decision");
}}
$before=$state;
ctxReject(fn()=>$run('load_approved',['classification_event_uuid'=>'33333333-3333-4333-8333-333333333333']),422,'browser cannot select approval event');
$eventIndex=array_key_last($db->events);while($db->events[$eventIndex]['ACTION']!=='FISCAL_CORRECTION_CLASSIFIED')--$eventIndex;
$original=$db->events[$eventIndex]['CHANGESET_JSON'];$stored=json_decode($original,true);$stored['correction']['amount']='999.00';$db->events[$eventIndex]['CHANGESET_JSON']=json_encode($stored);
ctxReject(fn()=>$run('load_approved'),409,'tampered approved snapshot rejected by actual strict resolver');$db->events[$eventIndex]['CHANGESET_JSON']=$original;
$db->invoice['TOTAL']='121.00';ctxReject(fn()=>$run('load_approved'),409,'historical read projection cannot bypass current source verification');$db->invoice=$invoice;
$other=$actor;$other['fiscal_correction_scope']['approve_rectification']=false;
ctxCheck($classifier->approvedRectificationContext($other,$uuid)['state']==='APPROVED','existing approval consumption preserves separate UC005 and UC074 scopes');
$other['rectification_scope']['preview']=false;ctxReject(fn()=>$classifier->approvedRectificationContext($other,$uuid),403,'existing approval context requires current UC005 capability');
$stored=json_decode($original,true);$stored['classification']['policy_version']='OLD';$db->events[$eventIndex]['CHANGESET_JSON']=json_encode($stored);ctxReject(fn()=>$run('load_approved'),409,'stale policy cannot supply an execution context');$db->events[$eventIndex]['CHANGESET_JSON']=$original;
ctxCheck($db->invoice===$invoice&&$db->writes===0,'context and preview never issue or modify invoice');
echo "UC005 approved context: $pass passed, $fail failed (real services, synthetic SQL; no fiscal issuance or legal cause qualification)\n";exit($fail?1:0);
