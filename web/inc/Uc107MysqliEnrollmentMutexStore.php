<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc107EnrollmentMutex.php';

/** WEB write connection adapter; no direct writes or finance side effects. */
final class Uc107MysqliEnrollmentMutexStore implements Uc107EnrollmentMutexStore
{
    public function __construct(private mysqli $db) {}

    public function acquire(string $lockName, int $timeoutSeconds): bool
    {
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
