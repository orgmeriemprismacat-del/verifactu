'use strict';
// Static boundary and private release parity. No checkout or bank activity.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = f => fs.readFileSync(path.join(root,f),'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for (const name of ['pagina_efectuar_pagament_grup_automatic.php', 'pagina_efectuar_pagament_regal_sif.php']) {
  const page = read('web/public/'+name);
  assert.equal(page, read('sif/private/checkout-release/'+name));
  assert.equal(manifest.files.find(f=>f.path===name).sha256, crypto.createHash('sha256').update(page).digest('hex'));
  for (const key of ['MERCHANT_CODE','MERCHANT_KEY','TERMINAL']) {
    assert.ok(page.includes("getenv('SIF_REDSYS_"+key+"')"), name+': canonical '+key);
    assert.ok(!page.includes("getenv('REDSYS_"+key+"')"), name+': no mismatched legacy '+key);
  }
  assert.ok(page.includes("getenv('SIF_REDSYS_EXPECTED_PAY_HOST')"));
  const intent = page.indexOf(name.includes('grup') ? 'new SifPaymentIntentClient()' : 'new SifRedsysGiftIntentClient()');
  assert.ok(intent > 0);
  assert.ok(page.indexOf("getenv('SIF_REDSYS_EXPECTED_PAY_HOST')") < intent);
  assert.ok(page.indexOf('PrismaPayUrls::assertSignedRedsysCallbackUrl(') < intent);
  if (name.includes('grup')) {
    assert.ok(page.indexOf('RecipientScopedGateway::assertCryptoReady(') < intent);
    assert.ok(page.indexOf('RecipientScopedGateway::assertCryptoReady(') < page.indexOf('new ConnexioBBDDSTMT('));
  } else {
    assert.ok(page.indexOf("in_array('aes-128-cbc'") < intent);
  }
}
const legacy = read('web/public/pagina_efectuar_pagament_regal_automatic.php');
assert.ok(legacy.includes("getenv('REDSYS_MERCHANT_CODE')") && legacy.includes("getenv('REDSYS_MERCHANT_KEY')"));
console.log('PASS PACK/GRUP and REGAL SIF use only canonical merchant identity, guards precede intent, legacy path unchanged, release parity');
