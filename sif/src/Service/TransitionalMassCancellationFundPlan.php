<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * #1986/#2178 mass cancellation: pure contract, not an authorization or writer.
 * Inputs are normalized server-side readings under the existing SIF/WEB locks.
 * FAC044 remains the sole owner of cases and reservations. No browser balances.
 */
final class TransitionalMassCancellationFundPlan
{
    private const MAX = 999999999999;

    /** Match FAC044::reserveCourseCancellation exactly; event is trace only.
     * The producer supplies the persisted canonical edition string, not a
     * display label or an identity synthesized by this planner.
     */
    public static function originKey(string $edition, int $enrollment, string $event): string
    {
        if (trim($edition) === '' || strlen($edition) > 160 || $enrollment <= 0
            || !self::uuid($event)) {
            throw new \DomainException('REVIEW: invalid cancellation identity');
        }
        return 'ANUL_CURS:'.hash('sha256',json_encode([$edition,$enrollment],JSON_THROW_ON_ERROR));
    }

    /**
     * New case only. Producer first looks up the canonical existing case and
     * any conflicting manual/mass cancellation. Replays use its durable input.
     * $view is PendingRefundCases::lockedAvailability; $source is the exact
     * TransitionalEnrollmentFundSnapshot read used by that call.
     * $parts is an explicit, independently approved attribution, never FIFO.
     */
    public static function intake(string $edition, int $enrollment, string $event,
        array $source, array $view, array $parts): array
    {
        $key = self::originKey($edition, $enrollment, $event);
        $base = ['origin_key'=>$key, 'enrollment_id'=>$enrollment,
            'edition'=>$edition, 'cancellation_event'=>$event, 'decision_required'=>true,
            'monetary_effect'=>false, 'fiscal_status'=>'REVIEW_FISCAL_COVERAGE',
            'executable'=>false];
        try {
            self::assertSnapshot($source, $view);
            // Existing holds must be resolved/reused by FAC044; never reserve
            // the same cancellation twice or infer a new case from free money.
            if ($view['reserved_cents'] !== 0) {
                throw new \DomainException('EXISTING_RESERVATION_REQUIRES_CASE_LOOKUP');
            }
            $total = self::sum($parts);
            if ($total !== $view['available_cents']) {
                throw new \DomainException('INCOMPLETE_RELEASED_ATTRIBUTION');
            }
            $lots = self::lots($source, $parts, $view['available_by_lot'] ?? []);
            if ($total === 0) {
                // FAC044 may still create a fiscal-only FISCAL_REVIEW case
                // when the approved producer identifies an unpaid document.
                // No monetary reservation or clearance is inferred here.
                return $base+['status'=>'NO_MONETARY_CASE','reserve_cents'=>0,'lots'=>[]];
            }
            $handoff = [];
            foreach ($lots as $lot=>$proof) {
                $handoff[$lot] = ['enrollment_id'=>$enrollment,'cents'=>$proof['selected_cents']];
            }
            return $base+['status'=>'RESERVATION_PROPOSAL','reserve_cents'=>$total,
                'lots'=>$handoff,'receipt_attributions'=>$lots];
        } catch (\DomainException $e) {
            return $base+['status'=>'REVIEW','reason'=>$e->getMessage(),
                'reserve_cents'=>0,'lots'=>[]];
        }
    }

    /**
     * Existing DECISION_REQUIRED case only. $held is all FAC044 reservations
     * for the enrollment; $own is this case's persisted per-lot reservation.
     * The producer must prove membership, ACL, version, actor, agreement,
     * destination consent and fiscal approval from independent sources.
     * This method intentionally cannot authorize or consume any reservation.
     */
    public static function resolution(string $edition, int $enrollment, string $event, array $case, int $version,
        array $source, array $view, array $held, array $own, string $action,
        array $selected, ?int $destination, bool $retentionAgreed): array
    {
        $base = ['case_id'=>$case['case_id']??null,'version'=>$version,
            'action'=>$action,'cancellation_event'=>$event,'executable'=>false,'monetary_effect'=>false,
            'fiscal_status'=>'REVIEW_FISCAL_COVERAGE'];
        try {
            self::assertSnapshot($source,$view);
            $originKey=self::originKey($edition,$enrollment,$event);
            if (!self::uuid($case['case_id']??null) ||
                ($case['origin_key']??null)!==hash('sha256',$originKey,true)
                || ($case['version']??null)!==$version || $version<=0
                || ($case['state']??null)!=='DECISION_REQUIRED'
                || ($case['authorized_cents']??null)!==0 || ($case['confirmed_cents']??null)!==0) {
                throw new \DomainException('STALE_OR_INCOMPATIBLE_CASE');
            }
            if (($case['enrollment_id']??null)!==$enrollment) {
                throw new \DomainException('CASE_ENROLLMENT_MISMATCH');
            }
            $n=self::sum($own);
            if ($n===0 || $n!==($case['reserved_cents']??null)
                || $n!==($case['requested_cents']??null)
                || self::sum($held)!==$view['reserved_cents']) {
                throw new \DomainException('UNRECONCILED_CASE_RESERVATION');
            }
            self::lots($source,$held,$source['eligible_lots']);
            self::lots($source,$own,$held);
            $total=self::sum($selected);
            $lots=self::lots($source,$selected,$own);
            if ($action!=='TRANSFER' && $destination!==null) {
                throw new \DomainException('UNEXPECTED_DESTINATION');
            }
            $reason=match($action) {
                'PENDING'=>$total===0?'NO_EFFECT':'INVALID_DECISION',
                'KEEP'=>$total===0 && $retentionAgreed?'NO_EFFECT_KEEP_AGREED':'KEEP_REQUIRES_AGREEMENT',
                'REFUND_TOTAL'=>$total===$n?'UC028_REQUIRED':'INVALID_DECISION',
                'REFUND_PARTIAL'=>$total>0 && $total<$n
                    ?($retentionAgreed?'UC028_AND_EXPLICIT_RETAIN_REQUIRED':'REMAINDER_DECISION_PENDING')
                    :'INVALID_DECISION',
                'TRANSFER'=>$total>0 && $destination!==null && $destination>0 && $destination!==$enrollment
                    ?'RESERVED_TRANSFER_HANDOFF_NOT_WIRED':'INVALID_DECISION',
                default=>'INVALID_DECISION',
            };
            if (in_array($reason,['INVALID_DECISION','KEEP_REQUIRES_AGREEMENT'],true)) {
                throw new \DomainException($reason);
            }
            // No state transition, release, transfer, REFUND, projection or
            // ACK here. A transfer's remaining reservation must not be dropped.
            return $base+['status'=>'REVIEW','reason'=>$reason,
                'selected_cents'=>$total,'remaining_cents'=>$n-$total,
                'destination_enrollment_id'=>$destination,'receipt_attributions'=>$lots];
        } catch (\DomainException $e) {
            return $base+['status'=>'REVIEW','reason'=>$e->getMessage(),
                'selected_cents'=>0,'receipt_attributions'=>[]];
        }
    }

    private static function assertSnapshot(array $source,array $view):void
    {
        if (($view['status']??null)!=='CALCULATED'
            || ($source['receipts_verified']??null)!==true
            || ($source['owner_verified']??null)!==true
            || !is_array($source['eligible_lots']??null)
            || !is_array($source['receipt_attributions_by_lot']??null)
            || !is_array($source['receipt_roots_by_lot']??null)
            || !is_array($view['available_by_lot']??null)) {
            throw new \DomainException('UNRECONCILED_EVIDENCE');
        }
        foreach (['ledger_cents','web_cents','protected_cents'] as $field) {
            if (!self::amount($source[$field]??null)) {
                throw new \DomainException('UNRECONCILED_EVIDENCE');
            }
        }
        foreach (['held_cents','protected_cents','reserved_cents','available_cents'] as $field) {
            if (!self::amount($view[$field]??null)) {
                throw new \DomainException('UNRECONCILED_EVIDENCE');
            }
        }
        if ($source['ledger_cents']!==$source['web_cents']
            || $view['held_cents']!==$source['ledger_cents']
            || $view['protected_cents']!==min($source['ledger_cents'],$source['protected_cents'])
            || self::sum($source['eligible_lots'])!==$source['ledger_cents']
            || $view['reserved_cents']+$view['available_cents']!==$view['held_cents']-$view['protected_cents']) {
            throw new \DomainException('UNRECONCILED_EVIDENCE');
        }
        // Every remaining lot must have exact physical provenance even if
        // protected or not selected. No aggregate ID_PAG or invoice-only guess.
        self::lots($source,$source['eligible_lots'],$source['eligible_lots']);
        foreach ($view['available_by_lot'] as $lot=>$cap) {
            if (!self::uuid($lot) || !self::amount($cap)
                || !isset($source['eligible_lots'][$lot]) || $cap>$source['eligible_lots'][$lot]
                || $cap>$view['available_cents']) {
                throw new \DomainException('UNRECONCILED_LOT_CAP');
            }
        }
    }

    private static function lots(array $source,array $parts,array $caps):array
    {
        self::sum($parts);
        $result=[];
        ksort($parts,SORT_STRING);
        foreach ($parts as $lot=>$cents) {
            $p=$source['receipt_attributions_by_lot'][$lot]??null;
            $residual=$source['eligible_lots'][$lot]??null;
            if (!is_array($p) || !self::amount($residual)
                || !self::amount($caps[$lot]??null) || $cents>$caps[$lot] || $cents>$residual
                || ($p['remaining_cents']??null)!==$residual
                || !self::uuid($p['root_movement_uuid']??null)
                || !self::uuid($p['uuid_payment']??null)
                || !self::uuid($p['uuid_factura']??null)
                || !is_int($p['line_id']??null) || $p['line_id']<=0
                || !is_int($p['root_enrollment_id']??null) || $p['root_enrollment_id']<=0
                || !array_key_exists('current_invoice_uuid',$p)
                || ($p['current_invoice_uuid']!==null && !self::uuid($p['current_invoice_uuid']))
                || ($source['receipt_roots_by_lot'][$lot]??null)!==$p['root_movement_uuid']) {
                throw new \DomainException('AMBIGUOUS_OR_UNAVAILABLE_LOT');
            }
            $result[$lot]=['root_movement_uuid'=>$p['root_movement_uuid'],
                'uuid_payment'=>$p['uuid_payment'],'uuid_factura'=>$p['uuid_factura'],
                'line_id'=>$p['line_id'],'root_enrollment_id'=>$p['root_enrollment_id'],
                'current_invoice_uuid'=>$p['current_invoice_uuid'],'remaining_cents'=>$residual,
                'selected_cents'=>$cents];
        }
        return $result;
    }

    private static function sum(array $parts):int
    {
        $n=0;
        foreach ($parts as $lot=>$v) {
            if (!self::uuid($lot) || !self::amount($v) || $v===0 || $v>self::MAX-$n) {
                throw new \DomainException('INVALID_LOT_AMOUNT');
            }
            $n+=$v;
        }
        return $n;
    }

    private static function amount(mixed $v):bool
    {
        return is_int($v) && $v>=0 && $v<=self::MAX;
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }
}
