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
        private ?ManualFirstFractionAtomicPostcondition $postcondition = null,
        private ?ManualFirstFractionRuntimeDatabaseGuard $databaseTarget = null
    ) {
        $this->audit ??= new ManualFirstFractionEvidenceAuditRecorder();
        $this->postcondition ??= new ManualFirstFractionAtomicPostcondition();
        $this->databaseTarget ??= new ManualFirstFractionRuntimeDatabaseGuard();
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
        Closure $canonicalIssuer,
        ManualWorkspaceUc023Guard|ManualWorkspaceLaterInstallmentGuard|null $workspaceGuard = null
    ): array {
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        if ((!in_array($environment, ['development', 'test', 'preproduction'], true)&&!(ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)))
            || getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED') !== '1') {
            throw SifException::unavailable('UC023 first-manual fiscal atomic issuer has not been approved');
        }
        // Prevent an unauthenticated caller from reaching even the fiscal
        // callback. Appending an audit afterwards is too late for side effects.
        $this->audit->requireAuthorizedActor($authenticatedActor, $environment);
        // A generic test/injected reader is not proof of an independent bank
        // source. Only the explicit fail-closed factory may reach a writer.
        $gate->assertConfiguredIndependentEvidenceSource();
        if ($db->inTransaction()) {
            throw SifException::conflict('UC023 first-manual gateway must own its single transaction');
        }
        // SIF_ENV is not an authority to pick a DB. Confirm that the actual
        // PDO connects to the matching isolated SIF schema before BEGIN.
        $this->databaseTarget->assertSafeTarget($db, $environment);
        try {
            if ($workspaceGuard instanceof ManualWorkspaceLaterInstallmentGuard
                && $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw new \RuntimeException('Later installment requires fresh locked reads');
            if (!$db->beginTransaction()) {
                throw SifException::unavailable('UC023 could not begin fiscal settlement transaction');
            }
        } catch (\Throwable) {
            // A connection failure during BEGIN can leave its outcome unclear.
            // No writer was called, but never return the PDO with a known open
            // transaction that a later request could accidentally commit.
            try {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable) {
                // Still unavailable; the connection must be discarded.
            }
            throw SifException::unavailable('UC023 could not begin fiscal settlement transaction');
        }

        $commitAttempted = false;
        $ownerSavepointActive = false;
        try {
            // MySQL SAVEPOINT is bound to the physical transaction. It is
            // destroyed by COMMIT; a canonical writer that commits and opens
            // another transaction cannot masquerade as the original owner.
            try {
                if ($db->exec('SAVEPOINT sif_uc023_atomic_owner') === false) {
                    throw new \RuntimeException('no transaction savepoint');
                }
                $ownerSavepointActive = true;
            } catch (\Throwable) {
                throw SifException::unavailable('UC023 cannot anchor its fiscal transaction');
            }
            // Workspace FLOW and projection fence precede approval/evidence locks.
            $workspaceGuard?->beforeIssue($db,$frozenScope,$receipt);
            // This gate obtains independent attestation and checks receipt and
            // fiscal idempotency with FOR UPDATE in this exact transaction.
            $prepared = $workspaceGuard instanceof ManualWorkspaceLaterInstallmentGuard
                ?$gate->prepareApprovedLater($db,$frozenScope,$receipt,$approvedFiscalSnapshot,$workspaceGuard)
                :$gate->prepareApprovedFiscalFromFrozenScope(
                    $db, $frozenScope, $receipt, $approvedFiscalSnapshot
                );
            if (!is_array($prepared)
                || ($prepared['status'] ?? null) !== 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED'
                || ($prepared['requires_atomic_issuer'] ?? null) !== true
                || !is_array($prepared['invoice_payload'] ?? null)) {
                throw SifException::conflict('UC023 gate did not approve the exact internal fiscal candidate');
            }

            // The evidence loader must also keep the SAME transaction.
            // Release and re-anchor before allowing any fiscal-side effects.
            $this->assertOwnerTransaction($db, true);
            $this->databaseTarget->assertStillSafeTarget($db, $environment);

            // The callback cannot be substituted by generic issueInvoice().
            // Owner must use its future dedicated canonical transaction method.
            $issued = $canonicalIssuer($db, $prepared['invoice_payload'], $prepared);
            // Detect a COMMIT + restart even when inTransaction() is true,
            // then re-anchor a fresh SAVEPOINT across audit and postconditions.
            // Those components must not commit or replace the caller's tx.
            $this->assertOwnerTransaction($db, true);
            $this->databaseTarget->assertStillSafeTarget($db, $environment);
            if (!is_array($issued)) {
                throw SifException::conflict('UC023 fiscal writer returned no durable settlement result');
            }

            $this->audit->append($db, $prepared, $issued, $authenticatedActor, $environment);
            $checked = $this->postcondition->assertPersisted($db, $prepared, $issued);
            if (($checked['durable_evidence_audit_verified'] ?? null) !== true) {
                throw SifException::conflict('UC023 signed evidence is not durably linked before commit');
            }
            $workspaceGuard?->beforeCommit($db);
            // A future audit or postcondition implementation must not escape
            // the fiscal transaction after the issuer returned successfully.
            $this->assertOwnerTransaction($db, false);
            $ownerSavepointActive = false;
            $this->databaseTarget->assertStillSafeTarget($db, $environment);
            $commitAttempted = true;
            try {
                if (!$db->commit()) {
                    throw new \RuntimeException('ambiguous commit acknowledgement');
                }
            } catch (\Throwable) {
                // A PDO exception or false can conceal a successful COMMIT.
                // Best-effort rollback only to close a still-open transaction;
                // its success is NOT proof that money was not committed.
                try {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                } catch (\Throwable) {
                    // The caller must reconcile immutable fiscal/receipt keys.
                }
                throw SifException::unavailable('UC023 fiscal commit acknowledgement is ambiguous; reconcile without retry');
            }

            // The canonical issuer result is not allowed to override the
            // postcommit attestation. PHP's array union would prefer values
            // supplied by $issued for these duplicate keys.
            $issued['atomic_fiscal_postcondition'] = $checked['postcondition'];
            $issued['audit_evidence_verified'] = true;
            return $issued;
        } catch (\Throwable $error) {
            // Commit attempts are always ambiguous from the caller's side;
            // never translate them back into a safe-to-retry validation error.
            if ($commitAttempted) {
                throw SifException::unavailable('UC023 fiscal commit acknowledgement is ambiguous; reconcile without retry');
            }
            // An audit or a postcondition may itself COMMIT and start a new
            // transaction before THROWING. In that case, catching only its
            // original conflict would mislabel already-committed money as a
            // safe validation failure. Verify the still-live SAVEPOINT before
            // using the error's original meaning.
            $lineageUncertain = false;
            if ($ownerSavepointActive) {
                try {
                    if (!$db->inTransaction()
                        || $db->exec('RELEASE SAVEPOINT sif_uc023_atomic_owner') === false) {
                        $lineageUncertain = true;
                    }
                } catch (\Throwable) {
                    $lineageUncertain = true;
                }
            }
            try {
                if ($db->inTransaction()) {
                    if (!$db->rollBack()) {
                        throw new \RuntimeException('rollback returned false');
                    }
                }
            } catch (\Throwable) {
                throw SifException::unavailable(
                    'UC023 fiscal rollback uncertain; reconcile original keys before any retry'
                );
            }
            if ($lineageUncertain) {
                throw SifException::unavailable(
                    'UC023 fiscal transaction lineage uncertain; reconcile original keys before any retry'
                );
            }
            throw $error;
        }
    }

    private function assertOwnerTransaction(PDO $db, bool $reanchor): void
    {
        try {
            if (!$db->inTransaction()
                || $db->exec('RELEASE SAVEPOINT sif_uc023_atomic_owner') === false
                || ($reanchor && $db->exec('SAVEPOINT sif_uc023_atomic_owner') === false)) {
                throw new \RuntimeException('transaction lineage lost');
            }
        } catch (\Throwable) {
            throw SifException::unavailable(
                'UC023 fiscal transaction lineage uncertain; reconcile original keys before any retry'
            );
        }
    }
}

