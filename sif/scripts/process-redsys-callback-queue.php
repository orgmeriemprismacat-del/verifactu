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
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysCallbackWorkerFactory;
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
    $stage = 'WEB_DATABASE';
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $stage = 'WORKER_SETUP';
    $worker = RedsysCallbackWorkerFactory::build($db, $legacyDb, $config);
    $resultClassifier = new RedsysWorkerResultClassifier();
    $counts = ['claimed' => 0, 'processed' => 0, 'retried' => 0, 'incidents' => 0, 'jasom_not_staged' => 0];

    $stage = 'CLAIM_OR_PROCESS';
    for ($index = 0; $index < $limit; $index++) {
        // Queue AVAILABLE_AT/LOCKED_AT are MySQL-session DATETIME, not UTC.
        // Use that same session clock for claim, retry and stale recovery.
        // Refresh for every job: one batch can span several seconds.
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
    if ($targetedRequested) {
        $output['ds_order'] = $dsOrder;
        $output['targeted'] = true;
    }
    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    // Bootstrap, configuration, database and runtime failures share a safe boundary.
    // A stable phase identifies failures before first claim without exposing
    // database errors, connection strings, payloads, signatures or secrets.
    echo json_encode(['ok' => false, 'error' => 'REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED',
        'stage' => $stage], JSON_PRETTY_PRINT), PHP_EOL;
    exit(1);
}
