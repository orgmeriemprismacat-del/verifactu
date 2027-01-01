<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentCancellationEventRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;

final class UsocCancellationExecutionService
{
    public function __construct(
        private UsocLifecyclePlanService $plans,
        private UsocLifecycleExecutionRepository $executions,
        private ManualRectificationService $rectifications,
        private ManualRefundService $refunds,
        private OperationalEventRepository $operationalEvents,
        private EnrollmentCancellationEventRepository $cancellations,
        private ?UsocCancellationRefundPreflightService $refundPreflight = null,
        private ?UsocCancellationFiscalApprovalService $fiscalApprovals = null,
        private ?UsocCancellationFiscalCommandBridge $fiscalBridge = null
    ) {
    }

    /**
     * Read-only UC-013 correction proposal for separate human UC-074 approval.
     * The user selects the R type; this method never infers it.
     */
    public function fiscalProposal(
        \PDO $db,
        int $idInsc,
        int $idpag,
        string $requestId,
        string $actorId,
        array $input
    ): array {
        $requestId = $this->requestId($requestId);
        $actorId = trim($actorId);
        if ($idInsc <= 0 || $idpag <= 0 || $actorId === '') {
            throw SifException::validation('Invalid USOC fiscal proposal identity');
        }
        $request = $this->normalizeRequest($input, false);
        $plan = $this->plans->plan($db, $idInsc, $idpag, 'cancellation');
        if (($plan['requires_usoc_orchestration'] ?? false) !== true) {
            throw SifException::conflict('USOC fiscal proposal needs an orchestrated case');
        }
        $this->validateRequestAgainstPlan($request, $plan);
        $approvals = $this->fiscalApprovals ?? new UsocCancellationFiscalApprovalService();
        $proposals = [];
        foreach (['student', 'entity'] as $role) {
            $decision = $request[$role];
            $payerPlan = $this->payerPlan($plan, $role);
            $proposals[$role] = [
                'invoice_uuid' => $payerPlan['invoice_uuid'] ?? null,
                'fiscal_action' => $decision['fiscal_action'],
                'correction' => $decision['fiscal_action'] === 'RECTIFY'
                    ? $approvals->correctionForPayer(
                        $requestId, $actorId, $role, $decision
                    ) : null,
                'requires_uc74_approval' => $decision['fiscal_action'] === 'RECTIFY',
            ];
        }
        return [
            'ok' => true,
            'read_only' => true,
            'request_id' => $requestId,
            'payers' => $proposals,
        ];
    }

    public function execute(
        \PDO $db,
        int $idInsc,
        int $idpag,
        string $requestId,
        string $actorId,
        array $roles,
        array $input,
        ?array $auditContext = null,
        ?PaymentActionAttempt $attempt = null
    ): array {
        if ($auditContext !== null) {
            if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', trim($requestId)) === 1
                && is_array($auditContext['changeset'] ?? [])) {
                $auditContext['changeset']['lifecycle_request_id'] = trim($requestId);
            }
            $gateway = new PaymentActionGateway($db, new \Prisma\Sif\Database\TransactionRunner($db),
                new \Prisma\Sif\Repository\PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator()));
            $attempt ??= $gateway->begin($auditContext);
            return (new PaymentProcessPhaseAudit())->runStarted($db, $attempt,
                fn (): array => $this->executeCommand($db, $idInsc, $idpag, $requestId, $actorId, $roles, $input, $auditContext));
        }
        if ($attempt !== null) { throw SifException::validation('USOC audit attempt requires context'); }
        return $this->executeCommand($db, $idInsc, $idpag, $requestId, $actorId, $roles, $input, null);
    }

    private function executeCommand(
        \PDO $db, int $idInsc, int $idpag, string $requestId, string $actorId,
        array $roles, array $input, ?array $auditContext
    ): array {
        $requestId = $this->requestId($requestId);
        $actorId = trim($actorId);
        if ($idInsc <= 0 || $idpag <= 0 || $actorId === '') {
            throw SifException::validation('Invalid USOC cancellation execution identity');
        }

        $request = $this->normalizeRequest($input);
        $existing = $this->executions->findByRequestId($db, $requestId);

        if ($existing !== null) {
            $plan = $this->decodeObject((string) $existing['PLAN_JSON'], 'stored lifecycle plan');
            $execution = $this->executions->begin(
                $db,
                $requestId,
                'USOC|CANCELLATION|ID_INSC:' . $idInsc,
                $idInsc,
                $idpag,
                'CANCELLATION',
                $actorId,
                $roles,
                $request,
                $plan
            );

            if ((string) $execution['STATE'] === 'COMPLETED') {
                $result = $this->decodeObject((string) $execution['RESULT_JSON'], 'stored lifecycle result');
                $result['idempotency_reused'] = true;
                return $result;
            }

            if ((string) $execution['STATE'] === 'REVIEW_REQUIRED') {
                throw SifException::conflict(
                    'USOC cancellation execution requires review: '
                    . (string) ($execution['REVIEW_REASON'] ?? 'UNKNOWN')
                );
            }
            if ((string) $execution['STATE'] === 'REQUESTED'
                && !empty($execution['RESULT_JSON'])
            ) {
                // HTTP timeout/crash can happen after InvoiceService committed.
                // A claimed request needs operator-side reconciliation, never
                // speculative fiscal replay.
                throw SifException::conflict(
                    'USOC cancellation has an unfinished durable checkpoint; reconcile fiscal and refund effects'
                );
            }
        } else {
            $plan = $this->plans->plan($db, $idInsc, $idpag, 'cancellation');
            if (($plan['requires_usoc_orchestration'] ?? false) !== true) {
                throw SifException::conflict('USOC cancellation orchestration is not required for this enrollment');
            }

            // Nothing persistent yet: invalid UC-074 evidence or unfunded
            // refunds must not create a REQUESTED row blocking a corrected
            // attempt with a new request ID.
            $this->validateRequestAgainstPlan($request, $plan);
        }

        $this->validateRequestAgainstPlan($request, $plan);

        // Both fiscal authorizations must already exist and match the exact
        // correction inputs before any payer can commit a rectification.
        $this->fiscalApprovals ??= new UsocCancellationFiscalApprovalService();
        $approvedFiscal = $this->fiscalApprovals->approve(
            $db,
            $requestId,
            $actorId,
            [
                'student' => $this->payerPlan($plan, 'student'),
                'entity' => $this->payerPlan($plan, 'entity'),
            ],
            $request
        );

        // The UC-005 route has an independent feature gate and fiscal
        // authorization; USOC manage permission alone cannot issue a R.
        $fiscalActors = [];
        foreach (['student', 'entity'] as $role) {
            if (($request[$role]['fiscal_action'] ?? '') !== 'RECTIFY') {
                continue;
            }
            if ($this->fiscalBridge === null) {
                throw SifException::forbidden(
                    'UC-005 rectification command is disabled for USOC cancellation'
                );
            }
            $fiscalActors[$role] = $this->fiscalBridge->authorizedActor(
                $actorId, $roles, $requestId, $role
            );
        }

        // Validate both UC-005 previews BEFORE any irreversible rectification.
        // Otherwise a malformed entity invoice can fail its preview after
        // the student's first R has already been committed. The previews
        // append audit evidence but never issue or modify a fiscal invoice.
        $fiscalPreviews = [];
        foreach (['student', 'entity'] as $role) {
            if (!isset($fiscalActors[$role])) {
                continue;
            }
            $preview = $this->fiscalBridge->preview(
                $fiscalActors[$role],
                (string) $this->payerPlan($plan, $role)['invoice_uuid'],
                $approvedFiscal[$role],
                $requestId,
                $role
            );
            $fingerprint = strtolower(trim((string) ($preview['fingerprint'] ?? '')));
            if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
                throw SifException::conflict(
                    'UC-005 ' . $role . ' preview did not produce a fiscal fingerprint'
                );
            }
            $fiscalPreviews[$role] = $fingerprint;
        }

        // Reconcile AND check both payer-specific source lots before the first
        // fiscal invoice is issued. The UC-006 transactional writer still
        // enforces same-invoice provenance at refund time (PR #545).
        $this->refundPreflight ??= new UsocCancellationRefundPreflightService();
        $this->refundPreflight->assertReady(
            $db,
            $idInsc,
            [
                'student' => $this->payerPlan($plan, 'student'),
                'entity' => $this->payerPlan($plan, 'entity'),
            ],
            ['student' => $request['student'], 'entity' => $request['entity']],
            $this->stableKey($requestId, 'PREFLIGHT', 'FUNDS')
        );

        // Fail closed on independent entity attribution BEFORE any payer R
        // or REFUND can commit. The final handoff rechecks the locked account.
        if (UsocEntityRefundOwner::selected()&&getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            &&($request['entity']['economic_action']==='DEFER_REFUND'||$request['entity']['fiscal_action']==='DEFER_FISCAL')) {
            $payer=$this->payerPlan($plan,'entity');
            (new \Prisma\Sif\Database\TransactionRunner($db))->run(static function(\PDO $tx)use($idInsc,$idpag,$payer):void{
                $account=UsocEntityRefundOwner::lockedAccount($tx,$idInsc,(string)$payer['invoice_uuid']);
                if($account['idpag']!==$idpag||$account['paid_cents']!==\Prisma\Sif\Domain\DecimalAmount::cents($payer['max_refundable']))
                    throw SifException::conflict('USOC deferred entity account differs from its plan');
            });
        }

        if ($existing === null) {
            // Persist the request only after BOTH independent preflights pass.
            // The repository locks the unique USOC financing case row and
            // rejects competing request IDs inside this transaction.
            $db->beginTransaction();
            try {
                // Serialize the first durable claim with new card intents.
                // A committed replay above must never repeat this preflight.
                if (in_array(getenv('SIF_ENV'),['dev','development','test','preproduction'],true)) {
                    (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$idInsc);
                    try {
                        CourseCancellationSpecialistLease::assertIdlePay($db,['idpag'=>$idpag]);
                    } catch (\DomainException $error) {
                        throw SifException::conflict('Cal conciliar el pagament de targeta abans de tramitar la baixa USOC.');
                    }
                }
                $this->executions->begin(
                    $db,
                    $requestId,
                    'USOC|CANCELLATION|ID_INSC:' . $idInsc,
                    $idInsc,
                    $idpag,
                    'CANCELLATION',
                    $actorId,
                    $roles,
                    $request,
                    $plan
                );
                $db->commit();
            } catch (\Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $exception;
            }
        }

        // Atomic compare-and-set prevents concurrent requests with the SAME
        // request ID from both reaching irreversible fiscal side effects.
        $db->beginTransaction();
        try {
            $this->executions->claimForExecution($db, $requestId);
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            // Both payer side effects may already be permanently committed.
            // A failure while writing the final operational events MUST be
            // durable REVIEW_REQUIRED, never a free-standing REQUESTED row
            // that looks safe to re-run or an unqualified COMPLETED result.
            try {
                $db->beginTransaction();
                $this->executions->markReviewRequired(
                    $db,
                    $requestId,
                    'FINAL_OPERATIONAL_COMMIT_FAILED',
                    [
                        'phase' => 'FINALIZATION_FAILED',
                        'payer_progress' => $payerResults,
                        'requires_bank_reconciliation' => $result['requires_bank_reconciliation'],
                        'bank_settlement_verified' => false,
                        'failed_stage' => 'OPERATIONAL_EVENTS_AND_COMPLETE',
                    ]
                );
                $db->commit();
            } catch (\Throwable $reviewFailure) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                // The earlier payer checkpoints remain durable; do not
                // retry any fiscal or economic side effects automatically.
                throw SifException::conflict(
                    'USOC finalization failed and manual inspection of durable payer checkpoints is required'
                );
            }
            throw $exception;
        }

        $payerResults = [];
        try {
            foreach (['student', 'entity'] as $role) {
                $payerPlan = $this->payerPlan($plan, $role);
                // PHP requires a real array before passing an element by
                // reference. Keep partial progress even if executePayer throws.
                $payerResults[$role] = [];
                $completed = $this->executePayer(
                    $db,
                    $idInsc,
                    $requestId,
                    $actorId,
                    $role,
                    $payerPlan,
                    $request[$role],
                    $payerResults[$role],
                    $approvedFiscal[$role] ?? null,
                    $fiscalActors[$role] ?? null,
                    $fiscalPreviews[$role] ?? null,
                    $auditContext
                );
                $payerResults[$role] = array_merge($payerResults[$role], $completed);
            }
        } catch (\Throwable $exception) {
            // InvoiceService commits each fiscal document in its own transaction.
            // Never report COMPLETED (or blindly retry) if a later payer fails.
            if (!$db->inTransaction()) {
                $db->beginTransaction();
                try {
                    $this->executions->markReviewRequired(
                        $db,
                        $requestId,
                        'PAYER_STEP_FAILED_' . strtoupper($role),
                        [
                            // Records the fiscal step even if this same payer's
                            // subsequent refund failed before executePayer returned.
                            'payer_progress' => $payerResults,
                            'failed_role' => $role,
                        ]
                    );
                    $db->commit();
                } catch (\Throwable $checkpointFailure) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $checkpointFailure;
                }
            }
            throw $exception;
        }

        $requiresFollowUp = false;
        foreach ($payerResults as $payerResult) {
            if (
                in_array($payerResult['fiscal_action'], ['DEFER_FISCAL'], true)
                || in_array($payerResult['economic_action'], ['DEFER_REFUND', 'REFUND'], true)
            ) {
                $requiresFollowUp = true;
            }
        }

        $result = [
            'ok' => true,
            'request_id' => $requestId,
            'id_insc' => $idInsc,
            'idpag' => $idpag,
            'operation' => 'cancellation',
            'reason_code' => $request['reason_code'],
            'requires_follow_up' => $requiresFollowUp,
            // REFUND means a confirmed SIF transaction plus ledger exit, not
            // independent bank settlement. Never silently mark bank verified.
            'requires_bank_reconciliation' => in_array(
                'REFUND',
                array_column($payerResults, 'economic_action'),
                true
            ),
            'bank_settlement_verified' => false,
            'payers' => $payerResults,
            'idempotency_reused' => false,
        ];

        $db->beginTransaction();
        try {
            $locked = $this->executions->findByRequestId($db, $requestId, true);
            if ($locked === null) {
                throw SifException::conflict('USOC cancellation execution checkpoint not found');
            }

            if ((string) $locked['STATE'] === 'COMPLETED') {
                $db->commit();
                $stored = $this->decodeObject(
                    (string) $locked['RESULT_JSON'],
                    'stored lifecycle result'
                );
                $stored['idempotency_reused'] = true;
                return $stored;
            }

            foreach (['student', 'entity'] as $role) {
                $this->persistPayerEvent(
                    $db,
                    $idInsc,
                    $requestId,
                    $actorId,
                    $roles,
                    $request,
                    $this->payerPlan($plan, $role),
                    $payerResults[$role],
                    $role
                );
            }

            // Deferred entity money is an independent invoice account.
            // Never project it into the enrolled student's FAC044 lot ledger.
            if (UsocEntityRefundOwner::selected()&&getenv('SIF_PENDING_REFUNDS_DEV')==='1'
                &&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1') {
                $case=(new PendingRefundCases($db))->recordDeferredUsocEntity($idInsc,$idpag,$requestId,$actorId,
                    $payerResults['entity'],$request['entity']);
                if($case!==null)$result['entity_pending_refund_case']=$case;
            }
            $this->executions->complete($db, $requestId, $result);
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }

        return $result;
    }

    private function executePayer(
        \PDO $db,
        int $idInsc,
        string $requestId,
        string $actorId,
        string $role,
        array $plan,
        array $decision,
        array &$progress,
        ?array $fiscalApproval,
        ?array $fiscalActor,
        ?string $approvedPreviewFingerprint,
        ?array $auditContext
    ): array {
        $invoiceUuid = trim((string) ($plan['invoice_uuid'] ?? ''));
        $rectification = null;
        $refund = null;
        $progress = [
            'payer_role' => $role,
            'invoice_uuid' => $invoiceUuid === '' ? null : $invoiceUuid,
            'fiscal_action' => $decision['fiscal_action'],
            'economic_action' => $decision['economic_action'],
            'uuid_rectifying_invoice' => null,
            'uuid_refund_payment' => null,
            'phase' => 'STARTED',
            'uc74_decision_event_uuid' => $fiscalApproval['classification']['decision_event_uuid'] ?? null,
            'fiscal_invoice_type' => $fiscalApproval['classification']['invoice_type'] ?? null,
            'uc005_preview_fingerprint' => $approvedPreviewFingerprint,
            'fiscal_policy_version' => $fiscalApproval['classification']['policy_version'] ?? null,
        ];

        // Persist intent BEFORE calls that can commit their own transactions.
        $this->checkpoint($db, $requestId, $role, $progress);
        if ($decision['fiscal_action'] === 'RECTIFY') {
            if ($this->fiscalBridge === null || $fiscalApproval === null || $fiscalActor === null) {
                throw SifException::forbidden('USOC rectification requires authorized UC-005 command');
            }
            $fingerprint = trim((string) $approvedPreviewFingerprint);
            if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
                throw SifException::conflict('Missing prevalidated UC-005 fiscal preview fingerprint');
            }
            $progress['phase'] = 'FISCAL_REQUESTED';
            $this->checkpoint($db, $requestId, $role, $progress);
            $rectification = $this->fiscalBridge->confirm(
                $fiscalActor,
                $invoiceUuid,
                $fiscalApproval,
                $fingerprint,
                $requestId,
                $role
            );
            $progress['uuid_rectifying_invoice'] = $rectification['uuid_factura'] ?? null;
            $progress['phase'] = 'FISCAL_COMMITTED';
            $this->checkpoint($db, $requestId, $role, $progress);
        }

        if ($decision['economic_action'] === 'REFUND') {
            $progress['phase'] = 'ECONOMIC_REQUESTED';
            $this->checkpoint($db, $requestId, $role, $progress);
            $refundInput=[
                'idempotency_key' => $this->stableKey($requestId, $role, 'REFUND'),
                'amount' => $decision['refund_amount'],
                'movement_date' => $decision['refund_movement_date'],
                'reference' => $decision['refund_reference'],
                'bank' => $decision['refund_bank'],
                'notes' => $decision['economic_reason'],
                'correlation_id' => $this->stableKey($requestId, $role, 'REFUND'),
            ];
            $register = $role==='entity'&&UsocEntityRefundOwner::selected()
                ? fn():array=>UsocEntityRefundOwner::register($db,$this->refunds,$idInsc,$invoiceUuid,$refundInput)
                : fn():array=>$this->refunds->registerByUuid($db,$invoiceUuid,$refundInput+['source_enrollment_id'=>$idInsc]);
            $refund = $auditContext === null ? $register() : (new PaymentActionGateway(
                $db, new \Prisma\Sif\Database\TransactionRunner($db),
                new \Prisma\Sif\Repository\PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator())
            ))->run(array_merge($auditContext, [
                'action' => 'LINK_REFUND', 'changeset' => array_merge($auditContext['changeset'] ?? [], [
                    'scope' => 'USOC_CANCELLATION_REFUND', 'lifecycle_request_id' => $requestId,
                    'uuid_invoice' => $invoiceUuid, 'payer_role' => $role, 'execution_boundary' => 'ATOMIC',
                ]),
            ]), $register);
            $progress['uuid_refund_payment'] = $refund['uuid_payment'] ?? null;
            $progress['phase'] = 'ECONOMIC_COMMITTED';
            $this->checkpoint($db, $requestId, $role, $progress);
        }

        $progress['phase'] = 'COMPLETED';
        $this->checkpoint($db, $requestId, $role, $progress);
        return [
            'payer_role' => $role,
            'invoice_uuid' => $invoiceUuid === '' ? null : $invoiceUuid,
            'fiscal_action' => $decision['fiscal_action'],
            'rectification_amount' => $decision['rectification_amount'],
            'uuid_rectifying_invoice' => $rectification['uuid_factura'] ?? null,
            'economic_action' => $decision['economic_action'],
            'refund_amount' => $decision['refund_amount'],
            'uc74_decision_event_uuid' => $fiscalApproval['classification']['decision_event_uuid'] ?? null,
            'fiscal_invoice_type' => $fiscalApproval['classification']['invoice_type'] ?? null,
            'fiscal_policy_version' => $fiscalApproval['classification']['policy_version'] ?? null,
            'uc005_preview_fingerprint' => $progress['uc005_preview_fingerprint'],
            'bank_settlement_verified' => false,
            'uuid_refund_payment' => $refund['uuid_payment'] ?? null,
            'max_refundable' => (string) ($plan['max_refundable'] ?? '0.00'),
        ];
    }

    private function checkpoint(
        \PDO $db,
        string $requestId,
        string $role,
        array $progress
    ): void {
        $db->beginTransaction();
        try {
            $this->executions->checkpointPayer($db, $requestId, $role, $progress);
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function persistPayerEvent(
        \PDO $db,
        int $idInsc,
        string $requestId,
        string $actorId,
        array $roles,
        array $request,
        array $plan,
        array $result,
        string $role
    ): void {
        $rectified = $result['uuid_rectifying_invoice'] !== null;
        $refunded = $result['uuid_refund_payment'] !== null;
        $occurredAt = $request['effective_at'];
        $decision = $request[$role];

        $eventUuid = $this->operationalEvents->append($db, [
            'operation_type' => 'USOC_CANCELLATION_' . strtoupper($role),
            'source_type' => 'INSCRIPCIO',
            'source_id' => (string) $idInsc,
            'uuid_factura' => $result['invoice_uuid'],
            'uuid_payment' => $result['uuid_refund_payment'],
            'fiscal_impact' => $rectified ? 'RECTIFICATION' : 'NONE',
            'economic_impact' => $refunded ? 'REFUND' : 'NONE',
            'status' => (
                $decision['fiscal_action'] === 'DEFER_FISCAL'
                || in_array($decision['economic_action'], ['DEFER_REFUND', 'REFUND'], true)
            ) ? 'COMPLETED_WITH_PENDING' : 'COMPLETED',
            'reason_code' => $request['reason_code'],
            'before_snapshot' => $plan,
            'after_snapshot' => $result,
            'actor_type' => 'USER',
            'actor_id' => $actorId,
            'actor_role' => $this->primaryRole($roles),
            'source_channel' => 'INTRANET',
            'correlation_id' => $requestId,
            'occurred_at' => $occurredAt,
        ]);

        $this->cancellations->append($db, [
            'uuid_operational_event' => $eventUuid,
            'enrollment_id' => $idInsc,
            'cancellation_reason' => $request['reason_code'],
            'effective_at' => $occurredAt,
            'economic_decision' => $decision['economic_action'],
            'return_amount' => $decision['refund_amount'],
            'credit_amount' => '0.00',
            'non_return_reason' => in_array(
                $decision['economic_action'],
                ['NO_REFUND', 'DEFER_REFUND'],
                true
            ) ? $decision['economic_reason'] : null,
            'fiscal_decision' => $decision['fiscal_action'],
            'uuid_rectifying_invoice' => $result['uuid_rectifying_invoice'],
            'uuid_refund_payment' => $result['uuid_refund_payment'],
        ]);
    }

    private function validateRequestAgainstPlan(array $request, array $plan): void
    {
        $studentInvoice = strtolower(trim((string) (
            $this->payerPlan($plan, 'student')['invoice_uuid'] ?? ''
        )));
        $entityInvoice = strtolower(trim((string) (
            $this->payerPlan($plan, 'entity')['invoice_uuid'] ?? ''
        )));
        if ($studentInvoice !== '' && $entityInvoice !== ''
            && hash_equals($studentInvoice, $entityInvoice)
        ) {
            throw SifException::conflict(
                'USOC two-payer cancellation cannot share a single source invoice'
            );
        }

        foreach (['student', 'entity'] as $role) {
            $payerPlan = $this->payerPlan($plan, $role);
            $decision = $request[$role];
            // A prior R/CANCELLED invoice cannot be silently treated as an
            // administrative no-effect cancellation. The planner explicitly
            // assigns REVIEW_REQUIRED; the executor must enforce that veto
            // BEFORE it creates an execution, another R or any REFUND_EXIT.
            if (($payerPlan['invoice_action'] ?? '') === 'REVIEW_REQUIRED'
                || ($payerPlan['economic_action'] ?? '') === 'REVIEW_REQUIRED'
            ) {
                throw SifException::conflict(
                    'USOC ' . $role . ' source invoice was already rectified or cancelled; reconcile existing fiscal/economic effects'
                );
            }
            $invoiceUuid = trim((string) ($payerPlan['invoice_uuid'] ?? ''));

            if ($invoiceUuid === '') {
                if (
                    $decision['fiscal_action'] !== 'NO_FISCAL_EFFECT'
                    || $decision['economic_action'] !== 'NO_REFUND'
                ) {
                    throw SifException::conflict(
                        'Cannot rectify or refund USOC ' . $role . ' without an issued invoice'
                    );
                }
                continue;
            }

            $invoiceTotal = $this->cents((string) ($payerPlan['invoice_total'] ?? '0.00'));
            $maxRefundable = $this->cents((string) ($payerPlan['max_refundable'] ?? '0.00'));

            if ($decision['fiscal_action'] === 'RECTIFY') {
                $rectification = $this->signedCents($decision['rectification_amount']);
                if ($rectification >= 0 || abs($rectification) > $invoiceTotal) {
                    throw SifException::validation(
                        'Invalid USOC ' . $role . ' rectification amount'
                    );
                }
                if (
                    $decision['rectification_mode'] === 'SUBSTITUCIO'
                    && abs($rectification) !== $invoiceTotal
                ) {
                    throw SifException::validation(
                        'USOC cancellation substitution must rectify the full payer invoice'
                    );
                }
            } elseif ($decision['fiscal_reason'] === '') {
                throw SifException::validation(
                    'USOC ' . $role . ' no-fiscal-effect decision requires a reason'
                );
            }

            if ($decision['economic_action'] === 'REFUND') {
                $refund = $this->cents($decision['refund_amount']);
                if ($refund <= 0 || $refund > $maxRefundable) {
                    throw SifException::validation(
                        'USOC ' . $role . ' refund exceeds real refundable funds'
                    );
                }
            } elseif ($maxRefundable > 0 && $decision['economic_reason'] === '') {
                throw SifException::validation(
                    'USOC ' . $role . ' no-refund decision requires a reason'
                );
            }
        }
    }

    private function payerPlan(array $plan, string $role): array
    {
        foreach ((array) ($plan['actions'] ?? []) as $action) {
            if ((string) ($action['payer_role'] ?? '') === $role) {
                return $action;
            }
        }

        throw SifException::conflict('Missing USOC lifecycle plan for payer: ' . $role);
    }

    private function normalizeRequest(array $input, bool $requireFiscalApproval = true): array
    {
        if (!is_string($input['reason_code'] ?? null) || !is_string($input['effective_at'] ?? null)) throw SifException::validation('Cancellation reason/date must be text');
        $reason = strtoupper(trim((string) ($input['reason_code'] ?? '')));
        $effectiveAt = trim((string) ($input['effective_at'] ?? ''));

        if (
            $reason === ''
            || strlen($reason) > 80
            || preg_match('/^[A-Z0-9_:-]+$/D', $reason) !== 1
        ) {
            throw SifException::validation('Invalid USOC cancellation reason code');
        }

        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $effectiveAt,
            new \DateTimeZone('Europe/Madrid')
        );
        $dateErrors = \DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false
                && (($dateErrors['warning_count'] ?? 0) > 0
                    || ($dateErrors['error_count'] ?? 0) > 0))
            || $date->format('Y-m-d H:i:s') !== $effectiveAt
        ) {
            throw SifException::validation('Invalid USOC cancellation effective_at');
        }

        return [
            'reason_code' => $reason,
            'effective_at' => $effectiveAt,
            'student' => $this->normalizePayerDecision(
                $input['student'] ?? null, 'student', $requireFiscalApproval
            ),
            'entity' => $this->normalizePayerDecision(
                $input['entity'] ?? null, 'entity', $requireFiscalApproval
            ),
        ];
    }

    private function normalizePayerDecision(
        mixed $value,
        string $role,
        bool $requireFiscalApproval = true
    ): array
    {
        if (!is_array($value)) {
            throw SifException::validation('Missing USOC cancellation decision for ' . $role);
        }

        foreach ($value as $field) if (is_array($field) || is_object($field) || is_bool($field)) throw SifException::validation('Cancellation payer values must be scalar text or exact money');
        $fiscalAction = strtoupper(trim((string) ($value['fiscal_action'] ?? '')));
        if (!in_array($fiscalAction, ['RECTIFY', 'NO_FISCAL_EFFECT', 'DEFER_FISCAL'], true)) {
            throw SifException::validation('Invalid USOC fiscal action for ' . $role);
        }

        $economicAction = strtoupper(trim((string) ($value['economic_action'] ?? '')));
        if (!in_array($economicAction, ['REFUND', 'NO_REFUND', 'DEFER_REFUND'], true)) {
            throw SifException::validation('Invalid USOC economic action for ' . $role);
        }

        $mode = strtoupper(trim((string) ($value['rectification_mode'] ?? '')));
        // USOC cancellation supplies a SIGNED DELTA, not a corrected final
        // invoice amount. AEAT substitution S would serialize that negative
        // value as the final fiscal amount (not as a reversal). Until the UC-005
        // builder accepts validated final amounts and a zero-total
        // substitution, only the differences I contract is safe here.
        if ($fiscalAction === 'RECTIFY' && $mode === 'SUBSTITUCIO') {
            throw SifException::validation(
                'USOC cancellation substitution S is not supported: '
                . 'the rectification_amount is a delta, not a final amount'
            );
        }
        if ($fiscalAction === 'RECTIFY' && $mode !== 'DIFERENCIES') {
            throw SifException::validation('Invalid USOC rectification mode for ' . $role);
        }

        $rectificationReason = strtoupper(trim((string) ($value['rectification_reason'] ?? '')));
        $uc74EventUuid = strtolower(trim((string) ($value['uc74_decision_event_uuid'] ?? '')));
        if ($requireFiscalApproval && $fiscalAction === 'RECTIFY' && $uc74EventUuid === '') {
            throw SifException::validation('USOC ' . $role . ' requires approved UC-074 decision event UUID');
        }
        if ($uc74EventUuid !== '' && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $uc74EventUuid
        ) !== 1) {
            throw SifException::validation('Invalid USOC UC-074 decision event UUID');
        }
        if ($fiscalAction !== 'RECTIFY' && $uc74EventUuid !== '') {
            throw SifException::validation('UC-074 event cannot authorize deferred or skipped fiscal action');
        }
        if ($fiscalAction === 'RECTIFY' && $rectificationReason === '') {
            throw SifException::validation('Missing USOC rectification reason for ' . $role);
        }
        if ($fiscalAction === 'RECTIFY' && trim((string) ($value['fiscal_reason'] ?? '')) === '') {
            throw SifException::validation('USOC ' . $role . ' rectification requires a documented fiscal cause');
        }

        $refundReference = trim((string) ($value['refund_reference'] ?? ''));
        $refundDate = trim((string) ($value['refund_movement_date'] ?? ''));
        if ($economicAction === 'REFUND' && ($refundReference === '' || $refundDate === '')) {
            throw SifException::validation('USOC refund reference and movement date are required');
        }

        return [
            'fiscal_action' => $fiscalAction,
            'rectification_amount' => $fiscalAction === 'RECTIFY'
                ? $this->signedMoney($value['rectification_amount'] ?? null)
                : '0.00',
            'rectification_mode' => $fiscalAction === 'RECTIFY' ? $mode : null,
            'rectification_reason' => $fiscalAction === 'RECTIFY' ? $rectificationReason : null,
            'uc74_decision_event_uuid' => $fiscalAction === 'RECTIFY' ? $uc74EventUuid : null,
            'fiscal_reason' => trim((string) ($value['fiscal_reason'] ?? '')),
            'economic_action' => $economicAction,
            'refund_amount' => $economicAction === 'REFUND'
                ? $this->money($value['refund_amount'] ?? null)
                : '0.00',
            'refund_movement_date' => $economicAction === 'REFUND' ? $refundDate : null,
            'refund_reference' => $economicAction === 'REFUND' ? $refundReference : null,
            'refund_bank' => $economicAction === 'REFUND'
                ? trim((string) ($value['refund_bank'] ?? ''))
                : null,
            'economic_reason' => trim((string) ($value['economic_reason'] ?? '')),
        ];
    }

    private function stableKey(string $requestId, string $role, string $suffix): string
    {
        return 'USOC|CANCEL|' . substr(hash('sha256', $requestId), 0, 32)
            . '|ROLE:' . strtoupper($role) . '|' . $suffix;
    }

    private function requestId(string $value): string
    {
        $value = trim($value);
        if (
            $value === ''
            || strlen($value) > 120
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1
        ) {
            throw SifException::validation('Invalid USOC cancellation request id');
        }

        return $value;
    }

    private function money(mixed $value): string
    {
        return $this->exactMoney($value, false);
    }

    private function signedMoney(mixed $value): string
    {
        return $this->exactMoney($value, true);
    }

    /**
     * Exact decimal(12,2) amounts. Never round a caller-supplied fiscal delta
     * or a bank refund: "10.005" and "1e2" must fail, not be reinterpreted.
     */
    private function exactMoney(mixed $value, bool $signed): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('USOC amount must be an exact decimal string or integer');
        }
        $literal = trim((string) $value);
        $pattern = $signed
            ? '/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D'
            : '/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D';
        if (preg_match($pattern, $literal) !== 1) {
            throw SifException::validation('Invalid exact USOC amount (max 10 integer and 2 decimal digits)');
        }

        $isNegative = str_starts_with($literal, '-');
        $unsigned = $isNegative ? substr($literal, 1) : $literal;
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $normalized = $whole . '.' . str_pad($fraction, 2, '0');
        if ($signed && $normalized === '0.00') {
            throw SifException::validation('USOC rectification delta must be nonzero');
        }

        return ($isNegative ? '-' : '') . $normalized;
    }

    private function cents(string $value): int
    {
        $value = str_replace(',', '.', trim($value));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict('Invalid stored USOC monetary value');
        }
        [$whole, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        $decimals = str_pad($decimals, 2, '0');
        return ((int) $whole * 100) + (int) substr($decimals, 0, 2);
    }

    private function signedCents(string $value): int
    {
        $negative = str_starts_with($value, '-');
        $unsigned = $negative ? substr($value, 1) : $value;
        $cents = $this->cents($unsigned);
        return $negative ? -$cents : $cents;
    }

    private function primaryRole(array $roles): ?string
    {
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                return $role;
            }
        }
        return null;
    }

    private function decodeObject(string $json, string $label): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw SifException::conflict('Invalid ' . $label);
        }
        return $decoded;
    }
}
