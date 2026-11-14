<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Http/PayBrowserPrivacy.php';

use Prisma\Sif\Http\PayBrowserPrivacy;

$keys = [
    'SIF_REDSYS_DIAGNOSTIC_LIVE',
    'REDSYS_GATEWAY_URL',
    'SIF_REDSYS_EXPECTED_GATEWAY_HOST',
];
$originals = [];
foreach ($keys as $key) $originals[$key] = getenv($key);
$originalHost = $_SERVER['HTTP_HOST'] ?? null;
$testUrl = 'https://sis-t.redsys.es:25443/sis/realizarPago';
$liveUrl = 'https://sis.redsys.es/sis/realizarPago';

$check = static function (bool $condition, string $reason): void {
    if (!$condition) throw new RuntimeException($reason);
};
$checkTestOnly = static function (string $policy, string $reason) use ($testUrl, $liveUrl, $check): void {
    $check(str_contains($policy, "form-action 'self' " . $testUrl . ';')
        && !str_contains($policy, $liveUrl), $reason);
};

try {
    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE');
    putenv('REDSYS_GATEWAY_URL');
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST');
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
    $default = PayBrowserPrivacy::policy('development');
    $check(str_contains($default, "form-action 'self' " . $testUrl . ';'),
        'DEV default must allow only TEST');
    $check(!str_contains($default, $liveUrl), 'DEV default must deny LIVE');

    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE=1');
    $checkTestOnly(PayBrowserPrivacy::policy('development'),
        'incomplete flag keeps TEST-only CSP; guard must reject checkout');

    putenv('REDSYS_GATEWAY_URL=' . $liveUrl);
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis.redsys.es');
    $live = PayBrowserPrivacy::policy('development');
    $check(str_contains($live, "form-action 'self' " . $liveUrl . ';'),
        'explicit DEV break-glass must permit LIVE');
    $check(!str_contains($live, $testUrl), 'LIVE DEV must not also permit TEST');

    foreach (['test', 'preproduction'] as $environment) {
        $policy = PayBrowserPrivacy::policy($environment);
        $check(str_contains($policy, $testUrl), $environment . ' must retain TEST');
        $check(!str_contains($policy, $liveUrl), $environment . ' must deny LIVE');
    }
    $production = PayBrowserPrivacy::policy('production');
    $check(str_contains($production, $liveUrl), 'PROD must retain LIVE');
    $check(!str_contains($production, $testUrl), 'PROD must deny TEST');

    $_SERVER['HTTP_HOST'] = 'pay-pre.prisma.cat';
    $checkTestOnly(PayBrowserPrivacy::policy('development'), 'wrong host keeps TEST-only CSP');
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';

    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis-t.redsys.es');
    $checkTestOnly(PayBrowserPrivacy::policy('development'), 'wrong expected host keeps TEST-only CSP');
    putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis.redsys.es');

    putenv('REDSYS_GATEWAY_URL=' . $testUrl);
    $checkTestOnly(PayBrowserPrivacy::policy('development'), 'wrong gateway URL keeps TEST-only CSP');

    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE=0');
    $off = PayBrowserPrivacy::policy('development');
    $check(str_contains($off, $testUrl) && !str_contains($off, $liveUrl),
        'disabling the flag must restore TEST-only');

    echo "PASS: PAY-DEV temporary live CSP is opt-in and fail-closed\n";
} finally {
    foreach ($originals as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
    if ($originalHost === null) unset($_SERVER['HTTP_HOST']);
    else $_SERVER['HTTP_HOST'] = $originalHost;
}
