<?php

declare(strict_types=1);

/**
 * UC-111 A111-04: controlled grant issuance AFTER JASOM full-payment SIF
 * reconciliation. No scheduler, HMAC endpoint, mail, payment or invoice writes.
 * This CLI remains inert unless both --execute and environment flag are set.
 * It is intentionally a bounded MANUAL batch, not an endless polling worker.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\NovicePromotionGrantExecutionGate;
use Prisma\Sif\Service\NovicePromotionGrantReconciler;
use Prisma\Sif\Service\NovicePromotionGrantService;

if (in_array('--help', array_slice($argv, 1), true)) {
    echo "Usage: php sif/scripts/process-novice-grants.php [--preview|--execute] [--limit=1..500]\n";
    exit(0);
}

try {
    $environment = (string) (getenv('SIF_ENV') ?: '');
    $plan = NovicePromotionGrantExecutionGate::plan(
        array_slice($argv, 1),
        $environment,
        getenv('SIF_NOVICE_GRANT_EXECUTION_ENABLED') === '1',
        getenv('SIF_NOVICE_GRANT_PRODUCTION_ENABLED') === '1'
    );
    if (!$plan['execute']) {
        echo json_encode([
            'ok' => true,
            'mode' => 'PREVIEW_ONLY',
            'execution_performed' => false,
            'environment' => $environment,
            'max_batch' => $plan['limit'],
            'note' => 'No DB connected. This is a configuration preview, not grant eligibility.',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
        exit(0);
    }

    // Load credential boundary only after the explicit execute gate passes.
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (($config['env'] ?? null) !== $environment) {
        throw new RuntimeException('UC111_GRANT_ENVIRONMENT_CHANGED', 503);
    }
    $db = ConnectionFactory::make($config);
    $database = $db->query('SELECT DATABASE()')->fetchColumn();
    if (!is_string($database)) {
        throw new RuntimeException('UC111_GRANT_DATABASE_UNAVAILABLE', 503);
    }
    NovicePromotionGrantExecutionGate::assertActualDatabase($environment, $database);

    $outcome = (new NovicePromotionGrantReconciler(
        new NovicePromotionGrantService(new UuidGenerator())
    ))->run($db, $plan['limit']);
    $safe = NovicePromotionGrantExecutionGate::safeSummary($outcome);
    echo json_encode([
        'mode' => 'EXECUTED',
        'environment' => $environment,
        'batch_limit' => $plan['limit'],
        'execution_performed' => true,
    ] + $safe, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
    exit($safe['ok'] ? 0 : 2);
} catch (Throwable $error) {
    // Never emit SQL, UUIDs, enrollment identifiers or any secrets.
    fwrite(STDERR, "UC111 post-payment grant batch NOT COMPLETE; review required.\n");
    exit(3);
}
