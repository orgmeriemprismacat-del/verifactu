<?php
declare(strict_types=1);

require_once __DIR__.'/LegacyConnexioWeb.php';
require_once __DIR__.'/IntranetCourseChangeUnpaidNoticeRuntime.php';
require_once __DIR__.'/IntranetCourseChangeUnpaidCompletion.php';
require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
require_once __DIR__.'/IntranetCourseChangePreparationEvidence.php';

/** Private DEV-only evidence generation, never a second academic, PAY,
 * fiscal or SMTP executor. Signers must independently check SIF too. */
final class IntranetCourseChangePreparationWorker
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw new DomainException('REVIEW: course-change evidence generation unavailable');
    }

    private static function open():PDO
    {
        self::check(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development');
        $legacy=new LegacyConnexioWeb();
        self::check($legacy->nomBD==='web_dev'&&is_string($legacy->servidor)
            &&is_string($legacy->nomUsuari)&&$legacy->nomUsuari!==''&&is_string($legacy->password));
        $db=new PDO(IntranetCourseChangeUnpaidNoticeRuntime::dsn($legacy->servidor,$legacy->port===null?null:(int)$legacy->port),$legacy->nomUsuari,$legacy->password,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        TransitionalDedicatedWebWriter::assertPdo($db,'LEGACY_SHARED');
        self::check($db->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()==1);
        return $db;
    }

    public static function identity(int $id,string $key,string $actor):bool
    {
        return $id>0&&$id<=2147483647&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)===1
            &&trim($actor)===$actor&&$actor!==''&&strlen($actor)<=120&&preg_match('/[\x00-\x1f\x7f]/',$actor)===0;
    }

    /** Fresh read-only repeatable snapshot with the original command lock.
     * Release it before calling an independent authority or publisher. */
    public static function capture(int $id,string $key,string $actor,bool $unpaid):array
    {
        self::check(self::identity($id,$key,$actor));
        $db=self::open();$lock='intra-cc-command-2007:'.$id;
        $q=$db->prepare('SELECT GET_LOCK(?,0)');self::check($q->execute([$lock])&&(int)$q->fetchColumn()===1);
        try {
            self::check($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY')!==false
                &&$db->beginTransaction());
            $q=$db->prepare('SELECT source_id,source_idpag,actor,operation_key,input_hash,sif_attempted_at
                FROM intra_course_change_request_2007 WHERE source_id=?');
            self::check($q->execute([$id]));$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            self::check(count($rows)===1);
            $r=$rows[0];$r['source_id']=(int)$r['source_id'];$r['source_idpag']=(int)$r['source_idpag'];
            self::check($r['source_id']===$id&&$r['actor']===$actor&&$r['operation_key']===$key
                &&$r['source_idpag']>0&&$r['source_idpag']<=2147483647&&$r['sif_attempted_at']===null
                &&is_string($r['input_hash'])&&preg_match('/^[a-f0-9]{64}$/D',$r['input_hash'])===1);
            unset($r['sif_attempted_at']);
            $packet=$unpaid?IntranetCourseChangeUnpaidCompletion::candidate($db,$r)
                :['schema'=>'UC071_ORIGINAL_NOTICE_CANDIDATE_V1','request'=>$r,
                    'notice_data_sha256'=>IntranetCourseChangeNoticeData::originalDigest($db,$r)];
            self::check($db->rollBack());
            return $packet;
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            $q=$db->prepare('SELECT RELEASE_LOCK(?)');
            self::check($q->execute([$lock])&&(int)$q->fetchColumn()===1);
        }
    }

    /** Bounded keyset discovery. The actual capture repeats every check. */
    public static function pending(int $after,int $limit):array
    {
        self::check($after>=0&&$after<=2147483647&&$limit>=1&&$limit<=100);
        $db=self::open();
        $q=$db->prepare("SELECT r.source_id,r.operation_key,r.actor FROM intra_course_change_request_2007 r
            JOIN intra_course_change_2007 j ON j.source_id=r.source_id
            WHERE r.source_id>? AND r.sif_attempted_at IS NULL
              AND j.phase='UNPAID_MOODLE_ACKNOWLEDGED' AND j.target_id IS NOT NULL AND j.unpaid_notice_ack IS NULL
              AND j.actor=r.actor AND j.old_idpag=r.source_idpag ORDER BY r.source_id LIMIT ".$limit);
        self::check($q->execute([$after]));$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $work=[];$next=$after;
        foreach ($rows as $r) {
            $id=(int)$r['source_id'];
            self::check($id>$next&&self::identity($id,$r['operation_key'],$r['actor']));
            $work[]=['id'=>$id,'key'=>$r['operation_key'],'actor'=>$r['actor']];$next=$id;
        }
        self::check(count($work)<=$limit);
        return ['work'=>$work,'next_after'=>$next,'full_page'=>count($work)===$limit];
    }

    public static function producer():Closure
    {
        $dir=dirname(__DIR__).'/private';$path=$dir.'/course-change-unpaid-notice-producer.php';
        self::check(realpath($dir)===$dir&&!is_link($dir)&&is_dir($dir)&&!is_writable($dir)
            &&is_file($path)&&realpath($path)===$path&&!is_link($path)&&!is_writable($path)&&(fileperms($path)&0022)===0);
        $producer=(static fn(string $p)=>require $p)($path);
        self::check($producer instanceof Closure);
        return $producer;
    }

    /** Independent authority signs the real candidate; WEB facts alone do
     * not establish absence of fiscal/monetary history in SIF. Recapture
     * after signing and let the existing immutable publisher verify again. */
    public static function generate(Closure $produce,int $id,string $key,string $actor):string
    {
        $packet=self::capture($id,$key,$actor,true);
        $record=$produce($packet);
        $pem=getenv('INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
        self::check(is_string($pem)&&is_array($record)&&count($record)===2
            &&is_string($record['json']??null)&&is_string($record['signature']??null));
        $verify=static fn(array $p):array=>IntranetCourseChangePreparationEvidence::verify(
            $p['request'],$record['json'],$record['signature'],$pem,time());
        IntranetCourseChangeUnpaidCompletion::assertCandidate($packet,$verify($packet));
        $fresh=self::capture($id,$key,$actor,true);
        self::check($fresh===$packet);
        IntranetCourseChangeUnpaidCompletion::assertCandidate($fresh,$verify($fresh));
        return IntranetCourseChangePreparationEvidence::publish($packet['request'],$record);
    }
}
