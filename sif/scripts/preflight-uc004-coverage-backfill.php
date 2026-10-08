<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\InvoiceBeforePaymentCoverageBackfillAuditService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = (string) ($config['env'] ?? 'local');

    if ($env === 'production') {
        fwrite(STDERR, "Refusing UC-004 coverage backfill audit with SIF_ENV=production.\n");
        exit(1);
    }

    $db = ConnectionFactory::make($config);
    $result = (new InvoiceBeforePaymentCoverageBackfillAuditService())->audit($db);
    $result['environment'] = $env;
    $result['production_authorized'] = false;
    $result['decision'] = ($result['safe_for_backfill'] ?? false)
        ? 'SAFE_FOR_UC004_COVERAGE_BACKFILL'
        : 'RECONCILIATION_REQUIRED_BEFORE_BACKFILL';

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit(($result['safe_for_backfill'] ?? false) ? 0 : 2);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
