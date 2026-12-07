'use strict';
// UC-1764: checkout/mirror contract; no network, SMTP or DB.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for (const [serviceName, scriptName] of [
  ['PaymentAccessOtpService.php','mostrarPagamentAutomatic.min.js'],
  ['GroupedPaymentAccessOtpService.php','mostrarPagamentGrupAutomatic.min.js'],
]) {
  const service = read('sif/src/Service/' + serviceName);
  assert.match(service, /'masked_destination'\s*=>\s*PaymentAccessEmailMask::forDisplay\(\$actualDestination\)/);
  assert.doesNotMatch(service, /'masked_destination'\s*=>\s*\$contact\['email'\]/);
  const js = read('web/public/js1619773569/' + scriptName);
  assert.equal(js, read('sif/private/checkout-release/js1619773569/' + scriptName));
  assert.ok(js.includes('result.masked_destination'), 'script reads server-masked address');
  assert.ok(js.includes('status.text(text)'), 'script uses text(), not HTML');
}
for (const rel of [
  'js1619773569/mostrarPagamentAutomatic.min.js',
  'js1619773569/mostrarPagamentGrupAutomatic.min.js',
  'pagina_pagament_automatic.php',
  'pagina_pagament_grup_automatic.php',
]) {
  const web = read('web/public/' + rel);
  const mirror = read('sif/private/checkout-release/' + rel);
  assert.equal(web, mirror, 'private checkout parity: ' + rel);
  const entries = manifest.files.filter(file => file.path === rel);
  assert.equal(entries.length, 1, 'manifest exactly once: ' + rel);
  assert.equal(entries[0].sha256, crypto.createHash('sha256').update(mirror).digest('hex'));
}
console.log('UC1764_MASKED_DESTINATION_UI_CONTRACT_OK');
