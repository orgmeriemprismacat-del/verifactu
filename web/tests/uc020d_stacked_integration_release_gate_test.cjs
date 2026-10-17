'use strict';
// Deterministic offline fixtures for the read-only cross-PR integration gate.
// This tests metadata/source wiring, NOT claim or invoice execution.
const assert = require('node:assert/strict');
const { inspect, run, required, manifestRuntime, mainBaselineRuntime } =
  require('./uc020d_stacked_integration_release_gate.cjs');
let checks = 0;
function check(value, label) {
  assert.ok(value, label);
  ++checks;
}
const manifest = entries => JSON.stringify({
  sifFiles: mainBaselineRuntime.sifFiles,
  webFiles: [],
  webRuntimeFiles: [...entries, ...mainBaselineRuntime.webRuntimeFiles],
});
const integrated = {
  'web/ajax/enviarInscripcio.php':
    '$connexio->beginTransaction();\n'
    + 'CourseRegistrationPromotionGuard::claimUnique(\n'
    + 'CourseTemporalStackedCheckoutPlan::freezeAfterClaim(\n'
    + 'CourseTemporalStackedSnapshotEnrollment::insertPair(\n'
    + '$connexio->commitTransaction();',
  'web/inc/CourseRegistrationPromotionGuard.php':
    'CourseTemporalStackedCheckoutPlan::quote('
    + 'FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE'
    + 'AND USED = 0 AND ACUM = ?'
    + "bind_param('isi', $id, $code, $expectedAcum)"
    + 'CoursePromotionClaimFingerprint::matches(',
  'web/inc/CourseRegistrationPriceGuard.php':
    'CourseTemporalStackedCheckoutPlan::assertReadyBeforeSideEffects('
    + "getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1'"
    + 'CourseTemporalPromotionEnrollment::selectedProof(',
  'web/inc/development-php-process.environment.example.txt':
    'WEB_COURSE_STACKED_PROMOTION_ENABLED=0',
  'sif/config/environments/development.runtime-secrets.example.ini':
    'SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"',
  'sif/src/Repository/LegacyCourseSnapshotRepository.php':
    'TemporalCourseStackedSnapshotReader '
    + 'TemporalCourseStackedSnapshotPolicy::fromRows',
  'sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php':
    'assertTrustedStackedComponents(',
  'sif/config/pay-domain-deployment.json': manifest(manifestRuntime),
};
for (const group of Object.values(required)) {
  for (const file of group) {
    if (!Object.hasOwn(integrated, file)) integrated[file] = 'source placeholder';
  }
}
for (const [section, paths] of Object.entries(mainBaselineRuntime)) {
  const prefix = section === 'sifFiles' ? 'sif/' : 'web/';
  for (const p of paths) integrated[prefix + p] = 'already integrated on main';
}
function audit(files) {
  return inspect(p => files[p] ?? null, p => Object.hasOwn(files, p));
}
const good = audit(integrated);
check(good.code_ready, 'source-only reference bundle meets all gates');
check(!good.environment_verified && !good.flags_activated,
  'even source-complete never claims environment readiness');
check(good.missing_sources.length === 0 && good.blockers.length === 0,
  'complete source and wiring inventory is clean');
const gone = { ...integrated };
delete gone['web/inc/CourseTemporalStackedEvidence.php'];
check(!audit(gone).code_ready, 'required immutable source missing blocks');
check(audit(gone).missing_sources.some(s => s.includes('CourseTemporalStackedEvidence')),
  'missing source identified by exact path');
const missingMainFile = { ...integrated };
delete missingMainFile['web/' + mainBaselineRuntime.webRuntimeFiles[0]];
check(audit(missingMainFile).blockers.some(s => s.startsWith('MAIN_RUNTIME_NOT_RECONCILED:')),
  'main runtime source absent from staging is blocked');
const missingMainManifest = { ...integrated,
  'sif/config/pay-domain-deployment.json': JSON.stringify({
    sifFiles: mainBaselineRuntime.sifFiles.slice(1),
    webFiles: [],
    webRuntimeFiles: [...manifestRuntime, ...mainBaselineRuntime.webRuntimeFiles],
  }),
};
check(!audit(missingMainManifest).code_ready,
  'already-integrated SIF dependency cannot disappear from staged manifest');
// A source not among the named UC020d dependencies still invalidates the
// complete release; this protected main-owned UC019/106/SIF dependencies.
const absentOther = { ...integrated,
  'sif/config/pay-domain-deployment.json': JSON.stringify({
    sifFiles: [...mainBaselineRuntime.sifFiles, 'src/OtherMainRuntime.php'],
    webFiles: [],
    webRuntimeFiles: [...manifestRuntime, ...mainBaselineRuntime.webRuntimeFiles],
  }),
};
check(audit(absentOther).blockers.includes(
  'RELEASE_MANIFEST_SOURCE_ABSENT:sifFiles:src/OtherMainRuntime.php'
), 'release rejects missing unlisted source anywhere in the manifest');
const duplicateOther = { ...integrated,
  'sif/config/pay-domain-deployment.json': JSON.stringify({
    sifFiles: [...mainBaselineRuntime.sifFiles, mainBaselineRuntime.sifFiles[0]],
    webFiles: [],
    webRuntimeFiles: [...manifestRuntime, ...mainBaselineRuntime.webRuntimeFiles],
  }),
};
check(audit(duplicateOther).blockers.some(x =>
  x.startsWith('RELEASE_MANIFEST_DUPLICATE:sifFiles:')),
  'duplicated non-UC020 source blocks package');
const traversal = { ...integrated,
  'sif/config/pay-domain-deployment.json': JSON.stringify({
    sifFiles: [...mainBaselineRuntime.sifFiles, '../private/credentials.php'],
    webFiles: [],
    webRuntimeFiles: [...manifestRuntime, ...mainBaselineRuntime.webRuntimeFiles],
  }),
};
check(audit(traversal).blockers.includes('RELEASE_MANIFEST_PATH_INVALID:sifFiles'),
  'manifest cannot escape source roots');
const noAtomic = { ...integrated,
  'web/ajax/enviarInscripcio.php': '$connexio->beginTransaction();\n'
    + 'CourseRegistrationPromotionGuard::claimUnique(\n'
    + '$connexio->commitTransaction();' };
check(audit(noAtomic).blockers.includes('WEB_COMPOSITE_NOT_WRITTEN_AFTER_CAS_BEFORE_COMMIT'),
  'no atomic pair insert blocks');
const reverseOrder = { ...integrated,
  'web/ajax/enviarInscripcio.php':
    '$connexio->beginTransaction();\n'
    + 'CourseTemporalStackedSnapshotEnrollment::insertPair(\n'
    + 'CourseRegistrationPromotionGuard::claimUnique(\n'
    + '$connexio->commitTransaction();' };
check(!audit(reverseOrder).code_ready, 'pair before claim is blocked');
const noCas = { ...integrated,
  'web/inc/CourseRegistrationPromotionGuard.php': 'SELECT FOR UPDATE' };
check(audit(noCas).blockers.includes('WEB_ACUM1_CAS_CONTRACT_NOT_INTEGRATED'),
  'the trusted ACUM claim contract is mandatory');
const noRead = { ...integrated,
  'sif/src/Repository/LegacyCourseSnapshotRepository.php':
    'TemporalCourseSnapshotReader' };
check(audit(noRead).blockers.includes('SIF_COMPOSITE_READER_NOT_ROUTED'),
  'SIF must route both immutable sources');
const noFiscal = { ...integrated,
  'sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php':
    "array_key_exists('components', $discount)" };
check(audit(noFiscal).blockers.includes('SIF_TRUSTED_COMPOSITE_FISCAL_GUARD_NOT_INTEGRATED'),
  'fiscal builder rejection not mislabeled as implementation');
const duplicate = { ...integrated,
  'sif/config/pay-domain-deployment.json':
    manifest([...manifestRuntime, manifestRuntime[0]]) };
check(audit(duplicate).blockers.some(s => s.startsWith('MANIFEST_DEPENDENCY_NOT_ONCE:')),
  'duplicate runtime manifest is blocked');
const omitted = { ...integrated,
  'sif/config/pay-domain-deployment.json': manifest(manifestRuntime.slice(1)) };
check(!audit(omitted).code_ready, 'omitted runtime dependency blocks');
const unreadable = { ...integrated,
  'sif/config/pay-domain-deployment.json': '{' };
check(audit(unreadable).blockers.includes('RELEASE_MANIFEST_INVALID'),
  'invalid JSON blocks static release gate');
const activated = { ...integrated,
  'web/ajax/enviarInscripcio.php':
    integrated['web/ajax/enviarInscripcio.php'] + "\nputenv('WEB_COURSE_STACKED_ON=1')" };
check(audit(activated).blockers.includes('ILLEGAL_IMPLICIT_FLAG_ACTIVATION'),
  'silently enabled flags block release');
check(run(['--invalid'], { stdout: ()=>{}, stderr: ()=>{} }) === 2,
  'unknown arguments are rejected');
console.log('UC020dStackedIntegrationReleaseGate: ' + checks
  + ' synthetic static checks PASS; no DB, invoice, E2E or deploy executed');
