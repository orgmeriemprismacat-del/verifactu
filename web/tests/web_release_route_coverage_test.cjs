'use strict';
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const {phpRewriteTargets, audit} = require('./web_release_route_coverage.cjs');

const rewrite = [
    '# RewriteRule ^ignored$ /ignored.php [END]',
    'RewriteRule ^present$ /present.php [END]',
    'RewriteRule ^duplicate$ /present.php [END]',
    'RewriteRule ^legacy$ /legacy.php [L]',
    'RewriteRule ^missing$ /ghost.php [END]',
    'RewriteRule ^orphan$ /orphan.php?key=$1 [END]',
    'RewriteRule ^external$ https://example.org/a.php [R=302]',
    'RewriteRule ^not-absolute$ relative.php [L]'
].join('\n');
assert.deepEqual(phpRewriteTargets(rewrite),
    ['ghost.php', 'legacy.php', 'orphan.php', 'present.php']);

const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-web-coverage-'));
try {
    for (const directory of ['web', 'sif/config', 'codi-drive/web-actual', 'original/web']) {
        fs.mkdirSync(path.join(fixture, directory), {recursive: true});
    }
    fs.writeFileSync(path.join(fixture, 'web/.htaccess'), rewrite);
    fs.writeFileSync(path.join(fixture, 'web/present.php'), '<?php');
    fs.writeFileSync(path.join(fixture, 'web/orphan.php'), '<?php');
    fs.writeFileSync(path.join(fixture, 'codi-drive/web-actual/legacy.php'), '<?php');
    fs.writeFileSync(path.join(fixture, 'sif/config/pay-domain-deployment.json'),
        JSON.stringify({webFiles: ['present.php'], webRuntimeFiles: []}));
    const report = audit(fixture);
    assert.equal(report.scope, 'static_web_htaccess_php_rewrite_targets_only');
    assert.equal(report.uniquePhpRewriteTargets, 4);
    assert.equal(report.coveredPhpRewriteTargets, 1);
    assert.deepEqual(report.missingFromWeb, ['ghost.php', 'legacy.php']);
    assert.deepEqual(report.missingFromPackage, ['ghost.php', 'legacy.php', 'orphan.php']);
    assert.deepEqual(report.presentButNotPackaged, ['orphan.php']);
    assert.deepEqual(report.missingWithReferenceSource, ['legacy.php']);
    assert.deepEqual(report.missingWithoutReferenceSource, ['ghost.php']);
    assert.equal(report.allPhpRewriteTargetsCovered, false);
    assert.equal(report.ftpOrProductionAuthorized, false);
    console.log('WEB route coverage audit: fixture PASS');
} finally {
    fs.rmSync(fixture, {recursive: true, force: true});
}
