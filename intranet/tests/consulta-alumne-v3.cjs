// Run with node intranet/tests/consulta-alumne-v3.cjs
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const js = read('public/js/alumnes-mostrar-alumne.js');
const css = read('public/css/alumnes-mostrar-alumne.css');
const page = read('app/pages/alumnes-mostrar-alumne.php');
const academic = read('app/IntranetEnrollmentAcademicReader.php');
const payments = read('app/IntranetEnrollmentPaymentReader.php');
new Function(js);
assert(!js.includes('identity_projection_resume')&&!js.includes('linked_pending')&&!js.includes('campus_reviewed'));
assert(js.includes('pay_recipient_changes')&&js.includes('el correu de Moodle és independent'));
assert(page.includes('alumnes-mostrar-alumne.css?ver=qa-20261227-certificates-v12-invoice-viewer-diners-main-screen-scope-payer-fiscal-read-recovery'));
assert(page.includes('consulta-pagament-v3.js?ver=qa-20261220-11'));
assert(page.includes('alumnes-mostrar-alumne.js?ver=qa-20261227-certificates-v12-invoice-viewer-diners-main-screen-scope-read-recovery-baixa-v4b'));
for (const id of ['prisma-academic-course','prisma-academic-enrollment','DATA INSC','GENERAT','CERTIFICAT'])
    assert(academic.includes(id) && (id === 'CERTIFICAT' || js.includes(id)));
for (const key of ['A_PAGAR','PAGAMENT','FRACCIONAT'])
    assert(payments.includes(key) && js.includes(key.toLowerCase()));
for (const hook of ['#mostra-cerca-avancada','#eliminar-filtres','#mostra-tots-registres','.prisma-enrollment-kind','.cns-factura','.cns-certificat','prisma:alumne:loaded','personal_save'])
    assert(js.includes(hook));
// Keep this guard on the actual read-only document/movement presentation,
// rather than including unrelated explicitly authorized V12 action panels.
const presentation = js.slice(js.indexOf('function economicHistoryPanel'), js.indexOf('function mountWalletSummary'));
assert(presentation.startsWith('function economicHistoryPanel'));
assert(presentation.includes('result.movements') && presentation.includes("read(invoicesOnly?'enrollment_invoices':'economic_history',{id:id,dni:student})"));
assert(!presentation.includes('invoice_outstanding_total') && !presentation.includes('result.fund_movements'));
assert(!/\bwrite\(|credit_balance|registerPayment|issueInvoice/.test(presentation));
assert(css.includes('.v3-off') && css.includes('.v3-rows[hidden]'));
console.log('Consulta alumne V3: static contracts OK');

const preview = read('public/js/consulta-pagament-v3.js');
const root = {};
new Function('window', preview)(root);
const {cents, euro} = root.PrismaPaymentPreview;
assert.equal(cents('9,9'),990);
assert.equal(cents('0'),0);
for (const invalid of ['-2','1e2','3.345','',null,'1.2.3','1,00 €','<b>']) assert.equal(cents(invalid),null);
assert.match(euro(6000),/60,00/);
assert.equal(root.PrismaPaymentPreview.scenario,undefined,'no independent payment projection');
assert.equal(root.PrismaPaymentPreview.letter,undefined,'no independently generated reminder');
assert(!/ajax|fetch\(|\.html\(|localStorage|claim|reclamat|data_reclamacio/.test(preview));
assert(js.includes('Number.isSafeInteger(r.pending)') && !js.includes('r.price - payload.command.old_paid'));
const economy = read('public/js/alumnes-mostrar-alumne-economica-sif.js');
assert(!/Saldo disponible|enrollment_fund_available|active_credit|IMPORT_DISPONIBLE|appendCredits/.test(economy));
assert(economy.includes('prisma:alumne:invalidated') && economy.includes('requestVersion !== version'));
assert(economy.includes('anchor_enrollment_id') && economy.includes('conjunt de matrícules autoritzat'));
assert(!js.includes('projected_difference_without_fee_cents'), 'no fallback independent course estimate');
assert(js.includes('window.PrismaPaymentPreview.mount'));
assert(payments.includes('WHERE i.ID=? AND i.DNI=? LIMIT 2'));
assert(payments.includes("if ($evidence['review'] === [])"));
assert(page.indexOf('consulta-pagament-v3.js') < page.indexOf('alumnes-mostrar-alumne.js'));
console.log('Consulta alumne V3: payment preview tests OK');

