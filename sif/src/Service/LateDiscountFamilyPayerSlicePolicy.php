<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only per-original-payer scope from an already captured UC090 family.
 * It is intentionally not customer consent, authority to pay, or a credit.
 * Caller must verify the stored snapshot AND all durable lot reservations.
 */
final class LateDiscountFamilyPayerSlicePolicy
{
    public function preview(array $allocation, string $payerPartyKey): array
    {
        if (preg_match('/^verified-receipt-[a-f0-9]{64}$/D', $payerPartyKey) !== 1
            || ($allocation['status'] ?? null) !== 'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED'
            || ($allocation['financial_effect_authorized'] ?? null) !== false
            || ($allocation['payer_consent_verified'] ?? null) !== false
            || ($allocation['owner_legal_review_confirmed'] ?? null) !== false
            || !LateDiscountFamilyData::hash($allocation['source_fingerprint'] ?? null)
            || !LateDiscountFamilyData::hash($allocation['allocation_fingerprint'] ?? null)
            || !is_string($allocation['case_id'] ?? null)
            || !is_array($allocation['selected_fund_lots'] ?? null)
            || !array_is_list($allocation['selected_fund_lots'])
            || count($allocation['selected_fund_lots']) < 1
            || count($allocation['selected_fund_lots']) > 300
            || !is_array($allocation['by_payer_candidate_cents'] ?? null)
            || $allocation['by_payer_candidate_cents'] === []) {
            throw new \DomainException('UC090 per-payer slice requires exact captured non-executable owner evidence.');
        }
        LateDiscountPayerContext::token($allocation['case_id'], 100);
        $perPayer = [];
        $seen = [];
        $ordered = [];
        $gross = 0;
        foreach ($allocation['selected_fund_lots'] as $lot) {
            if (!is_array($lot)
                || array_keys($lot) !== ['uuid_movement','line_ref','payer_party_key','return_cents']) {
                throw new \DomainException('UC090 per-payer cash lot shape invalid.');
            }
            $uuid = LateDiscountFamilyData::uuid($lot['uuid_movement'] ?? null);
            $line = $lot['line_ref'] ?? null;
            $owner = $lot['payer_party_key'] ?? null;
            $cents = $lot['return_cents'] ?? null;
            if (isset($seen[$uuid]) || !is_string($line)
                || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $line) !== 1
                || !is_string($owner)
                || preg_match('/^verified-receipt-[a-f0-9]{64}$/D', $owner) !== 1
                || !is_int($cents) || $cents < 1 || $cents > 99999999999) {
                throw new \DomainException('UC090 payer lot is invalid, duplicated, or inexact.');
            }
            $seen[$uuid] = true;
            $ordered[$uuid] = $lot;
            $perPayer[$owner] = ($perPayer[$owner] ?? 0) + $cents;
            $gross += $cents;
            if ($gross > 99999999999) {
                throw new \DomainException('UC090 payer scope exceeds bounded original funds.');
            }
        }
        ksort($ordered, SORT_STRING);
        if (!hash_equals($allocation['allocation_fingerprint'],
            LateDiscountFamilyData::digest([
                'source'=>$allocation['source_fingerprint'],'lots'=>array_values($ordered),
            ]))) {
            throw new \DomainException('UC090 selected owner lots do not match immutable parent hash.');
        }
        $expected = $allocation['by_payer_candidate_cents'];
        foreach ($expected as $owner => $amount) {
            if (!is_string($owner)
                || preg_match('/^verified-receipt-[a-f0-9]{64}$/D', $owner) !== 1
                || !is_int($amount) || $amount < 1
                || !isset($perPayer[$owner]) || $perPayer[$owner] !== $amount) {
                throw new \DomainException('UC090 owner totals do not match the reviewed family.');
            }
        }
        if (count($expected) !== count($perPayer)
            || !is_int($allocation['total_candidate_surplus_cents'] ?? null)
            || $gross !== $allocation['total_candidate_surplus_cents']
            || !isset($perPayer[$payerPartyKey])) {
            throw new \DomainException('UC090 payer selection is missing or claims foreign money.');
        }
        $lots = [];
        foreach ($ordered as $lot) {
            if ($lot['payer_party_key'] === $payerPartyKey) {
                $lots[] = [
                    'uuid_movement'=>$lot['uuid_movement'],
                    'line_ref'=>$lot['line_ref'],
                    'return_cents'=>$lot['return_cents'],
                ];
            }
        }
        $amount = $perPayer[$payerPartyKey];
        $scope = [
            'version'=>'UC090_FAMILY_PER_PAYER_SLICE_V1',
            'case_id'=>$allocation['case_id'],
            'source_fingerprint'=>$allocation['source_fingerprint'],
            'parent_allocation_fingerprint'=>$allocation['allocation_fingerprint'],
            'payer_party_key'=>$payerPartyKey,
            'candidate_cents'=>$amount,
            'selected_fund_lots'=>$lots,
        ];
        return [
            'status'=>'FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED',
            'case_id'=>$scope['case_id'],
            'payer_party_key'=>$payerPartyKey,
            'candidate_cents'=>$amount,
            'selected_fund_lots'=>$lots,
            'source_fingerprint'=>$scope['source_fingerprint'],
            'parent_allocation_fingerprint'=>$scope['parent_allocation_fingerprint'],
            'payer_slice_fingerprint'=>LateDiscountFamilyData::digest($scope),
            'receipt_owner_verified_at_capture'=>true,
            'current_bank_owner_reverified'=>false,
            'payer_identity_authenticated'=>false,
            'settlement_ready'=>false,
            'owner_legal_review_confirmed'=>false,
            'payer_consent_verified'=>false,
            'financial_effect_authorized'=>false,
        ];
    }
}
