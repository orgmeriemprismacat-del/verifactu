<?php
declare(strict_types=1);
require_once __DIR__.'/../app/CourseCancellationNoticeHandoff.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$source=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],'enrollments'=>[
['id'=>1,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false],
['id'=>2,'state'=>'X','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false]]];
$m=CourseCancellationBatchPlan::freeze('op-1','11111111-2222-3333-4444-555555555555','secretaria',$source);
$c=$m['children'][0];
$f=['manifest_digest'=>$m['digest'],'operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],
'owner_protocol_verified'=>true,'edition_fence'=>'VERIFIED','roster_verified'=>true,'edition_commit'=>'NOT_STARTED',
'notifications'=>'NOT_STARTED','future_editions_status'=>'SELECTED','children'=>[1=>$c+[
'pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED','reservation'=>'NO_CASE_VERIFIED']]];
$get=fn(array $f)=>CourseCancellationNoticeHandoff::describe($m,$f);
check($get($f)['event']===null,'before edition commit');
$f['edition_commit']='COMMITTED';$f['future_editions_status']='REVIEW';
check($get($f)['status']==='REVIEW_EDITION_SELECTOR','invalid selector not empty alternatives');
$f['future_editions_status']='SELECTED';
$r=$get($f);check($r['status']==='CANDIDATE_PREVIEW'&&!$r['delivery_enabled'],'preview only');
check(count($r['event']['children'])===1&&!$r['event']['children'][0]['academic_committed'],'missing notice evidence stays held');
$f['children'][1]['notice_evidence']=['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'child_key'=>$c['child_key'],'enrollment_id'=>1,
'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,'academic'=>['legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED','recipient_hash'=>str_repeat('a',64),'recipient_email'=>'fake@example.test']];
$r=$get($f);check($r['event']['children'][0]['academic_committed']&&$r['event']['children'][0]['individual_notice_excluded'],'committed notice evidence');
check(!isset($r['event']['children'][0]['academic']['recipient_email']),'no raw recipient');
$f['children'][1]['notice_evidence']['event_uuid']='another';
check(!$get($f)['event']['children'][0]['economic_snapshot_confirmed'],'wrong operation evidence held');
$f['children'][1]['notice_evidence']['event_uuid']=$m['event_uuid'];$f['notifications']='UNKNOWN';
$r=$get($f);
check($r['status']==='RECOVERY_LOOKUP_ONLY' && $r['event']===null && !$r['delivery_enabled'],'lost ACK lookup without new preview');
check($r['lookup']===array_intersect_key($m,array_flip(['operation_id','event_uuid','edition_id','digest'])),'lookup scoped to original manifest');
$f['future_editions_status']='REVIEW';
check($get($f)===$r,'changed selector cannot block lookup or regenerate alternatives');
$f['children'][1]['notice_evidence']['academic']['recipient_hash']=str_repeat('b',64);
check($get($f)===$r,'changed contact cannot regenerate intent during recovery');
$f['notifications']='STAGED';
check($get($f)===$r,'staged notice requires owner lookup, not enqueue');
$f['notifications']='ACKNOWLEDGED';
check($get($f)['event']===null,'confirmed notice never re-enqueued');
