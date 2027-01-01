<?php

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
use Prisma\Sif\Service\RedsysDeferredCallbackDispatcher;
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

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$limit = 25;
$workerId = '';
$dsOrder = '';
$targetedRequested = false;
$argumentsValid = true;
$seenOptions = [];
foreach (array_slice($argv, 1) as $argument) {
    $option = explode('=', $argument, 2)[0];
    if (isset($seenOptions[$option])) {
        $argumentsValid = false;
        break;
    }
    $seenOptions[$option] = true;
    if (str_starts_with($argument, '--limit=')) {
        $rawLimit = substr($argument, strlen('--limit='));
        if (preg_match('/^(?:[1-9][0-9]?|100)$/D', $rawLimit) !== 1) {
            $argumentsValid = false;
            break;
        }
        $limit = (int) $rawLimit;
    } elseif (str_starts_with($argument, '--worker-id=')) {
        $workerId = trim(substr($argument, strlen('--worker-id=')));
    } elseif (str_starts_with($argument, '--ds-order=')) {
        $targetedRequested = true;
        $dsOrder = trim(substr($argument, strlen('--ds-order=')));
    } else {
        $argumentsValid = false;
        break;
    }
}

if (!$argumentsValid || $limit < 1 || $limit > 100 || $workerId === ''
    || ($targetedRequested && preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1)
) {
    fwrite(STDERR, "Usage: php sif/scripts/process-redsys-callback-queue.php --limit=25 --worker-id=pay-prisma-1 [--ds-order=ORDER]\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$stage = 'BOOTSTRAP';
try {
    require $baseDir . '/src/autoload.php';
    $stage = 'SIF_CONFIGURATION';
    $config = require $baseDir . '/config/sif.php';
    $allowProduction = filter_var(
        getenv('SIF_REDSYS_WORKER_ALLOW_PRODUCTION') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );
    if (($config['env'] ?? 'local') === 'production' && !$allowProduction) {
        fwrite(
            STDERR,
            "Refusing Redsys callback queue processing with SIF_ENV=production unless SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1.\n"
        );
        exit(1);
    }

    $stage = 'SIF_DATABASE';
    $db = ConnectionFactory::make($config);
    // Do not consume a signed receipt's retry budget while optional fiscal
    // projection metadata is only partially installed. No repair or claim here.
    $stage = 'WORKER_SETUP_HISTORICAL_SCHEMA';
    $historicalChecks = \Prisma\Sif\Database\HistoricalFiscalSchemaPreflight::inspect($db);
    if (in_array(false, $historicalChecks, true)) {
        throw new \RuntimeException('HISTORICAL_FISCAL_SCHEMA_NOT_READY');
    }
    $stage = 'WEB_DATABASE';
    $legacyDb = ConnectionFactory::makeCronWebReader($config);
    $productionWriters = \Prisma\Sif\Database\RedsysProductionWriters::requested($config);
    if ($productionWriters) {
        $stage = 'WORKER_SETUP_UC047_WRITER';
        $writerChecks = [];
        [$projectionDb, $summaryWriterDb] = \Prisma\Sif\Database\RedsysProductionWriters::open(
            $config, $legacyDb, $db, $writerChecks
        );
    } else {
        $projectionDb = \Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()
            ? ConnectionFactory::makeRedsysProjectionWriter($config) : $legacyDb;
    }
    $stage = 'WORKER_SETUP';
    $notifications = new RedsysNotificationRepository();
    // Fraccionament i cobertura mixta es van consolidar selectivament a main via #655.
    // Conservar el wiring canònic actual; no restaurar constructors/emissors històrics #622/#631.
    $courseCoverage = new CommercialCourseInvoiceCoverageRepository();
    $stage = 'WORKER_SETUP_INVOICE';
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
    $stage = 'WORKER_SETUP_HANDLERS';
    // Register factories without touching unrelated handler PHP classes.
    // The selected signed SOURCE_TYPE is resolved only after a fenced claim.
    $handlerFactories = [
        'CURS' => static function () use ($notifications, $redsysPayloads, $invoiceService, $db, $config) {
            $noviceLinks = new NovicePromotionInvoiceLinkService();
            $noviceGrants = new NovicePromotionGrantService(new UuidGenerator());
            $noviceCodes = new NovicePromotionCodePreparationService(new UuidGenerator());
            $noviceConfig = $config['novice_promotion'] ?? [];
            return new RedsysCourseSettlementHandler(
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
            );
        },
        'PACK' => static fn () => new RedsysPackInvoiceService(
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
        'GRUP' => static fn () => new RedsysGroupInvoiceService(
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
        'REGAL' => static fn () => new RedsysGiftInvoiceService(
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
        'USOC_ALUMNE' => static fn () => new RedsysUsocInvoiceService(
            $notifications, new LegacyUsocSnapshotRepository(), new LegacyUsocInvoicePayloadBuilder(),
            $redsysPayloads, $invoiceService,
            novicePostcommit: \Prisma\Sif\Service\NovicePromotionUsocPostcommit::fromConfig($config)
        ),
    ];
    // An unset opt-in does not register the source at all: no fallback
    // from a withdrawn debt into another fiscal/payment handler.
    if (getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED') === '1') {
        $handlerFactories['WITHDRAWN_COURSE_DEBT'] =
            static fn () => new RedsysWithdrawnDebtSettlementHandler(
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
            );
    }
    // Existing authorizations remain consumable when new publication is disabled.
    if (getenv('SIF_ENV') === 'development') {
        foreach ([\Prisma\Sif\Service\ManualIndependentTpvService::ISSUE,\Prisma\Sif\Service\ManualIndependentTpvService::COLLECT] as $manualSource) {
            $handlerFactories[$manualSource]=static fn()=>new \Prisma\Sif\Service\ManualIndependentTpvService($manualSource,$invoiceService);
        }
        $handlerFactories['INVOICE_COLLECTION'] = static fn () => new \Prisma\Sif\Service\RedsysInvoiceCollectionHandler(
            $legacyDb, new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())),
            new \Prisma\Sif\Service\PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator())), $notifications);
    }
    $dispatcher = new RedsysDeferredCallbackDispatcher($handlerFactories);
    // UC-047 is strictly opt-in. OFF preserves the existing callback and
    // WEB commercial behavior, without opening summary-writer credentials.
    $stage = 'WORKER_SETUP_UC047_WRITER';
    if (!$productionWriters) {
        $summaryWriterDb = getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'
            ? Uc047LegacyWebWriterConnection::open($config, $legacyDb)
            : null;
    }
    $stage = 'WORKER_SETUP_PROCESSOR';
    $processor = new RedsysLegacySyncingProcessor(
        $dispatcher,
        $projectionDb,
        new LegacySyncService(new LegacySyncRepository()),
        new CourseLegacyPaymentSyncService(),
        new CoursePaymentNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        ),
        $summaryWriterDb
    );
    $stage = 'WORKER_SETUP_RUNNER';
    $worker = new RedsysCallbackWorker(
        new RedsysCallbackQueueRepository(new UuidGenerator()),
        $processor,
        new IncidentRepository(),
        5,
        null,
        new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator()),
        (string) ($config['env'] ?? 'local')
    );
    $resultClassifier = new RedsysWorkerResultClassifier();
    $counts = ['claimed' => 0, 'processed' => 0, 'retried' => 0, 'incidents' => 0, 'jasom_not_staged' => 0];

    $stage = 'CLAIM_OR_PROCESS';
    for ($index = 0; $index < $limit; $index++) {
        // The queued DATETIME values originate from the MySQL session clock.
        $queueNow = RedsysCallbackQueueClock::now($db);
        $result = $targetedRequested
            ? $worker->runOneForDsOrder($db, $dsOrder, $workerId, $queueNow)
            : $worker->runOne($db, $workerId, $queueNow);
        if ($result === null) {
            break;
        }

        $counts['claimed']++;
        // NOT_STAGED covers ordinary JASOM without a novice request too.
        // Operators must reconcile these against the real legacy request log;
        // the counter is NOT proof of a missing novice benefit.
        if (($result['novice_promotion_sync'] ?? null) === 'NOT_STAGED') {
            $counts['jasom_not_staged']++;
        }
        $terminal = $resultClassifier->classify($result);
        if ($terminal === 'RETRY') {
            $counts['retried']++;
        } elseif ($terminal === 'INCIDENT') {
            $counts['incidents']++;
        } else {
            $counts['processed']++;
        }
    }
    $output = ['ok' => true] + $counts;
    // Independent postcommit compatibility work. Targeted bank recovery must
    // not incidentally seed or process unrelated invoices.
    if (!$targetedRequested) {
        $output['legacy_invoice_compat'] = getenv('SIF_LEGACY_INVOICE_COMPAT_ENABLED') === '1'
            ? \Prisma\Sif\Service\TransitionalInvoiceCompatCron::runSafely($config, $db) : ['status'=>'DISABLED'];
    }
    if ($targetedRequested) {
        $output['ds_order'] = $dsOrder;
        $output['targeted'] = true;
    }
    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    // Bootstrap, configuration, database and runtime failures share a safe
    // boundary. Report only a bounded PHP failure category and repository-local
    // filename/line for WORKER_SETUP. Never serialize exception messages,
    // traces, SQL, connection settings, bank orders or credentials.
    $failure = [
        'ok' => false,
        'error' => 'REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED',
        'stage' => $stage,
    ];
    if ($stage === 'WORKER_SETUP_UC047_WRITER' && isset($writerChecks)) {
        $failure['setup_writer_failed_checks'] = array_values(array_intersect(
            \Prisma\Sif\Database\RedsysProductionWriters::diagnosticKeys(),
            array_keys(array_filter($writerChecks, static fn ($value) => $value === false))
        ));
    }
    if ($stage === 'WORKER_SETUP_HISTORICAL_SCHEMA' && isset($historicalChecks)) {
        $failure['setup_historical_failed_checks'] = array_values(array_intersect(
            \Prisma\Sif\Database\HistoricalFiscalSchemaPreflight::diagnosticKeys(),
            array_keys(array_filter($historicalChecks, static fn ($value) => $value === false))
        ));
    }
    if (str_starts_with($stage, 'WORKER_SETUP')) {
        $failure['setup_error_kind'] = match (true) {
            $exception instanceof \ArgumentCountError => 'ARGUMENT_COUNT',
            $exception instanceof \TypeError => 'TYPE_ERROR',
            $exception instanceof \ParseError => 'PARSE_ERROR',
            $exception instanceof \CompileError => 'COMPILE_ERROR',
            $exception instanceof \Error => 'PHP_ERROR',
            $exception instanceof \PDOException => 'PDO_ERROR',
            $exception instanceof \RuntimeException => 'RUNTIME_ERROR',
            $exception instanceof \InvalidArgumentException => 'INVALID_ARGUMENT',
            default => 'OTHER',
        };
        // Bounded interpreter identity, not environment secrets or ini paths.
        $failure['setup_php_version'] = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
        $source = str_replace('\\', '/', $exception->getFile());
        $root = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
        if (str_starts_with($source, $root)) {
            $file = basename($source);
            $line = $exception->getLine();
            if (preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,99}\.php$/D', $file) === 1
                && $line > 0 && $line < 100000) {
                $failure['setup_source_file'] = $file;
                $failure['setup_source_line'] = $line;
                // Git blob SHA-1 of the actual loaded PHP file. This permits
                // comparison with the canonical GitHub blob without copying
                // private source or exposing server paths.
                $actualFile = realpath($exception->getFile());
                if (is_string($actualFile)
                    && str_starts_with(str_replace('\\', '/', $actualFile), $root)
                    && is_file($actualFile) && is_readable($actualFile)
                    && ($bytes = @file_get_contents($actualFile)) !== false
                    && strlen($bytes) <= 1048576) {
                    $failure['setup_source_blob_sha'] = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
                }
            }
        }
    }
    echo json_encode($failure, JSON_PRETTY_PRINT), PHP_EOL;
    exit(1);
}
