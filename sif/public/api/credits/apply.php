<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\PaymentPayloadValidator;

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
    $internalApi = $config['internal_api'] ?? [];

    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) (
            $internalApi['credit_apply_signed_path']
            ?? '/api/credits/apply.php'
        )
    );

    $rejected = static function (string $action, string $reason) use ($db, $config, &$actor): void {
        $context = (new PaymentAuditContextFactory())->build($config, $actor, [], $action, 'INTRANET', $reason);
        (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $context + [
            'result' => 'REJECTED', 'is_terminal' => true, 'error_code' => $reason,
        ]);
    };

    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) (($config['payments']['write_roles'] ?? []))
    )));
    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    if ($allowedRoles === []) {
        $rejected('ACCESS_DENIED', 'UC086_CREDIT_ROLES_NOT_CONFIGURED');
        throw new RuntimeException('Payment write roles are not configured');
    }
    if (array_intersect($roles, $allowedRoles) === []) {
        $rejected('ACCESS_DENIED', 'UC086_CREDIT_ACCESS_DENIED');
        throw SifException::forbidden('Credit compensation role is not authorized');
    }

    $actor['effective_role'] = array_values(array_intersect($allowedRoles, $roles))[0];

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        $rejected('VALIDATION_REJECTED', 'UC086_CREDIT_INVALID_JSON');
        throw SifException::validation('Invalid JSON');
    }

    if (strtolower(trim((string) ($payload['action'] ?? ''))) !== 'apply_credit') {
        $rejected('VALIDATION_REJECTED', 'UC086_CREDIT_UNKNOWN_ACTION');
        throw SifException::validation('Unknown credit action');
    }

    $uuidCredit = trim((string) ($payload['uuid_credit'] ?? ''));
    $uuidFactura = trim((string) ($payload['uuid_factura'] ?? ''));
    if ($uuidCredit === '' || $uuidFactura === '') {
        $rejected('VALIDATION_REJECTED', 'UC086_CREDIT_MISSING_IDENTIFIERS');
        throw SifException::validation('Credit and invoice UUID are required');
    }

    $repository = new PaymentRepository(
        new UuidGenerator(),
        new PaymentStatusCalculator()
    );
    $transactions = new TransactionRunner($db);
    $service = new CreditBalanceService(
        $transactions,
        new CreditBalanceRepository(new UuidGenerator()),
        new ManualPaymentInvoiceRepository(),
        new CreditBalancePayloadBuilder(),
        new PaymentPayloadValidator(),
        $repository,
        null,
        new EnrollmentFundMovementRepository(new UuidGenerator())
    );

    $input = is_array($payload['payment'] ?? null)
        ? $payload['payment']
        : [];
    $input['created_by'] = (string) ($actor['actor_id'] ?? '');

    $auditPayload = $input;
    $auditPayload['source_channel'] = 'INTRANET';
    try {
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config,
            $actor,
            $auditPayload,
            'LINK_COMPENSATION',
            'INTRANET',
            'CREDIT_BALANCE_APPLIED'
        );
    } catch (SifException $exception) {
        $rejected('VALIDATION_REJECTED', 'UC086_CREDIT_INVALID_AUDIT_METADATA');
        throw $exception;
    }

    $result = (new PaymentActionGateway(
        $db,
        $transactions,
        new PaymentActionEventRepository(new UuidGenerator())
    ))->run(
        $auditContext,
        static fn (\PDO $txDb): array =>
            $service->applyCreditByUuidInTransaction(
                $txDb,
                $uuidCredit,
                $uuidFactura,
                $input
            )
    );

    JsonResponse::send($result);
} catch (Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
