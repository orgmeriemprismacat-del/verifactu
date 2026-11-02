<?php
require_once __DIR__ . '/../app/Uc108AtomicEnrollment.php';

final class FakeUc108Db {
    public array $events = [];
    public ?string $failOn = null;
    public ?string $key = null;

    private function record(string $event): void {
        $this->events[] = $event;
        if ($this->failOn === $event) {
            throw new RuntimeException('injected failure: ' . $event);
        }
    }
    public function reserveNamedLock(string $key, int $timeout): void {
        $this->key = $key;
        $this->record('lock');
    }
    public function beginTransaction(): void { $this->record('begin'); }
    public function commitTransaction(): void { $this->record('commit'); }
    public function rollbackTransaction(): void { $this->record('rollback'); }
    public function releaseNamedLock(string $key): void {
        if ($key !== $this->key) { throw new RuntimeException('lock mismatch'); }
        $this->record('unlock');
    }
    public function work(): void { $this->record('work'); }
}

$checks = [];
$check = function(string $name, bool $pass) use (&$checks): void { $checks[] = [$name, $pass]; };
$lock = Uc108AtomicEnrollment::lockName('TN1', 'NIF/NIE', '12.345.678-Z');
$check('opaque 64-char named lock', strlen($lock) === 64 && str_starts_with($lock, 'UC108:') && !str_contains($lock, '12345678'));
$check('NIF formatting canonicalized', $lock === Uc108AtomicEnrollment::lockName('TN1', 'NIF/NIE', '12345678Z'));
$check('distinct course different lock', $lock !== Uc108AtomicEnrollment::lockName('TN2', 'NIF/NIE', '12345678Z'));
$check('distinct document type different lock', $lock !== Uc108AtomicEnrollment::lockName('TN1', 'Altres', '12345678Z'));
$check('different document different lock', $lock !== Uc108AtomicEnrollment::lockName('TN1', 'NIF/NIE', '12345679S'));

foreach ([['', 'NIF/NIE', '123'], ['TN1', 'UNKNOWN', '123'], ['TN1', 'NIF/NIE', '']] as $identity) {
    $thrown = false;
    try { Uc108AtomicEnrollment::lockName(...$identity); } catch (InvalidArgumentException $e) { $thrown = true; }
    $check('invalid identity refused '.json_encode($identity), $thrown);
}

$db = new FakeUc108Db();
$result = Uc108AtomicEnrollment::run($db, 'TN1', 'NIF/NIE', '12345678Z', function(FakeUc108Db $db): string {
    $db->work();
    return 'CREATED';
});
$check('success result only after commit', $result === 'CREATED');
$check('success: lock then tx then work then commit then unlock', $db->events === ['lock', 'begin', 'work', 'commit', 'unlock']);
$check('passed lock matches deterministic identity', $db->key === $lock);

foreach ([
    'lock' => ['lock'],
    'begin' => ['lock', 'begin', 'unlock'],
    'work' => ['lock', 'begin', 'work', 'rollback', 'unlock'],
    'commit' => ['lock', 'begin', 'work', 'commit', 'rollback', 'unlock'],
] as $fail => $expected) {
    $db = new FakeUc108Db();
    $db->failOn = $fail;
    $raised = false;
    try {
        Uc108AtomicEnrollment::run($db, 'TN1', 'NIF/NIE', '12345678Z', function(FakeUc108Db $db) { $db->work(); });
    } catch (RuntimeException $e) { $raised = true; }
    $check('exception propagated '.$fail, $raised);
    $check('cleanup ordering '.$fail, $db->events === $expected);
}

$db = new FakeUc108Db();
$callbackCount = 0;
$thrown = false;
try {
    Uc108AtomicEnrollment::run($db, 'TN1', 'NIF/NIE', '12345678Z', function() use (&$callbackCount) { $callbackCount++; }, -1);
} catch (InvalidArgumentException $e) { $thrown = true; }
$check('negative timeout refused before lock', $thrown && $db->events === [] && $callbackCount === 0);

$db = new FakeUc108Db();
$db->failOn = 'rollback';
$raised = false;
try {
    Uc108AtomicEnrollment::run($db, 'TN1', 'NIF/NIE', '12345678Z', function() { throw new RuntimeException('work broke'); });
} catch (RuntimeException $e) { $raised = $e instanceof Uc108AtomicOutcomeException && $e->outcome === 'ROLLBACK_UNCERTAIN' && $e->getPrevious()?->getMessage() === 'work broke'; }
$check('rollback failure reported without losing originating exception', $raised);
$check('unlock attempted after rollback failure', $db->events === ['lock', 'begin', 'rollback', 'unlock']);

$failures = array_values(array_filter($checks, fn($pair) => !$pair[1]));
foreach ($checks as [$name, $pass]) { echo ($pass ? 'PASS ' : 'FAIL ') . $name . "\n"; }
echo 'UC-108 atomic enrollment: ' . (count($checks) - count($failures)) . '/' . count($checks) . " checks\n";
exit($failures ? 1 : 0);
