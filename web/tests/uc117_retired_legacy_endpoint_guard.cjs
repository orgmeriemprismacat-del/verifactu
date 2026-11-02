'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

/**
 * UC-117: protect canonical WEB and PAY release manifests from restoration
 * of retired, unreviewed promotional endpoints. Legacy trees remain historical.
 * Read-only outside --self-test (which uses a scoped OS temp fixture).
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const RETIRED = Object.freeze([
  'ajax/obtenirCorreusValidsPromo.php', // unauthenticated 2023 INSERT promocions
  'ajax/obtenirCorreusPromoU.php',      // historical promo/mailing export
  'ajax/obtenirDadesPromoProva.php',    // GET-based personal-code disclosure
  'ajax/enviarInscripcio_prova_promojasom.php', // GET-based legacy enrollment writer
]);
const MANIFEST_PATH = 'sif/config/pay-domain-deployment.json';
const CHANNELS = Object.freeze(['sifFiles', 'webFiles', 'webRuntimeFiles']);

function check(root) {
  const errors = [];
  const webRoot = sourcePath(path.join(root, 'web'));
  for (const rel of RETIRED) {
    if (fs.existsSync(path.join(webRoot, rel))) {
      errors.push(`RETIRED_ENDPOINT_RESTORED web/${rel}`);
    }
  }
  let manifest;
  try {
    manifest = JSON.parse(fs.readFileSync(sourcePath(path.join(root, MANIFEST_PATH)), 'utf8'));
  } catch (error) {
    return [...errors, `MANIFEST_UNREADABLE ${error.code || error.name}`];
  }
  for (const key of CHANNELS) {
    if (!Array.isArray(manifest[key]) || !manifest[key].every(s => typeof s === 'string')) {
      errors.push(`MANIFEST_INVALID_ARRAY ${key}`);
      continue;
    }
    for (const entry of manifest[key]) {
      const normalized = entry.replaceAll('\\', '/').replace(/^\/+/, '');
      const fromWeb = normalized.startsWith('web/') ? normalized.slice(4) : normalized;
      if (RETIRED.includes(fromWeb)) {
        errors.push(`RETIRED_ENDPOINT_IN_MANIFEST ${key}:${entry}`);
      }
      if (/(^|\/)(original|codi-drive)(\/|$)/.test(normalized)) {
        errors.push(`REFERENCE_TREE_IN_MANIFEST ${key}:${entry}`);
      }
    }
  }
  return errors;
}

function selfTest() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'uc117-retired-gate-'));
  let passed = 0;
  function ok(condition, description) {
    assert.ok(condition, description);
    passed++;
  }
  const manifestFile = sourcePath(path.join(root, MANIFEST_PATH));
  const baseline = {
    sifFiles: ['src/Service/InvoiceService.php'],
    webFiles: ['ajax/obtenirDadesPromo.php'],
    webRuntimeFiles: ['inc/PersonalPromotionPreview.php'],
  };
  function manifest(data) { fs.writeFileSync(manifestFile, JSON.stringify(data)); }
  try {
    fs.mkdirSync(path.dirname(manifestFile), { recursive: true });
    fs.mkdirSync(sourcePath(path.join(root, 'web/ajax')), { recursive: true });
    manifest(baseline);
    ok(check(root).length === 0, 'normal canonical release passes');
    for (const endpoint of RETIRED) {
      const physical = sourcePath(path.join(root, 'web', endpoint));
      fs.writeFileSync(physical, '<?php // retired historical endpoint');
      ok(check(root).some(v => v.includes(`RETIRED_ENDPOINT_RESTORED web/${endpoint}`)),
        `reintroduced WEB endpoint is blocked: ${endpoint}`);
      fs.rmSync(physical);
    }
    for (const endpoint of RETIRED) {
      manifest({ ...baseline, webFiles: [...baseline.webFiles, endpoint] });
      ok(check(root).some(v => v.includes('RETIRED_ENDPOINT_IN_MANIFEST')),
        `manifest rejects retired endpoint: ${endpoint}`);
    }
    manifest({ ...baseline, webRuntimeFiles: [...baseline.webRuntimeFiles,
      'web/ajax/obtenirCorreusValidsPromo.php'] });
    ok(check(root).some(v => v.includes('RETIRED_ENDPOINT_IN_MANIFEST')),
      'manifest rejects explicit web/ prefix');
    manifest({ ...baseline, sifFiles: ['original/web/ajax/obtenirDadesPromo.php'] });
    ok(check(root).some(v => v.includes('REFERENCE_TREE_IN_MANIFEST')),
      'manifest rejects historical source trees');
    manifest({ ...baseline, webRuntimeFiles: 'not an array' });
    ok(check(root).some(v => v.includes('MANIFEST_INVALID_ARRAY')),
      'manifest must retain typed arrays');
    manifest(baseline);
    fs.mkdirSync(sourcePath(path.join(root, 'original/web/ajax')), { recursive: true });
    fs.writeFileSync(sourcePath(path.join(root, 'original/web/ajax/obtenirDadesPromo.php')), 'history');
    ok(check(root).length === 0, 'historical originals can remain preserved');
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
  console.log(`UC117 retired legacy endpoint guard fixtures: ${passed} PASS`);
}

if (require.main === module) {
  if (process.argv[2] === '--self-test') {
    selfTest();
  } else {
    const root = path.resolve(process.argv[2] || sourcePath(path.join(__dirname, '../..')));
    const errors = check(root);
    if (errors.length) {
      for (const error of errors) console.error(error);
      process.exitCode = 1;
    } else {
      console.log('UC117 retired legacy endpoint gate PASS (read-only; not an E2E test)');
    }
  }
}

module.exports = { check, RETIRED };
