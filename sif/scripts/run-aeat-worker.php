<?php

use Prisma\Sif\Aeat\{
    AeatReleaseGate,
    ClientCertificate,
    EvidenceStore,
    SerialWorker,
    SoapTransport
};
use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner, AeatDevTestKnownDriftGate};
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
    $stage = 'SCHEMA_AUDIT';
    $migrationRunner = new MigrationRunner(dirname(__DIR__) . '/database');
    $schemaChecks = $migrationRunner->inspect($db);
    $devTestKnownDrift = null;
    if (in_array(false, $schemaChecks, true)) {
        // This exception is opt-in, limited to the exact observed sif_dev
        // drift and AEAT TEST. It is NOT a successful migration audit, and is
        // NEVER accepted for production, PRE or general-purpose test schemas.
        // Its gate independently verifies the full global fiscal chain.
        if (!AeatDevTestKnownDriftGate::enabled($config)) {
            throw new \RuntimeException('SIF schema is not ready for AEAT worker.');
        }
        $devTestKnownDrift = (new AeatDevTestKnownDriftGate())
            ->assertReady($db, $migrationRunner, $schemaChecks);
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
    $result['schema_policy'] = $devTestKnownDrift !== null
        ? 'LIMITED_DEV_AEAT_TEST_KNOWN_DRIFT'
        : 'STRICT_MIGRATION_AUDIT';
    $result['full_global_chain_prechecked'] = $devTestKnownDrift !== null
        && ($devTestKnownDrift['full_chain_verified'] ?? false) === true;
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
        'TRANSPORT_SETUP','SIF_DATABASE','SCHEMA_AUDIT',
        'INVOICE_TYPE_SCOPE','SERIAL_WORKER_SETUP','QUEUE_PROCESS',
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
