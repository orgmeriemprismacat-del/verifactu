<?php
declare(strict_types=1);
// Only the authenticated, inactive DEV panel calls these observations.
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransitionalWebGrantBoundary;
use Prisma\Sif\Service\ManualLinkedRuntime;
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
        'DEV_SCOPE'=>'DEV_SCOPE',
        'WEB_CATALOG'=>'WEB_CATALOG',
        'WEB_CATALOG_COLLISION'=>'WEB_CATALOG_COLLISION',
        'WEB_IDENTITY'=>'WEB_IDENTITY',
        'WEB_PROBE_TIMEOUT'=>'WEB_PROBE_TIMEOUT',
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
require_once dirname(__DIR__).'/incremental-dev/panell/web-scope.php';

function lotCheckDsn(array $bundle,array $expected,string $schema): string
{
    return DevMigrationWebScope::dsn($bundle,$expected,$schema);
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

/**
 * Explain a rejection on the already verified, isolated WEB read session.
 * The application factory remains authoritative. Never expose grant strings,
 * account names, server version, SQL text or raw PDO exception messages.
 * Returning a diagnostic code does not qualify the account.
 */
function lotWebGrantDetail(PDO $db): string
{
    try{
        $query=$db->query('SHOW GRANTS FOR CURRENT_USER()');
        if($query===false)return 'GRANTS_NO_VERIFICATS';
        $grants=$query->fetchAll(PDO::FETCH_COLUMN);
        $query->closeCursor();
    }catch(Throwable $e){return 'GRANTS_NO_VERIFICATS · '.lotCheckError($e);}
    try{
        $query=$db->query('SELECT @@GLOBAL.partial_revokes');
        if($query===false)return 'PARTIAL_REVOKES_NO_VERIFICAT';
        $mode=$query->fetchColumn();
        $query->closeCursor();
        // Keep the same strict interpretation as the existing PAY boundary.
        // An unknown variable is not proof of a safe schema-wide grant.
        if(!in_array($mode,[0,'0',1,'1'],true))return 'PARTIAL_REVOKES_NO_VERIFICAT';
    }catch(PDOException $e){
        if((int)($e->errorInfo[1]??0)===1193)return 'PARTIAL_REVOKES_NO_DISPONIBLE (1193)';
        return 'PARTIAL_REVOKES_NO_VERIFICAT · '.lotCheckError($e);
    }catch(Throwable){return 'PARTIAL_REVOKES_NO_VERIFICAT';}
    try{
        TransitionalWebGrantBoundary::assertGrants($grants,'web_dev','reader',in_array($mode,[1,'1'],true));
        // Even if this independent observation passes, the live factory rejected.
        return 'GRANTS_CONFORMES_EN_SESSIO_LECTURA · REBUIG_PAY_PENDENT';
    }catch(DomainException $e){
        return match($e->getMessage()){
            'Unknown grant profile'=>'PERFIL_O_GRANTS_NO_VERIFICATS',
            'Unexpanded or unsafe grant'=>'ROL_O_GRANT_NO_ADMES',
            'Database wildcard or cross-database grant'=>'ESQUEMA_AMBIGU_O_MULTIBD',
            'Cross-database grant'=>'PERMIS_FORA_WEB_DEV',
            'Unexpected privilege','Unexpected writable table','Unexpected writable column'=>'PRIVILEGIS_NO_ADMESOS_PEL_PERFIL_SELECT',
            'Schema reader grant missing'=>'FALTA_SELECT_GLOBAL_WEB_DEV',
            default=>'GRANTS_NO_VERIFICATS',
        };
    }catch(Throwable){return 'GRANTS_NO_VERIFICATS';}
}

/** Same read-only connection, independent PAY policy verdict. */
function lotWebPolicyStatus(PDO $read,array $cfg): string
{
    try{
        $policy=ConnectionFactory::makeLegacy($cfg);
        lotCheckRead($policy,'web_dev');
        return ManualLinkedRuntime::fenceRequested()?'CONTROL_OK':'CONTROL_NO_APLICAT';
    }catch(Throwable $e){
        $code=lotCheckError($e);
        if($code==='WEB_GRANT_BOUNDARY')return $code.' · '.lotWebGrantDetail($read);
        return $code;
    }finally{unset($policy);}
}

function lotDevConnectionCheck(array $c,array $server,array $formSession=[]): array
{
    $result=array_fill_keys(['sif_dev','web_dev','gestio_dev'],['read'=>'NO_VERIFICAT']);
    $result['web_dev']['policy']='NO_VERIFICAT';
    $result['web_dev']['migration']=['status'=>'NO_VERIFICAT','checked'=>0,'total'=>0,'ok'=>0,'failed'=>[]];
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
            }elseif($schema==='web_dev'){
                $db=DevMigrationWebScope::open($cfg,$c['config']['web_dev']??[]);
            }else{
                $expected=[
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
            // Only after verified read-only session, inspect the independent
            // application policy. No factory rejection can downgrade read
            // success or qualify an application writer.
            if($schema==='web_dev'){
                try{
                    // Separate fresh PDO used exclusively for EXPLAIN; no migration
                    // engine, GET_LOCK, transaction, DML or private run state here.
                    $probe=DevMigrationWebScope::open($cfg,$c['config']['web_dev']??[]);
                    $map=json_decode(file_get_contents(dirname(__DIR__).'/incremental-dev/panell/mapa.json'),true,64,JSON_THROW_ON_ERROR);
                    $status['migration']=DevMigrationWebScope::probe($probe,$map);
                }catch(Throwable $e){$status['migration']['status']=lotCheckError($e);}
                finally{unset($probe);}
                try{$status['policy']=lotWebPolicyStatus($db,$cfg);}
                catch(Throwable $e){$status['policy']=lotCheckError($e);}
            }
        }catch(Throwable $e){$status['read']=lotCheckError($e);}
        finally{unset($db);}
    }
    unset($status);
    return $result;
}



