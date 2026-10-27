'use strict';

/**
 * UC-016 / shared PACK release: compare a pinned main manifest with a
 * candidate manifest before integration. Pure read-only Node.js, no network.
 *
 * Usage:
 *   node sif/tests/uc016-main-manifest-union-check.cjs --self-test
 *   node sif/tests/uc016-main-manifest-union-check.cjs <main.json> <candidate.json> --strict
 *
 * Provide main.json from a freshly pinned main SHA, NOT an obsolete PR base.
 * --strict exits 1 if any main release path is lost. Candidate-only additions
 * are allowed. The check does not claim that any path exists on disk or is
 * runnable; those gates belong to the release builder (--require-complete).
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const FIELDS = Object.freeze(['sifFiles', 'webFiles', 'webRuntimeFiles']);

function validateManifest(value, label) {
  if (!value || Array.isArray(value) || typeof value !== 'object') {
    throw new Error(label + ': expected a JSON object');
  }
  for (const field of FIELDS) {
    const files = value[field];
    if (!Array.isArray(files) || files.length === 0) {
      throw new Error(label + ': missing/non-array/empty ' + field);
    }
    const seen = new Set();
    for (const file of files) {
      if (typeof file !== 'string' || file.length === 0 || file !== file.trim()
        || file.startsWith('/') || file.includes('\\') || path.isAbsolute(file)
        || file.split('/').some((segment) => segment === '' || segment === '.' || segment === '..')) {
        throw new Error(label + ': unsafe release path in ' + field);
      }
      if (seen.has(file)) {
        throw new Error(label + ': duplicate release path ' + field + '/' + file);
      }
      seen.add(file);
    }
  }
}

function compareManifests(main, candidate) {
  validateManifest(main, 'main');
  validateManifest(candidate, 'candidate');
  const result = {};
  for (const field of FIELDS) {
    const base = new Set(main[field]);
    const next = new Set(candidate[field]);
    result[field] = {
      mainCount: base.size,
      candidateCount: next.size,
      missingFromCandidate: [...base].filter((value) => !next.has(value)).sort(),
      addedByCandidate: [...next].filter((value) => !base.has(value)).sort(),
    };
  }
  result.safeSuperset = FIELDS.every((field) => result[field].missingFromCandidate.length === 0);
  return result;
}

function selfTest() {
  const main = { sifFiles: ['a.php', 'b.php'], webFiles: ['a.php'], webRuntimeFiles: ['x.php'] };
  const candidate = { sifFiles: ['b.php', 'a.php', 'c.php'], webFiles: ['a.php'], webRuntimeFiles: ['x.php'] };
  const good = compareManifests(main, candidate);
  assert.equal(good.safeSuperset, true);
  assert.deepEqual(good.sifFiles.addedByCandidate, ['c.php']);
  const bad = compareManifests(main, { ...candidate, sifFiles: ['a.php', 'c.php'] });
  assert.equal(bad.safeSuperset, false);
  assert.deepEqual(bad.sifFiles.missingFromCandidate, ['b.php']);
  assert.throws(() => compareManifests(main, { ...candidate, webFiles: ['a.php', 'a.php'] }), /duplicate/);
  assert.throws(() => compareManifests(main, { ...candidate, webFiles: ['../secrets'] }), /unsafe/);
  assert.throws(() => compareManifests(main, { ...candidate, webFiles: [] }), /empty/);
  assert.throws(() => compareManifests(main, { ...candidate, webFiles: ['C:\\temp'] }), /unsafe/);
  console.log('PASS UC016 manifest main-superset checker: 8 offline assertions');
}

function main() {
  const args = process.argv.slice(2);
  if (args.length === 1 && args[0] === '--self-test') {
    selfTest();
    return;
  }
  const strict = args.includes('--strict');
  const files = args.filter((argument) => argument !== '--strict');
  if (files.length !== 2 || files.some((argument) => argument.startsWith('--'))) {
    console.error('Usage: node uc016-main-manifest-union-check.cjs <pinned-main.json> <candidate.json> [--strict]');
    process.exitCode = 2;
    return;
  }
  const [baselinePath, candidatePath] = files;
  const result = compareManifests(
    JSON.parse(fs.readFileSync(baselinePath, 'utf8')),
    JSON.parse(fs.readFileSync(candidatePath, 'utf8'))
  );
  console.log(JSON.stringify(result, null, 2));
  if (!result.safeSuperset) {
    console.error('UC016_RELEASE_MAIN_PATH_LOSS: current main paths must be reconciled, not overwritten');
    if (strict) process.exitCode = 1;
  }
}

try {
  main();
} catch (error) {
  console.error('UC016_MANIFEST_CHECK_UNAVAILABLE: ' + (error instanceof Error ? error.message : String(error)));
  process.exitCode = 2;
}
