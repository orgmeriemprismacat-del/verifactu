<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRedsysGatewayGuard.php';

$accepted = [
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['test', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['preproduction', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['production', 'https://sis.redsys.es/sis/realizarPago', 'sis.redsys.es'],
];
$rejected = [
    ['development', 'https://sis.redsys.es/sis/realizarPago', 'sis.redsys.es'],
    ['preproduction', 'https://sis.redsys.es/sis/realizarPago', 'sis.redsys.es'],
    ['production', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25444/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'http://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago?x=1', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago#test', 'sis-t.redsys.es'],
    ['development', 'https://user@/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es.evil.com:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/../sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis.redsys.es'],
    ['unknown', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
];
$count = 0;
foreach ($accepted as [$env, $url, $host]) {
    if (CourseRedsysGatewayGuard::assertTrusted($url, $env, $host) !== $url) {
        throw new RuntimeException("Expected accepted gateway for {$env}");
    }
    $count++;
}
foreach ($rejected as [$env, $url, $host]) {
    try {
        CourseRedsysGatewayGuard::assertTrusted($url, $env, $host);
    } catch (RuntimeException) {
        $count++;
        continue;
    }
    throw new RuntimeException("Gateway unexpectedly accepted for {$env}");
}
// Shared redirect selector must reject conflicting old settings, regardless
// of whether the mismatch originates in WEB or legacy SIF_PAY variables.
foreach (['development', 'preproduction', 'production'] as $environment) {
    putenv('SIF_ENV=' . $environment);
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST');
    putenv('SIF_REDSYS_PAYMENT_URL');
    putenv('REDSYS_GATEWAY_URL');
    $expected = CourseRedsysGatewayGuard::expected($environment);
    if (CourseRedsysGatewayGuard::fromEnvironment() !== $expected) {
        throw new RuntimeException('Environment selector mismatch');
    }
    $count++;
    putenv('REDSYS_GATEWAY_URL=' . ($environment === 'production'
        ? CourseRedsysGatewayGuard::TEST_URL : CourseRedsysGatewayGuard::LIVE_URL));
    try {
        CourseRedsysGatewayGuard::fromEnvironment();
        throw new LogicException('Accepted mismatched configured gateway URL');
    } catch (RuntimeException $exception) {
        if ($exception instanceof LogicException) throw $exception;
        $count++;
    }
    putenv('REDSYS_GATEWAY_URL');
}
// Temporary live gateway requires the exact PAY-DEV host and an explicit
// live URL. It cannot be opened by a stale URL or a flag in isolation.
$prior = [];
foreach (['SIF_ENV', 'SIF_REDSYS_DIAGNOSTIC_LIVE', 'REDSYS_GATEWAY_URL',
          'SIF_REDSYS_PAYMENT_URL', 'SIF_REDSYS_EXPECTED_GATEWAY_HOST'] as $key) {
    $prior[$key] = getenv($key);
}
$priorHttpHost = $_SERVER['HTTP_HOST'] ?? null;
$reject = static function (callable $test, string $reason) use (&$count): void {
    try {
        $test();
    } catch (RuntimeException) {
        $count++;
        return;
    }
    throw new LogicException('Failed to reject temporary live case: ' . $reason);
};
try {
    putenv('SIF_ENV=development');
    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE=1');
    putenv('SIF_REDSYS_PAYMENT_URL');
    putenv('REDSYS_GATEWAY_URL=' . CourseRedsysGatewayGuard::LIVE_URL);
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis.redsys.es');
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
    if (CourseRedsysGatewayGuard::expected('development') !== CourseRedsysGatewayGuard::LIVE_URL
        || CourseRedsysGatewayGuard::fromEnvironment() !== CourseRedsysGatewayGuard::LIVE_URL) {
        throw new LogicException('Explicit PAY-DEV live override did not select LIVE');
    }
    $count += 2;

    $_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
    $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment(), 'other host');
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';

    putenv('REDSYS_GATEWAY_URL=' . CourseRedsysGatewayGuard::TEST_URL);
    $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment(), 'TEST URL with live flag');
    putenv('REDSYS_GATEWAY_URL=' . CourseRedsysGatewayGuard::LIVE_URL);

    putenv('SIF_REDSYS_PAYMENT_URL=' . CourseRedsysGatewayGuard::TEST_URL);
    $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment(), 'conflicting gateway alias');
    putenv('SIF_REDSYS_PAYMENT_URL');

    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis-t.redsys.es');
    $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment(), 'incorrect expected gateway host');
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis.redsys.es');

    putenv('SIF_ENV=preproduction');
    if (CourseRedsysGatewayGuard::expected('preproduction') !== CourseRedsysGatewayGuard::TEST_URL) {
        throw new LogicException('PRE must never select LIVE');
    }
    $count++;
    $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment(), 'PRE with live configured');
} finally {
    foreach ($prior as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
    if ($priorHttpHost === null) unset($_SERVER['HTTP_HOST']);
    else $_SERVER['HTTP_HOST'] = $priorHttpHost;
}

echo "Redsys gateway: {$count} deterministic cases PASS\n";
