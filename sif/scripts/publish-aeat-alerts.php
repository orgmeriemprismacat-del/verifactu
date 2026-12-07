<?php

declare(strict_types=1);


use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\AeatOperationalAlertPublisher;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

// Private INI warnings must never reach cron output or a shared error log.
set_error_handler(static function (int $severity): never {
    throw new \ErrorException('AEAT alert publisher operation failed', 0, $severity);
});
try {
    require dirname(__DIR__) . '/src/autoload.php';
    $publish = false;
    $dryRun = false;
    $limit = 20;
    $seen = [];
    foreach (array_slice($argv, 1) as $argument) {
        $name = explode('=', $argument, 2)[0];
        if (isset($seen[$name])) {
            throw new \InvalidArgumentException('Duplicate AEAT alert publisher argument');
        }
        $seen[$name] = true;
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
        'error' => 'AEAT alert publisher blocked or failed; check private configuration and event evidence',
    ], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
}
