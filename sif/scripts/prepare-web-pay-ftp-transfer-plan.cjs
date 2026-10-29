#!/usr/bin/env node
'use strict';
// Creates a deterministic, read-only FTPS per-host copying ledger from the
// already-built and inspected package. Does not connect to remote systems.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

if (process.argv.length !== 3) {
  console.error('Usage: node prepare-web-pay-ftp-transfer-plan.cjs <bundle-directory>');
  process.exit(2);
}
const bundle = path.resolve(process.argv[2]);
const fail = reason => { throw new Error('UNSAFE_FTPS_TRANSFER_PLAN: ' + reason); };
const safe = p => typeof p === 'string' && p.length > 0 && !p.startsWith('/') &&
  !p.includes('\\') && !p.includes('\0') &&
  p.split('/').every(part => part && part !== '.' && part !== '..');
const sha = data => crypto.createHash('sha256').update(data).digest('hex');
function file(relative) {
  if (!safe(relative)) fail('unsafe pathname: ' + relative);
  let pathname = bundle;
  for (const part of relative.split('/')) {
    pathname = path.join(pathname, part);
    if (!fs.existsSync(pathname) || fs.lstatSync(pathname).isSymbolicLink()) {
      fail('missing or linked source: ' + relative);
    }
  }
  if (!fs.lstatSync(pathname).isFile()) fail('source is not regular: ' + relative);
  return fs.readFileSync(pathname);
}
if (!fs.existsSync(bundle) || fs.lstatSync(bundle).isSymbolicLink() || !fs.lstatSync(bundle).isDirectory()) {
  fail('invalid bundle directory');
}
const manifest = JSON.parse(file('manifest.json').toString('utf8'));
if (manifest.environment !== 'development' || manifest.readyToActivate !== false ||
    manifest.codeDependenciesComplete !== true || manifest.sourceWorkingTreeModified !== false ||
    !/^[0-9a-f]{40}$/.test(manifest.sourceCommit || '') || !Array.isArray(manifest.files) ||
    manifest.missingRuntimeDependencies?.length !== 0) fail('release not eligible for staging inventory');
const already = new Set();
const rows = [];
function add(destination, expectedSha, kind, source) {
  if (!safe(destination) || already.has(destination) || !/^[0-9a-f]{64}$/.test(expectedSha || '')) {
    fail('invalid or duplicate transfer target: ' + destination);
  }
  let host, subpath, role;
  if (destination.startsWith('web-dev/htdocs/')) {
    host = 'web-dev.prisma.cat'; subpath = destination.slice('web-dev/htdocs/'.length);
    role = 'WEB_DOCUMENTROOT_REQUIRES_PHYSICAL_CONFIRMATION';
  } else if (destination.startsWith('pay-dev/htdocs/')) {
    host = 'pay-dev.prisma.cat'; subpath = destination.slice('pay-dev/htdocs/'.length);
    role = subpath.startsWith('public/') ? 'PAY_PUBLIC_DOCUMENTROOT' : 'PAY_PRIVATE_OUTSIDE_DOCUMENTROOT';
  } else fail('non-transferable bundle location: ' + destination);
  if (!safe(subpath)) fail('unsafe transfer subpath: ' + destination);
  const body = file(destination);
  if (sha(body) !== expectedSha) fail('source SHA mismatch: ' + destination);
  already.add(destination);
  rows.push({host,relativePathUnderHostStagingRoot:subpath,sourceInBundle:destination,
    sha256:expectedSha,bytes:body.length,kind,role,
    uploadAuthorized:false,backupExistingFirst:true,verifyRemoteBytesAfterCopy:true,
    source});
}
for (const item of manifest.files) {
  if (!item || !safe(item.source) || !safe(item.destination)) fail('invalid manifest file entry');
  if (item.destination === 'configuration/pay-domain.development.runtime-secrets.example.ini') continue;
  const destination = item.destination;
  if (destination.startsWith('web-dev/htdocs/')) {
    if (item.source !== 'web/' + destination.slice('web-dev/htdocs/'.length)) fail('WEB source mismatch');
  } else if (destination.startsWith('pay-dev/htdocs/private/checkout-release/')) {
    if (item.source !== 'web/' + destination.slice('pay-dev/htdocs/private/checkout-release/'.length)) fail('PAY private WEB source mismatch');
  } else if (destination.startsWith('pay-dev/htdocs/')) {
    if (item.source !== 'sif/' + destination.slice('pay-dev/htdocs/'.length)) fail('SIF source mismatch');
  } else fail('non-transferable manifest file');
  add(destination,item.sha256,'VERSIONED_CODE_OR_PRIVATE_SQL',item.source);
}
for (const directory of ['config','certificates','documents','logs','aeat-evidence']) {
  const relative = 'pay-dev/htdocs/private/' + directory + '/.htaccess';
  add(relative,sha(file(relative)),'GENERATED_PRIVATE_DENY_RULE',null);
}
const privateReleaseManifest = 'pay-dev/htdocs/private/checkout-release/release-manifest.json';
add(privateReleaseManifest,sha(file(privateReleaseManifest)),'GENERATED_PRIVATE_RELEASE_LEDGER',null);
rows.sort((a,b) => a.sourceInBundle.localeCompare(b.sourceInBundle));
const web = rows.filter(x => x.host === 'web-dev.prisma.cat');
const pay = rows.filter(x => x.host === 'pay-dev.prisma.cat');
if (!web.length || !pay.length) fail('missing WEB/PAY transfer rows');
const report = {
  scope:'LOCAL_FTPS_FILE_MAPPING_NO_REMOTE_CONNECTION',
  sourceCommit:manifest.sourceCommit,
  deploymentAuthorized:false,readyToActivate:false,
  includesSqlExecution:false,startsWorkers:false,configuresFlags:false,
  web:{host:'web-dev.prisma.cat',documentRoot:null,documentRootPhysicallyConfirmed:false,
    required:'Confirm actual WEB DocumentRoot before any transfer',files:web.length},
  pay:{host:'pay-dev.prisma.cat',htdocsRoot:'/furanet/sites/pay-dev.prisma.cat/web/htdocs',
    documentRoot:'/furanet/sites/pay-dev.prisma.cat/web/htdocs/public',
    documentRootPhysicallyConfirmed:true,files:pay.length},
  neverTransfer:['configuration/**','inventory/**','offline-migrations/**',
    'runtime-secrets.ini','*.pem','*.key','*.p12','*.pfx','*.zip','*.sha256'],
  protectedRemoteData:['private/documents/**','private/logs/**',
    'private/certificates/**','private/config/runtime-secrets.ini'],
  policy:'Back up existing managed paths, compare SHA, copy only listed paths, preserve unmanaged files and secrets, never remote-delete/sync, never activate from this plan',
  fileCount:rows.length,bytes:rows.reduce((n,row)=>n+row.bytes,0),files:rows
};
const target = path.join(bundle,'inventory','transfer-plan.json');
if (fs.existsSync(target)) fail('refusing to overwrite transfer plan');
fs.mkdirSync(path.dirname(target),{recursive:true});
fs.writeFileSync(target,JSON.stringify(report,null,2)+'\n',{flag:'wx'});
console.log(JSON.stringify({ok:true,transferFiles:report.fileCount,webFiles:web.length,payFiles:pay.length,
  webDocumentRootConfirmed:false,readyToActivate:false}));
