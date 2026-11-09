<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\CommercialCourseInvoiceCoverageRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Service\CoursePaymentNotificationService;
use Prisma\Sif\Service\GiftAeatInvoicePayloadEnricher;
use Prisma\Sif\Service\GiftPaymentNotificationService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PackEnrollmentFundAllocationService;
use Prisma\Sif\Service\PackPaymentNotificationService;
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysCallbackQueueClock;
use Prisma\Sif\Service\RedsysWorkerResultClassifier;
use Prisma\Sif\Service\RedsysCourseInvoiceService;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\RedsysCourseSettlementHandler;
use Prisma\Sif\Service\RedsysWithdrawnDebtSettlementHandler;
use Prisma\Sif\Service\NovicePromotionInvoiceLinkService;
use Prisma\Sif\Service\NovicePromotionGrantService;
use Prisma\Sif\Service\NovicePromotionCodePreparationService;
use Prisma\Sif\Service\RedsysGiftInvoiceService;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
use Prisma\Sif\Service\RedsysPackInvoiceService;
use Prisma\Sif\Service\RedsysUsocInvoiceService;

/** The only Redsys worker wiring for CLI and verified POST callbacks. */
final class RedsysCallbackWorkerFactory
{
    public static function build(PDO $db, PDO $legacyDb, array $config): RedsysCallbackWorker
    {
    $notifications = new RedsysNotificationRepository();
    // Fraccionament i cobertura mixta es van consolidar selectivament a main via #655.
    // Conservar el wiring canònic actual; no restaurar constructors/emissors històrics #622/#631.
    $courseCoverage = new CommercialCourseInvoiceCoverageRepository();
    $invoiceService = new InvoiceService(
        new TransactionRunner($db),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
        null, null, null, null, null, null, null,
        $courseCoverage
    );
    $redsysPayloads = new RedsysInvoicePayloadBuilder($notifications);
    $noviceLinks = new NovicePromotionInvoiceLinkService();
    $noviceGrants = new NovicePromotionGrantService(new UuidGenerator());
    $noviceCodes = new NovicePromotionCodePreparationService(new UuidGenerator());
    $noviceConfig = $config['novice_promotion'] ?? [];
    $dispatcher = new RedsysCallbackDispatcher([
        new RedsysCourseSettlementHandler(
            new RedsysCourseInvoiceService(
                $notifications,
                new LegacyCourseSnapshotRepository(),
                new LegacyCourseInvoicePayloadBuilder(),
                $redsysPayloads,
                $invoiceService,
                $noviceLinks,
                $noviceGrants,
                $noviceCodes,
                (string) ($noviceConfig['wrapping_key_hex'] ?? ''),
                (string) ($noviceConfig['key_version'] ?? 'v1'),
                new CourseEnrollmentFundAllocationService(
                    new EnrollmentFundMovementRepository(new UuidGenerator())
                )
            ),
            new PaymentService(
                new TransactionRunner($db),
                new PaymentPayloadValidator(),
                new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
            ),
            new CourseEnrollmentFundAllocationService(
                new EnrollmentFundMovementRepository(new UuidGenerator())
            ),
            $notifications
        ),
        new RedsysPackInvoiceService(
            $notifications,
            new LegacyPackSnapshotRepository(),
            new LegacyPackInvoicePayloadBuilder(),
            $redsysPayloads,
            $invoiceService,
            new PackPaymentNotificationService(
                new NotificationOutboxRepository(new UuidGenerator())
            ),
            new PackEnrollmentFundAllocationService(
                new EnrollmentFundMovementRepository(new UuidGenerator())
            )
        ),
        new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            $redsysPayloads,
            $invoiceService,
            null,
            null,
            new \Prisma\Sif\Service\GroupPaymentNotificationService(
                new NotificationOutboxRepository(new UuidGenerator())
            )
        ),
        new RedsysGiftInvoiceService(
            $notifications,
            new LegacyGiftSnapshotRepository(),
            new LegacyGiftInvoicePayloadBuilder(
                new GiftAeatInvoicePayloadEnricher(
                    (array) ($config['issuer'] ?? []),
                    (array) ($config['aeat'] ?? [])
                )
            ),
            $redsysPayloads,
            $invoiceService,
            null,
            new GiftPaymentNotificationService(
                new NotificationOutboxRepository(new UuidGenerator())
            )
        ),
        new RedsysUsocInvoiceService($notifications, new LegacyUsocSnapshotRepository(), new LegacyUsocInvoicePayloadBuilder(), $redsysPayloads, $invoiceService),
        // Strictly independent collection on ONE existing F1 of the ORIGINAL
        // withdrawn enrollment. No fiscal emission or academic activation.
        // Requires a separately confirmed, frozen PAY billing snapshot and
        // an authorization already transitioned to REDSYS_PENDING.
        ...(getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED') === '1'
            ? [new RedsysWithdrawnDebtSettlementHandler(
                $legacyDb,
                new PaymentService(
                    new TransactionRunner($db),
                    new PaymentPayloadValidator(),
                    new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
                ),
                $notifications,
                new CourseEnrollmentFundAllocationService(
                    new EnrollmentFundMovementRepository(new UuidGenerator())
                )
            )]
            : []),
    ]);
    // UC-047 is strictly opt-in. OFF preserves the existing callback and
    // WEB commercial behavior, without opening summary-writer credentials.
    $summaryWriterDb = getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'
        ? Uc047LegacyWebWriterConnection::open($config, $legacyDb)
        : null;
    $processor = new RedsysLegacySyncingProcessor(
        $dispatcher,
        $legacyDb,
        new LegacySyncService(new LegacySyncRepository()),
        new CourseLegacyPaymentSyncService(),
        new CoursePaymentNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        ),
        $summaryWriterDb
    );
    $worker = new RedsysCallbackWorker(
        new RedsysCallbackQueueRepository(new UuidGenerator()),
        $processor,
        new IncidentRepository(),
        5,
        null,
        new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator()),
        (string) ($config['env'] ?? 'local')
    );
        return $worker;
    }
}
