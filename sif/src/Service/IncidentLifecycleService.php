<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;

final class IncidentLifecycleService
{
    private array $readRoles;
    private array $manageRoles;
    private array $openRoles;
    /** Signed INTRANET actor IDs authorized to read incidents without manage roles. */
    private array $readActorIds;

    public function __construct(
        private \PDO $db,
        private TransactionRunner $transactions,
        private IncidentRepository $incidents,
        private IncidentActionRepository $actions,
        array $readRoles,
        array $manageRoles,
        ?array $openRoles = null,
        private ?IncidentCommandReceipt $commandReceipt = null,
        private bool $requireVersion = false,
        array $readActorIds = []
    ) {
        $this->readRoles = $this->normalizeRoles($readRoles);
        $this->manageRoles = $this->normalizeRoles($manageRoles);
        $this->openRoles = $this->normalizeRoles(
            $openRoles ?? $manageRoles
        );
        $this->readActorIds = array_values(array_unique(array_filter(
            $readActorIds,
            static fn (mixed $id): bool => is_string($id)
                && preg_match('/^[A-Za-z0-9._@:-]{1,120}$/D', $id) === 1
        )));
    }

    public function list(array $actor, array $filters = [], int $limit = 50): array
    {
        $this->assertRead($actor);
        $rows = array_map(
            fn (array $row): array => $this->publicIncident($row),
            $this->incidents->list($this->db, $filters, $limit)
        );

        return [
            'ok' => true,
            'count' => count($rows),
            'incidents' => $rows,
        ];
    }

    /**
     * Paginacio administrativa minimal per sincronitzacio d'avisos.
     * Reutilitza el permís de lectura SIF; no exposa dades fiscals.
     */
    public function syncPage(array $actor, int $afterId = 0, int $limit = 50): array
    {
        $this->assertRead($actor);
        return $this->incidents->syncPage($this->db, $afterId, $limit);
    }

    public function summary(array $actor): array
    {
        $this->assertRead($actor);

        return [
            'ok' => true,
            'summary' => $this->incidents->summary($this->db),
        ];
    }

    public function view(array $actor, int $incidentId): array
    {
        $this->assertRead($actor);
        $read = function (\PDO $db) use ($incidentId): array {
            // Hold the same row lock as writers while reading header+journal.
            $incident = $this->requireIncident($db, $incidentId, true);
            $actions = $this->actions->listForIncident($db, $incidentId, true);
            return [
                'ok' => true,
                'version' => $this->version($incident, $actions),
                'incident' => $this->publicIncident($incident),
                'actions' => array_map(fn (array $row): array => $this->publicAction($row), $actions),
            ];
        };
        return $this->db->inTransaction() ? $read($this->db) : $this->transactions->run($read);
    }

    public function open(array $actor, array $payload): array
    {
        $this->assertOpen($actor);
        $idempotencyKey = $this->requiredString($payload, 'idempotency_key', 140);
        $correlationId = $this->correlationId($actor, $payload);

        $operation = function (\PDO $db) use (
            $actor,
            $payload,
            $idempotencyKey,
            $correlationId
        ): array {
            $result = $this->incidents->openDetailed($db, [
                'uuid_factura' => $payload['uuid_factura'] ?? null,
                'uuid_payment' => $payload['uuid_payment'] ?? null,
                'resource_type' => $payload['resource_type'] ?? null,
                'resource_id' => $payload['resource_id'] ?? null,
                'source_type' => $payload['source_type'] ?? 'SIF_PANEL',
                'source_id' => $payload['source_id'] ?? ($actor['actor_id'] ?? null),
                'type' => $payload['type'] ?? null,
                'message' => $payload['message'] ?? null,
                'severity' => $payload['severity'] ?? 'MEDIUM',
                'correlation_id' => $correlationId,
                'idempotency_key' => $idempotencyKey,
                'reason_code' => $payload['reason_code'] ?? 'MANUAL_OPEN',
            ]);

            // Lock even on replay. The OPEN event binds evidence and the
            // authorizing actor, which the incident header hash omits.
            $incident = $this->requireIncident($db, (int) $result['incident_id'], true);
            $this->actions->append($db, [
                'incident_id' => (int) $incident['ID'],
                'action_type' => 'OPEN',
                'previous_status' => null,
                'new_status' => 'OPEN',
                'severity' => $payload['severity'] ?? 'MEDIUM',
                'assignee_id' => null,
                'actor_id' => $actor['actor_id'] ?? null,
                'actor_role' => $this->primaryOpenRole($actor),
                'reason_code' => $payload['reason_code'] ?? 'MANUAL_OPEN',
                'details' => $payload['message'] ?? null,
                'evidence' => $payload['evidence'] ?? null,
                'correlation_id' => $correlationId,
                'idempotency_key' => $this->actionKey('OPEN', $idempotencyKey),
            ], (bool) $result['reused']);

            return $result;
        };

        try {
            return $this->commandReceipt === null
                ? $this->transactions->run($operation)
                : $this->runCommand($actor, 'open', null, $payload, $operation);
        } catch (\PDOException $exception) {
            if ($this->commandReceipt !== null || (int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }

            // The losing concurrent INSERT is retried only after TransactionRunner
            // has rolled back its transaction. The new transaction can then see
            // and reuse the committed incident/action created by the winner.
            return $this->transactions->run($operation);
        }
    }

    public function assign(array $actor, int $incidentId, array $payload): array
    {
        $this->assertManage($actor);
        $this->validateVersion($payload);
        $assigneeId = $this->requiredString($payload, 'assignee_id', 120);
        $idempotencyKey = $this->requiredString($payload, 'idempotency_key', 140);
        $reasonCode = strtoupper($this->requiredString($payload, 'reason_code', 80));
        $correlationId = $this->correlationId($actor, $payload);

        return $this->runCommand($actor, 'assign', $incidentId, $payload, function (\PDO $db) use (
            $actor,
            $incidentId,
            $payload,
            $assigneeId,
            $idempotencyKey,
            $reasonCode,
            $correlationId
        ): array {
            $incident = $this->requireIncident($db, $incidentId, true);
            $version = isset($payload['expected_version'])
                ? $this->version($incident, $this->actions->listForIncident($db, $incidentId, true))
                : null;

            $severity = strtoupper(trim((string) ($payload['severity'] ?? $incident['SEVERITY'] ?? 'MEDIUM')));
            if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
                throw SifException::validation('Invalid incident severity');
            }

            $action = $this->actions->append($db, [
                'incident_id' => $incidentId,
                'action_type' => 'ASSIGN',
                'previous_status' => (string) $incident['ESTAT'],
                'new_status' => 'IN_PROGRESS',
                'severity' => $severity,
                'assignee_id' => $assigneeId,
                'actor_id' => $actor['actor_id'] ?? null,
                'actor_role' => $this->primaryRole($actor),
                'reason_code' => $reasonCode,
                'details' => $payload['details'] ?? null,
                'evidence' => $payload['evidence'] ?? null,
                'correlation_id' => $correlationId,
                'idempotency_key' => $idempotencyKey,
            ]);

            if (!$action['reused']) {
                $this->assertVersion($payload, $version);
                $this->assertActive($incident);
                $this->incidents->updateLifecycle(
                    $db,
                    $incidentId,
                    'IN_PROGRESS',
                    $severity,
                    $assigneeId,
                    null,
                    null,
                    null
                );
            } else {
                $this->actions->assertCurrentLifecycleAction($db, $incidentId, (int) $action['action_id']);
                // A direct/legacy state change without journal must not make
                // this replay advertise a completed assignment incorrectly.
                if ((string) $incident['ESTAT'] !== 'IN_PROGRESS'
                    || ($incident['ASSIGNED_TO'] ?? null) !== $assigneeId
                    || (string) ($incident['SEVERITY'] ?? '') !== $severity
                    || ($incident['RESOLVED_AT'] ?? null) !== null
                    || ($incident['RESOLUTION_NOTES'] ?? null) !== null
                    || ($incident['CLOSURE_CRITERIA'] ?? null) !== null) {
                    throw SifException::conflict('Incident header changed since the assignment; reload the incident');
                }
            }

            return [
                'ok' => true,
                'reused' => $action['reused'],
                'incident_id' => $incidentId,
                'status' => 'IN_PROGRESS',
                'assignee_id' => $assigneeId,
                'uuid_action' => $action['uuid_action'],
            ];
        });
    }

    public function addEvidence(array $actor, int $incidentId, array $payload): array
    {
        $this->assertManage($actor);
        $this->validateVersion($payload);
        $idempotencyKey = $this->requiredString($payload, 'idempotency_key', 140);
        $reasonCode = strtoupper($this->requiredString($payload, 'reason_code', 80));
        $correlationId = $this->correlationId($actor, $payload);
        $evidence = $payload['evidence'] ?? null;
        if (!is_array($evidence) || $evidence === []) {
            throw SifException::validation('Incident evidence is required');
        }

        return $this->runCommand($actor, 'evidence', $incidentId, $payload, function (\PDO $db) use (
            $actor,
            $incidentId,
            $payload,
            $idempotencyKey,
            $reasonCode,
            $correlationId,
            $evidence
        ): array {
            $incident = $this->requireIncident($db, $incidentId, true);
            $version = isset($payload['expected_version'])
                ? $this->version($incident, $this->actions->listForIncident($db, $incidentId, true))
                : null;

            $action = $this->actions->append($db, [
                'incident_id' => $incidentId,
                'action_type' => 'ADD_EVIDENCE',
                'previous_status' => (string) $incident['ESTAT'],
                'new_status' => (string) $incident['ESTAT'],
                'severity' => (string) ($incident['SEVERITY'] ?? 'MEDIUM'),
                'assignee_id' => $incident['ASSIGNED_TO'] ?? null,
                'actor_id' => $actor['actor_id'] ?? null,
                'actor_role' => $this->primaryRole($actor),
                'reason_code' => $reasonCode,
                'details' => $payload['details'] ?? null,
                'evidence' => $evidence,
                'correlation_id' => $correlationId,
                'idempotency_key' => $idempotencyKey,
            ]);

            if (!$action['reused']) {
                $this->assertVersion($payload, $version);
                $this->assertActive($incident);
            } else {
                // An old evidence command must not claim success after another
                // lifecycle cycle reopens the incident with the same status.
                $this->actions->assertEvidenceReplayInCurrentCycle(
                    $db,
                    $incidentId,
                    (int) $action['action_id']
                );
            }

            return [
                'ok' => true,
                'reused' => $action['reused'],
                'incident_id' => $incidentId,
                'status' => (string) $incident['ESTAT'],
                'uuid_action' => $action['uuid_action'],
            ];
        });
    }

    public function resolve(array $actor, int $incidentId, array $payload): array
    {
        return $this->close($actor, $incidentId, $payload, 'RESOLVED', 'RESOLVE');
    }

    public function dismiss(array $actor, int $incidentId, array $payload): array
    {
        return $this->close($actor, $incidentId, $payload, 'DISMISSED', 'DISMISS');
    }

    public function reopen(array $actor, int $incidentId, array $payload): array
    {
        $this->assertManage($actor);
        $this->validateVersion($payload);
        $idempotencyKey = $this->requiredString($payload, 'idempotency_key', 140);
        $reasonCode = strtoupper($this->requiredString($payload, 'reason_code', 80));
        $correlationId = $this->correlationId($actor, $payload);

        return $this->runCommand($actor, 'reopen', $incidentId, $payload, function (\PDO $db) use (
            $actor,
            $incidentId,
            $payload,
            $idempotencyKey,
            $reasonCode,
            $correlationId
        ): array {
            $incident = $this->requireIncident($db, $incidentId, true);
            $version = isset($payload['expected_version'])
                ? $this->version($incident, $this->actions->listForIncident($db, $incidentId, true))
                : null;

            $action = $this->actions->append($db, [
                'incident_id' => $incidentId,
                'action_type' => 'REOPEN',
                'previous_status' => (string) $incident['ESTAT'],
                'new_status' => 'OPEN',
                'severity' => (string) ($incident['SEVERITY'] ?? 'MEDIUM'),
                'assignee_id' => null,
                'actor_id' => $actor['actor_id'] ?? null,
                'actor_role' => $this->primaryRole($actor),
                'reason_code' => $reasonCode,
                'details' => $payload['details'] ?? null,
                'evidence' => $payload['evidence'] ?? null,
                'correlation_id' => $correlationId,
                'idempotency_key' => $idempotencyKey,
            ]);

            if (!$action['reused']) {
                $this->assertVersion($payload, $version);
                if (!in_array((string) $incident['ESTAT'], ['RESOLVED', 'DISMISSED'], true)) {
                    throw SifException::conflict('Only closed incidents can be reopened');
                }
                $this->incidents->updateLifecycle(
                    $db,
                    $incidentId,
                    'OPEN',
                    (string) ($incident['SEVERITY'] ?? 'MEDIUM'),
                    null,
                    null,
                    null,
                    null
                );
            } else {
                $this->actions->assertCurrentLifecycleAction($db, $incidentId, (int) $action['action_id']);
                if ((string) $incident['ESTAT'] !== 'OPEN'
                    || ($incident['ASSIGNED_TO'] ?? null) !== null
                    || ($incident['RESOLVED_AT'] ?? null) !== null
                    || ($incident['RESOLUTION_NOTES'] ?? null) !== null
                    || ($incident['CLOSURE_CRITERIA'] ?? null) !== null) {
                    throw SifException::conflict('Incident header changed since reopening; reload the incident');
                }
            }

            return [
                'ok' => true,
                'reused' => $action['reused'],
                'incident_id' => $incidentId,
                'status' => 'OPEN',
                'uuid_action' => $action['uuid_action'],
            ];
        });
    }

    private function close(
        array $actor,
        int $incidentId,
        array $payload,
        string $targetStatus,
        string $actionType
    ): array {
        $this->assertManage($actor);
        $this->validateVersion($payload);
        $idempotencyKey = $this->requiredString($payload, 'idempotency_key', 140);
        $reasonCode = strtoupper($this->requiredString($payload, 'reason_code', 80));
        $closureCriteria = $this->requiredString($payload, 'closure_criteria', 4000);
        $resolutionNotes = $this->requiredString($payload, 'resolution_notes', 8000);
        $correlationId = $this->correlationId($actor, $payload);
        $evidence = $payload['evidence'] ?? null;

        if ($targetStatus === 'RESOLVED' && (!is_array($evidence) || $evidence === [])) {
            throw SifException::validation('Resolution evidence is required');
        }

        return $this->runCommand($actor, $actionType === 'RESOLVE' ? 'resolve' : 'dismiss', $incidentId, $payload, function (\PDO $db) use (
            $actor,
            $incidentId,
            $payload,
            $targetStatus,
            $actionType,
            $idempotencyKey,
            $reasonCode,
            $closureCriteria,
            $resolutionNotes,
            $correlationId,
            $evidence
        ): array {
            $incident = $this->requireIncident($db, $incidentId, true);
            $version = isset($payload['expected_version'])
                ? $this->version($incident, $this->actions->listForIncident($db, $incidentId, true))
                : null;

            $action = $this->actions->append($db, [
                'incident_id' => $incidentId,
                'action_type' => $actionType,
                'previous_status' => (string) $incident['ESTAT'],
                'new_status' => $targetStatus,
                'severity' => (string) ($incident['SEVERITY'] ?? 'MEDIUM'),
                'assignee_id' => $incident['ASSIGNED_TO'] ?? null,
                'actor_id' => $actor['actor_id'] ?? null,
                'actor_role' => $this->primaryRole($actor),
                'reason_code' => $reasonCode,
                'details' => $resolutionNotes,
                'closure_criteria' => $closureCriteria,
                'evidence' => $evidence,
                'correlation_id' => $correlationId,
                'idempotency_key' => $idempotencyKey,
            ]);

            if (!$action['reused']) {
                $this->assertVersion($payload, $version);
                $this->assertActive($incident);
                $this->incidents->updateLifecycle(
                    $db,
                    $incidentId,
                    $targetStatus,
                    (string) ($incident['SEVERITY'] ?? 'MEDIUM'),
                    $incident['ASSIGNED_TO'] ?? null,
                    (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u'),
                    $resolutionNotes,
                    $closureCriteria
                );
            } else {
                $this->actions->assertCurrentLifecycleAction($db, $incidentId, (int) $action['action_id']);
                if ((string) $incident['ESTAT'] !== $targetStatus
                    || ($incident['CLOSURE_CRITERIA'] ?? null) !== $closureCriteria
                    || ($incident['RESOLUTION_NOTES'] ?? null) !== $resolutionNotes) {
                    throw SifException::conflict('Incident closure changed without matching journal; reload the incident');
                }
            }

            return [
                'ok' => true,
                'reused' => $action['reused'],
                'incident_id' => $incidentId,
                'status' => $targetStatus,
                'uuid_action' => $action['uuid_action'],
            ];
        });
    }

    private function runCommand(array $actor, string $action, ?int $incidentId, array $payload, callable $operation): array
    {
        if ($this->commandReceipt === null) return $this->transactions->run($operation);
        if (($payload['action'] ?? null) !== $action || ($payload['incident_id'] ?? null) !== $incidentId) {
            throw SifException::validation('Incident command body and target differ');
        }
        $ticket = $this->commandReceipt->beginAttempt($actor, $action, $incidentId, $payload);
        if ($this->db->inTransaction() || !$this->db->beginTransaction()) {
            throw SifException::unavailable('Incident lifecycle transaction unavailable');
        }
        try {
            $this->commandReceipt->claim($this->db, $ticket);
            $result = $operation($this->db);
            $result = $this->commandReceipt->complete($this->db, $ticket, $result);
            if (!$this->db->commit()) throw SifException::unavailable('Incident lifecycle commit unavailable');
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function validateVersion(array $payload): void
    {
        if (!array_key_exists('expected_version', $payload)) {
            if ($this->requireVersion) throw SifException::validation('Incident version is required; reload the incident');
            return;
        }
        if (!is_string($payload['expected_version'])
            || !preg_match('/^[a-f0-9]{64}$/D', $payload['expected_version'])) {
            throw SifException::validation('Invalid incident version');
        }
    }

    private function assertVersion(array $payload, ?string $current): void
    {
        if (isset($payload['expected_version'])
            && ($current === null || !hash_equals($current, $payload['expected_version']))) {
            throw SifException::conflict('Incident changed; reload it before starting a new action');
        }
    }

    private function version(array $incident, array $actions): string
    {
        $header = [];
        foreach (['ID', 'UUID_INCIDENT', 'ESTAT', 'SEVERITY', 'ASSIGNED_TO',
            'RESOLVED_AT', 'RESOLUTION_NOTES', 'CLOSURE_CRITERIA', 'UUID_FACTURA',
            'UUID_PAYMENT', 'RESOURCE_TYPE', 'RESOURCE_ID', 'SOURCE_TYPE', 'SOURCE_ID',
            'TIPUS_INCIDENCIA', 'DETAILS', 'CORRELATION_ID', 'CREATED_AT', 'UPDATED_AT'] as $field) {
            $header[$field] = isset($incident[$field]) ? (string) $incident[$field] : null;
        }
        $lastAction = 0;
        foreach ($actions as $action) $lastAction = max($lastAction, (int) $action['ID']);
        return hash('sha256', json_encode([$header, $lastAction], JSON_THROW_ON_ERROR));
    }

    private function publicIncident(array $incident): array
    {
        unset($incident['IDEMPOTENCY_KEY'], $incident['IDEMPOTENCY_PAYLOAD_HASH']);
        return $incident;
    }

    private function publicAction(array $action): array
    {
        unset($action['IDEMPOTENCY_KEY'], $action['PAYLOAD_HASH']);
        return $action;
    }

    private function requireIncident(\PDO $db, int $incidentId, bool $forUpdate): array
    {
        $incident = $this->incidents->findById($db, $incidentId, $forUpdate);
        if ($incident === null) {
            throw SifException::notFound('Incident not found');
        }

        return $incident;
    }

    private function assertActive(array $incident): void
    {
        if (in_array((string) ($incident['ESTAT'] ?? ''), ['RESOLVED', 'DISMISSED'], true)) {
            throw SifException::conflict('Incident is already closed');
        }
    }

    private function assertRead(array $actor): void
    {
        if ($this->hasAnyRole(
            $actor, array_values(array_unique(array_merge($this->readRoles, $this->manageRoles)))
        )) {
            return;
        }
        // Only the server-signed authenticated INTRANET actor identity counts.
        // Actor-specific read access never grants OPEN, ASSIGN, RESOLVE or UPDATE.
        $id = $actor['actor_id'] ?? null;
        if (is_string($id) && $id !== ''
            && in_array($id, $this->readActorIds, true)
            && is_array($actor['roles'] ?? null)
            && $actor['roles'] !== []) {
            return;
        }
        throw SifException::forbidden('Incident read permission denied');
    }

    private function assertOpen(array $actor): void
    {
        $allowed = array_values(array_unique(array_merge(
            $this->openRoles,
            $this->manageRoles
        )));
        if (!$this->hasAnyRole($actor, $allowed)) {
            throw SifException::forbidden('Incident open permission denied');
        }
    }

    private function assertManage(array $actor): void
    {
        if (!$this->hasAnyRole($actor, $this->manageRoles)) {
            throw SifException::forbidden('Incident management permission denied');
        }
    }

    private function hasAnyRole(array $actor, array $allowed): bool
    {
        if ($allowed === []) {
            return false;
        }

        $roles = $this->normalizeRoles(is_array($actor['roles'] ?? null) ? $actor['roles'] : []);
        return array_intersect($roles, $allowed) !== [];
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }

        return array_keys($normalized);
    }

    private function primaryOpenRole(array $actor): ?string
    {
        $roles = $this->normalizeRoles(
            is_array($actor['roles'] ?? null)
                ? $actor['roles']
                : []
        );
        $allowed = array_values(array_unique(array_merge(
            $this->openRoles,
            $this->manageRoles
        )));

        foreach ($roles as $role) {
            if (in_array($role, $allowed, true)) {
                return $role;
            }
        }

        return $roles[0] ?? null;
    }

    private function primaryRole(array $actor): ?string
    {
        $roles = $this->normalizeRoles(is_array($actor['roles'] ?? null) ? $actor['roles'] : []);

        // Mutating lifecycle operations are authorized through manageRoles.
        // Persist the role that actually grants that authority instead of the
        // first (possibly read-only) role received in a multi-role actor.
        foreach ($roles as $role) {
            if (in_array($role, $this->manageRoles, true)) {
                return $role;
            }
        }

        return $roles[0] ?? null;
    }

    private function correlationId(array $actor, array $payload): string
    {
        $value = trim((string) ($payload['correlation_id'] ?? $actor['request_id'] ?? ''));
        if ($value === '' || strlen($value) > 120) {
            throw SifException::validation('Incident correlation_id is required');
        }

        return $value;
    }

    private function requiredString(array $payload, string $field, int $maxLength): string
    {
        $value = trim((string) ($payload[$field] ?? ''));
        if ($value === '' || strlen($value) > $maxLength) {
            throw SifException::validation('Invalid incident field: ' . $field);
        }

        return $value;
    }

    private function actionKey(string $action, string $idempotencyKey): string
    {
        return 'INCIDENT|' . strtoupper($action) . '|' . hash('sha256', $idempotencyKey);
    }
}
