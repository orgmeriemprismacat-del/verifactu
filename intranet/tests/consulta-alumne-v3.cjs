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
for (const name of ['alumnes-mostrar-alumne.css', 'alumnes-mostrar-alumne.js'])
    assert(page.includes(name + '?ver=3.0-2006'));
for (const id of ['prisma-academic-course','prisma-academic-enrollment','DATA INSC','GENERAT','CERTIFICAT'])
    assert(academic.includes(id) && (id === 'CERTIFICAT' || js.includes(id)));
for (const key of ['A_PAGAR','PAGAMENT','FRACCIONAT'])
    assert(payments.includes(key) && js.includes(key.toLowerCase()));
for (const hook of ['#mostra-cerca-avancada','#eliminar-filtres','#mostra-tots-registres','.prisma-enrollment-kind','.cns-factura','.cns-certificat','prisma:alumne:loaded','personal_save'])
    assert(js.includes(hook));
const presentation = js.slice(js.indexOf('function decorateStudent'), js.indexOf('function enableVisibleEditors'));
assert(presentation.includes('result.fund_movements'));
assert(!/\bwrite\(|credit_balance|registerPayment|issueInvoice/.test(presentation));
assert(css.includes('.v3-off') && css.includes('.v3-rows[hidden]'));
console.log('Consulta alumne V3: static contracts OK');
