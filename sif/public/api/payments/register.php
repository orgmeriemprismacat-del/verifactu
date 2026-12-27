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
use Prisma\Sif\Service\ManualIndependentPendingPaymentScope;
use Prisma\Sif\Service\CourseCancellationIngressFence;
use Prisma\Sif\Service\Uc002OrdinaryPilotPolicy;
use Prisma\Sif\Service\Uc023GenericInstallmentReplayGate;
use Prisma\Sif\Service\ManualLinkedCollectionCommand;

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

    // Every authenticated request begins before business validation. Invalid
    // optional audit metadata uses trusted identifiers for its rejection pair.
    $payload = json_decode($rawBody, true);
    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['payments']['write_roles'] ?? [])
    )));
    $grantedRoles = array_values(array_intersect($allowedRoles, $roles));
    if ($grantedRoles !== []) { $actor['effective_role'] = $grantedRoles[0]; }
    $linkedCommand = is_array($payload) && array_key_exists('manual_linked_scope',$payload);
    if ($linkedCommand && getenv('SIF_ENV')!=='development') \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$db,$actor,'COLLECTION',true);
    $auditMetadataError = null;
    try {
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config, $actor, is_array($payload) ? $payload : [], 'CREATE', null, $linkedCommand ? ManualLinkedCollectionCommand::REASON : 'UC002_PAYMENT_REGISTRATION'
        );
    } catch (SifException $exception) {
        $auditMetadataError = $exception;
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], 'CREATE', 'SIF_API', 'UC002_INVALID_AUDIT_METADATA'
        );
    }
    $uc002Pilot = false;
    $manualIndependentSettlement = false;
    $gateway = new PaymentActionGateway(
        $db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())
    );
    $attempt = $gateway->begin($auditContext);
    $perform = static function (callable $verifyCoverage) use ($gateway,$attempt,
        $db,$config,$actor,$payload,$roles,$allowedRoles,$auditMetadataError,&$uc002Pilot,&$manualIndependentSettlement,$linkedCommand):array {
        $linkedWeb = null;
        if ($linkedCommand) {
            try {
                // Recover only by the durable UC086 command after dispatch.
                // Revalidate the signed workspace candidate before the write tx.
                if ($auditMetadataError !== null) throw $auditMetadataError;
                ManualLinkedCollectionCommand::authorize($db,$config,$actor,true);
                $linkedWeb = ConnectionFactory::makeLegacy($config);
                (new ManualLinkedCollectionCommand())->revalidate($db,$linkedWeb,$config,$actor,$payload);
            } catch (\Throwable $error) {
                $attempt->fail($error);
                throw $error;
            }
        }
        $result = $gateway->runStarted($attempt, static function (\PDO $txDb) use (
            $db, $config, $actor, $payload, $roles, $allowedRoles, $auditMetadataError,
            &$uc002Pilot, &$manualIndependentSettlement, $linkedCommand, $linkedWeb, $verifyCoverage
        ): array {
            if (!is_array($payload)) {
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

            if ($allowedRoles === [] || array_intersect($roles, $allowedRoles) === []) {
                throw SifException::forbidden('Payment registration role is not authorized');
            }

            $actor['effective_role'] = array_values(array_intersect($allowedRoles, $roles))[0];

            // UC-002 only accepts direct manual charge registrations. Other economic
            // operations must use their dedicated authenticated reconciliation flows.
            $method = strtoupper(trim((string) ($payload['method'] ?? '')));
            $channel = strtoupper(trim((string) ($payload['source_channel'] ?? '')));
            $movement = strtoupper(trim((string) ($payload['movement_type'] ?? '')));
            if ($method === 'REDSYS' || in_array($channel, ['TPV', 'RECONCILIATION', 'REDSYS', 'REDSYS_CALLBACK', 'REDSYS_WORKER'], true)) {
                throw SifException::conflict('Redsys payments require the dedicated reconciliation flow');
            }
            if ($method === 'COMPENSACIO' || ($movement !== '' && $movement !== 'CHARGE')) {
                throw SifException::conflict('Non-charge economic movements require their dedicated flow');
            }
            foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
                if (!is_array($allocation)) {
                    continue;
                }
                $type = strtoupper(trim((string) ($allocation['allocation_type'] ?? '')));
                if (in_array($type, ['CREDIT_COMPENSATION', 'CLAIM_PAYMENT'], true)) {
                    throw SifException::conflict('Compensations and claim payments require their dedicated flow');
                }
            }
            if ($channel === 'INTRANET' && $method === 'TRANSFERENCIA'
                && trim((string) ($payload['bank'] ?? '')) === '') {
                throw SifException::validation('Intranet transfer payments require bank metadata');
            }
            if ($channel === 'INTRANET' && in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)
                && trim((string) ($payload['reference'] ?? '')) === '') {
                throw SifException::validation('Intranet manual payments require a stable external reference');
            }

            // Receipt identity is distinct from request idempotency. The pure guard
            // is unit-testable and rejects untraceable manual/transfer money receipts.
            (new PaymentRegistrationReceiptGuard())->assertPresent($payload);

            $transactions = new TransactionRunner($db);
            $service = new PaymentService(
                $transactions,
                new PaymentPayloadValidator(),
                new PaymentRepository(
                    new UuidGenerator(),
                    new PaymentStatusCalculator()
                )
            );

            if ($auditMetadataError !== null) { throw $auditMetadataError; }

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

            // The authenticated endpoint must re-check fiscal ownership from
            // locked SIF rows; flow_variant/browser data alone is not authority.
            if ($linkedCommand) {
                if (!$uc002Pilot || !$linkedWeb instanceof \PDO
                    || !ManualLinkedCollectionCommand::enabled($config)) {
                    throw SifException::unavailable('Manual linked UC002 cutover is disabled');
                }
                // FLOW and pending-projection checks precede any invoice lock.
                (new ManualLinkedCollectionCommand())->assertLocked($txDb,$linkedWeb,$payload);
            }
            if ($uc002Pilot) {
                // Fiscal source and order are rechecked under the SIF writer lock.
                $scope = (new Uc002ManualInvoiceScopeGuard())->assertOrdinary($txDb, $payload);
                $manualIndependentSettlement = $scope === 'MANUAL_INDEPENDENT';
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
                if ($linkedCommand) {
                    $plan=$payload['enrollment_allocations']??[];
                    if ($manualIndependentSettlement || count($plan)!==1
                        || ($plan[0]['inscription_id']??null)!==$payload['manual_linked_scope']['id_insc']
                        || ($plan[0]['uuid_factura']??null)!==$payload['allocations'][0]['uuid_factura']
                        || ($plan[0]['amount']??null)!==$payload['amount']) {
                        throw SifException::conflict('Manual linked attribution changed under lock');
                    }
                }
            }
            // Mandatory cross-route SIF fence: even an authenticated internal
            // consumer outside the UC002 pilot cannot register CHARGE against
            // a manual independent F1 by spoofing another flow_variant/key.
            (new ManualIndependentPendingPaymentScope())->assertNoBypass(
                $txDb,$payload,$uc002Pilot,$manualIndependentSettlement
            );
            if (!$manualIndependentSettlement) {
                // Keep existing ordinary/legacy payload hashes unchanged when
                // a UI checkbox is present but this is NOT an independent F1.
                unset($payload['bank_reviewed']);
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
            $verifyCoverage($txDb);
            $multiline=$linkedCommand&&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($txDb,$payload['allocations'][0]['uuid_factura'])!==null;
            if($multiline){
                $scope=$payload['manual_linked_scope'];
                $paymentResult=\Prisma\Sif\Service\Uc004MultilinePaymentOwner::charge($txDb,$service,$payload,null,$linkedWeb,[
                    'id_insc'=>$scope['id_insc'],'idpag'=>$payload['idpag'],
                    'net'=>\Prisma\Sif\Service\Uc004MultilineEconomicPlan::cents($scope['net']),
                    'paid'=>\Prisma\Sif\Service\Uc004MultilineEconomicPlan::cents($scope['paid']),
                ]);
                $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($txDb,$payload['allocations'][0]['uuid_factura']);
                $lot=\Prisma\Sif\Service\Uc004MultilineMemberAccount::receiptLot($txDb,$a,$paymentResult['uuid_payment'],$scope['id_insc'],
                    \Prisma\Sif\Service\Uc004MultilineEconomicPlan::cents($payload['amount']));
                $paymentResult['enrollment_fund_allocation']=['count'=>1,'amount'=>$lot['amount'],'movements'=>[$lot]];
            }else $paymentResult = $service->registerPaymentInTransaction($txDb, $payload);
            if ($manualIndependentSettlement) {
                // UC086 terminal event in the SAME payment transaction records
                // the authenticated operator's HUMAN bank review. Never claim
                // the checkbox is a bank-issued cryptographic signature.
                $priorChangeset = $paymentResult['payment_audit_changeset'] ?? [];
                if (!is_array($priorChangeset)) {
                    throw SifException::conflict('Manual transfer audit changeset invalid');
                }
                $paymentResult['payment_audit_changeset'] = array_merge(
                    $priorChangeset,
                    ['manual_independent_review' => [
                        'scope' => 'MANUAL_INDEPENDENT_PENDING_SETTLEMENT',
                        'attestation_source' => 'HUMAN_BANK_VIEWED',
                        'bank' => $payload['bank'],
                        'reference_sha256' => hash('sha256', $payload['reference']),
                        'uuid_factura' => (string) $payload['allocations'][0]['uuid_factura'],
                    ]]
                );
            }
            if ($hasExplicitPlan&&!$multiline) {
                $paymentResult['enrollment_fund_allocation'] = $funds->allocate($txDb, $payload, $paymentResult, $uc002Pilot);
            }
            if ($hasInstallment) {
                $paymentResult['enrollment_fund_allocation'] = $installmentFunds->allocate($txDb, $payload, $paymentResult);
            }
            if ($linkedCommand) {
                if (($paymentResult['idempotency_reused']??null)!==false
                    || ($paymentResult['enrollment_fund_allocation']['count']??null)!==1) {
                    throw SifException::conflict('Manual collection must recover original committed receipt, not replay');
                }
                // Recheck WEB prior to durable terminal event and COMMIT.
                (new ManualLinkedCollectionCommand())->assertWeb($linkedWeb,$payload);
                $paymentResult['payment_audit_changeset']=array_merge(
                    $paymentResult['payment_audit_changeset']??[],ManualLinkedCollectionCommand::audit($payload)
                );
            }
            $verifyCoverage($txDb);
            return $paymentResult;
        });

        return $result;
    };
    try {
        if ((getenv('SIF_ENV')==='development'||\Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) && is_array($payload)
            && $allowedRoles!==[] && array_intersect($roles,$allowedRoles)!==[]
            && $auditMetadataError===null) {
            // Only select the original invoice identities here. The native
            // owner still validates all money and historical replay contracts.
            $allocations=$payload['allocations']??null;
            if (!is_array($allocations)||$allocations===[])
                throw SifException::validation('Payment requires at least one allocation');
            $invoices=[];
            foreach($allocations as $allocation) {
                if (!is_array($allocation)||!is_string($allocation['uuid_factura']??null))
                    throw SifException::validation('Invalid payment allocation invoice');
                $invoices[]=$allocation['uuid_factura'];
            }
            $result=CourseCancellationIngressFence::withInvoiceDebt($db,$invoices,
                static fn()=>ConnectionFactory::makeLegacy($config),$perform);
        } else {
            $result=$perform(static fn()=>null);
        }
    } catch (\Throwable $e) {
        $attempt->fail($e);
        throw $e;
    }
    // PaymentActionGateway has committed here. Never let a WEB outage turn
    // an acknowledged SIF receipt into a failed charge response.
    if ($uc002Pilot && !$manualIndependentSettlement) {
        // A WEB failure after COMMIT is an incident, never a failed SIF charge.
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
        // Queue the original verified manual receipt; do not send SMTP inline.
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
    if ($manualIndependentSettlement) {
        // The original F1/CHARGE and bank claim are already COMMITTED.
        // An independent invoice has no WEB enrollment or original CURS
        // receipt message: never project fictitious academia or claim SMTP.
        $result['independent_manual_invoice'] = [
            'status' => 'ALLOCATED_TO_EXISTING_F1',
            'uuid_factura' => (string)($payload['allocations'][0]['uuid_factura'] ?? ''),
            'no_new_invoice' => true,
            'web_projection' => 'NOT_APPLICABLE',
            'receipt_email' => 'NOT_QUEUED',
        ];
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


