<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtoupper((string) ($config['env'] ?? 'LOCAL'));
$internal = $config['internal_api'] ?? [];
$group = $config['group_participant_change'] ?? [];
$cancellation = $config['enrollment_cancellation'] ?? [];

$checks = [
    'environment_not_production' => !in_array($env, ['PROD', 'PRODUCTION'], true),
    'internal_api_key_id_configured' => trim((string) ($internal['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' => trim((string) ($internal['secret'] ?? '')) !== '',
    'signed_path_configured' => trim((string) ($internal['group_participant_change_signed_path'] ?? '')) !== '',
    'preview_roles_configured' => (array) ($group['preview_roles'] ?? []) !== [],
    'manage_roles_configured' => (array) ($group['manage_roles'] ?? []) !== [],
    'canonical_cancellation_signed_path_configured' =>
        trim((string) ($internal['enrollment_cancellation_signed_path'] ?? '')) !== '',
    'canonical_cancellation_preview_roles_configured' =>
        (array) ($cancellation['preview_roles'] ?? []) !== [],
    'canonical_cancellation_manage_roles_configured' =>
        (array) ($cancellation['manage_roles'] ?? []) !== [],
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'fact_rels_table' => false,
    'enrollment_fund_movement_table' => false,
    'group_change_execution_table' => false,
    'group_change_step_table' => false,
    'internal_api_request_table' => false,
    'enrollment_cancellation_case_table' => false,
    'enrollment_cancellation_event_table' => false,
    'academic_economic_state_event_table' => false,
    'notification_outbox_table' => false,
];

$warnings = [
    'addition_academic_gateway_productive_not_accredited' =>
        'UC-016A preview/plan can be enabled, but direct addition confirm remains disabled until the post-issue academic group mutation contract is versioned and audited.',
    'direct_group_removal_confirm_disabled' =>
        'UC-016B direct coordinator execution is intentionally disabled. Productive removal must hand off to canonical UC-027/072 cancellation.',
    'runtime_e2e_pending' =>
        'Backend readiness does not replace end-to-end evidence for intranet, legacy enrollment, Moodle/access and final communication.',
];

$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'factura' => 'factura_table',
        'factura_linia' => 'factura_linia_table',
        'fact_rels' => 'fact_rels_table',
        'enrollment_fund_movement' => 'enrollment_fund_movement_table',
        'group_participant_change_execution' => 'group_change_execution_table',
        'group_participant_change_step' => 'group_change_step_table',
        'internal_api_request' => 'internal_api_request_table',
        'enrollment_cancellation_case' =>
            'enrollment_cancellation_case_table',
        'enrollment_cancellation_event' =>
            'enrollment_cancellation_event_table',
        'academic_economic_state_event' =>
            'academic_economic_state_event_table',
        'notification_outbox' =>
            'notification_outbox_table',
    ] as $table => $check) {
        $checks[$check] = tableExists($db, $table);
    }
} catch (Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));

$canonicalRemoveRequiredChecks = [
    'internal_api_key_id_configured',
    'internal_api_secret_configured',
    'signed_path_configured',
    'preview_roles_configured',
    'manage_roles_configured',
    'canonical_cancellation_signed_path_configured',
    'canonical_cancellation_preview_roles_configured',
    'canonical_cancellation_manage_roles_configured',
    'sif_database_connectivity',
    'factura_table',
    'factura_linia_table',
    'fact_rels_table',
    'enrollment_fund_movement_table',
    'internal_api_request_table',
    'enrollment_cancellation_case_table',
    'enrollment_cancellation_event_table',
    'academic_economic_state_event_table',
    'notification_outbox_table',
];
$canonicalRemoveBackendReady = true;
foreach ($canonicalRemoveRequiredChecks as $check) {
    if (($checks[$check] ?? false) !== true) {
        $canonicalRemoveBackendReady = false;
        break;
    }
}

$result = [
    'ok' => $failed === [],
    'environment' => $env,
    'scope' => 'UC-016A/UC-016B preview-plan and canonical removal handoff',
    'checks' => $checks,
    'preview_plan_ready' => $failed === [],
    'addition_direct_confirm_ready' => false,
    'removal_direct_confirm_ready' => false,
    'removal_canonical_backend_ready' => $canonicalRemoveBackendReady,
    'removal_ui_e2e_verified' => false,
    'warnings' => $warnings,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}
if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);

function tableExists(PDO $db, string $table): bool
{
    $stmt = $db->query('SHOW TABLES LIKE ' . $db->quote($table));

    return $stmt !== false && $stmt->fetchColumn() !== false;
}
