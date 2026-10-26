'use strict';

// UC-015 selective release inventory audit: read-only, no builder, PHP, DB,
// bank, SMTP, file writes or FTP. Mirrors the SIF runtime source roots of
// sif/scripts/build-pay-dev-overlay.cjs, not its full --require-complete gate.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const manifest = require('../config/pay-domain-deployment.json');
const payPrivate = require('../config/pay-web-dependencies.json');
let assertions = 0;
function check(value, message) {
  assert.ok(value, message);
  ++assertions;
}
function inventory(entries, prefix, name) {
  check(Array.isArray(entries), name + ' must be an array');
  check(entries.length === new Set(entries).size, name + ' must have unique paths');
  for (const rel of entries) {
    check(typeof rel === 'string'
      && rel.length > 0
      && !path.posix.isAbsolute(rel)
      && !rel.split('/').includes('..')
      && !rel.split('/').includes('.')
      && !rel.includes('\\'),
      'invalid ' + name + ' path ' + rel);
    const full = path.join(root, prefix, rel);
    check(fs.existsSync(full)
      && fs.lstatSync(full).isFile()
      && !fs.lstatSync(full).isSymbolicLink(),
      'missing/non-file ' + name + ' ' + rel);
  }
}

inventory(manifest.sifFiles, 'sif', 'sifFiles');
inventory(manifest.webFiles, 'web', 'webFiles');
inventory(manifest.webRuntimeFiles, 'web', 'webRuntimeFiles');
inventory(payPrivate, 'web', 'pay-web-dependencies');

const declaredSif = new Set(manifest.sifFiles);
function collect(relativeDir, suffix) {
  const found = [];
  const base = path.join(root, 'sif');
  function walk(dir) {
    for (const item of fs.readdirSync(dir, {withFileTypes: true})) {
      const full = path.join(dir, item.name);
      check(!item.isSymbolicLink(), 'runtime symlink: ' + full);
      if (item.isDirectory()) walk(full);
      else if (item.isFile() && item.name.endsWith(suffix)) {
        found.push(path.relative(base, full).split(path.sep).join('/'));
      }
    }
  }
  walk(path.join(base, relativeDir));
  return found;
}
const requiredSif = [
  ...collect('src', '.php'),
  ...collect('public/api', '.php'),
  ...collect('database/migrations', '.sql')
];
const missingSif = requiredSif.filter(p => !declaredSif.has(p));
check(missingSif.length === 0, 'undeclared SIF runtime: ' + missingSif.join(', '));

const requiredPack = [
  'inc/PackEnrollmentMoneyAllocator.php',
  'inc/PackEnrollmentPostCommitMailer.php',
  'inc/PackEnrollmentRequestFingerprint.php',
  'inc/PackIntentResponseGuard.php',
  'inc/PackPaymentConfirmationPost.php'
];
for (const rel of requiredPack) {
  check(manifest.webRuntimeFiles.includes(rel), 'PACK helper absent from PAY runtime: ' + rel);
}
for (const rel of ['inc/PackIntentResponseGuard.php',
                   'inc/PackPaymentConfirmationPost.php']) {
  check(payPrivate.includes(rel), 'PACK guard absent from private PAY inventory: ' + rel);
}
// The main-reconciled PACK return helpers cannot be silently lost on the next
// selective merge. This only verifies packaging; it does not authenticate them.
for (const rel of ['inc/PayPackReturnContext.php', 'inc/PayPackStatusClient.php']) {
  check(manifest.webRuntimeFiles.includes(rel), 'PACK return helper absent: ' + rel);
}
// The browsing return paths carry session capability: they belong in private
// PAY, not the public WEB release. Detect packaging regressions without
// actually building a release.
const packReturn = [
  'inc/PayPackReturnContext.php',
  'inc/PayPackStatusClient.php',
  'ajax/consultar_estat_pagament_pack.php',
  'js1619773569/pay-pack-return.js',
  'respostaPagamentPack.php'
];
const builder = fs.readFileSync(path.join(root, 'sif/scripts/build-pay-dev-overlay.cjs'), 'utf8');
const packList = builder.match(/const packReturnFiles = \[([\s\S]*?)\];/);
check(!!packList, 'PAY builder must define private PACK return files');
for (const rel of packReturn) {
  check(packList[1].includes("'" + rel + "'"), 'PAY private list lacks ' + rel);
  check(payPrivate.includes(rel), 'PAY private dependencies lack ' + rel);
}
check(builder.includes('const privatePackReturnDependencies = new Set(packReturnFiles)'),
  'PAY builder must use PACK return privacy set');
check(builder.includes("if (!privatePackReturnDependencies.has(file)) copy('web/'+file,'web-dev/htdocs/'+file)"),
  'WEB-files copy must exclude private PACK return endpoints');
check(builder.includes('!privatePackReturnDependencies.has(file))'),
  'WEB-runtime copy must exclude private PACK return capabilities');

console.log(JSON.stringify({
  uc: 'UC-015', type: 'read_only_release_closure',
  checked: assertions, runtimeSources: requiredSif.length,
  missingRuntime: missingSif.length,
  sifFiles: manifest.sifFiles.length,
  webFiles: manifest.webFiles.length,
  webRuntimeFiles: manifest.webRuntimeFiles.length,
  privatePayDependencies: payPrivate.length,
  requiresCompleteExecuted: false,
  phpInspectorsExecuted: false,
  hostingVerified: false
}, null, 2));
