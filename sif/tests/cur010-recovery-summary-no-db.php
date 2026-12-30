<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Manifest;
use Prisma\Sif\Service\CourseCancellationOperationSummary as Summary;
function checkRecoverySummary(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$c=['enrollment_id'=>1,'child_key'=>'child','commercial_owner'=>'USOC'];
$m=['operation_id'=>'root','event_uuid'=>'event','digest'=>'digest','edition_id'=>'2027:01:TEST','children'=>[$c]];
$p=['enrollment_id'=>1,'child_key'=>'child','reservation'=>'RESERVED','uuid_academic_event'=>'academic','baixa_decision_hash'=>'hash',
    'case_id'=>'11111111-2222-3333-4444-555555555555','released_cents'=>1500,'specialist_owner'=>'USOC',
    'specialist_cases'=>['ENTITY'=>['case_id'=>'11111111-2222-3333-4444-555555555555','cents'=>500,'kind'=>'DECISION_REQUIRED'],
        'STUDENT'=>['case_id'=>'22222222-3333-4444-5555-666666666666','cents'=>1000,'kind'=>'DECISION_REQUIRED']]];
$r=$c+['academic'=>'COMMITTED','fac044_evidence_ref'=>'ack']+array_intersect_key($p,array_flip(['reservation','uuid_academic_event','baixa_decision_hash']));
$projection=Manifest::terminalCaseProjection($c,$r,['uuid'=>'ack','proof'=>$p]);
checkRecoverySummary(count($projection['reservation_cases'])===2,'terminal multipart case receipt preserved');
checkRecoverySummary(Manifest::terminalCaseProjection($c,$r,['uuid'=>'other','proof'=>$p])===null,'foreign receipt rejected');
$f=['operation_id'=>'root','event_uuid'=>'event','manifest_digest'=>'digest','edition_commit'=>'NOT_STARTED','notifications'=>'NOT_STARTED',
    'original_web_states'=>[1=>'X'],'children'=>[]];
$summary=Summary::fromFacts($m,$f);
checkRecoverySummary($summary['academic']['web_states']['withdrawn']===1&&$summary['academic']['enrollments_withdrawn']===0&&$summary['academic']['moodle']['unverified']===1,'WEB X never proves journal or Moodle');
$f['children']=[1=>$r+$projection+['case_decisions'=>['ENTITY'=>true,'STUDENT'=>false],'notice_evidence'=>['operation_id'=>'root','event_uuid'=>'event','enrollment_id'=>1,'child_key'=>'child','academic'=>['moodle_status'=>'REVOKED']]]];
$summary=Summary::fromFacts($m,$f);
checkRecoverySummary($summary['money']['linked_cases']===2&&$summary['money']['initial_reserved_cents']===1500&&$summary['money']['pending_decision_cases']===1,'partition count, money and independent decisions');
checkRecoverySummary($summary['academic']['moodle']['revoked']===1&&$summary['academic']['moodle']['unverified']===0,'scoped Moodle receipt counted');
$f['children'][1]['notice_evidence']['event_uuid']='foreign';
checkRecoverySummary(Summary::fromFacts($m,$f)['academic']['moodle']['unverified']===1,'foreign Moodle evidence not counted');
$f['original_web_states']=[1=>0];
checkRecoverySummary(Summary::fromFacts($m,$f)['academic']['web_states']===null,'invalid state is not evidence');
