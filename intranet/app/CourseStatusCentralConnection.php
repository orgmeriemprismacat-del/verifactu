<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetRuntimeEnvironment.php';

/** CUR010 owner composition from the same private INI as all INTRA connections.
 * DEV may use the existing shared hosting account; the guarded owner alone writes.
 * PAY's DB bundle is read privately without importing its environment or flags.
 * The configured SIF code root is deployment-owned, not selected by HTTP.
 */
final class CourseStatusCentralConnection
{
    private static function fail(): never
    { throw new RuntimeException('CUR010_CENTRAL_OWNER_CONFIGURATION_INVALID',503); }

    private static function value(string $key): string
    {
        $value=getenv($key);
        if (!is_string($value) || trim($value)==='' || preg_match('/[\x00-\x1F\x7F]/',$value)!==0) self::fail();
        return $value;
    }

    private static function dsn(string $dsn,string $schema): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/',$dsn)!==0) self::fail();
        if (!str_starts_with($dsn,'mysql:')) self::fail();
        $options=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            if ($part==='') continue;
            $pieces=explode('=',$part,2);
            if (count($pieces)!==2) self::fail();
            [$name,$value]=array_map('trim',$pieces);
            if (!in_array($name,['host','port','dbname','charset'],true) || $value==='' || isset($options[$name])) self::fail();
            $options[$name]=$value;
        }
        $host=$options['host']??'';
        $port=$options['port']??'3306';
        if (($options['dbname']??null)!==$schema || $host==='' || str_starts_with(strtolower($host),'p:')
            || ($options['charset']??'utf8mb4')!=='utf8mb4'
            || !ctype_digit($port) || (int)$port<1 || (int)$port>65535) self::fail();
        return 'mysql:host='.$host.';port='.$port.';dbname='.$schema.';charset=utf8mb4';
    }

    private static function codePath(): string
    {
        $root=rtrim(self::value('INTRA_COURSE_STATUS_SIF_ROOT'),'/');
        $doc=$_SERVER['DOCUMENT_ROOT']??null;
        clearstatcache(true);
        $docRoot=is_string($doc)&&$doc!==''?realpath($doc):false;
        $appRoot=realpath(dirname(__DIR__).'/public');
        $payPublic=realpath($root.'/public');
        $path=$root.'/src/autoload.php';
        if (!str_starts_with($root,'/') || realpath($root)!==$root || realpath($path)!==$path
            || $docRoot===false || $appRoot===false || $payPublic===false || !is_dir($payPublic) || !is_readable($path) || !is_file($path) || is_link($path)) self::fail();
        foreach ([$docRoot,$appRoot,$payPublic] as $public) {
            if ($path===$public || str_starts_with($path,rtrim($public,'/').'/')) self::fail();
        }
        // A canonical PAY source tree, not an arbitrary private factory.
        if (!is_file($root.'/src/Service/ManualLinkedRuntime.php')
            || !is_file($root.'/src/Repository/EditionCancellationManifestRepository.php')) self::fail();
        return $path;
    }

    /** Read only the existing PAY-DEV DB bundle, never execute its loader:
     * that loader exports fiscal/payment/mail flags into the current process.
     * Flat deployment is canonical; the existing nested layout is supported
     * only when there is exactly one private runtime file.
     */
    private static function payDatabase(string $autoload): array
    {
        $root=dirname($autoload,2);
        $candidates=[$root.'/private/config/runtime-secrets.ini',dirname($root).'/private/config/runtime-secrets.ini'];
        $existing=array_values(array_filter($candidates,static fn(string $p):bool=>is_file($p)||is_link($p)));
        if (count($existing)!==1) self::fail();
        $path=$existing[0];
        $real=realpath($path);
        if ($real!==$path || !is_readable($path) || !is_file($path) || is_link($path)) self::fail();
        foreach ([$root.'/public',dirname(__DIR__).'/public',$_SERVER['DOCUMENT_ROOT']??''] as $candidate) {
            $public=realpath($candidate);
            if ($public===false || $real===$public || str_starts_with($real,rtrim($public,'/').'/')) self::fail();
        }
        $contents=@file_get_contents($real,false,null,0,65537);
        if (!is_string($contents) || strlen($contents)>65536 || str_contains($contents,"\0")) self::fail();
        // Same raw, non-interpolating INI semantics as PAY. Reject duplicate
        // keys or section syntax instead of accepting PHP's last-key-wins.
        $seen=[];
        foreach (preg_split('/\r\n|\n|\r/',$contents) as $line) {
            $line=trim($line);
            if ($line==='' || str_starts_with($line,';') || str_starts_with($line,'#')) continue;
            if (preg_match('/^([A-Z][A-Z0-9_]*)\s*=/D',$line,$m)!==1 || isset($seen[$m[1]])) self::fail();
            $seen[$m[1]]=true;
        }
        $values=@parse_ini_string($contents,false,INI_SCANNER_RAW);
        if (!is_array($values) || array_diff_key($seen,$values)!==[] || array_diff_key($values,$seen)!==[]
            || ($values['SIF_ENV']??null)!=='development') self::fail();
        $db=[];
        foreach (['DSN','USER','PASSWORD'] as $key) {
            $value=$values['SIF_DB_'.$key]??null;
            if (!is_string($value)||trim($value)===''||preg_match('/[\x00-\x1F\x7F]/',$value)!==0) self::fail();
            $db[strtolower($key)]=$value;
        }
        $db['dsn']=self::dsn($db['dsn'],'sif_dev');
        return $db;
    }

    private static function settings(): array
    {
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') self::fail();
        $autoload=self::codePath();
        // Canonical central WEB bundle; no fallback to obsolete CUR010
        // credentials. Its read endpoints keep their read-only SQL guards.
        $web=['dsn'=>self::dsn(self::value('SIF_LEGACY_DB_DSN'),'web_dev'),
            'user'=>self::value('SIF_LEGACY_DB_USER'),'password'=>self::value('SIF_LEGACY_DB_PASSWORD')];
        return ['autoload'=>$autoload,'sif'=>self::payDatabase($autoload),'web'=>$web];
    }

    /** Readiness never includes PHP from PAY, opens PDO or runs a writer. */
    public static function configured(): bool
    {
        try { self::settings(); return true; }
        catch (Throwable) { return false; }
    }

    private static function open(array $config,string $schema): PDO
    {
        try {
            $db=new PDO($config['dsn'],$config['user'],$config['password'],[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
                PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
            if ($db->query('SELECT DATABASE()')->fetchColumn()!==$schema) self::fail();
            $db->exec("SET time_zone='+00:00'");
            return $db;
        } catch (Throwable) { throw new RuntimeException('CUR010_CENTRAL_OWNER_CONNECTION_UNAVAILABLE',503); }
    }

    /** Only after CourseStatusRuntime::dispatch has reauthorized the actor. */
    public static function build(Usuari $operator): CourseStatusRuntime
    {
        // Direct internal calls also fail closed before creating any PDO.
        require_once __DIR__.'/CourseStatusExecutionBridge.php';
        if (!CourseStatusExecutionBridge::configured()) throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        IntranetCourseStateCommand::assertCanEdit($operator);
        $settings=self::settings();
        require_once $settings['autoload'];
        require_once __DIR__.'/CourseStatusPrivateFactory.php';
        return CourseStatusPrivateFactory::build($operator,self::open($settings['sif'],'sif_dev'),self::open($settings['web'],'web_dev'));
    }
}
