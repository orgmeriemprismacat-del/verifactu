<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class BackupRestoreEvidenceRepository
{
    public function findByUuid(\PDO $db, string $uuid, bool $forUpdate = false): ?array
    {
        $uuid = strtolower(trim($uuid));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Invalid backup evidence UUID');
        }

        $sql = 'SELECT * FROM backup_restore_evidence WHERE UUID_EVIDENCE = ? LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute([$uuid]) !== true) {
            throw SifException::unavailable('SIF backup evidence read was not confirmed');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false && !in_array((string) $stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('SIF backup evidence fetch failed');
        }

        return is_array($row) ? $row : null;
    }

    public function auditSummary(?array $evidence): ?array
    {
        if ($evidence === null) {
            return null;
        }

        $summary = array_intersect_key($evidence, array_fill_keys([
            'UUID_EVIDENCE',
            'OPERATION_TYPE',
            'ENVIRONMENT',
            'BACKUP_HASH',
            'STATUS',
            'INTEGRITY_RESULT',
            'RPO_MINUTES',
            'RTO_MINUTES',
            'STARTED_AT',
            'FINISHED_AT',
        ], true));

        foreach ([
            'BACKUP_REFERENCE' => 'BACKUP_REFERENCE_HASH',
            'SCOPE_JSON' => 'SCOPE_HASH',
            'EXECUTED_BY' => 'EXECUTED_BY_HASH',
            'EVIDENCE_JSON' => 'EVIDENCE_HASH',
        ] as $source => $target) {
            $value = trim((string) ($evidence[$source] ?? ''));
            $summary[$target] = $value === '' ? null : hash('sha256', $value);
        }

        return $summary;
    }

    public function isAcceptable(array $evidence, string $environment): bool
    {
        $status = strtoupper(trim((string) ($evidence['STATUS'] ?? '')));
        $integrity = strtoupper(trim((string) ($evidence['INTEGRITY_RESULT'] ?? '')));
        $actualEnvironment = strtolower(trim((string) ($evidence['ENVIRONMENT'] ?? '')));
        $operationType = strtoupper(trim((string) ($evidence['OPERATION_TYPE'] ?? '')));
        $backupReference = trim((string) ($evidence['BACKUP_REFERENCE'] ?? ''));
        $backupHash = strtolower(trim((string) ($evidence['BACKUP_HASH'] ?? '')));
        $scopeJson = trim((string) ($evidence['SCOPE_JSON'] ?? ''));
        $scope = $scopeJson === '' ? null : json_decode($scopeJson, true);

        $rpo = filter_var(
            $evidence['RPO_MINUTES'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );
        $rto = filter_var(
            $evidence['RTO_MINUTES'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );

        $startedAt = strtotime(trim((string) ($evidence['STARTED_AT'] ?? '')));
        $finishedAt = strtotime(trim((string) ($evidence['FINISHED_AT'] ?? '')));

        return $actualEnvironment === strtolower(trim($environment))
            && $operationType !== ''
            && $backupReference !== ''
            && preg_match('/^[0-9a-f]{64}$/D', $backupHash) === 1
            && is_array($scope)
            && $scope !== []
            && $rpo !== false
            && $rto !== false
            && $startedAt !== false
            && $finishedAt !== false
            && $finishedAt >= $startedAt
            && in_array($status, ['SUCCESS', 'COMPLETED', 'VERIFIED'], true)
            && in_array($integrity, ['OK', 'PASS', 'VERIFIED'], true);
    }
}
