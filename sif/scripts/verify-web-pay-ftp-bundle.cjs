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
  'manifest.json', 'dependency-report.json', 'sif-code-report.json', 'php-syntax-report.json',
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
// Only generated support artifacts from this specific builder may appear
// outside release.files. A correctly recomputed SHA does not authorize extra
// scripts, private data or arbitrary SQL in an inventory/configuration folder.
const expectedGenerated = new Set([
  'configuration/servidors-dev/pay-dev/htdocs/private/config/runtime-secrets.example.ini',
  'configuration/servidors-dev/web-dev/php-process.environment.example.txt',
  'configuration/servidors-dev/pay-dev/php-process.environment.example.txt',
  'configuration/servidors-dev/LLEGIU.txt',
  'configuration/web-process.environment.example.txt',
  'inventory/routes.json', 'inventory/runtime-variable-consumers.json',
  'inventory/private-scripts.json', 'inventory/migrations.json',
  'inventory/web-migrations.json', 'inventory/migration-catalog.json',
  'inventory/connections.json', 'inventory/dependencies.json',
  'inventory/physical-validation.json', 'inventory/full-web-staging.json',
  'inventory/transfer-plan.json'
]);
const offlineWebSql = new Set();
// This is measured from the actual staged tree, not trusted from a JSON report.
const stagedPhpCounts = {'web-dev':0,'pay-dev':0};
function checkSupport(relative) {
  if (releasePaths.has(relative) || legitSupport.has(relative) ||
      expectedGenerated.has(relative) || generatedPayPrivate.has(relative)) return;
  if (/^offline-migrations\/web\/\d{4}_\d{2}_\d{2}_[A-Za-z0-9_]+\.sql$/.test(relative)) {
    offlineWebSql.add(relative);
    return;
  }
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
      for (const host of ['web-dev','pay-dev']) {
        if (relative.startsWith(host + '/htdocs/') && /\.php$/i.test(relative)) stagedPhpCounts[host]++;
      }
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
// Offline WEB migrations are review artifacts, not deployable PHP/DDL.
// Match each against its explicit catalog; reject even hash-listed rogue SQL.
if (offlineWebSql.size || fs.existsSync(path.join(directory,'inventory/web-migrations.json'))) {
  const catalog = json('inventory/web-migrations.json');
  if (catalog?.scope !== 'WEB_SQL_OFFLINE_REVIEW_ONLY' ||
      catalog.executionAuthorized !== false || catalog.appliedSchemaVerified !== false ||
      !Array.isArray(catalog.files) || catalog.count !== catalog.files.length ||
      catalog.count !== offlineWebSql.size) fail('WEB migration review catalog mismatch');
  const seen = new Set();
  for (const entry of catalog.files) {
    if (!entry || !safe(entry.source) ||
        !/^web\/database\/migrations\/\d{4}_\d{2}_\d{2}_[A-Za-z0-9_]+\.sql$/.test(entry.source) ||
        entry.destination !== 'offline-migrations/web/' + path.posix.basename(entry.source) ||
        !offlineWebSql.has(entry.destination) || seen.has(entry.destination) ||
        !/^[a-f0-9]{64}$/.test(entry.sha256 || '') ||
        entry.appliedOnHosting !== null || sha(entry.destination) !== entry.sha256) {
      fail('unsafe offline WEB migration catalog entry');
    }
    seen.add(entry.destination);
  }
}
for (const required of ['INSTAL-LACIO-FTP.md', 'inventory/routes.json',
  'inventory/connections.json', 'inventory/migrations.json',
  'inventory/physical-validation.json', 'inventory/transfer-plan.json',
  'dependency-report.json', 'sif-code-report.json', 'php-syntax-report.json']) {
  file(required);
}
if (json('dependency-report.json').code_dependencies_complete !== true ||
    json('sif-code-report.json').code_dependencies_complete !== true) {
  fail('PHP code inspector failed');
}
const allPhp = json('php-syntax-report.json');
if (allPhp.ok !== true || allPhp.php_syntax_complete !== true ||
    allPhp.scope !== 'ALL_STAGED_PHP_PARSE_ONLY_NOT_APPLICATION_EXECUTION' ||
    allPhp.readyToActivate !== false || !Number.isSafeInteger(allPhp.checked_php) ||
    allPhp.checked_php < 2 ||
    !Number.isSafeInteger(allPhp.counts_by_host?.['web-dev']) ||
    !Number.isSafeInteger(allPhp.counts_by_host?.['pay-dev']) ||
    allPhp.counts_by_host['web-dev'] < 1 || allPhp.counts_by_host['pay-dev'] < 1 ||
    allPhp.counts_by_host['web-dev'] + allPhp.counts_by_host['pay-dev'] !== allPhp.checked_php ||
    allPhp.counts_by_host['web-dev'] !== stagedPhpCounts['web-dev'] ||
    allPhp.counts_by_host['pay-dev'] !== stagedPhpCounts['pay-dev'] ||
    !Array.isArray(allPhp.syntax_errors) || allPhp.syntax_errors.length !== 0 ||
    !Array.isArray(allPhp.unsafe_files) || allPhp.unsafe_files.length !== 0) {
  fail('full staged PHP syntax inspection missing or failed');
}
// The transfer ledger is operator-facing: verify destination paths and roles,
// not only its own SHA-256 inventory. A recomputed hash cannot legitimize
// silently pointing a valid payload at a different host or remote file.
const transferPlan = json('inventory/transfer-plan.json');
const transferVerification = require('./lib/ftps-transfer-plan-policy.cjs')
  .validate(directory, release, transferPlan);
console.log(JSON.stringify({ok: true, sourceCommit: release.sourceCommit,
  webFiles: webCount, payFiles: payCount,
  verifiedIntegrityEntries: integrity.files.length,
  scope: 'LOCAL_FILES_ONLY_NOT_HOSTING_OR_DATABASE', readyToActivate: false}, null, 2));
