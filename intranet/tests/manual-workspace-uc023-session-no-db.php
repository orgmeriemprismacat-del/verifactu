<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualInvoiceEnrollmentSelection.php';
require __DIR__.'/../app/ManualLinkedCollectionSession.php';
require __DIR__.'/../app/ManualWorkspaceUc023Session.php';
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function denied(callable $fn):void {try{$fn();}catch(RuntimeException){return;}throw new RuntimeException('Unexpected command accepted');}
$session=[];$id='a7663007-0c54-4f4e-9e97-e62132473a05';
$search=ManualInvoiceEnrollmentSelection::remember($session,'adam',[['key'=>'k','root_id'=>31,'fingerprint'=>str_repeat('a',64)]]);
$preview=['command_id'=>$id,'execution_available'=>true,'candidate'=>['action'=>'CONFIRM_WORKSPACE_FIRST_MANUAL','command_id'=>$id,'anchor'=>31,
    'collection'=>['reference'=>'secret-test'], 'billing'=>['mode'=>'ORIGINAL'],'fingerprint'=>str_repeat('a',64),'fiscal_fingerprint'=>str_repeat('b',64),'uuid_operation'=>'original']];
putenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=0');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===null,'flag OFF');
putenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=1');
$blocked=$preview;$blocked['execution_available']=false;
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$blocked)===null,'server terminal closed');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===$id,'opaque candidate');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'pablo',$id));
$payload=ManualWorkspaceUc023Session::reserve($session,'adam',$id);
check($payload['confirmed']===true&&$payload['anchor']===31,'original immutable server payload');
check(!str_contains(json_encode($session),'secret-test'),'no sensitive receipt after dispatch');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'adam',$id));
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===null,'cannot replace unresolved command');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC023_OUTCOME_UNCERTAIN','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===$id,'uncertainty blocks');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC023_COMMITTED','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===null,'durable commit clears reservation');
echo "PASS UC023 session command contract\n";
