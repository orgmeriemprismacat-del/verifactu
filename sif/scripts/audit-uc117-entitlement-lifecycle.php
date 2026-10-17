<?php

declare(strict_types=1);

/**
 * CLI-only, read-only SIF entitlement lifecycle counters. No identifiers,
 * holders, codes, values, or personal data in the output.
 * No migrations, SMTP, payments, callbacks or AEAT operations.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CommercialEntitlementLifecycleAudit;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (count($argv) !== 2 || $argv[1] !== '--read-only') {
    fwrite(STDERR, "Usage: php sif/scripts/audit-uc117-entitlement-lifecycle.php --read-only\n");
    exit(2);
}
$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));
$expected = [
    'development' => 'sif_dev',
    'test' => 'sif_test',
    'preproduction' => 'sif_pre',
    'production' => 'factures',
][$environment] ?? '';
if ($expected === '' || trim((string) getenv('SIF_DB_DSN')) === '') {
    fwrite(STDERR, "UC117: explicit SIF environment and SIF_DB_DSN required.\n");
    exit(2);
}
// Production inspection is never implicit, even though it is read-only.
if ($environment === 'production'
    && getenv('SIF_UC117_EXPECTED_DATABASE') !== 'factures') {
    fwrite(STDERR, "UC117: production requires SIF_UC117_EXPECTED_DATABASE=factures.\n");
    exit(2);
}
$db = null;
try {
    $db = ConnectionFactory::make($config);
    if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== $expected) {
        throw new RuntimeException('UC117_DATABASE_MISMATCH');
    }
    // On MySQL the next transaction is enforced read-only by the server.
    if ($db->exec('SET TRANSACTION READ ONLY') === false || !$db->beginTransaction()) {
        throw new RuntimeException('UC117_READ_ONLY_TRANSACTION_FAILED');
    }
    try {
        $result = (new CommercialEntitlementLifecycleAudit())->inspect($db);
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
    $result['environment'] = $environment;
    $result['database'] = $expected;
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit($result['structural_checks_passed'] ? 0 : 1);
} catch (Throwable $exception) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    // Never include exception message: it may carry DSN, SQL data or secrets.
    fwrite(STDERR, "UC117_AUDIT_UNAVAILABLE [" . get_class($exception) . "]\n");
    exit(2);
}
