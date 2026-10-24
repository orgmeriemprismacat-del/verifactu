#!/usr/bin/env node
'use strict';

// UC-054 release boundary: no database, SOAP, keys, or deployment.
// This preflight does not edit the manifest; the release-owning front must
// reconcile it additively against current main before enabling a PAY build.
const fs = require('node:fs');
const path = require('node:path');

const REQUIRED = 'src/Service/AeatQueueOperationalAlerts.php';

function inspect(manifest) {
    if (!manifest || typeof manifest !== 'object' || Array.isArray(manifest)
        || !Array.isArray(manifest.sifFiles)
        || manifest.sifFiles.some(p => typeof p !== 'string' || p === '')) {
        return {ok: false, code: 'UC054_INVALID_RELEASE_MANIFEST'};
    }
    if (new Set(manifest.sifFiles).size !== manifest.sifFiles.length) {
        return {ok: false, code: 'UC054_DUPLICATE_RELEASE_ENTRY'};
    }
    if (!manifest.sifFiles.includes(REQUIRED)) {
        return {ok: false, code: 'UC054_RELEASE_MANIFEST_MISSING_RUNTIME', missing: REQUIRED};
    }
    return {ok: true, code: 'UC054_RELEASE_RUNTIME_DECLARED'};
}

if (process.argv.includes('--self-test')) {
    const cases = [
        ['missing', {sifFiles: ['src/Repository/FiscalQueueMetricsRepository.php']}, false, 'UC054_RELEASE_MANIFEST_MISSING_RUNTIME'],
        ['declared', {sifFiles: ['src/Repository/FiscalQueueMetricsRepository.php', REQUIRED]}, true, 'UC054_RELEASE_RUNTIME_DECLARED'],
        ['duplicate', {sifFiles: [REQUIRED, REQUIRED]}, false, 'UC054_DUPLICATE_RELEASE_ENTRY'],
        ['wrong-prefix', {sifFiles: ['sif/' + REQUIRED]}, false, 'UC054_RELEASE_MANIFEST_MISSING_RUNTIME'],
        ['invalid', {sifFiles: null}, false, 'UC054_INVALID_RELEASE_MANIFEST'],
    ];
    let failed = 0;
    for (const [name, input, ok, code] of cases) {
        const result = inspect(input);
        if (result.ok !== ok || result.code !== code) {
            console.error('[FAIL] UC054 release manifest fixture ' + name);
            failed++;
        } else {
            console.log('[PASS] UC054 release manifest fixture ' + name);
        }
    }
    process.exitCode = failed ? 1 : 0;
} else if (process.argv.includes('--check-current')) {
    const root = path.resolve(__dirname, '..');
    const file = path.join(root, 'config', 'pay-domain-deployment.json');
    let result;
    try {
        result = inspect(JSON.parse(fs.readFileSync(file, 'utf8')));
    } catch (_) {
        result = {ok: false, code: 'UC054_RELEASE_MANIFEST_UNREADABLE'};
    }
    console.log(JSON.stringify(result));
    process.exitCode = result.ok ? 0 : 1;
} else {
    console.error('Use --self-test or --check-current; this script is read-only.');
    process.exitCode = 2;
}
