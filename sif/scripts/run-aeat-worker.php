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

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "AEAT worker can only run from CLI.\n");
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

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $aeat = $config['aeat'];
    $runtimeEnvironment = strtolower(trim((string) ($config['env'] ?? 'local')));
    $mode = strtolower(trim((string) ($aeat['transport_mode'] ?? '')));
    $releaseGate = null;

    if ($sendTest) {
        if ($runtimeEnvironment !== 'preproduction' || $mode !== 'test') {
            throw new \RuntimeException(
                'AEAT TEST requires SIF_ENV=preproduction and SIF_AEAT_TRANSPORT_MODE=test.'
            );
        }
        $expectedEndpoint = SoapTransport::TEST_ENDPOINT;
    } else {
        if ($runtimeEnvironment !== 'production' || $mode !== 'production') {
            throw new \RuntimeException(
                'AEAT PROD requires SIF_ENV=production and SIF_AEAT_TRANSPORT_MODE=production.'
            );
        }
        $expectedEndpoint = SoapTransport::PRODUCTION_ENDPOINT;
        $releaseGate = AeatReleaseGate::fromConfig($aeat, $runtimeEnvironment);
        // Worker boundary check. SoapTransport repeats the same gate check so a
        // direct transport construction cannot bypass release authorization.
        $releaseGate->assertProductionAllowed($expectedEndpoint);
    }

    $configuredEndpoint = trim((string) ($aeat['endpoint'] ?? ''));
    if ($configuredEndpoint === '' || !hash_equals($expectedEndpoint, $configuredEndpoint)) {
        throw new \RuntimeException('Configured AEAT endpoint does not match selected transport mode.');
    }

    $aeat['runtime_environment'] = $runtimeEnvironment;
    $preflight = (new AeatPreflight())->check($aeat);
    if (($preflight['ready'] ?? false) !== true) {
        throw new \RuntimeException('AEAT worker preflight is not ready for the selected transport mode.');
    }

    $transport = new SoapTransport(
        new ClientCertificate($aeat['certificate_path'], $aeat['certificate_password']),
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
