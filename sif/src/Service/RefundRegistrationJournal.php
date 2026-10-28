<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Immutable snapshots in the existing audit stream; no parallel financial ledger. */
final class RefundRegistrationJournal
{
    public function load(PDO $db, string $caseId, bool $forUpdate = true): ?array
    {
        if ($forUpdate && !$db->inTransaction()) throw new \LogicException('Refund journal requires a transaction');
        $row = RefundRegistrationSql::one($db,
            "SELECT CHANGESET_JSON FROM sif_audit_event
             WHERE RESOURCE_TYPE='REFUND_REGISTRATION_CASE' AND RESOURCE_ID=?
             ORDER BY ID DESC LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : ''), [$caseId]);
        if ($row === null) return null;
        try {
            $data = json_decode($row['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw SifException::conflict('Refund case journal is malformed');
        }
        $case = $data['case'] ?? null;
        if (($data['schema_version'] ?? null) !== 1 || !is_array($case)
            || ($case['case_id'] ?? null) !== $caseId
            || !in_array($case['state'] ?? null, ['PREVIEWED', 'COMPLETED'], true)
            || !is_string($data['case_sha256'] ?? null)
            || !hash_equals($data['case_sha256'], $this->hash($case))) {
            throw SifException::conflict('Refund case journal integrity check failed');
        }
        return $case;
    }

    public function append(PDO $db, array $case, string $phase, array $context): void
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund journal requires a transaction');
        (new SifAuditEventRepository())->append($db, array_replace($context, [
            'action' => 'REFUND_REGISTRATION_' . $phase,
            'result' => 'SUCCEEDED',
            'resource_type' => 'REFUND_REGISTRATION_CASE',
            'resource_id' => $case['case_id'],
            'correlation_id' => $case['case_id'],
            'changeset' => ['schema_version' => 1, 'case' => $case, 'case_sha256' => $this->hash($case)],
        ]));
    }

    public function hash(array $data): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($data);
    }
}
