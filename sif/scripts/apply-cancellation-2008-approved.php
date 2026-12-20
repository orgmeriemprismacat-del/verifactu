<?php
declare(strict_types=1);

use Prisma\Sif\Database\{ConnectionFactory,TransactionRunner};
use Prisma\Sif\Domain\{UuidGenerator,PaymentStatusCalculator};
use Prisma\Sif\Repository\{CreditBalanceRepository,EnrollmentCancellationCaseRepository,
    EnrollmentCancellationEventRepository,EnrollmentFundMovementRepository,FiscalCorrectionDecisionRepository,
    InvoiceReadRepository,ManualPaymentInvoiceRepository,OperationalEventRepository,PaymentRepository};
use Prisma\Sif\Service\{CreditBalancePayloadBuilder,CreditBalanceService,EnrollmentCancellationDecisionValidator,
    EnrollmentCancellationExecutionService,EnrollmentCancellationFundReconciliationService,EnrollmentCancellationSnapshotService,
    EnrollmentCancellationRouteAuthority,
    ManualRefundPayloadBuilder,ManualRefundService,PaymentPayloadValidator,PaymentService,PayloadIdempotencyValidator,
    TransitionalEnrollmentSignedEvidence};

// Private runner. Select an existing case; all authority and actor name come
// from the signed bundle, not from this command's arguments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 4 || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$argv[1])
    || !preg_match('/^[A-Za-z0-9._@-]{1,120}$/D',$argv[2])
    || !preg_match('/^[1-9][0-9]{0,9}$/D',$argv[3]) || (int)$argv[3] > 2147483647) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    $config = require dirname(__DIR__).'/config/sif.php';
    if (($config['env'] ?? null) !== 'development' || getenv('SIF_ENV') !== 'development'
        || getenv('SIF_CANCELLATION_2008_PAID') !== '1'
        || getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL') !== '1') exit(2);
    $db = ConnectionFactory::make($config);
    $web = ConnectionFactory::makeLegacy($config);
    if ($db === $web || $db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
        || $web->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
        || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
        || $web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev'
        || $db->inTransaction() || $web->inTransaction()) exit(2);
    // Match the WEB cancellation journal's native PDO and UTC projection.
    $web->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $web->exec("SET time_zone='+00:00'");
    // Current role/route authority, independent read-only INTRA account.
    $intra = ConnectionFactory::makeLegacyIntranet($config);
    if ($intra === $db || $intra === $web) exit(2);
    $authority = new EnrollmentCancellationRouteAuthority($intra);
    $uuid = new UuidGenerator();
    $tx = new TransactionRunner($db);
    $cases = new EnrollmentCancellationCaseRepository($uuid);
    $invoices = new InvoiceReadRepository();
    $funds = new EnrollmentFundMovementRepository($uuid);
    $payment = new PaymentService($tx,new PaymentPayloadValidator(),new PaymentRepository($uuid,new PaymentStatusCalculator()));
    $manualInvoices = new ManualPaymentInvoiceRepository();
    $refunds = new ManualRefundService($manualInvoices,new ManualRefundPayloadBuilder(),$payment,$funds);
    $credits = new CreditBalanceService($tx,new CreditBalanceRepository($uuid),$manualInvoices,
        new CreditBalancePayloadBuilder(),new PaymentPayloadValidator(),new PaymentRepository($uuid,new PaymentStatusCalculator()),
        new PayloadIdempotencyValidator(),$funds);
    $executor = new EnrollmentCancellationExecutionService($db,$cases,$invoices,$funds,
        new EnrollmentCancellationDecisionValidator(),new EnrollmentCancellationSnapshotService($db,$invoices,$funds),
        new EnrollmentCancellationFundReconciliationService($db,$invoices,$funds),$refunds,$credits,
        new FiscalCorrectionDecisionRepository(),new OperationalEventRepository($uuid),new EnrollmentCancellationEventRepository($uuid));
    $result = TransitionalEnrollmentSignedEvidence::applyCurrentApprovedCancellation($executor,$argv[1],$argv[2],$web,(int)$argv[3],$authority(...));
    // No names, receipt proofs, grants or personal information in cron output.
    echo json_encode(['state'=>$result['state'],'reservation_id'=>$result['reservation_id'],'reused'=>$result['reused']],
        JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable) { fwrite(STDERR,"REVIEW_REQUIRED\n"); exit(1); }
