<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Contract\FiscalCorrectionCaseStoreInterface;
use Prisma\Sif\Exception\SifException;

/** Durable UC-074 state is an append-only stream in the existing audit table. */
final class FiscalCorrectionCaseRepository implements FiscalCorrectionCaseStoreInterface
{
    private SifAuditEventRepository $audit;
    private array $heldLocks = [];

    public function __construct(private PDO $db, ?SifAuditEventRepository $audit = null)
    {
        $this->audit = $audit ?? new SifAuditEventRepository();
    }

    public function lock(string $key, callable $work): mixed
    {
        if ($this->db->inTransaction()) {
            throw SifException::conflict('UC-074 case requires an independent transaction boundary');
        }
        $name = 'sif:uc074:case:' . substr(hash('sha256', $key), 0, 48);
        if (isset($this->heldLocks[$name])) {
            throw SifException::conflict('UC-074 case operation is already in progress');
        }
        $statement = $this->db->prepare('SELECT GET_LOCK(?, 5)');
        $statement->execute([$name]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw SifException::conflict('UC-074 case is currently locked');
        }
        $this->heldLocks[$name] = true;
        try {
            return $work();
        } finally {
            unset($this->heldLocks[$name]);
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]);
        }
    }

    public function findByRequest(string $actor, string $requestId, string $environment): ?array
    {
        $statement = $this->db->prepare(
            "SELECT RESOURCE_ID, ACTOR_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON
             FROM sif_audit_event
             WHERE RESOURCE_TYPE = 'FISCAL_CORRECTION_CASE'
               AND ACTOR_ID = ? AND SOURCE_ENVIRONMENT = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.case.operation_request_id')) = ?
             ORDER BY ID DESC LIMIT 1"
        );
        $statement->execute([$actor, strtoupper($environment), $requestId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->decode($row) : null;
    }

    public function load(string $caseUuid): ?array
    {
        $statement = $this->db->prepare(
            "SELECT RESOURCE_ID, ACTOR_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON
             FROM sif_audit_event
             WHERE RESOURCE_TYPE = 'FISCAL_CORRECTION_CASE' AND RESOURCE_ID = ?
             ORDER BY ID DESC LIMIT 1"
        );
        $statement->execute([$caseUuid]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->decode($row) : null;
    }

    public function save(array $case, string $action, array $actor): void
    {
        if (!in_array($action, ['PROPOSED', 'REVIEW_REQUIRED', 'CONFIRMED',
            'EXECUTION_STARTED', 'EXECUTION_UNCERTAIN', 'COMPLETED'], true)) {
            throw SifException::validation('Unsupported UC-074 case audit action');
        }
        if (($case['actor_id'] ?? null) !== ($actor['actor_id'] ?? null)
            || !is_string($case['case_uuid'] ?? null)
            || !is_string($case['environment'] ?? null)
            || !is_string($case['operation_request_id'] ?? null)) {
            throw SifException::conflict('UC-074 case audit identity does not match');
        }
        // All saves are durable before the executor's independent transaction.
        if ($this->db->inTransaction()) {
            throw SifException::conflict('UC-074 case audit cannot join another transaction');
        }
        $requestId = $actor['request_id'] ?? $case['operation_request_id'];
        if (!is_string($requestId) || trim($requestId) === '' || strlen($requestId) > 120) {
            throw SifException::validation('Invalid UC-074 case transport request');
        }
        $this->audit->append($this->db, [
            'request_id' => $requestId,
            'correlation_id' => $case['case_uuid'],
            'action' => 'FISCAL_CORRECTION_CASE_' . $action,
            'result' => $action === 'COMPLETED' ? 'SUCCEEDED' : $action,
            'resource_type' => 'FISCAL_CORRECTION_CASE',
            'resource_id' => $case['case_uuid'],
            'source_environment' => $case['environment'],
            'source_channel' => 'INTERNAL_API',
            'actor_type' => 'HUMAN',
            'actor_id' => $case['actor_id'],
            'actor_role' => is_string($actor['fiscal_correction_role'] ?? null)
                ? $actor['fiscal_correction_role'] : null,
            'reason_code' => $case['proposal']['reason_code'] ?? null,
            'changeset' => ['schema_version' => 1, 'case' => $case],
        ]);
    }

    private function decode(array $row): array
    {
        try {
            $payload = json_decode((string) ($row['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::unavailable('UC-074 case audit cannot be read');
        }
        $case = $payload['case'] ?? null;
        if (($payload['schema_version'] ?? null) !== 1 || !is_array($case)
            || ($case['case_uuid'] ?? null) !== ($row['RESOURCE_ID'] ?? null)
            || ($case['actor_id'] ?? null) !== ($row['ACTOR_ID'] ?? null)
            || ($case['environment'] ?? null) !== ($row['SOURCE_ENVIRONMENT'] ?? null)) {
            throw SifException::unavailable('UC-074 case audit identity is inconsistent');
        }
        return $case;
    }
}
