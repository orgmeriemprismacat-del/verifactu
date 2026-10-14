'use strict';

// Offline source contract: no network, database or banking credentials.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const src = p => fs.readFileSync(path.join(root, p), 'utf8');

const routes = {
  COURSE: 'web/realitzaPagamentAutomatic.php',
  GIFT: 'web/realitzaPagamentRegalAutomatic.php',
};
for (const [channel, file] of Object.entries(routes)) {
  const body = src(file);
  assert.ok(body.includes("LegacyRedsysCallbackHandler::run('" + channel + "')"));
  for (const pattern of [/INSERT\s+INTO\s+factures/i, /UPDATE\s+inscripcions/i,
     /new\s+Mail\b/, /SIF_REDSYS_.*DRAIN_CONFIRMED/]) {
    assert.doesNotMatch(body, pattern, file + ': unsafe legacy mutation');
  }
}
const groupEndpoint = src('web/realitzaPagamentGrupAutomatic.php');
assert.ok(groupEndpoint.indexOf('GroupLegacyCallbackVerifier::verify') <
          groupEndpoint.indexOf('GroupLegacyReviewInbox::store'),
          'upstream GRUP V1 verify before private custody');
assert.doesNotMatch(groupEndpoint, /(?:INSERT INTO factures|UPDATE inscripcions|sendMessage\()/);
const handler = src('web/inc/LegacyRedsysCallbackHandler.php');
assert.ok(handler.indexOf('LegacyRedsysCallbackVerifier::verify') <
          handler.indexOf('LegacyRedsysReviewInbox::store'), 'verify before custody');
assert.match(handler, /http_response_code\(503\)/);
assert.match(handler, /http_response_code\(403\)/);
assert.match(handler, /http_response_code\(200\)/);
const verifier = src('web/inc/LegacyRedsysCallbackVerifier.php');
for (const key of ['hash_equals', 'HMAC_SHA256_V1','HMAC_SHA512_V2',
  'REDSYS_LEGACY_MERCHANT_KEY','ds_order','legacy_query_mismatches']) {
  assert.ok(verifier.includes(key), 'legacy validation missing ' + key);
}
assert.doesNotMatch(verifier, /sq7HjrUOBfKmC576/);
const inbox = src('web/inc/LegacyRedsysReviewInbox.php');
for (const gate of ['SIF_REDSYS_LEGACY_REVIEW_DIR', 'tempnam(', 'link(', 'fsync(',
  "'auto_invoice_write' => false", "'auto_payment_write' => false",
  "'auto_web_balance_write' => false", "'status' => 'REVIEW_REQUIRED'"]) {
  assert.ok(inbox.includes(gate), 'missing custody gate ' + gate);
}

const sif = src('sif/public/api/redsys/callback.php');
const a=sif.indexOf('$validator->decodeAndVerify($_POST)');
const b=sif.indexOf('$journal->archiveVerified($db, $payload)');
const c=sif.indexOf('$service->receiveCallback($db, $payload, true)');
assert.ok(a >= 0 && a < b && b < c, 'SIF signature and journal before canonical processing');
assert.match(sif, /verifiedUsingRetiredKey/);
assert.match(sif, /LEGACY_SIGNING_KEY/);
assert.match(sif, /UNKNOWN_SIF_INTENT/);
assert.match(sif, /SIGNED_INTENT_MISMATCH/);
assert.match(sif, /SIGNED_OUTCOME_CONFLICT/);
const worker = src('sif/src/Service/RedsysCallbackWorker.php');
const orderLock = src('sif/src/Service/RedsysOrderCriticalSection.php');
assert.match(worker, /RedsysOrderCriticalSection::acquire/);
assert.match(worker, /assertWorkerMaySettle/);
assert.match(worker, /RedsysOrderCriticalSection::release/);
assert.match(sif, /RedsysOrderCriticalSection::acquire/);
assert.match(sif, /RedsysOrderCriticalSection::release/);
assert.match(orderLock, /GET_LOCK/);
assert.match(orderLock, /RELEASE_LOCK/);
const repo = src('sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php');
assert.match(repo,/INSERT INTO redsys_signed_callback_evidence/);
assert.match(repo,/SELECT SIGNED_PAYLOAD_JSON/);
assert.match(repo,/REVIEW_REQUIRED/);
assert.match(repo, /assertWorkerMaySettle/);
assert.doesNotMatch(repo, /INSERT INTO (?:factura|payment_transaction|payment_allocation)/i);
assert.match(src('sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql'),
  /UNIQUE KEY uq_redsys_signed_evidence_order_hash \(DS_ORDER, PAYLOAD_HASH\)/);
const deploy = JSON.parse(src('sif/config/pay-domain-deployment.json'));
const deps = JSON.parse(src('sif/config/pay-web-dependencies.json'));
for (const name of ['inc/LegacyRedsysCallbackHandler.php',
  'inc/LegacyRedsysCallbackVerifier.php', 'inc/LegacyRedsysReviewInbox.php']) {
  assert.ok(deps.includes(name));
  assert.ok(deploy.webRuntimeFiles.includes(name));
}
for (const name of ['src/Repository/RedsysSignedCallbackEvidenceRepository.php',
 'database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql']) {
  assert.ok(deploy.sifFiles.includes(name));
}
for (const name of ['inc/GroupLegacyCallbackVerifier.php', 'inc/GroupLegacyReviewInbox.php']) {
  assert.ok(deploy.webFiles.includes(name));
  assert.ok(deps.includes(name));
}
assert.ok(deploy.sifFiles.includes('src/Service/RedsysOrderCriticalSection.php'));
assert.ok(deploy.webFiles.includes('inc/RedsysExactMoney.php'));
assert.ok(deps.includes('inc/RedsysExactMoney.php'));
const checkout = src('web/pagina_efectuar_pagament_grup_automatic.php');
assert.match(checkout,/validatedPackCheckout === null && \$validatedGroupIntent === null/);
assert.match(checkout,/RedsysExactMoney::cents\(\$importPagare\)/);
assert.doesNotMatch(checkout,/realitzaPagamentGrupAutomatic\.php\?idPag=/);
console.log('PASS: verified legacy callbacks, SIF custody and exact cents (STATIC ONLY)');
