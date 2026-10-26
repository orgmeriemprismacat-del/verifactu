<?php

declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\PaymentActionTraceRepository;
use Prisma\Sif\Service\PaymentActionReconciliationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$options = ['after-id' => 0, 'limit' => 100, 'minimum-age-seconds' => 900];
$apply = false;
$seen = [];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--apply' && !$apply) {
        $apply = true;
        continue;
    }
    if (preg_match('/^--(after-id|limit|minimum-age-seconds)=(0|[1-9][0-9]{0,17})$/D', $argument, $match) !== 1
        || isset($seen[$match[1]])) {
        fwrite(STDERR, "Usage: reconcile-payment-actions.php [--after-id=0] [--limit=100] [--minimum-age-seconds=900] [--apply]\n");
        exit(1);
    }
    $seen[$match[1]] = true;
    $options[$match[1]] = (int) $match[2];
}

try {
    require dirname(__DIR__) . '/src/autoload.php';
    if ($options['limit'] < 1 || $options['limit'] > 500
        || $options['minimum-age-seconds'] < 60 || $options['minimum-age-seconds'] > 2592000) {
        throw new InvalidArgumentException('Invalid bounds');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    if ($apply && !in_array($config['env'] ?? '', ['local', 'development', 'test', 'preproduction'], true)) {
        throw new RuntimeException('Incident writes unavailable in this environment');
    }
    $db = ConnectionFactory::make($config);
    $result = (new PaymentActionReconciliationService(
        $db, new PaymentActionTraceRepository(), new IncidentRepository()
    ))->run($options['after-id'], $options['limit'], $options['minimum-age-seconds'], $apply);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    // No database details, signed payloads or connection strings in CLI output.
    echo json_encode(['ok' => false, 'error_code' => $exception::class]), PHP_EOL;
    exit(1);
}
