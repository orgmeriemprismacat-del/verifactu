<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Aeat\{ClientCertificate, EvidenceStore, SerialWorker, SoapTransport};
use Prisma\Sif\Database\ConnectionFactory;

$environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
$sendTest = in_array('--send-test', $argv, true);
$sendProduction = in_array('--send-production', $argv, true);
$productionReleaseApproved = (string) (getenv('SIF_AEAT_PRODUCTION_RELEASE_APPROVED') ?: '') === '1';

if (PHP_SAPI !== 'cli'
    || !in_array($environment, ['preproduction', 'production'], true)
    || ($environment === 'preproduction' && (!$sendTest || $sendProduction))
    || ($environment === 'production' && (!$sendProduction || $sendTest || !$productionReleaseApproved))
) {
    fwrite(
        STDERR,
        "Requires CLI and an explicit environment-matching flag: "
        . "SIF_ENV=preproduction --send-test, or SIF_ENV=production --send-production "
        . "with SIF_AEAT_PRODUCTION_RELEASE_APPROVED=1.\n"
    );
    exit(1);
}
try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $aeat = $config['aeat'];
    $transport = new SoapTransport(new ClientCertificate($aeat['certificate_path'], $aeat['certificate_password']),
        new EvidenceStore(getenv('SIF_AEAT_EVIDENCE_DIR') ?: ''),
        $aeat['endpoint'] ?: ($environment === 'production'
            ? SoapTransport::PRODUCTION_ENDPOINT
            : SoapTransport::TEST_ENDPOINT),
        getenv('SIF_AEAT_CA_FILE') ?: null,
        $environment);
    $worker = new SerialWorker(ConnectionFactory::make($config), $transport,
        $aeat['max_attempts'], $aeat['base_retry_seconds'], $aeat['max_retry_seconds']);
    $result = $worker->runOnce(in_array('--recover-stale', $argv, true));
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (\Throwable $error) {
    // Neither exception traces nor configuration may expose certificate secrets.
    fwrite(STDERR, "AEAT worker failed; check private configuration, schema and queue evidence.\n");
    exit(1);
}
