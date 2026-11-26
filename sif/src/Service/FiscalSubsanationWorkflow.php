<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository, SifAuditEventRepository};

/** UC076 orchestration of the existing UC074 approval and single fiscal executor. */
final class FiscalSubsanationWorkflow
{
    public function __construct(private \PDO $db, private array $config, private array $policy)
    {
        foreach (['approval_roles', 'execution_roles', 'allowed_record_types', 'subsanacio_reason_codes'] as $key) {
            $values = $this->policy[$key] ?? [];
            if (!is_array($values)) {
                throw SifException::unavailable('Invalid subsanation policy configuration');
            }
            $this->policy[$key] = array_map(static function ($value): string {
                if (!is_string($value)) {
                    throw SifException::unavailable('Invalid subsanation policy configuration');
                }
                return strtoupper(trim($value));
            }, $values);
        }
    }

    public function handle(array $actor, array $request): array
    {
        $request = (new FiscalRecordUc074ApiRequest())->parse($request);
        if ($request['record_type'] !== 'SUBSANACIO') {
            throw SifException::validation('UC076 workflow only accepts subsanation');
        }
        $action = $request['action'];
        $read = $action === 'get_record';
        $approve = in_array($action, ['preview_record', 'approve_record'], true);
        if (!$read && ($this->policy[$approve ? 'approval_enabled' : 'execution_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 fiscal record action is disabled');
        }
        $actor = $approve
            ? (new InternalFiscalRecordApprovalScopeResolver($this->policy['approval_roles'] ?? []))->resolve($actor)
            : (new InternalFiscalRecordExecutionScopeResolver($this->policy['execution_roles'] ?? []))->resolve($actor);
        $environment = (string) ($this->config['env'] ?? '');
        $version = (string) ($this->config['fiscal_correction']['policy_version'] ?? '');
        if ($environment === '' || $version === '') {
            throw SifException::unavailable('Subsanation policy/environment unavailable');
        }
        $records = new FiscalRecordRepository(new HashCalculator());
        $invoices = new ManualPaymentInvoiceRepository();
        $source = new FiscalSubsanationFrozenInvoiceSource();
        $payloads = new FiscalRecordPayloadBuilder();

        if ($read) {
            return $this->status($request, $records, $invoices, $payloads);
        }
        if (!in_array('SUBSANACIO', $this->policy['allowed_record_types'] ?? [], true)) {
            throw SifException::forbidden('Subsanation is not an approved record type');
        }
        if ($approve) {
            if (!in_array($request['input']['reason'], $this->policy['subsanacio_reason_codes'] ?? [], true)) {
                throw SifException::forbidden('Subsanation reason is not approved');
            }
            if ($action === 'approve_record') {
                $replay = $this->approvalReplay($actor, $request, $version);
                if ($replay !== null) {
                    return $replay;
                }
            }
            $prepared = (new TransactionRunner($this->db))->run(function (\PDO $db) use ($request, $source, $records, $invoices, $payloads): array {
                $invoice = $invoices->findByUuid($db, $request['uuid_factura'], true);
                if ($invoice === null || ($invoice['ESTAT_FACTURA'] ?? '') === 'HISTORICAL'
                    || ($invoice['ESTAT_AEAT'] ?? '') === 'NO_VERIFACTU') {
                    throw SifException::conflict('Subsanation requires an issued VERIFACTU invoice');
                }
                $previous = $records->latestForInvoice($db, $request['uuid_factura'], true);
                if ($previous === null) {
                    throw SifException::conflict('Original fiscal record unavailable');
                }
                $delivery = $records->queueStateForRecord($db, $request['uuid_factura'], (int) $previous['FISCAL_ORDER'], true);
                $previous['QUEUE_STATUS'] = $delivery['status'] ?? null;
                $previous['QUEUE_ATTEMPTS'] = $delivery['attempts'] ?? null;
                $input = $request['input'] + $source->resolve($db, $invoice, $previous, $request['input']);
                $payload = $payloads->subsanation($invoice, $previous, $input);
                (new FiscalRecordUc074AeatOriginGuard())->assertOfficial($payload, $invoice);
                (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);
                $fingerprint = (new PayloadIdempotencyValidator())->calculateHash([
                    'uuid_factura' => $request['uuid_factura'], 'input' => $input,
                ]);
                return ['input' => $input, 'proposal_fingerprint' => $fingerprint,
                    'invoice' => ['uuid_factura' => $invoice['UUID_FACTURA'], 'num_visible' => $invoice['NUM_VISIBLE'],
                        'total' => $invoice['TOTAL']], 'source' => $input['subsanation_source']];
            });
            if ($action === 'preview_record') {
                unset($prepared['input']);
                return ['ok' => true, 'state' => 'PROPOSED', 'record_type' => 'SUBSANACIO'] + $prepared;
            }
            if (!hash_equals($prepared['proposal_fingerprint'], $request['expected_proposal_fingerprint'])) {
                throw SifException::conflict('Subsanation proposal changed; preview and confirm again');
            }
            $approved = (new FiscalRecordUc074ApprovalService(
                $invoices, $records, $payloads, new SifAuditEventRepository(),
                new FiscalCorrectionSourceFingerprint(), new FiscalRecordUc074Fingerprint(),
                $environment, $version, ['SUBSANACIO'],
                ['SUBSANACIO' => $this->policy['subsanacio_reason_codes'] ?? []], $source
            ))->approve($this->db, $actor, $request['uuid_factura'], 'SUBSANACIO',
                $prepared['input'], $request['approval_evidence'], $request['approval_request_id']);
            return $approved + ['state' => 'APPROVED_PENDING_EXECUTION'];
        }
        $approval = $this->approval($request);
        $input = $approval['input'];
        if (!in_array($approval['event']['ACTOR_ROLE'], $this->policy['approval_roles'] ?? [], true)) {
            throw SifException::forbidden('Subsanation approving role is no longer authorized');
        }
        if (!in_array($input['reason'], $this->policy['subsanacio_reason_codes'] ?? [], true)) {
            throw SifException::forbidden('Approved subsanation reason is no longer enabled');
        }
        $writer = new FiscalRecordService(new TransactionRunner($this->db), $invoices, $records, $payloads,
            new FiscalRecordUc074EvidenceGuard($environment, $version), $source, null,
            new FiscalSubsanationExecutionAudit($actor, $environment));
        $result = $writer->createApprovedSubsanationByUuid($request['uuid_factura'], $input, $request['classification_event_uuid']);
        return $this->status($request, $records, $invoices, $payloads) + ['idempotency_reused' => $result['idempotency_reused']];
    }

    private function approvalReplay(array $actor, array $request, string $version): ?array
    {
        $stmt = $this->db->prepare("SELECT UUID_EVENT FROM sif_audit_event WHERE REQUEST_ID = ? AND ACTION = 'FISCAL_CORRECTION_CLASSIFIED' ORDER BY ID LIMIT 1");
        $stmt->execute([$request['approval_request_id']]);
        $uuid = $stmt->fetchColumn();
        if ($uuid === false) {
            return null;
        }
        $approved = $this->approval($request + ['classification_event_uuid' => (string) $uuid]);
        $input = $approved['input'];
        $business = array_intersect_key($input, array_flip(['reason', 'subsanation_kind', 'reference', 'detail', 'correction_summary',
            'recipient_identity_review', 'census_review_result', 'census_review_reference', 'census_review_date']));
        $event = $approved['event'];
        $data = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $hashes = new PayloadIdempotencyValidator();
        if ($event['ACTOR_ID'] !== $actor['actor_id'] || $event['ACTOR_ROLE'] !== $actor['fiscal_correction_role']
            || ($data['classification']['policy_version'] ?? null) !== $version
            || $hashes->calculateHash($business) !== $hashes->calculateHash($request['input'])
            || $hashes->calculateHash($data['approval_evidence']) !== $hashes->calculateHash($request['approval_evidence'])
            || !hash_equals($hashes->calculateHash(['uuid_factura' => $request['uuid_factura'], 'input' => $input]),
                $request['expected_proposal_fingerprint'])) {
            throw SifException::conflict('Subsanation approval key reused with a different proposal or actor');
        }
        return ['ok' => true, 'state' => 'APPROVED',
            'decision_event_uuid' => (string) $uuid, 'classification' => $data['classification'], 'idempotency_reused' => true];
    }

    private function approval(array $request): array
    {
        $stmt = $this->db->prepare('SELECT * FROM sif_audit_event WHERE UUID_EVENT = ? LIMIT 1');
        $stmt->execute([$request['classification_event_uuid']]);
        $event = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event) || ($event['ACTION'] ?? '') !== 'FISCAL_CORRECTION_CLASSIFIED'
            || ($event['RESULT'] ?? '') !== 'SUCCEEDED' || ($event['RESOURCE_TYPE'] ?? '') !== 'FACTURA'
            || ($event['RESOURCE_ID'] ?? '') !== $request['uuid_factura']
            || ($event['SOURCE_ENVIRONMENT'] ?? '') !== strtoupper($this->config['env'])
            || !in_array($event['ACTOR_TYPE'] ?? '', ['HUMAN', 'INTERNAL_USER'], true)
            || trim((string) ($event['ACTOR_ID'] ?? '')) === '' || trim((string) ($event['ACTOR_ROLE'] ?? '')) === '') {
            throw SifException::conflict('Subsanation approval does not belong to this invoice/environment');
        }
        try {
            $data = json_decode((string) $event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Subsanation approval evidence is invalid');
        }
        $input = $data['approved_record_input'] ?? null;
        if (($data['classification']['decision'] ?? null) !== 'REGISTER_SUBSANATION'
            || ($data['classification']['record_type'] ?? null) !== 'SUBSANACIO' || !is_array($input)
            || ($input['subsanation_source']['contract'] ?? null) !== 'FROZEN_INVOICE_V1'
            || !is_string($data['request_fingerprint'] ?? null)
            || !hash_equals($data['request_fingerprint'], (new FiscalRecordUc074Fingerprint())->calculate('SUBSANACIO', $input))) {
            throw SifException::conflict('Subsanation approval has no recoverable approved command');
        }
        return ['event' => $event, 'input' => $input, 'evidence' => $data['approval_evidence'] ?? null];
    }

    private function status(array $request, FiscalRecordRepository $records,
        ManualPaymentInvoiceRepository $invoices, FiscalRecordPayloadBuilder $payloads): array
    {
        $approval = $this->approval($request);
        $invoice = $invoices->findByUuid($this->db, $request['uuid_factura']);
        if ($invoice === null) {
            throw SifException::conflict('Subsanation invoice unavailable');
        }
        $input = $approval['input'];
        $input['classification_event_uuid'] = $request['classification_event_uuid'];
        $key = $payloads->idempotencyKey('SUBSANACIO', $invoice,
            ['reason' => $input['reason'], 'subsanation_kind' => $input['subsanation_kind']], $input);
        $requestHash = (new PayloadIdempotencyValidator())->calculateHash([
            'invoice' => $invoice['UUID_FACTURA'], 'type' => 'SUBSANACIO', 'input' => $input,
        ]);
        $result = $records->findQueuedResult($this->db, $key, false, $requestHash, $request['classification_event_uuid']);
        // A separate executor must review authoritative approved facts, never a
        // browser-supplied handoff narrative. Do not expose native fiscal trees.
        $response = ['ok' => true, 'decision_event_uuid' => $request['classification_event_uuid'],
            'state' => $result === null ? 'APPROVED_PENDING_EXECUTION' : 'QUEUED', 'fiscal_record' => $result,
            'approved_review' => [
                'invoice' => ['uuid_factura' => $invoice['UUID_FACTURA'], 'num_visible' => $invoice['NUM_VISIBLE'], 'total' => $invoice['TOTAL']],
                'reason' => $input['reason'], 'subsanation_kind' => $input['subsanation_kind'], 'detail' => $input['detail'] ?? null,
                'approval_evidence' => $approval['evidence'], 'approved_by' => $approval['event']['ACTOR_ID'],
            ]];
        if ($result !== null) {
            $stmt = $this->db->prepare('SELECT STATUS, ATTEMPTS FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ? AND UUID_FACTURA = ?');
            $stmt->execute([$result['queue_idempotency_key'], $invoice['UUID_FACTURA']]);
            $response['delivery'] = $stmt->fetch(\PDO::FETCH_ASSOC);
            $stmt = $this->db->prepare('SELECT ESTAT_AEAT, DATE_SENT FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ?');
            $stmt->execute([$invoice['UUID_FACTURA'], $result['fiscal_order']]);
            $response['aeat'] = $stmt->fetch(\PDO::FETCH_ASSOC);
            $stmt = $this->db->prepare("SELECT UUID_EVENT, ACTOR_ID, ACTOR_ROLE, CORRELATION_ID FROM sif_audit_event WHERE ACTION = 'FISCAL_SUBSANATION_EXECUTED' AND CAUSATION_ID = ? AND RESOURCE_ID = ? ORDER BY ID LIMIT 1");
            $stmt->execute([$request['classification_event_uuid'], $invoice['UUID_FACTURA']]);
            $response['execution_event'] = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($response['delivery'] === false || $response['aeat'] === false || $response['execution_event'] === false) {
                throw SifException::unavailable('Subsanation result requires reconciliation');
            }
            $response['state'] = match ($response['delivery']['STATUS']) {
                'SENT' => 'DELIVERED',
                'REVIEW', 'DEAD_LETTER' => 'REQUIRES_REVIEW',
                default => 'QUEUED',
            };
        }
        return $response;
    }
}
