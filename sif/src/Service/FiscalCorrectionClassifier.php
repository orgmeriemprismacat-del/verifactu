<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class FiscalCorrectionClassifier
{
    private const ALLOWED_CORRECTION_FIELDS = [
        'amount',
        'reason',
        'mode',
        'concept',
        'detail',
        'reference',
        'operation_description',
        'billing',
        'fiscal',
        'fiscal_lines',
        'grouped_uc004_members',
        Uc004MultilineRectificationOwner::FIELD,
        'specialist_line_scope',
    ];

    public function __construct(
        private \PDO $db,
        private TransactionRunner $transactions,
        private ManualPaymentInvoiceRepository $invoices,
        private FiscalCorrectionDecisionRepository $decisions,
        private SifAuditEventRepository $auditEvents,
        private FiscalCorrectionDecisionGuard $guard,
        private ManualRectificationPayloadBuilder $rectificationBuilder,
        private RectificationDecisionFingerprint $fingerprints,
        private string $sourceEnvironment,
        private string $policyVersion,
        private ?OperationalEventRepository $operationalEvents = null,
        private ?FiscalCorrectionSourceFingerprint $sourceFingerprints = null,
        private ?FiscalCorrectionSourceGuard $sourceGuard = null,
        private ?FiscalRectificationTypeCompatibility $typeCompatibility = null
    ) {
        $this->sourceEnvironment = strtoupper(trim($this->sourceEnvironment));
        $this->policyVersion = trim($this->policyVersion);

        if ($this->sourceEnvironment === ''
            || mb_strlen($this->sourceEnvironment, 'UTF-8') > 30
        ) {
            throw new \RuntimeException('UC-074 source environment is not configured');
        }
        if ($this->policyVersion === '' || mb_strlen($this->policyVersion, 'UTF-8') > 40) {
            throw new \RuntimeException('UC-074 policy version is not configured');
        }
        $this->sourceFingerprints ??= new FiscalCorrectionSourceFingerprint();
        $this->sourceGuard ??= new FiscalCorrectionSourceGuard();
        $this->typeCompatibility ??= new FiscalRectificationTypeCompatibility();
    }

    /**
     * Validate a server-produced rectification candidate without recording an
     * approval. The workflow freezes this result before human confirmation.
     * All fiscal validation remains in the existing guard and payload builder.
     */
    public function proposeRectification(
        array $actor,
        string $uuidFactura,
        array $correction,
        array $approval
    ): array {
        $actor = $this->assertActor($actor);
        $uuidFactura = strtolower(trim($uuidFactura));
        if ($uuidFactura === '') {
            throw SifException::validation('SIF invoice UUID is required for fiscal classification');
        }
        $correction = self::normalizeCorrection($correction);
        $classification = $this->classification($approval, $correction);

        return $this->transactions->run(function (\PDO $db) use (
            $uuidFactura, $correction, $classification, $actor
        ): array {
            $invoice = $this->invoices->findByUuid($db, $uuidFactura, true);
            if ($invoice === null) {
                throw SifException::validation('SIF invoice was not found for fiscal classification');
            }
            $record = $this->originalFiscalRecord($db, $uuidFactura, true);
            $this->sourceGuard->assertUsable($invoice, $record);
            $this->typeCompatibility->assertCompatible($invoice, $classification['invoice_type']);
            if(($classification['reason_code']??null)==='ORDINARY_AMOUNT_CORRECTION')
                $this->assertOrdinaryCorrection($db,$invoice,$record,$correction,$classification['invoice_type']);
            if(!GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null))
                $correction=SpecialistRecipientRectificationLines::forCorrection($invoice,json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR),$this->aeatSnapshot($record),$correction);
            $payload = $this->rectificationBuilder->forOriginalInvoice(
                $invoice,
                array_merge($correction, ['type' => $classification['invoice_type'],
                    'created_by' => $actor['actor_id']]),
                $this->aeatSnapshot($record)
            );
            if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)||isset($correction['grouped_uc004_members']))
                $payload=GroupedUc004Coverage::prepareRectification($db,$uuidFactura,$payload,$correction,true);
            $payload=SpecialistRectificationHistory::prepare($db,$invoice,$payload,$correction,true);
            $this->assertClassificationSpecificPolicy($invoice, $correction, $classification, $payload);
            $payload = (new InvoicePayloadValidator())->validate($payload);

            return [
                'classification' => $classification,
                'correction' => $correction,
                'correction_fingerprint' => $this->fingerprints->calculate($correction),
                'source_fingerprint' => $this->sourceFingerprints->calculate($invoice, $record),
                'payload_idempotency_key' => (string) $payload['idempotency_key'],
                'invoice_payload' => $payload,
                'payload_hash' => (new PayloadIdempotencyValidator())->calculateHash($payload),
                'preview' => array_intersect_key($payload, array_flip([
                    'billing', 'totals', 'lines', 'rectification',
                ])) + [
                    'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
                    'member_effect'=>$payload['grouped_uc004_correction']??null,
                    'multiline_effect'=>$payload[Uc004MultilineRectificationOwner::PROOF]??null,
                    'specialist_line_effect'=>$payload['specialist_line_correction']??null,
                ],
            ];
        });
    }

    public function approveRectification(
        array $actor,
        string $uuidFactura,
        array $correction,
        array $approval,
        array $context = []
    ): array {
        $actor = $this->assertActor($actor);
        $uuidFactura = strtolower(trim($uuidFactura));
        if ($uuidFactura === '') {
            throw SifException::validation('SIF invoice UUID is required for fiscal classification');
        }

        $correction = self::normalizeCorrection($correction);
        $classification = $this->classification($approval, $correction);
        $fingerprint = $this->fingerprints->calculate($correction);

        return $this->transactions->run(function (\PDO $db) use (
            $actor,
            $uuidFactura,
            $correction,
            $classification,
            $fingerprint,
            $context
        ): array {
            if(isset($context['cancellation_binding'])){
                $binding=$context['cancellation_binding'];
                $resolved=$this->cancellationScope($db,$actor,$binding['request_id'],$binding['enrollment_id']);
                if($resolved['uuid']!==$uuidFactura||!GroupedUc004Coverage::sameCorrection($resolved['binding'],$binding))
                    throw SifException::conflict('Cancellation proposal scope changed before approval');
            }

            $invoice = $this->invoices->findByUuid($db, $uuidFactura, true);
            if ($invoice === null) {
                throw SifException::validation('SIF invoice was not found for fiscal classification');
            }

            $originalFiscalRecord = $this->originalFiscalRecord(
                $db,
                $uuidFactura,
                true
            );
            $this->sourceGuard->assertUsable($invoice, $originalFiscalRecord);
            $this->typeCompatibility->assertCompatible(
                $invoice,
                $classification['invoice_type']
            );
            $originalAeat = $this->aeatSnapshot($originalFiscalRecord);
            if(($classification['reason_code']??null)==='ORDINARY_AMOUNT_CORRECTION')
                $this->assertOrdinaryCorrection($db,$invoice,$originalFiscalRecord,$correction,$classification['invoice_type']);
            if(($classification['reason_code']??null)==='SPECIALIST_LINE_CORRECTION'&&!isset($correction['specialist_line_scope'])){
                $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE');
                $q->execute([$uuidFactura]);
                if(($invoice['ESTAT_FACTURA']??null)!=='ISSUED'||$q->fetchColumn()!==false)
                    throw SifException::conflict('Specialist original changed after line proposal');
            }
            if(!GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)){
                $correction=SpecialistRecipientRectificationLines::forCorrection($invoice,json_decode($originalFiscalRecord['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR),$originalAeat,$correction);
                $fingerprint=$this->fingerprints->calculate($correction);
            }
            $sourceFingerprint = $this->sourceFingerprints->calculate(
                $invoice,
                $originalFiscalRecord
            );

            if (array_key_exists('expected_source_fingerprint', $context)
                && (!is_string($context['expected_source_fingerprint'])
                    || preg_match('/^[a-f0-9]{64}$/D', $context['expected_source_fingerprint']) !== 1
                    || !hash_equals($context['expected_source_fingerprint'], $sourceFingerprint))) {
                throw SifException::conflict('Original source changed after proposal');
            }
            if (isset($context['proposal_expires_at']) && $context['proposal_expires_at'] < time()) {
                throw SifException::conflict('Proposal expired before approval commit');
            }

            // A classification can only be exposed to UC-005 when the currently
            // supported rectification builder can execute the approved snapshot.
            $validationInput = $correction;
            $validationInput['type'] = $classification['invoice_type'];
            $validationPayload = $this->rectificationBuilder->forOriginalInvoice(
                $invoice,
                $validationInput,
                $originalAeat
            );
            if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)||isset($correction['grouped_uc004_members']))
                $validationPayload=GroupedUc004Coverage::prepareRectification($db,$uuidFactura,$validationPayload,$correction,true);
            $validationPayload=SpecialistRectificationHistory::prepare($db,$invoice,$validationPayload,$correction,true);
            $this->assertClassificationSpecificPolicy(
                $invoice,
                $correction,
                $classification,
                $validationPayload
            );
            $validationPayload=(new InvoicePayloadValidator())->validate($validationPayload);

            $requestId = trim((string) ($actor['request_id'] ?? ''));
            if ($requestId === '') {
                throw SifException::validation('UC-074 request id is required');
            }

            $correlationId = trim((string) ($context['correlation_id'] ?? $requestId));
            if ($correlationId === '') {
                $correlationId = $requestId;
            }
            if (mb_strlen($correlationId, 'UTF-8') > 120) {
                throw SifException::validation('Invalid UC-074 correlation_id');
            }

            $causationId = $context['causation_id'] ?? null;
            if ($causationId !== null) {
                $causationId = trim((string) $causationId);
                if ($causationId === '' || mb_strlen($causationId, 'UTF-8') > 120) {
                    throw SifException::validation('Invalid UC-074 causation_id');
                }
            }

            $existing = $this->decisions->findEquivalentApproved(
                $db,
                $uuidFactura,
                $classification['reason_code'],
                $fingerprint,
                $sourceFingerprint,
                $this->sourceEnvironment,
                $classification['policy_version'],
                $classification['invoice_type'],
                $classification['rectification_mode']
            );
            if ($existing !== null) {
                $reuseOperationalEventUuid = $this->appendOperationalEvent(
                    $db,
                    $invoice,
                    $classification,
                    $correction,
                    $sourceFingerprint,
                    $actor,
                    $correlationId,
                    'REUSED'
                );
                $reuseAuditEventUuid = $this->auditEvents->append($db, [
                    'request_id' => $requestId,
                    'correlation_id' => $correlationId,
                    'causation_id' => $causationId,
                    'action' => 'FISCAL_CORRECTION_CLASSIFICATION_REUSED',
                    'result' => 'REUSED',
                    'resource_type' => 'FACTURA',
                    'resource_id' => $uuidFactura,
                    'source_environment' => $this->sourceEnvironment,
                    'source_channel' => (string) ($actor['source_channel'] ?? 'INTERNAL_API'),
                    'actor_type' => 'HUMAN',
                    'actor_id' => $actor['actor_id'],
                    'actor_role' => $actor['fiscal_correction_role'],
                    'reason_code' => $classification['reason_code'],
                    'before_snapshot' => $this->invoiceSnapshot($invoice),
                    'changeset' => [
                        'classification' => $classification,
                        'correction_fingerprint' => $fingerprint,
                        'source_fingerprint' => $sourceFingerprint,
                        'decision_event_uuid' => strtolower((string) $existing['UUID_EVENT']),
                    ],
                ]);

                return [
                    'ok' => true,
                    'decision_event_uuid' => strtolower((string) $existing['UUID_EVENT']),
                    'reuse_audit_event_uuid' => strtolower($reuseAuditEventUuid),
                    'reuse_operational_event_uuid' => strtolower($reuseOperationalEventUuid),
                    'idempotency_reused' => true,
                    'classification' => $classification,
                    'correction_fingerprint' => $fingerprint,
                    'source_fingerprint' => $sourceFingerprint,
                    'correction' => $correction,
                ];
            }

            $operationalEventUuid = $this->appendOperationalEvent(
                $db,
                $invoice,
                $classification,
                $correction,
                $sourceFingerprint,
                $actor,
                $correlationId,
                'APPROVED'
            );

            $eventUuid = $this->auditEvents->append($db, [
                'request_id' => $requestId,
                'correlation_id' => $correlationId,
                'causation_id' => $causationId,
                'action' => 'FISCAL_CORRECTION_CLASSIFIED',
                'result' => 'SUCCEEDED',
                'resource_type' => 'FACTURA',
                'resource_id' => $uuidFactura,
                'source_environment' => $this->sourceEnvironment,
                'source_channel' => (string) ($actor['source_channel'] ?? 'INTERNAL_API'),
                'actor_type' => 'HUMAN',
                'actor_id' => $actor['actor_id'],
                'actor_role' => $actor['fiscal_correction_role'],
                'reason_code' => $classification['reason_code'],
                'before_snapshot' => $this->invoiceSnapshot($invoice),
                'changeset' => [
                    'classification' => $classification,
                    'correction_fingerprint' => $fingerprint,
                    'source_fingerprint' => $sourceFingerprint,
                    'correction' => $correction,
                    'approval' => [
                        'mode' => 'HUMAN_AUTHORIZED',
                        'validated_executable_for_uc005' => true,
                    ],
                ],
            ]);

            return [
                'ok' => true,
                'decision_event_uuid' => strtolower($eventUuid),
                'operational_event_uuid' => strtolower($operationalEventUuid),
                'idempotency_reused' => false,
                'classification' => $classification,
                'correction_fingerprint' => $fingerprint,
                'source_fingerprint' => $sourceFingerprint,
                'correction' => $correction,
            ];
        });
    }

    private function assertClassificationSpecificPolicy(
        array $invoice,
        array $correction,
        array $classification,
        array $validationPayload
    ): void {
        if (($classification['reason_code'] ?? '') !== 'RECIPIENT_CORRECTION') {
            return;
        }

        if (($classification['invoice_type'] ?? '') !== 'R4') {
            throw SifException::validation(
                'RECIPIENT_CORRECTION requires rectification type R4'
            );
        }
        if (($classification['rectification_mode'] ?? '') !== 'SUBSTITUCIO') {
            throw SifException::validation(
                'RECIPIENT_CORRECTION requires SUBSTITUCIO mode'
            );
        }
        if (!isset($correction['billing']) || !is_array($correction['billing'])) {
            throw SifException::validation(
                'RECIPIENT_CORRECTION requires corrected billing data'
            );
        }

        $originalBilling = [
            'name' => trim((string) ($invoice['BILLING_NOM_RAO'] ?? '')),
            'nif' => strtoupper(trim((string) ($invoice['BILLING_NIF_CIF'] ?? ''))),
            'address' => trim((string) ($invoice['BILLING_ADRECA'] ?? '')),
            'cp' => trim((string) ($invoice['BILLING_CP'] ?? '')),
            'city' => trim((string) ($invoice['BILLING_POBLACIO'] ?? '')),
            'province' => trim((string) ($invoice['BILLING_PROVINCIA'] ?? '')),
            'country' => strtoupper(trim((string) ($invoice['BILLING_PAIS'] ?? 'ES'))),
            'email' => trim((string) ($invoice['BILLING_EMAIL'] ?? '')),
        ];
        $correctedBilling = (array) ($validationPayload['billing'] ?? []);
        $billingChanged = false;
        foreach ($originalBilling as $field => $originalValue) {
            $correctedValue = trim((string) ($correctedBilling[$field] ?? ''));
            if (in_array($field, ['nif', 'country'], true)) {
                $correctedValue = strtoupper($correctedValue);
            }
            if (!hash_equals($originalValue, $correctedValue)) {
                $billingChanged = true;
                break;
            }
        }
        if (!$billingChanged) {
            throw SifException::validation(
                'RECIPIENT_CORRECTION requires an actual billing change'
            );
        }

        $totals = (array) ($validationPayload['totals'] ?? []);
        $expected = [
            'import_base' => $invoice['IMPORT_BASE'] ?? null,
            'taxable_base' => $invoice['BASE_IMPOSABLE'] ?? null,
            'iva_pct' => $invoice['IVA_PCT'] ?? '0.00',
            'iva_import' => $invoice['IVA_IMPORT'] ?? '0.00',
            'total' => $invoice['TOTAL'] ?? null,
        ];
        foreach ($expected as $field => $originalValue) {
            if ($originalValue === null
                || !hash_equals(
                    self::moneyString($originalValue, 'original ' . $field),
                    self::moneyString($totals[$field] ?? null, 'corrected ' . $field)
                )
            ) {
                throw SifException::validation(
                    'RECIPIENT_CORRECTION must preserve all fiscal amounts'
                );
            }
        }

        $originalRegime = strtoupper(trim((string) ($invoice['IVA_REGIM'] ?? '')));
        $correctedRegime = strtoupper(trim((string) ($totals['iva_regim'] ?? '')));
        if ($originalRegime === '' || !hash_equals($originalRegime, $correctedRegime)) {
            throw SifException::validation(
                'RECIPIENT_CORRECTION must preserve the VAT regime'
            );
        }
    }

    private function classification(array $approval, array $correction): array
    {
        $unknown = array_diff(
            array_keys($approval),
            ['reason_code', 'invoice_type', 'rectification_mode']
        );
        if ($unknown !== []) {
            throw SifException::validation(
                'Unsupported UC-074 approval field: ' . (string) reset($unknown)
            );
        }

        foreach (['reason_code', 'invoice_type', 'rectification_mode'] as $field) {
            if (!isset($approval[$field]) || !is_string($approval[$field])
                || trim($approval[$field]) === ''
            ) {
                throw SifException::validation('Missing UC-074 approval field: ' . $field);
            }
        }

        $reasonCode = strtoupper(trim($approval['reason_code']));
        if (mb_strlen($reasonCode, 'UTF-8') > 80
            || preg_match('/^[A-Z0-9_.:-]+$/D', $reasonCode) !== 1
        ) {
            throw SifException::validation('Invalid UC-074 reason code');
        }

        $classification = [
            'decision' => 'RECTIFICATION',
            'source_uc' => 'UC-74',
            'reason_code' => $reasonCode,
            'policy_version' => $this->policyVersion,
            'invoice_type' => strtoupper(trim($approval['invoice_type'])),
            'rectification_mode' => strtoupper(trim($approval['rectification_mode'])),
        ];

        return $this->guard->assertRectification($classification, $correction);
    }

    public static function normalizeCorrection(array $correction): array
    {
        if ($correction === []) {
            throw SifException::validation('UC-074 rectification correction is required');
        }

        $unknown = array_diff(array_keys($correction), self::ALLOWED_CORRECTION_FIELDS);
        if ($unknown !== []) {
            throw SifException::validation(
                'Unsupported UC-074 correction field: ' . (string) reset($unknown)
            );
        }

        foreach (['amount', 'reason', 'mode'] as $field) {
            if (!array_key_exists($field, $correction)
                || !is_string($correction[$field])
                || trim($correction[$field]) === ''
            ) {
                throw SifException::validation('Missing UC-074 correction field: ' . $field);
            }
            $correction[$field] = trim($correction[$field]);
        }

        $correction['amount'] = self::moneyString(
            $correction['amount'],
            'rectification amount'
        );
        $correction['reason'] = strtoupper($correction['reason']);
        $correction['mode'] = strtoupper($correction['mode']);

        if (mb_strlen($correction['reason'], 'UTF-8') > 80) {
            throw SifException::validation('UC-074 correction reason is too long');
        }

        $lengths = [
            'concept' => 180,
            'detail' => 1000,
            'reference' => 100,
            'operation_description' => 500,
        ];
        foreach ($lengths as $field => $maxLength) {
            if (!array_key_exists($field, $correction)) {
                continue;
            }
            if ($correction[$field] === null) {
                unset($correction[$field]);
                continue;
            }
            if (!is_string($correction[$field])) {
                throw SifException::validation('Invalid UC-074 correction field: ' . $field);
            }
            $correction[$field] = trim($correction[$field]);
            if ($correction[$field] === '') {
                unset($correction[$field]);
                continue;
            }
            if (mb_strlen($correction[$field], 'UTF-8') > $maxLength) {
                throw SifException::validation(
                    'UC-074 correction field is too long: ' . $field
                );
            }
        }

        if (array_key_exists('billing', $correction)) {
            $correction['billing'] = self::normalizeBilling($correction['billing']);
        }
        if (array_key_exists('fiscal', $correction)) {
            $correction['fiscal'] = self::normalizeFiscal($correction['fiscal']);
        }
        // Preserve exact approved values. The existing builder validates the
        // full line/tax/original contract under the source lock before audit.
        if (array_key_exists('fiscal_lines', $correction)
            && (!is_array($correction['fiscal_lines'])
                || !array_is_list($correction['fiscal_lines'])
                || $correction['fiscal_lines'] === []
                || count($correction['fiscal_lines']) > 100)) {
            throw SifException::validation('Invalid UC-074 fiscal_lines list');
        }

        if(array_key_exists('specialist_line_scope',$correction)){
            $b=$correction['specialist_line_scope'];
            if(!is_array($b)||count($b)!==6||($b['schema']??null)!=='SPECIALIST_LINE_CHAIN_V1'
                ||!is_string($b['original']??null)||!is_string($b['history']??null)||preg_match('/^[a-f0-9]{64}$/D',$b['history'])!==1
                ||($b['mode']??null)!==$correction['mode']||!in_array($b['type']??null,['R1','R3','R4'],true)
                ||!is_array($b['scope']??null)||!array_is_list($b['scope'])||$b['scope']===[]||count($b['scope'])>100
                ||isset($correction['grouped_uc004_members'])||($correction['reason']??null)!=='SPECIALIST_LINE_CORRECTION')
                throw SifException::validation('Invalid specialist fiscal correction scope');
            $seen=[];
            foreach($b['scope'] as $row){
                $i=$row['line_index']??null;$value=$row['final_amount']??null;
                if(!is_array($row)||count($row)!==2||!is_int($i)||$i<1||isset($seen[$i])||!is_string($value)
                    ||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$value)!==1)
                    throw SifException::validation('Invalid specialist correction line scope');
                $seen[$i]=true;
            }
        }
        if(array_key_exists(Uc004MultilineRectificationOwner::FIELD,$correction)){
            $correction[Uc004MultilineRectificationOwner::FIELD]=Uc004MultilineRectificationOwner::normalize($correction[Uc004MultilineRectificationOwner::FIELD]);
        }
        if(array_key_exists('grouped_uc004_members',$correction)){
            $members=$correction['grouped_uc004_members'];
            if(!is_array($members)||!array_is_list($members)||$members===[]||count($members)>200)
                throw SifException::validation('Invalid UC004 correction members');
            $seen=[];
            foreach($members as $member){
                $id=$member['id_insc']??null;$value=$member['final_amount']??null;
                if(!is_array($member)||count($member)!==2||!is_int($id)||$id<1||isset($seen[$id])
                    ||!is_string($value)||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$value)!==1)
                    throw SifException::validation('Invalid UC004 correction member amount');
                $seen[$id]=true;
            }
        }
        return $correction;
    }

    private static function normalizeBilling(mixed $billing): array
    {
        if (!is_array($billing)) {
            throw SifException::validation('Invalid UC-074 correction block: billing');
        }

        $limits = [
            'name' => 120,
            'nif' => 9,
            'address' => 180,
            'cp' => 10,
            'city' => 120,
            'province' => 120,
            'country' => 2,
            'email' => 180,
        ];
        $unknown = array_diff(array_keys($billing), array_keys($limits));
        if ($unknown !== []) {
            throw SifException::validation(
                'Unsupported UC-074 billing field: ' . (string) reset($unknown)
            );
        }

        $normalized = [];
        foreach ($limits as $field => $maxLength) {
            if (!array_key_exists($field, $billing) || $billing[$field] === null) {
                continue;
            }
            if (!is_string($billing[$field])) {
                throw SifException::validation('Invalid UC-074 billing field: ' . $field);
            }
            $value = trim($billing[$field]);
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value, 'UTF-8') > $maxLength) {
                throw SifException::validation('UC-074 billing field is too long: ' . $field);
            }
            $normalized[$field] = in_array($field, ['country', 'nif'], true)
                ? strtoupper($value)
                : $value;
        }

        if (($normalized['name'] ?? '') === '' || ($normalized['nif'] ?? '') === '') {
            throw SifException::validation('UC-074 corrected billing requires name and NIF');
        }
        if (preg_match('/^[A-Z0-9]{9}$/D', $normalized['nif']) !== 1) {
            throw SifException::validation('Invalid UC-074 corrected billing NIF');
        }

        return $normalized;
    }

    private static function normalizeFiscal(mixed $fiscal): array
    {
        if (!is_array($fiscal)) {
            throw SifException::validation('Invalid UC-074 correction block: fiscal');
        }

        $allowed = [
            'import_base',
            'taxable_base',
            'iva_regim',
            'iva_pct',
            'iva_import',
            'total',
            'exemption_reason',
        ];
        $unknown = array_diff(array_keys($fiscal), $allowed);
        if ($unknown !== []) {
            throw SifException::validation(
                'Unsupported UC-074 fiscal field: ' . (string) reset($unknown)
            );
        }

        foreach (['import_base', 'taxable_base', 'iva_pct', 'iva_import', 'total'] as $field) {
            if (!array_key_exists($field, $fiscal)) {
                throw SifException::validation('Invalid UC-074 fiscal field: ' . $field);
            }
            $fiscal[$field] = self::moneyString(
                $fiscal[$field],
                'fiscal field ' . $field
            );
        }

        $regime = strtoupper(trim((string) ($fiscal['iva_regim'] ?? '')));
        if ($regime === '' || mb_strlen($regime, 'UTF-8') > 20) {
            throw SifException::validation('Invalid UC-074 IVA regime');
        }
        $fiscal['iva_regim'] = $regime;

        if (array_key_exists('exemption_reason', $fiscal)
            && $fiscal['exemption_reason'] !== null
            && $fiscal['exemption_reason'] !== ''
        ) {
            $reason = strtoupper(trim((string) $fiscal['exemption_reason']));
            if (preg_match('/^E[1-8]$/D', $reason) !== 1) {
                throw SifException::validation('Invalid UC-074 exemption reason');
            }
            $fiscal['exemption_reason'] = $reason;
        } else {
            // The proxy omits an absent exemption; canonicalize before hashing.
            unset($fiscal['exemption_reason']);
        }

        return $fiscal;
    }

    private static function moneyString(mixed $value, string $field): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid UC-074 ' . $field);
        }

        $text = trim((string) $value);
        if (preg_match('/^-?\\d{1,10}(?:\\.\\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation('Invalid UC-074 ' . $field);
        }

        $negative = str_starts_with($text, '-');
        if ($negative) {
            $text = substr($text, 1);
        }

        [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');
        $whole = ltrim($whole, '0');
        if ($whole === '') {
            $whole = '0';
        }
        $decimals = str_pad($decimals, 2, '0');

        $normalized = $whole . '.' . substr($decimals, 0, 2);
        if ($normalized === '0.00') {
            return '0.00';
        }

        return ($negative ? '-' : '') . $normalized;
    }

    private function appendOperationalEvent(
        \PDO $db,
        array $invoice,
        array $classification,
        array $correction,
        string $sourceFingerprint,
        array $actor,
        string $correlationId,
        string $status
    ): string {
        $repository = $this->operationalEvents
            ?? new OperationalEventRepository(new \Prisma\Sif\Domain\UuidGenerator());

        return $repository->append($db, [
            'operation_type' => 'FISCAL_CORRECTION_CLASSIFICATION',
            'source_type' => 'FACTURA',
            'source_id' => $invoice['ID'] ?? null,
            'uuid_factura' => (string) ($invoice['UUID_FACTURA'] ?? ''),
            'fiscal_impact' => 'RECTIFICATION',
            'economic_impact' => 'NONE',
            'status' => $status,
            'reason_code' => $classification['reason_code'],
            'before_snapshot' => $this->invoiceSnapshot($invoice),
            'after_snapshot' => [
                'classification' => $classification,
                'correction_fingerprint' => $this->fingerprints->calculate($correction),
                'source_fingerprint' => $sourceFingerprint,
            ],
            'actor_type' => 'HUMAN',
            'actor_id' => $actor['actor_id'],
            'actor_role' => $actor['fiscal_correction_role'],
            'source_channel' => (string) ($actor['source_channel'] ?? 'INTERNAL_API'),
            'correlation_id' => $correlationId,
            'occurred_at' => (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y-m-d H:i:s'),
        ]);
    }

    private function originalFiscalRecord(
        \PDO $db,
        string $uuidFactura,
        bool $forUpdate
    ): array {
        $record = $this->invoices->findLatestFiscalRecordByUuid(
            $db,
            $uuidFactura,
            $forUpdate
        );
        if ($record === null) {
            throw SifException::conflict(
                'UC-074 requires an immutable fiscal record for the original invoice'
            );
        }

        return $record;
    }

    private function aeatSnapshot(array $record): array
    {
        try {
            $payload = json_decode(
                (string) ($record['PAYLOAD_JSON'] ?? ''),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            throw SifException::conflict('Original fiscal record payload is malformed');
        }

        $aeat = $payload['aeat'] ?? null;
        if (!is_array($aeat)) {
            throw SifException::conflict(
                'Original invoice has no immutable AEAT snapshot for UC-074'
            );
        }

        return $aeat;
    }

    private function assertActor(array $actor): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $role = strtoupper(trim((string) ($actor['fiscal_correction_role'] ?? '')));
        $scope = $actor['fiscal_correction_scope'] ?? null;
        $sourceChannel = strtoupper(trim((string) (
            $actor['source_channel'] ?? 'INTERNAL_API'
        )));
        $requestId = trim((string) ($actor['request_id'] ?? ''));

        if (
            $actorId === ''
            || mb_strlen($actorId, 'UTF-8') > 120
            || $role === ''
            || mb_strlen($role, 'UTF-8') > 80
            || $sourceChannel === ''
            || mb_strlen($sourceChannel, 'UTF-8') > 30
            || $requestId === ''
            || mb_strlen($requestId, 'UTF-8') > 120
            || !is_array($scope)
            || ($scope['approve_rectification'] ?? false) !== true
        ) {
            throw SifException::forbidden(
                'UC-074 requires resolved fiscal correction approval scope'
            );
        }

        $actor['actor_id'] = $actorId;
        $actor['fiscal_correction_role'] = $role;
        $actor['source_channel'] = $sourceChannel;
        $actor['request_id'] = $requestId;

        return $actor;
    }

    private function invoiceSnapshot(array $invoice): array
    {
        return [
            'uuid_factura' => (string) ($invoice['UUID_FACTURA'] ?? ''),
            'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
            'invoice_type' => (string) ($invoice['TIPUS_FACTURA'] ?? ''),
            'invoice_status' => (string) ($invoice['ESTAT_FACTURA'] ?? ''),
            'aeat_status' => (string) ($invoice['ESTAT_AEAT'] ?? ''),
            'total' => (string) ($invoice['TOTAL'] ?? ''),
        ];
    }
    /** Canonical, bounded proposal for the already-approved recipient-only rule. */
    public function proposeRecipientCorrection(array $actor, string $uuid, array $billing, string $facts, bool $previewOnly=false): array
    {
        $actor = $this->assertActor($actor);
        if (mb_strlen(trim($facts), 'UTF-8') < 12 || mb_strlen($facts, 'UTF-8') > 4000) {
            throw SifException::validation('Document the recipient correction facts');
        }
        $billing = self::normalizeBilling($billing);
        return $this->transactions->run(function (\PDO $db) use ($actor, $uuid, $billing, $facts,$previewOnly): array {
            $invoice = $this->invoices->findByUuid($db, $uuid, true);
            if ($invoice === null) throw SifException::notFound('Original invoice not found');
            $record = $this->originalFiscalRecord($db, $uuid, true);
            $this->sourceGuard->assertUsable($invoice, $record);
            try { $this->typeCompatibility->assertCompatible($invoice, 'R4'); }
            catch (SifException) { throw SifException::conflict('UC074_SOURCE_TYPE_NOT_SUPPORTED'); }
            $aeat = $this->aeatSnapshot($record);
            $source = $this->sourceFingerprints->calculate($invoice, $record);
            // Stable identity for equivalent requests, independent of transport/proposal UUID.
            $reference = 'UC074-RECIPIENT:' . substr($this->fingerprints->calculate([
                'uuid' => $uuid, 'billing' => $billing,
            ]), 0, 64);
            $correction = self::normalizeCorrection([
                'amount' => $invoice['TOTAL'] ?? null,
                'reason' => 'RECIPIENT_CORRECTION', 'mode' => 'SUBSTITUCIO',
                'reference' => $reference, 'concept' => 'Correcció de dades del destinatari',
                'billing' => $billing,
                'fiscal' => [
                    'import_base' => $invoice['IMPORT_BASE'] ?? null,
                    'taxable_base' => $invoice['BASE_IMPOSABLE'] ?? null,
                    'iva_regim' => $invoice['IVA_REGIM'] ?? null,
                    'iva_pct' => $invoice['IVA_PCT'] ?? null,
                    'iva_import' => $invoice['IVA_IMPORT'] ?? null,
                    'total' => $invoice['TOTAL'] ?? null,
                    'exemption_reason' => $invoice['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? null,
                ],
            ]);
            if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)&&GroupedUc004Coverage::isShared($db,$uuid,true)){
                $members=GroupedUc004Coverage::readAll($db,$uuid,true,true);
                $state=GroupedUc004Coverage::correctionState($db,$uuid,$members,true);
                if($state['history']!==[])throw SifException::conflict('Recipient substitution after grouped correction requires review');
                $correction['grouped_uc004_members']=[];
                foreach($members as $id=>$member)$correction['grouped_uc004_members'][]=['id_insc'=>$id,'final_amount'=>$member['TOTAL']];
            }
            $frozen = json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
            if(!isset($correction['grouped_uc004_members'])&&SpecialistRecipientRectificationLines::isSpecialist($frozen,$invoice)){
                $correction['fiscal_lines']=SpecialistRecipientRectificationLines::copy($frozen,$aeat);
            }elseif (count($aeat['record']['Desglose']['DetalleDesglose'] ?? []) > 1) {
                // Copy only explicitly classified frozen lines. Do not infer
                // per-line tax from a commercial total or browser fields.
                $frozen = json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
                $lines = $frozen['lines'] ?? null;
                if (!is_array($lines) || !array_is_list($lines) || $lines === [] || count($lines)>100) {
                    throw SifException::conflict('UC074_ORIGINAL_LINES_UNAVAILABLE');
                }
                $fields = array_flip(['concept','detail','taxable_base','iva_regim','iva_pct','iva_import',
                    'total','exemption_reason','tax_code','tax_regime_key','tax_qualification']);
                $correction['fiscal_lines'] = [];
                foreach ($lines as $line) {
                    if (!is_array($line)) throw SifException::conflict('Invalid frozen original line');
                    $correction['fiscal_lines'][] = array_intersect_key($line,$fields);
                }
            }
            $classification = $this->classification([
                'reason_code' => 'RECIPIENT_CORRECTION', 'invoice_type' => 'R4',
                'rectification_mode' => 'SUBSTITUCIO',
            ], $correction);
            $payload = $this->rectificationBuilder->forOriginalInvoice(
                $invoice, array_merge($correction, ['type' => 'R4']), $aeat
            );
            if(isset($correction['grouped_uc004_members']))$payload=GroupedUc004Coverage::prepareRectification($db,$uuid,$payload,$correction,true);
            $payload=SpecialistRectificationHistory::prepare($db,$invoice,$payload,$correction,true);
            $payload=(new InvoicePayloadValidator())->validate($payload);
            if (str_starts_with((string) $payload['totals']['total'],'-')) throw SifException::validation('Substitution requires a nonnegative final total');
            $this->assertClassificationSpecificPolicy($invoice, $correction, $classification, $payload);
            $fiscalChanged = false;
            foreach (['name'=>'BILLING_NOM_RAO','nif'=>'BILLING_NIF_CIF','address'=>'BILLING_ADRECA',
                'cp'=>'BILLING_CP','city'=>'BILLING_POBLACIO','province'=>'BILLING_PROVINCIA','country'=>'BILLING_PAIS'] as $field=>$column) {
                $before = trim((string) ($invoice[$column] ?? ''));
                $after = trim((string) ($payload['billing'][$field] ?? ''));
                if (in_array($field,['nif','country'],true)) { $before=strtoupper($before);$after=strtoupper($after); }
                if (!hash_equals($before,$after)) $fiscalChanged = true;
            }
            if (!$fiscalChanged) throw SifException::conflict('UC074_CONTACT_ONLY');
            // A transitional workspace may display the canonical fiscal
            // proposal without recording a classification or an approval.
            if($previewOnly)return ['ok'=>true,'state'=>'SIMULATION','classification'=>$classification,'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
                'billing'=>$payload['billing'],'totals'=>$payload['totals'],'lines'=>$payload['lines'],'facts'=>trim($facts)];
            $expires = time() + 900;
            $event = $this->auditEvents->append($db, [
                'request_id' => $actor['request_id'], 'correlation_id' => $actor['request_id'],
                'action' => 'FISCAL_CORRECTION_PROPOSED', 'result' => 'SUCCEEDED',
                'resource_type' => 'FACTURA', 'resource_id' => $uuid,
                'source_environment' => $this->sourceEnvironment, 'source_channel' => 'INTERNAL_API',
                'actor_type' => 'HUMAN', 'actor_id' => $actor['actor_id'],
                'actor_role' => $actor['fiscal_correction_role'], 'reason_code' => 'RECIPIENT_CORRECTION',
                'changeset' => ['proposal_version' => 1, 'classification' => $classification,
                    'correction' => $correction, 'source_fingerprint' => $source,
                    'correction_fingerprint' => $this->fingerprints->calculate($correction),
                    'expires_at' => $expires, 'facts' => trim($facts),
                    'preview'=>array_intersect_key($payload,array_flip(['billing','totals','lines']))+
                        ['num_visible_rectificada'=>$invoice['NUM_VISIBLE']]],
            ]);
            return ['ok' => true, 'state' => 'PROPOSED', 'proposal_uuid' => $event,
                'expires_at' => $expires, 'classification' => $classification,'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
                'totals' => $payload['totals'], 'billing' => $payload['billing'], 'lines'=>$payload['lines'], 'facts' => trim($facts)];
        });
    }

    /** Entire ordinary exempt course invoice only. This is a fiscal scope,
     * not a receipt or a member-money attribution. Never infer a mixed base
     * from the total; a single positive enrollment and its negative discounts
     * must reconcile exactly with the issued document. */
    public static function ordinaryDirectTotal(array $invoice,array $lines,array $aeat):?int
    {
        return self::ordinaryDirectTotalForState($invoice,$lines,$aeat,false);
    }

    /** Read-only coverage of the original after an already executed correction.
     * This is not an issuer or a proposal scope; emission remains ISSUED-only. */
    public static function ordinaryDirectReconciledTotal(array $invoice,array $lines,array $aeat):?int
    {
        return self::ordinaryDirectTotalForState($invoice,$lines,$aeat,true);
    }

    private static function ordinaryDirectTotalForState(array $invoice,array $lines,array $aeat,bool $reconciled):?int
    {
        if(($invoice['TIPUS_FACTURA']??null)!=='F1'
            ||!in_array($invoice['ESTAT_FACTURA']??null,$reconciled?['ISSUED','RECTIFIED']:['ISSUED'],true)
            ||in_array($invoice['SOURCE_CHANNEL']??null,['MIGRACIO','MIGRATION',null],true)
            ||($invoice['IVA_REGIM']??null)!=='EXEMPT'||count($lines)<1||count($lines)>31
            ||!is_array($aeat['record']['Desglose']['DetalleDesglose']??null)
            ||count($aeat['record']['Desglose']['DetalleDesglose'])!==1)return null;
        try{
            $total=\Prisma\Sif\Domain\DecimalAmount::cents($invoice['TOTAL']??null);
            if($total<=0||\Prisma\Sif\Domain\DecimalAmount::cents($invoice['IVA_PCT']??null)!==0
                ||\Prisma\Sif\Domain\DecimalAmount::cents($invoice['IVA_IMPORT']??null)!==0)return null;
            $sum=0;$enrollment=null;$positive=0;
            foreach($lines as $l){
                $c=\Prisma\Sif\Domain\DecimalAmount::cents($l['TOTAL']??null);
                $kind=$l['SOURCE_TYPE']??null;$id=$l['SOURCE_ID']??null;
                if($c>0){
                    if($kind!=='INSCRIPCIO'||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)||++$positive!==1)return null;
                    $enrollment=(string)$id;
                }
                $sum+=$c;
            }
            if($positive!==1||$sum!==$total)return null;
            foreach($lines as $l){
                $c=\Prisma\Sif\Domain\DecimalAmount::cents($l['TOTAL']);
                if($c>0)continue;
                $kind=$l['SOURCE_TYPE']??null;$id=$l['SOURCE_ID']??null;
                if($c>=0||!($kind==='INSCRIPCIO'&&(string)$id===$enrollment
                    ||in_array($kind,['DESCOMPTE','DISCOUNT',null,''],true)&&($id===null||(string)$id===$enrollment)))return null;
            }
            return $total;
        }catch(\InvalidArgumentException){return null;}
    }

    private function ordinaryScope(\PDO $db,array $invoice,array $aeat):?int
    {
        $uuid=$invoice['UUID_FACTURA'];
        $q=$db->prepare('SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 32 FOR UPDATE');
        $q->execute([$uuid]);$lines=$q->fetchAll(\PDO::FETCH_ASSOC);
        $total=self::ordinaryDirectTotal($invoice,$lines,$aeat);
        if($total===null)return null;
        // An existing rectification is recovered through the normal owner,
        // never proposed again via this first-rectification convenience path.
        $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE');
        $q->execute([$uuid]);
        return $q->fetchColumn()===false?$total:null;
    }

    private function assertOrdinaryCorrection(\PDO $db,array $invoice,array $record,array $correction,string $type):void
    {
        $uuid=$invoice['UUID_FACTURA'];$total=$this->ordinaryScope($db,$invoice,$this->aeatSnapshot($record));
        $frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $delta=\Prisma\Sif\Domain\DecimalAmount::cents($correction['amount']??null);
        if($total===null||$delta>=0||-$delta>$total||($correction['reason']??null)!=='ORDINARY_AMOUNT_CORRECTION'
            ||($correction['mode']??null)!=='DIFERENCIES'
            ||($correction['reference']??null)!=='UC074-ORDINARY:'.hash('sha256',$uuid.'|'.\Prisma\Sif\Domain\DecimalAmount::format($delta).'|'.$type)
            ||array_diff(array_keys($correction),['amount','mode','reason','concept','reference'])
            ||\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null
            ||GroupedUc004Coverage::isShared($db,$uuid,true)||SpecialistRecipientRectificationLines::isSpecialist($frozen,$invoice))
            throw SifException::conflict('UC074_ORDINARY_SCOPE_REVIEW');
    }

    private function proposeOrdinaryAmount(\PDO $db,array $actor,string $uuid,array $invoice,array $scope,
        string $mode,string $type,string $facts,bool $previewOnly):array
    {
        if(!array_is_list($scope)||count($scope)!==1||!is_array($scope[0]??null)||count($scope[0])!==2
            ||($scope[0]['invoice_total']??null)!==true||!is_string($scope[0]['final_amount']??null)
            ||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$scope[0]['final_amount'])!==1||$mode!=='DIFERENCIES')
            throw SifException::validation('Invalid ordinary amount correction');
        $record=$this->originalFiscalRecord($db,$uuid,true);
        $this->sourceGuard->assertUsable($invoice,$record);
        $this->typeCompatibility->assertCompatible($invoice,$type);
        $aeat=$this->aeatSnapshot($record);
        $frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $total=$this->ordinaryScope($db,$invoice,$aeat);
        if($total===null||SpecialistRecipientRectificationLines::isSpecialist($frozen,$invoice))
            throw SifException::conflict('UC074_ORDINARY_SCOPE_REVIEW');
        $final=\Prisma\Sif\Domain\DecimalAmount::cents($scope[0]['final_amount']);
        if($final<0||$final>=$total)throw SifException::validation('Final amount must reduce the ordinary invoice');
        $amount=\Prisma\Sif\Domain\DecimalAmount::format($final-$total);
        $correction=self::normalizeCorrection(['amount'=>$amount,'mode'=>$mode,'reason'=>'ORDINARY_AMOUNT_CORRECTION',
            'concept'=>'Rectificació d’import de la factura original',
            'reference'=>'UC074-ORDINARY:'.hash('sha256',$uuid.'|'.$amount.'|'.$type)]);
        $classification=$this->classification(['reason_code'=>'ORDINARY_AMOUNT_CORRECTION','invoice_type'=>$type,'rectification_mode'=>$mode],$correction);
        $this->assertOrdinaryCorrection($db,$invoice,$record,$correction,$classification['invoice_type']);
        $payload=(new InvoicePayloadValidator())->validate($this->rectificationBuilder->forOriginalInvoice($invoice,$correction+['type'=>$type],$aeat));
        $result=['ok'=>true,'state'=>'PREVIEW_ONLY','classification'=>$classification,'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
            'billing'=>$payload['billing'],'totals'=>$payload['totals'],'lines'=>$payload['lines'],'facts'=>trim($facts)];
        if($previewOnly)return $result;
        $existing=$this->proposalStatus($actor,$uuid);
        if(($existing['state']??null)==='PROPOSED'&&($existing['facts']??null)===trim($facts)
            &&GroupedUc004Coverage::sameCorrection($existing['correction']??null,$correction))
            return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$existing['proposal_uuid'],'expires_at'=>$existing['expires_at']]);
        $expires=time()+900;
        $event=$this->auditEvents->append($db,[
            'request_id'=>$actor['request_id'],'correlation_id'=>$actor['request_id'],'action'=>'FISCAL_CORRECTION_PROPOSED',
            'result'=>'SUCCEEDED','resource_type'=>'FACTURA','resource_id'=>$uuid,'source_environment'=>$this->sourceEnvironment,
            'source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'actor_role'=>$actor['fiscal_correction_role'],
            'reason_code'=>'ORDINARY_AMOUNT_CORRECTION','changeset'=>['proposal_version'=>1,'classification'=>$classification,'correction'=>$correction,
                'source_fingerprint'=>$this->sourceFingerprints->calculate($invoice,$record),'correction_fingerprint'=>$this->fingerprints->calculate($correction),
                'expires_at'=>$expires,'facts'=>trim($facts),'preview'=>array_intersect_key($result,array_flip(['billing','totals','lines','num_visible_rectificada']))],
        ]);
        return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$event,'expires_at'=>$expires]);
    }

    public function groupedMembers(array $actor,string $uuid):array
    {
        $this->assertActor($actor);
        return $this->transactions->run(function(\PDO $db)use($uuid):array{
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null){
                $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$uuid);
                $members=Uc004MultilineRectificationOwner::members($account);
                return ['ok'=>true,'members'=>$members,'modes'=>$members===[]?[]:['DIFERENCIES','SUBSTITUCIO'],'scope_kind'=>'FISCAL_LINES'];
            }
            if(!GroupedUc004Coverage::isShared($db,$uuid,true)){
                $invoice=$this->invoices->findByUuid($db,$uuid,true);
                if(!$invoice)return ['ok'=>true,'members'=>[],'modes'=>[]];
                $record=$this->originalFiscalRecord($db,$uuid,true);
                $this->sourceGuard->assertUsable($invoice,$record);
                $frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);$aeat=$this->aeatSnapshot($record);
                if(!SpecialistRecipientRectificationLines::isSpecialist($frozen,$invoice)){
                    $total=$this->ordinaryScope($db,$invoice,$aeat);
                    return ['ok'=>true,'scope_kind'=>'INVOICE_TOTAL','members'=>$total===null?[]:[[
                        'current_amount'=>\Prisma\Sif\Domain\DecimalAmount::format($total)]],
                        'modes'=>$total===null?[]:['DIFERENCIES']];
                }
                $state=SpecialistRectificationHistory::state($db,$invoice,$frozen,$aeat,true);
                $members=SpecialistRectificationHistory::members($invoice,$frozen,$aeat,$state);
                return ['ok'=>true,'members'=>$members,'modes'=>$members===[]?[]:['DIFERENCIES','SUBSTITUCIO'],'scope_kind'=>'FISCAL_LINES'];
            }
            $old=GroupedUc004Coverage::readAll($db,$uuid,true,true);
            $state=GroupedUc004Coverage::correctionState($db,$uuid,$old,true);
            $paid=GroupedUc004Coverage::paidByMember($db,$uuid,$old,true);
            $members=[];
            foreach($old as $id=>$row)$members[]=['id_insc'=>$id,'idpag'=>$row['IDPAG'],'original_amount'=>$row['TOTAL'],
                'current_amount'=>$state['balances'][$id],'paid'=>GroupedUc004Coverage::money($paid[$id])];
            return ['ok'=>true,'members'=>$members,'modes'=>$state['terminal']?[]:['DIFERENCIES','SUBSTITUCIO']];
        });
    }

    /** The browser selects members and final values; SIF derives the single
     * fiscal line and freezes the exact approval. No money movement here. */
    public function proposeGroupedCorrection(array $actor,string $uuid,array $scope,string $mode,string $type,string $facts,bool $previewOnly,?array $cancellation=null):array
    {
        $actor=$this->assertActor($actor);
        if(mb_strlen(trim($facts),'UTF-8')<12||mb_strlen($facts,'UTF-8')>4000)
            throw SifException::validation('Document the member correction facts');
        return $this->transactions->run(function(\PDO $db)use($actor,$uuid,$scope,$mode,$type,$facts,$previewOnly,$cancellation):array{
            $binding=null;
            if($cancellation!==null){
                $resolved=$this->cancellationScope($db,$actor,$cancellation['request_id'],$cancellation['id_insc']);
                $binding=$resolved['binding'];$uuid=$resolved['uuid'];
                $scope=[['id_insc'=>$binding['enrollment_id'],'final_amount'=>$cancellation['final_amount']]];
            }
            $invoice=$this->invoices->findByUuid($db,$uuid,true);
            if(!$invoice)throw SifException::conflict('Original invoice required');
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null){
                $record=$this->originalFiscalRecord($db,$uuid,true);$this->sourceGuard->assertUsable($invoice,$record);
                $this->typeCompatibility->assertCompatible($invoice,$type);
                $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$uuid);
                if($binding!==null){
                    $key='M:'.$binding['enrollment_id'];
                    $choice=array_values(array_filter(Uc004MultilineRectificationOwner::members($account),static fn($r)=>$r['target']===$key));
                    if(count($choice)!==1)throw SifException::conflict('UC004 cancellation member target unavailable');
                    $scope=[['line_index'=>$choice[0]['line_index'],'final_amount'=>$scope[0]['final_amount']]];
                }
                $correction=self::normalizeCorrection(Uc004MultilineRectificationOwner::correction($account,$scope,$mode,$type));
                $classification=$this->classification(['reason_code'=>'UC004_MULTILINE_CORRECTION','invoice_type'=>$type,'rectification_mode'=>$mode],$correction);
                $payload=$this->rectificationBuilder->forOriginalInvoice($invoice,$correction+['type'=>$type],$this->aeatSnapshot($record));
                $payload=(new InvoicePayloadValidator())->validate(Uc004MultilineRectificationOwner::prepare($db,$uuid,$payload,$correction,true));
                $result=['ok'=>true,'state'=>'PREVIEW_ONLY','classification'=>$classification,'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
                    'billing'=>$payload['billing'],'totals'=>$payload['totals'],'lines'=>$payload['lines'],'facts'=>trim($facts),'multiline_effect'=>$payload[Uc004MultilineRectificationOwner::PROOF]];
                if($binding!==null)$result['cancellation_request']=$binding['request_id'];
                if($previewOnly)return $result;
                if($binding!==null){
                    $existing=$this->proposalStatus($actor,$uuid);
                    if(($existing['state']??null)==='PROPOSED'&&($existing['facts']??null)===trim($facts)
                        &&GroupedUc004Coverage::sameCorrection($existing['cancellation_binding']??null,$binding)
                        &&GroupedUc004Coverage::sameCorrection($existing['correction']??null,$correction))
                        return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$existing['proposal_uuid'],'expires_at'=>$existing['expires_at']]);
                }
                $expires=time()+900;
                $event=$this->auditEvents->append($db,[
                    'request_id'=>$actor['request_id'],'correlation_id'=>$actor['request_id'],'action'=>'FISCAL_CORRECTION_PROPOSED','result'=>'SUCCEEDED',
                    'resource_type'=>'FACTURA','resource_id'=>$uuid,'source_environment'=>$this->sourceEnvironment,
                    'source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'actor_role'=>$actor['fiscal_correction_role'],
                    'reason_code'=>'UC004_MULTILINE_CORRECTION','changeset'=>['proposal_version'=>1,'classification'=>$classification,'correction'=>$correction,
                    'source_fingerprint'=>$this->sourceFingerprints->calculate($invoice,$record),'correction_fingerprint'=>$this->fingerprints->calculate($correction),
                    'expires_at'=>$expires,'facts'=>trim($facts),'cancellation_binding'=>$binding,'preview'=>array_intersect_key($result,array_flip(['billing','totals','lines','multiline_effect','num_visible_rectificada']))],
                ]);
                return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$event,'expires_at'=>$expires]);
            }
            if(!GroupedUc004Coverage::isShared($db,$uuid,true)){
                if($binding!==null)throw SifException::conflict('Cancellation requires its native grouped owner');
                if(isset($scope[0]['invoice_total']))return $this->proposeOrdinaryAmount($db,$actor,$uuid,$invoice,$scope,$mode,$type,$facts,$previewOnly);
                return $this->proposeSpecialistLineCorrection($db,$actor,$uuid,$invoice,$scope,$mode,$type,$facts,$previewOnly);
            }
            $record=$this->originalFiscalRecord($db,$uuid,true);
            $this->sourceGuard->assertUsable($invoice,$record);
            $this->typeCompatibility->assertCompatible($invoice,$type);
            $original=GroupedUc004Coverage::readAll($db,$uuid,true,true);
            $state=GroupedUc004Coverage::correctionState($db,$uuid,$original,true);
            if($state['terminal'])
                throw SifException::conflict('Grouped correction base already closed');
            $after=$state['balances'];$seen=[];$reduction=0;
            foreach($scope as $row){
                $id=$row['id_insc']??null;$value=$row['final_amount']??null;
                if(!is_int($id)||!isset($after[$id])||isset($seen[$id])||!is_string($value)||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$value)!==1)
                    throw SifException::validation('Invalid correction member');
                $before=(int)str_replace('.','',$after[$id]);$next=(int)str_replace('.','',$value);
                if($next>=$before)throw SifException::validation('Selected member must have a reduced amount');
                $seen[$id]=true;$reduction+=$before-$next;$after[$id]=$value;
            }
            if($reduction===0)throw SifException::validation('Select a member reduction');
            $final=array_sum(array_map(static fn($v)=>(int)str_replace('.','',$v),$after));
            $amount=$mode==='DIFERENCIES'?'-'.GroupedUc004Coverage::money($reduction):GroupedUc004Coverage::money($final);
            usort($scope,static fn($a,$b)=>$a['id_insc']<=>$b['id_insc']);
            $reference=GroupedUc004Coverage::proposalReference($uuid,$state['balances'],$scope,$mode,$type,$state['history']);
            $correction=self::normalizeCorrection(['amount'=>$amount,'reason'=>'GROUPED_MEMBER_CORRECTION','reference'=>$reference,'mode'=>$mode,
                'concept'=>'Rectificació: '.mb_substr((string)reset($original)['CONCEPTE'],0,165,'UTF-8'),'grouped_uc004_members'=>$scope]);
            $classification=$this->classification(['reason_code'=>'GROUPED_MEMBER_CORRECTION','invoice_type'=>$type,'rectification_mode'=>$mode],$correction);
            $payload=$this->rectificationBuilder->forOriginalInvoice($invoice,array_merge($correction,['type'=>$type]),$this->aeatSnapshot($record));
            $payload=GroupedUc004Coverage::prepareRectification($db,$uuid,$payload,$correction,true);
            $payload=(new InvoicePayloadValidator())->validate($payload);
            $result=['ok'=>true,'state'=>'PREVIEW_ONLY','classification'=>$classification,'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
                'billing'=>$payload['billing'],'totals'=>$payload['totals'],'lines'=>$payload['lines'],'facts'=>trim($facts),'member_effect'=>$payload['grouped_uc004_correction']];
            if($binding!==null)$result['cancellation_request']=$binding['request_id'];
            if($previewOnly)return $result;
            // Under the cancellation scope lock, reuse an equivalent pending
            // proposal after a lost response rather than create another event.
            if($binding!==null){
                $existing=$this->proposalStatus($actor,$uuid);
                if(($existing['state']??null)==='PROPOSED'&&($existing['facts']??null)===trim($facts)
                    &&GroupedUc004Coverage::sameCorrection($existing['cancellation_binding']??null,$binding)
                    &&GroupedUc004Coverage::sameCorrection($existing['correction']??null,$correction))
                    return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$existing['proposal_uuid'],'expires_at'=>$existing['expires_at']]);
            }
            $expires=time()+900;
            $event=$this->auditEvents->append($db,[
                'request_id'=>$actor['request_id'],'correlation_id'=>$actor['request_id'],
                'action'=>'FISCAL_CORRECTION_PROPOSED','result'=>'SUCCEEDED','resource_type'=>'FACTURA','resource_id'=>$uuid,
                'source_environment'=>$this->sourceEnvironment,'source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN',
                'actor_id'=>$actor['actor_id'],'actor_role'=>$actor['fiscal_correction_role'],'reason_code'=>'GROUPED_MEMBER_CORRECTION',
                'changeset'=>['proposal_version'=>1,'classification'=>$classification,'correction'=>$correction,
                    'source_fingerprint'=>$this->sourceFingerprints->calculate($invoice,$record),
                    'correction_fingerprint'=>$this->fingerprints->calculate($correction),'expires_at'=>$expires,'facts'=>trim($facts),
                    'cancellation_binding'=>$binding,'preview'=>array_intersect_key($result,array_flip(['billing','totals','lines','member_effect','num_visible_rectificada']))],
            ]);
            return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$event,'expires_at'=>$expires]);
        });
    }

    /** Reuse the same UC074 proposal journal and UC005 terminal, with an
     * explicit fiscal line selection rather than fictional enrollment IDs. */
    private function proposeSpecialistLineCorrection(\PDO $db,array $actor,string $uuid,array $invoice,array $scope,string $mode,string $type,string $facts,bool $previewOnly):array
    {
        $record=$this->originalFiscalRecord($db,$uuid,true);
        $this->sourceGuard->assertUsable($invoice,$record);
        $this->typeCompatibility->assertCompatible($invoice,$type);
        $aeat=$this->aeatSnapshot($record);$frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $state=SpecialistRectificationHistory::state($db,$invoice,$frozen,$aeat,true);
        $correction=self::normalizeCorrection(SpecialistRectificationHistory::correction($invoice,$frozen,$aeat,$state,$scope,$mode,$type));
        $classification=$this->classification(['reason_code'=>'SPECIALIST_LINE_CORRECTION','invoice_type'=>$type,'rectification_mode'=>$mode],$correction);
        $payload=SpecialistRectificationHistory::attach($this->rectificationBuilder->forOriginalInvoice($invoice,$correction+['type'=>$type],$aeat),$state,$correction);
        $payload=(new InvoicePayloadValidator())->validate($payload);
        $result=['ok'=>true,'state'=>'PREVIEW_ONLY','classification'=>$classification,'num_visible_rectificada'=>$invoice['NUM_VISIBLE'],
            'billing'=>$payload['billing'],'totals'=>$payload['totals'],'lines'=>$payload['lines'],'facts'=>trim($facts),
            'specialist_line_effect'=>$payload['specialist_line_correction']];
        if($previewOnly)return $result;
        $expires=time()+900;
        $event=$this->auditEvents->append($db,[
            'request_id'=>$actor['request_id'],'correlation_id'=>$actor['request_id'],'action'=>'FISCAL_CORRECTION_PROPOSED',
            'result'=>'SUCCEEDED','resource_type'=>'FACTURA','resource_id'=>$uuid,'source_environment'=>$this->sourceEnvironment,
            'source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'actor_role'=>$actor['fiscal_correction_role'],
            'reason_code'=>'SPECIALIST_LINE_CORRECTION','changeset'=>['proposal_version'=>1,'classification'=>$classification,'correction'=>$correction,
                'source_fingerprint'=>$this->sourceFingerprints->calculate($invoice,$record),'correction_fingerprint'=>$this->fingerprints->calculate($correction),
                'expires_at'=>$expires,'facts'=>trim($facts),'preview'=>array_intersect_key($result,array_flip(['billing','totals','lines','num_visible_rectificada','specialist_line_effect']))],
        ]);
        return array_replace($result,['state'=>'PROPOSED','proposal_uuid'=>$event,'expires_at'=>$expires]);
    }

    /** Resolve the exact case and member from SIF, never from browser fiscal
     * identities. Recheck under the same lock at explicit UC074 approval. */
    private function cancellationScope(\PDO $db,array $actor,string $request,int $id):array
    {
        $cases=new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new \Prisma\Sif\Domain\UuidGenerator());
        $cases->lockTransitionalScope($db,$id,$request);
        $case=$cases->findByRequestId($db,$request,true);
        if(!$case||$case['ACTOR_ID']!==$actor['actor_id']||(int)$case['ENROLLMENT_ID']!==$id
            ||$case['STATE']!=='DECISION_REQUIRED')
            throw SifException::conflict('Cancellation proposal requires the original open actor-owned review');
        $stored=json_decode((string)$case['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
        $reader=new EnrollmentCancellationSnapshotService($db,new \Prisma\Sif\Repository\InvoiceReadRepository(),
            new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()));
        $live=$reader->resolve($id);
        if(!EnrollmentCancellationPreviewService::sameSnapshot($stored,$live)||($live['fund_attribution_review_required']??null)!==false
            ||($live['invoice_before_payment_detected']??null)!==true||($live['invoice_count']??null)!==1)
            throw SifException::conflict('Refresh cancellation review before fiscal proposal');
        $root=$live['fiscal_roots'][0]??[];
        if(($root['enrollment_attribution']??null)!=='GROUPED_UC004_MEMBER'||($root['estat_factura']??null)!=='ISSUED'
            ||!is_string($root['uuid_factura']??null)||($root['member_fiscal_net']??'0.00')==='0.00'
            ||!is_string($case['SNAPSHOT_HASH']??null))
            throw SifException::conflict('No outstanding grouped member fiscal scope');
        return ['uuid'=>$root['uuid_factura'],'binding'=>['request_id'=>$request,'enrollment_id'=>$id,
            'snapshot_hash'=>$case['SNAPSHOT_HASH'],'original'=>$root['uuid_factura']]];
    }

    /** Consume a persisted UC074 approval; never infer fiscal policy from its label. */
    public function approvedRectificationContext(array $actor, string $uuid, ?string $decisionUuid = null): array
    {
        // Reading an already approved execution context is not a new UC074
        // approval: preserve the separate UC005 capability boundary.
        if (!is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === ''
            || !is_array($actor['rectification_scope'] ?? null)
            || ($actor['rectification_scope']['preview'] ?? false) !== true
            || !is_string($actor['rectification_role'] ?? null) || trim($actor['rectification_role']) === '') {
            throw SifException::forbidden('Resolved UC005 preview scope is required for approval context');
        }
        $read = new \Prisma\Sif\Repository\InvoiceReadRepository();
        $event = $decisionUuid === null
            ? $read->latestFiscalCorrectionDecision($this->db, $uuid)
            : $this->decisions->findApprovedByUuid($this->db, $decisionUuid);
        if ($event === null) return ['ok' => true, 'state' => 'NONE'];
        // Resolve the full event through the existing strict boundary. A historical
        // read projection alone never authorizes execution.
        $event = $this->decisions->findApprovedByUuid($this->db, (string) $event['UUID_EVENT']);
        if ($event === null || ($event['RESOURCE_TYPE'] ?? '') !== 'FACTURA'
            || ($event['RESOURCE_ID'] ?? '') !== $uuid
            || ($event['ACTION'] ?? '') !== 'FISCAL_CORRECTION_CLASSIFIED'
            || ($event['RESULT'] ?? '') !== 'SUCCEEDED'
            || strtoupper((string) ($event['SOURCE_ENVIRONMENT'] ?? '')) !== $this->sourceEnvironment) {
            throw SifException::conflict('Approval context does not belong to this invoice/environment');
        }
        $stored = json_decode((string) $event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($stored['correction'] ?? null)) {
            throw SifException::conflict('Approved correction snapshot is unavailable');
        }
        $correction = $stored['correction'];
        $decisionUuid = strtolower((string) $event['UUID_EVENT']);
        if (!hash_equals((string) ($stored['correction_fingerprint'] ?? ''), $this->fingerprints->calculate($correction))) {
            throw SifException::conflict('Approved correction snapshot changed');
        }
        $execution = $read->findRectificationExecutionByDecisionEvent($this->db, $decisionUuid);
        if ($execution !== null) {
            // Recovery of a committed result is not a new authorization. Keep it
            // available after policy/source drift; the channel cannot issue it again.
            $historical = $this->guard->assertRectification((array) ($stored['classification'] ?? []),$correction);
            return ['ok'=>true,'state'=>'APPROVED','context_kind'=>'APPROVED_RECTIFICATION',
                'approval_context_uuid'=>$decisionUuid,'decision_event_uuid'=>$decisionUuid,
                'classification'=>$historical,'correction'=>$correction,
                'billing'=>$correction['billing']??null,'totals'=>$correction['fiscal']??['total'=>$correction['amount']??null],
                'execution'=>['decision_event_uuid'=>$decisionUuid,
                    'audit_event_uuid'=>strtolower((string)$execution['UUID_EVENT']),
                    'result'=>strtoupper((string)$execution['RESULT']),
                    'uuid_factura_rectificativa'=>strtolower((string)$execution['RESOURCE_ID'])]];
        }
        $classification = (new FiscalCorrectionDecisionResolver(
            $this->decisions, $this->guard, $this->fingerprints,
            $this->policyVersion, $this->sourceEnvironment, true
        ))->resolve($this->db, $decisionUuid, $uuid, $correction);
        $invoice = $this->invoices->findByUuid($this->db, $uuid);
        if ($invoice === null) throw SifException::notFound('Original invoice not found');
        $original = $this->originalFiscalRecord($this->db, $uuid, false);
        $payload = $this->rectificationBuilder->forOriginalInvoice(
            $invoice, array_merge($correction, ['type' => $classification['invoice_type']]), $this->aeatSnapshot($original)
        );
        if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)||isset($correction['grouped_uc004_members']))
            $payload=GroupedUc004Coverage::prepareRectification($this->db,$uuid,$payload,$correction,false);
        $payload=SpecialistRectificationHistory::prepare($this->db,$invoice,$payload,$correction,false);
        $this->assertClassificationSpecificPolicy($invoice, $correction, $classification, $payload);
        $result = ['ok' => true, 'state' => 'APPROVED', 'context_kind' => 'APPROVED_RECTIFICATION',
            'approval_context_uuid' => $decisionUuid, 'decision_event_uuid' => $decisionUuid,
            'classification' => $classification, 'correction' => $correction,
            'billing' => $payload['billing'], 'totals' => $payload['totals'],
            'facts' => (string) ($stored['approval_evidence']['business_facts'] ?? $stored['business_facts'] ?? '')];
        return $result;
    }

    /** Resume by actor+invoice, never by a browser-selected approval/snapshot. */
    public function proposalStatus(array $actor, string $uuid): array
    {
        $actor = $this->assertActor($actor);
        $stmt = $this->db->prepare("SELECT * FROM sif_audit_event
            WHERE ACTION = 'FISCAL_CORRECTION_PROPOSED' AND RESOURCE_TYPE = 'FACTURA' AND RESOURCE_ID = ?
            AND ACTOR_ID = ? AND SOURCE_ENVIRONMENT = ? ORDER BY ID DESC LIMIT 1");
        $stmt->execute([$uuid, $actor['actor_id'], $this->sourceEnvironment]);
        $event = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event)) return ['ok' => true, 'state' => 'NONE'];
        $result=$this->proposalResult($actor,$uuid,$event);
        // Cancellation reuse already owns the source lock and compares the
        // freshly built correction. Do not start a nested transaction.
        if($result['state']!=='PROPOSED'||$this->db->inTransaction())return $result;
        $stored=json_decode($event['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        // Rebuild even older recipient proposals with no stored preview.
        // Never recover stale figures as an approvable classification.
        try{
            $candidate=$this->proposeRectification($actor,$uuid,$result['correction'],
                array_intersect_key($result['classification'],array_flip(['reason_code','invoice_type','rectification_mode'])));
        }catch(SifException $e){
            if(!in_array($e->getCode(),[404,409,422],true))throw $e;
            unset($result['preview']);return array_replace($result,['state'=>'STALE']);
        }
        if(!hash_equals($stored['source_fingerprint'],$candidate['source_fingerprint'])
            ||!hash_equals($stored['correction_fingerprint'],$candidate['correction_fingerprint'])
            ||$result['expires_at']<time()){
            unset($result['preview']);return array_replace($result,['state'=>'STALE']);
        }
        $result['preview']=$candidate['preview'];
        return $result;
    }

    public function approveProposal(array $actor, string $uuid, string $proposalUuid): array
    {
        $actor = $this->assertActor($actor);
        $stmt = $this->db->prepare("SELECT * FROM sif_audit_event
            WHERE UUID_EVENT = ? AND ACTION = 'FISCAL_CORRECTION_PROPOSED'");
        $stmt->execute([$proposalUuid]);
        $event = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event)) throw SifException::notFound('Proposal not found');
        $proposal = $this->proposalResult($actor, $uuid, $event);
        if ($proposal['state'] === 'APPROVED') return $proposal;
        if ($proposal['state'] !== 'PROPOSED') throw SifException::conflict('Proposal expired; request a new proposal');
        $stored = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $classification = $stored['classification'];
        $result = $this->approveRectification($actor, $uuid, $stored['correction'], [
            'reason_code' => $classification['reason_code'], 'invoice_type' => $classification['invoice_type'],
            'rectification_mode' => $classification['rectification_mode'],
        ], ['causation_id' => $proposalUuid, 'expected_source_fingerprint' => $stored['source_fingerprint'],
            'proposal_expires_at' => $stored['expires_at'],'cancellation_binding'=>$stored['cancellation_binding']??null]);
        return array_merge($result, ['state' => 'APPROVED', 'proposal_uuid' => $proposalUuid, 'facts' => $stored['facts']]);
    }

    private function proposalResult(array $actor, string $uuid, array $event): array
    {
        if (($event['RESOURCE_TYPE'] ?? '') !== 'FACTURA' || ($event['RESOURCE_ID'] ?? '') !== $uuid || ($event['ACTOR_ID'] ?? '') !== $actor['actor_id']
            || ($event['SOURCE_ENVIRONMENT'] ?? '') !== $this->sourceEnvironment) {
            throw SifException::forbidden('Proposal does not belong to this actor/invoice/environment');
        }
        $stored = json_decode((string) $event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
        if (($stored['proposal_version'] ?? null) !== 1
            || !is_array($stored['correction'] ?? null)
            || !hash_equals((string) ($stored['correction_fingerprint'] ?? ''), $this->fingerprints->calculate($stored['correction']))) {
            throw SifException::conflict('Proposal contract/policy changed');
        }
        $stmt = $this->db->prepare("SELECT * FROM sif_audit_event WHERE CAUSATION_ID = ?
            AND ACTION IN ('FISCAL_CORRECTION_CLASSIFIED', 'FISCAL_CORRECTION_CLASSIFICATION_REUSED')
            AND RESOURCE_TYPE = 'FACTURA' AND ACTOR_ID = ? AND RESOURCE_ID = ? AND SOURCE_ENVIRONMENT = ?
            AND RESULT IN ('SUCCEEDED','REUSED') ORDER BY ID DESC LIMIT 1");
        $stmt->execute([$event['UUID_EVENT'], $actor['actor_id'], $uuid, $this->sourceEnvironment]);
        $approval = $stmt->fetch(\PDO::FETCH_ASSOC);
        $base = ['ok' => true, 'proposal_uuid' => $event['UUID_EVENT'], 'expires_at' => $stored['expires_at'],
            'classification' => $stored['classification'], 'correction' => $stored['correction'], 'facts' => $stored['facts']];
        if(is_array($stored['cancellation_binding']??null))$base['cancellation_binding']=$stored['cancellation_binding'];
        if(is_array($stored['preview']??null))$base['preview']=$stored['preview'];
        if (is_array($approval)) {
            $changes = json_decode($approval['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
            $decisionUuid = $changes['decision_event_uuid'] ?? $approval['UUID_EVENT'];
            $result = array_merge($base, ['state' => 'APPROVED', 'decision_event_uuid' => $decisionUuid]);
            // The invoice read model exposes its latest decision, which can belong
            // to another operator. Recover this proposal's exact execution instead.
            $execution = (new \Prisma\Sif\Repository\InvoiceReadRepository())
                ->findRectificationExecutionByDecisionEvent($this->db, $decisionUuid);
            if ($execution !== null) {
                $result['execution'] = [
                    'decision_event_uuid' => $decisionUuid,
                    'audit_event_uuid' => strtolower((string) $execution['UUID_EVENT']),
                    'result' => strtoupper((string) $execution['RESULT']),
                    'uuid_factura_rectificativa' => strtolower((string) $execution['RESOURCE_ID']),
                ];
            }
            return $result;
        }
        return array_merge($base, ['state' => ($stored['classification']['policy_version'] ?? '') === $this->policyVersion
            && is_int($stored['expires_at'] ?? null) && $stored['expires_at'] >= time() ? 'PROPOSED' : 'EXPIRED']);
    }
}



