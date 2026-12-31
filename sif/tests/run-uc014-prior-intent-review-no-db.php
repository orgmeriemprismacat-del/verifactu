<?php
declare(strict_types=1);

// Test the real expiry guard and the UI bridge without calling a database or TPV.
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/RedsysCoursePaymentIntentService.php';
require __DIR__ . '/../src/Service/CourseIntentDiagnosticReason.php';
require __DIR__ . '/../private/checkout-release/SifRedsysCourseIntentClient.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseIntentDiagnosticReason;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;

$count = 0;
function expect(bool $ok, string $test): void {
    global $count;
    if (!$ok) throw new RuntimeException('FAIL ' . $test);
    ++$count;
}
$service = (new ReflectionClass(RedsysCoursePaymentIntentService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod($service, 'assertPrePayIntentReusable');
$future = gmdate('Y-m-d H:i:s', time()+3600);
$cases = [
    ['PENDING', '2026ABCD1234', gmdate('Y-m-d H:i:s', time()-1), 'PRIOR_CHECKOUT_EXPIRED'],
    ['PENDING', '2026ABCD1234', '2099-02-31 13:15:12', 'PRIOR_CHECKOUT_DEADLINE_INVALID'],
    ['PENDING', '2026ABCD1234', '2099-12-31T23:59:59Z', 'PRIOR_CHECKOUT_DEADLINE_INVALID'],
    ['PENDING', '2026ABCD1234', null, 'PRIOR_CHECKOUT_DEADLINE_MISSING'],
    ['PENDING', '2026ABCD1234', '', 'PRIOR_CHECKOUT_DEADLINE_MISSING'],
    ['PENDING', 'bad-order', $future, 'PRIOR_CHECKOUT_ORDER_INVALID'],
    ['REVIEW', '2026ABCD1234', $future, 'PRIOR_CHECKOUT_NOT_PENDING'],
    ['CANCELLED', '2026ABCD1234', $future, 'PRIOR_CHECKOUT_NOT_PENDING'],
    ['PENDING', '2026ABCD1234', gmdate('Y-m-d H:i:s'), 'PRIOR_CHECKOUT_EXPIRED'],
];
foreach ($cases as [$status, $order, $expiry, $code]) {
    try {
        $method->invoke($service, ['STATUS'=>$status,'EXPIRES_AT'=>$expiry], $order);
        throw new LogicException('Rejected case was accepted: ' . $code);
    } catch (SifException $e) {
        expect($e->getCode() === 409, 'HTTP 409: '.$code);
        expect(CourseIntentDiagnosticReason::fromMessage($e->getMessage()) === $code, 'API diagnostic: '.$code);
        expect(SifRedsysCourseIntentClient::priorIntentReviewReason(new RuntimeException('SIF course intent rejected: '.$e->getMessage(), 409)) === $code, 'UI classification: '.$code);
        expect(SifRedsysCourseIntentClient::priorIntentReviewReason(new RuntimeException('SIF course intent rejected: '.$e->getMessage(), 503)) === null, 'HTTP 503 cannot masquerade as prior review');
    }
}
foreach (['Europe/Madrid','Asia/Tokyo','America/New_York'] as $zone) {
    date_default_timezone_set($zone);
    $method->invoke($service, ['STATUS'=>'PENDING','EXPIRES_AT'=>$future], '2026ABCD1234');
    expect(true, 'UTC future is reusable in '.$zone);
}
expect(SifRedsysCourseIntentClient::priorIntentReviewReason(new RuntimeException('SIF course intent rejected: Unresolved or expired course intent requires reconciliation',409)) === 'UNRESOLVED_OR_EXPIRED_INTENT','old SIF release compatible');
expect(SifRedsysCourseIntentClient::priorIntentReviewReason(new RuntimeException('SIF course intent rejected: Other error',409)) === null,'unknown rejection stays generic');
expect(SifRedsysCourseIntentClient::priorIntentReviewReason(new RuntimeException('SIF course intent rejected: Previous course checkout intent has expired; bank verification required; extra',409)) === null,'no prefix match');
expect(SifRedsysCourseIntentClient::priorIntentReviewReason(new RuntimeException('SIF_AUTHORISED_BILLING_MISMATCH',409)) === null,'non-API failure stays generic');

expect(CourseIntentDiagnosticReason::developmentPriorIntentContext('PRIOR_CHECKOUT_EXPIRED',42,'development') === ' idpag=42','DEV exact operational correlation');
expect(CourseIntentDiagnosticReason::developmentPriorIntentContext('PRIOR_CHECKOUT_EXPIRED',42,'production') === '','PROD never logs IDPAG');
expect(CourseIntentDiagnosticReason::developmentPriorIntentContext('PRIOR_CHECKOUT_EXPIRED',42,'preproduction') === '','PRE never logs IDPAG');
expect(CourseIntentDiagnosticReason::developmentPriorIntentContext('SIF_BUSINESS_REJECTION',42,'development') === '','unknown errors never log IDPAG');
expect(CourseIntentDiagnosticReason::developmentPriorIntentContext('PRIOR_CHECKOUT_EXPIRED','42 raw','development') === '','reject invalid operational ID');
expect(CourseIntentDiagnosticReason::developmentPriorIntentContext('PRIOR_CHECKOUT_EXPIRED',null,'development') === '','missing IDPAG never logged');

$mirror = __DIR__ . '/../private/checkout-release/';
$manifest = json_decode(file_get_contents($mirror.'release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
foreach (['SifRedsysCourseIntentClient.php'=>'app/', 'pagina_efectuar_pagament_automatic.php'=>'public/'] as $file=>$dir) {
    expect(hash_file('sha256',$mirror.$file) === hash_file('sha256',__DIR__.'/../../web/'.$dir.$file),'mirrors match '.$file);
    $entry = null;
    foreach ($manifest['files'] as $candidate) if ($candidate['path'] === $file) $entry=$candidate;
    expect(is_array($entry) && $entry['sha256'] === hash_file('sha256',$mirror.$file),'manifest digest '.$file);
}
$cli = file_get_contents(__DIR__ . '/../scripts/lib/verified-intent-retirement-cli.php');
$configAt = strpos($cli, "'/config/sif.php'");
$envAt = strpos($cli, "getenv('SIF_ENV')");
$schemaAt = strpos($cli, "SELECT DATABASE()");
$dispatchAt = strpos($cli, '->retire(');
expect($configAt !== false && $envAt !== false && $configAt < $envAt, 'CLI checks effective private environment after loading config');
expect($schemaAt !== false && $dispatchAt !== false && $schemaAt < $dispatchAt, 'CLI verifies schema before retirement');
expect(str_contains($cli, "'development', 'dev' => 'sif_dev'") && str_contains($cli, "'test', 'testing' => 'sif_test'") && str_contains($cli, 'default => throw'), 'CLI restricts approved non-production schemas');
expect(str_contains($cli,"if (PHP_SAPI !== 'cli')"),'CLI never exposed over HTTP');
expect(str_contains($cli, "in_array('--apply', \$argv, true)"),'CLI preview remains default');
echo $count . " checks passed\n";
