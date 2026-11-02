<?php

declare(strict_types=1);

/**
 * UC-016: exercise real configured PAY/WEB URL and Redsys gateway policies.
 * No DB, browser, secrets, DNS lookup, bank charge or external HTTP calls.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/inc/PrismaPayUrls.php';
require_once dirname(__DIR__) . '/app/inc/CourseRedsysGatewayGuard.php';

$keys = [
    'SIF_ENV', 'SIF_REDSYS_CALLBACK_URL', 'REDSYS_GATEWAY_URL',
    'SIF_REDSYS_PAYMENT_URL', 'SIF_REDSYS_EXPECTED_GATEWAY_HOST',
];
$previous = [];
foreach ($keys as $key) $previous[$key] = getenv($key);
$restore = static function () use ($previous): void {
    foreach ($previous as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
};
$set = static function (string $env, array $overrides = []) use ($keys): void {
    foreach ($keys as $key) putenv($key . '=');
    putenv('SIF_ENV=' . $env);
    foreach ($overrides as $key => $value) putenv($key . '=' . $value);
};
$pass = 0;
$fail = 0;
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$test = static function (string $name, callable $call) use (&$pass, &$fail): void {
    try { $call(); ++$pass; }
    catch (Throwable $error) {
        ++$fail;
        fwrite(STDERR, 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL);
    }
};
$reject = static function (callable $call) use ($check): void {
    try { $call(); }
    catch (RuntimeException $error) { return; }
    $check(false, 'dangerous callback/gateway/origin was accepted');
};
try {
    foreach ([
        ['development', 'pay-dev.prisma.cat', 'web-dev.prisma.cat', CourseRedsysGatewayGuard::TEST_URL],
        ['preproduction', 'pay-pre.prisma.cat', 'web-pre.prisma.cat', CourseRedsysGatewayGuard::TEST_URL],
        ['production', 'pay.prisma.cat', 'www.prisma.cat', CourseRedsysGatewayGuard::LIVE_URL],
    ] as [$env, $pay, $web, $gateway]) {
        $test('SIF env origins and bank gateway ' . $env, static function () use ($set, $check, $env, $pay, $web, $gateway): void {
            $set($env);
            $check(PrismaPayUrls::base() === 'https://' . $pay, 'incorrect PAY origin');
            $check(PrismaPayUrls::webBase() === 'https://' . $web, 'incorrect WEB origin');
            $check(CourseRedsysGatewayGuard::fromEnvironment() === $gateway, 'incorrect Redsys gateway');
            $callback = 'https://' . $pay . '/api/redsys/callback.php';
            $check(PrismaPayUrls::assertSignedRedsysCallbackUrl($callback) === $callback, 'correct PAY callback rejected');
        });
    }
    $test('TEST PAY exists but WEB assets origin deliberately unavailable', static function () use ($set, $check, $reject): void {
        $set('test');
        $check(PrismaPayUrls::base() === 'https://pay-test.prisma.cat', 'PAY-TEST origin mismatch');
        $check(CourseRedsysGatewayGuard::fromEnvironment() === CourseRedsysGatewayGuard::TEST_URL, 'TEST Redsys gateway wrong');
        $reject(static fn() => PrismaPayUrls::webBase());
    });
    $test('unset environment cannot fall back to PROD', static function () use ($set, $reject): void {
        $set('');
        $reject(static fn() => PrismaPayUrls::webBase());
        $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment());
    });
    foreach ([
        'production gateway in development' => ['development', ['REDSYS_GATEWAY_URL' => CourseRedsysGatewayGuard::LIVE_URL]],
        'test gateway in production' => ['production', ['SIF_REDSYS_PAYMENT_URL' => CourseRedsysGatewayGuard::TEST_URL]],
        'conflicting configured gateway URLs' => ['development', [
            'REDSYS_GATEWAY_URL' => CourseRedsysGatewayGuard::TEST_URL,
            'SIF_REDSYS_PAYMENT_URL' => CourseRedsysGatewayGuard::LIVE_URL,
        ]],
        'incorrect gateway host pin' => ['development', ['SIF_REDSYS_EXPECTED_GATEWAY_HOST' => 'sis.redsys.es']],
    ] as $name => [$env, $overrides]) {
        $test('invalid Redsys runtime ' . $name, static function () use ($set, $reject, $env, $overrides): void {
            $set($env, $overrides);
            $reject(static fn() => CourseRedsysGatewayGuard::fromEnvironment());
        });
    }
    $test('missing PAY callback URL is not an authorized destination', static function () use ($set, $reject): void {
        $set('development');
        $reject(static fn() => PrismaPayUrls::assertSignedRedsysCallbackUrl(''));
    });
    foreach ([
        'same-host legacy V1 callback' => 'https://pay-dev.prisma.cat/realitzaPagamentGrupAutomatic.php',
        'same-host course legacy callback' => 'https://pay-dev.prisma.cat/realitzaPagamentAutomatic.php',
        'same-host arbitrary endpoint' => 'https://pay-dev.prisma.cat/api/redsys/group-intent.php',
        'same-host callback with query' => 'https://pay-dev.prisma.cat/api/redsys/callback.php?order=1234',
        'same-host callback trailing slash' => 'https://pay-dev.prisma.cat/api/redsys/callback.php/',
        'same-host callback case altered' => 'https://pay-dev.prisma.cat/api/redsys/Callback.php',
        'cross-environment callback' => 'https://pay.prisma.cat/api/redsys/callback.php',
        'website instead of PAY' => 'https://web-dev.prisma.cat/api/redsys/callback.php',
        'insecure HTTP' => 'http://pay-dev.prisma.cat/api/redsys/callback.php',
        'unexpected port' => 'https://pay-dev.prisma.cat:443/api/redsys/callback.php',
        'userinfo' => 'https://user@pay-dev.prisma.cat/api/redsys/callback.php',
        'fragment' => 'https://pay-dev.prisma.cat/api/redsys/callback.php#secret',
        'backslash in URL' => 'https://pay-dev.prisma.cat/api/redsys\\callback.php',
        'space in URL' => 'https://pay-dev.prisma.cat/api/redsys/callback.php?x=hello world',
    ] as $name => $url) {
        $test('invalid callback rejected ' . $name, static function () use ($set, $reject, $url): void {
            $set('development');
            $reject(static fn() => PrismaPayUrls::assertSignedRedsysCallbackUrl($url));
        });
    }
} finally {
    $restore();
}
printf("UC016 PAY origin preflight: PASS %d / FAIL %d\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
