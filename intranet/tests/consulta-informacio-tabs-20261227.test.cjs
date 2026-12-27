const assert = require('node:assert/strict');
const test = require('node:test');
const read = path => require('node:fs').readFileSync(require('node:path').join(__dirname,'..',path),'utf8');
const js = read('public/js/alumnes-mostrar-alumne.js');
const php = read('app/IntranetEnrollmentAcademicReader.php');
test('Enrollment discount lives only in the registration tab',()=>{
    assert.ok(js.includes("registration.append(discount)"));
    assert.ok(js.includes("discount.toggleClass('v3-off', index !== 2)"));
    assert.ok(js.includes("PrismaDiscountSummary.mountContext(enrollmentContext[0], id, current)"));
    assert.ok(js.includes("#prisma-academic-enrollment .info-discount"));
});
test('Delayed Moodle links check enrollment status and withdrawal too',()=>{
    assert.ok(php.includes("'MOODLE_USERNAME','INSCRIT','DATA_BAIXA'"));
    assert.ok(php.includes('AS MOODLE_USERNAME,`INSC CURS` AS INSCRIT,DATA_BAIXA FROM'));
    assert.ok(php.includes('campusFingerprint($fresh[0])'));
});
test('Both edit tabs keep one editor and payment has independent owner access',()=>{
    assert.ok(js.includes("['Curs', 'Dades personals', 'Inscripció', 'Pagament']"));
    assert.ok(js.includes("index !== 1 && index !== 2"));
    assert.ok(js.includes("moneyView(body, nav, payment, initial === 'money')"));
    assert.ok(js.includes("Edita les dades d’inscripció"));
});
