<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC-074: explicit human classification of a fiscal *record* correction.
 * This does not create a RegistroAnulacion or RegistroAlta and cannot bypass
 * FiscalRecordService's own in-transaction transition checks.
 */
final class FiscalRecordUc074ApprovalService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private FiscalRecordRepository $records,
        private FiscalRecordPayloadBuilder $payloads,
        private SifAuditEventRepository $audit,
        private FiscalCorrectionSourceFingerprint $sources,
        private FiscalRecordUc074Fingerprint $requests,
        private string $environment,
        private string $policyVersion,
        private array $allowedRecordTypes,
        private array $allowedReasonsByType,
        private ?FiscalRecordUc074SubsanationSourceVerifier $subsanationSourceVerifier = null
    ) {
        $this->environment = strtoupper(trim($this->environment));
        $this->policyVersion = trim($this->policyVersion);
        $this->allowedRecordTypes = array_values(array_unique(array_map(
            static fn (string $type): string => strtoupper(trim($type)),
            $this->allowedRecordTypes
        )));
    }

    public function approve(
        \PDO $db,
        array $actor,
        string $invoiceUuid,
        string $recordType,
        array $input,
        array $evidence,
        string $requestId
    ): array {
        if (($actor['fiscal_correction_scope']['approve_record_correction'] ?? false) !== true
            || trim((string) ($actor['fiscal_correction_role'] ?? '')) === ''
        ) {
            throw SifException::forbidden('UC-074 fiscal record classification requires an approved role');
        }
        if ($this->environment === '' || $this->environment === 'UNKNOWN'
            || $this->policyVersion === '' || strlen($this->policyVersion) > 40
            || $this->allowedRecordTypes === []
        ) {
            throw SifException::unavailable('UC-074 fiscal record classification policy not configured');
        }

        $invoiceUuid = strtolower(trim($invoiceUuid));
        $recordType = strtoupper(trim($recordType));
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $transportId = trim((string) ($actor['request_id'] ?? ''));
        $requestId = trim($requestId);
        if (!in_array($recordType, $this->allowedRecordTypes, true)
            || !in_array($recordType, ['ANULACIO', 'SUBSANACIO'], true)
        ) {
            throw SifException::forbidden('UC-074 fiscal record classification type not allowed');
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $invoiceUuid) !== 1
            || $actorId === '' || strlen($actorId) > 120
            || $transportId === '' || strlen($transportId) > 120
            || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $requestId) !== 1
        ) {
            throw SifException::validation('Invalid UC-074 fiscal record approval identity');
        }
        foreach (['legal_basis', 'business_facts'] as $key) {
            if (!is_string($evidence[$key] ?? null)
                || strlen(trim($evidence[$key])) < 12
                || strlen(trim($evidence[$key])) > ($key === 'legal_basis' ? 2000 : 4000)
            ) {
                throw SifException::validation('UC-074 fiscal record approval evidence is insufficient');
            }
        }
        if (array_diff(array_keys($evidence), ['legal_basis', 'business_facts']) !== []) {
            throw SifException::validation('Unexpected UC-074 fiscal record evidence');
        }

        if ($db->inTransaction()) {
            throw SifException::conflict('UC-074 fiscal record approval requires an independent transaction');
        }
        $lockName = 'sif:uc074:' . substr(hash('sha256', $requestId), 0, 48);
        $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('UC-074 fiscal record approval key is already locked');
        }

        $primaryError = null;
        try {
            if ($db->beginTransaction() !== true) {
                throw SifException::unavailable('UC-074 approval transaction could not start');
            }
            try {
                // Reuse an immutable approval by its functional key BEFORE
                // checking the latest fiscal record: the prior approval may
                // already have been consumed by a queued ANULACIO/SUBSANACIO.
                $existingStmt = $db->prepare(
                    "SELECT UUID_EVENT, ACTOR_ID, ACTOR_ROLE, RESULT, RESOURCE_TYPE,
                            RESOURCE_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON
                     FROM sif_audit_event
                     WHERE REQUEST_ID = ? AND ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
                     ORDER BY ID LIMIT 1 FOR UPDATE"
                );
                $existingStmt->execute([$requestId]);
                $existing = $existingStmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($existing)) {
                    $stored = json_decode((string) ($existing['CHANGESET_JSON'] ?? ''), true);
                    $storedClassification = is_array($stored)
                        ? ($stored['classification'] ?? null) : null;
                    $approvedCauses = $this->allowedReasonsByType[$recordType] ?? [];
                    if (strtoupper((string) ($existing['RESULT'] ?? '')) !== 'SUCCEEDED'
                        || strtoupper((string) ($existing['RESOURCE_TYPE'] ?? '')) !== 'FACTURA'
                        || (string) ($existing['ACTOR_ROLE'] ?? '') !== (string) $actor['fiscal_correction_role']
                        || strtolower((string) ($existing['RESOURCE_ID'] ?? '')) !== $invoiceUuid
                        || (string) ($existing['ACTOR_ID'] ?? '') !== $actorId
                        || strtoupper((string) ($existing['SOURCE_ENVIRONMENT'] ?? '')) !== $this->environment
                        || !is_array($storedClassification)
                        || ($storedClassification['record_type'] ?? null) !== $recordType
                        || ($storedClassification['decision'] ?? null) !== (
                            $recordType === 'ANULACIO' ? 'REGISTER_CANCELLATION' : 'REGISTER_SUBSANATION'
                        )
                        || ($storedClassification['source_uc'] ?? null) !== 'UC-74'
                        || ($storedClassification['policy_version'] ?? null) !== $this->policyVersion
                        || !is_array($approvedCauses)
                        || !in_array((string) ($storedClassification['reason_code'] ?? ''),
                            array_map(static fn (string $cause): string => strtoupper(trim($cause)), $approvedCauses),
                            true)
                        || ($stored['request_fingerprint'] ?? null) !== $this->requests->calculate($recordType, $input)
                        || ($stored['approval_evidence'] ?? null) !== [
                            'legal_basis' => trim($evidence['legal_basis']),
                            'business_facts' => trim($evidence['business_facts']),
                        ]
                    ) {
                        throw SifException::conflict('UC-074 approval key reused with different record evidence');
                    }
                    if ($db->commit() !== true) {
                        throw SifException::unavailable('UC-074 approval commit not confirmed; reconcile before retry');
                    }
                    return [
                        'ok' => true,
                        'decision_event_uuid' => strtolower((string) $existing['UUID_EVENT']),
                        'idempotency_reused' => true,
                        'classification' => $storedClassification,
                    ];
                }

                $invoice = $this->invoices->findByUuid($db, $invoiceUuid, true);
                if ($invoice === null
                    || strtoupper((string) ($invoice['ESTAT_FACTURA'] ?? '')) === 'HISTORICAL'
                    || strtoupper((string) ($invoice['ESTAT_AEAT'] ?? '')) === 'NO_VERIFACTU'
                ) {
                    throw SifException::conflict('UC-074 requires an existing VERIFACTU invoice');
                }
                $previous = $this->records->latestForInvoice($db, $invoiceUuid, true);
                if ($previous === null) {
                    throw SifException::conflict('UC-074 requires a prior fiscal record');
                }
                $delivery = $this->records->queueStateForRecord(
                    $db, $invoiceUuid, (int) $previous['FISCAL_ORDER'], true
                );
                $previous['QUEUE_STATUS'] = $delivery['status'] ?? null;
                $previous['QUEUE_ATTEMPTS'] = $delivery['attempts'] ?? null;

                // The common UC074 proposal can bind its source before this
                // transaction starts. Revalidate it under the same locks as
                // the new approval; a writer rejection is too late to prevent
                // appending an already stale human classification. Exact
                // approval replays have returned above before this check.
                if (array_key_exists('expected_source_fingerprint', $input)) {
                    $expectedSource = $input['expected_source_fingerprint'];
                    if (!is_string($expectedSource)
                        || preg_match('/^[a-f0-9]{64}$/D', $expectedSource) !== 1
                        || !hash_equals($expectedSource, $this->sources->calculate($invoice, $previous))) {
                        throw SifException::conflict('Fiscal record source changed after the approved proposal');
                    }
                }

                $payload = $recordType === 'ANULACIO'
                    ? $this->payloads->cancellation($invoice, $previous, $input)
                    : $this->payloads->subsanation($invoice, $previous, $input);
                $payload = (new FiscalRecordUc075CancellationOrigin())->restore(
                    $db, $invoice, $previous, $payload
                );
                // UC-074 may not approve a synthetic fiscal record with no
                // verifiable native AEAT RegistroAlta original.
                (new FiscalRecordUc074AeatOriginGuard())->assertOfficial($payload, $invoice);
                if ($recordType === 'SUBSANACIO') {
                    ($this->subsanationSourceVerifier
                        ?? new FiscalRecordUc074SubsanationSourceUnavailable())
                        ->assertAuthoritative($db, $invoice, $previous, $input);
                }
                (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);

                // The fiscal record engine can validate modes technically,
                // but the business/fiscal reasons require their own reviewed
                // allowlist. Empty configuration is a hard refusal.
                $causes = $this->allowedReasonsByType[$recordType] ?? [];
                $reason = strtoupper(trim((string) $payload['reason']));
                if (!is_array($causes)
                    || !in_array($reason, array_map(
                        static fn (string $code): string => strtoupper(trim($code)),
                        $causes
                    ), true)
                ) {
                    throw SifException::forbidden('UC-074 fiscal record reason is not approved for this type');
                }

                $classification = [
                    'decision' => $recordType === 'ANULACIO'
                        ? 'REGISTER_CANCELLATION' : 'REGISTER_SUBSANATION',
                    'source_uc' => 'UC-74',
                    'reason_code' => (string) $payload['reason'],
                    'policy_version' => $this->policyVersion,
                    'record_type' => $recordType,
                    'record_mode' => $recordType === 'ANULACIO'
                        ? $payload['cancellation_mode'] : $payload['subsanation_kind'],
                    'source_fiscal_order' => (int) $previous['FISCAL_ORDER'],
                    'previous_aeat_state' => strtoupper(trim((string) ($previous['ESTAT_AEAT'] ?? ''))),
                    'previous_queue_status' => strtoupper(trim((string) ($previous['QUEUE_STATUS'] ?? ''))),
                    'previous_queue_attempts' => $previous['QUEUE_ATTEMPTS'] === null
                        ? null : (int) $previous['QUEUE_ATTEMPTS'],
                ];
                $changeset = [
                    'classification' => $classification,
                    'source_fingerprint' => $this->sources->calculate($invoice, $previous),
                    'request_fingerprint' => $this->requests->calculate($recordType, $input),
                    'approval_evidence' => [
                        'legal_basis' => trim($evidence['legal_basis']),
                        'business_facts' => trim($evidence['business_facts']),
                    ],
                ];
                // Recover the identical approved command after a lost ACK or
                // a handoff to another authorized executor. Browser narratives
                // are never the authority for the approved fiscal operation.
                $changeset['approved_record_input'] = $input;

                $uuidEvent = $this->audit->append($db, [
                    'request_id' => $requestId,
                    'correlation_id' => $transportId,
                    'action' => 'FISCAL_CORRECTION_CLASSIFIED',
                    'result' => 'SUCCEEDED',
                    'resource_type' => 'FACTURA',
                    'resource_id' => $invoiceUuid,
                    'source_environment' => $this->environment,
                    'source_channel' => 'INTERNAL_API',
                    'actor_type' => 'HUMAN',
                    'actor_id' => $actorId,
                    'actor_role' => (string) $actor['fiscal_correction_role'],
                    'reason_code' => $classification['reason_code'],
                    'changeset' => $changeset,
                ]);
                if ($db->commit() !== true) {
                    throw SifException::unavailable('UC-074 approval commit not confirmed; reconcile before retry');
                }

                return [
                    'ok' => true,
                    'decision_event_uuid' => strtolower($uuidEvent),
                    'idempotency_reused' => false,
                    'classification' => $classification,
                ];
            } catch (\Throwable $e) {
                try {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                } catch (\Throwable) {
                    // Keep the approval/COMMIT failure as the primary error.
                }
                throw $e;
            }
        } catch (\Throwable $error) {
            $primaryError = $error;
            throw $error;
        } finally {
            try {
                if ($db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]) !== true) {
                    throw SifException::unavailable('UC-074 approval lock release unconfirmed; reconcile before retry');
                }
            } catch (\Throwable $cleanup) {
                if ($primaryError === null) {
                    throw SifException::unavailable('UC-074 approval lock release unconfirmed; reconcile before retry');
                }
            }
        }
    }
}
