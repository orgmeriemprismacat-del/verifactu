<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Service\FiscalRecordUc074ApiRequest;
use Prisma\Sif\Service\FiscalRecordUc074ApprovalService;
use Prisma\Sif\Service\FiscalRecordUc074EvidenceGuard;
use Prisma\Sif\Service\FiscalRecordUc074Fingerprint;
use Prisma\Sif\Service\FiscalRecordUc075ExecutionContext;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalFiscalRecordApprovalScopeResolver;
use Prisma\Sif\Service\InternalFiscalRecordExecutionScopeResolver;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$body = file_get_contents('php://input');
if ($body === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $json = json_decode($body, true);
    if (!is_array($json) || array_is_list($json)) {
        throw SifException::validation('Expected UC-074 fiscal record JSON object');
    }
    $request = (new FiscalRecordUc074ApiRequest())->parse($json);
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $recordConfig = require dirname(__DIR__, 3) . '/config/uc074-fiscal-record.php';
    $approval = in_array($request['action'], ['preview_record', 'approve_record'], true);
    $read = $request['action'] === 'get_record';

    // Disabled actions do not open a DB connection or consume an HMAC nonce.
    if (!$read && ($recordConfig[$approval ? 'approval_enabled' : 'execution_enabled'] ?? false) !== true) {
        throw SifException::forbidden('UC-074 fiscal record action is disabled');
    }

    $type = $request['record_type'];
    $allowedTypes = array_map(
        static fn (string $v): string => strtoupper(trim($v)),
        (array) ($recordConfig['allowed_record_types'] ?? [])
    );
    $reasonsByType = [
        'ANULACIO' => (array) ($recordConfig['anulacio_reason_codes'] ?? []),
        'SUBSANACIO' => (array) ($recordConfig['subsanacio_reason_codes'] ?? []),
    ];
    $allowedReasons = array_map(
        static fn (string $v): string => strtoupper(trim($v)),
        $reasonsByType[$type] ?? []
    );
    if ((!$read && !in_array($type, $allowedTypes, true))
        || ($approval && !in_array($request['input']['reason'], $allowedReasons, true))
        || ($type === 'ANULACIO' && !$read && isset($request['input'])
            && !in_array($request['input']['reason'], $allowedReasons, true))
    ) {
        throw SifException::forbidden('UC-074 fiscal record type/reason is not approved');
    }

    $db = ConnectionFactory::make($config);
    $apiConfig = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($apiConfig['key_id'] ?? ''),
        (string) ($apiConfig['secret'] ?? ''),
        (int) ($apiConfig['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $body,
        'POST',
        (string) ($recordConfig['signed_path']
            ?? '/api/factures/fiscal-record-correction.php')
    );

    if ($type === 'SUBSANACIO') {
        JsonResponse::send((new \Prisma\Sif\Service\FiscalSubsanationWorkflow($db, $config, $recordConfig))
            ->handle($actor, $json));
        return;
    }

    if ($type === 'ANULACIO' && ($read || !$approval)) {
        JsonResponse::send((new \Prisma\Sif\Service\FiscalCancellationWorkflow($db, $config, $recordConfig))
            ->handle($actor, $json));
        return;
    }

    $invoices = new ManualPaymentInvoiceRepository();
    $records = new FiscalRecordRepository(new HashCalculator());
    $payloads = new FiscalRecordPayloadBuilder();
    $policyVersion = (string) (($config['fiscal_correction'] ?? [])['policy_version'] ?? '');
    $environment = (string) ($config['env'] ?? '');

    if ($approval) {
        $actor = (new InternalFiscalRecordApprovalScopeResolver(
            (array) ($recordConfig['approval_roles'] ?? [])
        ))->resolve($actor);
        $service = new FiscalRecordUc074ApprovalService(
            $invoices,
            $records,
            $payloads,
            new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionSourceFingerprint(),
            new FiscalRecordUc074Fingerprint(),
            $environment,
            $policyVersion,
            $allowedTypes,
            $reasonsByType
        );
        JsonResponse::send($service->approve(
            $db,
            $actor,
            $request['uuid_factura'],
            $type,
            $request['input'],
            $request['approval_evidence'],
            $request['approval_request_id']
        ));
        return;
    }

    $actor = (new InternalFiscalRecordExecutionScopeResolver(
        (array) ($recordConfig['execution_roles'] ?? [])
    ))->resolve($actor);
    $service = new FiscalRecordService(
        new TransactionRunner($db),
        $invoices,
        $records,
        $payloads,
        new FiscalRecordUc074EvidenceGuard($environment, $policyVersion)
    );
    // The original, approval, queue and fiscal chain are rechecked under the
    // command transaction. The client may not send native AEAT fields.
    $result = $type === 'ANULACIO'
        ? $service->createApprovedCancellationByUuid(
            $request['uuid_factura'],
            $request['input'],
            $request['classification_event_uuid'],
            FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($actor, $environment)
        )
        : $service->createApprovedSubsanationByUuid(
            $request['uuid_factura'],
            $request['input'],
            $request['classification_event_uuid']
        );

    JsonResponse::send($result);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
