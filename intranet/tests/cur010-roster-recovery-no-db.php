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
