'use strict';

/**
 * Static runtime manifest preflight for the UC015/087 owner branch.
 * The source list is the eight SIF dependencies promoted from integrated
 * main; this is NOT a checkout, database, Redsys, AEAT or E2E test.
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const source = p => fs.readFileSync(path.join(root, p), 'utf8');
const manifest = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const deps = JSON.parse(source('sif/config/pay-web-dependencies.json'));
let checks = 0;
const check = (label, cb) => { cb(); checks++; };

const mainSifAdditions = [
  'src/Service/DocumentDownloadId.php',
  'src/Service/RedsysSignedCallbackReviewService.php',
  'src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php',
  'src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php',
  'src/Service/InvoiceBeforePaymentFiscalConfirmation.php',
  'src/Service/InvoiceBeforePaymentFiscalConsentGate.php',
  'src/Service/InvoiceBeforePaymentProvinceInput.php',
  'src/Service/InvoiceBeforePaymentRecipientInput.php',
];

check('manifest has unique, complete SIF entries', () => {
  assert.ok(Array.isArray(manifest.sifFiles));
  assert.equal(new Set(manifest.sifFiles).size, manifest.sifFiles.length);
  for (const dep of mainSifAdditions) {
    assert.ok(manifest.sifFiles.includes(dep), 'missing manifest SIF file ' + dep);
    assert.ok(fs.existsSync(path.join(root, 'sif', dep)), 'missing SIF file bytes ' + dep);
  }
});
check('PACK typed fiscal dependencies are present and unique', () => {
  assert.equal(new Set(deps).size, deps.length);
  for (const dep of [
    'inc/FiscalRecipientIdentification.php',
    'inc/uc087/FiscalRecipientIdentificationBoundary.php',
    'inc/uc087/AeatRecipientCountryCatalog.php',
    'inc/uc087/SifException.php',
  ]) {
    assert.ok(deps.includes(dep), 'dependency list missing ' + dep);
    assert.ok(manifest.webRuntimeFiles.includes(dep), 'runtime missing ' + dep);
    assert.ok(fs.existsSync(path.join(root, 'web', dep)), 'missing WEB file ' + dep);
  }
});
check('PACK owner dependencies are preserved', () => {
  for (const dep of [
    'inc/PayPackReturnContext.php',
    'inc/PayPackStatusClient.php',
    'ajax/consultar_estat_pagament_pack.php',
    'respostaPagamentPack.php',
    'js1619773569/pay-pack-return.js',
  ]) {
    assert.ok(deps.includes(dep), 'lost PACK owner dependency ' + dep);
    assert.ok(fs.existsSync(path.join(root, 'web', dep)), 'missing PACK source ' + dep);
  }
});
check('canonical Redsys callback evidence review is wired', () => {
  assert.match(source('sif/public/api/redsys/callback.php'), /RedsysSignedCallbackReviewService/);
  assert.match(source('sif/public/api/redsys/callback.php'), /RedsysSignedCallbackEvidenceRepository/);
});
check('canonical course intent path remains separate from PACK', () => {
  assert.match(source('sif/public/api/redsys/course-intent.php'), /RedsysCoursePaymentIntentService/);
  assert.ok(fs.existsSync(path.join(root, 'sif/public/api/redsys/pack-status.php')));
});
console.log('UC015 PACK manifest/main parity: ' + checks + ' STATIC checks PASS (not native integration).');
