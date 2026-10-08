<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GiftAeatInvoicePayloadEnricher;
use Prisma\Sif\Service\GiftPaymentNotificationService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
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
if ($dsOrder === '' || $selector === null) {
    fwrite(STDERR, "Usage: php sif/scripts/process-redsys-gift.php DS_ORDER (--gift-id=ID|--gift-code=CODI)\n");
    exit(1);
}

try {
    $sifDb = ConnectionFactory::make($config);
    $notifications = new RedsysNotificationRepository();
    $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
    if (!is_array($intent)
        || strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? ''))) !== 'REGAL'
    ) {
        throw new RuntimeException('REGAL Redsys intent not found');
    }
    $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
    if (!is_array($snapshot)) {
        throw new RuntimeException('Invalid REGAL Redsys intent snapshot');
    }
    assertGiftSelectorMatchesSnapshot($snapshot, $selector);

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
        new \Prisma\Sif\Repository\LegacyGiftSnapshotRepository(),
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

    $result = $service->issueFromIntentSnapshot($sifDb, $dsOrder, $snapshot);

    $result['legacy_sync_executed'] = false;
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


function assertGiftSelectorMatchesSnapshot(array $snapshot, array $selector): void
{
    $gift = $snapshot['gift'] ?? null;
    if (!is_array($gift)) {
        throw new RuntimeException('Missing gift block in frozen Redsys snapshot');
    }

    if (($selector['type'] ?? '') === 'id') {
        $expected = (int) ($selector['value'] ?? 0);
        $actual = (int) ($gift['ID'] ?? $gift['id'] ?? 0);
        if ($expected <= 0 || $actual <= 0 || $expected !== $actual) {
            throw new RuntimeException('Gift ID does not match frozen Redsys snapshot');
        }

        return;
    }

    $expected = trim((string) ($selector['value'] ?? ''));
    $actual = trim((string) ($gift['CODI'] ?? $gift['code'] ?? $gift['codi'] ?? ''));
    if ($expected === '' || $actual === '' || !hash_equals($actual, $expected)) {
        throw new RuntimeException('Gift code does not match frozen Redsys snapshot');
    }
}
