<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner, TransactionRunner};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\{
    AeatOperationsReadRepository,
    AeatSubmissionAttemptRepository,
    FiscalQueueRepository,
    FiscalQueueMetricsRepository,
    IncidentRepository,
    InternalApiRequestRepository
};
use Prisma\Sif\Service\{
    AeatEvidenceReconciliationService,
    AeatPreflight,
    AeatQueueOperationalAlerts,
    FiscalRuntimeFlags,
    AeatQueueIdInput,
    AeatQueueHeadJsonProjection,
    AeatReviewReconciliationService,
    InternalApiAuthenticator,
    InvoiceTypeCoverageAuditService
};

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
        (string) ($internalApi['aeat_operations_signed_path'] ?? '/api/aeat/operations.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $roles = array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    );
    $readRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['aeat']['read_roles'] ?? [])
    )));
    $reconcileRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['aeat']['reconcile_roles'] ?? [])
    )));

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $isReconcile = in_array($action, ['reconcile', 'reconcile_evidence'], true);
    $hasReadRole = $readRoles !== [] && array_intersect($roles, $readRoles) !== [];
    $effectiveReconcileRoles = array_values(array_intersect($roles, $reconcileRoles));
    $hasReconcileRole = $reconcileRoles !== [] && $effectiveReconcileRoles !== [];
    $canReconcile = $hasReadRole && $hasReconcileRole;
    $effectiveReconcileRole = $canReconcile ? (string) $effectiveReconcileRoles[0] : null;

    if (!$hasReadRole) {
        throw SifException::forbidden('AEAT operations role is not authorized');
    }
    if ($isReconcile && !$canReconcile) {
        throw SifException::forbidden('AEAT reconciliation role is not authorized');
    }

    $repository = new AeatOperationsReadRepository();

    if ($action === 'summary') {
        JsonResponse::send(['ok' => true, 'data' => $repository->summary($db)]);
        return;
    }
    if ($action === 'list') {
        $status = isset($payload['status']) ? (string) $payload['status'] : null;
        $limit = (int) ($payload['limit'] ?? 50);
        JsonResponse::send(['ok' => true, 'data' => $repository->listQueue($db, $status, $limit)]);
        return;
    }
    if ($action === 'detail') {
        JsonResponse::send([
            'ok' => true,
            'data' => $repository->detail($db, AeatQueueIdInput::parse($payload['queue_id'] ?? null)),
            'capabilities' => [
                'reconcile' => $canReconcile,
            ],
        ]);
        return;
    }
    if ($action === 'preflight') {
        $aeatEnabled = FiscalRuntimeFlags::aeatEnabled();
        $aeatPreflight = (new AeatPreflight())->check((array) ($config['aeat'] ?? []));
        $schemaChecks = (new MigrationRunner(dirname(__DIR__, 3) . '/database'))->inspect($db);
        $schemaReady = !in_array(false, $schemaChecks, true);
        $scopeReady = false;
        if ($schemaReady) {
            $invoiceTypeScope = (new InvoiceTypeCoverageAuditService())->audit($db);
            $scopeReady = ($invoiceTypeScope['f3_absent'] ?? false) === true;
        }

        // UC-054: the API and CLI must report the same operational queue holds.
        // This is read-only; REVIEW never authorizes a resend or fiscal mutation.
        $queueReady = false;
        $queueAlerts = [];
        $queueHead = null;
        if ($schemaReady && $scopeReady) {
            $queueMetrics = (new FiscalQueueMetricsRepository())->snapshot(
                $db,
                AeatQueueOperationalAlerts::staleLockSeconds(getenv('SIF_AEAT_STALE_LOCK_SECONDS')),
                $aeatEnabled
            );
            $queueHead = AeatQueueHeadJsonProjection::project($queueMetrics['head'] ?? null);
            $queueAlerts = (new AeatQueueOperationalAlerts())->evaluate(
                $queueMetrics,
                AeatQueueOperationalAlerts::positiveThreshold(getenv('SIF_AEAT_DEAD_LETTER_ALERT'), 1),
                AeatQueueOperationalAlerts::positiveThreshold(getenv('SIF_AEAT_DUE_ALERT'), 100),
                $config['aeat']['max_attempts'] ?? 3,
                $aeatEnabled
            );
            $queueReady = $queueAlerts === [];
        }

        $checks = (array) ($aeatPreflight['checks'] ?? []);
        $checks['schema_ready'] = $schemaReady;
        $checks['declared_invoice_scope_valid'] = $scopeReady;
        $checks['queue_operationally_ready'] = $queueReady;
        $requiredChecks = array_values(array_unique(array_merge(
            (array) ($aeatPreflight['required_checks'] ?? []),
            ['schema_ready', 'declared_invoice_scope_valid', 'queue_operationally_ready']
        )));

        $technicalReady = ($aeatPreflight['technical_ready'] ?? false) === true
            && $schemaReady
            && $scopeReady
            && $queueReady;
        JsonResponse::send([
            'ok' => true,
            'data' => AeatPreflight::readiness(
                $technicalReady, ($aeatPreflight['aeat_send_enabled'] ?? false) === true
            ) + [
                'checks' => $checks,
                'queue_alerts' => $queueAlerts,
                'queue_head' => $queueHead,
                'required_checks' => $requiredChecks,
            ],
        ]);
        return;
    }

    if ($action === 'reconcile_evidence') {
        $service = new AeatEvidenceReconciliationService(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            new IncidentRepository(),
            new AeatSubmissionAttemptRepository(),
            (string) ($config['aeat']['evidence_directory'] ?? '')
        );
        JsonResponse::send($service->reconcile(
            AeatQueueIdInput::parse($payload['queue_id'] ?? null),
            (string) ($payload['attempt_uuid'] ?? ''),
            (string) ($actor['actor_id'] ?? ''),
            $effectiveReconcileRole
        ));
        return;
    }
    if ($action === 'reconcile') {
        $service = new AeatReviewReconciliationService(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            new IncidentRepository()
        );
        JsonResponse::send($service->reconcile(
            AeatQueueIdInput::parse($payload['queue_id'] ?? null),
            (string) ($payload['attempt_uuid'] ?? ''),
            (string) ($actor['actor_id'] ?? ''),
            $effectiveReconcileRole
        ));
        return;
    }

    throw SifException::validation('Unknown AEAT operations action');
} catch (SifException $exception) {
    JsonResponse::fromThrowable($exception);
} catch (\Throwable $exception) {
    JsonResponse::send([
        'ok' => false,
        'error' => 'SIF AEAT operation failed',
    ], 500);
}
