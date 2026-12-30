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
    echo "PASS UC071 session qualification, legacy alias, strict mode, fail-closed stage mapping (no database)\n";
} finally {putenv($old===false?'SIF_ENV':'SIF_ENV='.$old);}
