<?php
declare(strict_types=1);

/**
 * Private Comvive cron, no arguments. Same source installed in WEB, PAY/SIF
 * and INTRANET scripts/. Uses only each portal's own existing runtime/connectors.
 * No HTTP interface, bank/AEAT/email calls, DML, DDL, migrations or flag changes.
 * Reports connection identity and zero-row table reads, not write privileges.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) > 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(2);
}
ini_set('display_errors','0');
ini_set('log_errors','0');
set_error_handler(static function (int $severity): never {
    throw new RuntimeException('PRODUCTION_DB_CHECK_WARNING');
});

final class ProductionDbConnectionsCheck
{
    private const SCHEMAS = ['web','gestio','factures','intranet_prisma'];
    private const VERSION = 'PROD_CONNECTIONS_20261231_V1';

    /** Fixed safe error codes only. No raw database/host/account/path data. */
    private static function code(Throwable $e): string
    {
        $message=$e->getMessage();
        if (preg_match('/^(?:WEB_DATABASE_CONFIGURATION_INVALID|PAY_WEB_DB_RUNTIME_[A-Z_]+|SIF_DB_[A-Z_]+|SIF_DATABASE_[A-Z_]+|INTRA_[A-Z_]+|PRODUCTION_DB_CHECK_[A-Z_]+)$/D',$message)===1
            && strlen($message)<=100) return $message;
        return 'CHECK_REJECTED';
    }

    private static function scalar(PDO|mysqli $db,string $sql): mixed
    {
        $result=$db->query($sql);
        if ($result===false) throw new RuntimeException('PRODUCTION_DB_CHECK_SELECT_FAILED');
        if ($result instanceof PDOStatement) {
            try {return $result->fetchColumn();}
            finally {$result->closeCursor();}
        }
        try {return $result->fetch_row()[0]??null;}
        finally {$result->free();}
    }

    /** Use the portal configuration and real read-only session; only fixed
     * SQL and schema/table names from this script can reach the connection. */
    private static function probe(callable $settings,callable $open,array $tables): array
    {
        $result=['ok'=>false,'connection_verified'=>false,'stage'=>'CONFIG','schema'=>null,'actual_schema'=>null,
            'server_schema_sha256'=>null,'tables'=>[]];
        $db=null;
        try {
            $expected=$settings();
            if (!is_string($expected)||!in_array($expected,self::SCHEMAS,true))
                throw new RuntimeException('PRODUCTION_DB_CHECK_TARGET_INVALID');
            $result['schema']=$expected;
            $result['stage']='CONNECT';
            $db=$open();
            if (!$db instanceof PDO && !$db instanceof mysqli) throw new RuntimeException('PRODUCTION_DB_CHECK_CONNECTION_INVALID');
            $result['stage']='IDENTITY';
            $actual=self::scalar($db,'SELECT DATABASE()');
            $result['actual_schema']=in_array($actual,self::SCHEMAS,true)?$actual:'OTHER_OR_UNSELECTED';
            if ($actual!==$expected) throw new RuntimeException('PRODUCTION_DB_CHECK_SCHEMA_MISMATCH');
            $result['stage']='READ_ONLY';
            if ($db instanceof PDO) {
                if ($db->inTransaction() || $db->exec('START TRANSACTION READ ONLY')===false)
                    throw new RuntimeException('PRODUCTION_DB_CHECK_READ_ONLY_FAILED');
            } elseif (!$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) {
                throw new RuntimeException('PRODUCTION_DB_CHECK_READ_ONLY_FAILED');
            }
            $result['connection_verified']=true;
            // Compare physical server+schema across portals without publishing
            // server UUID, host, user, credentials or application data.
            try {
                $uuid=self::scalar($db,'SELECT @@server_uuid');
                if (is_string($uuid)&&preg_match('/^[a-f0-9-]{36}$/iD',$uuid)===1)
                    $result['server_schema_sha256']=hash('sha256',strtolower($uuid)."\0".$expected);
            } catch (Throwable) { /* MySQL variant: identity comparison stays unverified. */ }
            $result['stage']='TABLE_READS';
            foreach ($tables as $table) {
                if (preg_match('/^[a-zA-Z0-9_]+$/D',$table)!==1) throw new LogicException('Invalid fixed table');
                try {
                    // MySQL must resolve the table and read privilege; no rows
                    // are fetched, scanned, returned or included in the report.
                    $q=$db->query('SELECT 1 FROM `'.$table.'` LIMIT 0');
                    if ($q===false) throw new RuntimeException('PRODUCTION_DB_CHECK_SELECT_FAILED');
                    if ($q instanceof PDOStatement) $q->closeCursor(); else $q->free();
                    $result['tables'][$table]='READ_OK';
                } catch (Throwable) {
                    $result['tables'][$table]='READ_BLOCKED_OR_MISSING';
                }
            }
            $result['ok']=!in_array('READ_BLOCKED_OR_MISSING',$result['tables'],true);
            $result['stage']=$result['ok']?'PASS':'TABLE_READS';
        } catch (Throwable $e) {
            $result['error_code']=self::code($e);
            if ($e instanceof mysqli_sql_exception && $e->getCode()>0) $result['mysql_errno']=(int)$e->getCode();
        } finally {
            // No COMMIT. Rollback/connection closure is session-local.
            if ($db instanceof PDO) {
                try {if ($db->inTransaction()) $db->rollBack();} catch (Throwable) {}
            } elseif ($db instanceof mysqli) {
                try {$db->rollback();} catch (Throwable) {}
                try {$db->close();} catch (Throwable) {}
            }
        }
        return $result;
    }

    private static function mysqliFromWeb(array $config): mysqli
    {
        $db=mysqli_init();
        if (!$db || !$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,5))
            throw new RuntimeException('PRODUCTION_DB_CHECK_CONNECTION_INVALID');
        try {
            if (!$db->real_connect($config['host'],$config['user'],$config['password'],$config['name'],$config['port'])
                || !$db->set_charset('utf8mb4'))
                throw new RuntimeException('PRODUCTION_DB_CHECK_CONNECTION_INVALID');
            return $db;
        } catch (Throwable $e) {
            try {$db->close();} catch (Throwable) {}
            throw $e;
        }
    }

    private static function requireProd(): void
    {
        if (getenv('SIF_ENV')!=='production') throw new RuntimeException('PRODUCTION_DB_CHECK_ENVIRONMENT_DENIED');
    }

    private static function sameTarget(array $first,array $second): ?bool
    {
        if (!($first['connection_verified']??false)||!($second['connection_verified']??false)) return null;
        if ($first['schema']!==$second['schema']) return false;
        if (!is_string($first['server_schema_sha256'])||!is_string($second['server_schema_sha256'])) return null;
        return hash_equals($first['server_schema_sha256'],$second['server_schema_sha256']);
    }

    private static function sourceHashes(string $root,array $paths): array
    {
        $hashes=[];
        foreach ($paths as $path) {
            $file=$root.'/'.$path;
            $hashes[$path]=is_file($file)?hash_file('sha256',$file):null;
        }
        return $hashes;
    }

    public static function run(string $root): array
    {
        $report=['diagnostic_version'=>self::VERSION,'checked_at_utc'=>gmdate('Y-m-d\TH:i:s\Z'),
            'portal'=>null,'expected_environment'=>'production','environment'=>null,'mode'=>'READ_ONLY','ok'=>false,
            'connections'=>[],'source_sha256'=>[],'flags_changed'=>false,'migrations_executed'=>false];
        try {
            if (realpath($root)!==$root||!is_dir($root.'/public')||!is_dir($root.'/private')
                ||realpath($root.'/public')!==$root.'/public'||realpath($root.'/private')!==$root.'/private'
                ||realpath(__DIR__)!==$root.'/scripts')
                throw new RuntimeException('PRODUCTION_DB_CHECK_LAYOUT_INVALID');
            $markers=[
                'PAY_SIF'=>is_file($root.'/config/sif.php')&&is_file($root.'/src/autoload.php'),
                'WEB'=>is_file($root.'/app/PrismaWebLayout.php')&&is_file($root.'/app/inc/WebDatabaseConfig.php'),
                'INTRANET'=>is_file($root.'/app/IntranetRuntimeEnvironment.php')&&is_file($root.'/app/ConnexioWeb.php'),
            ];
            $matches=array_keys(array_filter($markers));
            if(count($matches)!==1)throw new RuntimeException('PRODUCTION_DB_CHECK_LAYOUT_AMBIGUOUS');
            $report['portal']=$matches[0];
            $webTables=['inscripcions','params'];
            $intraTables=['usuaris','apartats'];
            if ($matches[0]==='WEB') {
                require_once $root.'/app/PrismaWebLayout.php';
                require_once $root.'/app/inc/WebDatabaseConfig.php';
                self::requireProd();$report['environment']='production';
                $report['source_sha256']=self::sourceHashes($root,[
                    'app/inc/WebRuntimeSecrets.php','app/inc/WebDatabaseConfig.php','app/inc/TransitionalLegacyWriterGuard.php']);
                $config=null;
                $report['connections']['WEB']=self::probe(
                    static function()use(&$config){$config=WebDatabaseConfig::read();return $config['name'];},
                    static function()use(&$config){return self::mysqliFromWeb($config);},$webTables
                );
            } elseif ($matches[0]==='PAY_SIF') {
                require_once $root.'/src/autoload.php';
                $config=require $root.'/config/sif.php';
                self::requireProd();$report['environment']='production';
                if(($config['env']??null)!=='production')throw new RuntimeException('PRODUCTION_DB_CHECK_ENVIRONMENT_DENIED');
                require_once $root.'/config/SifDatabaseCredentialBoundary.php';
                $report['source_sha256']=self::sourceHashes($root,[
                    'config/SifDatabaseCredentialBoundary.php','src/Database/ConnectionFactory.php','src/Http/PayCheckoutWebDatabaseEnvironment.php']);
                foreach ([
                    'SIF'=>['db','make',['factura','payment_transaction','fiscal_queue']],
                    'WEB_READER'=>['legacy_db','makeLegacy',$webTables],
                    'INTRANET_READER'=>['legacy_intranet_db','makeLegacyIntranet',$intraTables],
                ] as $label=>[$role,$method,$tables]) {
                    $report['connections'][$label]=self::probe(
                        static fn()=>SifDatabaseCredentialBoundary::configuredDatabase($config,$role),
                        static fn()=>\Prisma\Sif\Database\ConnectionFactory::$method($config),$tables
                    );
                }
                $checkoutConfig=null;
                $report['connections']['CHECKOUT_WEB']=self::probe(
                    static function()use($root,&$checkoutConfig,&$report){
                        $configured=trim((string)getenv('SIF_PAY_WEB_ROOT'));
                        $checkout=$configured===''?false:realpath($configured);
                        $public=realpath($root.'/public');
                        if ($checkout===false||$checkout===$root||$checkout===$public||str_starts_with($checkout.'/',$public.'/')
                            ||!is_file($checkout.'/inc/WebDatabaseConfig.php')
                            ||realpath($checkout.'/inc/WebDatabaseConfig.php')!==$checkout.'/inc/WebDatabaseConfig.php')
                            throw new RuntimeException('PRODUCTION_DB_CHECK_CHECKOUT_LAYOUT_INVALID');
                        $report['checkout_source_sha256']=self::sourceHashes($checkout,[
                            'inc/WebDatabaseConfig.php','inc/WebRuntimeSecrets.php','inc/TransitionalLegacyWriterGuard.php']);
                        \Prisma\Sif\Http\PayCheckoutWebDatabaseEnvironment::apply();
                        require_once $checkout.'/inc/WebDatabaseConfig.php';
                        $checkoutConfig=WebDatabaseConfig::read();return $checkoutConfig['name'];
                    },static function()use(&$checkoutConfig){return self::mysqliFromWeb($checkoutConfig);},$webTables
                );
                $report['commercial_same_target']=self::sameTarget($report['connections']['WEB_READER'],$report['connections']['CHECKOUT_WEB']);
            } else {
                require_once $root.'/app/IntranetRuntimeEnvironment.php';
                IntranetRuntimeEnvironment::load();self::requireProd();$report['environment']='production';
                require_once $root.'/app/IntranetIdentityEnvironment.php';
                $digest=IntranetIdentityEnvironment::sourceDigest();
                $pin=getenv('SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256');
                $report['identity_pin']=['deployed_source_sha256'=>$digest,'matches_configured'=>is_string($pin)&&hash_equals($digest,$pin),
                    'gate_enabled'=>getenv('SIF_INTRANET_PREPARED_IDENTITY_ENABLED')==='1'];
                $report['source_sha256']=self::sourceHashes($root,[
                    'app/IntranetIdentityEnvironment.php','app/IntranetLegacyDatabaseConfig.php','app/TransitionalLegacyWriterGuard.php']);
                if ($report['identity_pin']['gate_enabled']) {
                    foreach ([
                        'WEB_READER'=>['SIF_LEGACY_DB','ConnexioWeb',$webTables],
                        'INTRANET_READER'=>['SIF_LEGACY_INTRANET_DB','ConnexioIntranet',$intraTables],
                        'GESTIO_HISTORY_READER'=>['SIF_LEGACY_HISTORY_DB','ConnexioGestio',['factures']],
                    ] as $label=>[$prefix,$class,$tables]) {
                        $report['connections'][$label]=self::probe(
                            static fn()=>IntranetIdentityEnvironment::configuration($prefix)['database'],
                            static function()use($root,$class){
                                require_once $root.'/app/'.$class.'.php';
                                $reader=new $class();$reader->connectarBD();return $reader->connexio;
                            },$tables
                        );
                    }
                } else {
                    foreach (['WEB_READER','INTRANET_READER','GESTIO_HISTORY_READER'] as $label)
                        $report['connections'][$label]=['ok'=>false,'connection_verified'=>false,'stage'=>'IDENTITY_GATE_OFF'];
                }
                require_once $root.'/app/IntranetLegacyDatabaseConfig.php';
                require_once $root.'/app/LegacyConnexioWeb.php';
                $report['connections']['WEB_LEGACY']=self::probe(
                    static fn()=>IntranetLegacyDatabaseConfig::read('WEB')['name'],
                    static function(){ $writer=new LegacyConnexioWeb();$writer->connectarBD();return $writer->connexio; },$webTables
                );
                $report['commercial_same_target']=self::sameTarget($report['connections']['WEB_READER'],$report['connections']['WEB_LEGACY']);
            }
            $report['ok']=$report['connections']!==[] &&
                !in_array(false,array_column($report['connections'],'ok'),true)
                && (!array_key_exists('commercial_same_target',$report)||$report['commercial_same_target']===true);
        } catch (Throwable $e) {
            $report['error_code']=self::code($e);
        }
        return $report;
    }

    public static function save(string $root,string $json): bool
    {
        $private=$root.'/private';$dir=$private.'/logs';$target=$dir.'/production-db-connections-last.json';
        $temp=null;
        try {
            if (realpath($private)!==$private||is_link($private))return false;
            if (!is_dir($dir)&&!mkdir($dir,0700)&&!is_dir($dir))return false;
            if (realpath($dir)!==$dir||is_link($dir)||is_link($target))return false;
            $temp=$dir.'/.production-db-connections-'.bin2hex(random_bytes(8));
            $handle=fopen($temp,'x');
            if ($handle===false)return false;
            try {
                if(!chmod($temp,0600)||fwrite($handle,$json)!==strlen($json)||!fflush($handle))return false;
            } finally {fclose($handle);}
            return rename($temp,$target);
        } catch (Throwable) {return false;}
        finally {if ($temp!==null&&is_file($temp)) {try {unlink($temp);} catch (Throwable) {}}}
    }
}

// Direct private cron invocation only. Including the class in an offline
// regression test does not run or save a production report.
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) {
    $root=dirname(__DIR__);
    $report=ProductionDbConnectionsCheck::run($root);
    $json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    // Report on stdout as well, but never include private paths or credentials.
    $saved=ProductionDbConnectionsCheck::save($root,$json);
    echo $json;
    exit($report['ok']&&$saved?0:1);
}
