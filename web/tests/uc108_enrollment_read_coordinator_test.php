<?php
require_once dirname(__DIR__) . '/app/Uc108AtomicEnrollment.php';
require_once dirname(__DIR__) . '/app/Uc108EnrollmentReadCoordinator.php';

// Narrow fake of the query collaborator; the real lock/transaction implementation
// is loaded above. Database SQL statements have their own 34-case test suite.
final class Uc108LegacyRegistrationReadModel {
    public static array $queue = [];
    public static array $events = [];
    public static function inspect(object $db, array $command): array {
        self::$events[] = 'inspect';
        $db->events[] = 'inspect';
        if (self::$queue === []) { throw new LogicException('Unexpected query'); }
        $next = array_shift(self::$queue);
        if ($next instanceof Throwable) { throw $next; }
        return $next;
    }
}
final class FakeUc108CoordinatorDb {
    public array $events = [];
    public ?string $key = null;
    public int $timeout = -1;
    public ?string $fail = null;
    public function reserveNamedLock(string $key, int $timeout): void {
        $this->key = $key;
        $this->timeout = $timeout;
        $this->call('lock');
    }
    public function beginTransaction(): void { $this->call('begin'); }
    public function commitTransaction(): void { $this->call('commit'); }
    public function rollbackTransaction(): void { $this->call('rollback'); }
    public function releaseNamedLock(string $key): void {
        if ($key !== $this->key) { throw new LogicException('lock key mismatch'); }
        $this->call('unlock');
    }
    private function call(string $event): void {
        $this->events[] = $event;
        if ($this->fail === $event) { throw new RuntimeException('error:' . $event); }
    }
}
$cmd = ['tastetRoute' => '/tastets/test-a', 'documentType' => 'NIF/NIE', 'document' => '12.345.678-Z', 'claimedCourseCode' => 'TASTET1'];
$candidate = ['decision' => 'CANDIDATE_UNVERIFIED', 'courseCode' => 'TASTET1'];
$checks = [];
$check = static function (string $label, bool $ok) use (&$checks): void { $checks[] = [$label, $ok]; };
$run = static function(array $responses, ?string $failure = null, int $timeout=10) use ($cmd): array {
    Uc108LegacyRegistrationReadModel::$queue = $responses;
    Uc108LegacyRegistrationReadModel::$events = [];
    $db = new FakeUc108CoordinatorDb();
    $db->fail = $failure;
    try { $result = Uc108EnrollmentReadCoordinator::inspect($db, $cmd, $timeout); $thrown = null; }
    catch (Throwable $e) { $result = null; $thrown = $e; }
    return [$db, $result, $thrown, Uc108LegacyRegistrationReadModel::$queue];
};

[$db, $r, $err, $remaining] = $run([$candidate, $candidate]);
$check('preflight then lock, tx, recheck, commit, unlock', $db->events === ['inspect','lock','begin','inspect','commit','unlock']);
$check('rechecked candidate explicitly forbids INSERT', $r['decision'] === 'CANDIDATE_UNVERIFIED' && $r['writeAllowed'] === false && $r['phase'] === 'UNDER_LOCK');
$check('both inspections consumed', $remaining === []);
$check('trusted course-derived lock opaque', $db->key === Uc108AtomicEnrollment::lockName('TASTET1', 'NIF/NIE', '12345678Z') && !str_contains($db->key, '12345678'));
$check('timeout forwarded to connection', $db->timeout === 10);
$check('document and command unchanged', $cmd['document'] === '12.345.678-Z');

foreach (['DUPLICATE_ACTIVE','REVIEW_INACTIVE_REGISTRATION','REVIEW_UNKNOWN_ENROLLMENT_STATE','REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING','REJECT_COURSE_MISMATCH'] as $decision) {
    [$db, $r, $err] = $run([['decision'=>$decision]]);
    $check('preflight '.$decision.' avoids locking', $r['decision'] === $decision && $r['phase'] === 'PREFLIGHT_ONLY' && $r['writeAllowed'] === false && $db->events === ['inspect']);
}
foreach (['DUPLICATE_ACTIVE','REVIEW_INACTIVE_REGISTRATION','REVIEW_MULTIPLE_REGISTRATIONS','REVIEW_COURSE_NOT_UNIQUE_OR_INACTIVE'] as $decision) {
    [$db, $r, $err] = $run([$candidate, ['decision'=>$decision]]);
    $check('recheck '.$decision.' supersedes preflight', $r['decision'] === $decision && $r['phase'] === 'UNDER_LOCK' && $r['writeAllowed'] === false);
    $check('recheck '.$decision.' releases after commit', $db->events === ['inspect','lock','begin','inspect','commit','unlock']);
}
[$db, $r] = $run([$candidate, ['decision'=>'REJECT_COURSE_MISMATCH']]);
$check('course drift with browser claim triggers review', $r['decision'] === 'REVIEW_COURSE_CHANGED_UNDER_LOCK');
[$db, $r] = $run([$candidate, ['decision'=>'CANDIDATE_UNVERIFIED','courseCode'=>'TASTET2']]);
$check('course drift without browser claim triggers review', $r['decision'] === 'REVIEW_COURSE_CHANGED_UNDER_LOCK');
[$db, $r] = $run([$candidate, ['decision'=>'CANDIDATE_UNVERIFIED']]);
$check('missing recheck course is not write permission', $r['decision'] === 'REVIEW_COURSE_CHANGED_UNDER_LOCK');
[$db, $r] = $run([['decision'=>'CANDIDATE_UNVERIFIED']]);
$check('missing preflight course skips lock', $r['decision'] === 'REVIEW_INVALID_PREFLIGHT' && $db->events === ['inspect']);
[$db, $r] = $run([['decision'=>'ODD_STATE']]);
$check('unknown preflight maps to review without writes', $r['decision'] === 'REVIEW_INVALID_PREFLIGHT' && $r['writeAllowed'] === false && $db->events === ['inspect']);
[$db, $r] = $run([$candidate, ['decision'=>'ODD_STATE']]);
$check('unknown locked decision maps to review', $r['decision'] === 'REVIEW_INVALID_RECHECK' && $r['writeAllowed'] === false && $r['phase'] === 'UNDER_LOCK');
[$db, $r, $err] = $run([$candidate,$candidate], 'begin');
$check('begin failure aborts before recheck', $err instanceof RuntimeException && $db->events === ['inspect','lock','begin','unlock']);
[$db, $r, $err] = $run([$candidate,$candidate], 'commit');
$check('commit failure triggers rollback', $err instanceof RuntimeException && $db->events === ['inspect','lock','begin','inspect','commit','rollback','unlock']);
[$db, $r, $err] = $run([$candidate,new RuntimeException('read error')]);
$check('query failure triggers rollback and unlock', $err instanceof RuntimeException && $db->events === ['inspect','lock','begin','inspect','rollback','unlock']);
[$db, $r, $err] = $run([$candidate,$candidate], 'lock');
$check('GET_LOCK failure skips tx and unlock', $err instanceof RuntimeException && $db->events === ['inspect','lock']);
[$db, $r, $err] = $run([$candidate,$candidate], null, -1);
$check('negative timeout fails before lock', $err instanceof InvalidArgumentException && $db->events === ['inspect']);
[$db, $r, $err] = $run([$candidate,$candidate], null, 4);
$check('custom timeout transmitted', $err === null && $db->timeout === 4);
[$db, $r, $err] = $run([new RuntimeException('preflight failed')]);
$check('preflight failure never attempts transaction', $err instanceof RuntimeException && $db->events === ['inspect']);
$fail = array_values(array_filter($checks, static fn($c) => !$c[1]));
foreach ($checks as [$label, $ok]) { echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; }
echo 'UC-108 read coordinator: ' . (count($checks)-count($fail)) . '/' . count($checks) . " checks\n";
exit($fail ? 1 : 0);
