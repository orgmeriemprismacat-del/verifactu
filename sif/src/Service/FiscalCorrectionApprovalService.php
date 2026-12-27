<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC-074 explicit HUMAN fiscal classification approval.
 * No heuristic derives R1/R3/R4 from an economic refund or a cancellation.
 */
final class FiscalCorrectionApprovalService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private SifAuditEventRepository $audit,
        private FiscalCorrectionDecisionGuard $guard,
        private FiscalRectificationTypeCompatibility $types,
        private FiscalCorrectionSourceGuard $sourceGuard,
        private FiscalCorrectionSourceFingerprint $sourceFingerprints,
        private RectificationDecisionFingerprint $correctionFingerprints,
        private string $environment
    ) {
    }

    public function approve(
        \PDO $db,
        array $actor,
        string $uuidInvoice,
        array $correction,
        array $classification,
        array $evidence,
        ?string $approvalRequestId = null,
        ?string $expectedSourceFingerprint = null
    ): array {
        if (($actor['fiscal_correction_scope']['approve_rectification'] ?? false) !== true
            || trim((string) ($actor['fiscal_correction_role'] ?? '')) === ''
        ) {
            throw SifException::forbidden('UC-074 requires an approved fiscal classification role');
        }

        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $transportRequestId = trim((string) ($actor['request_id'] ?? ''));
        $requestId = trim((string) ($approvalRequestId ?? $transportRequestId));
        $uuidInvoice = trim($uuidInvoice);
        if ($actorId === '' || $requestId === '' || $transportRequestId === ''
            || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $requestId) !== 1
            || $uuidInvoice === ''
        ) {
            throw SifException::validation('UC-074 actor, request and invoice identity are required');
        }

        $legalBasis = trim((string) ($evidence['legal_basis'] ?? ''));
        $businessFacts = trim((string) ($evidence['business_facts'] ?? ''));
        if (mb_strlen($legalBasis, 'UTF-8') < 12 || mb_strlen($legalBasis, 'UTF-8') > 2000
            || mb_strlen($businessFacts, 'UTF-8') < 12
            || mb_strlen($businessFacts, 'UTF-8') > 4000
        ) {
            throw SifException::validation(
                'UC-074 requires documented legal basis and factual justification'
            );
        }

        // Share the dedicated producer's normalization before fingerprinting.
        // Only server-owned ignored fields may be removed; unknown executable
        // fields must not silently disappear from the approved snapshot.
        $fields = ['amount', 'reason', 'mode', 'concept', 'detail', 'reference',
            'operation_description', 'billing', 'fiscal', 'fiscal_lines', 'grouped_uc004_members', Uc004MultilineRectificationOwner::FIELD];
        $ignored = ['created_by', 'user', 'usuari', 'aeat_header', 'aeat_fields',
            'type', 'tipus_factura', 'year'];
        if (array_diff(array_keys($correction), $fields, $ignored) !== []) {
            throw SifException::validation('Unsupported UC-074 correction snapshot fields');
        }
        $snapshot = FiscalCorrectionClassifier::normalizeCorrection(
            array_intersect_key($correction, array_flip($fields))
        );
        $resolved = $this->guard->assertRectification($classification, $snapshot);
        $fingerprint = $this->correctionFingerprints->calculate($snapshot);
        if ($db->inTransaction()) {
            throw SifException::conflict('UC-074 approval requires an independent transaction');
        }

        // sif_audit_event.REQUEST_ID is indexed but NOT unique. A shared,
        // MySQL-session advisory lock serializes the functional approval key
        // even when concurrent requests target DIFFERENT source invoices.
        // The lock name stays below MySQL's 64-character limit.
        $lockName = 'sif:uc074:' . substr(hash('sha256', $requestId), 0, 48);
        $lockStatement = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lockStatement->execute([$lockName]);
        if ((int) $lockStatement->fetchColumn() !== 1) {
            throw SifException::conflict('UC-074 approval request is currently locked');
        }

        try {
            $db->beginTransaction();
            try {
                $invoice = $this->invoices->findByUuid($db, $uuidInvoice, true);
            if ($invoice === null) {
                throw SifException::validation('UC-074 source invoice does not exist');
            }
            $fiscalRecord = $this->invoices->findLatestFiscalRecordByUuid(
                $db, $uuidInvoice, true
            );
            if ($fiscalRecord === null) {
                throw SifException::conflict('UC-074 original fiscal ALTA is missing');
            }

            $this->sourceGuard->assertUsable($invoice, $fiscalRecord);
            $this->types->assertCompatible($invoice, $resolved['invoice_type']);

            $originalPayload = json_decode((string) ($fiscalRecord['PAYLOAD_JSON'] ?? ''), true);
            $originalAeat = is_array($originalPayload) ? ($originalPayload['aeat'] ?? null) : null;
            $validationPayload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $invoice,
                array_merge($snapshot, ['type' => $resolved['invoice_type']]),
                is_array($originalAeat) ? $originalAeat : null
            );
            if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)||isset($snapshot['grouped_uc004_members']))
                $validationPayload=GroupedUc004Coverage::prepareRectification($db,$uuidInvoice,$validationPayload,$snapshot,true);
            if ($resolved['rectification_mode'] === 'SUBSTITUCIO'
                && str_starts_with((string) $validationPayload['totals']['total'], '-')) {
                throw SifException::validation('UC-074 substitution requires a corrected final total');
            }

            $sourceFingerprint = $this->sourceFingerprints->calculate(
                $invoice, $fiscalRecord
            );
            if ($expectedSourceFingerprint !== null
                && (preg_match('/^[a-f0-9]{64}$/D', $expectedSourceFingerprint) !== 1
                    || !hash_equals($sourceFingerprint, $expectedSourceFingerprint))
            ) {
                throw SifException::conflict('UC-074 fiscal source changed after human review');
            }
            $stmt = $db->prepare(
                "SELECT UUID_EVENT, RESOURCE_ID, ACTOR_ID, CHANGESET_JSON
                 FROM sif_audit_event
                 WHERE REQUEST_ID = ? AND ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
                 ORDER BY ID LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$requestId]);
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($existing)) {
                $stored = json_decode(
                    (string) ($existing['CHANGESET_JSON'] ?? ''), true
                );
                if (($existing['RESOURCE_ID'] ?? '') !== $uuidInvoice
                    || ($existing['ACTOR_ID'] ?? '') !== $actorId
                    || !is_array($stored)
                    || !is_array($stored['classification'] ?? null)
                    || (new PayloadIdempotencyValidator())->calculateHash(['classification' => $stored['classification']])
                        !== (new PayloadIdempotencyValidator())->calculateHash(['classification' => $resolved])
                    || ($stored['correction_fingerprint'] ?? '') !== $fingerprint
                    || ($stored['source_fingerprint'] ?? '') !== $sourceFingerprint
                    || !is_array($stored['correction'] ?? null)
                    || !hash_equals($fingerprint, $this->correctionFingerprints->calculate($stored['correction']))
                    || ($stored['approval_evidence']['legal_basis'] ?? '') !== $legalBasis
                    || ($stored['approval_evidence']['business_facts'] ?? '') !== $businessFacts
                ) {
                    throw SifException::conflict('UC-074 approval request reused with different evidence');
                }
                $db->commit();
                return [
                    'ok' => true,
                    'decision_event_uuid' => (string) $existing['UUID_EVENT'],
                    'idempotency_reused' => true,
                    'classification' => $resolved,
                    'correction_fingerprint' => $fingerprint,
                ];
            }

            $eventUuid = $this->audit->append($db, [
                'request_id' => $requestId,
                'correlation_id' => $transportRequestId,
                'action' => 'FISCAL_CORRECTION_CLASSIFIED',
                'result' => 'SUCCEEDED',
                'resource_type' => 'FACTURA',
                'resource_id' => $uuidInvoice,
                'source_environment' => $this->environment,
                'source_channel' => 'INTERNAL_API',
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actorId,
                'actor_role' => (string) $actor['fiscal_correction_role'],
                'reason_code' => $resolved['reason_code'],
                'changeset' => [
                    'classification' => $resolved,
                    'correction_fingerprint' => $fingerprint,
                    'source_fingerprint' => $sourceFingerprint,
                    'correction' => $snapshot,
                    'approval_evidence' => [
                        'legal_basis' => $legalBasis,
                        'business_facts' => $businessFacts,
                    ],
                ],
            ]);
            $db->commit();
            return [
                'ok' => true,
                'decision_event_uuid' => $eventUuid,
                'idempotency_reused' => false,
                'classification' => $resolved,
                'correction_fingerprint' => $fingerprint,
            ];
            } catch (\Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $exception;
            }
        } finally {
            // The lock is session-scoped and must never leak into the next
            // request served on a persistent connection.
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }
}
