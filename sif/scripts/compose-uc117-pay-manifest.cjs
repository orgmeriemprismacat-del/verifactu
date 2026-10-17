'use strict';

/**
 * UC-117 additive PAY packaging adapter (never edits the canonical manifest).
 *
 * PAY release manifests move concurrently in #1052/#978 and main. Compose
 * against the final canonical checkout; never replace the owner manifest
 * with an old #943 copy, or silently drop other runtime dependencies.
 *
 * Usage:
 *   node sif/scripts/compose-uc117-pay-manifest.cjs --mode=preview
 *   node sif/scripts/compose-uc117-pay-manifest.cjs --mode=check
 *   node sif/scripts/compose-uc117-pay-manifest.cjs --mode=emit > /tmp/manifest-uc117.json
 *
 * --baseline=<JSON> optionally requires all entries from an approved
 * main release manifest to be preserved across ALL three channel arrays.
 */
const fs = require('node:fs');
const path = require('node:path');

const ARRAYS = ['sifFiles', 'webFiles', 'webRuntimeFiles'];
const DEFAULT_ROOT = path.resolve(__dirname, '..');
const DEFAULT_MANIFEST = path.join(DEFAULT_ROOT, 'config/pay-domain-deployment.json');
const DEFAULT_OVERLAY = path.join(DEFAULT_ROOT, 'config/uc117-pay-manifest-overlay.json');

function fail(message) {
  throw new Error('UC117_MANIFEST_' + message);
}

function validateEntries(items, field) {
  if (!Array.isArray(items) || items.some(x => typeof x !== 'string'
      || x === '' || x.startsWith('/') || x.includes('\\')
      || x.includes('//') || x.split('/').includes('..')
      || x.split('/').includes('.') || x.includes('\0'))) {
    fail('INVALID_' + field);
  }
}

function validateManifest(base) {
  if (!base || typeof base !== 'object' || Array.isArray(base)) {
    fail('INVALID_BASE');
  }
  for (const field of ARRAYS) {
    validateEntries(base[field], field);
    if (new Set(base[field]).size !== base[field].length) {
      fail('DUPLICATE_BASE_' + field);
    }
  }
}

function validateOverlay(overlay, root) {
  if (!overlay || overlay.schema_version !== 1 || !Array.isArray(overlay.sifFiles)) {
    fail('INVALID_OVERLAY');
  }
  validateEntries(overlay.sifFiles, 'OVERLAY');
  if (new Set(overlay.sifFiles).size !== overlay.sifFiles.length) {
    fail('DUPLICATE_OVERLAY');
  }
  const canonicalRoot = fs.realpathSync(root);
  for (const file of overlay.sifFiles) {
    if (!/^(?:src\/(?:Domain|Service)|scripts)\/[A-Za-z0-9._/-]+\.php$/.test(file)) {
      fail('UNEXPECTED_SOURCE_PATH');
    }
    const candidate = path.resolve(root, file);
    // No symlinks to files or folders outside the audited checkout:
    // a lexical '..' check alone cannot protect the generated release.
    if (!fs.lstatSync(candidate, {throwIfNoEntry: false})?.isFile()) {
      fail('SOURCE_MISSING');
    }
    const canonicalFile = fs.realpathSync(candidate);
    if (!canonicalFile.startsWith(canonicalRoot + path.sep)) {
      fail('SOURCE_OUTSIDE_ROOT');
    }
  }
}

function assertRetainsBaseline(composed, baseline) {
  if (!baseline) return;
  validateManifest(baseline);
  for (const field of ARRAYS) {
    const keep = new Set(composed[field]);
    for (const entry of baseline[field]) {
      if (!keep.has(entry)) fail('DROPPED_BASELINE_' + field);
    }
  }
}

function composeManifest(base, overlay, root, baseline = null) {
  validateManifest(base);
  validateOverlay(overlay, root);
  const files = [...base.sifFiles];
  const added = [];
  for (const item of overlay.sifFiles) {
    const copies = files.filter(x => x === item).length;
    if (copies > 1) fail('DUPLICATE_RUNTIME_PATH');
    if (!copies) { files.push(item); added.push(item); }
  }
  const next = {...base, sifFiles: files};
  assertRetainsBaseline(next, baseline);
  return {manifest: next, added};
}

function checkManifest(base, overlay, root, baseline = null) {
  const {added} = composeManifest(base, overlay, root, baseline);
  if (added.length) fail('RELEASE_DEPENDENCIES_MISSING');
  return true;
}

function commandLine(argv = process.argv.slice(2)) {
  const opts = {};
  for (const arg of argv) {
    const match = /^--(mode|manifest|overlay|root|baseline)=(.+)$/.exec(arg);
    if (!match || Object.prototype.hasOwnProperty.call(opts, match[1])) {
      fail('INVALID_ARGUMENT');
    }
    opts[match[1]] = match[2];
  }
  const mode = opts.mode || 'preview';
  if (!['check', 'preview', 'emit'].includes(mode)) fail('INVALID_MODE');
  const root = opts.root ? path.resolve(opts.root) : DEFAULT_ROOT;
  const manifest = JSON.parse(fs.readFileSync(opts.manifest || DEFAULT_MANIFEST, 'utf8'));
  const overlay = JSON.parse(fs.readFileSync(opts.overlay || DEFAULT_OVERLAY, 'utf8'));
  const baseline = opts.baseline ? JSON.parse(fs.readFileSync(opts.baseline, 'utf8')) : null;
  if (mode === 'check') {
    checkManifest(manifest, overlay, root, baseline);
    process.stdout.write('UC117_MANIFEST_RELEASE_READY (manifest dependencies only)\n');
    return;
  }
  const result = composeManifest(manifest, overlay, root, baseline);
  if (mode === 'emit') {
    // Output may be redirected to a NEW temporary file for owner review.
    // No fs.writeFile or in-place mutation is performed by this utility.
    process.stdout.write(JSON.stringify(result.manifest, null, 2) + '\n');
    return;
  }
  process.stdout.write(JSON.stringify({
    status: result.added.length ? 'NEEDS_COMPOSITION' : 'ALREADY_PRESENT',
    added_sif_files: result.added,
    baseline_preserved: Boolean(baseline),
    modifications_on_disk: false,
    ready_to_deploy: false
  }, null, 2) + '\n');
}

if (require.main === module) {
  try { commandLine(); }
  catch (error) {
    // Deliberately avoid emitting raw external JSON or path/secret content.
    process.stderr.write(/^UC117_MANIFEST_/.test(error.message)
      ? error.message + '\n' : 'UC117_MANIFEST_UNAVAILABLE\n');
    process.exitCode = 1;
  }
}
module.exports = {composeManifest, checkManifest, assertRetainsBaseline, commandLine};
