<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC-074: record a HUMAN decision that a bounded business operation requires
 * no change to fiscal invoice/record. No monetary/fiscal mutation is executed.
 * Source operation verification by its owning UC remains a separate boundary.
 */
final class FiscalNoEffectApprovalService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private SifAuditEventRepository $audit,
        private OperationalEventRepository $operational,
        private FiscalCorrectionSourceGuard $sourceGuard,
        private FiscalCorrectionSourceFingerprint $sourceFingerprints,
        private FiscalNoEffectApprovalPolicy $policy,
        private FiscalNoEffectSourceVerifier $sourceVerifier,
        private FiscalNoEffectSourceEvidenceGuard $sourceEvidenceGuard,
        private string $environment
    ) {
        $this->environment = strtoupper(trim($environment));
    }

    public function approve(
        \PDO $db,
        array $actor,
        string $invoiceUuid,
        array $proposal,
        string $approvalRequestId
    ): array {
        if (($actor['fiscal_correction_scope']['approve_no_fiscal_effect'] ?? false) !== true
            || trim((string) ($actor['fiscal_correction_role'] ?? '')) === ''
        ) {
            throw SifException::forbidden('UC-074 no-effect approval requires a distinct resolved scope');
        }
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $transportId = trim((string) ($actor['request_id'] ?? ''));
        $approvalRequestId = trim($approvalRequestId);
        $invoiceUuid = strtolower(trim($invoiceUuid));
        if ($this->environment === '' || $this->environment === 'UNKNOWN') {
            throw SifException::unavailable('UC-074 environment is not configured');
        }
        if ($actorId === '' || strlen($actorId) > 120
            || $transportId === '' || strlen($transportId) > 120
            || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $approvalRequestId) !== 1
            || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $invoiceUuid
            ) !== 1
        ) {
            throw SifException::validation('UC-074 no-effect actor, request or invoice UUID is invalid');
        }

        // Validate policy and human attestation BEFORE any transaction/lock.
        $decision = $this->policy->classify($proposal);
        if ($db->inTransaction()) {
            throw SifException::conflict('UC-074 no-effect approval requires its own transaction');
        }

        // Shared advisory key with rectification approvals prevents cross-type
        // replay of the same business request ID (REQUEST_ID is not UNIQUE).
        $lockName = 'sif:uc074:' . substr(hash('sha256', $approvalRequestId), 0, 48);
        $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('UC-074 approval request is currently locked');
        }

        try {
            $db->beginTransaction();
            try {
                $invoice = $this->invoices->findByUuid($db, $invoiceUuid, true);
                $record = $this->invoices->findLatestFiscalRecordByUuid($db, $invoiceUuid, true);
                if ($invoice === null || $record === null) {
                    throw SifException::conflict('UC-074 no-effect requires an existing SIF invoice and fiscal record');
                }

                if (in_array(
                    strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? ''))),
                    ['CANCELLED', 'RECTIFIED'],
                    true
                )) {
                    throw SifException::conflict('UC-074 no-effect source requires fiscal review');
                }
                $this->sourceGuard->assertUsable($invoice, $record);
                $sourceFingerprint = $this->sourceFingerprints->calculate($invoice, $record);
                // A validated invoice ALTA is necessary but not sufficient:
                // the owning business UC must also attest to its real,
                // unchanged operation from an authoritative server source.
                $proof = $this->sourceVerifier->verify(
                    $db, $invoice, $record, $decision['classification']
                );
                $businessFingerprint = $this->sourceEvidenceGuard->assertVerified(
                    $proof,
                    $decision['classification'],
                    $invoiceUuid,
                    $sourceFingerprint
                );

                $stmt = $db->prepare(
                    "SELECT UUID_EVENT, RESOURCE_ID, ACTOR_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON
                     FROM sif_audit_event
                     WHERE REQUEST_ID = ? AND ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
                     ORDER BY ID LIMIT 1 FOR UPDATE"
                );
                $stmt->execute([$approvalRequestId]);
                $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($existing)) {
                    $saved = json_decode((string) ($existing['CHANGESET_JSON'] ?? ''), true);
                    if (strtolower((string) ($existing['RESOURCE_ID'] ?? '')) !== $invoiceUuid
                        || (string) ($existing['ACTOR_ID'] ?? '') !== $actorId
                        || strtoupper((string) ($existing['SOURCE_ENVIRONMENT'] ?? '')) !== $this->environment
                        || !is_array($saved)
                        || ($saved['classification'] ?? null) !== $decision['classification']
                        || ($saved['approval_evidence'] ?? null) !== $decision['approval_evidence']
                        || ($saved['source_fingerprint'] ?? null) !== $sourceFingerprint
                        || ($saved['business_source_fingerprint'] ?? null) !== $businessFingerprint
                    ) {
                        throw SifException::conflict('UC-074 approval request reused with different fiscal evidence');
                    }
                    $db->commit();
                    return [
                        'ok' => true,
                        'decision_event_uuid' => strtolower((string) $existing['UUID_EVENT']),
                        'idempotency_reused' => true,
                        'classification' => $decision['classification'],
                        'source_fingerprint' => $sourceFingerprint,
                    ];
                }

                $classification = $decision['classification'];
                $changeset = [
                    'classification' => $classification,
                    'source_fingerprint' => $sourceFingerprint,
                    'business_source_fingerprint' => $businessFingerprint,
                    'approval_evidence' => $decision['approval_evidence'],
                ];
                $operationUuid = $this->operational->append($db, [
                    'operation_type' => 'FISCAL_CORRECTION_CLASSIFICATION',
                    'source_type' => 'FACTURA',
                    'source_id' => $invoice['ID'] ?? null,
                    'uuid_factura' => $invoiceUuid,
                    'fiscal_impact' => 'NONE',
                    'economic_impact' => 'NONE',
                    'status' => 'APPROVED',
                    'reason_code' => $classification['reason_code'],
                    'before_snapshot' => [
                        'uuid_factura' => $invoiceUuid,
                        'num_visible' => $invoice['NUM_VISIBLE'] ?? null,
                    ],
                    'after_snapshot' => $changeset,
                    'actor_type' => 'HUMAN',
                    'actor_id' => $actorId,
                    'actor_role' => (string) $actor['fiscal_correction_role'],
                    'source_channel' => 'INTERNAL_API',
                    'correlation_id' => $transportId,
                    'occurred_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                        ->format('Y-m-d H:i:s'),
                ]);
                $eventUuid = $this->audit->append($db, [
                    'request_id' => $approvalRequestId,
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
                $db->commit();
                return [
                    'ok' => true,
                    'decision_event_uuid' => strtolower($eventUuid),
                    'operational_event_uuid' => strtolower($operationUuid),
                    'idempotency_reused' => false,
                    'classification' => $classification,
                    'source_fingerprint' => $sourceFingerprint,
                ];
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }
}
