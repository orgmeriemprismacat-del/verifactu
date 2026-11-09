<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/Uc107EnrollmentWriteScope.php');
require_once PrismaWebLayout::path('inc/Uc107EnrollmentReceipt.php');

/** PACK components use the SAME locks as individual enrollments, in a global order. */
final class Uc107EnrollmentBatchScope
{
    private array $scopes = [];
    private array $identities = [];
    private array $receipts = [];
    /** Academic lock name => positive ID_INSC actually passed to the receipt writer. */
    private array $completed = [];
    private Uc107EnrollmentMutexStore $store;
    private string $database;
    private int $idpag = 0;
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
        $batch->identities = $ordered;
        $batch->store = $store;
        $batch->database = $database;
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
        // Batch member locks must all protect the same physical WEB schema.
        // Never let a connection switch DB and still acknowledge an IDPAG/COMMIT.
        if ($this->store->databaseScope() !== $this->database) {
            throw new RuntimeException('UC107_DATABASE_SCOPE_CHANGED');
        }
        foreach ($this->scopes as $scope) $scope->assertOwned();
    }

    public function confirmPersisted(int $lastId): void
    {
        if ($lastId <= 0) throw new RuntimeException('UC107_PERSISTENCE_NOT_CONFIRMED');
        $ids = array_values($this->completed);
        // A positive but unrelated lastInsertId must not acknowledge the batch.
        // Nor may distinct participants reuse the same enrollment ID.
        // The caller must still call this ONLY after a durable product COMMIT.
        if ($this->receipts === [] || $this->idpag <= 0
            || count($ids) !== count($this->receipts)
            || count(array_unique($ids, SORT_NUMERIC)) !== count($ids)
            || ($ids[count($ids) - 1] ?? null) !== $lastId) {
            throw new RuntimeException('UC107_BATCH_RECEIPT_INCOMPLETE');
        }
        $this->assertOwned();
        $this->release();
    }

    /** Product replay is handled by its original journal BEFORE this new-attempt path. */
    public function startReceipts(mysqli $db, string $channel, string $requestKey, string $payloadHash): void
    {
        $this->assertOwned();
        if (!$this->store instanceof Uc107EnrollmentConnectionBoundStore) {
            throw new RuntimeException('UC107_WRITE_CONNECTION_PROOF_REQUIRED');
        }
        $this->store->assertSameConnection($db);
        if (!in_array($channel, ['PACK','GRUP'], true) || strlen($requestKey) < 32
            || preg_match('/^[a-f0-9]{64}$/D', $payloadHash) !== 1 || $this->receipts !== []) {
            throw new RuntimeException('UC107_INVALID_BATCH_RECEIPT');
        }
        foreach ($this->identities as $name => $identity) {
            $receipt = new Uc107EnrollmentReceipt($db, $this->database, $identity, $channel, [
                'payloadHash' => $payloadHash,
                'requestToken' => hash('sha256', $requestKey . '|' . $name),
            ]);
            // Never issue an alternate product confirmation token from a component.
            // An existing or uncertain receipt requires the original product replay/review.
            if ($receipt->begin('') !== null) throw new RuntimeException('UC107_BATCH_REVIEW_REQUIRED');
            $this->receipts[$name] = $receipt;
        }
        // A partial failure must not strand prior participants with durable
        // STARTED claims when no IDPAG or SMTP has yet been attempted.
        Uc107EnrollmentReceipt::startBatch($db, array_values($this->receipts));
    }

    public function recordIdpag(int $idpag): void
    {
        $this->assertOwned();
        if ($idpag <= 0 || $this->receipts === []) throw new RuntimeException('UC107_INVALID_BATCH_RECEIPT');
        foreach ($this->receipts as $receipt) $receipt->recordIdpag($idpag);
        $this->idpag = $idpag;
    }

    /** In the product's enrollment transaction, immediately after each INSERT. */
    public function completeReceipt(array $identity, int $id): void
    {
        $this->assertOwned();
        $name = Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($identity), $this->database);
        // Reject a duplicate ID_INSC *before* changing another participant's
        // durable receipt; academic keys are not interchangeable.
        if (!isset($this->receipts[$name]) || isset($this->completed[$name])
            || $this->idpag <= 0 || $id <= 0
            || in_array($id, $this->completed, true)) {
            throw new RuntimeException('UC107_INVALID_BATCH_RECEIPT');
        }
        $this->receipts[$name]->completeComponent($this->idpag, $id);
        $this->completed[$name] = $id;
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
