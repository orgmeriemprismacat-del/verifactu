'use strict';
// Static wiring; real MySQL locks, owner qualifications, SMTP and Moodle
// are deliberately not simulated as successful production effects.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=p=>fs.readFileSync(path.resolve(__dirname,'../..',p),'utf8');
const owner=read('sif/src/Service/TransitionalCourseChangeNativeUnpaid.php');
const prepare=read('sif/src/Service/TransitionalCourseChangeNativePreparation.php');
const runtime=read('sif/src/Service/TransitionalCourseChangeApprovedRuntime.php');
const packet=read('sif/src/Service/TransitionalCourseChangePreparationPacket.php');
const capture=read('sif/src/Service/TransitionalCourseChangeEvidenceContext.php');
const script=read('sif/scripts/course-change-original-evidence.php');
const worker=read('sif/private/course-change-worker.php');
const route=read('sif/public/api/course-changes/transitional-advance.php');
const command=read('intranet/app/IntranetCourseChangeCommand.php');
const intra=read('intranet/app/IntranetEqualPriceCourseChange.php');
for(const t of ['Cur010PhpAdmissionReadiness::fac044Qualified','CourseCancellationIngressFence::withCourseChangePreparation',
    'TransitionalProjectionIngress::lockName($dest)','SensitiveDiscountPaymentFence::lockAndAssertIds',
    'assertNoPending($sif,$keys)','pending_refund_lot','payment_transaction WHERE IDPAG','enrollment_fund_movement',
    'inspectInvoiceReceipts','EnrollmentDirectChargeMethodReader','EnrollmentPaymentMethodSearch','makeLegacyHistory',
    'TransitionalCourseChangePaymentGate::assertOriginalBlock','findUnnotifiedBySource','findUnnotifiedByIdpag',
    'IntranetCourseChangeUnpaidCompletion::finish','TransitionalCourseChangeUnpaidInvitation::resolve',
    'IntranetEqualPriceCourseChange::nativeMoodleRecheck','IntranetCourseChangeNoticeOwner::open',
    'IntranetCourseChangePreparationEvidence::withApproval','TransitionalCourseChangeUnpaidInvitation::verify',
    'openForSif','intra-cc-command-2007:','intra-cancel-2008:']) assert.ok(owner.includes(t),t);
assert.doesNotMatch(owner,/openssl_sign\(|\bputenv\(|INSERT INTO (factura|payment_transaction|enrollment_fund_movement|course_change_event)/);
assert.match(prepare,/TransitionalCourseChangeNativeUnpaid::advance\(\$sif,\$web,\$runtime\)/);
assert.match(intra,/if \(\$checkpoint!==null\) return \['status'=>'MOODLE_PENDING'/);
for(const s of [route,command]) {
    assert.match(s,/\$nativeUnpaid=[^;]*\['paid'\][^;]*\['fee'\][^;]*paid_preparation[^;]*'PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'/);
}
assert.match(worker,/\$unpaid\?\['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED','AWAITING_EVIDENCE','COMPLETE'\]/);
assert.match(packet,/\$m\['fee'\]===0\?'NO_DOCUMENT':'MANUAL_UNPAID_NEW'/);
assert.match(packet,/noDocumentApproval\(\$a\)/);
assert.match(capture,/\$closedRecovery\?null:\$target/);
assert.match(capture,/TransitionalCourseChangeNativeUnpaid::assertNoMoneyLocked/);
assert.match(script,/prepare-native/);
assert.match(script,/course-change-native-preparation-producer\.php/);
assert.match(script,/publishNoDocumentPreparation\(\$fresh,\$record\)/);
assert.match(runtime,/self::verify\(\$raw,\$key,true\)/);
assert.match(runtime,/flock\(\$lock,LOCK_EX\|LOCK_NB\)/);
assert.match(runtime,/\$old\['APPROVAL'\]\['approval_sha256'\]===\$docs\['APPROVAL'\]\['approval_sha256'\]/);
assert.match(runtime,/rename\(\$tmp,\$path\)/);
assert.doesNotMatch(runtime,/openssl_sign\(/);
console.log('PASS native no-document preparation, recovery, independent publisher, scoped channel and notice owners (static; no PHP/DB)');
