<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Service\FiscalRecordLegacyCliWriteGate;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process fiscal records with SIF_ENV=production.\n");
    exit(1);
}

try {
    // The historical writer does not bind UC-074 human approval. Never run it
    // outside a disposable, explicitly opted-in local test database.
    (new FiscalRecordLegacyCliWriteGate())->assertAllowed(
        (string) ($config['env'] ?? ''),
        getenv('SIF_UC074_LEGACY_CLI_TEST_OPT_IN'),
        (string) ($config['db']['dsn'] ?? '')
    );
    [$recordType, $selector, $input] = (new \Prisma\Sif\Cli\FiscalRecordArguments())->parse(array_slice($argv, 1));
    $sifDb = ConnectionFactory::make($config);
    $service = new FiscalRecordService(
        new TransactionRunner($sifDb),
        new ManualPaymentInvoiceRepository(),
        new FiscalRecordRepository(new HashCalculator()),
        new FiscalRecordPayloadBuilder(),
        null,
        null,
        FiscalRecordLegacyTestAuthorization::forIsolatedTest(
            (string) ($config['env'] ?? ''),
            (string) ($config['db']['dsn'] ?? '')
        )
    );
    $byUuid = $selector['type'] === 'uuid';

    if ($recordType === 'ANULACIO') {
        $result = $byUuid
            ? $service->createCancellationByUuid($selector['value'], $input)
            : $service->createCancellationByNumVisible($selector['value'], $input);
    } else {
        $result = $byUuid
            ? $service->createSubsanationByUuid($selector['value'], $input)
            : $service->createSubsanationByNumVisible($selector['value'], $input);
    }

    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
