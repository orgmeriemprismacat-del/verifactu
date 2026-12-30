<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/WebRuntimeSecrets.php');


/**
 * UC-020b DEV-only, manually invoked reconciliation of WEB pending -> SIF stage.
 * Default: read-only inventory. Optional --execute retries the SAME signed
 * idempotent stage (no enrollment, IDPAG, payment, SMTP, invoice or DDL).
 * This is NOT a cron/worker deployment and does not set any feature flag.
 *
 * php web/scripts/uc020b-recover-pending-stage.php [--after=ID] [--limit=1..50]
 * php web/scripts/uc020b-recover-pending-stage.php --execute [--after=ID] [--limit=1..50]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

$after = 0;
$limit = 20;
$execute = false;
$used = [];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--execute') {
        $key = 'execute';
        $execute = true;
    } elseif (preg_match('/^--(after|limit)=([0-9]{1,10})$/D', $argument, $match) === 1) {
        $key = $match[1];
        $number = (int) $match[2];
        if ((string) $number !== ltrim($match[2], '0') && $match[2] !== '0') {
            fwrite(STDERR, "Invalid numeric argument.\n");
            exit(2);
        }
        if ($key === 'after') $after = $number;
        else $limit = $number;
    } else {
        fwrite(STDERR, "Usage: --after=ID --limit=1..50 [--execute]\n");
        exit(2);
    }
    if (isset($used[$key])) {
        fwrite(STDERR, "Duplicate option.\n");
        exit(2);
    }
    $used[$key] = true;
}

$result = [
    'scope' => 'UC020B_WEB_PENDING_STAGE_RECOVERY_DEV',
    'mode' => $execute ? 'SIGNED_STAGE_RETRY' : 'READ_ONLY',
    'ok' => false,
    'payments_enabled' => false,
    'fiscal_authorized' => false,
    'migrations_applied' => false,
];
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
        throw new RuntimeException('UC020B_RECOVERY_DEV_ONLY', 503);
    }
    if ($after < 0 || $after > 2147483647 || $limit < 1 || $limit > 50) {
        throw new RuntimeException('UC020B_RECOVERY_RANGE_INVALID', 422);
    }
    if ($execute && (getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') !== '1'
        || getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED') !== '1')) {
        throw new RuntimeException('UC020B_RECOVERY_EXECUTION_DISABLED', 503);
    }

    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    require_once PrismaWebLayout::path('inc/UC020bPendingStageRecovery.php');
    if ($execute) require_once PrismaWebLayout::path('inc/UC020bWebStageClient.php');
    $client = $execute ? UC020bWebStageClient::fromEnvironment() : null;
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev') || str_starts_with($config['host'], 'p:')) {
        throw new RuntimeException('UC020B_RECOVERY_DB_CONFIG_UNSAFE', 503);
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'], $config['port'], $config['name']);
    $db = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    unset($dsn, $config);

    $scan = (new UC020bPendingStageRecovery($db))->scan($after, $limit);
    $result['scanned'] = $scan['scanned'];
    $result['skipped_resolved'] = $scan['skipped'];
    $result['last_id'] = $scan['last_id'];
    $result['candidate_count'] = count($scan['candidates']);
    // Internal enrollment identifiers only; NEVER output the replay hash,
    // document type, names, identities, PII, signed headers or credentials.
    $result['candidate_ids'] = array_column($scan['candidates'], 'id_insc');
    $result['staged'] = 0;
    $result['reused'] = 0;
    if ($execute) {
        $result['ok'] = false;
        foreach ($scan['candidates'] as $candidate) {
            $result['attempted_id'] = $candidate['id_insc'];
            $reply = UC020bPendingStageRecovery::replay(
                $candidate,
                static fn (int $id, string $hash): array => $client->stage($id, $hash)
            );
            ++$result['staged'];
            if ($reply['idempotency_reused']) ++$result['reused'];
            unset($result['attempted_id']);
        }
    }
    $result['ok'] = true;
} catch (Throwable) {
    $result['error'] = 'RECOVERY_UNAVAILABLE_OR_REQUIRES_RECONCILIATION';
    // Do not log provider errors, HMAC, SOAP, DB DSN, request hash or PII.
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
exit($result['ok'] ? 0 : 1);
