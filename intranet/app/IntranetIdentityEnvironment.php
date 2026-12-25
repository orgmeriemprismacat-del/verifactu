<?php
declare(strict_types=1);

/** Environment preparation for the existing read-only identity connections. */
final class IntranetIdentityEnvironment
{
    private const SOURCES = [
        'IntranetIdentityEnvironment.php', 'InvoiceReadDatabaseConnection.php',
        'IntranetMysqliConnection.php',
        'ConnexioWeb.php', 'ConnexioIntranet.php',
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
        return self::settings($prefix);
    }

    private static function settings(string $prefix): array
    {
        $environment = getenv('SIF_ENV');
        $database = match ([$environment, $prefix]) {
            ['preproduction', 'SIF_LEGACY_DB'] => 'web_pre',
            ['preproduction', 'SIF_LEGACY_INTRANET_DB'] => 'intra_pre',
            ['production', 'SIF_LEGACY_DB'] => 'gestio',
            ['production', 'SIF_LEGACY_INTRANET_DB'] => 'intranet_prisma',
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
        $host = $options['host'] ?? '';
        $port = $options['port'] ?? '3306';
        $user = (string) (getenv($prefix . '_USER') ?: '');
        $password = (string) (getenv($prefix . '_PASSWORD') ?: '');
        if (($options['dbname'] ?? '') !== $database || $host === '' || str_contains($host, "\0")
            || $user === '' || $password === '' || ($options['charset'] ?? 'utf8mb4') !== 'utf8mb4'
            || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('Connexió d’identitat fora de la frontera d’entorn', 503);
        }
        return ['host' => $host, 'port' => (int) $port, 'database' => $database,
            'user' => $user, 'password' => $password];
    }
}
