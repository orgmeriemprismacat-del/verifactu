<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetRuntimeEnvironment.php';
require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
require_once __DIR__.'/IntranetCourseChangeWebScope.php';
require_once __DIR__.'/IntranetCourseChangeNotice.php';

/** UC071 INTRA notice owner. Same existing private configuration as
 * ConnexioIntranet; never borrow the generic reader object for mutation. */
final class IntranetCourseChangeNoticeOwner
{
    private static function fail(string $stage,?Throwable $error=null):never
    {
        throw new IntranetCourseChangeWebQualificationFailure($stage,'',
            $error===null?0:IntranetCourseChangeWebScope::mysqlErrno($error));
    }

    /** Strict, DEV-only DSN, no socket, persistent connection or POST input. */
    public static function dsn(string $dsn):string
    {
        if(!str_starts_with($dsn,'mysql:')) self::fail('WRITER_NOTICE_PROFILE');
        $parts=[];
        foreach(explode(';',substr($dsn,6)) as $part){
            if($part==='')continue;
            $pair=explode('=',$part,2);
            if(count($pair)!==2)self::fail('WRITER_NOTICE_PROFILE');
            [$key,$value]=array_map('trim',$pair);
            if(!in_array($key,['host','port','dbname','charset'],true)||isset($parts[$key]))
                self::fail('WRITER_NOTICE_PROFILE');
            $parts[$key]=$value;
        }
        $host=$parts['host']??'';$port=$parts['port']??'3306';
        if(($parts['dbname']??null)!=='intra_dev'||($parts['charset']??'utf8mb4')!=='utf8mb4'
            ||preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]{0,252}$/D',$host)!==1
            ||!ctype_digit($port)||(int)$port<1||(int)$port>65535)
            self::fail('WRITER_NOTICE_PROFILE');
        return 'mysql:host='.$host.';port='.(int)$port.';dbname=intra_dev;charset=utf8mb4';
    }

    public static function open():PDO
    {
        IntranetRuntimeEnvironment::load();
        if(getenv('SIF_ENV')!=='development'||getenv('INTRA_COURSE_CHANGE_2007_DEV')!=='1')
            self::fail('WRITER_NOTICE_PROFILE');
        $user=getenv('SIF_LEGACY_INTRANET_DB_USER');$password=getenv('SIF_LEGACY_INTRANET_DB_PASSWORD');
        $dsn=self::dsn((string)getenv('SIF_LEGACY_INTRANET_DB_DSN'));
        if(!is_string($user)||trim($user)===''||!is_string($password)||trim($password)==='')
            self::fail('WRITER_NOTICE_PROFILE');
        // Both existing principals must retain their physical ownership.
        try{$web=IntranetLegacyDatabaseConfig::read('WEB');}
        catch(Throwable $e){self::fail('WRITER_NOTICE_PROFILE');}
        if(strcasecmp($user,$web['user'])===0||hash_equals($password,$web['password']))
            self::fail('WRITER_NOTICE_PROFILE');
        try{
            $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_PERSISTENT=>false,PDO::ATTR_EMULATE_PREPARES=>false,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        }catch(Throwable $e){self::fail('WRITER_NOTICE_CONNECT',$e);}
        try{IntranetCourseChangeWebScope::assertNoticePdo($db,$user);}
        catch(IntranetCourseChangeWebQualificationFailure $e){
            if(str_starts_with($e->probe,'NOTICE_'))throw $e;
            throw new IntranetCourseChangeWebQualificationFailure('WRITER_NOTICE_SESSION',$e->probe,$e->mysqlErrno);
        }
        try{
            IntranetCourseChangeNotice::assertStorage($db,true);
            $q=$db->prepare('EXPLAIN SELECT event_id,scope_sha256,manifest,revision,progress
                FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=? FOR UPDATE');
            try{if(!$q->execute(['00000000-0000-0000-0000-000000000000'])||$q->fetch(PDO::FETCH_NUM)===false)
                self::fail('NOTICE_JOURNAL');}
            finally{$q->closeCursor();}
        }catch(Throwable $e){self::fail('NOTICE_JOURNAL',$e);}
        return $db;
    }

    /** The old source is checked on the actual WEB owner's connection, not
     * inferred from INTRA information_schema visibility. No WEB mutation. */
    public static function assertWebCutover(mysqli|PDO $web):void
    {
        $sql="SELECT DATABASE(),(SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='web_dev'
            AND table_name='intra_course_change_notice_2007')";
        if($web instanceof mysqli){$r=$web->query($sql);try{$row=$r->fetch_row()??[];}finally{$r->free();}}
        else{$q=$web->query($sql);try{$row=$q->fetch(PDO::FETCH_NUM)?:[];}finally{$q->closeCursor();}}
        if(($row[0]??null)!=='web_dev'||!in_array($row[1]??null,[0,'0'],true))self::fail('NOTICE_JOURNAL');
    }

    /** Read the committed immutable receipt through its actual owner. */
    public static function receipt(PDO $db,string $event,bool $lock=false):?array
    {
        if(!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$event))return null;
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='intra_dev'||($lock&&!$db->inTransaction()))
            self::fail('NOTICE_JOURNAL');
        $q=$db->prepare('SELECT event_id,scope_sha256,manifest,revision,progress
            FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=?'.($lock?' FOR UPDATE':''));
        if(!$q->execute([$event]))self::fail('NOTICE_JOURNAL');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);}finally{$q->closeCursor();}
        if(count($rows)>1)self::fail('NOTICE_JOURNAL');
        return $rows[0]??null;
    }
}
