<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Service\InvoicePdfJobRecoveryService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = strtolower(trim((string) ($config['env'] ?? '')));
    $args = array_slice($argv, 1);
    $apply = in_array('--apply', $args, true);
    $limit = 100;
    $confirmedEnv = null;
    foreach ($args as $arg) {
        if (preg_match('/^--limit=([0-9]{1,3})$/D', $arg, $matches)) {
            $limit = max(1, min(500, (int) $matches[1]));
        } elseif (str_starts_with($arg, '--confirm-env=')) {
            $confirmedEnv = strtolower(substr($arg, strlen('--confirm-env=')));
        } elseif ($arg !== '--apply') {
            throw new RuntimeException('Invalid argument. Use --limit=N and --apply --confirm-env=ENV');
        }
    }

    // A dry run is the default. Explicit environment confirmation prevents
    // accidentally promoting a maintenance command against another SIF DB.
    if ($apply && ($env === '' || !hash_equals($env, (string) $confirmedEnv))) {
        throw new RuntimeException('Apply requires --confirm-env matching the active SIF_ENV');
    }

    $db = ConnectionFactory::make($config);
    $service = new InvoicePdfJobRecoveryService(
        $db,
        new TransactionRunner($db),
        new DocumentJobRepository(),
        new InvoiceDocumentSnapshotRepository(),
        (string) ($config['documents']['generator_version'] ?? '')
    );
    $result = $service->run($limit, $apply);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'PDF recovery failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
