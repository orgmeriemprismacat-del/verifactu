<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualInvoiceEnrollmentSelection.php';
require __DIR__.'/../app/ManualLinkedCollectionSession.php';
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function denied(callable $fn):void {try{$fn();}catch(RuntimeException){return;}throw new Exception('Unexpected reservation accepted');}
putenv('INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED=1');
$actor='actor-1';$cmd='a7663007-0c54-4f4e-9e97-e62132473a05';
$session=[];
$search=ManualInvoiceEnrollmentSelection::remember($session,$actor,[['key'=>'I:31','root_id'=>31,'fingerprint'=>str_repeat('a',64)]]);
$payload=['created_by'=>$actor,'correlation_id'=>$cmd,'idempotency_key'=>'INTRANET|PAGAMENT|COMMAND:'.$cmd,
    'manual_linked_scope'=>['id_insc'=>31],'reference'=>'secret-test-fixture'];
$c=['command_id'=>$cmd,'payload'=>$payload];
check(ManualLinkedCollectionSession::remember($session,$actor,$search,'I:31',$c)===$cmd,'prepared');
denied(fn()=>ManualLinkedCollectionSession::reserve($session,'another-actor',$cmd));
$reserved=ManualLinkedCollectionSession::reserve($session,$actor,$cmd);
check($reserved===$payload+['manual_linked_confirmed'=>true],'explicit dispatch confirmation');
check(ManualLinkedCollectionSession::pending($session,$actor)===$cmd,'durable local reservation');
check(strpos(json_encode($session),'secret-test-fixture')===false,'bank data cleared on dispatch');
denied(fn()=>ManualLinkedCollectionSession::reserve($session,$actor,$cmd));
check(ManualLinkedCollectionSession::remember($session,$actor,$search,'I:31',$c)===null,'cannot replace dispatched command');
ManualLinkedCollectionSession::reconcile($session,$actor,['command_id'=>$cmd,'status'=>'OUTCOME_UNCERTAIN','can_repeat'=>false]);
check(ManualLinkedCollectionSession::pending($session,$actor)===$cmd,'uncertain stays blocked');
ManualLinkedCollectionSession::reconcile($session,$actor,['command_id'=>$cmd,'status'=>'COLLECTION_COMMITTED','can_repeat'=>false]);
check(ManualLinkedCollectionSession::pending($session,$actor)===null,'verified durable result releases reservation');
check(ManualLinkedCollectionSession::remember($session,$actor,$search,'I:31',$c)===$cmd,'new proposal after recovery');
ManualInvoiceEnrollmentSelection::clear($session);
denied(fn()=>ManualLinkedCollectionSession::reserve($session,$actor,$cmd));
putenv('INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED=0');
check(ManualLinkedCollectionSession::remember($session,$actor,$search,'I:31',$c)===null,'flag OFF');
echo "PASS linked collection session\n";
putenv('INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED=1');
$session=[];
$search=ManualInvoiceEnrollmentSelection::remember($session,$actor,[['key'=>'I:31','root_id'=>31,'fingerprint'=>str_repeat('a',64)]]);
$shared=['action'=>'CONFIRM_SHARED_WORKSPACE_COLLECTION','command_id'=>$cmd,'anchor'=>31,
    'collection'=>['reference'=>'secret-shared-fixture'],'member_ids'=>[31,32],
    'payer'=>['type'=>'PERSON','ref'=>'DOC-SHA256:'.str_repeat('a',64)],'fingerprint'=>str_repeat('b',64)];
check(ManualLinkedCollectionSession::remember($session,$actor,$search,'I:31',['command_id'=>$cmd,'payload'=>$shared])===$cmd,'Shared candidate separate gate');
check(ManualLinkedCollectionSession::reserve($session,$actor,$cmd)===$shared+['manual_linked_confirmed'=>true],'Shared opaque command dispatch');
check(strpos(json_encode($session),'secret-shared-fixture')===false,'Shared sensitive payload removed');
denied(fn()=>ManualLinkedCollectionSession::reserve($session,$actor,$cmd));
echo "PASS shared collection session\n";
