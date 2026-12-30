<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FiscalCorrectionCaseExecutorInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Thin workflow adapter: existing issuers remain owners of fiscal mutations. */
final class FiscalCorrectionCaseExecutor implements FiscalCorrectionCaseExecutorInterface
{
    public function __construct(private \PDO $db, private array $config, private bool $exclusiveCancellation=false)
    {
    }

    public function assertCanExecute(array $actor, array $case): void
    {
        $this->authorize($actor, $case, true);
    }

    private function authorize(array $actor, array $case, bool $enforceCurrentPolicy): void
    {
        $this->assertCase($actor, $case, $enforceCurrentPolicy);
        $fiscal = (array) ($this->config['fiscal_correction'] ?? []);
        if (($fiscal['enabled'] ?? false) !== true || ($fiscal['workflow_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 workflow execution is disabled');
        }
        $decision = (string) $case['proposal']['decision'];
        $target = $case['proposal']['target_uc'] ?? null;
        $expected = ['RECTIFICATION' => 'UC-005', 'ANULACIO' => 'UC-075',
            'SUBSANACIO' => 'UC-076', 'NO_FISCAL_EFFECT' => 'UC-074', 'NEW_INVOICE' => 'UC-001'];
        if (!isset($expected[$decision]) || $target !== $expected[$decision]
            || ($case['proposal']['available'] ?? null) !== true) {
            throw SifException::conflict('UC-074 proposal has no available canonical executor');
        }
        // Only a stored, validated RECTIFICATION → UC005 case can reuse its
        // executor authorization; other UC074 decisions remain independent.
        if ($decision === 'RECTIFICATION') {
            InternalFiscalCorrectionScopeResolver::resolveForRectification($this->config, $actor);
        } else {
            (new InternalFiscalCorrectionScopeResolver((array) ($fiscal['write_roles'] ?? [])))->resolve($actor);
        }
        if ($decision === 'RECTIFICATION') {
            $settings = (array) ($this->config['rectification'] ?? []);
            if (($settings['enabled'] ?? false) !== true) throw SifException::forbidden('UC-005 execution is disabled');
            (new InternalRectificationScopeResolver((array) ($settings['write_roles'] ?? [])))->resolve($actor);
        } elseif ($decision === 'ANULACIO' || $decision === 'SUBSANACIO') {
            $this->assertRecordRole($actor, (array) ($fiscal['workflow_record_write_roles'] ?? []));
            $policy = $this->recordPolicy();
            (new InternalFiscalRecordExecutionScopeResolver((array) ($policy['execution_roles'] ?? [])))->resolve($actor);
            if ($enforceCurrentPolicy) {
                if (($policy['approval_enabled'] ?? false) !== true || ($policy['execution_enabled'] ?? false) !== true) {
                    throw SifException::forbidden('UC-074 fiscal record approval/execution is disabled');
                }
                (new InternalFiscalRecordApprovalScopeResolver((array) ($policy['approval_roles'] ?? [])))->resolve($actor);
                $types = $this->recordCodes((array) ($policy['allowed_record_types'] ?? []));
                $causes = $this->recordCodes((array) ($policy[$decision === 'ANULACIO'
                    ? 'anulacio_reason_codes' : 'subsanacio_reason_codes'] ?? []));
                if (!in_array($decision, $types, true)
                    || !in_array($case['proposal']['reason_code'] ?? null, $causes, true)) {
                    throw SifException::forbidden('UC-074 fiscal record type/reason is not approved');
                }
            }
        } elseif ($decision === 'NO_FISCAL_EFFECT') {
            if (($fiscal['no_effect_enabled'] ?? false) !== true) throw SifException::forbidden('UC-074 no-effect approval is disabled');
            (new InternalFiscalNoEffectScopeResolver((array) ($fiscal['no_effect_write_roles'] ?? [])))->resolve($actor);
        } else {
            (new InternalInvoiceIssueScopeResolver((array) ($this->config['invoice_issue']['write_roles'] ?? [])))->resolve($actor);
        }
    }

    public function execute(array $actor, array $case): array
    {
        $this->authorize($actor, $case, false);
        if ($this->db->inTransaction()) throw SifException::conflict('UC-074 canonical executor requires an independent transaction');
        // A previously committed canonical mutation wins over source drift
        // caused by that mutation itself (e.g. an annulled fiscal record).
        $reused = $this->reconcile($actor, $case);
        if ($reused !== null) return $reused;
        $this->assertCanExecute($actor, $case);

        $proposal = $case['proposal'];
        $plan = $proposal['plan'];
        $decision = $proposal['decision'];
        if ($decision === 'RECTIFICATION') return $this->rectify($actor, $case, $plan);
        if ($decision === 'ANULACIO' || $decision === 'SUBSANACIO') {
            $input = $this->recordInput($actor, $case);
            $policy = $this->recordPolicy();
            $approvalActor = (new InternalFiscalRecordApprovalScopeResolver(
                (array) ($policy['approval_roles'] ?? [])
            ))->resolve($actor);
            $approval = $this->approveRecord($approvalActor, $case, $input);
            $executionActor = (new InternalFiscalRecordExecutionScopeResolver(
                (array) ($policy['execution_roles'] ?? [])
            ))->resolve($actor);
            $service = $this->records($executionActor, $decision);
            $result = $decision === 'ANULACIO'
                ? $service->createApprovedCancellationByUuid($case['uuid_factura'], $input,
                    $approval, FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($executionActor, $case['environment']))
                : $service->createApprovedSubsanationByUuid($case['uuid_factura'], $input, $approval);
            return $this->safeResult($proposal['target_uc'], $result) + ['decision_event_uuid' => $approval];
        }
        if ($decision === 'NO_FISCAL_EFFECT') {
            $fiscal = $this->config['fiscal_correction'];
            $scope = (new InternalFiscalNoEffectScopeResolver((array) $fiscal['no_effect_write_roles']))->resolve($actor);
            $input = $this->noEffectInput($case);
            $result = (new FiscalNoEffectApprovalService(
                new ManualPaymentInvoiceRepository(), new SifAuditEventRepository(new UuidGenerator()),
                new OperationalEventRepository(new UuidGenerator()), new FiscalCorrectionSourceGuard(),
                new FiscalCorrectionSourceFingerprint(), $this->noEffectPolicy(),
                new FiscalCorrectionCaseNoEffectVerifier(), new FiscalNoEffectSourceEvidenceGuard(),
                (string) $case['environment']
            ))->approve($this->db, $scope, $case['uuid_factura'], $input, $this->reference($case));
            return ['executor_uc' => 'UC-074', 'status' => 'NO_FISCAL_EFFECT_APPROVED',
                'decision_event_uuid' => $this->uuid($result['decision_event_uuid'] ?? null),
                'uuid_factura' => $case['uuid_factura'],
                'idempotency_reused' => ($result['idempotency_reused'] ?? false) === true];
        }

        $payload = $this->ordinaryPayload($actor, $case);
        $result = $this->invoiceService()->issueInvoice($payload);
        return $this->safeResult('UC-001', $result);
    }

    public function reconcile(array $actor, array $case): ?array
    {
        $this->authorize($actor, $case, false);
        $decision = $case['proposal']['decision'];
        if ($decision === 'RECTIFICATION' || $decision === 'NEW_INVOICE') {
            $payload = $decision === 'RECTIFICATION'
                ? $this->rectificationPayload($actor, $case) : $this->ordinaryPayload($actor, $case);
            $row = (new InvoiceRepository(new UuidGenerator(), new HashCalculator()))
                ->findByIdempotencyKey($this->db, (string) $payload['idempotency_key']);
            if ($row === null) return null;
            (new PayloadIdempotencyValidator())->assertMatches($payload, (string) ($row['IDEMPOTENCY_PAYLOAD_HASH'] ?? ''));
            return ['executor_uc' => $decision === 'RECTIFICATION' ? 'UC-005' : 'UC-001',
                'status' => 'FISCAL_COMMITTED', 'uuid_factura' => $this->uuid($row['UUID_FACTURA'] ?? null),
                'idempotency_reused' => true];
        }
        if ($decision === 'ANULACIO' || $decision === 'SUBSANACIO') {
            $input = $this->recordInput($actor, $case);
            // Resolve the immutable classification by the case's stable key.
            // A queue reference alone cannot attest a UC074-approved result.
            $approval = $this->recordApproval($case, $input);
            if ($approval === null) return null;
            $input['classification_event_uuid'] = $approval;
            $key = $decision . '|REF:' . $this->reference($case);
            $hash = (new PayloadIdempotencyValidator())->calculateHash([
                'invoice' => $case['uuid_factura'], 'type' => $decision, 'input' => $input,
            ]);
            $result = (new FiscalRecordRepository(new HashCalculator()))->findQueuedResult($this->db, $key, false, $hash, $approval);
            if ($result !== null && $decision === 'ANULACIO') {
                (new FiscalCancellationExecutionEvidence())->resolve($this->db, $approval, $result, $case['environment']);
            }
            return $result === null ? null : $this->safeResult($case['proposal']['target_uc'], $result)
                + ['decision_event_uuid' => $approval];
        }
        if ($decision !== 'NO_FISCAL_EFFECT') return null;
        $statement = $this->db->prepare(
            "SELECT UUID_EVENT, RESOURCE_ID, ACTOR_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON
             FROM sif_audit_event WHERE REQUEST_ID = ? AND ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
             AND RESULT = 'SUCCEEDED' ORDER BY ID LIMIT 1"
        );
        $statement->execute([$this->reference($case)]);
        $event = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event)) return null;
        $stored = json_decode((string) ($event['CHANGESET_JSON'] ?? ''), true);
        // Reconstruct only the frozen evidence shape. A committed result is
        // readable after policy/allowlist drift; this does not approve anew.
        $frozenInput = $this->noEffectInput($case);
        $expected = (new FiscalNoEffectApprovalPolicy($case['policy_version'],
            [$frozenInput['reason_code']], [$frozenInput['source_operation_type']]))->classify($frozenInput);
        if (($event['RESOURCE_ID'] ?? null) !== $case['uuid_factura']
            || ($event['ACTOR_ID'] ?? null) !== $case['actor_id']
            || strtoupper((string) ($event['SOURCE_ENVIRONMENT'] ?? '')) !== $case['environment']
            || !is_array($stored) || ($stored['classification'] ?? null) !== $expected['classification']
            || ($stored['approval_evidence'] ?? null) !== $expected['approval_evidence']
            || ($stored['source_fingerprint'] ?? null) !== $case['proposal']['source_fingerprint']
            || ($stored['business_source_fingerprint'] ?? null) !== $case['proposal']['business_source_fingerprint']) {
            throw SifException::conflict('UC-074 canonical no-effect result belongs to different evidence');
        }
        return ['executor_uc' => 'UC-074', 'status' => 'NO_FISCAL_EFFECT_APPROVED',
            'decision_event_uuid' => $this->uuid($event['UUID_EVENT'] ?? null),
            'uuid_factura' => $case['uuid_factura'], 'idempotency_reused' => true];
    }

    private function rectify(array $actor, array $case, array $plan): array
    {
        $fiscalActor = InternalFiscalCorrectionScopeResolver::resolveForRectification($this->config, $actor);
        $correction = $this->blockPayment((array) ($plan['correction'] ?? []));
        if (($correction['reference'] ?? null) !== FiscalCorrectionCaseSource::rectificationReference($case['case_uuid'],$case['uuid_factura'],$correction)) {
            throw SifException::conflict('UC-074 rectification reference is not bound to its case');
        }
        $classifier = $this->classifier();
        $fresh = $classifier->proposeRectification($fiscalActor, $case['uuid_factura'], $correction,
            (array) ($plan['approval'] ?? []));
        if (!hash_equals((string) $case['proposal']['source_fingerprint'], $fresh['source_fingerprint'])
            || !hash_equals((string) ($plan['payload_hash'] ?? ''), $fresh['payload_hash'])) {
            throw SifException::conflict('UC-074 rectification source or executable proposal changed');
        }
        $approval = $classifier->approveRectification($fiscalActor, $case['uuid_factura'], $correction,
            (array) $plan['approval'], ['correlation_id' => $case['case_uuid'],
                // Bind the human-reviewed source again inside approval's lock.
                'expected_source_fingerprint' => $case['proposal']['source_fingerprint']]);
        $classification = (new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(), new FiscalCorrectionDecisionGuard(), null,
            (string) $case['policy_version'], (string) $case['environment'], true
        ))->resolve($this->db, $approval['decision_event_uuid'], $case['uuid_factura'], $correction);
        $executorActor = (new InternalRectificationScopeResolver(
            (array) $this->config['rectification']['write_roles']
        ))->resolve($actor);
        $commands = $this->rectificationCommands();
        $context = ['correlation_id' => $case['case_uuid'], 'causation_id' => $approval['decision_event_uuid']];
        if($this->exclusiveCancellation)$context['reject_previously_rectified_original']=true;
        $preview = $commands->preview($executorActor, $case['uuid_factura'], $correction, $classification, $context);
        $result = $commands->confirm($executorActor, $case['uuid_factura'], $correction, $classification,
            $preview['fingerprint'], $context);
        return $this->safeResult('UC-005', $result) + ['decision_event_uuid' => $approval['decision_event_uuid']];
    }

    private function rectificationPayload(array $actor, array $case): array
    {
        $plan = $case['proposal']['plan'];
        $payload = $this->blockPayment((array) ($plan['invoice_payload'] ?? []));
        $payload = (new InvoicePayloadValidator())->validate($payload);
        if (($payload['created_by'] ?? null) !== $actor['actor_id']
            || ($payload['idempotency_key'] ?? null) !== ($plan['payload_idempotency_key'] ?? null)
            || !is_string($plan['payload_hash'] ?? null)
            || !hash_equals($plan['payload_hash'], (new PayloadIdempotencyValidator())->calculateHash($payload))) {
            throw SifException::conflict('UC-074 frozen rectification payload is inconsistent');
        }
        return $payload;
    }

    private function recordInput(array $actor, array $case): array
    {
        $input = $this->blockPayment((array) ($case['proposal']['plan']['record_input'] ?? []));
        if (($input['reference'] ?? null) !== $this->reference($case)
            || ($input['created_by'] ?? null) !== $actor['actor_id']
            || ($input['expected_source_fingerprint'] ?? null) !== $case['proposal']['source_fingerprint']) {
            throw SifException::conflict('UC-074 fiscal record input is not bound to its approved case');
        }
        return $input;
    }

    private function noEffectInput(array $case): array
    {
        $input = (array) ($case['proposal']['plan']['no_effect_input'] ?? []);
        if (($input['source_operation_id'] ?? null) !== $case['case_uuid']
            || ($input['source_operation_type'] ?? null) !== 'INVOICE_REVIEW'
            || ($input['reason_code'] ?? null) !== 'DOCUMENT_REVIEW_UNCHANGED') {
            throw SifException::conflict('UC-074 no-effect source is not the authoritative invoice review case');
        }
        return $input;
    }

    private function ordinaryPayload(array $actor, array $case): array
    {
        $payload = $this->blockPayment((array) ($case['proposal']['plan']['invoice_payload'] ?? []));
        $resolved = (new InternalInvoiceIssueScopeResolver(
            (array) $this->config['invoice_issue']['write_roles']
        ))->resolve($actor);
        $payload = (new InternalInvoiceIssuePayloadPolicy())->prepare($payload, $resolved);
        return (new InvoicePayloadValidator())->validate($payload);
    }

    private function assertCase(array $actor, array $case, bool $enforceCurrentPolicy): void
    {
        $this->uuid($case['case_uuid'] ?? null);
        $this->uuid($case['uuid_factura'] ?? null);
        $environment = strtoupper(trim((string) ($this->config['env'] ?? '')));
        $policy = (string) ($this->config['fiscal_correction']['policy_version'] ?? '');
        if (!is_string($actor['actor_id'] ?? null) || $actor['actor_id'] === ''
            || !is_string($actor['request_id'] ?? null) || $actor['request_id'] === ''
            || $environment === '' || $policy === ''
            || ($case['actor_id'] ?? null) !== $actor['actor_id']
            || ($case['environment'] ?? null) !== $environment
            || !is_string($case['policy_version'] ?? null) || $case['policy_version'] === ''
            || ($enforceCurrentPolicy && $case['policy_version'] !== $policy)
            || !is_array($case['proposal'] ?? null) || !is_array($case['proposal']['plan'] ?? null)) {
            throw SifException::forbidden('UC-074 executor case owner, environment or policy is invalid');
        }
    }

    private function assertRecordRole(array $actor, array $allowed): void
    {
        $roles = is_array($actor['roles'] ?? null) ? $actor['roles'] : [];
        $normalize = static fn (array $values): array => array_values(array_filter(array_map(
            static fn ($v): string => is_string($v) ? strtoupper(trim($v)) : '', $values
        )));
        if (array_intersect($normalize($roles), $normalize($allowed)) === []) {
            throw SifException::forbidden('UC-074 fiscal record execution role is not authorized');
        }
    }

    private function blockPayment(array $payload): array
    {
        foreach (['payment', 'payments', 'payment_allocations', 'refund', 'refund_amount', 'credit', 'credit_amount'] as $field) {
            if (array_key_exists($field, $payload)) {
                throw SifException::validation('UC-074 fiscal workflow cannot execute a payment, refund or credit');
            }
        }
        return $payload;
    }

    private function reference(array $case): string { return 'UC074:' . $this->uuid($case['case_uuid'] ?? null); }

    private function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) !== 1) {
            throw SifException::conflict('UC-074 canonical result has an invalid identity');
        }
        return $value;
    }

    private function safeResult(string $uc, array $result): array
    {
        $safe = ['executor_uc' => $uc, 'status' => 'FISCAL_COMMITTED',
            'uuid_factura' => $this->uuid($result['uuid_factura'] ?? null),
            'idempotency_reused' => ($result['idempotency_reused'] ?? false) === true];
        if (isset($result['fiscal_order']) && is_int($result['fiscal_order'])) $safe['fiscal_order'] = $result['fiscal_order'];
        return $safe;
    }

    private function noEffectPolicy(): FiscalNoEffectApprovalPolicy
    {
        $f = $this->config['fiscal_correction'];
        return new FiscalNoEffectApprovalPolicy((string) $f['policy_version'],
            (array) ($f['no_effect_reason_codes'] ?? []), (array) ($f['no_effect_operation_types'] ?? []));
    }

    private function recordPolicy(): array
    {
        $policy = $this->config['fiscal_record_correction'] ?? null;
        if (!is_array($policy)) {
            throw SifException::unavailable('UC-074 fiscal record configuration is unavailable');
        }
        return $policy;
    }

    private function recordCodes(array $values): array
    {
        foreach ($values as $value) {
            if (!is_string($value)) throw SifException::unavailable('Invalid UC-074 fiscal record configuration');
        }
        return array_map(static fn (string $value): string => strtoupper(trim($value)), $values);
    }

    private function recordApprovalRequest(array $case): string
    {
        return 'UC074-RECORD:' . $this->uuid($case['case_uuid']);
    }

    private function approveRecord(array $actor, array $case, array $input): string
    {
        $policy = $this->recordPolicy();
        $result = (new FiscalRecordUc074ApprovalService(
            new ManualPaymentInvoiceRepository(), new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder(), new SifAuditEventRepository(),
            new FiscalCorrectionSourceFingerprint(), new FiscalRecordUc074Fingerprint(),
            $case['environment'], $case['policy_version'],
            $this->recordCodes((array) ($policy['allowed_record_types'] ?? [])),
            ['ANULACIO' => $this->recordCodes((array) ($policy['anulacio_reason_codes'] ?? [])),
                'SUBSANACIO' => $this->recordCodes((array) ($policy['subsanacio_reason_codes'] ?? []))],
            new FiscalSubsanationFrozenInvoiceSource()
        ))->approve($this->db, $actor, $case['uuid_factura'], $case['proposal']['decision'], $input,
            ['legal_basis' => $case['request']['legal_basis'] ?? null,
                'business_facts' => $case['request']['business_facts'] ?? null], $this->recordApprovalRequest($case));
        return $this->uuid($result['decision_event_uuid'] ?? null);
    }

    /** Read only; recovery never creates a classification or a fiscal write. */
    private function recordApproval(array $case, array $input): ?string
    {
        $statement = $this->db->prepare(
            "SELECT UUID_EVENT, REQUEST_ID, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    ACTOR_ID, ACTOR_ROLE, SOURCE_ENVIRONMENT, CHANGESET_JSON
             FROM sif_audit_event WHERE REQUEST_ID = ? AND ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
             ORDER BY ID LIMIT 1"
        );
        $statement->execute([$this->recordApprovalRequest($case)]);
        $event = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event)) return null;
        try {
            $data = json_decode((string) ($event['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC-074 record classification cannot be recovered');
        }
        $type = $case['proposal']['decision'];
        $classification = $data['classification'] ?? null;
        $evidence = ['legal_basis' => trim((string) ($case['request']['legal_basis'] ?? '')),
            'business_facts' => trim((string) ($case['request']['business_facts'] ?? ''))];
        $hashes = new PayloadIdempotencyValidator();
        if (($event['ACTION'] ?? null) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || ($event['RESULT'] ?? null) !== 'SUCCEEDED' || ($event['RESOURCE_TYPE'] ?? null) !== 'FACTURA'
            || ($event['RESOURCE_ID'] ?? null) !== $case['uuid_factura']
            || ($event['ACTOR_ID'] ?? null) !== $case['actor_id']
            || trim((string) ($event['ACTOR_ROLE'] ?? '')) === ''
            || ($event['SOURCE_ENVIRONMENT'] ?? null) !== $case['environment']
            || !is_array($classification)
            || ($classification['decision'] ?? null) !== ($type === 'ANULACIO' ? 'REGISTER_CANCELLATION' : 'REGISTER_SUBSANATION')
            || ($classification['source_uc'] ?? null) !== 'UC-74'
            || ($classification['record_type'] ?? null) !== $type
            || ($classification['record_mode'] ?? null) !== ($input['cancellation_mode'] ?? $input['subsanation_kind'] ?? null)
            || ($classification['reason_code'] ?? null) !== $input['reason']
            || ($classification['policy_version'] ?? null) !== $case['policy_version']
            || ($data['source_fingerprint'] ?? null) !== $case['proposal']['source_fingerprint']
            || ($data['request_fingerprint'] ?? null) !== (new FiscalRecordUc074Fingerprint())->calculate($type, $input)
            || !is_array($data['approved_record_input'] ?? null)
            || $hashes->calculateHash($data['approved_record_input']) !== $hashes->calculateHash($input)
            || ($data['approval_evidence'] ?? null) !== $evidence) {
            throw SifException::conflict('UC-074 record classification does not match the frozen case');
        }
        return $this->uuid($event['UUID_EVENT'] ?? null);
    }

    private function records(?array $executionActor = null, ?string $recordType = null): FiscalRecordService
    {
        return new FiscalRecordService(new TransactionRunner($this->db), new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder(),
            new FiscalRecordUc074EvidenceGuard((string) $this->config['env'],
                (string) $this->config['fiscal_correction']['policy_version']),
            new FiscalSubsanationFrozenInvoiceSource(), null,
            $executionActor === null || $recordType !== 'SUBSANACIO' ? null : new FiscalSubsanationExecutionAudit($executionActor, (string) $this->config['env']));
    }

    private function classifier(): FiscalCorrectionClassifier
    {
        return new FiscalCorrectionClassifier($this->db, new TransactionRunner($this->db),
            new ManualPaymentInvoiceRepository(), new FiscalCorrectionDecisionRepository(),
            new SifAuditEventRepository(new UuidGenerator()), new FiscalCorrectionDecisionGuard(),
            new ManualRectificationPayloadBuilder(), new RectificationDecisionFingerprint(),
            (string) $this->config['env'], (string) $this->config['fiscal_correction']['policy_version']);
    }

    private function invoiceService(): InvoiceService
    {
        return new InvoiceService(new TransactionRunner($this->db), new InvoicePayloadValidator(),
            new FiscalSequenceRepository(), new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            null, null, new PayloadIdempotencyValidator());
    }

    private function rectificationCommands(): RectificationCommandService
    {
        $invoices = new ManualPaymentInvoiceRepository();
        $issuer = $this->config['issuer'] ?? [];
        $aeat = $this->config['aeat'] ?? [];
        $documents = $this->config['documents'] ?? [];
        $mapper = new AeatRectificationMapper($invoices, (string) ($issuer['nif'] ?? ''),
            (string) ($issuer['name'] ?? ''), array_intersect_key($aeat, array_flip([
                'system_name', 'system_id', 'system_version', 'installation_id',
            ])), in_array(strtoupper((string) $this->config['env']), ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'], true));
        return new RectificationCommandService($this->db, $invoices, new ManualRectificationPayloadBuilder(),
            new ManualRectificationService($invoices, new RectificationRepository(),
                new ManualRectificationPayloadBuilder(), $this->invoiceService()),
            new FiscalCorrectionDecisionGuard(), new PayloadIdempotencyValidator(),
            new SifAuditEventRepository(new UuidGenerator()), new OperationalEventRepository(new UuidGenerator()),
            (string) $this->config['env'], $mapper, new DocumentJobRepository(new UuidGenerator()),
            (string) ($documents['generator_version'] ?? 'invoice-documents-v1'), true);
    }
}
