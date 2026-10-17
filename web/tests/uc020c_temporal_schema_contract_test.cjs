'use strict';
// Validates the *source* SQL contract across WEB writer/DDL and PAY reader.
// This is not an InnoDB, HTTP, SIF invoice or E2E test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const repo = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(repo, file), 'utf8');
const ddl = read('web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql');
const web = read('web/inc/CourseTemporalPromotionEnrollment.php');
const sif = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const reader = read('sif/src/Repository/TemporalCourseSnapshotReader.php');
const proof = read('web/inc/CourseTemporalPromotionProof.php');
const policy = read('sif/src/Repository/TemporalCourseSnapshotPolicy.php');
const greenfield = read('web/database/schema-next/web_dev_greenfield_2026-10-10.sql');
const candidate = read('web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql');

const write = web.match(/INSERT INTO course_enrollment_temporal_snapshot\s*\(([^)]*)\)\s*VALUES\s*\(([^)]*)\)/s);
assert.ok(write, 'find WEB insert statement');
const columns = write[1].split(',').map(v => v.trim());
const placeholders = (write[2].match(/\?/g) || []).length;
const types = web.match(/\$stmt->bind_param\('([isdb]+)',\s*\$idInsc/);
assert.ok(types, 'find bound parameters for snapshot INSERT');
let checked = 0;
const check = (value, description) => { assert.ok(value, description); checked++; };
check(columns.length === 18, '18 fields in immutable WEB INSERT');
check(placeholders === columns.length, 'each INSERT field has one placeholder');
check(types[1].length === columns.length, 'mysqli bind types match INSERT arity');
check(columns[0] === 'ID_INSC' && columns[1] === 'IDPAG',
    'original enrollment and payment identity first');
check(columns.includes('ENROLLMENT_COURSE_CODE')
    && columns.includes('ENROLLMENT_HOURS')
    && columns.includes('ENROLLMENT_EDITION'),
    'frozen original course, hours and edition');

const ddlSection = ddl.slice(ddl.indexOf('CREATE TABLE IF NOT EXISTS course_enrollment_temporal_snapshot'));
for (const column of columns) {
    check(new RegExp('^\\s*' + column + '\\s+', 'm').test(ddlSection),
        'DDL contains ' + column);
}
check(/PRIMARY KEY \(ID_INSC\)/.test(ddl), 'one WEB snapshot per enrollment');
check(web.includes('information_schema.STATISTICS')
    && web.includes('COURSE_TEMPORAL_PRIMARY_KEY_REQUIRED'),
    'WEB refuses matching columns without a unique primary key ID_INSC');
check(web.includes('@@session.transaction_isolation')
    && web.includes('COURSE_TEMPORAL_REPEATABLE_READ_REQUIRED'),
    'WEB disallows READ COMMITTED for temporal next-key locking');
check(web.includes('FORCE INDEX (idx_desc_price_window)')
    && web.includes('COURSE_TEMPORAL_RANGE_INDEX_REQUIRED'),
    'WEB uses checked ID_PREU/DATAI index for next-key locking');
check(greenfield.includes('ADD KEY `idx_desc_price_window` (`ID_PREU`,`DATAI`,`DATAF`)'),
    'greenfield schema retains required locking range index');
check(candidate.includes('ADD KEY `idx_desc_price_window` (`ID_PREU`,`DATAI`,`DATAF`)'),
    'separated WEB schema candidate retains required locking range index');
check(/NET_AMOUNT > 0/.test(ddl), 'no zero-net Redsys invoice');
check(ddl.includes('PERCENTATGE BETWEEN 1 AND 99'),
    'temporal catalog percentage is a positive reduction on original base, never amount-mode zero');
check(!/\b(?:UPDATE|DELETE|ALTER\s+TABLE)\b\s+(?:inscripcions|course_enrollment_temporal_snapshot)/i.test(ddl),
    'migration has no destructive data update');

const preflight = web.match(/SELECT ID_INSC, IDPAG, ID_PREU, TIPUS, DESCOMPTE_ID,[\s\S]*?FROM course_enrollment_temporal_snapshot WHERE 1 = 0/);
check(!!preflight, 'WEB tests schema before reserving IDPAG');
for (const column of columns) {
    check(preflight[0].includes(column), 'preflight validates ' + column);
}
const frozen = reader.match(/SELECT IDPAG, ID_PREU, TIPUS, DESCOMPTE_ID,[\s\S]*?FROM course_enrollment_temporal_snapshot WHERE ID_INSC = \?/);
check(!!frozen, 'SIF reads frozen snapshot via ID_INSC');
for (const column of columns) {
    if (column !== 'ID_INSC') check(frozen[0].includes(column), 'SIF reads ' + column);
}
check(!reader.includes('FROM descomptes'), 'SIF does not read mutable discount catalogue');
check(web.includes('SELECT IDPAG, A_PAGAR, TIPUS_DESC, CURS, MES')
    && web.includes('COURSE_TEMPORAL_ENROLLMENT_MISMATCH'),
    'WEB validates actual persisted enrollment before INSERT pricing snapshot');
check(sif.includes('new TemporalCourseSnapshotReader'), 'canonical SIF repository delegates to strict reader');
check(reader.includes('Multiple frozen temporal snapshots for inscription'),
    'SIF does not arbitrarily accept the first of two commercial snapshots');
check(!policy.includes("$course['ID_PREU']") && !policy.includes("$course['HORES']"),
    'SIF cannot reject original price based on current course tariff/hours');
check(proof.includes("'UC020C:ENROLLMENT:v2'") && policy.includes("'UC020C:ENROLLMENT:v2'"),
    'both ends use versioned domain-separated fingerprint');
for (const field of ['enrollment_course_code', 'enrollment_hours', 'enrollment_edition']) {
    check(proof.includes("'"+field+"' =>"), 'pure WEB proof freezes ' + field);
}
check(policy.includes("ENROLLMENT_COURSE_CODE") && policy.includes("ENROLLMENT_EDITION"),
    'SIF cross-checks frozen selected context with inscription');
console.log('UC-020c WEB snapshot DDL/reader contract: ' + checked + ' PASS (source-only)');
