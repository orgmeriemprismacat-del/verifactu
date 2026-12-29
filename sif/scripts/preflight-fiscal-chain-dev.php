<?php

declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\DevFiscalChainPreflight;

// Only the existing DEV token-gated adapter or the private CLI may execute.
if (PHP_SAPI !== 'cli' && (!defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')
    || PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED !== true)) {
    http_response_code(404);
    exit(2);
}
require_once dirname(__DIR__) . '/src/autoload.php';
$db = null;
$stage = 'CONFIG';
try {
    if (getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException();
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development') {
        throw new RuntimeException();
    }
    $stage = 'PHYSICAL_SCHEMA';
    $db = ConnectionFactory::make($config);
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
        || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException();
    }
    $stage = 'READ_ONLY_SNAPSHOT';
    if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY') === false
        || !$db->beginTransaction() || !$db->inTransaction()) {
        throw new RuntimeException();
    }
    $stage = 'VERIFY';
    $out = (new DevFiscalChainPreflight())->inspect($db);
    $stage = 'CLOSE_SNAPSHOT';
    if (!$db->rollBack()) throw new RuntimeException();
    $out['environment'] = 'development';
    $out['physical_schema'] = 'sif_dev';
    $out['checked_at'] = (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format(DATE_ATOM);
    echo json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($out['ok'] ? 0 : 1);
} catch (Throwable) {
    try {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    } catch (Throwable) {
        // Connection close releases a read-only transaction.
    }
    echo json_encode([
        'ok' => false, 'status' => 'VERIFICATION_UNAVAILABLE',
        'diagnostic_only' => true, 'unavailable_stage' => $stage,
        'issuance_authorized' => false,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(2);
}
