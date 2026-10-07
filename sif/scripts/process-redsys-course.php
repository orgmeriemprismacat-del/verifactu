<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Service\CoursePaymentNotificationService;
use Prisma\Sif\Service\DiscountSnapshotFileReader;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\RedsysCourseInvoiceService;
use Prisma\Sif\Service\RedsysCoveredInvoicePaymentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

$environment = (string) ($config['env'] ?? 'local');
if (!in_array($environment, ['test', 'preproduction'], true)) {
    fwrite(STDERR, "Redsys course processing is allowed only with SIF_ENV=test or preproduction.\n");
    exit(1);
}

$args = array_slice($argv, 1);
$syncLegacy = in_array('--sync-legacy', $args, true);
$dsOrder = '';
$discountFile = null;
foreach ($args as $arg) {
    $arg = (string) $arg;
    if (str_starts_with($arg, '--discount-file=')) {
        $discountFile = trim(substr($arg, strlen('--discount-file=')));
        continue;
    }

    if (!str_starts_with($arg, '--')) {
        $dsOrder = trim($arg);
        break;
    }
}

if ($dsOrder === '') {
    fwrite(STDERR, "Usage: php sif/scripts/process-redsys-course.php DS_ORDER [--sync-legacy] [--discount-file=discount.json]\n");
    exit(1);
}

try {
    $sifDb = ConnectionFactory::make($config);
    $legacyDb = $syncLegacy ? ConnectionFactory::makeLegacy($config) : null;
    $discountSnapshot = (new DiscountSnapshotFileReader())->read($discountFile);
    $notifications = new RedsysNotificationRepository();

    $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
    if (!is_array($intent)
        || strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? ''))) !== 'CURS'
    ) {
        throw SifException::validation('CURS Redsys intent not found');
    }

    $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
    if (!is_array($snapshot)) {
        throw SifException::validation('Invalid CURS Redsys intent snapshot');
    }
    if ($discountSnapshot !== null) {
        $snapshot['discount'] = $discountSnapshot;
    }

    $beforePaymentCoverage = new InvoiceBeforePaymentCoverageRepository();
    $paymentService = new PaymentService(
        new TransactionRunner($sifDb),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
        null,
        $beforePaymentCoverage
    );
    $service = new RedsysCourseInvoiceService(
        $notifications,
        $legacySnapshots,
        new LegacyCourseInvoicePayloadBuilder(),
        new RedsysInvoicePayloadBuilder($notifications),
        $invoiceService,
        null,
        null,
        null,
        '',
        'v1',
        new CourseEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        ),
        new RedsysCoveredInvoicePaymentService(
            $beforePaymentCoverage,
            $paymentService
        )
    );

    $result = $service->issueFromIntentSnapshot($sifDb, $dsOrder, $snapshot);
    $basePayload = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
    $validatedPayload = (new RedsysInvoicePayloadBuilder($notifications))
        ->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
    $legacySync = [
        'relations' => $validatedPayload['relations'] ?? [],
        'estat_cobrament' => (string) (
            $result['payment_status']
            ?? ($result['status']['payment'] ?? 'PAID')
        ),
    ];

    if ($syncLegacy && ($result['ok'] ?? false) === true) {
        if (!$legacyDb instanceof \PDO) {
            throw new \RuntimeException(
                'Legacy DB is required only when --sync-legacy is requested'
            );
        }

        $relations = $legacySync['relations'] ?? [];
        (new LegacySyncService(new LegacySyncRepository()))->syncAfterSifSuccess(
            $legacyDb,
            $relations,
            (string) $result['uuid_factura'],
            (string) $result['num_visible'],
            (string) ($legacySync['estat_cobrament'] ?? 'PAID')
        );

        $notification = $notifications->findByDsOrder($sifDb, $dsOrder);
        $idpag = is_array($notification) ? (int) ($notification['IDPAG'] ?? 0) : 0;
        $idInsc = 0;
        foreach ($relations as $relation) {
            if (($relation['source_type'] ?? '') === 'INSCRIPCIO' && isset($relation['source_id'])) {
                $idInsc = (int) $relation['source_id'];
                break;
            }
        }

        if ($idpag <= 0 || $idInsc <= 0) {
            throw SifException::conflict('Could not resolve course identity for economic legacy sync');
        }

        $result['legacy_payment_sync'] = (new CourseLegacyPaymentSyncService())->sync(
            $sifDb,
            $legacyDb,
            $idpag,
            $idInsc,
            (string) $result['uuid_factura'],
            (string) $result['num_visible']
        );

        $rawAmount = is_array($notification)
            ? trim(str_replace(',', '.', (string) ($notification['IMPORT'] ?? '')))
            : '';
        if (!preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $rawAmount)) {
            throw SifException::conflict('Could not resolve course amount for notification outbox');
        }
        [$euros, $decimals] = array_pad(explode('.', $rawAmount, 2), 2, '');
        $amountCents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        $amount = intdiv($amountCents, 100)
            . '.'
            . str_pad((string) ($amountCents % 100), 2, '0', STR_PAD_LEFT);
        $notificationSnapshot = $snapshot;
        if (!isset($notificationSnapshot['payment'])
            || !is_array($notificationSnapshot['payment'])
        ) {
            $notificationSnapshot['payment'] = [];
        }
        $notificationSnapshot['payment']['amount'] = $amount;
        $notificationSnapshot['payment']['idpag'] = $idpag;

        $result['notification_outbox'] = (new CoursePaymentNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        ))->enqueue(
            $sifDb,
            $dsOrder,
            $notificationSnapshot,
            $result,
            $result['legacy_payment_sync']
        );
        $result['legacy_sync_executed'] = true;
    } else {
        $result['legacy_sync_executed'] = false;
    }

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
