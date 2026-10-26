<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Repository\PaymentActionEventRepository;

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

    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) (($config['payments']['reconcile_roles'] ?? []))
    )));

    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $payload = json_decode($rawBody, true);
    $validJson = is_array($payload);
    $payload = $validJson ? $payload : [];

    $service = new TpvReconciliationService(
        new TransactionRunner($db),
        new TpvReconciliationRepository(new UuidGenerator())
    );

    $auditMetadataError = null;
    try {
        $context = (new PaymentAuditContextFactory())->build(
            $config, $actor, array_diff_key($payload, ['idempotency_key' => true]),
            'RECONCILE', 'RECONCILIATION', 'UC086_TPV_RECONCILE'
        );
    } catch (SifException $exception) {
        $auditMetadataError = $exception;
        $context = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], 'RECONCILE', 'RECONCILIATION', 'UC086_INVALID_AUDIT_METADATA'
        );
    }
    $context['actor_type'] = 'HUMAN';
    // Reconciliation keys allow 140 characters; do not store them as payment keys.
    $context['payment_idempotency_key'] = null;
    $result = (new PaymentActionGateway(
        $db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())
    ))->run($context, static function (\PDO $db) use ($roles, $allowedRoles, $validJson, $payload, $service, $actor, $auditMetadataError): array {
        if ($allowedRoles === []) {
            throw new RuntimeException('Payment reconciliation roles are not configured');
        }

        if (array_intersect($roles, $allowedRoles) === []) {
            throw SifException::forbidden('Payment reconciliation role is not authorized');
        }
        if (!$validJson) {
            throw SifException::validation('Invalid JSON');
        }
        if ($auditMetadataError !== null) { throw $auditMetadataError; }
        if (strtolower(trim((string) ($payload['action'] ?? ''))) !== 'reconcile_tpv_file') {
            throw SifException::validation('Unknown payment reconciliation action');
        }
        return $service->reconcileInTransaction(
            $db,
            (string) ($payload['input_hash'] ?? ''),
            (string) ($payload['idempotency_key'] ?? ''),
            (string) ($actor['actor_id'] ?? ''),
            (string) ($payload['correlation_id'] ?? ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '')),
            is_array($payload['rows'] ?? null) ? $payload['rows'] : []
        );
    });
    JsonResponse::send($result);
} catch (Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
