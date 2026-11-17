<?php

declare(strict_types=1);

// Isolated DEV/AEAT-TEST candidate. NOT a replacement for run-aeat-worker.php.
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    fwrite(STDERR, "AEAT_BATCH20_ARGUMENTS_DENIED\n");
    exit(64);
}

$stage = 'CONFIG';
try {
    require dirname(__DIR__) . '/src/autoload.php';
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
    $aeat = $config['aeat'] ?? [];
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development'
        || ($aeat['mode'] ?? null) !== 'test'
        || getenv('SIF_AEAT_BATCH20_DEV_ENABLED') !== '1'
        || getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') !== '1'
        || ($aeat['endpoint'] ?? null) !== \Prisma\Sif\Aeat\SoapTransport::TEST_ENDPOINT) {
        throw new \RuntimeException('AEAT batch TEST mode is not explicitly authorized.');
    }
    $stage = 'AEAT_PREFLIGHT';
    $readiness = (new \Prisma\Sif\Service\AeatPreflight())->check($aeat);
    if (($readiness['ready'] ?? false) !== true) {
        throw new \RuntimeException('AEAT batch certificate and TEST endpoint not ready.');
    }

    $stage = 'DATABASE';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $operational = (new \Prisma\Sif\Database\AeatOperationalReadinessInspector())
        ->inspect($db, 'development');
    if (($operational['full_chain_verified'] ?? false) !== true) {
        throw new \RuntimeException('AEAT batch global fiscal chain not verified.');
    }
    $scope = (new \Prisma\Sif\Service\InvoiceTypeCoverageAuditService())->audit($db);
    if (($scope['f3_absent'] ?? false) !== true) {
        throw new \RuntimeException('AEAT batch invoice type audit not ready.');
    }

    $stage = 'TRANSPORT';
    $transport = new \Prisma\Sif\Aeat\BatchSoapTransport(
        new \Prisma\Sif\Aeat\ClientCertificate(
            $aeat['certificate_path'], $aeat['certificate_password']
        ),
        new \Prisma\Sif\Aeat\EvidenceStore(
            (string) ($aeat['evidence_directory'] ?? '')
        ),
        \Prisma\Sif\Aeat\SoapTransport::TEST_ENDPOINT,
        getenv('SIF_AEAT_CA_FILE') ?: null
    );
    $stage = 'BATCH_QUEUE';
    $worker = new \Prisma\Sif\Aeat\BatchSerialWorker(
        $db, $transport, (int) ($aeat['max_attempts'] ?? 3)
    );
    $result = $worker->runOnce();
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(($result['ok'] ?? false) === true ? 0 : 1);
} catch (\Throwable $error) {
    // Never expose SQL, NIF, invoice numbers, private paths or SOAP payloads.
    error_log('AEAT_BATCH20_RUN_FAILED ' . $error::class);
    echo json_encode([
        'ok' => false, 'status' => 'BATCH20_BLOCKED_OR_FAILED',
        'stage' => $stage, 'processed' => 0,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
