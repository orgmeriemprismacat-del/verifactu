#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const publicRoot = path.join(root, 'public');
const manifest = JSON.parse(fs.readFileSync(path.join(publicRoot, 'manifest.json'), 'utf8'));
const deployment = JSON.parse(fs.readFileSync(
  path.join(root, '..', 'sif/config/pay-domain-deployment.json'), 'utf8'
));
const homepage = fs.readFileSync(path.join(publicRoot, 'index.php'), 'utf8');

assert.equal(manifest.name, 'Associació PrisMa');
assert.equal(manifest.lang, 'ca');
assert.equal(manifest.start_url, '/');
assert.equal(manifest.scope, '/');
assert.equal(manifest.display, 'browser', 'do not activate an untested installable PWA');
assert.equal(manifest.theme_color.toLowerCase(), '#496baa');
assert(Array.isArray(manifest.icons) && manifest.icons.length > 0);
for (const icon of manifest.icons) {
  assert(icon.src.startsWith('/') && !icon.src.startsWith('//'), 'same-origin icon');
  assert(!icon.src.includes('..') && !icon.src.includes('?'), 'fixed local icon');
  assert(fs.existsSync(path.join(publicRoot, icon.src.slice(1))),
    'manifest icon must be present in WEB public tree: ' + icon.src);
  assert(deployment.webRuntimeFiles.includes(icon.src.slice(1)),
    'manifest icon must be included in the WEB DEV release: ' + icon.src);
}
assert(homepage.includes('/manifest.json'), 'homepage still references manifest');
assert(deployment.webRuntimeFiles.includes('manifest.json'),
  'WEB runtime must ship the manifest with the homepage');
console.log('WEB manifest valid, local icon and runtime release path PASS (static)');
