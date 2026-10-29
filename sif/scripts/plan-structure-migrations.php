<?php

declare(strict_types=1);

/** Read-only bridge from the existing offline plan to canonical SIF inspectors. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\StructureMigrationPlan;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(2);
}
$options = getopt('', ['reviewed-plan:', 'expected-plan-sha256:', 'live-readonly',
    'expected-schema:', 'expected-server-uuid:']);
try {
    $path = (string) ($options['reviewed-plan'] ?? '');
    $expectedHash = (string) ($options['expected-plan-sha256'] ?? '');
    if ($path === '' || !is_file($path) || is_link($path) || filesize($path) > 4 * 1024 * 1024
        || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1
    ) {
        throw new InvalidArgumentException('EXPLICIT_REVIEWED_PLAN_AND_SHA256_REQUIRED');
    }
    $bytes = file_get_contents($path);
    if (!is_string($bytes) || !hash_equals($expectedHash, hash('sha256', $bytes))) {
        throw new RuntimeException('REVIEWED_PLAN_CONTENT_CHANGED');
    }
    $plan = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($plan)) {
        throw new InvalidArgumentException('INVALID_REVIEWED_PLAN_JSON');
    }
    $planner = new StructureMigrationPlan(new MigrationRunner(dirname(__DIR__) . '/database'));
    if (array_key_exists('live-readonly', $options)) {
        $schema = trim((string) ($options['expected-schema'] ?? ''));
        $uuid = trim((string) ($options['expected-server-uuid'] ?? ''));
        if (!in_array($schema, ['sif_dev', 'sif_test', 'sif_pre'], true)
            && preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D', $schema) !== 1
        ) {
            throw new InvalidArgumentException('NONPRODUCTION_EXPLICIT_SCHEMA_REQUIRED');
        }
        if (preg_match('/^[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}$/D', $uuid) !== 1
            || !getenv('SIF_DB_DSN')
        ) {
            throw new InvalidArgumentException('EXPLICIT_SERVER_UUID_AND_DSN_REQUIRED');
        }
        $config = require dirname(__DIR__) . '/config/sif.php';
        if (!in_array($config['env'] ?? null, ['local', 'test', 'development', 'preproduction'], true)) {
            throw new RuntimeException('NONPRODUCTION_ENVIRONMENT_REQUIRED');
        }
        $result = $planner->inspect(ConnectionFactory::make($config), $plan, $schema, $uuid);
    } else {
        if (isset($options['expected-schema']) || isset($options['expected-server-uuid'])) {
            throw new InvalidArgumentException('LIVE_TARGET_OPTIONS_REQUIRE_LIVE_READONLY');
        }
        $result = $planner->fromReviewedPlan($plan);
    }
    $result['reviewed_plan_file_sha256'] = $expectedHash;
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    // A generated plan is not a GO or an application authorization.
    exit(1);
} catch (Throwable $exception) {
    // Avoid publishing credentials or server errors through the operational CLI.
    $message = $exception->getMessage();
    $code = preg_match('/^[A-Z][A-Z0-9_]+$/D', $message) === 1
        ? $message : 'SIF_STRUCTURE_PLAN_BLOCKED_REVIEW_INPUTS';
    fwrite(STDERR, json_encode(['ok' => false, 'read_only' => true,
        'application_allowed' => false, 'error_code' => $code], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(2);
}
