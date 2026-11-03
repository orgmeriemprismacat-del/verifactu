'use strict';
// Non-invasive release guard while the verified WEB-to-SIF balance bridge is absent.
// Never substitutes for integration tests, authorization proof, PHP or MySQL E2E.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.join(__dirname, '..');
const read = rel => fs.readFileSync(sourcePath(path.join(root, rel)), 'utf8');
const policy = read('inc/CourseRegistrationDevActivation.php');
const ui = read('InscripcioCurs.php');
const server = read('ajax/enviarInscripcio.php');
const priceGuard = read('inc/CourseRegistrationPriceGuard.php');
const sif = fs.readFileSync(path.join(root, '../sif/public/api/students/economics.php'), 'utf8');
const summary = fs.readFileSync(path.join(root, '../sif/src/Service/StudentBalanceSummaryService.php'), 'utf8');
const studentPortal = fs.readFileSync(path.join(root, '../intranet-alumne/inc/CampusPaymentSession.php'), 'utf8');

assert.ok(policy.includes("return self::creditBalanceModeFromEnvironment() === 'simulation';"),
  'real mode must not reuse simulation UI');
assert.ok(ui.includes('CourseRegistrationDevActivation::previewFromEnvironment()') &&
  ui.includes("data-credit-source='simulation'"),
  'only explicit fake DEV balance may be rendered');
assert.ok(ui.includes("data-credit-preview-cents='3500'"),
  'current preview amount is synthetic and fixed');
assert.ok(server.includes("$creditRequested !== '0' || $creditSelected !== '' || $creditAmount !== ''"),
  'server must reject all browser credit submissions');
assert.ok(priceGuard.includes('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE'),
  'authoritative checkout must refuse credit');
assert.ok(sif.includes('InternalApiAuthenticator') &&
  sif.includes('InternalStudentEconomicScopeResolver') &&
  sif.includes("'POST'"),
  'existing student economic API is protected and internal');
assert.ok(summary.includes('public function byIdentity(') &&
  summary.includes("FROM credit_balance"),
  'existing summary reads by identity, not validated WEB holder proof');
assert.ok(studentPortal.includes('CampusPaymentSession') &&
  studentPortal.includes('isloggedin()') &&
  studentPortal.includes('PRISMA_CAMPUS_EXPECTED_ORIGIN'),
  'Moodle proof belongs to the protected campus host');
console.log('Web credit REAL no-go contract PASS (static, not browser or SIF E2E)');
