<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Private wiring for the UC023 first manual F1, without a new public route.
 * Trusted SIF orchestration must provide the independently frozen commercial
 * scope, fiscal snapshot and an authenticated internal actor. No UI fields
 * may be substituted for those inputs.
 */
final class ManualFirstFractionApprovedSettlement
{
    /**
     * Alternate, explicitly authorized HUMAN bank-check route.
     *
     * The review must already exist as an append-only SIF record with
     * authenticated actor and matching SIF audit. The checkbox is not passed
     * here, and the external Ed25519 pathway remains unchanged.
     *
     * The same handoff still owns the ONLY fiscal+CHARGE transaction.
     */
    public function executeHumanReviewed(
        PDO $db,
        array $sifFrozenScope,
        array $confirmedReceiptIdentity,
        array $sifApprovedFiscalSnapshot,
        array $authenticatedInternalActor,
        ManualWorkspaceUc023Guard|ManualWorkspaceLaterInstallmentGuard|null $workspaceGuard = null
    ): array {
        $operation = $sifFrozenScope['uuid_operation'] ?? null;
        if (!is_string($operation)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $operation) !== 1
            || ($sifApprovedFiscalSnapshot['origin'] ?? null) !== 'SIF_FROZEN_APPROVED'
            || ($authenticatedInternalActor['authenticated_internal'] ?? null) !== true
            || getenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED') !== '1'
            || getenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED') !== '1'
            || ($confirmedReceiptIdentity['method'] ?? null) !== 'TRANSFERENCIA'
            || !in_array($confirmedReceiptIdentity['bank'] ?? null, ['BBVA','CAIXA'], true)
            || !in_array($confirmedReceiptIdentity['source_channel'] ?? null, ['INTRANET'], true)) {
            throw SifException::forbidden('UC023 requires approved frozen fiscal scope and an authorized human bank review');
        }
        $gate = ManualFirstFractionTrustedReceiptGate::withConfiguredHumanReviewedSource($operation);
        return (new ManualFirstFractionAtomicHandoff())->execute(
            $db, $gate, $sifFrozenScope, $confirmedReceiptIdentity,
            $sifApprovedFiscalSnapshot, $authenticatedInternalActor,
            (new ManualFirstFractionCanonicalIssuer())->asCallback($workspaceGuard), $workspaceGuard
        );
    }

    public function execute(
        PDO $db,
        array $sifFrozenScope,
        array $confirmedReceiptIdentity,
        array $sifApprovedFiscalSnapshot,
        array $authenticatedInternalActor
    ): array {
        $operation = $sifFrozenScope['uuid_operation'] ?? null;
        if (!is_string($operation)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $operation) !== 1
            || ($sifApprovedFiscalSnapshot['origin'] ?? null) !== 'SIF_FROZEN_APPROVED'
            || ($authenticatedInternalActor['authenticated_internal'] ?? null) !== true) {
            throw SifException::forbidden('UC023 requires SIF-frozen origin, approved fiscal snapshot and internal actor');
        }
        // The configured source factory checks SIF_ENV and its own opt-in.
        // It loads a persisted row under FOR UPDATE and verifies the HMAC.
        $gate = ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource($operation);
        return (new ManualFirstFractionAtomicHandoff())->execute(
            $db, $gate, $sifFrozenScope, $confirmedReceiptIdentity,
            $sifApprovedFiscalSnapshot, $authenticatedInternalActor,
            (new ManualFirstFractionCanonicalIssuer())->asCallback()
        );
    }
}
