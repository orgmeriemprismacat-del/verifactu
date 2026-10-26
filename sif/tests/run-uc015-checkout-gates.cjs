'use strict';

// UC-015 full PACK, one fiscal recipient: safe offline checkout + release gate.
// No database, Redsys, SMTP, AEAT, FTP, or deployment. Runs the existing
// 16-script offline runner then builds a temporary DEV code-only overlay
// with both PHP inspectors. Never enables payment flags or uploads files.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const args = process.argv.slice(2);
if (args.includes('--help')) {
  console.log('node sif/tests/run-uc015-checkout-gates.cjs [--builder-only]');
  console.log('Runs offline tests and temporary --require-complete PAY overlay, no deploy.');
  process.exit(0);
}
if (args.some(x => x !== '--builder-only')) {
  console.error('Unexpected option; only --builder-only is supported.');
  process.exit(2);
}
const builderOnly = args.includes('--builder-only');
const root = path.resolve(__dirname, '../..');
const runner = 'sif/tests/run-uc015-single-recipient-isolated-offline.cjs';
const builder = 'sif/scripts/build-pay-dev-overlay.cjs';
const required = [
  'AGENTS.md', 'sif/config/pay-domain-deployment.json',
  'sif/config/pay-web-dependencies.json',
  'sif/scripts/build-pay-dev-overlay.cjs',
  'sif/scripts/inspect-web-pay-release.php',
  'sif/scripts/inspect-sif-code-release.php',
  'documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md',
  runner
];
for (const rel of required) {
  const file = path.join(root, rel);
  if (!fs.existsSync(file) || !fs.lstatSync(file).isFile()) {
    console.error('UC015 preflight: missing checked-out file ' + rel);
    process.exit(2);
  }
}
function execute(label, argv, timeoutMs) {
  console.log('[UC015] ' + label);
  const result = spawnSync(process.execPath, argv, {
    cwd: root, env: { ...process.env,
      SIF_ENV: 'test',
      SIF_SHARED_RECEIPT_ATOMIC_ENABLED: '0',
      SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED: '0',
      SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED: '0'
    },
    encoding: 'utf8', stdio: 'inherit', timeout: timeoutMs,
    windowsHide: true
  });
  if (result.error || result.signal || result.status !== 0) {
    throw new Error(label + ' failed: '
      + (result.error?.message || result.signal || result.status));
  }
}
function readReport(dir, name) {
  const file = path.join(dir, name);
  if (!fs.existsSync(file)) throw new Error('Missing builder report ' + name);
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

try {
  if (!builderOnly) {
    execute('PACK full single-recipient offline suite', [path.join(root, runner)], 18*60*1000);
  }
  // Only this process owns this temporary directory. The release builder
  // refuses preexisting destinations, so output is a fresh child path.
  const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'uc015-pay-readiness-'));
  const output = path.join(scratch, 'generated-code-only-overlay');
  try {
    execute('PAY --require-complete with both PHP inspectors',
      [path.join(root, builder), output, '--require-complete'], 12*60*1000);
    const result = readReport(output, 'manifest.json');
    const web = readReport(output, 'dependency-report.json');
    const sif = readReport(output, 'sif-code-report.json');
    if (result.codeDependenciesComplete !== true
      || result.missingRuntimeDependencies?.length !== 0
      || web.code_dependencies_complete !== true
      || sif.code_dependencies_complete !== true
      || result.sourceWorkingTreeModified !== false) {
      throw new Error('PAY reports are not fully verified for a clean checkout');
    }
    console.log(JSON.stringify({
      status: 'OFFLINE_CODE_AND_PACKAGE_PASS',
      uc: 'UC-015', nativeTestsExecuted: !builderOnly,
      builderStrictExecuted: true,
      phpWebInspector: true, phpSifInspector: true,
      sourceCommit: result.sourceCommit,
      fileCount: result.files?.length,
      outputDeletedAfterTest: true,
      environmentValidated: false, deployed: false
    }, null, 2));
  } finally {
    fs.rmSync(scratch, { recursive: true, force: true });
  }
} catch (error) {
  console.error('[UC015] NO GO: ' + error.message);
  process.exitCode = 1;
}
