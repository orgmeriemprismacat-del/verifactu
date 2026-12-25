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
        if (!$allowed || $host === '' || $user === '' || $password === false
            || !ctype_digit((string) $port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID');
        }
        TransitionalLegacyWriterGuard::assertWebConfig($name,$host,$user);
        return ['host' => $host, 'name' => $name, 'user' => $user, 'password' => $password,
            'port' => (int) $port, 'charset' => 'utf8mb4'];
    }
}
