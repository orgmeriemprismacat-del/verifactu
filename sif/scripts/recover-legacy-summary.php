<?php

declare(strict_types=1);

// Private CLI only. Never call an invoice/payment producer to repair a summary.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySummaryRecoveryService;
use Prisma\Sif\Service\LegacySyncPostCommitVerifier;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$options = getopt('', ['projection:', 'apply', 'reopen', 'actor:', 'reason:']);
$key = $options['projection'] ?? '';
if (!is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1
    || (isset($options['reopen']) && (!isset($options['apply'])
        || !is_string($options['actor'] ?? null) || !is_string($options['reason'] ?? null)))) {
    fwrite(STDERR, "Usage: php recover-legacy-summary.php --projection=SHA256 [--apply [--reopen --actor=ID --reason=CODE]]\n");
    exit(2);
}
$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));
$pairs = ['development' => ['sif_dev', ['web_dev']],
    'test' => ['sif_test', ['sif_legacy_test']],
    'preproduction' => ['sif_pre', ['web_pre']]];
if (!isset($pairs[$environment])) {
    fwrite(STDERR, "UC-047 recovery is restricted to configured DEV/TEST/PRE fixtures; production is disabled.\n");
    exit(2);
}

try {
    $sif = ConnectionFactory::make($config);
    \Prisma\Sif\Service\PaymentCliReportAudit::start($sif, $config, 'recover-legacy-summary', 'SYNC_LEGACY');
    if ($sif->query('SELECT DATABASE()')->fetchColumn() !== $pairs[$environment][0]) {
        throw new RuntimeException('UC-047 SIF environment mismatch');
    }
    $journal = new LegacySummaryProjectionJournal();
    if (!isset($options['apply'])) {
        echo json_encode(['read_only' => true] + $journal->inspect($sif, $key),
            JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    $reader = ConnectionFactory::makeLegacy($config);
    $web = Uc047LegacyWebWriterConnection::open($config, $reader);
    if (!in_array($web->query('SELECT DATABASE()')->fetchColumn(), $pairs[$environment][1], true)) {
        throw new RuntimeException('UC-047 WEB environment mismatch');
    }
    $recovery = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new LegacySyncRepository()), $journal);
    if (isset($options['reopen'])) {
        $recovery->reopen($sif, $key, (string) ($options['actor'] ?? ''), (string) ($options['reason'] ?? ''));
    }
    echo json_encode($recovery->recover($sif, $web, $key), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // Do not print a PDO DSN, driver diagnostics, or private connection details.
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'UC047_RECOVERY_FAILED',
        'code' => $error->getCode()], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
}
