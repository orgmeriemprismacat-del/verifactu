<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: compare WEB's complete IDPAG enrollment family to a locked SIF
 * CHARGE's global allocations without inferring who paid or issuing money.
 * Independent read versions must be revalidated before any later mutation.
 */
final class LateDiscountPaymentGroupBinding
{
    /** @return array<string,mixed> */
    public function check(array $web, array $payment): array
    {
        $idpag = $web['idpag'] ?? null;
        if (!is_int($idpag) || $idpag < 1 || ($payment['idpag'] ?? null) !== $idpag) {
            throw new \DomainException('UC090 IDPAG of payment and WEB group is inconsistent.');
        }
        $members = $web['group_enrollment_ids'] ?? null;
        if (!is_array($members) || $members === [] || count($members) > 200) {
            throw new \DomainException('UC090 WEB enrollment family is missing.');
        }
        $valid = [];
        foreach ($members as $member) {
            if (!is_int($member) || $member < 1 || isset($valid[$member])) {
                throw new \DomainException('UC090 WEB group contains invalid/duplicated membership.');
            }
            $valid[$member] = true;
        }
        $target = $web['id_insc'] ?? null;
        if (!is_int($target) || !isset($valid[$target])) {
            throw new \DomainException('UC090 selected enrollment not a group member.');
        }
        foreach (['web'=>$web, 'payment'=>$payment] as $origin => $data) {
            if (($data['reconciliation_complete'] ?? null) !== false
                || ($data['financial_effect_authorized'] ?? null) !== false
                || !array_key_exists('payer_party_key', $data) || $data['payer_party_key'] !== null
                || !array_key_exists('available_surplus_cents', $data) || $data['available_surplus_cents'] !== null
                || !is_string($data['snapshot_fingerprint'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D',$data['snapshot_fingerprint']) !== 1) {
                throw new \DomainException('UC090 ' . $origin . ' evidence cannot authorize a payer or surplus.');
            }
        }
        if (($payment['status'] ?? null) !== 'REVIEW_REQUIRED'
            || ($payment['bank_refund_verified'] ?? null) !== false
            || !is_int($payment['confirmed_charge_cents'] ?? null) || $payment['confirmed_charge_cents'] < 1
            || !is_int($payment['invoice_allocated_cents'] ?? null) || $payment['invoice_allocated_cents'] < 0
            || !is_int($payment['enrollment_attributed_cents'] ?? null) || $payment['enrollment_attributed_cents'] < 0
            || !is_bool($payment['has_attribution_gaps'] ?? null)) {
            throw new \DomainException('UC090 SIF payment evidence is inconsistent.');
        }
        $by = $payment['by_enrollment_recorded'] ?? null;
        if (!is_array($by)) {
            throw new \DomainException('UC090 payment enrollment coverage is missing.');
        }
        $attributed = 0;
        foreach ($by as $enrollment => $cents) {
            $member = is_int($enrollment) ? $enrollment
                : (is_string($enrollment) && preg_match('/^[1-9][0-9]{0,15}$/D', $enrollment) === 1
                    ? (int)$enrollment : 0);
            if ($member < 1 || !isset($valid[$member]) || !is_int($cents) || $cents < 1) {
                throw new \DomainException('UC090 payment attributed to an unverified group member.');
            }
            $attributed += $cents;
        }
        if ($attributed !== $payment['enrollment_attributed_cents']
            || $payment['invoice_allocated_cents'] > $payment['confirmed_charge_cents']
            || $attributed > $payment['confirmed_charge_cents']) {
            throw new \DomainException('UC090 global group totals differ from the locked payment.');
        }
        $ambiguous = $payment['has_attribution_gaps']
            || $payment['invoice_allocated_cents'] !== $attributed
            || !array_key_exists($target, $by);
        $status = $ambiguous ? 'PAYMENT_GROUP_ATTRIBUTION_REVIEW' : 'PAYER_IDENTITY_AND_FISCAL_REVIEW';
        $digest = hash('sha256',implode(':',[
            $web['snapshot_fingerprint'], $payment['snapshot_fingerprint'], (string)$idpag,
        ]));
        return [
            'status' => $status,
            'id_insc' => $target,
            'idpag' => $idpag,
            'confirmed_charge_cents' => $payment['confirmed_charge_cents'],
            'target_recorded_allocation_cents' => $by[$target] ?? 0,
            'group_enrollment_count' => count($valid),
            'fingerprint' => $digest,
            'reconciliation_complete' => false,
            'payer_party_key' => null,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }
}
