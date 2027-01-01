<?php
declare(strict_types=1);
// No real database, credentials, HTTP, OTP or Redsys call.
require_once dirname(__DIR__,2).'/private/checkout-release/SifPaymentLinkStatusClient.php';
$checks=0;
function ck(bool $ok):void {global $checks;if(!$ok)throw new RuntimeException('check '.($checks+1));++$checks;}
function deny(callable $fn,string $message):void {try {$fn();}catch(RuntimeException $e){ck($e->getMessage()===$message);return;}throw new RuntimeException('expected denial');}
putenv('SIF_ENV=production');
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=1');
putenv('SIF_INTERNAL_API_BASE_URL=');
$client=new SifPaymentLinkStatusClient();
$seen=[];
$GLOBALS['prisma_course_link_status_assert']=static function(int $id,int $idpag)use(&$seen):void{$seen[]=[$id,$idpag];};
$client->assertUsable(12,34);ck($seen===[[12,34]]);
deny(fn()=>$client->assertUsable(0,34),'Invalid original payment identity');
deny(fn()=>$client->assertUsable(12,0),'Invalid original payment identity');
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');
deny(fn()=>$client->assertUsable(12,34),'PAY revocation status guard is not enabled');
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=1');
foreach(['revoked','database unavailable'] as $message){
    $GLOBALS['prisma_course_link_status_assert']=static function(int $id,int $idpag)use($message):void{throw new RuntimeException($message);};
    deny(fn()=>$client->assertUsable(12,34),$message);
}
$GLOBALS['prisma_course_link_status_assert']='not a closure';
deny(fn()=>$client->assertUsable(12,34),'SIF PAY local revocation guard unavailable');
unset($GLOBALS['prisma_course_link_status_assert']);
deny(fn()=>$client->assertUsable(12,34),'SIF PAY revocation status origin is not configured');
$GLOBALS['prisma_course_link_status_assert']=static function(int $id,int $idpag):void{throw new RuntimeException('wrong environment');};
foreach(['development','preproduction','test'] as $env){
    putenv('SIF_ENV='.$env);
    deny(fn()=>$client->assertUsable(12,34),'SIF PAY revocation status origin is not configured');
}
// Exercise the real durable guard through the client with an isolated PDO
// fixture, for both usable and durably revoked links.
require_once dirname(__DIR__,2).'/src/autoload.php';
require_once __DIR__.'/PaymentLinkSourceBlockGuardTest.php';
putenv('SIF_ENV=production');
putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0');
$guard = new \Prisma\Sif\Service\PaymentLinkSourceBlockGuard();
foreach ([false,true] as $revoked) {
    $db = new \Prisma\Sif\Tests\Unit\LinkBlockGuardFakePdo($revoked);
    $GLOBALS['prisma_course_link_status_assert']=static function(int $id,int $idpag)use($guard,$db):void{$guard->assertCourseLinkUsable($db,$id,$idpag);};
    if ($revoked) {
        try {$client->assertUsable(12,34);throw new LogicException('revoked link accepted');}
        catch (\Prisma\Sif\Exception\SifException $e){ck($e->getCode()===409);}
    } else {
        $client->assertUsable(12,34);ck(true);
    }
    ck($db->params===['12',34]);
}
unset($GLOBALS['prisma_course_link_status_assert']);
$root=dirname(__DIR__,2);
$gateway=file_get_contents($root.'/public/pay-web.php');
$api=file_get_contents($root.'/public/api/redsys/payment-link/status.php');
ck(str_contains($gateway,"PaymentAccessOtpService::courseProductionEnabled()") && str_contains($gateway,"TransitionalBusinessRuntime::payRequest(\$_SERVER)"));
ck(str_contains($gateway,"TransitionalBusinessRuntime::assertDatabase(\$db, 'sif')"));
ck(str_contains($gateway,"PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(\$db, \$id, \$idpag)"));
ck(str_contains($api,"['dev', 'development', 'test']") && str_contains($api,"restricted to DEV/TEST"));
ck(file_get_contents($root.'/private/checkout-release/SifPaymentLinkStatusClient.php')===file_get_contents(dirname($root).'/web/app/SifPaymentLinkStatusClient.php'));
echo "PASS $checks production local CURS status assertions\n";
