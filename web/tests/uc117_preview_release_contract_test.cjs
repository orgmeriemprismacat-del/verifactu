'use strict';
/**
 * UC-117: offline composition gate for a WEB/PAY release candidate.
 * Requires the owning preview sources to be present in the same checkout.
 * Optional second path is main's manifest: reject accidental drops of main
 * release dependencies while combining #953/#967/#976 and other branches.
 *
 * node web/tests/uc117_preview_release_contract_test.cjs <checkout-root> [baseline-main-manifest.json]
 * No deployment, DB, flags or filesystem mutation.
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(process.argv[2] || path.join(__dirname, '..', '..'));
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
const candidate = [...(manifest.webFiles || []), ...(manifest.webRuntimeFiles || [])];
const counts = new Map();
for (const name of candidate) counts.set(name, (counts.get(name) || 0) + 1);
let passed = 0;
let failed = 0;
const check = (label, ok) => {
  if (ok) { passed++; console.log('PASS ' + label); }
  else { failed++; console.error('FAIL ' + label); }
};
for (const [endpoint, helper] of [
  ['ajax/obtenirCodisPromo.php', 'inc/MeetingPromotionPreview.php'],
  ['ajax/obtenirDadesPromo.php', 'inc/PersonalPromotionPreview.php'],
]) {
  const endpointPath = path.join(root, 'web', endpoint);
  check(helper + ' source exists', fs.existsSync(path.join(root, 'web', helper)));
  check(endpoint + ' requires helper', fs.existsSync(endpointPath)
    && fs.readFileSync(endpointPath, 'utf8').includes(path.basename(helper)));
  check(helper + ' deployed exactly once', counts.get(helper) === 1);
}
const guardPath = path.join(root, 'web/inc/CourseRegistrationPromotionGuard.php');
if (fs.existsSync(guardPath)
  && fs.readFileSync(guardPath, 'utf8').includes('CoursePromotionClaimFingerprint')) {
  const helper = 'inc/CoursePromotionClaimFingerprint.php';
  check('claim fingerprint source exists', fs.existsSync(path.join(root, 'web', helper)));
  check('claim fingerprint deployed exactly once', counts.get(helper) === 1);
}
// Retired 2023 campaign generator performs direct INSERT into promocions.
check('retired campaign writer not deployed', !counts.has('ajax/obtenirCorreusValidsPromo.php'));
const baseline = process.argv[3];
if (baseline) {
  const previous = JSON.parse(fs.readFileSync(path.resolve(baseline), 'utf8'));
  for (const key of ['webFiles', 'webRuntimeFiles', 'sifFiles']) {
    const have = new Set(manifest[key] || []);
    for (const file of new Set(previous[key] || [])) {
      check('preserve main ' + key + '/' + file, have.has(file));
    }
  }
}
console.log('UC117 release composition: ' + passed + ' PASS / ' + failed + ' FAIL');
process.exitCode = failed ? 1 : 0;
