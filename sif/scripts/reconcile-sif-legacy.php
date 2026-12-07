<?php

declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\LegacyReconciliationComparisonService;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';
try {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (!preg_match('/^--(enrollments|key|actor|request|correlation|reason)=(.+)$/D', $argument, $match)
            || isset($options[$match[1]])) throw new InvalidArgumentException('Invalid arguments');
        $options[$match[1]] = $match[2];
    }
    foreach (['enrollments', 'key', 'actor', 'request', 'correlation', 'reason'] as $name) {
        if (!isset($options[$name])) throw new InvalidArgumentException('Missing argument');
    }
    if (!preg_match('/^[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9}){0,499}$/D', $options['enrollments'])) {
        throw new InvalidArgumentException('Invalid scope');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (!in_array($config['env'] ?? '', ['local', 'test', 'development', 'preproduction'], true)) {
        throw new RuntimeException('Reconciliation unavailable in this environment');
    }
    // CLI access is the process authorization boundary; never expose this as an HTTP adapter.
    $result = (new LegacyReconciliationComparisonService(ConnectionFactory::make($config), ConnectionFactory::makeLegacy($config)))
        ->compare(array_map('intval', explode(',', $options['enrollments'])), $options['key'], [
            'can_reconcile' => true, 'actor_id' => $options['actor'], 'request_id' => $options['request'],
            'correlation_id' => $options['correlation'], 'reason' => $options['reason'], 'environment' => $config['env'],
        ]);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // Exception details can contain SQL, server addresses or personal data.
    fwrite(STDERR, json_encode(['ok' => false, 'error_code' => $error::class, 'status' => $error->getCode()]) . PHP_EOL);
    exit(1);
}
