<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Immutable FAC044 allocation event. Requested money is never rewritten;
 * this records the exact part disposed by an internal transfer, separately
 * from cash returned by UC028. No independent authorization is minted here. */
final class TransitionalReservedTransferDecision
{
    public static function map(array $parts,bool $allowEmpty=false):array
    {
        if ((!$allowEmpty&&$parts===[])||count($parts)>256) throw new \DomainException('Invalid reservation lots');
        $sum=0;
        foreach ($parts as $lot=>$n) {
            if (!self::uuid($lot)||!is_int($n)||$n<=0||$n>999999999999-$sum)
                throw new \DomainException('Invalid reservation lot or amount');
            $sum+=$n;
        }
        ksort($parts,SORT_STRING);
        return $parts;
    }

    public static function allocation(string $caseId,int $version,string $actor,string $commandHash,
        string $approvalRef,int $origin,int $destination,array $before,array $selected,array $plan,
        ?string $previewDigest=null):array
    {
        if (!self::uuid($caseId)||$version<1||$version>=4294967295||trim($actor)===''
            ||!self::sha($commandHash)||trim($approvalRef)===''||strlen($approvalRef)>160
            ||$origin<1||$destination<1||$origin===$destination
            ||($previewDigest!==null&&!self::sha($previewDigest)))
            throw new \DomainException('Invalid reserved transfer identity');
        $before=self::map($before);$selected=self::map($selected);
        $partition=TransitionalMassCancellationFundPlan::reservationPartition($before,$before,$before,$selected,'TRANSFER',false);
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($plan);
        $rows=array_column($plan['rows'],null,'enrollment_id');
        $n=$partition['selected_cents'];
        if ($plan['kind']!=='TRANSFER'||count($rows)!==2||!isset($rows[$origin],$rows[$destination])
            ||$rows[$origin]['before_cents']-$rows[$origin]['after_cents']!==$n
            ||$rows[$destination]['after_cents']-$rows[$destination]['before_cents']!==$n)
            throw new \DomainException('Reserved transfer projection differs from selection');
        $event=['schema'=>'FAC044_RESERVED_TRANSFER_V1','case_id'=>$caseId,'prior_version'=>$version,
            'actor_id'=>$actor,'command_sha256'=>$commandHash,'approval_ref'=>$approvalRef,
            'origin'=>$origin,'destination'=>$destination,'before'=>$before,'selected'=>$selected,
            'remaining'=>$partition['pending_by_lot'],'transferred_cents'=>$n,'projection'=>$plan];
        if ($previewDigest!==null) $event['preview_sha256']=$previewDigest;
        return $event+['sha256'=>hash('sha256',json_encode($event,JSON_THROW_ON_ERROR))];
    }

    /** Canonical reconstruction tolerates JSON object key order, not changed data. */
    public static function decode(array $event):array
    {
        try {
            $canonical=self::allocation(($event['case_id']??null),($event['prior_version']??null),($event['actor_id']??null),
                ($event['command_sha256']??null),($event['approval_ref']??null),($event['origin']??null),($event['destination']??null),
                ($event['before']??null),($event['selected']??null),($event['projection']??null),
                ($event['preview_sha256']??null));
        } catch (\TypeError|\ErrorException $e) { throw new \DomainException('Malformed reserved transfer event',0,$e); }
        $actual=$event;$expected=$canonical;
        // Both maps are independently normalized; reject extra or altered fields.
        foreach (['before','selected','remaining'] as $field) {
            if (!is_array($actual[$field]??null)) throw new \DomainException('Missing reserved transfer lot map');
            $actual[$field]=self::map($actual[$field],$field==='remaining');
        }
        $actual['projection']=TransitionalEnrollmentPaymentProjection::normalizeStored($actual['projection']);
        ksort($actual);ksort($expected);
        if ($actual!==$expected) throw new \DomainException('Reserved transfer event changed');
        return $canonical;
    }

    public static function uuid(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1; }
    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
}
