'use strict';
const fs = require('node:fs'), path = require('node:path'), assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
for (const base of ['web/public','sif/private/checkout-release']) {
    const php = fs.readFileSync(path.join(root,base,'ajax/enviarInscripcioPack.php'),'utf8');
    const js = fs.readFileSync(path.join(root,base,'js1619773569/mostrarInscripcioPack.min.js'),'utf8');
    const page = fs.readFileSync(path.join(root,base,'pagina_inscripcio_pack.php'),'utf8');
    const gift = fs.readFileSync(path.join(root,base,'ajax/enviarInscripcioRegal.php'),'utf8');
    const batch = php.indexOf('$uc107Batch = Uc107EnrollmentBatchScope::begin(');
    const stage = php.lastIndexOf("$uc107PackStage = 'ACADEMIC_LOCKS';",batch);
    const link = php.indexOf("$uc107PackStage = 'PAYMENT_LINK_PREFLIGHT';");
    assert.ok(link < stage && stage < batch && batch < php.indexOf("$uc107PackStage = 'START_RECEIPTS';"));
    const branchStart = php.indexOf("else if ($uc107PackStage === 'ACADEMIC_LOCKS' && $uc107FailureCode === 409");
    const branchEnd = php.indexOf('else if ($uc107Attempted && !$uc107Acknowledged) {',branchStart);
    assert.ok(branchStart >= 0 && branchEnd > branchStart);
    const branch = php.slice(branchStart,branchEnd);
    for (const proof of ["'CUR010_EDITION_EXCLUDED', 'CUR010_EDITION_BUSY'", '$uc107Batch === null',
        '!$idPagReserved','!$packTransactionStarted','!$packCommitAttempted','!$packEnrollmentCommitted',
        '!$uc107CleanupFailed','releaseNamedLock','PREFLIGHT_EDITION_NOT_CREATED']) assert.ok(branch.includes(proof),proof);
    assert.ok(php.includes("'CUR010_EDITION_EXCLUDED','CUR010_EDITION_BUSY'"));
    assert.ok(php.slice(branchEnd).includes('UC107_PACK_REVIEW_REQUIRED'));
    const uiStart=js.indexOf("if (enrollmentResult === 'PREFLIGHT_EDITION_NOT_CREATED')");
    const uiEnd=js.indexOf("if (enrollmentResult === 'PREVIOUS_COMPLETED_REQUEST')",uiStart);
    assert.ok(uiStart >= 0 && uiEnd > uiStart);
    const ui=js.slice(uiStart,uiEnd);
    assert.ok(ui.includes('bloquejarReintentPack') && ui.includes('return;') && !ui.includes('submit(') && !ui.includes('ajax('));
    assert.ok(page.includes('uc107-pack-edition-20261230'));
    assert.ok(gift.includes('TransitionalCourseLegacyGuard::permitsCheckout($giftCutover, $giftDrained)'));
    assert.ok(gift.includes("throw new RuntimeException('SIF_GIFT_LEGACY_DRAIN_INCOMPLETE', 503)"));
    assert.ok(gift.includes("' drain_confirmed=' . (int) $giftDrained"));
    assert.ok(!gift.includes('putenv('));
}
console.log('PASS PACK academic preflight classification and REGAL unchanged gate (static, no HTTP/DB)');
