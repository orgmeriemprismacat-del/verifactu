'use strict';
// UC-020c release inventory only: NO FTP, no bundling, no server writes.
// The PAY-DEV overlay explicitly copies sifFiles and webRuntimeFiles.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const manifest = JSON.parse(fs.readFileSync(path.join(
    root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
const overlay = fs.readFileSync(path.join(
    root, 'sif/scripts/build-pay-dev-overlay.cjs'), 'utf8');

let checks = 0;
const check = (condition, label) => { assert.ok(condition, label); checks++; };
for (const name of [
    'src/Repository/TemporalCourseSnapshotPolicy.php',
    'src/Repository/TemporalCourseSnapshotReader.php',
    'src/Repository/TemporalCourseStackedSnapshotReader.php',
    'src/Repository/TemporalCourseStackedSnapshotPolicy.php',
    'src/Service/TemporalCourseDiscountOverrideGuard.php',
    'src/Service/TemporalCourseManualAmountGuard.php',
    'src/Service/TemporalCourseInvoiceSnapshotGuard.php'
]) {
    check(manifest.sifFiles.filter(x => x === name).length === 1 &&
          fs.existsSync(path.join(root, 'sif', name)),
          'SIF source deployed once: ' + name);
}
for (const name of [
    'inc/CourseTemporalPromotionEnrollment.php',
    'inc/CourseTemporalPromotionProof.php',
    'inc/CourseTemporalPromotionAccumulationPolicy.php',
    'inc/CoursePromotionSequentialQuote.php',
    'inc/CourseTemporalStackedEvidence.php',
    'inc/CourseTemporalStackedSnapshotEnrollment.php'
]) {
    check(manifest.webRuntimeFiles.filter(x => x === name).length === 1 &&
          !manifest.webFiles.includes(name) &&
          fs.existsSync(path.join(root, 'web', name)),
          'WEB private runtime + WEB host copy once: ' + name);
}
check(manifest.webFiles.includes('ajax/enviarInscripcio.php'),
    'authoritative WEB enrollment entrypoint included');
check(new Set(manifest.sifFiles).size === manifest.sifFiles.length,
    'no duplicate SIF destinations');
check(new Set(manifest.webRuntimeFiles).size === manifest.webRuntimeFiles.length,
    'no duplicate web runtime destinations');
check(overlay.includes('for (const file of manifest.sifFiles)') &&
      overlay.includes('for (const file of manifest.webRuntimeFiles || [])'),
      'actual FTP builder copies both declared sets');
check(overlay.includes('FTP manifest missing SIF runtime'),
      'release builder fails closed on a missing SIF PHP dependency');
console.log('UC-020c release manifest inventory: ' + checks + ' PASS (static only, no FTP)');
