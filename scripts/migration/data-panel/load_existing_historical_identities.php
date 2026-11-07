<?php
declare(strict_types=1);

// Private Comvive CLI entrypoint. It calls MigrationRunner; it owns no INSERT.
// The package builder replaces only the manifest digest placeholder below.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
umask(0077);
ini_set('display_errors','0');
const IDENTITY_DATA_MANIFEST_SHA='__IDENTITY_DATA_MANIFEST_SHA256__';
function identityDataNeed(bool $ok,string $code):void{if(!$ok)throw new RuntimeException($code);}
function identityDataFile(string $path,string $sha):string{
    identityDataNeed(is_file($path)&&!is_link($path),'IDENTITY_DATA_FILE_MISSING');
    $bytes=file_get_contents($path);
    identityDataNeed(is_string($bytes)&&hash_equals($sha,hash('sha256',$bytes)),'IDENTITY_DATA_FILE_CHANGED');
    return $bytes;
}
$report=['format'=>'PRISMA_UC011_EXISTING_IDENTITY_DATA_COMVIVE_V1','timestamp_utc'=>gmdate('c'),
 'status'=>'INIT','stage'=>'PACKAGE','inserted_rows'=>null,'data_committed'=>false,
 'canonical_ledger_written'=>false,'ddl_executed'=>0,'global_migration_complete'=>false];
$db=null;$lock=null;$started=false;$code=2;
try{
    identityDataNeed(PHP_VERSION_ID>=80400,'IDENTITY_DATA_PHP84_REQUIRED');
    identityDataNeed(!str_contains(str_replace('\\','/',__DIR__),'/public/'),'IDENTITY_DATA_PRIVATE_PATH_REQUIRED');
    identityDataNeed(is_writable(__DIR__)&&!is_link(__DIR__.'/identity-data.lock'),
        'IDENTITY_DATA_PRIVATE_RECEIPT_PATH_REQUIRED');
    $lock=fopen(__DIR__.'/identity-data.lock','c');
    identityDataNeed(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'IDENTITY_DATA_ALREADY_RUNNING');
    $manifest=json_decode(identityDataFile(__DIR__.'/manifest.json',IDENTITY_DATA_MANIFEST_SHA),true,64,JSON_THROW_ON_ERROR);
    identityDataNeed(($manifest['format']??null)==='PRISMA_UC011_IDENTITY_DATA_PACKAGE_V1'
        &&is_array($manifest['files']??null),'IDENTITY_DATA_MANIFEST_INVALID');
    foreach($manifest['files'] as $path=>$sha){
        identityDataNeed(is_string($path)&&preg_match('~^[a-zA-Z0-9_./-]+$~D',$path)===1
            &&!str_contains($path,'..')&&!str_starts_with($path,'/'),'IDENTITY_DATA_PATH_INVALID');
        identityDataFile(__DIR__.'/'.$path,$sha);
    }
    require __DIR__.'/runtime/src/autoload.php';
    $profile=json_decode(file_get_contents(__DIR__.'/profile.json'),true,32,JSON_THROW_ON_ERROR);
    $runner=new \Prisma\Sif\Database\MigrationRunner(__DIR__.'/runtime/database');
    // Syntax/class loading and a cross-language fingerprint check precede PDO.
    $method=new ReflectionMethod(\Prisma\Sif\Database\MigrationRunner::class,'historicalIdentityDataFingerprint');
    $fixture=[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'1',
        'UUID_FACTURA'=>'00000000-0000-4000-8000-000000000001','IDEMPOTENCY_KEY'=>'fixture-one'],
        ['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>2,
        'UUID_FACTURA'=>'00000000-0000-4000-8000-000000000002','IDEMPOTENCY_KEY'=>'fixture-two']];
    identityDataNeed($method->invoke(null,$fixture)==='2184697cb9987747caa4cabc593f1a71a493da17809e8e02f519b014a53a8765',
        'IDENTITY_DATA_FINGERPRINT_SELFTEST_FAILED');
    $report['pure_self_test_passed']=true;
    if(($argv[1]??null)==='--self-test'){
        $report['status']='SELF_TEST_ONLY_NO_SQL';$report['inserted_rows']=0;$code=0;
    }else{
        identityDataNeed(count($argv)===1,'IDENTITY_DATA_UNEXPECTED_ARGUMENTS');
        $report['stage']='CONNECTION';
        $configPath=dirname(__DIR__,2).'/config/sif.php';
        identityDataNeed(is_file($configPath)&&!is_link($configPath),'IDENTITY_DATA_PRIVATE_CONFIG_REQUIRED');
        $cfg=require $configPath;
        identityDataNeed(is_array($cfg)&&in_array($cfg['env']??null,['development','dev'],true),'IDENTITY_DATA_DEV_ENV_REQUIRED');
        $dsn=$cfg['db']['dsn']??null;$user=$cfg['db']['user']??$cfg['db']['username']??null;$password=$cfg['db']['password']??null;
        identityDataNeed(is_string($dsn)&&str_starts_with($dsn,'mysql:')
            &&preg_match('/(?:^|;)\s*dbname\s*=\s*sif_dev(?:;|$)/i',$dsn)===1
            &&is_string($user)&&$user!==''&&is_string($password),'IDENTITY_DATA_DEV_CONNECTION_REQUIRED');
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        // Qualify destination before changing even session settings.
        $target=$db->query('SELECT DATABASE() AS DB,@@server_uuid AS UUID,VERSION() AS VER,@@foreign_key_checks AS FK,@@unique_checks AS UQ')->fetch();
        identityDataNeed(is_array($target)&&$target['DB']===$profile['schema']
            &&strtolower($target['UUID'])===$profile['server_uuid']&&$target['VER']==='8.0.40'
            &&(int)$target['FK']===1&&(int)$target['UQ']===1,'IDENTITY_DATA_PHYSICAL_TARGET_MISMATCH');
        $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        $db->exec("SET SESSION time_zone='+00:00'");
        $db->exec('SET SESSION innodb_lock_wait_timeout=15');
        $db->exec('SET SESSION max_execution_time=30000');
        $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $report['stage']='RUNNER';$started=true;
        $result=$runner->backfillHistoricalIdentityData($db,$profile,'APPLY_EXISTING_HISTORICAL_IDENTITIES_DATA_ONLY');
        $report=array_merge($report,$result);$report['stage']='COMPLETE';$code=0;
    }
}catch(Throwable $e){
    $report['status']='BLOCKED_OR_FAILED_REVIEW_REQUIRED';
    // A connection failure during COMMIT or lock release may be ambiguous.
    // Never report zero writes when the runner has already been invoked.
    $report['data_committed']=$started?null:false;
    $report['inserted_rows']=$started?null:0;
    $message=$e->getMessage();
    $safe=preg_match('/^[A-Z0-9_]{3,100}$/D',$message)===1
        ||str_starts_with($message,'UC011 technical identity recovery blocked: ')
        ||str_starts_with($message,'MySQL trigger visibility ');
    $report['error']=['code'=>$safe?substr($message,0,260):'IDENTITY_DATA_RUNTIME_OR_DATABASE_FAILURE',
        'exception'=>get_class($e),'fingerprint'=>substr(hash('sha256',$message),0,16)];
    if($e instanceof PDOException&&is_array($e->errorInfo)){
        $report['error']['sqlstate']=$e->errorInfo[0]??null;$report['error']['mysql_errno']=$e->errorInfo[1]??null;
    }
}finally{
    // Keep an individual receipt as well as the operator-friendly latest name.
    $bytes="<?php http_response_code(404); exit; ?>\n".json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $receipt=__DIR__.'/resultat-identitats-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.php';
    $handle=fopen($receipt,'x');
    if(is_resource($handle)){
        $written=fwrite($handle,$bytes);fflush($handle);fclose($handle);chmod($receipt,0600);
        if($written===strlen($bytes)&&!is_link(__DIR__.'/resultat-identitats.php')){
            $temp=$receipt.'.latest';
            if(copy($receipt,$temp)){chmod($temp,0600);rename($temp,__DIR__.'/resultat-identitats.php');}
        }
    }
    $db=null;
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
exit($code);
