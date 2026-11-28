'use strict';
// UC-017 / #2013: confirmation screen WEB -> private PAY checkout.
// No DB, network, mail or payment effects.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const release = path.join(root, 'sif/private/checkout-release');
const manifest = JSON.parse(fs.readFileSync(path.join(release, 'release-manifest.json'), 'utf8'));
assert.equal(manifest.environment, 'development');
const files = [
    ['web/app/PagamentRegalAutomatic.php', 'PagamentRegalAutomatic.php'],
    ['web/public/pagina_confirmacio_regal_automatic.php', 'pagina_confirmacio_regal_automatic.php'],
];
for (const [sourcePath, privatePath] of files) {
    const source = fs.readFileSync(path.join(root, sourcePath));
    const mirror = fs.readFileSync(path.join(release, privatePath));
    assert.deepEqual(mirror, source, 'PAY mirror differs from WEB: ' + privatePath);
    const entries = manifest.files.filter(entry => entry.path === privatePath);
    assert.equal(entries.length, 1, 'Expected one manifest entry: ' + privatePath);
    assert.equal(entries[0].sha256, crypto.createHash('sha256').update(mirror).digest('hex'),
        'Stale SHA-256: ' + privatePath);
}
const php = fs.readFileSync(path.join(release, 'PagamentRegalAutomatic.php'), 'utf8');
assert.ok(php.includes("$maskEmail = getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1'"));
assert.ok(php.includes("['development', 'preproduction']"));
assert.ok(php.includes('GIFT_ACCESS_CODE_NOT_AVAILABLE'));
assert.ok(php.includes("aria-live='polite'"));
assert.ok(php.includes("data-otp-locked='1'"));
assert.ok(php.includes("if ($avis === null && !$pagat)"));
console.log(JSON.stringify({ok: true, mirrored_files: files.length, checks: 13, db: false, network: false}));
