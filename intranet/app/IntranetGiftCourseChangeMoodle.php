<?php
declare(strict_types=1);

require_once __DIR__.'/LegacyConnexioWeb.php';
require_once __DIR__.'/IntranetCourseChangeMoodle.php';

/** HMAC service continuation, not a public Moodle writer. The browser only
 * selects the course and UUID. It never submits a plan, membership or ACK. */
final class IntranetGiftCourseChangeMoodle
{
    private static function need(bool $ok):void
    {if(!$ok)throw new RuntimeException('Revisar el canvi de curs REGAL i el campus',409);}
    private static function digest(array $v):string
    {
        self::canonical($v);
        return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    private static function canonical(array &$v):void
    {
        if(!array_is_list($v))ksort($v,SORT_STRING);
        foreach($v as &$x){if(is_array($x))self::canonical($x);elseif(!is_string($x)&&!is_int($x)&&!is_bool($x)&&$x!==null)self::need(false);}
        unset($x);
    }
    private static function one(mysqli $db,string $sql,array $args):array
    {
        $r=$db->execute_query($sql,$args)->fetch_all(MYSQLI_ASSOC);self::need(count($r)===1);return $r[0];
    }
    private static function source(mysqli $db,int $id,string $dni,bool $lock):array
    {
        return self::one($db,'SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,`INSC CURS` AS state,
            QUI_BAIXA,MOTIU_BAIXA FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2'.($lock?' FOR UPDATE':''),[$id,$dni]);
    }
    private static function native():LegacyConnexioWeb
    {
        self::need(getenv('SIF_ENV')==='development');
        $web=new LegacyConnexioWeb('EQUAL_CHANGE');$web->connectarBD();
        try{self::need($web->nomBD==='web_dev'&&$web->connexio->query('SELECT DATABASE()')->fetch_row()[0]==='web_dev');return $web;}
        catch(Throwable $e){$web->desconectarBD();throw $e;}
    }
    public static function plan(int $id,string $dni):array
    {
        $web=self::native();
        try{
            $row=self::source($web->connexio,$id,$dni,false);
            self::need(in_array($row['state'],['0','1','M'],true)&&in_array((string)$row['PERENNE'],['0','1'],true));
            $plan=(new IntranetCourseChangeMoodle())->planUnique($row);
            self::noShared($web->connexio,$id,$row,array_column($plan,1));return $plan;
        }finally{$web->desconectarBD();}
    }

    /** Native WEB named locks are the same ones acquired by the PAY owner.
     * A pending job is already durable on WEB; the exact scope/hash comes
     * only from the authenticated PAY continuation, not from client fields. */
    public static function finish(int $id,string $dni,string $actor,string $request,array $r):void
    {
        self::need(($r['status']??null)==='MOODLE_PENDING'&&($r['request_id']??null)===$request
            &&($r['monetary_effect']??null)===false&&($r['fiscal_effect']??null)===false
            &&is_int($r['destination']??null)&&$r['destination']>0&&$r['destination']!==$id
            &&is_string($r['stage_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['stage_hash'])
            &&is_string($r['source_user_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['source_user_hash'])
            &&is_string($r['source_snapshot_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['source_snapshot_hash'])
            &&is_string($r['academic_plan_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['academic_plan_hash']));
        $dest=$r['destination'];$web=self::native();$db=$web->connexio;$ids=[$id,$dest];sort($ids,SORT_NUMERIC);$locks=[];
        try{
            foreach($ids as $n){
                $name='intra-cancel-2008:'.$n;
                self::need((string)$db->execute_query('SELECT GET_LOCK(?,0)',[$name])->fetch_row()[0]==='1');
                $locks[]=$name;
            }
            self::need($db->begin_transaction());
            $source=self::source($db,$id,$dni,true);$target=self::source($db,$dest,$dni,true);
            $job=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? LIMIT 2 FOR UPDATE',[$id]);
            self::need($job['request_hash']===$r['stage_hash']&&$job['snapshot_hash']===$r['source_snapshot_hash']&&$job['actor']===$actor
                &&(int)$job['target_id']===$dest&&(int)$job['old_idpag']===(int)$source['IDPAG']
                &&(int)$job['new_idpag']===(int)$target['IDPAG']&&$source['state']==='C'&&(string)$source['PERENNE']==='X'
                &&$source['QUI_BAIXA']===$actor&&str_contains((string)$source['MOTIU_BAIXA'],'Canvi de curs REGAL ['.$request.']')
                &&hash('sha256',(string)$source['usuari'])===$r['source_user_hash']&&$target['usuari']===$source['usuari']
                &&$target['state']==='0'&&(string)$target['PERENNE']==='0'&&in_array($job['phase'],['MOODLE_PENDING','COMPLETE'],true));
            $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
            self::need(is_array($plan)&&array_is_list($plan)&&count($plan)>0&&count($plan)<=2&&self::digest($plan)===$r['academic_plan_hash']);
            $rooms=[];$expected=[];
            foreach($plan as $entry){
                self::need(is_array($entry)&&count($entry)===3&&array_is_list($entry)&&is_array($entry[2])
                    &&IntranetCourseChangeMoodle::sameMembership($entry[2],$entry[2])&&in_array($entry[0],['CURRENT','OLD'],true));
                [$campus,$room,$m]=$entry;
                self::need(is_string($room)&&!in_array($room,$rooms,true));
                $rooms[]=$room;$expected[]=['campus'=>$campus,'room'=>$room,'membership'=>(string)$m['membership'],
                    'assignment'=>(string)$m['assignment'],'student'=>(string)$m['student'],'course'=>(string)$m['course']];
            }
            $originalRoom=$source['ANY'].$source['CURS'].$source['MES'].$source['Grup'];
            self::need($rooms===[$originalRoom]||$rooms===[$originalRoom,(string)$source['CURS']]);
            self::noShared($db,$id,$source,$rooms);
            $proof=['schema'=>'GIFT_MOODLE_ACK_V2','stage_hash'=>$r['stage_hash'],'destination'=>$dest,
                'plan_hash'=>self::digest($plan),'receipt_hash'=>self::digest($expected)];
            $replay=$job['phase']==='COMPLETE';
            if($replay){
                $ack=json_decode((string)$job['paid_moodle'],true,12,JSON_THROW_ON_ERROR);
                self::need(is_array($ack)&&self::digest($ack)===self::digest($proof));
            }else self::need($job['paid_moodle']===null);
            $moodle=new IntranetCourseChangeMoodle();
            $moodle->assertOtherCampusAbsent($plan,(string)$source['usuari']);
            self::need($moodle->finishVerified($plan,(string)$source['usuari'],$replay)===$expected);
            $moodle->assertOtherCampusAbsent($plan,(string)$source['usuari']);
            self::noShared($db,$id,$source,$rooms);
            self::need(self::source($db,$id,$dni,true)===$source&&self::source($db,$dest,$dni,true)===$target
                &&self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? LIMIT 2 FOR UPDATE',[$id])===$job);
            if(!$replay){
                $db->execute_query("UPDATE intra_course_change_2007 SET phase='COMPLETE',paid_moodle=?
                    WHERE source_id=? AND target_id=? AND request_hash=? AND phase='MOODLE_PENDING' AND paid_moodle IS NULL",
                    [json_encode($proof,JSON_THROW_ON_ERROR),$id,$dest,$r['stage_hash']]);
                self::need($db->affected_rows===1);
            }
            self::need($db->commit());
            $actual=self::one($db,'SELECT phase,paid_moodle FROM intra_course_change_2007 WHERE source_id=? LIMIT 2',[$id]);
            $ack=json_decode((string)$actual['paid_moodle'],true,12,JSON_THROW_ON_ERROR);
            self::need($actual['phase']==='COMPLETE'&&is_array($ack)&&self::digest($ack)===self::digest($proof));
        }catch(Throwable $e){try{$db->rollback();}catch(Throwable){}throw $e;}
        finally{
            try{foreach(array_reverse($locks) as $name)self::need((string)$db->execute_query('SELECT RELEASE_LOCK(?)',[$name])->fetch_row()[0]==='1');}
            finally{$web->desconectarBD();}
        }
    }
    private static function noShared(mysqli $db,int $id,array $source,array $rooms):void
    {
        foreach($rooms as $room){
            $q="SELECT ID FROM inscripcions WHERE ID<>? AND BINARY usuari=BINARY ? AND CURS=? AND `INSC CURS` IN ('0','1','M')";
            $args=[$id,$source['usuari'],$source['CURS']];
            if($room===(string)$source['CURS'])$q.=" AND PERENNE='1'";
            else{$q.=' AND ANY=? AND MES=? AND Grup=?';array_push($args,$source['ANY'],$source['MES'],$source['Grup']);}
            self::need($db->execute_query($q.' LIMIT 1 FOR UPDATE',$args)->num_rows===0);
        }
    }
}
