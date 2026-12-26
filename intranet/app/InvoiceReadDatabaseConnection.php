<?php

declare(strict_types=1);
require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
require_once __DIR__ . '/IntranetMysqliConnection.php';

/** Prepared reader for the UC-001 identity/lookup path; not a legacy writer. */
abstract class InvoiceReadDatabaseConnection
{
    public ?mysqli $connexio = null;
    private ?mysqli_stmt $statement = null;

    abstract protected function configurationPrefix(): string;
    abstract protected function developmentDatabase(): string;
    abstract protected function testDatabase(): string;

    public function connectarBD(): void
    {
        $this->desconectarBD();
        IntranetRuntimeEnvironment::load();
        $environment = getenv('SIF_ENV');
        $prefix = $this->configurationPrefix();
        if (in_array($environment, ['preproduction', 'production'], true)) {
            require_once __DIR__ . '/IntranetIdentityEnvironment.php';
            $settings = IntranetIdentityEnvironment::configuration($prefix);
            $this->openReadConnection($settings['host'], $settings['user'], $settings['password'],
                $settings['database'], $settings['port']);
            return;
        }
        $dsn = (string) (getenv($prefix . '_DSN') ?: '');
        if (!in_array($environment, ['development', 'test'], true) || !str_starts_with($dsn, 'mysql:')) {
            throw new RuntimeException('Connexio de lectura no preparada per aquest entorn', 503);
        }
        $settings = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if ($part === '') continue;
            if (!str_contains($part, '=')) throw new RuntimeException('DSN de lectura invalid', 503);
            [$name, $value] = array_map('trim', explode('=', $part, 2));
            if (!in_array($name, ['host', 'port', 'dbname', 'charset'], true) || isset($settings[$name])) {
                throw new RuntimeException('Opcio de connexio de lectura no admesa', 503);
            }
            $settings[$name] = $value;
        }
        $expected = $environment === 'test' ? $this->testDatabase() : $this->developmentDatabase();
        $host = $settings['host'] ?? '';
        $port = $settings['port'] ?? '3306';
        $user = (string) (getenv($prefix . '_USER') ?: '');
        if (($settings['dbname'] ?? '') !== $expected || $host === '' || $user === ''
            || ($settings['charset'] ?? 'utf8mb4') !== 'utf8mb4'
            || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535
            || ($environment === 'test' && !in_array($host, ['127.0.0.1', 'localhost', '::1'], true))) {
            throw new RuntimeException('Connexio de lectura fora de la frontera autoritzada', 503);
        }
        $this->openReadConnection($host, $user, (string) getenv($prefix . '_PASSWORD'), $expected, (int) $port);
    }

    private function openReadConnection(string $host, string $user, string $password, string $database, int $port): void
    {
        $connection = IntranetMysqliConnection::open($host, $user, $password, $database, $port, 'utf8mb4');
        try {
            $this->initializeReadConnection($connection, $database);
            $this->connexio = $connection;
        } catch (Throwable $error) {
            try { $connection->close(); } catch (Throwable) {}
            throw $error;
        }
    }

    /** Optional profile-specific checks before the connection becomes visible. */
    protected function initializeReadConnection(mysqli $connection, string $database): void {}

    /** Caller owns the returned statement; use for nested read-only queries. */
    public function prepareIndependent(string $sql): mysqli_stmt
    {
        if ($this->connexio === null || preg_match('/^\s*SELECT\b/i', $sql) !== 1
            || preg_match('/;|\b(?:INTO|OUTFILE|DUMPFILE|FOR\s+UPDATE|GET_LOCK|RELEASE_LOCK|LOAD_FILE|SLEEP)\b/i', $sql) === 1) {
            throw new RuntimeException('Nomes es permet consulta en aquesta connexio', 503);
        }
        $statement = $this->connexio->prepare($sql);
        if ($statement === false) throw new RuntimeException('Consulta de lectura no disponible', 503);
        return $statement;
    }

    public function prepare(string $sql): mysqli_stmt
    {
        $this->closeStmt();
        return $this->statement = $this->prepareIndependent($sql);
    }

    public function consultarBD(string $sql): mysqli_stmt { return $this->prepare($sql); }
    public function closeStmt(): void
    {
        if ($this->statement !== null) {
            $statement = $this->statement;
            $this->statement = null;
            try { $statement->close(); } catch (Error) { /* already closed by the caller */ }
        }
    }
    public function desconectarBD(): void
    {
        $this->closeStmt();
        if ($this->connexio !== null) {
            $connection = $this->connexio;
            $this->connexio = null;
            try { $connection->close(); } catch (Error) { /* already closed by the caller */ }
        }
    }
}
