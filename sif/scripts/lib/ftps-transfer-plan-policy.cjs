'use strict';
// Validate the human-facing FTPS destination ledger independently of its SHA.
// A self-consistent checksum does not authorize changing an upload path.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const generatedPrivate = [
  ...['config', 'certificates', 'documents', 'logs', 'aeat-evidence']
    .map(name => `pay-dev/htdocs/private/${name}/.htaccess`),
  'pay-dev/htdocs/private/checkout-release/release-manifest.json',
];
const neverTransfer = [
  'configuration/**', 'inventory/**', 'offline-migrations/**',
  'runtime-secrets.ini', '*.pem', '*.key', '*.p12', '*.pfx', '*.zip', '*.sha256',
];
const protectedRemoteData = [
  'private/documents/**', 'private/logs/**',
  'private/certificates/**', 'private/config/runtime-secrets.ini',
];
const fields = [
  'host', 'relativePathUnderHostStagingRoot', 'sourceInBundle', 'sha256',
  'bytes', 'kind', 'role', 'uploadAuthorized', 'backupExistingFirst',
  'verifyRemoteBytesAfterCopy', 'source',
].sort().join('|');
const fail = reason => { throw new Error('FTPS_TRANSFER_PLAN_POLICY: ' + reason); };
const safe = value => typeof value === 'string' && value.length > 0 &&
  !value.startsWith('/') && !value.includes('\\') && !value.includes('\0') &&
  value.split('/').every(part => part !== '' && part !== '.' && part !== '..');
const hash = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
function read(root, relative) {
  if (!safe(relative)) fail('unsafe file path: ' + relative);
  let current = root;
  for (const part of relative.split('/')) {
    current = path.join(current, part);
    let stat;
    try { stat = fs.lstatSync(current); }
    catch { fail('missing staged file: ' + relative); }
    if (stat.isSymbolicLink()) fail('linked staged file: ' + relative);
  }
  if (!fs.lstatSync(current).isFile()) fail('not a regular file: ' + relative);
  return fs.readFileSync(current);
}
function validate(root, manifest, plan) {
  if (!plan || typeof plan !== 'object' || !manifest || typeof manifest !== 'object' ||
      plan.scope !== 'LOCAL_FTPS_FILE_MAPPING_NO_REMOTE_CONNECTION' ||
      plan.sourceCommit !== manifest.sourceCommit ||
      plan.deploymentAuthorized !== false || plan.readyToActivate !== false ||
      plan.includesSqlExecution !== false || plan.startsWorkers !== false ||
      plan.configuresFlags !== false ||
      plan.web?.host !== 'web-dev.prisma.cat' ||
      plan.web?.documentRoot !== null ||
      plan.web?.documentRootPhysicallyConfirmed !== false ||
      plan.pay?.host !== 'pay-dev.prisma.cat' ||
      plan.pay?.htdocsRoot !== '/furanet/sites/pay-dev.prisma.cat/web/htdocs' ||
      plan.pay?.documentRoot !== '/furanet/sites/pay-dev.prisma.cat/web/htdocs/public' ||
      plan.pay?.documentRootPhysicallyConfirmed !== true ||
      JSON.stringify(plan.neverTransfer) !== JSON.stringify(neverTransfer) ||
      JSON.stringify(plan.protectedRemoteData) !== JSON.stringify(protectedRemoteData) ||
      typeof plan.policy !== 'string' || !plan.policy.includes('never remote-delete') ||
      !Array.isArray(plan.files) || !Array.isArray(manifest.files)) {
    fail('unsafe top-level transfer policy');
  }
  const expected = new Map();
  const build = (destination, source, checksum, kind) => {
    if (!safe(destination) || expected.has(destination)) fail('duplicate/unsafe destination: ' + destination);
    let host, subpath, role;
    if (destination.startsWith('web-dev/htdocs/')) {
      host = 'web-dev.prisma.cat';
      subpath = destination.slice('web-dev/htdocs/'.length);
      role = 'WEB_DOCUMENTROOT_REQUIRES_PHYSICAL_CONFIRMATION';
    } else if (destination.startsWith('pay-dev/htdocs/')) {
      host = 'pay-dev.prisma.cat';
      subpath = destination.slice('pay-dev/htdocs/'.length);
      role = subpath.startsWith('public/') ? 'PAY_PUBLIC_DOCUMENTROOT' : 'PAY_PRIVATE_OUTSIDE_DOCUMENTROOT';
    } else fail('non-transferable destination: ' + destination);
    if (!safe(subpath)) fail('empty/unsafe host subpath: ' + destination);
    const bytes = read(root, destination);
    if (hash(bytes) !== checksum) fail('staged checksum mismatch: ' + destination);
    expected.set(destination, {
      host, relativePathUnderHostStagingRoot:subpath, sourceInBundle:destination,
      sha256:checksum, bytes:bytes.length, kind, role,
      uploadAuthorized:false, backupExistingFirst:true, verifyRemoteBytesAfterCopy:true,
      source,
    });
  };
  for (const item of manifest.files) {
    if (!item || !safe(item.destination) || !safe(item.source) ||
        !/^[0-9a-f]{64}$/.test(item.sha256 || '')) fail('invalid release manifest entry');
    if (item.destination === 'configuration/pay-domain.development.runtime-secrets.example.ini') {
      if (item.source !== 'sif/config/pay-domain.development.runtime-secrets.example.ini')
        fail('bad non-transferable example source');
      continue;
    }
    build(item.destination,item.source,item.sha256,'VERSIONED_CODE_OR_PRIVATE_SQL');
  }
  for (const destination of generatedPrivate) {
    const body = read(root, destination);
    if (destination.endsWith('/.htaccess') && body.toString('utf8') !== 'Require all denied\n') {
      fail('private deny rule content changed: ' + destination);
    }
    const kind = destination.endsWith('/.htaccess')
      ? 'GENERATED_PRIVATE_DENY_RULE' : 'GENERATED_PRIVATE_RELEASE_LEDGER';
    build(destination,null,hash(body),kind);
  }
  if (plan.fileCount !== expected.size || plan.files.length !== expected.size ||
      !Number.isSafeInteger(plan.bytes) || plan.bytes < 0) fail('transfer entry counts');
  const seen = new Set();
  let totalBytes = 0, web = 0, pay = 0;
  for (const row of plan.files) {
    if (!row || typeof row !== 'object' || Object.keys(row).sort().join('|') !== fields ||
        !safe(row.sourceInBundle) || seen.has(row.sourceInBundle)) fail('invalid/duplicate transfer entry');
    const correct = expected.get(row.sourceInBundle);
    if (!correct) fail('extra or unauthorized transfer destination: ' + row.sourceInBundle);
    for (const key of Object.keys(correct)) {
      if (row[key] !== correct[key]) fail('mismatched '+key+' for '+row.sourceInBundle);
    }
    seen.add(row.sourceInBundle);
    totalBytes += row.bytes;
    if (row.host === 'web-dev.prisma.cat') ++web;
    else ++pay;
  }
  if (totalBytes !== plan.bytes || web !== plan.web.files || pay !== plan.pay.files)
    fail('inconsistent host counts/bytes');
  return {verifiedTransferFiles:seen.size,webFiles:web,payFiles:pay,bytes:totalBytes};
}
module.exports = {validate, generatedPrivate};
