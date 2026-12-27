<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Private continuation under the existing owner locks, after WEB closure.
 * The deployment composition supplies IntranetCourseChangeMoodle::finishVerified
 * as a trusted server callable, never an HTTP result. No new Moodle writer.
 * UC071 stays ACADEMIC_PENDING until its separate academic ACK.
 */
final class TransitionalCourseChangeMoodleCheckpoint
{
    public static function finish(PDO $sif,PDO $web,array $a,array $verified,\Closure $finish,bool $requireCommittedAck=false):array
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||($verified['web_close_reused']??null)!==true)
            throw new \LogicException('Committed WEB closure and owning DEV transactions required');
        $job=self::load($web,$a);
        $replay=in_array($job['phase'],['PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true);
        if ($requireCommittedAck&&!$replay) throw new \DomainException('REVIEW: committed Moodle ACK required');
        if (($verified['status']??null)!==($job['phase']==='COMPLETE'?'PAID_MOODLE_ACKNOWLEDGED':$job['phase']))
            throw new \DomainException('REVIEW: original WEB closure changed');
        $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
        $closure=json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR);
        $source=self::source($web,$a);
        $expected=self::receipt($plan);
        self::assertRoomScope($a,$source,$expected);
        self::assertNoSharedAccess($web,$a,$source,$expected);
        // The approved plan includes exact manual membership/role identities.
        // Never allow a re-read of a modified plan to create a new deletion.
        $proof=self::checkpoint($a,$closure,$plan,$expected);
        if ($replay) self::assertStored($job,$proof);
        elseif (!array_key_exists('paid_moodle',$job)||$job['paid_moodle']!==null)
            throw new \DomainException('REVIEW: unexpected Moodle acknowledgement');
        $receipt=$finish($plan,(string)$source['usuari'],$replay);
        if (!$sif->inTransaction()||!$web->inTransaction()||$receipt!==$expected
            ||self::load($web,$a)!==$job||self::source($web,$a)!==$source)
            throw new \DomainException('REVIEW: Moodle readback or owning scope changed');
        self::assertNoSharedAccess($web,$a,$source,$expected);
        if (!$replay) {
            $q=$web->prepare("UPDATE intra_course_change_2007 SET phase='PAID_MOODLE_ACKNOWLEDGED',paid_moodle=?
                WHERE source_id=? AND target_id=? AND phase='PAID_MOODLE_PENDING' AND paid_moodle IS NULL");
            if (!$q->execute([json_encode($proof,JSON_THROW_ON_ERROR),$a['origin'],$a['destination']])||$q->rowCount()!==1)
                throw new \DomainException('REVIEW: Moodle checkpoint CAS failed');
        }
        self::assertStored(self::load($web,$a),$proof);
        return array_replace($verified,['status'=>'PAID_MOODLE_ACKNOWLEDGED','moodle_ack_reused'=>$replay,'moodle_checkpoint'=>$proof]);
    }

    /** Match the exact original room set. Closing WEB changes PERENNE/state;
     * the original approved values, not the closed row, define that set. */
    public static function assertRoomScope(array $a,array $source,array $receipt):void
    {
        $state=$a['academic']['source_state']??null;$perenne=$a['academic']['source_perenne']??null;
        $rooms=[];
        if ($state==='1') {
            if (trim((string)$source['Grup'])==='') throw new \DomainException('REVIEW: missing original Moodle group');
            $rooms[]=$source['ANY'].$source['CURS'].$source['MES'].$source['Grup'];
        } elseif ($state!=='0') throw new \DomainException('REVIEW: unsupported original academic state');
        if ($perenne==='1') {
            if ($state==='0') throw new \DomainException('REVIEW: inconsistent original open classroom');
            $rooms[]=(string)$source['CURS'];
        } elseif ($perenne!=='0') throw new \DomainException('REVIEW: unsupported open classroom state');
        if ($rooms!==array_column($receipt,'room')||($rooms!==[]&&trim((string)$source['usuari'])===''))
            throw new \DomainException('REVIEW: original classroom scope differs');
    }

    /** Conservative review if another live enrollment shares the room.
     * This is not a new Moodle writer or a global Moodle-opening fence. */
    private static function assertNoSharedAccess(PDO $web,array $a,array $source,array $receipt):void
    {
        foreach ($receipt as $entry) {
            $common="SELECT ID FROM inscripcions WHERE ID<>? AND BINARY usuari=BINARY ?
                AND CURS=? AND \x60INSC CURS\x60 IN ('0','1','M')";
            $args=[$a['origin'],(string)$source['usuari'],(string)$source['CURS']];
            if ($entry['room']===(string)$source['CURS']) {
                $sql=$common." AND PERENNE='1'";
            } else {
                $sql=$common.' AND ANY=? AND MES=? AND Grup=?';
                array_push($args,$source['ANY'],$source['MES'],$source['Grup']);
            }
            $q=$web->prepare($sql.' LIMIT 1 FOR UPDATE NOWAIT');
            if (!$q->execute($args)||$q->fetchColumn()!==false)
                throw new \DomainException('REVIEW: another enrollment may need the Moodle room');
        }
    }

    public static function receipt(array $plan):array
    {
        if (!array_is_list($plan)||count($plan)>2) throw new \DomainException('REVIEW: invalid Moodle plan');
        $expected=[];$seen=[];
        foreach ($plan as $entry) {
            if (!is_array($entry)||!array_is_list($entry)||count($entry)!==3
                ||!in_array($entry[0],['CURRENT','OLD'],true)||!is_string($entry[1])||trim($entry[1])===''
                ||isset($seen[$entry[1]])||!is_array($entry[2]))
                throw new \DomainException('REVIEW: ambiguous Moodle scope');
            $m=$entry[2];$row=['campus'=>$entry[0],'room'=>$entry[1]];
            foreach (['membership','assignment','student','course'] as $field) {
                $id=$m[$field]??null;
                if ((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]{0,18}$/D',(string)$id))
                    throw new \DomainException('REVIEW: invalid Moodle identity');
                $row[$field]=(string)$id;
            }
            if (($m['enrol']??null)!=='manual'||($m['shortname']??null)!=='student'
                ||($m['component']??null)!==''||(string)($m['deleted']??'')!=='0')
                throw new \DomainException('REVIEW: unsupported Moodle membership');
            $seen[$entry[1]]=true;$expected[]=$row;
        }
        return $expected;
    }

    public static function checkpoint(array $a,array $closure,array $plan,array $receipt):array
    {
        $digest=TransitionalCourseChangeAcademicClosure::digest($plan);
        if ($digest!==($a['academic']['moodle_plan_sha256']??null)
            ||($closure['moodle_plan_sha256']??null)!==$digest
            ||($closure['event']??null)!==($a['event']??null)
            ||($closure['origin']??null)!==($a['origin']??null)
            ||($closure['destination']??null)!==($a['destination']??null)
            ||($closure['approval_sha256']??null)!==TransitionalCourseChangeEventBinding::digest($a)
            ||$receipt!==self::receipt($plan))
            throw new \DomainException('REVIEW: Moodle proof differs from original closure');
        return ['version'=>1,'event'=>$a['event'],'closure_sha256'=>TransitionalCourseChangeAcademicClosure::digest($closure),
            'moodle_plan_sha256'=>$digest,'receipt_sha256'=>TransitionalCourseChangeAcademicClosure::digest($receipt),
            'rooms'=>count($receipt)];
    }

    public static function assertStored(array $job,array $proof,bool $completed=false):void
    {
        $stored=json_decode((string)($job['paid_moodle']??''),true,16,JSON_THROW_ON_ERROR);
        if (!in_array($job['phase']??null,['PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)||!is_array($stored)
            ||TransitionalCourseChangeAcademicClosure::digest($stored)!==TransitionalCourseChangeAcademicClosure::digest($proof))
            throw new \DomainException('REVIEW: original Moodle checkpoint changed');
    }

    private static function load(PDO $web,array $a):array
    {
        $q=$web->prepare('SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE');
        if (!$q->execute([$a['origin']])) throw new \RuntimeException('WEB Moodle journal unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||!in_array($rows[0]['phase'],['PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true))
            throw new \DomainException('REVIEW: original closed WEB journal missing');
        TransitionalCourseChangeAcademicClosure::assertJob($a,$rows[0]);
        return $rows[0];
    }

    private static function source(PDO $web,array $a):array
    {
        $q=$web->prepare("SELECT ID,IDPAG,ANY,MES,CURS,Grup,usuari,PERENNE,\x60INSC CURS\x60 AS state,
            DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,CERTIFICAT FROM inscripcions WHERE ID=? FOR UPDATE");
        if (!$q->execute([$a['origin']])) throw new \RuntimeException('WEB Moodle source unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('REVIEW: original source missing');
        TransitionalCourseChangeAcademicClosure::assertSource($a,$rows[0],true);
        return $rows[0];
    }
}

