<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$internalApi = $config['internal_api'] ?? [];
$clockSkew = max(30, min(900, (int) ($internalApi['max_clock_skew_seconds'] ?? 300)));
$retentionSeconds = (int) ($internalApi['replay_retention_seconds'] ?? 86400);
$minimumRetention = max(3600, $clockSkew * 4);
$apply = in_array('--apply', $argv, true);

if ($retentionSeconds < $minimumRetention) {
    fwrite(
        STDERR,
        "Replay retention must be at least {$minimumRetention} seconds for the configured clock skew.\n"
    );
    exit(1);
}

$db = ConnectionFactory::make($config);
$cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
    ->sub(new DateInterval('PT' . $retentionSeconds . 'S'))
    ->format('Y-m-d H:i:s');

$countStmt = $db->prepare(
    'SELECT COUNT(*) FROM internal_api_request WHERE RECORDED_AT < ?'
);
$countStmt->execute([$cutoff]);
$candidates = (int) $countStmt->fetchColumn();
$deleted = 0;

if ($apply && $candidates > 0) {
    $deleteStmt = $db->prepare(
        'DELETE FROM internal_api_request WHERE RECORDED_AT < ?'
    );
    $deleteStmt->execute([$cutoff]);
    $deleted = $deleteStmt->rowCount();
}

echo json_encode([
    'ok' => true,
    'scope' => 'internal-api-replay-retention',
    'apply' => $apply,
    'clock_skew_seconds' => $clockSkew,
    'minimum_retention_seconds' => $minimumRetention,
    'retention_seconds' => $retentionSeconds,
    'cutoff_utc' => $cutoff,
    'candidate_rows' => $candidates,
    'deleted_rows' => $deleted,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
