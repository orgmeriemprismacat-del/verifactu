<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\SoapTransport;

/**
 * Pure, fail-closed Comvive dispatch policy. Comvive passes NO arguments.
 * Only the trusted private runtime selects the target/environment, never
 * a web parameter, a caller-supplied DS_ORDER or a filename suffix.
 *
 * It does not send anything. The canonical run-aeat-worker.php repeats all
 * environment, release, SOAP and fiscal preflight checks before any attempt.
 */
final class AeatComviveEnvironmentPolicy
{
    private const ENVIRONMENTS = [
        'development' => [
            'aeat_mode' => 'test',
            'flag' => 'SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED',
            'target' => '--send-test',
            'database' => 'sif_dev',
            'delegation' => 'DEV_WRAPPER',
        ],
        'test' => [
            'aeat_mode' => 'test',
            'flag' => 'SIF_POSTPAYMENT_AEAT_TEST_TEST_ENABLED',
            'target' => '--send-test',
            'database' => 'sif_test',
            'delegation' => 'CANONICAL',
        ],
        'preproduction' => [
            'aeat_mode' => 'test',
            'flag' => 'SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED',
            'target' => '--send-test',
            'database' => 'sif_pre',
            'delegation' => 'CANONICAL',
        ],
        'production' => [
            'aeat_mode' => 'production',
            'flag' => 'SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED',
            'target' => '--send-production',
            'database' => 'factures',
            'delegation' => 'CANONICAL',
        ],
    ];

    /**
     * @return array{
     *   environment:string,mode:string,flag:string,target:string,
     *   delegation:string,enabled:bool
     * }
     */
    public static function resolve(array $config, array $runtime): array
    {
        $runtimeEnv = $runtime['SIF_ENV'] ?? null;
        $configuredEnv = $config['env'] ?? null;
        if (!is_string($runtimeEnv) || !is_string($configuredEnv)
            || $runtimeEnv !== $configuredEnv
            || !array_key_exists($runtimeEnv, self::ENVIRONMENTS)
        ) {
            throw new \UnexpectedValueException('AEAT_COMVIVE_ENVIRONMENT_MISMATCH');
        }

        $policy = self::ENVIRONMENTS[$runtimeEnv];
        $aeat = $config['aeat'] ?? null;
        if (!is_array($aeat) || ($aeat['mode'] ?? null) !== $policy['aeat_mode']) {
            throw new \UnexpectedValueException('AEAT_COMVIVE_MODE_MISMATCH');
        }
        $expectedEndpoint = $policy['aeat_mode'] === 'production'
            ? SoapTransport::PRODUCTION_ENDPOINT : SoapTransport::TEST_ENDPOINT;
        if (!is_string($aeat['endpoint'] ?? null)
            || !hash_equals($expectedEndpoint, $aeat['endpoint'])
        ) {
            throw new \UnexpectedValueException('AEAT_COMVIVE_ENDPOINT_MISMATCH');
        }

        // Explicit environment-specific authorization. A deployment / INI
        // copied from another environment does not inherit its send flag.
        $flag = $policy['flag'];
        $enabled = ($runtime[$flag] ?? null) === '1';

        // TEST/ PRE /PROD must provide an explicit DSN and database scope:
        // config/sif.php supports local/test fixture defaults which are
        // useful for offline tests, but must NEVER arm a real Comvive send.
        if ($runtimeEnv !== 'development' && $enabled) {
            $dbConfig = $config['db'] ?? [];
            $dsn = $dbConfig['dsn'] ?? null;
            $explicitDsn = $runtime['SIF_DB_DSN'] ?? null;
            $dbUser = $runtime['SIF_DB_USER'] ?? null;
            $dbPassword = $runtime['SIF_DB_PASSWORD'] ?? null;
            if (!is_string($dsn) || !is_string($explicitDsn)
                || $dsn === '' || !hash_equals($dsn, $explicitDsn)
                || !is_string($dbUser) || trim($dbUser) === ''
                || !is_string($dbPassword) || $dbPassword === ''
                || ($dbConfig['user'] ?? null) !== $dbUser
                || ($dbConfig['password'] ?? null) !== $dbPassword
                || !self::isExpectedMySqlSchema($dsn, $policy['database'])
            ) {
                throw new \UnexpectedValueException('AEAT_COMVIVE_DATABASE_SCOPE_NOT_AUTHORIZED');
            }
        }

        // A cron flag is NOT a production release approval. The launcher
        // enforces a separate production enable flag and the caller additionally
        // verifies AeatReleaseGate. The canonical worker verifies it AGAIN.
        if ($runtimeEnv === 'production' && $enabled
            && (($runtime['SIF_AEAT_PRODUCTION_ENABLED'] ?? null) !== '1'
                || ($aeat['production_enabled'] ?? null) !== true)
        ) {
            throw new \UnexpectedValueException('AEAT_COMVIVE_PRODUCTION_NOT_RELEASED');
        }

        return [
            'environment' => $runtimeEnv,
            'mode' => $policy['aeat_mode'],
            'flag' => $flag,
            'target' => $policy['target'],
            'delegation' => $policy['delegation'],
            'enabled' => $enabled,
        ];
    }

    /** Strict MySQL DSN database membership; never a substring of a hostname. */
    private static function isExpectedMySqlSchema(string $dsn, string $name): bool
    {
        if (!str_starts_with($dsn, 'mysql:')) {
            return false;
        }
        $parts = explode(';', substr($dsn, strlen('mysql:')));
        $matches = [];
        foreach ($parts as $part) {
            $pos = strpos($part, '=');
            if ($pos === false) continue;
            $key = strtolower(trim(substr($part, 0, $pos)));
            if ($key === 'dbname') {
                $matches[] = trim(substr($part, $pos + 1));
            }
        }
        return count($matches) === 1 && hash_equals($name, $matches[0]);
    }
}
