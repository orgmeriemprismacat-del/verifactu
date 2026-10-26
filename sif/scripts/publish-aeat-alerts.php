<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\AeatOperationalAlertPublisher;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

try {
    $publish = false;
    $dryRun = false;
    $limit = 20;
    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--publish') {
            $publish = true;
        } elseif ($argument === '--dry-run') {
            $dryRun = true;
        } elseif (preg_match('/^--limit=([1-9][0-9]{0,2})$/D', $argument, $match) === 1) {
            $limit = (int) $match[1];
        } else {
            throw new \InvalidArgumentException('Unknown AEAT alert publisher argument');
        }
    }
    if (($publish && $dryRun) || $limit > 100) {
        throw new \InvalidArgumentException('Choose --publish or --dry-run, with limit 1..100');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $alerts = $config['aeat_alerts'] ?? [];
    if ($publish && ($alerts['enabled'] ?? false) !== true) {
        throw new \RuntimeException('AEAT panel alert publication is disabled');
    }
    $role = trim((string) ($alerts['publisher_role'] ?? ''));
    if ($role === '') {
        throw new \RuntimeException('AEAT alert publisher role must be explicitly configured');
    }
    $service = new AeatOperationalAlertPublisher(
        ConnectionFactory::make($config),
        (array) ($config['dashboard'] ?? []),
        (array) ($alerts['target_roles'] ?? []),
        (string) $config['env']
    );
    $result = $service->processBatch([
        'actor_id' => 'sif-aeat-alert-publisher',
        'actor_type' => 'SYSTEM',
        'roles' => [$role],
    ], $limit, !$publish);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (\Throwable $error) {
    // CLI diagnostics never print PDO errors or connection credentials.
    fwrite(STDERR, json_encode([
        'ok' => false,
        'error' => $error instanceof \PDOException ? 'AEAT alert database operation failed' : $error->getMessage(),
    ], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
}
