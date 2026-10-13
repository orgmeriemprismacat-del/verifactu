<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CourseChangeCommandService;
use Prisma\Sif\Service\CourseChangeEconomicExecutionService;
use Prisma\Sif\Service\CourseChangeEconomicPlanner;
use Prisma\Sif\Service\CourseChangeFundReconciliationService;
use Prisma\Sif\Service\CourseChangeImpactClassifier;
use Prisma\Sif\Service\CourseChangePreviewService;
use Prisma\Sif\Service\CourseChangeTargetInvoiceBindingService;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];

    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internal['course_change_manage_signed_path'] ?? '/api/course-changes/manage.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $courseChanges = new CourseChangeRepository(new UuidGenerator());
    $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
    $transactions = new TransactionRunner($db);
    $payments = new PaymentService(
        $transactions,
        new PaymentPayloadValidator(),
        new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        )
    );
    $refunds = new ManualRefundService(
        new ManualPaymentInvoiceRepository(),
        new ManualRefundPayloadBuilder(),
        $payments,
        $funds
    );
    $credits = new CreditBalanceService(
        $transactions,
        new CreditBalanceRepository(new UuidGenerator()),
        new ManualPaymentInvoiceRepository(),
        new CreditBalancePayloadBuilder(),
        new PaymentPayloadValidator(),
        new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        ),
        new PayloadIdempotencyValidator(),
        $funds
    );

    $service = new CourseChangeCommandService(
        $db,
        new CourseChangePreviewService(
            $db,
            new InvoiceReadRepository(),
            new CourseChangeImpactClassifier(),
            $funds
        ),
        new CourseChangeEconomicPlanner(),
        $courseChanges,
        new NotificationOutboxRepository(new UuidGenerator()),
        (array) (($config['course_change'] ?? [])['write_roles'] ?? []),
        new CourseChangeEconomicExecutionService(
            $db,
            $courseChanges,
            $funds,
            $refunds,
            $credits,
            new OperationalEventRepository(new UuidGenerator()),
            new CourseChangeFundReconciliationService(
                $db,
                new InvoiceReadRepository(),
                $funds
            ),
            new CourseChangeTargetInvoiceBindingService(
                $db,
                new OperationalEventRepository(new UuidGenerator())
            )
        )
    );

    $action = strtolower(trim((string) ($payload['action'] ?? 'preview')));
    unset($payload['action']);

    $result = match ($action) {
        'preview' => $service->preview($actor, $payload),
        'confirm' => $service->confirm($actor, $payload),
        'fiscal_complete' => $service->completeFiscal($actor, $payload),
        'target_reserve' => $service->reserveTarget($actor, $payload),
        'economic_complete' => $service->completeEconomic($actor, $payload),
        'academic_complete' => $service->completeAcademic($actor, $payload),
        'status' => $service->status($actor, $payload),
        default => throw SifException::validation('Unknown course-change action'),
    };

    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
