<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualWorkspaceSpecialistSession.php';
function ok(bool $v,string $name):void{if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
function rejects(Closure $f,string $name):void{try{$f();}catch(RuntimeException|InvalidArgumentException $e){ok(true,$name);return;}throw new RuntimeException($name);}
$session=[];$actor='operator';
ManualWorkspaceSpecialistSession::remember($session,$actor,'search',[['kind'=>'REGAL','id'=>12],['kind'=>'USOC','id'=>23]]);
ManualWorkspaceSpecialistSession::resolve($session,$actor,'search','USOC',23);
ok(true,'selected specialist resolves');
rejects(fn()=>ManualWorkspaceSpecialistSession::resolve($session,$actor,'search','REGAL',23),'cross-kind substitution rejected');
rejects(fn()=>ManualWorkspaceSpecialistSession::resolve($session,$actor,'old','USOC',23),'old search rejected');
$other=$session;rejects(fn()=>ManualWorkspaceSpecialistSession::resolve($other,'other','search','USOC',23),'other actor rejected');
$request=['action'=>'SPECIALIST_WORKSPACE_PREVIEW','kind'=>'USOC','id'=>23,'operation'=>'ISSUE','billing'=>['name'=>'Entity'],'collection'=>['mode'=>'NONE']];
$result=['execution_available'=>false,'fingerprint'=>str_repeat('a',64)];
ok(ManualWorkspaceSpecialistSession::preview($session,$actor,$request,$result)===null,'disabled command not issued');
$result['execution_available']=true;$result['mail_previews']=['GESTIO'=>['fingerprint'=>str_repeat('b',64)]];
$id=ManualWorkspaceSpecialistSession::preview($session,$actor,$request,$result);
ok(is_string($id)&&preg_match('/^[a-f0-9-]{36}$/D',$id)===1,'opaque command generated');
rejects(fn()=>ManualWorkspaceSpecialistSession::reserve($session,$actor,$id,'CONTACT'),'unreviewed mail rejected');
$cmd=ManualWorkspaceSpecialistSession::reserve($session,$actor,$id,'GESTIO');
ok($cmd['action']==='CONFIRM_SPECIALIST_WORKSPACE'&&$cmd['id']===23&&$cmd['confirmed']===true&&$cmd['delivery']['fingerprint']===str_repeat('b',64),'server freezes selected payload and mail');
ok(ManualWorkspaceSpecialistSession::pending($session,$actor)===$id,'dispatch retained');
rejects(fn()=>ManualWorkspaceSpecialistSession::reserve($session,$actor,$id,'GESTIO'),'repeat blocked');
ManualWorkspaceSpecialistSession::remember($session,$actor,'new',[]);
ok(ManualWorkspaceSpecialistSession::pending($session,$actor)===$id,'search cannot clear dispatch');
ManualWorkspaceSpecialistSession::reconcile($session,$actor,['status'=>'SPECIALIST_OUTCOME_UNCERTAIN','command_id'=>$id]);
ok(ManualWorkspaceSpecialistSession::pending($session,$actor)===$id,'uncertain result cannot clear dispatch');
ManualWorkspaceSpecialistSession::reconcile($session,$actor,['status'=>'SPECIALIST_COMMITTED','command_id'=>'different']);
ok(ManualWorkspaceSpecialistSession::pending($session,$actor)===$id,'foreign result cannot clear dispatch');
ManualWorkspaceSpecialistSession::reconcile($session,$actor,['status'=>'SPECIALIST_COMMITTED','command_id'=>$id]);
ok(ManualWorkspaceSpecialistSession::pending($session,$actor)===null,'matching commit clears dispatch');
