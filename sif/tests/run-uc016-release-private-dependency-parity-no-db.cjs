#!/usr/bin/env node
'use strict';

/**
 * Read-only UC-016 release gate. The PAY overlay builder copies webFiles,
 * webRuntimeFiles and reviewed return-only dependencies. Confirm that those
 * source lists cover every declared private PAY dependency without duplicate
 * copy destinations. No output package, secrets, database or network.
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '../..');
const manifest = require('../config/pay-domain-deployment.json');
const dependencies = require('../config/pay-web-dependencies.json');
const builder = fs.readFileSync(path.join(root, 'sif/scripts/build-pay-dev-overlay.cjs'), 'utf8');

let checks = 0;
function check(label, fn) {
  try {
    fn();
    ++checks;
    console.log('[PASS] ' + label);
  } catch (error) {
    console.error('[FAIL] ' + label + ': ' + error.message);
    process.exitCode = 1;
  }
}
function validPath(v) {
  assert.equal(typeof v, 'string');
  assert.match(v, /^[A-Za-z0-9_./-]+$/);
  assert.ok(v !== '' && !v.startsWith('/') && !v.includes('..'));
}
function assertFiles(prefix, names) {
  for (const name of names) {
    validPath(name);
    const absolute = path.join(root, prefix, name);
    const stat = fs.lstatSync(absolute);
    assert.ok(stat.isFile() && !stat.isSymbolicLink(), prefix + '/' + name + ' not a regular file');
  }
}
function reviewedReturnList(name) {
  const match = builder.match(new RegExp('const ' + name + ' = \\[([\\s\\S]*?)\\];'));
  assert.ok(match, 'Missing ' + name + ' in canonical PAY builder');
  return [...match[1].matchAll(/'([^']+)'/g)].map(x => x[1]);
}
const returnLists = ['courseReturnFiles', 'groupReturnFiles', 'packReturnFiles'];
const allReturns = returnLists.flatMap(reviewedReturnList);
const privateManifest = manifest.webFiles.filter(x => x !== '.htaccess');
const privateRuntime = manifest.webRuntimeFiles;
const privateCopies = new Set([...privateManifest, ...privateRuntime, ...allReturns]);

check('SIF / WEB / private WEB manifest lists unique and safe', () => {
  for (const list of [manifest.sifFiles, manifest.webFiles, manifest.webRuntimeFiles, dependencies]) {
    assert.ok(Array.isArray(list));
    assert.equal(new Set(list).size, list.length);
    list.forEach(validPath);
  }
});
check('No duplicate private PAY destination in webFiles and webRuntimeFiles', () => {
  const standard = new Set(privateManifest);
  assert.deepEqual(privateRuntime.filter(x => standard.has(x)), []);
});
check('Every declared PAY private dependency is included in copy paths', () => {
  assert.deepEqual(dependencies.filter(x => !privateCopies.has(x)), []);
});
check('Grouped token helpers are included and existing WEB URL helper is not copied twice', () => {
  for (const name of [
    'inc/GroupedPaymentAccessToken.php',
    'inc/GroupedPaymentLegacyCompatibility.php',
    'inc/GroupedPaymentTokenPolicy.php',
  ]) {
    assert.ok(privateRuntime.includes(name), name + ' missing from private PAY runtime');
  }
  assert.ok(manifest.webFiles.includes('inc/PrismaPayUrls.php'));
  assert.ok(!privateRuntime.includes('inc/PrismaPayUrls.php'));
});
check('All declared WEB, SIF and explicit return sources exist as regular files', () => {
  assertFiles('web', [...new Set([...manifest.webFiles, ...privateRuntime, ...allReturns, ...dependencies])]);
  assertFiles('sif', manifest.sifFiles);
});
check('All SIF PHP/SQL service runtime sources are declared', () => {
  const included = new Set(manifest.sifFiles);
  function scan(relative, extensions) {
    const dir = path.join(root, 'sif', relative);
    for (const entry of fs.readdirSync(dir, {withFileTypes: true})) {
      const child = path.posix.join(relative, entry.name);
      if (entry.isSymbolicLink()) throw new Error('Symlink in SIF runtime: ' + child);
      if (entry.isDirectory()) scan(child, extensions);
      else if (extensions.some(ext => child.endsWith(ext))) {
        assert.ok(included.has(child), 'SIF runtime missing from manifest: ' + child);
      }
    }
  }
  scan('src', ['.php']);
  scan('public/api', ['.php']);
  scan('database/migrations', ['.sql']);
});
console.log(checks + ' PASS / ' + (process.exitCode ? '1 or more' : '0')
  + ' FAIL (UC-016 PAY release contract; no DB/package generated)');
