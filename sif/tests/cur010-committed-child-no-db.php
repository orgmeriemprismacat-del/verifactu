<?php
declare(strict_types=1);
require_once __DIR__.'/../src/autoload.php';
require_once __DIR__.'/../src/Service/CourseCancellationPendingDecision.php';
require_once __DIR__.'/../src/Service/EnrollmentCancellationDecisionValidator.php';
require_once __DIR__.'/../src/Service/CourseReceiptOwnershipJournal.php';
use Prisma\Sif\Service\CourseCancellationPendingDecision as Child;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator as Validator;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function rejects(Closure $f):bool {try{$f();}catch(DomainException){return true;}return false;}
function digest(array $d):string{return hash('sha256',json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));}
$h=str_repeat('a',64);
$d=['release_hash'=>$h,'authority_hash'=>$h,'mode'=>'INTRA_2008','administrative_reason'=>'CURS ANUL·LAT',
    'economic_action'=>'REVIEW','paid'=>5000,'refund'=>0,'keep'=>0,'hold'=>5000,'skip'=>true,'tutor_hash'=>null,
    'input_hash'=>$h,'source_hash'=>$h,'parts_hash'=>$h,'fiscal_action'=>'RECTIFICATION_COMPLETED',
    'classification_event_uuid'=>'class','uuid_original'=>'original','uuid_rectifying_invoice'=>'rectifying',
    'accredited_by'=>'operator','fiscal_coverage'=>[['original','rectifying','class'],['second','second-r','second-c']],
    'rectification_amounts'=>[['original',2000],['second',3000]]];
$shuffled=array_reverse($d,true);
check(Child::restoreDecision($shuffled,digest($d))===$d,'stored MySQL reordered transitional decision restores canonical hash');
check(rejects(fn()=>Child::restoreDecision(array_replace($shuffled,['hold'=>4999]),digest($d))),'changed amount rejected');
check(rejects(fn()=>Child::restoreDecision($shuffled+['unknown'=>'value'],digest($d))),'unknown extension rejected');
$bad=$shuffled;$bad['fiscal_coverage']=array_reverse($bad['fiscal_coverage']);
check(rejects(fn()=>Child::restoreDecision($bad,digest($d))),'nested causal list order cannot change');
$zero=['enrollment_id'=>42,'invoice_count'=>0,'related_invoice_count'=>0,'fiscal_status'=>'NO_ISSUED_INVOICE',
    'fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK','fund_attribution_review_required'=>false,
    'invoice_before_payment_detected'=>false,'available_funds'=>'0.00','net_paid_allocated'=>'0.00'];
$z=(new Validator())->validate($zero,['economic_action'=>'NO_RETURN','economic_reason'=>'Sense pagament ni fons atribuïts',
    'fiscal_action'=>'NO_FISCAL_EFFECT','administrative_reason'=>'CURS ANUL·LAT']);
$request='CANCEL-'.str_repeat('b',32);
$event='11111111-2222-4333-8444-555555555555';
$academic=['uuid_academic_event'=>$event,'legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED','access_state_after'=>'REVOKED'];
$case=['REQUEST_ID'=>$request,'ENROLLMENT_ID'=>42,'ACTOR_ID'=>'operator','REASON_CODE'=>'ADMIN_CANCELLATION',
    'STATE'=>'COMPLETED','DECISION_HASH'=>digest($z)];
$result=['economic'=>[],'fund_reconciliation'=>null,'remaining_enrollment_funds'=>'0.00',
    'fiscal'=>['status'=>'RESOLVED','action'=>'NO_FISCAL_EFFECT','classification_event_uuid'=>null,'uuid_rectifying_invoice'=>null],
    'can_apply_academic'=>true,'communication'=>['status'=>'SUPPRESSED'],'uuid_operational_event'=>$event,'academic'=>$academic];
check(Child::ordinaryZeroMatches($case,$zero,array_reverse($z,true),$z,$result,42),'ordinary zero/no invoice UC006 accepted without fabricated V5 reservation');
check(!Child::ordinaryZeroMatches($case,array_replace($zero,['invoice_count'=>1]),$z,$z,$result,42),'zero with invoice held for fiscal evidence');
check(!Child::ordinaryZeroMatches($case,$zero,$z,$z,array_replace($result,['communication'=>['status'=>'QUEUED']]),42),'individual notice not suppressed');
check(!Child::ordinaryZeroMatches($case,$zero,$z,$z,$result+['reservation_id'=>null],42),'ordinary decision not converted to fabricated V5 result');
$row=['UUID_EVENT'=>$event,'ENROLLMENT_KEY'=>'42','ACTION'=>'CANCELLATION_APPLIED','RESULT'=>'SUCCEEDED',
    'ACADEMIC_STATE_AFTER'=>'CANCELLED','ACCESS_STATE_AFTER'=>'REVOKED','ECONOMIC_STATE_SNAPSHOT'=>'CANCELLATION_RESOLVED',
    'RULE_VERSION'=>'UC095-CANCELLATION-V1','ACTOR_TYPE'=>'INTERNAL_USER','ACTOR_ID'=>'operator',
    'CORRELATION_ID'=>'CANCELLATION|'.$request,'REASON_CODE'=>'ADMIN_CANCELLATION',
    'METADATA_JSON'=>json_encode(['legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED'])];
check(Child::academicEventMatches($row,$case,$academic),'canonical academic event exact');
foreach (['ENROLLMENT_KEY'=>'43','ACTOR_ID'=>'other','CORRELATION_ID'=>'foreign','RESULT'=>'REVIEW_REQUIRED','ACCESS_STATE_AFTER'=>'UNKNOWN_REQUIRES_REVIEW'] as $key=>$value)
    check(!Child::academicEventMatches(array_replace($row,[$key=>$value]),$case,$academic),'reject mismatched '.$key);

$case['UUID_CASE']='22222222-2222-4333-8444-555555555555';
$case['COMPLETED_AT']='2026-12-25 01:02:03.123456';
$case['SNAPSHOT_JSON']=json_encode($zero,JSON_THROW_ON_ERROR);
$case['DECISION_JSON']=json_encode($z,JSON_THROW_ON_ERROR);
$result['academic']['result']='SUCCEEDED';
$operation='test-operation';$key='CUR010-'.hash('sha256',$operation.':42');
$manifest=['event_uuid'=>$event,'edition_id'=>'2027:01:ACO','actor'=>'operator',
    'reason'=>'CURS ANUL·LAT','target_state'=>'ANUL·LAT','operation_id'=>$operation,
    'children'=>[['enrollment_id'=>42,'original_state'=>'0','child_key'=>$key]]];
$manifest['digest']=hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR));
$committed=['manifest'=>$manifest,'child_key'=>$key,'baixa_request'=>$request,
    'baixa_decision_hash'=>$case['DECISION_HASH'],'uuid_academic_event'=>$event,
    'case'=>$case,'decision'=>$z,'result'=>$result,'individual_notice_excluded'=>true];
$native=Prisma\Sif\Service\NativeCourseCancellationProjectionOwner::class;
$owner=Prisma\Sif\Service\SharedTransitionalProjectionFence::fromPrivateConfiguration(
    ['legacy_db'=>['user'=>'reader']],['web_writer'=>['dsn'=>'mysql:dbname=web_dev','user'=>'writer','password'=>'fake-test'],
    'all_channel_coverage'=>static fn()=>false]);
check($owner instanceof Prisma\Sif\Service\PendingRefundCourseCancellationHandoffProvider,'standard FAC044 owner exposes native CUR010 handoff');
$handoff=$native::zeroHandoff($committed,$event,'2027:01:ACO',42,'operator');
check($handoff['approval']['released_cents']===0 && $handoff['approval']['lots']===[]
    && $handoff['approval']['grants']===[] && $handoff['approval']['fiscal_status']==='NOT_REQUIRED'
    && $handoff['approval']['cancellation_date']==='2026-12-25','native handoff only verifies original zero disposition');
check(rejects(fn()=>$native::zeroHandoff($committed,$event,'2027:01:ACO',42,'other')),'foreign actor rejected');
check(rejects(fn()=>$native::zeroHandoff(array_replace($committed,['decision'=>$d]),$event,'2027:01:ACO',42,'operator')),'paid specialist requires independent approval');
check(rejects(fn()=>$native::zeroHandoff(array_replace($committed,['case'=>array_replace($case,['SNAPSHOT_JSON'=>json_encode(array_replace($zero,['invoice_count'=>1]))])]),$event,'2027:01:ACO',42,'operator')),'invoice evidence rejected');
check(rejects(fn()=>$native::zeroHandoff(array_replace($committed,['individual_notice_excluded'=>false]),$event,'2027:01:ACO',42,'operator')),'individual notification not excluded rejected');

$lot='33333333-2222-4333-8444-555555555555';
$paidDecision=array_replace($d,['parts_hash'=>hash('sha256',json_encode([$lot=>5000],JSON_THROW_ON_ERROR))]);
$paidCase=array_replace($case,['DECISION_HASH'=>digest($paidDecision)]);
$paidResult=array_replace($result,['reservation_id'=>$case['UUID_CASE'],'refund_confirmed'=>false]);
$paidCommitted=array_replace($committed,['case'=>$paidCase,'decision'=>$paidDecision,'result'=>$paidResult,'baixa_decision_hash'=>$paidCase['DECISION_HASH']]);
$display=['reference'=>$request,'origin'=>'Baixa','enrollment_ids'=>[42],
    'course_code'=>'ACO','invoices'=>[],'charges'=>[]];
$original=['case_id'=>$case['UUID_CASE'],'origin_key'=>hash('sha256','BAIXA:42:'.$case['UUID_CASE'],true),
    'version'=>'1','state'=>'DECISION_REQUIRED','requested_cents'=>'5000','reserved_cents'=>'5000','confirmed_cents'=>'0',
    'display_json'=>json_encode($display,JSON_THROW_ON_ERROR)];
$lots=[['enrollment_id'=>'42','lot_uuid'=>$lot,'reserved_cents'=>'5000']];
$initial=['version'=>'1','actor_id'=>'operator','action_name'=>'decision'];
$reservation=Prisma\Sif\Service\NativeCourseCancellationReservation::class;
$build=static fn(array $c,array $r,array $l,?array $link=null,array $settlements=[])=>$reservation::build(
    $c,$event,'2027:01:ACO',42,'operator',$r,$l,$initial,$link,$settlements);
$a=$build($paidCommitted,$original,$lots);
check($a['approval']['case_id']===$case['UUID_CASE'] && $a['approval']['released_cents']===5000
    && $a['approval']['reuse']['version']===1 && $a['approval']['lots'][$lot]['cents']===5000,
    'reuse same originally authorized reservation and exact lot');
$link=['version'=>'2','actor_id'=>'operator','allocation_json'=>json_encode(['schema'=>'FAC044_CANCELLATION_LINK_V1',
    'origin'=>hash('sha256',Child::originKey('2027:01:ACO',42,$event)),'proof'=>str_repeat('f',64)])];
check($build($paidCommitted,array_replace($original,['version'=>'2']),$lots,$link)===$a,
    'post-link input stable across original receiver mutation');
check(rejects(fn()=>$build($paidCommitted,array_replace($original,['origin_key'=>'wrong']),$lots)),'foreign origin rejected');
check(rejects(fn()=>$build($paidCommitted,$original,[array_replace($lots[0],['lot_uuid'=>$event])])),'swapped original lot rejected');
check(rejects(fn()=>$build($paidCommitted,$original,[array_replace($lots[0],['enrollment_id'=>'43'])])),'foreign enrollment lot rejected');
check(rejects(fn()=>$build($paidCommitted,array_replace($original,['version'=>'2']),$lots,array_replace($link,['actor_id'=>'other']))),'foreign link rejected');
$settled=array_replace($original,['version'=>'3','state'=>'PARTIAL','confirmed_cents'=>'1000','reserved_cents'=>'4000']);
$partial=$build($paidCommitted,$settled,[array_replace($lots[0],['reserved_cents'=>'4000'])],null,[str_repeat('c',64)]);
check($partial['approval']['released_cents']===4000 && $partial['approval']['reuse']['settlements']===[str_repeat('c',64)]
    && $partial['approval']['reuse']['original_reservation']['decision_hash']===$paidCase['DECISION_HASH'],
    'partial residual carries exact settlement and original decision for receiver verification');
check(rejects(fn()=>$build($paidCommitted,$settled,[array_replace($lots[0],['reserved_cents'=>'4000'])])),'missing settlement rejected');

$Cases=Prisma\Sif\Service\PendingRefundCases::class;
$reason='Acord acreditat: RET-1 · Justificació: acord comprovat';
$scope=$Cases::retentionScope($case['UUID_CASE'],1,'operator','split',$reason,42,[$lot=>5000],[$lot=>3000]);
$allocation=$Cases::splitDecisionEvidence($lots,[3000],5000);
$sealed=$Cases::sealRetentionAllocation($scope,$allocation);
$split=['version'=>'2','actor_id'=>'operator','action_name'=>'split','reason'=>$reason.' · Retorn: 30.00 EUR · Conservat: 20.00 EUR',
    'allocation_json'=>json_encode($sealed,JSON_THROW_ON_ERROR)];
$splitRow=array_replace($original,['version'=>'2','state'=>'AUTHORIZED','reserved_cents'=>'3000','authorized_cents'=>'3000']);
$splitLots=[array_replace($lots[0],['reserved_cents'=>'3000'])];
$splitBuild=static fn(array $r,array $l,array $e,?array $link=null,array $settlements=[])=>$reservation::build(
    $paidCommitted,$event,'2027:01:ACO',42,'operator',$r,$l,$initial,$link,$settlements,$e);
$splitApproval=$splitBuild($splitRow,$splitLots,$split);
check($splitApproval['approval']['released_cents']===3000 && $splitApproval['approval']['reuse']['split_version']===2,
    'reuse sealed authorized slice, not retained funds');
check($splitBuild(array_replace($splitRow,['version'=>'3']),$splitLots,$split,array_replace($link,['version'=>'3']))===$splitApproval,
    'sealed split replay stable after link');
check(rejects(fn()=>$splitBuild($splitRow,$splitLots,array_replace($split,['allocation_json'=>json_encode($allocation)]))),'unsealed split rejected');
check(rejects(fn()=>$splitBuild($splitRow,[array_replace($splitLots[0],['lot_uuid'=>$event])],$split)),'different lot rejected');
check(rejects(fn()=>$splitBuild($splitRow,$splitLots,array_replace($split,['actor_id'=>'other']))),'forged event rejected');
check($splitBuild(array_replace($splitRow,['version'=>'3','state'=>'PARTIAL','reserved_cents'=>'2000','confirmed_cents'=>'1000']),
    [array_replace($splitLots[0],['reserved_cents'=>'2000'])],$split,null,[str_repeat('c',64)])['approval']['released_cents']===2000,
    'sealed split with exact prior settlement reference');
echo "PASS CUR010 sealed reservation split adapter (synthetic)\n";
