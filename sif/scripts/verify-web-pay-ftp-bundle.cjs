'use strict';
// Offline, read-only verifier for a WEB/PAY FTP bundle. Never runs PHP, SQL or HTTP.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const directory = path.resolve(process.argv[2] || '');
if (process.argv.length !== 3) {
  console.error('Usage: node sif/scripts/verify-web-pay-ftp-bundle.cjs <generated-bundle-directory>');
  process.exit(2);
}
function fail(message) { throw new Error('UNSAFE_FTP_BUNDLE: ' + message); }
function regularFile(relative) {
  if (typeof relative !== 'string' || !relative ||
      relative.includes('\\') || relative.startsWith('/') ||
      relative.split('/').some(part => !part || part === '.' || part === '..')) {
    fail('invalid path ' + relative);
  }
  let current = directory;
  for (const component of relative.split('/')) {
    current = path.join(current, component);
    const stat = fs.lstatSync(current);
    if (stat.isSymbolicLink()) fail('symlink ' + relative);
  }
  if (!fs.lstatSync(current).isFile()) fail('not regular file ' + relative);
  return current;
}
function json(relative) { return JSON.parse(fs.readFileSync(regularFile(relative), 'utf8')); }
function hash(relative) {
  return crypto.createHash('sha256').update(fs.readFileSync(regularFile(relative))).digest('hex');
}
const integrity = json('bundle-integrity.json');
const release = json('manifest.json');
if (!Array.isArray(integrity.files) || !Array.isArray(release.files) ||
    integrity.readyToActivate !== false || release.readyToActivate !== false ||
    release.sourceWorkingTreeModified !== false || !release.sourceCommit ||
    integrity.sourceCommit !== release.sourceCommit) fail('release metadata or source commit');
const expected = new Map();
for (const entry of integrity.files) {
  if (!entry || typeof entry.sha256 !== 'string' ||
      !/^[a-f0-9]{64}$/.test(entry.sha256) || expected.has(entry.path) ||
      entry.path === 'bundle-integrity.json') fail('duplicate/invalid integrity entry');
  expected.set(entry.path, entry.sha256);
}
function walk(dir, prefix = '') {
  for (const entry of fs.readdirSync(dir, {withFileTypes:true})) {
    const relative = prefix ? prefix + '/' + entry.name : entry.name;
    if (entry.isSymbolicLink()) fail('symlink ' + relative);
    if (entry.isDirectory()) walk(path.join(dir,entry.name), relative);
    else if (entry.isFile()) {
      if (relative === 'bundle-integrity.json') continue;
      if (!expected.has(relative)) fail('unlisted file ' + relative);
      if (hash(relative) !== expected.get(relative)) fail('hash mismatch ' + relative);
      expected.delete(relative);
    } else fail('special file ' + relative);
  }
}
walk(directory);
if (expected.size) fail('files absent: ' + [...expected.keys()].slice(0, 10).join(', '));
if (release.codeDependenciesComplete !== true || release.missingRuntimeDependencies.length) {
  fail('dependency gate not complete');
}
const destinations = new Set();
let web = 0, pay = 0;
for (const f of release.files) {
  if (!f || typeof f.destination !== 'string' || destinations.has(f.destination) ||
      !/^[a-f0-9]{64}$/.test(f.sha256)) fail('invalid release file entry');
  destinations.add(f.destination);
  const target = f.destination;
  if (!target.startsWith('web-dev/htdocs/') && !target.startsWith('pay-dev/htdocs/') &&
      !target.startsWith('configuration/')) fail('unexpected release destination ' + target);
  if (target.startsWith('web-dev/htdocs/')) web++;
  if (target.startsWith('pay-dev/htdocs/')) pay++;
  if (target.startsWith('pay-dev/htdocs/public/') &&
      /\.(?:sql|ini|json|key|pem|p12|pfx)$/i.test(target)) fail('private data in PAY public ' + target);
  if (target.includes('/original/') || target.includes('/codi-drive/') ||
      /(?:^|\/)(?:private\/config\/runtime-secrets\.ini|\.env)(?:$|\/)/.test(target)) {
    fail('forbidden release file ' + target);
  }
  if (hash(target) !== f.sha256) fail('release hash mismatch ' + target);
}
if (!web || !pay) fail('one deployment destination is empty');
for (const required of ['INSTAL-LACIO-FTP.md', 'inventory/routes.json',
  'inventory/connections.json', 'inventory/migrations.json',
  'inventory/physical-validation.json', 'dependency-report.json',
  'sif-code-report.json']) {
  regularFile(required);
}
const dependency = json('dependency-report.json');
const core = json('sif-code-report.json');
if (dependency.code_dependencies_complete !== true || core.code_dependencies_complete !== true)
  fail('failed PHP code inspector');
console.log(JSON.stringify({
  ok:true,sourceCommit:release.sourceCommit,webFiles:web,payFiles:pay,
  verifiedIntegrityEntries:integrity.files.length,
  scope:'LOCAL_FILES_ONLY_NOT_HOSTING_OR_DATABASE',readyToActivate:false
},null,2));
