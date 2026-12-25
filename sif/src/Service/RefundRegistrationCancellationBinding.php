<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only UC027/072 producer proof for UC028. No invoice relation is created
 * here. A fiscal recipient is never an authority for ownership of a credit.
 */
final class RefundRegistrationCancellationBinding
{
    public const SCHEMA = 'UC028-CANCELLATION-BINDING-v1';

    public function __construct(private PDO $db)
    {
        if (!$db->inTransaction()) throw new \LogicException('Cancellation refund binding requires a transaction');
    }

    /** Resolve the target independently of the invoice requested by UC028. */
    public function resolveTransfer(array $movement): array
    {
        self::uuid($movement['UUID_MOVEMENT'] ?? null);
        $row = $this->one('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE', [$movement['UUID_MOVEMENT']]);
        if ($row === null || !self::same($this->movementFacts($row), $this->movementFacts($movement))
            || ($row['MOVEMENT_TYPE'] ?? null) !== 'INTERNAL_TRANSFER') {
            self::reject('Cancellation transfer does not match its locked ledger row');
        }
        $request = self::requestId($row['IDEMPOTENCY_KEY'] ?? null, 'COMPENSATE');
        $context = $this->context($request);
        $expected = $context['effects']['compensation']['movement'] ?? null;
        if (!is_array($expected) || !self::same($expected, $this->movementFacts($row))) {
            self::reject('Cancellation transfer is not the exact approved compensation');
        }
        $target = $this->targetBinding(self::id($context['decision']['target_enrollment_id']));
        $scope = ['source_invoice' => $context['source_invoice'], 'destination_invoice' => $target['uuid_factura'],
            'source_enrollment_id' => $context['source_enrollment_id'],
            'destination_enrollment_id' => self::id($context['decision']['target_enrollment_id'])];
        return $this->result($scope, ['kind' => 'TRANSFER', 'scope' => $scope,
            'movement' => $expected, 'producer' => $context['proof'], 'target_binding' => $target]);
    }

    /** Economic creator only; this does not authorize any economic owner. */
    public function inspectCredit(array $credit): array
    {
        self::uuid($credit['UUID_CREDIT'] ?? null);
        $row = $this->one('SELECT * FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE', [$credit['UUID_CREDIT']]);
        if ($row === null || !self::same($this->creditFacts($row), $this->creditFacts($credit))
            || ($row['HOLDER_TYPE'] ?? null) !== 'BILLING_PARTY' || ($row['SOURCE_TYPE'] ?? null) !== 'CANCELLATION') {
            self::reject('Credit is not the exact canonical cancellation billing record');
        }
        $context = $this->context(self::requestId($row['IDEMPOTENCY_KEY'] ?? null, 'CREDIT'));
        $expected = $context['effects']['credit']['credit'] ?? null;
        if (!is_array($expected) || !self::same($expected, $this->creditFacts($row))) {
            self::reject('Cancellation credit is not the exact approved creation');
        }
        $scope = ['source_invoice' => $context['source_invoice'], 'source_enrollment_id' => $context['source_enrollment_id']];
        return $this->result($scope, ['kind' => 'CREDIT_ORIGIN', 'scope' => $scope,
            'credit' => self::rowProof($expected, ['UUID_CREDIT', 'IDEMPOTENCY_KEY', 'HOLDER_TYPE', 'IMPORT_ORIGINAL',
                'SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA_ORIGEN', 'UUID_FACTURA_RECTIFICATIVA']),
            'movement' => $context['effects']['credit']['movement'], 'producer' => $context['proof']]);
    }

    /** The part comes only from EvidenceVerifier or the immutable UC028 journal. */
    public function resolveCredit(array $credit, array $attestedPart): array
    {
        $origin = $this->inspectCredit($credit);
        $claim = $this->creditClaim($credit['UUID_CREDIT'], $attestedPart);
        $scope = ['source_invoice' => $origin['source_invoice'], 'source_enrollment_id' => $origin['source_enrollment_id'],
            'owner_type' => $claim['owner_type'], 'owner_ref' => $claim['owner_ref']];
        return $this->result($scope, ['kind' => 'CREDIT_ATTESTED_OWNER', 'scope' => $scope,
            'credit_origin' => $origin['evidence'], 'signed_credit_claim_hash' => self::contentHash($claim)]);
    }

    private function context(string $request): array
    {
        $case = $this->one('SELECT * FROM enrollment_cancellation_case WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE', [$request]);
        if ($case === null || ($case['REQUEST_ID'] ?? null) !== $request
            || ($case['CORRELATION_ID'] ?? null) !== 'CANCELLATION|' . $request
            || !in_array($case['STATE'] ?? null, ['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_REVIEW_REQUIRED', 'ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED', 'COMPLETED'], true)
            || !self::token($case['ACTOR_ID'] ?? null, 120) || !self::token($case['REASON_CODE'] ?? null, 80)) {
            self::reject('Cancellation source lacks an approved economic case');
        }
        self::uuid($case['UUID_CASE'] ?? null);
        foreach (['REQUEST_HASH', 'SNAPSHOT_HASH', 'DECISION_HASH'] as $field) self::hashValue($case[$field] ?? null);
        $requestPayload = self::json($case['REQUEST_JSON'] ?? null);
        $snapshot = self::json($case['SNAPSHOT_JSON'] ?? null);
        $storedDecision = self::json($case['DECISION_JSON'] ?? null);
        foreach ($storedDecision as $value) {
            // The producer's normalized decision is flat. Reject corruption
            // before its legacy validator casts an array to a string.
            if (is_array($value) || is_object($value)) self::reject('Cancellation normalized decision contains a non-scalar field');
        }
        $source = self::id($case['ENROLLMENT_ID'] ?? null);
        if (self::id($snapshot['enrollment_id'] ?? null) !== $source
            || ($snapshot['invoice_count'] ?? null) !== 1
            || !is_array($snapshot['fiscal_roots'] ?? null) || !array_is_list($snapshot['fiscal_roots']) || count($snapshot['fiscal_roots']) !== 1
            || !is_array($snapshot['invoices'] ?? null) || !array_is_list($snapshot['invoices']) || count($snapshot['invoices']) > 100
            || ($snapshot['related_invoice_count'] ?? null) !== count($snapshot['invoices'])
            || ($snapshot['fund_attribution_review_required'] ?? null) !== false
            || !in_array($snapshot['fund_source'] ?? null, ['ENROLLMENT_FUND_LEDGER', 'SIF_PAYMENT_ALLOCATION_FALLBACK'], true)
            || self::amount($snapshot['available_funds'] ?? null) === '0.00') {
            self::reject('Cancellation source requires one unambiguous monetary invoice snapshot');
        }
        $root = $snapshot['fiscal_roots'][0];
        if (!is_array($root)) self::reject('Cancellation fiscal root is malformed');
        $original = $root['uuid_factura'] ?? null; self::uuid($original);
        $rootCopies = array_values(array_filter($snapshot['invoices'], static fn ($r) => is_array($r) && ($r['uuid_factura'] ?? null) === $original));
        if (count($rootCopies) !== 1 || !self::same($root, $rootCopies[0]) || ($root['fiscal_role'] ?? null) !== 'ROOT') {
            self::reject('Cancellation root invoice does not match its frozen invoice list');
        }
        $invoice = $this->issuedInvoice($original);
        $grouped=($root['enrollment_attribution']??null)==='GROUPED_UC004_MEMBER';
        if($grouped){
            $members=GroupedUc004Coverage::readAll($this->db,$original,true,true);
            $state=GroupedUc004Coverage::correctionState($this->db,$original,$members,true);
            if(($members[$source]['TOTAL']??null)!==($root['total']??null)
                ||($invoice['TOTAL']??null)!==($root['document_total']??null)
                ||($state['balances'][$source]??null)!==($root['member_fiscal_net']??null))
                self::reject('Grouped cancellation root differs from frozen member evidence');
        }
        if (!in_array($invoice['TIPUS_FACTURA'] ?? null, ['F1', 'F2', 'F3'], true)
            || ($invoice['NUM_VISIBLE'] ?? null) !== ($root['num_visible'] ?? null)
            || (!$grouped&&self::amount($invoice['TOTAL'] ?? null) !== self::amount($root['total'] ?? null))
            || (string) ($invoice['BILLING_NOM_RAO'] ?? '') !== ($root['billing_name'] ?? null)
            || (string) ($invoice['BILLING_NIF_CIF'] ?? '') !== ($root['billing_nif'] ?? null)) {
            self::reject('Cancellation root differs from the immutable issued invoice');
        }
        try { $decision = (new EnrollmentCancellationDecisionValidator())->validate($snapshot, $storedDecision); }
        catch (SifException) { self::reject('Cancellation decision no longer satisfies its canonical validator'); }
        if($grouped){
            $event=$this->one('SELECT * FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE',[$decision['classification_event_uuid']??'']);
            if(!$event)self::reject('Grouped cancellation requires fiscal classification');
            GroupedUc004Coverage::assertApprovedMemberCorrection($this->db,$original,(string)($decision['uuid_rectifying_invoice']??''),$source,$event);
            $proof=$state['history'][$decision['uuid_rectifying_invoice']??'']??null;
            if(($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'||!$proof
                ||($proof['before'][$source]??null)===($proof['after'][$source]??null))
                self::reject('Cancellation refund does not concern this grouped member');
        }
        if (!self::same($decision, $storedDecision) || $decision['requires_review'] !== false
            || !hash_equals($case['DECISION_HASH'], self::producerHash($decision))) {
            self::reject('Cancellation decision hash or normalized content is inconsistent');
        }
        $revisions = $this->rows('SELECT * FROM enrollment_cancellation_case_revision WHERE REQUEST_ID=? ORDER BY REVISION_NO LIMIT 101 FOR UPDATE', [$request]);
        if ($revisions === [] || count($revisions) > 100) self::reject('Cancellation decision revision history is absent or oversized');
        $approved = [];
        foreach ($revisions as $index => $revision) {
            self::uuid($revision['UUID_REVISION'] ?? null); self::hashValue($revision['DECISION_HASH'] ?? null);
            if (($revision['REQUEST_ID'] ?? null) !== $request || (int) ($revision['REVISION_NO'] ?? 0) !== $index + 1
                || ($revision['ACTOR_ID'] ?? null) !== $case['ACTOR_ID']
                || !in_array($revision['REVIEW_REQUIRED'] ?? null, [0, 1, '0', '1'], true)) {
                self::reject('Cancellation decision revision identity is inconsistent');
            }
            if ((int) $revision['REVIEW_REQUIRED'] === 0) $approved[] = $index;
        }
        if ($approved !== [count($revisions) - 1]) self::reject('Cancellation requires exactly one final approved revision');
        $revision = $revisions[count($revisions) - 1];
        $result = self::json($revision['RESULT_JSON'] ?? null);
        $currentResult = self::json($case['RESULT_JSON'] ?? null);
        unset($currentResult['academic'], $currentResult['communication']);
        if (($revision['DECISION_HASH'] ?? null) !== $case['DECISION_HASH'] || ($revision['REVIEW_REASON'] ?? null) !== null
            || !self::same(self::json($revision['DECISION_JSON'] ?? null), $decision) || !self::same($currentResult, $result)
            || ($result['can_apply_academic'] ?? null) !== true || ($result['remaining_enrollment_funds'] ?? null) !== '0.00'
            || !is_array($result['economic'] ?? null) || !is_array($result['fiscal'] ?? null)
            || !array_key_exists('fund_reconciliation', $result)
            || !self::same($result['fiscal'], ['status' => 'RESOLVED', 'action' => $decision['fiscal_action'],
                'classification_event_uuid' => $decision['classification_event_uuid'], 'uuid_rectifying_invoice' => $decision['uuid_rectifying_invoice']])) {
            self::reject('Cancellation approved revision and current economic result differ');
        }
        if ($snapshot['fund_source'] === 'SIF_PAYMENT_ALLOCATION_FALLBACK'
            && (!is_array($result['fund_reconciliation'])
                || self::amount($result['fund_reconciliation']['available_funds'] ?? null) !== $snapshot['available_funds'])) {
            self::reject('Cancellation fallback funds have no exact persisted reconciliation');
        }
        $opId = $result['uuid_operational_event'] ?? null; self::uuid($opId);
        $op = $this->one('SELECT * FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE', [$opId]);
        $economicResult = $result; unset($economicResult['uuid_operational_event']);
        if ($op === null || ($op['UUID_OPERATIONAL_EVENT'] ?? null) !== $opId
            || ($op['OPERATION_TYPE'] ?? null) !== 'ENROLLMENT_CANCELLATION' || ($op['STATUS'] ?? null) !== 'COMPLETED'
            || ($op['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO' || self::id($op['SOURCE_ID'] ?? null) !== $source
            || ($op['UUID_FACTURA'] ?? null) !== $original || ($op['CORRELATION_ID'] ?? null) !== $case['CORRELATION_ID']
            || ($op['ACTOR_ID'] ?? null) !== $case['ACTOR_ID'] || ($op['ACTOR_TYPE'] ?? null) !== 'INTERNAL_USER'
            || ($op['SOURCE_CHANNEL'] ?? null) !== 'INTRANET' || ($op['REASON_CODE'] ?? null) !== $case['REASON_CODE']
            || ($op['FISCAL_IMPACT'] ?? null) !== $decision['fiscal_action'] || ($op['ECONOMIC_IMPACT'] ?? null) !== $decision['economic_action']
            || !self::same(self::snapshot($op, 'BEFORE'), $snapshot)
            || !self::same(self::snapshot($op, 'AFTER'), ['decision' => $decision, 'result' => $economicResult])) {
            self::reject('Cancellation operational evidence does not identify the exact decision and effects');
        }
        $event = $this->one('SELECT * FROM enrollment_cancellation_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE', [$opId]);
        if ($event === null) self::reject('Cancellation economic event is absent');
        self::uuid($event['UUID_CANCELLATION'] ?? null);
        if (($event['UUID_OPERATIONAL_EVENT'] ?? null) !== $opId || self::id($event['ENROLLMENT_ID'] ?? null) !== $source
            || ($event['CANCELLATION_REASON'] ?? null) !== strtoupper(trim($decision['administrative_reason']))
            || ($event['ECONOMIC_DECISION'] ?? null) !== $decision['economic_action']
            || self::amount($event['RETURN_AMOUNT'] ?? null) !== $decision['return_amount']
            || self::amount($event['CREDIT_AMOUNT'] ?? null) !== $decision['credit_amount']
            || ($event['NON_RETURN_REASON'] ?? null) !== $decision['economic_reason']
            || ($event['FISCAL_DECISION'] ?? null) !== $decision['fiscal_action']
            || ($event['UUID_RECTIFYING_INVOICE'] ?? null) !== $decision['uuid_rectifying_invoice']
            || !self::text($event['EFFECTIVE_AT'] ?? null, 40) || ($event['EFFECTIVE_AT'] ?? null) !== ($op['OCCURRED_AT'] ?? null)) {
            self::reject('Cancellation event differs from its approved case');
        }
        $context = ['request_id' => $request, 'correlation_id' => $case['CORRELATION_ID'], 'decision' => $decision,
            'source_invoice' => $original, 'source_enrollment_id' => $source, 'snapshot' => $snapshot, 'root' => $root];
        $effects = $this->effects($context, $result['economic']);
        $refundId = $effects['refund']['payment']['UUID_PAYMENT'] ?? null;
        $creditId = $effects['credit']['credit']['UUID_CREDIT'] ?? null;
        if (($event['UUID_REFUND_PAYMENT'] ?? null) !== $refundId || ($op['UUID_PAYMENT'] ?? null) !== $refundId
            || ($event['UUID_CREDIT'] ?? null) !== $creditId) self::reject('Cancellation event monetary UUIDs are inconsistent');
        $caseFacts = array_intersect_key($case, array_flip(['UUID_CASE', 'REQUEST_ID', 'CORRELATION_ID', 'ENROLLMENT_ID', 'REASON_CODE',
            'ACTOR_ID', 'ACTOR_ROLES', 'REQUEST_HASH', 'SNAPSHOT_HASH', 'DECISION_HASH', 'CREATED_AT']));
        // Later academic and communication progress cannot grant or revoke the
        // frozen monetary proof. Current credit balance/status are also excluded.
        $caseFacts += ['request_content_hash' => self::contentHash($requestPayload), 'snapshot_content_hash' => self::contentHash($snapshot),
            'decision_content_hash' => self::contentHash($decision), 'result_content_hash' => self::contentHash($result)];
        return $context + ['effects' => $effects, 'proof' => ['case' => $caseFacts,
            'revisions' => array_map(static fn ($r) => self::rowProof($r, ['UUID_REVISION', 'REQUEST_ID', 'REVISION_NO', 'DECISION_HASH', 'REVIEW_REQUIRED', 'ACTOR_ID'], ['DECISION_JSON', 'RESULT_JSON']), $revisions),
            'operation' => self::rowProof($op, ['UUID_OPERATIONAL_EVENT', 'OPERATION_TYPE', 'SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA', 'UUID_PAYMENT',
                'CORRELATION_ID', 'REASON_CODE', 'STATUS', 'FISCAL_IMPACT', 'ECONOMIC_IMPACT', 'BEFORE_HASH', 'AFTER_HASH'], ['BEFORE_SNAPSHOT_JSON', 'AFTER_SNAPSHOT_JSON']),
            'event' => self::rowProof($event, ['UUID_CANCELLATION', 'UUID_OPERATIONAL_EVENT', 'ENROLLMENT_ID', 'ECONOMIC_DECISION', 'RETURN_AMOUNT', 'CREDIT_AMOUNT', 'FISCAL_DECISION', 'UUID_REFUND_PAYMENT', 'UUID_CREDIT']),
            'effects_content_hash' => self::contentHash($effects), 'source_invoice' => $this->invoiceFacts($invoice),
            'fiscal' => $this->fiscalProof($original, $decision)]];
    }

    private function effects(array $c, array $economic): array
    {
        $expected = [];
        foreach (['refund' => 'return_amount', 'credit' => 'credit_amount', 'compensation' => 'compensation_amount', 'non_return' => 'non_return_amount'] as $kind => $field) {
            if ($c['decision'][$field] !== '0.00') $expected[] = $kind;
        }
        $actual = array_keys($economic); sort($actual); $sortedExpected = $expected; sort($sortedExpected);
        if ($actual !== $sortedExpected) self::reject('Cancellation result does not materialize exactly its positive economic parts');
        $effects = [];
        foreach ($expected as $kind) {
            $execution = $economic[$kind];
            if (!is_array($execution) || !is_bool($execution['idempotency_reused'] ?? null)) self::reject('Cancellation execution result is malformed');
            $key = 'CANCEL|' . $c['request_id'] . '|' . match ($kind) { 'refund' => 'REFUND', 'credit' => 'CREDIT', 'compensation' => 'COMPENSATE', 'non_return' => 'NON_RETURN' };
            $amount = $c['decision'][match ($kind) { 'refund' => 'return_amount', 'credit' => 'credit_amount', 'compensation' => 'compensation_amount', 'non_return' => 'non_return_amount' }];
            if ($kind === 'credit') {
                self::uuid($execution['uuid_credit'] ?? null);
                $credit = $this->one('SELECT * FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE', [$execution['uuid_credit']]);
                if ($credit === null || ($credit['HOLDER_TYPE'] ?? null) !== 'BILLING_PARTY' || ($credit['HOLDER_ID'] ?? null) !== null
                    || ($credit['HOLDER_NOM_RAO'] ?? null) !== trim((string) ($c['root']['billing_name'] ?? ''))
                    || ($credit['HOLDER_NIF_CIF'] ?? null) !== (trim((string) ($c['root']['billing_nif'] ?? '')) ?: null)
                    || !self::text($credit['HOLDER_NOM_RAO'] ?? null, 255)
                    || ($credit['SOURCE_TYPE'] ?? null) !== 'CANCELLATION' || self::id($credit['SOURCE_ID'] ?? null) !== $c['source_enrollment_id']
                    || ($credit['UUID_FACTURA_ORIGEN'] ?? null) !== $c['source_invoice'] || !empty($credit['UUID_FACTURA_RECTIFICATIVA'])
                    || ($credit['IDEMPOTENCY_KEY'] ?? null) !== $key || self::amount($credit['IMPORT_ORIGINAL'] ?? null) !== $amount
                    || ($execution['ok'] ?? null) !== true || ($execution['estat'] ?? null) !== 'ACTIVE'
                    || ($execution['credit_idempotency_key'] ?? null) !== $key || self::amount($execution['import_disponible'] ?? null) !== $amount) {
                    self::reject('Cancellation credit differs from its immutable creation evidence');
                }
                $fundKey = 'FUND|CREDIT_CREATE|' . hash('sha256', $key) . '|INSC:' . $c['source_enrollment_id'];
                $fund = $this->effectMovement($fundKey, 'CREDIT_CREATE', $amount, $c);
                if (($fund['UUID_CREDIT'] ?? null) !== $credit['UUID_CREDIT'] || !empty($fund['UUID_PAYMENT'])
                    || ($fund['UUID_FACTURA'] ?? null) !== $c['source_invoice'] || ($fund['ID_INSC_DESTI'] ?? null) !== null) self::reject('Cancellation credit creation exit differs');
                $effects[$kind] = ['credit' => $this->creditFacts($credit), 'movement' => $this->movementFacts($fund)];
            } elseif ($kind === 'refund') {
                self::uuid($execution['uuid_payment'] ?? null);
                $payment = $this->one('SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE', [$execution['uuid_payment']]);
                if ($payment === null || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'REFUND' || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
                    || ($payment['METODE'] ?? null) !== $c['decision']['refund_method']
                    || self::amount($payment['IMPORT'] ?? null) !== $amount
                    || ($payment['REFERENCIA_BANCARIA'] ?? null) !== $c['decision']['refund_reference']
                    || !is_string($payment['DATA_MOVIMENT'] ?? null)
                    || preg_match('/^' . preg_quote($c['decision']['refund_movement_date'], '/') . '(?:\.0{1,6})?$/D', $payment['DATA_MOVIMENT']) !== 1
                    || ($execution['ok'] ?? null) !== true
                    || ($execution['payment_idempotency_key'] ?? null) !== $key || ($execution['uuid_factura'] ?? null) !== $c['source_invoice']) {
                    self::reject('Cancellation partial refund differs from its confirmed receipt');
                }
                $allocations = $this->rows('SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE', [$payment['UUID_PAYMENT']]);
                if (count($allocations) !== 1 || ($allocations[0]['UUID_PAYMENT'] ?? null) !== $payment['UUID_PAYMENT']
                    || ($allocations[0]['UUID_FACTURA'] ?? null) !== $c['source_invoice']
                    || ($allocations[0]['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_REFUND'
                    || self::amount($allocations[0]['IMPORT_ASSIGNAT'] ?? null) !== $amount) self::reject('Cancellation partial refund allocation differs');
                $fundKey = 'FUND|REFUND_EXIT|' . hash('sha256', $key) . '|INSC:' . $c['source_enrollment_id'];
                $fund = $this->effectMovement($fundKey, 'REFUND_EXIT', $amount, $c);
                if (($fund['UUID_PAYMENT'] ?? null) !== $payment['UUID_PAYMENT'] || !empty($fund['UUID_CREDIT'])
                    || ($fund['UUID_FACTURA'] ?? null) !== $c['source_invoice'] || ($fund['ID_INSC_DESTI'] ?? null) !== null) self::reject('Cancellation partial refund exit differs');
                $effects[$kind] = ['payment' => self::rowProof($payment, ['UUID_PAYMENT', 'IDEMPOTENCY_KEY', 'TIPUS_MOVIMENT', 'ESTAT', 'IMPORT']),
                    'allocations' => $allocations, 'movement' => $this->movementFacts($fund)];
            } else {
                $type = $kind === 'compensation' ? 'INTERNAL_TRANSFER' : 'NON_RETURN_EXIT';
                $fund = $this->effectMovement($key, $type, $amount, $c);
                $target = $kind === 'compensation' ? self::id($c['decision']['target_enrollment_id']) : null;
                if (!empty($fund['UUID_PAYMENT']) || !empty($fund['UUID_CREDIT']) || !empty($fund['UUID_FACTURA'])
                    || ($target === null ? ($fund['ID_INSC_DESTI'] ?? null) !== null : self::id($fund['ID_INSC_DESTI'] ?? null) !== $target)
                    || ($execution['uuid_movement'] ?? null) !== $fund['UUID_MOVEMENT'] || ($execution['movement_type'] ?? null) !== $type
                    || self::id($execution['id_insc_origin'] ?? null) !== $c['source_enrollment_id']
                    || ($execution['id_insc_destination'] ?? null) !== $target
                    || self::amount($execution['amount'] ?? null) !== $amount) self::reject('Cancellation ledger execution differs from its approved decision');
                $effects[$kind] = ['movement' => $this->movementFacts($fund)];
            }
        }
        return $effects;
    }

    private function effectMovement(string $key, string $type, string $amount, array $context): array
    {
        $row = $this->one('SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE', [$key]);
        if ($row === null || ($row['IDEMPOTENCY_KEY'] ?? null) !== $key || ($row['MOVEMENT_TYPE'] ?? null) !== $type
            || self::id($row['ID_INSC_ORIGEN'] ?? null) !== $context['source_enrollment_id'] || (int) ($row['ORDRE'] ?? 0) !== 1
            || ($row['CURRENCY'] ?? null) !== 'EUR' || self::amount($row['IMPORT'] ?? null) !== $amount
            || ($row['CORRELATION_ID'] ?? null) !== $context['correlation_id'] || !empty($row['REVERSES_UUID_MOVEMENT'])
            || !empty($row['SOURCE_UUID_FACTURA']) || !empty($row['DESTINATION_UUID_FACTURA'])) self::reject('Cancellation canonical movement identity is inconsistent');
        self::uuid($row['UUID_MOVEMENT'] ?? null);
        self::id($row['ID'] ?? null);
        if ($this->rows("SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? LIMIT 2 FOR UPDATE", [$row['UUID_MOVEMENT']]) !== []) {
            self::reject('Cancellation monetary creation has been reversed');
        }
        return $row;
    }

    private function fiscalProof(string $original, array $decision): array
    {
        self::uuid($decision['classification_event_uuid'] ?? null);
        $event = $this->one('SELECT * FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE', [$decision['classification_event_uuid']]);
        if ($event === null || ($event['UUID_EVENT'] ?? null) !== $decision['classification_event_uuid']) self::reject('Cancellation fiscal classification is absent');
        $proof = ['classification' => self::rowProof($event, ['UUID_EVENT', 'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID', 'REASON_CODE'], ['CHANGESET_JSON'])];
        if ($decision['fiscal_action'] === 'NO_FISCAL_EFFECT') {
            (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($event, $original);
        } elseif ($decision['fiscal_action'] === 'RECTIFICATION_COMPLETED') {
            self::uuid($decision['uuid_rectifying_invoice'] ?? null);
            $relation = $this->one('SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE', [$decision['uuid_rectifying_invoice'], $original]);
            if ($relation === null) self::reject('Cancellation rectification has no exact original-invoice relation');
            $rectification = $this->issuedInvoice($decision['uuid_rectifying_invoice']);
            (new CancellationRectificationEvidenceGuard())->assertApproved($event, $original, $rectification, (string) ($relation['MODE_RECTIFICACIO'] ?? ''));
            $proof += ['rectification_relation' => $relation, 'rectification_invoice' => $this->invoiceFacts($rectification)];
        } else self::reject('Cancellation fiscal decision is unresolved');
        return $proof;
    }

    private function targetBinding(int $target): array
    {
        $relations = $this->rows("SELECT fr.ID, fr.UUID_FACTURA, fr.ID_FACTURA_LINIA, fr.RELATION_TYPE,
            fl.UUID_FACTURA AS LINE_UUID_FACTURA, fl.TOTAL AS LINE_TOTAL
            FROM fact_rels fr LEFT JOIN factura_linia fl ON fl.ID=fr.ID_FACTURA_LINIA
            WHERE fr.SOURCE_TYPE='INSCRIPCIO' AND fr.SOURCE_ID=? ORDER BY fr.ID LIMIT 101 FOR UPDATE", [$target]);
        $direct = $this->rows("SELECT ID, UUID_FACTURA, ORDRE, TOTAL FROM factura_linia
            WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY ID LIMIT 101 FOR UPDATE", [$target]);
        if (count($relations) > 100 || count($direct) > 100) self::reject('Cancellation target invoice binding exceeds bounded review');
        $candidates = []; $invoices = [];
        foreach (array_merge(array_map(static fn ($r) => ['kind' => 'RELATION', 'row' => $r], $relations),
            array_map(static fn ($r) => ['kind' => 'DIRECT_LINE', 'row' => $r], $direct)) as $binding) {
            $r = $binding['row']; $uuid = $r['UUID_FACTURA'] ?? null; self::uuid($uuid);
            if ($binding['kind'] === 'RELATION'
                && (empty($r['ID_FACTURA_LINIA']) || ($r['LINE_UUID_FACTURA'] ?? null) !== $uuid || !self::text($r['RELATION_TYPE'] ?? null, 80))) {
                self::reject('Cancellation target has an orphan or contradictory invoice relation');
            }
            $invoices[$uuid] ??= $this->one('SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE', [$uuid]);
            $invoice = $invoices[$uuid];
            if ($invoice === null) self::reject('Cancellation target refers to a missing invoice');
            if (!in_array($invoice['TIPUS_FACTURA'] ?? null, ['F1', 'F2', 'F3'], true)) continue;
            if (!in_array($invoice['ESTAT_FACTURA'] ?? null, ['ISSUED', 'RECTIFIED'], true)) continue;
            if (!self::text($invoice['NUM_VISIBLE'] ?? null, 120) || !self::text($invoice['DATA_EMISSIO'] ?? null, 40)) self::reject('Cancellation target invoice has no issued identity');
            $candidates[$uuid][] = $binding;
        }
        if (count($candidates) !== 1) self::reject('Cancellation compensation target has no unique issued invoice binding; explicit binding evidence is required');
        $uuid = array_key_first($candidates);
        return ['kind' => 'EXISTING_CANONICAL_BINDING', 'target_enrollment_id' => $target, 'uuid_factura' => $uuid,
            'invoice' => $this->invoiceFacts($invoices[$uuid]), 'bindings' => $candidates[$uuid]];
    }

    private function creditClaim(string $uuid, array $part): array
    {
        $claims = [];
        if (($part['uuid_credit'] ?? null) === $uuid) $claims[] = ['uuid_credit' => $uuid] + array_intersect_key($part, array_flip([
            'owner_type', 'owner_ref', 'ownership_basis', 'ownership_evidence_ref', 'consent_evidence_ref']));
        $bindings = $part['credit_ownership_bindings'] ?? [];
        if (!is_array($bindings) || !array_is_list($bindings) || count($bindings) > 50) self::reject('Signed credit ownership bindings are malformed');
        foreach ($bindings as $binding) {
            if (!is_array($binding)) self::reject('Signed credit ownership binding is malformed');
            if (($binding['uuid_credit'] ?? null) === $uuid) $claims[] = $binding;
        }
        if (count($claims) !== 1) self::reject('A unique signed ownership proof for this credit UUID is required');
        $claim = $claims[0]; $expected = ['uuid_credit', 'owner_type', 'owner_ref', 'ownership_basis', 'ownership_evidence_ref', 'consent_evidence_ref'];
        if (array_diff(array_keys($claim), $expected) !== [] || array_diff($expected, array_keys($claim)) !== []
            || !in_array($claim['owner_type'], ['PERSON', 'ENTITY'], true) || $claim['owner_type'] !== ($part['owner_type'] ?? null)
            || $claim['owner_ref'] !== ($part['owner_ref'] ?? null) || !self::text($claim['owner_ref'], 120)
            || !self::text($claim['ownership_evidence_ref'], 160) || !in_array($claim['ownership_basis'], ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
            || ($claim['ownership_basis'] !== 'DIRECT' && !self::text($claim['consent_evidence_ref'], 160))
            || ($claim['consent_evidence_ref'] !== null && !self::text($claim['consent_evidence_ref'], 160))) self::reject('Credit ownership proof does not match the signed economic identity');
        return $claim;
    }

    private function issuedInvoice(string $uuid): array
    {
        $row = $this->one('SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE', [$uuid]);
        if ($row === null || ($row['UUID_FACTURA'] ?? null) !== $uuid || !in_array($row['ESTAT_FACTURA'] ?? null, ['ISSUED', 'RECTIFIED'], true)
            || !self::text($row['NUM_VISIBLE'] ?? null, 120) || !self::text($row['DATA_EMISSIO'] ?? null, 40)) self::reject('Cancellation scope requires an issued immutable invoice');
        return $row;
    }
    private function result(array $scope, array $evidence): array
    {
        $evidence = ['schema' => self::SCHEMA] + $evidence;
        return $scope + ['binding_hash' => self::contentHash($evidence), 'evidence' => $evidence];
    }
    private function movementFacts(array $r): array
    {
        return array_intersect_key($r, array_flip(['ID', 'UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE', 'UUID_PAYMENT', 'UUID_CREDIT',
            'UUID_FACTURA', 'ID_INSC_ORIGEN', 'ID_INSC_DESTI', 'IMPORT', 'CURRENCY', 'CORRELATION_ID', 'SOURCE_UUID_FACTURA', 'DESTINATION_UUID_FACTURA', 'REVERSES_UUID_MOVEMENT']));
    }
    private function creditFacts(array $r): array
    {
        return array_intersect_key($r, array_flip(['UUID_CREDIT', 'IDEMPOTENCY_KEY', 'IDEMPOTENCY_PAYLOAD_HASH', 'HOLDER_TYPE', 'HOLDER_ID',
            'HOLDER_NIF_CIF', 'HOLDER_NOM_RAO', 'IMPORT_ORIGINAL', 'SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA_ORIGEN', 'UUID_FACTURA_RECTIFICATIVA']));
    }
    private function invoiceFacts(array $r): array
    {
        return self::rowProof(array_intersect_key($r, array_flip(['UUID_FACTURA', 'NUM_VISIBLE', 'DATA_EMISSIO', 'TIPUS_SERIE', 'TIPUS_FACTURA', 'TOTAL', 'BILLING_NOM_RAO', 'BILLING_NIF_CIF'])),
            ['UUID_FACTURA', 'NUM_VISIBLE', 'DATA_EMISSIO', 'TIPUS_SERIE', 'TIPUS_FACTURA', 'TOTAL']);
    }
    private function rows(string $sql, array $p): array { return RefundRegistrationSql::rows($this->db, $sql, $p); }
    private function one(string $sql, array $p): ?array { return RefundRegistrationSql::one($this->db, $sql, $p); }
    private static function requestId(mixed $key, string $suffix): string
    {
        if (!is_string($key) || !preg_match('/^CANCEL\|([A-Za-z0-9._:@-]{1,120})\|' . $suffix . '$/D', $key, $m)) self::reject('Source does not have an exact canonical cancellation identity');
        return $m[1];
    }
    private static function uuid(mixed $v): void
    {
        if (!is_string($v) || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $v)) self::reject('Cancellation proof UUID is invalid');
    }
    private static function id(mixed $v): int
    {
        if ((!is_int($v) && !is_string($v)) || !preg_match('/^[1-9][0-9]*$/D', (string) $v) || filter_var($v, FILTER_VALIDATE_INT) === false) self::reject('Cancellation proof enrollment identity is invalid');
        return (int) $v;
    }
    private static function amount(mixed $v): string
    {
        if (!is_string($v) || !preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $v)) self::reject('Cancellation proof amount is invalid');
        return $v;
    }
    private static function token(mixed $v, int $max): bool { return is_string($v) && strlen($v) <= $max && preg_match('/^[A-Za-z0-9._:@-]+$/D', $v) === 1; }
    private static function text(mixed $v, int $max): bool { return is_string($v) && $v !== '' && mb_strlen($v, 'UTF-8') <= $max && preg_match('/[\x00-\x1f\x7f]/u', $v) === 0; }
    private static function hashValue(mixed $v): void { if (!is_string($v) || !preg_match('/^[a-f0-9]{64}$/D', $v)) self::reject('Cancellation legacy hash metadata is invalid'); }
    private static function json(mixed $v): array
    {
        if (!is_string($v) || strlen($v) > 1048576) self::reject('Cancellation proof JSON is missing or oversized');
        try { $d = json_decode($v, true, 64, JSON_THROW_ON_ERROR); } catch (\Throwable) { self::reject('Cancellation proof JSON is malformed'); }
        if (!is_array($d) || array_is_list($d)) self::reject('Cancellation proof requires a JSON object');
        return $d;
    }
    private static function snapshot(array $r, string $side): array
    {
        // MySQL JSON normalizes keys and whitespace. Revalidate content against
        // the other persisted copies, retaining the old byte hash as metadata.
        self::hashValue($r[$side . '_HASH'] ?? null);
        return self::json($r[$side . '_SNAPSHOT_JSON'] ?? null);
    }
    private static function producerHash(array $v): string { return hash('sha256', json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)); }
    private static function contentHash(array $v): string { return hash('sha256', RefundRegistrationEvidenceVerifier::canonicalJson($v)); }
    private static function same(mixed $a, mixed $b): bool { return is_array($a) && is_array($b) && hash_equals(RefundRegistrationEvidenceVerifier::canonicalJson($a), RefundRegistrationEvidenceVerifier::canonicalJson($b)); }
    private static function rowProof(array $row, array $fields, array $jsonFields = []): array
    {
        $proof = array_intersect_key($row, array_flip($fields));
        foreach ($jsonFields as $field) { $row[$field] = self::json($row[$field] ?? null); $proof[strtolower($field) . '_content_hash'] = self::contentHash($row[$field]); }
        return $proof + ['content_hash' => self::contentHash($row)];
    }
    private static function reject(string $message): never { throw SifException::conflict($message); }
}
