<?php
declare(strict_types=1);
// Contract regression, no runtime credentials/DB or real payment.
$root = dirname(__DIR__);
$endpoint = file_get_contents($root.'/public/api/redsys/course-billing-check.php');
$factory = file_get_contents($root.'/src/Database/ConnectionFactory.php');
function ensure(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$auth = strpos($endpoint, 'PAYMENT_CHANNEL role required');
$reader = strpos($endpoint, 'ConnectionFactory::makePaymentAccessWebReader($config)');
$scope = strpos($endpoint, 'SELECT ID FROM inscripcions WHERE ID = ? AND IDPAG = ? LIMIT 2');
$guard = strpos($endpoint, 'new CourseInstallmentBillingContinuityGuard()');
ensure($auth !== false && $reader !== false && $scope !== false && $guard !== false
    && $auth < $reader && $reader < $scope && $scope < $guard, 'Auth/scope/fiscal check order changed');
ensure(!str_contains($endpoint, 'ConnectionFactory::makeLegacy($config)'), 'Unqualified reader');
ensure(str_contains($endpoint, "'stage='") || str_contains($endpoint, "' stage='"), 'Missing safe stage');
ensure(str_contains($factory, "getenv('SIF_ENV')!=='development'") &&
    str_contains($factory, 'self::requireStudentReadOnlySession($db)'), 'Expected DEV reader boundary unavailable');
require dirname($root).'/web/app/SifCourseBillingContinuityClient.php';
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=qa-contract-key');
putenv('SIF_INTERNAL_API_SECRET=qa-contract-not-a-runtime-secret');
foreach ([
    [200, ['ok'=>true,'status'=>'NO_PREVIOUS_INVOICE'], null],
    [200, ['ok'=>true,'status'=>'MATCHED_PREVIOUS_INVOICES'], null],
    [409, ['ok'=>false,'error_code'=>'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED'], 'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED'],
    [503, ['ok'=>false,'error_code'=>'COURSE_BILLING_CHECK_UNAVAILABLE'], 'COURSE_BILLING_CHECK_UNAVAILABLE'],
    [200, ['ok'=>true,'status'=>'UNKNOWN'], 'COURSE_BILLING_CHECK_UNAVAILABLE'],
] as [$status,$payload,$expected]) {
    $client = new SifCourseBillingContinuityClient(static fn()=>['status'=>$status,'body'=>json_encode($payload)]);
    $actual=null;
    try {$client->assertMatching(1,1,[]);} catch (RuntimeException $error) {$actual=$error->getMessage();}
    ensure($actual===$expected,'Unexpected continuity classification');
}
echo "PASS course billing reader contract and client responses\n";
