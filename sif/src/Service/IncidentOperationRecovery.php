<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-008: read-only, actor-bound lookup of an existing immutable action.
 *
 * No insert, retry, transaction, state change or assumption that an absent
 * journal row means the first request cannot still commit.
 */
final class IncidentOperationRecovery
{
    private const TYPES = [
        'assign' => 'ASSIGN',
        'evidence' => 'ADD_EVIDENCE',
        'resolve' => 'RESOLVE',
        'dismiss' => 'DISMISS',
        'reopen' => 'REOPEN',
    ];

    public function lookup(\PDO $db, array $actor, array $manageRoles, array $request): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $actorRoles = array_map(
            static fn ($role): string => strtoupper(trim((string) $role)),
            is_array($actor['roles'] ?? null) ? $actor['roles'] : []
        );
        $allowed = array_map(
            static fn ($role): string => strtoupper(trim((string) $role)),
            $manageRoles
        );
        if ($actorId === '' || $allowed === [] || array_intersect($actorRoles, $allowed) === []) {
            throw SifException::forbidden('Incident recovery permission denied');
        }

        $incidentId = $request['incident_id'] ?? null;
        $command = $request['command_action'] ?? null;
        $correlation = $request['correlation_id'] ?? null;
        $key = $request['idempotency_key'] ?? null;
        if (!is_int($incidentId) || $incidentId < 1 || !is_string($command)
            || !array_key_exists($command, self::TYPES)
            || !is_string($correlation) || !is_string($key)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $correlation) !== 1
            || strlen($key) > 140
            || !hash_equals('PANEL|' . strtoupper($command) . '|' . $incidentId . '|' . $correlation, $key)) {
            throw SifException::validation('Invalid incident recovery identity');
        }

        $stmt = $db->prepare(
            'SELECT UUID_ACTION, ACTION_TYPE, ACTOR_ID, CORRELATION_ID,
                    IDEMPOTENCY_KEY
             FROM sif_incident_action
             WHERE INCIDENT_ID = ? AND IDEMPOTENCY_KEY = ?
             LIMIT 1'
        );
        $stmt->execute([$incidentId, $key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        // VARCHAR equality in MySQL can be case/accent insensitive. The
        // indexed lookup finds a candidate, but the ORIGINAL key must match
        // byte-for-byte before a pending browser command can be released.
        $confirmed = is_array($row)
            && is_string($row['IDEMPOTENCY_KEY'] ?? null)
            && hash_equals($key, $row['IDEMPOTENCY_KEY'])
            && (string) ($row['ACTION_TYPE'] ?? '') === self::TYPES[$command]
            && hash_equals($actorId, (string) ($row['ACTOR_ID'] ?? ''))
            && hash_equals($correlation, (string) ($row['CORRELATION_ID'] ?? ''))
            && is_string($row['UUID_ACTION'] ?? null)
            && (string) $row['UUID_ACTION'] !== '';

        // Deliberately identical non-confirmed result for missing or mismatched
        // rows; no actor existence or idempotency key leakage.
        return $confirmed
            ? [
                'ok' => true,
                'recovery_status' => 'RECORDED',
                'incident_id' => $incidentId,
                'command_action' => $command,
                'uuid_action' => $row['UUID_ACTION'],
                'retry_authorized' => false,
            ]
            : [
                'ok' => true,
                'recovery_status' => 'REVIEW_REQUIRED',
                'incident_id' => $incidentId,
                'retry_authorized' => false,
            ];
    }
}
