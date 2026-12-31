<?php
declare(strict_types=1);

/** Environment preparation for the existing read-only identity connections. */
final class IntranetIdentityEnvironment
{
    private const SOURCES = [
        'IntranetIdentityEnvironment.php', 'InvoiceReadDatabaseConnection.php',
        'IntranetMysqliConnection.php',
        'ConnexioWeb.php', 'ConnexioIntranet.php', 'ConnexioGestio.php',
        'IntranetRuntimeEnvironment.php',
        'IntranetRbacAuthorization.php',
        'inc/comprovarSessio.php',
    ];

    /** Public source identity only; computing it never approves or enables a channel. */
    public static function sourceDigest(): string
    {
        $context = hash_init('sha256');
        foreach (self::SOURCES as $path) {
            $digest = @hash_file('sha256', __DIR__ . '/' . $path);
            if (!is_string($digest)) throw new RuntimeException('Dependència d’identitat absent', 503);
            hash_update($context, $path . "\0" . $digest . "\n");
        }
        return hash_final($context);
    }

    public static function assertPrepared(): void
    {
        if (!in_array(getenv('SIF_ENV'), ['preproduction', 'production'], true)
            || getenv('SIF_INTRANET_PREPARED_IDENTITY_ENABLED') !== '1') {
            throw new RuntimeException('Canal d’identitat d’aquest entorn no habilitat', 503);
        }
        $approved = getenv('SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256');
        if (!is_string($approved) || preg_match('/^[a-f0-9]{64}$/D', $approved) !== 1
            || !hash_equals($approved, self::sourceDigest())) {
            throw new RuntimeException('Versions de connexió d’identitat no aprovades', 503);
        }
        foreach ([
            'inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
            'LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
            'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
        ] as $path => $variable) {
            $pin = getenv($variable);
            $bytes = @file_get_contents(__DIR__ . '/' . $path);
            if (!is_string($pin) || preg_match('/^[a-f0-9]{40}$/D', $pin) !== 1
                || !is_string($bytes)
                || !hash_equals($pin, sha1('blob ' . strlen($bytes) . "\0" . $bytes))) {
                throw new RuntimeException('Frontera de sessió no aprovada', 503);
            }
        }
        // Validate both destinations before either connection or identity query.
        $web = self::settings('SIF_LEGACY_DB');
        $intranet = self::settings('SIF_LEGACY_INTRANET_DB');
        if (hash_equals($web['password'], $intranet['password'])) {
            throw new RuntimeException('Credencials d’identitat no separades', 503);
        }
    }

    /** Internal connection settings; never expose these in an HTTP/preflight response. */
    public static function configuration(string $prefix): array
    {
        self::assertPrepared();
        try {
            $settings = self::settings($prefix);
        } catch (RuntimeException $error) {
            if ($prefix === 'SIF_LEGACY_HISTORY_DB') {
                error_log($error->getMessage() === 'INTRA_GESTIO_PRE_DATABASE_NOT_CONFIRMED'
                    ? 'INTRA_GESTIO_PRE_DATABASE_NOT_CONFIRMED' : 'INTRA_GESTIO_HISTORY_CONFIG_INVALID');
            }
            throw $error;
        }
        if ($prefix === 'SIF_LEGACY_HISTORY_DB') {
            // PROD legacy WEB may still use the same physical gestio schema.
            // That never licenses sharing its account with the historical reader.
            foreach (['SIF_LEGACY_DB', 'SIF_LEGACY_INTRANET_DB', 'SIF_DB', 'WEB_DB',
                'INTRA_LEGACY_WEB_DB', 'GESTIO_ADMIN_DB'] as $other) {
                $user = getenv($other . '_USER');
                $password = getenv($other . '_PASSWORD');
                if ((is_string($user) && $user !== '' && strcasecmp($user, $settings['user']) === 0)
                    || (is_string($password) && $password !== '' && hash_equals($password, $settings['password']))) {
                    error_log('INTRA_GESTIO_HISTORY_CREDENTIALS_NOT_SEPARATE');
                    throw new RuntimeException('INTRA_GESTIO_HISTORY_CREDENTIALS_NOT_SEPARATE', 503);
                }
            }
        }
        return $settings;
    }

    /** PRE physical historical schema must be independently confirmed by the operator. */
    private static function preproductionHistoryDatabase(): string
    {
        $database = getenv('SIF_LEGACY_HISTORY_DB_PRE_DATABASE');
        // Never allow PROD gestio, DEV/TEST, WEB, INTRA or SIF. An explicit
        // PRE-bound gestio name is required; no guessed/default schema.
        if (!is_string($database) || preg_match('/^gestio_(?:[a-z0-9]+_)*pre(?:_[a-z0-9]+)*$/D', $database) !== 1
            || preg_match('/(?:^|_)(?:dev|test|prod|production)(?:_|$)/D', $database) === 1) {
            throw new RuntimeException('INTRA_GESTIO_PRE_DATABASE_NOT_CONFIRMED', 503);
        }
        return $database;
    }

    /** Resolve the commercial WEB target independently of the GESTIO history.
     * Both commercial connector groups must agree when both are configured.
     */
    public static function commercialWebSchema(): string
    {
        if (getenv('SIF_ENV') !== 'production') {
            throw new RuntimeException('Destinació comercial desconeguda', 503);
        }
        if (getenv('SIF_LEGACY_DB_DSN') !== false) {
            return self::settings('SIF_LEGACY_DB')['database'];
        }
        require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
        return IntranetLegacyDatabaseConfig::read('WEB')['name'];
    }

    private static function settings(string $prefix): array
    {
        $environment = getenv('SIF_ENV');
        $database = match ([$environment, $prefix]) {
            ['preproduction', 'SIF_LEGACY_DB'] => 'web_pre',
            ['preproduction', 'SIF_LEGACY_INTRANET_DB'] => 'intra_pre',
            ['production', 'SIF_LEGACY_DB'] => null,
            ['production', 'SIF_LEGACY_INTRANET_DB'] => 'intranet_prisma',
            ['preproduction', 'SIF_LEGACY_HISTORY_DB'] => self::preproductionHistoryDatabase(),
            ['production', 'SIF_LEGACY_HISTORY_DB'] => 'gestio',
            default => throw new RuntimeException('Destinació d’identitat desconeguda', 503),
        };
        $dsn = (string) (getenv($prefix . '_DSN') ?: '');
        if (!str_starts_with($dsn, 'mysql:')) throw new RuntimeException('DSN d’identitat no admès', 503);
        $options = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if ($part === '') continue;
            if (!str_contains($part, '=')) throw new RuntimeException('DSN d’identitat invàlid', 503);
            [$name, $value] = array_map('trim', explode('=', $part, 2));
            if (!in_array($name, ['host', 'port', 'dbname', 'charset'], true) || isset($options[$name])) {
                throw new RuntimeException('Opció de connexió d’identitat no admesa', 503);
            }
            $options[$name] = $value;
        }
        if ($environment === 'production' && $prefix === 'SIF_LEGACY_DB') {
            $database = $options['dbname'] ?? '';
            $legacyName = getenv('INTRA_LEGACY_WEB_DB_NAME');
            if (!in_array($database, ['gestio','web'], true)
                || ($legacyName !== false && $legacyName !== $database)) {
                throw new RuntimeException('Connexió d’identitat fora de la frontera d’entorn', 503);
            }
        }
        $host = $options['host'] ?? '';
        $port = $options['port'] ?? '3306';
        $user = (string) (getenv($prefix . '_USER') ?: '');
        $password = (string) (getenv($prefix . '_PASSWORD') ?: '');
        if (($options['dbname'] ?? '') !== $database || $host === '' || preg_match('/[\x00-\x1F\x7F]/', $host) !== 0
            || str_starts_with(strtolower($host), 'p:')
            || trim($user) === '' || trim($password) === ''
            || preg_match('/[\x00-\x1F\x7F]/', $user . $password) !== 0
            || ($options['charset'] ?? 'utf8mb4') !== 'utf8mb4'
            || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('Connexió d’identitat fora de la frontera d’entorn', 503);
        }
        return ['host' => $host, 'port' => (int) $port, 'database' => $database,
            'user' => $user, 'password' => $password];
    }
}
