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
  ['GroupedPaymentAccessOtpService.php','mostrarConfirmacioPagamentGrupAutomatic.min.js'],
  ['PaymentAccessOtpService.php','mostrarConfirmacioInscripcioAutomatic.min.js'],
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
  'js1619773569/fresh-paid-access-code.js',
  'js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js',
  'pagina_confirmacio_inscripcio_automatic.php',
  'pagina_confirmacio_taller_automatic.php',
  'pagina_confirmacio_regal_automatic.php',
  'pagina_pagament_regal_automatic.php',
]) {
  const web = read('web/public/' + rel);
  const mirror = read('sif/private/checkout-release/' + rel);
  // PAY CURS keeps its deliberately local stylesheet (2027-01-01);
  // REGAL keeps its private loader cache version. No other drift is allowed.
  if (rel === 'pagina_pagament_automatic.php') {
    assert.ok(mirror.includes("href='/css1619773569/pagamentInscripcio.min.css?ver=20270101-pay-local'"));
    assert.equal(web.replace(/href='[^'\n]*pagamentInscripcio\.min\.css\?ver=[^']+'/, "href='/css1619773569/pagamentInscripcio.min.css?ver=20270101-pay-local'"), mirror);
  } else if (rel === 'pagina_pagament_regal_automatic.php') {
    assert.equal(web.replace('uc017-recovered-payment-20261127-uc2172-20261213-20261231-otp-inline', 'uc017-recovered-payment-20261127-20261231-otp-inline'), mirror);
  } else assert.equal(web, mirror, 'private checkout parity: ' + rel);
  if (rel.startsWith('pagina_')) assert.ok(mirror.includes('20270102-otp-mask'));
  const entries = manifest.files.filter(file => file.path === rel);
  assert.equal(entries.length, 1, 'manifest exactly once: ' + rel);
  assert.equal(entries[0].sha256, crypto.createHash('sha256').update(mirror).digest('hex'));
}
const shared = read('web/public/js1619773569/fresh-paid-access-code.js');
assert.ok(shared.includes('r.masked_destination'));
assert.ok(shared.includes('message.textContent = text'));
for (const rel of ['PagamentCursAutomatic.php','PagamentGrupAutomatic.php','PagamentRegalAutomatic.php','PagamentTallerAutomatic.php']) {
  const panel = read('web/app/' + rel);
  assert.ok(panel.indexOf('prisma-pay-code-step') < panel.indexOf('prisma-pay-code-status'), rel + ': status below code');
  assert.ok(panel.indexOf('prisma-pay-verify-code') < panel.indexOf('prisma-pay-code-status'));
}
const historical = read('sif/src/Http/HistoricalPaymentAccessController.php');
assert.ok(historical.indexOf('prisma-pay-verify-code') < historical.indexOf('prisma-pay-code-status'));
console.log('UC1764_MASKED_DESTINATION_UI_CONTRACT_OK');
