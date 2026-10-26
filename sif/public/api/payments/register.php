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
use Prisma\Sif\Service\PaymentRegistrationReceiptGuard;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\OrderedEnrollmentPaymentPlan;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;
use Prisma\Sif\Service\Uc002OrdinaryManualReceiptPostcommitRuntime;
use Prisma\Sif\Service\Uc002ManualInvoiceScopeGuard;
use Prisma\Sif\Service\Uc002OrdinaryPilotPolicy;
use Prisma\Sif\Service\Uc023GenericInstallmentReplayGate;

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

    // Persist rejections independently of a payment transaction. Never store raw
    // request bodies, bank data or other sensitive payload fields in audit events.
    $rejected = static function (string $action, string $reason, array $safePayload = []) use ($db, $config, &$actor): void {
        $context = (new PaymentAuditContextFactory())->build(
            $config, $actor, $safePayload, $action, 'SIF_API', $reason
        );
        (new PaymentActionEventRepository(new UuidGenerator()))->append($db, array_merge($context, [
            'result' => 'REJECTED', 'is_terminal' => true, 'error_code' => $reason,
        ]));
    };

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        $rejected('VALIDATION_REJECTED', 'INVALID_JSON');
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
        $rejected('ACCESS_DENIED', 'UC002_ACCESS_DENIED');
        throw SifException::forbidden('Payment registration role is not authorized');
    }

    $actor['effective_role'] = array_values(array_intersect($allowedRoles, $roles))[0];

    // UC-002 only accepts direct manual charge registrations. Other economic
    // operations must use their dedicated authenticated reconciliation flows.
    $method = strtoupper(trim((string) ($payload['method'] ?? '')));
    $channel = strtoupper(trim((string) ($payload['source_channel'] ?? '')));
    $movement = strtoupper(trim((string) ($payload['movement_type'] ?? '')));
    if ($method === 'REDSYS' || in_array($channel, ['TPV', 'RECONCILIATION', 'REDSYS', 'REDSYS_CALLBACK', 'REDSYS_WORKER'], true)) {
        $rejected('VALIDATION_REJECTED', 'UC002_RECONCILIATION_ROUTE_REQUIRED');
        throw SifException::conflict('Redsys payments require the dedicated reconciliation flow');
    }
    if ($method === 'COMPENSACIO' || ($movement !== '' && $movement !== 'CHARGE')) {
        $rejected('VALIDATION_REJECTED', 'UC002_MOVEMENT_ROUTE_REQUIRED');
        throw SifException::conflict('Non-charge economic movements require their dedicated flow');
    }
    foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
        if (!is_array($allocation)) {
            continue;
        }
        $type = strtoupper(trim((string) ($allocation['allocation_type'] ?? '')));
        if (in_array($type, ['CREDIT_COMPENSATION', 'CLAIM_PAYMENT'], true)) {
            $rejected('VALIDATION_REJECTED', 'UC002_SPECIAL_ROUTE_REQUIRED');
            throw SifException::conflict('Compensations and claim payments require their dedicated flow');
        }
    }
    if ($channel === 'INTRANET' && $method === 'TRANSFERENCIA'
        && trim((string) ($payload['bank'] ?? '')) === '') {
        $rejected('VALIDATION_REJECTED', 'UC002_TRANSFER_BANK_REQUIRED');
        throw SifException::validation('Intranet transfer payments require bank metadata');
    }
    if ($channel === 'INTRANET' && in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)
        && trim((string) ($payload['reference'] ?? '')) === '') {
        $rejected('VALIDATION_REJECTED', 'UC002_EXTERNAL_RECEIPT_REQUIRED');
        throw SifException::validation('Intranet manual payments require a stable external reference');
    }

    // Receipt identity is distinct from request idempotency. The pure guard
    // is unit-testable and rejects untraceable manual/transfer money receipts.
    try {
        (new PaymentRegistrationReceiptGuard())->assertPresent($payload);
    } catch (SifException $exception) {
        $rejected('VALIDATION_REJECTED', 'UC002_RECEIPT_IDENTITY_REQUIRED');
        throw $exception;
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

    try {
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config,
            $actor,
            $payload,
            'CREATE'
        );
    } catch (SifException $exception) {
        // Invalid optional audit metadata must not create a payment or ledger
        // movement; persist a reason-only rejection using trusted identifiers.
        $rejected('VALIDATION_REJECTED', 'UC002_INVALID_AUDIT_METADATA');
        throw $exception;
    }

    $funds = new PaymentEnrollmentFundAllocationService(
        new EnrollmentFundMovementRepository(new UuidGenerator())
    );

    $installmentFunds = new InstallmentEnrollmentFundAllocationService(
        new EnrollmentFundMovementRepository(new UuidGenerator())
    );

    // New UC-002 ordinary route is STAGED. The signed API serves other
    // channels: a feature flag cannot silently enable this route in PROD.
    // Never infer UC-002 eligibility solely from a browser flow_variant.
    $uc002Pilot = Uc002OrdinaryPilotPolicy::enabled($config, $payload);
    if (array_key_exists('derive_enrollment_order', $payload) && !$uc002Pilot) {
        throw SifException::conflict('UC002 ordered registration is not activated');
    }

    $result = (new PaymentActionGateway(
        $db,
        $transactions,
        new PaymentActionEventRepository(new UuidGenerator())
    ))->run(
        $auditContext,
        static function (\PDO $txDb) use ($service, $payload, $funds, $installmentFunds, $uc002Pilot): array {
            // The authenticated endpoint must re-check fiscal ownership from
            // locked SIF rows; flow_variant/browser data alone is not authority.
            if ($uc002Pilot) {
                // Fiscal source and order are rechecked under the SIF writer lock.
                (new Uc002ManualInvoiceScopeGuard())->assertOrdinary($txDb, $payload);
                if (array_key_exists('derive_enrollment_order', $payload) && !is_bool($payload['derive_enrollment_order'])) {
                    throw SifException::validation('Invalid ordered enrollment attribution selector');
                }
                if (($payload['derive_enrollment_order'] ?? false) === true) {
                    $payload = (new PaymentPayloadValidator())->validate($payload);
                    $payload = (new OrderedEnrollmentPaymentPlan(
                        new EnrollmentFundMovementRepository(new UuidGenerator()),
                        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
                    ))->derive($txDb, $payload);
                }
            }
            $funds->assertAttributionContract($payload, $txDb);
            $hasInstallment = false;
            foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
                if (is_array($allocation) && strtoupper(trim((string) ($allocation['allocation_type'] ?? ''))) === 'INSTALLMENT_PAYMENT') {
                    $hasInstallment = true;
                }
            }
            $hasExplicitPlan = isset($payload['enrollment_allocations'])
                && is_array($payload['enrollment_allocations']) && $payload['enrollment_allocations'] !== [];
            if ($hasInstallment && $hasExplicitPlan) {
                throw SifException::validation('Installment and explicit enrollment allocation plans cannot be combined');
            }
            // UC-023 is owned by /api/payments/installment.php. The generic
            // route may recover an older confirmed command only if its
            // original allocation AND fund lot already exist. This runs
            // before PaymentService, so it cannot create NEW installment money
            // or backfill a historical receipt with missing provenance.
            if ($hasInstallment && $uc002Pilot) {
                (new Uc023GenericInstallmentReplayGate())->assertReplayOnly($txDb, $payload);
            }
            $paymentResult = $service->registerPaymentInTransaction($txDb, $payload);
            if ($hasExplicitPlan) {
                $paymentResult['enrollment_fund_allocation'] = $funds->allocate($txDb, $payload, $paymentResult, $uc002Pilot);
            }
            if ($hasInstallment) {
                $paymentResult['enrollment_fund_allocation'] = $installmentFunds->allocate($txDb, $payload, $paymentResult);
            }
            return $paymentResult;
        }
    );

    // PaymentActionGateway has committed here. Never let a WEB outage turn
    // an acknowledged SIF receipt into a failed charge response.
    if ($uc002Pilot) {
        // A missing WEB projector dependency, constructor failure, or
        // malformed postcommit result must never turn the already committed
        // SIF CHARGE into a failed HTTP payment, nor authorize a second one.
        try {
            $result['web_projection'] = (new Uc002WebPaymentProjectionRuntime())
                ->afterCommit($db, $config, $payload, $result);
        } catch (\Throwable) {
            $result['web_projection'] = [
                'status' => 'PENDING',
                'retry_payment' => false,
                'code' => 'UC002_WEB_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW',
            ];
        }
        // The ordinary course receipt may be notified only after the SIF
        // CHARGE COMMIT and an acknowledged WEB monetary projection. It reuses
        // the versioned UC-047 journal and UC-058 outbox; never sends SMTP.
        // Constructor/autoload errors after COMMIT cannot change the payment
        // ACK to "failed" or trigger another registration attempt.
        try {
            $result['manual_receipt_notice'] = (new Uc002OrdinaryManualReceiptPostcommitRuntime())
                ->afterCommit($db, $config, $payload, $result, $result['web_projection']);
        } catch (\Throwable) {
            $result['manual_receipt_notice'] = [
                'status' => 'PENDING',
                'web_summary_status' => 'PENDING_OR_REVIEW',
                'notification_queued' => false,
                'smtp_attempted' => false,
                'retry_payment' => false,
                'code' => 'UC058_ORDINARY_POSTCOMMIT_REQUIRES_REVIEW',
            ];
        }
    }
    $result['actor_id'] = (string) ($actor['actor_id'] ?? '');
    $result['request_id'] = (string) ($actor['request_id'] ?? '');

    $result['outcome'] = $outcomes->success($result);
    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::send([
        'ok' => false,
        'outcome' => $outcomes->failure($exception),
        'error' => $outcomes->publicMessage($exception),
    ], $outcomes->status($exception));
}

