<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/Uc107EnrollmentMutex.php';

final class FakeUc107MutexStore implements Uc107EnrollmentMutexStore
{
    public array $events = [];
    public bool $canAcquire = true;
    public bool $found = false;
    public bool $failLookup = false;
    public function acquire(string $lockName, int $timeoutSeconds): bool
    {
        $this->events[] = 'lock';
        return $this->canAcquire;
    }
    public function hasMatchingEnrollment(array $key): bool
    {
        $this->events[] = 'query';
        if ($this->failLookup) throw new RuntimeException('sql unavailable');
        return $this->found;
    }
    public function release(string $lockName): void { $this->events[] = 'unlock'; }
}

$n = 0;
$check = static function (bool $ok, string $what) use (&$n): void {
    ++$n;
    if (!$ok) throw new RuntimeException('FAIL ' . $what);
};
$id = ['dni'=>'  x123a  ', 'curs'=>' tea ', 'any'=>'2026', 'mes'=>'10'];
$normal = Uc107EnrollmentMutex::normalize($id);
$check($normal === ['dni'=>'X123A', 'curs'=>'TEA', 'any'=>2026, 'mes'=>'10'], 'normalization');
$hashed = Uc107EnrollmentMutex::lockName($normal);
$check(strlen($hashed) <= 64 && !str_contains($hashed, 'X123A'), 'opaque bounded lock');
$check($hashed === Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize(['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10'])), 'same business key');
$check($hashed !== Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize(['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'11'])), 'different edition');
$check($hashed !== Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize(['dni'=>'X123B','curs'=>'TEA','any'=>2026,'mes'=>'10'])), 'different identity');
$store = new FakeUc107MutexStore();
$called = 0;
$result = Uc107EnrollmentMutex::run($store, $id, function () use (&$called, $store): array {
    ++$called;
    $store->events[] = 'commit';
    return ['persisted'=>true,'id_insc'=>42];
});
$check($result['status'] === 'WRITE_ACKNOWLEDGED' && $called === 1, 'acknowledged callback');
$check($store->events === ['lock','query','commit','unlock'], 'held until writer finishes');
$check($result['write_authorized'] === false, 'no fiscal or functional authorization');
$store = new FakeUc107MutexStore(); $store->found = true;
$result = Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; return ['persisted'=>true]; });
$check($result['status'] === 'REVIEW_REQUIRED' && $called === 1, 'duplicate fail-closed');
$check($store->events === ['lock','query','unlock'], 'candidate releases');
$store = new FakeUc107MutexStore(); $store->canAcquire = false;
$result = Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; return []; });
$check($result['status'] === 'RETRY_LATER' && $called === 1, 'timeout blocks writer');
$check($store->events === ['lock'], 'no unlock after failed lock');
$store = new FakeUc107MutexStore(); $store->failLookup = true;
try {
    Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; return []; });
    throw new RuntimeException('FAIL should throw');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'sql unavailable' && $called === 1, 'db errors fail-closed');
    $check($store->events === ['lock','query','unlock'], 'db failure unlock');
}
$store = new FakeUc107MutexStore();
try {
    Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; throw new RuntimeException('smtp uncertain'); });
    throw new RuntimeException('FAIL should throw');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'smtp uncertain' && $called === 2, 'writer failure propagated');
    $check($store->events === ['lock','query','unlock'], 'writer failure unlock');
}
$store = new FakeUc107MutexStore();
try {
    Uc107EnrollmentMutex::run($store, $id, static fn () => ['persisted'=>false]);
    throw new RuntimeException('FAIL should throw');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_PERSISTENCE_NOT_CONFIRMED', 'uncertain persist');
    $check($store->events === ['lock','query','unlock'], 'uncertain persist unlock');
}
foreach ([['dni'=>''],['any'=>'20A6'], ['dni'=>['wrong']],['mes'=>"\0"],['curs'=>str_repeat('x',11)],['dni'=>'Á1234'],['curs'=>'TÉA']] as $bad) {
    $store = new FakeUc107MutexStore();
    try {
        Uc107EnrollmentMutex::run($store, array_replace($id, $bad), static fn () => ['persisted'=>true]);
        throw new RuntimeException('FAIL should throw');
    } catch (InvalidArgumentException $expected) {
        $check($store->events === [], 'validation before IO');
    }
}
try { Uc107EnrollmentMutex::run(new FakeUc107MutexStore(), $id, static fn () => [], 31); throw new RuntimeException('FAIL timeout'); }
catch (InvalidArgumentException $expected) { $check(true, 'invalid timeout'); }
echo "UC107 mutex offline PASS $n assertions\n";
