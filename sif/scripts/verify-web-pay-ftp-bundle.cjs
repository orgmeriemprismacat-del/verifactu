'use strict';
// Offline and read-only. Rejects a modified bundle, unexpected source placement
// or leaked sensitive material; never probes MySQL, HTTP or the hosting.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
if (process.argv.length !== 3) {
  console.error('Usage: node verify-web-pay-ftp-bundle.cjs <bundle-directory>');
  process.exit(2);
}
const directory = path.resolve(process.argv[2]);
if (!fs.existsSync(directory) || fs.lstatSync(directory).isSymbolicLink() || !fs.lstatSync(directory).isDirectory()) {
  throw new Error('UNSAFE_FTP_BUNDLE: invalid bundle directory');
}
const fail = message => { throw new Error('UNSAFE_FTP_BUNDLE: ' + message); };
const safe = relative => typeof relative === 'string' && relative.length > 0 &&
  !relative.startsWith('/') && !relative.includes('\\') && !relative.includes('\0') &&
  relative.split('/').every(part => part !== '' && part !== '.' && part !== '..');
function file(relative) {
  if (!safe(relative)) fail('invalid path: ' + relative);
  let pathname = directory;
  for (const part of relative.split('/')) {
    pathname = path.join(pathname, part);
    let stat;
    try { stat = fs.lstatSync(pathname); }
    catch { fail('missing file: ' + relative); }
    if (stat.isSymbolicLink()) fail('symlink: ' + relative);
  }
  if (!fs.lstatSync(pathname).isFile()) fail('not a regular file: ' + relative);
  return pathname;
}
const sha = relative => crypto.createHash('sha256').update(fs.readFileSync(file(relative))).digest('hex');
const json = relative => JSON.parse(fs.readFileSync(file(relative), 'utf8'));
const integrity = json('bundle-integrity.json');
const release = json('manifest.json');
if (!Array.isArray(integrity.files) || !Array.isArray(release.files) ||
    integrity.readyToActivate !== false || release.readyToActivate !== false ||
    release.codeDependenciesComplete !== true ||
    release.sourceWorkingTreeModified !== false ||
    !/^[a-f0-9]{40}$/i.test(release.sourceCommit || '') ||
    integrity.sourceCommit !== release.sourceCommit ||
    !Array.isArray(release.missingRuntimeDependencies) ||
    release.missingRuntimeDependencies.length) fail('release metadata is incomplete');
const included = new Map();
for (const entry of integrity.files) {
  if (!entry || !safe(entry.path) || !/^[a-f0-9]{64}$/.test(entry.sha256 || '') ||
      included.has(entry.path) || entry.path === 'bundle-integrity.json') {
    fail('invalid or duplicated hash inventory');
  }
  included.set(entry.path, entry.sha256);
}
const legitSupport = new Set([
  'manifest.json', 'dependency-report.json', 'sif-code-report.json',
  'LLEGIU-ABANS-DE-PUJAR.md', 'INSTAL-LACIO-FTP.md',
  'WEB-FULL-NO-GO-CHECKLIST.md'
]);
const releasePaths = new Set();
const generatedPayPrivate = new Set([
  'pay-dev/htdocs/private/config/.htaccess',
  'pay-dev/htdocs/private/certificates/.htaccess',
  'pay-dev/htdocs/private/documents/.htaccess',
  'pay-dev/htdocs/private/logs/.htaccess',
  'pay-dev/htdocs/private/aeat-evidence/.htaccess',
  'pay-dev/htdocs/private/checkout-release/release-manifest.json'
]);
let payCount = 0, webCount = 0;
for (const item of release.files) {
  const destination = item && item.destination, source = item && item.source;
  if (!safe(destination) || !safe(source) || releasePaths.has(destination) ||
      !/^[a-f0-9]{64}$/.test(item.sha256 || '')) fail('invalid release file entry');
  releasePaths.add(destination);
  if (destination.startsWith('web-dev/htdocs/')) {
    if (!source.startsWith('web/') || source !== 'web/' + destination.slice('web-dev/htdocs/'.length))
      fail('WEB file source mismatch: ' + destination);
    webCount++;
  } else if (destination.startsWith('pay-dev/htdocs/private/checkout-release/')) {
    if (source !== 'web/' + destination.slice('pay-dev/htdocs/private/checkout-release/'.length))
      fail('PAY private checkout source mismatch: ' + destination);
    payCount++;
  } else if (destination.startsWith('pay-dev/htdocs/')) {
    if (source !== 'sif/' + destination.slice('pay-dev/htdocs/'.length))
      fail('SIF destination/source mismatch: ' + destination);
    payCount++;
  } else if (destination === 'configuration/pay-domain.development.runtime-secrets.example.ini') {
    if (source !== 'sif/config/pay-domain.development.runtime-secrets.example.ini')
      fail('unexpected PAY example source');
  } else fail('unexpected release destination: ' + destination);
  if (!included.has(destination) || included.get(destination) !== item.sha256)
    fail('release file absent from global hash list: ' + destination);
}
if (!webCount || !payCount) fail('WEB or PAY file list empty');
function noSensitivePath(relative) {
  if (!safe(relative)) fail('unsafe path: ' + relative);
  const lower = relative.toLowerCase();
  if (/(^|\/)(?:original|codi-drive|\.git|tests)(\/|$)/.test(lower) ||
      /(^|\/)(?:\.env(?:\.|$)|\.htpasswd$|runtime-secrets\.ini$)/.test(lower) ||
      /\.(?:pem|p12|pfx|key|bak|backup|sql\.gz)$/.test(lower)) {
    fail('forbidden file: ' + relative);
  }
  if (lower.startsWith('pay-dev/htdocs/public/') &&
      /\.(?:sql|ini|json|pem|p12|pfx|key)$/.test(lower)) fail('private PAY public file: ' + relative);
}
function checkSupport(relative) {
  if (releasePaths.has(relative)) return;
  if (legitSupport.has(relative) ||
      relative.startsWith('configuration/') || relative.startsWith('inventory/') ||
      relative.startsWith('offline-migrations/web/') ||
      generatedPayPrivate.has(relative)) return;
  fail('unexpected non-manifested location: ' + relative);
}
function walk(current, prefix = '') {
  for (const dirent of fs.readdirSync(current, {withFileTypes: true})) {
    const relative = prefix ? prefix + '/' + dirent.name : dirent.name;
    if (dirent.isSymbolicLink()) fail('symlink: ' + relative);
    if (dirent.isDirectory()) walk(path.join(current, dirent.name), relative);
    else if (dirent.isFile()) {
      if (relative === 'bundle-integrity.json') continue;
      noSensitivePath(relative);
      checkSupport(relative);
      const expected = included.get(relative);
      if (!expected || sha(relative) !== expected) fail('missing or mismatched SHA-256: ' + relative);
      included.delete(relative);
    } else fail('special file: ' + relative);
  }
}
walk(directory);
if (included.size) fail('missing files: ' + [...included.keys()].slice(0, 5).join(','));
for (const entry of release.files) if (sha(entry.destination) !== entry.sha256) fail('invalid release SHA: ' + entry.destination);
for (const required of ['INSTAL-LACIO-FTP.md', 'inventory/routes.json',
  'inventory/connections.json', 'inventory/migrations.json',
  'inventory/physical-validation.json', 'inventory/transfer-plan.json',
  'dependency-report.json', 'sif-code-report.json']) {
  file(required);
}
if (json('dependency-report.json').code_dependencies_complete !== true ||
    json('sif-code-report.json').code_dependencies_complete !== true) {
  fail('PHP code inspector failed');
}
const transferPlan = json('inventory/transfer-plan.json');
if (transferPlan?.sourceCommit !== release.sourceCommit ||
    transferPlan?.deploymentAuthorized !== false ||
    transferPlan?.readyToActivate !== false ||
    transferPlan?.web?.documentRoot !== null ||
    transferPlan?.web?.documentRootPhysicallyConfirmed !== false ||
    transferPlan?.pay?.documentRootPhysicallyConfirmed !== true ||
    transferPlan?.includesSqlExecution !== false ||
    transferPlan?.startsWorkers !== false ||
    transferPlan?.configuresFlags !== false ||
    !Array.isArray(transferPlan?.files) ||
    transferPlan?.fileCount !== transferPlan.files.length) {
  fail('unsafe or missing FTPS transfer plan');
}
const planned = new Map();
for (const item of transferPlan.files) {
  if (!item || !safe(item.sourceInBundle) || planned.has(item.sourceInBundle) ||
      !/^[a-f0-9]{64}$/.test(item.sha256 || '') ||
      item.uploadAuthorized !== false || item.backupExistingFirst !== true ||
      item.verifyRemoteBytesAfterCopy !== true ||
      !['pay-dev.prisma.cat','web-dev.prisma.cat'].includes(item.host) ||
      !(releasePaths.has(item.sourceInBundle) || generatedPayPrivate.has(item.sourceInBundle))) {
    fail('unsafe FTPS transfer entry');
  }
  if (sha(item.sourceInBundle) !== item.sha256) fail('FTPS transfer SHA mismatch');
  planned.set(item.sourceInBundle, item);
}
for (const entry of release.files) {
  if (entry.destination === 'configuration/pay-domain.development.runtime-secrets.example.ini') continue;
  if (!planned.has(entry.destination) || planned.get(entry.destination).sha256 !== entry.sha256) {
    fail('release file omitted from transfer plan: ' + entry.destination);
  }
}
if (transferPlan.web.files !== [...planned.values()].filter(item => item.host === 'web-dev.prisma.cat').length ||
    transferPlan.pay.files !== [...planned.values()].filter(item => item.host === 'pay-dev.prisma.cat').length) {
  fail('transfer plan counts mismatch');
}
console.log(JSON.stringify({ok: true, sourceCommit: release.sourceCommit,
  webFiles: webCount, payFiles: payCount,
  verifiedIntegrityEntries: integrity.files.length,
  scope: 'LOCAL_FILES_ONLY_NOT_HOSTING_OR_DATABASE', readyToActivate: false}, null, 2));
