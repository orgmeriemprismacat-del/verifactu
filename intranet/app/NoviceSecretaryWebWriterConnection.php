<?php
declare(strict_types=1);

/** Dedicated, explicitly configured WEB writer for the journaled UC111 decision. */
final class NoviceSecretaryWebWriterConnection
{
    public static function settings(): array
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        require_once __DIR__.'/NoviceSecretaryRuntimeGate.php';
        $expected = match ((string) getenv('SIF_ENV')) {
            'development' => 'web_dev',
            'test' => 'sif_test_uc001_identity_web',
            'preproduction','production' => NoviceSecretaryRuntimeGate::fromEnvironment()
                ? (getenv('SIF_ENV')==='preproduction'?'web_pre':'gestio')
                : throw new RuntimeException('UC111_WEB_WRITER_ENVIRONMENT_DENIED',503),
            default => throw new RuntimeException('UC111_WEB_WRITER_ENVIRONMENT_DENIED', 503),
        };
        $dsn = (string) (getenv('SIF_NOVICE_WEB_WRITE_DSN') ?: '');
        $user = (string) (getenv('SIF_NOVICE_WEB_WRITE_USER') ?: '');
        $password = getenv('SIF_NOVICE_WEB_WRITE_PASSWORD');
        if (!str_starts_with($dsn, 'mysql:') || $user === '' || !is_string($password)
            || (in_array(getenv('SIF_ENV'),['preproduction','production'],true) && ($password===''
                || $user===getenv('SIF_LEGACY_DB_USER') || $password===getenv('SIF_LEGACY_DB_PASSWORD')))) {
            throw new RuntimeException('UC111_WEB_WRITER_CONFIGURATION_REQUIRED', 503);
        }
        $parts = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if ($part === '') continue;
            if (!str_contains($part, '=')) throw new RuntimeException('UC111_WEB_WRITER_DSN_INVALID', 503);
            [$key, $value] = array_map('trim', explode('=', $part, 2));
            if (!in_array($key, ['host','port','dbname','charset'], true) || isset($parts[$key])) {
                throw new RuntimeException('UC111_WEB_WRITER_DSN_INVALID', 503);
            }
            $parts[$key] = $value;
        }
        $host = $parts['host'] ?? '';
        $port = $parts['port'] ?? '3306';
        if (($parts['dbname'] ?? '') !== $expected || $host === ''
            || ($parts['charset'] ?? 'utf8mb4') !== 'utf8mb4'
            || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535
            || (getenv('SIF_ENV') === 'test' && !in_array($host, ['127.0.0.1','localhost','::1'], true))) {
            throw new RuntimeException('UC111_WEB_WRITER_TARGET_DENIED', 503);
        }
        return ['host'=>$host, 'port'=>(int)$port, 'database'=>$expected,
            'user'=>$user, 'password'=>$password];
    }

    public static function open(): mysqli
    {
        $s = self::settings();
        $db = new mysqli($s['host'], $s['user'], $s['password'], $s['database'], $s['port']);
        try {
            if ($db->connect_errno || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('UC111_WEB_WRITER_CONNECTION_FAILED', 503);
            }
            $identity = $db->query('SELECT DATABASE()');
            if ($identity === false || ($identity->fetch_row()[0] ?? null) !== $s['database']) {
                throw new RuntimeException('UC111_WEB_WRITER_IDENTITY_MISMATCH', 503);
            }
            $identity->free();
            $tables = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES "
                . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','recent_titulat')");
            $engines = $tables === false ? [] : $tables->fetch_all(MYSQLI_ASSOC);
            if ($tables !== false) $tables->free();
            if (count($engines) !== 2 || array_filter($engines,
                static fn(array $row): bool => strtoupper((string)$row['ENGINE']) !== 'INNODB')) {
                throw new RuntimeException('UC111_WEB_WRITER_TRANSACTIONAL_TABLES_REQUIRED', 503);
            }
            require_once __DIR__.'/TransitionalDedicatedWebWriter.php';
            \TransitionalDedicatedWebWriter::assertIndependent($s['user'],$s['password'],'DISCOUNT_NOVICE');
            \TransitionalDedicatedWebWriter::assertMysqli($db,'DISCOUNT_NOVICE');
            return $db;
        } catch (Throwable $error) {
            $db->close();
            throw $error;
        }
    }
}
