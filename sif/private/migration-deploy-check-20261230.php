<?php
declare(strict_types=1);
// Unique private, manual PHP CLI diagnostic. Never load local.php or a migration engine.
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\FiscalRuntimeFlags;
if(PHP_SAPI!=='cli'||($argc??0)!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)exit(1);
ini_set('display_errors','0');
umask(0077);

function deployNormalized(string $source):string{return rtrim(str_replace("\r\n","\n",$source),"\r\n");}
function deployPublicFile(string $file,string $expected):string{
    if(!is_file($file))return 'MISSING';
    if(!is_readable($file))return 'UNREADABLE';
    $source=file_get_contents($file);
    if($source===false)return 'UNREADABLE';
    return hash_equals($expected,hash('sha256',deployNormalized($source)))?'CURRENT_2929':'DIFFERENT';
}
function deployLocalFile(string $file,string $expected):array{
    if(!is_file($file)||!is_readable($file))return ['status'=>'MISSING_OR_UNREADABLE'];
    $source=file_get_contents($file);
    if($source===false)return ['status'=>'UNREADABLE'];
    try{token_get_all($source,TOKEN_PARSE);}catch(Throwable){return ['status'=>'SYNTAX_ERROR'];}
    $source=deployNormalized($source);
    // Compare the known template after removing the literal operator key.
    // Never return the key, the private file contents, or their original digest.
    $keyStatus='NOT_RECOGNIZED';
    $normalized=preg_replace_callback(
        '~^[ \t]*\$clauDelPanell[ \t]*=[ \t]*([\x27\x22])([A-Za-z0-9_-]{0,64})\1[ \t]*;[ \t]*$~m',
        static function(array $m)use(&$keyStatus):string{
            $keyStatus=$m[2]===''?'EMPTY':(strlen($m[2])>=24?'LITERAL_CONFIGURED':'TOO_SHORT');
            return '$clauDelPanell = '.chr(39).chr(39).';';
        },$source,1);
    $mode=preg_match("~['\x22]form_readonly['\x22]\\s*=>\\s*true\\b~",$source)===1;
    return ['status'=>is_string($normalized)&&hash_equals($expected,hash('sha256',$normalized))
        ?'CURRENT_2929_EXCEPT_KEY':($mode?'FORM_MARKER_PRESENT_CUSTOMIZED':'FORM_MODE_NOT_FOUND'),'literal_key'=>$keyStatus];
}

function deployCheckError(Throwable $error): string
{
    $reason=match($error->getMessage()){
        'Transitional database privilege boundary not verified'=>'WEB_GRANT_BOUNDARY',
        'Cross-channel fence not qualified; retry original operation'=>'FENCE_NOT_QUALIFIED',
        'CONFIG_MISMATCH'=>'CONFIG_MISMATCH',
        'DSN_INVALID'=>'DSN_INVALID',
        'WRONG_SCHEMA'=>'WRONG_SCHEMA',
        'READ_ONLY_FAILED'=>'READ_ONLY_FAILED',
        default=>'NO_VERIFICAT',
    };
    if($error instanceof PDOException){
        $errno=$error->errorInfo[1]??null;
        if(is_int($errno)&&$errno>0&&$errno<65536){
            $reason=match($errno){
                1044,1045,1142,1143,1227,1370=>'ACCESS_DENIED',
                1049=>'UNKNOWN_DATABASE',
                1146=>'TABLE_NOT_FOUND',
                2002,2003,2005,2006,2013,2026=>'TRANSPORT_OR_TLS',
                default=>'MYSQL_ERROR',
            };
            $reason.=' ('.$errno.')';
        }
    }
    return $reason;
}

/** Never reconstruct a target, accept an alternate credential, or reuse a writer session. */
function deployCheckDsn(array $bundle,array $expected,string $schema): string
{
    foreach(['dsn','user','password'] as $key){
        if(!is_string($bundle[$key]??null)||$bundle[$key]===''||
            !is_string($expected[$key]??null)||!hash_equals($expected[$key],$bundle[$key])){
            throw new DomainException('CONFIG_MISMATCH');
        }
    }
    if(!empty($bundle['options']))throw new DomainException('CONFIG_MISMATCH');
    $dsn=$bundle['dsn'];
    if(!str_starts_with($dsn,'mysql:'))throw new DomainException('DSN_INVALID');
    $parts=[];
    foreach(explode(';',substr($dsn,6)) as $part){
        if($part==='')continue;
        if(!str_contains($part,'='))throw new DomainException('DSN_INVALID');
        [$key,$value]=array_map('trim',explode('=',$part,2));
        if(!in_array($key,['host','port','dbname','charset'],true)||isset($parts[$key])||
            $value===''||preg_match('/[\x00-\x1f\x7f]/',$value))throw new DomainException('DSN_INVALID');
        $parts[$key]=$value;
    }
    $port=$parts['port']??'3306';
    if(($parts['dbname']??null)!==$schema||empty($parts['host'])||
        str_starts_with(strtolower($parts['host']),'p:')||
        ($parts['charset']??'utf8mb4')!=='utf8mb4'||
        !ctype_digit($port)||(int)$port<1||(int)$port>65535)throw new DomainException('DSN_INVALID');
    return $dsn;
}

function deployCheckRead(PDO $db,string $schema): void
{
    if($db->exec('SET SESSION TRANSACTION READ ONLY')===false)
        throw new DomainException('READ_ONLY_FAILED');
    try{$readOnly=$db->query('SELECT @@session.transaction_read_only')->fetchColumn();}
    catch(PDOException $e){
        if((int)($e->errorInfo[1]??0)!==1193)throw $e;
        $readOnly=$db->query('SELECT @@session.tx_read_only')->fetchColumn();
    }
    if(!in_array($readOnly,[1,'1'],true))throw new DomainException('READ_ONLY_FAILED');
    if($db->query('SELECT DATABASE()')->fetchColumn()!==$schema)throw new DomainException('WRONG_SCHEMA');
    // Only constants are selected, not names, credentials or other business values.
    $sql=match($schema){
        'sif_dev'=>'SELECT 1 FROM factura LIMIT 1',
        'web_dev'=>'SELECT 1 FROM inscripcions LIMIT 1',
        'gestio_dev'=>'SELECT 1 FROM factures LIMIT 1',
        default=>throw new DomainException('WRONG_SCHEMA'),
    };
    $db->query($sql)->closeCursor();
}


$base=dirname(__DIR__);
$expected=[
    'public/migracio.php'=>'78e83e1df64812512ed1d0182bcba44f910dfb0b2bf35e7552014f861b3feafb',
    'private/migration/lots/form-readonly.php'=>'2992cb65f110bf6cafda3f97e4508b1ab1980d1f0c030969811ab77ff83e726a',
    'private/migration/lots/connection-check.php'=>'4bf1947c9084c1827c09683222ce254d882686f109b725b09f7395fe03f54e58',
];
$report=['build'=>'MIG-DEPLOY-20261230-01','utc'=>gmdate('c'),'files'=>[],
    'local'=>deployLocalFile($base.'/private/migration/lots/local.php','4d739a1323aeeff5da72f48847cce180677e97f85d8afb15417402438d44f80d'),
    'example_uploaded'=>is_file($base.'/private/migration/lots/local.dev-readonly.example.php'),
    'runtime'=>'NOT_VERIFIED','db'=>array_fill_keys(['sif_dev','web_dev','gestio_dev'],['read'=>'NO_VERIFICAT'])];
$report['db']['web_dev']['policy']='NO_VERIFICAT';
foreach($expected as $file=>$digest)$report['files'][$file]=deployPublicFile($base.'/'.$file,$digest);
try{
    if(is_readable($base.'/src/autoload.php')&&is_readable($base.'/config/sif.php')){
        require_once $base.'/src/autoload.php';
        $cfg=(static function(string $root):array{return require $root.'/config/sif.php';})($base);
        if(getenv('SIF_ENV')==='development'&&($cfg['env']??null)==='development'&&
            !FiscalRuntimeFlags::aeatEnabled()&&!FiscalRuntimeFlags::qrEnabled()&&
            getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1'){
            \SifDatabaseCredentialBoundary::assertSafe($cfg);
            $report['runtime']='DEV_TRANSITIONAL';
            $report['runtime_operator_hash']=(string)getenv('SIF_MIGRATION_PANEL_PASSWORD_HASH')!==''?'CONFIGURED':'NOT_CONFIGURED';
            $bundles=['sif_dev'=>$cfg['db']??[],'web_dev'=>$cfg['legacy_db']??[],
                'gestio_dev'=>['dsn'=>(string)getenv('SIF_LEGACY_HISTORY_DB_DSN'),
                    'user'=>(string)getenv('SIF_LEGACY_HISTORY_DB_USER'),'password'=>(string)getenv('SIF_LEGACY_HISTORY_DB_PASSWORD')]];
            foreach($bundles as $schema=>$bundle){
                try{
                    $dsn=deployCheckDsn($bundle,$bundle,$schema);
                    if($schema==='sif_dev')$db=ConnectionFactory::make($cfg);
                    else $db=new PDO($dsn,$bundle['user'],$bundle['password'],[
                        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
                        PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
                    deployCheckRead($db,$schema);
                    $report['db'][$schema]['read']='LECTURA_OK';
                }catch(Throwable $e){$report['db'][$schema]['read']=deployCheckError($e);}
                finally{unset($db);}
                if($schema==='web_dev'&&$report['db'][$schema]['read']==='LECTURA_OK'){
                    // Separate observation, never qualify or waive a writer's grant boundary.
                    try{
                        $policy=ConnectionFactory::makeLegacy($cfg);
                        deployCheckRead($policy,'web_dev');
                        $report['db'][$schema]['policy']='CONTROL_OK';
                    }catch(Throwable $e){$report['db'][$schema]['policy']=deployCheckError($e);}
                    finally{unset($policy);}
                }
            }
        }else $report['runtime']='NOT_DEV_TRANSITIONAL';
    }
}catch(Throwable $e){$report['runtime']='CONFIG_OR_BOOTSTRAP_FAILED';$report['runtime_detail']=deployCheckError($e);}
$json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
$path=__DIR__.'/migration-deploy-check-20261230.json';
$tmp=tempnam(__DIR__,'migration-check-');
if(!$tmp)exit(2);
if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path)){@unlink($tmp);exit(2);}
echo $json;
