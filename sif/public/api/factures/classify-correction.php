<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\FiscalNoEffectApprovalPolicy;
use Prisma\Sif\Service\FiscalNoEffectApprovalService;
use Prisma\Sif\Service\FiscalNoEffectSourceUnavailableVerifier;
use Prisma\Sif\Service\FiscalNoEffectSourceEvidenceGuard;
use Prisma\Sif\Service\InternalFiscalNoEffectScopeResolver;
use Prisma\Sif\Service\FiscalCorrectionClassifier;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\RectificationDecisionFingerprint;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

// Bound unauthenticated input before opening a DB connection.
$rawBody = file_get_contents('php://input', false, null, 0, 131073);
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

if (strlen($rawBody) > 131072) {
    JsonResponse::send(['ok' => false, 'error' => 'Request body too large'], 413);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $classificationConfig = $config['fiscal_correction'] ?? [];

    if (($classificationConfig['enabled'] ?? false) !== true) {
        throw SifException::forbidden('UC-074 fiscal classification is disabled');
    }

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
            $internalApi['fiscal_correction_signed_path']
                ?? '/api/factures/classify-correction.php'
        )
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if (in_array($action, ['propose_case', 'confirm_case', 'case_status'], true)) {
        $actor = (new InternalFiscalCorrectionScopeResolver(
            (array) ($classificationConfig['write_roles'] ?? [])
        ))->resolve($actor);
        JsonResponse::send(\Prisma\Sif\Service\FiscalCorrectionCaseRuntime::make($db, $config)
            ->handle($actor, $payload));
        return;
    }

    if ($action === 'approve_no_fiscal_effect') {
        if (($classificationConfig['no_effect_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 NO_FISCAL_EFFECT approval is disabled');
        }
        $allowedFields = [
            'action', 'uuid_factura', 'approval_request_id', 'reason_code',
            'source_operation_type', 'source_operation_id', 'approval_evidence',
        ];
        $unknown = array_diff(array_keys($payload), $allowedFields);
        if ($unknown !== []) {
            throw SifException::validation(
                'Unsupported UC-074 no-effect request field: ' . (string) reset($unknown)
            );
        }

        $fiscalActor = (new InternalFiscalNoEffectScopeResolver(
            (array) ($classificationConfig['no_effect_write_roles'] ?? [])
        ))->resolve($actor);
        $policy = new FiscalNoEffectApprovalPolicy(
            (string) ($classificationConfig['policy_version'] ?? ''),
            (array) ($classificationConfig['no_effect_reason_codes'] ?? []),
            (array) ($classificationConfig['no_effect_operation_types'] ?? [])
        );
        JsonResponse::send((new FiscalNoEffectApprovalService(
            new ManualPaymentInvoiceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new OperationalEventRepository(new UuidGenerator()),
            new \Prisma\Sif\Service\FiscalCorrectionSourceGuard(),
            new \Prisma\Sif\Service\FiscalCorrectionSourceFingerprint(),
            $policy,
            new FiscalNoEffectSourceUnavailableVerifier(),
            new FiscalNoEffectSourceEvidenceGuard(),
            (string) ($config['env'] ?? '')
        ))->approve(
            $db,
            $fiscalActor,
            (string) ($payload['uuid_factura'] ?? ''),
            [
                'reason_code' => $payload['reason_code'] ?? null,
                'source_operation_type' => $payload['source_operation_type'] ?? null,
                'source_operation_id' => $payload['source_operation_id'] ?? null,
                'approval_evidence' => $payload['approval_evidence'] ?? null,
            ],
            (string) ($payload['approval_request_id'] ?? '')
        ));
        return;
    }

    // The existing R1/R3/R4 route retains its own distinct authorization.
    $actor = (new InternalFiscalCorrectionScopeResolver(
        (array) ($classificationConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $unknownFields = array_diff(
        array_keys($payload),
        [
            'action',
            'uuid_factura',
            'correction',
            'approval',
            'correlation_id',
            'causation_id',
        ]
    );
    if ($unknownFields !== []) {
        throw SifException::validation(
            'Unsupported UC-074 request field: ' . (string) reset($unknownFields)
        );
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if ($action !== 'approve_rectification') {
        throw SifException::validation('Unknown UC-074 classification action');
    }

    $correction = $payload['correction'] ?? null;
    $approval = $payload['approval'] ?? null;
    if (!is_array($correction) || !is_array($approval)) {
        throw SifException::validation('UC-074 correction and approval blocks are required');
    }

    $classifier = new FiscalCorrectionClassifier(
        $db,
        new TransactionRunner($db),
        new ManualPaymentInvoiceRepository(),
        new FiscalCorrectionDecisionRepository(),
        new SifAuditEventRepository(new UuidGenerator()),
        new FiscalCorrectionDecisionGuard(),
        new ManualRectificationPayloadBuilder(),
        new RectificationDecisionFingerprint(),
        (string) ($config['env'] ?? 'unknown'),
        (string) ($classificationConfig['policy_version'] ?? '')
    );

    JsonResponse::send($classifier->approveRectification(
        $actor,
        (string) ($payload['uuid_factura'] ?? ''),
        $correction,
        $approval,
        [
            'correlation_id' => $payload['correlation_id'] ?? null,
            'causation_id' => $payload['causation_id'] ?? null,
        ]
    ));
} catch (SifException $exception) {
    JsonResponse::fromThrowable($exception);
} catch (\Throwable $exception) {
    JsonResponse::send(['ok' => false, 'error' => 'Internal fiscal workflow error'], 500);
}
