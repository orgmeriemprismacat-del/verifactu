<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * A deliberately narrow DEV-only preflight for the UC-004/UC-069 HTTP
 * preview/confirm API. It is not fiscal approval, user authentication or a
 * release switch for PRE/PROD; the existing HMAC/role/fiscal evidence checks
 * still run after this gate.
 */
final class Uc069DevHttpGate
{
    public static function permits(array $server, string $environment, string $databaseDsn, string $flag): bool
    {
        return $flag === '1'
            && $environment === 'development'
            && self::isExactDevDsn($databaseDsn)
            && ($server['HTTP_HOST'] ?? null) === 'pay-dev.prisma.cat'
            && in_array(strtolower((string) ($server['HTTPS'] ?? '')), ['on', '1'], true)
            && ($server['REQUEST_METHOD'] ?? null) === 'POST'
            && (($server['CONTENT_TYPE'] ?? null) === 'application/json'
                || str_starts_with((string) ($server['CONTENT_TYPE'] ?? ''), 'application/json;'));
    }
    private static function isExactDevDsn(string $dsn): bool
    {
        if (!str_starts_with($dsn, 'mysql:')) {
            return false;
        }
        $count = 0;
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if (str_starts_with(strtolower(trim($part)), 'dbname=')) {
                ++$count;
                if ($count > 1 || trim($part) !== 'dbname=sif_dev') {
                    return false;
                }
            }
        }
        return $count === 1;
    }
}
