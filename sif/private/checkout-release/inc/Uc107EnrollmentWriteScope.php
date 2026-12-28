<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc107EnrollmentMutex.php');
require_once PrismaWebLayout::path('inc/Uc106EnrollmentAttemptJournal.php');

/**
 * Procedural writer adapter for the UC-107 mutex contract.
 * Same store/connection from pre-IDPAG through durable INSERT/COMMIT.
 * No destructor: cleanup errors must be observed before acknowledging success.
 */
final class Uc107EnrollmentWriteScope
{
    private bool $held = true;
    private ?string $attemptId = null;

    private function __construct(
        private Uc107EnrollmentMutexStore $store,
        private string $name,
        private string $database,
        private ?Uc106EnrollmentAttemptJournalContract $journal
    ) {}

    public static function begin(
        Uc107EnrollmentMutexStore $store,
        array $identity,
        int $timeoutSeconds = 5,
        ?Uc106EnrollmentAttemptJournalContract $journal = null,
        bool $automaticJournal = true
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
        $scope = self::acquire($store, $identity, $timeoutSeconds, $journal, $automaticJournal);
        try {
            $scope->assertOwned();
            if ($store->hasMatchingEnrollment($lookup)) {
                throw new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT');
            }
            $scope->assertOwned();
            $scope->startJournal();
            return $scope;
        } catch (Throwable $failure) {
            $scope->release($failure);
            throw $failure;
        }
    }

    /** Take the academic lock before checking a private, already committed replay. */
    public static function acquire(
        Uc107EnrollmentMutexStore $store,
        array $identity,
        int $timeoutSeconds = 5,
        ?Uc106EnrollmentAttemptJournalContract $journal = null,
        bool $automaticJournal = true
    ): self {
        if ($timeoutSeconds < 0 || $timeoutSeconds > 30) throw new InvalidArgumentException('UC107_INVALID_LOCK_TIMEOUT');
        $key = Uc107EnrollmentMutex::normalize($identity);
        $database = $store->databaseScope();
        $name = Uc107EnrollmentMutex::lockName($key, $database);
        if (!$store->acquire($name, $timeoutSeconds)) throw new RuntimeException('UC107_LOCK_UNAVAILABLE');
        try {
            if ($store instanceof Uc107MysqliEnrollmentMutexStore) {
                $store->acquireCourseEdition($name,$identity);
                if ($journal === null && $automaticJournal) $journal = new Uc106EnrollmentAttemptJournal($database);
            }
            return new self($store,$name,$database,$journal);
        } catch (Throwable $failure) {
            try {$store->release($name);}
            catch (Throwable $cleanup) {throw new Uc107LockCleanupException($failure,$cleanup);}
            throw $failure;
        }
    }

    /** A proven replay must not create a second operational attempt or SMTP job. */
    public function startJournal(): void
    {
        if ($this->journal !== null && $this->attemptId === null) {
            $this->assertOwned();
            $this->attemptId = $this->journal->start($this->name);
            $this->assertOwned();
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

    public function noteIdpag(int $idpag): void
    {
        if ($idpag <= 0) throw new RuntimeException('UC106_JOURNAL_INVALID_IDPAG');
        $this->assertOwned();
        if ($this->journal !== null && $this->attemptId !== null) {
            $this->journal->reserved($this->attemptId, $idpag);
            $this->assertOwned();
        }
    }

    /** Call after successful autocommit or explicit COMMIT, before any success response. */
    public function confirmPersisted(int $enrollmentId): void
    {
        if ($enrollmentId <= 0) {
            throw new RuntimeException('UC107_PERSISTENCE_NOT_CONFIRMED');
        }
        $this->assertOwned();
        if ($this->journal !== null && $this->attemptId !== null) {
            $this->journal->persisted($this->attemptId, $this->name, $enrollmentId);
            $this->assertOwned();
        }
        $this->release();
    }

    /** Release once; preserve both causes on operation + cleanup failure. */
    public function release(?Throwable $primaryFailure = null): void
    {
        $journalFailure = null;
        // Also record failures AFTER commit/unlock (e.g. SMTP or response
        // construction). Preserve known ID_INSC/IDPAG for reconciliation.
        if ($primaryFailure !== null && $this->journal !== null && $this->attemptId !== null) {
            try {
                $this->journal->review($this->attemptId, get_class($primaryFailure));
            } catch (Throwable $failure) {
                $journalFailure = new Uc106EnrollmentJournalFailure($primaryFailure, $failure);
            }
        }
        if (!$this->held) {
            if ($journalFailure !== null) throw $journalFailure;
            return;
        }
        $this->held = false;
        try {
            $this->store->release($this->name);
        } catch (Throwable $unlockFailure) {
            if ($journalFailure !== null || $primaryFailure !== null) {
                throw new Uc107LockCleanupException($journalFailure ?? $primaryFailure, $unlockFailure);
            }
            throw $unlockFailure;
        }
        if ($journalFailure !== null) throw $journalFailure;
    }
}


