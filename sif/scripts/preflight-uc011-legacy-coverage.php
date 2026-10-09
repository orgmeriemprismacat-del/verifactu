<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "UC-011 preflight can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));
if (in_array($env, ['prod', 'production'], true)) {
    fwrite(STDERR, "UC-011 migration preflight refuses production.\n");
    exit(1);
}

try {
    $db = ConnectionFactory::make($config);
    $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
    $report['environment'] = $env;
    echo json_encode($report,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ), PHP_EOL;
    exit($report['ready_for_schema_migration'] ? 0 : 2);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false, 'read_only' => true, 'production_authorized' => false,
        'error' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
