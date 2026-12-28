#!/usr/bin/env node
'use strict';
// Build only a local, new, minimal private staging directory. Never deploy.
// PHP sources and Template.php remain canonical in intranet/.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const src = path.join(root, 'intranet');
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/course-change-notice-release.json'), 'utf8'));
const dest = process.argv[2] && path.resolve(process.argv[2]);
if (!dest || process.argv.length !== 3 || fs.existsSync(dest)) throw Error('New local staging directory required');
if (dest.startsWith(root + path.sep) || dest === root) throw Error('Stage outside the repository');
if (manifest.schema !== 'UC071_PAID_NOTICE_RELEASE_V1') throw Error('Invalid manifest');
const files = Object.entries(manifest.files);
if (files.length !== 17) throw Error('Unexpected assembly');
const checked = files.map(([rel, expected]) => {
  if (!/^(app|templates\/secretaria\/canvi-curs)\/[a-zA-Z0-9_-]+\.php$/.test(rel) || !/^[a-f0-9]{64}$/.test(expected))
    throw Error('Unexpected path or checksum');
  const original = path.join(src, rel);
  if (fs.realpathSync(original) !== original || !fs.statSync(original).isFile()) throw Error('Invalid canonical source: ' + rel);
  const bytes = fs.readFileSync(original);
  if (crypto.createHash('sha256').update(bytes).digest('hex') !== expected) throw Error('Canonical file differs: ' + rel);
  return [rel, bytes];
});
fs.mkdirSync(dest, {mode: 0o700});
try {
  for (const [rel, bytes] of checked) {
    const target = path.join(dest, rel);
    fs.mkdirSync(path.dirname(target), {recursive: true, mode: 0o700});
    fs.writeFileSync(target, bytes, {flag: 'wx', mode: 0o600});
  }
} catch (err) {
  fs.rmSync(dest, {recursive: true, force: true});
  throw err;
}
console.log('PASS ' + checked.length + ' canonical UC071 private files staged; no deployment');
