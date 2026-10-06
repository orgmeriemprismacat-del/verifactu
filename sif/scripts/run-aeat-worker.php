<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Aeat\{
    AeatReleaseGate,
    ClientCertificate,
    EvidenceStore,
    SerialWorker,
    SoapTransport
};
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\AeatPreflight;

$config = require dirname(__DIR__) . '/config/sif.php';
$aeat = $config['aeat'] ?? [];
$appEnvironment = (string) ($config['env'] ?? '');
$aeatMode = (string) ($aeat['mode'] ?? 'disabled');
$allowedTestEnvironments = ['development', 'test', 'preproduction'];

if (PHP_SAPI !== 'cli'
    || $aeatMode !== 'test'
    || !in_array($appEnvironment, $allowedTestEnvironments, true)
    || !in_array('--send-test', $argv, true)) {
    fwrite(STDERR, "Requires CLI, SIF_AEAT_MODE=test, a non-production SIF environment and --send-test.\n");
    exit(1);
}

$sendTest = in_array('--send-test', $argv, true);
$sendProduction = in_array('--send-production', $argv, true);
if ($sendTest === $sendProduction) {
    fwrite(
        STDERR,
        "Choose exactly one target: --send-test or --send-production.\n"
    );
    exit(1);
}

$expectedEndpoint = SoapTransport::TEST_ENDPOINT;
$releaseGate = null;
$mode = 'test';

if (trim((string) ($aeat['endpoint'] ?? '')) !== $expectedEndpoint) {
    fwrite(STDERR, "Configured AEAT endpoint does not match AEAT TEST.\n");
    exit(1);
}

try {
    $transport = new SoapTransport(new ClientCertificate($aeat['certificate_path'], $aeat['certificate_password']),
        new EvidenceStore(getenv('SIF_AEAT_EVIDENCE_DIR') ?: ''),
        $expectedEndpoint,
        getenv('SIF_AEAT_CA_FILE') ?: null,
        $releaseGate
    );
    $worker = new SerialWorker(
        ConnectionFactory::make($config),
        $transport,
        $aeat['max_attempts'],
        $aeat['base_retry_seconds'],
        $aeat['max_retry_seconds']
    );
    $result = $worker->runOnce(in_array('--recover-stale', $argv, true));
    $result['transport_mode'] = $mode;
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
