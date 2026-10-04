<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\{ConnectionFactory, TransactionRunner};
use Prisma\Sif\Domain\{HashCalculator, UuidGenerator};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\{
    AeatOperationsReadRepository,
    FiscalQueueRepository,
    FiscalRecordRepository,
    FiscalSequenceRepository,
    IncidentRepository,
    InternalApiRequestRepository,
    InvoiceRepository,
    ManualPaymentInvoiceRepository,
    RectificationRepository
};
use Prisma\Sif\Service\{
    AeatPreflight,
    AeatReviewReconciliationService,
    FiscalRecordPayloadBuilder,
    FiscalRecordService,
    InternalApiAuthenticator,
    InvoicePayloadValidator,
    InvoiceService,
    ManualRectificationPayloadBuilder,
    ManualRectificationService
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

    $roles = normaliseRoles((array) ($actor['roles'] ?? []));
    $readRoles = normaliseRoles((array) ($config['aeat']['read_roles'] ?? []));
    $reconcileRoles = normaliseRoles((array) ($config['aeat']['reconcile_roles'] ?? []));
    $correctionRoles = normaliseRoles((array) ($config['aeat']['correction_roles'] ?? []));

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $correctionActions = ['rectify', 'cancel', 'subsanate'];
    if ($action === 'reconcile') {
        assertRole($roles, $reconcileRoles, 'AEAT reconciliation role is not authorized');
    } elseif (in_array($action, $correctionActions, true)) {
        assertRole($roles, $correctionRoles, 'Fiscal correction role is not authorized');
    } else {
        assertRole($roles, $readRoles, 'AEAT operations role is not authorized');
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

    if ($action === 'reconcile') {
        $service = new AeatReviewReconciliationService(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            new IncidentRepository()
        );
        JsonResponse::send($service->reconcile(
            (int) ($payload['queue_id'] ?? 0),
            (string) ($payload['attempt_uuid'] ?? ''),
            (string) ($actor['actor_id'] ?? '')
        ));
        return;
    }

    if ($action === 'cancel') {
        rejectRawAeatFields($payload);
        $service = new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder()
        );
        JsonResponse::send($service->createCancellationByUuid(
            requiredString($payload, 'uuid_factura'),
            [
                'reason' => requiredString($payload, 'reason'),
                'detail' => optionalString($payload, 'detail'),
                'reference' => optionalString($payload, 'reference'),
                'cancellation_mode' => strtoupper(optionalString($payload, 'cancellation_mode') ?? 'NORMAL'),
                'created_by' => (string) ($actor['actor_id'] ?? ''),
            ]
        ));
        return;
    }

    if ($action === 'subsanate') {
        rejectRawAeatFields($payload);
        $service = new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder()
        );
        JsonResponse::send($service->createSubsanationByUuid(
            requiredString($payload, 'uuid_factura'),
            [
                'reason' => requiredString($payload, 'reason'),
                'detail' => optionalString($payload, 'detail'),
                'reference' => optionalString($payload, 'reference'),
                'subsanation_kind' => strtoupper(requiredString($payload, 'subsanation_kind')),
                'correction_summary' => optionalString($payload, 'correction_summary'),
                'created_by' => (string) ($actor['actor_id'] ?? ''),
            ]
        ));
        return;
    }

    if ($action === 'rectify') {
        rejectRawAeatFields($payload);
        $type = strtoupper(requiredString($payload, 'type'));
        if (!in_array($type, ['R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Invalid rectifying invoice type');
        }

        $invoiceService = new InvoiceService(
            new TransactionRunner($db),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(), new HashCalculator())
        );
        $service = new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            $invoiceService
        );

        JsonResponse::send($service->issueByUuid(
            $db,
            requiredString($payload, 'uuid_factura'),
            [
                'amount' => requiredString($payload, 'amount'),
                'reason' => requiredString($payload, 'reason'),
                'mode' => strtoupper(requiredString($payload, 'mode')),
                'type' => $type,
                'detail' => optionalString($payload, 'detail'),
                'reference' => optionalString($payload, 'reference'),
                'created_by' => (string) ($actor['actor_id'] ?? ''),
            ]
        ));
        return;
    }

    throw SifException::validation('Unknown AEAT operations action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}

function normaliseRoles(array $roles): array
{
    return array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        $roles
    )));
}

function assertRole(array $actorRoles, array $allowedRoles, string $message): void
{
    if ($allowedRoles === [] || array_intersect($actorRoles, $allowedRoles) === []) {
        throw SifException::forbidden($message);
    }
}

function requiredString(array $payload, string $field): string
{
    $value = trim((string) ($payload[$field] ?? ''));
    if ($value === '' || mb_strlen($value, 'UTF-8') > 500) {
        throw SifException::validation('Missing or invalid field ' . $field);
    }
    return $value;
}

function optionalString(array $payload, string $field): ?string
{
    if (!array_key_exists($field, $payload) || $payload[$field] === null) {
        return null;
    }
    $value = trim((string) $payload[$field]);
    if ($value === '') {
        return null;
    }
    if (mb_strlen($value, 'UTF-8') > 500) {
        throw SifException::validation('Invalid field ' . $field);
    }
    return $value;
}

function rejectRawAeatFields(array $payload): void
{
    foreach (['aeat_fields', 'aeat_header', 'corrected_fields'] as $field) {
        if (array_key_exists($field, $payload)) {
            throw SifException::validation(
                'Raw AEAT fields are server-derived and cannot be supplied by intranet clients'
            );
        }
    }
}
