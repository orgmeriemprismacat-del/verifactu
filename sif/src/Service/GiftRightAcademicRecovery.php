<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Service\RefundRegistrationSql as Sql;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Digest;
use Prisma\Sif\Service\CourseReceiptOwnershipJournal as Identity;

/** V2 REGAL: single-row resumable WEB publication, including mixed
 * InnoDB/MyISAM. The SIF PREPARED and native WEB reservation precede closure.
 * The native INTRA campus owner is the only writer of the Moodle checkpoint. */
final class GiftRightAcademicRecovery
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: REGAL academic recovery scope differs');}
    public static function academic(array $row,array $plan):array
    {
        $state=(string)$row['state'];$perenne=(string)$row['PERENNE'];$rooms=[];
        self::need(in_array($state,['0','1','M'],true)&&in_array($perenne,['0','1'],true)
            &&!($state==='0'&&$perenne==='1'));
        if($state!=='0'){
            self::need(trim((string)$row['Grup'])!=='');
            $rooms[]=$row['ANY'].$row['CURS'].$row['MES'].$row['Grup'];
        }
        if($perenne==='1')$rooms[]=(string)$row['CURS'];
        $receipt=TransitionalCourseChangeMoodleCheckpoint::receipt($plan);
        self::need(array_column($receipt,'room')===$rooms&&($rooms===[]||trim((string)$row['usuari'])!==''));
        // Normalise DB driver types so the signed scope survives the round trip.
        $canonical=[];
        foreach($receipt as $r)$canonical[]=[$r['campus'],$r['room'],[
            'membership'=>$r['membership'],'assignment'=>$r['assignment'],'student'=>$r['student'],'course'=>$r['course'],
            'enrol'=>'manual','shortname'=>'student','component'=>'','deleted'=>'0']];
        return ['state'=>$state,'perenne'=>$perenne,'user_hash'=>hash('sha256',(string)$row['usuari']),'plan'=>$canonical];
    }
    public static function assertNoShared(PDO $web,array $source,array $academic):void
    {
        foreach($academic['plan'] as $entry){
            $q="SELECT ID FROM inscripcions WHERE ID<>? AND BINARY usuari=BINARY ? AND CURS=? AND `INSC CURS` IN ('0','1','M')";
            $args=[(int)$source['ID'],$source['usuari'],$source['CURS']];
            if($entry[1]===(string)$source['CURS'])$q.=" AND PERENNE='1'";
            else{$q.=' AND ANY=? AND MES=? AND Grup=?';array_push($args,$source['ANY'],$source['MES'],$source['Grup']);}
            self::need(Sql::rows($web,$q.' LIMIT 1 FOR UPDATE',$args)===[]);
        }
    }
    public static function validAcademic(mixed $a):bool
    {
        if(!is_array($a)||count($a)!==4||!in_array($a['state']??null,['0','1','M'],true)
            ||!in_array($a['perenne']??null,['0','1'],true)||!Identity::sha($a['user_hash']??null)
            ||!is_array($a['plan']??null)||($a['state']==='0'&&$a['perenne']!=='0'))return false;
        $r=TransitionalCourseChangeMoodleCheckpoint::receipt($a['plan']);
        return count($r)===($a['state']==='0'?0:1+($a['perenne']==='1'?1:0));
    }
    public static function original(array $current,array $s):array
    {
        self::need(self::validAcademic($s['academic']??null));
        if($current['state']==='C'){
            self::need((string)$current['PERENNE']==='X'&&is_string($current['DATA_BAIXA'])&&$current['DATA_BAIXA']!=='');
            $current['state']=$s['academic']['state'];$current['PERENNE']=$s['academic']['perenne'];$current['DATA_BAIXA']=null;
        }
        self::need(Digest::digest($current)===$s['source_hash']
            &&Digest::digest(self::academic($current,$s['academic']['plan']))===Digest::digest($s['academic']));
        return $current;
    }
    public static function marker(array $s):string{return 'Canvi de curs REGAL ['.$s['request'].']';}
    public static function closeVerified(PDO $web,array $s,array $row):void
    {
        self::need($row['state']==='C'&&(string)$row['PERENNE']==='X');
        self::original($row,$s);
        $r=Sql::one($web,'SELECT QUI_BAIXA,MOTIU_BAIXA FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$s['origin']]);
        self::need($r!==null&&$r['QUI_BAIXA']===$s['actor']&&str_contains((string)$r['MOTIU_BAIXA'],self::marker($s)));
    }
    public static function engines(PDO $web):void
    {
        $r=Sql::rows($web,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('inscripcions','intra_course_change_2007')");
        self::need(count($r)===2);
        foreach($r as $t)self::need(in_array(strtoupper((string)$t['ENGINE']),['INNODB','MYISAM'],true));
    }
    public static function assertMoodleJournalSchema(PDO $web,array $academic):void
    {
        if($academic['plan']===[])return;
        // Never close WEB if the existing native Moodle checkpoint migration
        // is missing. A runtime provision is not a new feature flag.
        $r=Sql::rows($web,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='intra_course_change_2007' AND COLUMN_NAME='paid_moodle'");
        self::need(count($r)===1);
    }
    /** Check every native journal field, never adopt another operation's row. */
    public static function job(PDO $web,array $s):?array
    {
        $r=Sql::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? LIMIT 2 FOR UPDATE',[$s['origin']]);
        if($r===null)return null;
        self::need($r['request_hash']===Digest::digest($s)&&$r['snapshot_hash']===$s['source_hash']&&$r['actor']===$s['actor']
            &&(int)$r['old_idpag']===$s['old_idpag']&&(int)$r['new_idpag']===$s['idpag']
            &&in_array($r['phase'],['PAY_PENDING','MOODLE_PENDING','COMPLETE'],true)
            &&Digest::digest(json_decode((string)$r['moodle_plan'],true,16,JSON_THROW_ON_ERROR))===Digest::digest($s['academic']['plan'])
            &&($r['phase']==='PAY_PENDING'?($r['target_id']===null):(int)$r['target_id']>0));
        return $r;
    }
    /** Commit this reservation before the first potentially nontransactional
     * enrollment write. Even mixed engines recover from the immutable SIF stage. */
    public static function ensureJob(PDO $web,array $s):void
    {
        self::need($web->inTransaction());
        if(self::job($web,$s)!==null)return;
        self::need(Sql::execute($web,"INSERT INTO intra_course_change_2007
            (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan)
            VALUES (?,?,?,?,?,?,'PAY_PENDING',?)",[$s['origin'],Digest::digest($s),$s['source_hash'],$s['actor'],$s['old_idpag'],
            $s['idpag'],json_encode($s['academic']['plan'],JSON_THROW_ON_ERROR)])->rowCount()===1);
    }
    public static function reserved(PDO $web,array $s,array $source):?int
    {
        $rows=Sql::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$s['idpag']]);
        if($rows===[])return null;
        self::need(count($rows)===1);
        $id=(int)$rows[0]['ID'];
        $r=GiftRightCourseChange::source($web,$id,(string)$source['DNI'],true);
        self::need($id!==$s['origin']&&(int)$r['IDPAG']===$s['idpag']&&[(string)$r['ANY'],(string)$r['MES'],(string)$r['CURS']]===$s['edition']
            &&$r['state']==='0'&&(string)$r['PERENNE']==='0'&&$r['DATA_BAIXA']===null
            &&$r['TIPUS_INSC']===$source['TIPUS_INSC']&&$r['TIPUS_DOCUMENT']===$source['TIPUS_DOCUMENT']
            &&$r['PAIS_EMISSOR_DOCUMENT']===$source['PAIS_EMISSOR_DOCUMENT']&&$r['usuari']===$source['usuari']
            &&$r['FACTURA_RELACIONADA']===$source['FACTURA_RELACIONADA']&&$r['pag_observacions']===$source['pag_observacions']
            &&$r['OBSERVACIONS']===($source['OBSERVACIONS']===null?'':$source['OBSERVACIONS'].' ').self::marker($s)
            &&is_string($r['DATA_INSC'])&&is_string($source['DATA_BAIXA'])&&substr($r['DATA_INSC'],0,10)>=substr($source['DATA_BAIXA'],0,10));
        return $id;
    }
    /** Only named request, original snapshot and reserved IDPAG can authorize
     * a retry. Each CAS is independently re-read; no rollback claim on MyISAM. */
    public static function publish(PDO $web,array $s,array $source):int
    {
        self::need($web->inTransaction());self::engines($web);
        $job=self::job($web,$s);self::need($job!==null);
        $original=self::original($source,$s);
        if($source['state']!=='C'){
            self::need($job['phase']==='PAY_PENDING'&&self::reserved($web,$s,$source)===null);
            self::need(self::closeRow($web,$s,$original)===1);
            $source=GiftRightCourseChange::source($web,$s['origin'],(string)$source['DNI'],true);
        }
        self::closeVerified($web,$s,$source);
        $dest=self::reserved($web,$s,$source);
        if($dest===null){
            self::need($job['phase']==='PAY_PENDING');
            self::need(self::insertRow($web,$s)===1);
            $dest=self::reserved($web,$s,$source);self::need($dest!==null);
        }
        if($job['phase']==='PAY_PENDING'){
            self::need(Sql::execute($web,"UPDATE intra_course_change_2007 SET target_id=?,phase=? WHERE source_id=?
                AND request_hash=? AND phase='PAY_PENDING' AND target_id IS NULL",
                [$dest,$s['academic']['plan']===[]?'COMPLETE':'MOODLE_PENDING',$s['origin'],Digest::digest($s)])->rowCount()===1);
        }
        $actual=self::job($web,$s);self::need($actual!==null&&(int)$actual['target_id']===$dest&&$actual['phase']!=='PAY_PENDING');
        return $dest;
    }
    private static function closeRow(PDO $web,array $s,array $original):int
    {
        return Sql::execute($web,"UPDATE inscripcions SET `INSC CURS`='C',PERENNE='X',DATA_BAIXA=NOW(),
            QUI_BAIXA=?,MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,?) WHERE ID=? AND IDPAG=? AND `INSC CURS`=?
            AND PERENNE=? AND DATA_BAIXA IS NULL AND PAGAMENT=0 AND A_PAGAR=0",
            [$s['actor'],self::marker($s),$s['origin'],$s['old_idpag'],$original['state'],$original['PERENNE']])->rowCount();
    }
    private static function insertRow(PDO $web,array $s):int
    {
        return Sql::execute($web,"INSERT INTO inscripcions
            (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ADRECA,Codi_Postal,Poblacio,PERFIL,
             Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,`INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,
             pag_observacions,FRACCIONAT,usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC,PERENNE,GENERAT)
            SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ADRECA,Codi_Postal,Poblacio,PERFIL,
             Titulacio,TELEFON,0,0,0,NULL,FACTURA_RELACIONADA,'0',TIPUS_INSC,CONCAT_WS(' ',OBSERVACIONS,?),COMENTARIS,
             pag_observacions,0,usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC,'0',0
            FROM inscripcions WHERE ID=? AND IDPAG=? AND `INSC CURS`='C' AND PERENNE='X' AND PAGAMENT=0 AND A_PAGAR=0",
            [...$s['edition'],self::marker($s),$s['idpag'],$s['origin'],$s['old_idpag']])->rowCount();
    }
    public static function checkpoint(array $s,int $dest):array
    {
        $plan=$s['academic']['plan'];$receipt=TransitionalCourseChangeMoodleCheckpoint::receipt($plan);
        return ['schema'=>'GIFT_MOODLE_ACK_V2','stage_hash'=>Digest::digest($s),'destination'=>$dest,
            'plan_hash'=>Digest::digest($plan),'receipt_hash'=>Digest::digest($receipt)];
    }
    public static function completed(PDO $web,array $s,string $dni,bool $allowPending=false):int
    {
        $job=self::job($web,$s);self::need($job!==null&&in_array($job['phase'],$allowPending?['MOODLE_PENDING','COMPLETE']:['COMPLETE'],true));
        $origin=GiftRightCourseChange::source($web,$s['origin'],$dni,true);
        self::closeVerified($web,$s,$origin);
        $dest=self::reserved($web,$s,$origin);
        self::need($dest!==null&&$dest===(int)$job['target_id']);
        if($job['phase']==='COMPLETE'&&$s['academic']['plan']!==[]){
            $ack=json_decode((string)($job['paid_moodle']??''),true,12,JSON_THROW_ON_ERROR);
            self::need(is_array($ack)&&Digest::digest($ack)===Digest::digest(self::checkpoint($s,$dest)));
        }elseif($job['phase']==='MOODLE_PENDING')self::need($s['academic']['plan']!==[]&&($job['paid_moodle']??null)===null);
        return $dest;
    }
}
