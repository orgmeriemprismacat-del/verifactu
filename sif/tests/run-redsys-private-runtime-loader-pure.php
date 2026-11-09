<?php
declare(strict_types=1);

// Pure, fixture-only test. Do not read server credentials or connect to Redsys.
$loader = dirname(__DIR__) . '/config/load-runtime-secrets.php';
$tmp = tempnam(sys_get_temp_dir(), 'prisma-redsys-test-');
if ($tmp === false) throw new RuntimeException('Cannot create test fixture');

$names = [
    'SIF_RUNTIME_SECRETS_FILE', 'SIF_ENV', 'SIF_DEV_SMTP_TEST_RECIPIENT',
    'SIF_NOTIFICATION_SMTP_ENABLED', 'SIF_RUNTIME_SECRETS_LOADED',
    'REDSYS_GATEWAY_URL', 'REDSYS_TERMINAL',
    'REDSYS_MERCHANT_CODE', 'REDSYS_MERCHANT_KEY', 'REDSYS_UNSAFE_EXTRA',
];
$previous = [];
foreach ($names as $name) {
    $previous[$name] = getenv($name);
    putenv($name);
}
$checkCount = 0;
$check = static function (bool $condition, string $description) use (&$checkCount): void {
    if (!$condition) throw new RuntimeException($description);
    $checkCount++;
};

try {
    $ini = implode("\n", [
        'SIF_ENV="development"',
        'REDSYS_GATEWAY_URL="https://gateway.test.invalid"',
        'REDSYS_TERMINAL="001"',
        'REDSYS_MERCHANT_CODE="ini-merchant"',
        'REDSYS_MERCHANT_KEY="ini-test-only-not-real"',
        'REDSYS_UNSAFE_EXTRA="must-not-import"',
        '',
    ]);
    if (file_put_contents($tmp, $ini) === false) throw new RuntimeException('Fixture write failed');
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $tmp);
    putenv('REDSYS_MERCHANT_CODE=process-merchant');
    $loaded = require $loader;

    $check($loaded === true, 'Private INI loaded');
    $check(getenv('SIF_ENV') === 'development', 'SIF_ENV still imported');
    $check(getenv('REDSYS_GATEWAY_URL') === 'https://gateway.test.invalid',
        'Gateway URL imported through strict allowlist');
    $check(getenv('REDSYS_TERMINAL') === '001', 'Terminal imported');
    $check(getenv('REDSYS_MERCHANT_CODE') === 'process-merchant',
        'Non-empty process merchant code has priority');
    $check(getenv('REDSYS_MERCHANT_KEY') === 'ini-test-only-not-real',
        'Merchant key imported only from private fixture');
    $check(getenv('REDSYS_UNSAFE_EXTRA') === false,
        'Unlisted REDSYS_ environment keys ignored');
    $check(getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
        'Loader readiness still set');
    // DEV-only scope: a production runtime must keep the existing process
    // environment as its sole source of REDSYS_* merchant credentials.
    $productionIni = str_replace('SIF_ENV="development"', 'SIF_ENV="production"', $ini);
    if (file_put_contents($tmp, $productionIni) === false) {
        throw new RuntimeException('Production fixture write failed');
    }
    foreach (['REDSYS_GATEWAY_URL','REDSYS_TERMINAL',
              'REDSYS_MERCHANT_CODE','REDSYS_MERCHANT_KEY'] as $name) {
        putenv($name);
    }
    require $loader;
    $check(getenv('SIF_ENV') === 'production', 'Production SIF_ENV still loaded');
    foreach (['REDSYS_GATEWAY_URL','REDSYS_TERMINAL',
              'REDSYS_MERCHANT_CODE','REDSYS_MERCHANT_KEY'] as $name) {
        $check(getenv($name) === false, 'No REDSYS_* INI import outside DEV: ' . $name);
    }
    echo "RedSys private runtime fixture: {$checkCount} PASS\n";
} finally {
    @unlink($tmp);
    foreach ($previous as $name => $value) {
        if ($value === false) putenv($name);
        else putenv($name . '=' . $value);
    }
}
