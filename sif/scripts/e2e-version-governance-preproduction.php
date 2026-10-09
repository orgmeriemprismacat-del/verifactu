<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\BackupRestoreEvidenceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\SifDeclarationRepository;
use Prisma\Sif\Repository\SifVersionActivationRepository;
use Prisma\Sif\Repository\SifVersionRepository;
use Prisma\Sif\Service\RuntimeVersionInspector;
use Prisma\Sif\Service\SifVersionEvidenceVerifier;
use Prisma\Sif\Service\SifVersionService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$args = array_slice($argv, 1);
$execute = in_array('--execute', $args, true);

$positionals = array_values(array_filter(
    $args,
    static fn (string $arg): bool => !str_starts_with($arg, '--')
));

$versionCode = trim((string) ($positionals[0] ?? ''));
$declarationVersion = trim((string) ($positionals[1] ?? ''));
$storageKey = trim((string) ($positionals[2] ?? ''));
$runId = trim((string) ($positionals[3] ?? ''));
$backupUuid = strtolower(trim((string) ($positionals[4] ?? '')));

$governance = (array) ($config['version_governance'] ?? []);
$manageRoles = normalizeRoles((array) ($governance['manage_roles'] ?? []));
$requestedRole = strtoupper(trim((string) (getenv('SIF_UC010_E2E_MANAGE_ROLE') ?: '')));
$manageRole = $requestedRole !== '' ? $requestedRole : (string) ($manageRoles[0] ?? '');
$approverId = trim((string) (getenv('SIF_UC010_E2E_APPROVER_ID') ?: 'uc010-e2e-approver'));
$activatorId = trim((string) (getenv('SIF_UC010_E2E_ACTIVATOR_ID') ?: 'uc010-e2e-activator'));
$mutationEnabled = filter_var(
    getenv('SIF_UC010_E2E_MUTATION_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$expectedDatabase = trim((string) (getenv('SIF_UC010_E2E_EXPECTED_DB') ?: ''));
$productionDatabase = trim((string) (getenv('SIF_UC010_E2E_PRODUCTION_DB') ?: ''));

$result = [
    'ok' => false,
    'scope' => 'uc-010-version-governance-e2e-controlled',
    'production_authorized' => false,
    'environment' => $environment,
    'mode' => $execute ? 'execute' : 'dry-run',
    'run_id' => $runId,
    'version_code' => $versionCode,
    'checks' => [],
];

$result['checks']['environment_is_test_or_preproduction'] =
    in_array($environment, ['test', 'preproduction'], true);
$result['checks']['version_code_valid'] =
    $versionCode !== '' && strlen($versionCode) <= 80;
$result['checks']['declaration_version_valid'] =
    $declarationVersion !== '' && strlen($declarationVersion) <= 40;
$result['checks']['storage_key_present'] = $storageKey !== '';
$result['checks']['run_id_valid'] =
    preg_match('/^[A-Za-z0-9._:-]{3,80}$/D', $runId) === 1;
$result['checks']['manage_role_configured'] =
    $manageRole !== '' && in_array($manageRole, $manageRoles, true);
$result['checks']['approver_id_present'] = $approverId !== '';
$result['checks']['activator_id_present'] = $activatorId !== '';
$result['checks']['maker_checker_actor_separation'] =
    !(bool) ($governance['require_maker_checker'] ?? false)
    || (
        $approverId !== ''
        && $activatorId !== ''
        && !hash_equals(strtolower($approverId), strtolower($activatorId))
    );

$backupRequired = (bool) ($governance['require_backup_evidence'] ?? true);
$result['checks']['backup_uuid_present_when_required'] =
    !$backupRequired || $backupUuid !== '';
$result['checks']['backup_uuid_valid_when_present'] =
    $backupUuid === ''
    || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $backupUuid) === 1;

$failed = failedChecks($result['checks']);
if ($failed !== []) {
    $result['failed'] = $failed;
    $result['usage'] =
        'php sif/scripts/e2e-version-governance-preproduction.php '
        . 'VERSION_CODE DECLARATION_VERSION STORAGE_KEY RUN_ID [BACKUP_UUID] [--execute]';
    output($result, 1);
}

try {
    $db = ConnectionFactory::make($config);
    $actualDatabase = trim((string) $db->query('SELECT DATABASE()')->fetchColumn());
    $result['database'] = $actualDatabase;
    $result['checks']['database_selected'] = $actualDatabase !== '';

    $runtimeInspector = new RuntimeVersionInspector(
        $baseDir,
        new MigrationRunner($baseDir . '/database')
    );
    $service = new SifVersionService(
        $db,
        new TransactionRunner($db),
        new SifVersionRepository(),
        new SifDeclarationRepository(),
        new SifVersionActivationRepository(),
        new BackupRestoreEvidenceRepository(),
        new SifAuditEventRepository(new UuidGenerator()),
        $runtimeInspector,
        $config
    );

    $approver = [
        'actor_id' => $approverId,
        'roles' => [$manageRole],
        'source_channel' => 'UC010_E2E_PREPRODUCTION',
    ];
    $activator = [
        'actor_id' => $activatorId,
        'roles' => [$manageRole],
        'source_channel' => 'UC010_E2E_PREPRODUCTION',
    ];

    $runtime = $service->runtime($activator);
    $result['runtime'] = [
        'complete' => (bool) ($runtime['runtime']['complete'] ?? false),
        'environment' => $runtime['runtime']['environment'] ?? null,
        'git_revision' => $runtime['runtime']['git_revision'] ?? null,
        'manifest_git_revision' => $runtime['runtime']['manifest_git_revision'] ?? null,
        'artifact_hash' => $runtime['runtime']['artifact_hash'] ?? null,
        'config_hash' => $runtime['runtime']['config_hash'] ?? null,
        'database_version' => $runtime['runtime']['database_version'] ?? null,
        'schema_verified' => $runtime['runtime']['schema_verified'] ?? false,
    ];
    $result['checks']['runtime_complete'] = ($runtime['runtime']['complete'] ?? false) === true;

    if (!$execute) {
        $result['checks']['dry_run_no_mutation'] = true;
        $result['mutation_gate_enabled'] = $mutationEnabled;
        $failed = failedChecks($result['checks']);
        $result['ok'] = $failed === [];
        if ($failed !== []) {
            $result['failed'] = $failed;
        }
        output($result, $result['ok'] ? 0 : 1);
    }

    $result['checks']['execute_requested'] = true;
    $result['checks']['mutation_gate_enabled'] = $mutationEnabled;
    $result['checks']['expected_database_configured'] = $expectedDatabase !== '';
    $result['checks']['database_matches_expected'] =
        $expectedDatabase !== ''
        && $actualDatabase !== ''
        && hash_equals($expectedDatabase, $actualDatabase);
    $result['checks']['production_database_configured'] = $productionDatabase !== '';
    $result['checks']['expected_database_not_production'] =
        $expectedDatabase !== ''
        && $productionDatabase !== ''
        && strcasecmp($expectedDatabase, $productionDatabase) !== 0;
    $result['checks']['database_not_production'] =
        $actualDatabase !== ''
        && $productionDatabase !== ''
        && strcasecmp($actualDatabase, $productionDatabase) !== 0;
    $result['checks']['test_database_name_safe'] =
        $environment !== 'test'
        || preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $actualDatabase) === 1;
    if (!$mutationEnabled
        || !$result['checks']['expected_database_configured']
        || !$result['checks']['database_matches_expected']
        || !$result['checks']['production_database_configured']
        || !$result['checks']['expected_database_not_production']
        || !$result['checks']['database_not_production']
        || !$result['checks']['test_database_name_safe']
    ) {
        $result['failed'] = failedChecks($result['checks']);
        output($result, 1);
    }

    $registerInput = operation($runId, 'REGISTER', 'RELEASE_CANDIDATE') + [
        'version_code' => $versionCode,
    ];
    $candidate = $service->registerCurrentRuntime($approver, $registerInput);
    $uuidVersion = (string) ($candidate['version']['UUID_VERSION'] ?? '');
    $result['candidate'] = [
        'uuid_version' => $uuidVersion,
        'status' => $candidate['version']['STATUS'] ?? null,
        'reused' => (bool) ($candidate['reused'] ?? false),
    ];
    $result['checks']['candidate_uuid_present'] = $uuidVersion !== '';
    $result['checks']['candidate_is_draft_or_replayed'] =
        in_array((string) ($candidate['version']['STATUS'] ?? ''), ['DRAFT', 'ACTIVE'], true);

    $declarationInput = operation($runId, 'DECLARATION', 'DECLARATION_APPROVAL') + [
        'declaration_version' => $declarationVersion,
        'storage_key' => $storageKey,
    ];
    $declaration = $service->attachDeclaration($approver, $uuidVersion, $declarationInput);
    $result['declaration'] = [
        'uuid_declaration' => $declaration['declaration']['UUID_DECLARATION'] ?? null,
        'status' => $declaration['declaration']['STATUS'] ?? null,
        'document_hash' => $declaration['declaration']['DOCUMENT_HASH'] ?? null,
        'reused' => (bool) ($declaration['reused'] ?? false),
    ];
    $result['checks']['declaration_approved'] =
        (string) ($declaration['declaration']['STATUS'] ?? '') === 'APPROVED';

    $activationInput = operation($runId, 'ACTIVATE', 'APPROVED_RELEASE');
    if ($backupUuid !== '') {
        $activationInput['backup_evidence_uuid'] = $backupUuid;
    }

    $candidateStatus = (string) ($candidate['version']['STATUS'] ?? '');
    if ($candidateStatus === 'DRAFT') {
        $preflight = $service->preflight(
            $activator,
            $uuidVersion,
            $backupUuid === '' ? null : $backupUuid
        );
        $result['preflight'] = [
            'ok' => (bool) ($preflight['preflight']['ok'] ?? false),
            'checks' => (array) ($preflight['preflight']['checks'] ?? []),
            'failed' => array_values((array) ($preflight['preflight']['failed'] ?? [])),
        ];
        $result['checks']['activation_preflight_ok'] =
            ($preflight['preflight']['ok'] ?? false) === true;

        if (!$result['checks']['activation_preflight_ok']) {
            $result['failed'] = failedChecks($result['checks']);
            output($result, 1);
        }
    } elseif ($candidateStatus === 'ACTIVE') {
        $result['preflight'] = [
            'ok' => true,
            'replay_path' => true,
            'checks' => ['candidate_already_active' => true],
            'failed' => [],
        ];
        $result['checks']['activation_preflight_ok'] = true;
    } else {
        $result['checks']['activation_preflight_ok'] = false;
        $result['failed'] = failedChecks($result['checks']);
        output($result, 1);
    }

    $activation = $service->activate($activator, $uuidVersion, $activationInput);
    $activationUuid = (string) ($activation['activation']['UUID_ACTIVATION'] ?? '');
    $result['activation'] = [
        'uuid_activation' => $activationUuid,
        'uuid_version' => $activation['activation']['UUID_VERSION'] ?? null,
        'status' => $activation['activation']['STATUS'] ?? null,
        'actor_id' => $activation['activation']['ACTOR_ID'] ?? null,
        'reused' => (bool) ($activation['reused'] ?? false),
    ];
    $result['checks']['activation_recorded'] =
        $activationUuid !== ''
        && (string) ($activation['activation']['STATUS'] ?? '') === 'ACTIVATED';

    $replay = $service->activate($activator, $uuidVersion, $activationInput);
    $result['checks']['activation_replay_reused'] =
        ($replay['reused'] ?? false) === true;
    $result['checks']['activation_replay_same_uuid'] =
        (string) ($replay['activation']['UUID_ACTIVATION'] ?? '') === $activationUuid;

    $evidence = (new SifVersionEvidenceVerifier(
        $runtimeInspector,
        $config
    ))->verify($db, $uuidVersion);
    $result['evidence'] = $evidence;
    $result['checks']['postactivation_evidence_ok'] = ($evidence['ok'] ?? false) === true;
    $result['checks']['postactivation_not_production_authorized'] =
        ($evidence['production_authorized'] ?? null) === false;
} catch (Throwable $exception) {
    $result['errors'] = [
        'type' => $exception::class,
        'code' => (int) $exception->getCode(),
        'message' => $exception->getCode() >= 400 && $exception->getCode() < 500
            ? $exception->getMessage()
            : 'UC-010 controlled E2E failed',
    ];
}

$failed = failedChecks($result['checks']);
$result['ok'] = $failed === [] && !isset($result['errors']);
if ($failed !== []) {
    $result['failed'] = $failed;
}

output($result, $result['ok'] ? 0 : 1);

function operation(string $runId, string $step, string $reason): array
{
    $base = 'UC010-E2E-' . strtoupper($runId) . '-' . $step;
    return [
        'request_id' => 'REQ-' . $base,
        'correlation_id' => 'CORR-UC010-E2E-' . strtoupper($runId),
        'idempotency_key' => 'IDEMP-' . $base,
        'reason_code' => $reason,
    ];
}

function normalizeRoles(array $roles): array
{
    $normalized = [];
    foreach ($roles as $role) {
        $role = strtoupper(trim((string) $role));
        if ($role !== '') {
            $normalized[$role] = true;
        }
    }
    return array_keys($normalized);
}

function failedChecks(array $checks): array
{
    return array_keys(array_filter(
        $checks,
        static fn ($ok): bool => $ok !== true
    ));
}

function output(array $result, int $exitCode): never
{
    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($exitCode);
}
