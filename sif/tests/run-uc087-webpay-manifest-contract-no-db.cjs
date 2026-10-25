'use strict';

// Release inventory contract only; no PHP/DB/network/FTP/checkout activation.
// Staged WEB files belong to PR #1160. The manifest owner is PR #976.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const required = Object.freeze([
  'inc/FiscalRecipientIdentification.php',
  'inc/uc087/AeatRecipientCountryCatalog.php',
  'inc/uc087/FiscalRecipientIdentificationBoundary.php',
  'inc/uc087/SifException.php',
]);

function validate(manifest, deps, { requireSources = false, sourceRoot = root } = {}) {
  for (const section of ['sifFiles', 'webFiles', 'webRuntimeFiles']) {
    assert.ok(Array.isArray(manifest[section]), 'Missing manifest section: ' + section);
    assert.equal(new Set(manifest[section]).size, manifest[section].length,
      'Duplicate entries in ' + section);
  }
  assert.ok(Array.isArray(deps), 'Missing PAY dependency inventory');
  assert.equal(new Set(deps).size, deps.length, 'Duplicate PAY dependencies');
  // The retained1099 inventories share this reviewed canonical URL helper.
  // The builder reuses only the same source/destination pair; no new shared
  // declaration is silently approved by this inventory contract.
  const collisions = manifest.webFiles.filter(v => manifest.webRuntimeFiles.includes(v));
  assert.ok(collisions.every(v => v === 'inc/PrismaPayUrls.php'),
    'Unreviewed duplicate WEB release destinations');
  const absentSources = [];
  for (const rel of required) {
    assert.ok(manifest.webRuntimeFiles.includes(rel), 'Missing WEB runtime: ' + rel);
    assert.ok(!manifest.webFiles.includes(rel), 'Duplicate public WEB declaration: ' + rel);
    assert.ok(deps.includes(rel), 'Missing required PAY include dependency: ' + rel);
    const full = path.join(sourceRoot, 'web', rel);
    let stat;
    try { stat = fs.lstatSync(full); } catch (_) { stat = null; }
    if (!stat || !stat.isFile() || stat.isSymbolicLink()) absentSources.push(rel);
  }
  if (requireSources) assert.deepEqual(absentSources, [], 'Missing reviewed WEB sources');
  return {
    required_declarations: required.length,
    sources_present: absentSources.length === 0,
    absent_sources: absentSources,
    package_built: false,
    deployment_authorized: false,
  };
}

function throws(fn) {
  try { fn(); } catch (_) { return true; }
  return false;
}

function selfTest() {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc087-manifest-'));
  const base = { sifFiles: [], webFiles: ['inc/PrismaPayUrls.php'],
    webRuntimeFiles: [...required] };
  const deps = [...required];
  const checks = [];
  const yes = (name, ok) => checks.push({ name, pass: Boolean(ok) });
  try {
    yes('all 4 declarations are accepted, source absence is visible',
      !validate(base, deps, { sourceRoot: temp }).sources_present);
    yes('missing WEB runtime is rejected',
      throws(() => validate({ ...base, webRuntimeFiles: required.slice(1) }, deps)));
    yes('missing PAY dependency inventory entry is rejected',
      throws(() => validate(base, deps.slice(1))));
    yes('duplicate WEB destination is rejected',
      throws(() => validate({ ...base,
        webFiles: [...base.webFiles, required[0]] }, deps)));
    yes('pre-existing PrismaPayUrls double placement is rejected',
      throws(() => validate({ ...base,
        webRuntimeFiles: [...required, 'inc/PrismaPayUrls.php'] }, deps)));
    yes('duplicated dependency is rejected',
      throws(() => validate(base, [...deps, required[0]])));
    yes('missing source closes strict package gate',
      throws(() => validate(base, deps, { sourceRoot: temp, requireSources: true })));
    for (const rel of required) {
      const dest = path.join(temp, 'web', rel);
      fs.mkdirSync(path.dirname(dest), { recursive: true });
      fs.writeFileSync(dest, '<?php // synthetic fixture only\n');
    }
    yes('strict gate accepts all four real files in a synthetic checkout',
      validate(base, deps, { sourceRoot: temp, requireSources: true }).sources_present);
  } finally {
    fs.rmSync(temp, { recursive: true, force: true });
  }
  for (const check of checks) {
    process.stdout.write((check.pass ? 'PASS ' : 'FAIL ') + check.name + '\n');
  }
  const failed = checks.filter(x => !x.pass);
  process.stdout.write('UC087 WEB/PAY manifest contract: '
    + (checks.length - failed.length) + '/' + checks.length + ' PASS (synthetic)\n');
  if (failed.length) process.exitCode = 1;
}

const args = process.argv.slice(2);
if (args.length === 1 && args[0] === '--self-test') {
  selfTest();
} else if (args.length === 0 || (args.length === 1 && args[0] === '--require-sources')) {
  const manifest = JSON.parse(fs.readFileSync(
    path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
  const deps = JSON.parse(fs.readFileSync(
    path.join(root, 'sif/config/pay-web-dependencies.json'), 'utf8'));
  try {
    const result = validate(manifest, deps,
      { requireSources: args[0] === '--require-sources' });
    process.stdout.write(JSON.stringify({
      scope: args[0] === '--require-sources'
        ? 'source_closure_no_deploy' : 'declarations_only_not_release_go',
      ...result,
    }, null, 2) + '\n');
  } catch (error) {
    process.stderr.write('UC087 WEB/PAY manifest NOT READY: ' + error.message + '\n');
    process.exitCode = 1;
  }
} else {
  process.stderr.write('Usage: node ' + path.basename(__filename)
    + ' [--self-test|--require-sources]\n');
  process.exitCode = 2;
}
