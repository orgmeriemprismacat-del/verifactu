<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository};

/** Recover an approved UC075 command/status; all mutations use the existing writer. */
final class FiscalCancellationWorkflow
{
    public function __construct(private \PDO $db, private array $config, private array $policy)
    {
        foreach (['approval_roles', 'execution_roles', 'allowed_record_types', 'anulacio_reason_codes'] as $key) {
            $values = $this->policy[$key] ?? [];
            if (!is_array($values)) {
                throw SifException::unavailable('Invalid cancellation policy configuration');
            }
            $this->policy[$key] = array_map(static function ($value): string {
                if (!is_string($value)) throw SifException::unavailable('Invalid cancellation policy configuration');
                return strtoupper(trim($value));
            }, $values);
        }
    }

    public function handle(array $actor, array $request): array
    {
        $request = (new FiscalRecordUc074ApiRequest())->parse($request);
        if ($request['record_type'] !== 'ANULACIO' || !in_array($request['action'], ['get_record', 'execute_record'], true)) {
            throw SifException::validation('Cancellation recovery requires a read or execution action');
        }
        $read = $request['action'] === 'get_record';
        if (!$read && ($this->policy['execution_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-075 execution is disabled');
        }
        // Either configured human role may inspect a durable approval. This
        // read permission never enables execution for an approver-only actor.
        $roles = $read ? array_values(array_unique(array_merge(
            $this->policy['approval_roles'], $this->policy['execution_roles']
        ))) : $this->policy['execution_roles'];
        $actor = (new InternalFiscalRecordExecutionScopeResolver($roles))->resolve($actor);
        $environment = (string) ($this->config['env'] ?? '');
        $version = (string) ($this->config['fiscal_correction']['policy_version'] ?? '');
        if ($environment === '' || (!$read && $version === '')) {
            throw SifException::unavailable('Cancellation policy/environment unavailable');
        }
        $approval = $this->approval($request);
        $records = new FiscalRecordRepository(new HashCalculator());
        $invoices = new ManualPaymentInvoiceRepository();
        $payloads = new FiscalRecordPayloadBuilder();
        if ($read) return $this->status($request, $approval, $records, $invoices, $payloads);

        $input = $approval['input'];
        if (!in_array('ANULACIO', $this->policy['allowed_record_types'], true)
            || !in_array($input['reason'], $this->policy['anulacio_reason_codes'], true)) {
            throw SifException::forbidden('Approved cancellation type/reason is no longer enabled');
        }
        if (isset($request['input']) && !hash_equals(
            (new FiscalRecordUc074Fingerprint())->calculate('ANULACIO', $input),
            (new FiscalRecordUc074Fingerprint())->calculate('ANULACIO', $request['input'])
        )) {
            throw SifException::conflict('Cancellation input differs from its immutable approval');
        }
        $writer = new FiscalRecordService(new TransactionRunner($this->db), $invoices, $records, $payloads,
            new FiscalRecordUc074EvidenceGuard($environment, $version));
        $result = $writer->createApprovedCancellationByUuid($request['uuid_factura'], $input,
            $request['classification_event_uuid'], FiscalRecordUc075ExecutionContext::fromAuthenticatedActor($actor, $environment));
        return $this->status($request, $approval, $records, $invoices, $payloads)
            + ['idempotency_reused' => $result['idempotency_reused']];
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
            throw SifException::conflict('Cancellation approval does not belong to this invoice/environment');
        }
        try {
            $data = json_decode((string) ($event['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Cancellation approval evidence is invalid');
        }
        $classification = $data['classification'] ?? null;
        // Earlier approvals did not persist their command. Preserve the old
        // execution contract only when the supplied complete input proves the
        // exact immutable request fingerprint; never guess it for a read.
        $input = $data['approved_record_input'] ?? ($request['input'] ?? null);
        if (!is_array($classification) || !is_array($input) || array_is_list($input)
            || ($classification['decision'] ?? null) !== 'REGISTER_CANCELLATION'
            || ($classification['source_uc'] ?? null) !== 'UC-74'
            || ($classification['record_type'] ?? null) !== 'ANULACIO'
            || ($classification['record_mode'] ?? null) !== ($input['cancellation_mode'] ?? 'NORMAL')
            || ($classification['reason_code'] ?? null) !== ($input['reason'] ?? null)
            || !is_string($data['request_fingerprint'] ?? null)
            || !hash_equals($data['request_fingerprint'], (new FiscalRecordUc074Fingerprint())->calculate('ANULACIO', $input))) {
            throw SifException::conflict('Cancellation approval has no recoverable approved command');
        }
        // The common UC074 producer can additionally bind its server-owned
        // actor/source. Keep those fields for writer fingerprints, disclose
        // only the public business shape in a continuation response.
        if (array_diff(array_keys($input), ['reason', 'detail', 'reference', 'cancellation_mode',
            'created_by', 'expected_source_fingerprint']) !== []) {
            throw SifException::conflict('Cancellation approval contains unsupported command data');
        }
        $business = array_intersect_key($input, array_flip(['reason', 'detail', 'reference', 'cancellation_mode']));
        (new FiscalRecordUc074ApiRequest())->parse(['action' => 'execute_record', 'record_type' => 'ANULACIO',
            'uuid_factura' => $request['uuid_factura'], 'classification_event_uuid' => $request['classification_event_uuid'],
            'input' => $business]);
        $evidence = $data['approval_evidence'] ?? null;
        if (!is_array($evidence) || array_diff(array_keys($evidence), ['legal_basis', 'business_facts']) !== []) {
            throw SifException::conflict('Cancellation approval human evidence is unavailable');
        }
        foreach (['legal_basis' => 2000, 'business_facts' => 4000] as $key => $limit) {
            if (!is_string($evidence[$key] ?? null) || strlen(trim($evidence[$key])) < 12 || strlen($evidence[$key]) > $limit) {
                throw SifException::conflict('Cancellation approval human evidence is incomplete');
            }
        }
        return ['event' => $event, 'input' => $input, 'evidence' => $evidence];
    }

    private function status(array $request, array $approval, FiscalRecordRepository $records,
        ManualPaymentInvoiceRepository $invoices, FiscalRecordPayloadBuilder $payloads): array
    {
        $invoice = $invoices->findByUuid($this->db, $request['uuid_factura']);
        if ($invoice === null) throw SifException::conflict('Cancellation invoice unavailable');
        $input = $approval['input'];
        $bound = $input + ['classification_event_uuid' => $request['classification_event_uuid']];
        $key = $payloads->idempotencyKey('ANULACIO', $invoice, ['reason' => $input['reason']], $input);
        $hash = (new PayloadIdempotencyValidator())->calculateHash([
            'invoice' => $invoice['UUID_FACTURA'], 'type' => 'ANULACIO', 'input' => $bound,
        ]);
        $result = $records->findQueuedResult($this->db, $key, false, $hash, $request['classification_event_uuid']);
        $response = ['ok' => true, 'decision_event_uuid' => $request['classification_event_uuid'],
            'state' => $result === null ? 'APPROVED_PENDING_EXECUTION' : 'QUEUED', 'fiscal_record' => $result,
            'approved_review' => ['invoice' => ['uuid_factura' => $invoice['UUID_FACTURA'],
                'num_visible' => $invoice['NUM_VISIBLE'], 'total' => $invoice['TOTAL']],
                'reason' => $input['reason'], 'cancellation_mode' => $input['cancellation_mode'] ?? 'NORMAL',
                'detail' => $input['detail'] ?? null, 'approval_evidence' => $approval['evidence'],
                'approved_by' => $approval['event']['ACTOR_ID'],
                'input' => array_intersect_key($input, array_flip(['reason', 'detail', 'reference', 'cancellation_mode']))]];
        if ($result === null) return $response;
        $stmt = $this->db->prepare('SELECT STATUS, ATTEMPTS FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ? AND UUID_FACTURA = ?');
        $stmt->execute([$result['queue_idempotency_key'], $invoice['UUID_FACTURA']]);
        $response['delivery'] = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt = $this->db->prepare('SELECT ESTAT_AEAT, DATE_SENT FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ?');
        $stmt->execute([$invoice['UUID_FACTURA'], $result['fiscal_order']]);
        $response['aeat'] = $stmt->fetch(\PDO::FETCH_ASSOC);
        $response['execution_event'] = (new FiscalCancellationExecutionEvidence())->resolve(
            $this->db, $request['classification_event_uuid'], $result, (string) $this->config['env']);
        if ($response['delivery'] === false || $response['aeat'] === false || $response['execution_event'] === false) {
            throw SifException::unavailable('Cancellation result requires reconciliation');
        }
        $deliveryState = $response['delivery']['STATUS'] ?? null;
        $aeatState = $response['aeat']['ESTAT_AEAT'] ?? null;
        if ($deliveryState === 'SENT' && !in_array($aeatState, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
            throw SifException::unavailable('Cancellation delivery has no terminal AEAT result; reconcile before retry');
        }
        $response['state'] = match ($deliveryState) {
            'SENT' => $aeatState === 'REJECTED' ? 'REQUIRES_REVIEW' : 'DELIVERED',
            'REVIEW', 'DEAD_LETTER' => 'REQUIRES_REVIEW',
            'PENDING', 'RETRY', 'PROCESSING' => 'QUEUED',
            default => throw SifException::unavailable('Cancellation queue state requires reconciliation'),
        };
        return $response;
    }
}
