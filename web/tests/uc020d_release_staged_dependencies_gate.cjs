'use strict';
/**
 * UC-020d: fail closed when an explicit WEB/PAY manifest references
 * cross-front runtime dependencies that are not yet in this checkout.
 * Does not build, copy, migrate or deploy files.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const required = Object.freeze({
  'inc/CoursePromotionClaimFingerprint.php': '#967',
  'inc/PersonalPromotionPreview.php': 'main (UC-117/#957)',
  'inc/MeetingPromotionPreview.php': '#953',
  'inc/CoursePromotionMailDescription.php': '#1052',
  'templates/inscripcions/enviamentInscripcioCurt.php': 'main + #1052',
  'inc/Uc107EnrollmentMutex.php': 'main (UC-107)',
  'inc/Uc107MysqliEnrollmentMutexStore.php': 'main (UC-107)',
  'inc/Uc107EnrollmentWriteScope.php': 'main (UC-107)',
  'inc/Uc107EnrollmentBatchScope.php': 'main (UC-107)',
  'inc/Uc107EnrollmentReceipt.php': 'main (UC-107)',
  'inc/Uc106EnrollmentAttemptJournal.php': 'main (UC-106)',
  'js1619773569/uc107-request.js': 'main (UC-107)',
});

function evaluate(manifest, isSourceFile) {
  if (!manifest || !Array.isArray(manifest.webFiles)
      || !Array.isArray(manifest.webRuntimeFiles)) {
    throw new Error('UC020D_MANIFEST_SHAPE_INVALID');
  }
  const entries = [...manifest.webFiles, ...manifest.webRuntimeFiles];
  const absent = [];
  const duplicate = [];
  const missing = [];
  for (const [file, owner] of Object.entries(required)) {
    const count = entries.filter(entry => entry === file).length;
    if (count === 0) absent.push({file, owner});
    if (count > 1) duplicate.push({file, owner});
    if (!isSourceFile(file)) missing.push({file, owner});
  }
  return {ready: absent.length === 0 && duplicate.length === 0 && missing.length === 0,
    absent, duplicate, missing};
}

function selfTest() {
  const names = Object.keys(required);
  const make = files => ({webFiles: [], webRuntimeFiles: files});
  const allPresent = () => true;
  assert.equal(evaluate(make(names), allPresent).ready, true);
  assert.deepEqual(evaluate(make(names.slice(1)), allPresent).absent.map(x => x.file), [names[0]]);
  assert.deepEqual(evaluate(make(names), f => f !== names[1]).missing.map(x => x.file), [names[1]]);
  assert.deepEqual(evaluate(make([...names, names[2]]), allPresent).duplicate.map(x => x.file), [names[2]]);
  assert.throws(() => evaluate({webRuntimeFiles: names}, allPresent), /SHAPE_INVALID/);
  console.log('UC020dStagedReleaseGate: 5 pure checks PASS (not a release GO)');
}

if (require.main === module) {
  selfTest();
  if (process.argv.includes('--require-complete')) {
    const root = path.resolve(__dirname, '../..');
    try {
      const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
      const result = evaluate(manifest, relative => {
        const file = path.join(root, 'web', relative);
        try { return fs.statSync(file).isFile(); } catch { return false; }
      });
      if (!result.ready) {
        for (const kind of ['absent', 'duplicate', 'missing']) {
          for (const entry of result[kind]) {
            console.error(`UC020D NO-GO ${kind}: ${entry.file} (front ${entry.owner})`);
          }
        }
        process.exitCode = 2;
      } else {
        console.log('UC020d staged dependencies present; MySQL/HTTP/E2E and deployment remain NO EXECUTAT');
      }
    } catch (e) {
      console.error('UC020D NO-GO: invalid or unavailable manifest (' + e.message + ')');
      process.exitCode = 2;
    }
  }
}
module.exports = {evaluate, required};
