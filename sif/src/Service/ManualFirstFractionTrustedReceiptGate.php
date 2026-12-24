<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\InvoiceRepository;

/**
 * UC-023 first MANUAL F1: bridge from a LOCKED independent receipt/evidence
 * reader to the existing fiscal coverage preflight. No invoice/payment writer.
 *
 * The verified evidence loader is intentionally injected: there is currently
 * no approved, persisted bank/accounting attestation source in PAY main.
 * A browser field, staff note, or DS_ORDER fabricated for MANUAL must NEVER
 * be treated as verification. The absent production loader fails closed.
 */
final class ManualFirstFractionTrustedReceiptGate
{
    private ?string $configuredSourceEnvironment = null;
    private ?string $configuredSourceType = null;

    public function __construct(
        private readonly \Closure $loadLockedEvidence,
        private readonly ?ManualUncoveredInstallmentPreflight $preflight = null,
        private readonly ?PaymentRepository $payments = null,
        private readonly ?InvoiceRepository $invoices = null
    ) {
    }

    /**
     * Explicit private composition point for a future approved fiscal issuer.
     * The environment gate is OFF, and its separate attestation table is not
     * created or populated by this PR. No browser or secret-bearing input.
     */
    public static function withConfiguredIndependentEvidenceSource(string $frozenOperation): self
    {
        $locked = (new ManualFirstFractionLockedEvidenceReader())->asLoader();
        $verified = ManualFirstFractionSignedEvidenceSource::fromEnvironment(
            $locked,
            $frozenOperation
        );
        $gate = new self($verified->asLoader());
        $gate->configuredSourceEnvironment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $gate->configuredSourceType = 'EXTERNAL_SIGNED';
        return $gate;
    }

    /** Alternate explicitly approved operator-bank-check source. Never signed by the bank. */
    public static function withConfiguredHumanReviewedSource(string $frozenOperation): self
    {
        $reader = new ManualFirstFractionHumanReviewedEvidenceReader($frozenOperation);
        $gate = new self(\Closure::fromCallable([$reader, 'readLocked']));
        $gate->configuredSourceEnvironment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $gate->configuredSourceType = 'HUMAN_BANK_REVIEW';
        return $gate;
    }

    /**
     * A generic injected Closure is intentionally sufficient for isolated
     * policy tests, but never for the first-F1 fiscal writer. Only the
     * independently verified, environment-qualified factory may be passed
     * to the private atomic handoff.
     */
    public function assertConfiguredIndependentEvidenceSource(): void
    {
        $env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $authorizedSource = match ($this->configuredSourceType) {
            'EXTERNAL_SIGNED' => getenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED') === '1',
            'HUMAN_BANK_REVIEW' => getenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED') === '1'
                && getenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED') === '1',
            default => false,
        };
        if ($this->configuredSourceEnvironment === null
            || $this->configuredSourceEnvironment !== $env
            || (!in_array($env, ['development', 'test', 'preproduction'], true)&&!($this->configuredSourceType==='HUMAN_BANK_REVIEW'&&ManualLinkedRuntime::active('UC023',true)))
            || !$authorizedSource) {
            throw SifException::unavailable('UC023 independent signed receipt source is not authorized');
        }
    }

    /**
     * Stage the FIRST fiscal draft from SIF-frozen amounts and discount
     * components. The independent evidence reader and both canonical
     * idempotency lookups are still mandatory in prepare().
     *
     * Not an invoice payload for issueInvoice(): fiscal tax/AEAT classification,
     * numbering, chain and atomic payment/fund writer are intentionally absent.
     */
    public function prepareFromFrozenScope(PDO $sif, array $scope, array $receipt): array
    {
        $candidate = (new ManualFirstFractionFiscalDraftBuilder())->build($scope, $receipt);
        $plan = $this->prepare($sif, $scope, $receipt, [], $candidate);
        return $plan + ['candidate_invoice' => $candidate];
    }

    /**
     * Internal-only handoff: prepare the commercial candidate, verify
     * independent receipt evidence and fiscal/economic idempotency, then
     * materialize approved E1 invoice fields through the canonical validator.
     * The returned payload is deliberately blocked by the generic issuer.
     */
    public function prepareApprovedFiscalFromFrozenScope(
        PDO $sif,
        array $scope,
        array $receipt,
        array $fiscal
    ): array {
        // The origin string on its own is not a fiscal confirmation.
        // Lock the immutable SIF approval and its operator audit in the SAME
        // transaction, before any fiscal payload can enter the atomic issuer.
        // If the migration has not been applied, this necessarily fails closed.
        (new \Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository())
            ->assertApprovedLocked($sif, $scope, $receipt, $fiscal);
        $prepared = $this->prepareFromFrozenScope($sif, $scope, $receipt);
        return (new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared, $fiscal);
    }

    public function prepareApprovedLater(PDO $sif,array $scope,array $receipt,array $fiscal,ManualWorkspaceLaterInstallmentGuard $guard):array
    {
        $this->assertConfiguredIndependentEvidenceSource();
        if($this->configuredSourceType!=='HUMAN_BANK_REVIEW')
            throw SifException::conflict('UC023 later requires its human-reviewed source');
        $coverage=$guard->coverage($sif,$scope,$receipt);
        (new \Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository())->assertApprovedLocked($sif,$scope,$receipt,$fiscal);
        $draft=(new ManualFirstFractionFiscalDraftBuilder())->buildLater($scope,$receipt,$coverage);
        $plan=$this->prepareEvidence($sif,$scope,$receipt,$coverage,$draft,true);
        return (new ManualFirstFractionFiscalPayloadAssembler())->assemble($plan+['candidate_invoice'=>$draft],$fiscal)
            +['later_installment'=>true];
    }

    public function prepare(
        PDO $sif,
        array $trustedScope,
        array $receipt,
        array $issuedCoverage,
        array $candidateInvoice
    ): array {
        return $this->prepareEvidence($sif,$trustedScope,$receipt,$issuedCoverage,$candidateInvoice,false);
    }

    private function prepareEvidence(PDO $sif,array $trustedScope,array $receipt,array $issuedCoverage,array $candidateInvoice,bool $later):array
    {
        if (!$sif->inTransaction()) {
            throw new \LogicException('First manual fraction evidence requires one SIF transaction');
        }

        $id = $trustedScope['inscription_id'] ?? null;
        $reference = $receipt['reference'] ?? null;
        if (!is_int($id) || $id <= 0
            || !is_string($reference) || trim($reference) !== $reference
            || $reference === '' || strlen($reference) > 120
            || !in_array($receipt['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($receipt['source_channel'] ?? null) !== 'INTRANET') {
            throw SifException::conflict('Manual F1 cannot infer original receipt or enrollment identity');
        }

        // This bridge is scoped to the FIRST invoice only. A mixed receipt or
        // a second F1 must use its existing specialist routing transaction.
        if (!$later && ($issuedCoverage !== [] || ($trustedScope['paid_before'] ?? null) !== '0.00')) {
            throw SifException::conflict('Already covered manual fractions require a specialist fiscal route');
        }

        $evidence = ($this->loadLockedEvidence)($sif, $id, $reference);
        if (!is_array($evidence)
            || ($evidence['status'] ?? null) !== 'CONFIRMED'
            || !in_array($evidence['provenance'] ?? null, [
                'BANK_RECONCILIATION', 'ACCOUNTING_RECEIPT_VERIFIED',
                'HUMAN_BANK_REVIEW_CONFIRMED',
            ], true)
            || ($this->configuredSourceType === 'HUMAN_BANK_REVIEW'
                && (($evidence['provenance'] ?? null) !== 'HUMAN_BANK_REVIEW_CONFIRMED'
                    || ($evidence['bank_provider_signed'] ?? null) !== false))
            || ($this->configuredSourceType !== 'HUMAN_BANK_REVIEW'
                && ($evidence['provenance'] ?? null) === 'HUMAN_BANK_REVIEW_CONFIRMED')
            || ($evidence['inscription_id'] ?? null) !== $id
            || ($evidence['idpag'] ?? null) !== ($trustedScope['idpag'] ?? null)
            || !is_string($evidence['uuid_operation'] ?? null)
            || !is_string($trustedScope['uuid_operation'] ?? null)
            || strtolower($evidence['uuid_operation']) !== strtolower($trustedScope['uuid_operation'])
            || ($evidence['reference'] ?? null) !== $reference
            || ($evidence['method'] ?? null) !== ($receipt['method'] ?? null)
            || ($evidence['movement_date'] ?? null) !== ($receipt['movement_date'] ?? null)
            || ($evidence['amount'] ?? null) !== ($receipt['amount'] ?? null)
            || ($receipt['method'] ?? null) === 'TRANSFERENCIA'
                && ($evidence['bank'] ?? null) !== ($receipt['bank'] ?? null)
            || !is_string($evidence['evidence_sha256'] ?? null)
            || preg_match('/^[0-9a-f]{64}$/D', $evidence['evidence_sha256']) !== 1
            || !is_string($evidence['evidence_id'] ?? null)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $evidence['evidence_id']) !== 1
        ) {
            throw SifException::conflict('First manual fraction lacks an independent confirmed receipt source');
        }

        // A bank/accounting attestation is not a Redsys notification.
        // Disallow a forged order even when all amount/recipient fields match.
        foreach (['ds_order', 'dsOrder', 'DS_ORDER'] as $key) {
            if (array_key_exists($key, $evidence)
                && !in_array($evidence[$key], [null, ''], true)) {
                throw SifException::conflict(
                    'Manual receipt evidence cannot use a Redsys DS_ORDER'
                );
            }
        }

        // A new fiscal invoice must not be issued for money already recorded
        // by any channel. Reuse the canonical global receipt-claim and legacy
        // payment lookup, including row locks, rather than a second bank-key
        // lookup with weaker semantics. This guards the preflight; the future
        // atomic issuer must still claim the external reference on payment
        // INSERT to resolve concurrent first-time submissions.
        $payments = $this->payments ?? new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );
        if ($payments->findByExternalReceipt(
            $sif,
            ['reference' => $reference],
            true
        ) !== null) {
            throw SifException::conflict(
                'Confirmed manual receipt is already recorded; reconcile the original payment'
            );
        }

        $plan = ($this->preflight ?? new ManualUncoveredInstallmentPreflight())
            ->inspect($trustedScope, $receipt, $issuedCoverage, $candidateInvoice);
        if (($plan['requires_atomic_issuer'] ?? null) !== true
            || ($plan['invoice_allocations'] ?? null) !== []
            || ($plan['new_invoice_amount'] ?? null) !== ($receipt['amount'] ?? null)
            || !is_string($plan['receipt_reference_hash'] ?? null)
            || !hash_equals($plan['receipt_reference_hash'], hash('sha256', $reference))
        ) {
            throw SifException::conflict('First manual fraction route is not uniquely uncovered');
        }

        // An idempotency-identical F1 may already exist even when payment
        // reconciliation is incomplete. A preflight may not instruct callers
        // to mint another fiscal document over that original. Returning a
        // conflict preserves the prior invoice for separate reconciliation.
        $invoiceKey = $plan['invoice_idempotency_key'] ?? null;
        if (!is_string($invoiceKey) || $invoiceKey === '' || strlen($invoiceKey) > 100) {
            throw SifException::conflict('First manual F1 has no immutable fiscal issue key');
        }
        $invoices = $this->invoices ?? new InvoiceRepository(
            new UuidGenerator(),
            new HashCalculator()
        );
        if ($invoices->findByIdempotencyKey($sif, $invoiceKey, true) !== null) {
            throw SifException::conflict(
                'Original fiscal invoice already exists for this receipt; reconcile without new issuance'
            );
        }

        return [
            'status' => 'PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER',
            'requires_atomic_issuer' => true,
            'has_issued_invoice' => false,
            'has_registered_charge' => false,
            'has_written_funds' => false,
            'invoice_idempotency_key' => $plan['invoice_idempotency_key'],
            'new_invoice_amount' => $plan['new_invoice_amount'],
            'fiscal_classification' => $plan['fiscal_classification'],
            'evidence_id' => strtolower($evidence['evidence_id']),
            'evidence_sha256' => $evidence['evidence_sha256'],
            'evidence_provenance' => $evidence['provenance'],
        ];
    }
}

