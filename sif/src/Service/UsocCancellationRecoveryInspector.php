<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only recovery inspection for the UC-013 cancellation saga.
 *
 * A recorded REFUND is not independent bank settlement evidence.
 * This class never writes, retries or corrects fiscal/economic records.
 */
final class UsocCancellationRecoveryInspector
{
    public function inspect(\PDO $db, string $requestId): array
    {
        $requestId = trim($requestId);
        if ($requestId === '' || strlen($requestId) > 120) {
            throw SifException::validation('USOC recovery inspection requires a request ID');
        }

        $stmt = $db->prepare(
            'SELECT REQUEST_ID, ID_INSC, IDPAG, ACTOR_ID, STATE, REVIEW_REASON,
                    REQUEST_JSON, PLAN_JSON, RESULT_JSON
             FROM usoc_lifecycle_execution WHERE REQUEST_ID = ?'
        );
        $stmt->execute([$requestId]);
        $execution = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($execution)) {
            throw SifException::notFound('USOC cancellation execution not found');
        }

        $request = $this->decoded($execution['REQUEST_JSON'] ?? null, 'request');
        $plan = $this->decoded($execution['PLAN_JSON'] ?? null, 'plan');
        $result = $this->decodedOrEmpty($execution['RESULT_JSON'] ?? null);
        $progress = (array) ($result['payer_progress'] ?? $result['payers'] ?? []);
        $actions = [];
        foreach ((array) ($plan['actions'] ?? []) as $action) {
            if (is_array($action)) {
                $role = trim((string) ($action['payer_role'] ?? ''));
                if ($role !== '') {
                    $actions[$role] = $action;
                }
            }
        }

        $warnings = [];
        $payers = [];
        foreach (['student', 'entity'] as $role) {
            $decision = (array) ($request[$role] ?? []);
            $action = (array) ($actions[$role] ?? []);
            $checkpoint = (array) ($progress[$role] ?? []);
            $invoice = trim((string) ($action['invoice_uuid'] ?? ''));

            $rectificationKey = 'RECTIFICATIVA|REF:' .
                $this->stableKey($requestId, $role, 'RECT');
            $refundKey = $this->stableKey($requestId, $role, 'REFUND');

            $issuedR = $this->byKey(
                $db,
                'SELECT f.UUID_FACTURA AS UUID, f.NUM_VISIBLE AS REFERENCE,
                        f.TIPUS_FACTURA, f.TIPUS_SERIE, f.TOTAL,
                        (SELECT COUNT(*)
                           FROM factura_rectificacio r
                          WHERE r.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA
                        ) AS SOURCE_LINK_COUNT,
                        (SELECT MIN(r.UUID_FACTURA_RECTIFICADA)
                           FROM factura_rectificacio r
                          WHERE r.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA
                        ) AS SOURCE_INVOICE_UUID
                 FROM factura f
                 WHERE f.IDEMPOTENCY_KEY = ?',
                $rectificationKey
            );
            $rectificationFiscalRecord = null;
            $rectificationAltaVerified = false;
            if (is_array($issuedR)) {
                $fiscalStmt = $db->prepare(
                    "SELECT TIPUS_REGISTRE, HASH_FACT, PAYLOAD_JSON, ESTAT_AEAT
                     FROM factura_registres
                     WHERE UUID_FACTURA = ?
                     ORDER BY FISCAL_ORDER DESC LIMIT 1"
                );
                $fiscalStmt->execute([(string) $issuedR['UUID']]);
                $rectificationFiscalRecord = $fiscalStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
                if ($rectificationFiscalRecord !== null) {
                    $fiscalJson = json_decode(
                        (string) ($rectificationFiscalRecord['PAYLOAD_JSON'] ?? ''),
                        true
                    );
                    $rectificationAltaVerified =
                        strtoupper((string) ($rectificationFiscalRecord['TIPUS_REGISTRE'] ?? '')) === 'ALTA'
                        && preg_match(
                            '/^[0-9a-f]{64}$/Di',
                            (string) ($rectificationFiscalRecord['HASH_FACT'] ?? '')
                        ) === 1
                        && is_array($fiscalJson)
                        && ($fiscalJson['aeat']['type'] ?? null) === 'RegistroAlta'
                        && isset($fiscalJson['aeat']['record'])
                        && is_array($fiscalJson['aeat']['record']);
                }
            }

            $recordedRefund = $this->byKey(
                $db,
                'SELECT UUID_PAYMENT AS UUID, TIPUS_MOVIMENT AS MOVEMENT_TYPE,
                        ESTAT AS PAYMENT_STATUS, IMPORT AS PAYMENT_AMOUNT
                 FROM payment_transaction WHERE IDEMPOTENCY_KEY = ?',
                $refundKey
            );

            $uuidRefund = trim((string) ($recordedRefund['UUID'] ?? ''));
            $refundAllocation = null;
            $refundExitSummary = null;
            if ($uuidRefund !== '') {
                $allocationStmt = $db->prepare(
                    "SELECT COUNT(*) AS ALLOCATION_COUNT,
                            COALESCE(SUM(IMPORT_ASSIGNAT),0) AS ALLOCATION_TOTAL,
                            COALESCE(SUM(
                                CASE WHEN UUID_FACTURA = ? AND
                                    TIPUS_ASSIGNACIO = 'INVOICE_REFUND'
                                THEN IMPORT_ASSIGNAT ELSE 0 END
                            ),0) AS SOURCE_INVOICE_ALLOCATION
                     FROM payment_allocation WHERE UUID_PAYMENT = ?"
                );
                $allocationStmt->execute([$invoice, $uuidRefund]);
                $refundAllocation = $allocationStmt->fetch(\PDO::FETCH_ASSOC) ?: null;

                $exitStmt = $db->prepare(
                    "SELECT COUNT(*) AS EXIT_COUNT,
                            COALESCE(SUM(IMPORT),0) AS EXIT_TOTAL
                     FROM enrollment_fund_movement
                     WHERE UUID_PAYMENT = ? AND MOVEMENT_TYPE = 'REFUND_EXIT'"
                );
                $exitStmt->execute([$uuidRefund]);
                $refundExitSummary = $exitStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            }
            $ledgerExit = $uuidRefund === '' ? null : $this->byKey(
                $db,
                "SELECT m.UUID_MOVEMENT AS UUID, m.UUID_FACTURA, m.ID_INSC_ORIGEN,
                        m.IMPORT, m.CURRENCY,
                        EXISTS (
                            SELECT 1 FROM enrollment_fund_movement rev
                            WHERE rev.MOVEMENT_TYPE = 'REVERSAL'
                              AND rev.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
                        ) AS IS_REVERSED
                 FROM enrollment_fund_movement m
                 WHERE m.UUID_PAYMENT = ? AND m.MOVEMENT_TYPE = 'REFUND_EXIT'",
                $uuidRefund
            );

            $provenance = $ledgerExit === null ? null : $this->refundProvenance(
                $db, (string) $ledgerExit['UUID'], $invoice, (int) $execution['ID_INSC']
            );

            $requiresR = ($decision['fiscal_action'] ?? null) === 'RECTIFY';
            $decisionEventUuid = strtolower(trim((string) ($decision['uc74_decision_event_uuid'] ?? '')));
            $fiscalEvidence = $decisionEventUuid === '' ? null : $this->byKey(
                $db,
                "SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                        CHANGESET_JSON
                 FROM sif_audit_event WHERE UUID_EVENT = ?",
                $decisionEventUuid
            );
            $fiscalClassification = $fiscalEvidence === null
                ? []
                : json_decode((string) ($fiscalEvidence['CHANGESET_JSON'] ?? '{}'), true);
            $fiscalClassification = is_array($fiscalClassification)
                && is_array($fiscalClassification['classification'] ?? null)
                ? $fiscalClassification['classification']
                : [];
            $approvedRType = strtoupper(trim((string) ($fiscalClassification['invoice_type'] ?? '')));
            $approvalValid = $fiscalEvidence !== null
                && (string) ($fiscalEvidence['ACTION'] ?? '') === 'FISCAL_CORRECTION_CLASSIFIED'
                && (string) ($fiscalEvidence['RESULT'] ?? '') === 'SUCCEEDED'
                && (string) ($fiscalEvidence['RESOURCE_TYPE'] ?? '') === 'FACTURA'
                && (string) ($fiscalEvidence['RESOURCE_ID'] ?? '') === $invoice
                && (string) ($fiscalClassification['source_uc'] ?? '') === 'UC-74'
                && in_array($approvedRType, ['R1','R3','R4'], true);
            if ($requiresR && $approvalValid) {
                try {
                    // Re-resolve the exact classified correction and the
                    // immutable source fingerprint; matching type/UUID alone
                    // is NOT enough to attest fiscal authorization.
                    $correction = (new UsocCancellationFiscalApprovalService())
                        ->correctionForPayer(
                            $requestId,
                            (string) ($execution['ACTOR_ID'] ?? ''),
                            $role,
                            $decision
                        );
                    $resolved = (new FiscalCorrectionDecisionResolver(
                        new \Prisma\Sif\Repository\FiscalCorrectionDecisionRepository(),
                        new FiscalCorrectionDecisionGuard()
                    ))->resolve($db, $decisionEventUuid, $invoice, $correction);
                    $approvalValid = ($resolved['invoice_type'] ?? null) === $approvedRType
                        && preg_match(
                            '/^[a-f0-9]{64}$/D',
                            (string) ($resolved['source_fingerprint'] ?? '')
                        ) === 1;
                } catch (\Throwable) {
                    $approvalValid = false;
                }
            }
            if ($requiresR && !$approvalValid) {
                $warnings[] = $role . ':UC074_APPROVAL_MISSING_OR_WRONG_SOURCE';
            }
            if ($requiresR && $issuedR !== null
                && $approvedRType !== ''
                && strtoupper((string) ($issuedR['TIPUS_FACTURA'] ?? '')) !== $approvedRType
            ) {
                $warnings[] = $role . ':RECTIFICATION_TYPE_DIFFERS_FROM_UC074';
            }
            $requiresRefund = ($decision['economic_action'] ?? null) === 'REFUND';
            $uuidR = trim((string) ($issuedR['UUID'] ?? ''));
            $checkpointR = trim((string) ($checkpoint['uuid_rectifying_invoice'] ?? ''));
            $checkpointRefund = trim((string) ($checkpoint['uuid_refund_payment'] ?? ''));

            if ($requiresR && $uuidR === '') {
                $warnings[] = $role . ':FISCAL_NOT_FOUND';
            }
            if ($requiresR && $uuidR !== '' && !$rectificationAltaVerified) {
                $warnings[] = $role . ':RECTIFICATION_FISCAL_ALTA_MISSING_OR_INVALID';
            }
            if ($uuidR !== '' && $checkpointR !== '' && $uuidR !== $checkpointR) {
                $warnings[] = $role . ':FISCAL_CHECKPOINT_CONFLICT';
            } elseif ($uuidR !== '' && $checkpointR === '') {
                $warnings[] = $role . ':FISCAL_CHECKPOINT_LAG';
            }
            if ($requiresR && $issuedR !== null && (
                (string) ($issuedR['SOURCE_INVOICE_UUID'] ?? '') !== $invoice
                || (int) ($issuedR['SOURCE_LINK_COUNT'] ?? 0) !== 1
                || strtoupper((string) ($issuedR['TIPUS_SERIE'] ?? '')) !== 'R'
                || $this->moneyCents((string) ($issuedR['TOTAL'] ?? '0.00'))
                    !== $this->moneyCents((string) ($decision['rectification_amount'] ?? '0.00'))
            )) {
                $warnings[] = $role . ':RECTIFICATION_SOURCE_OR_AMOUNT_MISMATCH';
            }
            if (!$requiresR && $uuidR !== '') {
                $warnings[] = $role . ':UNEXPECTED_RECTIFICATION_FOR_DECISION';
            }
            if ($requiresRefund && $uuidRefund === '') {
                $warnings[] = $role . ':REFUND_NOT_FOUND';
            }
            if (!$requiresRefund && $uuidRefund !== '') {
                $warnings[] = $role . ':UNEXPECTED_REFUND_FOR_DECISION';
            }
            if ($uuidRefund !== '' && $checkpointRefund !== '' && $uuidRefund !== $checkpointRefund) {
                $warnings[] = $role . ':REFUND_CHECKPOINT_CONFLICT';
            } elseif ($uuidRefund !== '' && $checkpointRefund === '') {
                $warnings[] = $role . ':REFUND_CHECKPOINT_LAG';
            }
            if ($uuidRefund !== '' && $ledgerExit === null) {
                $warnings[] = $role . ':REFUND_EXIT_MISSING';
            }

            // A posted REFUND is only internally coherent if the complete
            // payment amount is assigned to this exact original invoice,
            // and there is exactly one matching fund exit for that payment.
            $paymentCents = $uuidRefund !== ''
                ? $this->moneyCents((string) ($recordedRefund['PAYMENT_AMOUNT'] ?? '0.00'))
                : 0;
            $expectedRefundCents = $requiresRefund
                ? $this->moneyCents((string) ($decision['refund_amount'] ?? '0.00'))
                : 0;
            if ($requiresRefund && $uuidRefund !== ''
                && ($paymentCents <= 0 || $paymentCents !== $expectedRefundCents)
            ) {
                $warnings[] = $role . ':REFUND_AMOUNT_DIFFERS_FROM_APPROVED_DECISION';
            }
            $allocationVerified = $uuidRefund !== ''
                && $refundAllocation !== null
                && $paymentCents > 0
                && strtoupper((string) ($recordedRefund['MOVEMENT_TYPE'] ?? '')) === 'REFUND'
                && $requiresRefund
                && $paymentCents === $expectedRefundCents
                && (int) $refundAllocation['ALLOCATION_COUNT'] >= 1
                && $this->moneyCents((string) $refundAllocation['ALLOCATION_TOTAL']) === $paymentCents
                && $this->moneyCents((string) $refundAllocation['SOURCE_INVOICE_ALLOCATION']) === $paymentCents
                && $ledgerExit !== null
                && $refundExitSummary !== null
                && (int) $refundExitSummary['EXIT_COUNT'] === 1
                && $this->moneyCents((string) $refundExitSummary['EXIT_TOTAL']) === $paymentCents;
            if ($uuidRefund !== '' && !$allocationVerified) {
                $warnings[] = $role . ':REFUND_ALLOCATION_OR_EXIT_TOTAL_MISMATCH';
            }
            if ($uuidRefund !== ''
                && strtoupper((string) ($recordedRefund['MOVEMENT_TYPE'] ?? '')) !== 'REFUND'
            ) {
                $warnings[] = $role . ':PAYMENT_MOVEMENT_IS_NOT_REFUND';
            }
            if ($uuidRefund !== '' && strtoupper((string) ($recordedRefund['PAYMENT_STATUS'] ?? '')) !== 'CONFIRMED') {
                $warnings[] = $role . ':INTERNAL_REFUND_NOT_CONFIRMED';
            }
            if ($ledgerExit !== null && (int) ($ledgerExit['IS_REVERSED'] ?? 0) !== 0) {
                $warnings[] = $role . ':REFUND_EXIT_REVERSED';
            }
            if ($ledgerExit !== null && (
                (string) ($ledgerExit['UUID_FACTURA'] ?? '') !== $invoice
                || (int) ($ledgerExit['ID_INSC_ORIGEN'] ?? 0) !== (int) $execution['ID_INSC']
                || strtoupper((string) ($ledgerExit['CURRENCY'] ?? '')) !== 'EUR'
            )) {
                $warnings[] = $role . ':REFUND_EXIT_WRONG_ORIGIN';
            }
            if ($ledgerExit !== null && (
                $provenance === null
                || (int) ($ledgerExit['IS_REVERSED'] ?? 0) !== 0
                || strtoupper((string) ($ledgerExit['CURRENCY'] ?? '')) !== 'EUR'
                || (int) $provenance['bad_edges'] > 0
                || (int) $provenance['edge_count'] < 1
                || $this->moneyCents((string) $provenance['covered_amount'])
                    !== $this->moneyCents((string) $ledgerExit['IMPORT'])
            )) {
                $warnings[] = $role . ':REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER';
            }

            $payers[$role] = [
                'source_invoice_uuid' => $invoice !== '' ? $invoice : null,
                'uc74_decision_event_uuid' => $decisionEventUuid !== '' ? $decisionEventUuid : null,
                'uc74_approval_source_verified' => $requiresR ? $approvalValid : null,
                'uc74_approved_invoice_type' => $approvedRType !== '' ? $approvedRType : null,
                'issued_rectification_type' => $issuedR['TIPUS_FACTURA'] ?? null,
                'fiscal_alta_record_verified' =>
                    $requiresR ? $rectificationAltaVerified : null,
                // This reflects only internal AEAT state; it is NOT proof
                // of independent tax-authority acceptance.
                'fiscal_alta_aeat_internal_status' =>
                    $rectificationFiscalRecord['ESTAT_AEAT'] ?? null,
                'rectification_source_and_amount_verified' =>
                    $requiresR && $issuedR !== null
                    && (string) ($issuedR['SOURCE_INVOICE_UUID'] ?? '') === $invoice
                    && (int) ($issuedR['SOURCE_LINK_COUNT'] ?? 0) === 1
                    && strtoupper((string) ($issuedR['TIPUS_SERIE'] ?? '')) === 'R'
                    && $this->moneyCents((string) ($issuedR['TOTAL'] ?? '0.00'))
                        === $this->moneyCents((string) ($decision['rectification_amount'] ?? '0.00')),
                'refund_matches_approved_amount' =>
                    $requiresRefund ? ($uuidRefund !== ''
                        && $paymentCents === $expectedRefundCents) : null,
                'checkpoint_phase' => $checkpoint['phase'] ?? null,
                'rectifying_invoice_uuid' => $uuidR !== '' ? $uuidR : null,
                'refund_payment_uuid' => $uuidRefund !== '' ? $uuidRefund : null,
                'refund_payment_internal_state' => $recordedRefund['PAYMENT_STATUS'] ?? null,
                'refund_exit_uuid' => $ledgerExit['UUID'] ?? null,
                'refund_allocation_and_exit_verified' =>
                    $requiresRefund ? $allocationVerified : null,
                'refund_exit_count' =>
                    $refundExitSummary !== null ? (int) $refundExitSummary['EXIT_COUNT'] : null,
                'refund_exit_reversed' =>
                    $ledgerExit !== null && (int) ($ledgerExit['IS_REVERSED'] ?? 0) !== 0,
                'fund_origin_provenance_verified' =>
                    $ledgerExit !== null
                    && $provenance !== null
                    && (int) ($ledgerExit['IS_REVERSED'] ?? 0) === 0
                    && strtoupper((string) ($ledgerExit['CURRENCY'] ?? '')) === 'EUR'
                    && (int) $provenance['bad_edges'] === 0
                    && (int) $provenance['edge_count'] > 0
                    && $this->moneyCents((string) $provenance['covered_amount'])
                        === $this->moneyCents((string) $ledgerExit['IMPORT']),
                // The database-only check cannot prove the bank/PSP settled it.
                'bank_settlement_verified' => false,
            ];
        }

        $bankReconciliationPending = false;
        foreach (['student', 'entity'] as $role) {
            if (($request[$role]['economic_action'] ?? null) === 'REFUND') {
                $bankReconciliationPending = true;
                break;
            }
        }

        return [
            'request_id' => $requestId,
            'state' => $execution['STATE'],
            'review_reason' => $execution['REVIEW_REASON'] ?? null,
            'payer_evidence' => $payers,
            'warnings' => array_values(array_unique($warnings)),
            'requires_bank_reconciliation' => $bankReconciliationPending,
            'requires_manual_reconciliation' =>
                $execution['STATE'] !== 'COMPLETED'
                || $warnings !== []
                || $bankReconciliationPending
                || ($result['requires_follow_up'] ?? false) === true,
            'read_only' => true,
        ];
    }

    private function byKey(\PDO $db, string $sql, string $key): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function refundProvenance(
        \PDO $db,
        string $exitUuid,
        string $sourceInvoiceUuid,
        int $sourceEnrollmentId
    ): array {
        $stmt = $db->prepare(
            "SELECT COUNT(*) AS edge_count,
                    COALESCE(SUM(p.IMPORT), 0) AS covered_amount,
                    COALESCE(SUM(
                        CASE WHEN source.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                                   AND source.UUID_FACTURA = ?
                                   AND source.ID_INSC_DESTI = ?
                                   AND source.CURRENCY = 'EUR'
                                   AND EXISTS (
                                       SELECT 1 FROM payment_transaction paid
                                       WHERE paid.UUID_PAYMENT = source.UUID_PAYMENT
                                         AND paid.TIPUS_MOVIMENT = 'CHARGE'
                                         AND paid.ESTAT = 'CONFIRMED'
                                   )
                                   AND NOT EXISTS (
                                       SELECT 1 FROM enrollment_fund_movement rev
                                       WHERE rev.MOVEMENT_TYPE = 'REVERSAL'
                                         AND rev.REVERSES_UUID_MOVEMENT =
                                             source.UUID_MOVEMENT
                                   )
                                   AND source.IMPORT >= COALESCE((
                                       SELECT SUM(used.IMPORT)
                                       FROM enrollment_fund_movement_provenance used
                                       INNER JOIN enrollment_fund_movement consumer
                                         ON consumer.UUID_MOVEMENT = used.UUID_MOVEMENT
                                       WHERE used.UUID_SOURCE_MOVEMENT = source.UUID_MOVEMENT
                                         AND used.RELATION_TYPE = 'CONSUMES'
                                         AND NOT EXISTS (
                                             SELECT 1 FROM enrollment_fund_movement reversal
                                             WHERE reversal.MOVEMENT_TYPE = 'REVERSAL'
                                               AND reversal.REVERSES_UUID_MOVEMENT =
                                                   consumer.UUID_MOVEMENT
                                         )
                                   ), 0)
                             THEN 0 ELSE 1 END
                    ), 0) AS bad_edges
             FROM enrollment_fund_movement_provenance p
             LEFT JOIN enrollment_fund_movement source
               ON source.UUID_MOVEMENT = p.UUID_SOURCE_MOVEMENT
             WHERE p.UUID_MOVEMENT = ?
               AND p.RELATION_TYPE = 'CONSUMES'"
        );
        $stmt->execute([$sourceInvoiceUuid, $sourceEnrollmentId, $exitUuid]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [
            'edge_count' => 0,
            'covered_amount' => '0.00',
            'bad_edges' => 0,
        ];
    }

    private function moneyCents(string $value): int
    {
        if (preg_match('/^-?(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict('USOC recovery cannot parse stored monetary value');
        }
        $negative = str_starts_with($value, '-');
        $parts = explode('.', $negative ? substr($value, 1) : $value, 2);
        $cents = ((int) $parts[0] * 100)
            + (int) str_pad($parts[1] ?? '', 2, '0');
        return $negative ? -$cents : $cents;
    }

    private function decoded(mixed $value, string $label): array
    {
        if (!is_string($value) || trim($value) === '') {
            throw SifException::conflict('USOC ' . $label . ' JSON is empty');
        }
        try {
            $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('USOC ' . $label . ' JSON is invalid');
        }
        if (!is_array($value)) {
            throw SifException::conflict('USOC ' . $label . ' JSON is invalid');
        }
        return $value;
    }

    private function decodedOrEmpty(mixed $value): array
    {
        return ($value === null || $value === '') ? [] : $this->decoded($value, 'result');
    }

    private function stableKey(string $requestId, string $role, string $suffix): string
    {
        return 'USOC|CANCEL|' . substr(hash('sha256', $requestId), 0, 32)
            . '|ROLE:' . strtoupper($role) . '|' . $suffix;
    }
}
