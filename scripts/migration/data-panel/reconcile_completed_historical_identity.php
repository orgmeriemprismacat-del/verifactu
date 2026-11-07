<?php
declare(strict_types=1);

// Private PHP CLI adapter. No SQL writer: delegates to the canonical runner.
// Builder pins manifest and mode. Apply requires a separate APPROVED decision.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
umask(0077);ini_set('display_errors','0');
const RECONCILIATION_MANIFEST='__RECONCILIATION_MANIFEST_SHA256__';
const RECONCILIATION_MODE='__RECONCILIATION_MODE__';
function reconciliationNeed(bool $ok,string $code):void{if(!$ok)throw new RuntimeException($code);}
function reconciliationBytes(string $path,string $sha):string{
    reconciliationNeed(is_file($path)&&!is_link($path),'UC011_RECONCILIATION_PACKAGE_FILE_MISSING');
    $bytes=file_get_contents($path);
    reconciliationNeed(is_string($bytes)&&hash_equals($sha,hash('sha256',$bytes)),'UC011_RECONCILIATION_PACKAGE_FILE_CHANGED');
    return $bytes;
}
function reconciliationSave(array $report,string $path):void{
    $bytes="<?php http_response_code(404); exit; ?>\n".json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $tmp=$path.'.tmp-'.bin2hex(random_bytes(4));$f=fopen($tmp,'xb');
    reconciliationNeed(is_resource($f),'UC011_RECONCILIATION_RECEIPT_UNAVAILABLE');
    $written=fwrite($f,$bytes);$ok=fflush($f);fclose($f);
    reconciliationNeed($written===strlen($bytes)&&$ok&&!is_link($path),'UC011_RECONCILIATION_RECEIPT_INCOMPLETE');
    reconciliationNeed(rename($tmp,$path),'UC011_RECONCILIATION_RECEIPT_RENAME_FAILED');
}
$report=['format'=>'PRISMA_UC011_IDENTITY_RECONCILIATION_COMVIVE_V1','started_utc'=>gmdate('c'),
    'mode'=>RECONCILIATION_MODE,'status'=>'RUNNING_NOT_COMPLETED','stage'=>'PACKAGE',
    'canonical_ledger_written'=>false,'newly_registered'=>0,'ddl_executed'=>0,'business_dml_executed'=>0,
    'global_migration_complete'=>false];
$lock=null;$db=null;$started=false;$receipt=null;$code=2;
try{
    reconciliationNeed(PHP_VERSION_ID>=80400,'UC011_RECONCILIATION_PHP84_REQUIRED');
    reconciliationNeed(!preg_match('~/(?:public|public_html|httpdocs)(?:/|$)~',str_replace('\\','/',__DIR__)),
        'UC011_RECONCILIATION_PRIVATE_PATH_REQUIRED');
    reconciliationNeed(in_array(RECONCILIATION_MODE,['REVIEW','APPLY'],true),'UC011_RECONCILIATION_MODE_INVALID');
    reconciliationNeed(is_writable(__DIR__)&&!is_link(__DIR__.'/reconciliation.lock'),'UC011_RECONCILIATION_REPORT_PATH_REQUIRED');
    $lock=fopen(__DIR__.'/reconciliation.lock','c');
    reconciliationNeed(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'UC011_RECONCILIATION_ALREADY_RUNNING');
    $receipt=__DIR__.'/resultat-conciliacio-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.php';
    reconciliationSave($report,$receipt);
    reconciliationSave($report,__DIR__.'/resultat-conciliacio.php');
    $manifest=json_decode(reconciliationBytes(__DIR__.'/manifest.json',RECONCILIATION_MANIFEST),true,64,JSON_THROW_ON_ERROR);
    reconciliationNeed(($manifest['format']??null)==='PRISMA_UC011_IDENTITY_RECONCILIATION_PACKAGE_V1'
        &&is_array($manifest['files']??null),'UC011_RECONCILIATION_MANIFEST_INVALID');
    foreach($manifest['files'] as $path=>$sha){
        reconciliationNeed(is_string($path)&&preg_match('~^[a-zA-Z0-9_./-]+$~D',$path)===1
            &&!str_contains($path,'..')&&!str_starts_with($path,'/'),'UC011_RECONCILIATION_PATH_INVALID');
        reconciliationBytes(__DIR__.'/'.$path,$sha);
    }
    require __DIR__.'/runtime/src/autoload.php';
    $profile=json_decode(file_get_contents(__DIR__.'/profile.json'),true,64,JSON_THROW_ON_ERROR);
    $policy=new \Prisma\Sif\Database\HistoricalInvoiceIdentityReconciliationGuard(__DIR__.'/runtime/database');
    $policy->assertProfile($profile);
    $report['profile_sha256']=$policy->profileDigest($profile);
    $report['pure_package_verified']=true;
    if(count($argv)===2&&$argv[1]==='--self-test'){
        $report['status']='SELF_TEST_ONLY_NO_SQL';$report['stage']='COMPLETE';$code=0;
    }else{
        reconciliationNeed(count($argv)===1,'UC011_RECONCILIATION_UNEXPECTED_ARGUMENTS');
        $approval=null;$confirmation='';
        if(RECONCILIATION_MODE==='APPLY'){
            $report['stage']='DECISION';
            $path=__DIR__.'/approval.json';
            reconciliationNeed(is_file($path)&&!is_link($path)&&filesize($path)<8192,'UC011_RECONCILIATION_APPROVAL_REQUIRED');
            $approval=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
            $confirmation=\Prisma\Sif\Database\HistoricalInvoiceIdentityReconciliationGuard::CONFIRMATION;
            $policy->assertApproval($profile,$confirmation,$approval);
        }
        $report['stage']='CONNECTION';
        $path=dirname(__DIR__,2).'/config/sif.php';
        reconciliationNeed(is_file($path)&&!is_link($path),'UC011_RECONCILIATION_PRIVATE_CONFIG_REQUIRED');
        $cfg=require $path;
        reconciliationNeed(is_array($cfg)&&in_array($cfg['env']??null,['development','dev'],true),'UC011_RECONCILIATION_DEV_ENV_REQUIRED');
        $dsn=$cfg['db']['dsn']??null;$user=$cfg['db']['user']??$cfg['db']['username']??null;$password=$cfg['db']['password']??null;
        reconciliationNeed(is_string($dsn)&&str_starts_with($dsn,'mysql:')
            &&preg_match('/(?:^|;)\s*dbname\s*=\s*sif_dev(?:;|$)/i',$dsn)===1
            &&is_string($user)&&$user!==''&&is_string($password),'UC011_RECONCILIATION_DEV_CONNECTION_REQUIRED');
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $target=$db->query('SELECT DATABASE() AS DB,@@server_uuid AS UUID,VERSION() AS VER,@@foreign_key_checks AS FK,@@unique_checks AS UQ')->fetch();
        reconciliationNeed(is_array($target)&&$target['DB']===$profile['schema']
            &&strtolower($target['UUID'])===$profile['server_uuid']&&$target['VER']==='8.0.40'
            &&(int)$target['FK']===1&&(int)$target['UQ']===1,'UC011_RECONCILIATION_PHYSICAL_TARGET_MISMATCH');
        $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        $db->exec("SET SESSION time_zone='+00:00'");
        $db->exec('SET SESSION innodb_lock_wait_timeout=15');
        $db->exec('SET SESSION max_execution_time=30000');
        $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $report['stage']='RUNNER';$started=true;
        $report['canonical_ledger_written']=RECONCILIATION_MODE==='APPLY'?null:false;
        $report['newly_registered']=RECONCILIATION_MODE==='APPLY'?null:0;
        reconciliationSave($report,$receipt);reconciliationSave($report,__DIR__.'/resultat-conciliacio.php');
        $runner=new \Prisma\Sif\Database\MigrationRunner(__DIR__.'/runtime/database');
        $result=$runner->reconcileCompletedHistoricalIdentity($db,$profile,$confirmation,$approval);
        $report=array_merge($report,$result);$report['stage']='COMPLETE';$code=0;
    }
}catch(Throwable $e){
    $report['status']='BLOCKED_OR_FAILED_REVIEW_REQUIRED';
    if($started&&RECONCILIATION_MODE==='APPLY'){$report['canonical_ledger_written']=null;$report['newly_registered']=null;}
    $message=$e->getMessage();
    $report['error']=['code'=>preg_match('/^[A-Z0-9_]{3,120}$/D',$message)===1?$message:'UC011_RECONCILIATION_RUNTIME_FAILURE',
        'exception'=>get_class($e),'fingerprint'=>substr(hash('sha256',$message),0,16)];
    if($e instanceof PDOException&&is_array($e->errorInfo)){
        $report['error']['sqlstate']=$e->errorInfo[0]??null;$report['error']['mysql_errno']=$e->errorInfo[1]??null;
    }
}finally{
    $report['updated_utc']=gmdate('c');
    if($receipt!==null){reconciliationSave($report,$receipt);reconciliationSave($report,__DIR__.'/resultat-conciliacio.php');}
    $db=null;if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
exit($code);
