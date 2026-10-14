'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const src = p => fs.readFileSync(path.join(root, p), 'utf8');
const send = src('ajax/enviarInscripcio.php');
const guard = src('inc/CourseRegistrationPriceGuard.php');
const promo = src('inc/CourseRegistrationPromotionGuard.php');
const ajax = src('js1619773569/mostrarInscripcions.min.js');
const ui = src('InscripcioCurs.php');
const sifRead = fs.readFileSync(path.join(root, '..', 'sif/src/Repository/LegacyCourseSnapshotRepository.php'), 'utf8');

let n = 0;
function check(condition, message) { assert.ok(condition, message); ++n; }
const validate = send.indexOf('CourseRegistrationPriceGuard::validate(');
const reserve = send.indexOf('$idPag = $connexio->reserveIdPag();');
const internalSmtp = send.indexOf('$mailCopiaInsc = new MailSMTPComvive');
const insert = send.indexOf('INSERT INTO inscripcions');
check(validate >= 0 && validate < reserve && reserve < internalSmtp && internalSmtp < insert,
    'must validate price before short IDPAG reservation, first internal SMTP and INSERT');
check(send.includes("$preuDescompte = $approvedPrice['net'];"), 'server price must own A_PAGAR');
check(send.includes('bind_param("dsssssssssssdssdssddssdd"'), 'A_PAGAR must be bound as DECIMAL text');
check(guard.includes('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE'), 'credit cannot be charged as a discount');
check(guard.includes('CourseRegistrationPromotionGuard::validate'), 'promo must be derived from server database');
check(promo.includes('COURSE_PROMOTION_REQUIRES_INNODB'), 'unique code requires transactional WEB tables');
check(promo.includes('UPDATE promocions SET USED = 1 WHERE ID = ? AND CODI_DESCOMPTE = ?'), 'unique code conditional update');
check(send.includes('CourseRegistrationPromotionGuard::claimUnique'), 'one-use promotion claimed in write transaction');
check(send.includes('$connexio->beginTransaction();') && send.includes('$connexio->commitTransaction();')
  && send.includes('$connexio->rollbackTransaction();'), 'atomic promotion claim and enrollment');
check(!send.includes('UPDATE promocions SET USED = 1 WHERE CODI_DESCOMPTE = ?'), 'must remove legacy late non-atomic update');
check(promo.includes('SUBSTRING_INDEX(CODI_DESCOMPTE'), 'meeting discount scoped to its source');
check(promo.includes('percentageNet'), 'exact percentage');
check(send.includes('CourseRegistrationPromotionGuard::insertPriceSnapshot'), 'WEB writes frozen fiscal snapshot in same transaction');
check(promo.includes('course_enrollment_pricing_snapshot'), 'WEB promotion guard requires pricing snapshot');
check(sifRead.includes('loadFrozenPromotionalDiscount'), 'SIF loads source-frozen promotional discount');
check(sifRead.includes('Course promotional price snapshot does not match WEB enrollment'),
  'SIF rejects altered source price');


check(guard.includes('COURSE_PRICE_CHANGED_RECONFIRM'), 'client is used only for comparison');
check(guard.includes('WEB_CARNET_JOVE_ENABLED'), 'CARNET JOVE server proof required');
for (const field of ['checkCarnet','checkUSOC','checkDiscapacitat','checkFamNum','checkFamMono','checkVictViolencia',
    'aplicarSaldo','saldoSeleccionat','importSaldoSollicitat']) {
    check(ajax.includes(field+':'), 'JS must submit ' + field);
}
check(ui.includes('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED')
   && ui.includes("getenv('SIF_ENV') === 'development'")
   && ui.includes("data-credit-source='simulation'"), 'preview must be DEV-only and explicitly fictitious');
check(ajax.includes("if (this.id === 'aplicar_saldo_credit')"), 'credit checkbox cannot reset discount selection');
check(ajax.includes("if ($('#aplicar_saldo_credit').is(':checked'))"), 'simulated saldo must block real submission');
check(!/round\(\(\(float\)/.test(send), 'no premature round(float) of enrollment contract price');
console.log('Course registration price wiring: ' + n + ' checks PASS (static; not MySQL/E2E)');
