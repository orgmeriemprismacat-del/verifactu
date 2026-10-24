<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: arithmetic-only candidate difference per frozen commercial line.
 * Inputs must come from an independently authenticated, eligible, versioned
 * snapshot; this class neither checks eligibility nor authorizes fiscal or
 * payment effects. In particular, a positive delta is NOT a refund.
 */
final class LateDiscountLineDeltaPreview
{
    /**
     * @param list<array{line_ref:string,id_insc:int,base:string,discount_before:string,discount_after:string}> $lines
     * @return array{state:string,candidate_reduction_cents:int,lines:list<array<string,int|string>>,fiscal_action:string,money_action:string}
     */
    public function preview(array $lines): array
    {
        if ($lines === [] || count($lines) > 200) {
            throw new \InvalidArgumentException('UC090 expects 1..200 frozen commercial lines.');
        }
        $seen = [];
        $result = [];
        $candidate = 0;
        foreach ($lines as $line) {
            if (!is_array($line)
                || !is_string($line['line_ref'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $line['line_ref']) !== 1
                || !is_int($line['id_insc'] ?? null) || $line['id_insc'] <= 0
                || isset($seen[$line['line_ref']])) {
                throw new \InvalidArgumentException('UC090 requires unique line identity and enrollment.');
            }
            $seen[$line['line_ref']] = true;
            $base = self::cents($line['base'] ?? null);
            $before = self::cents($line['discount_before'] ?? null);
            $after = self::cents($line['discount_after'] ?? null);
            if ($before > $base || $after > $base || $after < $before) {
                throw new \InvalidArgumentException('UC090 discount change conflicts with the frozen line.');
            }
            $delta = $after - $before;
            $candidate += $delta;
            $result[] = [
                'line_ref' => $line['line_ref'],
                'id_insc' => $line['id_insc'],
                'net_before_cents' => $base - $before,
                'net_after_cents' => $base - $after,
                'candidate_reduction_cents' => $delta,
            ];
        }
        return [
            'state' => $candidate === 0 ? 'NO_CHANGE' : 'REVIEW_REQUIRED',
            'candidate_reduction_cents' => $candidate,
            'lines' => $result,
            'fiscal_action' => 'UNCLASSIFIED',
            'money_action' => 'NOT_AUTHORIZED',
        ];
    }

    private static function cents(mixed $value): int
    {
        // Exact decimal string only: no float, locale-dependent separators,
        // negative values or rounding. Max 999,999,999.99 per component.
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,8})\.([0-9]{2})$/D', $value, $m) !== 1) {
            throw new \InvalidArgumentException('UC090 monetary amount must be exact decimal string.');
        }
        return ((int) $m[1] * 100) + (int) $m[2];
    }
}
