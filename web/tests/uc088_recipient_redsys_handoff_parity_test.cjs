'use strict';
// UC-088: structural-only regression. Does not make payments or touch DB.
// Run: node web/tests/uc088_recipient_redsys_handoff_parity_test.cjs
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

const page = read('web/public/pagina_pagament_receptor.php');
const course = read('web/public/pagina_efectuar_pagament_automatic.php');
const release = read('sif/private/checkout-release/pagina_pagament_receptor.php');
const js = read('web/public/js1619773569/pay-recipient-handoff.js');
const releaseJs = read('sif/private/checkout-release/js1619773569/pay-recipient-handoff.js');
const routes = read('sif/config/pay-web-routes.php');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));

assert.equal(page, release, 'the WEB source and private PAY PHP release must match');
assert.equal(js, releaseJs, 'the WEB source and private PAY JS release must match');
assert.ok(routes.includes("'pay-recipient-handoff.js'"), 'PAY router must allowlist the new JS');
for (const [filename, data] of [
  ['pagina_pagament_receptor.php', release],
  ['js1619773569/pay-recipient-handoff.js', releaseJs]
]) {
  const entry = manifest.files.find(item => item.path === filename);
  assert.ok(entry, 'release manifest must include ' + filename);
  assert.equal(entry.sha256, crypto.createHash('sha256').update(data, 'utf8').digest('hex'),
    'release hash must match the source bytes');
}

assert.ok(page.includes("getenv('SIF_REDSYS_MERCHANT_CODE')"),
  'recipient checkout must use the same SIF merchant identity as CURS and callback');
assert.ok(page.includes("getenv('SIF_REDSYS_TERMINAL')"),
  'recipient checkout must use the SIF terminal; no default terminal is allowed');
assert.ok(page.includes("getenv('SIF_REDSYS_MERCHANT_KEY')"),
  'recipient checkout must use the SIF signing key');
assert.doesNotMatch(page, /getenv\('REDSYS_(?:MERCHANT_CODE|TERMINAL)'\)/,
  'legacy WEB credentials cannot be combined with the SIF signing key');
const courseCss = course.match(/<style>\s*([\s\S]*?)\s*<\/style>/)?.[1];
assert.ok(courseCss, 'course must have reference shell CSS');
for (const declaration of courseCss.split('\n').map(s => s.trim()).filter(Boolean)) {
  assert.ok(page.includes(declaration),
    'recipient must retain CURS visual declaration: ' + declaration);
}
assert.ok(page.includes('<h1>Connectant amb el TPV segur…</h1>') &&
  page.includes("Estem obrint Redsys per completar el pagament."),
  'handoff copy is the same as CURS');
const preflight = page.indexOf('RecipientScopedBillingConfirmation::requireConfirmed(');
const gateway = page.indexOf('CourseRedsysGatewayGuard::fromEnvironment()');
const authorized = page.indexOf('RecipientScopedBillingConfirmation::forLaunch(');
const intent = page.indexOf('(new SifRecipientPaymentIntentClient())->create($request)');
const context = page.indexOf('RecipientScopedReturnContext::remember(');
const sign = page.indexOf('$redsys->createMerchantSignature($key)');
const markup = page.indexOf('<!doctype html>');
assert.ok(preflight >= 0 && gateway > preflight && authorized > gateway
  && intent > authorized && context > intent && sign > context && markup > sign,
  'SIF authorization, intent, return context and signature precede browser handoff');
assert.match(page, /if \(\$intent\['status'\] !== 'PENDING'\)/,
  'already settled or review intents must not resubmit');
assert.ok(page.includes('RecipientScopedReturnContext::assertSameOriginPost()'),
  'POST must remain same-origin protected');
assert.ok(page.includes('RecipientScopedGateway::assertCryptoReady($key)'),
  'crypto preflight must not be removed');
assert.ok(page.includes("getenv('SIF_REDSYS_EXPECTED_PAY_HOST')")
  && page.includes('PrismaPayUrls::assertSignedRedsysCallbackUrl($callback)'),
  'SIF callback must use the exact signed endpoint and configured PAY host');
assert.ok(page.indexOf('PrismaPayUrls::assertSignedRedsysCallbackUrl($callback)') < intent,
  'reject wrong callback paths before reserving an intent');
assert.ok(!page.includes("getenv('SIF_REDSYS_CALLBACK_URL') ?:"),
  'no fallback for a missing signed runtime callback');
assert.ok(page.includes('form-action " . $gateway'),
  'CSP must restrict the browser POST to the trusted gateway');
assert.ok(page.includes("script-src 'self'"), 'only local scripts execute on PAY');
assert.doesNotMatch(page, /script-src[^;]*unsafe-inline/,
  'inline JavaScript must remain disabled by CSP');
const html = page.slice(markup);
assert.ok(html.includes('id="prisma-checkout-header"') &&
  html.includes('id="prisma-checkout-footer"') &&
  html.includes('class="prisma-handoff prisma-container container separacio-peu"'),
  'recipient uses the same PrisMa shell and centered handoff as CURS');
assert.ok(html.includes('pay-billing-confirmation-shell.js') &&
  html.includes('pay-recipient-handoff.js'), 'branded shell and auto handoff must load');
assert.equal((html.match(/<form\b/g) || []).length, 1,
  'only the signed Redsys form is rendered');
for (const field of ['Ds_SignatureVersion', 'Ds_MerchantParameters', 'Ds_Signature']) {
  assert.equal((html.match(new RegExp('name="' + field + '"', 'g')) || []).length, 1,
    'Redsys field ' + field + ' must appear once');
}
assert.match(html, /id="recipient-payment-gateway-form" method="post"/);
assert.ok(html.includes('class="boto-blau">Continuar al pagament segur</button>'),
  'non-JS fallback reuses signed POST');
assert.ok(page.includes("'DS_MERCHANT_URLOK' => $return") &&
  page.includes("'DS_MERCHANT_URLKO' => $return"),
  'opaque receipt selector stays in both signed Redsys return URLs');
assert.doesNotMatch(html, /Consultar aquest rebut més endavant|receipt-status-link/,
  'a second receipt action must not appear on the automatic transport screen');
assert.doesNotMatch(html, /Confirmo el pagament amb targeta|Destinatari fiscal:|Pagador declarat:|recipient_billing_nonce/,
  'there is no redundant confirmation or fiscal PII on the transport page');
assert.match(js, /document\.getElementById\('recipient-payment-gateway-form'\)/);
assert.match(js, /form\.submit\(\)/);
assert.doesNotMatch(js, /fetch\(|XMLHttpRequest|localStorage|sessionStorage/,
  'automatic handoff may not create intents or store sensitive state');
console.log('UC088 recipient Redsys parity: CURS visual/behavior, SIF merchant+terminal+key, auth order, signed POST, fallback, no redundant receipt action, manifest and mirror PASS (static only)');
