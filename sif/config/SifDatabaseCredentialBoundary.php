<?php
declare(strict_types=1);

/**
 * Fail-closed selection of the actual physical MySQL database for each SIF
 * connection in non-test environments.
 *
 * Three different databases mean three independent credentials. The WEB
 * application's own WEB_DB_PASSWORD is a separate PHP-process configuration:
 * it is not read or inherited by this policy.
 */
final class SifDatabaseCredentialBoundary
{
    private const DATABASES = [
        'development' => [
            'db' => ['sif_dev'],
            'legacy_db' => ['web_dev'],
            'legacy_intranet_db' => ['intra_dev'],
        ],
        'preproduction' => [
            'db' => ['sif_pre'],
            'legacy_db' => ['web_pre'],
            'legacy_intranet_db' => ['intra_pre'],
        ],
        'production' => [
            'db' => ['factures'],
            // WEB production may transition from gestio to web only via
            // the separately approved data cutover.
            'legacy_db' => ['gestio', 'web'],
            'legacy_intranet_db' => ['intranet_prisma'],
        ],
    ];

    /** The configured DSN selects exactly one approved physical database.
     * An allowlist is a safety boundary, not a fallback or a choice of target.
     */
    public static function configuredDatabase(array $config, string $role): string
    {
        $environment = strtolower(trim((string) ($config['env'] ?? '')));
        $allowed = self::DATABASES[$environment][$role] ?? [];
        $dsn = trim((string) ($config[$role]['dsn'] ?? ''));
        if (!str_starts_with(strtolower($dsn), 'mysql:')
            || preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]*)(?=;|$)/i', substr($dsn, 6), $matches) !== 1
            || !in_array(trim($matches[1][0]), $allowed, true)) {
            throw new RuntimeException('SIF_DB_WRONG_ENVIRONMENT_' . strtoupper($role));
        }
        return trim($matches[1][0]);
    }

    /** For services that only receive a connection, use the loaded private runtime. */
    public static function runtimeDatabase(string $role): string
    {
        $prefix = match ($role) {
            'db' => 'SIF_DB', 'legacy_db' => 'SIF_LEGACY_DB',
            'legacy_intranet_db' => 'SIF_LEGACY_INTRANET_DB',
            default => throw new RuntimeException('SIF_DB_ROLE_UNKNOWN'),
        };
        return self::configuredDatabase([
            'env' => getenv('SIF_ENV'),
            $role => ['dsn' => getenv($prefix . '_DSN')],
        ], $role);
    }

    /** Internal route scope, never an environment flag or posted value.
     * Account sharing is authorized only in DEV with fiscal effects OFF.
     * This is not a proof of least privilege or an all-channel fence. */
    public static function sharedDevOwner(array $config):bool
    {
        return in_array($config['shared_dev_owner']??null,['UC006','FAC044','MANUAL_WORKSPACE','UC004','CUR010','COURSE_TERMS','FAC028'],true)
            && (($config['shared_dev_owner']??null)!=='COURSE_TERMS'||getenv('SIF_COURSE_TERMS_DEV')==='1')
            && ($config['env']??null)==='development' && getenv('SIF_ENV')==='development'
            && getenv('SIF_AEAT_ENABLED')==='0' && getenv('SIF_FISCAL_QR_ENABLED')==='0';
    }

    /** @param array<string,mixed> $config */
    public static function assertSafe(array $config): void
    {
        $environment = strtolower(trim((string) ($config['env'] ?? '')));
        if ($environment === 'local') {
            return;
        }
        if ($environment === 'test') {
            // TEST has a dedicated SIF DB and separate throwaway WEB/INTRA
            // fixtures. Never point automated tests at a DEV/PRE/PROD DB.
            $forbidden = [
                'sif_dev', 'sif_pre', 'factures',
                'web_dev', 'web_pre', 'gestio', 'web',
                'intra_dev', 'intra_pre', 'intranet_prisma',
                'gestio_dev',
            ];
            foreach (['db', 'legacy_db', 'legacy_intranet_db'] as $role) {
                $dsn = (string) ($config[$role]['dsn'] ?? '');
                if (preg_match('/^mysql:/i', $dsn) !== 1) {
                    continue;
                }
                preg_match_all('/(?:^|;)\\s*dbname\\s*=\\s*([^;]+)(?=;|$)/i', substr($dsn, 6), $matches);
                foreach (($matches[1] ?? []) as $databaseName) {
                    if (in_array(trim((string) $databaseName), $forbidden, true)) {
                        throw new RuntimeException('SIF_TEST_DATABASE_TARGET_NOT_ISOLATED');
                    }
                }
            }
            return;
        }
        if (!isset(self::DATABASES[$environment])) {
            throw new RuntimeException('SIF_DB_ENVIRONMENT_UNKNOWN');
        }

        $shared=self::sharedDevOwner($config);
        $seenPasswords = [];
        $seenUsers=[];
        foreach (array_keys(self::DATABASES[$environment]) as $role) {
            $connection = $config[$role] ?? [];
            if (!is_array($connection)) {
                throw new RuntimeException('SIF_DB_CREDENTIAL_CONFIGURATION_INVALID_' . strtoupper($role));
            }
            $dsn = trim((string) ($connection['dsn'] ?? ''));
            $user = trim((string) ($connection['user'] ?? ''));
            $password = $connection['password'] ?? null;
            $required = $role === 'db';
            $partiallyConfigured = $dsn !== '' || $user !== ''
                || (is_string($password) && $password !== '');
            if (!$required && !$partiallyConfigured) {
                // WEB/INTRA readers are optional for SIF-only commands.
                continue;
            }

            if ($dsn === '' || $user === '' || !is_string($password)
                || $password === '' || !str_starts_with(strtolower($dsn), 'mysql:')) {
                throw new RuntimeException('SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_' . strtoupper($role));
            }
            self::configuredDatabase($config, $role);
            // Never print, hash, return or include a password in any error.
            foreach ($seenPasswords as $earlier) {
                if (!$shared && hash_equals($earlier, $password)) {
                    throw new RuntimeException('SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES');
                }
            }
            $suffix=match($environment){'preproduction'=>'PRE','production'=>'PROD',default=>null};
            $requested=$environment==='development'?getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1'
                : $suffix!==null&&(getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
                    ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1');
            if(!$shared && $requested && in_array(strtolower($user),array_map('strtolower',$seenUsers),true))throw new RuntimeException('SIF_DB_USER_REUSED_ACROSS_DATABASES');
            $seenUsers[]=$user;
            $seenPasswords[] = $password;
        }
    }
}
