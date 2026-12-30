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
        // The WEB-only loader may have verified blanks masked by PHP-FPM.
        // PAY's flat checkout retains its original independent process config.
        $dbValue = static fn(string $key): string|false => class_exists('WebRuntimeSecrets', false) && method_exists('WebRuntimeSecrets', 'databaseValue')
            ? WebRuntimeSecrets::databaseValue($key) : getenv($key);
        $name = trim((string) $dbValue('WEB_DB_NAME'));
        $expected = ['development' => ['web_dev'], 'preproduction' => ['web_pre'], 'production' => ['gestio', 'web']];
        $host = trim((string) $dbValue('WEB_DB_HOST'));
        $user = trim((string) $dbValue('WEB_DB_USER'));
        $password = $dbValue('WEB_DB_PASSWORD');
        $port = $dbValue('WEB_DB_PORT');
        if ($port === false || $port === '') $port = '3306';
        $allowed = isset($expected[$environment]) && in_array($name, $expected[$environment], true);
        if ($environment === 'test') {
            $allowed = in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
                && preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $name) === 1;
        }
        $invalid = [];
        if (!$allowed) {
            if (!isset($expected[$environment]) && $environment !== 'test') $invalid[] = 'SIF_ENV_INVALID';
            if ($name === '') $invalid[] = 'WEB_DB_NAME_MISSING';
            elseif ((isset($expected[$environment]) && !in_array($name, $expected[$environment], true))
                || ($environment === 'test' && preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $name) !== 1)) {
                $invalid[] = 'WEB_DB_NAME_SCOPE';
            }
            if ($environment === 'test' && !in_array($host, ['127.0.0.1','localhost','::1'], true)) {
                $invalid[] = 'WEB_DB_HOST_SCOPE';
            }
        }
        if ($host === '') $invalid[] = 'WEB_DB_HOST_MISSING';
        if ($user === '') $invalid[] = 'WEB_DB_USER_MISSING';
        if ($password === false || ($environment === 'development' && $password === '')) {
            $invalid[] = 'WEB_DB_PASSWORD_MISSING';
        }
        if (!ctype_digit((string)$port) || (int)$port < 1 || (int)$port > 65535) {
            $invalid[] = 'WEB_DB_PORT_INVALID';
        }
        if (!$allowed || $invalid !== []) {
            // The public error remains stable. Only fixed field codes and a
            // loader state are logged, never the environment or credential values.
            error_log('WEB_DATABASE_CONFIGURATION_INVALID fields='.implode(',', $invalid)
                .' ini_loaded='.(getenv('WEB_RUNTIME_SECRETS_LOADED') === '1' ? '1' : '0')
                .' build=WEB-DB-CONFIG-20261230-02');
            if (PHP_SAPI !== 'cli' && !headers_sent()) http_response_code(503);
            throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID', 503);
        }
        TransitionalLegacyWriterGuard::assertWebConfig($name,$host,$user);
        return ['host' => $host, 'name' => $name, 'user' => $user, 'password' => $password,
            'port' => (int) $port, 'charset' => 'utf8mb4'];
    }
}
