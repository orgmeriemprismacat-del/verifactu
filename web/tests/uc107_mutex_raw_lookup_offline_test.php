<?php
declare(strict_types=1);

/**
 * UC-107: synthetic case-sensitive WEB collation model for the shared mutex.
 * This is NOT a MySQL, concurrency, HTTP or UC107-FIN test.
 *
 * Run: php -n web/tests/uc107_mutex_raw_lookup_offline_test.php
 */
require_once __DIR__ . '/../app/inc/Uc107EnrollmentMutex.php';

final class Uc107CaseSensitiveLookupStore implements Uc107EnrollmentMutexStore
{
    /** @var list<array{dni:string,curs:string,any:int,mes:string}> */
    public array $existing = [];
    /** @var list<array{dni:string,curs:string,any:int,mes:string}> */
    public array $lookups = [];
    /** @var list<string> */
    public array $locks = [];
    public int $releases = 0;
    private ?string $held = null;

    public function databaseScope(): string { return 'web_dev'; }

    public function acquire(string $lockName, int $timeoutSeconds): bool
    {
        if ($this->held !== null) return false;
        $this->held = $lockName;
        $this->locks[] = $lockName;
        return true;
    }

    public function assertOwned(string $lockName): void
    {
        if ($this->held !== $lockName) {
            throw new RuntimeException('UC107_LOCK_OWNERSHIP_LOST');
        }
    }

    public function hasMatchingEnrollment(array $key): bool
    {
        $this->lookups[] = $key;
        // Models an exact/case-sensitive SQL lookup, independent of how
        // the advisory mutex groups overlapping academic identities.
        foreach ($this->existing as $stored) {
            if ($stored === $key) return true;
        }
        return false;
    }

    public function release(string $lockName): void
    {
        $this->assertOwned($lockName);
        $this->held = null;
        ++$this->releases;
    }
}

$passed = 0;
$check = static function (bool $ok, string $description) use (&$passed): void {
    if (!$ok) throw new LogicException('UC107_CASE_LOOKUP_FAIL: ' . $description);
    ++$passed;
};

$upper = ['dni' => 'AB123', 'curs' => 'TEA', 'any' => '2026', 'mes' => '10'];
$lower = ['dni' => 'ab123', 'curs' => 'tea', 'any' => '2026', 'mes' => '10'];
$check(
    Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($upper), 'web_dev')
        === Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($lower), 'web_dev'),
    'same canonical mutex excludes concurrent spelling variants'
);

$store = new Uc107CaseSensitiveLookupStore();
$store->existing[] = ['dni' => 'AB123', 'curs' => 'TEA', 'any' => 2026, 'mes' => '10'];
$writes = 0;
$result = Uc107EnrollmentMutex::run($store, $lower, static function () use (&$writes): array {
    ++$writes;
    return ['persisted' => true, 'id_insc' => 41];
});
$check($result['status'] === 'WRITE_ACKNOWLEDGED', 'case-distinct row is not false duplicate');
$check($writes === 1, 'case-distinct row permits precisely one callback');
$check($store->lookups[0] === ['dni' => 'ab123', 'curs' => 'tea', 'any' => 2026, 'mes' => '10'],
    'SQL lookup preserves original case with normalized integer year');
$check($store->releases === 1, 'lock released after acknowledged write');

$result = Uc107EnrollmentMutex::run($store, $upper, static function () use (&$writes): array {
    ++$writes;
    return ['persisted' => true];
});
$check($result['status'] === 'DUPLICATE', 'case-exact active enrollment blocks write');
$check($writes === 1, 'duplicate never invokes writer');
$check($store->releases === 2, 'duplicate still releases lock');
$check($store->locks[0] === $store->locks[1], 'case variants use same academic lock');

// The inverse matters too: uppercase input must not be rewritten before
// comparing to a row stored in lowercase on a binary WEB collation.
$inverse = new Uc107CaseSensitiveLookupStore();
$inverse->existing[] = ['dni' => 'ab123', 'curs' => 'tea', 'any' => 2026, 'mes' => '10'];
$inverseCalls = 0;
$inverseRun = Uc107EnrollmentMutex::run($inverse, $upper, static function () use (&$inverseCalls): array {
    ++$inverseCalls;
    return ['persisted' => true];
});
$check($inverseRun['status'] === 'WRITE_ACKNOWLEDGED', 'upper input is case-distinct from lower row');
$check($inverseCalls === 1, 'inverse case-distinct row invokes writer');
$check($inverse->lookups[0]['dni'] === 'AB123' && $inverse->lookups[0]['curs'] === 'TEA',
    'inverse SQL lookup has exact submitted uppercase identity');

$inverseRun = Uc107EnrollmentMutex::run($inverse, $lower, static function () use (&$inverseCalls): array {
    ++$inverseCalls;
    return ['persisted' => true];
});
$check($inverseRun['status'] === 'DUPLICATE', 'inverse exact match blocks write');
$check($inverseCalls === 1, 'inverse duplicate cannot invoke writer');

// Other identity dimensions and original type constraints remain unchanged.
$otherEdition = $upper;
$otherEdition['mes'] = '11';
$check(
    Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($otherEdition), 'web_dev')
        !== Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($upper), 'web_dev'),
    'different edition has distinct mutex'
);
$check(
    Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($upper), 'web_pre')
        !== Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($upper), 'web_dev'),
    'physical schema stays part of mutex identity'
);

echo "UC107 exact SQL lookup: {$passed} PASS, 0 FAIL (synthetic binary collation)\n";
