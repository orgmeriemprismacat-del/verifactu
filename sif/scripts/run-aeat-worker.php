<?php

use Prisma\Sif\Aeat\{
    AeatReleaseGate,
    ClientCertificate,
    EvidenceStore,
    SerialWorker,
    SoapTransport
};
use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner};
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

try {
    $transport = new SoapTransport(new ClientCertificate($aeat['certificate_path'], $aeat['certificate_password']),
        new EvidenceStore((string) ($aeat['evidence_directory'] ?? '')),
        $expectedEndpoint,
        getenv('SIF_AEAT_CA_FILE') ?: null,
        $releaseGate
    );
    $db = ConnectionFactory::make($config);
    $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
    if (in_array(false, $schemaChecks, true)) {
        throw new \RuntimeException('SIF schema is not ready for AEAT worker.');
    }

    $invoiceTypeScope = (new InvoiceTypeCoverageAuditService())->audit($db);
    if (($invoiceTypeScope['f3_absent'] ?? false) !== true) {
        throw new \RuntimeException('SIF invoice type scope is not ready for AEAT worker.');
    }

    $worker = new SerialWorker(
        $db,
        $transport,
        $aeat['max_attempts'],
        $aeat['base_retry_seconds'],
        $aeat['max_retry_seconds'],
        $submissionEnvironment,
        $submissionReleaseId
    );
    $result = $worker->runOnce(in_array('--recover-stale', $argv, true));
    $result['aeat_mode'] = $mode;
    if ($mode === 'production' && $releaseGate !== null) {
        $result['release_id'] = $releaseGate->releaseId();
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (\Throwable $error) {
    // Neither exception traces nor configuration may expose certificate or release-file paths.
    fwrite(
        STDERR,
        "AEAT worker blocked or failed; check private configuration, release gate, schema and queue evidence.\n"
    );
    exit(1);
}
