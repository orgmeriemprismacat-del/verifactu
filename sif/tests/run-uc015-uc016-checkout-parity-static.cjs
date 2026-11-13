'use strict';
// Checkout PACK (UC-015), GRUP (UC-016) and recipient-scope (UC-088).
// Source-only regression: no HTTP/DB/Redsys, does not certify runtime readiness.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const source = p => fs.readFileSync(path.join(root, p), 'utf8');
let checks = 0;
function ok(condition, message) {
    assert.ok(condition, message);
    checks++;
}
function mirrored(file) {
    const appRoot = file.startsWith('inc/') || ['DescompteGrup.php',
        'PagamentGrupAutomatic.php'].includes(file);
    const web = source('web/' + (appRoot ? 'app/' : 'public/') + file);
    const pay = source('sif/private/checkout-release/' + file);
    ok(web === pay, file + ' canonical WEB/PAY private source diverged');
    return web;
}
// Core browser pages: preserve PACK token, GRUP opaque view; never query CMS
// metadata for routes that contain per-user dynamic HASH or after SIF intent.
const deployment = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(source('sif/config/pay-web-dependencies.json'));
ok(dependencies.includes('inc/RecipientScopedGateway.php'),
    'New SIF-only crypto preflight must be an explicit private PAY dependency');
ok((deployment.webRuntimeFiles || []).includes('inc/RecipientScopedGateway.php'),
    'Crypto preflight source must be included in the PAY checkout build');

const pack = mirrored('pagina_confirmacio_grup_automatic.php');
ok(!pack.includes('buscarMetaTags.php'), 'PACK confirmation still queries CMS metadata');
ok(pack.includes('uc015_pack_confirmation'), 'PACK cookie was lost');
ok(pack.includes('v2\\.[A-Za-z0-9_-]+'), 'PACK V2 token path regex was lost');
ok(pack.includes('prisma-route-fallback-head') && pack.includes('prisma-route-fallback-foot'), 'PACK shell absent');
ok(pack.includes('noindex,nofollow,noarchive'), 'PACK robot policy absent');

const group = mirrored('pagina_pagament_grup_automatic.php');
ok(!group.includes('buscarMetaTags.php'), 'GRUP payment still queries CMS metadata');
ok(group.includes('window.prismaPayBrowserView'), 'GRUP opaque selector absent');
ok(group.includes('pay-original-path-20261105'), 'GRUP original HASH path lost');
ok(group.includes('prisma-route-fallback-head') && group.includes('prisma-route-fallback-foot'), 'GRUP shell absent');

const handoff = mirrored('pagina_efectuar_pagament_grup_automatic.php');
for (const forbidden of ['buscarMetaTags.php', 'form_enviar_dades', 'form_cancelar_dades',
    'mostrarEfectuarPagamentGrupAutomatic.min.js', 'Titular de la targeta:',
    'id=\\\'nom-titular\\\'']) {
    ok(!handoff.includes(forbidden), 'Redundant/unsafe handoff ' + forbidden);
}
for (const required of ['PayGroupReturnContext::assertSameOriginPost',
    'GroupBillingScopeReader::assertPreparedIntent', 'PackPaymentConfirmationPost::requireFields',
    'createMerchantSignature', 'DS_MERCHANT_MERCHANTURL', 'DS_MERCHANT_URLOK',
    'Ds_MerchantParameters', 'Ds_Signature', 'if (form) form.submit()',
    'Continuar al pagament segur', 'prisma-checkout-header',
    'X-Robots-Tag: noindex, nofollow, noarchive']) {
    ok(handoff.includes(required), 'PAY SIF/Redsys handoff guard missing: ' + required);
}

// Fail before intent when crypto or browser return cannot be prepared. The
// actual Redsys signature must also be complete before emitting the first byte.
const firstHtml = handoff.indexOf('<!doctype html>');
const packIntent = handoff.indexOf('(new SifPaymentIntentClient())->create(');
const groupIntent = handoff.indexOf('(new SifRedsysGroupIntentClient())->create(');
const signatureIndex = handoff.indexOf('createMerchantSignature($kc)');
ok(firstHtml > 0 && signatureIndex > 0 && signatureIndex < firstHtml,
    'Bank HMAC signature must be prepared before rendering any HTML');
ok(handoff.indexOf('RecipientScopedGateway::assertCryptoReady(') < packIntent
    && handoff.indexOf('RecipientScopedGateway::assertCryptoReady(') < groupIntent,
    'Redsys crypto preflight must be before either SIF intent');
ok(handoff.indexOf("SIF_REDSYS_PACK_RETURN_READ_ENABLED") < packIntent,
    'Disabled PACK return must not strand a fresh SIF intent');
ok(handoff.indexOf('REDSYS_GROUPED_SIGNED_FORM_INVALID') < firstHtml,
    'Bank parameters/signature must be validated before emitting HTML');
ok(handoff.indexOf('PayPackReturnContext::remember(') < firstHtml
    && handoff.indexOf('PayGroupReturnContext::remember(') < firstHtml,
    'Read-only return session must be stored before HTML response');

const packAjax = mirrored('ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php');
ok(packAjax.includes('$idInsc = PackConfirmationToken::decode($token, $keyEncr)')
    && packAjax.includes('SELECT IDPAG FROM inscripcions')
    && packAjax.includes('new PagamentGrupAutomatic($idPag)'),
    'PACK v2 enrollment token must resolve to persisted IDPAG before displaying');
ok(!packAjax.includes('new PagamentGrupAutomatic($original_idInsc)')
    && !packAjax.includes('else if ($e->getCode() == 2409)'),
    'No old token-as-IDPAG/exception fallback');
const groupWriter = mirrored('DescompteGrup.php');
ok(groupWriter.includes("PrismaPayUrls::url('/pagaments/') . $paymentToken;")
    && !groupWriter.includes("PrismaPayUrls::url('/pagaments/') . '#' . $paymentToken"),
    'GROUP payment email must put the bearer HASH in the HTTP path');
const groupView = mirrored('PagamentGrupAutomatic.php');
ok(groupView.includes("El pagament del grup no està disponible temporalment.")
    && groupView.includes("&& !RecipientScopedCheckout::enabled()"),
    'Do not display a GRUP card form when both authorized SIF routes are disabled');
ok(groupView.includes('Nom i cognoms o raó social del pagador declarat')
    && !groupView.includes('Nom i cognoms del titular de la targeta'),
    'GROUP/PACK form may only claim a declared payer, not bank cardholder');
const packBrowser = mirrored('js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js');
ok(packBrowser.includes('error: function()') && packBrowser.includes("Si ja has pagat"),
    'PACK AJAX failure must be visible instead of leaving a blank page');
ok(packBrowser.includes('Nom i cognoms o raó social del pagador declarat')
    && !packBrowser.includes('Nom i cognoms del titular de la targeta'),
    'PACK confirmation JS error label must not claim cardholder ownership');

// SIF-owned Redsys merchant/terminal/callback must match the CURS cutover,
// not legacy WEB REDSYS_* credentials or a default terminal.
for (const required of ["getenv('SIF_REDSYS_MERCHANT_CODE')",
    "getenv('SIF_REDSYS_TERMINAL')", "getenv('SIF_REDSYS_MERCHANT_KEY')",
    'PrismaPayUrls::assertSignedRedsysCallbackUrl($configuredCallback)']) {
    ok(handoff.includes(required), 'Grouped SIF-only Redsys configuration missing: ' + required);
}
ok(!handoff.includes("getenv('REDSYS_MERCHANT_CODE')")
    && !handoff.includes("getenv('REDSYS_TERMINAL')"),
    'Grouped payment must not use legacy merchant/terminal or default terminal');

const packFiscal = mirrored('pagina_confirmar_facturacio_pack.php');
const groupFiscal = mirrored('pagina_confirmar_facturacio_grup.php');
const recipientFiscal = mirrored('pagina_confirmar_facturacio_receptor.php');
for (const [name, file] of [['PACK', packFiscal], ['GRUP', groupFiscal], ['RECIPIENT', recipientFiscal]]) {
    ok(file.includes('prisma-billing-header'), name + ' fiscal shell missing');
    ok(file.includes('prisma-billing-legal'), name + ' legal notice missing');
    ok(file.includes('billing_csrf'), name + ' CSRF missing');
    ok(file.includes('prisma-billing-footer'), name + ' footer missing');
    ok(file.includes('frame-ancestors \'none\''), name + ' CSP frame guard missing');
    ok(!file.includes('<script'), name + ' unexpected JS in fiscal form');
}
ok(packFiscal.includes("SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED"), 'PACK flag bypass');
ok(groupFiscal.includes("SIF_REDSYS_GROUP_CUTOVER_ENABLED"), 'GRUP flag bypass');
ok(packFiscal.includes("SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED")
   && packFiscal.includes("sameOriginOpaque") && packFiscal.includes("same-origin"),
   'PACK same-origin opaque POST guard missing');
const originPolicy = mirrored('inc/GroupBillingHandoffPolicy.php');
ok(originPolicy.includes("$origin === 'null'") && originPolicy.includes("$site === 'same-origin'"),
    'GRUP opaque Origin not limited to same-origin');
ok(originPolicy.includes('GroupBillingHandoffPolicy') && originPolicy.includes('same-site'),
    'GRUP WEB-to-PAY handoff boundary lost');
const recipientHandoff = mirrored('pagina_pagament_receptor.php');
for (const required of ['RecipientScopedBillingConfirmation::requireConfirmed',
    'SifRecipientPaymentIntentClient', 'createMerchantSignature',
    "if ($intent['status'] !== 'PENDING')", 'form.submit()',
    'Ds_MerchantParameters', 'prisma-receptor-footer']) {
    ok(recipientHandoff.includes(required), 'Recipient-specific handoff lost: ' + required);
}
ok(!recipientHandoff.includes('Confirmo el pagament amb targeta'), 'Recipient double consent persists');
for (const required of ["getenv('SIF_REDSYS_MERCHANT_CODE')",
    "getenv('SIF_REDSYS_TERMINAL')", "getenv('SIF_REDSYS_MERCHANT_KEY')",
    'PrismaPayUrls::assertSignedRedsysCallbackUrl($callback)']) {
    ok(recipientHandoff.includes(required), 'Receiver Redsys configuration missing: ' + required);
}
ok(!recipientHandoff.includes("getenv('REDSYS_MERCHANT_CODE')")
    && !recipientHandoff.includes("getenv('REDSYS_TERMINAL')")
    && !recipientHandoff.includes("?: PrismaPayUrls::url('/api/redsys/callback.php')"),
    'Receiver checkout must not silently fall back to legacy runtime or callback');



const privacy = source('sif/src/Http/PayBrowserPrivacy.php');
ok(privacy.includes("groupview=") && privacy.includes('count($groupSelectors) === 1'),
    'GRUP return groupview not preserved');
ok(privacy.includes("count($selectors) === 0") && privacy.includes("$method === 'POST'"),
    'GRUP/CURS selectors mixed or provider POST not canonicalized');

for (const [label,js,endpoint,selector] of [
    ['PACK', mirrored('js1619773569/pay-pack-return.js'), 'consultar_estat_pagament_pack.php?view=', "getAll('view')"],
    ['GRUP', mirrored('js1619773569/pay-group-return.js'), 'consultar_estat_pagament_grup.php?groupview=', "getAll('groupview')"]]) {
    for (const expected of ['MAX_READS = 24', 'STOP_MS = 120000', 'DELAY_MS = 30000',
       'document_status !== \'NOT_CHECKED\'', 'CONFIRMED', 'REVIEW', 'CANCELLED',
       'pagehide', 'pageshow', 'visibilitychange', 'root.fetch', 'AbortController']) {
        ok(js.includes(expected), label + ' return read-only bounded polling missing: ' + expected);
    }
    ok(js.includes(endpoint) && js.includes(selector), label + ' signed status endpoint mismatch');
    ok(!js.includes('fetch(\'/efectPag') && !js.includes('method: \'POST\''),
        label + ' return must never create second charge');
}
const packReturn = mirrored('respostaPagamentPack.php');
ok(packReturn.includes('pay-pack-return-status') && packReturn.includes('pay-pack-return-recheck'),
    'PACK return DOM contract missing');
ok(packReturn.includes('SIF_REDSYS_PACK_RETURN_READ_ENABLED'), 'PACK return disabled flag bypass');
for (const name of ['respostaOkPagamentAutomatic.php','respostaKoPagamentAutomatic.php']) {
    const page = mirrored(name);
    ok(page.includes("if (!isset($_GET['groupview']))") && page.includes('prisma-course-return-progress'),
        name + ': CURS/GRUP separate render missing');
    ok(page.includes('pay-group-return.js?ver=2-uc016-autoestado-20261113'),
        name + ': GROUP script cache bust missing');
}
console.log('UC-015/016/088 checkout parity: '+checks+' source assertions PASS; no HTTP/MySQL/Redsys/FTP verified.');
