'use strict';
// UC-020d: inspection-only gate for reconciling #978 (ACUM calculation +
// immutable double snapshot) with #1052 (atomic claim) and PAY/SIF.
// DO NOT use this static gate as approval to flip flags, migrate, merge, or
// process a payment. It diagnoses missing source and wiring without writing.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');

const required = Object.freeze({
  owner_web: [
    'web/inc/CoursePromotionSequentialQuote.php',
    'web/inc/CourseTemporalPromotionProof.php',
    'web/inc/CourseTemporalPromotionEnrollment.php',
    'web/inc/CourseTemporalStackedEvidence.php',
    'web/inc/CourseTemporalStackedSnapshotEnrollment.php',
    'web/inc/CourseTemporalStackedCheckoutPlan.php',
  ],
  owner_sif: [
    'sif/src/Repository/TemporalCourseSnapshotPolicy.php',
    'sif/src/Repository/TemporalCourseSnapshotReader.php',
    'sif/src/Repository/TemporalCourseStackedSnapshotPolicy.php',
    'sif/src/Repository/TemporalCourseStackedSnapshotReader.php',
    'sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php',
  ],
  governance: [
    '00-control/01-governanca/DEC-UC020C-2026-10-17-02.md',
  ],
  schema: [
    'web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql',
    'web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql',
  ],
  offline_tests: [
    'web/tests/uc020c_sequential_quote_offline_test.php',
    'web/tests/uc020c_stacked_writer_mysqli_offline_test.php',
    'sif/tests/Offline/Uc020cStackedSnapshotParityOfflineTest.php',
    'sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php',
  ],
});
// Main@66495067d3dc8b65868de3b5e1a017ceb46eca06 owns these paths.
// The UC020d branch must not silently erase already-integrated runtime files
// while merging the shared WEB/PAY packaging manifest. These are not UC020d
// implementations or permissions to change UC019's owned runtime.
const mainBaselineRuntime = Object.freeze({
  sifFiles: [
    'src/Service/UsocDeniedPrismaStudentDecisionPolicy.php',
    'src/Service/UsocPrismaStudentCheckoutStatePolicy.php',
    'src/Service/UsocDeniedOrdinaryPricePolicy.php',
    'src/Service/UsocDeniedOfferCheckoutProof.php',
    'src/Aeat/AeatRecipientCountryCatalog.php',
    'src/Service/FiscalRecipientIdentificationBoundary.php',
    'src/Service/FiscalTextXmlGuard.php',
    'src/Service/SpanishNifControlDiagnostic.php',
  ],
  webRuntimeFiles: [
    'inc/Uc019AffiliateEnrollmentPriceFreeze.php',
    'inc/Uc019DeniedOfferConsentPolicy.php',
    'inc/Uc019DeniedWebOfferGuard.php',
  ],
});
const manifestRuntime = [
  'inc/CoursePromotionSequentialQuote.php',
  'inc/CourseTemporalPromotionProof.php',
  'inc/CourseTemporalPromotionEnrollment.php',
  'inc/CourseTemporalStackedEvidence.php',
  'inc/CourseTemporalStackedSnapshotEnrollment.php',
  'inc/CourseTemporalStackedCheckoutPlan.php',
];
function inspect(read, exists) {
  const missingSources = [];
  for (const [group, files] of Object.entries(required)) {
    for (const p of files) {
      if (!exists(p)) missingSources.push(group + ':' + p);
    }
  }
  const blockers = [];
  const webWriter = read('web/ajax/enviarInscripcio.php');
  const webCouponGuard = read('web/inc/CourseRegistrationPromotionGuard.php');
  const sifRepo = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
  const sifGuard = read('sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php');
  const deployment = read('sif/config/pay-domain-deployment.json');
  if ([webWriter, webCouponGuard, sifRepo, sifGuard, deployment].some(x => x === null)) {
    blockers.push('CORE_RUNTIME_OR_MANIFEST_UNREADABLE');
  }
  const claim = webWriter?.indexOf('CourseRegistrationPromotionGuard::claimUnique(') ?? -1;
  const pair = webWriter?.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(') ?? -1;
  const commit = webWriter?.indexOf('$connexio->commitTransaction();') ?? -1;
  const begin = webWriter?.indexOf('$connexio->beginTransaction();') ?? -1;
  if (!(begin >= 0 && claim > begin && pair > claim && commit > pair)) {
    blockers.push('WEB_COMPOSITE_NOT_WRITTEN_AFTER_CAS_BEFORE_COMMIT');
  }
  // Real integrated code must revalidate the coupon's ACUM value and full
  // fingerprint on the locked row, with a one-use SQL CAS in UC107's txn.
  if (!webCouponGuard?.includes('CourseTemporalStackedCheckoutPlan::quote(')
    || !webCouponGuard.includes('FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE')
    || !webCouponGuard.includes('AND USED = 0 AND ACUM = ?')
    || !webCouponGuard.includes("bind_param('isi', $id, $code, $expectedAcum)")
    || !webCouponGuard.includes('CoursePromotionClaimFingerprint::matches(')) {
    blockers.push('WEB_ACUM1_CAS_CONTRACT_NOT_INTEGRATED');
  }
  const webPriceGuard = read('web/inc/CourseRegistrationPriceGuard.php');
  if (!webPriceGuard?.includes('CourseTemporalStackedCheckoutPlan::assertReadyBeforeSideEffects(')
    || !webPriceGuard.includes("getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1'")
    || !webPriceGuard.includes('CourseTemporalPromotionEnrollment::selectedProof(')
    || !webWriter?.includes('CourseTemporalStackedCheckoutPlan::freezeAfterClaim(')) {
    blockers.push('WEB_STACKED_PRE_IDPAG_AND_FREEZE_NOT_INTEGRATED');
  }
  if (!sifRepo?.includes('TemporalCourseStackedSnapshotReader')
    || !sifRepo.includes('TemporalCourseStackedSnapshotPolicy::fromRows')) {
    blockers.push('SIF_COMPOSITE_READER_NOT_ROUTED');
  }
  // The existing guard rejects components. Require an explicit trusted-source
  // check from the eventual integration before permitting composed discount lines.
  if (!sifGuard?.includes('assertTrustedStackedComponents(')) {
    blockers.push('SIF_TRUSTED_COMPOSITE_FISCAL_GUARD_NOT_INTEGRATED');
  }
  let manifest;
  try { manifest = JSON.parse(deployment ?? ''); }
  catch { blockers.push('RELEASE_MANIFEST_INVALID'); }
  if (manifest) {
    // Verify the WHOLE physical release tree, not just the named UC-020
    // helpers. A manifest entry whose source is absent makes the bundle
    // invalid even if every UC020d-specific path exists. This caught ten
    // missing main-owned UC019/UC106/REDSYS source files on this draft.
    for (const [section, sourceRoot] of [
      ['sifFiles', 'sif/'],
      ['webFiles', 'web/'],
      ['webRuntimeFiles', 'web/'],
    ]) {
      const items = manifest[section];
      if (!Array.isArray(items)) {
        blockers.push('RELEASE_MANIFEST_SECTION_INVALID:' + section);
        continue;
      }
      const seen = new Set();
      for (const item of items) {
        if (typeof item !== 'string' || item === ''
          || !item.split('/').every(segment =>
            segment !== '.' && segment !== '..'
            && /^[A-Za-z0-9_.-]+$/.test(segment))) {
          blockers.push('RELEASE_MANIFEST_PATH_INVALID:' + section);
          continue;
        }
        if (seen.has(item)) {
          blockers.push('RELEASE_MANIFEST_DUPLICATE:' + section + ':' + item);
        }
        seen.add(item);
        if (!exists(sourceRoot + item)) {
          blockers.push('RELEASE_MANIFEST_SOURCE_ABSENT:' + section + ':' + item);
        }
      }
    }
    const entries = [...(manifest.webFiles || []), ...(manifest.webRuntimeFiles || [])];
    for (const runtime of manifestRuntime) {
      if (entries.filter(v => v === runtime).length !== 1) {
        blockers.push('MANIFEST_DEPENDENCY_NOT_ONCE:' + runtime);
      }
    }
    for (const [section, paths] of Object.entries(mainBaselineRuntime)) {
      const sectionEntries = manifest[section] || [];
      const sourceRoot = section === 'sifFiles' ? 'sif/' : 'web/';
      for (const runtime of paths) {
        if (sectionEntries.filter(v => v === runtime).length !== 1
          || !exists(sourceRoot + runtime)) {
          blockers.push('MAIN_RUNTIME_NOT_RECONCILED:' + section + ':' + runtime);
        }
      }
    }
  }
  const webTemplate = read('web/inc/development-php-process.environment.example.txt');
  const sifTemplate = read('sif/config/environments/development.runtime-secrets.example.ini');
  if (!webTemplate?.split('\n').includes('WEB_COURSE_STACKED_PROMOTION_ENABLED=0')
    || !sifTemplate?.split('\n').includes('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"')) {
    blockers.push('STACKED_FLAG_DEFAULTS_NOT_OFF');
  }
  if (webWriter?.includes("putenv('WEB_COURSE_STACKED")
    || sifRepo?.includes("putenv('SIF_COURSE_STACKED")) {
    blockers.push('ILLEGAL_IMPLICIT_FLAG_ACTIVATION');
  }
  return {
    uc: 'UC-020d',
    target: 'ACUM=1 two-component frozen checkout and fiscal read',
    code_ready: missingSources.length === 0 && blockers.length === 0,
    environment_verified: false,
    flags_activated: false,
    missing_sources: missingSources,
    blockers,
  };
}
function run(argv, io = { stdout: console.log, stderr: console.error }) {
  const strict = argv.length === 1 && argv[0] === '--require-integrated';
  if (!(argv.length === 0 || strict)) {
    io.stderr('UC020d integration gate: use no options or --require-integrated');
    return 2;
  }
  const read = p => {
    try { return fs.readFileSync(path.join(root, p), 'utf8'); }
    catch { return null; }
  };
  const exists = p => fs.existsSync(path.join(root, p));
  const result = inspect(read, exists);
  io.stdout(JSON.stringify(result, null, 2));
  // Merely having matching source does not certify a live environment.
  return strict && !result.code_ready ? 2 : 0;
}
module.exports = { inspect, run, required, manifestRuntime, mainBaselineRuntime };
if (require.main === module) process.exitCode = run(process.argv.slice(2));
