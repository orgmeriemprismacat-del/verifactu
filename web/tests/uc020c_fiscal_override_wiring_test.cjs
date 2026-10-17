'use strict';
// Source-only guarantee for *both* existing explicit snapshot entrypoints.
// Does not execute a payment, invoice, MySQL or a PHP service.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const guard = read('sif/src/Service/TemporalCourseDiscountOverrideGuard.php');
const exact = read('sif/src/Service/TemporalCourseManualAmountGuard.php');
const manual = read('sif/src/Service/ManualCourseInvoiceService.php');
const redsys = read('sif/src/Service/RedsysCourseInvoiceService.php');

let checks = 0;
const check = (condition, text) => { assert.ok(condition, text); checks++; };

check(guard.includes('TIPUS_DESC') && guard.includes('$type >= 11 && $type <= 99'),
    'commercial promotion type 11-99 is recognized');
check(guard.includes("$frozenOrigin === 'PROMOCIO_TEMPORAL'"),
    'WEB origin independently rejects caller override');
check(guard.includes('if ($override === null)'), 'normal frozen path is preserved');
check(guard.includes('SifException::conflict'), 'rejected override is a recoverable conflict');
check(!guard.includes('FROM descomptes') && !guard.includes('UPDATE '),
    'override validation never recalculates the catalogue or mutates state');
check(exact.includes('TIPUS_DESC') && exact.includes("'PROMOCIO_TEMPORAL'"),
    'strict original amount guard is scoped to automatic temporal offers');
check(exact.includes('requires exact cents') && exact.includes('preg_match'),
    'manual amount guard rejects silently rounded sub-cent or exponent input');

const manualLoad = manual.indexOf('$snapshot = $this->legacySnapshots->loadByIdpag(');
const moneyBarrier = manual.indexOf('TemporalCourseManualAmountGuard::assertExact($snapshot, $input, $amount)');
const overrideBarrier = manual.indexOf('TemporalCourseDiscountOverrideGuard::assertAllowed($snapshot, $discountSnapshot)');
check(manualLoad >= 0 && moneyBarrier > manualLoad && overrideBarrier > moneyBarrier,
    'manual source amount is validated before any override and invoice builder');
for (const [channel, service] of [['manual', manual], ['Redsys', redsys]]) {
    const load = service.indexOf('$snapshot = $this->legacySnapshots->loadByIdpag(');
    const barrier = service.indexOf(
        'TemporalCourseDiscountOverrideGuard::assertAllowed($snapshot, $discountSnapshot)'
    );
    const override = service.indexOf("$snapshot['discount'] = $discountSnapshot;", barrier);
    check(load >= 0 && barrier > load && override > barrier,
        channel + ' validates frozen WEB data before applying the caller discount');
    check(service.includes('if ($discountSnapshot !== null) {'),
        channel + ' retains old non-temporal discount file support');
}
console.log('UC-020c frozen fiscal override entrypoints: ' +
    checks + ' PASS (static only, no billing)');
