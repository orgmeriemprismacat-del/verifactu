'use strict';

/**
 * Read-only UC-015 release completeness check. This deliberately does not
 * modify the shared SIF deployment manifest owned by the UC-016 front.
 */
const fs = require('node:fs');
const path = require('node:path');

const REQUIRED_SIF = Object.freeze([
  'public/api/redsys/pack-status.php',
  'src/Service/PackReturnReceiptStatusPolicy.php',
  'src/Service/PackReturnFiscalProjectionPolicy.php',
  'src/Service/RedsysPackPaymentStatusService.php',
]);
const REQUIRED_PAY = Object.freeze([
  'inc/PayPackReturnContext.php',
  'inc/PayPackStatusClient.php',
  'ajax/consultar_estat_pagament_pack.php',
  'respostaPagamentPack.php',
  'js1619773569/pay-pack-return.js',
]);

function evaluate(sifManifest, payDependencies) {
  if (!sifManifest || !Array.isArray(sifManifest.sifFiles)
      || !Array.isArray(payDependencies)
      || sifManifest.sifFiles.some(x => typeof x !== 'string')
      || payDependencies.some(x => typeof x !== 'string')) {
    return { status: 'INVALID_MANIFEST', ready: false,
      missingSif: [...REQUIRED_SIF], missingPay: [...REQUIRED_PAY] };
  }
  const missingSif = REQUIRED_SIF.filter(p => !sifManifest.sifFiles.includes(p));
  const missingPay = REQUIRED_PAY.filter(p => !payDependencies.includes(p));
  const duplicatesSif = sifManifest.sifFiles.length !== new Set(sifManifest.sifFiles).size;
  const duplicatesPay = payDependencies.length !== new Set(payDependencies).size;
  const ready = missingSif.length === 0 && missingPay.length === 0 && !duplicatesSif && !duplicatesPay;
  return { status: ready ? 'MANIFEST_COMPLETE' : 'NO_GO_MISSING_RELEASE_PATHS',
    ready, missingSif, missingPay, duplicatesSif, duplicatesPay,
    note: 'Manifest completeness alone never authorizes fiscal activation or deployment' };
}

function fromRepo(root) {
  const sif = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
  const pay = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-web-dependencies.json'), 'utf8'));
  return evaluate(sif, pay);
}

if (require.main === module) {
  const root = path.resolve(__dirname, '../..');
  let result;
  try { result = fromRepo(root); }
  catch (error) { result = { status: 'INVALID_MANIFEST', ready: false, error: error.code || 'PARSE_ERROR' }; }
  console.log(JSON.stringify(result, null, 2));
  if (process.argv.includes('--strict') && !result.ready) process.exitCode = 1;
}

module.exports = { evaluate, fromRepo, REQUIRED_SIF, REQUIRED_PAY };
