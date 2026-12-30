'use strict';
// UC-020/020a-d read-only source convergence audit, not a checkout or production GO.
// Run: node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs
//      node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs --require-code-ready
//      node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs --self-test
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const paths = Object.freeze({
  apSql: 'web/inc/buscarAlumnePrisMa.php',
  apPolicy: 'sif/src/Domain/PrismaStudentDiscountPolicy.php',
  preview: 'web/ajax/calcularPreu.php',
  privatePreview: 'web/ajax/obtenirDadesPromo.php',
  writer: 'web/ajax/enviarInscripcio.php',
  promotion: 'web/inc/CourseRegistrationPromotionGuard.php',
  reader: 'sif/src/Repository/LegacyCourseSnapshotRepository.php',
  secretary: 'intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php',
  webFlags: 'web/inc/development-php-process.environment.example.txt',
  sifFlags: 'sif/config/environments/development.runtime-secrets.example.ini',
  sensitiveWeb: 'web/ajax/requestSensitiveDiscountPendingEnrollment.php',
  sensitiveSif: 'sif/public/api/discount-sensitive/stage-pending.php',
  sensitiveIntranet: 'intranet/validar-descomptes-sensibles.php',
});
const inspect = (get) => {
  const x = Object.fromEntries(Object.entries(paths).map(([k, p]) => [k, get(p)]));
  const checks = [
    ['AP_GENERAT_SQL_PARITY', 'UC-020', '#1162',
      x.apSql.includes('GENERAT=1') && x.apPolicy.includes('generatedEqualsOne(')
        && x.apPolicy.includes('if ($statusValue === null)')],
    ['PREVIEW_DOCUMENT_NOT_IN_GET', 'UC-020/020a', '#963',
      !x.preview.includes("$_GET['doc']") && !x.preview.includes('$_REQUEST[\'doc\']')],
    ['SENSITIVE_DISCOUNT_STAGE_WIRED', 'UC-020b', '#973',
      !!x.sensitiveWeb && !!x.sensitiveSif && !!x.sensitiveIntranet],
    ['USOC_P05_NOT_GENERIC_DOCUMENT_WRITER', 'UC-020b / UC-019', 'main',
      x.secretary.includes('UC019SecretaryAccess::assertEnabled()')
        && x.secretary.includes("['REQUEST_METHOD']")],
    ['PROMOTION_PREVIEW_PRIVATE', 'UC-020d', 'main / UC-117',
      x.privatePreview.includes("$_POST['document']")
        && x.privatePreview.includes("$_POST['promo']")],
    ['ACADEMIC_CLAIM_AND_DUAL_PROOF_WIRING', 'UC-020c/d', '#1097 merged',
      x.writer.includes('CourseRegistrationPromotionGuard::claimUnique(')
        && x.writer.includes('CourseTemporalStackedSnapshotEnrollment::insertPair(')
        && x.writer.includes('$connexio->commitTransaction();')
        && x.promotion.includes('public static function validateStackedUnique(')],
    ['SIF_COMPOSED_DISCOUNT_READER', 'UC-020c/d', '#1097 merged',
      x.reader.includes('TemporalCourseStackedSnapshotPolicy::fromRows(')],
    ['EXAMPLE_FLAGS_OFF_NOT_RUNTIME_PROOF', 'UC-020c/d', '#1097 merged',
      ['WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0',
        'WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=0',
        'WEB_COURSE_STACKED_PROMOTION_ENABLED=0'].every(s => x.webFlags.includes(s))
      && ['SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED="0"',
        'SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED="0"',
        'SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"'].every(s => x.sifFlags.includes(s))],
  ].map(([id, uc, owner, ok]) => ({ id, uc, owner, status: ok ? 'PASS' : 'BLOCK' }));
  return {
    scope: 'source-readiness-only',
    source_gate: checks.every(c => c.status === 'PASS') ? 'PASS' : 'NO_GO',
    environment_gate: 'NO_EXECUTAT',
    no_merge_deploy_ddl_ftp_flags: true,
    checks,
  };
};
if (process.argv.includes('--self-test')) {
  const fixture = Object.fromEntries(Object.values(paths).map(p => [p, '']));
  fixture[paths.apSql] = 'GENERAT=1';
  fixture[paths.apPolicy] = 'generatedEqualsOne( if ($statusValue === null)';
  fixture[paths.preview] = '$_POST[\'doc\']';
  fixture[paths.privatePreview] = "$_POST['document'] $_POST['promo']";
  fixture[paths.writer] = 'CourseRegistrationPromotionGuard::claimUnique('
    + ' CourseTemporalStackedSnapshotEnrollment::insertPair('
    + ' $connexio->commitTransaction();';
  fixture[paths.promotion] = 'public static function validateStackedUnique(';
  fixture[paths.reader] = 'TemporalCourseStackedSnapshotPolicy::fromRows(';
  fixture[paths.secretary] = "UC019SecretaryAccess::assertEnabled() ['REQUEST_METHOD']";
  fixture[paths.webFlags] = 'WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0'
    + ' WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=0 WEB_COURSE_STACKED_PROMOTION_ENABLED=0';
  fixture[paths.sifFlags] = [
    'SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED="0"',
    'SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED="0"',
    'SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"',
  ].join(' ');
  for (const p of [paths.sensitiveWeb, paths.sensitiveSif, paths.sensitiveIntranet]) fixture[p] = 'wired';
  const check = data => inspect(p => data[p] || '');
  assert.equal(check(fixture).source_gate, 'PASS');
  const missingPolicy = {...fixture, [paths.apPolicy]: 'truthy('};
  assert.equal(check(missingPolicy).checks[0].status, 'BLOCK');
  const getDocument = {...fixture, [paths.preview]: "$_GET['doc']"};
  assert.equal(check(getDocument).checks[1].status, 'BLOCK');
  const missingSensitive = {...fixture, [paths.sensitiveWeb]: ''};
  assert.equal(check(missingSensitive).checks[2].status, 'BLOCK');
  const missingPair = {...fixture, [paths.writer]: 'CourseRegistrationPromotionGuard::claimUnique('};
  assert.equal(check(missingPair).checks[5].status, 'BLOCK');
  assert.equal(check(missingPair).environment_gate, 'NO_EXECUTAT');
  console.log('UC020CrossVariantAudit self-test: 6/6 PASS (synthetic inputs, no DB)');
} else {
  const data = inspect(p => {
    const absolute = path.join(root, p);
    if (![paths.sensitiveWeb, paths.sensitiveSif, paths.sensitiveIntranet].includes(p)
        && !fs.existsSync(absolute)) throw new Error('Required canonical file absent: ' + p);
    return fs.existsSync(absolute) ? fs.readFileSync(absolute, 'utf8') : '';
  });
  console.log(JSON.stringify(data, null, 2));
  if (process.argv.includes('--require-code-ready') && data.source_gate !== 'PASS') {
    process.exitCode = 1;
  }
}
