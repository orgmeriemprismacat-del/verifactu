<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc107EnrollmentMutex.php');

/** WEB write connection adapter; no direct writes or finance side effects. */
final class Uc107MysqliEnrollmentMutexStore implements Uc107EnrollmentConnectionBoundStore
{
    /**
     * Optional typed student identity for UC-087. Untyped legacy callers keep
     * the exact UC-107 read/lock behavior. The academic key is still coarse,
     * so documents with identical numbers cannot race past old writers.
     *
     * @param array{type:string,country:string,number:string}|null $student
     * @param array<string,array{type:string,country:string,number:string}> $studentsByDocument GRUP only; same legacy keys.
     */
    public function __construct(private mysqli $db, private ?array $student = null, private array $studentsByDocument = [], private bool $bufferCourseProofs = false)
    {
        if ($student !== null) {
            foreach (['type', 'country', 'number'] as $field) {
                if (!is_string($student[$field] ?? null) || trim($student[$field]) === '') {
                    throw new InvalidArgumentException('UC087_TYPED_IDENTITY_REQUIRED');
                }
            }
        }
        if (count($studentsByDocument) > 500 || ($student !== null && $studentsByDocument !== [])) {
            throw new InvalidArgumentException('UC087_TYPED_IDENTITY_MAP_INVALID');
        }
        foreach ($studentsByDocument as $number => $entry) {
            if (!is_array($entry) || ($entry['number'] ?? null) !== (string) $number
                || !is_string($entry['type'] ?? null) || trim($entry['type']) === ''
                || !is_string($entry['country'] ?? null) || trim($entry['country']) === '') {
                throw new InvalidArgumentException('UC087_TYPED_IDENTITY_MAP_INVALID');
            }
        }
    }

    /** Refuse a second mysqli handle even when both select the same WEB DB. */
    public function assertSameConnection(mysqli $db): void
    {
        if ($this->db !== $db) {
            throw new RuntimeException('UC107_WRITE_CONNECTION_CHANGED');
        }
    }

    /**
     * CURS only: small named-lock/scope SELECTs are single-row reads. Buffer
     * their complete result BEFORE fetch so mysqlnd cannot keep this mysqli
     * link in FETCHING_RESULTS before the later INSERT.
     *
     * Default false preserves PACK/GRUP/USOC/TALLER behavior.
     * Do not consume another statement's result or alter transaction state.
     */
    private function bufferCourseProof(mysqli_stmt $statement): void
    {
        if ($this->bufferCourseProofs && !$statement->store_result()) {
            throw new RuntimeException('UC107_COURSE_PROOF_BUFFER_FAILED');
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
            $this->bufferCourseProof($stmt);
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
            $this->bufferCourseProof($stmt);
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
            $this->bufferCourseProof($stmt);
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
        $student = $this->student;
        if ($this->studentsByDocument !== []) {
            $student = $this->studentsByDocument[$key['dni']] ?? null;
            if ($student === null) throw new RuntimeException('UC087_TYPED_IDENTITY_MAP_MISSING');
        }
        if ($student !== null) {
            if ($student['number'] !== $key['dni']) {
                throw new RuntimeException('UC087_TYPED_IDENTITY_NUMBER_CHANGED');
            }
            return $this->hasMatchingTypedEnrollment($key, $student);
        }
        // A locking read sees the current committed state even if the caller's
        // connection already holds a REPEATABLE READ snapshot. No personal data returned.
        $stmt = $this->db->prepare(
            "SELECT ID FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=?\n" .
            "AND (`INSC CURS`='0' OR `INSC CURS`='1' OR (`INSC CURS` IS NULL AND OBSERVACIONS='REGAL SIF PENDENT')) LIMIT 1 FOR UPDATE"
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

    /**
     * Both typed and legacy writers use exactly the SAME old UC-107 lock.
     * The typed path distinguishes a same-number type/country collision
     * explicitly but does NOT authorize creating two academic identities
     * with that number: UC-107 receipts still use the legacy key.
     *
     * Only call under an owned UC-107 named lock on this mysqli connection.
     */
    private function hasMatchingTypedEnrollment(array $key, array $student): bool
    {
        $stmt = $this->db->prepare(
            "SELECT TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT FROM inscripcions " .
            "WHERE DNI=? AND CURS=? AND ANY=? AND MES=? " .
            "AND (`INSC CURS`='0' OR `INSC CURS`='1' OR (`INSC CURS` IS NULL AND OBSERVACIONS='REGAL SIF PENDENT')) " .
            "LIMIT 2 FOR UPDATE"
        );
        if ($stmt === false) throw new RuntimeException('UC087_COLLISION_LOOKUP_PREPARE_FAILED');
        try {
            $dni = $key['dni'];
            $course = $key['curs'];
            $year = $key['any'];
            $edition = $key['mes'];
            if (!$stmt->bind_param('ssis', $dni, $course, $year, $edition)
                || !$stmt->execute()) {
                throw new RuntimeException('UC087_COLLISION_LOOKUP_FAILED');
            }
            $this->bufferCourseProof($stmt);
            $type = null; $issuer = null;
            if (!$stmt->bind_result($type, $issuer)) {
                throw new RuntimeException('UC087_COLLISION_LOOKUP_RESULT_FAILED');
            }
            $found = false;
            while (($fetched = $stmt->fetch()) === true) {
                $found = true;
                self::assertDocumentCompatible($student, $type, $issuer);
            }
            // fetch() uses null for EOF and false for a failed read. A failed
            // or partial result cannot authorize a new enrollment, even when
            // the driver has not populated errno.
            if ($fetched !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC087_COLLISION_LOOKUP_RESULT_FAILED');
            }
            return $found;
        } finally {
            $stmt->close();
        }
    }

    /**
     * Pure classification; unknown legacy type/country retains legacy
     * duplicate protection, never demands a physical ID review.
     */
    public static function assertDocumentCompatible(
        array $declared,
        mixed $storedType,
        mixed $storedIssuer
    ): void {
        if ($storedType === null && $storedIssuer === null) return;
        if (!is_string($storedType) || !is_string($storedIssuer)
            || !hash_equals($declared['type'], $storedType)
            || !hash_equals($declared['country'], $storedIssuer)) {
            throw new RuntimeException('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION');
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
            $this->bufferCourseProof($stmt);
            $released = null;
            if (!$stmt->bind_result($released) || !$stmt->fetch() || (int) $released !== 1) {
                throw new RuntimeException('UC107_UNLOCK_UNCERTAIN');
            }
        } finally {
            $stmt->close();
        }
    }
}
