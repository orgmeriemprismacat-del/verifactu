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
