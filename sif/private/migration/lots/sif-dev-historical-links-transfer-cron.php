<?php
declare(strict_types=1);
// Fifth sealed cohort only. Write an independent, private boot receipt before
// loading shared PHP so missing/new dependencies cannot fail silently.
if(PHP_SAPI!=='cli')exit(1);
ini_set('display_errors','0');umask(0077);
$boot5Parent=dirname(__DIR__,2).'/migration-data';
$boot5Root=$boot5Parent.'/sif-dev-historical-links-transfer';
$boot5Private=static function(string $p):bool{
    if(is_link($p))return false;
    if(!is_dir($p)&&!@mkdir($p,0700)&&!is_dir($p))return false;
    $mode=@fileperms($p);
    return realpath($p)===$p&&is_int($mode)&&($mode&0077)===0&&is_writable($p);
};
if(!$boot5Private($boot5Parent)||!$boot5Private($boot5Root)){
    error_log('SIF_DEV_HISTORICAL_BOOT PRIVATE_PATH');exit(1);
}
if(is_link($boot5Root.'/boot.lock'))exit(1);
$boot5Lock=@fopen($boot5Root.'/boot.lock','c');
if(!is_resource($boot5Lock))exit(1);
if(!flock($boot5Lock,LOCK_EX|LOCK_NB)){fclose($boot5Lock);exit;}
$boot5Write=static function(string $status,?string $code=null,array $details=[])use($boot5Root):void{
    $path=$boot5Root.'/boot-report.json';
    if(is_link($path))throw new RuntimeException('BOOT_REPORT_PATH');
    $tmp=$boot5Root.'/.boot-'.bin2hex(random_bytes(12));
    $data=['format'=>'SIF_DEV_HISTORICAL_BOOT_V1','status'=>$status,'go'=>'NO_GO','code'=>$code,
        'at_utc'=>gmdate('c'),'production_writes'=>0,'approvals'=>0]+$details;
    $json=json_encode($data,JSON_THROW_ON_ERROR);
    try{
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!chmod($tmp,0600)||!rename($tmp,$path))
            throw new RuntimeException('BOOT_REPORT_WRITE');
    }finally{if(is_file($tmp))@unlink($tmp);}
};
$boot5Done=false;$boot5Report=$boot5Root.'/report.json';
$boot5Before=is_file($boot5Report)&&!is_link($boot5Report)?@hash_file('sha256',$boot5Report):null;
$boot5Started=time();
register_shutdown_function(static function()use(&$boot5Done,$boot5Write,$boot5Report,$boot5Before,$boot5Started,$boot5Lock):void{
    try{
        if($boot5Done)return;
        $last=error_get_last();
        if($last!==null&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR],true)){
            $boot5Write('ERROR','READER_FATAL',['file'=>basename($last['file']),'line'=>$last['line']]);return;
        }
        clearstatcache(true,$boot5Report);
        if(is_file($boot5Report)&&!is_link($boot5Report)&&filesize($boot5Report)<=1048576){
            $bytes=@file_get_contents($boot5Report);$r=is_string($bytes)?json_decode($bytes,true):null;
            if(is_array($r)&&($r['format']??null)==='SIF_DEV_HISTORICAL_LINKS_TRANSFER_V1'
                &&in_array($r['status']??null,['IN_PROGRESS','FINISHED','ERROR'],true)
                &&($boot5Before!==hash('sha256',$bytes)||filemtime($boot5Report)>=$boot5Started)){
                $boot5Write('READER_REPORT_AVAILABLE',null,['reader_status'=>$r['status'],'reader_stage'=>$r['stage']??null,'reader_code'=>$r['code']??null]);return;
            }
        }
        $boot5Write('WAITING','NO_NEW_READER_REPORT',['existing_report'=>is_file($boot5Report)]);
    }catch(Throwable){error_log('SIF_DEV_HISTORICAL_BOOT REPORT_WRITE_FAILED');}
    finally{flock($boot5Lock,LOCK_UN);fclose($boot5Lock);}
});
try{
    $boot5Write('STARTED');
    if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__)||$argc!==1){
        $boot5Write('ERROR','CLI_ENTRY_OR_ARGUMENTS');$boot5Done=true;exit(1);
    }
    $boot5Shared=__DIR__.'/sif-dev-relations-transfer-cron.php';
    $boot5Files=[
        $boot5Shared,__DIR__.'/sif-dev-transfer.php',__DIR__.'/sif-dev-pending-review-cron.php',
        __DIR__.'/document-plan.php',dirname(__DIR__).'/produccio/jobs.php',
        __DIR__.'/initial-source.php',__DIR__.'/initial-evidence.php',__DIR__.'/preparation.php',
        __DIR__.'/analysis-db.php',__DIR__.'/analysis-core.php',
        dirname(__DIR__).'/incremental-dev/panell/base.php'
    ];
    foreach($boot5Files as $boot5File)if(!is_file($boot5File)||!is_readable($boot5File)){
        $boot5Write('ERROR','MISSING_DEPENDENCY',['file'=>basename($boot5File)]);$boot5Done=true;exit(1);
    }
    $boot5SharedCode=file_get_contents($boot5Shared);$boot5PlanCode=file_get_contents(__DIR__.'/document-plan.php');
    if(!is_string($boot5SharedCode)||!str_contains($boot5SharedCode,'SIF_DEV_HISTORICAL_LINKS_TRANSFER_V1')){
        $boot5Write('ERROR','SHARED_READER_OUTDATED',['file'=>'sif-dev-relations-transfer-cron.php']);$boot5Done=true;exit(1);
    }
    if((str_contains((string)$boot5PlanCode,'pending-issue.php')||str_contains($boot5SharedCode,'MigrationPendingIssue'))
        &&(!is_file(__DIR__.'/pending-issue.php')||!is_readable(__DIR__.'/pending-issue.php'))){
        $boot5Write('ERROR','MISSING_DEPENDENCY',['file'=>'pending-issue.php']);$boot5Done=true;exit(1);
    }
    // Require at top-level: the shared reader's CLI guard and original lock,
    // input checks, privileges, and state are deliberately unchanged.
    require $boot5Shared;
}catch(Throwable $boot5Error){
    $boot5Write('ERROR',$boot5Error instanceof ParseError?'DEPENDENCY_PARSE_ERROR':'READER_BOOT_EXCEPTION',
        ['file'=>basename($boot5Error->getFile()),'line'=>$boot5Error->getLine()]);
    $boot5Done=true;exit(1);
}
