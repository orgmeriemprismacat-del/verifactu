'use strict';
// No DB, network or payment effects. The tracked PAY-DEV private checkout
// must never lag behind the canonical WEB source on a return-page change.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const files = [
    'respostaOkPagamentAutomatic.php',
    'respostaKoPagamentAutomatic.php',
    'js1619773569/pay-course-return.js',
    'css1619773569/mostrarRespostaOkPagamentAutomatic.min.css',
    'css1619773569/mostrarRespostaKoPagamentAutomatic.min.css',
];
const release = path.join(root, 'sif/private/checkout-release');
const manifest = JSON.parse(fs.readFileSync(path.join(release, 'release-manifest.json'), 'utf8'));
assert.equal(manifest.environment, 'development');
assert.ok(Array.isArray(manifest.files));
for (const file of files) {
    const source = fs.readFileSync(path.join(root, 'web/public', file));
    const privateCopy = fs.readFileSync(path.join(release, file));
    assert.deepEqual(privateCopy, source, 'PAY checkout mirror differs from WEB: ' + file);
    const matches = manifest.files.filter(entry => entry.path === file);
    assert.equal(matches.length, 1, 'Expected exactly one release-manifest entry for ' + file);
    const checksum = crypto.createHash('sha256').update(privateCopy).digest('hex');
    assert.equal(matches[0].sha256, checksum, 'PAY release-manifest SHA-256 is stale for ' + file);
}
// A checkout failure must deploy the same bounded read-only session helper
// and the same diagnostic message at the PAY runtime, with exact hashes.
for (const [releasePath, webPath] of [
    ['pagina_efectuar_pagament_automatic.php', 'web/public/pagina_efectuar_pagament_automatic.php'],
    ['inc/PayCourseReturnContext.php', 'web/app/inc/PayCourseReturnContext.php'],
]) {
    const privateCopy = fs.readFileSync(path.join(release, releasePath));
    const source = fs.readFileSync(path.join(root, webPath));
    assert.deepEqual(privateCopy, source, 'Course retry PAY private mirror mismatch: ' + releasePath);
    const matches = manifest.files.filter(entry => entry.path === releasePath);
    assert.equal(matches.length, 1, 'One PAY manifest entry required for ' + releasePath);
    assert.equal(matches[0].sha256,
        crypto.createHash('sha256').update(privateCopy).digest('hex'),
        'PAY manifest hash stale for ' + releasePath);
}
const context = fs.readFileSync(path.join(release, 'inc/PayCourseReturnContext.php'), 'utf8');
assert.match(context, /while \(count\(\$entries\) >= self::LIMIT\)/,
    'overflow must evict obsolete read-only result views');
assert.doesNotMatch(context, /throw new RuntimeException\('RETURN_CONTEXT_LIMIT'/,
    'full browser session must not block SIF checkout');
const checkout = fs.readFileSync(path.join(release, 'pagina_efectuar_pagament_automatic.php'), 'utf8');
assert.match(checkout, /'Contacta amb secretaria i indica la referència ' \. \$traceId/,
    'PAY troubleshooting reference must match the private server log');
const php = fs.readFileSync(path.join(release, 'respostaOkPagamentAutomatic.php'), 'utf8');
const script = fs.readFileSync(path.join(release, 'js1619773569/pay-course-return.js'), 'utf8');
assert.match(php, /prisma-course-return-message/);
assert.match(php, /pay-course-return\.js\?ver=2/);
assert.match(script, /render\('CONFIRMED', 'El pagament s’ha registrat correctament'/);
assert.match(script, /document_status !== 'NOT_CHECKED'/);
assert.doesNotMatch(script, /Cobrament d’aquest intent confirmat/);
console.log(JSON.stringify({ok: true, mirrored_files: files.length, checks: files.length * 3 + 5, db: false, network: false}));
