<?php

declare(strict_types=1);

// Selective adaptation of #219, source blob 46aacbff6d6db60a1e55dcf83942c28a26223595.
// Reads configuration and schema only. Never claims a nonce or accesses document bytes.
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\InvoiceQueryReadinessInspector;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}

$arguments = array_slice($argv, 1);
if ($arguments === ['--help']) {
    fwrite(STDOUT, "Usage: php sif/scripts/preflight-invoice-query.php [--help]\n"
        . "Without arguments: inspect the configured SIF query prerequisites using read-only schema SELECTs.\n"
        . "No invoices, document bytes, nonce claims, migrations, flags or notifications are changed.\n"
        . "A successful inventory is not hosting validation or permission to deploy.\n"
        . "Exit 0: prerequisites present; 1: incomplete/unavailable; 2: invalid arguments.\n");
    exit(0);
}
if ($arguments !== []) {
    fwrite(STDOUT, json_encode(['ok' => false, 'ready' => false, 'read_only' => true,
        'safe_to_deploy' => false, 'error_code' => 'INVALID_ARGUMENTS'], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(2);
}

// Suppress configuration output and warnings: diagnostics must never expose
// a private path, DSN, key, role name or raw exception from a failed include.
$bufferLevel = ob_get_level();
ob_start();
set_error_handler(static function (int $severity): never {
    throw new RuntimeException('Readiness inspection unavailable');
});
try {
    require dirname(__DIR__) . '/src/autoload.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (!is_array($config)) throw new RuntimeException('Configuration unavailable');
    $declared = getenv('SIF_ENV');
    $db = null;
    try {
        $db = ConnectionFactory::make($config);
    } catch (Throwable) {
        // Connectivity is reported as a boolean; never print the PDO failure.
    }
    $result = (new InvoiceQueryReadinessInspector())->inspect(
        $config, is_string($declared) && trim($declared) !== '', $db
    );
} catch (Throwable) {
    $result = ['ok' => false, 'ready' => false, 'read_only' => true,
        'safe_to_deploy' => false, 'error_code' => 'QUERY_PREFLIGHT_UNAVAILABLE'];
} finally {
    restore_error_handler();
    while (ob_get_level() > $bufferLevel) ob_end_clean();
}

fwrite(STDOUT, json_encode($result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
exit($result['ready'] ? 0 : 1);
