<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\{ConnectionFactory, TransactionRunner};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\{
    AeatOperationsReadRepository,
    AeatSubmissionAttemptRepository,
    FiscalQueueRepository,
    IncidentRepository,
    InternalApiRequestRepository
};
use Prisma\Sif\Service\{
    AeatEvidenceReconciliationService,
    AeatFiscalCorrectionService,
    AeatInvoiceRecordMapper,
    AeatPreflight,
    AeatReviewReconciliationService,
    FiscalRecordPayloadBuilder,
    FiscalRecordService,
    InternalApiAuthenticator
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
    $recordManageRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['aeat']['record_manage_roles'] ?? [])
    )));

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $isReconcile = in_array($action, ['reconcile', 'reconcile_evidence'], true);
    $isRecordMutation = in_array($action, ['subsanate_record', 'cancel_record'], true);
    $hasReadRole = $readRoles !== [] && array_intersect($roles, $readRoles) !== [];
    $effectiveReconcileRoles = array_values(array_intersect($roles, $reconcileRoles));
    $hasReconcileRole = $reconcileRoles !== [] && $effectiveReconcileRoles !== [];
    $canReconcile = $hasReadRole && $hasReconcileRole;
    $effectiveReconcileRole = $canReconcile ? (string) $effectiveReconcileRoles[0] : null;
    $effectiveRecordManageRoles = array_values(array_intersect($roles, $recordManageRoles));
    $canManageRecords = $hasReadRole
        && $recordManageRoles !== []
        && $effectiveRecordManageRoles !== [];
    $effectiveRecordManageRole = $canManageRecords
        ? (string) $effectiveRecordManageRoles[0]
        : null;

    if (!$hasReadRole) {
        throw SifException::forbidden('AEAT operations role is not authorized');
    }
    if ($isReconcile && !$canReconcile) {
        throw SifException::forbidden('AEAT reconciliation role is not authorized');
    }
    if ($isRecordMutation && !$canManageRecords) {
        throw SifException::forbidden('AEAT fiscal-record management role is not authorized');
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
            'data' => $repository->detail($db, (int) ($payload['queue_id'] ?? 0)),
            'capabilities' => [
                'reconcile' => $canReconcile,
                'record_manage' => $canManageRecords,
            ],
        ]);
        return;
    }
    if ($action === 'preflight') {
        JsonResponse::send([
            'ok' => true,
            'data' => (new AeatPreflight())->check((array) ($config['aeat'] ?? [])),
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
            (int) ($payload['queue_id'] ?? 0),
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
            (int) ($payload['queue_id'] ?? 0),
            (string) ($payload['attempt_uuid'] ?? ''),
            (string) ($actor['actor_id'] ?? ''),
            $effectiveReconcileRole
        ));
        return;
    }

    if (in_array($action, ['subsanate_record', 'cancel_record'], true)) {
        $issuer = $config['issuer'] ?? [];
        $aeatConfig = $config['aeat'] ?? [];

        $recordService = new FiscalRecordService(
            new TransactionRunner($db),
            new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),
            new \Prisma\Sif\Repository\FiscalRecordRepository(
                new \Prisma\Sif\Domain\HashCalculator()
            ),
            new FiscalRecordPayloadBuilder()
        );
        $mapper = new AeatInvoiceRecordMapper(
            (string) ($issuer['nif'] ?? ''),
            (string) ($issuer['name'] ?? ''),
            [
                'system_name' => (string) ($aeatConfig['system_name'] ?? ''),
                'system_id' => (string) ($aeatConfig['system_id'] ?? ''),
                'system_version' => (string) ($aeatConfig['system_version'] ?? ''),
                'installation_id' => (string) ($aeatConfig['installation_id'] ?? ''),
            ],
            (string) ($aeatConfig['default_exemption_reason'] ?? '') ?: null
        );
        $commands = new AeatFiscalCorrectionService($db, $recordService, $mapper);

        $commandInput = [
            'reason' => $payload['reason'] ?? null,
            'detail' => $payload['detail'] ?? null,
            'reference' => $payload['reference'] ?? null,
            'request_id' => (string) ($actor['request_id'] ?? ''),
            'created_by' => (string) ($actor['actor_id'] ?? ''),
        ];

        if ($action === 'subsanate_record') {
            $commandInput['subsanation_kind'] = $payload['subsanation_kind'] ?? null;
            $commandInput['correction_summary'] = $payload['correction_summary'] ?? null;
            $result = $commands->subsanateFromPersistedInvoice(
                (string) ($payload['uuid_factura'] ?? ''),
                $commandInput
            );
        } else {
            $commandInput['cancellation_mode'] = $payload['cancellation_mode'] ?? 'NORMAL';
            $result = $commands->cancelRecord(
                (string) ($payload['uuid_factura'] ?? ''),
                $commandInput
            );
        }

        $result['managed_by_role'] = $effectiveRecordManageRole;
        JsonResponse::send($result);
        return;
    }

    throw SifException::validation('Unknown AEAT operations action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
