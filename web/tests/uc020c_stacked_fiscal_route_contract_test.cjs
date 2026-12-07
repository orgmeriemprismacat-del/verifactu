'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-020c/020d: static wiring regression only; it does NOT execute PHP,
// MySQL, Redsys, invoices, SMTP, AEAT, flags or a deployed WEB/PAY checkout.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const repo = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const temporal = read('sif/src/Repository/TemporalCourseSnapshotReader.php');
const stacked = read('sif/src/Repository/TemporalCourseStackedSnapshotReader.php');
const policy = read('sif/src/Repository/TemporalCourseStackedSnapshotPolicy.php');
const builder = read('sif/src/Service/LegacyCourseInvoicePayloadBuilder.php');
const guard = read('sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php');
const config = read('sif/config/environments/development.runtime-secrets.example.ini');
const wf = read('.github/workflows/uc020cd-stacked-offline.yml');
let n = 0;
const check = (yes, label) => { assert.ok(yes, label); ++n; };
check(repo.includes("getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED') === '1'")
  && repo.includes("getenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED') === '1'"),
  'legacy and temporal fiscal flags remain separately mandatory');
check(repo.includes("getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') === '1'"),
  'composite fiscal reader requires an independent opt-in');
check(guard.includes("getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') !== '1'"),
  'final builder also refuses a composite payload with flag OFF');
check(config.split('\n').filter(s =>
  s === 'SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"').length === 1,
  'one explicit OFF entry in non-secret DEV reference');
check(!config.includes('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="1"'),
  'DEV reference never enables the composite fiscal path');
check(repo.includes('new TemporalCourseSnapshotReader())->load(')
  && repo.includes('new TemporalCourseStackedSnapshotReader())->loadOptional('),
  'SIF reads the original temporal proof before the optional stacked source');
check(repo.includes('TemporalCourseStackedSnapshotPolicy::fromRows('),
  'SIF uses original+coupon rows to validate a composite proof');
check(repo.includes('return TemporalCourseSnapshotPolicy::fromRow('),
  'genuine temporal-only legacy branch is preserved');
check(stacked.includes('function loadOptional(')
  && stacked.includes('return is_array($row) ? $row : null;'),
  'optional read distinguishes a genuinely empty successful result');
check(stacked.includes('if ($stmt->fetch(\\PDO::FETCH_ASSOC) !== false)')
  && stacked.includes('Stacked promotion WEB snapshot ambiguous'),
  'duplicate composite rows fail closed');
check(stacked.includes('catch (\\PDOException')
  && stacked.includes('Stacked promotion WEB snapshot unavailable'),
  'missing table or grants never becomes an empty discount');
check(!repo.includes('UPDATE course_enrollment_stacked_coupon_snapshot')
  && !stacked.includes('FROM promocions')
  && !stacked.includes('FROM descomptes'),
  'fiscal proof reader does not mutate/read mutable discount catalogs');
check(policy.includes("['components'") || policy.includes("'components' => ["),
  'verified policy exports separate first and second reductions');
check(builder.indexOf('TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot)')
  > builder.indexOf('public function build(array $snapshot)'),
  'final guarded fiscal builder validates before building lines');
check(guard.includes('public static function assertTrustedStackedComponents(')
  && guard.includes('count($components) !== 2')
  && guard.includes('array_is_list($components)'),
  'two components are mandatory and ordered');
check(guard.includes('self::isExactTemporalType(')
  && guard.includes('intdiv($firstNet * $pct + 50, 100) !== $second'),
  'fiscal guard rejects coerced category and wrong sequential arithmetic');
check(guard.includes('$first + $second !== $total')
  && guard.includes('$base - $total !== $net'),
  'sum of components exactly reconciles gross and enrolled NET');
check(guard.includes("($temporal['origin'] ?? null) !== 'PROMOCIO_TEMPORAL'")
  && guard.includes("($coupon['origin'] ?? null) !== 'CODI_PROMO'"),
  'separate commercial origins checked');
check(guard.includes('Stacked installment requires frozen contract total'),
  'part-paid future receipts require immutable contract total');
check(builder.includes('CourseInstallmentDiscountComponentsAllocator')
  && builder.includes('InvoiceDiscountLineSplitter'),
  'fiscal builder can allocate each negative line without duplicating coverage');
for (const test of [
  'Uc020cStackedFiscalGuardOfflineTest.php',
  'Uc020cStackedRepositoryRoutingOfflineTest.php',
  'Uc020cStackedSnapshotReaderOfflineTest.php',
]) {
  check(wf.includes('php sif/tests/Offline/' + test),
    'offline workflow references exact PHP test ' + test);
}
check(!repo.includes('putenv(') && !guard.includes('putenv('),
  'runtime source never silently changes environment flags');
console.log('UC020cStackedFiscalRouteContract: ' + n
  + ' static PASS; PHP/DB/SMTP/Redsys/AEAT/E2E not executed');
