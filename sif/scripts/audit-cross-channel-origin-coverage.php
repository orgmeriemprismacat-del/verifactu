<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CrossChannelOriginCoverageAuditService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = (string) ($config['env'] ?? 'local');
    if ($env === 'production') {
        fwrite(STDERR, "Refusing cross-channel coverage audit with SIF_ENV=production.\n");
        exit(1);
    }

    $db = ConnectionFactory::make($config);
    $result = (new CrossChannelOriginCoverageAuditService())->audit($db);
    $result['environment'] = $env;

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit(0);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
