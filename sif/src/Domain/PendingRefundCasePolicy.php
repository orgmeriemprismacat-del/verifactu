<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

/**
 * Transitional #2178: pure queue projection, not an authorization or writer.
 * Inputs must originate from server-verified durable case and settlement data.
 * A reservation is not a payment, refund, credit or fiscal document.
 */
final class PendingRefundCasePolicy
{
    private const MAX_CENTS = 999999999999;
    private const STATES = [
        'REQUESTED', 'DECISION_REQUIRED', 'AUTHORIZED', 'IN_PROGRESS',
        'PARTIAL', 'REVIEW', 'COMPLETED', 'CANCELLED', 'FISCAL_REVIEW', 'ENTITLEMENT_REVIEW',
    ];

    /** @return array{pending_cents:int,reserved_cents:int,confirmed_cents:int,unresolved:bool} */
    public static function project(string $state, int $requested, int $authorized,
        int $confirmed, int $reserved): array
    {
        if (!in_array($state, self::STATES, true)) {
            throw new \DomainException('Unknown pending refund state');
        }
        foreach ([$requested, $authorized, $confirmed, $reserved] as $amount) {
            if ($amount < 0 || $amount > self::MAX_CENTS) {
                throw new \DomainException('Pending refund amount out of range');
            }
        }
        if ($authorized > $requested || $confirmed > $authorized) {
            throw new \DomainException('Invalid refund authorization or confirmed amount');
        }
        $pending = $authorized - $confirmed;
        $valid = match ($state) {
            'REQUESTED' => $requested > 0 && $authorized === 0 && $confirmed === 0 && $reserved === 0,
            // Review may freeze more than the authorized amount while ownership
            // or the obligation is unresolved. It never authorizes payment.
            'DECISION_REQUIRED' => $pending === 0 && $reserved > 0
                && ($confirmed === 0 || $reserved <= $requested - $confirmed),
            'FISCAL_REVIEW', 'ENTITLEMENT_REVIEW' => $requested === 0 && $authorized === 0 && $confirmed === 0 && $reserved === 0,
            'AUTHORIZED', 'IN_PROGRESS' => $authorized > 0 && $confirmed === 0 && $reserved >= $pending && $reserved <= $requested - $confirmed,
            'PARTIAL' => $confirmed > 0 && $pending > 0 && $reserved >= $pending && $reserved <= $requested - $confirmed,
            'REVIEW' => $reserved >= $pending && ($requested > 0 || $reserved > 0),
            'COMPLETED' => $authorized > 0 && $pending === 0 && $reserved === 0,
            // Cancellation is not silently allowed to extinguish an obligation.
            // Any prior authorized obligation must first be reconciled outside
            // this projection; do not relabel an unpaid or partially paid case.
            'CANCELLED' => $authorized === 0 && $confirmed === 0 && $reserved === 0,
        };
        if (!$valid) {
            throw new \DomainException('Inconsistent pending refund case');
        }
        return [
            'pending_cents' => $pending,
            'reserved_cents' => $reserved,
            'confirmed_cents' => $confirmed,
            'unresolved' => !in_array($state, ['COMPLETED', 'CANCELLED'], true),
        ];
    }

    /** Exact per-lot authorization, with the undecided part permanently held
     * until a later economic decision. The event is immutable; only its
     * authorized portion can be consumed by settlement. No second balance.
     */
    public static function partialAuthorization(array $lots, array $selected): array
    {
        if (!array_is_list($lots) || !array_is_list($selected) || count($lots)!==count($selected)
            || count($lots)>100) throw new \DomainException('Invalid partial authorization scope');
        $rows=[]; $seen=[]; $total=0; $held=0;
        foreach ($lots as $i=>$lot) {
            $id=$lot['enrollment_id']??null; $uuid=$lot['lot_uuid']??null;
            $before=$lot['reserved_cents']??null; $n=$selected[$i];
            if (!is_int($id) || $id<=0 || !is_string($uuid) || $uuid==='' || isset($seen[$uuid])
                || !is_int($before) || $before<0 || $before>self::MAX_CENTS
                || !is_int($n) || $n<0 || $n>$before) throw new \DomainException('Invalid partial authorization lot');
            $seen[$uuid]=true;
            $rows[]=['enrollment_id'=>$id,'lot_uuid'=>$uuid,'before_cents'=>$before,
                'authorized_cents'=>$n,'undecided_cents'=>$before-$n];
            $total+=$n; $held+=$before;
        }
        if ($total<=0 || $total>=$held || $held>self::MAX_CENTS) throw new \DomainException('Invalid partial authorization amount');
        return ['schema'=>'FAC044_PARTIAL_AUTH_V1','authorized_cents'=>$total,'undecided_cents'=>$held-$total,'lots'=>$rows];
    }

    /** Reject a damaged or ambiguous event instead of inferring authorization
     * from the aggregate reserve. Replay returns the exact original selection.
     */
    public static function partialAuthorizationSelection(mixed $proof): array
    {
        if (!is_array($proof) || !is_array($proof['lots']??null) || !array_is_list($proof['lots']))
            throw new \DomainException('Missing partial authorization evidence');
        $lots=[]; $selected=[];
        foreach ($proof['lots'] as $row) {
            $lots[]=['enrollment_id'=>$row['enrollment_id']??null,'lot_uuid'=>$row['lot_uuid']??null,
                'reserved_cents'=>$row['before_cents']??null];
            $selected[]=$row['authorized_cents']??null;
        }
        $canonical=self::partialAuthorization($lots,$selected);
        $same=static function(array $a,array $b):bool {
            ksort($a); ksort($b);
            return $a===$b;
        };
        $actual=$proof;
        unset($actual['lots']);
        $expected=$canonical;
        unset($expected['lots']);
        if (!$same($actual,$expected)) throw new \DomainException('Invalid partial authorization evidence');
        foreach ($canonical['lots'] as $i=>$row) if (!$same($row,$proof['lots'][$i])) throw new \DomainException('Invalid partial authorization evidence');
        return $selected;
    }

    /** Current UC028 caps from locked held lots + the latest authorization.
     * With no partial event, only a fully authorized legacy reserve is valid.
     * Never make an undecided cent spendable, even on a different lot.
     */
    public static function authorizedLotCaps(array $held, int $reserved, int $pending, ?array $proof): array
    {
        if ($pending<0 || $pending>$reserved) throw new \DomainException('Invalid authorized remainder');
        $undecided=[]; $before=[];
        if ($proof!==null) {
            self::partialAuthorizationSelection($proof);
            foreach ($proof['lots'] as $lot) {
                $id=$lot['enrollment_id']; $uuid=$lot['lot_uuid'];
                $undecided[$id][$uuid]=$lot['undecided_cents'];
                $before[$id][$uuid]=$lot['before_cents'];
            }
        }
        $caps=[]; $sum=0; $authorized=0;
        foreach ($held as $id=>$lots) {
            foreach ($lots as $uuid=>$n) {
                $floor=$proof===null?0:($undecided[$id][$uuid]??null);
                if (!is_int($n) || $n<0 || $floor===null || $n<$floor
                    || ($proof!==null && $n>$before[$id][$uuid])) throw new \DomainException('Invalid reserved lot');
                $caps[$id][$uuid]=$n-$floor;
                $sum+=$n; $authorized+=$n-$floor;
                unset($undecided[$id][$uuid]);
            }
        }
        foreach ($undecided as $lots) if ($lots!==[]) throw new \DomainException('Missing authorized lot');
        if ($sum!==$reserved || $authorized!==$pending) throw new \DomainException('Reservation and authorization differ');
        return $caps;
    }

    /** A financial confirmation can exhaust a tranche without closing the case. */
    public static function afterSettlement(int $pending, int $reserved): string
    {
        if ($pending<0 || $reserved<$pending) throw new \DomainException('Invalid settlement remainder');
        return $pending>0?'PARTIAL':($reserved>0?'DECISION_REQUIRED':'COMPLETED');
    }

    /** Sum each case exactly once. No inferred balances, no floating point. */
    public static function totals(array $cases): array
    {
        $totals = ['pending_cents' => 0, 'reserved_cents' => 0,
            'confirmed_cents' => 0, 'unresolved_cases' => 0];
        $seen = [];
        foreach ($cases as $case) {
            $id = $case['case_id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id)
                || isset($seen[$id])) {
                throw new \DomainException('Missing or duplicated pending refund case');
            }
            $seen[$id] = true;
            foreach (['requested_cents','authorized_cents','confirmed_cents','reserved_cents'] as $key) {
                if (!is_int($case[$key] ?? null)) {
                    throw new \DomainException('Invalid case amount');
                }
            }
            if (!is_string($case['state'] ?? null)) {
                throw new \DomainException('Invalid case state');
            }
            $view = self::project($case['state'], $case['requested_cents'],
                $case['authorized_cents'], $case['confirmed_cents'], $case['reserved_cents']);
            foreach (['pending_cents','reserved_cents','confirmed_cents'] as $key) {
                if ($totals[$key] > PHP_INT_MAX - $view[$key]) {
                    throw new \OverflowException('Pending refund aggregate exceeds integer range');
                }
                $totals[$key] += $view[$key];
            }
            $totals['unresolved_cases'] += (int) $view['unresolved'];
        }
        return $totals;
    }
}
