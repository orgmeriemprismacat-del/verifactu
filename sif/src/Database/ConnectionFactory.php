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
