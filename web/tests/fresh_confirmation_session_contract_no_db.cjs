// Run from repository: node web/tests/fresh_confirmation_session_contract_no_db.cjs
// Static contract only: not PHP lint, SQL, HTTP, SMTP or Redsys execution.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const issuer = read('web/app/inc/FreshConfirmationTicket.php');
const grant = read('sif/src/Service/FreshConfirmationSession.php');
const pay = read('sif/public/pay-web.php');
const courseEnroll = read('web/public/ajax/enviarInscripcio.php');
const packEnroll = read('web/public/ajax/enviarInscripcioPack.php');
const courseConfirm = read('web/public/ajax/mostrar_confirmacio_inscripcio_automatic.php');
const packConfirm = read('web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php');
const coursePage = read('web/app/PagamentCursAutomatic.php');
const packPage = read('web/app/PagamentGrupAutomatic.php');
const fiscal = read('web/public/pagina_confirmar_facturacio_automatic.php');
const fiscalPack = read('web/public/pagina_confirmar_facturacio_pack.php');
const cs = read('web/public/js1619773569/mostrarInscripcions.min.js');
const ps = read('web/public/js1619773569/mostrarInscripcioPack.min.js');
const courseLinkPage = read('web/public/js1619773569/mostrarPagamentAutomatic.min.js');
const packLinkPage = read('web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js');
assert.match(issuer, /SIF_FRESH_CONFIRMATION_SESSION_ENABLED/);
assert.match(grant, /SIF_FRESH_CONFIRMATION_SESSION_ENABLED/);
assert.match(issuer, /SIF_FRESH_CONFIRMATION_SESSION_SOURCES/);
assert.match(grant, /SIF_FRESH_CONFIRMATION_SESSION_SOURCES/);
assert.match(grant, /FRESH_CONFIRMATION_SOURCE_DISABLED/);
assert.match(grant, /SIF_REDSYS_GROUP_CUTOVER_ENABLED/);
assert.match(issuer, /PRISMA\|FRESH_CONFIRMATION\|/);
assert.match(grant, /PRISMA\|FRESH_CONFIRMATION\|/);
assert.match(grant, /HANDOFF_TTL = 120/);
assert.match(grant, /SESSION_TTL = 1800/);
assert.match(grant, /TOKEN_SHA256/);
assert.match(grant, /session_regenerate_id\(true\)/);
assert.match(grant, /'httponly' => true, 'samesite' => 'Strict'/);
assert.match(pay, /\/entradaConfirmacio\//);
assert.match(pay, /HTTP_ORIGIN/);
assert.match(pay, /array_key_exists\('fresh_authorization', \$_POST\)/);
assert.match(pay, /verifiedPayer\(\$token\)/);
assert.match(pay, /FRESH_GROUP_PAYMENT_NOT_ALLOWED/);
assert.match(issuer, /'GRUP'\s*=>\s*'gc2\.'/);
assert.match(issuer, /'TALLER'\s*=>\s*'uc107v2\.'/);
assert.match(issuer, /'REGAL'\s*=>\s*'v2\.'/);
assert.doesNotMatch(issuer, /TASTETS/);
assert.match(grant, /\(CURS\|PACK\|GRUP\|TALLER\|REGAL\)/);
assert.match(courseEnroll, /FreshConfirmationTicket::issue\(/);
assert.match(packEnroll, /FreshConfirmationTicket::issue\(/);
assert.match(courseEnroll, /X-Prisma-Fresh-Confirmation-Ticket/);
assert.match(packEnroll, /X-Prisma-Fresh-Confirmation-Ticket/);
assert.match(cs, /form\.method = 'POST'/);
assert.match(ps, /form\.method = 'POST'/);
assert.doesNotMatch(cs.slice(cs.indexOf('const freshTicket'), cs.indexOf('const freshTicket') + 1300), /localStorage|sessionStorage/);
assert.match(courseConfirm, /FreshConfirmationSession::confirmationProof/);
assert.match(packConfirm, /FreshConfirmationSession::confirmationProof/);
assert.match(coursePage, /fresh_authorization/);
assert.match(packPage, /fresh_authorization/);
assert.match(fiscal, /fresh_authorization/);
assert.match(fiscalPack, /fresh_authorization/);
assert.doesNotMatch(courseLinkPage, /fresh_authorization/);
assert.doesNotMatch(packLinkPage, /fresh_authorization/);
const groupEnroll = read('web/public/ajax/enviaDades_DescompteGrup.php');
const workshopEnroll = read('web/public/ajax/enviarInscripcioTaller.php');
const giftEnroll = read('web/app/RegalCurs.php');
const groupConfirm = read('web/public/ajax/mostrar_confirmacio_inscripcio_grup.php');
const workshopConfirm = read('web/public/ajax/mostrar_confirmacio_taller_automatic.php');
const giftConfirm = read('web/public/ajax/mostrar_confirmacio_regal_pagament_automatic.php');
const groupContinue = read('web/public/pagina_continuar_pagament_grup.php');
const workshopPage = read('web/app/PagamentTallerAutomatic.php');
const giftPage = read('web/app/PagamentRegalAutomatic.php');
const emailCode = read('sif/src/Service/PaymentAccessOtpService.php');
const otpMigration = read('sif/database/migrations/2026_11_23_0001851_workshop_gift_payment_access_code.sql');
assert.match(groupEnroll, /FreshConfirmationTicket::issue\('GRUP'/);
assert.match(workshopEnroll, /FreshConfirmationTicket::issue\([\s\S]*?'TALLER'/);
assert.match(giftEnroll, /FreshConfirmationTicket::issue\([\s\S]*?'REGAL'/);
assert.match(groupConfirm, /confirmationProof\([\s\S]*?'GRUP'/);
assert.match(workshopConfirm, /confirmationProof\([\s\S]*?'TALLER'/);
assert.match(giftConfirm, /confirmationProof\([\s\S]*?'REGAL'/);
assert.match(groupContinue, /fresh_authorization/);
assert.match(workshopPage, /prisma-pay-otp-verified/);
assert.match(giftPage, /prisma-pay-otp-verified/);
assert.match(emailCode, /SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED/);
assert.match(emailCode, /SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED/);
// Secretary-revoked contacts must never fall back to the old email:
// CURS/TALLER check contact history if no active authorization exists;
// REGAL denies all reassigned buyer history until a fiscal payer flow exists.
const otpContact = emailCode.slice(
    emailCode.indexOf('private function contact(array $claims)'),
    emailCode.indexOf('private static function openSession()')
);
const giftContact = otpContact.slice(
    otpContact.indexOf("if (($claims['source'] ?? null) === 'REGAL')"),
    otpContact.indexOf('        $read =')
);
assert.match(giftContact, /payment_access_contact/);
assert.match(giftContact, /SOURCE_TYPE='REGAL' AND IDPAG=\?/);
assert.match(giftContact, /PAYMENT_OTP_GIFT_PAYER_CHANGED/);
const academicContact = otpContact.slice(otpContact.indexOf('        $contact ='));
assert.match(academicContact, /if \(\$overrides === \[\]\)/);
assert.match(academicContact, /WHERE SOURCE_TYPE=\? AND IDPAG=\? LIMIT 1/);
assert.match(academicContact, /PAYMENT_OTP_CONTACT_REVOKED/);
assert.match(otpMigration, /'TALLER','REGAL'/);
assert.doesNotMatch(read('sif/config/pay-web-routes.php'), /tastets\/efectuarPagament/i);
console.log('Fresh confirmation contract: PASS (static only; no DB/HTTP)');
