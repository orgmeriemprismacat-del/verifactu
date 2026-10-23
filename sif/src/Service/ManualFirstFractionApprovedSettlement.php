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
