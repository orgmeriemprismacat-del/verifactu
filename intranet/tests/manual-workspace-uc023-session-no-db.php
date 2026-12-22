<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualInvoiceEnrollmentSelection.php';
require __DIR__.'/../app/ManualLinkedCollectionSession.php';
require __DIR__.'/../app/ManualWorkspaceUc023Session.php';
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function denied(callable $fn):void {try{$fn();}catch(RuntimeException){return;}throw new RuntimeException('Unexpected command accepted');}
$session=[];$id='a7663007-0c54-4f4e-9e97-e62132473a05';
$search=ManualInvoiceEnrollmentSelection::remember($session,'adam',[['key'=>'k','root_id'=>31,'fingerprint'=>str_repeat('a',64)]]);
$mail=['GESTIO'=>['fingerprint'=>str_repeat('d',64)],'CONTACT'=>['fingerprint'=>str_repeat('e',64)]];
$preview=['mail_previews'=>$mail,'command_id'=>$id,'execution_available'=>true,'candidate'=>['action'=>'CONFIRM_WORKSPACE_FIRST_MANUAL','command_id'=>$id,'anchor'=>31,
    'collection'=>['reference'=>'secret-test'], 'billing'=>['mode'=>'ORIGINAL'],'fingerprint'=>str_repeat('a',64),'fiscal_fingerprint'=>str_repeat('b',64),'uuid_operation'=>'original']];
putenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=0');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===null,'flag OFF');
putenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=1');
$blocked=$preview;$blocked['execution_available']=false;
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$blocked)===null,'server terminal closed');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===$id,'opaque candidate');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'pablo',$id));
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'adam',$id));
$payload=ManualWorkspaceUc023Session::reserve($session,'adam',$id,'UC023','CONTACT');
check($payload['delivery']===['destination'=>'CONTACT','fingerprint'=>str_repeat('e',64)],'exact selected delivery');
check($payload['confirmed']===true&&$payload['anchor']===31,'original immutable server payload');
check(!str_contains(json_encode($session),'secret-test'),'no sensitive receipt after dispatch');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'adam',$id));
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===null,'cannot replace unresolved command');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC023_OUTCOME_UNCERTAIN','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===$id,'uncertainty blocks');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC023_COMMITTED','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===null,'durable commit clears reservation');
echo "PASS UC023 session command contract\n";

$u4=['mail_previews'=>$mail,'command_id'=>$id,'status'=>'UC004_FISCAL_PREVIEW','execution_available'=>true,
    'candidate'=>['action'=>'CONFIRM_WORKSPACE_UC004','command_id'=>$id,'anchor'=>31,
        'billing'=>['mode'=>'ORIGINAL'],'fingerprint'=>str_repeat('c',64)]];
putenv('INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED=0');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$u4)===null,'UC004 separate flag OFF');
putenv('INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED=1');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$u4)===$id,'UC004 prepared');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'adam',$id,'UC023'));
$payload=ManualWorkspaceUc023Session::reserve($session,'adam',$id,'UC004','GESTIO');
check(!isset($payload['collection'])&&$payload['confirmed']===true,'UC004 never constructs collection');
check(ManualWorkspaceUc023Session::pending($session,'adam','UC023')===null,'distinct recovery route');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$preview)===null,'cross-mode unresolved barrier');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC023_COMMITTED','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam','UC004')===$id,'different mode cannot clear pending');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC004_COMMITTED','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===null,'UC004 verified outcome clears');
$later=$preview;$later['status']='UC023_LATER_FISCAL_PREVIEW';$later['candidate']['action']='CONFIRM_WORKSPACE_LATER_MANUAL';
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$later)===$id,'later same fiscal reservation');
check(ManualWorkspaceUc023Session::reserve($session,'adam',$id,'UC023','GESTIO')['action']==='CONFIRM_WORKSPACE_LATER_MANUAL','later distinct terminal action');
echo "PASS UC004 and later fiscal reservation separation\n";
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'UC023_COMMITTED','can_repeat'=>false]);
$shared=['mail_previews'=>$mail,'command_id'=>$id,'status'=>'SHARED_WORKSPACE_FISCAL_PREVIEW','execution_available'=>true,
    'candidate'=>['action'=>'CONFIRM_SHARED_WORKSPACE_FISCAL','command_id'=>$id,'anchor'=>31,'collection'=>['mode'=>'TRANSFER'],
        'billing'=>['mode'=>'ORIGINAL'],'fingerprint'=>str_repeat('c',64),'payer_document'=>'test-doc']];
putenv('INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED=0');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$shared)===null,'shared flag OFF');
putenv('INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED=1');
$blocked=$shared;$blocked['execution_available']=false;
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$blocked)===null,'shared terminal closed');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$shared)===$id,'shared candidate');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'adam',$id,'UC004','GESTIO'));
$payload=ManualWorkspaceUc023Session::reserve($session,'adam',$id,'SHARED_FISCAL','CONTACT');
check(array_keys($payload)===['action','command_id','anchor','collection','billing','fingerprint','delivery','payer_document','confirmed'],'signed shared envelope');
check($payload['payer_document']==='test-doc'&&$payload['delivery']['destination']==='CONTACT','frozen payer and mail');
check(!str_contains(json_encode($session),'test-doc'),'payer removed after dispatch');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$u4)===null,'shared unresolved cross-mode barrier');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'SHARED_FISCAL_OUTCOME_UNCERTAIN','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam','SHARED_FISCAL')===$id,'uncertainty remains');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'SHARED_FISCAL_COMMITTED','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===null,'shared durable status clears');
echo "PASS shared fiscal reservation and recovery\n";
$historic=['command_id'=>$id,'status'=>'HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','execution_available'=>true,
    'candidate'=>['action'=>'CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','command_id'=>$id,'anchor'=>31,
        'reference'=>'historical-secret-test','fingerprint'=>str_repeat('f',64)]];
putenv('INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED=0');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$historic)===null,'historical flag OFF');
putenv('INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED=1');
$blocked=$historic;$blocked['execution_available']=false;
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$blocked)===null,'historical terminal closed');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$historic)===$id,'historical candidate');
denied(fn()=>ManualWorkspaceUc023Session::reserve($session,'adam',$id,'HISTORICAL_RECEIPT','GESTIO'));
$payload=ManualWorkspaceUc023Session::reserve($session,'adam',$id,'HISTORICAL_RECEIPT');
check(array_keys($payload)===['action','command_id','anchor','reference','fingerprint','confirmed'],'signed historical envelope without mail');
check(!str_contains(json_encode($session),'historical-secret-test'),'historical reference removed after dispatch');
check(ManualWorkspaceUc023Session::remember($session,'adam',$search,'k',$shared)===null,'historical unresolved blocks shared issuance');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam','HISTORICAL_RECEIPT')===$id,'historical uncertainty remains');
ManualWorkspaceUc023Session::reconcile($session,'adam',['command_id'=>$id,'status'=>'HISTORICAL_RECEIPT_COMMITTED','can_repeat'=>false]);
check(ManualWorkspaceUc023Session::pending($session,'adam')===null,'historical durable status clears');
echo "PASS historical reconciliation session and recovery\n";
