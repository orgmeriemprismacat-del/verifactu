<?php
declare(strict_types=1);

/**
 * Read-only UC-011 WEB/SIF group bridge preflight, never a backfill command.
 * Usage: php sif/scripts/preview-web-sif-invoice-projection-uc011.php UUID
 *
 * Requires DEV only and a SELECT-only WEB_BRIDGE_DEV account for web_dev.
 * No tokens, invoice PDFs, personal data or payment credentials in output.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\WebSifInvoiceBridgeReadService;

try {
    if ($argc !== 2) {
        throw new RuntimeException('ONE_SIF_UUID_REQUIRED');
    }
    $uuid = strtolower(trim((string) $argv[1]));
    if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
        throw new RuntimeException('INVALID_SIF_UUID');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = strtolower(trim((string) ($config['env'] ?? '')));
    if (!in_array($env, ['dev','development'], true)) {
        throw new RuntimeException('DEV_ONLY_PREVIEW');
    }
    $dsn = trim((string) (getenv('WEB_BRIDGE_DEV_DSN') ?: ''));
    $user = trim((string) (getenv('WEB_BRIDGE_DEV_USER') ?: ''));
    $secret = getenv('WEB_BRIDGE_DEV_PASSWORD');
    if ($dsn === '' || $user === '' || !is_string($secret)
        || $secret === '' || preg_match('/(?:^|;)dbname=web_dev(?:;|$)/i', $dsn) !== 1) {
        throw new RuntimeException('WEB_DEV_READ_ONLY_CONFIGURATION_REQUIRED');
    }
    $sif = ConnectionFactory::make($config);
    $web = new PDO($dsn, $user, $secret, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $result = (new WebSifInvoiceBridgeReadService())->preview($sif,$web,$uuid);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    // A preview is *never* an approval to write. EXIT 0 when reviewed response
    // is produced, even if an operator must resolve blocking reasons.
} catch (Throwable $error) {
    error_log('WEB_SIF_BRIDGE_PREVIEW_FAILED:' . get_class($error));
    echo json_encode([
        'status'=>'REVIEW_REQUIRED', 'ready_for_write'=>false,
        'error_code'=>'WEB_SIF_BRIDGE_PREVIEW_UNAVAILABLE',
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(2);
}
