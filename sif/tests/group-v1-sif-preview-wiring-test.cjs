'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const api = read('sif/public/api/payments/group-v1-review-preview.php');
const evidence = read('sif/src/Service/GroupV1ReviewEvidence.php');
const service = read('sif/src/Service/GroupV1SifReadOnlyPreviewService.php');
const test = read('sif/tests/run-group-v1-sif-preview-pure.php');
const files = JSON.parse(read('sif/config/pay-domain-deployment.json')).sifFiles;

for (const file of [
  'public/api/payments/group-v1-review-preview.php',
  'src/Service/GroupV1ReviewEvidence.php',
  'src/Service/GroupV1SifReadOnlyPreviewService.php'
]) assert.ok(files.includes(file), 'missing private SIF runtime ' + file);
assert.match(api, /SIF_GROUP_V1_REVIEW_PREVIEW_ENABLED/);
assert.match(api, /SIF_ENV.*development/);
assert.match(api, /pay-dev\.prisma\.cat/);
assert.match(api, /InternalApiAuthenticator/);
assert.match(api, /legacy_recovery_read_roles/);
assert.match(api, /GroupV1ReviewEvidence::load/);
assert.match(api, /GroupV1ReviewEvidence::reverify/);
assert.match(api, /GroupV1SifReadOnlyPreviewService/);
assert.doesNotMatch(api, /\bINSERT\b|\bUPDATE\b|\bDELETE\b|registerPayment|issueInvoice/);
assert.match(evidence, /RedsysSignatureValidator/);
assert.match(evidence, /signed_parameters_sha256/);
assert.match(evidence, /PRIVATE_RECEIPT_UNAVAILABLE/);
assert.match(service, /START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY/);
assert.match(service, /payment_transaction WHERE DS_ORDER/);
assert.match(service, /payment_allocation pa/);
assert.match(service, /'ready_for_write' => false/);
assert.match(service, /'bank_settlement_verified' => false/);
assert.match(service, /'may_create_invoice' => false/);
assert.match(service, /'may_create_payment' => false/);
assert.doesNotMatch(service, /\bINSERT\b|\bUPDATE\b|\bDELETE\b|registerPayment\(/);
assert.match(test, /SIF_ALLOCATION_SUM_CONFLICT/);
console.log('PASS P1 signed V1 SIF readonly preview static wiring (not DB/HTTP)');
