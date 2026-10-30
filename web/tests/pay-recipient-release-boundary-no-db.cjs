'use strict';
/** Inspect real canonical build outputs; never execute application endpoints. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {sourcePath} = require('../tools/audit-public-private-layout.cjs');
const root = path.resolve(__dirname, '../..');
const consumers = [
  'ajax/consultar_estat_pagament_receptor.php',
  'respostaPagamentReceptor.php',
  'js1619773569/pay-recipient-return.js',
];
const sharedClasses = [
  'inc/RecipientScopedCheckout.php',
  'inc/RecipientScopedBillingConfirmation.php',
  'inc/SifRecipientPaymentIntentClient.php',
];
const outputs = process.argv.slice(2);
if (outputs.length < 1 || outputs.length > 2) {
  console.error('Usage: node web/tests/pay-recipient-release-boundary-no-db.cjs <public-stage> [flat-stage]');
  process.exit(2);
}
const digest = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
const results = [];
for (const output of outputs) {
  const stage = path.resolve(output);
  const manifest = JSON.parse(fs.readFileSync(path.join(stage, 'manifest.json'), 'utf8'));
  const webPrefix = 'web-dev/htdocs/';
  const payPrefix = 'pay-dev/htdocs/private/checkout-release/';
  for (const logical of consumers) {
    const source = 'web/' + sourcePath(logical);
    const privateEntry = manifest.files.filter(file => file.destination === payPrefix + logical);
    assert.equal(privateEntry.length, 1, 'Exactly one private PAY consumer: ' + logical);
    assert.equal(privateEntry[0].source, source, 'PAY uses the canonical source: ' + logical);
    const sourceBytes = fs.readFileSync(path.join(root, source));
    const payBytes = fs.readFileSync(path.join(stage, payPrefix, logical));
    assert.equal(digest(payBytes), digest(sourceBytes), 'Private PAY bytes preserved: ' + logical);
    assert.equal(digest(payBytes), privateEntry[0].sha256, 'Private PAY ledger hash: ' + logical);
    assert.ok(!manifest.files.some(file => file.destination.startsWith(webPrefix) && file.source === source),
      'PAY-only consumer must have no WEB destination: ' + logical);
    for (const relative of [logical, 'public/' + logical]) {
      assert.ok(!fs.existsSync(path.join(stage, webPrefix, relative)),
        'PAY-only file absent in both possible WEB layouts: ' + relative);
    }
  }
  // Excluding HTTP receipt consumers must not remove private shared classes.
  for (const logical of sharedClasses) {
    const target = manifest.webPublicLayoutSelected ? sourcePath(logical) : logical;
    assert.ok(fs.statSync(path.join(stage, webPrefix, target)).isFile(),
      'Shared private recipient checkout class retained in WEB: ' + logical);
  }
  results.push({layout: manifest.webPublicLayoutSelected ? 'public' : 'legacy-flat',
    privatePayConsumers: consumers.length, retainedSharedClasses: sharedClasses.length, ok: true});
}
if (outputs.length === 2) {
  assert.deepEqual(results.map(result => result.layout).sort(), ['legacy-flat', 'public'],
    'Two-output regression must exercise both actual builder layouts');
}
console.log(JSON.stringify({ok: true, scope: 'REAL_RECIPIENT_PAY_RELEASE_BOUNDARY_NO_DB',
  results, deploymentAuthorized: false}));
