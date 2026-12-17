<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** Internal SIF checkpoint after the exact original shared WEB ACK.
 * Only TransitionalCourseChangeOwner invokes this under its owning sessions,
 * after replaying the committed batch and revalidating the independent
 * approval/fence. No academic WEB or Moodle mutation, and no new ledger.
 * Ordinary changes with no hold or an unchanged original FAC044 surplus hold.
 */
final class TransitionalCourseChangeAcademicHandoff
{
    public static function acknowledge(PDO $sif,PDO $web,array $approval,array $partition,
        array $verified,string $actor,int $origin,int $destination,bool $closedOrigin=false,bool $academicAck=false):array
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV transactions required');
        $event=$approval['event'];
        TransitionalCourseChangeEventBinding::assertLocked($sif,$approval,$event,$actor,$origin,$destination,true,$academicAck);
        TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$approval,$origin,$destination,false,$closedOrigin);
        $plan=TransitionalCourseChangeFunds::assertRecoveryPlan($partition,$verified['projection']);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $journal=$projector->load($sif,$plan['operation']);
        $queue=new PendingRefundCases($sif);
        $held=[$origin=>$queue->reservations($origin),$destination=>$queue->reservations($destination)];
        $actual=$projector->capturePreEffectBaseline($sif,$web,[$origin,$destination]);
        $scope=TransitionalCourseChangePaymentGate::scope($approval,false);
        $surplus=$partition['reserve_parts']===[]?null:
            TransitionalCourseChangeSurplusEvidence::locked($sif,$approval,$partition,$actor,$origin,$destination);
        $details=self::checkpoint($partition,$verified,$journal,$actual,$held,$scope,$surplus);
        $repo=new CourseChangeRepository(new UuidGenerator());
        $row=$repo->findByUuid($sif,$event,true);
        if ($row===null) throw new \DomainException('REVIEW: course change event missing');
        $reused=$row['STATUS']==='ACADEMIC_PENDING'||($academicAck&&$row['STATUS']==='COMMUNICATION_PENDING');
        if (!$reused) {
            $repo->appendPhase($sif,$event,'ECONOMIC','ACKNOWLEDGED',$details,$actor);
            $repo->transition($sif,$event,['ECONOMIC_PENDING'],'ACADEMIC_PENDING',$destination);
        }
        TransitionalCourseChangeEventBinding::assertLocked($sif,$approval,$event,$actor,$origin,$destination,true,$academicAck);
        $current=$repo->findByUuid($sif,$event,true);
        $phases=$repo->phases($sif,$event);
        if ($current===null||!in_array($current['STATUS'],$academicAck?['ACADEMIC_PENDING','COMMUNICATION_PENDING']:['ACADEMIC_PENDING'],true)
            ||count($phases)!==($current['STATUS']==='COMMUNICATION_PENDING'?4:3))
            throw new \DomainException('REVIEW: academic handoff not persisted');
        self::assertCheckpoint($phases[2],$details,$actor);
        if ($projector->load($sif,$plan['operation'])!==$journal||!$sif->inTransaction()||!$web->inTransaction())
            throw new \DomainException('REVIEW: ACK or owning transaction changed');
        return array_replace($verified,['status'=>'ACADEMIC_PENDING','academic_handoff_reused'=>$reused,'academic_checkpoint'=>$details]);
    }

    /** Pure postcondition, using normalized journal and locked WEB/ledger
     * baseline from #2182. ACK alone is not proof of current amounts. */
    public static function checkpoint(array $partition,array $verified,?array $journal,
        array $actual,array $held,array $scope,?array $surplus=null):array
    {
        $reserved=$partition['reserve_parts']??null;
        if (!is_array($reserved)||!array_key_exists('surplus_case_id',$verified))
            throw new \DomainException('REVIEW: FAC044 case reconciliation required');
        ksort($reserved,SORT_STRING);
        if ($reserved===[]) {
            if ($surplus!==null||$verified['surplus_case_id']!==null)
                throw new \DomainException('REVIEW: unexpected FAC044 case');
        } elseif ($surplus===null||($surplus['case_id']??null)!==$verified['surplus_case_id']
            ||($surplus['lots']??null)!==$reserved||($surplus['reserved_cents']??null)!==array_sum($reserved)) {
            throw new \DomainException('REVIEW: FAC044 case reconciliation required');
        }
        if (($verified['status']??null)!=='MONETARY_ACKNOWLEDGED'||($verified['approval_scope']??null)!==$scope
            ||($scope['new_effect']??null)!==false||$journal===null||($journal['acknowledged']??null)!==true
            ||($journal['plan']??null)!==($verified['projection']??null)
            ||!is_array($journal['ack_events']??null)||!is_array($journal['events']??null))
            throw new \DomainException('REVIEW: original shared ACK required');
        $plan=$journal['plan'];$expected=[];$acks=[];
        if (($plan['kind']??null)!=='TRANSFER'||!is_array($plan['rows']??null)||count($plan['rows'])!==2
            ||!is_string($plan['operation']??null)||preg_match('/^[a-f0-9]{64}$/D',$plan['operation'])!==1
            ||!is_string($plan['sha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$plan['sha256'])!==1)
            throw new \DomainException('REVIEW: invalid shared ACK plan');
        foreach ($plan['rows'] as $row) {
            $id=$row['enrollment_id'];
            $expected[$id]=['idpag'=>$row['idpag'],'before_cents'=>$row['after_cents']];
            $ack=$journal['ack_events'][$id]??null;$prepare=$journal['events'][$id]??null;
            if (!self::uuid($ack)||!self::uuid($prepare)||$ack===$prepare||in_array($ack,$acks,true))
                throw new \DomainException('REVIEW: missing causal ACK identity');
            $acks[$id]=$ack;
        }
        ksort($expected,SORT_NUMERIC);ksort($actual,SORT_NUMERIC);ksort($held,SORT_NUMERIC);
        $ids=[$scope['origin'],$scope['destination']];sort($ids,SORT_NUMERIC);
        if (is_array($held[$scope['origin']]??null)) ksort($held[$scope['origin']],SORT_STRING);
        if (array_keys($expected)!==$ids||$actual!==$expected||array_keys($held)!==$ids
            ||count($journal['ack_events'])!==2||count($journal['events'])!==2
            ||$expected[$scope['origin']]['idpag']!==$scope['origin_idpag']
            ||$expected[$scope['destination']]['idpag']!==$scope['destination_idpag']
            ||$expected[$scope['origin']]['before_cents']!==array_sum($reserved)
            ||$held[$scope['origin']]!==$reserved||$held[$scope['destination']]!==[])
            throw new \DomainException('REVIEW: monetary amounts or reservations changed after ACK');
        if (!is_string($scope['approval_sha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$scope['approval_sha256'])!==1)
            throw new \DomainException('REVIEW: approval digest unavailable');
        ksort($acks,SORT_NUMERIC);
        $details=['approval_sha256'=>$scope['approval_sha256'],'projection_operation'=>$plan['operation'],
            'projection_sha256'=>$plan['sha256'],'ack_events'=>$acks];
        if ($surplus!==null) $details['surplus_case_sha256']=TransitionalCourseChangeSurplusEvidence::digest($surplus);
        return $details;
    }

    public static function assertCheckpoint(array $phase,array $expected,string $actor):void
    {
        if (($phase['PHASE']??null)!=='ECONOMIC'||($phase['RESULT']??null)!=='ACKNOWLEDGED'
            ||($phase['ACTOR_ID']??null)!==$actor)
            throw new \DomainException('REVIEW: invalid academic checkpoint');
        $stored=json_decode((string)($phase['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($stored)||!is_array($stored['ack_events']??null))
            throw new \DomainException('REVIEW: invalid checkpoint details');
        ksort($stored['ack_events'],SORT_NUMERIC);ksort($stored,SORT_STRING);ksort($expected,SORT_STRING);
        if ($stored!==$expected) throw new \DomainException('REVIEW: academic checkpoint changed');
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }
}
