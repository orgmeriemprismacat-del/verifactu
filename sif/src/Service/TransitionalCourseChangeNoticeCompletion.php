<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** Ordinary UC071 terminal checkpoint: only under private owner locks.
 * No debit, refund, invoice, enrollment creation or notification transport.
 * First commit SIF, then close the WEB journal in a fresh owner session.
 * Use the committed causal checkpoint, not a second transfer or price quote.
 */
final class TransitionalCourseChangeNoticeCompletion
{
    /** Same owner session, no independent committed notice transaction.
     * A live WEB notice table is an incomplete cutover, not a second source. */
    public static function assertStorage(PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development'
            ||$web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->query("SELECT DATABASE()='web_dev'")->fetchColumn()!=1)
            throw new \LogicException('Notice WEB session required');
        $web->query('SELECT event_id,scope_sha256,manifest,revision,progress FROM intra_dev.intra_course_change_notice_2007 LIMIT 0')->closeCursor();
        $check=$web->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema='intra_dev' AND table_name='intra_course_change_notice_2007' AND ENGINE='InnoDB'
            AND NOT EXISTS (SELECT 1 FROM information_schema.tables
                WHERE table_schema='web_dev' AND table_name='intra_course_change_notice_2007')");
        $count=(int)$check->fetchColumn();$check->closeCursor();
        if ($count!==1) throw new \LogicException('Notice INTRA cutover not qualified');
    }

    public static function advance(PDO $sif,PDO $web,array $a):array
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||($a['origin_kind']??null)!=='COURSE_CHANGE')
            throw new \LogicException('Owning DEV transactions required');
        self::assertStorage($web);
        $schema=$web->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
            AND table_name IN ('inscripcions','intra_course_change_2007','intra_course_change_request_2007')")->fetchColumn();
        if ((int)$schema!==3) throw new \LogicException('Transactional WEB terminal schema required');
        $event=$a['event'];$actor=$a['actor'];$origin=$a['origin'];$destination=$a['destination'];
        $repo=new CourseChangeRepository(new UuidGenerator());
        $row=$repo->findByUuid($sif,$event,true);
        $terminal=($row['STATUS']??null)==='COMPLETED';
        if (!$terminal&&($row['STATUS']??null)!=='COMMUNICATION_PENDING')
            throw new \DomainException('REVIEW: committed academic ACK required');
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination,true,true,$terminal);
        $phases=$repo->phases($sif,$event);
        $economic=json_decode((string)($phases[2]['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($economic)||($economic['approval_sha256']??null)!==TransitionalCourseChangeEventBinding::digest($a)
            ||!self::sha($economic['projection_sha256']??null)||!self::sha($economic['projection_operation']??null))
            throw new \DomainException('REVIEW: original monetary ACK absent');

        $job=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
        if (!in_array($job['phase']??null,$terminal?['PAID_MOODLE_ACKNOWLEDGED','COMPLETE']:['PAID_MOODLE_ACKNOWLEDGED'],true))
            throw new \DomainException('REVIEW: committed WEB/Moodle ACK required');
        TransitionalCourseChangeAcademicClosure::assertJob($a,$job,$terminal);
        TransitionalCourseChangeAcademicClosure::assertStageProof($a,$job);
        $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
        $closure=json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR);
        $expectedClosure=['event'=>$event,'origin'=>$origin,'destination'=>$destination,
            'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
            'checkpoint_sha256'=>TransitionalCourseChangeAcademicClosure::digest($economic),
            'moodle_plan_sha256'=>$a['academic']['moodle_plan_sha256'],
            'request_hash'=>$job['request_hash'],'snapshot_hash'=>$job['snapshot_hash']];
        if (!is_array($closure)||TransitionalCourseChangeAcademicClosure::digest($closure)!==
            TransitionalCourseChangeAcademicClosure::digest($expectedClosure))
            throw new \DomainException('REVIEW: original WEB closure differs');
        $moodle=TransitionalCourseChangeMoodleCheckpoint::checkpoint($a,$closure,$plan,
            TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
        TransitionalCourseChangeMoodleCheckpoint::assertStored($job,$moodle,$terminal);
        $academic=['target_enrollment_id'=>$destination,'approval_sha256'=>$closure['approval_sha256'],
            'economic_checkpoint_sha256'=>$closure['checkpoint_sha256'],
            'web_closure_sha256'=>TransitionalCourseChangeAcademicClosure::digest($closure),
            'moodle_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($moodle)];
        TransitionalCourseChangeAcademicAck::assertPhase($phases[3],$academic,$actor);

        // Only identity, not current PAGAMENT/price. Replaying a completed
        // change must not consume later legitimate payments or refunds.
        $documents=[];$ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        foreach ($ids as $id) {
            $r=self::one($web,"SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,\x60INSC CURS\x60 AS state,
                DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,CERTIFICAT FROM inscripcions WHERE ID=? FOR UPDATE",[$id]);
            if ((string)$r['IDPAG']!==(string)$a['baseline'][$id]['idpag']
                ||[(int)$r['ANY'],(string)$r['MES'],(string)$r['CURS']]!==($id===$origin?$a['source_edition']:$a['target_edition'])
                ||!is_string($r['DNI'])||trim($r['DNI'])==='')
                throw new \DomainException('REVIEW: terminal enrollment identity changed');
            $identity=self::one($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$r['IDPAG']]);
            if ((int)$identity['ID']!==$id) throw new \DomainException('REVIEW: terminal IDPAG not exclusive');
            if ($id===$origin) TransitionalCourseChangeAcademicClosure::assertSource($a,$r,true);
            $documents[$id]=$r['DNI'];
        }
        if ($documents[$origin]!==$documents[$destination])
            throw new \DomainException('REVIEW: terminal enrollment scope differs');

        $scope=self::scopeDigest($event,$closure['approval_sha256'],$economic['projection_sha256'],$a['notice_data_sha256']??null);
        $notice=self::one($web,'SELECT event_id,scope_sha256,manifest,revision,progress
            FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=? FOR UPDATE',[$event]);
        $proof=self::receipt($event,$scope,$notice);
        $request=self::one($web,'SELECT operation_key,input_hash,actor,source_idpag,reviewed_input
            FROM intra_course_change_request_2007 WHERE source_id=? FOR UPDATE',[$origin]);
        if ($request['operation_key']!==$a['operation_key']||$request['actor']!==$actor
            ||$request['input_hash']!==$a['request_input_hash']
            ||(int)$request['source_idpag']!==$a['baseline'][$origin]['idpag'])
            throw new \DomainException('REVIEW: terminal request changed');
        $draft=json_decode((string)$request['reviewed_input'],true,16,JSON_THROW_ON_ERROR)['draft']??null;
        if (!is_array($draft)||!is_bool($draft['skip']??null))
            throw new \DomainException('REVIEW: original notice selection absent');
        self::assertSelection($event,$a['academic']['source_state'],$draft['skip'],
            json_decode((string)$notice['progress'],true,8,JSON_THROW_ON_ERROR));
        $details=$proof+['academic_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($academic)];
        if (!$terminal) {
            $repo->appendPhase($sif,$event,'COMMUNICATIONS','COMPLETED',$details,$actor);
            $repo->transition($sif,$event,['COMMUNICATION_PENDING'],'COMPLETED',$destination);
            TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination,true,true,true);
            self::assertTerminal($repo->phases($sif,$event)[4],$details,$actor);
            // WEB has not been changed. The owner commits SIF before return.
            return ['status'=>'NOTICE_ACKNOWLEDGED','event'=>$event,'target_id'=>$destination,'web_commit_required'=>false];
        }
        self::assertTerminal($phases[4],$details,$actor);
        // Save the non-PII causal proof with the final WEB CAS. This is
        // performed only after the committed SIF terminal has been reread.
        $ack=['schema'=>'UC071_PAID_TERMINAL_WEB_V1','event'=>$event,
            'operation_key'=>$request['operation_key'],'request_input_hash'=>$request['input_hash'],'actor'=>$actor,
            'origin'=>$origin,'destination'=>$destination,'origin_idpag'=>$a['baseline'][$origin]['idpag'],
            'destination_idpag'=>$a['baseline'][$destination]['idpag'],
            'projection_sha256'=>$economic['projection_sha256'],'notice_data_sha256'=>$a['notice_data_sha256'],
            'proof'=>$details];
        if ($job['phase']!=='COMPLETE') {
            $q=$web->prepare("UPDATE intra_course_change_2007 SET phase='COMPLETE',paid_notice_ack=?
                WHERE source_id=? AND target_id=? AND request_hash=? AND phase='PAID_MOODLE_ACKNOWLEDGED'
                AND paid_notice_ack IS NULL");
            if (!$q->execute([json_encode($ack,JSON_THROW_ON_ERROR),$origin,$destination,$job['request_hash']])||$q->rowCount()!==1)
                throw new DomainException('REVIEW: terminal WEB CAS failed');
        }
        $saved=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
        $savedAck=json_decode((string)($saved['paid_notice_ack']??''),true,16,JSON_THROW_ON_ERROR);
        if ($saved['phase']!=='COMPLETE'||!is_array($savedAck)
            ||TransitionalCourseChangeAcademicClosure::digest($savedAck)!==TransitionalCourseChangeAcademicClosure::digest($ack))
            throw new DomainException('REVIEW: terminal WEB readback absent');
        TransitionalCourseChangeAcademicClosure::assertJob($a,$saved,true);
        TransitionalCourseChangeMoodleCheckpoint::assertStored($saved,$moodle,true);
        return ['status'=>'COMPLETE','event'=>$event,'target_id'=>$destination,'web_commit_required'=>true];
    }

    /** Same scope as notice writer; old scope-less journals cannot close. */
    public static function scopeDigest(string $event,string $approval,string $projection,mixed $notice):string
    {
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$event)
            ||!self::sha($approval)||!self::sha($projection)||!self::sha($notice))
            throw new \DomainException('REVIEW: original notice scope absent');
        return hash('sha256',json_encode(['UC071_NOTICE_SCOPE_V1',$event,$approval,$projection,$notice],JSON_THROW_ON_ERROR));
    }

    /** Positive durable transport acceptance (or an explicitly empty batch),
     * not a claim that mail was delivered. */
    public static function receipt(string $event,string $scope,array $row):array
    {
        if (($row['event_id']??null)!==$event||!self::sha($scope)
            ||($row['scope_sha256']??null)!==$scope||!self::sha($row['manifest']??null))
            throw new \DomainException('REVIEW: notice journal scope changed');
        $progress=json_decode((string)($row['progress']??''),true,8,JSON_THROW_ON_ERROR);
        if (!is_array($progress)||!in_array(count($progress),[0,2,3,5],true)
            ||(string)($row['revision']??'')!==(string)(2*count($progress)))
            throw new \DomainException('REVIEW: notices not fully accepted');
        $tutor=['tutor-origen','resguard-tutor'];$student=['alumne','inscripcions','resguard-alumne'];
        $allowed=[[], $tutor, $student, [...$tutor,...$student]];
        $keys=array_keys($progress);sort($keys,SORT_STRING);
        $valid=false;
        foreach ($allowed as $roles) {
            $candidate=array_map(static fn(string $role):string=>$event.':'.$role,$roles);
            sort($candidate,SORT_STRING);
            if ($keys===$candidate) $valid=true;
        }
        if (!$valid) throw new \DomainException('REVIEW: unexpected notice recipients');
        foreach ($progress as $receipt) if (!self::sha($receipt)) throw new \DomainException('REVIEW: notice acceptance absent');
        ksort($progress,SORT_STRING);
        return ['event'=>$event,'scope_sha256'=>$scope,'manifest'=>$row['manifest'],
            'receipts_sha256'=>hash('sha256',json_encode($progress,JSON_THROW_ON_ERROR)),
            'count'=>count($progress),'transport_status'=>$progress?'TRANSPORT_ACCEPTED':'NO_NOTICES'];
    }

    /** Routing hint only: completeCommunications repeats every proof under locks. */
    public static function acceptedCandidate(string $event,?array $row):bool
    {
        if ($row===null||!self::sha($row['scope_sha256']??null)) return false;
        try { self::receipt($event,$row['scope_sha256'],$row);return true; }
        catch (\DomainException|\JsonException) { return false; }
    }

    public static function assertSelection(string $event,string $state,bool $skip,array $progress):void
    {
        $student=array_map(static fn(string $role):string=>$event.':'.$role,['alumne','inscripcions','resguard-alumne']);
        $tutor=array_map(static fn(string $role):string=>$event.':'.$role,['tutor-origen','resguard-tutor']);
        $keys=array_keys($progress);
        if (!in_array($state,['0','1'],true)||count(array_intersect($student,$keys))!==($skip?0:3)
            ||($state==='0'&&array_intersect($tutor,$keys)))
            throw new \DomainException('REVIEW: original notice selection changed');
    }

    public static function assertTerminal(array $phase,array $details,string $actor):void
    {
        $stored=json_decode((string)($phase['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        if (($phase['PHASE']??null)!=='COMMUNICATIONS'||($phase['RESULT']??null)!=='COMPLETED'
            ||($phase['ACTOR_ID']??null)!==$actor||!is_array($stored)
            ||TransitionalCourseChangeAcademicClosure::digest($stored)!==TransitionalCourseChangeAcademicClosure::digest($details))
            throw new \DomainException('REVIEW: original notice terminal checkpoint differs');
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q->execute($args)) throw new \RuntimeException('Terminal evidence unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('REVIEW: terminal evidence absent or ambiguous');
        return $rows[0];
    }
    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
}
