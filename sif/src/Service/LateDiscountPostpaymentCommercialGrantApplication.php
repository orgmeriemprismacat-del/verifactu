<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 internal application service: one DB transaction owns commercial
 * approval terms, reviewed evidence, commercial grant, coverage, and link.
 * Does not perform AEAT, refund, credit, paylink or notification operations.
 *
 * Caller MUST construct the preparation service with two trusted,
 * independently approved case sources, never with arbitrary HTTP fields.
 */
final class LateDiscountPostpaymentCommercialGrantApplication
{
    public function __construct(
        private LateDiscountPostpaymentEvidencePreparationService $preparation,
        private LateDiscountPostpaymentApprovalJournal $journal
    ) {}

    public function execute(
        \PDO $db, string $intakeRequestId, string $approvalId,
        string $approvalRequestId, int $idInsc, string $uuidPayment
    ): array {
        if ($db->inTransaction()) {
            throw new \LogicException(
                'UC090 commercial grant owns its SIF transaction, not an inherited one.'
            );
        }
        if ($db->beginTransaction() !== true) {
            throw new \RuntimeException('UC090 commercial grant could not begin transaction.');
        }
        try {
            $result = $this->journal->prepareAndRecordFromIntakeWithCoverage(
                $db, $this->preparation, $intakeRequestId,
                $approvalId, $approvalRequestId, $idInsc, $uuidPayment
            );
            if (($result['status'] ?? null) !== 'PENDING_FISCAL_REVIEW'
                || ($result['intake_binding']['status'] ?? null) !== 'BOUND_PENDING_FISCAL'
                || ($result['prepared_evidence']['commercial_grant_recorded'] ?? null) !== true
                || ($result['fiscal_effect_authorized'] ?? null) !== false
                || ($result['financial_effect_authorized'] ?? null) !== false
                || !is_int($result['candidate_reduction_cents'] ?? null)
                || $result['candidate_reduction_cents'] < 1) {
                throw new \DomainException('UC090 commercial grant has no complete ACK.');
            }
            if ($db->commit() !== true) {
                throw new \RuntimeException('UC090 commercial grant could not commit.');
            }
            // Historical commercial grant only; never claim consent or money.
            return [
                'status' => 'PENDING_FISCAL_REVIEW',
                'approval_id' => $approvalId,
                'intake_request_id' => $intakeRequestId,
                'reused' => $result['reused'] ?? false,
                'prepared_evidence_reused' => $result['prepared_evidence']['reused'] ?? false,
                'candidate_reduction_cents' => $result['candidate_reduction_cents'],
                'fiscal_effect_authorized' => false,
                'financial_effect_authorized' => false,
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                try {
                    $db->rollBack();
                } catch (\Throwable $rollbackError) {
                    throw new \RuntimeException(
                        'UC090 rollback could not be verified; reconcile SIF before retry.',
                        0, $error
                    );
                }
            }
            throw $error;
        }
    }
}
