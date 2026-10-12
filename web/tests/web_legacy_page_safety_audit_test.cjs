'use strict';
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const {inspect, sourceInspection} = require('./web_legacy_page_safety_audit.cjs');

const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-web-legacy-'));
const put = (relative, content) => {
    const file = path.join(fixture, relative);
    fs.mkdirSync(path.dirname(file), {recursive: true});
    fs.writeFileSync(file, content);
};
try {
    const phpLegacy = '<?php require "./inc/missing.php"; ?>' +
        '<script src="https://cdn.example.org/lib.js"></script>' +
        '<a href="https://www.prisma.cat/js111/unavailable.js">' +
        '<form action="https://sis.redsys.es/sis/realizarPago"></form>';
    put('web/.htaccess', [
        'RewriteRule ^active$ /pagina_active.php [END]',
        'RewriteRule ^pagament$ /pagina_pagament.php [END]',
        'RewriteRule ^info$ /pagina_info.php [END]',
        'RewriteRule ^absent$ /pagina_absent.php [END]',
        'RewriteRule ^duplicate$ /pagina_info.php [END]'
    ].join('\n'));
    put('web/pagina_active.php', '<?php echo "ok";');
    // Invalid UTF-8 bytes in an otherwise identical archived PHP file must
    // not cause a false SHA-256 drift after decoding for source inspection.
    const historicalBytes = Buffer.concat([Buffer.from(phpLegacy, 'utf8'), Buffer.from([0xFF])]);
    put('codi-drive/web-actual/pagina_pagament.php', historicalBytes);
    put('original/web/pagina_pagament.php', historicalBytes);
    put('codi-drive/web-actual/pagina_info.php',
        '<script src="https://www.googletagmanager.com/tag.js"></script>' +
        '<link href="https://www.prisma.cat/css123/missing.css">' +
        '<?php include "./inc/missing.php";');
    const report = inspect(fixture);
    assert.equal(report.totalPhpRewriteTargets, 4);
    assert.equal(report.coveredInWeb, 1);
    assert.equal(report.recoverableFromReferences, 2);
    assert.deepEqual(report.missingWithoutReference, ['pagina_absent.php']);
    assert.deepEqual(report.directOrLegacyPaymentReview, ['pagina_pagament.php']);
    assert.deepEqual(report.pagesWithExternalScripts,
        ['pagina_info.php', 'pagina_pagament.php']);
    const pay = report.candidates.find(c => c.filename === 'pagina_pagament.php');
    const info = report.candidates.find(c => c.filename === 'pagina_info.php');
    assert.equal(pay.referencesIdentical, true);
    assert.equal(pay.safeToPromoteAutomatically, false);
    assert.ok(pay.flags.includes('DIRECT_LEGACY_REDSYS_OR_MERCHANT_FLOW'));
    assert.ok(pay.flags.includes('LEGACY_PAYMENT_ROUTE_REVIEW'));
    assert.ok(info.flags.includes('MISSING_VERSIONED_LOCAL_ASSETS'));
    assert.ok(info.flags.includes('UNRESOLVED_PHP_IMPORTS_IN_WEB'));
    assert.ok(info.flags.includes('HARDCODED_PRODUCTION_URLS'));
    assert.equal(info.hardcodedProductionUrlCount, 1);
    assert.equal(report.fullWebReady, false);
    assert.equal(report.releaseCodeIsNotDeploymentApproval, true);
    const direct = sourceInspection('pagina_generic.php', '<?php echo "test";', path.join(fixture, 'web'));
    assert.deepEqual(direct.flags, []);
    assert.equal(direct.safeToPromoteAutomatically, false);
    const firstParty = sourceInspection('pagina_generic.php',
        '<script src="https://www.prisma.cat/js987/a.js"></script>',
        path.join(fixture, 'web'));
    assert.equal(firstParty.flags.includes('THIRD_PARTY_SCRIPTS'), false);
    assert.equal(firstParty.flags.includes('HARDCODED_PRODUCTION_URLS'), true);
    const falseFriend = sourceInspection('pagina_generic.php',
        '<script src="https://fakeprisma.cat/a.js"></script>',
        path.join(fixture, 'web'));
    assert.equal(falseFriend.flags.includes('THIRD_PARTY_SCRIPTS'), true);
    console.log('Legacy WWW page safety inventory: synthetic fixture PASS');
} finally {
    fs.rmSync(fixture, {recursive: true, force: true});
}
