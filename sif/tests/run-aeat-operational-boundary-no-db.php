<?php

declare(strict_types=1);

/**
 * Source-level AEAT boundary regression. No database, transport or PHP shell.
 * The worker and preflight use the dedicated fiscal inspector in DEV TEST.
 * The historic migration ledger remains required separately in PRE/PROD.
 */
$root = dirname(__DIR__);
$inspector = file_get_contents($root . '/src/Database/AeatOperationalReadinessInspector.php');
$worker = file_get_contents($root . '/scripts/run-aeat-worker.php');
$preflight = file_get_contents($root . '/scripts/preflight-aeat-worker.php');
$manifest = json_decode((string) file_get_contents($root . '/config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR);
if (!is_string($inspector) || !is_string($worker) || !is_string($preflight)
    || !is_array($manifest)) {
    throw new RuntimeException('AEAT_SOURCE_UNAVAILABLE');
}
$checks = [
    'no_history_ledger_dependency' =>
        !str_contains($inspector, 'sif_schema_migration')
        && !str_contains($inspector, 'sif_seed_migration')
        && !str_contains($inspector, 'EXPECTED_PENDING_')
        && !str_contains($inspector, 'Uc010MigrationSafetyGuard'),
    'required_fiscal_schema_checks' =>
        str_contains($inspector, 'assertReadOnlyRuntimeContract($db)')
        && str_contains($inspector, 'assertFiscalForeignKeys($db)')
        && str_contains($inspector, 'AEAT_RUNTIME_FISCAL_COLUMN_TYPE_MISMATCH')
        && str_contains($inspector, 'AEAT_RUNTIME_REQUIRED_UNIQUE_INDEX_MISSING'),
    'full_global_chain_snapshot' =>
        str_contains($inspector, 'new FiscalAuditChainVerifier()')
        && str_contains($inspector, 'REPEATABLE READ, READ ONLY')
        && str_contains($inspector, 'AEAT_RUNTIME_GLOBAL_CHAIN_NOT_VERIFIED'),
    'runtime_rejects_wrong_environment_database' =>
        str_contains($inspector, "'development' => 'sif_dev'")
        && str_contains($inspector, "'production' => 'factures'"),
    'worker_uses_operational_gate_before_serial_dispatch' =>
        strpos($worker, 'new AeatOperationalReadinessInspector()') !== false
        && strpos($worker, 'new AeatOperationalReadinessInspector()') <
            strpos($worker, 'new SerialWorker(')
        && str_contains($worker, "SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED"),
    'preflight_uses_same_operational_gate' =>
        strpos($preflight, 'new AeatOperationalReadinessInspector()') !== false
        && strpos($preflight, 'new AeatOperationalReadinessInspector()') <
            strpos($preflight, 'new FiscalQueueMetricsRepository()'),
    'preprod_production_historic_gate_retained' =>
        str_contains($worker, "['preproduction', 'production']")
        && str_contains($worker, 'new MigrationRunner(')
        && str_contains($preflight, "['preproduction', 'production']")
        && str_contains($preflight, 'new MigrationRunner('),
    'preflight_does_not_claim_ledger_audited_in_dev' =>
        str_contains($preflight, "'migration_audit_checked' => false")
        && str_contains($preflight, 'NOT_EVALUATED_FOR_AEAT_TEST')
        && str_contains($preflight, 'aeat_operational_ready'),
    'no_old_drift_flag' =>
        !str_contains($worker, 'AeatDevTestKnownDriftGate')
        && !str_contains($preflight, 'AeatDevTestKnownDriftGate')
        && !str_contains($inspector, 'KNOWN_DRIFT'),
    'deploy_manifest_uses_new_inspector' =>
        in_array('src/Database/AeatOperationalReadinessInspector.php',
            $manifest['sifFiles'] ?? [], true)
        && !in_array('src/Database/AeatDevTestKnownDriftGate.php',
            $manifest['sifFiles'] ?? [], true),
];
foreach ($checks as $name => $passed) {
    if ($passed !== true) throw new RuntimeException('FAIL: ' . $name);
}
echo count($checks) . " AEAT operational boundary checks PASS, 0 FAIL; NO DB / NO SOAP\n";
