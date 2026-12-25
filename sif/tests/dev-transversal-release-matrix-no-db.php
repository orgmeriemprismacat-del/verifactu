<?php
declare(strict_types=1);
// Only synthetic process-local bits. No configuration or database touched.
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__).'/config/TransitionalDedicatedWebWriter.php';
require dirname(__DIR__,2).'/web/app/inc/TransitionalLegacyWriterGuard.php';
require dirname(__DIR__,2).'/web/app/inc/TransitionalCourseLegacyGuard.php';
use Prisma\Sif\Service\ManualLinkedRuntime as Runtime;
use Prisma\Sif\Service\SensitiveDiscountPaymentFence as Fence;
use Prisma\Sif\Database\TransitionalWebGrantBoundary as Grants;
function verify(bool $condition,string $why):void {if(!$condition)throw new RuntimeException($why);}
function denies(callable $fn):void {try{$fn();}catch(Throwable){return;}throw new RuntimeException('Unexpected admission');}
putenv('SIF_ENV=development');
putenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=0');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
foreach([0,1] as $cutover)foreach([0,1] as $drain)foreach([0,1] as $fence){
    putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED='.$cutover);
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED='.$drain);
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV='.$fence);
    $active=$cutover===1&&$drain===1&&$fence===1;
    verify(Runtime::fenceRequested()===($fence===1),'request independent of manual');
    verify(Runtime::fenceEnabled()===$active,'DEV triad');
    verify(TransitionalLegacyWriterGuard::requested()===($fence===1),'WEB/INTRA SQL tripwire');
    verify(!Runtime::devWriteEnabled('UC004'),'manual release still OFF');
    if($fence===1&&!$active){denies(fn()=>Runtime::assertCoherentFence());denies(fn()=>Fence::transitionalProjectionFenceEnabled());}
    else verify(Fence::transitionalProjectionFenceEnabled()===$active,'common ingress');
    $checkout=TransitionalCourseLegacyGuard::callbackStatus((bool)$cutover,(bool)$drain);
    if($fence===1)verify($checkout===($active?410:503),'legacy callback never ACKs undrained');
}
$base=['name'=>'web_dev','host'=>'localhost','user'=>'reader','password'=>'fake-reader'];
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_USER=fake-writer');
putenv('SIF_TRANSITIONAL_ENROLLMENT_DEV_PASSWORD=fake-password');
verify(TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base)['user']==='fake-writer','DEV writer');
putenv('SIF_AEAT_ENABLED=1');
verify(!Runtime::fenceEnabled(),'fiscal mode not transitional');
denies(fn()=>TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base));
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=1');
verify(!Runtime::fenceEnabled(),'QR not transitional');
denies(fn()=>TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base));
$u='GRANT USAGE ON *.* TO `test`@`localhost`';
$r='GRANT SELECT ON `web\\_dev`.* TO `test`@`localhost`';
$w='GRANT UPDATE (PAGAMENT) ON `web_dev`.`inscripcions` TO `test`@`localhost`';
Grants::assertGrants([$u,$r],'web_dev','reader');
Grants::assertGrants([$u,$r,$w],'web_dev','shared_projection');
denies(fn()=>Grants::assertGrants([$u,$r,$w],'web_dev','reader'));
denies(fn()=>Grants::assertGrants([$u,$r,$w],'web_pre','shared_projection'));
denies(fn()=>Grants::assertGrants([$u,$r,$w,'GRANT UPDATE (IDPAG) ON `web_dev`.`inscripcions` TO `test`@`localhost`'],'web_dev','shared_projection'));
echo "PASS DEV eight-state gate matrix, manual isolation, exact grants and fiscal pause\n";
