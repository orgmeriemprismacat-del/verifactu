<?php

declare(strict_types=1);

/**
 * PAY private CLI. Comvive may select this file with no arguments:
 * default PREFLIGHT is read-only. ENQUEUE requires a private DEV opt-in.
 *
 * This queues verified invoice email work; it NEVER calls SMTP, issues a new
 * invoice, replays Redsys, submits to AEAT, or changes a fiscal document.
 */
if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) http_response_code(404);
    exit(1);
}
if (count($argv) > 2
    || (count($argv) === 2 && $argv[1] !== '--dry-run')) {
    fwrite(STDERR, "Invalid course fiscal invoice planner arguments\n");
    exit(1);
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CourseFiscalInvoiceOutboxPlanner;

try {
    $root = dirname(__DIR__);
    require $root . '/src/autoload.php';
    require $root . '/config/load-runtime-secrets.php';
    $config = require $root . '/config/sif.php';

    $env = (string) ($config['env'] ?? '');
    $requested = getenv('SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE') === '1';
    $dryRun = in_array('--dry-run', $argv, true) || !$requested;
    // No rollout to PRE/PROD until a separate authorization and end-to-end
    // acceptance has been recorded in the canonical decision register.
    if (!$dryRun && $env !== 'development') {
        fwrite(STDERR, "Course invoice automatic enqueue is DEV-only\n");
        exit(1);
    }
    $db = ConnectionFactory::make($config);
    $result = (new CourseFiscalInvoiceOutboxPlanner())->run($db, 20, $dryRun);
    $result['environment'] = $env;
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (\Throwable $error) {
    // Never log PDO errors, SMTP config, fiscal snapshots, addresses or emails.
    fwrite(STDERR, "Course invoice delivery planner failed: " . $error::class . "\n");
    exit(1);
}
