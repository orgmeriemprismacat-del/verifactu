<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\BankReceiptPaymentService;
use Prisma\Sif\Service\ManualSharedIntranetReceiptAdapter;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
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
            $internalApi['bank_receipt_signed_path']
                ?? '/api/payments/bank-receipt.php'
        )
    );

    $rejected = static function (string $action, string $reason) use ($db, $config, &$actor): void {
        $context = (new PaymentAuditContextFactory())->build($config, $actor, [], $action, 'INTRANET', $reason);
        (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $context + [
            'result' => 'REJECTED', 'is_terminal' => true, 'error_code' => $reason,
        ]);
    };

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        $rejected('VALIDATION_REJECTED', 'UC086_BANK_INVALID_JSON');
        throw SifException::validation('Invalid JSON');
    }
    $action = strtolower(trim((string) ($payload['action'] ?? 'register')));
    if (!in_array($action, ['register', 'ordered_shared'], true)) {
        $rejected('VALIDATION_REJECTED', 'UC086_BANK_UNKNOWN_ACTION');
        throw SifException::validation('Unknown bank receipt operation');
    }

    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['payments']['reconcile_roles'] ?? [])
    )));
    if ($allowedRoles === [] || array_intersect($roles, $allowedRoles) === []) {
        $rejected('ACCESS_DENIED', 'UC086_BANK_ACCESS_DENIED');
        throw SifException::forbidden(
            'Bank receipt reconciliation role is not authorized'
        );
    }

    $actor['effective_role'] = array_values(array_intersect($allowedRoles, $roles))[0];

    $transactions = new TransactionRunner($db);
    $paymentService = new PaymentService(
        $transactions,
        new PaymentPayloadValidator(),
        new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        )
    );
    $service = new BankReceiptPaymentService(
        new ManualPaymentInvoiceRepository(),
        $paymentService
    );

    $auditKey = 'BANK_RECEIPT|AUDIT:'
        . trim((string) ($payload['external_receipt_type'] ?? ''))
        . ':'
        . trim((string) ($payload['external_receipt_id'] ?? $payload['receipt_id'] ?? ''));
    if (mb_strlen($auditKey, 'UTF-8') > 120) {
        $auditKey = 'BANK_RECEIPT|AUDIT_HASH:' . hash('sha256', $auditKey);
    }

    $auditPayload = [
        'idempotency_key' => $auditKey,
        'source_channel' => 'INTRANET',
        'movement_type' => 'CHARGE',
        'method' => 'TRANSFERENCIA',
        'amount' => (string) ($payload['amount'] ?? $payload['import'] ?? ''),
        'movement_date' => (string) ($payload['movement_date'] ?? $payload['data_pag'] ?? ''),
        'allocations' => is_array($payload['allocations'] ?? null)
            ? $payload['allocations']
            : [],
    ];
    try {
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config,
            $actor,
            $auditPayload,
            'CREATE'
        );
    } catch (SifException $exception) {
        $rejected('VALIDATION_REJECTED', 'UC086_BANK_INVALID_AUDIT_METADATA');
        throw $exception;
    }

    if ($action === 'register') {
        $payload['created_by'] = (string) ($actor['actor_id'] ?? '');
    }

    $result = (new PaymentActionGateway(
        $db,
        $transactions,
        new PaymentActionEventRepository(new UuidGenerator())
    ))->run(
        $auditContext,
        static fn (\PDO $txDb): array => $action === 'ordered_shared'
            ? (new ManualSharedIntranetReceiptAdapter($service))->register($txDb, $payload, $actor)
            : $service->register($txDb, $payload)
    );

    $result['actor_id'] = (string) ($actor['actor_id'] ?? '');
    $result['request_id'] = (string) ($actor['request_id'] ?? '');

    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
