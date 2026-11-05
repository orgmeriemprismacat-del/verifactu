<?php
declare(strict_types=1);

/**
 * Read-only UC-011 WEB/SIF group bridge preflight, never a backfill command.
 * Usage: php sif/scripts/preview-web-sif-invoice-projection-uc011.php UUID
 *
 * Requires DEV only and a SELECT-only WEB_BRIDGE_DEV account for web_dev.
 * No tokens, invoice PDFs, personal data or payment credentials in output.
 *
 * Known reviewed finite-cohort preparation (SELECT-only):
 * --prepare-historical-plan --source-cases=/private/source.json
 * --source-cases-sha256=SHA256 --handoff-zip=/private/reviewed.zip
 * --target-profile=/private/lab-targets.json --target-profile-sha256=SHA256
 * --out-private=/private/new-plan.json
 * Profile: PRISMA_WEB_HISTORICAL_TARGETS_V1, explicit mode isolated-lab or
 * controlled-dev, targets sif/web with database, server_uuid, strict mysql dsn,
 * user and password. LAB additionally binds the owned daemon PID/startticks.
 * Future controlled-dev requires SIF_ENV=development and the existing explicit
 * SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED=1 gate. No PRE/production pair exists.
 * Source SHA selects one finite reviewed cohort; no arbitrary subset or count.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\WebSifInvoiceBridgeReadService;
use Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation;

/** Exact source-backed preparation; no configuration loader or writer is used. */
function prepareHistoricalDocumentaryPlan(array $arguments): array
{
    $options = [];
    foreach (array_slice($arguments, 1) as $argument) {
        if ($argument === '--prepare-historical-plan') {
            if (isset($options['prepare'])) throw new RuntimeException('HISTORICAL_PREPARATION_ARGUMENTS_INVALID');
            $options['prepare'] = true;
            continue;
        }
        if (preg_match('/^--(source-cases|source-cases-sha256|handoff-zip|target-profile|target-profile-sha256|out-private)=(.+)$/D', $argument, $match) !== 1
            || isset($options[$match[1]])) throw new RuntimeException('HISTORICAL_PREPARATION_ARGUMENTS_INVALID');
        $options[$match[1]] = $match[2];
    }
    if (count($options) !== 7 || !isset($options['prepare'], $options['source-cases'], $options['source-cases-sha256'],
        $options['handoff-zip'], $options['target-profile'], $options['target-profile-sha256'], $options['out-private'])) {
        throw new RuntimeException('HISTORICAL_PREPARATION_ARGUMENTS_INVALID');
    }
    // Source bytes, cohort, originals and both target names are checked before
    // PDO can connect. The profile explicitly selects isolated LAB or future DEV.
    $source = WebInvoiceHistoricalPlanPreparation::readSources($options['source-cases'], $options['source-cases-sha256'], $options['handoff-zip']);
    $profile = WebInvoiceHistoricalPlanPreparation::readTargetProfile($options['target-profile'], $options['target-profile-sha256']);
    $connections = [];
    foreach (['sif', 'web'] as $channel) {
        $entry = $profile['targets'][$channel];
        $connections[$channel] = new PDO($entry['dsn'], $entry['user'], $entry['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    $plan = (new WebInvoiceHistoricalPlanPreparation())->prepare($connections['sif'], $connections['web'], $source, $profile['targets'], $profile['mode']);
    // Detect replacement of the source or credential profile during capture.
    if (WebInvoiceHistoricalPlanPreparation::readSources($options['source-cases'], $options['source-cases-sha256'], $options['handoff-zip']) !== $source
        || WebInvoiceHistoricalPlanPreparation::readTargetProfile($options['target-profile'], $options['target-profile-sha256']) !== $profile) {
        throw new RuntimeException('HISTORICAL_PREPARATION_INPUT_CHANGED');
    }
    $sha256 = WebInvoiceHistoricalPlanPreparation::writePrivatePlan($options['out-private'], $plan);
    return ['status' => 'PREPARED_READ_ONLY', 'case_count' => count($plan['cases']), 'plan_sha256' => $sha256,
        'ready_for_write' => false, 'payment_authorized' => false, 'invoice_download_authorized' => false,
        'cross_database_atomic_snapshot' => false];
}

try {
    if (in_array('--prepare-historical-plan', $argv, true)) {
        echo json_encode(prepareHistoricalDocumentaryPlan($argv), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if ($argc !== 2) {
        throw new RuntimeException('ONE_SIF_UUID_REQUIRED');
    }
    $uuid = strtolower(trim((string) $argv[1]));
    if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
        throw new RuntimeException('INVALID_SIF_UUID');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = strtolower(trim((string) ($config['env'] ?? '')));
    if (!in_array($env, ['dev','development'], true)) {
        throw new RuntimeException('DEV_ONLY_PREVIEW');
    }
    $dsn = trim((string) (getenv('WEB_BRIDGE_DEV_DSN') ?: ''));
    $user = trim((string) (getenv('WEB_BRIDGE_DEV_USER') ?: ''));
    $secret = getenv('WEB_BRIDGE_DEV_PASSWORD');
    if ($dsn === '' || $user === '' || !is_string($secret)
        || $secret === '' || preg_match('/(?:^|;)dbname=web_dev(?:;|$)/i', $dsn) !== 1) {
        throw new RuntimeException('WEB_DEV_READ_ONLY_CONFIGURATION_REQUIRED');
    }
    $sif = ConnectionFactory::make($config);
    $web = new PDO($dsn, $user, $secret, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $result = (new WebSifInvoiceBridgeReadService())->preview($sif,$web,$uuid);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    // A preview is *never* an approval to write. EXIT 0 when reviewed response
    // is produced, even if an operator must resolve blocking reasons.
} catch (Throwable $error) {
    error_log('WEB_SIF_BRIDGE_PREVIEW_FAILED:' . get_class($error));
    echo json_encode([
        'status'=>'REVIEW_REQUIRED', 'ready_for_write'=>false,
        'error_code'=>'WEB_SIF_BRIDGE_PREVIEW_UNAVAILABLE',
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(2);
}
