<?php
/**
 * Deliberate typed signal: only GET_LOCK() == 0 means expected contention.
 * SQL failures and MySQL NULL are not evidence of a competing lock.
 */
final class Uc108NamedLockAcquisitionException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('UC-108 named lock ' . $reason);
    }
}

/**
 * UC-108: strict, SELECT-only adapter for the SAME native MySQL connection.
 * No HTTP handler consumes it yet. The caller owns disconnect/credentials.
 * This is not a migration and never mutates the legacy tables.
 */
final class Uc108StrictReadSession
{
    /** @var array<string, bool> Locks granted through this adapter instance. */
    private array $heldLocks = [];

    // Only the three query shapes used by Uc108LegacyRegistrationReadModel.
    // A SELECT-prefix guard is insufficient (SELECT ... INTO OUTFILE can write).
    private const READ_QUERIES = [
        'SELECT ID FROM amigable WHERE URL=? LIMIT 2',
        'SELECT CODI_CURS, TITOL FROM reptes WHERE ID_URL=? AND ESTAT=1 LIMIT 2',
        'SELECT ID, INSC_CURS FROM inscripcions_reptes WHERE CURS=? AND DNI=? LIMIT 2',
        "SELECT ID, INSC_CURS FROM inscripcions_reptes WHERE CURS=? AND REPLACE(REPLACE(REPLACE(UPPER(DNI),' ',''),'.',''),'-','')=? LIMIT 2",
    ];

    public function __construct(private readonly object $native)
    {
        foreach (['prepare', 'begin_transaction', 'commit', 'rollback'] as $method) {
            if (!method_exists($native, $method)) {
                throw new InvalidArgumentException('UC-108 connection contract unavailable');
            }
        }
    }

    /** Production entry: share the native mysqli held by ConnexioBBDDSTMT. */
    public static function fromLegacy(object $legacy): self
    {
        if (!class_exists('mysqli') || !isset($legacy->connexio) || !($legacy->connexio instanceof mysqli)) {
            throw new InvalidArgumentException('UC-108 connected mysqli required');
        }
        return new self($legacy->connexio);
    }

    public function prepare(string $sql): object
    {
        // Explicit allowlist avoids SELECT ... INTO OUTFILE and unknown queries.
        if (!in_array($sql, self::READ_QUERIES, true)) {
            throw new LogicException('UC-108 read-only SQL boundary');
        }
        $stmt = $this->native->prepare($sql);
        if (!is_object($stmt)) {
            throw new RuntimeException('UC-108 SELECT prepare failed');
        }
        return $stmt;
    }

    public function reserveNamedLock(string $key, int $timeoutSeconds = 10): void
    {
        $this->validateKey($key);
        if (isset($this->heldLocks[$key])) {
            throw new LogicException('UC-108 named lock already reserved');
        }
        if ($timeoutSeconds < 0 || $timeoutSeconds > 30) {
            throw new InvalidArgumentException('UC-108 lock timeout invalid');
        }
        $locked = $this->scalarLockQuery('SELECT GET_LOCK(?, ?)', 'si', [$key, $timeoutSeconds]);
        if ($locked === 0) {
            throw new Uc108NamedLockAcquisitionException('CONTENDED');
        }
        if ($locked !== 1) {
            throw new Uc108NamedLockAcquisitionException('UNKNOWN');
        }
        $this->heldLocks[$key] = true;
    }

    public function releaseNamedLock(string $key): void
    {
        $this->validateKey($key);
        if (!isset($this->heldLocks[$key])) {
            throw new LogicException('UC-108 lock not owned by adapter');
        }
        $released = $this->scalarLockQuery('SELECT RELEASE_LOCK(?)', 's', [$key]);
        // 0: another connection owns it; NULL: unknown lock/error. Both are fatal.
        if ($released !== 1) {
            throw new RuntimeException('UC-108 named lock release unconfirmed');
        }
        unset($this->heldLocks[$key]);
    }

    public function beginTransaction(): void
    {
        if ($this->native->begin_transaction() !== true) {
            throw new RuntimeException('UC-108 begin transaction failed');
        }
    }

    public function commitTransaction(): void
    {
        if ($this->native->commit() !== true) {
            throw new RuntimeException('UC-108 commit failed');
        }
    }

    public function rollbackTransaction(): void
    {
        if ($this->native->rollback() !== true) {
            throw new RuntimeException('UC-108 rollback failed');
        }
    }

    private static function validateKey(string $key): void
    {
        if (!preg_match('/\AUC108:[0-9a-f]{58}\z/D', $key) || strlen($key) !== 64) {
            throw new InvalidArgumentException('UC-108 invalid lock key');
        }
    }

    private function scalarLockQuery(string $sql, string $types, array $values): ?int
    {
        $stmt = $this->native->prepare($sql);
        if (!is_object($stmt)) {
            throw new RuntimeException('UC-108 lock query unavailable');
        }
        try {
            $params = array_values($values);
            if ($stmt->bind_param($types, ...$params) !== true || $stmt->execute() !== true) {
                throw new RuntimeException('UC-108 lock query failed');
            }
            $value = null;
            if ($stmt->bind_result($value) !== true || $stmt->fetch() !== true) {
                throw new RuntimeException('UC-108 lock result unavailable');
            }
            if ($value === null) {
                return null;
            }
            if ($value !== 0 && $value !== 1 && $value !== '0' && $value !== '1') {
                throw new RuntimeException('UC-108 lock result invalid');
            }
            return (int)$value;
        } finally {
            $stmt->close();
        }
    }
}
