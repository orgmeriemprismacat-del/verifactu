<?php
declare(strict_types=1);
// Only the authenticated, inactive DEV panel calls these observations.
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\FiscalRuntimeFlags;

function lotCheckError(Throwable $error): string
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
function lotCheckDsn(array $bundle,array $expected,string $schema): string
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

function lotCheckRead(PDO $db,string $schema): void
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

function lotDevConnectionCheck(array $c,array $server,array $formSession=[]): array
{
    $result=array_fill_keys(['sif_dev','web_dev','gestio_dev'],['read'=>'NO_VERIFICAT']);
    $result['web_dev']['policy']='NO_VERIFICAT';
    if(($c['scope']??null)!=='DEV'||($c['environment']??null)!=='development'||
        !empty($c['permit'])||($server['REQUEST_METHOD']??'')!=='GET'||
        getenv('SIF_ENV')!=='development')return $result;
    $authenticated=($c['form_readonly']??false)===true
        ? (function_exists('lotDevFormAuthorized')&&lotDevFormAuthorized($c,$server,$formSession,time()))
        : lotAccess($c,$server,false);
    if(!$authenticated)return $result;
    try{
        $root=realpath($c['config']['sif_root']);
        if(!$root||$root!==realpath(dirname(__DIR__,3))||
            !is_readable($root.'/src/autoload.php')||!is_readable($root.'/config/sif.php'))
            throw new DomainException('CONFIG_MISMATCH');
        require_once $root.'/src/autoload.php';
        $cfg=(static function(string $root): array{return require $root.'/config/sif.php';})($root);
        if(($cfg['env']??null)!=='development'||FiscalRuntimeFlags::aeatEnabled()||
            FiscalRuntimeFlags::qrEnabled()||getenv('SIF_AEAT_PRODUCTION_ENABLED')==='1')return $result;
        \SifDatabaseCredentialBoundary::assertSafe($cfg);
    }catch(Throwable $e){
        foreach($result as &$status)$status['read']=lotCheckError($e);
        unset($status);
        return $result;
    }
    foreach($result as $schema=>&$status){
        try{
            if($schema==='sif_dev'){
                // Validate the same target before the existing canonical connection.
                lotCheckDsn($cfg['db'],$cfg['db'],$schema);
                $db=ConnectionFactory::make($cfg);
            }else{
                $expected=$schema==='web_dev'?$cfg['legacy_db']:[
                    'dsn'=>(string)getenv('SIF_LEGACY_HISTORY_DB_DSN'),
                    'user'=>(string)getenv('SIF_LEGACY_HISTORY_DB_USER'),
                    'password'=>(string)getenv('SIF_LEGACY_HISTORY_DB_PASSWORD'),
                ];
                $bundle=$c['config'][$schema]??[];
                $dsn=lotCheckDsn($bundle,$expected,$schema);
                // The DEV migrator already uses these configured credentials.
                // This new isolated session is read-only and never returned to a caller.
                $db=new PDO($dsn,$bundle['user'],$bundle['password'],[
                    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_PERSISTENT=>false,
                    PDO::ATTR_EMULATE_PREPARES=>false,
                    PDO::ATTR_TIMEOUT=>3,
                    PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,
                ]);
            }
            lotCheckRead($db,$schema);
            $status['read']='LECTURA_OK';
        }catch(Throwable $e){$status['read']=lotCheckError($e);}
        finally{unset($db);}
        // This is a separate application policy observation, never waived by
        // a successful read and never used to open a migration writer.
        if($schema==='web_dev'&&$status['read']==='LECTURA_OK'){
            try{
                $policy=ConnectionFactory::makeLegacy($cfg);
                lotCheckRead($policy,'web_dev');
                $status['policy']='CONTROL_OK';
            }catch(Throwable $e){$status['policy']=lotCheckError($e);}
            finally{unset($policy);}
        }
    }
    unset($status);
    return $result;
}

