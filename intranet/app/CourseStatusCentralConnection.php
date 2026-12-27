<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetRuntimeEnvironment.php';

/** CUR010 owner composition from the same private INI as all INTRA connections.
 * Never use a global SIF account or promote a read/UC006 account to a writer.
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

    private static function dsn(string $key,string $schema): string
    {
        $dsn=self::value($key);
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

    private static function settings(): array
    {
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') self::fail();
        $sif=['dsn'=>self::dsn('INTRA_COURSE_STATUS_SIF_DSN','sif_dev'),
            'user'=>self::value('INTRA_COURSE_STATUS_SIF_USER'),'password'=>self::value('INTRA_COURSE_STATUS_SIF_PASSWORD')];
        // Reuse the canonical WEB host/schema, never its reader credentials.
        $web=['dsn'=>self::dsn('SIF_LEGACY_DB_DSN','web_dev'),
            'user'=>self::value('INTRA_COURSE_STATUS_WEB_USER'),'password'=>self::value('INTRA_COURSE_STATUS_WEB_PASSWORD')];
        if (strcasecmp($sif['user'],$web['user'])===0 || hash_equals($sif['password'],$web['password'])) self::fail();
        // SIF-wide password stays at PAY; the existing non-secret comparison
        // username must be configured on INTRA to exclude the global owner.
        self::value('SIF_DB_USER');
        self::value('SIF_LEGACY_DB_USER'); self::value('SIF_LEGACY_DB_PASSWORD');
        foreach (['SIF_DB','SIF_LEGACY_DB','SIF_LEGACY_INTRANET_DB','SIF_LEGACY_HISTORY_DB',
            'INTRA_LEGACY_WEB_DB','WEB_DB','SIF_ENROLLMENT_CANCELLATION_WEB',
            'SIF_UC002_WEB_WRITER','SIF_CLAIM_WEB_WRITER','SIF_REDSYS_WEB_WRITER','SIF_UC047_WEB_WRITE',
            'SIF_TRANSITIONAL_CERTIFICATE_DEV','SIF_TRANSITIONAL_EQUAL_CHANGE_DEV','SIF_TRANSITIONAL_USOC_CHANGE_DEV',
            'SIF_TRANSITIONAL_INTRA_ALLOCATOR_DEV'] as $prefix) {
            $user=getenv($prefix.'_USER'); $password=getenv($prefix.'_PASSWORD');
            foreach ([$sif,$web] as $owner) {
                if ((is_string($user)&&$user!==''&&strcasecmp($owner['user'],$user)===0)
                    ||(is_string($password)&&$password!==''&&hash_equals($owner['password'],$password))) self::fail();
            }
        }
        return ['autoload'=>self::codePath(),'sif'=>$sif,'web'=>$web];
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
