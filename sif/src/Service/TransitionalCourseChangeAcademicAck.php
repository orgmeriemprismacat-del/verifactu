<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** UC071 academic ACK. Only the private owner may call after verifying the
 * committed WEB and Moodle checkpoints and the original monetary replay.
 * Communications are intentionally separate; no notification is sent or
 * enqueued by this phase and the operation is not COMPLETED.
 */
final class TransitionalCourseChangeAcademicAck
{
    public static function record(PDO $sif,PDO $web,array $a,array $verified):array
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV transactions required');
        $event=$a['event'];$actor=$a['actor'];$origin=$a['origin'];$destination=$a['destination'];
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination,true,true);
        TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination,false,true);
        $repo=new CourseChangeRepository(new UuidGenerator());
        $row=$repo->findByUuid($sif,$event,true);
        $phases=$repo->phases($sif,$event);
        if ($row===null||!in_array($row['STATUS'],['ACADEMIC_PENDING','COMMUNICATION_PENDING'],true))
            throw new \DomainException('REVIEW: academic ACK event unavailable');
        $reused=$row['STATUS']==='COMMUNICATION_PENDING';
        if (count($phases)!==($reused?4:3)) throw new \DomainException('REVIEW: inconsistent academic history');
        TransitionalCourseChangeAcademicHandoff::assertCheckpoint($phases[2],$verified['academic_checkpoint'],$actor);
        $q=$web->prepare('SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE');
        if (!$q->execute([$origin])) throw new \RuntimeException('WEB academic ACK unavailable');
        $jobs=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($jobs)!==1) throw new \DomainException('REVIEW: original WEB job missing');
        $job=$jobs[0];
        TransitionalCourseChangeAcademicClosure::assertJob($a,$job);
        $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
        $closure=json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR);
        $moodle=TransitionalCourseChangeMoodleCheckpoint::checkpoint($a,$closure,$plan,
            TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
        TransitionalCourseChangeMoodleCheckpoint::assertStored($job,$moodle);
        $details=self::details($a,$verified,$closure,$moodle);
        if (!$reused) {
            $repo->appendPhase($sif,$event,'ACADEMIC','COMPLETED',$details,$actor);
            $repo->transition($sif,$event,['ACADEMIC_PENDING'],'COMMUNICATION_PENDING',$destination);
        }
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination,true,true);
        $saved=$repo->findByUuid($sif,$event,true);$history=$repo->phases($sif,$event);
        if (($saved['STATUS']??null)!=='COMMUNICATION_PENDING'||count($history)!==4)
            throw new \DomainException('REVIEW: academic ACK not persisted');
        self::assertPhase($history[3],$details,$actor);
        return array_replace($verified,['status'=>'COMMUNICATION_PENDING','academic_ack_reused'=>$reused,
            'communications'=>'PENDING']);
    }

    /** Private owner calls only after record() replays the committed SIF ACK
     * and verifies all three academic checkpoints under the original locks. */
    public static function releaseDestination(PDO $sif,PDO $web,array $a,array $verified):void
    {
        if (($verified['academic_ack_reused']??null)!==true||($verified['status']??null)!=='COMMUNICATION_PENDING'
            ||!$sif->inTransaction()||!$web->inTransaction()||getenv('SIF_ENV')!=='development')
            throw new \LogicException('Committed academic ACK replay required');
        $phase=TransitionalCourseChangeAcademicClosure::lockedPhase($web,$a);
        if ($phase==='COMPLETE') return;
        if ($phase!=='PAID_MOODLE_ACKNOWLEDGED') throw new \DomainException('REVIEW: committed Moodle ACK required');
        $q=$web->prepare("UPDATE intra_course_change_2007 SET phase='COMPLETE'
            WHERE source_id=? AND target_id=? AND phase='PAID_MOODLE_ACKNOWLEDGED'
            AND paid_preparation IS NOT NULL AND paid_academic IS NOT NULL AND paid_moodle IS NOT NULL");
        if (!$q->execute([$a['origin'],$a['destination']])||$q->rowCount()!==1
            ||TransitionalCourseChangeAcademicClosure::lockedPhase($web,$a)!=='COMPLETE')
            throw new \DomainException('REVIEW: destination release CAS failed');
    }

    /** The caller must pass the readback from the actual private Moodle
     * adapter on a previously committed ACK, never a browser result. */
    public static function details(array $a,array $verified,array $closure,array $moodle):array
    {
        if (($verified['status']??null)!=='PAID_MOODLE_ACKNOWLEDGED'
            ||($verified['academic_handoff_reused']??null)!==true
            ||($verified['web_close_reused']??null)!==true||($verified['moodle_ack_reused']??null)!==true
            ||($verified['moodle_checkpoint']??null)!==$moodle
            ||!is_array($verified['academic_checkpoint']??null)
            ||($closure['event']??null)!==$a['event']
            ||($closure['origin']??null)!==$a['origin']||($closure['destination']??null)!==$a['destination']
            ||($closure['approval_sha256']??null)!==TransitionalCourseChangeEventBinding::digest($a)
            ||($closure['checkpoint_sha256']??null)!==TransitionalCourseChangeAcademicClosure::digest($verified['academic_checkpoint'])
            ||($moodle['event']??null)!==$a['event']
            ||($moodle['closure_sha256']??null)!==TransitionalCourseChangeAcademicClosure::digest($closure)
            ||($moodle['moodle_plan_sha256']??null)!==($a['academic']['moodle_plan_sha256']??null)
            ||!is_int($moodle['rooms']??null)||$moodle['rooms']<0||$moodle['rooms']>2)
            throw new \DomainException('REVIEW: academic completion evidence differs');
        return ['target_enrollment_id'=>$a['destination'],
            'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
            'economic_checkpoint_sha256'=>$closure['checkpoint_sha256'],
            'web_closure_sha256'=>TransitionalCourseChangeAcademicClosure::digest($closure),
            'moodle_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($moodle)];
    }

    /** Read-only handoff for ordinary V9 communications. The owner calls
     * only after replaying the committed academic ACK; never from an HTTP
     * preview. No recipient, URL, notification intent or SMTP effect here.
     */
    public static function communicationContext(array $a,array $verified):array
    {
        $origin=$a['origin'];$destination=$a['destination'];$amounts=$a['amounts'];
        $scope=$verified['approval_scope']??null;
        $plan=$verified['projection']??null;
        if (($verified['status']??null)!=='COMMUNICATION_PENDING'
            ||($verified['academic_ack_reused']??null)!==true
            ||($verified['academic_handoff_reused']??null)!==true
            ||($verified['web_close_reused']??null)!==true||($verified['moodle_ack_reused']??null)!==true
            ||($a['origin_kind']??null)!=='COURSE_CHANGE'
            ||!is_array($scope)||$scope!==TransitionalCourseChangePaymentGate::scope($a,false)
            ||!is_array($plan))
            throw new \DomainException('REVIEW: committed ordinary change required for communications');
        $partition=TransitionalCourseChangeFunds::approvedPartition($a,$a['event'],$a['actor'],$origin,$destination);
        $plan=TransitionalCourseChangeFunds::assertRecoveryPlan($partition,$plan);
        $reserved=array_sum($partition['reserve_parts']);
        $paid=array_sum($partition['parts']);
        $case=$reserved>0?$a['case_id']:null;
        if (!array_key_exists('surplus_case_id',$verified)||$verified['surplus_case_id']!==$case
            ||$paid+$reserved!==$amounts['paid'])
            throw new \DomainException('REVIEW: unreconciled original payment for communications');
        // The original approval digest already covers this immutable commitment.
        // Old approvals without it may complete their academic ACK, but may
        // not create a mail context by guessing or backfilling personal data.
        $noticeDigest=$a['notice_data_sha256']??null;
        if (!is_string($noticeDigest)||!preg_match('/^[a-f0-9]{64}$/D',$noticeDigest))
            throw new \DomainException('REVIEW: original approved notice data unavailable');
        return ['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','event'=>$a['event'],
            'notice_data_sha256'=>$noticeDigest,
            'origin'=>$origin,'destination'=>$destination,
            'origin_idpag'=>$scope['origin_idpag'],'destination_idpag'=>$scope['destination_idpag'],
            'approval_sha256'=>$scope['approval_sha256'],'projection_sha256'=>$plan['sha256'],
            'source_state'=>$a['academic']['source_state'],'price_cents'=>$amounts['price'],
            'fee_cents'=>$amounts['fee'],'original_paid_cents'=>$amounts['paid'],
            'destination_paid_cents'=>$paid,'reserved_at_origin_cents'=>$reserved,
             'refund_cents'=>$amounts['refund'],'treatment'=>$amounts['treatment'],'surplus_case_id'=>$case]
            +($amounts['fee']===0?[]:['fee_prior_cents'=>$amounts['fee_prior'],'fee_increment_cents'=>$amounts['fee_increment']])
            +($amounts['fee']>0&&$amounts['due']>0
                ?['fee_transfer_cents'=>TransitionalCourseChangeFiscalResolution::isPartialMulti($a)
                    ?$a['fiscal_documents']['fee_scope']['fee_transfer_cents']:$a['manual_fiscal_resolution']['fee_transfer_cents']]
                    +(TransitionalCourseChangeFiscalResolution::isPartialMulti($a)||($a['manual_fiscal_resolution']['schema']??null)==='UC071_MANUAL_FISCAL_RESOLUTION_V2'
                        ?['fee_course_first'=>true]:[]):[]);
    }

    public static function assertPhase(array $phase,array $details,string $actor):void
    {
        $stored=json_decode((string)($phase['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        if (($phase['PHASE']??null)!=='ACADEMIC'||($phase['RESULT']??null)!=='COMPLETED'
            ||($phase['ACTOR_ID']??null)!==$actor||!is_array($stored)
            ||TransitionalCourseChangeAcademicClosure::digest($stored)!==TransitionalCourseChangeAcademicClosure::digest($details))
            throw new \DomainException('REVIEW: original academic ACK differs');
    }
}

