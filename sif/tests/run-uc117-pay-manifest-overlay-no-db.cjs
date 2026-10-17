'use strict';
/** UC-117 PAY release composition, read-only and no environment/network. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync, spawnSync} = require('node:child_process');
const {composeManifest, checkManifest} = require('../scripts/compose-uc117-pay-manifest.cjs');
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'uc117-manifest-'));
const outside = fs.mkdtempSync(path.join(os.tmpdir(), 'uc117-external-'));
let passed = 0;
const test = (name, fn) => { fn(); passed++; process.stdout.write('PASS ' + name + '\n'); };
const expectError = (name, fn, marker) => test(name, () =>
  assert.throws(fn, e => e instanceof Error && e.message.includes(marker)));
const overlay = {
  schema_version: 1,
  sifFiles: [
    'scripts/audit-uc117-entitlement-lifecycle.php',
    'src/Domain/CommercialEntitlementReplayEvidence.php',
    'src/Domain/GiftEntitlementTransitionGuard.php',
    'src/Service/CommercialEntitlementLifecycleAudit.php'
  ]
};
const manifest = {
  environment:'development', kind:'PAY', webScope:'WEB',
  sifFiles: ['src/Service/GiftRedemptionService.php'],
  webFiles: ['ajax/enviarInscripcio.php'],
  webRuntimeFiles: ['inc/Uc107ConfirmationRecovery.php']
};
const script = path.resolve(__dirname, '../scripts/compose-uc117-pay-manifest.cjs');
try {
  for (const file of overlay.sifFiles) {
    const target = path.join(root, file);
    fs.mkdirSync(path.dirname(target), {recursive:true});
    fs.writeFileSync(target, '<?php // fixture\n');
  }
  const manifestPath = path.join(root, 'base.json');
  const overlayPath = path.join(root, 'overlay.json');
  const baselinePath = path.join(root, 'baseline.json');
  fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 2));
  fs.writeFileSync(overlayPath, JSON.stringify(overlay));
  fs.writeFileSync(baselinePath, JSON.stringify(manifest));
  const sourceBytes = fs.readFileSync(manifestPath, 'utf8');

  let result;
  test('compose adds all four required UC-117 PAY runtime/CLI files', () => {
    result = composeManifest(manifest, overlay, root, manifest);
    assert.deepEqual(result.added, overlay.sifFiles);
  });
  test('keeps existing source array entries and their order', () => {
    assert.deepEqual(result.manifest.sifFiles.slice(0, manifest.sifFiles.length), manifest.sifFiles);
  });
  test('keeps both WEB arrays exactly unchanged', () => {
    assert.deepEqual(result.manifest.webFiles, manifest.webFiles);
    assert.deepEqual(result.manifest.webRuntimeFiles, manifest.webRuntimeFiles);
  });
  test('keeps extra deployment metadata unchanged', () => {
    assert.equal(result.manifest.environment, manifest.environment);
    assert.equal(result.manifest.kind, manifest.kind);
    assert.equal(result.manifest.webScope, manifest.webScope);
  });
  test('never mutates the input object', () =>
    assert.equal(manifest.sifFiles.length, 1));
  test('repeated composition is idempotent', () => {
    const repeat = composeManifest(result.manifest, overlay, root, manifest);
    assert.deepEqual(repeat.added, []);
    assert.deepEqual(repeat.manifest, result.manifest);
  });
  test('complete composed manifest passes strict check', () =>
    assert.equal(checkManifest(result.manifest, overlay, root, manifest), true));
  expectError('uncomposed legacy manifest fails release check',
    () => checkManifest(manifest, overlay, root, manifest), 'RELEASE_DEPENDENCIES_MISSING');
  expectError('rejects dropped main WEB runtime dependency',
    () => composeManifest({...manifest, webRuntimeFiles: []}, overlay, root, manifest),
    'DROPPED_BASELINE_webRuntimeFiles');
  expectError('rejects dropped main WEB endpoint',
    () => composeManifest({...manifest, webFiles: []}, overlay, root, manifest),
    'DROPPED_BASELINE_webFiles');
  expectError('rejects dropped main SIF endpoint',
    () => composeManifest({...manifest, sifFiles: []}, overlay, root, manifest),
    'DROPPED_BASELINE_sifFiles');
  expectError('rejects duplicate overlay runtime paths',
    () => composeManifest(manifest, {...overlay, sifFiles:[...overlay.sifFiles,overlay.sifFiles[0]]}, root),
    'DUPLICATE_OVERLAY');
  expectError('rejects duplicated existing runtime helper',
    () => composeManifest({...manifest,sifFiles:[...manifest.sifFiles,
      overlay.sifFiles[0],overlay.sifFiles[0]]},overlay,root),'DUPLICATE_BASE_sifFiles');
  expectError('rejects duplicate base WEB paths',
    () => composeManifest({...manifest,webFiles:[...manifest.webFiles,manifest.webFiles[0]]},overlay,root),
    'DUPLICATE_BASE_webFiles');
  expectError('rejects duplicate base WEB runtime paths',
    () => composeManifest({...manifest,webRuntimeFiles:[...manifest.webRuntimeFiles,manifest.webRuntimeFiles[0]]},overlay,root),
    'DUPLICATE_BASE_webRuntimeFiles');
  test('rejects symlink escape despite lexically safe source path', () => {
    fs.writeFileSync(path.join(outside,'Outside.php'),'<?php // external fixture\n');
    fs.symlinkSync(outside,path.join(root,'src/Service/OutsideDir'),'dir');
    assert.throws(() => composeManifest(manifest,
      {...overlay,sifFiles:['src/Service/OutsideDir/Outside.php']}, root),
      /UC117_MANIFEST_SOURCE_OUTSIDE_ROOT/);
  });
  expectError('rejects traversal outside SIF root',
    () => composeManifest(manifest, {...overlay,sifFiles:['../../outside.php']},root),
    'INVALID_OVERLAY');
  expectError('rejects unexpected asset path',
    () => composeManifest(manifest, {...overlay,sifFiles:['public/unsafe.php']},root),
    'UNEXPECTED_SOURCE_PATH');
  expectError('fails closed if source PHP does not exist',
    () => composeManifest(manifest, {...overlay,sifFiles:['src/Service/Missing.php']},root),
    'SOURCE_MISSING');
  test('preview CLI describes delta without editing disk', () => {
    const data = JSON.parse(execFileSync(process.execPath,
      [script,'--mode=preview','--root='+root,'--manifest='+manifestPath,
       '--overlay='+overlayPath,'--baseline='+baselinePath], {encoding:'utf8'}));
    assert.equal(data.status, 'NEEDS_COMPOSITION');
    assert.deepEqual(data.added_sif_files, overlay.sifFiles);
    assert.equal(data.modifications_on_disk, false);
    assert.equal(data.ready_to_deploy, false);
  });
  test('emit CLI yields a valid merged JSON manifest', () => {
    const result = JSON.parse(execFileSync(process.execPath,
      [script,'--mode=emit','--root='+root,'--manifest='+manifestPath,
       '--overlay='+overlayPath,'--baseline='+baselinePath], {encoding:'utf8'}));
    assert.equal(result.sifFiles.length, 5);
    assert.equal(result.webRuntimeFiles.length, 1);
  });
  test('check CLI refuses missing runtime dependencies', () => {
    const run = spawnSync(process.execPath,
      [script,'--mode=check','--root='+root,'--manifest='+manifestPath,
       '--overlay='+overlayPath,'--baseline='+baselinePath], {encoding:'utf8'});
    assert.equal(run.status, 1);
    assert.match(run.stderr, /UC117_MANIFEST_RELEASE_DEPENDENCIES_MISSING/);
  });
  test('check CLI accepts a composed manifest', () => {
    const output = path.join(root, 'composed.json');
    fs.writeFileSync(output, JSON.stringify(result.manifest));
    const run = spawnSync(process.execPath,
      [script,'--mode=check','--root='+root,'--manifest='+output,
       '--overlay='+overlayPath,'--baseline='+baselinePath], {encoding:'utf8'});
    assert.equal(run.status, 0);
    assert.match(run.stdout, /UC117_MANIFEST_RELEASE_READY/);
  });
  test('original manifest was not modified by preview/emit/check', () =>
    assert.equal(fs.readFileSync(manifestPath, 'utf8'), sourceBytes));
  console.log('UC117 release composition: ' + passed + '/24 PASS, no checkout mutation or DB.');
} finally {
  fs.rmSync(root, {recursive:true,force:true});
  fs.rmSync(outside, {recursive:true,force:true});
}
