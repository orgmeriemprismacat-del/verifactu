<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * A confirmed UC090 owner split is immutable. A retry must compare it with
 * the original submitted lots, NOT re-price funds that may now be settled.
 * No current bank balance, consent or economic effect is inferred here.
 */
final class LateDiscountFamilyPayerCapturedReplay
{
    public static function assertSame(array $frozen, array $assignments, string $fingerprint): void
    {
        LateDiscountFamilyData::hash($fingerprint);
        if (($frozen['status'] ?? null) !== 'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED'
            || ($frozen['financial_effect_authorized'] ?? null) !== false
            || ($frozen['payer_consent_verified'] ?? null) !== false
            || !hash_equals(LateDiscountFamilyData::hash($frozen['allocation_fingerprint'] ?? null), $fingerprint)
            || !hash_equals($fingerprint,LateDiscountFamilyData::digest([
                'source'=>LateDiscountFamilyData::hash($frozen['source_fingerprint'] ?? null),
                'lots'=>$frozen['selected_fund_lots'] ?? [],
            ]))
            || !is_array($frozen['selected_fund_lots'] ?? null)
            || !array_is_list($frozen['selected_fund_lots'])
            || !array_is_list($assignments)
            || count($assignments) !== count($frozen['selected_fund_lots'])
            || count($assignments) === 0
            || count($assignments) > 300) {
            throw new \DomainException('UC090 original owner allocation replay differs from its frozen record.');
        }
        $expected=[];
        foreach ($frozen['selected_fund_lots'] as $row) {
            if (!is_array($row) || array_keys($row) !== [
                'uuid_movement', 'line_ref', 'payer_party_key', 'return_cents'
            ]) {
                throw new \DomainException('UC090 frozen original payer lots are malformed.');
            }
            $uuid=LateDiscountFamilyData::uuid($row['uuid_movement'] ?? null);
            $cents=LateDiscountFamilyData::integer($row['return_cents'] ?? null,99999999999);
            if ($cents===0 || isset($expected[$uuid])) {
                throw new \DomainException('UC090 frozen owner funds are duplicated or empty.');
            }
            $expected[$uuid]=$cents;
        }
        foreach ($assignments as $row) {
            if (!is_array($row)
                || array_keys($row) !== ['uuid_movement','return_cents']) {
                throw new \DomainException('UC090 owner replay submitted unexpected fields.');
            }
            $uuid=LateDiscountFamilyData::uuid($row['uuid_movement'] ?? null);
            $cents=LateDiscountFamilyData::integer($row['return_cents'] ?? null,99999999999);
            if ($cents===0 || !isset($expected[$uuid]) || $expected[$uuid]!==$cents) {
                throw new \DomainException('UC090 owner replay selected another movement or amount.');
            }
            unset($expected[$uuid]);
        }
        if ($expected!==[]) {
            throw new \DomainException('UC090 owner replay omitted frozen money.');
        }
    }
}
