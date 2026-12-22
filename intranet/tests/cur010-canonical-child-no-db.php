<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetCancellationCommand.php';
require __DIR__.'/../app/CourseCancellationBatchExecutor.php';
require __DIR__.'/../../sif/src/Service/EnrollmentCancellationWebApproval.php';
require __DIR__.'/../../sif/src/Repository/EditionCancellationManifestRepository.php';
use Prisma\Sif\Service\EnrollmentCancellationWebApproval as Approval;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Root;
$count=0;
$check=static function(bool $ok)use(&$count):void {if (!$ok) throw new RuntimeException('FAIL assertion '.($count+1));$count++;};
$reject=static function(Closure $f)use($check):void {try {$f();} catch (RuntimeException|DomainException $e) {$check(true);return;} $check(false);};
$op=str_repeat('a',32);$actor='secretaria';
$source=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],
    'tutors'=>[],'future_editions'=>[],'enrollments'=>[
        ['id'=>1,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false]]];
$m=CourseCancellationBatchPlan::freeze($op,'11111111-2222-3333-4444-555555555555',$actor,$source);
$h=['manifest'=>$m,'child_key'=>$m['children'][0]['child_key'],'baixa_request'=>Root::childRequests($m)[1]];
$b=IntranetCancellationCommand::batchBinding($h,1,$actor);
$check($b['baixa_request']===$h['baixa_request'] && $b['manifest_digest']===$m['digest']);
$reject(fn()=>IntranetCancellationCommand::batchBinding($h,1,'other'));
$reject(fn()=>IntranetCancellationCommand::batchBinding($h,2,$actor));
$reject(fn()=>IntranetCancellationCommand::batchBinding(['baixa_request'=>'wrong']+$h,1,$actor));
$bad=$h;$bad['manifest']['edition_id']='2026:12:OTHER';
$reject(fn()=>IntranetCancellationCommand::batchBinding($bad,1,$actor));
$sort=static function(array $a)use(&$sort):array {ksort($a);foreach ($a as &$v) if (is_array($v)) $v=$sort($v);return $a;};
$i=['reason'=>'CURS ANUL·LAT','notes'=>'','skip'=>true,'choice'=>'REVIEW','paid'=>9000,'refund'=>0,'keep'=>0,'hold'=>9000,
    'notices'=>['tutor_hash'=>null],'mail'=>['student_hash'=>str_repeat('c',64),'author'=>'QA','department'=>'Secretaria',
        'course'=>['TITOL'=>'Prova','DATAI'=>'2026-12-30'],'more'=>false],'course_cancellation'=>$b];
$d=hash('sha256',json_encode($i,JSON_THROW_ON_ERROR));$stored=$sort($i);
$check(IntranetCancellationCommand::restoreIntent($stored,$d)===$i);
$check(Approval::matchesIntentDigest($stored,$d));
$job=['request_id'=>$b['baixa_request'],'input_hash'=>$d,'decision_json'=>json_encode($stored,JSON_THROW_ON_ERROR),'phase'=>'COMPLETE'];
IntranetCancellationCommand::assertBatchJob($job,$b);$check(true);
$reject(fn()=>IntranetCancellationCommand::assertBatchJob($job,null));
$reject(fn()=>IntranetCancellationCommand::assertBatchJob($job,['edition_id'=>'2026:12:OTHER']+$b));
$reject(fn()=>IntranetCancellationCommand::assertBatchJob(['request_id'=>'different']+$job,$b));
$ordinary=$i;unset($ordinary['course_cancellation']);
$ordinaryJob=['request_id'=>'original','input_hash'=>hash('sha256',json_encode($ordinary,JSON_THROW_ON_ERROR)),
    'decision_json'=>json_encode($ordinary,JSON_THROW_ON_ERROR)];
IntranetCancellationCommand::assertBatchJob($ordinaryJob,null);$check(true);
$reject(fn()=>IntranetCancellationCommand::assertBatchJob($ordinaryJob,$b));
$bad=$i;$bad['notices']['tutor_hash']=str_repeat('a',64);
$badHash=hash('sha256',json_encode($bad,JSON_THROW_ON_ERROR));
$reject(fn()=>IntranetCancellationCommand::restoreIntent($bad,$badHash));
$check(!Approval::matchesIntentDigest($bad,$badHash));
$f=['manifest_digest'=>$m['digest'],'event_uuid'=>$m['event_uuid'],'operation_id'=>$m['operation_id'],
    'owner_protocol_verified'=>true,'edition_fence'=>'VERIFIED','roster_verified'=>true,
    'children'=>[1=>$m['children'][0]+['pay'=>'VERIFIED','handoff'=>'NOT_STARTED','academic'=>'NOT_STARTED','reservation'=>'NOT_STARTED']],
    'edition_commit'=>'NOT_STARTED','notifications'=>'NOT_STARTED'];
$calls=[];$phase='REVIEW';
$baixa=static function(string $a,?string $t)use(&$calls,&$phase):array {$calls[]=[$a,$t];return ['phase'=>$phase,'ticket'=>str_repeat('b',64)];};
$fac=static function()use(&$calls):array {$calls[]=['FAC044'];return [];};
$step=static function()use($m,&$f,$baixa,$fac):bool {return CourseCancellationBatchExecutor::canonicalChildStep($m,CourseCancellationBatchPlan::next($m,$f)['pending'][0],$f,$baixa,$fac);};
$check($step() && $calls===[['prepare',null]]);
$calls=[];$f['children'][1]['handoff']='UNKNOWN';
$check($step() && $calls===[['resume',null]]);
$calls=[];$f['children'][1]['handoff']='VERIFIED';
$check($step() && $calls===[['resume',null]]);
$calls=[];$phase='READY';
$check($step() && $calls===[['resume',null],['confirm',str_repeat('b',64)]]);
$calls=[];$f['children'][1]['academic']='COMMITTED';
$check($step() && $calls===[['FAC044']]);
$calls=[];$f['edition_fence']='UNKNOWN';
$reject(fn()=>CourseCancellationBatchExecutor::canonicalChildStep($m,['action'=>'OWNER_RECONCILE_CHILD','enrollment_id'=>1],$f,$baixa,$fac));
$check($calls===[]);
echo "PASS canonical UC006/FAC044 composition ($count checks; no DB)\n";
require_once __DIR__.'/../app/CourseCancellationChildFacts.php';
$intent=$i;$intent['choice']='NO_PAYMENT';$intent['paid']=0;$intent['hold']=0;
$email='fixture@example.invalid';$intent['mail']['student_hash']=hash('sha256',$email);
$d=hash('sha256',json_encode($intent,JSON_THROW_ON_ERROR));
$job=['phase'=>'COMPLETE','request_id'=>$b['baixa_request'],'input_hash'=>$d,'source_hash'=>str_repeat('c',64),'actor'=>$actor,'enrollment_id'=>1];
$row=['ID'=>1,'ANY'=>'2026','MES'=>'12','CURS'=>'ABC','Grup'=>'','usuari'=>'fixture','CORREU'=>$email,'IDPAG'=>17,
    'state'=>'X','PERENNE'=>'X','MOTIU_BAIXA'=>'CURS ANUL·LAT','DATA_BAIXA'=>'2026-12-22','PAGAMENT'=>'0.00',
    'FACTURA_RELACIONADA'=>'','FRACCIONAT'=>'0','FRACCIO'=>'0','paid_at'=>'','QUI_BAIXA'=>$actor];
$identity=array_intersect_key($row,array_flip(['ID','ANY','MES','CURS','Grup','usuari','CORREU']))+['original_idpag'=>17];
$row['OBSERVACIONS']='[SIF_UC006:'.hash('sha256',json_encode([$b['baixa_request'],$actor,$intent['reason'],$identity],JSON_THROW_ON_ERROR)).':00]';
$snap=['enrollment_id'=>1,'invoice_count'=>0,'related_invoice_count'=>0,'fiscal_status'=>'NO_ISSUED_INVOICE',
    'fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK','fund_attribution_review_required'=>false,'invoice_before_payment_detected'=>false,
    'available_funds'=>'0.00','net_paid_allocated'=>'0.00'];
$decision=['economic_action'=>'NO_RETURN','fiscal_action'=>'NO_FISCAL_EFFECT','administrative_reason'=>'CURS ANUL·LAT',
    'requires_review'=>false,'refund_confirmed'=>false,'return_amount'=>'0.00','credit_amount'=>'0.00','compensation_amount'=>'0.00','non_return_amount'=>'0.00'];
$case=['REQUEST_ID'=>$b['baixa_request'],'ENROLLMENT_ID'=>1,'ACTOR_ID'=>$actor,'STATE'=>'COMPLETED','SNAPSHOT_JSON'=>json_encode($snap)];
$result=['uuid_operational_event'=>'economic-fixture','academic'=>['uuid_academic_event'=>'academic-fixture','legacy_status'=>'CANCELLED',
    'moodle_status'=>'REVOKED','recipient_hash'=>hash('sha256',$email)],'communication'=>['status'=>'SUPPRESSED']];
$verified=$h+['case'=>$case,'decision'=>$decision,'result'=>$result,'baixa_decision_hash'=>str_repeat('d',64),
    'uuid_academic_event'=>'academic-fixture','individual_notice_excluded'=>true];
$progress=['job'=>$job,'row'=>$row,'intent'=>$intent];
$ack=['uuid'=>'fac044-fixture','proof'=>['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],'enrollment_id'=>1,
    'child_key'=>$b['child_key'],'baixa_request'=>$b['baixa_request'],'baixa_decision_hash'=>$verified['baixa_decision_hash'],
    'uuid_academic_event'=>$verified['uuid_academic_event'],'reservation'=>'NO_CASE_VERIFIED','case_id'=>null,'released_cents'=>0]];
$project=static fn(array $v,?array $a,array $p)=>CourseCancellationChildFacts::committed($m,$m['children'][0],$v,$a,$p,'');
$r=$project($verified,null,$progress);
$check($r['academic']==='COMMITTED' && $r['reservation']==='UNKNOWN' && !isset($r['terminal_evidence']));
$r=$project($verified,$ack,$progress);
$check($r['terminal_evidence']['fac044_evidence_ref']==='fac044-fixture' && $r['notice_evidence']['economic_snapshot_confirmed']===true);
$bad=$progress;$bad['row']['OBSERVACIONS']='X';
$reject(fn()=>$project($verified,$ack,$bad));
$bad=$progress;$bad['job']['phase']='ACADEMIC';
$reject(fn()=>$project($verified,$ack,$bad));
$bad=$verified;$bad['result']['communication']['status']='PENDING';
$reject(fn()=>$project($bad,$ack,$progress));
$bad=$verified;$bad['result']['academic']['recipient_hash']=str_repeat('e',64);
$reject(fn()=>$project($bad,$ack,$progress));
$bad=$ack;$bad['proof']['baixa_decision_hash']=str_repeat('f',64);
$reject(fn()=>$project($verified,$bad,$progress));
$bad=$ack;$bad['proof']['released_cents']=123;
$reject(fn()=>$project($verified,$bad,$progress));
echo "PASS CUR010 canonical committed child projection ($count total checks; no DB)\n";

$before=$row;$before['state']='0';$preJob=$job;$preJob['phase']='PREPARING';
$preStatus=['_http_status'=>200,'ok'=>true,'case'=>['request_id'=>$b['baixa_request'],'enrollment_id'=>1,'state'=>'DECISION_REQUIRED','snapshot'=>$snap]];
$check(IntranetCancellationCommand::recoveredPreparationPhase($preStatus,$preJob,$before,$intent,true)==='READY');
$check(IntranetCancellationCommand::recoveredPreparationPhase($preStatus,$preJob,$before,$intent,false)==='REVIEW');
$bad=$preStatus;$bad['case']['state']='ECONOMIC_FISCAL_APPLIED';
$reject(fn()=>IntranetCancellationCommand::recoveredPreparationPhase($bad,$preJob,$before,$intent,true));
$bad=$preStatus;$bad['_http_status']=503;
$reject(fn()=>IntranetCancellationCommand::recoveredPreparationPhase($bad,$preJob,$before,$intent,true));
echo "PASS CUR010 recovery of existing preparation ($count total checks; no DB)\n";
