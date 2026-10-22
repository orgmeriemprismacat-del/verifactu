<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-008 DEV-only prototype: durable pre-submit reservation.
 *
 * Table sif_incident_command_prepare is intentionally NOT migrated/created
 * by this class. A missing schema is an error, NEVER a reason to bypass
 * preparation. Immutable command identity; no notes/evidence stored.
 */
final class IncidentCommandPreparation
{
    private const ACTIONS = [
        'assign' => 'ASSIGN', 'evidence' => 'ADD_EVIDENCE',
        'resolve' => 'RESOLVE', 'dismiss' => 'DISMISS', 'reopen' => 'REOPEN',
    ];

    public static function enabled(): bool
    {
        return getenv('SIF_UC008_DURABLE_PREPARE_ENABLED') === '1'
            && in_array(strtolower(trim((string) (getenv('SIF_ENV') ?: ''))),
                ['dev', 'development'], true);
    }

    /** Verify the effective MySQL schema, not just a caller-provided SIF_ENV. */
    private function assertDevelopmentDatabase(\PDO $db): void
    {
        if (!self::enabled()) {
            throw SifException::unavailable('Durable incident preparation is disabled');
        }
        try {
            $statement = $db->query('SELECT DATABASE()');
            $schema = $statement === false ? false : $statement->fetchColumn();
        } catch (\Throwable) {
            throw SifException::unavailable('Durable incident database cannot be verified');
        }
        if (!is_string($schema) || !hash_equals('sif_dev', $schema)) {
            throw SifException::unavailable('Durable incident database does not match DEV');
        }
    }

    /** An uncommitted claim must never be mistaken for a one-use reservation. */
    private function assertClaimAutocommit(\PDO $db): void
    {
        try {
            $stmt = $db->query('SELECT @@SESSION.autocommit');
            $setting = $stmt === false ? false : $stmt->fetchColumn();
        } catch (\Throwable) {
            throw SifException::unavailable('Incident dispatch autocommit cannot be verified');
        }
        if ($setting !== 1 && $setting !== '1') {
            throw SifException::unavailable('Incident dispatch requires autocommit');
        }
    }

    private function actor(array $actor, array $manageRoles): string
    {
        $id = $actor['actor_id'] ?? null;
        $roles = is_array($actor['roles'] ?? null) ? $actor['roles'] : [];
        $allowed = array_map(static fn ($r): string => strtoupper(trim((string) $r)), $manageRoles);
        $actual = array_map(static fn ($r): string => strtoupper(trim((string) $r)), $roles);
        if (!is_string($id) || $id === '' || strlen($id) > 120
            || $allowed === [] || array_intersect($actual, $allowed) === []) {
            throw SifException::forbidden('Incident command preparation permission denied');
        }
        return $id;
    }

    /** @return array<string,string|int> */
    private function identity(array $command): array
    {
        $action = $command['action'] ?? null;
        $id = $command['incident_id'] ?? null;
        $correlation = $command['correlation_id'] ?? null;
        $key = $command['idempotency_key'] ?? null;
        if (!is_string($action) || !isset(self::ACTIONS[$action])
            || !is_int($id) || $id <= 0
            || !is_string($correlation)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $correlation) !== 1
            || !is_string($key)
            || strlen($key) > 140
            || !hash_equals('PANEL|' . strtoupper($action) . '|' . $id . '|' . $correlation, $key)) {
            throw SifException::validation('Invalid prepared incident command identity');
        }
        $serialized = json_encode($command, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($serialized) > 32768) {
            throw SifException::validation('Prepared incident command is too large');
        }
        return [
            'action' => $action, 'type' => self::ACTIONS[$action],
            'incident_id' => $id, 'correlation_id' => $correlation,
            'idempotency_key' => $key, 'payload_hash' => hash('sha256', $serialized),
        ];
    }

    public function prepare(\PDO $db, array $actor, array $manageRoles, array $command): array
    {
        $actorId = $this->actor($actor, $manageRoles);
        $this->assertDevelopmentDatabase($db);
        // A pre-submit acknowledgement must represent a COMMITTED row,
        // not a pending transaction or an unconfirmed INSERT.
        if ($db->inTransaction()) {
            throw SifException::conflict('Cannot prepare command inside another transaction');
        }
        $this->assertClaimAutocommit($db);
        $identity = $this->identity($command);
        $params = [
            $actorId, $identity['incident_id'], $identity['type'],
            $identity['correlation_id'], $identity['idempotency_key'],
            $identity['payload_hash'],
        ];
        try {
            $stmt = $db->prepare('INSERT INTO sif_incident_command_prepare
                (ACTOR_ID, INCIDENT_ID, ACTION_TYPE, CORRELATION_ID, IDEMPOTENCY_KEY, PAYLOAD_SHA256)
                VALUES (?, ?, ?, ?, ?, ?)');
            if ($stmt === false || $stmt->execute($params) !== true || $stmt->rowCount() !== 1) {
                // PDO with a nonexception error mode may silently return false.
                // Never issue a prepared=true receipt without exactly one row.
                throw SifException::unavailable('Incident command preparation not confirmed');
            }
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            // Same key and exact payload is an idempotent prepare. Another
            // outstanding actor command or collated key is a hard conflict.
            $stored = $this->findByKey($db, $identity['idempotency_key']);
            if ($stored === null || !$this->matches($stored, $actorId, $identity)
                || $stored['COMPLETED_AT'] !== null) {
                throw SifException::conflict('Another command requires reconciliation');
            }
            return ['ok' => true, 'prepared' => true, 'reused' => true,
                'retry_authorized' => false];
        }
        return ['ok' => true, 'prepared' => true, 'reused' => false,
            'retry_authorized' => false];
    }

    public function assertPrepared(\PDO $db, array $actor, array $manageRoles, array $command): void
    {
        $actorId = $this->actor($actor, $manageRoles);
        $this->assertDevelopmentDatabase($db);
        $identity = $this->identity($command);
        $stored = $this->findByKey($db, $identity['idempotency_key']);
        if ($stored === null || !$this->matches($stored, $actorId, $identity)
            || $stored['COMPLETED_AT'] !== null) {
            throw SifException::conflict('Incident command not durably prepared');
        }
    }

    /**
     * One-use dispatch claim for the DEV-only proposed ledger.
     *
     * The write is an atomic compare-and-set on an already prepared identity.
     * It is deliberately committed BEFORE the existing lifecycle transaction:
     * a failed or uncertain lifecycle attempt never authorizes another POST.
     * No journal writes, retries, resets or expiration here.
     * The pending DDL must provide DISPATCH_CLAIMED_AT; absent schema fails.
     */
    public function claimDispatch(\PDO $db, array $actor, array $manageRoles, array $command): void
    {
        $this->assertPrepared($db, $actor, $manageRoles, $command);
        if ($db->inTransaction()) {
            throw SifException::conflict('Cannot claim dispatch inside another transaction');
        }
        // ConnectionFactory normally uses autocommit. Prove the effective
        // SESSION setting before any claim write, even if the DSN overrides it.
        $this->assertClaimAutocommit($db);
        $actorId = $this->actor($actor, $manageRoles);
        $identity = $this->identity($command);
        $statement = $db->prepare(
            'UPDATE sif_incident_command_prepare
             SET DISPATCH_CLAIMED_AT = CURRENT_TIMESTAMP(6)
             WHERE ACTOR_ID = ? AND INCIDENT_ID = ? AND ACTION_TYPE = ?
               AND CORRELATION_ID = ? AND IDEMPOTENCY_KEY = ?
               AND PAYLOAD_SHA256 = ? AND COMPLETED_AT IS NULL
               AND DISPATCH_CLAIMED_AT IS NULL'
        );
        if ($statement === false || $statement->execute([
            $actorId, $identity['incident_id'], $identity['type'],
            $identity['correlation_id'], $identity['idempotency_key'],
            $identity['payload_hash'],
        ]) !== true) {
            throw SifException::unavailable('Incident dispatch claim not confirmed');
        }
        if ($statement->rowCount() !== 1) {
            throw SifException::conflict('Incident command already dispatched or requires review');
        }
    }

    /**
     * Reports the single active command without revealing its key. Until a
     * shared, atomic payload proof exists, matching journal identity remains
     * REVIEW_REQUIRED and never updates COMPLETED_AT or authorizes retry.
     */
    public function status(\PDO $db, array $actor, array $manageRoles): array
    {
        $actorId = $this->actor($actor, $manageRoles);
        $this->assertDevelopmentDatabase($db);
        if ($db->inTransaction()) {
            throw SifException::conflict('Cannot reconcile inside an unrelated transaction');
        }
        if ($db->beginTransaction() !== true) {
            throw SifException::unavailable('Durable incident status transaction unavailable');
        }
        try {
            $query = $db->prepare(
                'SELECT ID, ACTOR_ID, INCIDENT_ID, ACTION_TYPE, CORRELATION_ID,
                        IDEMPOTENCY_KEY, PAYLOAD_SHA256, COMPLETED_AT
                 FROM sif_incident_command_prepare
                 WHERE ACTOR_ID = ? AND COMPLETED_AT IS NULL
                 LIMIT 2 FOR UPDATE'
            );
            if ($query === false || $query->execute([$actorId]) !== true) {
                throw SifException::unavailable('Durable incident status lookup unavailable');
            }
            $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Durable incident status result unavailable');
            }
            if (count($rows) > 1) {
                throw SifException::conflict('Multiple prepared commands need manual review');
            }
            if ($rows === []) {
                if ($db->commit() !== true) {
                    throw SifException::unavailable('Durable incident status transaction not confirmed');
                }
                return ['ok' => true, 'status' => 'READY', 'retry_authorized' => false];
            }
            $stored = $rows[0];
            if (!is_string($stored['ACTOR_ID'] ?? null)
                || !hash_equals($actorId, $stored['ACTOR_ID'])) {
                throw SifException::conflict('Ambiguous prepared command actor');
            }
            $journal = $this->findJournal($db, (int) $stored['INCIDENT_ID'], (string) $stored['IDEMPOTENCY_KEY']);
            $journalIdentityConfirmed = $journal !== null && $this->journalMatches($stored, $journal);
            // UC-081 PAYLOAD_HASH covers a server-derived lifecycle projection,
            // NOT the HTTP JSON held by PAYLOAD_SHA256 in this proposed ledger.
            // Matching actor/key/action/correlation alone CANNOT prove that the
            // prepared payload was executed. Never mark COMPLETED_AT or release
            // an actor's unique active slot without an approved atomic proof.
            if ($db->commit() !== true) {
                throw SifException::unavailable('Durable incident status transaction not confirmed');
            }
            return ['ok' => true, 'status' => 'REVIEW_REQUIRED',
                'incident_id' => (int) $stored['INCIDENT_ID'],
                'journal_identity_confirmed' => $journalIdentityConfirmed,
                'payload_provenance_confirmed' => false,
                'retry_authorized' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private function findByKey(\PDO $db, string $key): ?array
    {
        $stmt = $db->prepare(
            'SELECT ID, ACTOR_ID, INCIDENT_ID, ACTION_TYPE, CORRELATION_ID,
                    IDEMPOTENCY_KEY, PAYLOAD_SHA256, COMPLETED_AT
             FROM sif_incident_command_prepare WHERE IDEMPOTENCY_KEY = ? LIMIT 1'
        );
        if ($stmt === false || $stmt->execute([$key]) !== true) {
            throw SifException::unavailable('Durable incident identity lookup unavailable');
        }
        $value = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($value) ? $value : null;
    }

    private function matches(array $row, string $actor, array $identity): bool
    {
        foreach (['ACTOR_ID' => $actor,
                  'ACTION_TYPE' => $identity['type'],
                  'CORRELATION_ID' => $identity['correlation_id'],
                  'IDEMPOTENCY_KEY' => $identity['idempotency_key'],
                  'PAYLOAD_SHA256' => $identity['payload_hash']] as $field => $expected) {
            if (!is_string($row[$field] ?? null)
                || !hash_equals($expected, $row[$field])) return false;
        }
        return (int) ($row['INCIDENT_ID'] ?? 0) === $identity['incident_id'];
    }

    private function findJournal(\PDO $db, int $incidentId, string $key): ?array
    {
        $stmt = $db->prepare(
            'SELECT UUID_ACTION, ACTION_TYPE, ACTOR_ID, CORRELATION_ID, IDEMPOTENCY_KEY
             FROM sif_incident_action WHERE INCIDENT_ID = ? AND IDEMPOTENCY_KEY = ? LIMIT 1'
        );
        if ($stmt === false || $stmt->execute([$incidentId, $key]) !== true) {
            throw SifException::unavailable('Durable incident journal lookup unavailable');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function journalMatches(array $stored, array $journal): bool
    {
        foreach (['ACTION_TYPE', 'ACTOR_ID', 'CORRELATION_ID', 'IDEMPOTENCY_KEY'] as $field) {
            if (!is_string($stored[$field] ?? null)
                || !is_string($journal[$field] ?? null)
                || !hash_equals($stored[$field], $journal[$field])) {
                return false;
            }
        }
        return is_string($journal['UUID_ACTION'] ?? null) && $journal['UUID_ACTION'] !== '';
    }
}
