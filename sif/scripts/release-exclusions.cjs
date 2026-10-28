'use strict';
// Offline strict release boundary: no DB, external I/O or flags.
const fs = require('node:fs');
const path = require('node:path');
const inventory = require('../config/release-exclusions.json');
const uc090Pattern = /^(?:database\/migrations\/\d{4}_\d{2}_\d{2}_\d+_uc090_[A-Za-z0-9_]+\.sql|public\/api\/late-discount\/[a-z0-9-]+\.php|src\/Service\/LateDiscount[A-Za-z0-9]+\.php)$/;
function validRelative(p) {
  return typeof p === 'string' && p.length > 0 && !p.includes('\\') &&
    !p.startsWith('/') && p.split('/').every(x => x && x !== '.' && x !== '..');
}
function validateReleaseExclusions(repoRoot, declared, critical) {
  const base = path.join(repoRoot, 'sif');
  const canonicalBase = fs.realpathSync(base) + path.sep;
  if (inventory.version !== 1 || !Array.isArray(inventory.deferredUc090) ||
      !Array.isArray(inventory.manualDiagnostics)) {
    throw new Error('INVALID_RELEASE_EXCLUSION_INVENTORY');
  }
  const deferred = inventory.deferredUc090;
  const manual = inventory.manualDiagnostics;
  if (deferred.length !== 166 || deferred.some(p => !uc090Pattern.test(p)) ||
      manual.some(p => !validRelative(p)) ||
      new Set([...deferred, ...manual]).size !== deferred.length + manual.length) {
    throw new Error('UNREVIEWED_RELEASE_EXCLUSION_CHANGE');
  }
  const included = declared instanceof Set ? declared : new Set(declared);
  const expected = critical instanceof Set ? critical : new Set(critical);
  for (const file of [...deferred, ...manual]) {
    if (included.has(file)) throw new Error('EXCLUDED_FILE_PROMOTED_TO_RUNTIME: ' + file);
    const source = path.join(base, file);
    if (!fs.existsSync(source) || !fs.lstatSync(source).isFile() ||
        fs.lstatSync(source).isSymbolicLink() ||
        !fs.realpathSync(source).startsWith(canonicalBase)) {
      throw new Error('STALE_OR_UNSAFE_RELEASE_EXCLUSION: ' + file);
    }
  }
  const exempt = new Set([...deferred, ...manual]);
  const undeclared = [...expected].filter(p => !included.has(p) && !exempt.has(p)).sort();
  if (undeclared.length) throw new Error('RELEASE_UNDECLARED_RUNTIME: ' + undeclared.join(', '));
  if (deferred.some(p => !expected.has(p))) {
    throw new Error('UC090_EXCLUSION_NOT_CRITICAL_SOURCE');
  }
  return {deferredUc090: deferred, manualDiagnostics: manual};
}
module.exports = {validateReleaseExclusions};
