'use strict';

// UC-008/081: pure/read-only PAY packaging gate for code already on this
// candidate branch. Does not deploy, rewrite the shared manifest, or enable
// a proposed durable ledger. --require-ready is a release-only blocking mode.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const required = Object.freeze([
    'src/Http/IncidentDurableRequestGuard.php',
    'src/Service/IncidentCommandPreparation.php',
    'src/Service/IncidentOperationRecovery.php',
]);
const repoSif = path.resolve(__dirname, '..');
const manifestPath = path.join(repoSif, 'config/pay-domain-deployment.json');

function inspect(manifest, fileExists) {
    if (!manifest || typeof manifest !== 'object' || Array.isArray(manifest)
        || !Array.isArray(manifest.sifFiles)
        || !manifest.sifFiles.every(item => typeof item === 'string')) {
        throw new TypeError('Invalid PAY SIF deployment manifest');
    }
    const missing = [];
    const duplicates = [];
    const sourceAbsent = [];
    for (const entry of required) {
        const count = manifest.sifFiles.filter(item => item === entry).length;
        if (count === 0) missing.push(entry);
        if (count > 1) duplicates.push(entry);
        if (!fileExists(path.join(repoSif, entry))) sourceAbsent.push(entry);
    }
    return {
        ok: true,             // Valid preflight result, NOT release approval.
        release_authorized: false,
        manifest_ready: missing.length === 0 && duplicates.length === 0 && sourceAbsent.length === 0,
        missing,
        duplicates,
        source_absent: sourceAbsent,
        checked_entries: required.length,
    };
}

let checks = 0;
const check = (condition, message) => { assert.ok(condition, message); checks++; };
const all = [...required, 'src/Service/IncidentLifecycleService.php'];
const exists = () => true;
check(inspect({sifFiles: all}, exists).manifest_ready, 'All required runtime sources declared');
check(inspect({sifFiles: ['src/Service/IncidentLifecycleService.php']}, exists).missing.length === 3,
    'Absent experimental runtime sources cause release blocker');
check(inspect({sifFiles: [...all, required[0]]}, exists).duplicates.length === 1,
    'Duplicate path is a release blocker');
check(inspect({sifFiles: all}, p => !p.endsWith('IncidentOperationRecovery.php'))
    .source_absent.includes(required[2]), 'Missing source is not fixed by manifest alone');
check(!inspect({sifFiles: all}, exists).release_authorized,
    'Even a complete package is not an approval to activate the experimental ledger');
try { inspect({sifFiles: [42]}, exists); throw Error('Malformed manifest accepted'); }
catch (error) { check(error instanceof TypeError, 'Malformed manifest rejected'); }

let result;
try {
    result = inspect(JSON.parse(fs.readFileSync(manifestPath, 'utf8')), fs.existsSync);
} catch (error) {
    console.error('PAY SIF manifest could not be verified; release blocked');
    process.exitCode = 2;
}
if (result) console.log(JSON.stringify({
    ...result,
    scope: 'uc008-uc081-pay-runtime-manifest',
    static_fixture_checks_passed: checks,
    production_runtime_verified: false,
    mysql_verified: false,
}));
if (process.argv.includes('--require-ready') && (!result || !result.manifest_ready)) {
    process.exitCode = 2;
}
