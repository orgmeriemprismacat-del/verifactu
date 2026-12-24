<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\GiftAeatInvoicePayloadEnricher;
use Prisma\Sif\Service\GiftPaymentNotificationService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\LegacyGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\RedsysGiftInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process Redsys gift invoices with SIF_ENV=production.\n");
    exit(1);
}

[$dsOrder, $selector] = parseGiftArgs(array_slice($argv, 1));
$syncLegacy = in_array('--sync-legacy', array_slice($argv, 1), true);
if ($dsOrder === '' || $selector === null) {
    fwrite(STDERR, "Usage: php sif/scripts/process-redsys-gift.php DS_ORDER (--gift-id=ID|--gift-code=CODI) [--sync-legacy]\n");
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
    $service = new RedsysGiftInvoiceService(
        $notifications,
        new LegacyGiftSnapshotRepository(),
        new LegacyGiftInvoicePayloadBuilder(
                new GiftAeatInvoicePayloadEnricher(
                    (array) ($config['issuer'] ?? []),
                    (array) ($config['aeat'] ?? [])
                )
            ),
        new RedsysInvoicePayloadBuilder($notifications),
        $invoiceService,
        null,
        new GiftPaymentNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        )
    );

    $result = (new \Prisma\Sif\Service\PaymentProcessPhaseAudit())->run(
        $sifDb, $config, $dsOrder, 'redsys-gift-cli',
        static function (\PDO $sifDb) use ($service, $legacyDb, $dsOrder, $selector, $syncLegacy, $config): array {
        if (($selector['type'] ?? '') === 'id') {
            $result = $service->issueByGiftIdFromValidatedNotification(
                $sifDb,
                $legacyDb,
                $dsOrder,
                (int) ($selector['value'] ?? 0)
            );
        } else {
            $result = $service->issueByGiftCodeFromValidatedNotification(
                $sifDb,
                $legacyDb,
                $dsOrder,
                (string) ($selector['value'] ?? '')
            );
        }

        $result['legacy_sync_executed'] = false;
        $legacySync = $result['legacy_sync'] ?? null;
        // The fiscal result is already committed. This opt-in may update WEB
        // summaries only via UC-047's durable SIF journal; never issue/charge
        // a second time to recover a projection.
        if ($syncLegacy) {
            if (($result['ok'] ?? null) !== true || !is_array($legacySync)
                || !is_array($legacySync['relations'] ?? null)
                || $legacySync['relations'] === []
                || !is_string($result['uuid_factura'] ?? null)
                || trim($result['uuid_factura']) === ''
                || !is_string($result['num_visible'] ?? null)
                || trim($result['num_visible']) === ''
                || $sifDb->inTransaction() || $legacyDb->inTransaction()) {
                throw SifException::conflict('UC-047 REGAL requires committed SIF invoice and source relations');
            }
            $result['legacy_summary_projection'] = (new LegacySyncService(new LegacySyncRepository()))->syncAfterSifSuccess(
                Uc047LegacyWebWriterConnection::open($config, $legacyDb),
                $legacySync['relations'],
                (string) $result['uuid_factura'],
                (string) $result['num_visible'],
                (string) ($legacySync['estat_cobrament'] ?? 'PENDING'),
                $sifDb,
                isset($result['uuid_payment']) ? (string) $result['uuid_payment'] : null
            );
            if (($result['legacy_summary_projection']['status'] ?? null) !== 'VERIFIED'
                || !is_string($result['legacy_summary_projection']['projection_key'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $result['legacy_summary_projection']['projection_key']) !== 1) {
                throw SifException::conflict('UC-047 REGAL summary has no verified durable checkpoint');
            }
            $result['legacy_sync_executed'] = true;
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

function parseGiftArgs(array $args): array
{
    $dsOrder = '';
    $selector = null;

    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--gift-id=')) {
            $selector = ['type' => 'id', 'value' => substr($arg, strlen('--gift-id='))];
            continue;
        }

        if (str_starts_with($arg, '--gift-code=')) {
            $selector = ['type' => 'code', 'value' => substr($arg, strlen('--gift-code='))];
            continue;
        }

        if (!str_starts_with($arg, '--') && $dsOrder === '') {
            $dsOrder = trim($arg);
        }
    }

    return [$dsOrder, $selector];
}
