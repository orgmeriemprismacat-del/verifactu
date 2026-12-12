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
assert(page.includes('alumnes-mostrar-alumne.css?ver=3.0-2006'));
for (const name of ['consulta-pagament-v3.js', 'alumnes-mostrar-alumne.js'])
    assert(page.includes(name + '?ver=3.4-2006'));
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

const preview = read('public/js/consulta-pagament-v3.js');
const root = {};
new Function('window', preview)(root);
const {cents, scenario, letter} = root.PrismaPaymentPreview;
assert.equal(cents('9,9'),990);
assert.equal(cents('0'),0);
for (const invalid of ['-2','1e2','3.345','',null,'1.2.3','1,00 €','<b>']) assert.equal(cents(invalid),null);
assert.deepEqual(scenario('80','90','90'),{difference:-1000,above:0});
assert.deepEqual(scenario('90','90','90'),{difference:0,above:0});
assert.deepEqual(scenario('95,01','30','90'),{difference:6501,above:501});
assert.equal(scenario('100','0','').above,null);
assert.equal(scenario('100','','90'),null);
assert.equal(letter('Curs','',true,6000),'');
assert.equal(letter('Curs','Acord',true,-1000),'');
assert.match(letter('Curs','Acord',true,6000),/60,00 €/);
assert(!letter('Curs','Acord',false,6000).includes('60,00'));
assert(!/ajax|fetch\(|\.html\(|localStorage|claim|reclamat|data_reclamacio/.test(preview));
assert(js.includes('window.PrismaPaymentPreview.mount'));
assert(payments.includes('WHERE i.ID=? AND i.DNI=? LIMIT 2'));
assert(payments.includes("if ($evidence['review'] === [])"));
assert(page.indexOf('consulta-pagament-v3.js') < page.indexOf('alumnes-mostrar-alumne.js'));
console.log('Consulta alumne V3: payment preview tests OK');
