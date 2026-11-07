<?php
declare(strict_types=1);
/**
 * C51 PAY-DEV: bounded original first-14 canonical migration execution.
 * USOC source #1 is already registered. Intended effect: 13 selected remaining
 * migrations, including a canonical UC011 technical identity backfill.
 * PHP CLI only, no web execution, no seeds, no step15..90, no step91.
 * Uses MigrationRunner::migrateStructurePrefix, never SQL written by this wrapper.
 */
if (PHP_SAPI !== 'cli') {
    if (function_exists('http_response_code')) http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
umask(0077);

const C51_V12_SCHEMA = 'sif_dev';
const C51_V12_UUID = '3d870c36-e324-11e4-9158-002590e1d9aa';
const C51_V12_PLAN_SHA = 'a76911700828701eb4f48d7b011a3765abda3d145c08c7a78a6c43f49cc03d0c';
const C51_V12_REVIEW_SHA = '2b3e1d4ce8a52b8f75a4b31ddd0f90aa44caf95990e44728cc86d278b7a59230';
const C51_V12_BINDING_SHA = 'fd607ef04143954a57a0414b78f4467608fb6c7bb84db2e746d2a0945165b9ef';
const C51_V12_RUNNER_SHA = 'd4178b693f4f476e6abaf4c770d381bf9d4f3be03391c9f7d7c26ffd2b1f2569';
const C51_V12_SOURCE1 = '2026_10_02_000033_allow_usoc_course_change_execution.sql';
const C51_V12_SOURCE1_SHA = '6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980';
const C51_V12_EXPECTED_BASELINE = 59;
const C51_V12_EXPECTED_AFTER = 72;

$scriptDir = __DIR__;
$root = dirname($scriptDir);
$stage = $root . '/c51-review-sif-exact-v10';
$planPath = $stage . '/sif_pending_plan.json';
$reviewPath = $scriptDir . '/sif-dev-prefix14-review-v11.json';
$reportPath = $scriptDir . '/c51-prefix14-v12-result.php';
$oncePath = $scriptDir . '/c51-prefix14-v12-apply.executed';

$report = [
    'format' => 'PRISMA_C51_SIF_DEV_PREFIX14_BOUNDED_APPLY_V12',
    'timestamp_utc' => gmdate('c'),
    'status' => 'NOT_STARTED',
    'phase' => 'INIT',
    'target_schema' => C51_V12_SCHEMA,
    'target_uuid' => C51_V12_UUID,
    'original_prefix_limit' => 14,
    'already_applied_at_review' => 1,
    'pending_in_selected_prefix_at_review' => 13,
    'pending_outside_prefix_at_review' => 77,
    'source1_reexecution_allowed' => false,
    'seed_execution_allowed' => false,
    'other_prefix_execution_allowed' => false,
    'operator_backup_attested' => true,
    'backup_restore_verified_by_script' => false,
    'mysql_e2e_pretested_by_script' => false,
    'writers_quiescence_is_operator_declaration' => true,
    'staging_reused_unmodified' => false,
    'review_verified' => false,
    'db_identity_verified' => false,
    'execution_started' => false,
    'any_partial_ddl_possible' => false,
    'ledger_before' => null,
    'ledger_after_observed' => null,
    'confirmed_new_ledger_entries' => null,
    'remaining_selected_after' => null,
    'remaining_unselected_after' => null,
    'errors' => [],
];

function c51v12Require(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function c51v12Sha(string $path, string $sha): void {
    c51v12Require(is_file($path) && !is_link($path)
       && hash_equals($sha, (string) hash_file('sha256', $path)),
       'C51_V12_PRIVATE_FILE_SHA_MISMATCH');
}
function c51v12Json(string $path, string $sha): array {
    c51v12Sha($path, $sha);
    $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    c51v12Require(is_array($decoded), 'C51_V12_INVALID_PRIVATE_JSON');
    return $decoded;
}
function c51v12SaveReport(string $path, array $report): void {
    if (is_file($path) || is_link($path)) return;
    $body = "<?php http_response_code(404); exit; ?>\n"
        . json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $h = @fopen($path, 'x');
    if ($h === false) return;
    try { if (fwrite($h, $body) !== strlen($body)) throw new RuntimeException('PRIVATE_REPORT_WRITE_FAILED'); }
    finally { fclose($h); }
}
function c51v12ReviewGuard(array $review): void {
    $files = $review['files'] ?? null;
    $binding = $review['review_binding'] ?? null;
    c51v12Require(is_array($files) && array_is_list($files) && count($files) === 14
        && is_array($binding)
        && ($review['format'] ?? null) === 'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1'
        && ($review['selected_count'] ?? null) === 14
        && ($review['remaining_selected_count'] ?? null) === 13
        && ($review['remaining_unselected_count'] ?? null) === 77
        && ($review['read_only'] ?? null) === true
        && ($review['sql_writes_performed'] ?? null) === false
        && ($review['application_allowed'] ?? null) === false
        && ($review['review_binding_sha256'] ?? null) === C51_V12_BINDING_SHA
        && hash_equals(C51_V12_BINDING_SHA,
             hash('sha256', json_encode($binding, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)))
        && ($binding['target'] ?? null) === ['schema' => C51_V12_SCHEMA, 'server_uuid' => C51_V12_UUID]
        && ($binding['limit'] ?? null) === 14
        && ($binding['reviewed_plan_file_sha256'] ?? null) === C51_V12_PLAN_SHA
        && ($binding['implementation_sha256']['MigrationRunner.php'] ?? null) === C51_V12_RUNNER_SHA
        && ($binding['selected_files'][C51_V12_SOURCE1] ?? null) === C51_V12_SOURCE1_SHA
        && count($binding['selected_files'] ?? []) === 14
        && ($files[0]['migration_file'] ?? null) === C51_V12_SOURCE1
        && ($files[0]['already_registered'] ?? null) === true
        && ($files[0]['canonical_sha256'] ?? null) === C51_V12_SOURCE1_SHA
        && ($files[0]['prepared_sql_sha256'] ?? null) === hash('sha256', 'DO 0')
        && count(array_filter(array_slice($files, 1), static fn($f) =>
             is_array($f) && ($f['already_registered'] ?? null) === false)) === 13
        && array_column($files,'migration_file') === array_keys($binding['selected_files'])
        && array_key_exists('trigger_transition_authorization', $binding)
        && $binding['trigger_transition_authorization'] === null
        && array_key_exists('check_transition_authorization', $binding)
        && $binding['check_transition_authorization'] === null,
        'C51_V12_REVIEW_NOT_THE_APPROVED_ORIGINAL_PREFIX14');
}
function c51v12Error(Throwable $e): array {
    $msg = $e->getMessage();
    return [
        'code' => preg_match('/^[A-Z][A-Z0-9_]{2,110}$/D', $msg) === 1
            ? $msg : 'C51_V12_CANONICAL_MIGRATION_STOPPED_REVIEW_REQUIRED',
        'message_fingerprint' => substr(hash('sha256', $msg), 0, 16),
        'exception_class' => get_class($e),
    ];
}

$db = null;
$locked = false;
try {
    $report['phase'] = 'EXCLUSIVE_ONE_SHOT';
    $marker = @fopen($oncePath, 'x');
    c51v12Require($marker !== false, 'C51_V12_ALREADY_ATTEMPTED_DO_NOT_DELETE_MARKER');
    fclose($marker);
    c51v12Require(!file_exists($reportPath) && !is_link($reportPath), 'C51_V12_REPORT_ALREADY_EXISTS');
    c51v12Require(!is_link($stage) && is_dir($stage)
        && realpath($stage) !== false
        && realpath($root) !== false
        && str_starts_with(realpath($stage), realpath($root) . DIRECTORY_SEPARATOR),
        'C51_V12_PRIVATE_STAGING_NOT_PRESENT');
    c51v12Sha($planPath, C51_V12_PLAN_SHA);
    c51v12Sha($stage . '/sif/src/Database/MigrationRunner.php', C51_V12_RUNNER_SHA);
    c51v12Sha($stage . '/sif/database/migrations/' . C51_V12_SOURCE1, C51_V12_SOURCE1_SHA);
    $review = c51v12Json($reviewPath, C51_V12_REVIEW_SHA);
    c51v12ReviewGuard($review);
    // Match the source and ALL implementation files of the reviewed plan.
    foreach ($review['review_binding']['implementation_sha256'] as $name => $sha) {
        $path = $name === 'HistoricalInvoiceLegacyCoveragePreflight.php'
            ? $stage.'/sif/src/Service/'.$name
            : ($name === 'CommercialOperationRepository.php'
                ? $stage.'/sif/src/Repository/'.$name
                : ($name === 'SifException.php'
                    ? $stage.'/sif/src/Exception/'.$name
                    : ($name === 'apply-structure-migration-prefix.php'
                        ? $stage.'/sif/scripts/'.$name
                        : $stage.'/sif/src/Database/'.$name)));
        c51v12Sha($path, (string)$sha);
    }
    $report['review_verified'] = true;
    $report['staging_reused_unmodified'] = true;

    $report['phase'] = 'LOAD_EXACT_DEV_CONFIG';
    $configFile = $root . '/config/sif.php';
    c51v12Require(is_file($configFile) && !is_link($configFile), 'C51_V12_PRIVATE_CONFIG_NOT_FOUND');
    $config = require $configFile;
    $dsn = is_array($config) ? (string)($config['db']['dsn'] ?? '') : '';
    c51v12Require(is_array($config) && ($config['env'] ?? null) === 'development'
        && preg_match('/(?:^|;)\s*dbname\s*=\s*sif_dev(?:;|$)/iD', $dsn) === 1,
        'C51_V12_ONLY_SIF_DEV_CONFIGURATION_ALLOWED');
    require $stage . '/sif/src/autoload.php';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $identity = $db->query('SELECT DATABASE() AS db, @@server_uuid AS uuid, VERSION() AS version')
        ->fetch(PDO::FETCH_ASSOC);
    c51v12Require(is_array($identity)
        && ($identity['db'] ?? null) === C51_V12_SCHEMA
        && strtolower((string)($identity['uuid'] ?? '')) === C51_V12_UUID
        && ($identity['version'] ?? null) === '8.0.40',
        'C51_V12_TARGET_MYSQL_SCHEMA_OR_UUID_DIFFERS');
    $report['db_identity_verified'] = true;
    $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
    $db->exec("SET SESSION time_zone='+00:00'");
    $runner = new \Prisma\Sif\Database\MigrationRunner($stage . '/sif/database');

    $report['phase'] = 'RECHECK_REVIEW_AND_LEDGER_PRE_WRITE';
    $fresh = $runner->planStructurePrefix($db, $planPath, C51_V12_PLAN_SHA,
        C51_V12_SCHEMA, C51_V12_UUID, 14);
    c51v12ReviewGuard($fresh);
    c51v12Require($fresh === $review,
        'C51_V12_TARGET_STATE_CHANGED_SINCE_REVIEW_V11');
    $beforeRows = $db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    c51v12Require(is_array($beforeRows) && count($beforeRows) === C51_V12_EXPECTED_BASELINE
        && ($beforeRows[C51_V12_SOURCE1] ?? null) === C51_V12_SOURCE1_SHA,
        'C51_V12_LEDGER_NOT_EXACT_59_REGISTERED');
    $report['ledger_before'] = count($beforeRows);

    $report['phase'] = 'EXECUTING_CANONICAL_ORIGINAL_PREFIX14';
    $report['execution_started'] = true;
    $report['any_partial_ddl_possible'] = true; // MySQL DDL cannot be rolled back as a whole lot.
    $result = $runner->migrateStructurePrefix($db, $planPath, C51_V12_PLAN_SHA,
        C51_V12_SCHEMA, C51_V12_UUID, 14, $review,
        'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX', true);
    $report['phase'] = 'VERIFY_CANONICAL_POSTFLIGHT';
    $after = $runner->planStructurePrefix($db, $planPath, C51_V12_PLAN_SHA,
        C51_V12_SCHEMA, C51_V12_UUID, 14);
    $rowsAfter = $db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    c51v12Require(is_array($rowsAfter) && count($rowsAfter) === C51_V12_EXPECTED_AFTER
        && ($after['remaining_selected_count'] ?? null) === 0
        && ($after['remaining_unselected_count'] ?? null) === 77
        && ($result['remaining_selected_count'] ?? null) === 0,
        'C51_V12_POSTFLIGHT_PREFIX14_NOT_FULLY_REGISTERED');
    $newNames = array_values(array_diff(array_keys($rowsAfter), array_keys($beforeRows)));
    $expectedNames = array_slice(array_keys($review['review_binding']['selected_files']), 1);
    $sortedNew = $newNames; $sortedExpected = $expectedNames;
    sort($sortedNew, SORT_STRING); sort($sortedExpected, SORT_STRING);
    c51v12Require(count($newNames) === 13 && $sortedNew === $sortedExpected,
        'C51_V12_NEW_LEDGER_ROWS_NOT_ORIGINAL13_SET');
    foreach ($expectedNames as $name) c51v12Require(
        ($rowsAfter[$name] ?? null) === $review['review_binding']['selected_files'][$name],
        'C51_V12_POSTFLIGHT_CANONICAL_MIGRATION_HASH_MISMATCH');
    $report['ledger_after_observed'] = count($rowsAfter);
    $report['confirmed_new_ledger_entries'] = $expectedNames;
    $report['remaining_selected_after'] = 0;
    $report['remaining_unselected_after'] = 77;
    $report['status'] = 'APPLIED_AND_VERIFIED_ORIGINAL_PREFIX14_ALL_13_NEW';
    $report['phase'] = 'COMPLETE';
    $report['any_partial_ddl_possible'] = false;
} catch (Throwable $e) {
    $report['status'] = 'BLOCKED_OR_PARTIAL_REQUIRES_REVIEW_NO_AUTOMATIC_RETRY';
    $report['errors'][] = c51v12Error($e);
    if ($db instanceof PDO && $report['db_identity_verified']) {
        try {
            $rows = $db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn();
            if (is_numeric($rows)) $report['ledger_after_observed'] = (int) $rows;
        } catch (Throwable $ignored) {}
    }
} finally {
    c51v12SaveReport($reportPath, $report);
}
