<?php
declare(strict_types=1);

/**
 * UC029 postcommit WEB projection recovery worker.
 *
 * DEV-only, private CLI or cron; no HTTP invocation, no fixture creation,
 * no invoice issuance, credit spend, SMTP or Redsys interaction.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$root = dirname(__DIR__);
require_once $root . '/config/load-runtime-secrets.php';
require_once $root . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\Uc029CourseCreditHandoff;

if (getenv('SIF_ENV') !== 'development'
    || getenv('SIF_UC029_REAL_CREDIT_DEV_ENABLED') !== '1') {
    fwrite(STDERR, "UC029_RECOVERY_DISABLED\n");
    exit(2);
}

$max = 5;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--max=(\d{1,2})$/D', $arg, $m) !== 1
        || (int)$m[1] < 1 || (int)$m[1] > 20) {
        fwrite(STDERR, "UC029_INVALID_ARGS\n");
        exit(2);
    }
    $max = (int)$m[1];
}

try {
    $config = require $root . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException('UC029_PHYSICAL_DB_DENIED');
    }
    $query = $db->prepare(
        "SELECT UUID_COMMAND FROM uc029_course_credit_handoff
         WHERE STATUS='PENDING_WEB' ORDER BY CREATED_AT,UUID_COMMAND LIMIT $max"
    );
    $query->execute();
    $commands = $query->fetchAll(PDO::FETCH_COLUMN);
    $synced = 0; $pending = 0;
    foreach ($commands as $commandId) {
        try {
            // Per-command connections prevent accidental reuse of a stale
            // transaction snapshot after a retry or previous failed attempt.
            Uc029CourseCreditHandoff::project(
                ConnectionFactory::make($config),
                ConnectionFactory::makeLegacy($config),
                (string)$commandId
            );
            ++$synced;
        } catch (Throwable $error) {
            ++$pending;
            try {
                Uc029CourseCreditHandoff::markRetryableFailure(
                    ConnectionFactory::make($config), (string)$commandId
                );
            } catch (Throwable $ignored) {}
            // The private log uses a fixed code. Never output PII or SQL.
            error_log('UC029_CREDIT_WEB_PROJECTION_PENDING');
        }
    }
    echo json_encode([
        'ok'=>$pending===0,'selected'=>count($commands),
        'synced'=>$synced,'pending'=>$pending
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit($pending===0 ? 0 : 3);
} catch (Throwable $error) {
    error_log('UC029_CREDIT_RECOVERY_UNAVAILABLE');
    fwrite(STDERR, "UC029_RECOVERY_UNAVAILABLE\n");
    exit(3);
}
