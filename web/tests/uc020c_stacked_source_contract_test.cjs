'use strict';
// Pure source inspection only; DOES NOT run DDL, issue invoices or simulate a
// successfully claimed code. Actual MySQL and Redsys tests remain mandatory.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const ddl = read('web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql');
const diagnostic = read('web/database/diagnostics/2026_10_17_uc020c_stacked_snapshot_postmigration_readonly.sql');
const writer = read('web/inc/CourseTemporalStackedSnapshotEnrollment.php');
const proof = read('web/inc/CourseTemporalStackedEvidence.php');
const original = read('web/inc/CourseTemporalPromotionEnrollment.php');
const reader = read('sif/src/Repository/TemporalCourseStackedSnapshotReader.php');
const policy = read('sif/src/Repository/TemporalCourseStackedSnapshotPolicy.php');
const enrollment = read('web/ajax/enviarInscripcio.php');
const flagGate = read('web/inc/CourseTemporalPromotionAccumulationPolicy.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const workflow = read('.github/workflows/uc020c-temporal-offline.yml');
let count = 0;
const check = (v, label) => { assert.ok(v, label); count++; };

check(ddl.includes('CREATE TABLE IF NOT EXISTS course_enrollment_stacked_coupon_snapshot')
    && ddl.includes('PRIMARY KEY (ID_INSC)'), 'WEB stacked table keyed by enrollment');
check(ddl.includes('CONSTRAINT chk_course_stack_acum CHECK (COUPON_ACUM = 1)'),
    'only verified accumulation-1 combinations have dual evidence');
check(ddl.includes('BASE_AMOUNT = TEMPORAL_NET_AMOUNT + TEMPORAL_DISCOUNT_AMOUNT')
    && ddl.includes('TEMPORAL_NET_AMOUNT = FINAL_NET_AMOUNT + COUPON_DISCOUNT_AMOUNT')
    && ddl.includes('TOTAL_DISCOUNT_AMOUNT =')
    && ddl.includes('TEMPORAL_DISCOUNT_AMOUNT + COUPON_DISCOUNT_AMOUNT'),
    'DDL conserves original, existing, coupon and final amounts');
for (const event of ['UPDATE', 'DELETE']) {
    check(ddl.includes('BEFORE ' + event + ' ON course_enrollment_stacked_coupon_snapshot')
        && ddl.includes("SIGNAL SQLSTATE '45000'"),
        'SQL row trigger prohibits ' + event);
}
check(diagnostic.includes('course_enrollment_stacked_coupon_snapshot')
    && diagnostic.includes('original_temporal_proof_mismatch')
    && diagnostic.includes('component_arithmetic_mismatch'),
    'DBA-only stacked snapshot consistency audit is complete');
check(!/^\\s*(?:UPDATE|DELETE|INSERT|TRUNCATE|DROP|ALTER)\\s+/im.test(diagnostic),
    'postmigration audit is SELECT-only with no automatic rewrite');
check(ddl.includes('information_schema.TRIGGERS')
    && !/^\s*(?:UPDATE|DELETE|TRUNCATE)\s+course_enrollment_stacked_coupon_snapshot\b/im.test(ddl),
    'read-only postflight, no mutation/backfill');
check(writer.includes('CourseTemporalPromotionEnrollment::insertSnapshot(')
    && writer.includes('INSERT INTO course_enrollment_stacked_coupon_snapshot')
    && writer.indexOf('CourseTemporalPromotionEnrollment::insertSnapshot(')
       < writer.indexOf('INSERT INTO course_enrollment_stacked_coupon_snapshot'),
    'paired WEB insert places temporal proof before composite evidence');
check(writer.includes("bind_param('iisssisiiissssssss'")
    && writer.includes('COURSE_STACKED_INSERT_FAILED'), 'exact 18-field write and atomic error');
check(writer.includes('FROM course_enrollment_temporal_snapshot WHERE ID_INSC = ? FOR UPDATE')
    && writer.includes('COURSE_STACKED_ORIGINAL_MISMATCH'),
    'frozen first proof reread under lock before composite insert');
check(!/\b(?:COMMIT|ROLLBACK)\s*\(/i.test(writer),
    'outer UC107 transaction owns commit/rollback');
check(original.includes('?array $stackedEvidence = null')
    && original.includes("CourseTemporalStackedEvidence::assertMatches(")
    && original.includes("$enrollmentPayable = $stackedEvidence['FINAL_NET_AMOUNT']"),
    'existing WEB writer supports final contract without falsifying temporal net');
check(proof.includes('UC020C:STACKED:ENROLLMENT:v1')
    && proof.includes('UC020C:CODE:QUOTE:v1')
    && proof.includes('public static function assertMatches('),
    'composite checksum revalidates source quote immediately before writing');
check(reader.includes('WHERE ID_INSC = ?')
    && reader.includes('course_enrollment_stacked_coupon_snapshot')
    && reader.includes('Stacked promotion WEB snapshot missing or ambiguous')
    && !reader.includes('FROM promocions'), 'strict SELECT reader refuses missing/duplicates');
check(policy.includes('TemporalCourseSnapshotPolicy::fromRow(')
    && policy.includes("originalContext['A_PAGAR']")
    && policy.includes("self::cents($inscription['A_PAGAR'] ?? null) !== $final"),
    'PAY checks BOTH original discount and final enrollment contract');
check(policy.includes('UC020C:STACKED:ENROLLMENT:v1')
    && policy.includes('UC020C:CODE:QUOTE:v1')
    && policy.includes("'components' => ["),
    'SIF verifies independent commercial provenance and components');
check(enrollment.includes('CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack(')
    && !enrollment.includes('CourseTemporalStackedSnapshotEnrollment::insertPair(')
    && flagGate.includes('COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY'),
    'incomplete claim/intent never activates stacked checkout');
for (const item of [
    'inc/CourseTemporalStackedEvidence.php',
    'inc/CourseTemporalStackedSnapshotEnrollment.php'
]) {
    check(manifest.webRuntimeFiles.includes(item), 'WEB release includes ' + item);
}
for (const item of [
    'src/Repository/TemporalCourseStackedSnapshotReader.php',
    'src/Repository/TemporalCourseStackedSnapshotPolicy.php'
]) {
    check(manifest.sifFiles.includes(item), 'PAY release includes ' + item);
}
for (const command of [
    'php -n web/tests/uc020c_stacked_writer_mysqli_offline_test.php',
    'php sif/tests/Offline/Uc020cStackedSnapshotParityOfflineTest.php',
    'php sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php'
]) {
    check(workflow.includes(command), 'offline CI tests ' + command);
}
console.log('UC-020c stacked dual WEB/SIF source invariants: ' +
    count + ' PASS (static, no DB/HTTP)');
