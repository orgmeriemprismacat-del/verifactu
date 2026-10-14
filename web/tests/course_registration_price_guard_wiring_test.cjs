'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const src = p => fs.readFileSync(path.join(root, p), 'utf8');
const send = src('ajax/enviarInscripcio.php');
const guard = src('inc/CourseRegistrationPriceGuard.php');
const ajax = src('js1619773569/mostrarInscripcions.min.js');
const ui = src('InscripcioCurs.php');
let n = 0;
function check(condition, message) { assert.ok(condition, message); ++n; }
const validate = send.indexOf('CourseRegistrationPriceGuard::validate(');
const reserve = send.indexOf('$idPag = $connexio->reserveIdPag();');
const internalSmtp = send.indexOf('$mailCopiaInsc = new MailSMTPComvive');
const insert = send.indexOf('INSERT INTO inscripcions');
check(validate >= 0 && validate < reserve && reserve < internalSmtp && internalSmtp < insert,
    'must validate price before short IDPAG reservation, first internal SMTP and INSERT');
check(send.includes("$preuDescompte = $approvedPrice['net'];"), 'server price must own A_PAGAR');
check(send.includes('bind_param("dsssssssssssdssdsdsdssdd"'), 'A_PAGAR must be bound as DECIMAL text');
check(guard.includes('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE'), 'credit cannot be charged as a discount');
check(guard.includes('COURSE_PROMOTION_NEEDS_SERVER_VALIDATION'), 'promo cannot be trusted from POST');
check(guard.includes('COURSE_PRICE_CHANGED_RECONFIRM'), 'client is used only for comparison');
check(guard.includes('WEB_CARNET_JOVE_ENABLED'), 'CARNET JOVE server proof required');
for (const field of ['checkCarnet','checkUSOC','checkDiscapacitat','checkFamNum','checkFamMono','checkVictViolencia',
    'aplicarSaldo','saldoSeleccionat','importSaldoSollicitat']) {
    check(ajax.includes(field+':'), 'JS must submit ' + field);
}
check(ui.includes('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED')
   && ui.includes("id='aplicar_saldo_credit' disabled"), 'credit control must be disabled and DEV-only');
check(!/round\(\(\(float\)/.test(send), 'no premature round(float) of enrollment contract price');
console.log('Course registration price wiring: ' + n + ' checks PASS (static; not MySQL/E2E)');
