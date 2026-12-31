<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeWebScope.php';
// Exercise actual qualification control flow; no physical connections or DML.
function ccCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
function ccReject(callable $run,string $stage):void {
    try {$run();} catch(IntranetCourseChangeWebQualificationFailure $e){ccCheck($e->stage===$stage,'wrong stage '.$e->stage);return;}
    throw new RuntimeException('unexpectedly qualified '.$stage);
}
$old=getenv('SIF_ENV');putenv('SIF_ENV=development');
try {
    $run=new ReflectionMethod(IntranetCourseChangeWebScope::class,'session');
    $base=['web_dev','1','0','NO_ENGINE_SUBSTITUTION,STRICT_TRANS_TABLES','webuser@localhost'];
    $strictSets=0;$reads=[];
    $read=static function(string $sql)use($base,&$reads):array{$reads[]=$sql;return $base;};
    $set=static function()use(&$strictSets):void{$strictSets++;};
    $run->invoke(null,$read,$set,'webuser');ccCheck($strictSets===0&&count($reads)===1,'already qualified');
    $mode=$base;$mode[3]='NO_ENGINE_SUBSTITUTION';$reads=[];
    $read=static function(string $sql)use(&$mode,&$reads):array{$reads[]=$sql;return $mode;};
    $set=static function()use(&$mode,&$strictSets):void{$strictSets++;$mode[3].=',STRICT_TRANS_TABLES';};
    $run->invoke(null,$read,$set,'webuser');ccCheck($strictSets===1&&count($reads)===2&&$mode[3]==='NO_ENGINE_SUBSTITUTION,STRICT_TRANS_TABLES','strict and preserve');
    $reads=[];
    $readLegacy=static function(string $sql)use($base,&$reads):array{
        $reads[]=$sql;
        if(str_contains($sql,'transaction_read_only')){$error=new PDOException('unknown variable');$error->errorInfo=['HY000',1193,''];throw $error;}
        return $base;
    };
    $run->invoke(null,$readLegacy,$set,'webuser');ccCheck(count($reads)===2&&str_contains($reads[1],'tx_read_only'),'known alias');
    $readDenied=static function(string $sql):array{$e=new PDOException('permission');$e->errorInfo=['42000',1142,''];throw $e;};
    ccReject(static fn()=>$run->invoke(null,$readDenied,$set,'webuser'),'WRITER_SESSION_PROBE');
    foreach([[0,'web_pre','WRITER_SESSION_IDENTITY'],[1,'0','WRITER_SESSION_STATE'],[2,'1','WRITER_SESSION_STATE'],[4,'other@host','WRITER_SESSION_IDENTITY']] as [$field,$value,$stage]){
        $bad=$base;$bad[$field]=$value;ccReject(static fn()=>$run->invoke(null,static fn($sql)=>$bad,static function(){throw new LogicException('unsafe session mutation');},'webuser'),$stage);
    }
    $bad=$base;$bad[3]='NO_ENGINE_SUBSTITUTION';
    ccReject(static fn()=>$run->invoke(null,static fn($sql)=>$bad,static fn()=>null,'webuser'),'WRITER_SQL_MODE');
    foreach(['NOTICE_1'=>'NOTICE','UNPAID_3'=>'WEB','REQUEST_INSERT'=>'WEB'] as $probe=>$owner){
        ccCheck(IntranetCourseChangeWebScope::probeStage($probe,1142)==='WRITER_'.$owner.'_PERMISSION','permission');
        ccCheck(IntranetCourseChangeWebScope::probeStage($probe,1146)==='WRITER_'.$owner.'_SCHEMA','table');
        ccCheck(IntranetCourseChangeWebScope::probeStage($probe,1054)==='WRITER_'.$owner.'_SCHEMA','column');
        ccCheck(IntranetCourseChangeWebScope::probeStage($probe,1064)==='WRITER_PROBE_UNSUPPORTED','dialect');
        ccCheck(IntranetCourseChangeWebScope::probeStage($probe,0)==='WRITER_'.$owner.'_PREFLIGHT','unknown');
    }
    ccCheck(IntranetCourseChangeWebScope::probeStage('unknown',1142)==='WRITER_SESSION_PROBE','invalid probe');
    $web=IntranetCourseChangeWebScope::ownerStatements(false);
    $intra=IntranetCourseChangeWebScope::ownerStatements(true);
    ccCheck(count($web)===11&&count($intra)===2&&array_keys($intra)===['NOTICE_2','NOTICE_1'],'owner partitions');
    ccCheck(array_intersect_key($web,$intra)===[],'no statement can be qualified by both');
    $row=['intra_dev','1','0','STRICT_TRANS_TABLES','intrauser@localhost'];
    $run->invoke(null,static fn($sql)=>$row,static function(){throw new LogicException('unsafe set');},'intrauser','intra_dev');
    ccReject(static fn()=>$run->invoke(null,static fn($sql)=>$row,static function(){},'intrauser'),'WRITER_SESSION_IDENTITY');
    ccReject(static fn()=>$run->invoke(null,static fn($sql)=>$base,static function(){},'webuser','intra_dev'),'WRITER_SESSION_IDENTITY');
    require_once __DIR__.'/../app/IntranetCourseChangeNoticeOwner.php';
    ccCheck(IntranetCourseChangeNoticeOwner::dsn('mysql:host=localhost;dbname=intra_dev')==='mysql:host=localhost;port=3306;dbname=intra_dev;charset=utf8mb4','existing canonical DSN');
    foreach(['mysql:host=a;dbname=web_dev','mysql:host=a;dbname=intra_pre','mysql:host=a;dbname=intra_dev;unix_socket=/tmp/mysql.sock','mysql:host=a;dbname=intra_dev;dbname=intra_dev','mysql:host=a;dbname=intra_dev;port=0'] as $dsn)
        ccReject(static fn()=>IntranetCourseChangeNoticeOwner::dsn($dsn),'WRITER_NOTICE_PROFILE');
    IntranetCourseChangeNoticeOwner::checkWebCutoverResult(['web_dev','0']);
    IntranetCourseChangeNoticeOwner::checkWebCutoverResult(['web_dev',0]);
    ccReject(static fn()=>IntranetCourseChangeNoticeOwner::checkWebCutoverResult(['web_dev',1]),'NOTICE_WEB_SOURCE_ACTIVE');
    foreach([['web_dev',null],['intra_dev',0],['web_dev','unknown'],['web_dev',false],['web_dev',[]],[]] as $wrong)
        ccReject(static fn()=>IntranetCourseChangeNoticeOwner::checkWebCutoverResult($wrong),'NOTICE_WEB_CHECK');
    // Both protocols are read-only EXPLAIN of the exact INTRA DML. No test
    // performs a DB write or tries an alternative account on denied access.
    $probe=new ReflectionMethod(IntranetCourseChangeWebScope::class,'explainNotice');
    foreach($intra as $name=>$nativeSql){
        $directSql='EXPLAIN '.str_replace('?',"'0'",$nativeSql);
        $calls=0;
        $direct=static function(string $sql)use($directSql,&$calls):bool{
            ccCheck($sql===$directSql&&!str_contains($sql,'?'),'exact literal EXPLAIN');
            $calls++;return true;
        };
        $probe->invoke(null,$name,static fn(string $sql):bool=>$sql===$nativeSql,$direct);
        ccCheck($calls===0,'native EXPLAIN succeeded');
        $probe->invoke(null,$name,static fn(string $sql):bool=>false,$direct);
        ccCheck($calls===1,'empty plan checked using literal EXPLAIN');
        foreach([1064,1235,1295] as $errno){
            $fail=static function(string $sql)use($errno):bool{$e=new PDOException('fixture');$e->errorInfo=['HY000',$errno,''];throw $e;};
            $probe->invoke(null,$name,$fail,$direct);
        }
        ccCheck($calls===4,'only known PDO protocol errors tried direct EXPLAIN');
        foreach([0,1044,1045,1142,1143,1146,1205,1213] as $errno){
            $fail=static function(string $sql)use($errno):bool{$e=new PDOException('fixture');$e->errorInfo=['HY000',$errno,''];throw $e;};
            try{$probe->invoke(null,$name,$fail,$direct);throw new LogicException('unexpected qualification');}
            catch(PDOException $e){ccCheck((int)$e->errorInfo[1]===$errno,'original error preserved');}
        }
        ccCheck($calls===4,'permission, missing schema and unknown errors never fall back');
        try{$probe->invoke(null,$name,static fn(string $sql):bool=>false,static fn(string $sql):bool=>false);
            throw new LogicException('empty direct plan not qualified');}
        catch(RuntimeException $e){ccCheck($e->getMessage()==='Plan unavailable','both plans empty fail closed');}
    }
    ccReject(static fn()=>$probe->invoke(null,'UNPAID_3',static fn($sql)=>true,static fn($sql)=>true),'WRITER_NOTICE_PREFLIGHT');
    $lock=new ReflectionMethod(IntranetCourseChangeNoticeOwner::class,'lockRead');
    $active=false;$calls=[];
    $isActive=static function()use(&$active):bool{return $active;};
    $begin=static function()use(&$active,&$calls):bool{$calls[]='begin';$active=true;return true;};
    $read=static function()use(&$calls):void{$calls[]='select-for-update';};
    $rollback=static function()use(&$active,&$calls):bool{$calls[]='rollback';$active=false;return true;};
    $lock->invoke(null,$isActive,$begin,$read,$rollback);
    ccCheck($calls===['begin','select-for-update','rollback']&&!$active,'real lock read transaction follows rollback');
    $calls=[];
    try{$lock->invoke(null,$isActive,$begin,static function()use(&$calls):void{$calls[]='failed-read';throw new DomainException('fixture');},$rollback);
        throw new LogicException('failed locking read unexpectedly qualified');}
    catch(DomainException $e){ccCheck($e->getMessage()==='fixture','locking read failure preserved');}
    ccCheck($calls===['begin','failed-read','rollback']&&!$active,'failed read still rolls back');
    $calls=[];$active=true;
    ccReject(static fn()=>$lock->invoke(null,$isActive,$begin,$read,$rollback),'NOTICE_LOCK_CHECK');
    ccCheck($calls===[]&&$active,'existing transaction not touched');
    $active=false;$calls=[];
    ccReject(static fn()=>$lock->invoke(null,$isActive,static fn()=>false,$read,$rollback),'NOTICE_LOCK_CHECK');
    ccCheck($calls===[]&&!$active,'failed begin no read');
    ccReject(static fn()=>$lock->invoke(null,$isActive,$begin,$read,static fn()=>false),'NOTICE_LOCK_CHECK');
    ccCheck($calls===['begin','select-for-update']&&$active,'failed rollback never qualifies');
    $active=false;
    $issues=(new IntranetCourseChangeNoticePreflightFailure([
        new IntranetCourseChangeWebQualificationFailure('NOTICE_WEB_SOURCE_ACTIVE','NOTICE_WEB_SOURCE',0),
        new IntranetCourseChangeWebQualificationFailure('NOTICE_INTRA_READ','NOTICE_READ',1142)
    ]))->publicIssues();
    ccCheck($issues===[['availability_code'=>'NOTICE_WEB_SOURCE_ACTIVE','availability_probe'=>'NOTICE_WEB_SOURCE','availability_mysql_errno'=>0],
        ['availability_code'=>'NOTICE_INTRA_READ','availability_probe'=>'NOTICE_READ','availability_mysql_errno'=>1142]],'finite independent diagnostic payload');
    echo "PASS UC071 session qualification, legacy alias, strict mode, fail-closed stage mapping (no database)\n";
} finally {putenv($old===false?'SIF_ENV':'SIF_ENV='.$old);}

