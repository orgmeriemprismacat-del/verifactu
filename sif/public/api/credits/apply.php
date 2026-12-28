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

    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) (($config['payments']['write_roles'] ?? []))
    )));
    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $payload = json_decode($rawBody, true);
    $input = is_array($payload) && is_array($payload['payment'] ?? null) ? $payload['payment'] : [];
    $input['created_by'] = (string) ($actor['actor_id'] ?? '');
    $makeService = static fn (): CreditBalanceService => new CreditBalanceService(
        new TransactionRunner($db), new CreditBalanceRepository(new UuidGenerator()),
        new ManualPaymentInvoiceRepository(), new CreditBalancePayloadBuilder(),
        new PaymentPayloadValidator(), new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
        null, new EnrollmentFundMovementRepository(new UuidGenerator()),
        static fn()=>ConnectionFactory::makeLegacy($config)
    );
    if (is_array($payload) && ($payload['action'] ?? null) === 'preview_credit') {
        if ($allowedRoles === []) throw new RuntimeException('Payment write roles are not configured');
        if (array_intersect($roles, $allowedRoles) === []) throw SifException::forbidden('Credit compensation role is not authorized');
        if (!is_string($payload['uuid_credit'] ?? null) || !is_string($payload['uuid_factura'] ?? null)) {
            throw SifException::validation('Credit and invoice UUID must be strings');
        }
        (new PaymentPayloadValidator())->validateIdempotencyKey($input);
        if (($input['allocation_type'] ?? 'CREDIT_COMPENSATION') !== 'CREDIT_COMPENSATION') {
            throw SifException::validation('Invalid credit compensation allocation type');
        }
        JsonResponse::send($makeService()->previewCompensation($payload['uuid_credit'], $payload['uuid_factura'], $input));
        return;
    }
    $auditMetadataError = null;
    try {
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config, $actor, $input, 'LINK_COMPENSATION', 'INTRANET', 'CREDIT_BALANCE_APPLIED'
        );
    } catch (SifException $exception) {
        $auditMetadataError = $exception;
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], 'LINK_COMPENSATION', 'INTRANET', 'UC086_INVALID_AUDIT_METADATA'
        );
    }
    $result = (new PaymentActionGateway(
        $db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())
    ))->run($auditContext, static function (\PDO $txDb) use ($makeService, $payload, $roles, $allowedRoles, $input, $auditMetadataError): array {
        if ($allowedRoles === []) {
            throw new RuntimeException('Payment write roles are not configured');
        }
        if (array_intersect($roles, $allowedRoles) === []) {
            throw SifException::forbidden('Credit compensation role is not authorized');
        }

        if (!is_array($payload)) {
            throw SifException::validation('Invalid JSON');
        }

        if (strtolower(trim((string) ($payload['action'] ?? ''))) !== 'apply_credit') {
            throw SifException::validation('Unknown credit action');
        }

        if (!is_string($payload['uuid_credit'] ?? null)
            || !is_string($payload['uuid_factura'] ?? null)
        ) {
            throw SifException::validation('Credit and invoice UUID must be strings');
        }
        $uuidCredit = trim($payload['uuid_credit']);
        $uuidFactura = trim($payload['uuid_factura']);
        if ($uuidCredit === '' || $uuidFactura === '') {
            throw SifException::validation('Credit and invoice UUID are required');
        }

        if ($auditMetadataError !== null) { throw $auditMetadataError; }

        // An authenticated command identifies an order, never just an amount.
        // Keep the legacy derived key confined to internal service callers.
        (new PaymentPayloadValidator())->validateIdempotencyKey($input);
        if (($input['allocation_type'] ?? 'CREDIT_COMPENSATION') !== 'CREDIT_COMPENSATION') {
            throw SifException::validation('Invalid credit compensation allocation type');
        }
        $result = $makeService()->applyCreditByUuidInTransaction($txDb, $uuidCredit, $uuidFactura, $input);
        $result['payment_audit_changeset'] = [
            'operation' => 'CREDIT_COMPENSATION', 'uuid_credit' => $uuidCredit,
            'uuid_factura' => $uuidFactura, 'target_enrollment_id' => $input['target_enrollment_id'] ?? null,
            'target_invoice_line_id' => $input['target_invoice_line_id'] ?? null,
            'credit_review_confirmed' => $input['credit_review_confirmed'] ?? false,
        ];
        return $result;
    });

    if(($result['uc004_projection_required']??false)===true||($result['uc004_ordinary_projection_required']??false)===true||($result['uc004_specialist_projection_required']??false)===true){
        try{
            if(($result['uc004_specialist_projection_required']??false)===true)
                (new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService())->syncCompensation($db,ConnectionFactory::makeLegacy($config),$result['uuid_factura'],$result['uuid_payment']);
            else (new \Prisma\Sif\Service\OrdinaryEnrollmentPaymentProjection())->sync($db,ConnectionFactory::makeLegacy($config),$result['uuid_factura']);
            $result['projection_status']='APPLIED';
        }catch(\Throwable $e){
            error_log('SIF_UC004_COMPENSATION_PROJECTION_PENDING');
            $result['projection_status']='PENDING_RECOVERY';
        }
    }
    JsonResponse::send($result);
} catch (Throwable $exception) {
    if ($exception instanceof SifException && $exception->getCode() >= 400 && $exception->getCode() < 500) {
        JsonResponse::send([
            'ok' => false, 'command_rejected' => true, 'mutation_performed' => false,
            'payment_idempotency_key' => is_string($input['idempotency_key'] ?? null) ? trim($input['idempotency_key']) : null,
            'error' => $exception->getMessage(),
        ], (int) $exception->getCode());
        return;
    }
    JsonResponse::fromThrowable($exception);
}
