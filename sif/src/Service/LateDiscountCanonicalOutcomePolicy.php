<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 final-evidence guard: a recorded customer choice is NOT a payment.
 * Inputs must come from server-owned, locked SIF fiscal/payer/money readers.
 * Does not write, request or move money and never authorizes a new effect.
 */
final class LateDiscountCanonicalOutcomePolicy
{
    private const MAX_EFFECTS = 100;

    /**
     * @param array<string,mixed> $choice Locked source of LateDiscountChoiceJournal
     * @param array<string,mixed> $fiscal Canonical, terminal correction evidence
     * @param array<string,mixed> $payer Canonical payer, consent and fund owner proof
     * @param list<array<string,mixed>> $effects Canonical, already posted/confirmed effects
     */
    public function confirm(array $choice, array $fiscal, array $payer, array $effects): array
    {
        if (($choice['status'] ?? null) !== 'CHOICE_RECORDED_PENDING_SETTLEMENT'
            || !in_array($choice['choice'] ?? null, ['REFUND','CREDIT_BALANCE'], true)
            || !is_string($choice['case_id'] ?? null)
            || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $choice['case_id']) !== 1
            || !is_string($choice['payer_party_key'] ?? null)
            || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $choice['payer_party_key']) !== 1
            || !self::sha($choice['choice_payload_hash'] ?? null)
            || !self::sha($choice['source_fingerprint'] ?? null)
            || !self::sha($choice['consent_evidence_hash'] ?? null)
            || !is_string($choice['consent_evidence_ref'] ?? null)
            || strlen($choice['consent_evidence_ref']) < 8
            || !is_int($choice['amount_cents'] ?? null) || $choice['amount_cents'] < 1) {
            throw new \DomainException('UC090 terminal state requires immutable customer choice.');
        }
        if (($fiscal['correction_confirmed'] ?? null) !== true
            || ($fiscal['approval_case_id'] ?? null) !== $choice['case_id']
            || !self::sha($fiscal['correction_fingerprint'] ?? null)
            || !self::sha($fiscal['invoice_scope_fingerprint'] ?? null)
            || ($fiscal['has_untreated_invoices'] ?? null) !== false
            || ($payer['owner_verified'] ?? null) !== true
            || ($payer['consent_verified'] ?? null) !== true
            || ($payer['source_fingerprint'] ?? null) !== $choice['source_fingerprint']
            || ($payer['payer_party_key'] ?? null) !== $choice['payer_party_key']
            || ($payer['consent_evidence_hash'] ?? null) !== $choice['consent_evidence_hash']
            || !self::sha($payer['selected_fund_lots_fingerprint'] ?? null)
            || ($payer['selected_fund_lots_complete'] ?? null) !== true) {
            throw new \DomainException('UC090 fiscal correction/payer provenance not certified.');
        }
        if ($effects === [] || count($effects) > self::MAX_EFFECTS) {
            throw new \DomainException('UC090 expected one to 100 confirmed canonical results.');
        }
        $kind = $choice['choice'];
        $seen = [];
        $externalProofs = [];
        $creditIds = [];
        $total = 0;
        $normalized = [];
        foreach ($effects as $effect) {
            if (!is_array($effect)
                || !self::uuid($effect['result_uuid'] ?? null)
                || !is_string($effect['idempotency_key'] ?? null)
                || preg_match('/^[A-Za-z0-9._:|-]{8,160}$/D', $effect['idempotency_key']) !== 1
                || !str_starts_with($effect['idempotency_key'], 'UC090|CASE:' . $choice['case_id'] . '|')
                || !is_int($effect['amount_cents'] ?? null) || $effect['amount_cents'] < 1
                || $effect['amount_cents'] > $choice['amount_cents']
                || ($effect['payer_party_key'] ?? null) !== $choice['payer_party_key']
                || ($effect['choice_payload_hash'] ?? null) !== $choice['choice_payload_hash']
                || ($effect['source_fingerprint'] ?? null) !== $choice['source_fingerprint']
                || !self::sha($effect['canonical_receipt_hash'] ?? null)
                || ($effect['canonical_ledger_verified'] ?? null) !== true) {
                throw new \DomainException('UC090 terminal effect lacks canonical evidence.');
            }
            $ref = strtolower($effect['result_uuid']);
            $key = $effect['idempotency_key'];
            if (isset($seen[$ref]) || isset($seen[$key])) {
                throw new \DomainException('UC090 duplicate canonical result or idempotency key.');
            }
            $seen[$ref] = $seen[$key] = true;
            if ($kind === 'REFUND') {
                if (($effect['movement_type'] ?? null) !== 'REFUND_EXIT'
                    || ($effect['external_refund_confirmed'] ?? null) !== true
                    || ($effect['source_payment_owner_verified'] ?? null) !== true
                    || !self::sha($effect['bank_confirmation_hash'] ?? null)) {
                    throw new \DomainException('UC090 refund was not really confirmed by external payment source.');
                }
                $bankProof = $effect['bank_confirmation_hash'];
                if (isset($externalProofs[$bankProof])) {
                    throw new \DomainException('UC090 same bank confirmation cannot settle two refunds.');
                }
                $externalProofs[$bankProof] = true;
            } else {
                if (($effect['movement_type'] ?? null) !== 'CREDIT_CREATE'
                    || ($effect['credit_persisted'] ?? null) !== true
                    || ($effect['holder_verified'] ?? null) !== true
                    || !self::uuid($effect['uuid_credit'] ?? null)) {
                    throw new \DomainException('UC090 credit was not posted to verified holder.');
                }
                $creditId = strtolower($effect['uuid_credit']);
                if (isset($creditIds[$creditId])) {
                    throw new \DomainException('UC090 same credit cannot be counted twice.');
                }
                $creditIds[$creditId] = true;
            }
            $total += $effect['amount_cents'];
            if ($total > $choice['amount_cents']) {
                throw new \DomainException('UC090 terminal effects exceed chosen amount.');
            }
            $normalized[$ref] = [
                'uuid' => $ref,
                'kind' => $effect['movement_type'],
                'amount_cents' => $effect['amount_cents'],
                'idempotency_key' => $key,
                'receipt_hash' => $effect['canonical_receipt_hash'],
                'external_proof_hash' => $kind === 'REFUND' ? $effect['bank_confirmation_hash'] : null,
                'credit_uuid' => $kind === 'CREDIT_BALANCE' ? strtolower($effect['uuid_credit']) : null,
            ];
        }
        if ($total !== $choice['amount_cents']) {
            throw new \DomainException('UC090 canonical effects do not fully cover the chosen surplus.');
        }
        ksort($normalized, SORT_STRING);
        $certificate = [
            'case_id' => $choice['case_id'],
            'choice' => $kind,
            'payer_party_key' => $choice['payer_party_key'],
            'amount_cents' => $total,
            'choice_payload_hash' => $choice['choice_payload_hash'],
            'source_fingerprint' => $choice['source_fingerprint'],
            'consent_hash' => $choice['consent_evidence_hash'],
            'fiscal_fingerprint' => $fiscal['correction_fingerprint'],
            'invoice_scope_fingerprint' => $fiscal['invoice_scope_fingerprint'],
            'fund_lots_fingerprint' => $payer['selected_fund_lots_fingerprint'],
            'effects' => array_values($normalized),
        ];
        return [
            'status' => 'CANONICAL_EFFECTS_VERIFIED',
            'case_id' => $choice['case_id'],
            'choice' => $kind,
            'amount_cents' => $total,
            'result_uuids' => array_keys($normalized),
            'certificate_hash' => hash('sha256', json_encode($certificate,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'certificate' => $certificate,
            'financial_effect_authorized' => false,
        ];
    }

    private static function sha(mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1;
    }

    private static function uuid(mixed $uuid): bool
    {
        return is_string($uuid)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$uuid) === 1;
    }
}
