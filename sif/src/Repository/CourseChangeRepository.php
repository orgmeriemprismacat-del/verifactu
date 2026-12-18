<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class CourseChangeRepository
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public function findByIdempotencyKey(\PDO $db, string $key, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM course_change_event WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findByUuid(\PDO $db, string $uuid, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM course_change_event WHERE UUID_EVENT = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$uuid]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function lockEnrollment(\PDO $db, int $sourceEnrollmentId): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Course-change enrollment lock requires an active transaction');
        }
        if ($sourceEnrollmentId <= 0) {
            throw SifException::validation('Invalid course-change enrollment lock id');
        }

        $db->prepare(
            'INSERT INTO course_change_enrollment_lock (SOURCE_ENROLLMENT_ID)
             VALUES (?)
             ON DUPLICATE KEY UPDATE SOURCE_ENROLLMENT_ID = VALUES(SOURCE_ENROLLMENT_ID)'
        )->execute([$sourceEnrollmentId]);

        $stmt = $db->prepare(
            'SELECT SOURCE_ENROLLMENT_ID
             FROM course_change_enrollment_lock
             WHERE SOURCE_ENROLLMENT_ID = ?
             FOR UPDATE'
        );
        $stmt->execute([$sourceEnrollmentId]);
        if ($stmt->fetchColumn() === false) {
            throw new \RuntimeException('Course-change enrollment lock could not be acquired');
        }
    }

    public function latestForEnrollment(\PDO $db, int $sourceEnrollmentId): ?array
    {
        $stmt = $db->prepare(
            "SELECT * FROM course_change_event
             WHERE (SOURCE_ENROLLMENT_ID = ? OR TARGET_ENROLLMENT_ID = ?)
               AND STATUS = 'COMPLETED'
             ORDER BY COMPLETED_AT DESC, CREATED_AT DESC LIMIT 1"
        );
        $stmt->execute([$sourceEnrollmentId, $sourceEnrollmentId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function activeForEnrollment(\PDO $db, int $enrollmentId): ?array
    {
        $stmt = $db->prepare(
            "SELECT * FROM course_change_event
             WHERE (SOURCE_ENROLLMENT_ID = ? OR TARGET_ENROLLMENT_ID = ?)
               AND STATUS <> 'COMPLETED'
             ORDER BY CREATED_AT DESC LIMIT 1"
        );
        $stmt->execute([$enrollmentId, $enrollmentId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function createOrReuse(\PDO $db, array $event): array
    {
        $existing = $this->findByIdempotencyKey($db, (string) $event['idempotency_key'], true);
        if ($existing !== null) {
            $this->assertSameEvent($existing, $event);
            return ['row' => $existing, 'idempotency_reused' => true];
        }

        $uuid = $this->uuids->generate();
        try {
            $stmt = $db->prepare(
                'INSERT INTO course_change_event (
                    UUID_EVENT, IDEMPOTENCY_KEY, SOURCE_ENROLLMENT_ID,
                    TARGET_ENROLLMENT_ID, PARENT_UUID_EVENT,
                    SOURCE_COURSE, TARGET_COURSE, PREVIEW_FINGERPRINT,
                    PREVIEW_JSON, DECISION_JSON, ECONOMIC_ACTION, FISCAL_ACTION,
                    STATUS, ACTOR_ID, ACTOR_ROLE, CORRELATION_ID, REASON
                 ) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $uuid,
                $event['idempotency_key'],
                $event['source_enrollment_id'],
                $event['parent_uuid_event'] ?? null,
                $event['source_course'],
                $event['target_course'],
                $event['preview_fingerprint'],
                $this->json($event['preview']),
                $this->json($event['decision']),
                $event['economic_action'],
                $event['fiscal_action'],
                $event['status'],
                $event['actor_id'],
                $event['actor_role'] ?? null,
                $event['correlation_id'],
                $event['reason'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $existing = $this->findByIdempotencyKey($db, (string) $event['idempotency_key'], true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertSameEvent($existing, $event);
            return ['row' => $existing, 'idempotency_reused' => true];
        }

        $created = $this->findByUuid($db, $uuid, true);
        if ($created === null) {
            throw new \RuntimeException('Course change event could not be reloaded');
        }
        return ['row' => $created, 'idempotency_reused' => false];
    }

    /** #2007 explicitly marked events belong to the transitional owner.
     * Old UC071 economic/fiscal/academic entrypoints must not consume them. */
    public static function isTransitional(array $row): bool
    {
        $decision=json_decode((string)($row['DECISION_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        return is_array($decision) && ($decision['mode']??null)==='TRANSITIONAL_2007';
    }

    /** Bind the already staged destination, without changing economic phase.
     * Must be called under the existing ordered enrollment locks. */
    public function bindTransitionalTarget(\PDO $db,string $uuid,int $target):array
    {
        if (!$db->inTransaction() || $target<=0) throw new \LogicException('Locked course change required');
        $row=$this->findByUuid($db,$uuid,true);
        if ($row===null || !self::isTransitional($row) || $row['STATUS']!=='ECONOMIC_PENDING')
            throw SifException::conflict('Invalid transitional course change');
        $decision=json_decode((string)$row['DECISION_JSON'],true,64,JSON_THROW_ON_ERROR);
        if (($decision['target_enrollment_id']??null)!==$target
            || (int)$row['SOURCE_ENROLLMENT_ID']===$target)
            throw SifException::conflict('Transitional destination differs');
        if ($row['TARGET_ENROLLMENT_ID']===null) {
            $stmt=$db->prepare("UPDATE course_change_event SET TARGET_ENROLLMENT_ID=?
                WHERE UUID_EVENT=? AND TARGET_ENROLLMENT_ID IS NULL AND STATUS='ECONOMIC_PENDING'");
            if (!$stmt->execute([$target,$uuid]) || $stmt->rowCount()!==1)
                throw SifException::conflict('Transitional destination binding failed');
            $row=$this->findByUuid($db,$uuid,true);
        }
        if ($row===null || (int)$row['TARGET_ENROLLMENT_ID']!==$target
            || $row['STATUS']!=='ECONOMIC_PENDING' || !self::isTransitional($row))
            throw SifException::conflict('Transitional destination readback failed');
        return $row;
    }

    public function appendEconomicMovement(\PDO $db, string $uuidEvent, string $key, array $movement): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM course_change_economic_movement WHERE IDEMPOTENCY_KEY = ? FOR UPDATE'
        );
        $stmt->execute([$key]);
        $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
        $status = strtoupper(trim((string) ($movement['status'] ?? 'COMMITTED')));
        if ($status === '' || strlen($status) > 30) {
            throw SifException::validation(
                'Invalid course-change economic movement status'
            );
        }

        if (is_array($existing)) {
            if ((string) $existing['UUID_EVENT'] !== $uuidEvent
                || (string) $existing['MOVEMENT_TYPE'] !== (string) $movement['type']
                || $this->money($existing['AMOUNT']) !== $this->money($movement['amount'])
                || strtoupper((string) $existing['STATUS']) !== $status
            ) {
                throw SifException::conflict(
                    'Course-change economic idempotency key exists with another payload'
                );
            }
            return ['uuid_movement' => (string) $existing['UUID_MOVEMENT'], 'idempotency_reused' => true];
        }

        $uuid = $this->uuids->generate();
        $db->prepare(
            'INSERT INTO course_change_economic_movement (
                UUID_MOVEMENT, UUID_EVENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE,
                AMOUNT, STATUS, DETAILS_JSON
             ) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            $uuidEvent,
            $key,
            $movement['type'],
            $this->money($movement['amount']),
            $status,
            $this->json($movement),
        ]);

        return ['uuid_movement' => $uuid, 'idempotency_reused' => false];
    }

    public function appendPhase(
        \PDO $db,
        string $uuidEvent,
        string $phase,
        string $result,
        ?array $details,
        ?string $actorId
    ): string {
        $uuid = $this->uuids->generate();
        $db->prepare(
            'INSERT INTO course_change_phase_event (
                UUID_PHASE_EVENT, UUID_EVENT, PHASE, RESULT, DETAILS_JSON, ACTOR_ID
             ) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            $uuidEvent,
            strtoupper($phase),
            strtoupper($result),
            $details === null ? null : $this->json($details),
            $actorId,
        ]);
        return $uuid;
    }

    public function transition(
        \PDO $db,
        string $uuidEvent,
        array $allowedFrom,
        string $to,
        ?int $targetEnrollmentId = null
    ): void {
        $row = $this->findByUuid($db, $uuidEvent, true);
        if ($row === null) {
            throw SifException::notFound('Course change event not found');
        }

        $status = strtoupper((string) $row['STATUS']);
        $storedTarget = (int) ($row['TARGET_ENROLLMENT_ID'] ?? 0);
        if ($targetEnrollmentId !== null
            && $storedTarget > 0
            && $storedTarget !== $targetEnrollmentId
        ) {
            throw SifException::conflict(
                'Course change target enrollment cannot change after economic reservation'
            );
        }

        if (!in_array($status, $allowedFrom, true)) {
            if ($status === $to) {
                return;
            }
            throw SifException::conflict(
                'Course change phase order violation: ' . $status . ' -> ' . $to
            );
        }

        if ($to === 'ACADEMIC_PENDING' && $targetEnrollmentId !== null) {
            $db->prepare(
                'UPDATE course_change_event
                 SET STATUS = ?, TARGET_ENROLLMENT_ID = ?
                 WHERE UUID_EVENT = ?'
            )->execute([$to, $targetEnrollmentId, $uuidEvent]);
            return;
        }

        if ($to === 'COMMUNICATION_PENDING') {
            $db->prepare(
                'UPDATE course_change_event
                 SET STATUS = ?, TARGET_ENROLLMENT_ID = ?, ACADEMIC_COMPLETED_AT = CURRENT_TIMESTAMP(6)
                 WHERE UUID_EVENT = ?'
            )->execute([$to, $targetEnrollmentId, $uuidEvent]);
            return;
        }

        if ($to === 'COMPLETED') {
            $db->prepare(
                'UPDATE course_change_event
                 SET STATUS = ?, COMPLETED_AT = CURRENT_TIMESTAMP(6)
                 WHERE UUID_EVENT = ?'
            )->execute([$to, $uuidEvent]);
            return;
        }

        $db->prepare(
            'UPDATE course_change_event SET STATUS = ? WHERE UUID_EVENT = ?'
        )->execute([$to, $uuidEvent]);
    }

    public function movements(\PDO $db, string $uuidEvent): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM course_change_economic_movement
             WHERE UUID_EVENT = ? ORDER BY CREATED_AT, UUID_MOVEMENT'
        );
        $stmt->execute([$uuidEvent]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function hasPendingEconomicMovements(
        \PDO $db,
        string $uuidEvent
    ): bool {
        $stmt = $db->prepare(
            "SELECT 1 FROM course_change_economic_movement
             WHERE UUID_EVENT = ? AND STATUS = 'PLANNED'
             LIMIT 1"
        );
        $stmt->execute([$uuidEvent]);

        return $stmt->fetchColumn() !== false;
    }

    public function markEconomicMovementCommitted(
        \PDO $db,
        string $uuidMovement,
        array $execution
    ): void {
        $stmt = $db->prepare(
            'SELECT STATUS, DETAILS_JSON
             FROM course_change_economic_movement
             WHERE UUID_MOVEMENT = ?
             FOR UPDATE'
        );
        $stmt->execute([$uuidMovement]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::notFound(
                'Course-change economic movement not found'
            );
        }

        $status = strtoupper((string) $row['STATUS']);
        if ($status === 'COMMITTED') {
            return;
        }
        if ($status !== 'PLANNED') {
            throw SifException::conflict(
                'Course-change economic movement is not executable from status ' . $status
            );
        }

        $details = json_decode((string) $row['DETAILS_JSON'], true);
        if (!is_array($details)) {
            $details = [];
        }
        $details['execution'] = $execution;

        $db->prepare(
            "UPDATE course_change_economic_movement
             SET STATUS = 'COMMITTED', DETAILS_JSON = ?
             WHERE UUID_MOVEMENT = ? AND STATUS = 'PLANNED'"
        )->execute([
            $this->json($details),
            $uuidMovement,
        ]);
    }

    public function fiscalEffect(\PDO $db, string $uuidEvent): ?array
    {
        $stmt = $db->prepare(
            'SELECT * FROM course_change_fiscal_effect
             WHERE UUID_EVENT = ? LIMIT 1'
        );
        $stmt->execute([$uuidEvent]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function phases(\PDO $db, string $uuidEvent): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_PHASE_EVENT, PHASE, RESULT, DETAILS_JSON, ACTOR_ID, OCCURRED_AT
             FROM course_change_phase_event WHERE UUID_EVENT = ? ORDER BY ID'
        );
        $stmt->execute([$uuidEvent]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function assertSameEvent(array $existing, array $event): void
    {
        if ((int) $existing['SOURCE_ENROLLMENT_ID'] !== (int) $event['source_enrollment_id']
            || (string) $existing['SOURCE_COURSE'] !== (string) $event['source_course']
            || (string) $existing['TARGET_COURSE'] !== (string) $event['target_course']
            || (string) $existing['PREVIEW_FINGERPRINT'] !== (string) $event['preview_fingerprint']
            || (string) $existing['ECONOMIC_ACTION'] !== (string) $event['economic_action']
            || (string) $existing['FISCAL_ACTION'] !== (string) $event['fiscal_action']
            || (string) $existing['REASON'] !== (string) $event['reason']
            || !$this->sameJson(
                (string) $existing['DECISION_JSON'],
                (array) $event['decision']
            )
        ) {
            throw SifException::conflict(
                'Course change idempotency key already exists with another payload'
            );
        }
    }

    private function sameJson(string $stored, array $expected): bool
    {
        try {
            $decoded = json_decode($stored, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        return is_array($decoded) && $decoded == $expected;
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid course-change monetary value');
        }
        return number_format((float) $value, 2, '.', '');
    }
}
