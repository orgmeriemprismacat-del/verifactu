<?php
declare(strict_types=1);

/**
 * WEB fact_rels worker private runtime bootstrap contract.
 * Offline only: no PDO connections, fiscal writes, Redsys calls or SMTP.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

$root = dirname(__DIR__);
$workerPath = $root . '/scripts/sync-web-invoice-relations.php';
$loaderPath = $root . '/config/load-runtime-secrets.php';
$configPath = $root . '/config/sif.php';
$worker = file_get_contents($workerPath);
$config = file_get_contents($configPath);
if (!is_string($worker) || !is_string($config) || !is_file($loaderPath)) {
    fwrite(STDERR, "FAIL WEB_RELATION_BOOTSTRAP_SOURCE_MISSING\n");
    exit(1);
}

$loaderCall = "require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';";
$try = strpos($worker, "\ntry {");
$loader = strpos($worker, $loaderCall);
$gate = strpos($worker, "getenv('SIF_WEB_FACT_RELS_WORKER_ENABLED')");
$outboxGate = strpos($worker, "getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED')");
$bridge = strpos($worker, "getenv('WEB_BRIDGE_WRITE_DSN')");
$configRead = strpos($worker, "require dirname(__DIR__) . '/config/sif.php'");
if ($try === false || $loader === false || $gate === false
    || $outboxGate === false || $bridge === false || $configRead === false
    || substr_count($worker, $loaderCall) !== 1
    || !($try < $loader && $loader < $gate && $gate < $outboxGate
        && $outboxGate < $bridge && $bridge < $configRead)
    || !str_contains($config, "require_once __DIR__ . '/load-runtime-secrets.php';")) {
    fwrite(STDERR, "FAIL WEB_RELATION_BOOTSTRAP_ORDER\n");
    exit(1);
}

$fixture = tempnam(sys_get_temp_dir(), 'sif-web-bridge-fixture-');
if ($fixture === false) {
    fwrite(STDERR, "FAIL WEB_RELATION_BOOTSTRAP_FIXTURE\n");
    exit(1);
}
$expected = [
    'SIF_ENV' => 'development',
    'SIF_WEB_FACT_RELS_WORKER_ENABLED' => '1',
    'SIF_WEB_FACT_RELS_OUTBOX_ENABLED' => '1',
    'WEB_BRIDGE_WRITE_DSN' => 'mysql:host=127.0.0.1;dbname=web_dev;charset=utf8mb4',
    'WEB_BRIDGE_WRITE_USER' => 'synthetic-user',
    'WEB_BRIDGE_WRITE_PASSWORD' => 'synthetic-placeholder',
];
$keys = array_merge(array_keys($expected), [
    'SIF_RUNTIME_SECRETS_FILE', 'SIF_NOTIFICATION_SMTP_ENABLED',
    'SIF_RUNTIME_SECRETS_LOADED',
]);
$before = [];
foreach ($keys as $key) {
    $before[$key] = getenv($key);
}
try {
    $ini = '';
    foreach ($expected as $name => $value) {
        $ini .= $name . '="' . $value . '"' . "\n";
    }
    if (file_put_contents($fixture, $ini) !== strlen($ini) || !chmod($fixture, 0600)) {
        throw new RuntimeException('FIXTURE_WRITE_FAILED');
    }
    foreach (array_keys($expected) as $key) putenv($key);
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $fixture);
    $loaded = require $loaderPath;
    if ($loaded !== true) {
        throw new RuntimeException('PRIVATE_INI_NOT_LOADED');
    }
    foreach ($expected as $key => $value) {
        if (getenv($key) !== $value) {
            throw new RuntimeException('PRIVATE_INI_KEY_NOT_LOADED:' . $key);
        }
    }
    echo "PASS WEB_RELATION_WORKER_RUNTIME_BOOTSTRAP_NO_DB\n";
} catch (Throwable $error) {
    fwrite(STDERR, "FAIL WEB_RELATION_WORKER_RUNTIME_BOOTSTRAP_NO_DB\n");
    exit(1);
} finally {
    foreach ($before as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
    if (is_file($fixture)) unlink($fixture);
}
