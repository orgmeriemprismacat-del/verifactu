'use strict';
/** Inspect a native --require-complete output; never execute packaged handlers. */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const output = process.argv[2] && fs.realpathSync(process.argv[2]);
assert.ok(output && output.startsWith('/workspace/work/'), 'Pass the explicit local native package output');
const read = relative => JSON.parse(fs.readFileSync(path.join(output, relative), 'utf8'));
const manifest = read('manifest.json');
const web = read('dependency-report.json');
const sif = read('sif-code-report.json');
assert.equal(manifest.readyToActivate, false);
assert.equal(manifest.codeDependenciesComplete, true);
assert.deepEqual(manifest.missingRuntimeDependencies, []);
assert.equal(web.code_dependencies_complete, true);
assert.equal(web.ready_to_activate, false);
assert.equal(web.production_authorized, false);
assert.deepEqual(web.missing_required_files, []);
assert.deepEqual(web.missing_web_ajax_files, []);
assert.deepEqual(web.syntax_errors, []);
assert.equal(web.php_include_audit.dynamic_includes_pending, 0);
assert.equal(web.php_include_audit.ok, true);
assert.equal(sif.code_dependencies_complete, true);
assert.equal(sif.production_authorized, false);
assert.deepEqual(sif.missing, []);
assert.deepEqual(sif.syntax_errors, []);
const destinations = new Map();
for (const file of manifest.files) {
    assert.ok(!destinations.has(file.destination), 'Duplicate destination: ' + file.destination);
    assert.ok(!path.isAbsolute(file.destination) && !file.destination.split('/').includes('..'));
    const target = fs.realpathSync(path.join(output, file.destination));
    assert.ok(target.startsWith(output + path.sep));
    assert.ok(fs.lstatSync(target).isFile());
    const bytes = fs.readFileSync(target);
    assert.equal(crypto.createHash('sha256').update(bytes).digest('hex'), file.sha256);
    const source = fs.realpathSync(path.join(root, file.source));
    assert.ok(source.startsWith(root + path.sep));
    assert.deepEqual(bytes, fs.readFileSync(source), 'Package/source drift: ' + file.source);
    assert.ok(!/(?:^|\/)(?:\.git|tests|secrets)(?:\/|$)/.test(file.destination));
    assert.ok(!/(?:runtime-secrets\.ini|parametres[-_]connexio|\.env|\.(?:pem|key|p12|pfx))$/i.test(file.source));
    if (file.source.endsWith('.sql')) {
        assert.ok(/^pay-dev\/htdocs\/database\/migrations\//.test(file.destination));
    }
    destinations.set(file.destination, file);
}
const packReturnFiles = ['inc/PayPackReturnContext.php','inc/PayPackStatusClient.php',
    'ajax/consultar_estat_pagament_pack.php','js1619773569/pay-pack-return.js','respostaPagamentPack.php'];
for (const file of packReturnFiles) {
    assert.ok(destinations.has('pay-dev/htdocs/private/checkout-release/' + file), 'Missing private PACK return: ' + file);
    assert.ok(!destinations.has('web-dev/htdocs/' + file), 'PACK return crossed into public WEB: ' + file);
}
for (const file of ['inc/GroupedPaymentAccessToken.php','inc/GroupedPaymentLegacyCompatibility.php','inc/GroupedPaymentTokenPolicy.php']) {
    assert.ok(destinations.has('pay-dev/htdocs/private/checkout-release/' + file), 'Missing declared private grouped access dependency');
    assert.ok(!destinations.has('web-dev/htdocs/' + file), 'Private grouped token helper crossed into public WEB');
}
for (const file of ['Uc130BillingConsentService.php','Uc130CheckoutLaunch.php','Uc130CourseCheckoutConsumer.php',
    'Uc130CourseCheckoutContext.php','Uc130CourseReceiptScope.php','Uc130LegacyCheckoutOwnershipGuard.php']) {
    assert.ok(destinations.has('pay-dev/htdocs/src/Service/' + file));
    assert.ok(![...destinations.keys()].some(value => value.includes('/public/') && value.endsWith('/' + file)));
}
assert.ok(destinations.has('pay-dev/htdocs/public/uc130-checkout.php'));
assert.ok(![...destinations.keys()].some(value => value.includes('schema-candidates/')));
const guide = fs.readFileSync(path.join(output, 'LLEGIU-ABANS-DE-PUJAR.md'));
assert.equal(crypto.createHash('sha256').update(guide).digest('hex'), manifest.releaseGuide.sha256);
console.log(JSON.stringify({suite:'UC130 native PAY review package', copiedFiles:manifest.files.length,
    sifPhp:sif.checked_php_files, webPhp:web.syntax_checked_php_files,
    dynamicIncludesPending:0, missingDependencies:0, sourceAndPackageHashes:'PASS',
    packReturnPrivateBoundary:'PASS', operationalActivation:false}));
