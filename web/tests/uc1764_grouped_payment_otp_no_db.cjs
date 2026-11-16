'use strict';
/**
 * UC-1764 / UC-015 / UC-016 grouped OTP source contract.
 * No DB, SMTP, web server or bank calls. Does NOT replace MySQL8/HTTP QA.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
let checks = 0;
function check(condition, name){assert.ok(condition,name);checks++;}
const pairs = [
 ['web/app/PagamentGrupAutomatic.php','sif/private/checkout-release/PagamentGrupAutomatic.php'],
 ['web/public/pagina_pagament_grup_automatic.php','sif/private/checkout-release/pagina_pagament_grup_automatic.php'],
 ['web/public/css1619773569/pagamentGrup.min.css','sif/private/checkout-release/css1619773569/pagamentGrup.min.css'],
 ['web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js','sif/private/checkout-release/js1619773569/mostrarPagamentGrupAutomatic.min.js']
];
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for(const [web,pay] of pairs){
 const relative=pay.slice('sif/private/checkout-release/'.length);
 const entries=manifest.files.filter(x=>x.path===relative);
 check(read(web)===read(pay), 'WEB/PAY mirror '+relative);
 check(entries.length===1, 'unique manifest entry '+relative);
 check(entries[0].sha256===createHash('sha256').update(read(pay)).digest('hex'),
       'manifest SHA-256 '+relative);
}
const php=read('web/app/PagamentGrupAutomatic.php');
const js=read('web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js');
const css=read('web/public/css1619773569/pagamentGrup.min.css');
const page=read('web/public/pagina_pagament_grup_automatic.php');
const course=read('web/app/PagamentCursAutomatic.php');
const identity=read('sif/src/Service/GroupedPaymentAccessIdentity.php');
const service=read('sif/src/Service/GroupedPaymentAccessOtpService.php');
const pay=read('sif/public/pay-web.php');
const migration=read('sif/database/migrations/2026_11_16_0001765_grouped_payment_access_otp.sql');
const deployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
const config=read('sif/config/environments/development.runtime-secrets.example.ini');
check(php.includes("getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'"),'grouped flag scoped');
check(php.includes("getenv('SIF_ENV') !== 'development'"),'DEV-only rendering');
check(php.includes('GROUPED_OTP_REQUIRES_SIF_GROUP_CHECKOUT'),'no GRUP legacy bypass');
check(php.includes("$formNom = '';") && php.includes("$formDni = '';"),
      'no first-step name/document inputs when OTP');
check(php.includes('if (!$otpEnabled) {') && php.includes('dniInscrit'),
      'no academic hidden fields in OTP mode');
check(php.includes('aria-disabled=') && php.includes('data-otp-locked'),
      'initial CTA locked');
check(php.includes('Sol·licita codi d') && course.includes('Sol·licita codi d'),
      'the same CURS verification panel');
check(php.includes("autoritzada per al pagament"),'confirmation does not reveal email');
check(js.includes("$('#pack_checkout_token').val() || $('#group_checkout_token').val()"),
      'both handoff types supported');
check(js.includes("'/sollicitarCodiPagament/'")&&js.includes("'/verificarCodiPagament/'")
      &&js.includes("'/estatCodiPagament/'"),'same request/verify/status routes');
check(js.includes("if ($('#prisma-pay-otp-verified').length)"),'OTP governs browser submission');
check(js.includes("if ($('#prisma-pay-otp-verified').val() !== '1')"),
      'unverified browser stays locked');
check(css.includes('.form-dades .prisma-pay-otp'),'OTP CSS present');
check(page.includes('5.3-uc015-uc1764-grouped-otp-20261116')
      &&page.includes('pay-uc015-uc1764-grouped-otp-20261116'),'new asset versions');
check(identity.includes("'UC015|PACK_CHECKOUT|'")
      &&identity.includes("'UC014|GROUP_CHECKOUT|'"),'domain separated signed tokens');
check(identity.includes('respGrups')&&identity.includes('CORREU'),'GRUP uses responsible email');
check(identity.includes("WHERE IDPAG=? ORDER BY ID ASC LIMIT 2001"),
      'all members, no arbitrary participant');
check(identity.includes("$minMembers = $source === 'PACK' ? 2 : 1"),
      'PACK minimum two, GRUP existing minimum one');
check(!identity.includes(String.raw`\\RuntimeException`),
      'PHP namespace separator is not accidentally doubled');
check(identity.includes('INSC CURS') && !identity.includes(String.raw`\\` + '`INSC CURS`'),
      'active enrollment SQL uses valid identifier quoting');
check(identity.includes('PAYMENT_OTP_CONTACT_REVOKED'),
      'no fallback after secretary revocation');
check(identity.includes('scope_hash')&&service.includes('SCOPE_SHA256'),
      'OTP bound to complete scope');
check(service.includes('private const OTP_TTL = 600;')
      &&service.includes('private const GRANT_TTL = 1800;'),
      'OTP 10 min, verified access up to 30 min');
check(service.includes('FAILED_ATTEMPTS')&&service.includes('>= 5'),
      'five failed attempts maximum');
check(service.includes('$now - 60')&&service.includes('$now - 3600'),
      'rate limits 60s and 1h');
check(service.includes("hash_hmac('sha256'")&&!service.includes('OTP_PLAINTEXT'),
      'only keyed hash of code persisted');
check(service.includes("SESSION_KEY = 'uc1764_verified_grouped_payment'"),
      'grouped and course sessions separate');
check(pay.includes('GroupedPaymentAccessOtpService::enabled()')
      &&pay.includes("UC1764_GROUPED_CHECKOUT_OTP_DENIED"),
      'server-side PAY gate');
for(const route of ['pagina_confirmar_facturacio_pack.php',
                      'pagina_confirmar_facturacio_grup.php',
                      'pagina_efectuar_pagament_grup_automatic.php',
                      'pagina_pagament_receptor.php']){
 check(pay.includes("'"+route+"'"),'gated POST '+route);
}
check(pay.includes("$GLOBALS['prisma_payment_verified_payer'] = $verified"),
      'server inserts verified authorized contact only after OTP');
check(!/^\\s*CREATE\\s+TABLE/im.test(migration) && migration.includes('ADD COLUMN SCOPE_SHA256')
      &&migration.includes("IN ('CURS','PACK','GRUP')"),
      'additive migration for existing three SIF tables');
for(const p of ['src/Service/GroupedPaymentAccessIdentity.php',
                'src/Service/GroupedPaymentAccessOtpService.php',
                'database/migrations/2026_11_16_0001765_grouped_payment_access_otp.sql']){
 check(deployment.sifFiles.includes(p),'deployment inventory '+p);
}
check(config.includes('; SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED="0"'),
      'new feature defaults OFF');
console.log('UC-1764 grouped payment OTP: '+checks+' source contracts PASS / 0 FAIL; NO native/HTTP/DB test');
