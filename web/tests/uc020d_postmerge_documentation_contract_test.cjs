'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-020d: regression of the post-merge documentation against actual WEB/PAY source.
// STATIC CONTRACT ONLY. No HTTP, DB, locks, SMTP, Redsys, AEAT or feature activation.
// Run at repository root: node web/tests/uc020d_postmerge_documentation_contract_test.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const read = (name) => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');
const dir = 'documentacio/04-casos-us/UC-020/';
const specName = 'uc-020d-fitxa-funcional-vigent-2026-10-17.md';
const umlName = 'uc-020d-uml-integrat-main-2026-10-17.md';

const spec = read(dir + specName);
const uml = read(dir + umlName);
const index = read(dir + 'README.md');
const coupon = read('web/inc/CourseRegistrationPromotionGuard.php');
const price = read('web/inc/CourseRegistrationPriceGuard.php');
const writer = read('web/ajax/enviarInscripcio.php');
const preview = read('web/ajax/obtenirDadesPromo.php');
const personal = read('web/inc/PersonalPromotionPreview.php');
const meeting = read('web/ajax/obtenirCodisPromo.php');
const pair = read('web/inc/CourseTemporalStackedSnapshotEnrollment.php');
const sif = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const fiscal = read('sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php');
const temporalDdl = read('web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql');
const stackedDdl = read('web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql');
const originalWriter = read('original/web/ajax/enviarInscripcio.php');
const driveWriter = read('codi-drive/web-actual/ajax/enviarInscripcio.php');

let checks = 0;
function check(ok, label) {
  assert.ok(ok, 'UC020d postmerge contract: ' + label);
  checks++;
}

check(index.includes('](' + specName + ')') && index.includes('](' + umlName + ')'),
  'UC020 index links both UC020d canonical documents');
check(spec.includes('main@2257d198e81bf408697a80a2d7fa8530ca269153'),
  'spec pins audited main baseline');
check(uml.includes('main@2257d198e81bf408697a80a2d7fa8530ca269153'),
  'UML pins same audited baseline');
check(spec.includes('SUPERADA PER A UC-020d') && uml.includes('SUPERADA PER A UC-020d'),
  'historic proposed postpayment consumption explicitly superseded');
check(spec.includes('NO EXECUTATS') && spec.includes('PENDENTS'),
  'environment verification not inferred from merged code');
check(spec.includes('#956') && spec.includes('#1052') && spec.includes('#1115'),
  'owner PR boundaries recorded rather than copied');

const diagrams = [...uml.matchAll(/^~~~(mermaid|plantuml)\s*\n([\s\S]*?)^~~~\s*$/gm)];
const kinds = diagrams.filter(d => d[1] === 'mermaid').map(d => d[2].trim().split(/\s+/)[0]);
check(diagrams.length === 10, 'one PlantUML and nine Mermaid diagrams');
check(diagrams.filter(d => d[1] === 'plantuml').length === 1,
  'formal use case diagram');
check(kinds.filter(k => k === 'flowchart').length === 3,
  'use case equivalent, activity and component flowcharts');
check(kinds.filter(k => k === 'sequenceDiagram').length === 3,
  'single/ACUM0, ACUM1 and PAY/SIF sequences');
check(kinds.includes('classDiagram') && kinds.includes('stateDiagram-v2') &&
  kinds.includes('erDiagram'), 'class, state and logical ER views');
for (const d of diagrams.filter(d => d[2].trim().startsWith('sequenceDiagram'))) {
  const opened = (d[2].match(/^\s*(?:alt|opt|loop|par|critical)\b/gm) || []).length;
  const closed = (d[2].match(/^\s*end\s*$/gm) || []).length;
  check(opened === closed, 'sequence conditional blocks balanced');
}
for (const name of [
  'CourseRegistrationPriceGuard', 'CourseRegistrationPromotionGuard',
  'CoursePromotionClaimFingerprint', 'CoursePromotionSequentialQuote',
  'CourseTemporalStackedSnapshotEnrollment', 'Uc107EnrollmentReceipt',
  'LegacyCourseSnapshotRepository', 'TemporalCourseInvoiceSnapshotGuard',
  'LegacyCourseInvoicePayloadBuilder']) {
  check(uml.includes(name), 'runtime class in UML: ' + name);
}
check(coupon.includes('validateStackedUnique(') && coupon.includes('claimUnique('),
  'single and stacked guards implemented');
check(coupon.includes('FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE') &&
  coupon.includes('AND USED = 0 AND ACUM = ?'),
  'one-use code has a row lock and conditional CAS');
check(coupon.includes('CoursePromotionClaimFingerprint::matches($proof, $latest)'),
  'locked rule cannot change silently');
check(coupon.includes('assertCourseTariffBinding(') &&
  coupon.includes('FROM curs') && coupon.includes('FOR SHARE'),
  'course to tariff proof is protected');
check(price.includes('COURSE_PRICE_CHANGED_RECONFIRM') &&
  price.includes('COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED'),
  'server comparison and zero-net failure before checkout');
check(price.includes('validateStackedUnique('),
  'ACUM1 uses temporal net, not caller amount');
const begin = writer.indexOf('$connexio->beginTransaction();');
const claim = writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(');
const insert = writer.indexOf('INSERT INTO inscripcions');
const freeze = writer.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(');
const done = writer.indexOf('$uc107Attempt->complete(');
const commit = writer.indexOf('$connexio->commitTransaction();');
check(begin >= 0 && begin < claim && claim < insert && insert < freeze &&
  freeze < done && done < commit,
  'claim + inscription + double snapshot + receipt share outer transaction');
check(writer.includes('$connexio->rollbackTransaction();'),
  'failed transaction has rollback path');
check(pair.includes('function insertPair('), 'double frozen evidence has one entrypoint');
check(preview.includes("REQUEST_METHOD") && preview.includes("!== 'POST'") &&
  personal.includes('function render('),
  'personal preview is POST-only with a privacy-sensitive renderer');
check(meeting.includes('MeetingPromotionPreview::fromRow('),
  'MEETING flow remains separate and read-only');
check(sif.includes('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') &&
  fiscal.includes('assertTrustedStackedComponents('),
  'PAY explicitly gates and validates stacked commercial evidence');
check(temporalDdl.includes('RULE_FINGERPRINT') &&
  stackedDdl.includes('COUPON_ROW_FINGERPRINT') &&
  stackedDdl.includes('QUOTE_FINGERPRINT'),
  'model records actual immutable fingerprint columns');
check(originalWriter.includes('UPDATE promocions SET USED = 1 WHERE CODI_DESCOMPTE = ?') &&
  driveWriter.includes('UPDATE promocions SET USED = 1 WHERE CODI_DESCOMPTE = ?'),
  'unsafe legacy unconditional claim is recognized only as historic');

console.log('PASS UC020d postmerge documentation/source contract ' + checks +
  '/' + checks + ' (static only; no SQL, HTTP, Redsys or deployment)');
