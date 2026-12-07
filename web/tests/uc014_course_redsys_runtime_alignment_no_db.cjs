'use strict';
// Contract test only: no HTTP, payment intents, credentials, or database access.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');

const canonical = fs.readFileSync(
  path.join(root, 'web/public/pagina_efectuar_pagament_automatic.php'), 'utf8');
const payMirror = fs.readFileSync(
  path.join(root, 'sif/private/checkout-release/pagina_efectuar_pagament_automatic.php'),
  'utf8');
assert.equal(payMirror, canonical, 'PAY private checkout mirror must match WEB canonical source');

const loader = fs.readFileSync(path.join(root, 'sif/config/load-runtime-secrets.php'), 'utf8');
assert.ok(loader.includes("preg_match('/^SIF_[A-Z0-9_]+$/D', $name)"),
  'SIF private runtime loader intentionally reads SIF_* keys only');

for (const [sifKey, legacyKey] of [
  ['SIF_REDSYS_MERCHANT_CODE', 'REDSYS_MERCHANT_CODE'],
  ['SIF_REDSYS_MERCHANT_KEY', 'REDSYS_MERCHANT_KEY'],
  ['SIF_REDSYS_TERMINAL', 'REDSYS_TERMINAL'],
]) {
  assert.ok(canonical.includes("$useSifCourseCheckout ? '" + sifKey + "' : '" + legacyKey + "'"),
    sifKey + ' must be used on the SIF path without breaking legacy WEB');
}
for (const variable of ['$redsysMerchantCode', '$redsysMerchantKey', '$redsysTerminal']) {
  assert.ok(canonical.includes(variable), variable + ' missing from checkout');
}
const credentialGate = canonical.indexOf("if ($redsysMerchantCode === ''");
const intentCall = canonical.indexOf('(new SifRedsysCourseIntentClient())->create(');
assert.ok(credentialGate > 0 && intentCall > credentialGate,
  'validate merchant identity, key, and terminal before creating a SIF intent');
assert.ok(canonical.includes("$fuc = $redsysMerchantCode;"));
assert.ok(canonical.includes("$terminal = $redsysTerminal;"));
assert.ok(canonical.includes("$kc = $redsysMerchantKey;"));
assert.ok(canonical.includes('$miObj->createMerchantSignatureV2($kc)'),
  'the submitted Redsys form must sign with the same selected key');

const sifConfig = fs.readFileSync(path.join(root, 'sif/config/sif.php'), 'utf8');
assert.ok(sifConfig.includes("getenv('SIF_REDSYS_MERCHANT_KEY')"),
  'SIF callback configuration must use the same signing key');
console.log('UC014 PAY course merchant credentials align with SIF runtime: PASS');
