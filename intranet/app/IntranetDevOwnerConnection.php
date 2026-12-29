<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetRuntimeEnvironment.php';

/** Connection composition only for authorized CUR010/UC006 DEV owners.
 * No general writer, role, SQL or database supplied by HTTP. */
final class IntranetDevOwnerConnection
{
    private static function fail(): never
    { throw new RuntimeException('INTRA_DEV_OWNER_CONNECTION_INVALID',503); }

    public static function bundle(string $name):array
    {
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') self::fail();
        if ($name==='WEB') {
            $config=['dsn'=>getenv('SIF_LEGACY_DB_DSN'),'user'=>getenv('SIF_LEGACY_DB_USER'),'password'=>getenv('SIF_LEGACY_DB_PASSWORD')];
            $schema='web_dev';
        } elseif (in_array($name,['MOODLE','MOODLE_PREVIOUS'],true)) {
            require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
            $m=IntranetLegacyDatabaseConfig::read($name==='MOODLE'?'MOODLE':'MOODLE_OLD');
            $schema=$m['name'];
            if (preg_match('/^[A-Za-z0-9_]+$/D',$schema)!==1 || str_contains($m['host'],';')) self::fail();
            $config=['dsn'=>'mysql:host='.$m['host'].';port='.$m['port'].';dbname='.$schema.';charset=utf8mb4',
                'user'=>$m['user'],'password'=>$m['password']];
        } else self::fail();
        foreach ($config as $value)
            if (!is_string($value)||trim($value)===''||preg_match('/[\x00-\x1F\x7F]/',$value)!==0) self::fail();
        $config['dsn']=self::dsn($config['dsn'],$schema);
        return $config+['schema'=>$schema];
    }

    public static function dsn(string $dsn,string $schema):string
    {
        if (!str_starts_with($dsn,'mysql:') || preg_match('/[\x00-\x1F\x7F]/',$dsn)!==0) self::fail();
        $options=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            if ($part==='') continue;
            $pieces=explode('=',$part,2);
            if (count($pieces)!==2) self::fail();
            [$key,$value]=array_map('trim',$pieces);
            if (!in_array($key,['host','port','dbname','charset'],true)||$value===''||isset($options[$key])) self::fail();
            $options[$key]=$value;
        }
        $host=$options['host']??'';$port=$options['port']??'3306';
        if (($options['dbname']??null)!==$schema||$host===''||str_starts_with(strtolower($host),'p:')
            ||($options['charset']??'utf8mb4')!=='utf8mb4'||!ctype_digit($port)||(int)$port<1||(int)$port>65535) self::fail();
        return 'mysql:host='.$host.';port='.$port.';dbname='.$schema.';charset=utf8mb4';
    }

    /** The specialist executor receives the WEB session already opened by
     * UC006. Assert that exact central account and schema, not a dedicated
     * writer profile. This is connection identity, never writer accreditation. */
    public static function assertWebSession(PDO $db):void
    {
        $config=self::bundle('WEB');
        try {
            if ($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
                ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                ||$db->query('SELECT DATABASE()')->fetchColumn()!==$config['schema']
                ||$db->query("SELECT SUBSTRING_INDEX(CURRENT_USER(),'@',1)")->fetchColumn()!==$config['user']) self::fail();
        } catch (Throwable) {self::fail();}
    }

    public static function open(string $name): PDO
    {
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_AEAT_ENABLED')!=='0'
            || getenv('SIF_FISCAL_QR_ENABLED')!=='0'
            || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            || getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1') self::fail();
        $config=self::bundle($name);
        try {
            $db=new PDO($config['dsn'],$config['user'],$config['password'],[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
                PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
            if ($db->query('SELECT DATABASE()')->fetchColumn()!==$config['schema']) self::fail();
            $db->exec("SET time_zone='+00:00'");
            return $db;
        } catch (Throwable) { self::fail(); }
    }
}
