'use strict';

/**
 * UC-058 shipping contract; never performs DB, SMTP, fiscal or HTTP operations.
 * Run explicitly in a local checkout:
 *   node sif/tests/run-uc058-inspector-release-manifest-no-db.cjs
 *
 * A missing manifest entry is a release BLOCKER, not a reason to copy
 * files into public/ or create a competing deployment manifest.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const REQUIRED = Object.freeze([
  'src/Service/NotificationOutboxStatusInspector.php',
  'scripts/inspect-notification-outbox.php',
]);

function inspect(manifest) {
  if (!manifest || !Array.isArray(manifest.sifFiles)) {
    return ['INVALID_SIF_FILES'];
  }

  const errors = [];
  for (const file of REQUIRED) {
    const count = manifest.sifFiles.filter(item => item === file).length;
    if (count !== 1) {
      errors.push((count === 0 ? 'MISSING:' : 'DUPLICATED:') + file);
    }
  }
  return errors;
}

function testFixtures() {
  const ok = {sifFiles: [...REQUIRED]};
  assert.deepEqual(inspect(ok), []);
  assert.deepEqual(inspect({sifFiles: []}), REQUIRED.map(x => 'MISSING:' + x));
  assert.deepEqual(inspect({sifFiles: [REQUIRED[0]]}), ['MISSING:' + REQUIRED[1]]);
  assert.deepEqual(inspect({sifFiles: [REQUIRED[1]]}), ['MISSING:' + REQUIRED[0]]);
  assert.deepEqual(inspect({sifFiles: [REQUIRED[0], REQUIRED[0], REQUIRED[1]]}),
    ['DUPLICATED:' + REQUIRED[0]]);
  assert.deepEqual(inspect({}), ['INVALID_SIF_FILES']);
  return 6;
}

if (require.main === module) {
  const count = testFixtures();
  const sifRoot = path.resolve(__dirname, '..');
  const manifestPath = path.join(sifRoot, 'config', 'pay-domain-deployment.json');
  let findings;
  try {
    const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
    findings = inspect(manifest);
  } catch (error) {
    findings = ['MANIFEST_UNREADABLE_OR_INVALID'];
  }

  for (const file of REQUIRED) {
    if (!fs.existsSync(path.join(sifRoot, file))) {
      findings.push('SOURCE_NOT_PRESENT:' + file);
    }
  }

  console.log('UC-058 inspector release fixtures: ' + count + ' PASS');
  if (findings.length > 0) {
    console.error('UC-058 inspector release BLOCKED: ' + findings.join(', '));
    process.exitCode = 1;
  } else {
    console.log('UC-058 inspector manifest paths: PASS (packaging/hosting not verified)');
  }
}

module.exports = {inspect, REQUIRED};
