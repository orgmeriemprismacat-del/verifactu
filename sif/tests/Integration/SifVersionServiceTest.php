<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\BackupRestoreEvidenceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\SifDeclarationRepository;
use Prisma\Sif\Repository\SifVersionActivationRepository;
use Prisma\Sif\Repository\SifVersionRepository;
use Prisma\Sif\Service\ReleaseManifestBuilder;
use Prisma\Sif\Service\ReleaseManifestVerifier;
use Prisma\Sif\Service\RuntimeVersionInspector;
use Prisma\Sif\Service\SifVersionService;
use Prisma\Sif\Service\SifVersionEvidenceVerifier;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class SifVersionServiceTest
{
    public function testRegisterDeclarationPreflightActivationAndReplay(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir, $config] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $registerInput = $this->operation('REGISTER-1', 'RELEASE_CANDIDATE') + [
                'version_code' => '2026.10.03-test1',
            ];

            $created = $service->registerCurrentRuntime($actor, $registerInput);
            Assert::same(false, $created['reused']);
            Assert::same('DRAFT', $created['version']['STATUS']);
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $created['version']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_PAYLOAD_HASH', $created['version']));
            Assert::same(false, array_key_exists('ACTIVE_UNIQUE_GUARD', $created['version']));
            $uuid = $created['version']['UUID_VERSION'];

            $replayed = $service->registerCurrentRuntime($actor, $registerInput);
            Assert::same(true, $replayed['reused']);
            Assert::same($uuid, $replayed['version']['UUID_VERSION']);

            $registerTraceReplay = $registerInput;
            $registerTraceReplay['request_id'] = 'REQ-REGISTER-TRACE-RETRY';
            $registerTraceReplay['correlation_id'] = 'CORR-REGISTER-TRACE-RETRY';
            Assert::same(
                true,
                $service->registerCurrentRuntime($actor, $registerTraceReplay)['reused']
            );

            $registerDifferentReason = $registerInput;
            $registerDifferentReason['reason_code'] = 'RELEASE_RENAMED';
            Assert::throws(
                SifException::class,
                fn () => $service->registerCurrentRuntime($actor, $registerDifferentReason),
                409
            );

            $declarationInput = $this->operation('DECL-1', 'DECLARATION_APPROVAL') + [
                'declaration_version' => 'v1',
                'storage_key' => 'declaracio-v1.pdf',
            ];
            $declaration = $service->attachDeclaration($actor, $uuid, $declarationInput);
            Assert::same(false, $declaration['reused']);
            Assert::same('APPROVED', $declaration['declaration']['STATUS']);
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $declaration['declaration']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_PAYLOAD_HASH', $declaration['declaration']));

            $declarationReplay = $service->attachDeclaration($actor, $uuid, $declarationInput);
            Assert::same(true, $declarationReplay['reused']);

            $declarationTraceReplay = $declarationInput;
            $declarationTraceReplay['request_id'] = 'REQ-DECL-TRACE-RETRY';
            $declarationTraceReplay['correlation_id'] = 'CORR-DECL-TRACE-RETRY';
            Assert::same(
                true,
                $service->attachDeclaration($actor, $uuid, $declarationTraceReplay)['reused']
            );

            $declarationDifferentReason = $declarationInput;
            $declarationDifferentReason['reason_code'] = 'LEGAL_REAPPROVAL';
            Assert::throws(
                SifException::class,
                fn () => $service->attachDeclaration($actor, $uuid, $declarationDifferentReason),
                409
            );

            $preflight = $service->preflight($actor, $uuid);
            Assert::same(true, $preflight['preflight']['ok']);
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $preflight['preflight']['version']));
            Assert::same(false, array_key_exists('ACTIVE_UNIQUE_GUARD', $preflight['preflight']['version']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $preflight['preflight']['declaration']));
            Assert::same(true, $preflight['preflight']['checks']['version_state_singleton_present']);
            Assert::same(true, $preflight['preflight']['checks']['active_version_state_coherent']);
            foreach ([
                'uc010_single_active_unique_index',
                'uc010_active_guard_generated_expression',
                'uc010_single_activation_per_version_index',
                'uc010_version_status_check',
                'uc010_activation_status_check',
                'uc010_state_singleton_check',
                'uc010_declaration_status_check',
                'uc010_trigger_activation_no_update',
                'uc010_trigger_activation_no_delete',
                'uc010_trigger_state_no_delete',
                'uc010_trigger_state_validate_pointer',
                'uc010_trigger_declaration_no_update',
                'uc010_trigger_declaration_no_delete',
                'uc010_trigger_version_validate_insert',
                'uc010_trigger_version_validate_update',
                'uc010_trigger_version_no_delete',
                'uc010_trigger_declaration_validate_insert',
                'uc010_trigger_activation_validate_insert',
                'uc010_trigger_activation_validate_chain',
                'uc010_trigger_audit_trace_no_update',
                'uc010_trigger_audit_trace_no_delete',
                'uc010_trigger_operational_trace_no_update',
                'uc010_trigger_operational_trace_no_delete',
            ] as $schemaCheck) {
                Assert::same(true, $preflight['preflight']['runtime']['schema_checks'][$schemaCheck] ?? false);
            }

            $activationInput = $this->operation('ACT-1', 'APPROVED_RELEASE');
            $activation = $service->activate($actor, $uuid, $activationInput);
            Assert::same(false, $activation['reused']);
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $activation['activation']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_PAYLOAD_HASH', $activation['activation']));
            Assert::same(false, array_key_exists('RUNTIME_EVIDENCE_JSON', $activation['activation']));

            $view = $service->view($actor, $uuid);
            Assert::same('ACTIVE', $view['version']['STATUS']);
            Assert::same(1, count($view['activations']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $view['version']));
            Assert::same(false, array_key_exists('ACTIVE_UNIQUE_GUARD', $view['version']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $view['declaration']));
            Assert::same(false, array_key_exists('RUNTIME_EVIDENCE_JSON', $view['activations'][0]));
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $view['activations'][0]));

            $activationEvidenceRaw = $db->prepare(
                'SELECT RUNTIME_EVIDENCE_JSON FROM sif_version_activation WHERE UUID_ACTIVATION = ?'
            );
            $activationEvidenceRaw->execute([$view['activations'][0]['UUID_ACTIVATION']]);
            $activationEvidence = json_decode(
                (string) $activationEvidenceRaw->fetchColumn(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            Assert::same(
                $declaration['declaration']['DOCUMENT_HASH'],
                $activationEvidence['declaration']['document_hash']
            );

            $activationReplay = $service->activate($actor, $uuid, $activationInput);
            Assert::same(true, $activationReplay['reused']);

            $activationTraceReplay = $activationInput;
            $activationTraceReplay['request_id'] = 'REQ-ACT-TRACE-RETRY';
            $activationTraceReplay['correlation_id'] = 'CORR-ACT-TRACE-RETRY';
            Assert::same(
                true,
                $service->activate($actor, $uuid, $activationTraceReplay)['reused']
            );

            $activationDifferentReason = $activationInput;
            $activationDifferentReason['reason_code'] = 'EMERGENCY_APPROVAL';
            Assert::throws(
                SifException::class,
                fn () => $service->activate($actor, $uuid, $activationDifferentReason),
                409
            );

            Assert::throws(
                SifException::class,
                fn () => $service->activate($actor, $uuid, $this->operation('ACT-NEW-KEY', 'APPROVED_RELEASE')),
                409
            );

            $declarationReplayAfterActivation = $service->attachDeclaration(
                $actor,
                $uuid,
                $declarationInput
            );
            Assert::same(true, $declarationReplayAfterActivation['reused']);

            Assert::throws(
                SifException::class,
                fn () => $service->attachDeclaration(
                    $actor,
                    $uuid,
                    $this->operation('DECL-AFTER-ACTIVE', 'DECLARATION_APPROVAL') + [
                        'declaration_version' => 'v2',
                        'storage_key' => 'declaracio-v1.pdf',
                    ]
                ),
                409
            );

            $state = $db->query('SELECT * FROM sif_version_state WHERE ID = 1')->fetch(\PDO::FETCH_ASSOC);
            Assert::same($uuid, $state['ACTIVE_UUID_VERSION']);
            Assert::same('1', (string) $state['LOCK_VERSION']);

            Assert::same(3, (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION IN ('VERSION_REGISTERED','DECLARATION_APPROVED','VERSION_ACTIVATED')"
            )->fetchColumn());
            Assert::same(3, (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE IN ('VERSION_REGISTERED','DECLARATION_APPROVED','VERSION_ACTIVATED')"
            )->fetchColumn());

            $evidence = (new SifVersionEvidenceVerifier(
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $config
            ))->verify($db, $uuid);
            Assert::same(true, $evidence['ok']);
            Assert::same(false, $evidence['production_authorized']);
            Assert::same(true, $evidence['checks']['singleton_points_to_version']);
            Assert::same(true, $evidence['checks']['activation_snapshot_declaration_matches']);
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testRuntimeInspectorRejectsSpoofedUc010TriggerDefinition(): void
    {
        $db = TestDatabase::fresh();
        [, $dir, $config] = $this->service($db);

        try {
            $db->exec('DROP TRIGGER IF EXISTS trg_sif_version_state_validate_pointer');
            $db->exec(
                'CREATE TRIGGER trg_sif_version_state_validate_pointer
                 BEFORE UPDATE ON sif_version_state
                 FOR EACH ROW
                 SET NEW.LOCK_VERSION = NEW.LOCK_VERSION'
            );

            $runtime = (new RuntimeVersionInspector(
                $dir,
                new MigrationRunner(dirname(__DIR__, 2) . '/database')
            ))->inspect($db, $config);

            Assert::same(
                false,
                $runtime['schema_checks']['uc010_trigger_state_validate_pointer'] ?? true
            );
            Assert::same(false, $runtime['schema_verified']);
            Assert::same(false, $runtime['complete']);
        } finally {
            $this->restoreStatePointerTrigger($db);
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testRuntimeInspectorRejectsSpoofedUc010UniqueIndexDefinition(): void
    {
        $db = TestDatabase::fresh();
        [, $dir, $config] = $this->service($db);

        try {
            $db->exec(
                'ALTER TABLE sif_version_activation
                 DROP INDEX uq_sif_version_activation_once,
                 ADD UNIQUE KEY uq_sif_version_activation_once (ID)'
            );

            $runtime = (new RuntimeVersionInspector(
                $dir,
                new MigrationRunner(dirname(__DIR__, 2) . '/database')
            ))->inspect($db, $config);

            Assert::same(
                false,
                $runtime['schema_checks']['uc010_single_activation_per_version_index'] ?? true
            );
            Assert::same(false, $runtime['schema_verified']);
            Assert::same(false, $runtime['complete']);
        } finally {
            $db->exec(
                'ALTER TABLE sif_version_activation
                 DROP INDEX uq_sif_version_activation_once,
                 ADD UNIQUE KEY uq_sif_version_activation_once (UUID_VERSION)'
            );
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testDatabaseGuardsSingleActiveAndImmutableActivationJournal(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];

            $first = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-DB-GUARD-1', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.04-db-guard-1',
                ]
            );
            $firstUuid = $first['version']['UUID_VERSION'];

            $declaration = $service->attachDeclaration(
                $actor,
                $firstUuid,
                $this->operation('DECL-DB-GUARD-1', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );
            $service->activate(
                $actor,
                $firstUuid,
                $this->operation('ACT-DB-GUARD-1', 'APPROVED_RELEASE')
            );

            $second = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-DB-GUARD-2', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.04-db-guard-2',
                ]
            );
            $secondUuid = $second['version']['UUID_VERSION'];
            $secondDeclaration = $service->attachDeclaration(
                $actor,
                $secondUuid,
                $this->operation('DECL-DB-GUARD-2', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v2',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_version SET STATUS = 'ACTIVE', ACTIVATED_AT = NOW(6) WHERE UUID_VERSION = ?"
                )->execute([$secondUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_version
                     SET ARTIFACT_HASH = ?
                     WHERE UUID_VERSION = ?"
                )->execute([str_repeat('f', 64), $secondUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_version
                     SET STATUS = 'SUPERSEDED'
                     WHERE UUID_VERSION = ?"
                )->execute([$secondUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "DELETE FROM sif_version WHERE UUID_VERSION = ?"
                )->execute([$secondUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "INSERT INTO sif_version (
                        UUID_VERSION, VERSION_CODE, GIT_REVISION, ARTIFACT_HASH,
                        CONFIG_HASH, DATABASE_VERSION, STATUS, CREATED_BY,
                        ACTIVATED_AT, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
                     )
                     SELECT
                        ?, CONCAT(VERSION_CODE, '-direct-active'), GIT_REVISION, ARTIFACT_HASH,
                        CONFIG_HASH, DATABASE_VERSION, 'ACTIVE', CREATED_BY,
                        NOW(6), ?, ?
                     FROM sif_version
                     WHERE UUID_VERSION = ?"
                )->execute([
                    '77777777-7777-4777-8777-777777777777',
                    'IDEMP-UC010-DIRECT-ACTIVE',
                    str_repeat('7', 64),
                    $secondUuid,
                ])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "INSERT INTO sif_version (
                        UUID_VERSION, VERSION_CODE, GIT_REVISION, ARTIFACT_HASH,
                        CONFIG_HASH, DATABASE_VERSION, STATUS, CREATED_BY,
                        ACTIVATED_AT, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
                     )
                     SELECT
                        ?, CONCAT(VERSION_CODE, '-bad-evidence'), 'bad-git', ARTIFACT_HASH,
                        CONFIG_HASH, DATABASE_VERSION, 'DRAFT', CREATED_BY,
                        NULL, ?, ?
                     FROM sif_version
                     WHERE UUID_VERSION = ?"
                )->execute([
                    '66666666-6666-4666-8666-666666666666',
                    'IDEMP-UC010-BAD-EVIDENCE',
                    str_repeat('6', 64),
                    $secondUuid,
                ])
            );

            $activationUuid = (string) $db->query(
                "SELECT UUID_ACTIVATION FROM sif_version_activation ORDER BY ID DESC LIMIT 1"
            )->fetchColumn();

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_version_activation SET STATUS = 'CORRUPTED' WHERE UUID_ACTIVATION = ?"
                )->execute([$activationUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "DELETE FROM sif_version_activation WHERE UUID_ACTIVATION = ?"
                )->execute([$activationUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "INSERT INTO sif_version_activation (
                        UUID_ACTIVATION, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH,
                        UUID_VERSION, PREVIOUS_UUID_VERSION, UUID_DECLARATION, UUID_BACKUP_EVIDENCE,
                        ACTOR_ID, ACTOR_ROLE, REASON_CODE, CORRELATION_ID, ENVIRONMENT,
                        RUNTIME_GIT_REVISION, RUNTIME_ARTIFACT_HASH, RUNTIME_CONFIG_HASH,
                        RUNTIME_DATABASE_VERSION, RUNTIME_EVIDENCE_JSON, STATUS, CREATED_AT
                     )
                     SELECT
                        ?, ?, ?,
                        v.UUID_VERSION, ?, ?, NULL,
                        ?, ?, ?, ?, ?,
                        v.GIT_REVISION, v.ARTIFACT_HASH, v.CONFIG_HASH,
                        v.DATABASE_VERSION, '{}', 'ACTIVATED', NOW(6)
                     FROM sif_version v
                     WHERE v.UUID_VERSION = ?"
                )->execute([
                    '55555555-5555-4555-8555-555555555555',
                    'IDEMP-UC010-DRAFT-ACTIVATION',
                    str_repeat('5', 64),
                    $firstUuid,
                    $secondDeclaration['declaration']['UUID_DECLARATION'],
                    'direct-sql',
                    'SIF_ADMIN',
                    'APPROVED_RELEASE',
                    'CORR-UC010-DRAFT-ACTIVATION',
                    'test',
                    $secondUuid,
                ])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "INSERT INTO sif_version_activation (
                        UUID_ACTIVATION, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH,
                        UUID_VERSION, PREVIOUS_UUID_VERSION, UUID_DECLARATION, UUID_BACKUP_EVIDENCE,
                        ACTOR_ID, ACTOR_ROLE, REASON_CODE, CORRELATION_ID, ENVIRONMENT,
                        RUNTIME_GIT_REVISION, RUNTIME_ARTIFACT_HASH, RUNTIME_CONFIG_HASH,
                        RUNTIME_DATABASE_VERSION, RUNTIME_EVIDENCE_JSON, STATUS, CREATED_AT
                     )
                     SELECT
                        ?, ?, IDEMPOTENCY_PAYLOAD_HASH,
                        UUID_VERSION, PREVIOUS_UUID_VERSION, UUID_DECLARATION, UUID_BACKUP_EVIDENCE,
                        ACTOR_ID, ACTOR_ROLE, REASON_CODE, CORRELATION_ID, ENVIRONMENT,
                        RUNTIME_GIT_REVISION, RUNTIME_ARTIFACT_HASH, RUNTIME_CONFIG_HASH,
                        RUNTIME_DATABASE_VERSION, RUNTIME_EVIDENCE_JSON, STATUS, NOW(6)
                     FROM sif_version_activation
                     WHERE UUID_ACTIVATION = ?"
                )->execute([
                    '99999999-9999-4999-8999-999999999999',
                    'IDEMP-UC010-DUPLICATE-ACTIVATION',
                    $activationUuid,
                ])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_declaration
                     SET DECLARATION_VERSION = 'tampered'
                     WHERE UUID_DECLARATION = ?"
                )->execute([$declaration['declaration']['UUID_DECLARATION']])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "DELETE FROM sif_declaration WHERE UUID_DECLARATION = ?"
                )->execute([$declaration['declaration']['UUID_DECLARATION']])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "INSERT INTO sif_declaration (
                        UUID_DECLARATION, UUID_VERSION, DECLARATION_VERSION,
                        DOCUMENT_HASH, STORAGE_KEY, APPROVED_BY, APPROVED_AT,
                        STATUS, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
                     ) VALUES (?, ?, ?, ?, ?, ?, NOW(6), 'APPROVED', ?, ?)"
                )->execute([
                    '44444444-4444-4444-8444-444444444444',
                    $firstUuid,
                    'late-approval',
                    str_repeat('4', 64),
                    'late-approval.pdf',
                    'direct-sql',
                    'IDEMP-UC010-LATE-DECL',
                    str_repeat('4', 64),
                ])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "INSERT INTO sif_declaration (
                        UUID_DECLARATION, UUID_VERSION, DECLARATION_VERSION,
                        DOCUMENT_HASH, STORAGE_KEY, APPROVED_BY, APPROVED_AT,
                        STATUS, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
                     ) VALUES (?, ?, ?, ?, ?, ?, NOW(6), 'ACTIVE', ?, ?)"
                )->execute([
                    '88888888-8888-4888-8888-888888888888',
                    $secondUuid,
                    'legacy-active',
                    str_repeat('d', 64),
                    'legacy-active.pdf',
                    'legacy-approver',
                    'IDEMP-UC010-LEGACY-ACTIVE',
                    str_repeat('e', 64),
                ])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->exec('DELETE FROM sif_version_state WHERE ID = 1')
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->exec(
                    "INSERT INTO sif_version_state (ID, ACTIVE_UUID_VERSION, LOCK_VERSION)
                     VALUES (2, NULL, 0)"
                )
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_version_state
                     SET ACTIVE_UUID_VERSION = ?
                     WHERE ID = 1"
                )->execute([$secondUuid])
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->exec(
                    "UPDATE sif_version_state
                     SET ACTIVE_UUID_VERSION = NULL
                     WHERE ID = 1"
                )
            );

            Assert::throws(
                \PDOException::class,
                fn () => $db->exec(
                    "UPDATE sif_version_state
                     SET LOCK_VERSION = LOCK_VERSION + 5
                     WHERE ID = 1"
                )
            );

            Assert::same('ACTIVE', (string) $db->query(
                "SELECT STATUS FROM sif_version WHERE UUID_VERSION = " . $db->quote($firstUuid)
            )->fetchColumn());
            Assert::same('DRAFT', (string) $db->query(
                "SELECT STATUS FROM sif_version WHERE UUID_VERSION = " . $db->quote($secondUuid)
            )->fetchColumn());
            Assert::same(
                $declaration['declaration']['UUID_DECLARATION'],
                (string) $db->query(
                    "SELECT UUID_DECLARATION FROM sif_version_activation WHERE UUID_ACTIVATION = " . $db->quote($activationUuid)
                )->fetchColumn()
            );
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testPreflightFailsClosedWhenActivePointerIsInconsistent(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];

            $first = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-STATE-1', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.04-state-1',
                ]
            );
            $service->attachDeclaration(
                $actor,
                $first['version']['UUID_VERSION'],
                $this->operation('DECL-STATE-1', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );
            $service->activate(
                $actor,
                $first['version']['UUID_VERSION'],
                $this->operation('ACT-STATE-1', 'APPROVED_RELEASE')
            );

            $second = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-STATE-2', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.04-state-2',
                ]
            );
            $secondUuid = $second['version']['UUID_VERSION'];

            $db->exec('DROP TRIGGER IF EXISTS trg_sif_version_state_validate_pointer');
            $db->prepare(
                'UPDATE sif_version_state SET ACTIVE_UUID_VERSION = ? WHERE ID = 1'
            )->execute([$secondUuid]);

            $preflight = $service->preflight($actor, $secondUuid);
            Assert::same(false, $preflight['preflight']['ok']);
            Assert::same(
                false,
                $preflight['preflight']['checks']['active_version_state_coherent']
            );
            Assert::same(
                true,
                in_array('active_version_state_coherent', $preflight['preflight']['failed'], true)
            );
        } finally {
            $this->restoreStatePointerTrigger($db);
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testPreflightFailsClosedWhenSeedLedgerIsTampered(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db);
        $runner = new MigrationRunner(dirname(__DIR__, 2) . '/database');
        $seedFiles = $runner->seedFiles();
        Assert::same(true, $seedFiles !== []);

        $seedName = basename($seedFiles[0]);
        $seedHash = hash_file('sha256', $seedFiles[0]);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-SEED-LEDGER', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-seed-ledger',
                ]
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $uuid,
                $this->operation('DECL-SEED-LEDGER', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            $db->prepare(
                'UPDATE sif_seed_migration SET SHA256 = ? WHERE SEED_FILE = ?'
            )->execute([str_repeat('0', 64), $seedName]);

            $preflight = $service->preflight($actor, $uuid);
            Assert::same(false, $preflight['preflight']['ok']);
            Assert::same(false, $preflight['preflight']['checks']['runtime_complete']);
            Assert::same(false, $preflight['preflight']['checks']['schema_verified']);
            Assert::same(
                false,
                $preflight['preflight']['runtime']['schema_checks']['seed:' . $seedName] ?? true
            );
        } finally {
            $db->prepare(
                'UPDATE sif_seed_migration SET SHA256 = ? WHERE SEED_FILE = ?'
            )->execute([$seedHash, $seedName]);
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testManifestGitRevisionMismatchFailsClosed(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-GIT-DRIFT', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-git-drift',
                ]
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $uuid,
                $this->operation('DECL-GIT-DRIFT', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            $manifestPath = $dir . '-evidence/manifest.json';
            $manifest = json_decode(
                (string) file_get_contents($manifestPath),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $manifest['git_revision'] = str_repeat('b', 40);
            file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

            $preflight = $service->preflight($actor, $uuid);
            Assert::same(false, $preflight['preflight']['ok']);
            Assert::same(false, $preflight['preflight']['checks']['runtime_complete']);
            Assert::same(false, $preflight['preflight']['checks']['git_revision_matches']);
            Assert::same(
                'Runtime Git revision does not match release manifest',
                $preflight['preflight']['runtime']['errors']['git_revision'] ?? null
            );

            Assert::throws(
                SifException::class,
                fn () => $service->activate(
                    $actor,
                    $uuid,
                    $this->operation('ACT-GIT-DRIFT', 'APPROVED_RELEASE')
                ),
                409
            );
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testActivationFailsClosedWhenDeployedBytesDrift(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-DRIFT', 'RELEASE_CANDIDATE') + ['version_code' => '2026.10.03-drift']
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $uuid,
                $this->operation('DECL-DRIFT', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            file_put_contents($dir . '/src/runtime.php', '<?php echo "modified";');

            $registerReplayAfterDrift = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-DRIFT', 'RELEASE_CANDIDATE') + ['version_code' => '2026.10.03-drift']
            );
            Assert::same(true, $registerReplayAfterDrift['reused']);
            Assert::same($uuid, $registerReplayAfterDrift['version']['UUID_VERSION']);

            $preflight = $service->preflight($actor, $uuid);
            Assert::same(false, $preflight['preflight']['ok']);
            Assert::same(true, in_array('runtime_complete', $preflight['preflight']['failed'], true));

            Assert::throws(
                SifException::class,
                fn () => $service->activate($actor, $uuid, $this->operation('ACT-DRIFT', 'APPROVED_RELEASE')),
                409
            );

            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_version_activation')->fetchColumn());
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testPreflightReturnsOnlyMinimalBackupEvidenceProjection(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir, $config] = $this->service($db, true);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-BACKUP', 'RELEASE_CANDIDATE') + ['version_code' => '2026.10.04-backup']
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $uuid,
                $this->operation('DECL-BACKUP', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            $backupUuid = '11111111-2222-4333-8444-555555555555';
            $db->prepare(
                'INSERT INTO backup_restore_evidence (
                    UUID_EVIDENCE, OPERATION_TYPE, ENVIRONMENT, SCOPE_JSON,
                    BACKUP_REFERENCE, BACKUP_HASH, STATUS, RPO_MINUTES, RTO_MINUTES,
                    INTEGRITY_RESULT, EXECUTED_BY, CORRELATION_ID, STARTED_AT,
                    FINISHED_AT, EVIDENCE_JSON
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6), NOW(6), ?)'
            )->execute([
                $backupUuid,
                'BACKUP',
                'test',
                '{"scope":"sif"}',
                '/private/backups/sif.sql',
                str_repeat('b', 64),
                'SUCCESS',
                10,
                20,
                'OK',
                'operator',
                'CORR-BACKUP',
                '{"private_detail":"must-not-leak"}',
            ]);

            $preflight = $service->preflight($actor, $uuid, $backupUuid);
            Assert::same(true, $preflight['preflight']['ok']);
            Assert::same($backupUuid, $preflight['preflight']['backup']['UUID_EVIDENCE']);
            Assert::same(str_repeat('b', 64), $preflight['preflight']['backup']['BACKUP_HASH']);
            Assert::same(false, array_key_exists('EVIDENCE_JSON', $preflight['preflight']['backup']));
            Assert::same(false, array_key_exists('BACKUP_REFERENCE', $preflight['preflight']['backup']));
            Assert::same(false, array_key_exists('EXECUTED_BY', $preflight['preflight']['backup']));

            $activation = $service->activate(
                $actor,
                $uuid,
                $this->operation('ACT-BACKUP', 'APPROVED_RELEASE') + [
                    'backup_evidence_uuid' => $backupUuid,
                ]
            );
            Assert::same(false, array_key_exists('RUNTIME_EVIDENCE_JSON', $activation['activation']));
            Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $activation['activation']));

            $activationEvidenceRaw = $db->prepare(
                'SELECT RUNTIME_EVIDENCE_JSON FROM sif_version_activation WHERE UUID_ACTIVATION = ?'
            );
            $activationEvidenceRaw->execute([$activation['activation']['UUID_ACTIVATION']]);
            $activationEvidence = json_decode(
                (string) $activationEvidenceRaw->fetchColumn(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            Assert::same($backupUuid, $activationEvidence['backup']['UUID_EVIDENCE']);
            Assert::same(str_repeat('b', 64), $activationEvidence['backup']['BACKUP_HASH']);
            Assert::same(false, array_key_exists('EVIDENCE_JSON', $activationEvidence['backup']));
            Assert::same(false, array_key_exists('BACKUP_REFERENCE', $activationEvidence['backup']));

            $evidence = (new SifVersionEvidenceVerifier(
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $config
            ))->verify($db, $uuid);
            Assert::same(true, $evidence['ok']);
            Assert::same(true, $evidence['backup_required']);
            Assert::same(true, $evidence['checks']['backup_evidence_required']);
            Assert::same(true, $evidence['checks']['backup_evidence_acceptable']);
            Assert::same(true, $evidence['checks']['activation_snapshot_backup_matches']);

            $db->prepare(
                "UPDATE backup_restore_evidence
                 SET BACKUP_HASH = ?
                 WHERE UUID_EVIDENCE = ?"
            )->execute([str_repeat('c', 64), $backupUuid]);

            $mutatedEvidence = (new SifVersionEvidenceVerifier(
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $config
            ))->verify($db, $uuid);
            Assert::same(false, $mutatedEvidence['ok']);
            Assert::same(true, $mutatedEvidence['checks']['backup_evidence_acceptable']);
            Assert::same(false, $mutatedEvidence['checks']['activation_snapshot_backup_matches']);
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testDeclarationStorageInsideReleaseTreeIsRejected(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir, $config] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-INTERNAL-STORAGE', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.04-storage-boundary',
                ]
            );

            $unsafeConfig = $config;
            $unsafeConfig['version_governance']['declaration_root'] = dirname(__DIR__, 2) . '/config';
            $unsafeService = new SifVersionService(
                $db,
                new TransactionRunner($db),
                new SifVersionRepository(),
                new SifDeclarationRepository(),
                new SifVersionActivationRepository(),
                new BackupRestoreEvidenceRepository(),
                new SifAuditEventRepository(new UuidGenerator()),
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $unsafeConfig
            );

            Assert::throws(
                SifException::class,
                fn () => $unsafeService->attachDeclaration(
                    $actor,
                    $created['version']['UUID_VERSION'],
                    $this->operation('DECL-INTERNAL-STORAGE', 'DECLARATION_APPROVAL') + [
                        'declaration_version' => 'v1',
                        'storage_key' => 'sif.php',
                    ]
                ),
                422
            );
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testManagePermissionAndDeclarationTraversalFailClosed(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db);

        try {
            $reader = ['actor_id' => 'auditor', 'roles' => ['SIF_AUDITOR'], 'source_channel' => 'TEST'];
            $admin = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];

            $runtime = $service->runtime($reader);
            Assert::same(true, $runtime['ok']);

            Assert::throws(
                SifException::class,
                fn () => $service->registerCurrentRuntime(
                    $reader,
                    $this->operation('READER-WRITE', 'RELEASE_CANDIDATE') + ['version_code' => 'forbidden']
                ),
                403
            );

            $created = $service->registerCurrentRuntime(
                $admin,
                $this->operation('ADMIN-REGISTER', 'RELEASE_CANDIDATE') + ['version_code' => '2026.10.03-path']
            );

            Assert::throws(
                SifException::class,
                fn () => $service->attachDeclaration(
                    $admin,
                    $created['version']['UUID_VERSION'],
                    $this->operation('BAD-PATH', 'DECLARATION_APPROVAL') + [
                        'declaration_version' => 'v1',
                        'storage_key' => '../outside.pdf',
                    ]
                ),
                422
            );
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testUc010UsesDatabaseClockAndPreservesTemporalOrder(): void
    {
        $db = TestDatabase::fresh();
        $db->exec("SET time_zone = '+00:00'");
        [$service, $dir, $config] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-DB-CLOCK', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-db-clock',
                ]
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $uuid,
                $this->operation('DECL-DB-CLOCK', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );
            $service->activate(
                $actor,
                $uuid,
                $this->operation('ACT-DB-CLOCK', 'APPROVED_RELEASE')
            );

            $row = $db->prepare(
                "SELECT
                    v.CREATED_AT AS version_created_at,
                    d.APPROVED_AT AS approved_at,
                    v.ACTIVATED_AT AS activated_at,
                    a.CREATED_AT AS activation_created_at,
                    ae.OCCURRED_AT AS audit_occurred_at,
                    oe.OCCURRED_AT AS operational_occurred_at
                 FROM sif_version v
                 JOIN sif_version_activation a ON a.UUID_VERSION = v.UUID_VERSION
                 JOIN sif_declaration d ON d.UUID_DECLARATION = a.UUID_DECLARATION
                 JOIN sif_audit_event ae
                   ON ae.ACTION = 'VERSION_ACTIVATED'
                  AND ae.RESOURCE_TYPE = 'SIF_VERSION'
                  AND ae.RESOURCE_ID = v.UUID_VERSION
                 JOIN operational_event oe
                   ON oe.OPERATION_TYPE = 'VERSION_ACTIVATED'
                  AND oe.SOURCE_TYPE = 'SIF_VERSION'
                  AND oe.SOURCE_ID = v.UUID_VERSION
                 WHERE v.UUID_VERSION = ?"
            );
            $row->execute([$uuid]);
            $times = $row->fetch(\PDO::FETCH_ASSOC);

            Assert::same(true, (string) $times['version_created_at'] <= (string) $times['approved_at']);
            Assert::same(true, (string) $times['approved_at'] <= (string) $times['activated_at']);
            Assert::same(true, (string) $times['activated_at'] <= (string) $times['activation_created_at']);
            Assert::same(true, (string) $times['activation_created_at'] <= (string) $times['audit_occurred_at']);
            Assert::same(true, (string) $times['activation_created_at'] <= (string) $times['operational_occurred_at']);

            $evidence = (new SifVersionEvidenceVerifier(
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $config
            ))->verify($db, $uuid);

            Assert::same(true, $evidence['ok']);
            Assert::same(true, $evidence['checks']['temporal_chain_coherent']);
            Assert::same(true, $evidence['checks']['audit_not_before_activation']);
            Assert::same(true, $evidence['checks']['operational_not_before_activation']);
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testEvidenceTraceMustBeSingleAndMatchActivationJournal(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir, $config] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $created = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-TRACE-BINDING', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-trace-binding',
                ]
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $uuid,
                $this->operation('DECL-TRACE-BINDING', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );
            $service->activate(
                $actor,
                $uuid,
                $this->operation('ACT-TRACE-BINDING', 'APPROVED_RELEASE')
            );

            $verifier = new SifVersionEvidenceVerifier(
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $config
            );

            $initial = $verifier->verify($db, $uuid);
            Assert::same(true, $initial['ok']);
            Assert::same(true, $initial['checks']['audit_activation_single']);
            Assert::same(true, $initial['checks']['audit_activation_matches_journal']);
            Assert::same(true, $initial['checks']['operational_activation_single']);
            Assert::same(true, $initial['checks']['operational_activation_matches_journal']);
            Assert::same(true, $initial['checks']['audit_snapshot_hashes_match_activation']);
            Assert::same(true, $initial['checks']['audit_changeset_matches_activation']);
            Assert::same(true, $initial['checks']['operational_snapshot_hashes_match_activation']);
            Assert::same(true, $initial['checks']['operational_snapshots_match_activation']);

            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE sif_audit_event
                     SET CORRELATION_ID = 'PHYSICAL-TAMPER'
                     WHERE ACTION = 'VERSION_ACTIVATED'
                       AND RESOURCE_TYPE = 'SIF_VERSION'
                       AND RESOURCE_ID = ?"
                )->execute([$uuid])
            );
            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "DELETE FROM sif_audit_event
                     WHERE ACTION = 'VERSION_ACTIVATED'
                       AND RESOURCE_TYPE = 'SIF_VERSION'
                       AND RESOURCE_ID = ?"
                )->execute([$uuid])
            );
            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "UPDATE operational_event
                     SET ACTOR_ROLE = 'PHYSICAL-TAMPER'
                     WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                       AND SOURCE_TYPE = 'SIF_VERSION'
                       AND SOURCE_ID = ?"
                )->execute([$uuid])
            );
            Assert::throws(
                \PDOException::class,
                fn () => $db->prepare(
                    "DELETE FROM operational_event
                     WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                       AND SOURCE_TYPE = 'SIF_VERSION'
                       AND SOURCE_ID = ?"
                )->execute([$uuid])
            );

            foreach ([
                'trg_sif_audit_event_uc010_no_update',
                'trg_sif_audit_event_uc010_no_delete',
                'trg_operational_event_uc010_no_update',
                'trg_operational_event_uc010_no_delete',
            ] as $triggerName) {
                $db->exec('DROP TRIGGER IF EXISTS ' . $triggerName);
            }

            $db->prepare(
                "UPDATE sif_audit_event
                 SET CORRELATION_ID = 'CORR-TAMPERED'
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?"
            )->execute([$uuid]);
            $db->prepare(
                "UPDATE operational_event
                 SET ACTOR_ROLE = 'TAMPERED_ROLE'
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?"
            )->execute([$uuid]);

            $tampered = $verifier->verify($db, $uuid);
            Assert::same(false, $tampered['ok']);
            Assert::same(true, $tampered['checks']['audit_activation_single']);
            Assert::same(false, $tampered['checks']['audit_activation_matches_journal']);
            Assert::same(true, $tampered['checks']['operational_activation_single']);
            Assert::same(false, $tampered['checks']['operational_activation_matches_journal']);

            $activation = $db->prepare(
                'SELECT ACTOR_ROLE, CORRELATION_ID
                 FROM sif_version_activation
                 WHERE UUID_VERSION = ?
                 LIMIT 1'
            );
            $activation->execute([$uuid]);
            $activationRow = $activation->fetch(\PDO::FETCH_ASSOC);

            $db->prepare(
                "UPDATE sif_audit_event
                 SET CORRELATION_ID = ?
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?"
            )->execute([(string) $activationRow['CORRELATION_ID'], $uuid]);
            $db->prepare(
                "UPDATE operational_event
                 SET ACTOR_ROLE = ?
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?"
            )->execute([(string) $activationRow['ACTOR_ROLE'], $uuid]);

            $restored = $verifier->verify($db, $uuid);
            Assert::same(true, $restored['ok']);

            $auditSnapshot = $db->prepare(
                "SELECT CHANGESET_JSON
                 FROM sif_audit_event
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?
                 LIMIT 1"
            );
            $auditSnapshot->execute([$uuid]);
            $originalChangeset = (string) $auditSnapshot->fetchColumn();

            $operationalSnapshot = $db->prepare(
                "SELECT AFTER_HASH
                 FROM operational_event
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?
                 LIMIT 1"
            );
            $operationalSnapshot->execute([$uuid]);
            $originalOperationalAfterHash = (string) $operationalSnapshot->fetchColumn();

            $db->prepare(
                "UPDATE sif_audit_event
                 SET CHANGESET_JSON = JSON_OBJECT('tampered', TRUE)
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?"
            )->execute([$uuid]);
            $db->prepare(
                "UPDATE operational_event
                 SET AFTER_HASH = ?
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?"
            )->execute([str_repeat('0', 64), $uuid]);

            $snapshotTampered = $verifier->verify($db, $uuid);
            Assert::same(false, $snapshotTampered['ok']);
            Assert::same(false, $snapshotTampered['checks']['audit_changeset_matches_activation']);
            Assert::same(false, $snapshotTampered['checks']['operational_snapshot_hashes_match_activation']);

            $db->prepare(
                "UPDATE sif_audit_event
                 SET CHANGESET_JSON = ?
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?"
            )->execute([$originalChangeset, $uuid]);
            $db->prepare(
                "UPDATE operational_event
                 SET AFTER_HASH = ?
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?"
            )->execute([$originalOperationalAfterHash, $uuid]);

            $snapshotRestored = $verifier->verify($db, $uuid);
            Assert::same(true, $snapshotRestored['ok']);

            $db->prepare(
                "INSERT INTO sif_audit_event (
                    UUID_EVENT, REQUEST_ID, CORRELATION_ID, CAUSATION_ID,
                    ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID,
                    ACTOR_ROLE, REASON_CODE, BEFORE_HASH, AFTER_HASH,
                    CHANGESET_JSON, ERROR_CODE, OCCURRED_AT, RECORDED_AT
                 )
                 SELECT
                    ?, REQUEST_ID, CORRELATION_ID, CAUSATION_ID,
                    ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID,
                    ACTOR_ROLE, REASON_CODE, BEFORE_HASH, AFTER_HASH,
                    CHANGESET_JSON, ERROR_CODE, OCCURRED_AT, NOW(6)
                 FROM sif_audit_event
                 WHERE ACTION = 'VERSION_ACTIVATED'
                   AND RESOURCE_TYPE = 'SIF_VERSION'
                   AND RESOURCE_ID = ?
                 LIMIT 1"
            )->execute([
                '33333333-3333-4333-8333-333333333333',
                $uuid,
            ]);

            $db->prepare(
                "INSERT INTO operational_event (
                    UUID_OPERATIONAL_EVENT, OPERATION_TYPE, SOURCE_TYPE, SOURCE_ID,
                    UUID_FACTURA, UUID_PAYMENT, FISCAL_IMPACT, ECONOMIC_IMPACT,
                    STATUS, REASON_CODE, BEFORE_SNAPSHOT_JSON, AFTER_SNAPSHOT_JSON,
                    BEFORE_HASH, AFTER_HASH, ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE,
                    SOURCE_CHANNEL, CORRELATION_ID, OCCURRED_AT, RECORDED_AT
                 )
                 SELECT
                    ?, OPERATION_TYPE, SOURCE_TYPE, SOURCE_ID,
                    UUID_FACTURA, UUID_PAYMENT, FISCAL_IMPACT, ECONOMIC_IMPACT,
                    STATUS, REASON_CODE, BEFORE_SNAPSHOT_JSON, AFTER_SNAPSHOT_JSON,
                    BEFORE_HASH, AFTER_HASH, ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE,
                    SOURCE_CHANNEL, CORRELATION_ID, OCCURRED_AT, NOW(6)
                 FROM operational_event
                 WHERE OPERATION_TYPE = 'VERSION_ACTIVATED'
                   AND SOURCE_TYPE = 'SIF_VERSION'
                   AND SOURCE_ID = ?
                 LIMIT 1"
            )->execute([
                '22222222-2222-4222-8222-222222222222',
                $uuid,
            ]);

            $duplicated = $verifier->verify($db, $uuid);
            Assert::same(false, $duplicated['ok']);
            Assert::same(false, $duplicated['checks']['audit_activation_single']);
            Assert::same(false, $duplicated['checks']['audit_activation_matches_journal']);
            Assert::same(false, $duplicated['checks']['operational_activation_single']);
            Assert::same(false, $duplicated['checks']['operational_activation_matches_journal']);
            Assert::same(2, $duplicated['trace']['audit_activation_count']);
            Assert::same(2, $duplicated['trace']['operational_activation_count']);
        } finally {
            $this->restoreUc010TraceImmutabilityTriggers($db);
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testMakerCheckerCanBeRequiredForActivation(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir] = $this->service($db, false, true);

        try {
            $approver = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];
            $activator = ['actor_id' => 'direccio', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];

            $created = $service->registerCurrentRuntime(
                $approver,
                $this->operation('REGISTER-MAKER-CHECKER', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-maker-checker',
                ]
            );
            $uuid = $created['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $approver,
                $uuid,
                $this->operation('DECL-MAKER-CHECKER', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            $sameActorPreflight = $service->preflight($approver, $uuid);
            Assert::same(true, $sameActorPreflight['preflight']['maker_checker_required']);
            Assert::same(false, $sameActorPreflight['preflight']['checks']['maker_checker_separation']);
            Assert::same(
                true,
                in_array('maker_checker_separation', $sameActorPreflight['preflight']['failed'], true)
            );

            Assert::throws(
                SifException::class,
                fn () => $service->activate(
                    $approver,
                    $uuid,
                    $this->operation('ACT-MAKER-CHECKER-SAME', 'APPROVED_RELEASE')
                ),
                409
            );

            $separateActorPreflight = $service->preflight($activator, $uuid);
            Assert::same(true, $separateActorPreflight['preflight']['checks']['maker_checker_separation']);
            Assert::same(true, $separateActorPreflight['preflight']['ok']);

            $activation = $service->activate(
                $activator,
                $uuid,
                $this->operation('ACT-MAKER-CHECKER-OTHER', 'APPROVED_RELEASE')
            );

            Assert::same(false, $activation['reused']);
            Assert::same('direccio', $activation['activation']['ACTOR_ID']);
            Assert::same(
                'ACTIVE',
                (string) $db->query(
                    "SELECT STATUS FROM sif_version WHERE UUID_VERSION = " . $db->quote($uuid)
                )->fetchColumn()
            );
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    public function testConcurrentActivationsAreSerializedAcrossTwoRealConnections(): void
    {
        $db = TestDatabase::fresh();
        [$service, $dir, $config] = $this->service($db);

        try {
            $actor = ['actor_id' => 'meriem', 'roles' => ['SIF_ADMIN'], 'source_channel' => 'TEST'];

            $first = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-CONCURRENT-A', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-concurrent-a',
                ]
            );
            $second = $service->registerCurrentRuntime(
                $actor,
                $this->operation('REGISTER-CONCURRENT-B', 'RELEASE_CANDIDATE') + [
                    'version_code' => '2026.10.08-concurrent-b',
                ]
            );

            $firstUuid = $first['version']['UUID_VERSION'];
            $secondUuid = $second['version']['UUID_VERSION'];

            $service->attachDeclaration(
                $actor,
                $firstUuid,
                $this->operation('DECL-CONCURRENT-A', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1-a',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );
            $service->attachDeclaration(
                $actor,
                $secondUuid,
                $this->operation('DECL-CONCURRENT-B', 'DECLARATION_APPROVAL') + [
                    'declaration_version' => 'v1-b',
                    'storage_key' => 'declaracio-v1.pdf',
                ]
            );

            $results = $this->runConcurrentActivationWorkers(
                [
                    'a' => $firstUuid,
                    'b' => $secondUuid,
                ],
                $dir,
                $dir . '-evidence/manifest.json',
                $dir . '/declarations'
            );

            Assert::same(0, $results['a']['exit_code']);
            Assert::same(0, $results['b']['exit_code']);

            $a = json_decode($results['a']['stdout'], true, 512, JSON_THROW_ON_ERROR);
            $b = json_decode($results['b']['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(true, (bool) ($a['ok'] ?? false));
            Assert::same(true, (bool) ($b['ok'] ?? false));
            Assert::same(false, (bool) ($a['reused'] ?? true));
            Assert::same(false, (bool) ($b['reused'] ?? true));

            Assert::same(
                1,
                (int) $db->query("SELECT COUNT(*) FROM sif_version WHERE STATUS = 'ACTIVE'")->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query("SELECT COUNT(*) FROM sif_version WHERE STATUS = 'SUPERSEDED'")->fetchColumn()
            );
            Assert::same(
                2,
                (int) $db->query("SELECT COUNT(*) FROM sif_version_activation WHERE STATUS = 'ACTIVATED'")->fetchColumn()
            );

            $activations = $db->query(
                "SELECT UUID_VERSION, PREVIOUS_UUID_VERSION
                 FROM sif_version_activation
                 WHERE STATUS = 'ACTIVATED'
                 ORDER BY ID ASC"
            )->fetchAll(\PDO::FETCH_ASSOC);

            Assert::same(2, count($activations));
            Assert::same('', trim((string) ($activations[0]['PREVIOUS_UUID_VERSION'] ?? '')));
            Assert::same(
                (string) $activations[0]['UUID_VERSION'],
                (string) $activations[1]['PREVIOUS_UUID_VERSION']
            );

            $state = $db->query(
                'SELECT ACTIVE_UUID_VERSION, LOCK_VERSION FROM sif_version_state WHERE ID = 1'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same((string) $activations[1]['UUID_VERSION'], (string) $state['ACTIVE_UUID_VERSION']);
            Assert::same('2', (string) $state['LOCK_VERSION']);
            Assert::same(
                'ACTIVE',
                (string) $db->query(
                    "SELECT STATUS FROM sif_version WHERE UUID_VERSION = "
                    . $db->quote((string) $activations[1]['UUID_VERSION'])
                )->fetchColumn()
            );
            Assert::same(
                'SUPERSEDED',
                (string) $db->query(
                    "SELECT STATUS FROM sif_version WHERE UUID_VERSION = "
                    . $db->quote((string) $activations[0]['UUID_VERSION'])
                )->fetchColumn()
            );

            $evidence = (new SifVersionEvidenceVerifier(
                new RuntimeVersionInspector(
                    $dir,
                    new MigrationRunner(dirname(__DIR__, 2) . '/database')
                ),
                $config
            ))->verify($db, (string) $activations[1]['UUID_VERSION']);

            Assert::same(true, $evidence['ok']);
            Assert::same(true, $evidence['checks']['singleton_lock_version_positive']);
            Assert::same(true, $evidence['checks']['activation_previous_matches_history']);
            Assert::same(
                (string) $activations[0]['UUID_VERSION'],
                (string) ($evidence['trace']['expected_previous_uuid_version'] ?? '')
            );
        } finally {
            $this->removeTree($dir);
            $this->removeTree($dir . '-evidence');
        }
    }

    private function runConcurrentActivationWorkers(
        array $versions,
        string $runtimeDir,
        string $manifestPath,
        string $declarationRoot
    ): array {
        $barrier = sys_get_temp_dir() . '/uc010-' . bin2hex(random_bytes(8));
        if (!mkdir($barrier, 0700, true) && !is_dir($barrier)) {
            throw new \RuntimeException('Could not create UC-010 concurrency barrier');
        }

        $processes = [];
        try {
            foreach ($versions as $worker => $uuidVersion) {
                $command = [
                    PHP_BINARY,
                    dirname(__DIR__) . '/Support/ConcurrentSifVersionActivationWorker.php',
                    $barrier,
                    (string) $worker,
                    (string) $uuidVersion,
                    $runtimeDir,
                    $manifestPath,
                    $declarationRoot,
                ];
                $pipes = [];
                $process = proc_open(
                    $command,
                    [
                        0 => ['pipe', 'r'],
                        1 => ['pipe', 'w'],
                        2 => ['pipe', 'w'],
                    ],
                    $pipes,
                    dirname(__DIR__, 3),
                    getenv(),
                    ['bypass_shell' => true]
                );
                if (!is_resource($process)) {
                    throw new \RuntimeException('Could not start UC-010 concurrency worker ' . $worker);
                }
                fclose($pipes[0]);
                $processes[(string) $worker] = ['process' => $process, 'pipes' => $pipes];
            }

            $deadline = microtime(true) + 10;
            foreach (array_keys($versions) as $worker) {
                while (!is_file($barrier . '/ready-' . $worker)) {
                    if (microtime(true) >= $deadline) {
                        throw new \RuntimeException('UC-010 concurrency workers did not reach barrier');
                    }
                    usleep(10000);
                }
            }

            touch($barrier . '/go');

            $results = [];
            foreach ($processes as $worker => $entry) {
                $stdout = stream_get_contents($entry['pipes'][1]);
                $stderr = stream_get_contents($entry['pipes'][2]);
                fclose($entry['pipes'][1]);
                fclose($entry['pipes'][2]);
                $exitCode = proc_close($entry['process']);

                $results[$worker] = [
                    'exit_code' => $exitCode,
                    'stdout' => trim((string) $stdout),
                    'stderr' => trim((string) $stderr),
                ];

                if ($exitCode !== 0) {
                    Assert::fail(
                        'UC-010 concurrency worker ' . $worker . ' failed: ' . $results[$worker]['stderr']
                    );
                }
            }

            return $results;
        } finally {
            foreach ($processes as $entry) {
                if (is_resource($entry['process'])) {
                    @proc_terminate($entry['process']);
                }
                foreach ($entry['pipes'] as $pipe) {
                    if (is_resource($pipe)) {
                        @fclose($pipe);
                    }
                }
            }
            foreach (glob($barrier . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($barrier);
        }
    }

    private function restoreUc010TraceImmutabilityTriggers(\PDO $db): void
    {
        foreach ([
            'trg_sif_audit_event_uc010_no_update',
            'trg_sif_audit_event_uc010_no_delete',
            'trg_operational_event_uc010_no_update',
            'trg_operational_event_uc010_no_delete',
        ] as $triggerName) {
            $db->exec('DROP TRIGGER IF EXISTS ' . $triggerName);
        }

        $db->exec(
            "CREATE TRIGGER trg_sif_audit_event_uc010_no_update
             BEFORE UPDATE ON sif_audit_event
             FOR EACH ROW
             BEGIN
                 IF (OLD.ACTION = 'VERSION_ACTIVATED' AND OLD.RESOURCE_TYPE = 'SIF_VERSION')
                    OR (NEW.ACTION = 'VERSION_ACTIVATED' AND NEW.RESOURCE_TYPE = 'SIF_VERSION')
                 THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'UC-010 activation audit event is immutable';
                 END IF;
             END"
        );
        $db->exec(
            "CREATE TRIGGER trg_sif_audit_event_uc010_no_delete
             BEFORE DELETE ON sif_audit_event
             FOR EACH ROW
             BEGIN
                 IF OLD.ACTION = 'VERSION_ACTIVATED' AND OLD.RESOURCE_TYPE = 'SIF_VERSION' THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'UC-010 activation audit event is immutable';
                 END IF;
             END"
        );
        $db->exec(
            "CREATE TRIGGER trg_operational_event_uc010_no_update
             BEFORE UPDATE ON operational_event
             FOR EACH ROW
             BEGIN
                 IF (OLD.OPERATION_TYPE = 'VERSION_ACTIVATED' AND OLD.SOURCE_TYPE = 'SIF_VERSION')
                    OR (NEW.OPERATION_TYPE = 'VERSION_ACTIVATED' AND NEW.SOURCE_TYPE = 'SIF_VERSION')
                 THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'UC-010 activation operational event is immutable';
                 END IF;
             END"
        );
        $db->exec(
            "CREATE TRIGGER trg_operational_event_uc010_no_delete
             BEFORE DELETE ON operational_event
             FOR EACH ROW
             BEGIN
                 IF OLD.OPERATION_TYPE = 'VERSION_ACTIVATED' AND OLD.SOURCE_TYPE = 'SIF_VERSION' THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'UC-010 activation operational event is immutable';
                 END IF;
             END"
        );
    }

    private function restoreStatePointerTrigger(\PDO $db): void
    {
        $db->exec('DROP TRIGGER IF EXISTS trg_sif_version_state_validate_pointer');
        $db->exec(
            "CREATE TRIGGER trg_sif_version_state_validate_pointer
             BEFORE UPDATE ON sif_version_state
             FOR EACH ROW
             BEGIN
                 DECLARE active_count INT DEFAULT 0;
                 IF NEW.LOCK_VERSION <> OLD.LOCK_VERSION + 1 THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'sif_version_state LOCK_VERSION must increment exactly by one';
                 END IF;
                 IF NEW.ACTIVE_UUID_VERSION <=> OLD.ACTIVE_UUID_VERSION THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'sif_version_state pointer must change on update';
                 END IF;
                 IF NEW.ACTIVE_UUID_VERSION IS NULL THEN
                     SELECT COUNT(*) INTO active_count
                     FROM sif_version
                     WHERE STATUS = 'ACTIVE';
                     IF active_count <> 0 THEN
                         SIGNAL SQLSTATE '45000'
                             SET MESSAGE_TEXT = 'sif_version_state cannot be NULL while an ACTIVE version exists';
                     END IF;
                 ELSE
                     SELECT COUNT(*) INTO active_count
                     FROM sif_version
                     WHERE UUID_VERSION = NEW.ACTIVE_UUID_VERSION
                       AND STATUS = 'ACTIVE';
                     IF active_count <> 1 THEN
                         SIGNAL SQLSTATE '45000'
                             SET MESSAGE_TEXT = 'sif_version_state must point to an ACTIVE version';
                     END IF;
                 END IF;
             END"
        );
    }


    public function testBackupEvidenceRowLockPreventsConcurrentMutationUntilRelease(): void
    {
        // Explicit isolated MySQL test schema only. No production connection.
        $db = TestDatabase::fresh();
        $other = TestDatabase::connect();
        $uuid = '77777777-2222-4333-8444-555555555555';
        $db->prepare(
            'INSERT INTO backup_restore_evidence (
                UUID_EVIDENCE, OPERATION_TYPE, ENVIRONMENT, SCOPE_JSON,
                BACKUP_REFERENCE, BACKUP_HASH, STATUS, RPO_MINUTES, RTO_MINUTES,
                INTEGRITY_RESULT, EXECUTED_BY, CORRELATION_ID, STARTED_AT,
                FINISHED_AT, EVIDENCE_JSON
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6), NOW(6), ?)'
        )->execute([
            $uuid, 'BACKUP', 'test', '{"scope":"sif"}',
            '/private/backups/sif-test.sql', str_repeat('a', 64),
            'SUCCESS', 10, 20, 'OK', 'operator', 'CORR-UC010-BACKUP-LOCK', '{"proof":"synthetic"}',
        ]);

        $db->beginTransaction();
        try {
            $evidence = (new BackupRestoreEvidenceRepository())->findByUuid($db, $uuid, true);
            Assert::same($uuid, $evidence['UUID_EVIDENCE']);
            $other->exec('SET SESSION innodb_lock_wait_timeout = 1');
            Assert::throws(
                \PDOException::class,
                static fn () => $other->prepare(
                    "UPDATE backup_restore_evidence SET STATUS='FAILED' WHERE UUID_EVIDENCE=?"
                )->execute([$uuid])
            );
            // Rollback releases the SELECT FOR UPDATE lock, not the test record.
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        $update = $other->prepare(
            "UPDATE backup_restore_evidence SET STATUS='FAILED' WHERE UUID_EVIDENCE=?"
        );
        Assert::same(true, $update->execute([$uuid]));
        Assert::same(1, $update->rowCount());
        Assert::same(
            'FAILED',
            (string) $other->query(
                "SELECT STATUS FROM backup_restore_evidence WHERE UUID_EVIDENCE=" . $other->quote($uuid)
            )->fetchColumn()
        );
    }

    private function service(\PDO $db, bool $requireBackupEvidence = false, bool $requireMakerChecker = false): array
    {
        $dir = sys_get_temp_dir() . '/sif-uc010-integration-' . bin2hex(random_bytes(8));
        $evidenceDir = $dir . '-evidence';
        foreach (ReleaseManifestVerifier::governedRoots() as $root) {
            mkdir($dir . '/' . $root, 0700, true);
        }
        mkdir($dir . '/declarations', 0700, true);
        mkdir($evidenceDir, 0700, true);

        file_put_contents($dir . '/src/runtime.php', '<?php echo "runtime";');
        file_put_contents($dir . '/declarations/declaracio-v1.pdf', '%PDF-UC010-test');

        $manifestPath = $evidenceDir . '/manifest.json';
        (new ReleaseManifestBuilder())->build(
            $dir,
            $manifestPath,
            str_repeat('a', 40)
        );

        $config = require dirname(__DIR__, 2) . '/config/sif.php';
        $config['env'] = 'test';
        $config['version_governance'] = [
            'read_roles' => ['SIF_AUDITOR'],
            'manage_roles' => ['SIF_ADMIN'],
            'runtime_git_revision' => str_repeat('a', 40),
            'release_manifest_path' => $manifestPath,
            'declaration_root' => $dir . '/declarations',
            'activation_enabled' => true,
            'require_backup_evidence' => $requireBackupEvidence,
            'require_maker_checker' => $requireMakerChecker,
        ];

        $service = new SifVersionService(
            $db,
            new TransactionRunner($db),
            new SifVersionRepository(),
            new SifDeclarationRepository(),
            new SifVersionActivationRepository(),
            new BackupRestoreEvidenceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new RuntimeVersionInspector(
                $dir,
                new MigrationRunner(dirname(__DIR__, 2) . '/database')
            ),
            $config
        );

        return [$service, $dir, $config];
    }

    private function operation(string $id, string $reason): array
    {
        return [
            'request_id' => 'REQ-' . $id,
            'correlation_id' => 'CORR-' . $id,
            'idempotency_key' => 'IDEMP-' . $id,
            'reason_code' => $reason,
        ];
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }
}
