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
    private static function fail(string $stage,?Throwable $error=null,string $probe=''):never
    {
        throw new IntranetCourseChangeWebQualificationFailure($stage,$probe,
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
        self::assertIntraStorage($db);
        self::assertLockCapability($db);
        return $db;
    }

    /** Independent safe qualifications: both owners are checked in one review.
     * Never attempt a mutation, even when either returns an error. */
    public static function preflight(mysqli $web):void
    {
        $issues=[];
        try{self::assertWebCutover($web);}
        catch(IntranetCourseChangeWebQualificationFailure $e){$issues[]=$e;}
        try{$notice=self::open();$notice=null;}
        catch(IntranetCourseChangeWebQualificationFailure $e){$issues[]=$e;}
        catch(Throwable $e){$issues[]=new IntranetCourseChangeWebQualificationFailure(
            'NOTICE_INTRA_CHECK','NOTICE_STORAGE',IntranetCourseChangeWebScope::mysqlErrno($e));}
        if($issues!==[])throw new IntranetCourseChangeNoticePreflightFailure($issues);
    }

    /** Probe the actual WEB owner's metadata, independently of INTRA's visibility. */
    public static function assertWebCutover(mysqli|PDO $web):void
    {
        $sql="SELECT DATABASE(),(SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='web_dev'
            AND table_name='intra_course_change_notice_2007')";
        try{
            if($web instanceof mysqli){$r=$web->query($sql);try{$row=$r->fetch_row()??[];}finally{$r->free();}}
            else{$q=$web->query($sql);try{$row=$q->fetch(PDO::FETCH_NUM)?:[];}finally{$q->closeCursor();}}
        }catch(Throwable $e){self::fail('NOTICE_WEB_CHECK',$e,'NOTICE_WEB_SOURCE');}
        self::checkWebCutoverResult($row);
    }

    /** Finite metadata results; malformed/unknown is never treated as absence. */
    public static function checkWebCutoverResult(array $row):void
    {
        if(($row[0]??null)!=='web_dev'||!isset($row[1])||!preg_match('/^[0-9]+$/D',(string)$row[1]))
            self::fail('NOTICE_WEB_CHECK',null,'NOTICE_WEB_SOURCE');
        if(!in_array($row[1],[0,'0'],true))self::fail('NOTICE_WEB_SOURCE_ACTIVE',null,'NOTICE_WEB_SOURCE');
    }

    private static function assertIntraStorage(PDO $db):void
    {
        // Same cutover invariant as Notice::assertStorage(); separate the
        // actual metadata, engine, duplicate-source and column-read failures.
        try{
            $q=$db->query("SELECT ENGINE FROM information_schema.tables WHERE table_schema='intra_dev'
                AND table_name='intra_course_change_notice_2007'");
            try{$engines=$q->fetchAll(PDO::FETCH_COLUMN);}finally{$q->closeCursor();}
        }catch(Throwable $e){self::fail('NOTICE_INTRA_CHECK',$e,'NOTICE_STORAGE');}
        if(count($engines)!==1)self::fail('NOTICE_INTRA_TABLE',null,'NOTICE_STORAGE');
        if($engines[0]!=='InnoDB')self::fail('NOTICE_INTRA_ENGINE',null,'NOTICE_STORAGE');
        try{
            $q=$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='web_dev'
                AND table_name='intra_course_change_notice_2007'");
            try{$count=$q->fetchColumn();}finally{$q->closeCursor();}
        }catch(Throwable $e){self::fail('NOTICE_INTRA_CHECK',$e,'NOTICE_WEB_SOURCE');}
        if(!in_array($count,[0,'0'],true)){
            if(is_int($count)||(is_string($count)&&ctype_digit($count)))self::fail('NOTICE_WEB_SOURCE_ACTIVE',null,'NOTICE_WEB_SOURCE');
            self::fail('NOTICE_INTRA_CHECK',null,'NOTICE_WEB_SOURCE');
        }
        try{$db->query('SELECT event_id,scope_sha256,manifest,revision,progress FROM intra_dev.intra_course_change_notice_2007 LIMIT 0')->closeCursor();}
        catch(Throwable $e){self::fail('NOTICE_INTRA_READ',$e,'NOTICE_READ');}
        // Re-run the canonical guard used by delivery/closure: no drift in the
        // existing cutover or transaction-storage requirement.
        try{IntranetCourseChangeNotice::assertStorage($db,true);}
        catch(Throwable $e){self::fail('NOTICE_INTRA_CHECK',$e,'NOTICE_STORAGE');}
    }

    private const LOCK_SQL='SELECT event_id,scope_sha256,manifest,revision,progress
        FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=? FOR UPDATE';
    private const LOCK_SENTINEL='00000000-0000-0000-0000-000000000000';

    /** Some supported SQL dialects cannot EXPLAIN a prepared locking SELECT.
     * Only on known explain/dialect errors or an empty successful plan, verify that exact locking read in
     * a short transaction with unconditional rollback; never test a DML. */
    public static function canUseLockReadFallback(int $errno):bool
    { return in_array($errno,[1064,1235,1295],true); }

    private static function assertLockCapability(PDO $db):void
    {
        try{
            $q=$db->prepare('EXPLAIN '.self::LOCK_SQL);
            try{
                if(!$q->execute([self::LOCK_SENTINEL]))self::fail('NOTICE_LOCK_CHECK',null,'NOTICE_LOCK');
                $plan=$q->fetch(PDO::FETCH_NUM);
            }finally{$q->closeCursor();}
            if($plan!==false)return;
            // A successful EXPLAIN with no plan is not evidence; try the real read.
        }catch(IntranetCourseChangeWebQualificationFailure $e){throw $e;}
        catch(Throwable $e){
            if(!self::canUseLockReadFallback(IntranetCourseChangeWebScope::mysqlErrno($e)))
                self::fail('NOTICE_LOCK_CHECK',$e,'NOTICE_LOCK');
        }
        try{
            if($db->inTransaction()||!$db->beginTransaction())self::fail('NOTICE_LOCK_CHECK',null,'NOTICE_LOCK');
            try{
                $q=$db->prepare(self::LOCK_SQL);
                try{
                    if(!$q->execute([self::LOCK_SENTINEL]))self::fail('NOTICE_LOCK_CHECK',null,'NOTICE_LOCK');
                    // Do not return or log any contents. Only verify the read.
                    $q->fetch(PDO::FETCH_NUM);
                }finally{$q->closeCursor();}
            }finally{
                if(!$db->inTransaction()||!$db->rollBack())self::fail('NOTICE_LOCK_CHECK',null,'NOTICE_LOCK');
            }
        }catch(IntranetCourseChangeWebQualificationFailure $e){throw $e;}
        catch(Throwable $e){self::fail('NOTICE_LOCK_CHECK',$e,'NOTICE_LOCK');}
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

/** Fixed internal identifiers only. No raw database errors or credentials. */
final class IntranetCourseChangeNoticePreflightFailure extends RuntimeException
{
    /** @param list<IntranetCourseChangeWebQualificationFailure> $issues */
    public function __construct(public readonly array $issues)
    { parent::__construct('NOTICE_JOURNAL',503); }

    public function publicIssues():array
    {
        return array_map(static fn(IntranetCourseChangeWebQualificationFailure $e):array=>[
            'availability_code'=>$e->stage,'availability_probe'=>$e->probe,
            'availability_mysql_errno'=>$e->mysqlErrno],$this->issues);
    }
}
