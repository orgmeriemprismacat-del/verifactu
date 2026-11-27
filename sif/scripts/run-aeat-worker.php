<?php

use Prisma\Sif\Aeat\{
    AeatReleaseGate,
    ClientCertificate,
    EvidenceStore,
    SerialWorker,
    SoapTransport
};
use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner, AeatOperationalReadinessInspector};
use Prisma\Sif\Service\{AeatPreflight, InvoiceTypeCoverageAuditService};

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "AEAT worker requires CLI.\n");
    exit(1);
}

// Reject typo/duplicate flags before reading private configuration or touching SQL.
$seenOptions = [];
foreach (array_slice($argv, 1) as $option) {
    if (!in_array($option, ['--send-test', '--send-production', '--recover-stale'], true)
        || isset($seenOptions[$option])) {
        fwrite(STDERR, "AEAT worker arguments invalid; no record was sent.\n");
        exit(1);
    }
    $seenOptions[$option] = true;
}
if (isset($seenOptions['--send-test']) === isset($seenOptions['--send-production'])) {
    fwrite(STDERR, "Choose exactly one target: --send-test or --send-production.\n");
    exit(1);
}

// UC-054: the canonical retry parser and private INI loader can fail before
// transport starts. Never disclose private paths through PHP warnings/traces.
set_error_handler(static function (int $severity): never {
    throw new \ErrorException('AEAT worker configuration bootstrap failed.', 0, $severity);
});
try {
    require dirname(__DIR__) . '/src/autoload.php';
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
} catch (\Throwable $exception) {
    fwrite(STDERR, "AEAT worker configuration invalid; no record was sent.\n");
    exit(1);
} finally {
    restore_error_handler();
}

$aeat = $config['aeat'] ?? [];
if (($aeat['send_enabled'] ?? true) !== true) {
    echo json_encode(['ok' => true, 'processed' => false, 'status' => 'DISABLED',
        'reason' => 'AEAT_SEND_DISABLED'], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}
$appEnvironment = strtolower(trim((string) ($config['env'] ?? '')));
$mode = strtolower(trim((string) ($aeat['mode'] ?? 'disabled')));
$allowedTestEnvironments = ['development', 'test', 'preproduction'];

$sendTest = in_array('--send-test', $argv, true);
$sendProduction = in_array('--send-production', $argv, true);
if ($sendTest === $sendProduction) {
    fwrite(
        STDERR,
        "Choose exactly one target: --send-test or --send-production.\n"
    );
    exit(1);
}

$releaseGate = null;

if ($sendTest) {
    if ($mode !== 'test' || !in_array($appEnvironment, $allowedTestEnvironments, true)) {
        fwrite(
            STDERR,
            "AEAT TEST requires SIF_AEAT_MODE=test and SIF_ENV=development|test|preproduction.\n"
        );
        exit(1);
    }
    $expectedEndpoint = SoapTransport::TEST_ENDPOINT;
} else {
    if ($mode !== 'production' || $appEnvironment !== 'production') {
        fwrite(
            STDERR,
            "AEAT production requires SIF_AEAT_MODE=production and SIF_ENV=production.\n"
        );
        exit(1);
    }
    $expectedEndpoint = SoapTransport::PRODUCTION_ENDPOINT;
    try {
        $releaseGate = AeatReleaseGate::fromConfig($aeat, $appEnvironment);
        $releaseGate->assertProductionAllowed($expectedEndpoint);
    } catch (\Throwable $exception) {
        fwrite(STDERR, "AEAT worker release gate denied; no record was sent.\n");
        exit(1);
    }
}

// Explicit DEV send arm, even when invoking the canonical worker directly
// rather than through the Comvive no-argument wrapper. The operational
// inspector itself never arms or sends anything.
if ($sendTest && $appEnvironment === 'development'
    && getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') !== '1') {
    fwrite(STDERR, "AEAT TEST DEV delivery is disabled; no record was sent.\n");
    exit(1);
}

$configuredEndpoint = trim((string) ($aeat['endpoint'] ?? ''));
if ($configuredEndpoint === '' || !hash_equals($expectedEndpoint, $configuredEndpoint)) {
    fwrite(STDERR, "Configured AEAT endpoint does not match selected AEAT mode.\n");
    exit(1);
}

$aeat['runtime_environment'] = $appEnvironment;
$submissionEnvironment = $mode === 'production' ? 'production' : 'preproduction';
$submissionReleaseId = $mode === 'production' && $releaseGate !== null
    ? $releaseGate->releaseId()
    : null;
try {
    $preflight = (new AeatPreflight())->check($aeat);
} catch (\Throwable $exception) {
    fwrite(STDERR, "AEAT worker preflight failed; no record was sent.\n");
    exit(1);
}
if (($preflight['ready'] ?? false) !== true) {
    fwrite(STDERR, "AEAT preflight is not ready; no record was sent.\n");
    exit(1);
}

$stage = 'TRANSPORT_SETUP';
try {
    $transport = new SoapTransport(new ClientCertificate($aeat['certificate_path'], $aeat['certificate_password']),
        new EvidenceStore((string) ($aeat['evidence_directory'] ?? '')),
        $expectedEndpoint,
        getenv('SIF_AEAT_CA_FILE') ?: null,
        $releaseGate
    );
    $stage = 'SIF_DATABASE';
    $db = ConnectionFactory::make($config);
    // AEAT consumes a narrow fiscal runtime contract, not the history of
    // unrelated WEB/discount/USOC migrations. This inspector does NOT read
    // sif_schema_migration or sif_seed_migration and remains fail-closed on
    // missing fiscal tables, integrity constraints or broken global chain.
    $stage = 'AEAT_OPERATIONAL_AUDIT';
    $operational = (new AeatOperationalReadinessInspector())
        ->inspect($db, $appEnvironment);

    // Preserve the pre-existing full deployment audit for PRE/PROD until
    // separately reviewed. DEV AEAT TEST must not depend on 85 unrelated
    // historical ledger rows; it still passes the operational audit above.
    if (in_array($appEnvironment, ['preproduction', 'production'], true)) {
        $stage = 'SCHEMA_AUDIT';
        $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
        if (in_array(false, $schemaChecks, true)) {
            throw new \RuntimeException('SIF schema is not ready for AEAT worker.');
        }
    }

    $stage = 'INVOICE_TYPE_SCOPE';
    $invoiceTypeScope = (new InvoiceTypeCoverageAuditService())->audit($db);
    if (($invoiceTypeScope['f3_absent'] ?? false) !== true) {
        throw new \RuntimeException('SIF invoice type scope is not ready for AEAT worker.');
    }

    $stage = 'SERIAL_WORKER_SETUP';
    $worker = new SerialWorker(
        $db,
        $transport,
        $aeat['max_attempts'],
        $aeat['base_retry_seconds'],
        $aeat['max_retry_seconds'],
        $submissionEnvironment,
        $submissionReleaseId
    );
    $stage = 'QUEUE_PROCESS';
    $result = $worker->runOnce(in_array('--recover-stale', $argv, true));
    $result['aeat_mode'] = $mode;
    $result['schema_policy'] = in_array($appEnvironment, ['preproduction', 'production'], true)
        ? 'AEAT_OPERATIONAL_AND_DEPLOYMENT_AUDIT'
        : 'AEAT_OPERATIONAL_TEST';
    $result['full_global_chain_prechecked'] = ($operational['full_chain_verified'] ?? false) === true;
    if ($mode === 'production' && $releaseGate !== null) {
        $result['release_id'] = $releaseGate->releaseId();
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (\Throwable $error) {
    // A private Comvive wrapper captures stdout. Expose only the fixed
    // processing phase and a bounded reason code, never exception messages,
    // certificate paths, payment data, SOAP payloads or DS_ORDER. In
    // particular SCHEMA_AUDIT is not an AEAT rejection or an attempted send.
    $safeStage = in_array($stage, [
        'TRANSPORT_SETUP','SIF_DATABASE','AEAT_OPERATIONAL_AUDIT',
        'SCHEMA_AUDIT','INVOICE_TYPE_SCOPE','SERIAL_WORKER_SETUP','QUEUE_PROCESS',
    ], true) ? $stage : 'UNKNOWN';
    echo json_encode([
        'ok' => false,
        'processed' => false,
        'status' => 'BLOCKED_OR_FAILED',
        'stage' => $safeStage,
        'reason' => 'AEAT_' . $safeStage . '_FAILED',
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    fwrite(STDERR, "AEAT worker blocked or failed; inspect private preflight and queue evidence.\n");
    exit(1);
}
