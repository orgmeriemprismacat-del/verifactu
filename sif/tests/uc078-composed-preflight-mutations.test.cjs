'use strict';

// UC-078: negative controls for the read-only composition preflight.
// Read local project files, mutate only in-memory strings, never write,
// spawn a process, contact a service or connect to a database.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..', '..');
const preflightSource = fs.readFileSync(
  path.join(__dirname, 'uc078-composed-runtime-preflight.test.cjs'), 'utf8'
);
const abs = relative => path.join(root, relative);
const original = relative => fs.readFileSync(abs(relative), 'utf8');

function replaceOne(source, originalText, replacement, label) {
  const first = source.indexOf(originalText);
  if (first < 0) throw new Error('Mutation fixture changed: ' + label);
  return source.slice(0, first) + replacement + source.slice(first + originalText.length);
}

function runPreflight(overrides = new Map()) {
  const logs = [];
  const errors = [];
  let exitCode = null;
  const readonlyFs = Object.freeze({
    readFileSync(file, encoding) {
      const resolved = path.resolve(file);
      if (encoding !== 'utf8') throw new Error('Expected a read-only UTF-8 source');
      return overrides.has(resolved)
        ? overrides.get(resolved)
        : fs.readFileSync(resolved, 'utf8');
    },
    statSync(file) {
      return fs.statSync(path.resolve(file));
    }
  });
  vm.runInNewContext(preflightSource, {
    __dirname,
    require(name) {
      if (name === 'node:fs') return readonlyFs;
      if (name === 'node:path') return path;
      throw new Error('Unexpected preflight import: ' + name);
    },
    console: {
      log(message) { logs.push(String(message)); },
      error(message) { errors.push(String(message)); }
    },
    process: {
      exit(code) { exitCode = code; }
    }
  }, { timeout: 3000 });
  return { logs, errors, exitCode };
}

const baseline = runPreflight();
if (baseline.exitCode !== 0
    || baseline.logs.filter(line => line.startsWith('[PASS] ')).length !== 40
    || baseline.errors.length !== 0) {
  throw new Error('The exact composed preflight does not pass unmodified: '
    + JSON.stringify(baseline));
}
console.log('[PASS] unmodified preflight (40 checks)');

const manifestName = 'sif/config/pay-domain-deployment.json';
const manifest = JSON.parse(original(manifestName));
if (!manifest.sifFiles.includes('src/Service/DocumentDownloadId.php')) {
  throw new Error('Missing parser fixture: preflight cannot be tested');
}
manifest.sifFiles = manifest.sifFiles.filter(
  file => file !== 'src/Service/DocumentDownloadId.php'
);
const storeName = 'sif/src/Service/PrivateDocumentStore.php';
const accessName = 'sif/src/Service/InvoiceDocumentAccessService.php';
const workflowName = '.github/workflows/uc078-composed-offline.yml';
const workflow = original(workflowName);

const scenarios = [
  {
    label: 'missing PAY parser refuses release',
    file: manifestName,
    mutated: JSON.stringify(manifest),
    expected: 'PAY release includes and contains src/Service/DocumentDownloadId.php'
  },
  {
    label: 'missing second symlink check refuses release',
    file: storeName,
    mutated: replaceOne(original(storeName),
      '$this->assertNoSymlinkedPath($candidate);', '', 'private reader'),
    expected: 'reader checks lexical symlink before and after read'
  },
  {
    label: 'CREATED document cannot be exposed',
    file: accessName,
    mutated: replaceOne(original(accessName),
      "['READY', 'ARCHIVED']", "['CREATED', 'READY', 'ARCHIVED']", 'document status'),
    expected: 'download returns only READY / ARCHIVED documents'
  },
  {
    label: 'dropped PHP regression is detected',
    file: workflowName,
    mutated: replaceOne(workflow,
      '          php sif/tests/run-uc078-pdf-backfill-lock-no-db.php',
      '', 'workflow runner'),
    expected: 'composed CI invokes 18 distinct PHP no-DB runners'
  },
  {
    label: 'destructive apply command is detected',
    file: workflowName,
    mutated: workflow + '\n      - name: Invalid apply\n        run: php sif/scripts/recover-missing-pdf-jobs.php --apply\n',
    expected: 'offline workflow cannot invoke destructive project commands'
  }
];

for (const scenario of scenarios) {
  const overrides = new Map([[abs(scenario.file), scenario.mutated]]);
  const report = runPreflight(overrides);
  if (report.exitCode !== 1
      || !report.errors.some(message => message.includes('[FAIL] ' + scenario.expected))) {
    throw new Error('Negative control did not fail closed: ' + scenario.label
      + ': ' + JSON.stringify(report));
  }
  console.log('[PASS] ' + scenario.label);
}
console.log('UC-078 composed preflight negative controls: 6 PASS, 0 FAIL (no I/O mutation)');
