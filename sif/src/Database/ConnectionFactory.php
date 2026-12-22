<?php

namespace Prisma\Sif\Database;

final class ConnectionFactory
{
    public static function make(array $config): \PDO
    {
        return self::makeFromConfig($config['db'] ?? [], 'SIF DB');
    }

    public static function makeLegacy(array $config): \PDO
    {
        return self::makeFromConfig($config['legacy_db'] ?? [], 'Legacy DB');
    }

    public static function makeLegacyIntranet(array $config): \PDO
    {
        return self::makeFromConfig($config['legacy_intranet_db'] ?? [], 'Legacy intranet DB');
    }

    /**
     * Exceptional UC-019 writer account, distinct from the shared readonly
     * SIF_LEGACY_DB credentials. DEV only; privileges limited to WEB.VALID_DESC.
     */
    public static function makeUsocSecretaryWriter(array $config): \PDO
    {
        if (!in_array(($config['env'] ?? null), ['development', 'preproduction'], true)
            || getenv('SIF_UC019_SECRETARIA_DEV_ENABLED') !== '1') {
            throw new \RuntimeException('UC-019 secretary writer unavailable');
        }
        return self::makeFromConfig($config['uc019_secretary_web_write_db'] ?? [], 'UC-019 WEB writer');
    }

    /** FAC027 uses the existing UC006 dedicated academic WEB account.
     * Never fall back to the shared SIF legacy readonly identity. This
     * composition remains behind the consolidated UC012 endpoint NO-GO. */
    public static function makeFinalAcademicWriter(array $config): \PDO
    {
        if (($config['env'] ?? null)!=='development' || getenv('SIF_ENV')!=='development'
            || getenv('SIF_ENROLLMENT_CANCELLATION_WEB_DATABASE')!=='web_dev') {
            throw new \RuntimeException('FINAL academic writer unavailable');
        }
        $prefix='SIF_ENROLLMENT_CANCELLATION_WEB_';
        $dsn=(string)getenv($prefix.'DSN'); $user=(string)getenv($prefix.'USER');
        $password=(string)getenv($prefix.'PASSWORD');
        if(!str_starts_with($dsn,'mysql:')||$user===''||$password==='') throw new \RuntimeException('FINAL academic writer unavailable');
        $options=[];
        foreach(explode(';',substr($dsn,6)) as $part) {
            if(!str_contains($part,'=')) throw new \RuntimeException('Invalid academic DSN');
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if(!in_array($key,['host','port','dbname','charset'],true)||isset($options[$key])||$value==='') throw new \RuntimeException('Invalid academic DSN');
            $options[$key]=$value;
        }
        if(($options['dbname']??null)!=='web_dev'||($options['charset']??null)!=='utf8mb4'||empty($options['host']))
            throw new \RuntimeException('Invalid academic DB identity');
        foreach(['SIF_DB_USER','SIF_LEGACY_DB_USER','SIF_LEGACY_INTRANET_DB_USER'] as $other)
            if(strcasecmp($user,(string)getenv($other))===0) throw new \RuntimeException('Independent academic writer required');
        $db=self::makeFromConfig(['dsn'=>$dsn,'user'=>$user,'password'=>$password],'FINAL academic WEB');
        $db->setAttribute(\PDO::ATTR_EMULATE_PREPARES,false);
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new \RuntimeException('Invalid academic DB identity');
        $db->exec("SET time_zone='+00:00'");
        return $db;
    }

    private static function makeFromConfig(array $dbConfig, string $label): \PDO
    {
        $dsn = (string) ($dbConfig['dsn'] ?? '');
        if ($dsn === '') {
            throw new \RuntimeException("{$label} DSN not configured");
        }

        $db = new \PDO(
            $dsn,
            (string) ($dbConfig['user'] ?? ''),
            (string) ($dbConfig['password'] ?? ''),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $db->exec('SET NAMES utf8mb4');

        return $db;
    }
}
