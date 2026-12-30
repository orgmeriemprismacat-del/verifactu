<?php
declare(strict_types=1);
// No DEV mutation, SMTP, PDO connection or financial operation.
require_once __DIR__.'/../app/CourseCancellationNoticeHandoff.php';
require_once __DIR__.'/../app/Cur010ActivationNoticeSnapshot.php';
require_once __DIR__.'/../app/UsocMoodleCourseWithdrawal.php';
require_once __DIR__.'/../app/MailSMTPComvive.php';
require_once __DIR__.'/../app/MailConfig.php';
require_once __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Service\CourseCancellationNoticeOutbox as Outbox;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(Closure $f,string $label):void {try{$f();}catch(DomainException|RuntimeException|InvalidArgumentException $e){check(true,$label);return;}check(false,$label);}

$tutor=['id'=>'T-1','name'=>'Tutor','surname'=>null,'corporate_email'=>'tutor@example.invalid','personal_email'=>'not-an-email'];
$src=['edition'=>['key'=>'2027:01:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],
    'enrollments'=>[],'notice_tutors'=>CourseCancellationNoticeHandoff::tutorScope([$tutor])];
foreach ([1,2,3] as $i) $src['enrollments'][]=['id'=>$i,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false];
$m=CourseCancellationBatchPlan::freeze(str_repeat('a',32),'11111111-2222-3333-4444-555555555555','secretaria',$src);
$f=['manifest_digest'=>$m['digest'],'operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'owner_protocol_verified'=>true,
    'edition_fence'=>'VERIFIED','roster_verified'=>true,'edition_commit'=>'COMMITTED','notifications'=>'NOT_STARTED','future_editions_status'=>'SELECTED','next_dates'=>[],'children'=>[]];
$s=array_intersect_key($m,array_flip(['operation_id','edition_id','year','month','course_code','previous_state','target_state']))+[
    'course_title'=>'Curs prova','month_text'=>'de gener','start_date_text'=>'l’11 de gener','start_date_label'=>'11 de gener','next_dates'=>[],
    'mail'=>['secretary'=>'secretary@example.invalid','secretary_name'=>'Secretaria','signature_name'=>'Secretaria','signature_department'=>'Secretaria',
        'archive'=>'resguard.secretaria@prisma.cat','support'=>'suport@prisma.cat','it'=>'suport.informatic@prisma.cat'],'students'=>[],'tutors'=>[$tutor]];
foreach($m['children'] as $c) {
    $id=$c['enrollment_id'];$email="student$id@example.invalid";
    $f['children'][$id]=$c+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED','reservation'=>'NO_CASE_VERIFIED',
        'notice_evidence'=>['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'child_key'=>$c['child_key'],'enrollment_id'=>$id,
            'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,'paid_cents'=>0,'payment_method_label'=>'',
            'academic'=>['legacy_status'=>'CANCELLED','moodle_status'=>'NOT_APPLICABLE','recipient_hash'=>hash('sha256',$email)]]];
    $s['students'][]=['id'=>(string)$id,'payment_enrollment_id'=>(string)$id,'name'=>'Alumne','surname'=>'','email'=>$email,'document'=>'TEST','phone'=>'','paid_cents'=>0,'payment_method_label'=>''];
}

use Prisma\Sif\Service\Cur010NoticeAudience as Audience;
$s['notice_v2']=true;
$child=$m['children'][0]['child_key'];
$s['payer_contacts']=[['child_key'=>$child,'email'=>'payer@example.invalid']];
$audience=['payers'=>[['child_key'=>$child,'recipient_hash'=>hash('sha256','payer@example.invalid')]],
    'omitted_personal'=>[$m['notice_tutors'][0]['id_hash']],'payer_review'=>0,'tutor_review'=>1];
$s['students'][0]['recipient_money_scope']='THIRD_PARTY_REVIEW';
$s['students'][0]['paid_cents']=null;
$f['children'][1]['notice_evidence']['recipient_money_scope']='THIRD_PARTY_REVIEW';
$f['children'][1]['notice_evidence']['paid_cents']=null;
$p=CourseCancellationNoticeHandoff::prepare($m,$f,$s);
check($p['held']===[] && count($p['messages'])===12,'all students and original tutor recipients plus payer and archive');
$student=array_values(array_filter($p['messages'],fn($x)=>$x['recipient_role']==='STUDENT'&&$x['cancellation_child_key']===$child))[0];
check(str_contains($student['html'],'Canviar-te a un altre curs')&&str_contains($student['html'],'Posposar la inscripció')
    &&str_contains($student['html'],'properes dates: a concretar')&&!str_contains($student['html'],'[PAY_ALUMNE]')
    &&!str_contains($student['html'],'<strong>Pagament:</strong>')&&!str_contains($student['html'],'25%'),'third-party original academic text and no financial details');
$s['next_dates']=$f['next_dates']=['20 de febrer'];
$p=CourseCancellationNoticeHandoff::prepare($m,$f,$s);
$student=array_values(array_filter($p['messages'],fn($x)=>$x['recipient_role']==='STUDENT'&&$x['cancellation_child_key']===$child))[0];
check(str_contains($student['html'],'20 de febrer')&&!str_contains($student['html'],'[PAY_ALUMNE]'),'original future-edition branch');
$payer=array_values(array_filter($p['messages'],fn($x)=>$x['template_code']==='ANUL·LAT_PAYER'));
check(count($payer)===2&&$payer[0]['html']===$payer[1]['html']&&!str_contains($payer[0]['html'],'TEST'),'payer notice and identical archive without student identity');
$plan=CourseCancellationNoticeHandoff::outboxPlan($m,$p);
check(Outbox::plan($m,$plan,$audience)===$plan,'corrected audience sealed by PAY');
reject(fn()=>Outbox::plan($m,$plan),'old seal cannot add payer messages');
$bad=array_values(array_filter($plan,fn($i)=>!($i['kind']==='PAYER'&&$i['role']==='ARCHIVE')));
reject(fn()=>Outbox::plan($m,$bad,$audience),'payer archive required');
$bad=$plan;foreach($bad as &$i)if($i['role']==='PAYER'){$i['recipient_hash']=hash('sha256','other@example.invalid');break;}unset($i);
reject(fn()=>Outbox::plan($m,$bad,$audience),'forged payer rejected');
$bad=$plan;foreach($bad as &$i)if($i['role']==='ARCHIVE'){$i['recipient_hash']=hash('sha256','resguard.secretaria@formacio.prisma.cat');break;}unset($i);
reject(fn()=>Outbox::plan($m,$bad,$audience),'old archive cannot enter corrected seal');
$bad=$audience;$bad['omitted_personal']=[];$bad['tutor_review']=0;
reject(fn()=>Outbox::plan($m,$plan,$bad),'missing personal tutor must be independently attested');
$auth=['STATUS'=>'ACTIVE','EMAIL'=>'payer@example.invalid','EMAIL_SHA256'=>hash('sha256','payer@example.invalid')];
check(Audience::select([$auth],[],[],true)===['emails'=>['payer@example.invalid'],'review'=>false],'explicit authorized payer');
check(Audience::select([array_replace($auth,['STATUS'=>'REVOKED'])],[['EMAIL'=>'old@example.invalid']],[],true)['review'],'revoked override never falls back to old payer');
check(Audience::select([],[],[['EMAIL'=>'group@example.invalid']],true)['emails']===['group@example.invalid'],'unique legacy group responsible or gift purchaser');
check(Audience::select([],[['EMAIL'=>'a@example.invalid'],['EMAIL'=>'b@example.invalid']],[],true)['review'],'ambiguous payer held in review');
check(Audience::select([],[],[],true)['review']&&!Audience::select([],[],[],false)['review'],'unverified required contact reviewed; optional absent is fine');
