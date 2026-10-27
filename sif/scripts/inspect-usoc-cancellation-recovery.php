<?php

declare(strict_types=1);

/**
 * Read-only UC-013 fiscal/economic recovery diagnostic.
 *
 * Usage: php sif/scripts/inspect-usoc-cancellation-recovery.php --request-id=ID
 * Never marks an action confirmed, never retries a fiscal or bank transaction.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocCancellationRecoveryInspector;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));
if (!in_array($environment, ['local', 'development', 'dev', 'test'], true)) {
    fwrite(STDERR, "Recovery CLI is restricted to local/development/test environments.\n");
    exit(1);
}

try {
    if (count($argv) !== 2 || !str_starts_with($argv[1], '--request-id=')) {
        throw SifException::validation(
            'Usage: php sif/scripts/inspect-usoc-cancellation-recovery.php --request-id=ID'
        );
    }
    $requestId = substr($argv[1], strlen('--request-id='));
    if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $requestId) !== 1) {
        throw SifException::validation('Invalid USOC recovery request ID');
    }

    $db = ConnectionFactory::make($config);
    \Prisma\Sif\Service\PaymentCliReportAudit::start($db, $config, 'inspect-usoc-cancellation-recovery', 'EXPORT');
    $databaseName = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    if (preg_match('/^sif_(?:dev|test)(?:_[a-z0-9_]+)?$/D', $databaseName) !== 1) {
        throw SifException::forbidden(
            'Recovery CLI requires an explicitly named sif_dev or sif_test database'
        );
    }
    $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
    echo json_encode(
        ['ok' => true, 'inspection' => $inspection],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    ), PHP_EOL;

    // 2 signals manual reconciliation needed. Even exit 0 does NOT prove
    // bank settlement: see bank_settlement_verified=false in the report.
    exit($inspection['requires_manual_reconciliation'] ? 2 : 0);
} catch (\Throwable $exception) {
    echo json_encode(
        ['ok' => false, 'error' => $exception->getMessage()],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ), PHP_EOL;
    exit(1);
}
