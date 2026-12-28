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

test('Stale Moodle identity requires rereading WEB instead of repeating an obsolete fingerprint',()=>{
    const failure=js.slice(js.indexOf('if (_ && _.status === 409)',js.indexOf('function loadCampus()')));
    assert.match(failure.slice(0,480),/offerReload\(campus, undefined, 'Actualitza la matrícula'\);\s+return;/);
    assert.ok(js.includes('!current() || !region[0].isConnected || mutationBusy()'));
});
test('Payment retry only for partial reads, with no economic command',()=>{
    assert.ok(js.includes("paymentContext.is('#prisma-academic-payment-pending')"));
    assert.ok(js.includes("offerReload(paymentContext, 'payment'"));
    const reload=js.slice(js.indexOf('function offerReload('),js.indexOf('var campus=$body.find'));
    assert.match(reload,/openAcademicDetail\(id, false, tab\)/);
    assert.doesNotMatch(reload,/write\(/);
});
test('Scope resume to the selected enrollment, independent of nested tab bars',()=>{
    assert.ok(js.includes("context.section.attr('data-info-tab') === '2'"));
    assert.ok(js.includes("buttons[next].attr('aria-pressed') === 'true'"));
});

test('The payment owner fallback keeps its ID and receives the same scoped read retry',()=>{
    assert.ok(php.includes('$paymentHtml===IntranetEnrollmentPaymentReader::unavailable()'));
    assert.ok(php.includes('id="prisma-academic-payment" data-info-payment-unavailable="1"'));
    assert.ok(js.includes("paymentContext.attr('data-info-payment-unavailable') === '1'"));
    assert.equal(js.split("offerReload(paymentContext, 'payment'").length,2);
});
test('Duplicate Moodle courses and users are distinct from absent records',()=>{
    assert.ok(php.includes("if (count($courses)>1) return ['status'=>'ambiguous']"));
    assert.ok(php.includes("if (count($users)>1) $result['user_ambiguous']=true"));
    assert.ok(php.includes('Hi ha més d’un curs') && php.includes('Hi ha més d’un usuari'));
});

test('Only complete Moodle fragments replace the course links',()=>{
    const start=js.indexOf('function validCampusResponse(');
    const valid=require('node:vm').runInNewContext('('+js.slice(start,js.indexOf('req.done(',start)).trim()+')');
    const opening='<div data-info-campus-links="1"';
    const end='<!--info-campus-end-->';
    assert.ok(php.includes(opening) && php.includes(end));
    for (const value of [null,undefined,'','<html>Login</html>',opening+'>',end])
        assert.equal(valid(value),false);
    assert.equal(valid(' '+opening+'></div>'+end+' '),true);
    assert.match(js,/if \(!validCampusResponse\(links\)\) \{\s*campusFailure\(\);\s*return;\s*\}\s*campus\.html\(links\)/);
});

test('Enrollment identity actions stay in the personal group and tab changes preserve the edit icon',()=>{
    assert.ok(js.includes(`var identityGroup = enrollment.find('.v12-field-group[data-tab="1"]').first()`));
    assert.ok(js.includes('appendTo(identityGroup)'));
    assert.ok(js.includes("section.find('.info-identity-actions').first()"));
    assert.ok(js.includes("if (scope === 'enrollment') section.find('.info-identity-actions button').hide()"));
    assert.ok(js.includes("editLabel.text(index === 2 ? 'Edita les dades d’inscripció'"));
    assert.ok(!js.includes("enrollment.find('.prisma-edit-enrollment').text("));
});

test('The full academic response must end with the selected enrollment marker',()=>{
    const start=js.indexOf('function validEnrollmentResponse(');
    const valid=require('node:vm').runInNewContext('('+js.slice(start,js.indexOf('        if (noteMutationInFlight',start)).trim()+')');
    const marker='<!--info-enrollment-17-end-->';
    assert.equal(valid('<section>Complete</section>'+marker,17),true);
    for(const html of [null,'','<html>Login</html>','<section>Partial', '<section>Other</section><!--info-enrollment-18-end-->',marker+'trailing'])
        assert.equal(valid(html,17),false);
    assert.match(js,/if \(!kindOnly && !cancellationOnly && !validEnrollmentResponse\(html,id\)\) \{\s*showReadFailure\(/);
    const endpoint=read('app/ajax/alumnes/consulta.php');
    const branch=endpoint.slice(endpoint.indexOf("if ($action === 'enrollment_academic')"),endpoint.indexOf("if ($action === 'notes')",endpoint.indexOf("if ($action === 'enrollment_academic')")));
    assert.match(branch,/echo \$html \. '<!--info-enrollment-' \. \$id \. '-end-->'/);
});
test('Academic read is bounded and independent Moodle reads do not block WEB details',()=>{
    assert.match(js,/timeout: background \? 18000 : \([^\n]*'enrollment_academic'\]\.includes\(action\) \? 25000 : 0/);
    assert.match(js,/read\('enrollment_campus',\{id:id,dni:dni,fingerprint:campus.attr\('data-campus-fingerprint'\)\},true\)/);
    assert.match(js,/global: !background/);
});

test('The reference layout keeps the exact selected enrollment identity and Web status in the header',()=>{
    const context=js.slice(js.indexOf('function decorateInfoContext('),js.indexOf('function arrangeInfoPayment('));
    for (const id of ['nom','cognoms','codi_curs','inscrit']) assert.ok(context.includes('#prisma-academic-field-'+id));
    assert.ok(php.includes("'CODI CURS'=>'codi_curs'") && php.includes("'INSCRIPCIÓ'=>'inscrit'"));
    assert.match(context,/\$\('#prisma-academic-context'\)\.text\(context\)/);
    assert.ok(context.includes('Matrícula seleccionada'));
    assert.doesNotMatch(context,/\.html\(|\bread\(|\bwrite\(/);
});
test('Curs and Pagament reuse existing authorized controls, not mock commands',()=>{
    const campus=php.slice(php.indexOf('private static function renderCampus'),php.indexOf('private static function renderCourseLink'));
    assert.ok(campus.includes('info-course-access-list') && campus.includes('self::renderMoodleLinks($campus)') && campus.includes('self::renderCourseLink($edition)'));
    const layout=js.slice(js.indexOf('function arrangeInfoPayment('),js.indexOf('function academicTabs('));
    assert.ok(layout.includes("amountGroup.find('.field-wrap').length === 2"));
    assert.ok(layout.includes("payment.children('.prisma-edit-payment')") && layout.includes("append(entries,links)"));
    assert.doesNotMatch(layout,/append\(topActions\)|append\(.*v3-wallet/);
    assert.doesNotMatch(layout,/\.clone\(|\.remove\(|\bread\(|\bwrite\(|\.attr\('href'/);
    assert.match(js,/mountReminder\(payment\);\s*arrangeInfoPayment\(payment\);/);
});
test('Only the information tabs receive the V3 design: company colors, four-column groups and responsive actions',()=>{
    const css=read('public/css/alumnes-mostrar-alumne.css');
    const info=css.slice(css.indexOf('/* Consulta informació · only this enrollment modal */'),css.indexOf('/* Verified WEB membership'));
    assert.match(info,/\.info-enrollment-tabs button\[aria-pressed=true\]\{background:#e5effc;color:#486aa9;box-shadow:inset 0 -3px #486aa9\}/);
    assert.match(info,/\.info-enrollment-tabs button\{color:#486aa9;background:#f0f8ff/);
    assert.ok(info.includes('grid-template-columns:repeat(4,minmax(0,1fr))'));
    assert.ok(info.includes('grid-template-columns:repeat(2,minmax(0,1fr))') && info.includes('@media(max-width:420px)'));
    assert.ok(info.includes('.info-payment .info-payment-amount-source {display:none!important}') && info.includes('.info-payment > .v3-wallet'));
    assert.ok(info.includes('.info-course-access-list') && info.includes('border-top:1px solid #dbe5e9'));
});

test('Modificar preu reuses only the existing PAY terms editor and keeps the wallet entry direct',()=>{
    const layout=js.slice(js.indexOf('function arrangeInfoPayment('),js.indexOf('function academicTabs('));
    assert.match(layout,/termsAvailable = canEdit && edit.length === 1/);
    assert.ok(layout.includes('[data-terms="1"]') && layout.includes("startPersonalEdit('payment', true)"));
    assert.ok(js.includes("if (focusTerms) context.section.find('.v3-proposal details').first().find('input').first().trigger('focus')"));
    assert.match(js,/payment.children\('\.titol-apartat'\)\.after\(opener\)/);
    assert.doesNotMatch(layout,/\.clone\(|\bread\(|\bwrite\(/);
});
