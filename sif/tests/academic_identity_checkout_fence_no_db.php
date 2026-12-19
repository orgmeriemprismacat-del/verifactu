<?php
declare(strict_types=1);
// No database/network, no runtime gates activated; synthetic values only.
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/web/app/inc/CourseBillingConfirmation.php';

use Prisma\Sif\Service\AcademicIdentityCheckoutFence as Fence;
function checkFence(bool $value,string $message):void {
    if (!$value) throw new RuntimeException($message);
}
$one=Fence::proof(17,1234,'1');
$two=Fence::proof(17,1234,'2');
checkFence(Fence::matches($one,17,1234,'1'),'current proof');
checkFence(!Fence::matches($one,17,1234,'2'),'stale revision');
checkFence(!Fence::matches($one,17,1234,'3'),'ABA revision');
checkFence(!Fence::matches($two,18,1234,'2'),'wrong enrollment');
checkFence(!Fence::matches($two,17,1235,'2'),'wrong IDPAG');
checkFence(!Fence::matches(['enrollment_id'=>17,'idpag'=>1234,'revision'=>2],17,1234,'2'),'type');
checkFence(!Fence::matches($two+['other'=>true],17,1234,'2'),'extra field');
checkFence(!Fence::matches(null,17,1234,'2'),'old client without proof');
checkFence(!Fence::matches($two,17,1234,'0'),'invalid revision');
// Test only in this process, flags are not persisted nor applied to DEV.
$env=getenv('SIF_ENV');$gate=getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED');
$old=$GLOBALS['prisma_payment_verified_payer']??null;
try {
    putenv('SIF_ENV=development');
    putenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED=1');
    $key=new ReflectionMethod(CourseBillingConfirmation::class,'key');
    $approved=['enrollment_id'=>17,'idpag'=>1234,'payment_amount'=>'37.50'];
    $GLOBALS['prisma_payment_verified_payer']=['academic_identity'=>$one];
    $first=$key->invoke(null,$approved,'signed-example');
    $GLOBALS['prisma_payment_verified_payer']=['academic_identity'=>$two];
    checkFence($first!==$key->invoke(null,$approved,'signed-example'),'billing review revision');
    $GLOBALS['prisma_payment_verified_payer']=['academic_identity'=>Fence::proof(17,1234,'3')];
    checkFence($first!==$key->invoke(null,$approved,'signed-example'),'billing ABA');
    unset($GLOBALS['prisma_payment_verified_payer']);
    try {$key->invoke(null,$approved,'signed-example');throw new LogicException('missing scope accepted');}
    catch (RuntimeException $error) {checkFence($error->getMessage()==='BILLING_CONFIRMATION_IDENTITY_MISMATCH','no browser fallback');}
    putenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED=0');
    checkFence($key->invoke(null,$approved,'signed-example')===hash('sha256','signed-example|1234|17|37.50'),'legacy session key unchanged');
} finally {
    $env===false?putenv('SIF_ENV'):putenv('SIF_ENV='.$env);
    $gate===false?putenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED'):putenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED='.$gate);
    if ($old===null) unset($GLOBALS['prisma_payment_verified_payer']);else $GLOBALS['prisma_payment_verified_payer']=$old;
}
echo "Academic identity checkout proof and billing key assertions passed\n";
