<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc107EnrollmentMutex.php');

/** WEB write connection adapter; no direct writes or finance side effects. */
final class Uc107MysqliEnrollmentMutexStore implements Uc107EnrollmentConnectionBoundStore
{
    /** Refcount only this store's own edition locks, e.g. GRUP members sharing
     * an edition. Never borrow a named lock from another owner. */
    private array $editionByAcademic=[];
    private array $editionRefs=[];
    private array $editionProofs=[];

    /** Establish the CUR010 lease on the same mysqli session before a new
     * enrollment/receipt can be published. Only the explicitly native TALLER owner may use its own parent. */
    public function acquireCourseEdition(string $academic,array $identity):void
    {
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1') return;
        if ($this->databaseScope()!=='web_dev'||!$this->isOwnedBySession($academic))
            throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        $year=(string)$identity['any'];$month=(string)$identity['mes'];$course=(string)$identity['curs'];
        $parent=$this->editionRow($year,$month,$course);
        $taller=$parent===null;
        if ($taller) {
            if (!$this->tallerOnly||!$this->tallerParent($year,$month,$course))
                throw new RuntimeException('CUR010_EDITION_PARENT_MISSING',409);
            $state='1';
        } else [$year,$month,$course,$state]=$parent;
        $edition=sprintf('%s:%02d:%s',$year,(int)$month,$course);
        if (!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)
            || isset($this->editionByAcademic[$academic])) throw new RuntimeException('CUR010_EDITION',409);
        $name='cur010:'.substr(hash('sha256','edition:'.$edition),0,56);
        if (isset($this->editionRefs[$name])) {
            if (!$this->isOwnedBySession($name)) throw new RuntimeException('CUR010_EDITION_BUSY',409);
        } elseif (!$this->acquire($name,0)) throw new RuntimeException('CUR010_EDITION_BUSY',409);
        $this->editionRefs[$name]=($this->editionRefs[$name]??0)+1;
        $this->editionByAcademic[$academic]=$name;
        $this->editionProofs[$academic]=[$year,$month,$course,$parent,$taller];
        // Hold both leases until the native writer confirms its COMMIT.
        if ($this->editionRow($year,$month,$course)!==$parent||$state==='0'||($taller&&!$this->tallerParent($year,$month,$course)))
            throw new RuntimeException('CUR010_EDITION_EXCLUDED',409);
        $this->assertMarkerClear($year,$month,$course);
        $this->assertOwned($academic);
    }

    private function tallerParent(string $year,string $month,string $course):bool
    {
        $q=$this->db->prepare('SELECT CODI_CURS FROM info_taller WHERE `ANY`=? AND MES=? AND CODI_CURS=? AND ESTAT=1 AND DATAI>=CURRENT_DATE FOR SHARE');
        if (!$q) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        try {
            if (!$q->bind_param('sss',$year,$month,$course)||!$q->execute()||!$q->store_result())
                throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
            return $q->num_rows===1;
        } finally {$q->close();}
    }

    private function editionRow(string $year,string $month,string $course):?array
    {
        $q=$this->db->prepare('SELECT `ANY`,MES,CURS,ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE');
        if (!$q) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        try {
            if (!$q->bind_param('sss',$year,$month,$course)||!$q->execute()||!$q->store_result())
                throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
            if ($q->num_rows===0) return null;
            if ($q->num_rows!==1||!$q->bind_result($y,$m,$c,$state)||$q->fetch()!==true
                ||in_array(null,[$y,$m,$c,$state],true)) throw new RuntimeException('CUR010_EDITION',409);
            return array_map('strval',[$y,$m,$c,$state]);
        } finally {$q->close();}
    }

    private function metadataCount(string $sql):int
    {
        $r=$this->db->query($sql);
        if (!$r instanceof mysqli_result) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        try {$row=$r->fetch_row();if (!isset($row[0])) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);return (int)$row[0];}
        finally {$r->free();}
    }

    private function assertMarkerClear(string $year,string $month,string $course):void
    {
        if ($this->metadataCount("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")!==0)
            throw new RuntimeException('CUR010_ADMISSION_UNQUALIFIED',503);
        try {
            $q=$this->db->prepare('SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE');
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode()===1146&&$this->metadataCount("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_cur010_edition_admission'")===0)return;
            throw $e;
        }
        if (!$q) {
            if ($this->db->errno===1146&&$this->metadataCount("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_cur010_edition_admission'")===0)return;
            throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        }
        try {
            if (!$q->bind_param('sss',$year,$month,$course)||!$q->execute()||!$q->store_result())
                throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
            if ($q->num_rows!==0) throw new RuntimeException('CUR010_EDITION_EXCLUDED',409);
        } finally {$q->close();}
    }

    /**
     * Optional typed student identity for UC-087. Untyped legacy callers keep
     * the exact UC-107 read/lock behavior. The academic key is still coarse,
     * so documents with identical numbers cannot race past old writers.
     *
     * @param array{type:string,country:string,number:string}|null $student
     * @param array<string,array{type:string,country:string,number:string}> $studentsByDocument GRUP only; same legacy keys.
     */
    public function __construct(private mysqli $db, private ?array $student = null, private array $studentsByDocument = [], private bool $bufferCourseProofs = false, private bool $tallerOnly = false)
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
        if (!$this->isOwnedBySession($lockName)|| (isset($this->editionByAcademic[$lockName])&&!$this->isOwnedBySession($this->editionByAcademic[$lockName]))) {
            throw new RuntimeException('UC107_LOCK_OWNERSHIP_LOST');
        }
        if (isset($this->editionProofs[$lockName])) {
            [$y,$m,$c,$parent,$taller]=$this->editionProofs[$lockName];
            if ($this->editionRow($y,$m,$c)!==$parent||($taller&&!$this->tallerParent($y,$m,$c)))
                throw new RuntimeException('CUR010_EDITION_EXCLUDED',409);
            $this->assertMarkerClear($y,$m,$c);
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
            "AND (`INSC CURS`='0' OR `INSC CURS`='1') " .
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
        $edition=$this->editionByAcademic[$lockName]??null;
        $failure=null;
        try {$this->releaseLock($lockName);} catch (Throwable $e) {$failure=$e;}
        if ($edition!==null) {
            unset($this->editionByAcademic[$lockName],$this->editionProofs[$lockName]);
            if (--$this->editionRefs[$edition]===0) {
                unset($this->editionRefs[$edition]);
                try {$this->releaseLock($edition);}
                catch (Throwable $e) {if ($failure!==null) throw new Uc107LockCleanupException($failure,$e);throw $e;}
            }
        }
        if ($failure!==null) throw $failure;
    }

    private function releaseLock(string $lockName):void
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
