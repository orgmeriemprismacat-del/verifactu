<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class EnrollmentCancellationCaseRepository
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    /** #2008 scope guard. A second draft is not an applied withdrawal;
     * a different durable withdrawal for the same immutable enrollment is.
     * Always take the canonical FLOW lock before locking a cancellation case. */
    public function lockTransitionalScope(\PDO $db,int $enrollment,string $request): void
    {
        if (getenv('SIF_ENV')!=='development' || !$db->inTransaction()
            || $enrollment<=0 || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)) {
            throw new \LogicException('Transitional cancellation scope requires a DEV transaction');
        }
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$enrollment);
        $q=$db->prepare("SELECT REQUEST_ID FROM enrollment_cancellation_case
            WHERE ENROLLMENT_ID=? AND REQUEST_ID<>? AND STATE IN
            ('ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED')
            LIMIT 1 FOR UPDATE");
        $q->execute([$enrollment,$request]);
        if ($q->fetchColumn()!==false) {
            throw SifException::conflict('Another cancellation is already applied to this enrollment; reconcile the original case');
        }
    }

    public function begin(
        \PDO $db,
        string $requestId,
        int $enrollmentId,
        string $reasonCode,
        string $actorId,
        array $roles,
        array $request
    ): array {
        $requestId = $this->token($requestId, 120, 'request id');
        $reasonCode = strtoupper($this->token($reasonCode, 80, 'reason code'));
        $actorId = $this->token($actorId, 120, 'actor id');
        if ($enrollmentId <= 0) {
            throw SifException::validation('Invalid cancellation enrollment ID');
        }

        $hash = $this->hash($request);
        $existing = $this->findByRequestId($db, $requestId, true);
        if ($existing !== null) {
            $this->assertSameRequest($existing, $enrollmentId, $reasonCode, $actorId, $hash);
            return $existing;
        }

        try {
            $db->prepare(
                "INSERT INTO enrollment_cancellation_case (
                    UUID_CASE, REQUEST_ID, CORRELATION_ID, ENROLLMENT_ID, STATE,
                    REASON_CODE, ACTOR_ID, ACTOR_ROLES, REQUEST_HASH, REQUEST_JSON
                 ) VALUES (?, ?, ?, ?, 'ADMIN_REGISTERED', ?, ?, ?, ?, ?)"
            )->execute([
                $this->uuids->generate(),
                $requestId,
                'CANCELLATION|' . $requestId,
                $enrollmentId,
                $reasonCode,
                $actorId,
                implode(',', $this->roles($roles)),
                $hash,
                $this->json($request),
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $existing = $this->findByRequestId($db, $requestId, true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertSameRequest($existing, $enrollmentId, $reasonCode, $actorId, $hash);
            return $existing;
        }

        return $this->findByRequestId($db, $requestId, true)
            ?? throw new \RuntimeException('Cancellation case could not be reloaded');
    }

    public function attachSnapshot(\PDO $db, string $requestId, array $snapshot): array
    {
        $json = $this->json($snapshot);
        $hash = $this->hash($snapshot);
        $row = $this->findByRequestId($db, $requestId, true);
        if ($row === null) {
            throw SifException::conflict('Cancellation case not found');
        }
        if ($row['SNAPSHOT_HASH'] !== null && (string) $row['SNAPSHOT_HASH'] !== $hash) {
            throw SifException::conflict('Cancellation canonical snapshot changed for the same request');
        }

        $db->prepare(
            "UPDATE enrollment_cancellation_case
             SET SNAPSHOT_HASH = COALESCE(SNAPSHOT_HASH, ?),
                 SNAPSHOT_JSON = COALESCE(SNAPSHOT_JSON, ?),
                 STATE = CASE WHEN STATE = 'ADMIN_REGISTERED' THEN 'DECISION_REQUIRED' ELSE STATE END
             WHERE REQUEST_ID = ?"
        )->execute([$hash, $json, $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('Cancellation case disappeared');
    }

    public function refreshSnapshotBeforeExecution(
        \PDO $db,
        string $requestId,
        array $snapshot
    ): array {
        $row = $this->findByRequestId($db, $requestId, true);
        if ($row === null) {
            throw SifException::conflict('Cancellation case not found');
        }
        if (!in_array(
            (string) $row['STATE'],
            ['DECISION_REQUIRED', 'REVIEW_REQUIRED'],
            true
        )) {
            throw SifException::conflict(
                'Cancellation snapshot cannot change after execution has started'
            );
        }

        $json = $this->json($snapshot);
        $hash = $this->hash($snapshot);

        if ((string) ($row['SNAPSHOT_HASH'] ?? '') === $hash) {
            return $row;
        }

        $db->prepare(
            "UPDATE enrollment_cancellation_case
             SET SNAPSHOT_HASH = ?, SNAPSHOT_JSON = ?,
                 DECISION_HASH = NULL, DECISION_JSON = NULL,
                 RESULT_JSON = NULL, REVIEW_REASON = NULL,
                 STATE = 'DECISION_REQUIRED'
             WHERE REQUEST_ID = ?"
        )->execute([$hash, $json, $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('Cancellation case disappeared');
    }

    public function recordDecision(
        \PDO $db,
        string $requestId,
        array $decision,
        array $result,
        bool $reviewRequired,
        ?string $reviewReason = null
    ): array {
        $decisionHash = $this->hash($decision);
        $row = $this->findByRequestId($db, $requestId, true);
        if ($row === null) {
            throw SifException::conflict('Cancellation case not found');
        }
        if ($row['DECISION_HASH'] !== null
            && (string) $row['DECISION_HASH'] !== $decisionHash
            && (string) $row['STATE'] !== 'REVIEW_REQUIRED'
        ) {
            throw SifException::conflict(
                'Cancellation request already has a different final decision'
            );
        }

        $targetState = $reviewRequired
            ? 'REVIEW_REQUIRED'
            : 'ECONOMIC_FISCAL_APPLIED';
        if ((string) ($row['DECISION_HASH'] ?? '') === $decisionHash
            && (string) $row['STATE'] === $targetState
        ) {
            return $row;
        }

        $revisionStmt = $db->prepare(
            'SELECT COALESCE(MAX(REVISION_NO), 0) + 1
             FROM enrollment_cancellation_case_revision
             WHERE REQUEST_ID = ?'
        );
        $revisionStmt->execute([$requestId]);
        $revisionNo = (int) $revisionStmt->fetchColumn();

        $db->prepare(
            'INSERT INTO enrollment_cancellation_case_revision (
                UUID_REVISION, REQUEST_ID, REVISION_NO,
                DECISION_HASH, DECISION_JSON, RESULT_JSON,
                REVIEW_REQUIRED, REVIEW_REASON, ACTOR_ID
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $this->uuids->generate(),
            $requestId,
            $revisionNo,
            $decisionHash,
            $this->json($decision),
            $this->json($result),
            $reviewRequired ? 1 : 0,
            $reviewRequired ? $reviewReason : null,
            (string) $row['ACTOR_ID'],
        ]);

        $state = $targetState;
        $db->prepare(
            'UPDATE enrollment_cancellation_case
             SET DECISION_HASH = ?, DECISION_JSON = ?, RESULT_JSON = ?,
                 STATE = ?, REVIEW_REASON = ?
             WHERE REQUEST_ID = ?'
        )->execute([
            $decisionHash,
            $this->json($decision),
            $this->json($result),
            $state,
            $reviewRequired ? $reviewReason : null,
            $requestId,
        ]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('Cancellation case disappeared');
    }

    public function markAcademicApplied(
        \PDO $db,
        string $requestId,
        array $academicResult
    ): array {
        return $this->recordAcademicState(
            $db,
            $requestId,
            $academicResult,
            'ACADEMIC_APPLIED',
            null
        );
    }

    public function markAcademicReviewRequired(
        \PDO $db,
        string $requestId,
        array $academicResult,
        string $reviewReason
    ): array {
        $reviewReason = trim($reviewReason);
        if ($reviewReason === '') {
            throw SifException::validation(
                'Academic cancellation review requires a reason'
            );
        }

        return $this->recordAcademicState(
            $db,
            $requestId,
            $academicResult,
            'ACADEMIC_REVIEW_REQUIRED',
            $reviewReason
        );
    }

    private function recordAcademicState(
        \PDO $db,
        string $requestId,
        array $academicResult,
        string $targetState,
        ?string $reviewReason
    ): array {
        $row = $this->findByRequestId($db, $requestId, true);
        if ($row === null) {
            throw SifException::conflict('Cancellation case not found');
        }
        if (!in_array(
            (string) $row['STATE'],
            [
                'ECONOMIC_FISCAL_APPLIED',
                'ACADEMIC_REVIEW_REQUIRED',
                'ACADEMIC_APPLIED',
            ],
            true
        )) {
            throw SifException::conflict(
                'Economic/fiscal cancellation phase is not complete'
            );
        }

        if ((string) $row['STATE'] === 'ACADEMIC_APPLIED'
            && $targetState === 'ACADEMIC_REVIEW_REQUIRED'
        ) {
            throw SifException::conflict(
                'Applied academic cancellation cannot return to review'
            );
        }

        $current = $this->decode((string) ($row['RESULT_JSON'] ?? '{}'));
        $current['academic'] = $academicResult;
        $db->prepare(
            'UPDATE enrollment_cancellation_case
             SET RESULT_JSON = ?, STATE = ?, REVIEW_REASON = ?
             WHERE REQUEST_ID = ?'
        )->execute([
            $this->json($current),
            $targetState,
            $targetState === 'ACADEMIC_REVIEW_REQUIRED'
                ? $reviewReason
                : null,
            $requestId,
        ]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('Cancellation case disappeared');
    }

    public function markCommunicationQueued(\PDO $db, string $requestId, array $notificationResult): array
    {
        $row = $this->findByRequestId($db, $requestId, true);
        if ($row === null || !in_array((string) $row['STATE'], ['ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED'], true)) {
            throw SifException::conflict('Academic cancellation phase is not complete');
        }

        $current = $this->decode((string) ($row['RESULT_JSON'] ?? '{}'));
        $current['communication'] = $notificationResult;
        $db->prepare(
            "UPDATE enrollment_cancellation_case
             SET RESULT_JSON = ?, STATE = 'COMMUNICATION_QUEUED'
             WHERE REQUEST_ID = ?"
        )->execute([$this->json($current), $requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('Cancellation case disappeared');
    }

    public function complete(\PDO $db, string $requestId): array
    {
        $db->prepare(
            "UPDATE enrollment_cancellation_case
             SET STATE = 'COMPLETED', COMPLETED_AT = COALESCE(COMPLETED_AT, CURRENT_TIMESTAMP(6))
             WHERE REQUEST_ID = ?
               AND STATE IN ('COMMUNICATION_QUEUED', 'COMPLETED')"
        )->execute([$requestId]);

        return $this->findByRequestId($db, $requestId, true)
            ?? throw SifException::conflict('Cancellation case not found');
    }

    public function findByRequestId(\PDO $db, string $requestId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM enrollment_cancellation_case WHERE REQUEST_ID = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$requestId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function assertSameRequest(array $row, int $id, string $reason, string $actor, string $hash): void
    {
        if ((int) $row['ENROLLMENT_ID'] !== $id
            || (string) $row['REASON_CODE'] !== $reason
            || (string) $row['ACTOR_ID'] !== $actor
            || (string) $row['REQUEST_HASH'] !== $hash
        ) {
            throw SifException::conflict('Cancellation request id already exists with different payload');
        }
    }

    private function token(string $value, int $max, string $label): string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > $max || preg_match('/^[A-Za-z0-9._:@-]+$/D', $value) !== 1) {
            throw SifException::validation('Invalid cancellation ' . $label);
        }
        return $value;
    }

    private function hash(array $value): string
    {
        return hash('sha256', $this->json($value));
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }

    private function decode(string $json): array
    {
        $value = json_decode($json, true);
        return is_array($value) ? $value : [];
    }

    private function roles(array $roles): array
    {
        $result = [];
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                $result[$role] = true;
            }
        }
        $result = array_keys($result);
        sort($result, SORT_STRING);
        return $result;
    }
}
