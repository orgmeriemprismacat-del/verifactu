<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;

/** Additional environment fence for promoted private cron entrypoints. */
final class TransitionalCronEnvironment
{
    private const SCHEMAS = [
        'development' => ['sif_dev', 'web_dev'],
        'preproduction' => ['sif_pre', 'web_pre'],
        'production' => ['factures', 'gestio'],
    ];

    public static function environment(array $config): string
    {
        $env = $config['env'] ?? null;
        if (!is_string($env) || !isset(self::SCHEMAS[$env]) || getenv('SIF_ENV') !== $env) {
            throw new \RuntimeException('CRON_ENVIRONMENT_MISMATCH');
        }
        return $env;
    }

    /** New non-DEV execution is restricted to the explicitly selected transitional mode. */
    public static function assertTransitional(array $config): void
    {
        if (getenv('SIF_AEAT_ENABLED') !== '0' || getenv('SIF_FISCAL_QR_ENABLED') !== '0'
            || ($config['aeat']['send_enabled'] ?? null) !== false
            || ($config['documents']['fiscal_qr_enabled'] ?? null) !== false) {
            throw new \RuntimeException('CRON_TRANSITIONAL_FLAGS_REQUIRED');
        }
    }

    /** Read-only identity probe, before worker setup, claim or network transport. */
    public static function assertDatabases(array $config, bool $withWeb = false): void
    {
        $env = self::environment($config);
        [$sif, $web] = self::SCHEMAS[$env];
        self::assertSchema(ConnectionFactory::make($config), $sif);
        if ($withWeb) {
            self::assertSchema(ConnectionFactory::makeLegacy($config), $web);
        }
    }

    private static function assertSchema(\PDO $db, string $expected): void
    {
        $stmt = $db->query('SELECT DATABASE()');
        if (!$stmt instanceof \PDOStatement || $stmt->fetchColumn() !== $expected) {
            throw new \RuntimeException('CRON_DATABASE_MISMATCH');
        }
    }
}
