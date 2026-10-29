'use strict';

/**
 * Read-only release parity gate for a stale PAY/WEB integration branch.
 *
 * Default: git show origin/main:sif/config/pay-domain-deployment.json
 * It never merges, writes a Git ref, builds a package, or deploys.
 *
 * Usage:
 *   node sif/tests/run-pay-main-manifest-parity-no-db.cjs --self-test
 *   node sif/tests/run-pay-main-manifest-parity-no-db.cjs
 *   node sif/tests/run-pay-main-manifest-parity-no-db.cjs --baseline-file /tmp/main-manifest.json
 */
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const rel = 'sif/config/pay-domain-deployment.json';
const sections = Object.freeze({
  sifFiles: 'sif',
  webFiles: 'web',
  webRuntimeFiles: 'web',
});

function assertEntries(raw, label) {
  if (!raw || typeof raw !== 'object' || Array.isArray(raw)) {
    throw new Error(label + ': manifest is not an object');
  }
  const result = {};
  for (const [section, folder] of Object.entries(sections)) {
    const entries = raw[section];
    if (!Array.isArray(entries)) {
      throw new Error(label + ': invalid ' + section);
    }
    const seen = new Set();
    for (const entry of entries) {
      if (typeof entry !== 'string' || !entry
        || entry.startsWith('/') || entry.includes('\\')
        || entry.split('/').some(part => part === '..' || part === '.' || !part)
        || seen.has(entry)) {
        throw new Error(label + ': invalid or repeated path in ' + section);
      }
      seen.add(entry);
    }
    result[section] = { folder, entries: seen };
  }
  return result;
}

function compare(candidate, baseline) {
  const from = assertEntries(candidate, 'candidate');
  const to = assertEntries(baseline, 'main');
  // The builder sends both WEB groups to the same PAY private checkout and
  // WEB-DEV destinations (except special private-only paths). Duplicate
  // declarations in the candidate would cause a duplicate-destination error.
  const duplicateWebDestinations = [...from.webFiles.entries]
    .filter(entry => from.webRuntimeFiles.entries.has(entry));
  if (duplicateWebDestinations.length) {
    throw new Error('candidate: duplicate WEB release destinations: '
      + duplicateWebDestinations.join(', '));
  }
  const missing = {};
  let count = 0;
  for (const section of Object.keys(sections)) {
    missing[section] = [...to[section].entries].filter(entry => {
      if (from[section].entries.has(entry)) return false;
      // main historically declared inc/PrismaPayUrls.php in BOTH WEB lists.
      // webFiles already copies it to both destinations; removing the
      // redundant webRuntimeFiles entry preserves the exact source/destinations.
      // Only tolerate redundancy that was already in BOTH baseline lists.
      if (section === 'webRuntimeFiles' && entry !== '.htaccess'
        && to.webFiles.entries.has(entry) && from.webFiles.entries.has(entry)) {
        return false;
      }
      return true;
    }).sort();
    count += missing[section].length;
  }
  return { ok: count === 0, missing_count: count, missing };
}

/**
 * Model the strict PHP/SQL source-closure rule of the real release builder.
 * This compares the source tree of origin/main, not only the inventory JSON:
 * a newly integrated PHP class must not be silently dropped from the PAY tree.
 */
function parseMainRuntimeTree(stdout) {
  const paths = new Set();
  const specs = [
    ['sif/src/', '.php'],
    ['sif/public/api/', '.php'],
    ['sif/database/migrations/', '.sql'],
  ];
  for (const line of stdout.split('\0')) {
    if (!line) continue;
    const tab = line.indexOf('\t');
    if (tab < 0) throw new Error('Unexpected main git tree entry');
    const [mode, type] = line.slice(0, tab).split(' ');
    const name = line.slice(tab + 1);
    for (const [prefix, suffix] of specs) {
      if (name.startsWith(prefix) && name.endsWith(suffix)) {
        if (mode !== '100644' || type !== 'blob') {
          throw new Error('Unsafe main runtime entry: ' + name);
        }
        paths.add(name.slice('sif/'.length));
      }
    }
  }
  return [...paths].sort();
}
function missingRuntime(runtime, declarations) {
  const listed = new Set(declarations);
  return runtime.filter(p => !listed.has(p));
}
function mainRuntimeTree() {
  const git = spawnSync('git', ['ls-tree', '-r', '-z', 'origin/main',
    '--', 'sif/src', 'sif/public/api', 'sif/database/migrations'], {
      cwd: root, encoding: 'utf8', maxBuffer: 10 * 1024 * 1024,
    });
  if (git.error || git.status !== 0 || typeof git.stdout !== 'string') {
    throw new Error('Cannot read main PHP/SQL source tree');
  }
  return parseMainRuntimeTree(git.stdout);
}

function execute() {
  const args = process.argv.slice(2);
  if (args.length === 1 && args[0] === '--self-test') {
    const base = { sifFiles: ['src/A.php'], webFiles: ['a.php'], webRuntimeFiles: ['inc/B.php'] };
    const plus = { sifFiles: ['src/A.php', 'src/C.php'], webFiles: ['a.php'], webRuntimeFiles: ['inc/B.php'] };
    const incomplete = { sifFiles: [], webFiles: [], webRuntimeFiles: [] };
    const checks = [
      ['identical manifest is allowed', compare(base, base).ok],
      ['additional reviewed files are allowed', compare(plus, base).ok],
      ['missing paths fail in all 3 sections', !compare(incomplete, base).ok
        && compare(incomplete, base).missing_count === 3],
      ['missing SIF is enumerated', compare(incomplete, base).missing.sifFiles[0] === 'src/A.php'],
      ['missing WEB is enumerated', compare(incomplete, base).missing.webFiles[0] === 'a.php'],
      ['missing WEB runtime is enumerated',
        compare(incomplete, base).missing.webRuntimeFiles[0] === 'inc/B.php'],
      ['duplicate paths are rejected', throws(() => compare({ ...base, sifFiles: ['src/A.php', 'src/A.php'] }, base))],
      ['candidate rejects two WEB declarations of one release destination',
        throws(() => compare({ ...base, webRuntimeFiles: ['a.php', 'inc/B.php'] }, base))],
      ['redundant main WEB-runtime entry may be removed when public WEB copy remains',
        compare(
          { ...base, webFiles: ['a.php', 'inc/PrismaPayUrls.php'] },
          { ...base, webFiles: ['a.php', 'inc/PrismaPayUrls.php'],
            webRuntimeFiles: ['inc/B.php', 'inc/PrismaPayUrls.php'] }
        ).ok],
      ['redundant main entry cannot be removed from BOTH groups',
        !compare(
          base,
          { ...base, webFiles: ['a.php', 'inc/PrismaPayUrls.php'],
            webRuntimeFiles: ['inc/B.php', 'inc/PrismaPayUrls.php'] }
        ).ok],
      ['main WEB-runtime-only dependencies may not be silently removed',
        !compare({ ...base, webRuntimeFiles: [] }, base).ok],
      ['a duplicate public dotfile does not count as a private runtime copy',
        !compare(
          { ...base, webFiles: ['a.php', '.htaccess'] },
          { ...base, webFiles: ['a.php', '.htaccess'],
            webRuntimeFiles: ['inc/B.php', '.htaccess'] }
        ).ok],
      ['traversal paths are rejected', throws(() => compare({ ...base, sifFiles: ['../private/key'] }, base))],
      ['omitted manifest sections fail closed', throws(() => compare({ sifFiles: [], webFiles: [] }, base))],
      ['new PHP source missing from manifest fails closed',
        missingRuntime(['src/New.php'], base.sifFiles).length === 1],
      ['declared original PHP is not reported missing',
        missingRuntime(['src/A.php'], base.sifFiles).length === 0],
      ['candidate may safely include a reviewed source absent from the main manifest',
        missingRuntime(['src/C.php'], base.sifFiles).length === 1
        && missingRuntime(['src/C.php'], plus.sifFiles).length === 0],
      ['candidate must still block any undeclared main runtime file',
        missingRuntime(['src/New.php'], base.sifFiles).length === 1],
      ['real main git tree filter checks only SIF PHP/SQL',
        JSON.stringify(parseMainRuntimeTree(
          '100644 blob ' + 'a'.repeat(40) + '\tsif/src/New.php\0'
          + '100644 blob ' + 'b'.repeat(40) + '\tsif/database/migrations/add.sql\0'
          + '100644 blob ' + 'c'.repeat(40) + '\tsif/tests/no.php\0'
        )) === JSON.stringify(['database/migrations/add.sql', 'src/New.php'])],
    ];
    for (const [name, ok] of checks) {
      process.stdout.write((ok ? 'PASS ' : 'FAIL ') + name + '\n');
    }
    const failed = checks.filter(x => !x[1]).length;
    process.stdout.write('UC112 PAY manifest comparator: ' + (checks.length - failed)
      + ' PASS / ' + failed + ' FAIL (synthetic; no main file read)\n');
    process.exit(failed === 0 ? 0 : 1);
  }

  let baselineText;
  if (args.length === 2 && args[0] === '--baseline-file') {
    baselineText = fs.readFileSync(path.resolve(args[1]), 'utf8');
  } else if (args.length === 0) {
    const git = spawnSync('git', ['show', 'origin/main:' + rel], {
      cwd: root, encoding: 'utf8', maxBuffer: 10 * 1024 * 1024,
    });
    if (git.status !== 0 || !git.stdout || git.error) {
      throw new Error('main manifest ref unavailable; fetch origin/main without merging');
    }
    baselineText = git.stdout;
  } else {
    throw new Error('Use --self-test or --baseline-file <main.json>');
  }

  const main = JSON.parse(baselineText);
  const candidate = JSON.parse(fs.readFileSync(path.join(root, rel), 'utf8'));
  const result = compare(candidate, main);
  const mainRuntime = mainRuntimeTree();
  const missingFromMainManifest = missingRuntime(mainRuntime, main.sifFiles);
  const missingFromCandidate = missingRuntime(mainRuntime, candidate.sifFiles);
  const missingFiles = [];
  for (const [section, folder] of Object.entries(sections)) {
    for (const entry of candidate[section]) {
      if (!fs.statSync(path.join(root, folder, entry), { throwIfNoEntry: false })?.isFile()) {
        missingFiles.push(folder + '/' + entry);
      }
    }
  }
  process.stdout.write(JSON.stringify({
    scope: 'read_only_manifest_comparison',
    sections: Object.keys(sections),
    missing_main_declared_entries: result.missing,
    missing_candidate_files: missingFiles.sort(),
    main_runtime_source_count: mainRuntime.length,
    undeclared_current_main_php_sql: missingFromMainManifest,
    current_main_manifest_complete: missingFromMainManifest.length === 0,
    current_main_php_sql_missing_from_candidate_manifest: missingFromCandidate,
    candidate_php_sql_complete: missingFromCandidate.length === 0,
    baseline_covered: result.ok,
    files_exist: missingFiles.length === 0,
    package_built: false,
    deployment_authorized: false,
  }, null, 2) + '\n');
  // A later, more complete candidate may legitimately fix an unlisted
  // main source. Report the upstream gap without falsely rejecting the
  // candidate; the strict builder uses *candidate* source closure.
  process.exit(result.ok && missingFiles.length === 0
    && missingFromCandidate.length === 0 ? 0 : 1);
}

function throws(fn) {
  try { fn(); } catch (_) { return true; }
  return false;
}

try {
  execute();
} catch (error) {
  process.stderr.write('UC112 PAY manifest parity NOT VERIFIED: ' + error.message + '\n');
  process.exit(1);
}
