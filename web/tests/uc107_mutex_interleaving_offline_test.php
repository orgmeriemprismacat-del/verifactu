<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/Uc107EnrollmentMutex.php';

/** Deterministic two-request interleaving; NOT a MySQL concurrency test. */
final class Uc107SharedFakeDatabase
{
    public array $locks = [];
    public array $enrollments = [];
}
final class Uc107SharedFakeMutexStore implements Uc107EnrollmentMutexStore
{
    public function __construct(private Uc107SharedFakeDatabase $db, private string $scope = 'web_dev') {}
    public function databaseScope(): string { return $this->scope; }
    public function acquire(string $lockName, int $timeoutSeconds): bool
    {
        if (isset($this->db->locks[$lockName])) return false;
        $this->db->locks[$lockName] = true;
        return true;
    }
    public function assertOwned(string $lockName): void
    {
        if (!isset($this->db->locks[$lockName])) throw new RuntimeException('UC107_FAKE_LOCK_LOST');
    }
    public function hasMatchingEnrollment(array $key): bool
    {
        return !empty($this->db->enrollments[Uc107EnrollmentMutex::lockName($key, $this->scope)]);
    }
    public function release(string $lockName): void
    {
        if (!isset($this->db->locks[$lockName])) throw new RuntimeException('FAKE_NOT_LOCKED');
        unset($this->db->locks[$lockName]);
    }
}
$asserts = 0;
$check = static function (bool $ok, string $description) use (&$asserts): void {
    ++$asserts;
    if (!$ok) throw new RuntimeException('UC107_FAIL_' . $description);
};
$base = ['dni' => 'X12345A', 'curs' => 'TEA', 'any' => '2026', 'mes' => '10'];
$otherEdition = array_replace($base, ['mes' => '11']);
$db = new Uc107SharedFakeDatabase();
$first = new Uc107SharedFakeMutexStore($db);
$second = new Uc107SharedFakeMutexStore($db);
$callbackSecond = 0;
$fiber = new Fiber(static function () use ($first, $db, $base): array {
    return Uc107EnrollmentMutex::run($first, $base, static function () use ($db, $base): array {
        Fiber::suspend('BEFORE_COMMIT');
        $db->enrollments[Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($base), 'web_dev')] = true;
        return ['persisted' => true, 'id_insc' => 11];
    });
});
$check($fiber->start() === 'BEFORE_COMMIT', 'first_suspended_inside_guard');
$check(count($db->locks) === 1 && $db->enrollments === [], 'first_not_committed_but_holds_lock');
$blocked = Uc107EnrollmentMutex::run($second, $base, static function () use (&$callbackSecond): array {
    ++$callbackSecond;
    return ['persisted' => true];
}, 0);
$check($blocked['status'] === 'RETRY_LATER', 'second_cannot_enter_during_first_write');
$check($callbackSecond === 0, 'second_writer_not_called');
$third = new Uc107SharedFakeMutexStore($db, 'web_pre');
$thirdResult = Uc107EnrollmentMutex::run($third, $base, static function () use ($db, $base): array {
    $db->enrollments[Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($base), 'web_pre')] = true;
    return ['persisted' => true, 'id_insc' => 13];
}, 0);
$check($thirdResult['status'] === 'WRITE_ACKNOWLEDGED', 'same identity in web_pre is independent');
$check(count($db->locks) === 1, 'other schema leaves web_dev lock held');
$check(count($db->enrollments) === 1, 'pre schema records distinct enrollment');
$other = Uc107EnrollmentMutex::run($second, $otherEdition, static function () use ($db, $otherEdition): array {
    $db->enrollments[Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($otherEdition), 'web_dev')] = true;
    return ['persisted' => true, 'id_insc' => 12];
});
$check($other['status'] === 'WRITE_ACKNOWLEDGED', 'other_edition_is_independent');
$check(count($db->locks) === 1, 'second_edition_released_only_its_lock');
$fiber->resume();
$check($fiber->isTerminated(), 'first_completed');
$check($fiber->getReturn()['status'] === 'WRITE_ACKNOWLEDGED', 'first_commit_ack');
$check(count($db->enrollments) === 3, 'web_pre and two web_dev editions separate');
$check(count($db->locks) === 0, 'all_locks_released');
$after = Uc107EnrollmentMutex::run($second, $base, static function () use (&$callbackSecond): array {
    ++$callbackSecond;
    return ['persisted' => true];
});
$check($after['status'] === 'DUPLICATE', 'retry_detects_committed_duplicate');
$check($callbackSecond === 0, 'retry_never_rewrites');
echo "UC107 mutex interleaving offline PASS {$asserts} assertions\n";
