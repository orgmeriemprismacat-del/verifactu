<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\BackupRestoreEvidenceRepository;

final class SifVersionEvidenceVerifier
{
    public function __construct(
        private RuntimeVersionInspector $runtimeInspector,
        private array $config,
        private ?BackupRestoreEvidenceRepository $backupEvidence = null
    ) {
        $this->backupEvidence ??= new BackupRestoreEvidenceRepository();
    }

    public function verify(\PDO $db, string $uuidVersion): array
    {
        $uuidVersion = strtolower(trim($uuidVersion));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuidVersion) !== 1) {
            throw SifException::validation('Invalid SIF version UUID');
        }

        $version = $this->one($db, 'SELECT * FROM sif_version WHERE UUID_VERSION = ? LIMIT 1', [$uuidVersion]);
        if ($version === null) {
            throw SifException::notFound('SIF version not found');
        }

        $state = $this->one($db, 'SELECT * FROM sif_version_state WHERE ID = 1', []);
        $activation = $this->one(
            $db,
            'SELECT * FROM sif_version_activation WHERE UUID_VERSION = ? ORDER BY CREATED_AT DESC, ID DESC LIMIT 1',
            [$uuidVersion]
        );

        $declaration = null;
        if (is_array($activation) && trim((string) ($activation['UUID_DECLARATION'] ?? '')) !== '') {
            $declaration = $this->one(
                $db,
                'SELECT * FROM sif_declaration WHERE UUID_DECLARATION = ? LIMIT 1',
                [(string) $activation['UUID_DECLARATION']]
            );
        }

        $backup = null;
        $backupUuid = is_array($activation)
            ? trim((string) ($activation['UUID_BACKUP_EVIDENCE'] ?? ''))
            : '';
        if ($backupUuid !== '') {
            $backup = $this->backupEvidence->findByUuid($db, $backupUuid);
        }

        $runtime = $this->runtimeInspector->inspect($db, $this->config);
        $declarationFileOk = $this->declarationFileMatches($declaration);

        $activeCount = (int) $db->query(
            "SELECT COUNT(*) FROM sif_version WHERE STATUS = 'ACTIVE'"
        )->fetchColumn();
        $activationCount = $this->count(
            $db,
            'SELECT COUNT(*) FROM sif_version_activation WHERE UUID_VERSION = ?',
            [$uuidVersion]
        );

        $stateLockVersion = is_array($state) ? (int) ($state['LOCK_VERSION'] ?? 0) : 0;
        $activationPreviousUuid = is_array($activation)
            ? trim((string) ($activation['PREVIOUS_UUID_VERSION'] ?? ''))
            : '';
        $expectedPreviousUuid = '';
        if ($stateLockVersion > 1) {
            $previous = $db->query(
                "SELECT UUID_VERSION
                 FROM sif_version
                 WHERE STATUS = 'SUPERSEDED'
                 ORDER BY ACTIVATED_AT DESC, ID DESC
                 LIMIT 1"
            )->fetchColumn();
            $expectedPreviousUuid = $previous === false ? '' : trim((string) $previous);
        }
        $previousMatchesHistory = is_array($activation)
            && $stateLockVersion > 0
            && (
                ($stateLockVersion === 1 && $activationPreviousUuid === '')
                || (
                    $stateLockVersion > 1
                    && $expectedPreviousUuid !== ''
                    && hash_equals($expectedPreviousUuid, $activationPreviousUuid)
                )
            );

        $auditCount = $this->count(
            $db,
            "SELECT COUNT(*) FROM sif_audit_event
             WHERE ACTION = 'VERSION_ACTIVATED'
               AND RESOURCE_TYPE = 'SIF_VERSION'
               AND RESOURCE_ID = ?",
            [$uuidVersion]
        );
        $operationalCount = $this->count(
            $db,
            "SELECT COUNT(*) FROM operational_event
             WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
               AND SOURCE_TYPE = 'SIF_VERSION'
               AND SOURCE_ID = ?",
            [$uuidVersion]
        );

        $auditEvent = $this->one(
            $db,
            "SELECT * FROM sif_audit_event
             WHERE ACTION = 'VERSION_ACTIVATED'
               AND RESOURCE_TYPE = 'SIF_VERSION'
               AND RESOURCE_ID = ?
             ORDER BY ID DESC
             LIMIT 1",
            [$uuidVersion]
        );
        $operationalEvent = $this->one(
            $db,
            "SELECT * FROM operational_event
             WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
               AND SOURCE_TYPE = 'SIF_VERSION'
               AND SOURCE_ID = ?
             ORDER BY ID DESC
             LIMIT 1",
            [$uuidVersion]
        );

        $auditMatchCount = is_array($activation)
            ? $this->count(
                $db,
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESULT = 'SUCCESS'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?
                   AND SOURCE_ENVIRONMENT = ?
                   AND ACTOR_TYPE = 'USER'
                   AND ACTOR_ID = ?
                   AND ACTOR_ROLE = ?
                   AND REASON_CODE = ?
                   AND CORRELATION_ID = ?",
                [
                    $uuidVersion,
                    (string) ($activation['ENVIRONMENT'] ?? ''),
                    (string) ($activation['ACTOR_ID'] ?? ''),
                    (string) ($activation['ACTOR_ROLE'] ?? ''),
                    (string) ($activation['REASON_CODE'] ?? ''),
                    (string) ($activation['CORRELATION_ID'] ?? ''),
                ]
            )
            : 0;
        $operationalMatchCount = is_array($activation)
            ? $this->count(
                $db,
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?
                   AND FISCAL_IMPACT = 'NONE'
                   AND ECONOMIC_IMPACT = 'NONE'
                   AND STATUS = 'RECORDED'
                   AND REASON_CODE = ?
                   AND ACTOR_TYPE = 'USER'
                   AND ACTOR_ID = ?
                   AND ACTOR_ROLE = ?
                   AND CORRELATION_ID = ?",
                [
                    $uuidVersion,
                    (string) ($activation['REASON_CODE'] ?? ''),
                    (string) ($activation['ACTOR_ID'] ?? ''),
                    (string) ($activation['ACTOR_ROLE'] ?? ''),
                    (string) ($activation['CORRELATION_ID'] ?? ''),
                ]
            )
            : 0;

        $temporalChainCount = is_array($activation) && is_array($declaration)
            ? $this->count(
                $db,
                "SELECT COUNT(*)
                 FROM sif_version AS v
                 JOIN sif_version_activation AS a
                   ON a.UUID_VERSION = v.UUID_VERSION
                 JOIN sif_declaration AS d
                   ON d.UUID_DECLARATION = a.UUID_DECLARATION
                 WHERE v.UUID_VERSION = ?
                   AND v.CREATED_AT <= d.APPROVED_AT
                   AND d.APPROVED_AT <= v.ACTIVATED_AT
                   AND v.ACTIVATED_AT <= a.CREATED_AT",
                [$uuidVersion]
            )
            : 0;
        $auditTemporalCount = is_array($activation)
            ? $this->count(
                $db,
                "SELECT COUNT(*)
                 FROM sif_audit_event
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?
                   AND OCCURRED_AT >= ?",
                [$uuidVersion, (string) ($activation['CREATED_AT'] ?? '')]
            )
            : 0;
        $operationalTemporalCount = is_array($activation)
            ? $this->count(
                $db,
                "SELECT COUNT(*)
                 FROM operational_event
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?
                   AND OCCURRED_AT >= ?",
                [$uuidVersion, (string) ($activation['CREATED_AT'] ?? '')]
            )
            : 0;

        $snapshot = [];
        if (is_array($activation)) {
            $decoded = json_decode((string) ($activation['RUNTIME_EVIDENCE_JSON'] ?? ''), true);
            $snapshot = is_array($decoded) ? $decoded : [];
        }

        $snapshotBackup = $snapshot['backup'] ?? null;
        $currentBackup = $this->backupSummary($backup);
        if (is_array($currentBackup)
            && $this->canonicalize($snapshotBackup) === $this->canonicalize($currentBackup)) {
            // MySQL JSON reorders object keys. Reconstruct the producer's
            // field order only for an otherwise identical authoritative
            // backup summary; stored audit hashes are never rewritten.
            $snapshotBackup = $currentBackup;
        }

        $expectedBefore = $activationPreviousUuid === ''
            ? null
            : ['active_uuid_version' => $activationPreviousUuid];
        $expectedAfter = is_array($activation) ? [
            'active_uuid_version' => $uuidVersion,
            'uuid_declaration' => $activation['UUID_DECLARATION'] ?? null,
            'declaration_document_hash' => $snapshot['declaration']['document_hash'] ?? null,
            'uuid_backup_evidence' => $activation['UUID_BACKUP_EVIDENCE'] ?? null,
            'backup_evidence' => $snapshotBackup,
            'runtime_git_revision' => $activation['RUNTIME_GIT_REVISION'] ?? null,
            'runtime_artifact_hash' => $activation['RUNTIME_ARTIFACT_HASH'] ?? null,
            'runtime_config_hash' => $activation['RUNTIME_CONFIG_HASH'] ?? null,
            'runtime_database_version' => $activation['RUNTIME_DATABASE_VERSION'] ?? null,
        ] : null;
        $expectedBeforeHash = $this->snapshotHash($expectedBefore);
        $expectedAfterHash = is_array($expectedAfter) ? $this->snapshotHash($expectedAfter) : null;

        $backupRequired = (bool) ($this->config['version_governance']['require_backup_evidence'] ?? true);
        $backupAcceptable = $backupUuid === ''
            ? !$backupRequired
            : is_array($backup)
                && $this->backupEvidence->isAcceptable(
                    $backup,
                    (string) ($runtime['environment'] ?? '')
                );

        $checks = [
            'version_active' => strtoupper((string) ($version['STATUS'] ?? '')) === 'ACTIVE',
            'singleton_points_to_version' => is_array($state)
                && (string) ($state['ACTIVE_UUID_VERSION'] ?? '') === $uuidVersion,
            'single_active_version' => $activeCount === 1,
            'activation_present' => is_array($activation),
            'single_activation_for_version' => $activationCount === 1,
            'activation_status' => is_array($activation)
                && strtoupper((string) ($activation['STATUS'] ?? '')) === 'ACTIVATED',
            'singleton_lock_version_positive' => $stateLockVersion > 0,
            'activation_previous_matches_history' => $previousMatchesHistory,
            'declaration_present' => is_array($declaration),
            'declaration_approved' => is_array($declaration)
                && strtoupper((string) ($declaration['STATUS'] ?? '')) === 'APPROVED',
            'declaration_file_integrity' => $declarationFileOk,
            'runtime_complete' => ($runtime['complete'] ?? false) === true,
            'version_git_matches_runtime' => $this->same($version['GIT_REVISION'] ?? null, $runtime['git_revision'] ?? null),
            'version_artifact_matches_runtime' => $this->same($version['ARTIFACT_HASH'] ?? null, $runtime['artifact_hash'] ?? null),
            'version_config_matches_runtime' => $this->same($version['CONFIG_HASH'] ?? null, $runtime['config_hash'] ?? null),
            'version_database_matches_runtime' => $this->same($version['DATABASE_VERSION'] ?? null, $runtime['database_version'] ?? null),
            'activation_runtime_matches_version' => is_array($activation)
                && $this->same($activation['RUNTIME_GIT_REVISION'] ?? null, $version['GIT_REVISION'] ?? null)
                && $this->same($activation['RUNTIME_ARTIFACT_HASH'] ?? null, $version['ARTIFACT_HASH'] ?? null)
                && $this->same($activation['RUNTIME_CONFIG_HASH'] ?? null, $version['CONFIG_HASH'] ?? null)
                && $this->same($activation['RUNTIME_DATABASE_VERSION'] ?? null, $version['DATABASE_VERSION'] ?? null),
            'activation_snapshot_declaration_matches' => is_array($declaration)
                && $this->snapshotMatches($snapshot['declaration'] ?? null, [
                    'uuid_declaration' => $declaration['UUID_DECLARATION'] ?? null,
                    'declaration_version' => $declaration['DECLARATION_VERSION'] ?? null,
                    'document_hash' => $declaration['DOCUMENT_HASH'] ?? null,
                    'approved_by' => $declaration['APPROVED_BY'] ?? null,
                    'approved_at' => $declaration['APPROVED_AT'] ?? null,
                ]),
            'temporal_chain_coherent' => $temporalChainCount === 1,
            'audit_not_before_activation' => $auditTemporalCount === 1,
            'operational_not_before_activation' => $operationalTemporalCount === 1,
            'activation_snapshot_backup_matches' => $backupUuid === ''
                ? (($snapshot['backup'] ?? null) === null)
                : is_array($backup)
                    && $this->snapshotMatches($snapshot['backup'] ?? null, $this->backupSummary($backup) ?? []),
            'backup_evidence_required' => !$backupRequired || $backupUuid !== '',
            'backup_evidence_acceptable' => $backupAcceptable,
            'audit_activation_present' => $auditCount > 0,
            'audit_activation_single' => $auditCount === 1,
            'audit_activation_matches_journal' => $auditMatchCount === 1,
            'audit_snapshot_hashes_match_activation' => is_array($auditEvent)
                && $this->nullableSame($auditEvent['BEFORE_HASH'] ?? null, $expectedBeforeHash)
                && $this->nullableSame($auditEvent['AFTER_HASH'] ?? null, $expectedAfterHash),
            'audit_changeset_matches_activation' => is_array($auditEvent)
                && $this->jsonMatches(
                    $auditEvent['CHANGESET_JSON'] ?? null,
                    ['before' => $expectedBefore, 'after' => $expectedAfter]
                ),
            'operational_activation_present' => $operationalCount > 0,
            'operational_activation_single' => $operationalCount === 1,
            'operational_activation_matches_journal' => $operationalMatchCount === 1,
            'operational_snapshot_hashes_match_activation' => is_array($operationalEvent)
                && $this->nullableSame($operationalEvent['BEFORE_HASH'] ?? null, $expectedBeforeHash)
                && $this->nullableSame($operationalEvent['AFTER_HASH'] ?? null, $expectedAfterHash),
            'operational_snapshots_match_activation' => is_array($operationalEvent)
                && $this->jsonMatches($operationalEvent['BEFORE_SNAPSHOT_JSON'] ?? null, $expectedBefore)
                && $this->jsonMatches($operationalEvent['AFTER_SNAPSHOT_JSON'] ?? null, $expectedAfter),
        ];

        $failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));

        return [
            'ok' => $failed === [],
            'uuid_version' => $uuidVersion,
            'environment' => (string) ($runtime['environment'] ?? ''),
            'checked_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                ->format(DATE_ATOM),
            'checks' => $checks,
            'failed' => $failed,
            'version' => [
                'version_code' => $version['VERSION_CODE'] ?? null,
                'status' => $version['STATUS'] ?? null,
                'git_revision' => $version['GIT_REVISION'] ?? null,
                'artifact_hash' => $version['ARTIFACT_HASH'] ?? null,
                'config_hash' => $version['CONFIG_HASH'] ?? null,
                'database_version' => $version['DATABASE_VERSION'] ?? null,
            ],
            'activation' => is_array($activation) ? [
                'uuid_activation' => $activation['UUID_ACTIVATION'] ?? null,
                'status' => $activation['STATUS'] ?? null,
                'uuid_declaration' => $activation['UUID_DECLARATION'] ?? null,
                'previous_uuid_version' => $activation['PREVIOUS_UUID_VERSION'] ?? null,
                'uuid_backup_evidence' => $activation['UUID_BACKUP_EVIDENCE'] ?? null,
                'created_at' => $activation['CREATED_AT'] ?? null,
            ] : null,
            'declaration' => is_array($declaration) ? [
                'uuid_declaration' => $declaration['UUID_DECLARATION'] ?? null,
                'declaration_version' => $declaration['DECLARATION_VERSION'] ?? null,
                'document_hash' => $declaration['DOCUMENT_HASH'] ?? null,
                'status' => $declaration['STATUS'] ?? null,
                'file_integrity' => $declarationFileOk,
            ] : null,
            'backup_required' => $backupRequired,
            'backup' => $this->backupSummary($backup),
            'runtime' => [
                'complete' => $runtime['complete'] ?? false,
                'schema_verified' => $runtime['schema_verified'] ?? false,
                'git_revision' => $runtime['git_revision'] ?? null,
                'artifact_hash' => $runtime['artifact_hash'] ?? null,
                'config_hash' => $runtime['config_hash'] ?? null,
                'database_version' => $runtime['database_version'] ?? null,
                'manifest_file_count' => $runtime['manifest']['file_count'] ?? 0,
                'manifest_verified_count' => $runtime['manifest']['verified_count'] ?? 0,
            ],
            'trace' => [
                'audit_activation_count' => $auditCount,
                'audit_activation_match_count' => $auditMatchCount,
                'operational_activation_count' => $operationalCount,
                'operational_activation_match_count' => $operationalMatchCount,
                'version_activation_count' => $activationCount,
                'singleton_lock_version' => $stateLockVersion,
                'expected_previous_uuid_version' => $expectedPreviousUuid === '' ? null : $expectedPreviousUuid,
                'temporal_chain_count' => $temporalChainCount,
                'audit_temporal_count' => $auditTemporalCount,
                'operational_temporal_count' => $operationalTemporalCount,
            ],
            'production_authorized' => false,
        ];
    }

    private function snapshotHash(?array $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return hash(
            'sha256',
            json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
    }

    private function nullableSame(mixed $actual, ?string $expected): bool
    {
        $actual = $actual === null ? null : strtolower(trim((string) $actual));
        $expected = $expected === null ? null : strtolower(trim($expected));
        if ($actual === null || $expected === null) {
            return $actual === $expected;
        }

        return hash_equals($expected, $actual);
    }

    private function jsonMatches(mixed $json, mixed $expected): bool
    {
        if ($json === null || trim((string) $json) === '') {
            return $expected === null;
        }

        try {
            $decoded = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        return $this->canonicalize($decoded) === $this->canonicalize($expected);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }
        return $value;
    }

    private function snapshotMatches(mixed $snapshot, array $current): bool
    {
        if (!is_array($snapshot)) {
            return false;
        }

        foreach ($current as $key => $value) {
            $stored = $snapshot[$key] ?? null;
            if (($stored === null ? null : (string) $stored) !== ($value === null ? null : (string) $value)) {
                return false;
            }
        }

        return true;
    }

    private function declarationFileMatches(?array $declaration): bool
    {
        if ($declaration === null) {
            return false;
        }

        $rootConfig = trim((string) ($this->config['version_governance']['declaration_root'] ?? ''));
        if ($rootConfig === '') {
            return false;
        }

        $root = realpath($rootConfig);
        if ($root === false || !is_dir($root)) {
            return false;
        }

        $releaseRoot = realpath(dirname(__DIR__, 2));
        if ($releaseRoot !== false
            && ($root === $releaseRoot || str_starts_with($root, $releaseRoot . DIRECTORY_SEPARATOR))
        ) {
            return false;
        }

        $storageKey = str_replace('\\', '/', trim((string) ($declaration['STORAGE_KEY'] ?? '')));
        if ($storageKey === '' || str_starts_with($storageKey, '/') || str_contains('/' . $storageKey . '/', '/../')) {
            return false;
        }

        $file = realpath($root . '/' . $storageKey);
        if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
            return false;
        }

        $expected = strtolower(trim((string) ($declaration['DOCUMENT_HASH'] ?? '')));
        $actual = hash_file('sha256', $file);
        return is_string($actual)
            && preg_match('/^[0-9a-f]{64}$/D', $expected) === 1
            && hash_equals($expected, strtolower($actual));
    }

    private function backupSummary(?array $backup): ?array
    {
        return $this->backupEvidence->auditSummary($backup);
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function count(\PDO $db, string $sql, array $params): int
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private function same(mixed $left, mixed $right): bool
    {
        $left = trim((string) ($left ?? ''));
        $right = trim((string) ($right ?? ''));
        return $left !== '' && $right !== '' && hash_equals(strtolower($left), strtolower($right));
    }
}
