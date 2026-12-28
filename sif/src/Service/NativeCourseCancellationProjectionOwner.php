<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Native FAC044 composition for committed ordinary UC006 children.
 * The existing UC006 journal is the authority. Existing positive reservations require current independent evidence;
 * specialist commercial graphs still require their independent owner.
 */
class NativeCourseCancellationProjectionOwner extends SharedTransitionalProjectionFence
    implements PendingRefundCourseCancellationHandoffProvider
{
    public function __construct(array $config,array $writer,\Closure $coverage,
        private ?\Closure $protection=null,private ?\Closure $receiptApproval=null)
    {parent::__construct($config,$writer,$coverage);}

    public function readCommittedCourseCancellation(PDO $sif,PDO $web,string $event,string $edition,
        int $enrollment,string $actor):array
    {
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment,true);
        $scope=[$enrollment=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
        if (!$this->held($sif,$web,$scope) || $source['state']!=='X')
            throw new \DomainException('CUR010 native handoff unavailable');
        $committed=(new CourseCancellationPendingDecision($sif))->readCommittedChild($event,$edition,$enrollment,$actor);
        if (isset($committed['decision']['mode'])&&($committed['decision']['economic_action']??null)==='NO_PAYMENT') {
            CourseCancellationPendingDecision::assertUnpaidFiscalCurrent($sif,$web,$source,$committed);
            $handoff=self::unpaidFiscalHandoff($committed,$event,$edition,$enrollment,$actor);
        } elseif (isset($committed['decision']['mode'])) {
            $handoff=NativeCourseCancellationReservation::read($sif,$committed,$event,$edition,$enrollment,$actor);
            if (!CourseCancellationPendingDecision::nativeDirectHandoff($committed,$handoff['approval'])
                && !CourseCancellationPendingDecision::historicalFullHold($committed,$handoff['approval'])
                && ($this->protection===null || $this->receiptApproval===null))
                throw new \DomainException('CUR010 current commercial evidence unavailable');
        } else {
            if ($source['payment_cents']!==0) throw new \DomainException('CUR010 late payment requires review');
            $handoff=self::zeroHandoff($committed,$event,$edition,$enrollment,$actor);
        }
        if (!$this->held($sif,$web,$scope))
            throw new \DomainException('CUR010 native handoff lease changed');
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

    /** Already rectified, no money and no FAC044 reservation to reuse.
     * The caller and receiver both prove the current fiscal state. */
    public static function unpaidFiscalHandoff(array $committed,string $event,string $edition,int $enrollment,string $actor):array
    {
        $case=$committed['case'];$decision=$committed['decision'];$result=$committed['result'];
        $date=$case['COMPLETED_AT']??null;
        if (!CourseCancellationPendingDecision::unpaidFiscalDecision($decision,$result)
            || ($committed['individual_notice_excluded']??null)!==true
            || ($case['STATE']??null)!=='COMPLETED'||!CourseReceiptOwnershipJournal::uuid($case['UUID_CASE']??null)
            || !is_string($date)||!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2}) [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?$/D',$date,$m))
            throw new \DomainException('CUR010 unpaid fiscal disposition unavailable');
        CourseCancellationPendingDecision::childRequest($committed,$event,$edition,$enrollment,$actor);
        $handoff=array_intersect_key($committed,array_flip(['manifest','child_key','baixa_request',
            'baixa_decision_hash','uuid_academic_event']));
        $handoff['approval']=['approved'=>true,'case_id'=>$case['UUID_CASE'],'enrollment_id'=>$enrollment,
            'edition'=>$edition,'cancellation_event'=>$event,'cancellation_date'=>$m[1],
            'released_cents'=>0,'lots'=>[],'grants'=>[],'fiscal_status'=>'NOT_REQUIRED',
            'display'=>['reason'=>$decision['administrative_reason'],'invoices'=>[]]];
        CourseCancellationPendingDecision::committedApproval($handoff,$case,$decision,$result,$enrollment,$actor);
        return $handoff;
    }

    // Only the independently provisioned current evidence readers attest money.
    public function courseCancellationProtection(PDO $sif,PDO $web,array $source,string $event,string $actor):array
    {
        if ($this->protection===null || ($source['payment_cents']??null)===0) return [];
        $scope=[$source['enrollment_id']=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
        if (!$this->held($sif,$web,$scope)) throw new \DomainException('CUR010 current protection lease lost');
        $proof=($this->protection)($sif,$web,$source,$event,$actor);
        if (!$this->held($sif,$web,$scope)) throw new \DomainException('CUR010 current protection lease lost');
        return is_array($proof)?$proof:[];
    }

    public function courseCancellationReceiptApproval(PDO $sif,PDO $web,array $scope,string $event,string $actor):bool
    {
        if ($this->receiptApproval===null) return false;
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $id=$scope['current_enrollment_id']??null;
        if (!is_int($id) || $id<1) return false;
        $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id,true);
        $lease=[$id=>['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']]];
        if (($scope['current_idpag']??null)!==$row['idpag'] || !$this->held($sif,$web,$lease)) return false;
        $ok=($this->receiptApproval)($sif,$web,$scope,$event,$actor);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        return $ok===true && $this->held($sif,$web,$lease);
    }
}
