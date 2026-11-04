<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/Uc107EnrollmentMutex.php';

final class FakeUc107MutexStore implements Uc107EnrollmentMutexStore
{
    public array $events = [];
    public bool $canAcquire = true;
    public bool $found = false;
    public bool $failLookup = false;
    public bool $owned = true;
    public bool $loseOwnerAfterLookup = false;
    public bool $failRelease = false;
    public string $scope = 'web_dev';
    public bool $changeScopeAfterLookup = false;
    public function databaseScope(): string { return $this->scope; }
    public function acquire(string $lockName, int $timeoutSeconds): bool
    {
        $this->events[] = 'lock';
        return $this->canAcquire;
    }
    public function assertOwned(string $lockName): void
    {
        $this->events[] = 'owned';
        if (!$this->owned) throw new RuntimeException('UC107_LOCK_OWNERSHIP_LOST');
    }
    public function hasMatchingEnrollment(array $key): bool
    {
        $this->events[] = 'query';
        if ($this->failLookup) throw new RuntimeException('sql unavailable');
        if ($this->loseOwnerAfterLookup) $this->owned = false;
        if ($this->changeScopeAfterLookup) $this->scope = 'web_pre';
        return $this->found;
    }
    public function release(string $lockName): void {
        $this->events[] = 'unlock';
        if ($this->failRelease) throw new RuntimeException('unlock unavailable');
    }
}

$n = 0;
$check = static function (bool $ok, string $what) use (&$n): void {
    ++$n;
    if (!$ok) throw new RuntimeException('FAIL ' . $what);
};
$id = ['dni'=>'  x123a  ', 'curs'=>' tea ', 'any'=>'2026', 'mes'=>'10'];
$normal = Uc107EnrollmentMutex::normalize($id);
$check($normal === ['dni'=>'X123A', 'curs'=>'TEA', 'any'=>2026, 'mes'=>'10'], 'normalization');
$hashed = Uc107EnrollmentMutex::lockName($normal, 'web_dev');
$check(strlen($hashed) <= 64 && !str_contains($hashed, 'X123A') && !str_contains($hashed, 'web_dev'), 'opaque bounded lock');
$check($hashed !== Uc107EnrollmentMutex::lockName($normal, 'web_pre'), 'same enrollment separated by WEB schema');
$check($hashed === Uc107EnrollmentMutex::lockName($normal, 'web_dev'), 'same selected WEB schema deterministic');
$check($hashed === Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize(['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10']), 'web_dev'), 'same business key');
$check($hashed !== Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize(['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'11']), 'web_dev'), 'different edition');
$check($hashed !== Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize(['dni'=>'X123B','curs'=>'TEA','any'=>2026,'mes'=>'10']), 'web_dev'), 'different identity');
$store = new FakeUc107MutexStore();
$called = 0;
$result = Uc107EnrollmentMutex::run($store, $id, function () use (&$called, $store): array {
    ++$called;
    $store->events[] = 'commit';
    return ['persisted'=>true,'id_insc'=>42];
});
$check($result['status'] === 'WRITE_ACKNOWLEDGED' && $called === 1, 'acknowledged callback');
$check($store->events === ['lock','owned','query','owned','commit','owned','unlock'], 'held until writer finishes');
$check($result['write_authorized'] === false, 'no fiscal or functional authorization');
$store = new FakeUc107MutexStore(); $store->found = true;
$result = Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; return ['persisted'=>true]; });
$check($result['status'] === 'DUPLICATE' && $called === 1, 'duplicate blocked by existing active enrollment');
$check($store->events === ['lock','owned','query','unlock'], 'candidate releases');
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
    $check($store->events === ['lock','owned','query','unlock'], 'db failure unlock');
}
$store = new FakeUc107MutexStore();
try {
    Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; throw new RuntimeException('smtp uncertain'); });
    throw new RuntimeException('FAIL should throw');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'smtp uncertain' && $called === 2, 'writer failure propagated');
    $check($store->events === ['lock','owned','query','owned','unlock'], 'writer failure unlock');
}
$store = new FakeUc107MutexStore(); $store->owned = false;
try {
    Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; return ['persisted'=>true]; });
    throw new LogicException('expected ownership loss');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_LOCK_OWNERSHIP_LOST', 'lost owner before lookup');
    $check($store->events === ['lock','owned','unlock'] && $called === 2, 'no writer without owner');
}
$store = new FakeUc107MutexStore(); $store->loseOwnerAfterLookup = true;
try {
    Uc107EnrollmentMutex::run($store, $id, function () use (&$called): array { ++$called; return ['persisted'=>true]; });
    throw new LogicException('expected loss during lookup');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_LOCK_OWNERSHIP_LOST', 'lost owner after lookup');
    $check($store->events === ['lock','owned','query','owned','unlock'] && $called === 2, 'no writer after lock loss');
}
$store = new FakeUc107MutexStore();
try {
    Uc107EnrollmentMutex::run($store, $id, static function () use ($store): array {
        $store->owned = false;
        return ['persisted' => true];
    });
    throw new LogicException('expected uncertain commit');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_LOCK_OWNERSHIP_LOST', 'commit not acknowledged after lock loss');
    $check($store->events === ['lock','owned','query','owned','owned','unlock'], 'lost owner still attempts cleanup');
}
$store = new FakeUc107MutexStore();
try {
    Uc107EnrollmentMutex::run($store, $id, static fn () => ['persisted'=>false]);
    throw new RuntimeException('FAIL should throw');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_PERSISTENCE_NOT_CONFIRMED', 'uncertain persist');
    $check($store->events === ['lock','owned','query','owned','owned','unlock'], 'uncertain persist unlock');
}
// A selected-DB switch during read/write must not be mistaken for a safe commit.
$store = new FakeUc107MutexStore(); $store->changeScopeAfterLookup = true;
try {
    Uc107EnrollmentMutex::run($store, $id, static fn () => ['persisted' => true]);
    throw new LogicException('expected DB switch detection');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_DATABASE_SCOPE_CHANGED', 'DB switch before write refused');
    $check($store->events === ['lock','owned','query','owned','unlock'], 'DB switch never calls writer');
}
$store = new FakeUc107MutexStore();
try {
    Uc107EnrollmentMutex::run($store, $id, static function () use ($store): array {
        $store->scope = 'web_pre';
        return ['persisted' => true];
    });
    throw new LogicException('expected DB switch during commit');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'UC107_DATABASE_SCOPE_CHANGED', 'DB switch after write is uncertain');
    $check($store->events === ['lock','owned','query','owned','owned','unlock'], 'DB switch cleanup attempted');
}
foreach (['', "\0", str_repeat('x', 257)] as $badScope) {
    $store = new FakeUc107MutexStore(); $store->scope = $badScope;
    try {
        Uc107EnrollmentMutex::run($store, $id, static fn () => ['persisted' => true]);
        throw new LogicException('expected invalid WEB schema');
    } catch (RuntimeException $expected) {
        $check($expected->getMessage() === 'UC107_DATABASE_SCOPE_INVALID', 'invalid DB scope rejected before lock');
        $check($store->events === [], 'invalid scope has no side effects');
    }
}
// Release failure must block a successful return (persisted write is uncertain).
$store = new FakeUc107MutexStore(); $store->failRelease = true;
try {
    Uc107EnrollmentMutex::run($store, $id, static fn (): array => ['persisted' => true]);
    throw new LogicException('expected unlock failure');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'unlock unavailable', 'unlock failure blocks success');
    $check($store->events === ['lock','owned','query','owned','owned','unlock'], 'unlock after completed writer');
}
// If the callback fails AND cleanup fails, preserve both independently.
$store = new FakeUc107MutexStore(); $store->failRelease = true;
try {
    Uc107EnrollmentMutex::run($store, $id, static function (): array {
        throw new RuntimeException('smtp uncertain');
    });
    throw new LogicException('expected dual failure');
} catch (Uc107LockCleanupException $expected) {
    $check($expected->getMessage() === 'UC107_UNLOCK_FAILED_AFTER_ERROR', 'dual failure is typed');
    $check($expected->getPrevious()?->getMessage() === 'smtp uncertain', 'primary SMTP failure retained');
    $check($expected->unlockFailure()->getMessage() === 'unlock unavailable', 'unlock failure retained');
    $check($store->events === ['lock','owned','query','owned','unlock'], 'dual failure tried cleanup');
}
// A disconnected MySQL session can fail ownership and then fail unlock too.
$store = new FakeUc107MutexStore(); $store->owned = false; $store->failRelease = true;
try {
    Uc107EnrollmentMutex::run($store, $id, static fn (): array => ['persisted' => true]);
    throw new LogicException('expected connection+unlock error');
} catch (Uc107LockCleanupException $expected) {
    $check($expected->getPrevious()?->getMessage() === 'UC107_LOCK_OWNERSHIP_LOST', 'lost lock retained as primary');
    $check($expected->unlockFailure()->getMessage() === 'unlock unavailable', 'secondary loss retained');
    $check($store->events === ['lock','owned','unlock'], 'no writer after lost connection');
}
// A pre-existing enrollment should not be returned as REVIEW if unlock fails.
$store = new FakeUc107MutexStore(); $store->found = true; $store->failRelease = true;
try {
    Uc107EnrollmentMutex::run($store, $id, static fn (): array => ['persisted' => true]);
    throw new LogicException('expected unlock error on review');
} catch (RuntimeException $expected) {
    $check($expected->getMessage() === 'unlock unavailable', 'unlock failure blocks review');
    $check($store->events === ['lock','owned','query','unlock'], 'review path cleanup attempted');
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

// UC-087: the WEB enrollment column and lock must agree for foreign docs.
$longStudentId = str_repeat('P', 30);
$longNormalized = Uc107EnrollmentMutex::normalize([
    'dni'=>$longStudentId, 'curs'=>'TEA', 'any'=>'2026', 'mes'=>'10'
]);
$check($longNormalized['dni'] === $longStudentId, 'UC087 30-character document accepted');
try {
    Uc107EnrollmentMutex::normalize([
        'dni'=>str_repeat('P',31), 'curs'=>'TEA', 'any'=>'2026', 'mes'=>'10'
    ]);
    throw new RuntimeException('FAIL: UC087 long academic ID accepted');
} catch (InvalidArgumentException $expected) {
    $check($expected->getMessage() === 'UC107_INVALID_LENGTH', 'UC087 31-character document rejected');
}
echo "UC107 mutex offline PASS $n assertions\n";
