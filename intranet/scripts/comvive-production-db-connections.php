<?php
declare(strict_types=1);

/**
 * Private Comvive cron, no arguments. Portal is fixed by the distributed file,
 * never inferred from neighboring files. Uses only its own runtime/connectors.
 * Keep bootstrap syntax PHP 7.1-compatible to report obsolete cron PHP versions.
 * No HTTP interface, bank/AEAT/email calls, DML, DDL, migrations or flag changes.
 * Reports connection identity and zero-row table reads, not write privileges.
 */
// HTTP requests must never run the check or write a report.
if (PHP_SAPI !== 'cli') {
    if (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['REMOTE_ADDR'])
        || isset($_SERVER['SERVER_PROTOCOL'])) {
        http_response_code(404);
        exit(2);
    }
}

final class ProductionDbConnectionsCheck
{
    private const SCHEMAS = ['web','gestio','factures','intranet_prisma'];
    private const VERSION = 'PROD_CONNECTIONS_20261231_V2';
    public const PORTAL = 'INTRANET';

    /** Fixed safe error codes only. No raw database/host/account/path data. */
    private static function code(Throwable $e): string
    {
        $message=$e->getMessage();
        if (preg_match('/^(?:WEB_DATABASE_CONFIGURATION_INVALID|PAY_WEB_DB_RUNTIME_[A-Z_]+|SIF_DB_[A-Z_]+|SIF_DATABASE_[A-Z_]+|INTRA_[A-Z_]+|PRODUCTION_DB_CHECK_[A-Z_]+)$/D',$message)===1
            && strlen($message)<=100) return $message;
        return 'CHECK_REJECTED';
    }

    private static function scalar($db,string $sql)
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
            } catch (Throwable $ignored) { /* MySQL variant: identity comparison stays unverified. */ }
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
                } catch (Throwable $ignored) {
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
                try {if ($db->inTransaction()) $db->rollBack();} catch (Throwable $ignored) {}
            } elseif ($db instanceof mysqli) {
                try {$db->rollback();} catch (Throwable $ignored) {}
                try {$db->close();} catch (Throwable $ignored) {}
            }
        }
        return $result;
    }

    private static function mysqliFromWeb(array $config)
    {
        if (!extension_loaded('mysqli')) throw new RuntimeException('PRODUCTION_DB_CHECK_MYSQLI_UNAVAILABLE');
        $db=mysqli_init();
        if (!$db || !$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,5))
            throw new RuntimeException('PRODUCTION_DB_CHECK_CONNECTION_INVALID');
        try {
            if (!$db->real_connect($config['host'],$config['user'],$config['password'],$config['name'],$config['port'])
                || !$db->set_charset('utf8mb4'))
                throw new RuntimeException('PRODUCTION_DB_CHECK_CONNECTION_INVALID');
            return $db;
        } catch (Throwable $e) {
            try {$db->close();} catch (Throwable $ignored) {}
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

    public static function baseReport(string $root): array
    {
        $required=[
            'WEB'=>['app/PrismaWebLayout.php','app/inc/WebRuntimeSecrets.php',
                'app/inc/WebDatabaseConfig.php','app/inc/TransitionalLegacyWriterGuard.php'],
            'PAY_SIF'=>['config/sif.php','config/load-runtime-secrets.php','config/SifDatabaseCredentialBoundary.php',
                'src/autoload.php','src/Service/FiscalRuntimeFlags.php','src/Database/ConnectionFactory.php',
                'src/Http/PayCheckoutWebDatabaseEnvironment.php'],
            'INTRANET'=>['app/IntranetRuntimeEnvironment.php','app/IntranetIdentityEnvironment.php',
                'app/InvoiceReadDatabaseConnection.php','app/IntranetMysqliConnection.php','app/ConnexioWeb.php',
                'app/ConnexioIntranet.php','app/ConnexioGestio.php','app/IntranetRbacAuthorization.php',
                'app/inc/comprovarSessio.php','app/IntranetLegacyDatabaseConfig.php','app/LegacyConnexioWeb.php'],
        ];
        $files=[];
        foreach ($required[self::PORTAL] as $path) {
            $file=$root.'/'.$path;
            $files[$path]=is_file($file)&&is_readable($file)&&realpath($file)===$file;
        }
        $layout=[
            'root_canonical'=>realpath($root)===$root,
            'scripts_canonical'=>realpath(__DIR__)===$root.'/scripts',
            'public_canonical'=>is_dir($root.'/public')&&realpath($root.'/public')===$root.'/public',
            'private_canonical'=>is_dir($root.'/private')&&realpath($root.'/private')===$root.'/private',
            'default_runtime_ini_present'=>is_file($root.'/private/config/runtime-secrets.ini'),
            'default_runtime_ini_readable'=>is_readable($root.'/private/config/runtime-secrets.ini'),
            'logs_present'=>is_dir($root.'/private/logs'),
            'logs_writable'=>is_dir($root.'/private/logs')&&is_writable($root.'/private/logs'),
            'private_writable'=>is_writable($root.'/private'),
        ];
        return ['diagnostic_version'=>self::VERSION,'checked_at_utc'=>gmdate('Y-m-d\TH:i:s\Z'),
            'portal'=>self::PORTAL,'expected_environment'=>'production','environment'=>null,
            'mode'=>'READ_ONLY','ok'=>false,'stage'=>'BOOTSTRAP','connections'=>[],'source_sha256'=>[],
            'flags_changed'=>false,'migrations_executed'=>false,'php_version'=>PHP_VERSION,'sapi'=>PHP_SAPI,
            'script_sha256'=>hash_file('sha256',__FILE__),
            'extensions'=>['mysqli'=>extension_loaded('mysqli'),'pdo_mysql'=>extension_loaded('pdo_mysql')],
            'layout'=>$layout,'required_files'=>$files,'report_written_to'=>'NONE'];
    }

    public static function run(string $root): array
    {
        $report=self::baseReport($root);
        try {
            if (PHP_SAPI!=='cli') throw new RuntimeException('PRODUCTION_DB_CHECK_CLI_REQUIRED');
            if (version_compare(PHP_VERSION,'8.2.0','<')) throw new RuntimeException('PRODUCTION_DB_CHECK_PHP_VERSION_TOO_OLD');
            foreach (['root_canonical','scripts_canonical','public_canonical','private_canonical'] as $key) {
                if (!$report['layout'][$key]) throw new RuntimeException('PRODUCTION_DB_CHECK_LAYOUT_INVALID');
            }
            if (in_array(false,$report['required_files'],true))
                throw new RuntimeException('PRODUCTION_DB_CHECK_DEPLOYMENT_FILES_MISSING');
            $report['stage']='RUNTIME';
            $webTables=['inscripcions','params'];
            $intraTables=['usuaris','apartats'];
            if (self::PORTAL==='WEB') {
                require_once $root.'/app/PrismaWebLayout.php';
                require_once $root.'/app/inc/WebDatabaseConfig.php';
                $report['environment']=in_array(getenv('SIF_ENV'),['production','preproduction','development','test','local'],true)?getenv('SIF_ENV'):null;
                self::requireProd();
                $report['stage']='CONNECTIONS';
                $report['source_sha256']=self::sourceHashes($root,[
                    'app/inc/WebRuntimeSecrets.php','app/inc/WebDatabaseConfig.php','app/inc/TransitionalLegacyWriterGuard.php']);
                $config=null;
                $report['connections']['WEB']=self::probe(
                    static function()use(&$config){$config=WebDatabaseConfig::read();return $config['name'];},
                    static function()use(&$config){return self::mysqliFromWeb($config);},$webTables
                );
            } elseif (self::PORTAL==='PAY_SIF') {
                require_once $root.'/src/autoload.php';
                $config=require $root.'/config/sif.php';
                $report['environment']=in_array(getenv('SIF_ENV'),['production','preproduction','development','test','local'],true)?getenv('SIF_ENV'):null;
                self::requireProd();
                $report['stage']='CONNECTIONS';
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
                        static function()use($config,$role){return SifDatabaseCredentialBoundary::configuredDatabase($config,$role);},
                        static function()use($config,$method){if (!extension_loaded('pdo_mysql')) throw new RuntimeException('PRODUCTION_DB_CHECK_PDO_MYSQL_UNAVAILABLE');return \Prisma\Sif\Database\ConnectionFactory::$method($config);},$tables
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
                IntranetRuntimeEnvironment::load();$report['environment']=in_array(getenv('SIF_ENV'),['production','preproduction','development','test','local'],true)?getenv('SIF_ENV'):null;
                self::requireProd();
                $report['stage']='CONNECTIONS';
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
                            static function()use($prefix){return IntranetIdentityEnvironment::configuration($prefix)['database'];},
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
                    static function(){return IntranetLegacyDatabaseConfig::read('WEB')['name'];},
                    static function(){ $writer=new LegacyConnexioWeb();$writer->connectarBD();return $writer->connexio; },$webTables
                );
                $report['commercial_same_target']=self::sameTarget($report['connections']['WEB_READER'],$report['connections']['WEB_LEGACY']);
            }
            $report['stage']='COMPLETE';
            $report['ok']=$report['connections']!==[] &&
                !in_array(false,array_column($report['connections'],'ok'),true)
                && (!array_key_exists('commercial_same_target',$report)||$report['commercial_same_target']===true);
        } catch (Throwable $e) {
            $report['error_code']=self::code($e);
        }
        return $report;
    }

    private static function saveAt(string $dir,array $report,string $location): bool
    {
        $target=$dir.'/production-db-connections-last.json';
        $temp=null;
        try {
            if (!is_dir($dir)||realpath($dir)!==$dir||is_link($dir)||is_link($target)||!is_writable($dir))return false;
            $report['report_written_to']=$location;
            $json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
            if (!is_string($json)) return false;
            $json.="\n";
            $temp=$dir.'/.production-db-connections-'.bin2hex(random_bytes(8));
            $handle=@fopen($temp,'x');
            if ($handle===false)return false;
            try {
                if(!@chmod($temp,0600)||@fwrite($handle,$json)!==strlen($json)||!@fflush($handle))return false;
            } finally {fclose($handle);}
            return @rename($temp,$target);
        } catch (Throwable $ignored) {return false;}
        finally {if ($temp!==null&&is_file($temp)) {try {@unlink($temp);} catch (Throwable $ignored) {}}}
    }

    public static function save(string $root,array $report): string
    {
        $private=$root.'/private';$dir=$private.'/logs';
        if (!is_dir($private)||realpath($private)!==$private||is_link($private)) return 'NONE';
        try {if (!is_dir($dir)) @mkdir($dir,0700);} catch (Throwable $ignored) {}
        if (self::saveAt($dir,$report,'PRIVATE_LOGS')) return 'PRIVATE_LOGS';
        if (self::saveAt($private,$report,'PRIVATE_ROOT')) return 'PRIVATE_ROOT';
        return 'NONE';
    }

    public static function emit(string $root,array $report): int
    {
        $report['report_written_to']=self::save($root,$report);
        echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
        return $report['ok']&&$report['report_written_to']!=='NONE'?0:1;
    }
}

// CLI-only application probe; if a scheduler uses an older PHP or non-HTTP
// CGI interpreter, emit bootstrap evidence but do not load credentials/connect.
// When included by a CLI wrapper the cron still runs; tests opt out explicitly.
if (!defined('PRISMA_PRODUCTION_DB_CHECK_TEST_IMPORT')) {
    if (PHP_SAPI!=='cli' && PHP_SAPI!=='cgi-fcgi' && PHP_SAPI!=='cgi') exit(2);
    ini_set('display_errors','0');
    ini_set('log_errors','0');
    $root=dirname(__DIR__);
    $base=ProductionDbConnectionsCheck::baseReport($root);
    $reported=false;
    $bufferLevel=ob_get_level();
    ob_start();
    // Includes may contain fatal errors or legacy exit calls. Produce a safe
    // bootstrap report even then; discard any incidental application output.
    register_shutdown_function(static function()use($root,$base,&$reported,$bufferLevel){
        if ($reported) return;
        while (ob_get_level()>$bufferLevel) ob_end_clean();
        $base['error_code']='PRODUCTION_DB_CHECK_BOOTSTRAP_ABORTED';
        ProductionDbConnectionsCheck::emit($root,$base);
    });
    set_error_handler(static function (int $severity) {
        if (!(error_reporting()&$severity)) return true;
        throw new RuntimeException('PRODUCTION_DB_CHECK_WARNING');
    });
    $report=ProductionDbConnectionsCheck::run($root);
    while (ob_get_level()>$bufferLevel) ob_end_clean();
    $reported=true;
    exit(ProductionDbConnectionsCheck::emit($root,$report));
}
