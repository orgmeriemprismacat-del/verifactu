<?php
declare(strict_types=1);
// Pure boundary contracts. No cancellation, DB, HMAC transport or payment.
require_once __DIR__.'/../app/EnrollmentCancellationWorkflow.php';
require_once __DIR__.'/../app/Cur010CommandDiagnostics.php';
require_once __DIR__.'/../app/SifInternalApiClient.php';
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

// Transport regression: the bulk link never uses the separate payment-link ACL.
// No HTTP or databases: assert real payload construction and the real allowlist.
$old=[];foreach(['SIF_ENV'=>'development','SIF_INTERNAL_API_KEY_ID'=>'test-key','SIF_INTERNAL_API_SECRET'=>'test-secret'] as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try {
    $context=['scope'=>['edition_id'=>'2027:01:TEST','request_id'=>str_repeat('c',32),'actor'=>'operator'],
        'lease'=>['server'=>'test-server','connection'=>'12']];
    $client=new class(devScope:'CUR010') extends SifInternalApiClient {
        public array $commands=[];
        public function manageEnrollmentCancellation(string $actorId,array $roles,array $payload):array {
            $this->commands[]=[$actorId,$roles,$payload];
            return [];
        }
    };
    $prop=new ReflectionProperty(SifInternalApiClient::class,'cur010CommandContext');
    $prop->setValue($client,static fn()=>$context);
    $client->previewOriginalCoursePaymentLink('operator',['1'],123,456);
    $client->blockOriginalCoursePaymentLink('operator',['1'],123,456,'WITHDRAWAL');
    $preview=['action'=>'link_preview','id_insc'=>123,'idpag'=>456,'source_type'=>'CURS','reason_code'=>'ADMIN_INVALIDATION'];
    $block=array_replace($preview,['action'=>'link_block','reason_code'=>'WITHDRAWAL']);
    ck($client->commands===[['operator',['1'],$preview],['operator',['1'],$block]],'CUR010 links exclusively use canonical UC006 request builder');
    ck(Owner::ordinaryLinkInput($preview,'operator')===['source_type'=>'CURS','source_id'=>'123','idpag'=>456,'reason_code'=>'ADMIN_INVALIDATION','actor_id'=>'operator'],'exact preview maps to existing link service');
    ck(Owner::ordinaryLinkInput($block,'operator')['reason_code']==='WITHDRAWAL','exact block maps to existing link service');
    $bad=[
        array_replace($preview,['id_insc'=>'123']),array_replace($preview,['idpag'=>0]),
        array_replace($preview,['source_type'=>'USOC_ALUMNE']),array_replace($preview,['reason_code'=>'WITHDRAWAL']),
        array_replace($block,['reason_code'=>'ADMIN_INVALIDATION']),$preview+['actor_id'=>'other'],
        $preview+['source_id'=>'999'],$preview+['request_id'=>'other'],
    ];
    foreach($bad as $n=>$payload){
        try {Owner::ordinaryLinkInput($payload,'operator');throw new LogicException('unexpected acceptance');}
        catch(DomainException $e){ck($e->getMessage()==='CUR010_CHILD_BINDING_UNVERIFIED','reject malformed link '.$n);}
    }
    $allow=new ReflectionMethod(SifInternalApiClient::class,'assertScopedRequest');
    $path='/api/enrollment-cancellations/manage.php';$url='https://pay-dev.prisma.cat'.$path;
    foreach([$preview,$block] as $payload){$allow->invoke($client,$url,$path,$payload+['cur010_context'=>$context]);ck(true,'canonical scoped '.$payload['action']);}
    $denied=[
        [$url,$path,$preview],[$url,$path,$preview+['cur010_context'=>null]],
        [$url,$path,array_replace($block,['reason_code'=>'COURSE_CHANGE'])+['cur010_context'=>$context]],
        ['https://pay-dev.prisma.cat/api/redsys/payment-link/block.php','/api/redsys/payment-link/block.php',
            ['action'=>'preview_original_course_link','source_type'=>'CURS','cur010_context'=>$context]],
        ['https://pay-pre.prisma.cat'.$path,$path,$block+['cur010_context'=>$context]],
    ];
    foreach($denied as $n=>[$target,$route,$payload]){
        try {$allow->invoke($client,$target,$route,$payload);throw new LogicException('unexpected transport acceptance');}
        catch(RuntimeException $e){ck($e->getCode()===403,'reject transport scope '.$n);}
    }
    $prop->setValue($client,null);
    try {$client->previewOriginalCoursePaymentLink('operator',['1'],123,456);throw new LogicException('unexpected contextless link');}
    catch(RuntimeException $e){ck($e->getMessage()==='CUR010_CHILD_BINDING_UNVERIFIED','no link fallback without original context');}
    $individual=SifInternalApiClient::forIndividualCancellation();
    $legacyPath='/api/redsys/payment-link/block.php';$legacyUrl='https://pay-dev.prisma.cat'.$legacyPath;
    try {$allow->invoke($individual,$legacyUrl,$legacyPath,['action'=>'preview_original_course_link','source_type'=>'CURS']);throw new LogicException('unexpected legacy route');}
    catch(RuntimeException $e){ck($e->getCode()===403,'individual link cannot fall back to admin transport');}
    try {$allow->invoke($individual,$url,$path,$preview+['cur010_context'=>$context]);throw new LogicException('unexpected individual scope');}
    catch(RuntimeException $e){ck($e->getCode()===403,'individual cannot use CUR010 link commands');}
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
$endpoint=file_get_contents($pay.'public/api/enrollment-cancellations/manage.php');
ck(strpos($endpoint,'->assertCourseStateAllowed($intraScope')<strpos($endpoint,'->ordinaryLinkCommand($cur010Context,$payload)'),'HMAC route rechecks live course ACL before link service');
ck(str_contains($endpoint,"throw SifException::forbidden('CUR010_CHILD_BINDING_UNVERIFIED');"),'unscoped link action fails closed');
$source=file_get_contents($pay.'src/Service/Cur010HmacEconomics.php');
ck(strpos($source,'$this->authorizeOrdinaryCommand($context,$payload);')<strpos($source,'$service=new PaymentLinkSourceBlockService();'),'root, marker, lease and journal verified before link service');
ck(str_contains($source,'?$service->preview($this->sif,$this->web,$input)')&&str_contains($source,':$service->block($this->sif,$this->web,$input)'),'reuse unchanged canonical link service for read and block');
