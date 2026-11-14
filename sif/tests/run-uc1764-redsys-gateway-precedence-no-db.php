<?php
declare(strict_types=1);

// No DB, HTTP, SMTP, Redsys transaction or real payment. Run via PHP CLI.
require dirname(__DIR__, 2) . '/web/app/inc/CourseRedsysGatewayGuard.php';
require dirname(__DIR__) . '/src/Http/PayBrowserPrivacy.php';

use Prisma\Sif\Http\PayBrowserPrivacy;

$keys = [
    'SIF_ENV', 'SIF_REDSYS_DIAGNOSTIC_LIVE',
    'SIF_REDSYS_EXPECTED_GATEWAY_HOST', 'SIF_REDSYS_PAYMENT_URL',
    'REDSYS_GATEWAY_URL',
];
$prior = [];
foreach ($keys as $key) $prior[$key] = getenv($key);
$configure = static function (string $environment, string $live, string $host): void {
    putenv('SIF_ENV=' . $environment);
    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE=' . $live);
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=' . $host);
    putenv('SIF_REDSYS_PAYMENT_URL');
    putenv('REDSYS_GATEWAY_URL');
};
$assert = static function (bool $test, string $description): void {
    if (!$test) throw new RuntimeException('UC1764_GATEWAY_TEST_FAILED: ' . $description);
};
$mustReject = static function (callable $action, string $description) use ($assert): void {
    try { $action(); } catch (RuntimeException) { return; }
    $assert(false, $description);
};
$allowsOnly = static function (string $policy, string $url) use ($assert): void {
    $part = explode('form-action ', $policy, 2)[1] ?? '';
    $part = explode(';', $part, 2)[0];
    $assert(str_contains($part, $url), 'CSP expected URL missing');
    $other = $url === CourseRedsysGatewayGuard::LIVE_URL
        ? CourseRedsysGatewayGuard::TEST_URL : CourseRedsysGatewayGuard::LIVE_URL;
    $assert(!str_contains($part, $other), 'CSP unexpectedly allows both bank endpoints');
};
try {
    $configure('development', '0', 'sis-t.redsys.es');
    $assert(CourseRedsysGatewayGuard::TEST_URL
        === 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sandbox constant');
    $assert(CourseRedsysGatewayGuard::expected('development')
        === CourseRedsysGatewayGuard::TEST_URL, 'DEV expected sandbox');
    $assert(CourseRedsysGatewayGuard::forCourseCheckout()
        === CourseRedsysGatewayGuard::TEST_URL, 'DEV default checkout');
    $allowsOnly(PayBrowserPrivacy::policy('development'), CourseRedsysGatewayGuard::TEST_URL);

    $configure('development', '1', 'sis.redsys.es');
    $assert(CourseRedsysGatewayGuard::forCourseCheckout()
        === CourseRedsysGatewayGuard::LIVE_URL, 'DEV explicitly opted into LIVE');
    $assert(CourseRedsysGatewayGuard::expected('development')
        === CourseRedsysGatewayGuard::TEST_URL, 'shared non-CURS environment stays sandbox');
    $allowsOnly(PayBrowserPrivacy::policy('development'), CourseRedsysGatewayGuard::LIVE_URL);

    $configure('development', '1', 'sis-t.redsys.es');
    $mustReject(static fn () => CourseRedsysGatewayGuard::forCourseCheckout(),
        'DEV diagnostic must reject a stale sandbox expected host');

    $configure('development', '1', 'sis.redsys.es');
    putenv('SIF_REDSYS_PAYMENT_URL=' . CourseRedsysGatewayGuard::TEST_URL);
    $mustReject(static fn () => CourseRedsysGatewayGuard::forCourseCheckout(),
        'DEV diagnostic must reject mismatched configured bank URL');

    foreach (['test', 'preproduction'] as $environment) {
        $configure($environment, '1', 'sis-t.redsys.es');
        $assert(CourseRedsysGatewayGuard::forCourseCheckout()
            === CourseRedsysGatewayGuard::TEST_URL, $environment . ' stays sandbox');
        $allowsOnly(PayBrowserPrivacy::policy($environment), CourseRedsysGatewayGuard::TEST_URL);
    }

    $configure('production', '1', 'sis.redsys.es');
    $assert(CourseRedsysGatewayGuard::forCourseCheckout()
        === CourseRedsysGatewayGuard::LIVE_URL, 'PROD uses live');
    $allowsOnly(PayBrowserPrivacy::policy('production'), CourseRedsysGatewayGuard::LIVE_URL);
    echo "UC1764_REDSYS_GATEWAY_PRECEDENCE_OK\n";
} finally {
    foreach ($prior as $key => $value) {
        $value === false ? putenv($key) : putenv($key . '=' . $value);
    }
}
