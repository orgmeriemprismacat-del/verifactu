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

    /** Consume the original persisted authorization read by #2188, not
     * an approval reconstructed from the current case or selection. The
     * FAC044 origin key deliberately omits the cancellation event. Bind
     * that event independently and ensure current own lots are contained
     * in the original direct reservation. Linked BAIXA is not supported
     * until its canonical FAC044 reader exists. No academic ACK inferred.
     */
    public static function producerApprovalDigest(array $scope,array $own,mixed $approval):string
    {
        if (!is_array($approval)||($approval['approved']??null)!==true
            ||($approval['cancellation_event']??null)!==($scope['event']??null)
            ||($approval['edition']??null)!==($scope['edition']??null)
            ||($approval['enrollment_id']??null)!==($scope['origin']??null)
            ||!self::uuid($approval['case_id']??null)||$approval['case_id']!==($scope['case_id']??null)
            ||array_key_exists('reuse',$approval)||!is_array($approval['lots']??null)
            ||!is_int($approval['released_cents']??null)||$approval['released_cents']<=0
            ||$own===[])
            throw new \DomainException('REVIEW: original direct cancellation approval unavailable');
        $parts=[];$total=0;
        foreach ($approval['lots'] as $lot=>$entry) {
            $n=$entry['cents']??null;
            if (!self::uuid($lot)||!is_array($entry)||($entry['enrollment_id']??null)!==$scope['origin']
                ||!is_int($n)||$n<=0||$n>999999999999-$total)
                throw new \DomainException('REVIEW: invalid original cancellation lot');
            $parts[$lot]=$n;$total+=$n;
        }
        if ($total!==$approval['released_cents'])
            throw new \DomainException('REVIEW: original cancellation total differs');
        foreach ($own as $lot=>$n) {
            if (!is_int($n)||$n<=0||!isset($parts[$lot])||$n>$parts[$lot])
                throw new \DomainException('REVIEW: current reserve outside original cancellation approval');
        }
        return TransitionalCourseChangeEventBinding::digest(['producer'=>[
            'event'=>$approval['cancellation_event'],'edition'=>$approval['edition'],
            'enrollment_id'=>$approval['enrollment_id'],'case_id'=>$approval['case_id'],
            'released_cents'=>$total,'lots'=>$parts,
        ]]);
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
