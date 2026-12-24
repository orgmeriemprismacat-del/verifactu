<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\UsocCourseChangeDestinationBindingService;
use Prisma\Sif\Service\UsocCourseChangeExecutionPreparationService;
use Prisma\Sif\Service\UsocCourseChangeExecutionService;
use Prisma\Sif\Service\UsocCourseChangeFundPlanService;
use Prisma\Sif\Service\UsocCourseChangeLegacyHandoffService;
use Prisma\Sif\Service\UsocCourseChangePreviewService;
use Prisma\Sif\Service\UsocCourseChangeTargetResolver;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = (string) ($config['env'] ?? 'local');
$repoRoot = dirname(__DIR__, 2);

$checks = [
    'environment_not_production' => $env !== 'production',
    'sif_database_connectivity' => false,
    'usoc_financing_case_table' => false,
    'usoc_lifecycle_execution_table' => false,
    'usoc_lifecycle_execution_allows_course_change' => false,
    'usoc_lifecycle_active_course_change_unique' => false,
    'enrollment_fund_movement_table' => false,
    'factura_table' => false,
    'factura_rectificacio_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'operational_event_table' => false,
    'notification_outbox_table' => false,
    'fiscal_chain_state_seeded' => false,
    'legacy_web_database_configured' => false,
    'legacy_web_database_connectivity' => false,
    'legacy_inscripcions_table' => false,
    'legacy_curs_table' => false,
    'legacy_jornades_table' => false,
    'legacy_preu_table' => false,
    'legacy_descomptes_table' => false,
    'legacy_intranet_database_configured' => false,
    'legacy_intranet_database_connectivity' => false,
    'legacy_params_table' => false,
    'internal_api_key_id' => false,
    'internal_api_secret' => false,
    'internal_api_usoc_signed_path' => false,
    'usoc_manage_roles' => false,
    'course_change_execution_enabled' => false,
    'course_change_write_roles' => false,
    'uc005_rectification_enabled' => false,
    'uc005_write_roles' => false,
    'uc074_policy_version' => false,
    'course_change_actor_role_available' => false,
    'scoped_fund_transfer_columns' => false,
    'usoc_aeat_exemption_reason' => false,
    'issuer_nif_non_placeholder' => false,
    'issuer_name' => false,
    'aeat_system_name' => false,
    'aeat_system_id' => false,
    'aeat_system_version' => false,
    'aeat_installation_id' => false,
    'central_fiscal_payload_pipeline' => false,
    'target_resolver_service' => false,
    'fund_plan_service' => false,
    'preview_service' => false,
    'preparation_service' => false,
    'destination_binding_service' => false,
    'legacy_handoff_service' => false,
    'execution_service' => false,
    'fiscal_capabilities_service' => false,
    'fiscal_approval_service' => false,
    'usoc_api_endpoint_file' => false,
    'intranet_usoc_proxy_file' => false,
    'intranet_usoc_client_file' => false,
    'authoritative_pricing_reader_file' => false,
    'intranet_course_change_ui_file' => false,
    'intranet_runtime_preflight_file' => false,
    'preflight_evidence_comparator_file' => false,
];
$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'usoc_financing_case',
        'usoc_lifecycle_execution',
        'enrollment_fund_movement',
        'factura',
        'factura_rectificacio',
        'payment_transaction',
        'payment_allocation',
        'operational_event',
        'notification_outbox',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($db, $table);
    }

    if ($checks['usoc_lifecycle_execution_table']) {
        $checks['usoc_lifecycle_execution_allows_course_change'] =
            columnDefinitionContains(
                $db,
                'usoc_lifecycle_execution',
                'OPERATION',
                'COURSE_CHANGE'
            );
        $checks['usoc_lifecycle_active_course_change_unique'] =
            indexExists(
                $db,
                'usoc_lifecycle_execution',
                'uq_usoc_lifecycle_active_course_change'
            );
    }

    $checks['scoped_fund_transfer_columns'] = rowExists($db,
        "SELECT COUNT(*) = 2 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollment_fund_movement'
           AND COLUMN_NAME IN ('SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA')");
    $checks['fiscal_chain_state_seeded'] = rowExists(
        $db,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (Throwable $exception) {
    $errors['sif_database'] = 'Connection or schema check failed (' . get_class($exception) . ')' ;
}

$legacy = $config['legacy_db'] ?? [];
$checks['legacy_web_database_configured'] =
    trim((string) ($legacy['dsn'] ?? '')) !== '';

if ($checks['legacy_web_database_configured']) {
    try {
        $legacyDb = ConnectionFactory::makeLegacy($config);
        $checks['legacy_web_database_connectivity'] =
            (int) $legacyDb->query('SELECT 1')->fetchColumn() === 1;
        foreach (['inscripcions', 'curs', 'jornades', 'preu', 'descomptes', 'usoc_enrollment_contract_quote', 'usoc_enrollment_quote_revocation'] as $table) {
            $checks['legacy_' . $table . '_table'] = tableExists($legacyDb, $table);
        }
    } catch (Throwable $exception) {
        $errors['legacy_web_database'] = 'Connection or schema check failed (' . get_class($exception) . ')' ;
    }
}

$legacyIntranet = $config['legacy_intranet_db'] ?? [];
$checks['legacy_intranet_database_configured'] =
    trim((string) ($legacyIntranet['dsn'] ?? '')) !== '';

if ($checks['legacy_intranet_database_configured']) {
    try {
        $legacyIntranetDb = ConnectionFactory::makeLegacyIntranet($config);
        $checks['legacy_intranet_database_connectivity'] =
            (int) $legacyIntranetDb->query('SELECT 1')->fetchColumn() === 1;
        $checks['legacy_params_table'] = tableExists($legacyIntranetDb, 'params');
    } catch (Throwable $exception) {
        $errors['legacy_intranet_database'] = 'Connection or schema check failed (' . get_class($exception) . ')' ;
    }
}

$internalApi = $config['internal_api'] ?? [];
$checks['internal_api_key_id'] =
    trim((string) ($internalApi['key_id'] ?? '')) !== '';
$checks['internal_api_secret'] =
    trim((string) ($internalApi['secret'] ?? '')) !== '';
$checks['internal_api_usoc_signed_path'] =
    trim((string) ($internalApi['usoc_signed_path'] ?? '')) === '/api/usoc/manage.php';

$usoc = $config['usoc'] ?? [];
$manageRoles = normalizedRoles((array) ($usoc['manage_roles'] ?? []));
$checks['usoc_manage_roles'] = $manageRoles !== [];
$checks['course_change_execution_enabled'] = ($usoc['course_change_execution_enabled'] ?? false) === true;
$checks['course_change_write_roles'] = normalizedRoles((array) ($usoc['course_change_write_roles'] ?? [])) !== [];
$checks['uc005_rectification_enabled'] = ($config['rectification']['enabled'] ?? false) === true;
$checks['uc005_write_roles'] = normalizedRoles((array) ($config['rectification']['write_roles'] ?? [])) !== [];
$checks['uc074_policy_version'] = trim((string) ($config['fiscal_correction']['policy_version'] ?? '')) !== '';
$checks['course_change_actor_role_available'] = array_intersect(
    $manageRoles,
    normalizedRoles((array) ($usoc['course_change_write_roles'] ?? [])),
    normalizedRoles((array) ($config['rectification']['write_roles'] ?? []))
) !== [];
$exemptionReason = strtoupper(trim((string) ($usoc['aeat_exemption_reason'] ?? '')));
$checks['usoc_aeat_exemption_reason'] = in_array(
    $exemptionReason,
    ['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'],
    true
);

$issuer = is_array($config['issuer'] ?? null) ? $config['issuer'] : [];
$issuerNif = strtoupper(trim((string) ($issuer['nif'] ?? '')));
$checks['issuer_nif_non_placeholder'] =
    $issuerNif !== '' && $issuerNif !== 'G00000000';
$checks['issuer_name'] = trim((string) ($issuer['name'] ?? '')) !== '';

$aeat = is_array($config['aeat'] ?? null) ? $config['aeat'] : [];
$checks['aeat_system_name'] = trim((string) ($aeat['system_name'] ?? '')) !== '';
$checks['aeat_system_id'] = trim((string) ($aeat['system_id'] ?? '')) !== '';
$checks['aeat_system_version'] = trim((string) ($aeat['system_version'] ?? '')) !== '';
$checks['aeat_installation_id'] = trim((string) ($aeat['installation_id'] ?? '')) !== '';
$checks['central_fiscal_payload_pipeline'] =
    class_exists(\Prisma\Sif\Aeat\FiscalSnapshotFactory::class)
    && class_exists(\Prisma\Sif\Aeat\FiscalMapper::class)
    && class_exists(\Prisma\Sif\Service\UsocCourseChangeFiscalService::class);


$checks['target_resolver_service'] =
    class_exists(UsocCourseChangeTargetResolver::class);
$checks['fund_plan_service'] =
    class_exists(UsocCourseChangeFundPlanService::class);
$checks['preview_service'] =
    class_exists(UsocCourseChangePreviewService::class);
$checks['preparation_service'] =
    class_exists(UsocCourseChangeExecutionPreparationService::class);
$checks['destination_binding_service'] =
    class_exists(UsocCourseChangeDestinationBindingService::class);
$checks['legacy_handoff_service'] =
    class_exists(UsocCourseChangeLegacyHandoffService::class);
$checks['execution_service'] =
    class_exists(UsocCourseChangeExecutionService::class);
$checks['fiscal_capabilities_service'] = class_exists(\Prisma\Sif\Service\UsocCourseChangeCapabilities::class);
$checks['fiscal_approval_service'] = class_exists(\Prisma\Sif\Service\UsocCourseChangeFiscalApprovalService::class);

$files = [
    'usoc_api_endpoint_file' => 'sif/public/api/usoc/manage.php',
    'intranet_usoc_proxy_file' => 'intranet/public/ajax/alumnes/sifUsoc.php',
    'intranet_usoc_client_file' =>
        'intranet/app/SifInternalUsocClient.php',
    'authoritative_pricing_reader_file' =>
        'sif/src/Repository/UsocCourseChangePricingReader.php',
    'intranet_course_change_ui_file' =>
        'intranet/public/js/alumnes-usoc-canvi-curs.js',
    'intranet_runtime_preflight_file' =>
        'intranet/cli/preflight-sif-usoc-runtime.php',
    'preflight_evidence_comparator_file' =>
        'sif/scripts/compare-usoc-preflight-evidence.php',
];

foreach ($files as $check => $relativePath) {
    $checks[$check] = is_file($repoRoot . '/' . $relativePath);
}

$failed = array_keys(array_filter(
    $checks,
    static fn (bool $ok): bool => !$ok
));

$result = [
    'ok' => $failed === [],
    'scope' => 'sif_course_change',
    'readiness_scope' => 'Fiscal backend configuration only; academic enrollment/Moodle orchestration and per-invoice UC074 approval require separate evidence. This report does not authorize deployment.',
    'environment' => $env,
    'checks' => $checks,
    'failed' => $failed,
    'errors' => $errors,
    'safe_config' => [
        'internal_api_key_id' => trim((string) ($internalApi['key_id'] ?? '')),
        'internal_api_usoc_signed_path' =>
            trim((string) ($internalApi['usoc_signed_path'] ?? '')),
        'usoc_manage_roles' => $manageRoles,
        'course_change_write_roles' => normalizedRoles((array) ($usoc['course_change_write_roles'] ?? [])),
        'uc005_write_roles' => normalizedRoles((array) ($config['rectification']['write_roles'] ?? [])),
    ],
    'required_evidence_comparator' => 'sif/scripts/compare-usoc-preflight-evidence.php',
    'academic_schema_preflight' => 'intranet/preflight-usoc-academic.php',
    'required_external_preflight' => [
        'intranet/cli/preflight-sif-usoc-runtime.php',
    ],
    'required_intranet_env' => [
        'SIF_INTERNAL_USOC_URL',
        'SIF_INTERNAL_USOC_EXPECTED_HOST',
        'SIF_INTERNAL_USOC_SIGNED_PATH',
        'SIF_INTERNAL_API_KEY_ID',
        'SIF_INTERNAL_API_SECRET',
        'SIF_USOC_MENU_ROLES',
        'SIF_USOC_UI_ENABLED',
    ],
    'required_sif_env' => [
        'SIF_USOC_MANAGE_ROLES',
        'SIF_USOC_COURSE_CHANGE_EXECUTION_ENABLED',
        'SIF_USOC_COURSE_CHANGE_WRITE_ROLES',
        'SIF_UC005_RECTIFICATION_ENABLED',
        'SIF_RECTIFICATION_WRITE_ROLES',
        'SIF_UC074_POLICY_VERSION',
        'SIF_USOC_AEAT_EXEMPTION_REASON',
        'SIF_ISSUER_NIF',
        'SIF_ISSUER_NAME',
        'SIF_AEAT_SYSTEM_NAME',
        'SIF_AEAT_SYSTEM_ID',
        'SIF_AEAT_SYSTEM_VERSION',
        'SIF_AEAT_INSTALLATION_ID',
        'SIF_INTERNAL_USOC_SIGNED_PATH',
        'SIF_INTERNAL_API_KEY_ID',
        'SIF_INTERNAL_API_SECRET',
        'SIF_LEGACY_DB_DSN',
        'SIF_LEGACY_DB_USER',
        'SIF_LEGACY_DB_PASSWORD',
        'SIF_LEGACY_INTRANET_DB_DSN',
        'SIF_LEGACY_INTRANET_DB_USER',
        'SIF_LEGACY_INTRANET_DB_PASSWORD',
    ],
];

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($result['ok'] ? 0 : 1);

function tableExists(PDO $db, string $table): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name = ?'
    );
    $stmt->execute([$table]);

    return (int) $stmt->fetchColumn() === 1;
}

function columnDefinitionContains(
    PDO $db,
    string $table,
    string $column,
    string $needle
): bool {
    $stmt = $db->prepare(
        'SELECT COLUMN_TYPE
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    $definition = $stmt->fetchColumn();

    return is_string($definition)
        && stripos($definition, $needle) !== false;
}

function indexExists(
    PDO $db,
    string $table,
    string $index
): bool {
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM information_schema.statistics
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND index_name = ?'
    );
    $stmt->execute([$table, $index]);

    return (int) $stmt->fetchColumn() >= 1;
}

function rowExists(PDO $db, string $sql): bool
{
    $stmt = $db->query($sql);

    return $stmt !== false && (int) $stmt->fetchColumn() === 1;
}

function normalizedRoles(array $roles): array
{
    return array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        $roles
    )));
}
