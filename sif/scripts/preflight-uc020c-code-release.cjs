'use strict';
// UC-020c offline-only preflight. No network, SQL, AEAT, SMTP, FTP or flags.
// Run in a clean checkout: node sif/scripts/preflight-uc020c-code-release.cjs
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');

const php = process.env.PHP_BINARY || 'php';
const suites = [
    ['WEB pure commercial rule', php, ['web/tests/uc020c_temporal_promotion_proof_test.php']],
    ['WEB mysqli selection simulation', php, ['-n', 'web/tests/uc020c_temporal_mysqli_simulated_test.php']],
    ['WEB ACUM condition and stacked fail-closed gate', php, ['-n', 'web/tests/uc020c_accumulation_flag_offline.php']],
    ['ACUM=1 sequential net vs ACUM=0 original base', php, ['web/tests/uc020c_sequential_quote_offline_test.php']],
    ['UC020d validated coupon to temporal stacked quote and SIF proof', php, ['web/tests/uc020c_claimed_quote_bridge_offline_test.php']],
    ['CAS-to-enrollment-to-dual-proof ticket ordering and failure propagation', php, ['-n', 'web/tests/uc020c_claim_ticket_transaction_offline_test.php']],
    ['Reject legacy claimUnique without UC020d fingerprint-CAS owner', php, ['-n', 'web/tests/uc020c_legacy_claim_owner_refusal_offline_test.php']],
    ['Owner pre-IDPAG ACUM1 plan pure contract', php, ['-n', 'web/tests/uc020c_stacked_checkout_plan_pure_test.php']],
    ['Sequential quote to SIF negative lines and installments', php, ['sif/tests/Offline/Uc020cSequentialFiscalProjectionOfflineTest.php']],
    ['WEB dual snapshot writer with fake mysqli', php, ['-n', 'web/tests/uc020c_stacked_writer_mysqli_offline_test.php']],
    ['WEB and SIF composite checksum parity', php, ['sif/tests/Offline/Uc020cStackedSnapshotParityOfflineTest.php']],
    ['Fixed-amount and fixed-price WEB-to-SIF stacked parity', php, ['sif/tests/Offline/Uc020cStackedFixedAndAmountParityOfflineTest.php']],
    ['Strict stacked PDO reader and absence vs SQL failure', php, ['sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php']],
    ['Actual SIF repository routing of verified dual WEB rows', php, ['sif/tests/Offline/Uc020cStackedRepositoryRoutingOfflineTest.php']],
    ['Final fiscal stacked-components gate (flag off/on)', php, ['sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php']],
    ['Percentage parity 14343 cases WEB-to-SIF', php, ['sif/tests/Offline/Uc020cPercentageParityPropertyOfflineTest.php']],
    ['Approved percentage WEB-to-SIF', php, ['sif/tests/Offline/Uc020cPercentDecisionOfflineTest.php']],
    ['PAY/SIF signed intent', php, ['sif/tests/Offline/Uc020cIntentSnapshotOfflineTest.php']],
    ['Manual invoice service with fake issuer', php, ['sif/tests/Offline/Uc020cManualInvoiceOverrideOfflineTest.php']],
    ['Redsys invoice service with fake issuer', php, ['sif/tests/Offline/Uc020cRedsysInvoiceOverrideOfflineTest.php']],
    ['Fiscal negative lines', php, ['sif/tests/Offline/Uc020cTemporalFiscalSplitOfflineTest.php']],
    ['Fiscal installment allocations', php, ['sif/tests/Offline/Uc020cTemporalInstallmentOfflineTest.php']],
    ['Manual amount exact cents', php, ['sif/tests/Offline/Uc020cTemporalManualAmountOfflineTest.php']],
    ['No frozen discount override', php, ['sif/tests/Offline/Uc020cTemporalOverrideGuardOfflineTest.php']],
    ['Final fiscal builder frozen snapshot guard', php, ['sif/tests/Offline/Uc020cTemporalInvoiceSnapshotGuardOfflineTest.php']],
    ['Strict PDO reader', php, ['sif/tests/Offline/Uc020cTemporalReaderOfflineTest.php']],
    ['WEB-to-SIF PDO+invoice builder', php, ['sif/tests/Offline/Uc020cTemporalSnapshotWiringTest.php']],
    ['WEB enrollment transaction source contract', process.execPath, ['web/tests/uc020c_enrollment_contract_test.cjs']],
    ['Type 15 pending-owner safe boundary', process.execPath, ['web/tests/uc020c_type15_pending_boundary_test.cjs']],
    ['Fiscal override source wiring', process.execPath, ['web/tests/uc020c_fiscal_override_wiring_test.cjs']],
    ['Write-once SQL source contract', process.execPath, ['web/tests/uc020c_immutability_sql_contract_test.cjs']],
    ['SIF runner test isolation', process.execPath, ['web/tests/uc020c_offline_runner_isolation_test.cjs']],
    ['Redsys intent-to-invoice source wiring', process.execPath, ['web/tests/uc020c_redsys_intent_wiring_test.cjs']],
    ['FTP release manifest completeness', process.execPath, ['web/tests/uc020c_release_manifest_contract_test.cjs']],
    ['Frozen snapshot schema and reader contract', process.execPath, ['web/tests/uc020c_temporal_schema_contract_test.cjs']],
    ['New append-only dual WEB/SIF source and gate invariants', process.execPath, ['web/tests/uc020c_stacked_source_contract_test.cjs']],
    ['Actual SIF stacked routing source contract', process.execPath, ['web/tests/uc020c_stacked_fiscal_route_contract_test.cjs']],
    ['DEV flags independent and OFF', process.execPath, ['web/tests/uc020c_dev_gate_defaults_contract_test.cjs']],
];

const env = {};
for (const key of ['PATH','SYSTEMROOT','SystemRoot','WINDIR','COMSPEC','PATHEXT',
    'HOME','TMPDIR','TEMP','TMP','TZ','LANG','LC_ALL']) {
    if (process.env[key] !== undefined) env[key] = process.env[key];
}
// SIF, WEB, Redsys, AEAT, DB credentials and real environment selectors are
// deliberately excluded. The tests themselves use synthetic values and spies.
env.SIF_ENV = 'development';

const results = [];
// A duplicated executable with a different label must not inflate the PASS
// count or obscure missing coverage in the UC020c release preflight.
const seenCommands = new Set();
for (const [label, binary, args] of suites) {
    const signature = JSON.stringify([binary, args]);
    if (seenCommands.has(signature)) {
        results.push({label, status: 'FAIL', reason: 'DUPLICATE_OFFLINE_EXECUTOR'});
        continue;
    }
    seenCommands.add(signature);
    const file = path.join(root, args[args.length - 1]);
    if (!fs.existsSync(file)) {
        results.push({label, status: 'FAIL', reason: 'TEST_SOURCE_MISSING'});
        continue;
    }
    const run = spawnSync(binary, args, {
        cwd: root, env, encoding: 'utf8',
        timeout: 25000, maxBuffer: 1024 * 1024, windowsHide: true,
    });
    const status = run.error || run.status !== 0 ? 'FAIL' : 'PASS';
    results.push({
        label, status,
        detail: status === 'PASS' ? (run.stdout || '').trim().slice(-350) :
            ((run.stderr || '') + '\n' + (run.stdout || '') +
              '\n' + (run.error?.message || '')).trim().slice(-1000),
    });
}
const failures = results.filter(x => x.status !== 'PASS');
console.log(JSON.stringify({
    use: 'UC020C_OFFLINE_CODE_PREFLIGHT',
    result: failures.length === 0 ? 'PASS' : 'FAIL',
    passed: results.length - failures.length,
    total: results.length,
    results,
    noNetworkOrDatabase: true,
    readyToDeploy: false
}, null, 2));
process.exit(failures.length ? 1 : 0);
