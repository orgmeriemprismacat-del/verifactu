<?php

declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\FiscalAuditChainVerifier;
use Prisma\Sif\Service\FiscalQueueSnapshotVerifier;

// Private CLI only. No repair, migration, claim, queue send or invoice writes.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

$db = null;
try {
    // The operator must supply the original, independently captured anchor.
    // Using the latest surviving row as an anchor would hide lost records.
    if (count($argv) !== 3
        || preg_match('/^[1-9][0-9]{0,18}$/D', $argv[1]) !== 1
        || preg_match('/^[0-9a-f]{64}$/D', $argv[2]) !== 1
        || getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('Invalid scope or original anchor');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development') {
        throw new RuntimeException('Invalid environment');
    }
    $db = ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException('Invalid physical schema');
    }
    if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY') === false
        || !$db->beginTransaction()) {
        throw new RuntimeException('Read-only transaction unavailable');
    }
    $report = (new FiscalAuditChainVerifier())->verify($db);
    $queueReport = (new FiscalQueueSnapshotVerifier())->verify($db);
    $head = $report['head'] ?? null;
    $matches = is_array($head)
        && ($head['LAST_FISCAL_ORDER'] ?? null) === $argv[1]
        && is_string($head['LAST_HASH'] ?? null)
        && hash_equals($argv[2], $head['LAST_HASH']);
    $verified = $matches && ($report['full_chain_verified'] ?? false) === true
        && ($report['warnings'] ?? null) === [];
    $queueVerified = ($queueReport['status'] ?? null) === 'PASS';
    $verified = $verified && $queueVerified;
    if (!$db->rollBack()) {
        throw new RuntimeException('Read-only transaction close failed');
    }
    // Exit zero is chain and queue integrity evidence ONLY, not authorization to issue or send.
    echo json_encode([
        'status' => $verified ? 'CHAIN_AND_QUEUE_VERIFIED_ONLY' : 'RECONCILIATION_REQUIRED',
        'original_anchor_matches' => $matches,
        'audit' => $report,
        'queue_audit' => $queueReport,
        'issuance_authorized' => false,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($verified ? 0 : 1);
} catch (Throwable) {
    try {
        if ($db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
    } catch (Throwable) {
        // Closing the connection also releases a read-only transaction.
    }
    echo '{"status":"VERIFICATION_UNAVAILABLE","issuance_authorized":false}', PHP_EOL;
    exit(2);
}
