<?php

declare(strict_types=1);

// Finite private worker for state changes after the original receipt (including refunds).
// Scheduling/activation is a separate authorized deployment operation.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySummaryRecoveryService;
use Prisma\Sif\Service\LegacySyncPostCommitVerifier;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$options = getopt('', ['apply', 'max:', 'invoice:']);
$raw = $options['max'] ?? '50';
$target = $options['invoice'] ?? null;
if (!is_string($raw) || !ctype_digit($raw) || (int) $raw < 1 || (int) $raw > 200
    || ($target !== null && (!is_string($target)
        || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $target) !== 1 || isset($options['max'])))) {
    fwrite(STDERR, "Usage: php refresh-legacy-summaries.php [--max=1..200 | --invoice=UUID] [--apply]\n"); exit(2);
}
$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));
$pairs = ['development' => ['sif_dev', 'web_dev'], 'test' => ['sif_test', 'sif_legacy_test'],
    'preproduction' => ['sif_pre', 'web_pre']];
if (!isset($pairs[$environment])) {
    fwrite(STDERR, "UC-047 refresh is disabled for production or unknown environments.\n"); exit(2);
}
try {
    $sif = ConnectionFactory::make($config);
    if ($sif->query('SELECT DATABASE()')->fetchColumn() !== $pairs[$environment][0]) {
        throw new RuntimeException('UC047_SIF_ENVIRONMENT_MISMATCH');
    }
    // Rotate by last checked time, not economic state order. The revision is allocated separately.
    $invoices = $target === null ? $sif->query('SELECT UUID_FACTURA FROM sif_legacy_summary_revision
        ORDER BY LAST_CHECKED_AT, UUID_FACTURA LIMIT ' . (int) $raw)->fetchAll(PDO::FETCH_COLUMN) : [strtolower($target)];
    if (!isset($options['apply'])) {
        echo json_encode(['read_only' => true, 'invoices' => $invoices], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    $reader = ConnectionFactory::makeLegacy($config);
    $web = Uc047LegacyWebWriterConnection::open($config, $reader);
    if ($web->query('SELECT DATABASE()')->fetchColumn() !== $pairs[$environment][1]) {
        throw new RuntimeException('UC047_WEB_ENVIRONMENT_MISMATCH');
    }
    $service = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new LegacySyncRepository()));
    $results = []; $failed = 0;
    foreach ($invoices as $invoice) {
        try {
            $results[] = ['uuid_factura' => $invoice] + $service->refresh($sif, $web, (string) $invoice);
        } catch (Throwable $error) {
            $failed++;
            $results[] = ['uuid_factura' => $invoice, 'status' => 'FAILED', 'code' => $error->getCode()];
            // A persistent bad source must not starve later tracked invoices.
            $touch = $sif->prepare('UPDATE sif_legacy_summary_revision SET LAST_CHECKED_AT = CURRENT_TIMESTAMP(6) WHERE UUID_FACTURA = ?');
            if ($touch === false || !$touch->execute([$invoice])) throw new RuntimeException('UC047_REFRESH_CURSOR_UNAVAILABLE');
        }
    }
    echo json_encode(['ok' => $failed === 0, 'checked' => count($results), 'failed' => $failed, 'results' => $results],
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($failed === 0 ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'UC047_REFRESH_FAILED', 'code' => $error->getCode()]) . PHP_EOL);
    exit(1);
}
