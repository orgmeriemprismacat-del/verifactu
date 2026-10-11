<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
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
        (string) ($internalApi['payment_signed_path'] ?? '/api/payments/register.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    // UC-002 general payment registration has no enrollment-fund
    // provenance writer. REFUND must use the governed UC-006 path with
    // invoice owner, economic decision and a matching REFUND_EXIT, not this
    // generic CHARGE/COMPENSATION registration endpoint.
    if (strtoupper(trim((string) ($payload['movement_type'] ?? ''))) === 'REFUND') {
        throw SifException::forbidden(
            'Generic payment registration cannot create REFUND; use UC-006 with source-fund provenance'
        );
    }

    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['payments']['write_roles'] ?? [])
    )));
    if ($allowedRoles === [] || array_intersect($roles, $allowedRoles) === []) {
        throw SifException::forbidden('Payment registration role is not authorized');
    }

    $transactions = new TransactionRunner($db);
    $service = new PaymentService(
        $transactions,
        new PaymentPayloadValidator(),
        new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        )
    );

    $auditContext = (new PaymentAuditContextFactory())->build(
        $config,
        $actor,
        $payload,
        'CREATE'
    );

    $result = (new PaymentActionGateway(
        $db,
        $transactions,
        new PaymentActionEventRepository(new UuidGenerator())
    ))->run(
        $auditContext,
        static fn (\PDO $txDb): array =>
            $service->registerPaymentInTransaction($txDb, $payload)
    );

    $result['actor_id'] = (string) ($actor['actor_id'] ?? '');
    $result['request_id'] = (string) ($actor['request_id'] ?? '');

    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
