<?php
declare(strict_types=1);

// Isolated CLI smoke test; never accesses server databases, keys, or payment gateways.
$repoRoot = dirname(__DIR__, 2);
$base = sys_get_temp_dir() . '/prisma-runtime-whitelist-' . bin2hex(random_bytes(6));
$iniDir = $base . '/sif-private';
$webRoot = $base . '/web';
$webPrivate = $webRoot . '/private/config';
$values = [
    'SIF_TEST_RUNTIME_MARKER' => 'sif-loaded',
    'REDSYS_MERCHANT_CODE' => 'sandbox-code',
    'REDSYS_MERCHANT_KEY' => 'sandbox-key',
    'REDSYS_TERMINAL' => '1',
    'REDSYS_GATEWAY_URL' => 'https://sis-t.redsys.es:25443/sis/realizarPago',
    'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL' => '2026-12-01',
    'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST' => 'fixture-hash',
    'WEB_UC020B_PENDING_CATALOG_JSON' => 'fixture',
    'WEB_UC020B_SIF_STAGE_ROLES' => 'secretaria',
    'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'https://campus.example.test',
    'UC091_GROUP_QUOTE_HMAC_SECRET' => 'fixture-uc091',
    'UC107_CONFIRMATION_RECOVERY_STAFF_ROLES' => 'secretaria,administrador',
    'UC107_RECOVERY_PORTAL_HMAC_SECRET' => 'fixture-uc107',
];
$denied = [
    'WEB_DB_PASSWORD' => 'must-not-be-imported-by-pay',
    'REDSYS_UNKNOWN_CREDENTIAL' => 'not-allowlisted',
    'PHP_INI_SCAN_DIR' => '/tmp/injected',
    'PATH' => '/tmp/injected',
];
$originalPath = getenv('PATH');
$originalPhpIniScanDir = getenv('PHP_INI_SCAN_DIR');

function requireSame(string $label, mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Unexpected runtime value: ' . $label);
    }
}
function writeRuntimeIni(string $path, array $pairs): void
{
    $lines = ['SIF_ENV="development"'];
    foreach ($pairs as $key => $value) {
        // Only test fixtures, no real credentials.
        $lines[] = $key . '="' . addcslashes($value, '"\\') . '"';
    }
    file_put_contents($path, implode("\n", $lines) . "\n");
}

try {
    mkdir($iniDir, 0700, true);
    mkdir($webPrivate, 0700, true);
    mkdir($webRoot . '/public', 0700, true);
    $sifIni = $iniDir . '/runtime-secrets.ini';
    writeRuntimeIni($sifIni, $values + $denied);

    // Ensure this harness checks import from the INI, not inherited host env.
    foreach (array_keys($values + $denied) as $key) {
        if (!in_array($key, ['PATH', 'PHP_INI_SCAN_DIR'], true)) {
            putenv($key);
        }
    }
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $sifIni);
    $result = require $repoRoot . '/sif/config/load-runtime-secrets.php';
    requireSame('SIF runtime loaded', true, $result);
    foreach ($values as $name => $expected) {
        requireSame($name, $expected, getenv($name));
    }
    foreach (['WEB_DB_PASSWORD', 'REDSYS_UNKNOWN_CREDENTIAL'] as $name) {
        requireSame($name . ' denied', false, getenv($name));
    }
    requireSame('PATH unchanged', $originalPath, getenv('PATH'));
    requireSame('PHP_INI_SCAN_DIR unchanged', $originalPhpIniScanDir, getenv('PHP_INI_SCAN_DIR'));

    // WEB has a distinct loader; verify the campus namespace is accepted there.
    writeRuntimeIni($webPrivate . '/runtime-secrets.ini', [
        'PRISMA_CAMPUS_WEB_RUNTIME_PROBE' => 'web-loaded',
        'UC107_CONFIRMATION_RECOVERY_ENABLED' => '1',
    ]);
    putenv('PRISMA_CAMPUS_WEB_RUNTIME_PROBE');
    putenv('UC107_CONFIRMATION_RECOVERY_ENABLED');
    $_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
    require $repoRoot . '/web/app/inc/WebRuntimeSecrets.php';
    requireSame('WEB runtime loaded', true, WebRuntimeSecrets::load($webRoot));
    requireSame('WEB campus namespace', 'web-loaded', getenv('PRISMA_CAMPUS_WEB_RUNTIME_PROBE'));
    requireSame('WEB UC namespace', '1', getenv('UC107_CONFIRMATION_RECOVERY_ENABLED'));
    echo "Private runtime non-SIF namespaces SIF/PAY + WEB: PASS\n";
} finally {
    // Remove only disposable test fixtures.
    foreach ([$webPrivate . '/runtime-secrets.ini', $sifIni ?? null] as $file) {
        if (is_string($file) && is_file($file)) {
            unlink($file);
        }
    }
    foreach ([$webRoot . '/private/config', $webRoot . '/private', $webRoot . '/public',
              $webRoot, $iniDir, $base] as $dir) {
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }
}
