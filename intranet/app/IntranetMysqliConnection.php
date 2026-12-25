<?php
declare(strict_types=1);

/** Open a nonpersistent connection without exposing credentials or server errors. */
final class IntranetMysqliConnection
{
    public static function open(string $host, string $user, string $password, string $database, int $port, string $charset): mysqli
    {
        foreach ([$host, $user, $password, $database] as $value) {
            if (trim($value) === '' || preg_match('/[\x00-\x1F\x7F]/', $value) !== 0) {
                throw new RuntimeException('INTRA_MYSQL_CONFIGURATION_INVALID', 503);
            }
        }
        if (str_starts_with(strtolower($host), 'p:') || $port < 1 || $port > 65535
            || !in_array($charset, ['utf8', 'utf8mb4'], true)) {
            throw new RuntimeException('INTRA_MYSQL_CONFIGURATION_INVALID', 503);
        }
        $connection = null;
        $stage = 'CONNECT';
        try {
            $connection = @new mysqli($host, $user, $password, $database, $port);
            if ($connection->connect_errno !== 0) throw new RuntimeException('CONNECT');
            $stage = 'CHARSET';
            if (!$connection->set_charset($charset)) throw new RuntimeException('CHARSET');
            return $connection;
        } catch (Throwable $failure) {
            if ($connection instanceof mysqli) {
                try { $connection->close(); } catch (Throwable) {}
            }
            error_log('INTRA_MYSQL_' . $stage . '_FAILED'
                . ($failure instanceof mysqli_sql_exception ? ' mysql_errno='.(int)$failure->getCode().' sqlstate='.$failure->getSqlState() : ''));
            throw new RuntimeException('INTRA_MYSQL_' . $stage . '_FAILED', 503);
        }
    }
}
