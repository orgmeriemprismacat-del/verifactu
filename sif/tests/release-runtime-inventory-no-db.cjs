'use strict';

// Code-only guard: catches missing SIF runtime sources before a DEV FTP package.
// No PHP/MySQL, secrets, network, FTP, migration execution or feature activation.
const fs = require('node:fs');
const nodePath = require('node:path');
const root = nodePath.resolve(__dirname, '..', '..');
const sif = nodePath.join(root, 'sif');
const inventory = require('../config/uc053-runtime-manifest.cjs')
  .extend(require('../config/uc091-runtime-manifest.cjs')
    .extend(require('../config/pay-domain-deployment.json')));

function filesUnder(relativeDirectory, extension) {
  const found = [];
  function walk(directory) {
    for (const entry of fs.readdirSync(directory, {withFileTypes: true})) {
      const pathname = nodePath.join(directory, entry.name);
      if (entry.isSymbolicLink()) {
        throw new Error('SYMLINK_IN_RUNTIME: ' + pathname);
      }
      if (entry.isDirectory()) walk(pathname);
      else if (entry.isFile() && entry.name.endsWith(extension)) {
        found.push(nodePath.relative(sif, pathname).split(nodePath.sep).join('/'));
      }
    }
  }
  walk(nodePath.join(sif, relativeDirectory));
  return found;
}

const declared = inventory.sifFiles;
if (!Array.isArray(declared) || declared.some(value =>
  typeof value !== 'string' || !value || value.startsWith('/') ||
  value.includes('..') || value.includes('\\'))) {
  throw new Error('INVALID_SIF_RUNTIME_MANIFEST');
}
const unique = new Set(declared);
if (unique.size !== declared.length) {
  throw new Error('DUPLICATE_SIF_RUNTIME_MANIFEST');
}
const missingSources = declared.filter(relative => {
  const pathname = nodePath.join(sif, relative);
  if (!fs.existsSync(pathname) || !fs.lstatSync(pathname).isFile() ||
      fs.lstatSync(pathname).isSymbolicLink()) return true;
  return !fs.realpathSync(pathname).startsWith(fs.realpathSync(sif) + nodePath.sep);
});
const needed = [
  ...filesUnder('src', '.php'),
  ...filesUnder('public/api', '.php'),
  ...filesUnder('database/migrations', '.sql'),
];
const inclusion = require('../scripts/lib/uc090-release-inclusion.cjs').validate(root, declared);
const undeclared = needed.filter(relative => !unique.has(relative)).sort();
const report = {
  ok: undeclared.length === 0 && missingSources.length === 0,
  declaredSifFiles: declared.length,
  criticalPhpAndSqlFiles: needed.length,
  missingSources,
  undeclaredRuntime: undeclared,
  uc090IncludedInCode: inclusion.included.size,
  uc090IncludedCounts: inclusion.counts,
  uc090ReleasePolicy: inclusion.policy,
  migrationExecutionAuthorized:false,
  activationAuthorized:false,
  scope: 'STATIC_CODE_ONLY_NOT_DATABASE_OR_ENVIRONMENT',
};
console.log(JSON.stringify(report, null, 2));
if (!report.ok) process.exitCode = 1;
