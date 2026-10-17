'use strict';

/**
 * UC-112: read-only proof that selectively imported, already-integrated main
 * sources have not drifted or been replaced while composing owner PR #976.
 * No build, merge, rebase, database, bank, network or deployment.
 *
 * git fetch --no-tags origin main:refs/remotes/origin/main
 * node sif/tests/run-uc112-promoted-blobs-no-db.cjs --self-test
 * node sif/tests/run-uc112-promoted-blobs-no-db.cjs
 */
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const evidencePath = path.join(
  root, 'documentacio/05-proves-i-evidencies/UC-112/',
  '2026-10-17-owner976-promoted-source-provenance.json'
);

function validateRecords(records) {
  if (!Array.isArray(records) || records.length !== 49) {
    throw new Error('Expected 49 reviewed blobs (48 identical sources + 1 additive manifest)');
  }
  const seen = new Set();
  for (const row of records) {
    const p = row?.path;
    if (typeof p !== 'string'
      || !/^(?:sif|web|documentacio)\/[a-zA-Z0-9_./-]+$/.test(p)
      || p.split('/').some(x => x === '.' || x === '..' || x === '')
      || seen.has(p)
      || !/^[0-9a-f]{40}$/.test(row.expected_main_blob)
      || !/^[0-9a-f]{40}$/.test(row.candidate_blob)
      || (row.expected_owner_blob !== undefined && (
        p !== 'sif/config/pay-domain-deployment.json'
        || !/^[0-9a-f]{40}$/.test(row.expected_owner_blob)
        || row.expected_owner_blob === row.expected_main_blob
      ))
      || row.candidate_blob !== (row.expected_owner_blob ?? row.expected_main_blob)) {
      throw new Error('Unsafe or duplicate source provenance record');
    }
    seen.add(p);
  }
  return seen;
}

function parseTree(stdout) {
  const result = new Map();
  for (const line of stdout.split('\0')) {
    if (!line) continue;
    const split = line.indexOf('\t');
    if (split <= 0) throw new Error('Invalid git ls-tree output');
    const [mode, kind, hash] = line.slice(0, split).split(' ');
    const p = line.slice(split + 1);
    if (mode !== '100644' || kind !== 'blob' || !/^[0-9a-f]{40}$/.test(hash)
      || result.has(p)) {
      throw new Error('Invalid git tree entry');
    }
    result.set(p, hash);
  }
  return result;
}

function readTree(ref, paths) {
  const git = spawnSync('git', ['ls-tree', '-r', '-z', ref, '--', ...paths], {
    cwd: root, encoding: 'utf8', maxBuffer: 10 * 1024 * 1024,
  });
  if (git.error || git.status !== 0 || typeof git.stdout !== 'string') {
    throw new Error('Git ref unavailable: ' + ref);
  }
  return parseTree(git.stdout);
}

function evaluate(records, owner, currentMain) {
  const failures = [];
  let passes = 0;
  for (const row of records) {
    const mainWant = row.expected_main_blob;
    const ownerWant = row.expected_owner_blob ?? mainWant;
    const candidate = owner.get(row.path);
    const baseline = currentMain.get(row.path);
    if (candidate !== ownerWant || baseline !== mainWant) {
      failures.push({
        path: row.path,
        candidate_matches_pinned: candidate === ownerWant,
        current_main_matches_pinned: baseline === mainWant,
      });
    } else {
      passes++;
    }
  }
  return { passed: passes, failed: failures.length, failures };
}

function expectThrow(fn) {
  try { fn(); } catch (_) { return true; }
  return false;
}

function selfTest() {
  const rows = Array.from({length: 49}, (_, i) => ({
    path: 'sif/src/A' + i + '.php',
    expected_main_blob: 'a'.repeat(40),
    candidate_blob: 'a'.repeat(40),
  }));
  const tree = parseTree('100644 blob ' + 'a'.repeat(40)
    + '\tsif/src/A0.php\0');
  const want = new Map(rows.map(r => [r.path, r.expected_main_blob]));
  const changed = new Map(want);
  changed.set(rows[0].path, 'b'.repeat(40));
  const addManifest = rows.map(row => ({...row}));
  addManifest[48] = {
    path: 'sif/config/pay-domain-deployment.json',
    expected_main_blob: 'a'.repeat(40),
    expected_owner_blob: 'b'.repeat(40),
    candidate_blob: 'b'.repeat(40),
  };
  const ownerAdditive = new Map(want);
  ownerAdditive.delete(rows[48].path);
  ownerAdditive.set('sif/config/pay-domain-deployment.json', 'b'.repeat(40));
  const mainAdditive = new Map(want);
  mainAdditive.delete(rows[48].path);
  mainAdditive.set('sif/config/pay-domain-deployment.json', 'a'.repeat(40));
  const tests = [
    ['49 unique reviewed records', validateRecords(rows).size === 49],
    ['wrong record count rejects', expectThrow(() => validateRecords(rows.slice(1)))],
    ['path traversal rejects', expectThrow(() => validateRecords([
      {...rows[0], path: '../secret'}, ...rows.slice(1)
    ]))],
    ['mismatched pinned blob rejects', expectThrow(() => validateRecords([
      {...rows[0], candidate_blob: 'b'.repeat(40)}, ...rows.slice(1)
    ]))],
    ['git tree parser accepts valid blob', tree.get('sif/src/A0.php') === 'a'.repeat(40)],
    ['git tree parser rejects non-blob', expectThrow(() => parseTree(
      '040000 tree ' + 'a'.repeat(40) + '\tsif/src\0'
    ))],
    ['unchanged ref satisfies provenance', evaluate(rows, want, want).passed === 49],
    ['drifted current main refuses parity', evaluate(rows, want, changed).failed === 1],
    ['drifted candidate refuses parity', evaluate(rows, changed, want).failed === 1],
    ['reviewed additive manifest is accepted only with exact owner and main hashes',
      validateRecords(addManifest).size === 49
      && evaluate(addManifest, ownerAdditive, mainAdditive).passed === 49],
    ['manifest diff without explicit owner hash is rejected',
      expectThrow(() => validateRecords(addManifest.map((row, i) => i === 48
        ? {...row, expected_owner_blob: undefined} : row)))],
    ['additive hash on arbitrary PHP source is rejected',
      expectThrow(() => validateRecords(addManifest.map((row, i) => i === 0
        ? {...row, expected_owner_blob: 'b'.repeat(40), candidate_blob: 'b'.repeat(40)} : row)))],
  ];
  const failed = tests.filter(([, ok]) => !ok);
  tests.forEach(([name, ok]) => console.log((ok ? 'PASS ' : 'FAIL ') + name));
  console.log('UC-112 promoted blob validator: '
    + (tests.length - failed.length) + ' PASS / ' + failed.length + ' FAIL');
  process.exitCode = failed.length ? 1 : 0;
}

function main() {
  if (process.argv.length === 3 && process.argv[2] === '--self-test') {
    selfTest(); return;
  }
  if (process.argv.length !== 2) {
    throw new Error('Only --self-test supported; direct mode requires no arguments');
  }
  const raw = JSON.parse(fs.readFileSync(evidencePath, 'utf8'));
  if (raw.schema !== 'uc112_selected_main_provenance/v2'
    || raw.owner_branch !== 'integration/uc016-grup-unificat-20261016') {
    throw new Error('Wrong UC-112 evidence schema or branch');
  }
  const paths = [...validateRecords(raw.records)];
  const ownerTree = readTree('HEAD', paths);
  const mainTree = readTree('origin/main', paths);
  const checked = evaluate(raw.records, ownerTree, mainTree);
  console.log(JSON.stringify({
    scope: 'read_only_pinned_git_blobs_and_current_main_parity',
    compared: paths.length,
    ...checked,
    package_built: false,
    environment_tested: false,
  }, null, 2));
  process.exitCode = checked.failed ? 1 : 0;
}
try { main(); } catch (e) {
  console.error('UC-112 SOURCE PROVENANCE NOT VERIFIED: ' + e.message);
  process.exitCode = 1;
}
