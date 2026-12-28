<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/app/SifInternalApiClient.php';
// Synthetic configuration only. No signed request or network access.
$vars=['SIF_ENV'=>'development','SIF_INTERNAL_API_KEY_ID'=>'test-key','SIF_INTERNAL_API_SECRET'=>'test-secret',
    'SIF_INTERNAL_API_URL'=>'https://pay-dev.prisma.cat/api/factures/query.php',
    'SIF_INTERNAL_QUERY_API_URL'=>'','SIF_INTERNAL_API_SIGNED_PATH'=>'/api/factures/query.php',
    'SIF_STUDENT_ECONOMIC_API_URL'=>'','SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH'=>'/api/students/economics.php',
    'SIF_COURSE_CHANGE_MANAGE_API_URL'=>'http://unrelated.invalid/',
    'SIF_INVOICE_ISSUE_API_URL'=>'http://unrelated.invalid/'];
foreach ($vars as $k=>$v) putenv($k.'='.$v);
$guard=new ReflectionMethod(SifInternalApiClient::class,'assertScopedRequest');
$read=SifInternalApiClient::forStudentConsultation();
$read->assertDevStudentEconomicsTransport();
$root='https://pay-dev.prisma.cat';
$path='/api/students/economics.php';
$guard->invoke($read,$root.$path,$path,['id_insc'=>42]);
$guard->invoke($read,$root.$path,$path,['action'=>'student_consultation_summary','id_insc'=>42]);
$guard->invoke($read,$root.$path,$path,['action'=>'student_consultation_payment_method_search','method'=>'TPV','after'=>0,'enrollment_ids'=>[42]]);
$guard->invoke($read,$root.$path,$path,['action'=>'direct_charge_methods']);
$guard->invoke($read,$root.$path,$path,['action'=>'selected_enrollment_documents','id_insc'=>42]);
$guard->invoke($read,$root.$path,$path,['action'=>'student_consultation_documents','id_insc'=>42]);
$guard->invoke($read,$root.$path,$path,['action'=>'student_consultation_balances','ids'=>[42,43],'dni'=>'TEST']);
$guard->invoke($read,$root.$path,$path,['action'=>'novice_promotion_summary','id_insc'=>42,'dni'=>'TEST-A']);
$reject=static function(callable $fn):void {
    try { $fn(); } catch (RuntimeException $e) { if (in_array($e->getCode(),[403,503],true)) return; throw $e; }
    throw new LogicException('Invalid scoped operation allowed');
};
$reject(fn()=>$guard->invoke($read,$root.$path,$path,['action'=>'manual_invoice_discovery_access']));
$reject(fn()=>$guard->invoke($read,'https://pay.prisma.cat'.$path,$path,['action'=>'novice_promotion_summary','id_insc'=>42,'dni'=>'TEST-A']));
$reject(fn()=>$guard->invoke($read,$root.'/api/factures/issue.php','/api/factures/issue.php',[]));
$payer=SifInternalApiClient::forStudentConsultation('PAYER');
$guard->invoke($payer,$root.'/api/payment-access/contact.php','/api/payment-access/contact.php',['action'=>'READ']);
$reject(fn()=>$guard->invoke($payer,$root.$path,$path,['id_insc'=>42]));
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-dev.prisma.cat/api/students/economics.php');
putenv('SIF_INTERNAL_API_URL=https://unrelated.invalid/path');
SifInternalApiClient::forStudentConsultation()->assertDevStudentEconomicsTransport();
$reject(fn()=>SifInternalApiClient::forStudentConsultation('PAYER'));
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-dev.prisma.cat/api/students/economics.php?x=1');
$reject(fn()=>SifInternalApiClient::forStudentConsultation());
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-dev.prisma.cat/api/students/economics.php');
putenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH=/api/factures/issue.php');
$reject(fn()=>SifInternalApiClient::forStudentConsultation());
$promotionFile=file_get_contents(dirname(__DIR__).'/app/ajax/alumnes/mostrarPromocioDocentNovell.php');
$economicFile=file_get_contents(dirname(__DIR__).'/app/ajax/alumnes/sifSituacioEconomica.php');
if (!str_contains($promotionFile,"DevStudentAjaxReadContext::open('SIF_NOVICE_PROMOTION_UI_ENABLED'")
    || !str_contains($promotionFile,'forStudentConsultation()->viewNovicePromotionSummary')
    || str_contains($promotionFile,'SIF_APP_ROOT')
    || !str_contains($economicFile,'forStudentConsultation()->viewStudentEconomics')
    || !str_contains($economicFile,'fromStudentConsultation: true'))
    throw new LogicException('Student reader transport regressed');
$paySource=file_get_contents(dirname(__DIR__,2).'/sif/public/api/students/economics.php');
$begin=strpos($paySource,"if ((\$payload['action'] ?? null) === 'novice_promotion_summary')");
$end=strpos($paySource,'// Manual invoice discovery',$begin);
$action=substr($paySource,$begin,$end-$begin);
if ($begin===false || $end===false
    || strpos($paySource,'$authenticator->authenticate(')>$begin
    || !str_contains($action,'StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)')
    || strpos($action,'resolveFull($actor)')===false
    || !str_contains($action,"ConnectionFactory::makeStudentConsultationReader(\$config,'web',\$actor)")
    || strpos($action,'resolveFull($actor)')>strpos($action,'ConnectionFactory::makeStudentConsultationReader')
    || !str_contains($action,'$normalize($identities[0]) !== $identity')
    || !str_contains($action,'NovicePromotionStudentSummaryService())->byIdentity')
    || preg_match('/\b(INSERT|UPDATE|DELETE|issueInvoice|registerPayment|putenv)\b/',$action))
    throw new LogicException('Novice summary must remain authenticated, anchored and read-only');
require_once dirname(__DIR__).'/app/DevStudentAjaxReadContext.php';
$sampleRef='0123456789abcdef';
$checkFailure=static function(array $input,int $expected,string $code) use($sampleRef):void {
    ob_start();
    DevStudentAjaxReadContext::upstream($input,'UC111');
    $raw=ob_get_clean();
    $body=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (http_response_code()!==$expected || $body!==['ok'=>false,'error'=>$code,'reference'=>$sampleRef])
        throw new LogicException('Unsafe error projection or missing reference');
};
$checkFailure(['_http_status'=>403,'error'=>'Student economic read role is not authorized','_student_read_reference'=>$sampleRef,'private'=>'SYNTHETIC'],403,'SIF_ROLE_DENIED');
$checkFailure(['_http_status'=>500,'error'=>'SYNTHETIC SQL TEXT','_student_read_reference'=>$sampleRef],502,'SIF_READ_UNAVAILABLE');
$checkFailure(['_http_status'=>0,'_student_read_reference'=>$sampleRef,'_student_read_failure'=>'TRANSPORT'],502,'SIF_READ_UNAVAILABLE');
ob_start();
DevStudentAjaxReadContext::upstream(['_http_status'=>200,'ok'=>true,'rights'=>[]],'UC111');
$body=json_decode(ob_get_clean(),true);
if ($body!==['ok'=>true,'rights'=>[]] || http_response_code()!==200) throw new LogicException('Success changed');
ob_start();
DevStudentAjaxReadContext::upstream(['_http_status'=>403,'error'=>'private','_student_read_reference'=>'unsafe'],'UC042');
$body=json_decode(ob_get_clean(),true);
if (preg_match('/^[a-f0-9]{16}$/D',$body['reference']??'')!==1 || $body['error']!=='SIF_READ_REJECTED') throw new LogicException('Untrusted reference passed');
echo "SCOPED_STUDENT_TRANSPORT: independent read, exact route and action guards PASS\n";
