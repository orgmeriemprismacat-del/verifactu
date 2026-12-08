'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p));
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const pairs = [["web/app/PagamentRegalAutomatic.php","PagamentRegalAutomatic.php"],["web/public/pagina_pagament_regal_automatic.php","pagina_pagament_regal_automatic.php"],["web/public/js1619773569/mostrarPagamentRegal.min.js","js1619773569/mostrarPagamentRegal.min.js"]];
for(const [source,relative] of pairs){const a=read(source), b=read('sif/private/checkout-release/'+relative);assert.deepEqual(a,b);assert.equal(manifest.files.find(f=>f.path===relative).sha256,crypto.createHash('sha256').update(b).digest('hex'));}
const page=read(pairs[1][0]).toString(), php=read(pairs[0][0]).toString(), js=read(pairs[2][0]).toString();
for(const token of ['no-store','noindex','no-referrer','prisma-route-fallback-head','fresh-paid-access-code.js','uc017-recovered-payment-20261127'])assert.ok(page.includes(token),token);
for(const token of ['prisma-pay-otp-description','prisma-pay-otp-request','prisma-pay-otp-confirm','prisma-pay-otp-code-fields','aria-live','data-otp-locked'])assert.ok(php.includes(token),token);
assert.ok(js.includes('if (!protectedAccess)'));assert.ok(js.includes('codeStatus.value !== \'1\''));assert.ok(js.includes('No s’ha pogut recuperar el pagament'));
console.log('UC-017 recovered payment source/mirror contract OK');

const intent=read('sif/src/Service/RedsysGiftPaymentIntentService.php').toString();
const otp=read('sif/src/Service/PaymentAccessOtpService.php').toString();
const router=read('sif/public/pay-web.php').toString();
assert.ok(intent.includes('self::assertNoCoveredPurchase($sifDb, $giftId)'));
assert.ok(otp.includes('RedsysGiftPaymentIntentService::assertNoCoveredPurchase($this->sif, $claims[\'idpag\'])'));
assert.ok(router.includes('RedsysGiftPaymentIntentService::assertNoCoveredPurchase($sifDb, $giftId)'));
assert.ok(router.includes('PaymentAccessOtpService::giftEnabled()'));
assert.ok(otp.includes('public static function giftEnabled(): bool'));
assert.ok(php.includes("['development', 'preproduction']"));
assert.ok(read('sif/config/environments/preproduction.runtime-secrets.example.ini').toString().includes('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED="0"'));
console.log('UC-017 guarded gift purchase contract OK');

 // REGAL commercial transfer option; no payment writer.
for (const rel of ['RegalCurs.php','templates/dades/dadesNecesariesRegal.php']) {
  const a=read('web/app/'+rel), b=read('sif/private/checkout-release/'+rel);
  assert.deepEqual(a,b);assert.equal(manifest.files.find(f=>f.path===rel).sha256,crypto.createHash('sha256').update(b).digest('hex'));
}
const order=read('web/app/RegalCurs.php').toString();
const transfer=php.slice(php.indexOf('private function __mostrarPagamentTransferencia('),php.indexOf('private function __modalError('));
assert.ok(transfer.includes("'REGAL-' . $this->idRegal"));
assert.ok(transfer.includes("getTemplate_Web_Pagaments_PagamentAmbTransferencies($vista, 'R')"));
for (const guard of ['SIF_REDSYS_GIFT_CUTOVER_ENABLED','$this->estaPagat()','$this->avisEstatSif() !== null','$this->sifSummary !== null',"!in_array($this->factrel, [0, '0', null], true)"]) assert.ok(transfer.includes(guard),guard);
assert.ok(!transfer.includes('obtenirCodiRegal()'));
assert.ok(order.includes("'REGAL-' . (int) $idInserit"));
assert.ok(order.includes('getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar2(false)'));
assert.ok(order.includes("$legacyConcept = '[CODI]+ el número del teu NIF/NIE/Passaport';"));
assert.ok(order.includes("str_replace($legacyConcept, '[CODI]', $msg)"));
assert.ok(order.includes("substr_count($msg, $legacyConcept) !== 1"));
assert.ok(!read('web/app/templates/dades/dadesNecesariesRegal.php').toString().includes('amb targeta:</p>'));
console.log('UC-017 transfer presentation and mirror contract OK');
