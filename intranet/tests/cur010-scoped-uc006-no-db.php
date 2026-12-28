<?php
declare(strict_types=1);
// Pure boundary contracts. No cancellation, DB, HMAC transport or payment.
require_once __DIR__.'/../app/EnrollmentCancellationWorkflow.php';
require_once __DIR__.'/../app/Cur010CommandDiagnostics.php';
require_once __DIR__.'/../../sif/src/Service/Cur010HmacEconomics.php';
require_once __DIR__.'/../../sif/src/Service/EnrollmentCancellationRouteAuthority.php';
use Prisma\Sif\Service\Cur010HmacEconomics as Owner;
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Authority;
function ck(bool $b,string $label):void {if(!$b) throw new RuntimeException($label);echo "PASS $label\n";}
$b=['operation_id'=>str_repeat('a',32),'event_uuid'=>'event','manifest_digest'=>'hash','edition_id'=>'2027:01:LOGO','child_key'=>'child','baixa_request'=>'CANCEL-'.str_repeat('b',32)];
$draft=['course_cancellation'=>array_reverse($b,true),'reason'=>'CURS ANUL·LAT','skip'=>true,'notices'=>['tutor_hash'=>null],'choice'=>'REVIEW','paid'=>16000];
$p=['request_id'=>$b['baixa_request'],'reason_code'=>'ADMIN_CANCELLATION'];
ck(Owner::ordinaryCommandBinding($b,$draft,'status',$p,'PREPARING','0'),'status original paid child');
ck(Owner::ordinaryCommandBinding($b,$draft,'preview',$p,'PREPARING','0'),'preview under exact scope');
ck(!Owner::ordinaryCommandBinding($b,$draft,'preview',array_replace($p,['request_id'=>'other']),'PREPARING','0'),'reject alternate request');
ck(!Owner::ordinaryCommandBinding($b,array_replace($draft,['course_cancellation'=>array_replace($b,['child_key'=>'other'])]),'status',$p,'PREPARING','0'),'reject alternate child');
ck(!Owner::ordinaryCommandBinding($b,$draft,'execute',$p,'APPLYING','0'),'paid cannot use generic execution');
$zero=array_replace($draft,['choice'=>'NO_PAYMENT','paid'=>0]);
$decision=['economic_action'=>'NO_RETURN','economic_reason'=>'Sense pagament ni fons atribuïts','fiscal_action'=>'NO_FISCAL_EFFECT','administrative_reason'=>'CURS ANUL·LAT'];
ck(Owner::ordinaryCommandBinding($b,$zero,'execute',$p+['decision'=>$decision],'APPLYING','0'),'exact zero decision only');
ck(!Owner::ordinaryCommandBinding($b,$zero,'execute',$p+['decision'=>array_replace($decision,['economic_action'=>'RETURN'])],'APPLYING','0'),'reject alternate economic action');
ck(Owner::ordinaryCommandBinding($b,$draft,'apply_operator_course',$p,'REVIEW','0'),'paid uses existing verified approval only');
ck(!Owner::ordinaryCommandBinding($b,$draft,'apply_operator_course',$p,'PREPARING','0'),'paid cannot skip review');
ck(!Owner::ordinaryCommandBinding($b,$draft,'academic',$p,'ACADEMIC','0'),'no academic ACK before WEB withdrawal');
ck(Owner::ordinaryCommandBinding($b,$draft,'academic',$p,'BLOCKING_PAY','X'),'academic ACK after verified WEB state');
ck(Owner::ordinaryCommandBinding($b,$draft,'link_preview',array_replace($p,['source_type'=>'CURS','reason_code'=>'ADMIN_INVALIDATION']),'REVIEW','0'),'same root link preview');
$link=array_replace($p,['source_type'=>'CURS','reason_code'=>'WITHDRAWAL']);
ck(!Owner::ordinaryCommandBinding($b,$draft,'link_block',$link,'REVIEW','0'),'no premature link block');
ck(Owner::ordinaryCommandBinding($b,$draft,'link_block',$link,'BLOCKING_PAY','X'),'only historic link after withdrawal');
ck(!Owner::ordinaryCommandBinding($b,$draft,'link_block',array_replace($link,['source_type'=>'USOC_ALUMNE']),'BLOCKING_PAY','X'),'reject specialist route');
ck(Owner::ordinaryCommandBinding($b,$draft,'communicate',$p+['suppress_student_notification'=>true,'intra_2008'=>['tutor_hash'=>null]],'BLOCKING_PAY','X'),'only suppressed child communication');
ck(!Owner::ordinaryCommandBinding($b,$draft,'communicate',$p+['suppress_student_notification'=>false,'intra_2008'=>['tutor_hash'=>null]],'BLOCKING_PAY','X'),'no duplicate individual mail');
$plan=['actor_id'=>'actor','accredited_by'=>'actor','grants'=>[['actor_id'=>'actor','manage'=>true,'decide'=>true]]];
ck(Authority::requiredRoutes($plan,true)===[['actor','/cursos/previ-inici-cursos/estat-cursos/'],['actor','/gestio/devolucions/']],'course ACL and actual FAC044 authority');
ck(Authority::requiredRoutes($plan)[0][1]==='/alumnes/mostrar-alumne/','individual authority unchanged');
EnrollmentCancellationWorkflow::assertScopedPayReply(['action'=>'status'],['_http_status'=>404,'error'=>'CUR010_UC006_CASE_NOT_FOUND']);
try {
    EnrollmentCancellationWorkflow::assertScopedPayReply(['action'=>'preview'],['_http_status'=>403,'error'=>'raw personal error','source'=>'manage.php:90']);
    throw new RuntimeException('unexpected acceptance');
} catch(Cur010Uc006PayFailure $e) {
    ck(Cur010CommandDiagnostics::classify($e)==='CUR010_UC006_PAY_ACL'&&Cur010CommandDiagnostics::source($e)==='manage.php:90'&&$e->payAction==='preview'&&$e->payHttp===403,'PAY action, source and HTTP without raw text');
}
try {EnrollmentCancellationWorkflow::assertScopedPayReply(['action'=>'status'],['_http_status'=>404,'error'=>'unknown']);throw new RuntimeException('unexpected missing');}
catch(Cur010Uc006PayFailure $e){ck($e->getMessage()==='CUR010_UC006_PAY_UNAVAILABLE','unrelated HTTP404 is not a missing case');}
$intra=__DIR__.'/../app/';
$pay=__DIR__.'/../../sif/';
ck(str_contains(file_get_contents($intra.'CourseStatusExecutionBridge.php'),'$owner->ordinaryCommandContext(...)'),'production owner supplies live lease context');
ck(str_contains(file_get_contents($intra.'Cur010IntranetEconomicPort.php'),"return ['scope'=>\$this->scope,'lease'=>\$this->lease];"),'scope and lease originate from owner, not browser');
ck(str_contains(file_get_contents($pay.'public/api/enrollment-cancellations/manage.php'),'->authorizeOrdinaryCommand($cur010Context,$payload)'),'PAY UC006 independently authorizes child');
ck(str_contains(file_get_contents($pay.'public/api/redsys/payment-link/block.php'),'->authorizeOrdinaryCommand($data[\'cur010_context\']'),'PAY link uses same owner');
ck(str_contains(file_get_contents($pay.'src/Service/Cur010HmacEconomics.php'),'EnrollmentCancellationWebApproval::matchesIntentDigest'),'PAY verifies persisted journal digest');
ck(str_contains(file_get_contents($pay.'public/api/enrollment-cancellations/manage.php'),"getenv('SIF_CANCELLATION_2008_PAID')!=='1'"),'existing paid gate untouched');
