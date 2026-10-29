<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: pure candidate post-payment reconciliation. The caller MUST read
 * source amounts and payer identities from locked authoritative WEB/SIF
 * snapshots. This method cannot certify evidence, debt, payment allocations,
 * fiscal classification, refund settlement or entitlement by itself.
 */
final class LateDiscountSettlementPreview
{
    /**
     * @param list<array{line_ref:string,id_insc:int,payer_party_key:string,base:string,discount_before:string,discount_after:string,paid_allocated:string,already_refunded:string,already_credited:string}> $lines
     * @return array{status:string,discount_reduction_cents:int,remaining_debt_cents:int,candidate_surplus_cents:int,by_payer:array<string,array{remaining_debt_cents:int,candidate_surplus_cents:int,line_refs:list<string>}>,financial_effect_authorized:bool}
     */
    public function preview(array $lines): array
    {
        if ($lines === [] || count($lines) > 200) {
            throw new \InvalidArgumentException('UC090 requires one to 200 frozen enrollment lines.');
        }
        $seen = [];
        $perPayer = [];
        $discountReduction = 0;
        $debt = 0;
        $surplus = 0;
        foreach ($lines as $line) {
            if (!is_array($line)
                || !is_string($line['line_ref'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $line['line_ref']) !== 1
                || !is_int($line['id_insc'] ?? null) || $line['id_insc'] < 1
                || !is_string($line['payer_party_key'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $line['payer_party_key']) !== 1
                || isset($seen[$line['line_ref']])) {
                throw new \InvalidArgumentException('UC090 line/payer identity missing or repeated.');
            }
            $seen[$line['line_ref']] = true;
            $base = self::cents($line['base'] ?? null);
            $before = self::cents($line['discount_before'] ?? null);
            $after = self::cents($line['discount_after'] ?? null);
            $paid = self::cents($line['paid_allocated'] ?? null);
            $refunded = self::cents($line['already_refunded'] ?? null);
            $credited = self::cents($line['already_credited'] ?? null);
            if ($before > $base || $after > $base || $after < $before) {
                throw new \InvalidArgumentException('UC090 approved line discount is inconsistent.');
            }
            $netBefore = $base - $before;
            $netAfter = $base - $after;
            // Do not silently repurpose excess external payments or historical
            // refunds as a late-discount credit. Such entries need manual review.
            if ($paid > $netBefore || $refunded + $credited > $paid
                || $refunded + $credited > max(0, $paid - $netAfter)) {
                throw new \DomainException('UC090 allocation requires reconciliation before any customer choice.');
            }
            $remainingDue = max(0, $netAfter - $paid);
            $openSurplus = max(0, $paid - $netAfter) - $refunded - $credited;
            $reduction = $after - $before;
            $discountReduction += $reduction;
            $debt += $remainingDue;
            $surplus += $openSurplus;
            $payerKey = $line['payer_party_key'];
            if (!isset($perPayer[$payerKey])) {
                $perPayer[$payerKey] = ['remaining_debt_cents' => 0, 'candidate_surplus_cents' => 0, 'line_refs' => []];
            }
            $perPayer[$payerKey]['remaining_debt_cents'] += $remainingDue;
            $perPayer[$payerKey]['candidate_surplus_cents'] += $openSurplus;
            $perPayer[$payerKey]['line_refs'][] = $line['line_ref'];
        }
        // Candidate amounts must never be interpreted as an authorization to
        // credit/refund or net different enrollments/fiscal recipients.
        return [
            'status' => 'REVIEW_REQUIRED',
            'discount_reduction_cents' => $discountReduction,
            'remaining_debt_cents' => $debt,
            'candidate_surplus_cents' => $surplus,
            'by_payer' => $perPayer,
            'financial_effect_authorized' => false,
        ];
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(0|[1-9][0-9]{0,8})\.([0-9]{2})$/D', $amount, $m) !== 1) {
            throw new \InvalidArgumentException('UC090 expects exact positive-or-zero decimal strings.');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }
}
