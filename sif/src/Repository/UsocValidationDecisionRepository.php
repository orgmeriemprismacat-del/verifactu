<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class UsocValidationDecisionRepository
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public function begin(
        \PDO $db,
        string $requestId,
        string $correlationId,
        int $idInsc,
        int $desiredValidDesc,
        string $actorId,
        array $roles,
        int $legacyBeforeValidDesc
    ): array {
        $existing = $this->findByRequestId($db, $requestId, true);
        if ($existing !== null) {
            $this->assertSameRequest($existing, $idInsc, $desiredValidDesc, $actorId);
            return $existing;
        }

        $this->assertSerializationReady($db);

        $stmt = $db->prepare(
            'INSERT INTO usoc_validation_decision (
                UUID_DECISION, REQUEST_ID, CORRELATION_ID, ID_INSC,
                DESIRED_VALID_DESC, STATE, ACTOR_ID, ACTOR_ROLES,
                LEGACY_BEFORE_VALID_DESC
             ) VALUES (?, ?, ?, ?, ?, \'REQUESTED\', ?, ?, ?)'
        );
        try {
            $stmt->execute([
                $this->uuids->generate(),
                $requestId,
                $correlationId,
                $idInsc,
                $desiredValidDesc,
                $actorId,
                implode(',', $this->normalizeRoles($roles)),
                $legacyBeforeValidDesc,
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $raced = $this->findByRequestId($db, $requestId, true);
            if ($raced !== null) {
                $this->assertSameRequest($raced, $idInsc, $desiredValidDesc, $actorId);
                return $raced;
            }

            $active = $this->findRequestedByInscription($db, $idInsc, true);
            if ($active !== null) {
                throw SifException::conflict(
                    'Another USOC validation decision is already pending for this inscription'
                );
            }

            throw $exception;
        }

        return $this->findByRequestId($db, $requestId, true)
            ?? throw new \RuntimeException('USOC validation decision could not be reloaded after insert');
    }

    public function markCommitted(
        \PDO $db,
        string $requestId,
        int $legacyAfterValidDesc,
        string $legacyStateHash
    ): array {
        $existing = $this->findByRequestId($db, $requestId, true);
        if ($existing === null) {
            throw SifException::conflict('USOC validation decision not found');
        }
        if ((int) $existing['DESIRED_VALID_DESC'] !== $legacyAfterValidDesc) {
            throw SifException::conflict('USOC validation legacy state does not match requested decision');
        }
        if ((string) $existing['STATE'] === 'COMMITTED') {
            if ((int) $existing['LEGACY_AFTER_VALID_DESC'] !== $legacyAfterValidDesc) {
                throw SifException::conflict('USOC validation decision already committed differently');
            }
            return $existing;
        }
        if ((string) $existing['STATE'] === 'REVIEW_REQUIRED') {
            throw SifException::conflict('USOC validation decision requires review');
        }

        $stmt = $db->prepare(
            "UPDATE usoc_validation_decision
             SET STATE = 'COMMITTED',
                 LEGACY_AFTER_VALID_DESC = ?,
                 LEGACY_STATE_HASH = ?,
                 COMMITTED_AT = CURRENT_TIMESTAMP(6),
                 LAST_RECONCILED_AT = CURRENT_TIMESTAMP(6),
                 REVIEW_REASON = NULL
             WHERE REQUEST_ID = ? AND STATE = 'REQUESTED'"
        );
        $stmt->execute([$legacyAfterValidDesc, $legacyStateHash, $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw new \RuntimeException('USOC validation decision could not be reloaded after commit');
    }

    public function markReviewRequired(
        \PDO $db,
        string $requestId,
        int $legacyAfterValidDesc,
        string $legacyStateHash,
        string $reason
    ): array {
        $stmt = $db->prepare(
            "UPDATE usoc_validation_decision
             SET STATE = 'REVIEW_REQUIRED',
                 LEGACY_AFTER_VALID_DESC = ?,
                 LEGACY_STATE_HASH = ?,
                 LAST_RECONCILED_AT = CURRENT_TIMESTAMP(6),
                 REVIEW_REASON = ?
             WHERE REQUEST_ID = ? AND STATE <> 'COMMITTED'"
        );
        $stmt->execute([$legacyAfterValidDesc, $legacyStateHash, $reason, $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('USOC validation decision not found');
    }

    public function findRequested(\PDO $db, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $db->prepare(
            "SELECT *
             FROM usoc_validation_decision
             WHERE STATE = 'REQUESTED'
             ORDER BY REQUESTED_AT ASC, ID ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findRequestedByInscription(
        \PDO $db,
        int $idInsc,
        bool $forUpdate = false
    ): ?array {
        $sql = "SELECT *
                FROM usoc_validation_decision
                WHERE ID_INSC = ? AND STATE = 'REQUESTED'
                ORDER BY REQUESTED_AT ASC, ID ASC
                LIMIT 1";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$idInsc]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function findByRequestId(\PDO $db, string $requestId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM usoc_validation_decision WHERE REQUEST_ID = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$requestId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function assertSerializationReady(\PDO $db): void
    {
        $index = $db->query(
            "SELECT NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'usoc_validation_decision'
               AND INDEX_NAME = 'uq_usoc_validation_active_inscription'
             ORDER BY SEQ_IN_INDEX"
        )->fetchAll(\PDO::FETCH_ASSOC);
        if (count($index) !== 1
            || (int) $index[0]['NON_UNIQUE'] !== 0
            || (int) $index[0]['SEQ_IN_INDEX'] !== 1
            || (string) $index[0]['COLUMN_NAME'] !== 'ACTIVE_ID_INSC'
        ) {
            throw SifException::conflict('USOC validation serialization schema is not ready');
        }
        $column = $db->query(
            "SELECT EXTRA, GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'usoc_validation_decision'
               AND COLUMN_NAME = 'ACTIVE_ID_INSC'"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $expression = count($column) === 1
            ? strtolower((string) preg_replace('/[\\s`()]/', '', (string) $column[0]['GENERATION_EXPRESSION']))
            : '';
        $expression = (string) preg_replace("/_(?:utf8mb4|utf8mb3|utf8|latin1)(?=')/i", '', $expression);
        if (count($column) !== 1
            || stripos((string) $column[0]['EXTRA'], 'STORED GENERATED') === false
            || $expression !== "casewhenstate='requested'thenid_inscelsenullend"
        ) {
            throw SifException::conflict('USOC validation serialization generated column is not ready');
        }
    }

    private function assertSameRequest(
        array $existing,
        int $idInsc,
        int $desiredValidDesc,
        string $actorId
    ): void {
        if (
            (int) $existing['ID_INSC'] !== $idInsc
            || (int) $existing['DESIRED_VALID_DESC'] !== $desiredValidDesc
            || (string) $existing['ACTOR_ID'] !== $actorId
        ) {
            throw SifException::conflict('USOC validation request id already exists with different payload');
        }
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
