'use strict';
// Prevent UC-020c stand-alone scripts with fake production classes from being
// required by sif/tests/run-tests.php in the global PHP Unit process.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const listing = fs.readdirSync(path.join(root, 'sif/tests/Unit'));
const workflow = read('.github/workflows/uc020c-temporal-offline.yml');
const mainRunner = read('sif/tests/run-tests.php');
const guide = read('sif/tests/Offline/README.md');

let count = 0;
const ok = (value, label) => { assert.ok(value, label); count++; };
ok(mainRunner.includes("'/Unit/*Test.php'"), 'main runner includes Unit tests');
ok(!mainRunner.includes("'/Offline/*Test.php'"), 'main runner does not include standalone Offline');
ok(!listing.some(name => /^Uc020c.*Test\.php$/.test(name)),
   'no UC-020c standalone executable scripts leak into Unit autoload');

const names = [
    'IntentSnapshotOffline', 'ManualInvoiceOverrideOffline',
    'RedsysInvoiceOverrideOffline', 'TemporalFiscalSplitOffline',
    'TemporalInstallmentOffline', 'TemporalOverrideGuardOffline',
    'TemporalManualAmountOffline',
    'TemporalInvoiceSnapshotGuardOffline',
    'PercentDecisionOffline',
    'PercentageParityPropertyOffline',
    'SequentialFiscalProjectionOffline',
    'StackedSnapshotParityOffline',
    'StackedFixedAndAmountParityOffline',
    'StackedSnapshotReaderOffline',
    'StackedFiscalGuardOffline',
    'StackedRepositoryRoutingOffline',
    'TemporalReaderOffline', 'TemporalSnapshotWiring'
];
for (const name of names) {
    const file = 'sif/tests/Offline/Uc020c' + name + 'Test.php';
    ok(fs.existsSync(path.join(root, file)), 'runner exists: ' + name);
    ok(workflow.includes('run: php ' + file), 'runner invoked in its own process: ' + name);
}
ok(guide.includes('Unit/*Test.php'), 'isolated fixture rationale is documented');
ok(guide.includes('un procés PHP nou'), 'one PHP process per stand-alone test documented');
console.log('UC-020c offline runner isolation: ' + count + ' PASS (source/filesystem only)');
