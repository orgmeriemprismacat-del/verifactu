<?php
declare(strict_types=1);

/**
 * Dedicated DEV QA worker account, with SELECT + UPDATE on the one outbox.
 * It is deliberately separate from the SELECT+INSERT web preparer and all
 * legacy WEB/SIF databases. No credentials are accepted from HTTP requests.
 */
final class IntranetPendingNoticeQaWorkerConnection
{
    public static function settings(bool $readOnlyPreflight = false): array
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'development'
            || (!$readOnlyPreflight && (
                getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') !== '1'
                || getenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED') !== '1'
            ))) {
            throw new RuntimeException('INTRA_NOTICE_QA_WORKER_DISABLED', 503);
        }
        $dsn = getenv('INTRA_PENDING_NOTICE_WORKER_DB_DSN');
        $user = getenv('INTRA_PENDING_NOTICE_WORKER_DB_USER');
        $password = getenv('INTRA_PENDING_NOTICE_WORKER_DB_PASSWORD');
        if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:')
            || !is_string($user) || trim($user) === ''
            || !is_string($password) || $password === '') {
            throw new RuntimeException('INTRA_NOTICE_QA_DB_CREDENTIALS_REQUIRED', 503);
        }
        foreach (['INTRA_PENDING_NOTICE_DB_USER','SIF_LEGACY_DB_USER',
            'SIF_LEGACY_INTRANET_DB_USER','SIF_DB_USER'] as $other) {
            $candidate = getenv($other);
            if (is_string($candidate) && $candidate !== ''
                && strcasecmp($candidate, $user) === 0) {
                throw new RuntimeException('INTRA_NOTICE_QA_DB_USER_NOT_ISOLATED', 503);
            }
        }
        $parts = [];
        foreach (explode(';', substr($dsn, 6)) as $segment) {
            if ($segment === '' || !str_contains($segment, '=')) {
                throw new RuntimeException('INTRA_NOTICE_QA_DB_DSN_INVALID', 503);
            }
            [$key,$value] = array_map('trim', explode('=', $segment, 2));
            if (!in_array($key, ['host','port','dbname','charset'], true)
                || $value === '' || array_key_exists($key,$parts)) {
                throw new RuntimeException('INTRA_NOTICE_QA_DB_DSN_INVALID', 503);
            }
            $parts[$key] = $value;
        }
        $port = $parts['port'] ?? '3306';
        if (($parts['dbname'] ?? null) !== 'intra_dev'
            || ($parts['charset'] ?? null) !== 'utf8mb4'
            || !isset($parts['host'])
            || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            throw new RuntimeException('INTRA_NOTICE_QA_DB_TARGET_DENIED', 503);
        }
        return ['dsn'=>$dsn,'user'=>$user,'password'=>$password];
    }

    /**
     * Read-only preflight mode permits credentials to be checked while
     * SMTP and the queue remain disabled. It never calls claimOne().
     */
    public static function connect(bool $readOnlyPreflight = false): PDO
    {
        $settings = self::settings($readOnlyPreflight);
        try {
            $db = new PDO($settings['dsn'],$settings['user'],$settings['password'],[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES=>false,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            ]);
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'intra_dev') {
                throw new RuntimeException('INTRA_NOTICE_QA_DB_IDENTITY_MISMATCH',503);
            }
            $stmt = $db->query("SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_pending_course_notice_outbox'");
            if ($stmt->fetchAll(PDO::FETCH_COLUMN)!==['InnoDB']) {
                throw new RuntimeException('INTRA_NOTICE_QA_OUTBOX_SCHEMA_MISSING',503);
            }
            return $db;
        } catch (PDOException $error) {
            throw new RuntimeException('INTRA_NOTICE_QA_DB_CONNECTION_FAILED',503,$error);
        }
    }
}
