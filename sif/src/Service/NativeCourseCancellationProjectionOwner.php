<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Native FAC044 composition for the committed ordinary zero-payment child.
 * The existing UC006 journal is the authority. Positive reservations and
 * specialist commercial graphs still require their independent owner.
 */
final class NativeCourseCancellationProjectionOwner extends SharedTransitionalProjectionFence
    implements PendingRefundCourseCancellationHandoffProvider
{
    public function readCommittedCourseCancellation(PDO $sif,PDO $web,string $event,string $edition,
        int $enrollment,string $actor):array
    {
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment);
        $scope=[$enrollment=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
        if (!$this->held($sif,$web,$scope) || $source['state']!=='X' || $source['payment_cents']!==0)
            throw new \DomainException('CUR010 native zero handoff unavailable');
        $committed=(new CourseCancellationPendingDecision($sif))->readCommittedChild($event,$edition,$enrollment,$actor);
        $handoff=self::zeroHandoff($committed,$event,$edition,$enrollment,$actor);
        if (!$this->held($sif,$web,$scope))
            throw new \DomainException('CUR010 native zero handoff lease changed');
        return $handoff;
    }

    /** Pure adapter of the already verified committed child, not an approval
     * endpoint. The receiver independently revalidates the journal, zero
     * live funds, invoice inventory, absence of another case and ACK. */
    public static function zeroHandoff(array $committed,string $event,string $edition,int $enrollment,string $actor):array
    {
        $case=$committed['case']??[];
        $decision=$committed['decision']??[];
        $result=$committed['result']??[];
        $completed=$case['COMPLETED_AT']??null;
        $uuid=$case['UUID_CASE']??null;
        $snapshot=json_decode((string)($case['SNAPSHOT_JSON']??''),true);
        $stored=json_decode((string)($case['DECISION_JSON']??''),true);
        if (!is_array($snapshot) || !is_array($stored)
            || !is_array($case) || !is_array($decision) || !is_array($result)
            || array_key_exists('mode',$decision) || ($committed['individual_notice_excluded']??null)!==true
            || ($case['STATE']??null)!=='COMPLETED' || !CourseReceiptOwnershipJournal::uuid($uuid)
            || !is_string($completed) || !preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2}) [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?$/D',$completed,$m)
            || !is_string($decision['administrative_reason']??null)
            || !CourseCancellationPendingDecision::ordinaryZeroMatches($case,$snapshot,$stored,$decision,$result,$enrollment))
            throw new \DomainException('CUR010 independent commercial approval required');
        CourseCancellationPendingDecision::childRequest($committed,$event,$edition,$enrollment,$actor);
        $handoff=array_intersect_key($committed,array_flip(['manifest','child_key','baixa_request',
            'baixa_decision_hash','uuid_academic_event']));
        $handoff['approval']=['approved'=>true,'case_id'=>$uuid,'enrollment_id'=>$enrollment,
            'edition'=>$edition,'cancellation_event'=>$event,'cancellation_date'=>$m[1],
            'released_cents'=>0,'lots'=>[],'grants'=>[],'fiscal_status'=>'NOT_REQUIRED',
            'display'=>['reason'=>$decision['administrative_reason'],'invoices'=>[]]];
        CourseCancellationPendingDecision::committedApproval($handoff,$case,$decision,$result,$enrollment,$actor);
        return $handoff;
    }

    // No retention or receipt authority is manufactured by a zero handoff.
    public function courseCancellationProtection(PDO $sif,PDO $web,array $source,string $event,string $actor):array
    {return [];}

    public function courseCancellationReceiptApproval(PDO $sif,PDO $web,array $scope,string $event,string $actor):bool
    {return false;}
}
