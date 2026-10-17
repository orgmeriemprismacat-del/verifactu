<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc107EnrollmentMutex.php';

/** WEB write connection adapter; no direct writes or finance side effects. */
final class Uc107MysqliEnrollmentMutexStore implements Uc107EnrollmentConnectionBoundStore
{
    public function __construct(private mysqli $db) {}

    /** Refuse a second mysqli handle even when both select the same WEB DB. */
    public function assertSameConnection(mysqli $db): void
    {
        if ($this->db !== $db) {
            throw new RuntimeException('UC107_WRITE_CONNECTION_CHANGED');
        }
    }

    public function databaseScope(): string
    {
        // Source of truth is the selected database on the write connection,
        // never SIF_ENV, the browser, or a second (potentially stale) handle.
        $stmt = $this->db->prepare('SELECT DATABASE()');
        if ($stmt === false) {
            throw new RuntimeException('UC107_DB_SCOPE_PREPARE_FAILED');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('UC107_DB_SCOPE_QUERY_FAILED');
            }
            $schema = null;
            if (!$stmt->bind_result($schema) || !$stmt->fetch()
                || !is_string($schema) || $schema === '') {
                throw new RuntimeException('UC107_DATABASE_NOT_SELECTED');
            }
            return $schema;
        } finally {
            $stmt->close();
        }
    }

    public function acquire(string $lockName, int $timeoutSeconds): bool
    {
        // MySQL 8 GET_LOCK is reentrant within the SAME connection. Refuse
        // nesting before GET_LOCK increments that connection's lock count.
        if ($this->isOwnedBySession($lockName)) {
            throw new RuntimeException('UC107_REENTRANT_LOCK_FORBIDDEN');
        }
        $stmt = $this->db->prepare('SELECT GET_LOCK(?, ?)');
        if ($stmt === false) {
            throw new RuntimeException('UC107_LOCK_PREPARE_FAILED');
        }
        try {
            if (!$stmt->bind_param('si', $lockName, $timeoutSeconds) || !$stmt->execute()) {
                throw new RuntimeException('UC107_LOCK_EXECUTION_FAILED');
            }
            $obtained = null;
            if (!$stmt->bind_result($obtained) || !$stmt->fetch()) {
                throw new RuntimeException('UC107_LOCK_RESULT_FAILED');
            }
            if ($obtained === null) {
                throw new RuntimeException('UC107_LOCK_DB_ERROR');
            }
            return (int) $obtained === 1;
        } finally {
            $stmt->close();
        }
    }

    public function assertOwned(string $lockName): void
    {
        if (!$this->isOwnedBySession($lockName)) {
            throw new RuntimeException('UC107_LOCK_OWNERSHIP_LOST');
        }
    }

    /** Lock owner must be THIS mysqli connection, not merely some connection. */
    private function isOwnedBySession(string $lockName): bool
    {
        $stmt = $this->db->prepare('SELECT COALESCE(IS_USED_LOCK(?), 0) = CONNECTION_ID()');
        if ($stmt === false) {
            throw new RuntimeException('UC107_LOCK_OWNER_PREPARE_FAILED');
        }
        try {
            if (!$stmt->bind_param('s', $lockName) || !$stmt->execute()) {
                throw new RuntimeException('UC107_LOCK_OWNER_QUERY_FAILED');
            }
            $owned = null;
            if (!$stmt->bind_result($owned) || !$stmt->fetch() || $owned === null) {
                throw new RuntimeException('UC107_LOCK_OWNER_UNCERTAIN');
            }
            return (int) $owned === 1;
        } finally {
            $stmt->close();
        }
    }

    public function hasMatchingEnrollment(array $key): bool
    {
        // A locking read sees the current committed state even if the caller's
        // connection already holds a REPEATABLE READ snapshot. No personal data returned.
        $stmt = $this->db->prepare(
            "SELECT ID FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=?\n" .
            "AND (`INSC CURS`='0' OR `INSC CURS`='1') LIMIT 1 FOR UPDATE"
        );
        if ($stmt === false) {
            throw new RuntimeException('UC107_LOOKUP_PREPARE_FAILED');
        }
        try {
            $dni = $key['dni'];
            $curs = $key['curs'];
            $any = $key['any'];
            $mes = $key['mes'];
            if (!$stmt->bind_param('ssis', $dni, $curs, $any, $mes) || !$stmt->execute()) {
                throw new RuntimeException('UC107_LOOKUP_EXECUTION_FAILED');
            }
            if (!$stmt->store_result()) {
                throw new RuntimeException('UC107_LOOKUP_RESULT_FAILED');
            }
            return $stmt->num_rows > 0;
        } finally {
            $stmt->close();
        }
    }

    public function release(string $lockName): void
    {
        $stmt = $this->db->prepare('SELECT RELEASE_LOCK(?)');
        if ($stmt === false) {
            throw new RuntimeException('UC107_UNLOCK_PREPARE_FAILED');
        }
        try {
            if (!$stmt->bind_param('s', $lockName) || !$stmt->execute()) {
                throw new RuntimeException('UC107_UNLOCK_EXECUTION_FAILED');
            }
            $released = null;
            if (!$stmt->bind_result($released) || !$stmt->fetch() || (int) $released !== 1) {
                throw new RuntimeException('UC107_UNLOCK_UNCERTAIN');
            }
        } finally {
            $stmt->close();
        }
    }
}
