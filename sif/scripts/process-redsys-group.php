<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process Redsys group invoices with SIF_ENV=production.\n");
    exit(1);
}

$args = array_slice($argv, 1);
$syncLegacy = in_array('--sync-legacy', $args, true);
$dsOrder = '';
foreach ($args as $arg) {
    if (!str_starts_with((string) $arg, '--')) {
        $dsOrder = trim((string) $arg);
        break;
    }
}

if ($dsOrder === '') {
    fwrite(STDERR, "Usage: php sif/scripts/process-redsys-group.php DS_ORDER [--sync-legacy]\n");
    exit(1);
}

try {
    $sifDb = ConnectionFactory::make($config);
    if(\Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested())
        throw new RuntimeException('Use the canonical Redsys queue and recover the original order');
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $notifications = new RedsysNotificationRepository();
    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
    $service = new RedsysGroupInvoiceService(
        $notifications,
        new LegacyGroupSnapshotRepository(),
        new LegacyGroupInvoicePayloadBuilder(),
        new RedsysInvoicePayloadBuilder($notifications),
        $invoiceService
    );

    $result = (new \Prisma\Sif\Service\PaymentProcessPhaseAudit())->run(
        $sifDb, $config, $dsOrder, 'redsys-group-cli',
        static function (\PDO $sifDb) use ($service, $legacyDb, $dsOrder, $syncLegacy, $config): array {
        $result = $service->issueFromValidatedNotification($sifDb, $legacyDb, $dsOrder);
        $legacySync = $result['legacy_sync'] ?? ['relations' => [], 'estat_cobrament' => 'PAID'];

        if ($syncLegacy && ($result['ok'] ?? false) === true) {
            $legacySyncService = new LegacySyncService(new LegacySyncRepository());

            if (($legacySync['mode'] ?? '') === 'GROUP_PAYMENT') {
                $movementDate = trim((string) ($legacySync['movement_date'] ?? ''));
                $paidTotal = trim((string) ($legacySync['paid_total'] ?? ''));
                $idpag = (int) ($legacySync['idpag'] ?? 0);
                if ($movementDate === '' || $paidTotal === '' || $idpag <= 0) {
                    throw new \RuntimeException(
                        'Incomplete group payment projection for CLI legacy sync'
                    );
                }
                $legacySyncService->syncGroupPaymentProjection(
                    $sifDb,
                    $legacyDb,
                    $legacySync['relations'] ?? [],
                    $paidTotal,
                    $movementDate,
                    $idpag,
                    (string) $result['uuid_factura']
                );
            }

            // Match the queue wrapper: monetary projection first, then summary.
            $result['legacy_summary_projection'] = $legacySyncService->syncAfterSifSuccess(
                Uc047LegacyWebWriterConnection::open($config, $legacyDb),
                $legacySync['relations'] ?? [],
                (string) $result['uuid_factura'],
                (string) $result['num_visible'],
                (string) ($legacySync['estat_cobrament'] ?? 'PAID'),
                $sifDb,
                isset($result['uuid_payment']) ? (string) $result['uuid_payment'] : null
            );

            $result['legacy_sync_executed'] = true;
        } else {
            $result['legacy_sync_executed'] = false;
        }

        return $result;
    });
    unset($result['legacy_sync']);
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
