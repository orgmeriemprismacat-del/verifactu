<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private selection binding. No case mutation, release or fiscal approval. */
final class TransitionalMassCourseChangeSelection
{
    /** The handoff is the locked FAC044 reader result, not operator input. */
    public static function scope(array $handoff,string $edition,string $event,int $version,string $actor,
        array $from,array $to):array
    {
        $case=$handoff['case']??null;$own=$handoff['own']??null;
        if (!is_array($case)||!is_array($own)||$own===[]||($case['version']??null)!==$version
            ||($case['enrollment_id']??null)!==($from['enrollment_id']??null)
            ||!self::uuid($case['case_id']??null)||!self::uuid($event)
            ||($case['state']??null)!=='DECISION_REQUIRED'||trim($actor)===''
            ||($case['origin_key']??null)!==hash('sha256',TransitionalMassCancellationFundPlan::originKey(
                $edition,$from['enrollment_id'],$event),true))
            throw new \DomainException('REVIEW: invalid FAC044 selection scope');
        foreach ([$from,$to] as $row) {
            foreach (['enrollment_id','idpag'] as $field)
                if (!is_int($row[$field]??null)||$row[$field]<=0||$row[$field]>2147483647)
                    throw new \DomainException('REVIEW: invalid selection identity');
            foreach (['payment_cents','price_cents'] as $field)
                if (!is_int($row[$field]??null)||$row[$field]<0||$row[$field]>999999999999)
                    throw new \DomainException('REVIEW: invalid selection amounts');
        }
        if ($from['enrollment_id']===$to['enrollment_id']||$from['idpag']===$to['idpag']
            ||($from['state']??null)!=='X'||($to['state']??null)!=='0'||$to['payment_cents']!==0
            ||$to['price_cents']<=0)
            throw new \DomainException('REVIEW: invalid selection destination');
        $total=0;
        foreach ($own as $lot=>$n) {
            if (!self::uuid($lot)||!is_int($n)||$n<=0||$n>999999999999-$total)
                throw new \DomainException('REVIEW: invalid FAC044 lot');
            $total+=$n;
        }
        if (($case['reserved_cents']??null)!==$total||($case['requested_cents']??null)!==$total
            ||($case['authorized_cents']??null)!==0||($case['confirmed_cents']??null)!==0)
            throw new \DomainException('REVIEW: incompatible FAC044 reservation');
        ksort($own,SORT_STRING);
        return ['case_id'=>$case['case_id'],'version'=>$version,'edition'=>$edition,'event'=>$event,'actor'=>$actor,
            'origin'=>$from['enrollment_id'],'destination'=>$to['enrollment_id'],
            'origin_idpag'=>$from['idpag'],'destination_idpag'=>$to['idpag'],
            'origin_paid_cents'=>$from['payment_cents'],'destination_price_cents'=>$to['price_cents'],
            'reservation_sha256'=>hash('sha256',json_encode($own,JSON_THROW_ON_ERROR))];
    }

    /** Approval binds to the exact case, version, destination and held lots.
     * The shared planner still checks receipt provenance and foreign holds.
     */
    public static function validate(array $scope,array $own,mixed $approval):array
    {
        if (!is_array($approval)||($approval['approved']??null)!==true
            ||!is_array($approval['scope']??null)
            // MySQL JSON may reorder object keys. Wrap the scope to preserve
            // its cancellation event (digest() omits only a top-level event).
            ||TransitionalCourseChangeEventBinding::digest(['scope'=>$approval['scope']])
                !==TransitionalCourseChangeEventBinding::digest(['scope'=>$scope])
            ||!is_string($approval['approval_ref']??null)||trim($approval['approval_ref'])!==$approval['approval_ref']
            ||$approval['approval_ref']===''||preg_match('/[\x00-\x1f\x7f]/',$approval['approval_ref'])
            ||strlen($approval['approval_ref'])>160||!is_bool($approval['retention_agreed']??null)
            ||!is_array($approval['selected']??null)||$approval['selected']===[]
            ||array_key_exists('case',$approval)||array_key_exists('own',$approval))
            throw new \DomainException('REVIEW: independent cancellation selection missing or changed');
        $selected=$approval['selected'];
        foreach ($selected as $lot=>$n) {
            if (!self::uuid($lot)||!is_int($n)||$n<=0||!isset($own[$lot])||$n>$own[$lot])
                throw new \DomainException('REVIEW: selection exceeds case reservation');
        }
        ksort($selected,SORT_STRING);
        return ['selected'=>$selected,'retention_agreed'=>$approval['retention_agreed']];
    }

    /** Compare the independently captured #2182 baseline for both rows.
     * WEB zero alone does not establish that the destination has no SIF
     * money or FAC044 commitments. The shared projector checks the ledger.
     */
    public static function assertBaseline(array $scope,array $baseline,array $destinationHeld):void
    {
        $expected=[
            $scope['origin']=>['idpag'=>$scope['origin_idpag'],'before_cents'=>$scope['origin_paid_cents']],
            $scope['destination']=>['idpag'=>$scope['destination_idpag'],'before_cents'=>0],
        ];
        ksort($expected,SORT_NUMERIC);
        ksort($baseline,SORT_NUMERIC);
        if ($baseline!==$expected||$destinationHeld!==[])
            throw new \DomainException('REVIEW: changed cancellation baseline or destination commitment');
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }
}
