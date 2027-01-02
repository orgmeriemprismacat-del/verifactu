<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Read-only presentation of the canonical availability guard and reconciled
 * case amounts. Null means missing evidence, not zero. Never a debit permit. */
final class StudentWalletSummary
{
    private const METRICS=['original','returned','retained','available','committed','undecided'];

    public static function review(int $id,?string $reason=null):array
    {
        $out=['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_ENROLLMENT_WALLET','status'=>'REVIEW',
            'read_only'=>true,'metrics'=>array_fill_keys(self::METRICS,null)];
        if (in_array($reason,['OWNER_DISABLED','FENCE_DISABLED','EVIDENCE_UNRECONCILED','OWNER_NOT_PROVISIONED','OWNER_PERMISSIONS_UNSAFE','OWNER_CONTRACT_INVALID'],true)) $out['reason']=$reason;
        return $out;
    }

    /** Only explicit deployment failures are a read-only REVIEW. Never
     * swallow an unknown exception, denial, database error or cleanup failure. */
    public static function ownerConfigurationReview(\Throwable $error): ?string
    {
        if (get_class($error)!==\RuntimeException::class && get_class($error)!==\LogicException::class) return null;
        return match($error->getMessage()) {
            'FAC044 shared owner file missing','FAC044 shared owner not provisioned'=>'OWNER_NOT_PROVISIONED',
            'FAC044 shared owner permissions unsafe'=>'OWNER_PERMISSIONS_UNSAFE',
            'FAC044 shared fence contract missing','Shared projection owner configuration incomplete',
            'Shared projection writer not provisioned'=>'OWNER_CONTRACT_INVALID',
            default=>null,
        };
    }

    public static function giftEntitlement(int $id):array
    {
        $out=self::review($id);
        $out['status']='GIFT_ENTITLEMENT';
        return $out;
    }

    private static function amount(mixed $n):bool
    {
        return is_int($n)&&$n>=0&&$n<=999999999999;
    }

    public static function project(int $id,array $source,array $view,?array $cases):array
    {
        $out=self::review($id);
        // All six metrics require a complete, individually scoped case read;
        // never leak hidden case totals via subtraction or a global balance.
        if (($view['status']??null)!=='CALCULATED'||$cases===null) return $out;
        $movement=$source['movement_diagnostic']??[];
        foreach (['held_cents','reserved_cents','protected_cents','available_cents'] as $name)
            if (!self::amount($view[$name]??null)) return $out;
        foreach (['direct_allocation_cents','registered_refund_exit_cents','ledger_residual_cents'] as $name)
            if (!self::amount($movement[$name]??null)) return $out;
        foreach (['reserved','confirmed','committed','undecided'] as $name)
            if (!self::amount($cases[$name]??null)) return $out;
        $held=$view['held_cents'];$reserved=$view['reserved_cents'];
        if ($movement['ledger_residual_cents']!==$held||$cases['reserved']!==$reserved
            ||$reserved+$view['protected_cents']>$held
            ||$view['available_cents']>$held-$reserved-$view['protected_cents']
            ||$cases['committed']+$cases['undecided']!==$reserved) return $out;
        $out['status']='CALCULATED';
        $out['metrics']=[
            'original'=>$movement['direct_allocation_cents'],
            'returned'=>(($cases['confirmed_verified']??null)===true
                &&$cases['confirmed']===$movement['registered_refund_exit_cents'])?$cases['confirmed']:null,
            'retained'=>$held-$reserved,
            'available'=>$view['available_cents'],
            'committed'=>$cases['committed'],
            'undecided'=>$cases['undecided'],
        ];
        // Gross movements from the same reconciled ledger, never inferred
        // from the difference between commercial price and current payment.
        if (self::amount($movement['incoming_transfer_cents']??null)
            &&self::amount($movement['outgoing_transfer_cents']??null)) {
            $out['transfers']=['incoming_cents'=>$movement['incoming_transfer_cents'],
                'outgoing_cents'=>$movement['outgoing_transfer_cents']];
        }
        if (($source['wallet_transfer_restricted']??null)===true) {
            // Complete monetary provenance can establish the economic amount
            // while fiscal reassignment/credit reuse still needs its owner.
            $out['transfer_available_cents']=0;
            $out['transfer_restriction']='HISTORICAL_PROVENANCE_ONLY';
            if(isset($source['wallet_restriction_reasons']))$out['restriction_reasons']=$source['wallet_restriction_reasons'];
        }
        return $out;
    }
}
