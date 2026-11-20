<?php
declare(strict_types=1);

/**
 * DEV-only, least-privilege INSERT+SELECT connection to intra_dev academic
 * notice outbox. Never reuses the identity reader, WEB, or SIF credentials.
 */
final class IntranetPendingNoticeOutboxConnection
{
    public static function settings(): array
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') !== '1') {
            throw new RuntimeException('NOTICE_OUTBOX_NOT_ENABLED', 503);
        }
        $dsn = getenv('INTRA_PENDING_NOTICE_DB_DSN');
        $user = getenv('INTRA_PENDING_NOTICE_DB_USER');
        $password = getenv('INTRA_PENDING_NOTICE_DB_PASSWORD');
        if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:')
            || !is_string($user) || trim($user) === ''
            || !is_string($password) || $password === '') {
            throw new RuntimeException('NOTICE_OUTBOX_CREDENTIALS_MISSING', 503);
        }
        $identityReader = getenv('SIF_LEGACY_INTRANET_DB_USER');
        $webReader = getenv('SIF_LEGACY_DB_USER');
        if (($identityReader !== false && strcasecmp($user, (string)$identityReader) === 0)
            || ($webReader !== false && strcasecmp($user, (string)$webReader) === 0)) {
            throw new RuntimeException('NOTICE_OUTBOX_WRITER_MUST_BE_DEDICATED', 503);
        }

        $settings = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if ($part === '' || !str_contains($part, '=')) {
                throw new RuntimeException('NOTICE_OUTBOX_DSN_NOT_EXPLICIT', 503);
            }
            [$name, $value] = array_map('trim', explode('=', $part, 2));
            if (!in_array($name, ['host','port','dbname','charset'], true)
                || $value === '' || isset($settings[$name])) {
                throw new RuntimeException('NOTICE_OUTBOX_DSN_INVALID', 503);
            }
            $settings[$name] = $value;
        }
        $port = $settings['port'] ?? '3306';
        if (($settings['dbname'] ?? null) !== 'intra_dev'
            || ($settings['charset'] ?? null) !== 'utf8mb4'
            || !isset($settings['host'])
            || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            throw new RuntimeException('NOTICE_OUTBOX_DB_TARGET_DENIED', 503);
        }
        return ['dsn'=>$dsn, 'user'=>$user, 'password'=>$password];
    }

    public static function connect(): PDO
    {
        $settings = self::settings();
        try {
            $db = new PDO($settings['dsn'], $settings['user'], $settings['password'], [
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES=>false,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            ]);
            if ((string)$db->query('SELECT DATABASE()')->fetchColumn() !== 'intra_dev') {
                throw new RuntimeException('NOTICE_OUTBOX_DB_IDENTITY_MISMATCH', 503);
            }
            $engine = $db->query(
                "SELECT ENGINE FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA=DATABASE()
                   AND TABLE_NAME='intra_pending_course_notice_outbox'"
            )->fetchAll(PDO::FETCH_COLUMN);
            if ($engine !== ['InnoDB']) {
                throw new RuntimeException('NOTICE_OUTBOX_INNODB_SCHEMA_REQUIRED', 503);
            }
            return $db;
        } catch (PDOException $error) {
            throw new RuntimeException('NOTICE_OUTBOX_CONNECTION_FAILED', 503, $error);
        }
    }
}
