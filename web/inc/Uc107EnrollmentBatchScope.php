<?php
declare(strict_types=1);
require_once __DIR__ . '/Uc107EnrollmentWriteScope.php';

/** PACK components use the SAME locks as individual enrollments, in a global order. */
final class Uc107EnrollmentBatchScope
{
    private array $scopes = [];
    private function __construct() {}

    public static function begin(Uc107EnrollmentMutexStore $store, array $identities): self
    {
        if (count($identities) < 1 || count($identities) > 500) {
            throw new InvalidArgumentException('UC107_INVALID_BATCH');
        }
        $ordered = [];
        $database = $store->databaseScope();
        foreach ($identities as $identity) {
            $name = Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($identity), $database);
            if (isset($ordered[$name])) throw new RuntimeException('UC107_DUPLICATE_BATCH_COMPONENT');
            $ordered[$name] = $identity;
        }
        ksort($ordered, SORT_STRING);
        $batch = new self();
        try {
            foreach ($ordered as $identity) {
                $batch->scopes[] = Uc107EnrollmentWriteScope::begin($store, $identity, 5, null, false);
            }
            $batch->assertOwned();
            return $batch;
        } catch (Throwable $failure) {
            $batch->release($failure);
            throw $failure;
        }
    }

    public function assertOwned(): void
    {
        if ($this->scopes === []) throw new RuntimeException('UC107_WRITE_SCOPE_CLOSED');
        foreach ($this->scopes as $scope) $scope->assertOwned();
    }

    public function confirmPersisted(int $lastId): void
    {
        if ($lastId <= 0) throw new RuntimeException('UC107_PERSISTENCE_NOT_CONFIRMED');
        $this->assertOwned();
        $this->release();
    }

    public function release(?Throwable $primary = null): void
    {
        $failure = $primary;
        $cleanupFailed = false;
        foreach (array_reverse($this->scopes) as $scope) {
            try { $scope->release($failure); }
            catch (Throwable $cleanup) { $failure = $cleanup; $cleanupFailed = true; }
        }
        $this->scopes = [];
        if ($cleanupFailed) throw $failure;
    }
}
