<?php
declare(strict_types=1);
use Prisma\Sif\Service\CourseCancellationPendingDecision as Producer;
require dirname(__DIR__).'/src/autoload.php';
function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected CUR010 result'); }
function reject(Closure $f):void {try {$f();} catch (DomainException $e) {return;} throw new RuntimeException('Unsafe CUR010 handoff');}
$event='11111111-1111-4111-8111-111111111111';$uuid='22222222-2222-4222-8222-222222222222';
$academic='33333333-3333-4333-8333-333333333333';$edition='2026:12:TEST';$request='CANCEL-'.str_repeat('a',32);
$key='CUR010-'.hash('sha256','op:17');
$m=['operation_id'=>'op','event_uuid'=>$event,'actor'=>'editor','edition_id'=>$edition,
    'year'=>'2026','month'=>'12','course_code'=>'TEST','previous_state'=>'ACTIU','target_state'=>'ANUL·LAT',
    'reason'=>'CURS ANUL·LAT','children'=>[['enrollment_id'=>17,'original_state'=>'0','child_key'=>$key]]];
$m['digest']=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));
$a=['approved'=>true,'case_id'=>$uuid,'enrollment_id'=>17,'edition'=>$edition,'cancellation_event'=>$event,
    'released_cents'=>3500,'reuse'=>['case_id'=>$uuid,'baixa_event'=>$uuid,'version'=>1]];
$h=['manifest'=>$m,'child_key'=>$key,'baixa_request'=>$request,'uuid_academic_event'=>$academic,'approval'=>$a];
check(Producer::childRequest($h,$event,$edition,17,'editor')===$request);
reject(fn()=>Producer::childRequest($h,$event,$edition,18,'editor'));
reject(fn()=>Producer::childRequest($h,$event,$edition,17,'other'));
reject(fn()=>Producer::childRequest(array_replace($h,['child_key'=>'wrong']),$event,$edition,17,'editor'));
$d=['mode'=>'INTRA_2008','economic_action'=>'REVIEW','paid'=>3500];
$c=['REQUEST_ID'=>$request,'UUID_CASE'=>$uuid,'ENROLLMENT_ID'=>'17','ACTOR_ID'=>'editor','STATE'=>'ACADEMIC_APPLIED',
    'DECISION_HASH'=>hash('sha256',json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))];
$h['baixa_decision_hash']=$c['DECISION_HASH'];
$r=['reservation_id'=>$uuid,'academic'=>['result'=>'SUCCEEDED','legacy_status'=>'CANCELLED','uuid_academic_event'=>$academic]];
check(Producer::committedApproval($h,$c,$d,$r,17,'editor')===$a);
reject(fn()=>Producer::committedApproval($h,array_replace($c,['STATE'=>'ECONOMIC_FISCAL_APPLIED']),$d,$r,17,'editor'));
reject(fn()=>Producer::committedApproval($h,$c,array_replace($d,['paid'=>4000]),$r,17,'editor'));
reject(fn()=>Producer::committedApproval(array_replace($h,['baixa_decision_hash'=>str_repeat('f',64)]),$c,$d,$r,17,'editor'));
reject(fn()=>Producer::committedApproval($h,$c,$d,array_replace($r,['reservation_id'=>null]),17,'editor'));
reject(fn()=>Producer::committedApproval(array_replace($h,['approval'=>array_replace($a,['case_id'=>$event])]),$c,$d,$r,17,'editor'));
echo "PASS CUR010 committed child identity, canonical UC006 reuse and no inferred disposition\n";
