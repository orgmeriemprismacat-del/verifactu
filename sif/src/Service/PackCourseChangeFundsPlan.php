<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;

/**
 * UC071 PACK: plan actual family funds, not the commercial price or WEB paid
 * projection. The caller must supply reconciled ledger balances, with proven
 * holder scope and a durably reserved destination. This class writes nothing.
 */
final class PackCourseChangeFundsPlan
{
    private static function fail(string $reason): never
    {
        throw new DomainException($reason);
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) !== 1
            || (int) $value > 2147483647) {
            self::fail('PACK_EXECUTION_ID_INVALID');
        }
        return (int) $value;
    }

    public static function cents(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string) $value) !== 1) {
            self::fail('PACK_EXECUTION_MONEY_INVALID');
        }
        $parts = explode('.', (string) $value, 2);
        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * $ledger: enrollment ID => ['available'=>exact decimal, 'holder_key'=>opaque
     * verified SIF owner identity or null for a zero balance]. Must include the
     * reserved destination with zero balance. Never build this from PAGAMENT.
     * $preview is a frozen server-generated PACK commercial preview (#2175).
     */
    public static function build(array $preview, int $source, int $target, array $ledger, string $mode): array
    {
        if (!in_array($mode, ['TRANSITIONAL', 'FULL'], true)
            || ($preview['kind'] ?? null) !== 'PACK'
            || $source < 1 || $target < 1 || $source === $target) {
            self::fail('PACK_EXECUTION_SCOPE_INVALID');
        }
        $idpag = self::id($preview['idpag'] ?? null);
        $pack = self::id($preview['pack_origin_id'] ?? null);
        $lines = $preview['lines'] ?? null;
        if (!is_array($lines) || !array_is_list($lines) || count($lines) < 2 || count($lines) > 500) {
            self::fail('PACK_EXECUTION_SCOPE_INVALID');
        }
        $before = $after = [];
        $seen = [];
        $totalBefore = $totalAfter = $paid = 0;
        $holder = null;
        $replacement = false;
        foreach ($lines as $offset => $line) {
            if (!is_array($line)) self::fail('PACK_EXECUTION_SCOPE_INVALID');
            $oldId = self::id($line['enrollment_id'] ?? null);
            if ($oldId === $target || isset($seen[$oldId])
                || self::id($line['ordinal'] ?? null) !== $offset + 1
                || ($line['replaced'] ?? null) !== ($oldId === $source)) {
                self::fail('PACK_EXECUTION_SCOPE_INVALID');
            }
            $seen[$oldId] = true;
            $newId = $oldId === $source ? $target : $oldId;
            $replacement = $replacement || $oldId === $source;
            $oldNet = self::cents($line['a_pagar_before'] ?? null);
            $newNet = self::cents($line['a_pagar_after'] ?? null);
            $base = self::cents($line['base_after'] ?? null);
            $discount = self::cents($line['discount_after'] ?? null);
            if ($discount > $base || $base - $discount !== $newNet
                || (($preview['same_hours'] ?? null) === true && $oldNet !== $newNet)) {
                self::fail('PACK_EXECUTION_PRICE_MISMATCH');
            }
            $entry = $ledger[$oldId] ?? null;
            if (!is_array($entry)) self::fail('PACK_EXECUTION_LEDGER_MISSING');
            $available = self::cents($entry['available'] ?? null);
            // WEB is only a comparison, never a source of funds.
            if ($available !== self::cents($line['pagament_web_before'] ?? null)
                || $available > $oldNet) {
                self::fail('PACK_EXECUTION_LEDGER_MISMATCH');
            }
            if ($available > 0) {
                $owner = $entry['holder_key'] ?? null;
                if (!is_string($owner) || $owner === '' || strlen($owner) > 160) {
                    self::fail('PACK_EXECUTION_HOLDER_UNVERIFIED');
                }
                if ($holder !== null && !hash_equals($holder, $owner)) {
                    self::fail('PACK_EXECUTION_MULTIPLE_HOLDERS');
                }
                $holder = $owner;
            }
            $before[$oldId] = ['ordinal'=>$offset + 1, 'obligation'=>$oldNet, 'available'=>$available];
            $after[$newId] = ['ordinal'=>$offset + 1, 'obligation'=>$newNet, 'base'=>$base,
                'discount'=>$discount, 'source_id'=>$oldId, 'edition'=>$line['after_edition'] ?? null];
            $totalBefore += $oldNet;
            $totalAfter += $newNet;
            $paid += $available;
        }
        if (!$replacement || count($ledger) !== count($before) + 1
            || !is_array($ledger[$target] ?? null)
            || self::cents($ledger[$target]['available'] ?? null) !== 0
            || $totalBefore !== self::cents($preview['total_before'] ?? null)
            || $totalAfter !== self::cents($preview['total_after'] ?? null)
            || $paid !== self::cents($preview['web_projection']['paid_before'] ?? null)) {
            self::fail('PACK_EXECUTION_TOTAL_OR_TARGET_MISMATCH');
        }

        // Payment order remains PACK_ORDINAL, independent of price allocation.
        // Keep funds already at their final enrollment whenever possible.
        $remaining = min($paid, $totalAfter);
        $deficits = $donors = [];
        foreach ($after as $id => &$line) {
            $desired = min($remaining, $line['obligation']);
            $remaining -= $desired;
            $current = $before[$id]['available'] ?? 0;
            $line['desired'] = $desired;
            $line['pending'] = $line['obligation'] - $desired;
            if ($current < $desired) $deficits[$id] = $desired - $current;
        }
        unset($line);
        foreach ($before as $id => $line) {
            $desired = $after[$id]['desired'] ?? 0;
            if ($line['available'] > $desired) $donors[$id] = $line['available'] - $desired;
        }

        $transfers = [];
        foreach ($deficits as $dest => $deficit) {
            foreach ($donors as $origin => &$available) {
                $amount = min($deficit, $available);
                if ($amount === 0) continue;
                if ($origin === $dest) self::fail('PACK_EXECUTION_INTERNAL_ERROR');
                $transfers[] = ['order'=>count($transfers) + 1, 'source_enrollment_id'=>$origin,
                    'target_enrollment_id'=>$dest, 'amount'=>self::money($amount)];
                $available -= $amount;
                $deficit -= $amount;
                if ($deficit === 0) break;
            }
            unset($available);
            if ($deficit !== 0) self::fail('PACK_EXECUTION_INTERNAL_ERROR');
        }
        $excess = [];
        foreach ($donors as $id => $amount) {
            if ($amount > 0) $excess[$id] = self::money($amount);
        }
        if (array_sum($donors) !== max(0, $paid - $totalAfter) || $remaining !== 0) {
            self::fail('PACK_EXECUTION_INTERNAL_ERROR');
        }

        $fee = self::cents($preview['management_fee']['amount'] ?? null);
        $status = $fee > 0 ? 'FEE_REQUIRES_SEPARATE_COVERAGE'
            : ($excess !== [] ? ($mode === 'TRANSITIONAL' ? 'MANUAL_EXCESS_REVIEW' : 'EXCESS_DECISION_REQUIRED')
                : ($mode === 'TRANSITIONAL' && $paid > 0 ? 'TRANSITIONAL_RECONCILIATION_REQUIRED' : 'FUNDS_PLAN_READY'));
        $beforeProjection = $afterProjection = [];
        foreach ($before as $id => $line) {
            $beforeProjection[] = ['enrollment_id'=>$id, 'ordinal'=>$line['ordinal'],
                'a_pagar'=>self::money($line['obligation']), 'confirmed_funds'=>self::money($line['available'])];
        }
        foreach ($after as $id => $line) {
            $afterProjection[] = ['enrollment_id'=>$id, 'ordinal'=>$line['ordinal'],
                'source_enrollment_id'=>$line['source_id'], 'edition'=>$line['edition'],
                'base'=>self::money($line['base']), 'discount'=>self::money($line['discount']),
                'a_pagar'=>self::money($line['obligation']), 'pagament_after'=>self::money($line['desired']),
                'pending'=>self::money($line['pending'])];
        }
        return ['schema'=>'UC071_PACK_FUNDS_PLAN_V1', 'status'=>$status, 'mode'=>$mode,
            'idpag'=>$idpag, 'pack_origin_id'=>$pack, 'source_enrollment_id'=>$source,
            'target_enrollment_id'=>$target, 'before'=>$beforeProjection, 'after'=>$afterProjection,
            'transfers'=>$transfers, 'unresolved_excess_by_source'=>$excess,
            'pack_total_before'=>self::money($totalBefore), 'pack_total_after'=>self::money($totalAfter),
            'confirmed_funds_total'=>self::money($paid), 'pack_pending'=>self::money(max(0,$totalAfter-$paid)),
            'pack_excess'=>self::money(max(0,$paid-$totalAfter)), 'management_fee'=>self::money($fee),
            'fee_pending_separate_review'=>$fee > 0, 'creates_charge'=>false, 'creates_invoice'=>false,
            'creates_credit_or_refund'=>false];
    }
}
