<?php
declare(strict_types=1);
// Deliberately refuse a runtime with the real mysqli extension. No DB access.
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    fwrite(STDERR, "Run in the isolated CLI runtime without mysqli. No test was executed.\n");
    exit(2);
}

final class mysqli
{
    public int $connect_errno = 0;
    public static array $rows = [];
    public static array $connections = [];
    public static string $engine = 'InnoDB';
    public static array $enrollment = [700, '00000000T', 'ABC', '2026', '10'];
    public function __construct(...$args) { self::$connections[] = $args[3]; }
    public function set_charset(string $value): bool { return $value === 'utf8mb4'; }
    public function autocommit(bool $value): bool { return $value; }
    public function prepare(string $sql): Uc106JournalStatement { return new Uc106JournalStatement($sql); }
    public function close(): void {}
}

final class Uc106JournalStatement
{
    public int $affected_rows = 0;
    public int $num_rows = 0;
    private array $params = [];
    private array $result = [];
    private array $bindings = [];
    public function __construct(private string $sql) {}
    public function bind_param(string $types, &...$args): bool { $this->params = $args; return true; }
    public function execute(): bool
    {
        $sql = preg_replace('/\s+/', ' ', trim($this->sql));
        $p = $this->params;
        if (str_starts_with($sql, 'SELECT ENGINE')) {
            $this->result = [mysqli::$engine];
        } elseif (str_starts_with($sql, 'INSERT INTO course_enrollment_attempt_journal')) {
            mysqli::$rows[$p[0]] = ['lock' => $p[1], 'state' => 'STARTED', 'id' => null, 'idpag' => null];
            $this->affected_rows = 1;
        } elseif (str_starts_with($sql, 'SELECT IDPAG')) {
            if ($p[0] === 710) $this->result = mysqli::$enrollment;
        } elseif (str_contains($sql, 'SET IDPAG=?')) {
            if (isset(mysqli::$rows[$p[1]]) && mysqli::$rows[$p[1]]['state'] === 'STARTED'
                && mysqli::$rows[$p[1]]['idpag'] === null) {
                mysqli::$rows[$p[1]]['idpag'] = $p[0]; $this->affected_rows = 1;
            }
        } elseif (str_contains($sql, "SET STATE='PERSISTED'")) {
            $row = mysqli::$rows[$p[2]] ?? null;
            if ($row && $row['lock'] === $p[3] && $row['state'] === 'STARTED' && $row['idpag'] === $p[4]) {
                mysqli::$rows[$p[2]] = array_replace($row, ['state' => 'PERSISTED', 'id' => $p[0], 'idpag' => $p[1]]);
                $this->affected_rows = 1;
            }
        } elseif (str_contains($sql, "SET STATE='REVIEW_REQUIRED'")) {
            if (isset(mysqli::$rows[$p[1]])) {
                mysqli::$rows[$p[1]]['state'] = 'REVIEW_REQUIRED';
                mysqli::$rows[$p[1]]['error_kind'] = $p[0];
                $this->affected_rows = 1;
            }
        } else { throw new RuntimeException('Unexpected SQL in journal fixture'); }
        $this->num_rows = $this->result === [] ? 0 : 1;
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(&...$values): bool
    {
        foreach ($values as &$value) $this->bindings[] =& $value;
        return true;
    }
    public function fetch(): bool
    {
        if (!$this->result) return false;
        foreach ($this->result as $i => $value) $this->bindings[$i] = $value;
        $this->result = [];
        return true;
    }
    public function close(): void {}
}

require dirname(__DIR__) . '/app/inc/Uc107EnrollmentWriteScope.php';

final class Uc106JournalMutexFixture implements Uc107EnrollmentMutexStore
{
    public bool $owned = true;
    public bool $duplicate = false;
    public bool $unlockFails = false;
    public array $log = [];
    public function databaseScope(): string { return 'sif_legacy_test_uc106'; }
    public function acquire(string $lockName, int $timeoutSeconds): bool { $this->log[] = 'lock'; return true; }
    public function assertOwned(string $lockName): void
    { if (!$this->owned) throw new RuntimeException('LOST'); }
    public function hasMatchingEnrollment(array $key): bool { return $this->duplicate; }
    public function release(string $lockName): void
    { $this->log[] = 'unlock'; if ($this->unlockFails) throw new RuntimeException('UNLOCK'); }
}
final class Uc106JournalFixture implements Uc106EnrollmentAttemptJournalContract
{
    public array $log = [];
    public bool $startFails = false;
    public bool $persistFails = false;
    public bool $reviewFails = false;
    public function start(string $lockKey): string
    { $this->log[] = 'start'; if ($this->startFails) throw new RuntimeException('START'); return str_repeat('a', 32); }
    public function reserved(string $attemptId, int $idpag): void { $this->log[] = 'reserved:' . $idpag; }
    public function persisted(string $attemptId, string $lockKey, int $enrollmentId): void
    { $this->log[] = 'persisted:' . $enrollmentId; if ($this->persistFails) throw new RuntimeException('PERSIST'); }
    public function review(string $attemptId, string $errorKind): void
    { $this->log[] = 'review:' . $errorKind; if ($this->reviewFails) throw new RuntimeException('JOURNAL'); }
}

$checks = 0;
function check(bool $condition): void
{ global $checks; if (!$condition) throw new RuntimeException('Assertion ' . ($checks + 1) . ' failed'); ++$checks; }
function thrown(callable $run): Throwable
{ try { $run(); } catch (Throwable $error) { return $error; } throw new RuntimeException('Expected exception'); }
$identity = ['dni' => '00000000T', 'curs' => 'ABC', 'any' => '2026', 'mes' => '10'];
$old = [];
foreach (['SIF_ENV' => 'test', 'WEB_DB_NAME' => 'sif_legacy_test_uc106', 'WEB_DB_HOST' => '127.0.0.1',
    'WEB_DB_USER' => 'synthetic', 'WEB_DB_PASSWORD' => 'synthetic', 'WEB_DB_PORT' => '3306'] as $key => $value) {
    $old[$key] = getenv($key); putenv($key . '=' . $value);
}
try {
    $lock = Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($identity), 'sif_legacy_test_uc106');
    $journal = new Uc106EnrollmentAttemptJournal('sif_legacy_test_uc106');
    $attempt = $journal->start($lock);
    check((bool) preg_match('/^[a-f0-9]{32}$/D', $attempt));
    check(mysqli::$rows[$attempt]['state'] === 'STARTED');
    $journal->reserved($attempt, 700);
    check(mysqli::$rows[$attempt]['idpag'] === 700);
    $journal->persisted($attempt, $lock, 710);
    check(mysqli::$rows[$attempt]['state'] === 'PERSISTED');
    check(mysqli::$rows[$attempt]['id'] === 710);
    $journal->review($attempt, 'RuntimeException');
    check(mysqli::$rows[$attempt]['state'] === 'REVIEW_REQUIRED');
    check(mysqli::$rows[$attempt]['id'] === 710 && mysqli::$rows[$attempt]['idpag'] === 700);
    check(count(mysqli::$connections) === 4);
    $journal->review($attempt, 'email@example.invalid or a token');
    check(mysqli::$rows[$attempt]['error_kind'] === 'Throwable');
    $other = $journal->start($lock);
    check(thrown(fn () => $journal->persisted($other, $lock, 710))->getMessage() === 'UC106_JOURNAL_COMMIT_NOT_RECORDED');
    check(mysqli::$rows[$other]['state'] === 'STARTED');
    $journal->reserved($other, 700);
    mysqli::$enrollment[1] = '11111111H';
    check(thrown(fn () => $journal->persisted($other, $lock, 710))->getMessage() === 'UC106_JOURNAL_SOURCE_MISMATCH');
    mysqli::$enrollment[1] = '00000000T';
    mysqli::$engine = 'MyISAM';
    $before = count(mysqli::$rows);
    check(thrown(fn () => $journal->start($lock))->getMessage() === 'UC106_JOURNAL_REQUIRES_INNODB');
    check(count(mysqli::$rows) === $before);
    mysqli::$engine = 'InnoDB';
    check(thrown(fn () => (new Uc106EnrollmentAttemptJournal('web_dev'))->start($lock))->getMessage() === 'UC106_JOURNAL_DATABASE_MISMATCH');
    Uc106EnrollmentAttemptJournal::requireMailConfirmed(new class { public function enviat(): bool { return true; } });
    ++$checks;
    check(thrown(fn () => Uc106EnrollmentAttemptJournal::requireMailConfirmed(new class {
        public function enviat(): bool { return false; }
    }))->getMessage() === 'UC106_SMTP_UNCONFIRMED');
    check(thrown(fn () => Uc106EnrollmentAttemptJournal::requireMailConfirmed(new stdClass()))->getMessage() === 'UC106_SMTP_UNCONFIRMED');
    $mock = new class {
        public function enviat(): bool { return false; }
        public function obtenirError(): string { return 'DEV_SMTP_MOCK_NOT_SENT'; }
    };
    check(thrown(fn () => Uc106EnrollmentAttemptJournal::requireMailConfirmed($mock))->getMessage() === 'UC106_SMTP_UNCONFIRMED');
    $beforeMode = getenv('WEB_DEV_SMTP_MODE');
    putenv('SIF_ENV=development'); putenv('WEB_DEV_SMTP_MODE=mock');
    Uc106EnrollmentAttemptJournal::requireMailConfirmed($mock); ++$checks;
    putenv('SIF_ENV=test');
    $beforeMode === false ? putenv('WEB_DEV_SMTP_MODE') : putenv('WEB_DEV_SMTP_MODE=' . $beforeMode);

    $store = new Uc106JournalMutexFixture(); $fake = new Uc106JournalFixture();
    $scope = Uc107EnrollmentWriteScope::begin($store, $identity, 5, $fake);
    check($fake->log === ['start']);
    $scope->noteIdpag(700); $scope->confirmPersisted(710);
    check($fake->log === ['start','reserved:700','persisted:710']);
    check($store->log === ['lock','unlock']);
    $scope->release(new RuntimeException('sensitive SMTP text must not reach journal'));
    check($fake->log === ['start','reserved:700','persisted:710','review:RuntimeException']);
    check($store->log === ['lock','unlock']);
    $store = new Uc106JournalMutexFixture(); $fake = new Uc106JournalFixture(); $fake->startFails = true;
    check(thrown(fn () => Uc107EnrollmentWriteScope::begin($store, $identity, 5, $fake))->getMessage() === 'START');
    check($store->log === ['lock','unlock']);
    $store = new Uc106JournalMutexFixture(); $fake = new Uc106JournalFixture(); $fake->persistFails = true;
    $scope = Uc107EnrollmentWriteScope::begin($store, $identity, 5, $fake);
    $scope->noteIdpag(700);
    $failure = thrown(fn () => $scope->confirmPersisted(710));
    check($store->log === ['lock']);
    $scope->release($failure);
    check($store->log === ['lock','unlock']);
    check(end($fake->log) === 'review:RuntimeException');
    $store = new Uc106JournalMutexFixture(); $fake = new Uc106JournalFixture();
    $scope = Uc107EnrollmentWriteScope::begin($store, $identity, 5, $fake);
    $fake->reviewFails = true; $store->unlockFails = true;
    $primary = new RuntimeException('PRIMARY');
    $both = thrown(fn () => $scope->release($primary));
    check($both instanceof Uc107LockCleanupException);
    check($both->getPrevious() instanceof Uc106EnrollmentJournalFailure);
    check($both->getPrevious()->getPrevious() === $primary);
    check($both->getPrevious()->journalFailure->getMessage() === 'JOURNAL');
    check($both->unlockFailure()->getMessage() === 'UNLOCK');
    check($store->log === ['lock','unlock']);
    $store = new Uc106JournalMutexFixture(); $store->duplicate = true; $fake = new Uc106JournalFixture();
    check(thrown(fn () => Uc107EnrollmentWriteScope::begin($store, $identity, 5, $fake))->getMessage() === 'UC107_EXISTING_ACTIVE_ENROLLMENT');
    check($fake->log === []);
    check($store->log === ['lock','unlock']);
    echo "$checks PASS / 0 FAIL (mysqli fixture + scope fixture; no DB/SMTP)\n";
} finally {
    foreach ($old as $key => $value) { $value === false ? putenv($key) : putenv($key . '=' . $value); }
}
