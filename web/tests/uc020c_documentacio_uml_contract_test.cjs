'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Documentation/source contract only. NO SQL, HTTP, SMTP, Redsys, SIF or AEAT.
// Run from repository root: node web/tests/uc020c_documentacio_uml_contract_test.cjs
// This is NOT a Mermaid/PlantUML visual renderer nor an end-to-end test.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
const base = 'documentacio/04-casos-us/UC-020/';
const umlFile = base + 'uc-020c-uml-integrat-main-2026-10-17.md';
const specFile = base + 'uc-020c-fitxa-funcional-vigent-2026-10-17.md';
const uml = read(umlFile), spec = read(specFile), index = read(base + 'README.md');
const price = read('web/inc/CourseRegistrationPriceGuard.php');
const coupon = read('web/inc/CourseRegistrationPromotionGuard.php');
const writer = read('web/ajax/enviarInscripcio.php');
const temporal = read('web/inc/CourseTemporalPromotionEnrollment.php');
const stacked = read('web/inc/CourseTemporalStackedSnapshotEnrollment.php');
const sif = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const fiscal = read('sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php');
const migration = read('web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql');

let count=0;
function check(condition, label) {
  assert.ok(condition, 'UC020c UML contract: ' + label);
  count++;
}
const fences = [...uml.matchAll(/^```(plantuml|mermaid)\s*\n([\s\S]*?)^```\s*$/gm)];
const mermaid = fences.filter(f=>f[1]==='mermaid').map(f=>f[2]);
const kinds = mermaid.map(s=>(s.trim().split(/\s/)[0]));
check(fences.length===11 && mermaid.length===10, 'one proper usecase PlantUML plus ten GitHub Mermaid diagrams');
check(kinds.filter(x=>x==='flowchart').length===3, 'usecase GitHub activity and component views');
check(kinds.filter(x=>x==='sequenceDiagram').length===4, 'three WEB variants and PAY/SIF sequence');
check(kinds.filter(x=>x==='classDiagram').length===1, 'runtime class diagram');
check(kinds.filter(x=>x==='stateDiagram-v2').length===1, 'state transitions explicitly logical');
check(kinds.filter(x=>x==='erDiagram').length===1, 'logical snapshot data model');
const plant = fences.find(x=>x[1]==='plantuml')?.[2] || '';
check(plant.includes('@startuml') && plant.includes('@enduml') &&
  plant.includes('usecase') && plant.includes('<<include>>') && plant.includes('<<extend>>'),
  'formal UML cases with inclusion/extension');
for (const [i,diagram] of mermaid.entries()) {
  check(diagram.trim().startsWith(kinds[i]) &&
    !diagram.includes('PromotionValidityService') &&
    !diagram.includes('PromotionDecisionRepository'),
    'diagram '+(i+1)+' has a supported type, no fictitious proposed runtime');
  if (kinds[i]==='sequenceDiagram') {
    const open = (diagram.match(/^\s*(?:alt|opt|loop|par|critical)\b/gm)||[]).length;
    const end = (diagram.match(/^\s*end\s*$/gm)||[]).length;
    check(open===end, 'sequence '+(i+1)+' alt/opt blocks balanced');
  }
}
check(index.includes('](uc-020c-uml-integrat-main-2026-10-17.md)') &&
  index.includes('](uc-020c-fitxa-funcional-vigent-2026-10-17.md)'),
  'UC-020 README links canonical UML and functional contract');
check(spec.includes('IMPLEMENTAT I INTEGRAT A MAIN') &&
  spec.includes('PENDENT DE VERIFICACIÓ FINAL CONJUNTA'),
  'implementation distinct from deferred environment verification');
check(uml.includes('ACUM0') && uml.includes('ACUM1') &&
  uml.includes('TIPUS=15') && uml.includes('Redsys KO'),
  'branches and recovery represented');
check(uml.toUpperCase().includes('COURSE_ENROLLMENT_TEMPORAL_SNAPSHOT') &&
  uml.toUpperCase().includes('COURSE_ENROLLMENT_STACKED_COUPON_SNAPSHOT') &&
  uml.toUpperCase().includes('COURSE_ENROLLMENT_PRICING_SNAPSHOT'),
  'temporal, composite and replacement evidence all present');
check(uml.includes('No hi ha un snapshot temporal') &&
  uml.includes('ACUM0'),
  'discarded discount not falsely recorded as second applied discount');
for (const name of ['CourseRegistrationPriceGuard','CourseRegistrationPromotionGuard',
  'CoursePromotionSequentialQuote','CourseTemporalPromotionProof',
  'CourseTemporalPromotionEnrollment','CourseTemporalStackedEvidence',
  'CourseTemporalStackedSnapshotEnrollment','LegacyCourseSnapshotRepository',
  'TemporalCourseStackedSnapshotPolicy','TemporalCourseInvoiceSnapshotGuard',
  'LegacyCourseInvoicePayloadBuilder']) {
  check(uml.includes(name), 'documented runtime PHP class '+name);
}
check(price.includes('function validate(') && price.includes('if ($type === 15)'),
  'WEB price authority and TYPE15 eligibility exist');
check(coupon.includes('function validateStackedUnique(') &&
  coupon.includes('function claimUnique(') &&
  coupon.includes('function insertPriceSnapshot('),
  'real coupon validate, CAS and single snapshot methods');
check(writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(') <
  writer.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(') &&
  writer.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(') <
  writer.indexOf('$uc107Attempt->complete('),
  'real UC107 claim, pair and durable receipt ordering');
check(writer.includes('CourseRegistrationPromotionGuard::insertPriceSnapshot(') &&
  writer.includes('} elseif ($hasPromotion)'),
  'coupon replacement persists ONE price snapshot');
check(temporal.includes('function selectedProof(') &&
  stacked.includes('function insertPair(') &&
  !stacked.includes('->commit('),
  'two WEB writer services and no independent transaction commit');
check(sif.includes('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') &&
  fiscal.includes('assertTrustedStackedComponents('),
  'strict fiscal reader and final guard match diagrams');
check(migration.includes('PRIMARY KEY (ID_INSC)') &&
  migration.includes('CREATE TRIGGER trg_uc020c_stack_no_update'),
  'UML frozen schema, primary key and immutability hooks are versioned');
check(spec.includes('Hash no és signatura') ||
  spec.includes('Hash no és signatura ni permís'),
  'fingerprint described as correlation, not fiscal authority');
console.log('UC020cDocumentationUmlContract: '+count+
  ' PASS (source/diagram consistency only; rendering, SQL and E2E NOT EXECUTED)');
