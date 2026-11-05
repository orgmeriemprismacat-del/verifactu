<?php
declare(strict_types=1);

/** Scoped administrative statements after the approved WEB/GESTIO split. */
final class AdministrativeGestioConnection
{
    private ?mysqli $connection = null;
    private ?mysqli_stmt $statement = null;

    private const OPERATIONS = [
        'buscarObsGeneral' => 'SELECT ID, observacio, data, qui FROM aobservacions '
            . 'WHERE DNI = ? AND VISIBLE = 1 ORDER BY data DESC',
        'insertObsGeneral' => 'INSERT INTO aobservacions (dni, observacio, data, qui) '
            . 'VALUES (?, ?, CURRENT_DATE, ?)',
        'updHideObsGeneral' => 'UPDATE aobservacions SET VISIBLE = 0 WHERE ID = ?',
        'obtInscTrob' => 'SELECT EMAIL FROM mailing_trobades '
            . 'WHERE ID_TROBADA = ? AND ENVIAT IS NULL GROUP BY EMAIL',
        'updMailTrob' => 'UPDATE mailing_trobades SET ENVIAT = CURRENT_TIME '
            . 'WHERE EMAIL = ? AND ID_TROBADA = ?',
    ];

    /** Fixed named operations only; no arbitrary SQL or invoice writer. */
    public static function operationSql(string $operation): string
    {
        return self::OPERATIONS[$operation]
            ?? throw new InvalidArgumentException('GESTIO_ADMIN_OPERATION_NOT_ALLOWED', 503);
    }

    /** Internal settings; never put this array into an HTTP/preflight response. */
    public static function configuration(?array $environment = null): array
    {
        $read = static fn (string $key): mixed => $environment === null
            ? getenv($key) : ($environment[$key] ?? false);
        $mode = $read('SIF_ENV');
        $name = $read('GESTIO_ADMIN_DB_NAME');
        $host = $read('GESTIO_ADMIN_DB_HOST');
        $user = $read('GESTIO_ADMIN_DB_USER');
        $password = $read('GESTIO_ADMIN_DB_PASSWORD');
        $port = $read('GESTIO_ADMIN_DB_PORT');
        $socket = $read('GESTIO_ADMIN_DB_SOCKET');
        if ($port === false || $port === '') $port = '3306';
        if ($socket === false || $socket === '') $socket = null;
        $local = is_string($host) && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
        $allowed = $mode === 'development' && $name === 'gestio_dev' && $socket === null;
        if ($mode === 'test') {
            $allowed = $local && is_string($name)
                && preg_match('/^migration_lab_[a-z0-9_]+$/D', $name) === 1;
        }
        if (!$allowed || !is_string($host) || $host === '' || str_contains($host, "\0")
            || !is_string($user) || trim($user) === '' || str_contains($user, "\0")
            || !is_string($password) || ($mode !== 'test' && $password === '')
            || !is_string($port) || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535
            || ($socket !== null && (!is_string($socket) || !$local || $mode !== 'test'
                || !str_starts_with($socket, '/') || str_contains($socket, "\0")))) {
            throw new RuntimeException('GESTIO_ADMIN_CONFIGURATION_UNAVAILABLE', 503);
        }
        foreach (['WEB_DB_USER', 'SIF_LEGACY_DB_USER', 'SIF_LEGACY_HISTORY_DB_USER', 'SIF_DB_USER'] as $other) {
            $configured = $read($other);
            if (is_string($configured) && $configured !== '' && strcasecmp($user, $configured) === 0) {
                throw new RuntimeException('GESTIO_ADMIN_ACCOUNT_NOT_SEPARATE', 503);
            }
        }
        return ['host' => $host, 'database' => $name, 'user' => $user, 'password' => $password,
            'port' => (int) $port, 'socket' => $socket];
    }

    public function connectarBD(): void
    {
        if ($this->connection !== null) throw new RuntimeException('GESTIO_ADMIN_ALREADY_CONNECTED', 503);
        $settings = self::configuration();
        $connection = null;
        try {
            $connection = new mysqli($settings['host'], $settings['user'], $settings['password'],
                $settings['database'], $settings['port'], $settings['socket']);
            if ($connection->connect_errno !== 0 || !$connection->set_charset('utf8mb4')) {
                throw new RuntimeException('Administrative connection failed');
            }
            $identity = $connection->query('SELECT DATABASE() AS selected_database');
            if ($identity === false) throw new RuntimeException('Administrative identity unavailable');
            try {
                $row = $identity->fetch_assoc();
                if (!is_array($row) || ($row['selected_database'] ?? null) !== $settings['database']) {
                    throw new RuntimeException('Administrative destination differs');
                }
            } finally {
                $identity->free();
            }
            $this->connection = $connection;
        } catch (Throwable) {
            if ($connection instanceof mysqli) $connection->close();
            throw new RuntimeException('GESTIO_ADMIN_CONNECTION_UNAVAILABLE', 503);
        }
    }

    public function prepareOperation(string $operation): mysqli_stmt
    {
        $sql = self::operationSql($operation);
        if ($this->connection === null) throw new RuntimeException('GESTIO_ADMIN_NOT_CONNECTED', 503);
        $this->closeStmt();
        try {
            $statement = $this->connection->prepare($sql);
        } catch (Throwable) {
            throw new RuntimeException('GESTIO_ADMIN_OPERATION_UNAVAILABLE', 503);
        }
        if ($statement === false) throw new RuntimeException('GESTIO_ADMIN_OPERATION_UNAVAILABLE', 503);
        return $this->statement = $statement;
    }

    public function lastInsertId(): int|string
    {
        if ($this->connection === null) throw new RuntimeException('GESTIO_ADMIN_NOT_CONNECTED', 503);
        return $this->connection->insert_id;
    }

    public function closeStmt(): void
    {
        if ($this->statement !== null) {
            $this->statement->close();
            $this->statement = null;
        }
    }

    public function desconectarBD(): void
    {
        try {
            $this->closeStmt();
        } finally {
            if ($this->connection !== null) {
                $this->connection->close();
                $this->connection = null;
            }
        }
    }
}
