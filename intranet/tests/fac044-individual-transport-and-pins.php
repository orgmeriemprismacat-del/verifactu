<?php
declare(strict_types=1);
// Offline contract assertions only; no HTTP, DB, payment or operational evidence.
require_once __DIR__.'/../app/SifInternalApiClient.php';
require_once __DIR__.'/../app/Uc001ReadChannelGate.php';
require_once __DIR__.'/../app/Uc007InvoiceEntryPageTag.php';
$n=0;
function verify(bool $condition):void {global $n;if (!$condition) throw new RuntimeException('Assertion '.($n+1));++$n;}
function denied(callable $fn,int $code,?string $reason=null):void {
    try {$fn();} catch (RuntimeException $e) {verify($e->getCode()===$code && ($reason===null||($e instanceof Uc001ReadGateFailure&&$e->reason===$reason)));return;}
    throw new RuntimeException('Expected denial');
}
$keys=['SIF_ENV','SIF_INTERNAL_API_KEY_ID','SIF_INTERNAL_API_SECRET','SIF_ENROLLMENT_CANCELLATION_API_URL',
    'SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH','SIF_COURSE_CHANGE_API_URL','SIF_INTERNAL_API_URL',
    'SIF_UC080_DOCUMENT_ENABLED','SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB','SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'];
$saved=[];foreach ($keys as $key) $saved[$key]=getenv($key);
try {
    putenv('SIF_ENV=development');
    putenv('SIF_INTERNAL_API_KEY_ID=offline-test');
    putenv('SIF_INTERNAL_API_SECRET='.str_repeat('x',64));
    putenv('SIF_ENROLLMENT_CANCELLATION_API_URL');
    putenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH');
    // Unrelated route errors must not block the native cancellation owner.
    putenv('SIF_COURSE_CHANGE_API_URL=http://invalid.test');
    putenv('SIF_INTERNAL_API_URL=http://invalid.test');
    $client=SifInternalApiClient::forIndividualCancellation();
    $url=new ReflectionProperty(SifInternalApiClient::class,'cancellationUrl');
    $signed=new ReflectionProperty(SifInternalApiClient::class,'cancellationSignedPath');
    $path='/api/enrollment-cancellations/manage.php';
    $origin='https://pay-dev.prisma.cat';
    verify($url->getValue($client)===$origin.$path && $signed->getValue($client)===$path && !$client->hasCourseCancellationContext());
    verify((new ReflectionProperty(SifInternalApiClient::class,'individualCancellation'))->getValue($client)===true);
    $scope=new ReflectionMethod(SifInternalApiClient::class,'assertScopedRequest');
    foreach (['status','preview','execute','academic','communicate','apply_operator','apply_signed','propose_grouped_rectification'] as $action) {
        $scope->invoke($client,$origin.$path,$path,['action'=>$action]);verify(true);
    }
    foreach (['https://pay.prisma.cat'.$path,$origin.'/api/factures/query.php',$origin.$path.'?x=1'] as $target)
        denied(fn()=>$scope->invoke($client,$target,$path,['action'=>'status']),403);
    denied(fn()=>$scope->invoke($client,$origin.$path,$path,['action'=>'apply_operator_course']),403);
    $scope->invoke($client,$origin.$path,$path,['action'=>'specialist_preview','id_insc'=>123]);verify(true);
    denied(fn()=>$scope->invoke($client,$origin.$path,$path,['action'=>'status','cur010_context'=>[]]),403);
    $links='/api/redsys/payment-link/block.php';
    denied(fn()=>$scope->invoke($client,$origin.$links,$links,['action'=>'block_original_course_link','source_type'=>'CURS','reason_code'=>'WITHDRAWAL']),403);
    foreach (['individual_link_preview','individual_link_block'] as $action) {
        $scope->invoke($client,$origin.$path,$path,['action'=>$action,'id_insc'=>123,'idpag'=>456]);verify(true);
        denied(fn()=>$scope->invoke($client,$origin.$path,$path,['action'=>$action,'cur010_context'=>[]]),403);
    }
    denied(fn()=>$scope->invoke($client,$origin.$links,$links,['action'=>'block_original_course_link','source_type'=>'CURS','reason_code'=>'ADMIN_INVALIDATION']),403);
    denied(fn()=>$scope->invoke($client,$origin.'/api/payments/register.php','/api/payments/register.php',['action'=>'register']),403);
    $debt='/api/debt-claims/manage.php';
    denied(fn()=>$scope->invoke($client,$origin.$debt,$debt,['action'=>'queue_final_cancellation','source_type'=>'LEGACY_INSCRIPTION']),403);
    denied(fn()=>$scope->invoke($client,$origin.$debt,$debt,['action'=>'execute_final','source_type'=>'LEGACY_INSCRIPTION']),403);
    putenv('SIF_ENROLLMENT_CANCELLATION_API_URL='.$origin.'/api/factures/query.php');
    denied(fn()=>SifInternalApiClient::forIndividualCancellation(),503);
    putenv('SIF_ENROLLMENT_CANCELLATION_API_URL='.$origin.':443'.$path);
    verify($url->getValue(SifInternalApiClient::forIndividualCancellation())===$origin.$path);
    putenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH=/api/factures/query.php');
    denied(fn()=>SifInternalApiClient::forIndividualCancellation(),503);
    putenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH');
    putenv('SIF_ENROLLMENT_CANCELLATION_API_URL');
    putenv('SIF_INTERNAL_API_SECRET');
    denied(fn()=>SifInternalApiClient::forIndividualCancellation(),503);
    // Exact local bytes; never approve actual DEV pins from this test.
    putenv('SIF_UC080_DOCUMENT_ENABLED=1');
    $pin='SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB';$context='SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB';
    $flag='SIF_UC080_DOCUMENT_ENABLED';
    $ready=static fn()=>Uc001ReadChannelGate::assertReady($flag);
    $hash=static function(string $relative):string {$bytes=file_get_contents(__DIR__.'/../app/'.$relative);return sha1('blob '.strlen($bytes)."\0".$bytes);};
    putenv($pin);denied($ready,503,'READ_GATE_BOOTSTRAP_PIN');
    putenv($pin.'='.str_repeat('0',40));denied($ready,503,'READ_GATE_BOOTSTRAP_MISMATCH');
    verify(Uc007InvoiceEntryPageTag::documentReadiness()==='READ_GATE_BOOTSTRAP_MISMATCH');
    putenv($pin.'='.$hash('inc/comprovarSessio.php'));putenv($context);
    denied($ready,503,'READ_GATE_CONTEXT_PIN');
    putenv($context.'='.str_repeat('0',40));denied($ready,503,'READ_GATE_CONTEXT_MISMATCH');
    verify(Uc007InvoiceEntryPageTag::documentReadiness()==='READ_GATE_CONTEXT_MISMATCH');
    putenv($context.'='.$hash('SifInvoiceReadContext.php'));$ready();verify(true);
    putenv($flag.'=0');denied($ready,503,'READ_GATE_ENVIRONMENT');
} finally {foreach ($saved as $k=>$v) putenv($v===false?$k:$k.'='.$v);}
echo "PASS $n UC006 transport and document gate assertions\n";
