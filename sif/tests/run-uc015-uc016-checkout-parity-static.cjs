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
    const web = source('web/' + (file.startsWith('js1619773569/')
        ? 'public/' : file.startsWith('inc/') ? 'app/' : 'public/') + file);
    const pay = source('sif/private/checkout-release/' + file);
    ok(web === pay, file + ' canonical WEB/PAY private source diverged');
    return web;
}
// Core browser pages: preserve PACK token, GRUP opaque view; never query CMS
// metadata for routes that contain per-user dynamic HASH or after SIF intent.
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
