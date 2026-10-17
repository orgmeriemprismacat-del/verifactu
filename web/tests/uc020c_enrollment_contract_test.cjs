'use strict';
// Structural regression on the exact checkout & PAY/SIF files; no DB/network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const registration = read('web/ajax/enviarInscripcio.php');
const selector = read('web/inc/CourseTemporalPromotionEnrollment.php');
const acum = read('web/inc/CourseTemporalPromotionAccumulationPolicy.php');
const sequential = read('web/inc/CoursePromotionSequentialQuote.php');
const diag = read('web/database/diagnostics/2026_10_17_uc020c_percent_acum_readonly.sql');
const sif = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const frozenReader = read('sif/src/Repository/TemporalCourseSnapshotReader.php');
const ddl = read('web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql');
let checks = 0;
function check(ok, description) {
    assert.ok(ok, description);
    checks++;
}
const preflight = registration.indexOf('CourseTemporalPromotionEnrollment::assertAvailable');
const reserve = registration.indexOf('reserveIdPag()');
const enroll = registration.indexOf('INSERT INTO inscripcions');
const snapshot = registration.indexOf('CourseTemporalPromotionEnrollment::insertSnapshot');
const commit = registration.indexOf('$connexio->commitTransaction();');
const locked = registration.indexOf('CourseTemporalPromotionEnrollment::selectedProof(', preflight + 1);
check(preflight > 0 && reserve > preflight, 'preflight before IDPAG allocation');
const acumGate = registration.indexOf('CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack');
check(acumGate > 0 && acumGate < preflight && acumGate < reserve,
    'stacked temporal claim checks server-side ACUM before price guard, IDPAG or SMTP');
check(diag.includes('FROM descomptes AS d') && diag.includes('FROM promocions')
    && !/^\\s*(?:UPDATE|DELETE|INSERT|ALTER|DROP)\\s+/im.test(diag),
    'percent/ACUM audit aggregates are READ ONLY');
check(sequential.includes('$basis = $acum === 1 ? $preexistingNetCents : $baseCents;'),
    'sequential coupon basis is previous net when ACUM1, original base when ACUM0');
check(sequential.includes("'existing_reduction_cents' => $first") &&
    sequential.includes("'promotion_reduction_cents' => $reduction") &&
    sequential.includes("'total_reduction_cents' => $total"),
    'pricing exposes independently reconciled fiscal components');
check(sequential.includes("'raises_price_against_current' =>") &&
    sequential.includes("'replaces_existing_discount' =>"),
    'replacing a better existing price requires explicit reconfirmation');
check(!registration.includes('CoursePromotionSequentialQuote::calculate(') &&
    acum.includes('COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY'),
    'full stacked checkout remains OFF until trusted WEB/PAY snapshot and code claim exist');
check(acum.includes('FROM promocions WHERE CODI_DESCOMPTE = ?')
    && acum.includes("assertAccumulable('promocions', $acum)")
    && acum.includes('COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY'),
    'server proof of ACUM=1 necessary, no unsupported combined fiscal snapshot');
check(registration.includes("getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1'"),
    'WEB bridge gate remains fail-closed');
check(registration.includes("getenv('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED') !== '1'"),
    'WEB temporal promotional gate independent and OFF by default');
check(registration.includes('CourseRegistrationDevActivation::pricingFromEnvironment()'),
    'server-side price guard is required');
check(registration.includes('COURSE_TEMPORAL_PRICE_GUARD_DISABLED'),
    'legacy browser money cannot authorize automatic offers when guard is off');
check(registration.includes('if ((int) $tipusDescompte >= 11) {'),
    'unknown promotional type 100+ cannot bypass an OFF price guard');
check(locked > preflight && locked < enroll, 're-read within transaction before INSERT');
check(registration.includes('$preuCar, $preuDescompte, true'),
    'second catalogue read uses FOR UPDATE');
check(registration.includes("($temporalPreviewProof['rule_fingerprint'] ?? '')") &&
      registration.includes("($temporalLockedProof['rule_fingerprint'] ?? '')"),
    'fingerprint comparison detects same-money different-rule race');
check(snapshot > enroll && snapshot < commit, 'snapshot written before commit');
check(registration.includes('$connexio->rollbackTransaction()'),
    'rollback on failed enrollment or snapshot insert');
check(registration.includes('Uc106EnrollmentAttemptJournal::requireMailConfirmed')
    && !registration.includes('$temporalDeferredMails'),
    'preserves canonical UC-106 SMTP confirmation and recovery journal, no competing mail worker');
check(registration.includes('$uc107Scope->assertOwned()')
    && registration.includes('new Uc107EnrollmentReceipt(')
    && registration.includes('$uc107Scope->release($e)'),
    'UC-107 mutex ownership and exception cleanup remain integrated');
const receipt = registration.indexOf('$uc107Attempt->complete(');
check(snapshot < receipt && receipt < commit,
    'temporal snapshot and UC-107 durable receipt commit atomically');
check(registration.includes('$enrollmentTransactionActive = true')
    && registration.includes('($enrollmentTransactionActive ?? false)'),
    'UC-107 exception handler performs rollback for temporal snapshot failures');
check(selector.includes('FOR UPDATE') && selector.includes('ORDER BY TIPUS DESC, ID ASC'),
    'transactional selector and deterministic order');
check(selector.includes('COURSE_TEMPORAL_RULE_AMBIGUOUS'),
    'ambiguous rule fails closed');
check(selector.includes('COURSE_TEMPORAL_PRECEDENCE_CHANGED'),
    'POST cannot select lower-priority automatic row');
check(selector.includes('COURSE_TEMPORAL_INNODB_REQUIRED'),
    'InnoDB prerequisite before reserving IDPAG');
check(selector.includes('INSERT INTO course_enrollment_temporal_snapshot'),
    'immutable, server-written new snapshot');
check(selector.includes('FROM inscripcions WHERE ID = ? FOR UPDATE')
    && selector.indexOf('FROM inscripcions WHERE ID = ? FOR UPDATE')
        < selector.indexOf('INSERT INTO course_enrollment_temporal_snapshot'),
    'verify persisted enrollment under lock before freezing any fiscal snapshot');
check(selector.includes('COURSE_TEMPORAL_ENROLLMENT_MISMATCH'),
    'persisted A_PAGAR/IDPAG/type/course/edition mismatch must fail closed');
check(ddl.includes('CONSTRAINT chk_course_temporal_percent CHECK (PERCENTATGE BETWEEN 1 AND 99)'),'only percent discounts on a payable temporal course');
check(ddl.includes('CREATE TABLE IF NOT EXISTS course_enrollment_temporal_snapshot') &&
      ddl.includes('PRIMARY KEY (ID_INSC)'), 'snapshot is indexed by enrollment');
check(!ddl.includes('ALTER TABLE inscripcions') &&
      !ddl.includes('UPDATE ') && !ddl.includes('DELETE '),
    'migration is additive only, no data rewrite');
check(sif.includes('new TemporalCourseSnapshotReader') && sif.includes('TemporalCourseSnapshotPolicy::fromRow'),
    'reader validates frozen temporal evidence');
check(sif.includes('Temporal promotion snapshot reader is disabled'),
    'SIF flag OFF blocks unitemized TEMPORAL issuance');
check(sif.includes("getenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED') === '1'"),
    'SIF temporal snapshot cannot be enabled by coupon flag alone');
check(frozenReader.includes('Frozen temporal promotion missing for course inscription'),
    'missing temporal evidence is not converted to a net-only invoice');
check(!selector.includes('FROM factura') && !selector.includes('INSERT INTO factura'),
    'WEB adapter does not issue fiscal records');
console.log('UC-020c structural contract: ' + checks + ' PASS (static only, not HTTP/MySQL)');
