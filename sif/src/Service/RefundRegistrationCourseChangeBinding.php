<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only UC071 proof adapter for UC028. It never repairs a producer, changes
 * a ledger row or treats the fiscal recipient as the owner of money.
 */
final class RefundRegistrationCourseChangeBinding
{
    public const SCHEMA = 'UC028-UC071-BINDING-v1';

    public function __construct(private PDO $db)
    {
        if (!$db->inTransaction()) throw new \LogicException('Course-change refund binding requires a transaction');
    }

    /** Scopes derive only from persisted producer identities, never from a requested invoice. */
    public function resolveTransfer(array $movement): array
    {
        $row = $this->lockedMovement($movement);
        if ($row['MOVEMENT_TYPE'] !== 'INTERNAL_TRANSFER'
            || !empty($row['UUID_PAYMENT']) || !empty($row['UUID_CREDIT']) || !empty($row['UUID_FACTURA'])
            || !empty($row['SOURCE_UUID_FACTURA']) || !empty($row['DESTINATION_UUID_FACTURA'])) {
            self::reject('Only an unscoped canonical course-change transfer can use this binding');
        }
        $id = self::eventId($row['IDEMPOTENCY_KEY'] ?? null, 'REALLOCATE');
        $context = $this->context($id, 'REALLOCATE_COLLECTED_FUNDS');
        $event = $context['event']; $execution = $context['execution'];
        if ((int) $row['ID_INSC_ORIGEN'] !== $context['source_enrollment_id']
            || (int) $row['ID_INSC_DESTI'] !== $context['destination_enrollment_id']
            || $row['CORRELATION_ID'] !== $event['CORRELATION_ID']
            || (int) $row['ORDRE'] !== 1 || $row['CURRENCY'] !== 'EUR'
            || self::amount($row['IMPORT']) !== self::amount($context['economic']['AMOUNT'])
            || ($execution['uuid_movement'] ?? null) !== $row['UUID_MOVEMENT']
            || (int) ($execution['id_insc_origin'] ?? 0) !== $context['source_enrollment_id']
            || (int) ($execution['id_insc_destination'] ?? 0) !== $context['destination_enrollment_id']
            || self::amount($execution['amount'] ?? null) !== self::amount($row['IMPORT'])
            || !is_bool($execution['idempotency_reused'] ?? null)) {
            self::reject('Course-change transfer differs from its committed execution');
        }
        $destination = $context['replacement_invoice'];
        $targetBinding = null;
        if ($destination === null) {
            $destination = $context['source_invoice'];
            $targetBinding = $this->retainedInvoiceBinding($context);
            $targetBinding['existing_binding'] = $this->existingTargetBinding($context, $destination);
        }
        $scope = ['source_invoice' => $context['source_invoice'], 'destination_invoice' => $destination,
            'source_enrollment_id' => $context['source_enrollment_id'],
            'destination_enrollment_id' => $context['destination_enrollment_id']];
        return $this->result($scope, ['kind' => 'TRANSFER', 'scope' => $scope,
            'movement' => $this->movementFacts($row), 'producer' => $context['proof'], 'target_binding' => $targetBinding]);
    }

    /** Economic origin only. This method does NOT authorize a beneficiary or owner. */
    public function inspectCredit(array $credit): array
    {
        self::uuid($credit['UUID_CREDIT'] ?? null);
        $row = $this->one('SELECT * FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE', [$credit['UUID_CREDIT']]);
        if ($row === null || $this->creditFacts($row) !== $this->creditFacts($credit)
            || ($row['HOLDER_TYPE'] ?? null) !== 'BILLING_PARTY'
            || ($row['SOURCE_TYPE'] ?? null) !== 'COURSE_CHANGE') {
            self::reject('Credit is not the exact canonical course-change billing record');
        }
        $id = self::eventId($row['IDEMPOTENCY_KEY'] ?? null, 'CREDIT_EXCESS');
        $context = $this->context($id, 'CREATE_CREDIT_EXCESS');
        $preview = $context['preview']; $execution = $context['execution'];
        $invoice = $preview['invoice'];
        $holder = is_array($preview['holder'] ?? null) ? $preview['holder'] : [];
        $name = trim((string) ($invoice['billing_name'] ?? $holder['name'] ?? ''));
        $nif = trim((string) ($invoice['billing_nif'] ?? $holder['nif_cif'] ?? ''));
        // Integrity of the old producer's fiscal label; neither value is used
        // to infer the economic owner supplied by the independent attestation.
        if ($name === '' || $nif === '' || ($row['HOLDER_ID'] ?? null) !== null
            || ($row['HOLDER_NOM_RAO'] ?? null) !== $name || ($row['HOLDER_NIF_CIF'] ?? null) !== $nif
            || (int) ($row['SOURCE_ID'] ?? 0) !== $context['source_enrollment_id']
            || ($row['UUID_FACTURA_ORIGEN'] ?? null) !== $context['source_invoice']
            || !empty($row['UUID_FACTURA_RECTIFICATIVA'])
            || self::amount($row['IMPORT_ORIGINAL'] ?? null) !== self::amount($context['economic']['AMOUNT'])
            || ($execution['uuid_credit'] ?? null) !== $row['UUID_CREDIT']
            || ($execution['credit_idempotency_key'] ?? null) !== $row['IDEMPOTENCY_KEY']
            || ($execution['ok'] ?? null) !== true || ($execution['estat'] ?? null) !== 'ACTIVE'
            || !is_bool($execution['idempotency_reused'] ?? null)
            || self::amount($execution['import_disponible'] ?? null) !== self::amount($row['IMPORT_ORIGINAL'])) {
            self::reject('Course-change credit differs from its immutable creation evidence');
        }
        $key = 'FUND|CREDIT_CREATE|' . hash('sha256', $row['IDEMPOTENCY_KEY']) . '|INSC:' . $context['source_enrollment_id'];
        $fund = $this->one('SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE', [$key]);
        if ($fund === null || $fund['MOVEMENT_TYPE'] !== 'CREDIT_CREATE'
            || $fund['UUID_CREDIT'] !== $row['UUID_CREDIT'] || !empty($fund['UUID_PAYMENT'])
            || $fund['UUID_FACTURA'] !== $context['source_invoice']
            || (int) $fund['ID_INSC_ORIGEN'] !== $context['source_enrollment_id'] || $fund['ID_INSC_DESTI'] !== null
            || (int) $fund['ORDRE'] !== 1 || $fund['CURRENCY'] !== 'EUR'
            || $fund['CORRELATION_ID'] !== $context['event']['CORRELATION_ID']
            || self::amount($fund['IMPORT']) !== self::amount($row['IMPORT_ORIGINAL'])) {
            self::reject('Course-change credit has no exact canonical creation exit');
        }
        $this->notReversed($fund['UUID_MOVEMENT']);
        $scope = ['source_invoice' => $context['source_invoice'], 'source_enrollment_id' => $context['source_enrollment_id']];
        return $this->result($scope, ['kind' => 'CREDIT_ORIGIN', 'scope' => $scope,
            'credit' => self::rowProof($this->creditFacts($row), ['UUID_CREDIT', 'IDEMPOTENCY_KEY', 'HOLDER_TYPE',
                'IMPORT_ORIGINAL', 'SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA_ORIGEN', 'UUID_FACTURA_RECTIFICATIVA']),
            'movement' => $this->movementFacts($fund), 'producer' => $context['proof']]);
    }

    /**
     * The part must come from EvidenceVerifier, or the immutable completed
     * UC028 journal. There is no browser/raw-input entry point to this adapter.
     */
    public function resolveCredit(array $credit, array $attestedPart): array
    {
        $origin = $this->inspectCredit($credit);
        $claim = $this->creditClaim($credit['UUID_CREDIT'], $attestedPart);
        $scope = ['source_invoice' => $origin['source_invoice'], 'source_enrollment_id' => $origin['source_enrollment_id'],
            'owner_type' => $claim['owner_type'], 'owner_ref' => $claim['owner_ref']];
        return $this->result($scope, ['kind' => 'CREDIT_ATTESTED_OWNER', 'scope' => $scope,
            'credit_origin' => $origin['evidence'], 'signed_credit_claim_hash' => self::contentHash($claim)]);
    }

    private function creditClaim(string $uuid, array $part): array
    {
        $claims = [];
        if (($part['uuid_credit'] ?? null) === $uuid) {
            $claims[] = ['uuid_credit' => $uuid] + array_intersect_key($part, array_flip([
                'owner_type', 'owner_ref', 'ownership_basis', 'ownership_evidence_ref', 'consent_evidence_ref']));
        }
        $bindings = $part['credit_ownership_bindings'] ?? [];
        if (!is_array($bindings) || !array_is_list($bindings) || count($bindings) > 50) self::reject('Signed credit ownership bindings are malformed');
        foreach ($bindings as $binding) {
            if (!is_array($binding)) self::reject('Signed credit ownership binding is malformed');
            if (($binding['uuid_credit'] ?? null) === $uuid) $claims[] = $binding;
        }
        if (count($claims) !== 1) self::reject('A unique signed ownership proof for this credit UUID is required');
        $claim = $claims[0];
        $expected = ['uuid_credit', 'owner_type', 'owner_ref', 'ownership_basis', 'ownership_evidence_ref', 'consent_evidence_ref'];
        if (array_diff(array_keys($claim), $expected) !== [] || array_diff($expected, array_keys($claim)) !== []
            || !in_array($claim['owner_type'], ['PERSON', 'ENTITY'], true)
            || $claim['owner_type'] !== ($part['owner_type'] ?? null) || $claim['owner_ref'] !== ($part['owner_ref'] ?? null)
            || !self::text($claim['owner_ref'], 120) || !self::text($claim['ownership_evidence_ref'], 160)
            || !in_array($claim['ownership_basis'], ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
            || ($claim['ownership_basis'] !== 'DIRECT' && !self::text($claim['consent_evidence_ref'], 160))
            || ($claim['consent_evidence_ref'] !== null && !self::text($claim['consent_evidence_ref'], 160))) {
            self::reject('Credit ownership proof does not match the signed economic identity');
        }
        return $claim;
    }

    private function context(string $id, string $type): array
    {
        $event = $this->one('SELECT * FROM course_change_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE', [$id]);
        if ($event === null || ($event['UUID_EVENT'] ?? null) !== $id
            || !in_array($event['STATUS'] ?? null, ['ACADEMIC_PENDING', 'COMMUNICATION_PENDING', 'COMPLETED'], true)
            || !self::text($event['ACTOR_ID'] ?? null, 120) || !self::text($event['CORRELATION_ID'] ?? null, 120)
            || !self::text($event['IDEMPOTENCY_KEY'] ?? null, 160)
            || !is_string($event['PREVIEW_FINGERPRINT'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $event['PREVIEW_FINGERPRINT'])) {
            self::reject('Course-change source has no completed immutable economic context');
        }
        $source = self::id($event['SOURCE_ENROLLMENT_ID'] ?? null);
        $target = self::id($event['TARGET_ENROLLMENT_ID'] ?? null);
        if ($source === $target) self::reject('Course-change origin and target are identical');
        $preview = self::json($event['PREVIEW_JSON'] ?? null);
        $decision = self::json($event['DECISION_JSON'] ?? null);
        $original = $preview['invoice']['uuid_factura'] ?? null; self::uuid($original);
        if (($preview['invoice_resolution'] ?? null) !== 'ONE' || ($preview['can_confirm'] ?? null) !== true
            || !is_array($preview['invoices'] ?? null) || !array_is_list($preview['invoices']) || count($preview['invoices']) !== 1
            || ($preview['invoices'][0]['uuid_factura'] ?? $preview['invoices'][0]['UUID_FACTURA'] ?? null) !== $original
            || ($preview['source_funds']['confirmed'] ?? null) !== true
            || self::id($preview['source_enrollment_id'] ?? null) !== $source
            || ($preview['source_course'] ?? null) !== ($event['SOURCE_COURSE'] ?? null)
            || ($preview['target_course'] ?? null) !== ($event['TARGET_COURSE'] ?? null)
            || ($decision['fiscal_action'] ?? null) !== ($event['FISCAL_ACTION'] ?? null)
            || ($decision['economic_plan']['action'] ?? null) !== ($event['ECONOMIC_ACTION'] ?? null)
            || !is_array($decision['economic_plan']['movements'] ?? null) || !array_is_list($decision['economic_plan']['movements'])) {
            self::reject('Course-change snapshot or decision is inconsistent');
        }
        $phases = $this->rows('SELECT * FROM course_change_phase_event WHERE UUID_EVENT=? ORDER BY ID LIMIT 101 FOR UPDATE', [$id]);
        if (count($phases) > 100) self::reject('Course-change phase history exceeds the bounded review contract');
        $confirmation = self::phase($phases, 'CONFIRMATION', 'SUCCEEDED');
        $confirmationData = self::json($confirmation['DETAILS_JSON'] ?? null);
        if (($confirmationData['preview_fingerprint'] ?? null) !== $event['PREVIEW_FINGERPRINT']
            || ($confirmation['ACTOR_ID'] ?? null) !== $event['ACTOR_ID']) self::reject('Course-change confirmation is inconsistent');
        $committed = self::phase($phases, 'EVENT', 'COMMITTED');
        if ((self::json($committed['DETAILS_JSON'] ?? null)['parent_uuid_event'] ?? null) !== ($event['PARENT_UUID_EVENT'] ?? null)) {
            self::reject('Course-change parent identity is inconsistent');
        }
        $economic = $this->rows('SELECT * FROM course_change_economic_movement WHERE UUID_EVENT=? ORDER BY UUID_MOVEMENT LIMIT 51 FOR UPDATE', [$id]);
        if (count($economic) > 50 || $economic === []) self::reject('Course-change economic plan is missing or oversized');
        if (count($economic) !== count($decision['economic_plan']['movements'])) self::reject('Course-change economic plan cardinality changed');
        foreach ($decision['economic_plan']['movements'] as $index => $plannedPart) {
            $plannedKey = $event['IDEMPOTENCY_KEY'] . '|ECONOMIC|' . ($index + 1);
            $found = array_values(array_filter($economic, static fn ($r) => ($r['IDEMPOTENCY_KEY'] ?? null) === $plannedKey));
            if (count($found) !== 1 || !is_array($plannedPart) || ($found[0]['STATUS'] ?? null) !== 'COMMITTED'
                || ($found[0]['UUID_EVENT'] ?? null) !== $id || ($found[0]['MOVEMENT_TYPE'] ?? null) !== ($plannedPart['type'] ?? null)
                || self::amount($found[0]['AMOUNT'] ?? null) !== self::amount($plannedPart['amount'] ?? null)) {
                self::reject('Course-change economics do not exactly preserve the committed plan');
            }
        }
        $matches = array_values(array_filter($economic, static fn ($row) => ($row['MOVEMENT_TYPE'] ?? null) === $type));
        if (count($matches) !== 1) self::reject('Course-change source execution is missing or ambiguous');
        $movement = $matches[0]; self::uuid($movement['UUID_MOVEMENT'] ?? null);
        $planned = array_values(array_filter($decision['economic_plan']['movements'], static fn ($row) => is_array($row) && ($row['type'] ?? null) === $type));
        if (count($planned) !== 1 || self::amount($planned[0]['amount'] ?? null) !== self::amount($movement['AMOUNT'] ?? null)
            || ($movement['UUID_EVENT'] ?? null) !== $id) self::reject('Course-change execution differs from the frozen plan');
        $planIndex = null;
        foreach ($decision['economic_plan']['movements'] as $index => $planPart) if (($planPart['type'] ?? null) === $type) $planIndex = $index + 1;
        if ($movement['IDEMPOTENCY_KEY'] !== $event['IDEMPOTENCY_KEY'] . '|ECONOMIC|' . $planIndex) self::reject('Course-change movement key does not belong to the confirmed plan');
        $details = self::json($movement['DETAILS_JSON'] ?? null);
        if (($details['type'] ?? null) !== $type || self::amount($details['amount'] ?? null) !== self::amount($movement['AMOUNT'])
            || !is_array($details['execution'] ?? null)) self::reject('Course-change execution snapshot is incomplete');
        $execution = $details['execution'];
        $phase = self::phase($phases, 'ECONOMIC', 'COMPLETED');
        $phaseData = self::json($phase['DETAILS_JSON'] ?? null);
        if (self::id($phaseData['target_enrollment_id'] ?? null) !== $target
            || ($phaseData['remaining_source_funds'] ?? null) !== '0.00'
            || !self::same($phaseData['executions'][$type] ?? null, $execution)) self::reject('Course-change economic phase does not identify the exact execution');
        $opId = $phaseData['uuid_operational_event'] ?? null; self::uuid($opId);
        $op = $this->one('SELECT * FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE', [$opId]);
        if ($op === null || ($op['OPERATION_TYPE'] ?? null) !== 'COURSE_CHANGE_ECONOMIC_EXECUTION'
            || ($op['STATUS'] ?? null) !== 'COMPLETED' || ($op['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || self::id($op['SOURCE_ID'] ?? null) !== $source || ($op['CORRELATION_ID'] ?? null) !== $event['CORRELATION_ID']
            || ($op['UUID_FACTURA'] ?? null) !== $original || ($op['REASON_CODE'] ?? null) !== 'UC006_COURSE_CHANGE'
            || ($op['ECONOMIC_IMPACT'] ?? null) !== 'COURSE_CHANGE_FUNDS' || ($op['FISCAL_IMPACT'] ?? null) !== $event['FISCAL_ACTION']
            || ($op['ACTOR_ID'] ?? null) !== ($phase['ACTOR_ID'] ?? null)
            || !self::text($phase['ACTOR_ID'] ?? null, 120)) self::reject('Course-change economic operational evidence is inconsistent');
        $before = self::snapshot($op, 'BEFORE'); $after = self::snapshot($op, 'AFTER');
        if (self::id($before['source_enrollment_id'] ?? null) !== $source || self::id($after['source_enrollment_id'] ?? null) !== $source
            || self::id($before['target_enrollment_id'] ?? null) !== $target || self::id($after['target_enrollment_id'] ?? null) !== $target
            || ($before['event_status'] ?? null) !== 'ECONOMIC_PENDING' || ($after['event_status'] ?? null) !== 'ACADEMIC_PENDING'
            || ($before['economic_action'] ?? null) !== $event['ECONOMIC_ACTION'] || ($before['fiscal_action'] ?? null) !== $event['FISCAL_ACTION']
            || ($after['source_available_funds'] ?? null) !== '0.00'
            || !self::same($after['executions'][$type] ?? null, $execution)) self::reject('Course-change operational snapshots do not bind this execution');
        $afterMovements = is_array($after['movements'] ?? null) ? $after['movements'] : [];
        $afterMatch = array_values(array_filter($afterMovements, static fn ($r) => is_array($r) && ($r['UUID_MOVEMENT'] ?? null) === $movement['UUID_MOVEMENT']));
        if (count($afterMatch) !== 1 || ($afterMatch[0]['STATUS'] ?? null) !== 'COMMITTED'
            || ($afterMatch[0]['MOVEMENT_TYPE'] ?? null) !== $type || ($afterMatch[0]['UUID_EVENT'] ?? null) !== $id
            || ($afterMatch[0]['IDEMPOTENCY_KEY'] ?? null) !== $movement['IDEMPOTENCY_KEY']
            || self::amount($afterMatch[0]['AMOUNT'] ?? null) !== self::amount($movement['AMOUNT'])
            || !self::same(self::json($afterMatch[0]['DETAILS_JSON'] ?? null), $details)) self::reject('Course-change committed movement is absent from the operational snapshot');
        $originalInvoice = $this->invoice($original);
        $fiscal = $this->fiscal($event, $preview, $phases, $originalInvoice);
        $eventFacts = array_intersect_key($event, array_flip(['UUID_EVENT', 'IDEMPOTENCY_KEY', 'SOURCE_ENROLLMENT_ID',
            'TARGET_ENROLLMENT_ID', 'PARENT_UUID_EVENT', 'SOURCE_COURSE', 'TARGET_COURSE', 'PREVIEW_FINGERPRINT',
            'ECONOMIC_ACTION', 'FISCAL_ACTION', 'ACTOR_ID', 'ACTOR_ROLE', 'CORRELATION_ID', 'REASON']));
        return ['event' => $eventFacts, 'preview' => $preview, 'source_invoice' => $original,
            'replacement_invoice' => $fiscal['replacement_invoice'], 'source_enrollment_id' => $source,
            'destination_enrollment_id' => $target, 'economic' => $movement, 'execution' => $execution,
            'proof' => ['event' => self::rowProof($eventFacts, ['UUID_EVENT', 'IDEMPOTENCY_KEY', 'SOURCE_ENROLLMENT_ID',
                    'TARGET_ENROLLMENT_ID', 'PARENT_UUID_EVENT', 'PREVIEW_FINGERPRINT', 'ECONOMIC_ACTION', 'FISCAL_ACTION', 'CORRELATION_ID']),
                'preview_content_hash' => self::contentHash($preview), 'decision_content_hash' => self::contentHash($decision),
                'confirmation_phase' => self::phaseProof($confirmation), 'event_phase' => self::phaseProof($committed),
                'economic_movements' => array_map(static fn ($r) => self::rowProof($r,
                    ['UUID_MOVEMENT', 'UUID_EVENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'AMOUNT', 'STATUS'], ['DETAILS_JSON']), $economic),
                'economic_phase' => self::phaseProof($phase), 'economic_operational' => self::operationalProof($op),
                'fiscal' => $fiscal['proof']]];
    }

    private function fiscal(array $event, array $preview, array $phases, array $original): array
    {
        $effects = $this->rows('SELECT * FROM course_change_fiscal_effect WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE', [$event['UUID_EVENT']]);
        $action = $event['FISCAL_ACTION']; $originalId = $original['UUID_FACTURA'];
        if ($action === 'NONE') {
            $phase = self::phase($phases, 'FISCAL', 'NO_EFFECT');
            if ($effects !== [] || (self::json($phase['DETAILS_JSON'] ?? null)['action'] ?? null) !== 'NONE') self::reject('Course-change no-effect fiscal proof is contradictory');
            return ['replacement_invoice' => null, 'proof' => ['action' => 'NONE', 'phase' => self::phaseProof($phase), 'original' => $this->invoiceFacts($original)]];
        }
        if (!in_array($action, ['RECTIFY_DIFFERENCE', 'RECTIFY_AND_REISSUE'], true) || count($effects) !== 1) self::reject('Course-change fiscal effect is missing or ambiguous');
        $effect = $effects[0];
        if (($effect['STATUS'] ?? null) !== 'VERIFIED' || ($effect['UUID_FACTURA_ORIGINAL'] ?? null) !== $originalId) self::reject('Course-change fiscal effect does not identify its unique original invoice');
        foreach (['CLASSIFICATION_EVENT_UUID', 'RECTIFICATION_AUDIT_EVENT_UUID', 'RECTIFICATION_OPERATIONAL_EVENT_UUID', 'UUID_FACTURA_RECTIFICATIVA'] as $key) self::uuid($effect[$key] ?? null);
        $phase = self::phase($phases, 'FISCAL', 'COMPLETED'); $data = self::json($phase['DETAILS_JSON'] ?? null);
        foreach (['classification_event_uuid' => 'CLASSIFICATION_EVENT_UUID', 'rectification_audit_event_uuid' => 'RECTIFICATION_AUDIT_EVENT_UUID',
            'rectification_operational_event_uuid' => 'RECTIFICATION_OPERATIONAL_EVENT_UUID', 'original_invoice_uuid' => 'UUID_FACTURA_ORIGINAL',
            'rectification_invoice_uuid' => 'UUID_FACTURA_RECTIFICATIVA', 'replacement_invoice_uuid' => 'UUID_FACTURA_REEMESA'] as $lower => $upper) {
            if (($data[$lower] ?? null) !== ($effect[$upper] ?? null)) self::reject('Course-change fiscal phase differs from its verified effect');
        }
        if (($data['fiscal_action'] ?? null) !== $action) self::reject('Course-change fiscal action changed');
        $classification = $this->one('SELECT * FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE', [$effect['CLASSIFICATION_EVENT_UUID']]);
        if ($classification === null || ($classification['ACTION'] ?? null) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || ($classification['RESULT'] ?? null) !== 'SUCCEEDED' || ($classification['RESOURCE_TYPE'] ?? null) !== 'FACTURA'
            || ($classification['RESOURCE_ID'] ?? null) !== $originalId) self::reject('Course-change fiscal classification is not authoritative for the original');
        $payload = self::json($classification['CHANGESET_JSON'] ?? null); $c = $payload['classification'] ?? null;
        $fingerprint = $payload['correction_fingerprint'] ?? $c['correction_fingerprint'] ?? null;
        if (!is_array($c) || ($c['decision'] ?? null) !== 'RECTIFICATION' || ($c['source_uc'] ?? null) !== 'UC-74'
            || !self::text($c['reason_code'] ?? null, 120) || ($c['reason_code'] ?? null) !== ($classification['REASON_CODE'] ?? null)
            || !is_string($fingerprint) || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint)
            || ($data['correction_fingerprint'] ?? null) !== $fingerprint
            || (isset($c['correction_fingerprint']) && $c['correction_fingerprint'] !== $fingerprint)) self::reject('Course-change fiscal classification fingerprint is inconsistent');
        $rectification = $this->one('SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',
            [$effect['UUID_FACTURA_RECTIFICATIVA'], $originalId]);
        $audit = $this->one('SELECT * FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE', [$effect['RECTIFICATION_AUDIT_EVENT_UUID']]);
        $op = $this->one('SELECT * FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE', [$effect['RECTIFICATION_OPERATIONAL_EVENT_UUID']]);
        if ($rectification === null || $audit === null || $op === null
            || ($audit['ACTION'] ?? null) !== 'RECTIFICATION_CONFIRM' || !in_array($audit['RESULT'] ?? null, ['SUCCEEDED', 'REUSED'], true)
            || ($audit['RESOURCE_TYPE'] ?? null) !== 'FACTURA' || ($audit['RESOURCE_ID'] ?? null) !== $effect['UUID_FACTURA_RECTIFICATIVA']
            || ($audit['REASON_CODE'] ?? null) !== $c['reason_code'] || ($op['OPERATION_TYPE'] ?? null) !== 'RECTIFICATION'
            || !in_array($op['STATUS'] ?? null, ['COMMITTED', 'REUSED'], true)
            || ($op['UUID_FACTURA'] ?? null) !== $effect['UUID_FACTURA_RECTIFICATIVA'] || ($op['REASON_CODE'] ?? null) !== $c['reason_code']) self::reject('Course-change rectification terminal evidence is incomplete');
        $terminal = self::json($audit['CHANGESET_JSON'] ?? null)['classification'] ?? null;
        if (!is_array($terminal) || ($terminal['decision_event_uuid'] ?? null) !== $effect['CLASSIFICATION_EVENT_UUID']
            || ($terminal['correction_fingerprint'] ?? null) !== $fingerprint) self::reject('Course-change rectification is not bound to the same fiscal decision');
        $rectInvoice = $this->invoice($effect['UUID_FACTURA_RECTIFICATIVA']);
        $replacement = null; $targetInvoice = null;
        if ($action === 'RECTIFY_AND_REISSUE') {
            $replacement = $effect['UUID_FACTURA_REEMESA'] ?? null; self::uuid($replacement);
            $targetInvoice = $this->invoice($replacement);
            if ($replacement === $originalId || $replacement === $effect['UUID_FACTURA_RECTIFICATIVA']
                || str_starts_with((string) ($targetInvoice['TIPUS_FACTURA'] ?? ''), 'R')
                || self::amount($targetInvoice['TOTAL'] ?? null) !== self::amount($preview['impact']['target_total'] ?? null)
                || self::fiscalIdentifier($targetInvoice['BILLING_NIF_CIF'] ?? null) !== self::fiscalIdentifier($original['BILLING_NIF_CIF'] ?? null)) {
                self::reject('Course-change replacement invoice differs from the confirmed fiscal target');
            }
        } elseif (!empty($effect['UUID_FACTURA_REEMESA'])) self::reject('Course-change difference rectification unexpectedly has a replacement');
        return ['replacement_invoice' => $replacement, 'proof' => ['effect' => $effect, 'phase' => self::phaseProof($phase),
            'classification' => self::auditProof($classification), 'rectification_audit' => self::auditProof($audit),
            'rectification_operational' => self::operationalProof($op),
            'rectification_relation' => $rectification, 'original' => $this->invoiceFacts($original),
            'rectification_invoice' => $this->invoiceFacts($rectInvoice),
            'replacement' => $targetInvoice === null ? null : $this->invoiceFacts($targetInvoice)]];
    }

    private function existingTargetBinding(array $context, string $invoice): ?array
    {
        $rows = $this->rows("SELECT fr.ID, fr.ID_FACTURA_LINIA, fr.RELATION_TYPE, fl.TOTAL AS LINE_TOTAL
            FROM fact_rels fr JOIN factura_linia fl ON fl.ID=fr.ID_FACTURA_LINIA AND fl.UUID_FACTURA=fr.UUID_FACTURA
            WHERE fr.UUID_FACTURA=? AND fr.SOURCE_TYPE='INSCRIPCIO' AND fr.SOURCE_ID=? ORDER BY fr.ID LIMIT 2 FOR UPDATE",
            [$invoice, $context['destination_enrollment_id']]);
        $direct = $this->rows("SELECT ID, ORDRE, TOTAL FROM factura_linia WHERE UUID_FACTURA=?
            AND SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY ID LIMIT 2 FOR UPDATE", [$invoice, $context['destination_enrollment_id']]);
        if (count($rows) > 1 || count($direct) > 1) self::reject('Course-change target has ambiguous existing invoice bindings');
        if ($rows === [] && $direct === []) return null;
        $targetAmount = self::amount($context['preview']['impact']['target_total'] ?? null);
        if (($rows !== [] && (self::id($rows[0]['ID_FACTURA_LINIA'] ?? null) < 1 || self::amount($rows[0]['LINE_TOTAL'] ?? null) !== $targetAmount))
            || ($direct !== [] && self::amount($direct[0]['TOTAL'] ?? null) !== $targetAmount)
            || ($rows !== [] && $direct !== [] && (int) $rows[0]['ID_FACTURA_LINIA'] !== (int) $direct[0]['ID'])) {
            self::reject('Course-change target invoice binding is contradictory');
        }
        return ['invoice' => $invoice, 'target_enrollment_id' => $context['destination_enrollment_id'], 'relations' => $rows, 'direct_lines' => $direct];
    }

    /**
     * The canonical classifier preserves an issued invoice for the same service
     * (with no change, or a verified difference rectification). Re-run that pure
     * classifier from its frozen inputs; do not fabricate a missing fact_rels row.
     */
    private function retainedInvoiceBinding(array $context): array
    {
        $impact = $context['preview']['impact'] ?? null; $action = $context['event']['FISCAL_ACTION'];
        if (!is_array($impact) || !in_array($action, ['NONE', 'RECTIFY_DIFFERENCE'], true)
            || ($impact['invoice_issued'] ?? null) !== true || ($impact['service_changed'] ?? null) !== false) {
            self::reject('Course-change target has neither a unique existing binding nor a complete retained-invoice proof');
        }
        foreach (['original_amount', 'standard_target_amount', 'effective_target_amount', 'management_fee', 'paid_amount'] as $key) self::amount($impact[$key] ?? null);
        $normalize = static fn (string $value): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)), 'UTF-8');
        $sourceCourse = $context['event']['SOURCE_COURSE']; $targetCourse = $context['event']['TARGET_COURSE'];
        if (!self::text($sourceCourse, 180) || !self::text($targetCourse, 180)) self::reject('Course-change retained service identity is invalid');
        try {
            $classified = (new CourseChangeImpactClassifier())->classify([
                'original_amount' => $impact['original_amount'], 'standard_target_amount' => $impact['standard_target_amount'],
                'proposed_target_amount' => $impact['effective_target_amount'], 'management_fee' => $impact['management_fee'],
                'paid_amount' => $impact['paid_amount'], 'invoice_issued' => true,
                'service_changed' => $normalize($sourceCourse) !== $normalize($targetCourse),
                'manual_price_reason' => $impact['manual_price_reason'] ?? null,
            ]);
        } catch (SifException) { self::reject('Course-change retained-invoice classifier inputs are invalid'); }
        if (!self::same($classified, $impact) || $classified['fiscal_action'] !== $action
            || $classified['fiscal_decision'] !== $action || $classified['service_changed'] !== false
            || ($action === 'NONE' && ($classified['total_delta'] !== '0.00' || $classified['fiscal_reason_code'] !== 'SAME_SERVICE_AND_AMOUNT'))
            || ($action === 'RECTIFY_DIFFERENCE' && ($classified['total_delta'] === '0.00' || $classified['fiscal_reason_code'] !== 'AMOUNT_CHANGED'))) {
            self::reject('Course-change retained-invoice decision does not match the canonical classifier');
        }
        // context() already requires NO_EFFECT without a fiscal effect, or the
        // exact VERIFIED UC074/UC005 terminal tuple without a replacement.
        return ['kind' => 'CANONICAL_RETAINED_INVOICE', 'invoice' => $context['source_invoice'],
            'target_enrollment_id' => $context['destination_enrollment_id'], 'fiscal_action' => $action,
            'target_total' => $classified['target_total'], 'total_delta' => $classified['total_delta'],
            'classifier_content_hash' => self::contentHash($classified)];
    }

    private function lockedMovement(array $movement): array
    {
        self::uuid($movement['UUID_MOVEMENT'] ?? null);
        $row = $this->one('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE', [$movement['UUID_MOVEMENT']]);
        if ($row === null || $this->movementFacts($row) !== $this->movementFacts($movement)) self::reject('Course-change movement changed before proof resolution');
        $this->notReversed($row['UUID_MOVEMENT']);
        return $row;
    }

    private function notReversed(string $uuid): void
    {
        if ($this->rows("SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='REVERSAL'
            AND REVERSES_UUID_MOVEMENT=? LIMIT 2 FOR UPDATE", [$uuid]) !== []) self::reject('Course-change source movement was reversed');
    }

    private function invoice(string $uuid): array
    {
        $row = $this->one('SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE', [$uuid]);
        if ($row === null || !in_array($row['ESTAT_FACTURA'] ?? null, ['ISSUED', 'RECTIFIED'], true)
            || !self::text($row['NUM_VISIBLE'] ?? null, 120) || !self::text($row['DATA_EMISSIO'] ?? null, 40)) self::reject('Course-change scope requires an issued immutable invoice');
        return $row;
    }

    private function result(array $scope, array $evidence): array
    {
        $evidence = ['schema' => self::SCHEMA] + $evidence;
        return $scope + ['binding_hash' => hash('sha256', RefundRegistrationEvidenceVerifier::canonicalJson($evidence)), 'evidence' => $evidence];
    }

    private function movementFacts(array $r): array
    {
        return array_intersect_key($r, array_flip(['ID', 'UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE',
            'UUID_PAYMENT', 'UUID_CREDIT', 'UUID_FACTURA', 'ID_INSC_ORIGEN', 'ID_INSC_DESTI', 'IMPORT', 'CURRENCY',
            'CORRELATION_ID', 'SOURCE_UUID_FACTURA', 'DESTINATION_UUID_FACTURA', 'REVERSES_UUID_MOVEMENT']));
    }

    private function creditFacts(array $r): array
    {
        return array_intersect_key($r, array_flip(['UUID_CREDIT', 'IDEMPOTENCY_KEY', 'IDEMPOTENCY_PAYLOAD_HASH',
            'HOLDER_TYPE', 'HOLDER_ID', 'HOLDER_NIF_CIF', 'HOLDER_NOM_RAO', 'IMPORT_ORIGINAL', 'SOURCE_TYPE',
            'SOURCE_ID', 'UUID_FACTURA_ORIGEN', 'UUID_FACTURA_RECTIFICATIVA']));
    }

    private function invoiceFacts(array $r): array
    {
        // Current collection/state projections can evolve after a valid refund.
        return self::rowProof(array_intersect_key($r, array_flip(['UUID_FACTURA', 'NUM_VISIBLE', 'DATA_EMISSIO', 'TIPUS_FACTURA', 'TOTAL', 'BILLING_NIF_CIF'])),
            ['UUID_FACTURA', 'NUM_VISIBLE', 'DATA_EMISSIO', 'TIPUS_FACTURA', 'TOTAL']);
    }

    private function rows(string $sql, array $p): array { return RefundRegistrationSql::rows($this->db, $sql, $p); }
    private function one(string $sql, array $p): ?array { return RefundRegistrationSql::one($this->db, $sql, $p); }
    private static function phase(array $rows, string $phase, string $result): array
    {
        $found = array_values(array_filter($rows, static fn ($r) => ($r['PHASE'] ?? null) === $phase && ($r['RESULT'] ?? null) === $result));
        if (count($found) !== 1) self::reject('Course-change phase is missing or ambiguous');
        self::uuid($found[0]['UUID_PHASE_EVENT'] ?? null);
        return $found[0];
    }
    private static function eventId(mixed $key, string $suffix): string
    {
        if (!is_string($key) || !preg_match('/^UC071\|([a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12})\|' . $suffix . '$/D', $key, $match)) self::reject('Source does not have an exact canonical UC071 identity');
        return $match[1];
    }
    private static function uuid(mixed $v): void
    {
        if (!is_string($v) || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $v)) self::reject('Course-change proof UUID is invalid');
    }
    private static function id(mixed $v): int
    {
        if ((!is_int($v) && !is_string($v)) || !preg_match('/^[1-9][0-9]*$/D', (string) $v) || filter_var($v, FILTER_VALIDATE_INT) === false) self::reject('Course-change proof enrollment identity is invalid');
        return (int) $v;
    }
    private static function amount(mixed $v): string
    {
        if (!is_string($v) || !preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $v)) self::reject('Course-change proof amount is invalid');
        return $v;
    }
    private static function text(mixed $v, int $max): bool
    {
        return is_string($v) && $v !== '' && mb_strlen($v, 'UTF-8') <= $max && preg_match('/[\x00-\x1f\x7f]/u', $v) === 0;
    }
    private static function json(mixed $v): array
    {
        if (!is_string($v) || strlen($v) > 1048576) self::reject('Course-change proof JSON is missing or oversized');
        try { $decoded = json_decode($v, true, 64, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { self::reject('Course-change proof JSON is malformed'); }
        if (!is_array($decoded) || array_is_list($decoded)) self::reject('Course-change proof requires a JSON object');
        return $decoded;
    }
    private static function snapshot(array $row, string $side): array
    {
        $raw = $row[$side . '_SNAPSHOT_JSON'] ?? null; $hash = $row[$side . '_HASH'] ?? null;
        // MySQL JSON normalizes object ordering and whitespace. The original
        // PHP serialization bytes used by the producer's hash are unavailable.
        // The tuple is checked semantically; canonical read hashes below freeze
        // that content for UC028 drift detection. Legacy hashes remain metadata.
        if (!is_string($raw) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) self::reject('Course-change operational snapshot metadata is invalid');
        return self::json($raw);
    }
    private static function contentHash(array $content): string
    {
        return hash('sha256', RefundRegistrationEvidenceVerifier::canonicalJson($content));
    }
    private static function rowProof(array $row, array $fields, array $jsonFields = []): array
    {
        $facts = array_intersect_key($row, array_flip($fields));
        foreach ($jsonFields as $field) {
            $row[$field] = self::json($row[$field] ?? null);
            $facts[strtolower($field) . '_content_hash'] = self::contentHash($row[$field]);
        }
        $facts['content_hash'] = self::contentHash($row);
        return $facts;
    }
    private static function phaseProof(array $row): array
    {
        return self::rowProof($row, ['UUID_PHASE_EVENT', 'UUID_EVENT', 'PHASE', 'RESULT', 'ACTOR_ID'], ['DETAILS_JSON']);
    }
    private static function auditProof(array $row): array
    {
        return self::rowProof($row, ['UUID_EVENT', 'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID', 'REASON_CODE'], ['CHANGESET_JSON']);
    }
    private static function operationalProof(array $row): array
    {
        $json = array_values(array_filter(['BEFORE_SNAPSHOT_JSON', 'AFTER_SNAPSHOT_JSON'], static fn ($key) => isset($row[$key])));
        return self::rowProof($row, ['UUID_OPERATIONAL_EVENT', 'OPERATION_TYPE', 'SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA',
            'UUID_PAYMENT', 'CORRELATION_ID', 'REASON_CODE', 'STATUS', 'FISCAL_IMPACT', 'ECONOMIC_IMPACT', 'BEFORE_HASH', 'AFTER_HASH'], $json);
    }
    private static function same(mixed $a, mixed $b): bool
    {
        return is_array($a) && is_array($b) && hash_equals(RefundRegistrationEvidenceVerifier::canonicalJson($a), RefundRegistrationEvidenceVerifier::canonicalJson($b));
    }
    private static function fiscalIdentifier(mixed $v): string
    {
        if (!self::text($v, 120)) self::reject('Course-change fiscal identifier is missing');
        $id = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $v));
        if ($id === '') self::reject('Course-change fiscal identifier is empty');
        return $id;
    }
    private static function reject(string $message): never { throw SifException::conflict($message); }
}
