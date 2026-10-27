'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { evaluate, fromRepo, REQUIRED_SIF, REQUIRED_PAY, REQUIRED_WEB } = require('../scripts/check-uc015-pack-release.cjs');
let checks = 0;
function equal(actual, expected) { assert.deepEqual(actual, expected); checks++; }
function yes(value) { assert.ok(value); checks++; }
yes(REQUIRED_SIF.includes('src/Service/PackReturnFiscalProjectionPolicy.php'));
const withoutProjection = evaluate({ sifFiles: REQUIRED_SIF.filter(
  p => p !== 'src/Service/PackReturnFiscalProjectionPolicy.php') }, [...REQUIRED_PAY]);
equal(withoutProjection.ready, false);
equal(withoutProjection.missingSif, ['src/Service/PackReturnFiscalProjectionPolicy.php']);
const complete = evaluate({ sifFiles: [...REQUIRED_SIF] }, [...REQUIRED_PAY]);
equal(complete.ready, true);
equal(complete.status, 'MANIFEST_COMPLETE');
equal(complete.missingSif, []);
equal(complete.missingPay, []);
const missing = evaluate({ sifFiles: [REQUIRED_SIF[0]] }, [REQUIRED_PAY[0]]);
equal(missing.ready, false);
equal(missing.missingSif, REQUIRED_SIF.slice(1));
equal(missing.missingPay, REQUIRED_PAY.slice(1));
yes(!missing.note.includes('authorizes fiscal activation or deployment') === false);
const duplicates = evaluate({ sifFiles: [...REQUIRED_SIF, REQUIRED_SIF[0]] }, [...REQUIRED_PAY]);
equal(duplicates.ready, false);
equal(duplicates.duplicatesSif, true);
const duplicatePay = evaluate({ sifFiles: [...REQUIRED_SIF] }, [...REQUIRED_PAY, REQUIRED_PAY[0]]);
equal(duplicatePay.ready, false);
equal(duplicatePay.duplicatesPay, true);
equal(evaluate({}, []).status, 'INVALID_MANIFEST');
equal(evaluate({ sifFiles: [] }, null).ready, false);
equal(evaluate({ sifFiles: [null] }, []).status, 'INVALID_MANIFEST');
// Regression: a manifest entry without its bytes must never become release-ready.
const fixtureRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'uc015-pack-release-'));
try {
  const put = (scope, relative) => {
    const file = path.join(fixtureRoot, scope, relative);
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, 'fixture\\n');
  };
  const fixtureManifest = {
    sifFiles: [...REQUIRED_SIF],
    webFiles: ['inc/SifLegacySummaryReader.php'],
    webRuntimeFiles: [...REQUIRED_PAY],
  };
  put('sif', 'config/pay-domain-deployment.json');
  put('sif', 'config/pay-web-dependencies.json');
  fs.writeFileSync(path.join(fixtureRoot, 'sif/config/pay-domain-deployment.json'),
    JSON.stringify(fixtureManifest));
  fs.writeFileSync(path.join(fixtureRoot, 'sif/config/pay-web-dependencies.json'),
    JSON.stringify(REQUIRED_PAY));
  for (const p of REQUIRED_SIF) put('sif', p);
  for (const p of REQUIRED_PAY) put('web', p);

  const missingReader = fromRepo(fixtureRoot);
  equal(missingReader.ready, false);
  equal(missingReader.status, 'NO_GO_MISSING_SOURCE_BYTES');
  equal(missingReader.missingSourceWeb, ['inc/SifLegacySummaryReader.php']);
  equal(missingReader.missingSourceSif, []);
  equal(missingReader.missingSourceWebRuntime, []);

  put('web', 'inc/SifLegacySummaryReader.php');
  const completeOnDisk = fromRepo(fixtureRoot);
  equal(completeOnDisk.ready, true);
  equal(completeOnDisk.status, 'MANIFEST_COMPLETE');
  equal(completeOnDisk.missingRequiredWeb, []);

  // A required source omitted from the manifest is not a complete release
  // even if an unlisted copy happens to exist in the source checkout.
  const manifestPath = path.join(fixtureRoot, 'sif/config/pay-domain-deployment.json');
  fs.writeFileSync(manifestPath,
    JSON.stringify({ ...fixtureManifest, webFiles: [] }));
  const undeclaredReader = fromRepo(fixtureRoot);
  equal(undeclaredReader.ready, false);
  equal(undeclaredReader.status, 'NO_GO_MISSING_RELEASE_PATHS');
  equal(undeclaredReader.missingRequiredWeb, REQUIRED_WEB);
  fs.writeFileSync(manifestPath, JSON.stringify(fixtureManifest));

  fs.unlinkSync(path.join(fixtureRoot, 'sif', REQUIRED_SIF[0]));
  const missingSif = fromRepo(fixtureRoot);
  equal(missingSif.ready, false);
  equal(missingSif.missingSourceSif, [REQUIRED_SIF[0]]);

  put('sif', REQUIRED_SIF[0]);
  fs.unlinkSync(path.join(fixtureRoot, 'web', REQUIRED_PAY[0]));
  const missingRuntime = fromRepo(fixtureRoot);
  equal(missingRuntime.ready, false);
  equal(missingRuntime.missingSourceWebRuntime, [REQUIRED_PAY[0]]);
} finally {
  fs.rmSync(fixtureRoot, { recursive: true, force: true });
}

console.log(`UC015 PACK release preflight (pure): ${checks}/${checks} PASS`);
