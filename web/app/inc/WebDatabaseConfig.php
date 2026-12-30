<?php
declare(strict_types=1);
require_once __DIR__ . '/TransitionalLegacyWriterGuard.php';

/** Code-only WEB/PAY legacy connection configuration; never reads production credential files. */
final class WebDatabaseConfig
{
    public static function readDedicated(string $profile): array
    {
        require_once __DIR__ . '/TransitionalDedicatedWebWriter.php';
        return TransitionalDedicatedWebWriter::settings($profile,self::read());
    }

    public static function read(): array
    {
        $environment = strtolower(trim((string) getenv('SIF_ENV')));
        $name = trim((string) getenv('WEB_DB_NAME'));
        $expected = ['development' => ['web_dev'], 'preproduction' => ['web_pre'], 'production' => ['gestio', 'web']];
        $host = trim((string) getenv('WEB_DB_HOST'));
        $user = trim((string) getenv('WEB_DB_USER'));
        $password = getenv('WEB_DB_PASSWORD');
        $port = getenv('WEB_DB_PORT');
        if ($port === false || $port === '') $port = '3306';
        $allowed = isset($expected[$environment]) && in_array($name, $expected[$environment], true);
        if ($environment === 'test') {
            $allowed = in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
                && preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $name) === 1;
        }
        $invalid = [];
        if (!$allowed) $invalid[] = 'ENV_OR_DB_NAME';
        if ($host === '') $invalid[] = 'DB_HOST';
        if ($user === '') $invalid[] = 'DB_USER';
        if ($password === false || ($environment === 'development' && $password === '')) $invalid[] = 'DB_PASSWORD';
        if (!ctype_digit((string) $port) || (int) $port < 1 || (int) $port > 65535) $invalid[] = 'DB_PORT';
        if ($invalid !== []) {
            // Bounded field names only. Never log hosts, users, DB names, secrets
            // or paths. Return a failing HTTP status rather than a false 200.
            error_log('WEB_DATABASE_CONFIGURATION_INVALID fields=' . implode(',', $invalid)
                . ' private_ini=' . (getenv('WEB_RUNTIME_SECRETS_LOADED') === '1' ? 'LOADED' : 'NOT_LOADED'));
            if (PHP_SAPI !== 'cli' && !headers_sent()) http_response_code(503);
            throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID', 503);
        }
        TransitionalLegacyWriterGuard::assertWebConfig($name,$host,$user);
        return ['host' => $host, 'name' => $name, 'user' => $user, 'password' => $password,
            'port' => (int) $port, 'charset' => 'utf8mb4'];
    }
}
