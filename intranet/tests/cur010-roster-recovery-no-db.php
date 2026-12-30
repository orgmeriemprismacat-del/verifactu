<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Cur010IntranetBatchOwner.php';
function rosterCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$source=['edition'=>['key'=>'2027:01:TEST','state'=>'1'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],
    'enrollments'=>[['id'=>1,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>100,'invoice_hint'=>false,'payment_link_hint'=>false]]];
$m=CourseCancellationBatchPlan::freeze(str_repeat('b',32),'11111111-2222-3333-4444-555555555555','meriem_developer',$source);
$f=['manifest_digest'=>$m['digest'],'operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'owner_protocol_verified'=>true,
    'edition_fence'=>'VERIFIED','roster_verified'=>false,'original_roster_verified'=>true,'roster_extra_pending'=>[2,4],
    'edition_commit'=>'NOT_STARTED','notifications'=>'NOT_STARTED','children'=>[
        1=>$m['children'][0]+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'NOT_STARTED','reservation'=>'NOT_STARTED']]];
rosterCheck(Cur010IntranetBatchOwner::pendingOutsideManifest($m,['1','4','2'])===[2,4],'only extra current state-0 IDs');
rosterCheck(Cur010IntranetBatchOwner::pendingOutsideManifest($m,[])===[],'completed original children not a drift');
$next=CourseCancellationBatchPlan::next($m,$f);
rosterCheck($next['action']==='CHILDREN_PENDING'&&array_column($next['pending'],'enrollment_id')===[1],'only original child may progress');
$x=$f;$x['children'][1]['academic']='COMMITTED';$x['children'][1]['reservation']='NO_CASE_VERIFIED';
rosterCheck(CourseCancellationBatchPlan::next($m,$x)['action']==='REVIEW_ROSTER','outside active roster blocks academic finalization');
$y=array_replace($x,['roster_verified'=>true,'roster_extra_pending'=>[]]);
rosterCheck(CourseCancellationBatchPlan::next($m,$y)['action']==='OWNER_FINALIZE_ACADEMIC_EDITION','normal finalization only after no new pending rows');
foreach ([
    ['edition_commit'=>'COMMITTED'],['notifications'=>'STAGED'],['original_roster_verified'=>false],
    ['roster_extra_pending'=>[1]],['roster_extra_pending'=>[2,2]],['roster_verified'=>true],['roster_extra_pending'=>[]]
] as $change) rosterCheck(!str_starts_with(CourseCancellationBatchPlan::next($m,array_replace($x,$change))['action'],'OWNER_'),'reject contradictory scope or later phase');
$progress=new ReflectionMethod(CourseCancellationBatchExecutor::class,'progress');
$result=$progress->invoke(null,$m,$x,'REVIEW_ROSTER');
rosterCheck($result['children_verified']===1&&$result['roster_extra_ids']===[2,4],'show original receipt count and Developer IDs');
$result=$progress->invoke(null,array_replace($m,['actor'=>'other']),$x,'REVIEW_ROSTER');
rosterCheck($result['roster_extra_count']===2&&!isset($result['roster_extra_ids']),'other users receive count only');
$result=$progress->invoke(null,$m,[],'OWNER_RESULT_UNKNOWN');
rosterCheck($result['children_verified']===null&&$result['summary']===null,'unread facts are unknown rather than zero');
rosterCheck(count($m['children'])===1&&$m['children'][0]['enrollment_id']===1,'original manifest immutable');
$uncertain=new ReflectionMethod(CourseCancellationBatchExecutor::class,'uncertain');
$result=$uncertain->invoke(null,$m,[],new CourseCancellationFactsReadFailure([2,4],new DomainException('CUR010_INTRA_SCOPE',409)),'OWNER_FACTS');
rosterCheck($result['children_verified']===null&&$result['roster_extra_ids']===[2,4]&&$result['developer_diagnostic']['reason']==='CUR010_INTRA_SCOPE','independent census retained if later facts fail');

$source['enrollments'][]=array_replace($source['enrollments'][0],['id'=>2]);
$two=CourseCancellationBatchPlan::freeze(str_repeat('b',32),'11111111-2222-3333-4444-555555555555','meriem_developer',$source);
$partial=array_replace($y,['manifest_digest'=>$two['digest'],'children'=>[1=>$x['children'][1]]]);
$diag=['reference'=>str_repeat('a',16),'stage'=>'OWNER_CHILD_FACTS','reason'=>'CUR010_UC006_VALIDATION_FAILED','enrollment_id'=>2,'action'=>'OWNER_LOOKUP_CHILD'];
$partial['child_fact_diagnostics']=[2=>$diag];
$next=CourseCancellationBatchPlan::next($two,$partial);
rosterCheck($next['action']==='CHILDREN_PENDING'&&$next['verified_enrollments']===[1]&&$next['pending'][0]['enrollment_id']===2,'known receipt kept; missing child prevents closing');
$r=$progress->invoke(null,$two,$partial,'OWNER_ACK_PENDING');
rosterCheck($r['children_verified']===1&&$r['child_fact_review_count']===1&&$r['developer_diagnostic']===$diag,'partial counts and child diagnostic preserved');
$r=$progress->invoke(null,array_replace($two,['actor'=>'other']),$partial,'OWNER_ACK_PENDING');
rosterCheck(!isset($r['developer_diagnostic'])&&$r['child_fact_review_count']===1,'partial diagnostic restricted to Developer');
foreach (['COMMITTED','UNKNOWN'] as $phase)
    rosterCheck(CourseCancellationBatchPlan::next($two,array_replace($partial,['edition_commit'=>$phase]))['action']==='REVIEW_PHASE_HISTORY','no child effects after durable edition prepare: '.$phase);
$partial['children'][2]=$two['children'][1]+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'NOT_STARTED','reservation'=>'UNKNOWN'];
rosterCheck(CourseCancellationBatchPlan::next($two,array_replace($partial,['edition_commit'=>'UNKNOWN']))['action']==='REVIEW_PHASE_HISTORY','no reconcile of noncomplete child after prepare');
rosterCheck(Cur010IntranetBatchOwner::isolatableChildRead(new IntranetCancellationValidation('private message')),'local semantic refusal can preserve siblings');
rosterCheck(Cur010IntranetBatchOwner::isolatableChildRead(new Cur010RootPayFailure('CUR010_ECONOMIC_SCOPE','ordinary_batch',409)),'batch semantic refusal allows scoped fallback');
foreach ([new PDOException('SQL error'),new RuntimeException('network',503),
    new Cur010RootPayFailure('CUR010_LEASE_LOST','ordinary_batch',409),
    new Cur010RootPayFailure('CUR010_ECONOMIC_SCOPE','edition_facts',409),
    new Cur010RootPayFailure('CUR010_ROOT_IDENTITY_UNVERIFIED','ordinary',409),
    new Cur010RootPayFailure('CUR010_ECONOMIC_API_UNAVAILABLE','ordinary',409)] as $failure)
    rosterCheck(!Cur010IntranetBatchOwner::isolatableChildRead($failure),'systemic failure cannot be hidden');
foreach (['CUR010_NATIVE_SOURCE_REVIEW','CUR010_NATIVE_APPROVAL_REVIEW','CUR010_NATIVE_ACADEMIC_REVIEW','CUR010_NATIVE_SCOPE_REVIEW','CUR010_NATIVE_ACK_REVIEW','CUR010_NATIVE_PAYMENT_REVIEW'] as $reason) {
    rosterCheck(Cur010IntranetBatchOwner::isolatableChildRead(new Cur010RootPayFailure($reason,'specialist_batch',409)),'retry individual specialist read: '.$reason);
    rosterCheck(Cur010IntranetBatchOwner::isolatableChildRead(new Cur010RootPayFailure($reason,'specialist_facts',409)),'isolate specialist evidence only: '.$reason);
    foreach (['specialist_approve','specialist_fac044','ordinary_batch','edition_facts'] as $action)
        rosterCheck(!Cur010IntranetBatchOwner::isolatableChildRead(new Cur010RootPayFailure($reason,$action,409)),'never isolate other operation '.$action);
    rosterCheck(!Cur010IntranetBatchOwner::isolatableChildRead(new Cur010RootPayFailure($reason,'specialist_facts',503)),'no isolation for runtime failure');
}
foreach (['CUR010_SPECIALIST_LEASE_LOST','CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE','CUR010_CHILD_BINDING_UNVERIFIED','CUR010_NATIVE_JOURNAL_UNAVAILABLE','CUR010_NATIVE_STEP_REVIEW'] as $reason)
    rosterCheck(!Cur010IntranetBatchOwner::isolatableChildRead(new Cur010RootPayFailure($reason,'specialist_batch',409)),'retain systemic or mutation refusal '.$reason);
rosterCheck(Cur010IntranetBatchOwner::originalWebStates($two,[['ID'=>'1','state'=>'X'],['ID'=>3,'state'=>'0']])===[1=>'X'],'original WEB census independent of journal and extras');
rosterCheck(CourseCancellationBatchPlan::next($m,array_replace($y,['original_roster_verified'=>false]))['action']==='REVIEW_ROSTER','missing original cannot close even with no extra');
$diag2=array_replace($diag,['reference'=>str_repeat('c',16),'enrollment_id'=>1]);
$r=CourseCancellationBatchExecutor::withPendingReviewDiagnostic([], $two,[['enrollment_id'=>1],['enrollment_id'=>2]],[1=>$diag2,2=>$diag]);
rosterCheck($r['developer_diagnostics']===[$diag2,$diag],'all pending diagnostics preserved');
$r=CourseCancellationBatchExecutor::withPendingReviewDiagnostic([],array_replace($two,['actor'=>'other']),[['enrollment_id'=>1],['enrollment_id'=>2]],[1=>$diag2,2=>$diag]);
rosterCheck($r===[],'multiple child diagnostics restricted');
