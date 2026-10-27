#!/usr/bin/env node
'use strict';

// Offline, fail-closed UC-016 release gate for a complete, clean Git checkout.
// Does not deploy, run migrations, use external services or enable any flag.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const git = process.env.GIT_BINARY || 'git';
const node = process.execPath;
const failures = [];
let checks = 0;
const timeout = 120000;

function run(command, args, label, options = {}) {
    ++checks;
    const result = spawnSync(command, args, {
        cwd:root, encoding:'utf8', windowsHide:true, timeout,
        maxBuffer:4 * 1024 * 1024, ...options,
    });
    if (result.error || result.status !== 0) {
        const why = result.error ? result.error.message : `exit=${result.status}, signal=${result.signal || 'none'}`;
        failures.push(`${label}: ${why}`);
        console.error(`[FAIL] ${label}: ${why}`);
        const detail = String(result.stderr || result.stdout || '').trim().slice(-1200);
        if (detail) console.error(detail);
    } else {
        console.log(`[PASS] ${label}`);
    }
    return result;
}
function requireCondition(value, label) {
    ++checks;
    if (!value) {
        failures.push(label);
        console.error(`[FAIL] ${label}`);
    } else console.log(`[PASS] ${label}`);
}
function readJson(file) {
    try { return JSON.parse(fs.readFileSync(file, 'utf8')); }
    catch (error) { failures.push(`Invalid or missing ${path.basename(file)}: ${error.message}`); return null; }
}
function fatal(message) {
    console.error('UC-016 NO-GO: ' + message);
    process.exitCode = 1;
}

const nodeMajor = Number(process.versions.node.split('.')[0]);
requireCondition(nodeMajor >= 22, 'Node 22+ is installed');
const shaResult = run(git, ['rev-parse','--verify','HEAD'], 'Git HEAD available');
const sha = shaResult.status === 0 ? shaResult.stdout.trim() : null;
requireCondition(typeof sha === 'string' && /^[a-f0-9]{40}$/.test(sha), 'Git revision is canonical');
const status = run(git, ['status','--porcelain'], 'Git working tree inspected');
requireCondition(status.status === 0 && status.stdout.trim() === '', 'Checkout has no modified/untracked files');
const phpResult = run(php, ['-r', 'if (PHP_VERSION_ID < 80400 || !extension_loaded("PDO")) exit(1);'], 'PHP 8.4+ with PDO');
if (failures.length) {
    fatal('Preflight failed; no tests, release builder or package were executed.');
} else {
    const phpLint = [
        'sif/src/Service/GroupConfirmedReceiptFundAttributionService.php',
        'sif/src/Service/GroupPaymentAllocationPlanner.php',
        'sif/src/Service/GroupPaymentAllocationPayloadAdapter.php',
        'sif/src/Service/SharedReceiptLegacyLedgerPolicy.php',
        'sif/src/Service/SharedReceiptLegacyProjectionService.php',
        'sif/src/Service/RedsysGroupPaymentIntentService.php',
        'sif/src/Service/RedsysPackPaymentIntentService.php',
        'sif/src/Service/Uc130LegacyCheckoutOwnershipGuard.php',
        'sif/src/Service/SharedPaymentFractionIngressBoundary.php',
        'sif/src/Service/GroupBillingConfirmationPolicy.php',
        'sif/src/Service/PackBillingConfirmationPolicy.php',
        'sif/src/Service/SharedSingleRecipientWorkerBoundary.php',
        'sif/src/Service/RedsysGroupInvoiceService.php',
        'sif/src/Service/SharedReceiptWorkerBridge.php',
        'sif/src/Repository/Uc091FrozenGroupQuoteReader.php',
        'sif/src/Service/Uc091FrozenGroupQuoteContract.php',
        'sif/src/Service/Uc091FrozenGroupSnapshotEnricher.php',
        'sif/src/Service/Uc091GroupCommercialPreflight.php',
        'sif/src/Service/Uc091GroupInvoicePayloadVerifier.php',
        'sif/src/Service/Uc091GroupLockedPreIntentBoundary.php',
    ];
    const phpTests = [
        'sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php',
        'sif/tests/run-uc016-grup-postcommit-ledger-no-db.php',
        'sif/tests/run-uc016-group-fiscal-source-id-no-db.php',
        'sif/tests/run-uc016-group-attribution-exact-money-no-db.php',
        'sif/tests/run-uc016-shared-projection-caller-no-db.php',
        'sif/tests/run-uc016-group-ownership-and-fraction-gates-no-db.php',
        'sif/tests/run-uc016-nested-recipient-map-ingress-no-db.php',
        'sif/tests/run-uc088-group-consent-boundary-no-db.php',
        'sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php',
        'sif/tests/run-uc088-fraction-ingress-no-db.php',
        'sif/tests/run-uc091-frozen-group-quote-pure.php',
        'sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php',
        'sif/tests/run-uc091-snapshot-enricher-pure.php',
        'sif/tests/run-uc091-enricher-to-payload-pure.php',
        'sif/tests/run-uc091-web-sif-quote-interoperability-pure.php',
        'sif/tests/run-uc091-commercial-preflight-fake-pdo.php',
        'sif/tests/run-uc091-built-payload-guard-pure.php',
        'sif/tests/run-uc091-locked-pre-intent-boundary-pure.php',
        'sif/tests/run-uc016-paid-before-presence-no-db.php',
    ];
    const jsTests = [
        'sif/tests/run-uc016-release-private-dependency-parity-no-db.cjs',
        'web/tests/pay_domain_release_safety_test.cjs',
        'sif/tests/uc091_group_intent_wiring_contract.cjs',
    ];
    for (const file of [...phpLint, ...phpTests]) run(php, ['-l', file], `PHP lint ${file}`);
    for (const file of jsTests) run(node, ['--check', file], `Node syntax ${file}`);
    if (failures.length) {
        fatal('Syntax gate failed. Skipping execution and builder.');
    } else {
        for (const file of phpTests) run(php, [file], `PHP test ${file}`);
        for (const file of jsTests) run(node, [file], `Node test ${file}`);
        // This unified source/WEB/academic gate is independent of MySQL/TPV.
        // Never package PAY unless GET→POST academic consent, UC091 SIF and
        // the exact helper methods all pass in the same checked-out HEAD.
        if (failures.length === 0) {
            run(node, ['scripts/uc118-uc091-native-gate.cjs'],
                'UC016 WEB academic / UC118 / UC091 native integration gate',
                {timeout:600000, maxBuffer:16 * 1024 * 1024});
        }
        if (failures.length) {
            fatal('Offline regressions failed. No release bundle generated.');
        } else {
            const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc016-predeploy-'));
            const output = path.join(temp, 'overlay');
            try {
                run(node, ['sif/scripts/build-pay-dev-overlay.cjs', output, '--require-complete'],
                    'Strict PAY overlay and native PHP inspectors', {
                        env:{...process.env, PHP_BINARY:php}, timeout:180000,
                    });
                if (failures.length === 0) {
                    const manifest = readJson(path.join(output, 'manifest.json'));
                    const dep = readJson(path.join(output, 'dependency-report.json'));
                    const core = readJson(path.join(output, 'sif-code-report.json'));
                    requireCondition(manifest?.codeDependenciesComplete === true,
                        'PAY manifest confirms complete code dependencies');
                    requireCondition(manifest?.sourceCommit === sha,
                        'PAY bundle references exact Git HEAD');
                    requireCondition(manifest?.sourceWorkingTreeModified === false,
                        'PAY bundle source remained clean');
                    requireCondition(manifest?.readyToActivate === false,
                        'PAY bundle does not activate the environment');
                    requireCondition(Array.isArray(manifest?.missingRuntimeDependencies)
                        && manifest.missingRuntimeDependencies.length === 0,
                        'No private PAY runtime dependency is missing');
                    requireCondition(dep?.code_dependencies_complete === true,
                        'WEB/PAY PHP dependency inspector succeeded');
                    requireCondition(core?.code_dependencies_complete === true,
                        'SIF PHP dependency inspector succeeded');
                }
            } finally {
                fs.rmSync(temp, {recursive:true,force:true});
                console.log('Temporary PAY package deleted; no FTP/deployment performed.');
            }
        }
    }
}
if (failures.length) {
    console.error(`UC-016 NO-GO (${failures.length} failed checks, ${checks} examined) on ${sha ?? 'UNKNOWN'}`);
    process.exitCode = 1;
} else {
    console.log(`UC-016 OFFLINE PREDEPLOY GATE PASS (${checks} checks) at ${sha}.`);
    console.log('NO claim of MySQL/Redsys/SMTP/AEAT/hosting E2E; no deployment, DDL, flags or payment.');
}
