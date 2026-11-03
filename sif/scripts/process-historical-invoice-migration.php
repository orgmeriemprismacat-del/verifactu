<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$targetDsn = (string) ($config['db']['dsn'] ?? '');
if (!in_array($environment, ['dev', 'development'], true)
    || preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/i', $targetDsn) !== 1) {
    fwrite(STDERR, "UC011_WRITE_REQUIRES_EXPLICIT_SIF_DEV\n");
    exit(1);
}

$args = array_slice($argv, 1);
$confirmation = array_values(array_filter(
    $args, static fn (string $arg): bool => str_starts_with($arg, '--confirm=')
));
if (count($confirmation) !== 1
    || $confirmation[0] !== '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV') {
    fwrite(STDERR, "UC011_EXPLICIT_DEV_CONFIRMATION_REQUIRED\n");
    exit(1);
}
$payloadFile = payloadFile($args, 'process');

try {
    $payload = readPayloadFile($payloadFile);
    $sifDb = ConnectionFactory::make($config);
    if ((string) $sifDb->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw SifException::unavailable('UC011_DESTINATION_MUST_BE_SIF_DEV');
    }
    $service = new HistoricalInvoiceMigrationService(
        new TransactionRunner($sifDb),
        new HistoricalInvoicePayloadBuilder(),
        new HistoricalInvoiceMigrationRepository(new UuidGenerator())
    );

    $result = $service->importHistoricalInvoice($payload);
    $result['verifactu_record_created'] = false;
    $result['aeat_queue_created'] = false;

    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    // Do not echo billing details, private source paths or PDO statements.
    echo json_encode([
        'ok' => false,
        'error_code' => 'UC011_IMPORT_REJECTED',
        'status_code' => $exception instanceof SifException
            && in_array($exception->getCode(), [409, 422, 503], true)
                ? $exception->getCode() : 503,
        'production_authorized' => false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function payloadFile(array $args, string $script): string
{
    $paths = [];
    foreach ($args as $arg) {
        $arg = (string) $arg;
        if ($arg === '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV') {
            continue;
        }
        if (str_starts_with($arg, '--payload-file=')) {
            $paths[] = trim(substr($arg, strlen('--payload-file=')));
            continue;
        }
        if ($arg !== '' && !str_starts_with($arg, '--')) {
            $paths[] = trim($arg);
            continue;
        }
        usage($script);
    }
    if (count($paths) !== 1 || $paths[0] === '') {
        usage($script);
    }
    return $paths[0];
}

function readPayloadFile(string $payloadFile): array
{
    try {
        $json = HistoricalInvoicePrivateInputGuard::readBytes(
            $payloadFile, dirname(__DIR__, 2), dirname(__DIR__) . '/public'
        );
    } catch (\InvalidArgumentException) {
        throw SifException::validation('UC011_PRIVATE_PAYLOAD_REQUIRED');
    }
    $payload = json_decode($json, true);
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('Invalid historical invoice migration payload JSON');
    }

    return $payload;
}

function usage(string $script): never
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-historical-invoice-migration.php --payload-file=/private/payload.json --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV\n"
    );
    exit(1);
}
