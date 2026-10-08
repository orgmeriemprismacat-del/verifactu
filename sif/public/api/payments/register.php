<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\InstallmentEnrollmentFundAllocationService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\PaymentEnrollmentFundAllocationService;
use Prisma\Sif\Service\PaymentOutcomeMapper;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'outcome' => 'ERROR', 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'outcome' => 'ERROR', 'error' => 'Could not read request body'], 400);
    return;
}

$outcomes = new PaymentOutcomeMapper();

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

    $uuids = new UuidGenerator();
    $auditEvents = new PaymentActionEventRepository($uuids);
    $auditFactory = new PaymentAuditContextFactory();

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        $rejection = $auditFactory->build(
            $config,
            $actor,
            [],
            'VALIDATION_REJECTED',
            'SIF_API',
            'INVALID_JSON'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'INVALID_JSON',
        ]));

        throw SifException::validation('Invalid JSON');
    }

    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['payments']['write_roles'] ?? [])
    )));
    $authorizedRoles = array_values(array_intersect($allowedRoles, $roles));
    if ($allowedRoles === [] || $authorizedRoles === []) {
        $rejection = $auditFactory->build(
            $config,
            $actor,
            uc002SafeAuditPayload($payload),
            'ACCESS_DENIED',
            'SIF_API',
            'UC002_ACCESS_DENIED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_ACCESS_DENIED',
        ]));

        throw SifException::forbidden('Payment registration role is not authorized');
    }

    $auditedActor = $actor;
    $auditedActor['effective_role'] = $authorizedRoles[0];

    $method = uc002UpperString($payload['method'] ?? null);
    $sourceChannel = uc002UpperString(
        $payload['source_channel'] ?? null
    );
    if ($method === 'REDSYS'
        || in_array(
            $sourceChannel,
            ['TPV', 'REDSYS', 'REDSYS_CALLBACK', 'REDSYS_WORKER'],
            true
        )
    ) {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_RECONCILIATION_ROUTE_REQUIRED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_RECONCILIATION_ROUTE_REQUIRED',
        ]));

        throw SifException::conflict(
            'TPV and Redsys payments must use the dedicated reconciliation flow'
        );
    }

    if ($sourceChannel === 'INTRANET'
        && $method === 'TRANSFERENCIA'
        && uc002TrimmedString($payload['bank'] ?? null) === ''
    ) {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_TRANSFER_BANK_REQUIRED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_TRANSFER_BANK_REQUIRED',
        ]));

        throw SifException::validation(
            'Intranet transfer payments require bank metadata'
        );
    }

    if ($sourceChannel === 'INTRANET'
        && in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)
        && uc002TrimmedString($payload['reference'] ?? null) === ''
    ) {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_EXTERNAL_RECEIPT_REQUIRED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_EXTERNAL_RECEIPT_REQUIRED',
        ]));

        throw SifException::validation(
            'Intranet manual payments require a stable external reference'
        );
    }

    $movementType = uc002UpperString(
        $payload['movement_type'] ?? null
    );
    if ($movementType !== '' && $movementType !== 'CHARGE') {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_MOVEMENT_ROUTE_REQUIRED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_MOVEMENT_ROUTE_REQUIRED',
        ]));

        throw SifException::conflict(
            'Refunds and compensations must use their dedicated SIF flows'
        );
    }

    $hasCompensationAllocation = false;
    foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
        if (is_array($allocation)
            && uc002UpperString(
                $allocation['allocation_type'] ?? null
            ) === 'CREDIT_COMPENSATION'
        ) {
            $hasCompensationAllocation = true;
            break;
        }
    }

    if ($method === 'COMPENSACIO' || $hasCompensationAllocation) {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_COMPENSATION_ROUTE_REQUIRED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_COMPENSATION_ROUTE_REQUIRED',
        ]));

        throw SifException::conflict(
            'Credit compensations must use the dedicated UC-006 flow'
        );
    }

    $hasClaimAllocation = false;
    foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
        if (is_array($allocation)
            && uc002UpperString(
                $allocation['allocation_type'] ?? null
            ) === 'CLAIM_PAYMENT'
        ) {
            $hasClaimAllocation = true;
            break;
        }
    }

    if ($hasClaimAllocation) {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_CLAIM_ROUTE_REQUIRED'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_CLAIM_ROUTE_REQUIRED',
        ]));

        throw SifException::conflict(
            'Claim payments must use the dedicated UC-024 endpoint'
        );
    }

    $transactions = new TransactionRunner($db);
    $service = new PaymentService(
        $transactions,
        new PaymentPayloadValidator(),
        new PaymentRepository(
            $uuids,
            new PaymentStatusCalculator()
        )
    );
    $fundMovements = new EnrollmentFundMovementRepository($uuids);
    $installmentFunds = new InstallmentEnrollmentFundAllocationService(
        $fundMovements
    );
    $paymentFunds = new PaymentEnrollmentFundAllocationService(
        $fundMovements
    );

    $hasExplicitEnrollmentPlan = isset($payload['enrollment_allocations'])
        && is_array($payload['enrollment_allocations'])
        && $payload['enrollment_allocations'] !== [];

    $hasInstallmentAllocation = false;
    foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
        if (is_array($allocation)
            && uc002UpperString(
                $allocation['allocation_type'] ?? null
            ) === 'INSTALLMENT_PAYMENT'
        ) {
            $hasInstallmentAllocation = true;
            break;
        }
    }

    try {
        $auditContext = $auditFactory->build(
            $config,
            $auditedActor,
            $payload,
            'CREATE'
        );
    } catch (SifException $auditException) {
        $rejection = $auditFactory->build(
            $config,
            $auditedActor,
            uc002SafeAuditPayload($payload),
            'VALIDATION_REJECTED',
            'SIF_API',
            'UC002_INVALID_AUDIT_METADATA'
        );
        $auditEvents->append($db, array_merge($rejection, [
            'result' => 'REJECTED',
            'is_terminal' => true,
            'error_code' => 'UC002_INVALID_AUDIT_METADATA',
        ]));

        throw $auditException;
    }

    $result = (new PaymentActionGateway(
        $db,
        $transactions,
        $auditEvents
    ))->run(
        $auditContext,
        static function (\PDO $txDb) use (
            $service,
            $payload,
            $hasExplicitEnrollmentPlan,
            $hasInstallmentAllocation,
            $paymentFunds,
            $installmentFunds
        ): array {
            $paymentFunds->assertAttributionContract(
                $payload,
                $txDb
            );

            $paymentResult = $service->registerPaymentInTransaction(
                $txDb,
                $payload
            );

            if ($hasExplicitEnrollmentPlan) {
                $paymentResult['enrollment_fund_allocation'] =
                    $paymentFunds->allocate(
                        $txDb,
                        $payload,
                        $paymentResult
                    );
            } elseif ($hasInstallmentAllocation) {
                $paymentResult['enrollment_fund_allocation'] =
                    $installmentFunds->allocate(
                        $txDb,
                        $payload,
                        $paymentResult
                    );
            }

            return $paymentResult;
        }
    );

    $result['outcome'] = $outcomes->success($result);
    $result['actor_id'] = (string) ($actor['actor_id'] ?? '');
    $result['request_id'] = (string) ($actor['request_id'] ?? '');

    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::send([
        'ok' => false,
        'outcome' => $outcomes->failure($exception),
        'error' => $outcomes->publicMessage($exception),
    ], $outcomes->status($exception));
}

function uc002SafeAuditPayload(array $payload): array
{
    $safe = [];
    foreach ([
        'idempotency_key' => 120,
        'correlation_id' => 120,
        'causation_id' => 120,
    ] as $field => $maxLength) {
        $value = $payload[$field] ?? null;
        if (!is_string($value)) {
            continue;
        }

        $value = trim($value);
        if ($value !== '' && mb_strlen($value, 'UTF-8') <= $maxLength) {
            $safe[$field] = $value;
        }
    }

    return $safe;
}

function uc002UpperString(mixed $value): string
{
    return is_string($value)
        ? strtoupper(trim($value))
        : '';
}

function uc002TrimmedString(mixed $value): string
{
    return is_string($value) ? trim($value) : '';
}

