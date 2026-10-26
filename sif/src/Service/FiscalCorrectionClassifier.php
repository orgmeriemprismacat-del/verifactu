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
        $correction = $this->normalizeCorrection($correction);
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
            $payload = $this->rectificationBuilder->forOriginalInvoice(
                $invoice,
                array_merge($correction, ['type' => $classification['invoice_type'],
                    'created_by' => $actor['actor_id']]),
                $this->aeatSnapshot($record)
            );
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
                ])),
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

        $correction = $this->normalizeCorrection($correction);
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
            $sourceFingerprint = $this->sourceFingerprints->calculate(
                $invoice,
                $originalFiscalRecord
            );

            // A classification can only be exposed to UC-005 when the currently
            // supported rectification builder can execute the approved snapshot.
            $validationInput = $correction;
            $validationInput['type'] = $classification['invoice_type'];
            $validationPayload = $this->rectificationBuilder->forOriginalInvoice(
                $invoice,
                $validationInput,
                $originalAeat
            );
            $this->assertClassificationSpecificPolicy(
                $invoice,
                $correction,
                $classification,
                $validationPayload
            );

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
                    $this->moneyString($originalValue, 'original ' . $field),
                    $this->moneyString($totals[$field] ?? null, 'corrected ' . $field)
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

    private function normalizeCorrection(array $correction): array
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

        $correction['amount'] = $this->moneyString(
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
            if (!array_key_exists($field, $correction) || $correction[$field] === null) {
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
            $correction['billing'] = $this->normalizeBilling($correction['billing']);
        }
        if (array_key_exists('fiscal', $correction)) {
            $correction['fiscal'] = $this->normalizeFiscal($correction['fiscal']);
        }

        return $correction;
    }

    private function normalizeBilling(mixed $billing): array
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

    private function normalizeFiscal(mixed $fiscal): array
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
            $fiscal[$field] = $this->moneyString(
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
        }

        return $fiscal;
    }

    private function moneyString(mixed $value, string $field): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw SifException::validation('Invalid UC-074 ' . $field);
        }

        $text = str_replace(',', '.', trim((string) $value));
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
}
