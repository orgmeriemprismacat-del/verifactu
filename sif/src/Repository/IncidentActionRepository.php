<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

final class IncidentActionRepository
{
    public function __construct(private ?UuidGenerator $uuidGenerator = null)
    {
        $this->uuidGenerator ??= new UuidGenerator();
    }

    public function append(\PDO $db, array $action, bool $requireExisting = false): array
    {
        $incidentId = (int) ($action['incident_id'] ?? 0);
        $actionType = strtoupper(trim((string) ($action['action_type'] ?? '')));
        $previousStatus = $this->nullableUpper($action, 'previous_status', 30);
        $newStatus = strtoupper(trim((string) ($action['new_status'] ?? '')));
        $severity = strtoupper(trim((string) ($action['severity'] ?? 'MEDIUM')));
        $assigneeId = $this->nullable($action, 'assignee_id', 120);
        $actorId = $this->nullable($action, 'actor_id', 120);
        $actorRole = $this->nullableUpper($action, 'actor_role', 80);
        $reasonCode = strtoupper(trim((string) ($action['reason_code'] ?? '')));
        $details = $this->nullableText($action, 'details');
        $correlationId = trim((string) ($action['correlation_id'] ?? ''));
        $idempotencyKey = trim((string) ($action['idempotency_key'] ?? ''));
        $evidenceJson = $this->encodeEvidence($action['evidence'] ?? null);

        if ($incidentId < 1) {
            throw SifException::validation('Invalid incident action incident_id');
        }
        if ($actionType === '' || strlen($actionType) > 50) {
            throw SifException::validation('Invalid incident action type');
        }
        if ($newStatus === '' || strlen($newStatus) > 30) {
            throw SifException::validation('Invalid incident action status');
        }
        if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
            throw SifException::validation('Invalid incident action severity');
        }
        if ($reasonCode === '' || strlen($reasonCode) > 80) {
            throw SifException::validation('Invalid incident action reason');
        }
        if ($correlationId === '' || strlen($correlationId) > 120) {
            throw SifException::validation('Invalid incident action correlation');
        }
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 140) {
            throw SifException::validation('Invalid incident action idempotency key');
        }

        $idempotencyPayload = [
            'incident_id' => $incidentId,
            'action_type' => $actionType,
            'new_status' => $newStatus,
            'severity' => $severity,
            'assignee_id' => $assigneeId,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'reason_code' => $reasonCode,
            'details' => $details,
            'evidence' => $action['evidence'] ?? null,
        ];
        // Keep existing hashes immutable. New closure commands bind the criterion
        // too, with an explicit version marker in the append-only evidence.
        $legacyPayload = $idempotencyPayload;
        $closureCriteria = null;
        if (array_key_exists('closure_criteria', $action)) {
            $closureCriteria = $this->nullableText($action, 'closure_criteria');
            if ($closureCriteria === null || strlen($closureCriteria) > 4000) {
                throw SifException::validation('Invalid incident closure criteria');
            }
            $idempotencyPayload['closure_criteria'] = $closureCriteria;
            $idempotencyPayload['closure_payload_version'] = 2;
            $evidenceJson = $this->encodeEvidence([
                '_sif_closure_version' => 2,
                'closure_criteria' => $closureCriteria,
                'evidence' => $action['evidence'] ?? null,
            ]);
        }
        $idempotencyValidator = new PayloadIdempotencyValidator();
        $payloadHash = $idempotencyValidator->calculateHash($idempotencyPayload);

        // An OPEN replay can follow a duplicate INSERT recovered through a
        // current read. Its original transaction snapshot may predate the
        // winner's journal, so read that journal under the same locking rules.
        $existing = $this->findByIdempotencyKey($db, $idempotencyKey, $requireExisting);
        if ($existing !== null) {
            $this->assertReplayMatches($db, $existing, $idempotencyPayload, $legacyPayload, $closureCriteria);

            return [
                'reused' => true,
                'action_id' => (int) $existing['ID'],
                'uuid_action' => (string) $existing['UUID_ACTION'],
            ];
        }

        // Replaying an opening must verify its original journal, never invent
        // historical evidence when only the incident header has survived.
        if ($requireExisting) {
            throw SifException::conflict('Incident opening journal is missing; review the incident');
        }

        $uuidAction = $this->uuidGenerator->generate();

        try {
            $db->prepare(
                'INSERT INTO sif_incident_action (
                    UUID_ACTION, IDEMPOTENCY_KEY, PAYLOAD_HASH, INCIDENT_ID, ACTION_TYPE,
                    PREVIOUS_STATUS, NEW_STATUS, SEVERITY, ASSIGNEE_ID,
                    ACTOR_ID, ACTOR_ROLE, REASON_CODE, DETAILS,
                    EVIDENCE_JSON, CORRELATION_ID
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $uuidAction,
                $idempotencyKey,
                $payloadHash,
                $incidentId,
                $actionType,
                $previousStatus,
                $newStatus,
                $severity,
                $assigneeId,
                $actorId,
                $actorRole,
                $reasonCode,
                $details,
                $evidenceJson,
                $correlationId,
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $existing = $this->findByIdempotencyKey($db, $idempotencyKey, true);
                if ($existing !== null) {
                    $this->assertReplayMatches($db, $existing, $idempotencyPayload, $legacyPayload, $closureCriteria);

                    return [
                        'reused' => true,
                        'action_id' => (int) $existing['ID'],
                        'uuid_action' => (string) $existing['UUID_ACTION'],
                    ];
                }
            }

            throw $exception;
        }

        return [
            'reused' => false,
            'action_id' => (int) $db->lastInsertId(),
            'uuid_action' => $uuidAction,
        ];
    }

    /** Validate the immutable content, including v2 closure evidence, without rewriting it. */
    public static function hasIntactPayload(array $row): bool
    {
        $stored = $row['PAYLOAD_HASH'] ?? null;
        if (!is_string($stored) || !preg_match('/^[a-f0-9]{64}$/D', $stored)) return false;
        try {
            $evidence = json_decode((string) ($row['EVIDENCE_JSON'] ?? 'null'), true, 512, JSON_THROW_ON_ERROR);
            if ($evidence !== null && !is_array($evidence)) return false;
            $payload = [
                'incident_id'=>(int)($row['INCIDENT_ID']??0),
                'action_type'=>(string)($row['ACTION_TYPE']??''),
                'new_status'=>(string)($row['NEW_STATUS']??''),
                'severity'=>(string)($row['SEVERITY']??''),
                'assignee_id'=>$row['ASSIGNEE_ID']??null,
                'actor_id'=>$row['ACTOR_ID']??null,
                'actor_role'=>$row['ACTOR_ROLE']??null,
                'reason_code'=>(string)($row['REASON_CODE']??''),
                'details'=>$row['DETAILS']??null,
                'evidence'=>$evidence,
            ];
            $validator = new PayloadIdempotencyValidator();
            if (hash_equals($stored, $validator->calculateHash($payload))) return true;
            if (is_array($evidence) && ($evidence['_sif_closure_version']??null)===2
                && is_string($evidence['closure_criteria']??null) && array_key_exists('evidence',$evidence)) {
                $payload['evidence']=$evidence['evidence'];
                $payload['closure_criteria']=$evidence['closure_criteria'];
                $payload['closure_payload_version']=2;
                return hash_equals($stored, $validator->calculateHash($payload));
            }
        } catch (\Throwable) { return false; }
        return false;
    }

    public function listForIncident(\PDO $db, int $incidentId, bool $currentRead = false): array
    {
        if ($incidentId < 1) {
            throw SifException::validation('Invalid incident id');
        }

        $stmt = $db->prepare(
            'SELECT * FROM sif_incident_action
             WHERE INCIDENT_ID = ?
             ORDER BY CREATED_AT ASC, ID ASC' . ($currentRead ? ' FOR UPDATE' : '')
        );
        $stmt->execute([$incidentId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Caller holds the incident row lock; evidence-only appends do not supersede a command. */
    public function assertCurrentLifecycleAction(\PDO $db, int $incidentId, int $actionId): void
    {
        if ($incidentId < 1 || $actionId < 1) {
            throw SifException::validation('Invalid incident action identity');
        }
        $stmt = $db->prepare(
            "SELECT ID FROM sif_incident_action
             WHERE INCIDENT_ID = ? AND ACTION_TYPE <> 'ADD_EVIDENCE'
             ORDER BY ID DESC LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$incidentId]);
        if ((int) $stmt->fetchColumn() !== $actionId) {
            throw SifException::conflict('Incident action was superseded; reload the current incident');
        }
    }

    /**
     * Evidence-only replay is valid while it belongs to the current incident
     * cycle, even if other evidence was appended afterwards. A later ASSIGN,
     * RESOLVE, DISMISS or REOPEN supersedes it. In particular, after
     * RESOLVE -> REOPEN the same OPEN status must not revive an older
     * evidence request as if it had been added to the reopened cycle.
     *
     * Caller holds the incident row FOR UPDATE in the enclosing transaction.
     */
    public function assertEvidenceReplayInCurrentCycle(\PDO $db, int $incidentId, int $actionId): void
    {
        if ($incidentId < 1 || $actionId < 1) {
            throw SifException::validation('Invalid incident evidence action identity');
        }
        $stmt = $db->prepare(
            "SELECT ID FROM sif_incident_action
             WHERE INCIDENT_ID = ? AND ACTION_TYPE <> 'ADD_EVIDENCE'
             ORDER BY ID DESC LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$incidentId]);
        $lastLifecycleActionId = $stmt->fetchColumn();
        if ($lastLifecycleActionId === false || (int) $lastLifecycleActionId > $actionId) {
            throw SifException::conflict('Incident evidence belongs to a superseded cycle; reload the current incident');
        }
    }

    private function assertReplayMatches(
        \PDO $db,
        array $existing,
        array $payload,
        array $legacyPayload,
        ?string $closureCriteria
    ): void {
        $validator = new PayloadIdempotencyValidator();
        $storedEvidence = json_decode((string) ($existing['EVIDENCE_JSON'] ?? 'null'), true);
        // Historical evidence was user-supplied and could contain even the
        // complete v2-looking envelope. It is NOT proof of the hash format.
        // Recognize v2 only if both the envelope and its immutable v2 hash
        // agree. Otherwise allow the explicitly guarded legacy hash path,
        // which still requires current order and retained closure criterion.
        $hasV2Envelope = is_array($storedEvidence)
            && ($storedEvidence['_sif_closure_version'] ?? null) === 2
            && array_key_exists('closure_criteria', $storedEvidence)
            && array_key_exists('evidence', $storedEvidence)
            && is_string($storedEvidence['closure_criteria'])
            && hash_equals(
                (string) ($existing['PAYLOAD_HASH'] ?? ''),
                $validator->calculateHash($payload)
            );
        if ($closureCriteria !== null && !$hasV2Envelope) {
            // Legacy closures did not hash their criterion. Reuse only while
            // still the latest command AND the locked header retains it.
            $validator->assertMatches($legacyPayload, (string) ($existing['PAYLOAD_HASH'] ?? ''));
            $this->assertCurrentLifecycleAction($db, (int) $existing['INCIDENT_ID'], (int) $existing['ID']);
            $stmt = $db->prepare('SELECT CLOSURE_CRITERIA FROM errors_verifactu WHERE ID = ? FOR UPDATE');
            $stmt->execute([(int) $existing['INCIDENT_ID']]);
            if ($stmt->fetchColumn() !== $closureCriteria) {
                throw SifException::conflict('Legacy closure criteria do not match the current incident');
            }
            return;
        }
        $validator->assertMatches($payload, (string) ($existing['PAYLOAD_HASH'] ?? ''));
    }

    private function findByIdempotencyKey(\PDO $db, string $key, bool $currentRead = false): ?array
    {
        $sql = 'SELECT * FROM sif_incident_action WHERE IDEMPOTENCY_KEY = ? LIMIT 1';
        if ($currentRead) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        // MySQL VARCHAR equality can be case-insensitive. A candidate found
        // by the unique index is not an idempotent replay unless the persisted
        // command key matches byte-for-byte. Apply this to both the initial
        // lookup and the locking current-read after a duplicate INSERT.
        if (!is_string($row['IDEMPOTENCY_KEY'] ?? null)
            || !hash_equals($key, $row['IDEMPOTENCY_KEY'])) {
            throw SifException::conflict('Incident idempotency key collision requires review');
        }
        return $row;
    }

    private function nullable(array $input, string $field, int $maxLength): ?string
    {
        $value = $input[$field] ?? null;
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '' || strlen($value) > $maxLength) {
            throw SifException::validation('Invalid incident action field: ' . $field);
        }

        return $value;
    }

    private function nullableUpper(array $input, string $field, int $maxLength): ?string
    {
        $value = $this->nullable($input, $field, $maxLength);
        return $value === null ? null : strtoupper($value);
    }

    private function nullableText(array $input, string $field): ?string
    {
        $value = $input[$field] ?? null;
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private function encodeEvidence(mixed $evidence): ?string
    {
        if ($evidence === null) {
            return null;
        }
        if (!is_array($evidence)) {
            throw SifException::validation('Incident evidence must be an object or array');
        }

        return json_encode(
            $evidence,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }
}
