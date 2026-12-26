<?php

// Consolidation boundary; cutover and dependencies remain pending.
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, no-store, max-age=0");
http_response_code(503);
echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","message"=>"Servei temporalment no disponible."]);
return;


require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\ClaimPaymentExternalReceiptRepository;
use Prisma\Sif\Repository\ClaimPaymentInvoiceLinkRepository;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\ClaimPaymentBalanceGuard;
use Prisma\Sif\Service\ClaimPaymentLegacySyncService;
use Prisma\Sif\Service\ClaimPaymentPayloadBuilder;
use Prisma\Sif\Service\ClaimPaymentReceiptResolver;
use Prisma\Sif\Service\ClaimPaymentService;
use Prisma\Sif\Service\DebtClaimLifecycleService;
use Prisma\Sif\Service\DebtClaimPolicy;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\PaymentService;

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
        (string) ($internalApi['claim_payment_signed_path'] ?? '/api/claim-payments/register.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $claimConfig = $config['claim_payments'] ?? [];
    $manageRoles = (array) ($claimConfig['manage_roles'] ?? []);
    $actorRole = assertClaimPaymentRole($actor, $manageRoles);

    $legacyDb = ConnectionFactory::makeLegacy($config);
    // Prove the separate projection account before accepting a new receipt.
    $projectionDb = \Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()
        ? ConnectionFactory::makeClaimProjectionWriter($config) : $legacyDb;

    $uuidFactura = trim((string) ($payload['uuid_factura'] ?? ''));
    $numVisible = trim((string) ($payload['num_visible'] ?? ''));
    if ($uuidFactura !== '' && $numVisible !== '') {
        throw SifException::validation('Provide at most one claim payment invoice selector');
    }

    $sourceInscriptionId = claimPaymentPositiveInt(
        $payload['source_inscription_id'] ?? null,
        'Invalid claim payment inscription ID'
    );
    $claimCaseId = claimPaymentCaseReference(
        $payload['claim_case_id'] ?? null,
        $sourceInscriptionId
    );
    $reconcileOnly = $payload['reconcile_only'] ?? false;
    if (!is_bool($reconcileOnly) || ($reconcileOnly && !str_ends_with($claimCaseId, ':DEFAULTER'))) {
        throw SifException::validation('Invalid defaulter reconciliation command');
    }
    $externalReceiptType = claimPaymentExternalReceiptType(
        $payload['external_receipt_type'] ?? null
    );
    $externalReceiptId = claimPaymentExternalReceiptId(
        $payload['external_receipt_id'] ?? null,
        $externalReceiptType
    );

    $paymentInput = $payload['payment'] ?? null;
    if (!is_array($paymentInput)) {
        throw SifException::validation('Invalid claim payment input');
    }

    if (str_ends_with($claimCaseId, ':DEFAULTER') &&
        (!is_string($paymentInput['amount']??null) || !preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$paymentInput['amount'])
        || $paymentInput['amount']==='0.00')) throw SifException::validation('Invalid defaulter receipt amount');

    // The new API contract separates case identity from the external economic
    // fact. Legacy ambiguous reference fields are deliberately ignored here.
    foreach ([
        'claim_reference',
        'reclamation_ref',
        'reclamacio_ref',
        'reference',
        'referencia',
        'referencia_bancaria',
        'receipt_id',
    ] as $legacyReferenceField) {
        unset($paymentInput[$legacyReferenceField]);
    }
    $paymentInput['external_receipt_type'] = $externalReceiptType;
    $paymentInput['external_receipt_id'] = $externalReceiptId;

    // Internal identity is authoritative. Never accept actor attribution from
    // browser-controlled payment fields.
    $paymentInput['created_by'] = (string) ($actor['actor_id'] ?? '');

    $paymentService = new PaymentService(
        new TransactionRunner($db),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
    $claimService = new ClaimPaymentService(
        new ManualPaymentInvoiceRepository(),
        new ClaimPaymentPayloadBuilder(),
        $paymentService
    );
    $paymentAudit = new PaymentActionEventRepository(new UuidGenerator());
    $gateway = new PaymentActionGateway(
        $db,
        new TransactionRunner($db),
        $paymentAudit
    );

    $requestId = (string) ($actor['request_id'] ?? '');
    $auditContext = [
        'request_id' => $requestId,
        'correlation_id' => $requestId,
        'action' => 'LINK_CLAIM_PAYMENT',
        'source_environment' => claimPaymentAuditEnvironment((string) ($config['env'] ?? 'local')),
        'source_channel' => 'INTRANET',
        'actor_type' => 'HUMAN',
        'actor_id' => (string) ($actor['actor_id'] ?? ''),
        'actor_role' => $actorRole,
        'reason_code' => 'CLAIM_PAYMENT_CONFIRMED',
        'changeset' => [
            'claim_case_id' => $claimCaseId,
            'source_inscription_id' => $sourceInscriptionId,
            'external_receipt_type' => $externalReceiptType,
            'external_receipt_id' => $externalReceiptId,
            'invoice_selector' => $uuidFactura !== ''
                ? ['type' => 'uuid', 'value' => $uuidFactura]
                : ($numVisible !== ''
                    ? ['type' => 'num_visible', 'value' => $numVisible]
                    : ['type' => 'inscription_origin', 'value' => (string) $sourceInscriptionId]),
        ],
        'occurred_at' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u'),
    ];

    $invoiceLinks = new ClaimPaymentInvoiceLinkRepository();
    $receiptResolver = new ClaimPaymentReceiptResolver(
        new ClaimPaymentExternalReceiptRepository()
    );
    $balanceGuard = new ClaimPaymentBalanceGuard();
    $legacySyncService = new ClaimPaymentLegacySyncService();

    $expectedIdpag=null;
    if(\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()){
        $q=$legacyDb->prepare('SELECT IDPAG FROM inscripcions WHERE ID=? LIMIT 2');
        if(!$q||!$q->execute([$sourceInscriptionId]))throw SifException::unavailable('Claim WEB authority unavailable');
        $rows=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($rows)!==1||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$rows[0])||(int)$rows[0]>2147483647)
            throw SifException::conflict('Claim enrollment identity unavailable');
        $expectedIdpag=(int)$rows[0];
    }
    $runFiscal = static fn()=> $gateway->run(
        $auditContext,
        function (PDO $transactionDb) use (
            $claimService,
            $invoiceLinks,
            $receiptResolver,
            $balanceGuard,
            $legacySyncService,
            $legacyDb,
            $sourceInscriptionId,
            $expectedIdpag,
            $uuidFactura,
            $numVisible,
            $externalReceiptType,
            $externalReceiptId,
            $paymentInput,
            $claimCaseId,
            $reconcileOnly
        ): array {
            if ($uuidFactura !== '') {
                $resolved = $invoiceLinks->assertUuidMatches(
                    $transactionDb,
                    $uuidFactura,
                    $sourceInscriptionId
                );
            } elseif ($numVisible !== '') {
                $resolved = $invoiceLinks->assertNumVisibleMatches(
                    $transactionDb,
                    $numVisible,
                    $sourceInscriptionId
                );
            } else {
                $resolved = $invoiceLinks->resolveUniqueOriginForInscription(
                    $transactionDb,
                    $sourceInscriptionId
                );
            }

            $targetUuid = (string) $resolved['UUID_FACTURA'];
            $relationIdpag = (int) ($resolved['IDPAG'] ?? 0);
            if ($expectedIdpag!==null && $expectedIdpag!==$relationIdpag)
                throw SifException::conflict('Original claim enrollment changed under lifecycle lease');
            if ($relationIdpag <= 0) {
                throw SifException::conflict(
                    'Claim payment invoice relation has no valid IDPAG'
                );
            }

            $effectivePaymentInput = $paymentInput;
            $effectivePaymentInput['idpag'] = $relationIdpag;

            if (str_ends_with($claimCaseId, ':DEFAULTER')) {
                $q=$legacyDb->prepare('SELECT ID,IDPAG,TIPUS_INSC,A_PAGAR,PAGAMENT,`INSC CURS`
                    FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2');
                $q->execute([$sourceInscriptionId,$relationIdpag]);
                $defaulterRows=$q->fetchAll(PDO::FETCH_ASSOC);
                $q=$legacyDb->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?');
                $q->execute([$relationIdpag]);
                if (count($defaulterRows)!==1 || $defaulterRows[0]['TIPUS_INSC']!=='I' || !in_array((string)$defaulterRows[0]['INSC CURS'],['M','1'],true) || (int)$q->fetchColumn()!==1)
                    throw SifException::conflict('Shared defaulter requires explicit allocation');
                $unique=$invoiceLinks->resolveUniqueOriginForInscription($transactionDb,$sourceInscriptionId);
                if ($unique['UUID_FACTURA']!==$targetUuid || (int)$unique['IDPAG']!==$relationIdpag)
                    throw SifException::conflict('Defaulter receipt origin changed');
            }
            $existing = $receiptResolver->resolveExisting(
                $transactionDb,
                $externalReceiptType,
                $externalReceiptId,
                $targetUuid,
                (string) ($effectivePaymentInput['amount'] ?? ''),
                $relationIdpag
            );
            if ($existing !== null) {
                $existing['num_visible'] = (string) $resolved['NUM_VISIBLE'];
                $existing['_legacy_sync'] = [
                    'idpag' => $relationIdpag,
                    'id_insc' => $sourceInscriptionId,
                    'uuid_factura' => $targetUuid,
                    'num_visible' => (string) $resolved['NUM_VISIBLE'],
                ];
                return $existing;
            }

            // The recovery command can never create a second economic effect,
            // even if the inscription disappeared from the original M list.
            if ($reconcileOnly) throw SifException::conflict('No matching confirmed receipt to reconcile');
            $receiptResolver->assertMayCreateNew($externalReceiptType);

            $legacySyncService->assertBaselineSynchronized(
                $transactionDb,
                $legacyDb,
                $sourceInscriptionId,
                $relationIdpag,
                $targetUuid
            );

            $outstandingBefore = $balanceGuard->assertMayCharge(
                $transactionDb,
                $targetUuid,
                (string) ($effectivePaymentInput['amount'] ?? '')
            );

            // FAC-028: a new DEFAULTER receipt may only clear debt when the
            // commercial outstanding and fiscal outstanding describe the same
            // sole enrollment. Historic receipt replay above is unchanged.
            if (str_ends_with($claimCaseId, ':DEFAULTER')) {
                [,,$commercial]=\Prisma\Sif\Service\DebtClaimDefaulterSource::money($defaulterRows[0]);
                if ($commercial!==$outstandingBefore)
                    throw SifException::conflict('WEB and fiscal defaulter balances differ');
            }

            $created = $claimService->registerByUuidInTransaction(
                $transactionDb,
                $targetUuid,
                $effectivePaymentInput
            );
            $created['outstanding_before'] = $outstandingBefore;
            $created['_legacy_sync'] = [
                'idpag' => $relationIdpag,
                'id_insc' => $sourceInscriptionId,
                'uuid_factura' => $targetUuid,
                'num_visible' => (string) $resolved['NUM_VISIBLE'],
            ];

            return $created;
        }
    );

    $result=$expectedIdpag===null?$runFiscal():
        \Prisma\Sif\Service\CourseCancellationIngressFence::withExistingDebt($db,$legacyDb,$sourceInscriptionId,$expectedIdpag,$runFiscal);

    $legacySyncContext = $result['_legacy_sync'] ?? null;
    unset($result['_legacy_sync']);
    if (!is_array($legacySyncContext)) {
        throw SifException::conflict('Missing claim payment legacy sync context');
    }

    $debtClaimResolution = null;
    $debtClaimConfig = $config['debt_claims'] ?? [];
    if (($debtClaimConfig['enabled'] ?? false) === true) {
        try {
            $outstandingAfter = $balanceGuard->outstandingBalance(
                $db,
                (string) ($legacySyncContext['uuid_factura'] ?? '')
            );
            if (str_ends_with($claimCaseId, ':DEFAULTER')) {
                $legacyDue=$legacyDb->prepare('SELECT A_PAGAR FROM inscripcions WHERE ID=? AND IDPAG=?');
                $legacyDue->execute([$sourceInscriptionId,(int)$legacySyncContext['idpag']]);
                $total=$legacyDue->fetchColumn();
                $verifiedTotal=$balanceGuard->outstandingBalance($db,(string)$legacySyncContext['uuid_factura']);
                // Invoice net and WEB contractual total must be the same before
                // a fiscal settlement may close the commercial case.
                $legacySyncService->assertCommercialContractMatches($db,(string)$legacySyncContext['uuid_factura'],(string)$total,$verifiedTotal);
            }
            $debtClaimResolution = (new DebtClaimLifecycleService(
                $db,
                new DebtClaimCaseRepository(
                    new UuidGenerator(),
                    new PayloadIdempotencyValidator()
                ),
                new DebtClaimPolicy(
                    (string) (
                        $debtClaimConfig['policy_version']
                        ?? 'UC012-2026-10-V1'
                    ),
                    (int) (
                        $debtClaimConfig['defaulter_repeat_days']
                        ?? 30
                    )
                ),
                (array) ($debtClaimConfig['manage_roles'] ?? [])
            ))->resolveAfterPayment(
                $actor,
                [
                    'source_id' => (string) $sourceInscriptionId,
                    'uuid_payment' => (string) (
                        $result['uuid_payment'] ?? ''
                    ),
                    'uuid_factura' => (string) (
                        $legacySyncContext['uuid_factura'] ?? ''
                    ),
                    'outstanding_after' => $outstandingAfter,
                ],
                // Only the server-side receipt resolver can authorize using
                // an immutable historic snapshot; never source this value
                // from the request payload.
                ($result['idempotency_reused'] ?? null) === true
                    && ($result['reconciled_existing'] ?? null) === true
            );
        } catch (Throwable $claimResolutionException) {
            // The economic movement is already committed. Never turn a
            // lifecycle projection failure into a second-payment retry.
            $debtClaimResolution = [
                'ok' => false,
                'requires_reconciliation' => true,
                'error_code' => claimPaymentErrorCode(
                    $claimResolutionException
                ),
            ];
        }
    }

    if ($debtClaimResolution !== null) {
        $result['debt_claim_resolution'] = $debtClaimResolution;
        if (($debtClaimResolution['case_found'] ?? false) === true
            && is_array($debtClaimResolution['case'] ?? null)
        ) {
            $result['canonical_claim_case_uuid'] = (string) (
                $debtClaimResolution['case']['uuid_case'] ?? ''
            );
        }
    }

    $legacyAuditBase = [
        'uuid_payment' => (string) ($result['uuid_payment'] ?? ''),
        'payment_idempotency_key' => (string) ($result['payment_idempotency_key'] ?? ''),
        'request_id' => $requestId,
        'correlation_id' => $requestId,
        'action' => 'SYNC_LEGACY',
        'source_environment' => claimPaymentAuditEnvironment((string) ($config['env'] ?? 'local')),
        'source_channel' => 'LEGACY_SYNC',
        'actor_type' => 'HUMAN',
        'actor_id' => (string) ($actor['actor_id'] ?? ''),
        'actor_role' => $actorRole,
        'reason_code' => 'CLAIM_PAYMENT_LEGACY_PROJECTION',
        'changeset' => [
            'idpag' => (int) ($legacySyncContext['idpag'] ?? 0),
            'id_insc' => (int) ($legacySyncContext['id_insc'] ?? 0),
            'uuid_factura' => (string) ($legacySyncContext['uuid_factura'] ?? ''),
            'num_visible' => (string) ($legacySyncContext['num_visible'] ?? ''),
        ],
        'occurred_at' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u'),
    ];
    try {
        $paymentAudit->append($db, $legacyAuditBase + [
            'result' => 'REQUESTED',
            'is_terminal' => false,
        ]);

        $legacySync=\Prisma\Sif\Service\TransitionalProjectionIngress::runOrdinary(
            $db,$projectionDb,(int)($legacySyncContext['id_insc']??0),
            static function(Closure $checkpoint)use($db,$projectionDb,$legacySyncService,$legacySyncContext,$paymentInput):array {
                if (!$projectionDb->beginTransaction()) throw new RuntimeException('Claim WEB transaction unavailable');
                $projection=$legacySyncService->syncAfterSifSuccess(
                    $db,$projectionDb,(int)($legacySyncContext['id_insc']??0),(int)($legacySyncContext['idpag']??0),
                    (string)($legacySyncContext['uuid_factura']??''),(string)($legacySyncContext['num_visible']??''),
                    (string)($paymentInput['amount']??'')
                );
                $checkpoint();
                if (!$projectionDb->commit()) throw new RuntimeException('Claim WEB commit uncertain');
                $checkpoint();
                return $projection;
            });

        $paymentAudit->append($db, array_merge(
            $legacyAuditBase,
            [
                'result' => 'SUCCEEDED',
                'is_terminal' => true,
                'changeset' => array_merge(
                    (array) ($legacyAuditBase['changeset'] ?? []),
                    ['legacy_sync_result' => $legacySync]
                ),
            ]
        ));
    } catch (Throwable $legacyException) {
        if ($projectionDb->inTransaction()) {
            $projectionDb->rollBack();
        }

        try {
            $paymentAudit->append($db, $legacyAuditBase + [
                'result' => 'FAILED',
                'is_terminal' => true,
                'error_code' => claimPaymentErrorCode($legacyException),
            ]);
        } catch (Throwable) {
            // The payment is already committed. Do not mask that fact if
            // recording the reconciliation failure also fails.
        }

        $result['claim_case_id'] = $claimCaseId;
        $result['source_inscription_id'] = $sourceInscriptionId;
        $result['external_receipt_type'] = $externalReceiptType;
        $result['external_receipt_id'] = $externalReceiptId;

        JsonResponse::send([
            'ok' => false,
            'error' => 'El cobrament ha quedat registrat al SIF, però la projecció legacy o la seva auditoria requereix reconciliació.',
            'payment_persisted' => true,
            'requires_reconciliation' => true,
            'payment' => $result,
        ], 409);
        return;
    }

    $result['claim_case_id'] = $claimCaseId;
    $result['source_inscription_id'] = $sourceInscriptionId;
    $result['external_receipt_type'] = $externalReceiptType;
    $result['external_receipt_id'] = $externalReceiptId;
    $result['legacy_payment_sync'] = $legacySync;

    JsonResponse::send([
        'ok' => true,
        'payment' => $result,
    ]);
} catch (Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}

function assertClaimPaymentRole(array $actor, array $allowedRoles): string
{
    $actorRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowed = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        $allowedRoles
    )));

    if ($allowed === []) {
        throw SifException::forbidden('Claim payment manage roles are not configured');
    }

    foreach ($actorRoles as $role) {
        if (in_array($role, $allowed, true)) {
            return $role;
        }
    }

    throw SifException::forbidden('Claim payment role is not authorized');
}

function claimPaymentAuditEnvironment(string $environment): string
{
    return match (strtolower(trim($environment))) {
        'production', 'prod' => 'PRODUCTION',
        'preproduction', 'pre', 'staging' => 'PREPRODUCTION',
        'test', 'testing' => 'TEST',
        'migration' => 'MIGRATION',
        default => 'DEVELOPMENT',
    };
}


function claimPaymentCaseReference(
    mixed $value,
    int $sourceInscriptionId
): string {
    $identifier = claimPaymentIdentifier($value, 'claim case id');

    if (preg_match(
        '/^LEGACY-INSC:(\d+):(FIRST|COURSE_END|FINAL|DEFAULTER)$/D',
        $identifier,
        $matches
    ) !== 1) {
        throw SifException::validation(
            'Invalid claim case reference'
        );
    }

    if ((int) $matches[1] !== $sourceInscriptionId) {
        throw SifException::conflict(
            'Claim case reference does not match source inscription'
        );
    }

    return $identifier;
}


function claimPaymentIdentifier(mixed $value, string $label): string
{
    $identifier = trim((string) $value);
    if (
        $identifier === ''
        || strlen($identifier) > 120
        || preg_match('/^[A-Za-z0-9._:\/-]+$/D', $identifier) !== 1
    ) {
        throw SifException::validation('Invalid ' . $label);
    }

    return $identifier;
}


function claimPaymentPositiveInt(mixed $value, string $message): int
{
    if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        throw SifException::validation($message);
    }

    return (int) $value;
}


function claimPaymentExternalReceiptId(mixed $value, string $type): string
{
    $identifier = claimPaymentIdentifier($value, 'external receipt id');
    $limits = [
        'BANK_REFERENCE' => 120,
        'DS_ORDER' => 40,
        'PROVIDER_REF' => 80,
    ];
    $maxLength = $limits[$type] ?? 0;

    if ($maxLength <= 0 || strlen($identifier) > $maxLength) {
        throw SifException::validation('Invalid external receipt id for type ' . $type);
    }

    return $identifier;
}


function claimPaymentExternalReceiptType(mixed $value): string
{
    $type = strtoupper(trim((string) $value));
    if (!in_array($type, ['BANK_REFERENCE', 'DS_ORDER', 'PROVIDER_REF'], true)) {
        throw SifException::validation('Invalid external receipt type');
    }

    return $type;
}


function claimPaymentErrorCode(Throwable $exception): string
{
    $short = (new ReflectionClass($exception))->getShortName();
    $normalized = strtoupper((string) preg_replace('/[^A-Z0-9_]+/i', '_', $short));

    return $normalized !== '' ? substr($normalized, 0, 80) : 'LEGACY_SYNC_ERROR';
}
