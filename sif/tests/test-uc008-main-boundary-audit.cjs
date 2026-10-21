#!/usr/bin/env node
'use strict';

// Regression tests for the auditor itself. All PHP/JS here is synthetic;
// tests verify fail-closed classification, NOT application behavior.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const AUDITOR = path.join(__dirname, 'run-uc008-main-boundary-audit.cjs');
const ORIGINAL_REFERENCES = [
  'codi-drive/intranet-actual/sif-verifactu.php',
  'codi-drive/intranet-actual/js/sif-verifactu.js',
  'codi-drive/intranet-actual/SifInternalIncidentClient.php',
  'codi-drive/intranet-actual/SifPanelLaunchToken.php',
];
const files = {
  'intranet/SifIncidentPanelRuntimeGate.php':
    "getenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED') === '1'; ['dev', 'development']; http_response_code(503);",
  'intranet/sif-verifactu.php': 'SifIncidentPanelRuntimeGate::allowRequest($root); comprovarSessio.php',
  'intranet/ajax/sif/sifIncidents.php':
    "SifIncidentPanelRuntimeGate::allowRequest($root); comprovarSessio.php; ['summary', 'list', 'view']; in_array($action,",
  'intranet/ajax/sif/sifPanelLaunch.php':
    'SifIncidentPanelRuntimeGate::allowRequest($root); comprovarSessio.php',
  'intranet/inc/comprovarSessio.php':
    "'allowed_classes' => [Usuari::class, Text::class]",
  'intranet/scripts/sync-sif-incidents.php':
    "exit(2);\nrequire dirname(__DIR__);",
  'sif/public/sif/incidencies/actions.php': '<?php // no recover integrated',
  'sif/public/sif/incidencies/app.js': '// no persistence integrated',
};

function fixture(t) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'uc008-audit-fixture-'));
  t.after(() => fs.rmSync(root, { recursive: true, force: true }));
  write(root, 'sif/tests/run-uc008-main-boundary-audit.cjs', fs.readFileSync(AUDITOR));
  for (const [file, data] of Object.entries(files)) write(root, file, data);
  return root;
}

function write(root, file, content) {
  const target = path.join(root, file);
  fs.mkdirSync(path.dirname(target), { recursive: true });
  fs.writeFileSync(target, content);
}

function run(root, args = []) {
  const result = spawnSync(process.execPath,
    [path.join(root, 'sif/tests/run-uc008-main-boundary-audit.cjs'), ...args],
    { cwd: root, encoding: 'utf8', env: { PATH: process.env.PATH || '' }, timeout: 5000 });
  assert.equal(result.error, undefined);
  return { code: result.status, report: args.includes('--self-test') ? null : JSON.parse(result.stdout) };
}

test('self-test succeeds without application files', t => {
  const root = fixture(t);
  const result = run(root, ['--self-test']);
  assert.equal(result.code, 0);
});

test('unintegrated candidate code remains pending; missing reference blobs fail closed', t => {
  const result = run(fixture(t));
  assert.equal(result.code, 1);
  assert.deepEqual(result.report.summary, {
    static_matches: 7, pending_in_main: 5, static_failures: 4,
    runtime_tests_executed: false, deployment_authorized: false, uc_complete: false,
  });
  assert.equal(result.report.checks.find(c => c.id === 'RECOVERY_ROUTE').result, 'PENDING_IN_MAIN');
  assert.equal(result.report.checks.filter(c => c.owner === 'historical-reference').length, 4);
});

test('disabling a pre-session gate fails instead of silently passing', t => {
  const root = fixture(t);
  write(root, 'intranet/ajax/sif/sifPanelLaunch.php', 'require comprovarSessio.php;');
  const result = run(root);
  assert.equal(result.code, 1);
  assert.equal(result.report.summary.static_failures, 5);
  assert.equal(result.report.checks.find(c => c.id === 'EARLY_GATE_3').result, 'STATIC_FAIL');
});

test('source drift in the already integrated read action allowlist is detected', t => {
  const root = fixture(t);
  write(root, 'intranet/ajax/sif/sifIncidents.php', "SifIncidentPanelRuntimeGate::allowRequest($root); comprovarSessio.php; ['summary', 'list', 'view'];");
  const result = run(root);
  assert.equal(result.code, 1);
  assert.equal(result.report.checks.find(c => c.id === 'INTRANET_READ_ONLY').result, 'STATIC_FAIL');
});

test('all five candidate markers can be recognized without claiming runtime GO', t => {
  const root = fixture(t);
  write(root, 'intranet/ajax/sif/sifIncidents.php',
    files['intranet/ajax/sif/sifIncidents.php'] + " $sessionUser;");
  write(root, 'intranet/ajax/sif/sifPanelLaunch.php',
    files['intranet/ajax/sif/sifPanelLaunch.php'] + " $sessionUser;");
  write(root, 'sif/public/sif/incidencies/actions.php',
    "$action === 'recover'; IncidentOperationRecovery;");
  write(root, 'sif/src/Service/IncidentOperationRecovery.php',
    "hash_equals($key, $row['IDEMPOTENCY_KEY']); retry_authorized; REVIEW_REQUIRED;");
  write(root, 'sif/public/sif/incidencies/app.js', 'sessionStorage; pending;');
  const result = run(root);
  assert.equal(result.report.summary.pending_in_main, 0);
  assert.equal(result.report.summary.static_matches, 12);
  assert.equal(result.report.summary.runtime_tests_executed, false);
  assert.equal(result.report.summary.uc_complete, false);
});

test('original Git blobs validate when present in the real repository checkout', t => {
  const repoRoot = path.resolve(__dirname, '..', '..');
  if (!ORIGINAL_REFERENCES.every(p => fs.existsSync(path.join(repoRoot, p)))) {
    t.skip('historical sources not available in this isolated local test workspace');
    return;
  }
  const root = fixture(t);
  for (const p of ORIGINAL_REFERENCES) write(root, p, fs.readFileSync(path.join(repoRoot, p)));
  const result = run(root);
  assert.equal(result.code, 0);
  assert.equal(result.report.summary.static_matches, 11);
  assert.equal(result.report.summary.pending_in_main, 5);
  assert.equal(result.report.summary.static_failures, 0);
});
