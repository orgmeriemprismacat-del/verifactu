'use strict';
// Pin all UC090 sources that MUST ship in the PAY-DEV code package.
// SQL files are private READ-ONLY package contents, NEVER executed here.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const filename = path.resolve(__dirname, '../../config/pay-release-uc090-included.json');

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
  return crypto.createHash('sha1')
    .update(Buffer.from('blob ' + bytes.length + '\0'))
    .update(bytes).digest('hex');
}
function validate(repositoryRoot, declaredSifFiles) {
  const root = path.resolve(repositoryRoot);
  const sifRoot = path.join(root, 'sif');
  const release = JSON.parse(fs.readFileSync(filename, 'utf8'));
  if (release.scope !== 'PAY_DEV_RUNTIME_RELEASE_UC090_SOURCE_INCLUSION' ||
      release.policy !== 'UC090_CODE_INCLUDED_SQL_PRIVATE_NOT_APPLIED' ||
      release.codeIncluded !== true ||
      release.activationAuthorized !== false ||
      release.appliedSqlAuthorized !== false ||
      !Array.isArray(release.files) || release.files.length !== 166 ||
      release.counts?.servicePhp !== 118 ||
      release.counts?.publicApiPhp !== 22 ||
      release.counts?.migrationSql !== 26 ||
      !/^[a-f0-9]{40}$/.test(release.sourceMainSha || '')) {
    throw new Error('UC090_CODE_INCLUSION_MANIFEST_INVALID');
  }
  const declared = new Set(declaredSifFiles);
  if (!Array.isArray(declaredSifFiles) || declared.size !== declaredSifFiles.length)
    throw new Error('UC090_DECLARED_MANIFEST_INVALID');
  const included = new Set(), counts = {servicePhp:0, publicApiPhp:0, migrationSql:0};
  const paths = release.files.map(item => item.path);
  if (JSON.stringify(paths) !== JSON.stringify([...paths].sort()))
    throw new Error('UC090_INCLUSION_PATHS_NOT_SORTED');
  for (const item of release.files) {
    const kind = scope(item?.path);
    if (!kind || included.has(item.path) || !declared.has(item.path) ||
        !/^[a-f0-9]{40}$/.test(item.gitBlobSha || '')) {
      throw new Error('UC090_CODE_NOT_DECLARED_OR_INVALID: ' + item?.path);
    }
    const full = path.join(sifRoot, item.path);
    if (!fs.existsSync(full) || !fs.lstatSync(full).isFile() ||
        fs.lstatSync(full).isSymbolicLink() ||
        !fs.realpathSync(full).startsWith(fs.realpathSync(sifRoot) + path.sep)) {
      throw new Error('UC090_CODE_SOURCE_MISSING: ' + item.path);
    }
    if (gitBlobSha(fs.readFileSync(full)) !== item.gitBlobSha)
      throw new Error('UC090_CODE_SOURCE_CHANGED: ' + item.path);
    included.add(item.path);
    counts[kind]++;
  }
  for (const kind of Object.keys(counts))
    if (counts[kind] !== release.counts[kind])
      throw new Error('UC090_CODE_INCLUDED_COUNT_MISMATCH: ' + kind);
  return {
    included, counts, policy:release.policy, sourceMainSha:release.sourceMainSha,
    migrationExecutionAuthorized:false, activationAuthorized:false
  };
}
module.exports = Object.freeze({validate, scope, gitBlobSha});
