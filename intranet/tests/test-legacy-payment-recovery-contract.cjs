#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname,'../..');
const read = name => fs.readFileSync(path.join(root,name),'utf8');
const gate = read('intranet/app/LegacyPaymentRecoveryIntranetGate.php');
const client = read('intranet/app/SifInternalApiClient.php');
const page = read('intranet/app/pages/alumnes-recuperacio-pagaments-v1.php');
const ajax = read('intranet/app/ajax/alumnes/sifRecuperacioPagamentV1.php');
const js = read('intranet/public/js/alumnes-recuperacio-pagaments-v1.js');
const target = read('sif/public/api/payments/legacy-recovery-preview.php');
const ledger = JSON.parse(read('web/config/full-web-remaining-route-blockers.json'));
const source = read('web/.htaccess');
assert.match(gate,/getenv\('SIF_ENV'\) !== 'development'/);
assert.match(gate,/INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED/);
assert.match(gate,/INTRANET_LEGACY_RECOVERY_EXPECTED_HOST/);
assert.match(gate,/intranet\.prisma\.cat/);
assert.match(client,/function previewLegacyPaymentRecovery\(/);
assert.match(client,/LegacyPaymentRecoveryIntranetGate::assertEnabled\(\$_SERVER\)/);
assert.match(client,/LegacyPaymentRecoveryIntranetGate::normalize\(/);
assert.match(client,/SIF_INTERNAL_LEGACY_RECOVERY_SIGNED_PATH/);
assert.match(client,/requestTo\(\$url, \$path, \$actorId, \$roles, \$validated\)/);
for (const fragment of [
 'LegacyPaymentRecoveryIntranetGate::assertEnabled',
 "LegacyInvoiceReadContext::open('/alumnes/pagaments/')",
 'LegacyInvoiceMutationAuthorization::assertCanEdit',
 "IntranetMutationCsrf::token('legacy_recovery')"
]) assert.ok(page.includes(fragment),'page lacks '+fragment);
for (const fragment of [
 'LegacyPaymentRecoveryIntranetGate::assertEnabled',
 'LegacyInvoiceMutationAuthorization::assertSameOrigin',
 'LegacyInvoiceMutationAuthorization::assertCanEdit',
 "IntranetMutationCsrf::assertValid('legacy_recovery'",
 'SifAuthenticatedActor::fromUser',
 'LegacyPaymentRecoveryIntranetGate::normalize',
 'previewLegacyPaymentRecovery',
 "($response['payment_authorized'] ?? null) !== false",
 "($response['may_create_intent'] ?? null) !== false"
]) assert.ok(ajax.includes(fragment),'AJAX lacks '+fragment);
assert.match(target,/legacy_recovery_read_roles/);
const projection = read('intranet/app/LegacyPaymentRecoveryPublicView.php');
assert.ok(projection.includes("'idpag'=>$data['idpag']") === false,'internal IDPAG cannot be included in browser projection');
assert.match(target,/InternalApiAuthenticator/);
assert.doesNotMatch(page+ajax,/LegacyPaymentToken|openssl_decrypt|RedsysPaymentIntentService|DS_ORDER=|Ds_MerchantParameters/);
assert.doesNotMatch(js,/\bwindow\.location\b|document\.cookie|localStorage|sessionStorage|<script|Ds_Merchant|idpag\s*=/i);
assert.match(js,/fetch\('\/intranet-dev\/ajax\/alumnes\/sifRecuperacioPagamentV1.php'/);
assert.match(js,/credentials: 'same-origin'/);
assert.match(js,/redirect: 'error'/);
assert.match(js,/replaceChildren\(\)/);
assert.match(js,/textContent =/);
assert.match(js,/may_create_intent !== false/);
new Function(js);
assert.equal(ledger.mergeAsFullWebAuthorized,false);
assert.match(source,/RewriteRule \^\(\?:confirmacio_antic\|pagament_antic\|efectuarPagament_antic\)/);
console.log('PASS: intranet V1 preview uses signed SIF, CSRF + host & role gates; no browser payment');
