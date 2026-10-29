'use strict';
// Release isolation is an explicit pinned exclusion, not a wildcard bypass.
// UC090 is a separate functional front; its unapproved services/API/SQL must
// not be silently shipped with the ordinary WEB/PAY purchase runtime.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const filename = path.resolve(__dirname, '../../config/pay-release-isolated-uc090.json');

function scope(relative) {
  if (typeof relative !== 'string' || relative.startsWith('/') ||
      relative.includes('\\') || relative.includes('\0') ||
      relative.split('/').some(part => !part || part === '.' || part === '..')) return null;
  if (/^src\/Service\/LateDiscount[A-Za-z0-9_]*\.php$/.test(relative))
    return 'servicePhp';
  if (/^public\/api\/late-discount\/[A-Za-z0-9_-]+\.php$/.test(relative))
    return 'publicApiPhp';
  if (/^database\/migrations\/\d{4}_\d{2}_\d{2}_\d+_uc090_[A-Za-z0-9_]+\.sql$/.test(relative))
    return 'migrationSql';
  return null;
}
function gitBlobSha(bytes) {
  return crypto.createHash('sha1').update(Buffer.from('blob ' + bytes.length + '\0')).update(bytes).digest('hex');
}
function validate(repositoryRoot, declaredSifFiles) {
  const root = path.resolve(repositoryRoot);
  const sifRoot = path.join(root, 'sif');
  const isolated = JSON.parse(fs.readFileSync(filename, 'utf8'));
  if (isolated.scope !== 'PAY_DEV_RUNTIME_RELEASE_UC090_ISOLATION' ||
      isolated.policy !== 'EXCLUDED_FROM_FTP_RELEASE_UNTIL_EXPLICIT_UC090_APPROVAL' ||
      isolated.activationAuthorized !== false ||
      isolated.appliedSqlAuthorized !== false || !Array.isArray(isolated.files) ||
      isolated.files.length !== 166 || isolated.counts?.servicePhp !== 118 ||
      isolated.counts?.publicApiPhp !== 22 || isolated.counts?.migrationSql !== 26 ||
      !/^[a-f0-9]{40}$/.test(isolated.baseMainSha || '')) {
    throw new Error('UC090_RELEASE_ISOLATION_MANIFEST_INVALID');
  }
  const declared = new Set(declaredSifFiles);
  const excluded = new Set(), counts={servicePhp:0, publicApiPhp:0, migrationSql:0};
  const paths = isolated.files.map(item => item.path);
  if (JSON.stringify(paths) !== JSON.stringify([...paths].sort())) {
    throw new Error('UC090_ISOLATION_PATHS_NOT_SORTED');
  }
  for (const item of isolated.files) {
    const kind = scope(item?.path);
    if (!kind || excluded.has(item.path) || declared.has(item.path) ||
        !/^[a-f0-9]{40}$/.test(item.gitBlobSha || '')) {
      throw new Error('UC090_RELEASE_ISOLATION_UNSAFE_ENTRY: ' + item?.path);
    }
    const absolute=path.join(sifRoot,item.path);
    if (!fs.existsSync(absolute) || !fs.lstatSync(absolute).isFile() ||
        fs.lstatSync(absolute).isSymbolicLink() ||
        !fs.realpathSync(absolute).startsWith(fs.realpathSync(sifRoot) + path.sep)) {
      throw new Error('UC090_RELEASE_ISOLATION_SOURCE_MISSING: ' + item.path);
    }
    const got = gitBlobSha(fs.readFileSync(absolute));
    if (got !== item.gitBlobSha) {
      throw new Error('UC090_RELEASE_ISOLATION_SOURCE_CHANGED: ' + item.path);
    }
    counts[kind]++;
    excluded.add(item.path);
  }
  for (const kind of Object.keys(counts)) {
    if (counts[kind] !== isolated.counts[kind]) {
      throw new Error('UC090_RELEASE_ISOLATION_COUNT_MISMATCH: ' + kind);
    }
  }
  return {excluded, counts, policy:isolated.policy, baseMainSha:isolated.baseMainSha};
}
module.exports = Object.freeze({validate, scope, gitBlobSha});
