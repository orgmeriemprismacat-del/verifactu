'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const src = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const send = src('ajax/enviarInscripcio.php');
const guard = src('inc/CourseRegistrationPriceGuard.php');
const promo = src('inc/CourseRegistrationPromotionGuard.php');
const ajax = src('js1619773569/mostrarInscripcions.min.js');
const ui = src('InscripcioCurs.php');
const sifRead = fs.readFileSync(sourcePath(path.join(root, '..', 'sif/src/Repository/LegacyCourseSnapshotRepository.php')), 'utf8');

let n = 0;
function check(condition, message) { assert.ok(condition, message); ++n; }
const validate = send.indexOf('CourseRegistrationPriceGuard::validate(');
const reserve = send.indexOf('$idPag = $connexio->reserveIdPag();');
check(send.includes('parseSubmittedDiscountType(')
  && send.includes('$numTipusDescompte = new Numero($submittedDiscountType)')
  && send.indexOf('parseSubmittedDiscountType(') < send.indexOf('Uc107EnrollmentWriteScope::acquire(')
  && send.indexOf('parseSubmittedDiscountType(') < reserve,
  'reject malformed POST discount before lock, IDPAG and persistence');
const internalSmtp = send.indexOf('$mailCopiaInsc = new MailSMTPComvive');
const insert = send.indexOf('INSERT INTO inscripcions');
check(validate >= 0 && validate < reserve && reserve < internalSmtp && internalSmtp < insert,
    'must validate price before short IDPAG reservation, first internal SMTP and INSERT');
check(send.includes("$preuDescompte = $approvedPrice['net'];"), 'server price must own A_PAGAR');
// Follow the actual column/placeholder/argument mapping. UC087 adds document
// columns, so an old full bind signature no longer identifies A_PAGAR's type.
const enrollmentSql = send.slice(insert).match(/^INSERT INTO inscripcions\s*\(([^)]+)\)\s*VALUES\s*\(([^)]+)\)/);
const enrollmentBind = send.slice(insert).match(/\$stmt->bind_param\(\s*"([idsb]+)"\s*,([\s\S]*?)\);/);
const columns = enrollmentSql?.[1].split(',').map(s => s.trim()) ?? [];
const values = enrollmentSql?.[2].split(',').map(s => s.trim()) ?? [];
const parameters = columns.filter((_, i) => values[i] === '?');
const argumentsBound = enrollmentBind?.[2].split(',').map(s => s.trim()) ?? [];
const priceParameter = parameters.indexOf('A_PAGAR');
check(enrollmentSql && enrollmentBind && columns.length === values.length
    && parameters.length === argumentsBound.length && enrollmentBind[1].length === argumentsBound.length
    && priceParameter >= 0 && argumentsBound[priceParameter] === '$preuDescompte'
    && enrollmentBind[1][priceParameter] === 's',
  'A_PAGAR remains bound as DECIMAL text at its actual INSERT column');
check(guard.includes('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE'), 'credit cannot be charged as a discount');
check(guard.includes('CourseRegistrationPromotionGuard::validate'), 'promo must be derived from server database');
check(promo.includes('COURSE_PROMOTION_REQUIRES_INNODB'), 'unique code requires transactional WEB tables');
check(/UPDATE promocions SET USED\s*=\s*1\s+WHERE ID\s*=\s*\?\s+AND CODI_DESCOMPTE\s*=\s*\?\s+AND USED\s*=\s*0\s+AND ACUM\s*=\s*\?/.test(promo),
  'unique code conditional update preserves owner, unused state and accumulation guard');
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
check(ui.includes("CourseRegistrationDevActivation::previewFromEnvironment()")
   && ui.includes("data-credit-source='simulation'"), 'simulated preview must use DEV-only activation policy');
check(ajax.includes("if (this.id === 'aplicar_saldo_credit')"), 'credit checkbox cannot reset discount selection');
check(ajax.includes("if ($('#aplicar_saldo_credit').is(':checked'))"), 'simulated saldo must block real submission');
const pricingBranchStart = send.indexOf("if (CourseRegistrationDevActivation::mustValidateSubmittedDiscount(");
check(pricingBranchStart >= 0, 'Carnet Jove must use price guard even with the global price cutover OFF');
const pricingBranchEnd = send.indexOf('\n\t} else {', pricingBranchStart);
check(pricingBranchEnd > pricingBranchStart, 'locate the actual pricing branch boundary');
const nextWriter = send.slice(pricingBranchStart, pricingBranchEnd);
check(send.includes("CourseRegistrationDevActivation::pricingFromEnvironment()"),
  'pricing enabled automatically only for WEB-DEV; explicit opt-out retained');
check(send.includes("$cnsApHistoric") && send.includes("$tipusDescompte == 1"),
  'disabled gate preserves main Alumne PrisMa server validation');
check(!/round\(\(\(float\)/.test(nextWriter),
  'new writer must use exact decimals; legacy AP float conversion remains only while cutover is OFF');
check(send.indexOf("$creditRequested !== '0'") < reserve,
  'credit fail-closed remains active before IDPAG even while new pricing gate is OFF');
check(sifRead.includes("getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED') === '1'"),
  'PAY/SIF snapshot reader must be opt-in independently of WEB');
check(send.includes("getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1'"),
  'WEB must not activate a promotion unless SIF fiscal bridge was confirmed');
console.log('Course registration price wiring: ' + n + ' checks PASS (static; not MySQL/E2E)');
