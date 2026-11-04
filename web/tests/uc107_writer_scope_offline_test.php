<?php
declare(strict_types=1);
// PENDENT · FINAL DEL DESENVOLUPAMENT. Synthetic model, never a MySQL/HTTP test.
require_once __DIR__ . '/../app/inc/Uc107EnrollmentWriteScope.php';

final class ScopeModelState
{
    public array $locks = [];
    public array $rows = [];
}
final class ScopeModelStore implements Uc107EnrollmentMutexStore
{
    public string $database = 'web_dev';
    public bool $releaseFails = false;
    public int $releases = 0;
    public array $events = [];
    public function __construct(public ScopeModelState $state, public string $session) {}
    public function databaseScope(): string { return $this->database; }
    public function acquire(string $name, int $timeout): bool
    {
        $this->events[] = 'acquire';
        if (isset($this->state->locks[$name])) return false;
        $this->state->locks[$name] = $this->session;
        return true;
    }
    public function assertOwned(string $name): void
    {
        $this->events[] = 'owned';
        if (($this->state->locks[$name] ?? null) !== $this->session) {
            throw new RuntimeException('UC107_LOCK_OWNERSHIP_LOST');
        }
    }
    public function hasMatchingEnrollment(array $key): bool
    {
        $this->events[] = 'lookup';
        return isset($this->state->rows[$this->database][json_encode($key)]);
    }
    public function release(string $name): void
    {
        $this->events[] = 'release';
        ++$this->releases;
        if ($this->releaseFails) throw new RuntimeException('UC107_UNLOCK_UNCERTAIN');
        unset($this->state->locks[$name]);
    }
}
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    ++$checks;
    if (!$ok) throw new LogicException($label);
};
$fails = static function (callable $action, string $message) use ($check): Throwable {
    try { $action(); } catch (RuntimeException $e) {
        $check($e->getMessage() === $message, 'expected ' . $message);
        return $e;
    }
    throw new LogicException('missing exception ' . $message);
};
$identity = ['dni' => 'X123A', 'curs' => 'TEA', 'any' => '2026', 'mes' => '10'];
$state = new ScopeModelState();
$a = new ScopeModelStore($state, 'A');
$b = new ScopeModelStore($state, 'B');
$first = Uc107EnrollmentWriteScope::begin($a, $identity);
$check($a->events === ['acquire', 'owned', 'lookup', 'owned'], 'lookup under lock before writer');
$fails(fn() => Uc107EnrollmentWriteScope::begin($b, $identity, 0), 'UC107_LOCK_UNAVAILABLE');
$check(!in_array('lookup', $b->events, true), 'contender never reaches writer lookup');
$state->rows['web_dev'][json_encode(Uc107EnrollmentMutex::normalize($identity))] = true;
$first->confirmPersisted(71);
$check($state->locks === [] && $a->releases === 1, 'durable result releases once');
$first->release();
$check($a->releases === 1, 'cleanup does not decrement a lock twice');
$fails(fn() => Uc107EnrollmentWriteScope::begin($b, $identity), 'UC107_EXISTING_ACTIVE_ENROLLMENT');
$check($b->releases === 1 && $state->locks === [], 'duplicate releases before refusal');
$b->database = 'web_pre';
$pre = Uc107EnrollmentWriteScope::begin($b, $identity);
$pre->confirmPersisted(72);
$check($b->releases === 2, 'DEV row does not block PRE');

$state = new ScopeModelState();
$a = new ScopeModelStore($state, 'A');
$scope = Uc107EnrollmentWriteScope::begin($a, $identity);
$fails(fn() => $scope->confirmPersisted(0), 'UC107_PERSISTENCE_NOT_CONFIRMED');
$check(count($state->locks) === 1, 'invalid acknowledgement requires caller cleanup');
$a->database = 'web_pre';
$fails(fn() => $scope->assertOwned(), 'UC107_DATABASE_SCOPE_CHANGED');
$scope->release();
$fails(fn() => $scope->assertOwned(), 'UC107_WRITE_SCOPE_CLOSED');

$a = new ScopeModelStore(new ScopeModelState(), 'A');
$scope = Uc107EnrollmentWriteScope::begin($a, $identity);
$a->state->locks = [];
$fails(fn() => $scope->confirmPersisted(73), 'UC107_LOCK_OWNERSHIP_LOST');
$scope->release();

$a = new ScopeModelStore(new ScopeModelState(), 'A');
$scope = Uc107EnrollmentWriteScope::begin($a, $identity);
$a->releaseFails = true;
$primary = new RuntimeException('SYNTHETIC_COMMIT_UNCERTAIN');
$failure = $fails(fn() => $scope->release($primary), 'UC107_UNLOCK_FAILED_AFTER_ERROR');
$check($failure instanceof Uc107LockCleanupException && $failure->getPrevious() === $primary
    && $failure->unlockFailure()->getMessage() === 'UC107_UNLOCK_UNCERTAIN', 'both failure causes preserved');
$scope->release();
$check($a->releases === 1, 'failed unlock never retried as successful acknowledgement');

$a = new ScopeModelStore(new ScopeModelState(), 'A');
$scope = Uc107EnrollmentWriteScope::begin($a, $identity);
$a->releaseFails = true;
$fails(fn() => $scope->confirmPersisted(74), 'UC107_UNLOCK_UNCERTAIN');

// Case-sensitive schema model: mutex canonicalization must not rewrite the SQL lookup.
$caseState = new ScopeModelState();
$lowerIdentity = array_replace($identity, ['curs' => 'tea']);
$caseKey = ['dni' => 'X123A', 'curs' => 'tea', 'any' => 2026, 'mes' => '10'];
$caseState->rows['web_dev'][json_encode($caseKey)] = true;
$caseStore = new ScopeModelStore($caseState, 'CASE');
$fails(fn() => Uc107EnrollmentWriteScope::begin($caseStore, $lowerIdentity), 'UC107_EXISTING_ACTIVE_ENROLLMENT');
$upper = Uc107EnrollmentWriteScope::begin($caseStore, $identity);
$upper->confirmPersisted(75);
$check($caseState->locks === [], 'coarser lock preserves distinct SQL case-sensitive identities');

require_once __DIR__ . '/../app/inc/Uc107EnrollmentBatchScope.php';
$batchState = new ScopeModelState();
$batchStore = new ScopeModelStore($batchState, 'BATCH');
$personB = array_replace($identity, ['dni' => 'Y456B']);
$batch = Uc107EnrollmentBatchScope::begin($batchStore, [$personB, $identity]);
$names = array_keys($batchState->locks);
$sortedNames = $names; sort($sortedNames, SORT_STRING);
$check(count($names) === 2 && $names === $sortedNames, 'multiple members/components lock in deterministic order');
$batchStore->database = 'web_pre';
$fails(fn() => $batch->assertOwned(), 'UC107_DATABASE_SCOPE_CHANGED');
$batch->release(new RuntimeException('SYNTHETIC_SCHEMA_SWITCH'));
$check($batchState->locks === [], 'schema switch fails closed and releases every batch lock');
$batchStore->database = 'web_dev';
$batch = Uc107EnrollmentBatchScope::begin($batchStore, [$personB, $identity]);
// Scope-only model: no receipts and no product transaction exist here.
// Claiming success must now fail closed; the full receipt model exercises
// the real positive multi-participant acknowledgment path.
$fails(fn() => $batch->confirmPersisted(99), 'UC107_BATCH_RECEIPT_INCOMPLETE');
$batch->release();
$check($batchState->locks === [], 'unstarted batch cannot acknowledge but can release safely');
$expectDuplicate = false;
try { Uc107EnrollmentBatchScope::begin($batchStore, [$identity, $identity]); }
catch (RuntimeException $e) { $expectDuplicate = $e->getMessage() === 'UC107_DUPLICATE_BATCH_COMPONENT'; }
$check($expectDuplicate && $batchState->locks === [], 'duplicate component refused without partial acquisition');

// Structural checks on the real endpoints; no endpoint or external dependency runs.
foreach (['enviarInscripcio.php', 'enviarInscripcioAfiliat.php', 'enviarInscripcioTaller.php'] as $file) {
    $source = file_get_contents(__DIR__ . '/../ajax/' . $file);
    $lock = strpos($source, 'Uc107EnrollmentWriteScope::acquire(');
    $replay = strpos($source, '$uc107Attempt->begin(');
    $start = strpos($source, '$uc107Attempt->start()');
    $allocate = strpos($source, '$connexio->reserveIdPag()');
    $checkpoint = strpos($source, '$uc107Attempt->recordIdpag(');
    $insert = strpos($source, '$insertBD = "INSERT INTO inscripcions');
    $receipt = strpos($source, '$uc107Attempt->complete(');
    $commit = strpos($source, '$connexio->commitTransaction()');
    $ack = strrpos($source, '$uc107Scope->confirmPersisted(');
    $reply = strpos($source, 'echo $hashIdInserit;');
    $check($lock !== false && $lock < $replay && $replay < $start && $start < $allocate
        && $allocate < $checkpoint && $checkpoint < $insert && $insert < $receipt
        && $receipt < $commit && $commit < $ack && $ack < $reply, 'durable receipt and write ordering');
    $check(str_contains($source, '$uc107Scope->confirmPersisted($uc107Attempt->enrollmentId())'), 'replay releases before returning');
    $check(!str_contains($source, '$_GET'), 'no capability or personal data in GET');
    $check(str_contains($source, 'PublicWebMutationAuthorization::assertSameOriginAjax()'), 'same-origin POST');
    $check(!str_contains($source, '->num_rows()'), 'native mysqli contract');
}
echo "UC107 writer scope offline: {$checks} checks PASS (synthetic only)\n";
