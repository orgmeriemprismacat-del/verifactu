<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class UsocLifecycleExecutionRepository
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public function begin(
        \PDO $db,
        string $requestId,
        string $correlationId,
        int $idInsc,
        int $idpag,
        string $operation,
        string $actorId,
        array $roles,
        array $request,
        array $plan
    ): array {
        $operation = strtoupper(trim($operation));
        $requestHash = $this->hash($request);
        $planHash = $this->hash($plan);

        // Do not gap-lock an absent request before the parent case row. Two
        // creators otherwise invert locks (request gap -> case vs case -> gap).
        $existing = $this->findByRequestId($db, $requestId);
        if ($existing !== null) {
            $existing = $this->findByRequestId($db, $requestId, true)
                ?? throw SifException::conflict('USOC lifecycle request disappeared');
            $this->assertSameRequest(
                $existing,
                $idInsc,
                $idpag,
                $operation,
                $actorId,
                $requestHash,
                $request
            );
            return $existing;
        }

        // The unique USOC financing case row serializes different request IDs
        // for one enrollment/payer pair, even before a lifecycle row exists.
        $this->assertNoCompetingRequest($db, $idInsc, $idpag, $requestId);

        // A same-ID creator may have committed while this caller waited for
        // the case lock. Re-read with current locking semantics before INSERT.
        $existing = $this->findByRequestId($db, $requestId, true);
        if ($existing !== null) {
            $this->assertSameRequest($existing, $idInsc, $idpag, $operation, $actorId, $requestHash, $request);
            return $existing;
        }

        $stmt = $db->prepare(
            'INSERT INTO usoc_lifecycle_execution (
                UUID_EXECUTION, REQUEST_ID, CORRELATION_ID,
                ID_INSC, IDPAG, OPERATION, STATE,
                ACTOR_ID, ACTOR_ROLES, REQUEST_HASH, REQUEST_JSON,
                PLAN_HASH, PLAN_JSON
             ) VALUES (?, ?, ?, ?, ?, ?, \'REQUESTED\', ?, ?, ?, ?, ?, ?)'
        );

        $requestJson = json_encode(
            $request,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        $planJson = json_encode(
            $plan,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        try {
            $stmt->execute([
                $this->uuids->generate(),
                $requestId,
                $correlationId,
                $idInsc,
                $idpag,
                $operation,
                $actorId,
                implode(',', $this->normalizeRoles($roles)),
                $requestHash,
                $requestJson,
                $planHash,
                $planJson,
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $raced = $this->findByRequestId($db, $requestId, true);
            if ($raced === null) {
                throw $exception;
            }

            $this->assertSameRequest(
                $raced,
                $idInsc,
                $idpag,
                $operation,
                $actorId,
                $requestHash,
                $request
            );
            return $raced;
        }

        return $this->findByRequestId($db, $requestId, true)
            ?? throw new \RuntimeException('USOC lifecycle execution could not be reloaded');
    }

    /**
     * Call inside the INSERT transaction: a row lock on the unique parent case
     * stops different REQUEST_IDs bypassing the request-ID idempotency guard.
     */
    private function assertNoCompetingRequest(
        \PDO $db,
        int $idInsc,
        int $idpag,
        string $requestId
    ): void {
        if (!$db->inTransaction()) {
            throw new \LogicException('USOC case uniqueness guard requires a transaction');
        }
        $parent = $db->prepare(
            'SELECT ID FROM usoc_financing_case
             WHERE ID_INSC = ? AND IDPAG = ?
             FOR UPDATE'
        );
        $parent->execute([$idInsc, $idpag]);
        if ($parent->fetchColumn() === false) {
            throw SifException::conflict('USOC financing case disappeared before lifecycle preparation');
        }

        $other = $db->prepare(
            "SELECT REQUEST_ID, STATE
             FROM usoc_lifecycle_execution
             WHERE ID_INSC = ? AND IDPAG = ?
               AND (OPERATION = 'CANCELLATION'
                    OR (OPERATION = 'COURSE_CHANGE' AND STATE IN ('REQUESTED', 'REVIEW_REQUIRED')))
               AND REQUEST_ID <> ?
             ORDER BY ID
             LIMIT 1 FOR UPDATE"
        );
        $other->execute([$idInsc, $idpag, $requestId]);
        if (is_array($other->fetch(\PDO::FETCH_ASSOC))) {
            throw SifException::conflict(
                'Another USOC lifecycle request already exists for this enrollment; reconcile before creating a new one'
            );
        }
    }

    /**
     * Durable compare-and-set claim. A process can crash after a fiscal commit;
     * therefore a claimed REQUESTED execution must never auto-replay.
     * No migration: RESULT_JSON is already a nullable JSON column.
     */
    public function claimForExecution(\PDO $db, string $requestId): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('USOC execution claim requires an active transaction');
        }

        $result = json_encode([
            'phase' => 'CLAIMED',
            'payer_progress' => (object) [],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $stmt = $db->prepare(
            "UPDATE usoc_lifecycle_execution
             SET RESULT_JSON = ?
             WHERE REQUEST_ID = ?
               AND STATE = 'REQUESTED'
               AND RESULT_JSON IS NULL"
        );
        $stmt->execute([$result, $requestId]);
        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict(
                'USOC cancellation is already claimed or has unresolved partial effects; reconcile before retry'
            );
        }
    }

    /**
     * Records one already-started payer phase in the canonical execution row.
     * The write is protected by the caller's transaction and cannot modify
     * COMPLETED or REVIEW_REQUIRED records.
     */
    public function checkpointPayer(
        \PDO $db,
        string $requestId,
        string $role,
        array $progress
    ): void {
        if (!$db->inTransaction()) {
            throw new \LogicException('USOC payer checkpoint requires an active transaction');
        }
        if (!in_array($role, ['student', 'entity'], true)) {
            throw SifException::validation('Unknown USOC payer checkpoint role');
        }

        $existing = $this->findByRequestId($db, $requestId, true);
        if ($existing === null || (string) $existing['STATE'] !== 'REQUESTED') {
            throw SifException::conflict('USOC checkpoint is unavailable for this execution');
        }
        $raw = $existing['RESULT_JSON'] ?? null;
        if (!is_string($raw) || $raw === '') {
            throw SifException::conflict('USOC execution was not claimed before payer checkpoint');
        }
        try {
            $snapshot = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('USOC execution has malformed checkpoint JSON');
        }
        if (!is_array($snapshot)
            || !in_array(($snapshot['phase'] ?? null), ['CLAIMED', 'EXECUTING'], true)
        ) {
            throw SifException::conflict('USOC execution checkpoint is not active');
        }
        $snapshot['phase'] = 'EXECUTING';
        $snapshot['payer_progress'] ??= [];
        if (!is_array($snapshot['payer_progress'])) {
            throw SifException::conflict('USOC payer checkpoint contains invalid progress');
        }
        $snapshot['payer_progress'][$role] = $progress;

        $updated = $db->prepare(
            "UPDATE usoc_lifecycle_execution SET RESULT_JSON = ?
             WHERE REQUEST_ID = ? AND STATE = 'REQUESTED'"
        );
        $updated->execute([
            json_encode(
                $snapshot,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
            $requestId,
        ]);
        if ($updated->rowCount() !== 1) {
            throw SifException::conflict('USOC payer checkpoint was not persisted');
        }
    }

    public function complete(
        \PDO $db,
        string $requestId,
        array $result
    ): array {
        $resultJson = json_encode(
            $result,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $stmt = $db->prepare(
            "UPDATE usoc_lifecycle_execution
             SET STATE = 'COMPLETED',
                 RESULT_JSON = ?,
                 REVIEW_REASON = NULL,
                 COMPLETED_AT = COALESCE(COMPLETED_AT, CURRENT_TIMESTAMP(6))
             WHERE REQUEST_ID = ?
               AND STATE IN ('REQUESTED', 'COMPLETED')"
        );
        $stmt->execute([$resultJson, $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('USOC lifecycle execution not found');
    }

    public function markReviewRequired(
        \PDO $db,
        string $requestId,
        string $reason,
        ?array $result = null
    ): array {
        $resultJson = $result === null ? null : json_encode(
            $result,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $stmt = $db->prepare(
            "UPDATE usoc_lifecycle_execution
             SET STATE = 'REVIEW_REQUIRED',
                 RESULT_JSON = ?,
                 REVIEW_REASON = ?
             WHERE REQUEST_ID = ?
               AND STATE <> 'COMPLETED'"
        );
        $stmt->execute([$resultJson, $reason, $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('USOC lifecycle execution not found');
    }

    public function findByRequestId(
        \PDO $db,
        string $requestId,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM usoc_lifecycle_execution WHERE REQUEST_ID = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$requestId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** Caller owns the transaction; binding never overwrites an existing phase. */
    public function recordRequestedResult(\PDO $db, string $requestId, array $result): array
    {
        return $this->changeRequestedResult($db, $requestId, null, $result);
    }

    public function advanceRequestedResult(\PDO $db, string $requestId, string $expectedPhase, array $result): array
    {
        return $this->changeRequestedResult($db, $requestId, $expectedPhase, $result);
    }

    private function changeRequestedResult(\PDO $db, string $requestId, ?string $expectedPhase, array $result): array
    {
        if (!$db->inTransaction()) throw new \LogicException('USOC phase transition requires an active transaction');
        $existing = $this->findByRequestId($db, $requestId, true);
        if ($existing === null || $existing['STATE'] !== 'REQUESTED' || $existing['OPERATION'] !== 'COURSE_CHANGE') {
            throw SifException::conflict('USOC course change checkpoint is unavailable');
        }
        $raw = trim((string) ($existing['RESULT_JSON'] ?? ''));
        $stored = $raw === '' ? null : json_decode($raw, true);
        if ($raw !== '' && !is_array($stored)) throw SifException::conflict('Malformed USOC phase checkpoint');
        $phase = $result['phase'] ?? null;
        $allowed = [null => 'DESTINATION_RESERVED', 'DESTINATION_RESERVED' => 'LEGACY_COMPLETED', 'LEGACY_COMPLETED' => 'FISCAL_EXECUTING'];
        if (($allowed[$expectedPhase ?? ''] ?? null) !== $phase) throw SifException::validation('Unsupported USOC phase transition');
        if ($stored !== null && ($stored['phase'] ?? '') === $phase) {
            if ($this->canonicalResult($stored) !== $this->canonicalResult($result)) {
                throw SifException::conflict('USOC phase replay payload differs');
            }
            return $existing;
        }
        if (($stored['phase'] ?? null) !== $expectedPhase) throw SifException::conflict('USOC checkpoint is not in expected phase');
        $statement = $db->prepare("UPDATE usoc_lifecycle_execution SET RESULT_JSON = ? WHERE REQUEST_ID = ? AND STATE = 'REQUESTED'");
        $statement->execute([json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $requestId]);
        if ($statement->rowCount() !== 1) throw SifException::conflict('USOC checkpoint transition lost');
        return $this->findByRequestId($db, $requestId, true) ?? throw SifException::conflict('USOC checkpoint disappeared');
    }

    private function canonicalResult(array $value): array
    {
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) if (is_array($item)) $value[$key] = $this->canonicalResult($item);
        return $value;
    }

    public function findActiveCourseChange(\PDO $db, int $idInsc, int $idpag, bool $forUpdate = false): ?array
    {
        $sql = "SELECT * FROM usoc_lifecycle_execution
                WHERE ID_INSC = ? AND IDPAG = ? AND OPERATION = 'COURSE_CHANGE'
                  AND STATE IN ('REQUESTED', 'REVIEW_REQUIRED') ORDER BY ID LIMIT 1";
        if ($forUpdate) $sql .= ' FOR UPDATE';
        $statement = $db->prepare($sql);
        $statement->execute([$idInsc, $idpag]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function assertSameRequest(
        array $existing,
        int $idInsc,
        int $idpag,
        string $operation,
        string $actorId,
        string $requestHash,
        ?array $request = null
    ): void {
        $samePayload = (string) $existing['REQUEST_HASH'] === $requestHash;
        if (!$samePayload && $request !== null) {
            $stored = json_decode((string) ($existing['REQUEST_JSON'] ?? ''), true);
            $samePayload = is_array($stored) && $this->canonicalResult($stored) === $this->canonicalResult($request);
        }
        if (
            (int) $existing['ID_INSC'] !== $idInsc
            || (int) $existing['IDPAG'] !== $idpag
            || (string) $existing['OPERATION'] !== $operation
            || (string) $existing['ACTOR_ID'] !== $actorId
            || !$samePayload
        ) {
            throw SifException::conflict(
                'USOC lifecycle request id already exists with different payload'
            );
        }
    }

    private function hash(array $request): string
    {
        return hash(
            'sha256',
            json_encode(
                $request,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
            )
        );
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                $normalized[$role] = true;
            }
        }

        $result = array_keys($normalized);
        sort($result, SORT_STRING);

        return $result;
    }
}
