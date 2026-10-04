<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\{AeatEnvironmentPolicy, ClientCertificate, EvidenceStore, SerialWorker, SoapTransport};
use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "AEAT worker requires CLI.\n");
    exit(1);
}

$environment = (new AeatEnvironmentPolicy())->normalize(
    (string) (getenv('SIF_ENV') ?: 'DEVELOPMENT')
);

if ($environment === 'PREPRODUCTION') {
    if (!in_array('--send-test', $argv, true) || in_array('--send-production', $argv, true)) {
        fwrite(STDERR, "PREPRODUCTION requires --send-test and never accepts --send-production.\n");
        exit(1);
    }
} elseif ($environment === 'PRODUCTION') {
    if (!in_array('--send-production', $argv, true) || in_array('--send-test', $argv, true)) {
        fwrite(STDERR, "PRODUCTION requires --send-production and never accepts --send-test.\n");
        exit(1);
    }
    if (strtoupper(trim((string) (getenv('SIF_AEAT_RELEASE_GATE') ?: ''))) !== 'APPROVED') {
        fwrite(STDERR, "AEAT production release gate is not APPROVED.\n");
        exit(1);
    }
} else {
    fwrite(STDERR, "Real AEAT delivery is disabled outside PREPRODUCTION/PRODUCTION.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $aeat = $config['aeat'];

    $defaultEndpoint = $environment === 'PRODUCTION'
        ? SoapTransport::PRODUCTION_ENDPOINT
        : SoapTransport::TEST_ENDPOINT;

    $transport = new SoapTransport(
        new ClientCertificate($aeat['certificate_path'], $aeat['certificate_password']),
        new EvidenceStore(getenv('SIF_AEAT_EVIDENCE_DIR') ?: ''),
        $aeat['endpoint'] ?: $defaultEndpoint,
        getenv('SIF_AEAT_CA_FILE') ?: null,
        $environment,
        getenv('SIF_AEAT_RELEASE_GATE') ?: ''
    );
    $worker = new SerialWorker(
        ConnectionFactory::make($config),
        $transport,
        $aeat['max_attempts'],
        $aeat['base_retry_seconds'],
        $aeat['max_retry_seconds']
    );
    $result = $worker->runOnce(in_array('--recover-stale', $argv, true));
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (\Throwable $error) {
    // Neither exception traces nor configuration may expose certificate secrets.
    fwrite(STDERR, "AEAT worker failed; check private configuration, environment gate, schema and queue evidence.\n");
    exit(1);
}
