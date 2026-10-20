<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC023 private transaction handoff for the canonical fiscal owner.
 *
 * It is deliberately NOT an invoice, payment or fiscal-chain writer. The
 * injected canonical issuer must implement an IN-TRANSACTION method on this
 * SAME PDO (no nested TransactionRunner, no extra connection or COMMIT).
 * Until that method and the independent bank source have been approved, the
 * feature flag is OFF and there is no HTTP/CLI route to this handoff.
 */
final class ManualFirstFractionAtomicHandoff
{
    public function __construct(
        private ?ManualFirstFractionEvidenceAuditRecorder $audit = null,
        private ?ManualFirstFractionAtomicPostcondition $postcondition = null
    ) {
        $this->audit ??= new ManualFirstFractionEvidenceAuditRecorder();
        $this->postcondition ??= new ManualFirstFractionAtomicPostcondition();
    }

    /**
     * @param Closure(PDO,array,array):array $canonicalIssuer
     * The callback receives this PDO, the validated fiscal payload and the
     * locked evidence plan. It may return only after persisting every required
     * canonical fiscal and monetary record IN THIS transaction.
     */
    public function execute(
        PDO $db,
        ManualFirstFractionTrustedReceiptGate $gate,
        array $frozenScope,
        array $receipt,
        array $approvedFiscalSnapshot,
        array $authenticatedActor,
        Closure $canonicalIssuer
    ): array {
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        if (!in_array($environment, ['development', 'test', 'preproduction'], true)
            || getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED') !== '1') {
            throw SifException::unavailable('UC023 first-manual fiscal atomic issuer has not been approved');
        }
        if ($db->inTransaction()) {
            throw SifException::conflict('UC023 first-manual gateway must own its single transaction');
        }
        if (!$db->beginTransaction()) {
            throw SifException::unavailable('UC023 could not begin fiscal settlement transaction');
        }

        try {
            // This gate obtains independent attestation and checks receipt and
            // fiscal idempotency with FOR UPDATE in this exact transaction.
            $prepared = $gate->prepareApprovedFiscalFromFrozenScope(
                $db, $frozenScope, $receipt, $approvedFiscalSnapshot
            );
            if (!is_array($prepared)
                || ($prepared['status'] ?? null) !== 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED'
                || ($prepared['requires_atomic_issuer'] ?? null) !== true
                || !is_array($prepared['invoice_payload'] ?? null)) {
                throw SifException::conflict('UC023 gate did not approve the exact internal fiscal candidate');
            }

            // The callback cannot be substituted by generic issueInvoice().
            // Owner must use its future dedicated canonical transaction method.
            $issued = $canonicalIssuer($db, $prepared['invoice_payload'], $prepared);
            if (!$db->inTransaction()) {
                // This may indicate an externally committed, ambiguous result.
                // Do NOT retry with a new receipt identity.
                throw SifException::conflict('UC023 fiscal writer escaped its caller-owned transaction');
            }
            if (!is_array($issued)) {
                throw SifException::conflict('UC023 fiscal writer returned no durable settlement result');
            }

            $this->audit->append($db, $prepared, $issued, $authenticatedActor, $environment);
            $checked = $this->postcondition->assertPersisted($db, $prepared, $issued);
            if (($checked['durable_evidence_audit_verified'] ?? null) !== true) {
                throw SifException::conflict('UC023 signed evidence is not durably linked before commit');
            }
            if (!$db->commit()) {
                // COMMIT may have occurred even without a positive ACK.
                // The caller must reread by the SAME fiscal/receipt keys.
                throw SifException::unavailable('UC023 fiscal commit acknowledgement is ambiguous; reconcile without retry');
            }

            return $issued + [
                'atomic_fiscal_postcondition' => $checked['postcondition'],
                'audit_evidence_verified' => true,
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                try {
                    $db->rollBack();
                } catch (\Throwable) {
                    throw SifException::unavailable(
                        'UC023 fiscal rollback uncertain; reconcile original keys before any retry'
                    );
                }
            }
            throw $error;
        }
    }
}
