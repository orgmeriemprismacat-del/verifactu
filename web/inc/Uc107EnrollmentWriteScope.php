<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc107EnrollmentMutex.php';

/**
 * Procedural writer adapter for the UC-107 mutex contract.
 * Same store/connection from pre-IDPAG through durable INSERT/COMMIT.
 * No destructor: cleanup errors must be observed before acknowledging success.
 */
final class Uc107EnrollmentWriteScope
{
    private bool $held = true;

    private function __construct(
        private Uc107EnrollmentMutexStore $store,
        private string $name,
        private string $database
    ) {}

    public static function begin(
        Uc107EnrollmentMutexStore $store,
        array $identity,
        int $timeoutSeconds = 5
    ): self {
        if ($timeoutSeconds < 0 || $timeoutSeconds > 30) {
            throw new InvalidArgumentException('UC107_INVALID_LOCK_TIMEOUT');
        }
        $key = Uc107EnrollmentMutex::normalize($identity);
        // Hash a canonical key for exclusion, but let SQL compare the actual
        // values to be inserted. Uppercasing a lookup would miss existing rows
        // on a case-sensitive schema (the coarser lock is harmless there).
        $lookup = [
            'dni' => (string) $identity['dni'],
            'curs' => (string) $identity['curs'],
            'any' => $key['any'],
            'mes' => (string) $identity['mes'],
        ];
        $database = $store->databaseScope();
        $name = Uc107EnrollmentMutex::lockName($key, $database);
        if (!$store->acquire($name, $timeoutSeconds)) {
            throw new RuntimeException('UC107_LOCK_UNAVAILABLE');
        }
        $scope = new self($store, $name, $database);
        try {
            $scope->assertOwned();
            if ($store->hasMatchingEnrollment($lookup)) {
                throw new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT');
            }
            $scope->assertOwned();
            return $scope;
        } catch (Throwable $failure) {
            $scope->release($failure);
            throw $failure;
        }
    }

    public function assertOwned(): void
    {
        if (!$this->held) {
            throw new RuntimeException('UC107_WRITE_SCOPE_CLOSED');
        }
        $this->store->assertOwned($this->name);
        if ($this->store->databaseScope() !== $this->database) {
            throw new RuntimeException('UC107_DATABASE_SCOPE_CHANGED');
        }
    }

    /** Call after successful autocommit or explicit COMMIT, before any success response. */
    public function confirmPersisted(int $enrollmentId): void
    {
        if ($enrollmentId <= 0) {
            throw new RuntimeException('UC107_PERSISTENCE_NOT_CONFIRMED');
        }
        $this->assertOwned();
        $this->release();
    }

    /** Release once; preserve both causes on operation + cleanup failure. */
    public function release(?Throwable $primaryFailure = null): void
    {
        if (!$this->held) {
            return;
        }
        $this->held = false;
        try {
            $this->store->release($this->name);
        } catch (Throwable $unlockFailure) {
            if ($primaryFailure !== null) {
                throw new Uc107LockCleanupException($primaryFailure, $unlockFailure);
            }
            throw $unlockFailure;
        }
    }
}
