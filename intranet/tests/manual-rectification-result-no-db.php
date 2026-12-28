<?php
declare(strict_types=1);
require_once __DIR__.'/../app/ManualWorkspaceRectificationSession.php';
use ManualWorkspaceRectificationSession as R;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn):void{
    try{$fn();}catch(RuntimeException $e){if($e->getCode()===409)return;throw $e;}
    throw new RuntimeException('Unexpected acceptance');
}
$original='11111111-1111-4111-8111-111111111111';
$event='22222222-2222-4222-8222-222222222222';
$issued='33333333-3333-4333-8333-333333333333';
$other='44444444-4444-4444-8444-444444444444';
$context=['state'=>'APPROVED','decision_event_uuid'=>$event,
    'execution'=>['decision_event_uuid'=>$event,'result'=>'SUCCEEDED','uuid_factura_rectificativa'=>$issued],
    'workspace_result'=>['uuid_factura'=>$issued,'num_visible'=>'RTEST/1','total'=>'-20.00',
        'document_status'=>'PENDING','pdf_document_id'=>null]];
$s=[];
$result=R::committedResult($context);
check($result['can_repeat']===false&&$result['payment_registered']===false&&$result['document_status']==='PENDING','committed result exact');
R::rememberResult($s,'actor',$original,$result);
check(R::pending($s,'actor')===null,'read scope is not a write journal');
$scope=R::resultScope($s,'actor',$event);
check($scope===['original'=>$original,'decision'=>$event,'issued'=>$issued],'exact read scope');
$before=$s;
$context['workspace_result']['document_status']='READY';$context['workspace_result']['pdf_document_id']=18;
$fresh=R::committedResult($context,$scope['decision'],$scope['issued']);
check($fresh['pdf_document_id']===18&&$fresh['uuid_factura']===$issued&&$s===$before,'PDF readiness changes, not command or session');
reject(fn()=>R::resultScope($s,'different-actor',$event));
reject(fn()=>R::resultScope($s,'actor',$other));
reject(fn()=>R::committedResult($context,$other,$issued));
reject(fn()=>R::committedResult($context,$event,$other));
reject(fn()=>R::committedResult(array_replace($context,['state'=>'NONE'])));
reject(fn()=>R::committedResult(array_replace($context,['execution'=>null])));
reject(fn()=>R::committedResult(array_replace($context,['workspace_result'=>null])));
reject(fn()=>R::committedResult(array_replace($context,['workspace_result'=>['uuid_factura'=>$other]])));
foreach($s as &$record){$record['at']=time()-1801;}unset($record);
reject(fn()=>R::resultScope($s,'actor',$event));
echo "PASS rectification exact committed result, authenticated session, read-only status, mismatched and expired scopes rejected\n";
