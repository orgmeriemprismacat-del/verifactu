<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\TpvReconciliationService;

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
            $internalApi['payment_reconciliation_signed_path']
            ?? '/api/payments/reconcile.php'
        )
    );

    // Only authenticated identifiers enter rejection events; never persist rows,
    // raw bodies, bank references or caller-selected source channels.
    $events = new PaymentActionEventRepository(new UuidGenerator());
    $rejected = static function (string $action, string $reason) use ($db, $config, &$actor, $events): void {
        $context = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], $action, 'RECONCILIATION', $reason
        );
        $events->append($db, $context + [
            'result' => 'REJECTED', 'is_terminal' => true, 'error_code' => $reason,
        ]);
    };

    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) (($config['payments']['reconcile_roles'] ?? []))
    )));
    if ($allowedRoles === []) {
        $rejected('ACCESS_DENIED', 'UC025_ROLES_NOT_CONFIGURED');
        throw new RuntimeException('Payment reconciliation roles are not configured');
    }

    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    if (array_intersect($roles, $allowedRoles) === []) {
        $rejected('ACCESS_DENIED', 'UC025_ACCESS_DENIED');
        throw SifException::forbidden('Payment reconciliation role is not authorized');
    }

    $actor['effective_role'] = array_values(array_intersect($allowedRoles, $roles))[0];

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        $rejected('VALIDATION_REJECTED', 'UC025_INVALID_JSON');
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if ($action !== 'reconcile_tpv_file') {
        $rejected('VALIDATION_REJECTED', 'UC025_UNKNOWN_ACTION');
        throw SifException::validation('Unknown payment reconciliation action');
    }

    // Reconciliation keys allow 140 characters; payment keys allow only 120.
    // Store a digest for correlation, not a truncated/reinterpreted payment key.
    try {
        $context = (new PaymentAuditContextFactory())->build(
            $config, $actor,
            ['correlation_id' => $payload['correlation_id'] ?? $actor['request_id']],
            'RECONCILE', 'RECONCILIATION'
        );
    } catch (SifException $exception) {
        $rejected('VALIDATION_REJECTED', 'UC025_INVALID_AUDIT_METADATA');
        throw $exception;
    }
    $context['changeset'] = [
        'audit_scope' => 'TPV_RECONCILIATION',
        'reconciliation_key_hash' => hash('sha256', (string) ($payload['idempotency_key'] ?? '')),
        'creates_payments' => false, 'creates_invoices' => false,
    ];
    $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
    $result = $gateway->runService($context, static function (TransactionRunner $transactions) use ($payload, $actor, $context): array {
        $service = new TpvReconciliationService(
            $transactions, new TpvReconciliationRepository(new UuidGenerator())
        );
        return $service->reconcile(
            (string) ($payload['input_hash'] ?? ''),
            (string) ($payload['idempotency_key'] ?? ''),
            (string) ($actor['actor_id'] ?? ''),
            $context['correlation_id'],
            is_array($payload['rows'] ?? null) ? $payload['rows'] : []
        );
    });
    JsonResponse::send($result);
} catch (Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
