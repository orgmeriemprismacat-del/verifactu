'use strict';
// UC-014 buyer-facing regression. Static source checks only.
// Real PHP/HTTP/browser/Redsys approval requires separate DEV evidence.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = (p) => fs.readFileSync(path.join(root, p), 'utf8');

const course = read('web/app/PagamentCursAutomatic.php');
const courseMirror = read('sif/private/checkout-release/PagamentCursAutomatic.php');
const courseTemplate = read('web/app/templates/vistes/paginaPagaments/curs.php');
const courseTemplateMirror = read('sif/private/checkout-release/templates/vistes/paginaPagaments/curs.php');
const giftTemplate = read('web/app/templates/vistes/paginaPagaments/regal.php');
assert.equal(course, courseMirror, 'course PAY runtime differs from canonical source');
assert.equal(courseTemplate, courseTemplateMirror, 'normal course label must reach PAY');
assert.match(courseTemplate, />Curs: <span class='dada titol'>/);
assert.doesNotMatch(courseTemplate, /Curs regal:/);
assert.match(giftTemplate, /Curs regal:/, 'gift page must keep its proper label');
assert.equal((course.match(/prisma-course-student-document/g)||[]).length, 2);
assert.equal((course.match(/prisma-student-doc-type-label/g)||[]).length, 2);
assert.equal((course.match(/minlength='2'/g)||[]).length, 2);

for (const script of ['mostrarPagamentAutomatic.min.js','mostrarConfirmacioInscripcioAutomatic.min.js']) {
    const js = read('web/public/js1619773569/' + script);
    const payJs = read('sif/private/checkout-release/js1619773569/' + script);
    for(const [name,c] of [['WEB',js],['PAY',payJs]]) {
        assert.match(c, /\.on\('input', '#nom-titular'/, name + ' must validate during typing');
        assert.match(c, /Array\.from\(String\(valor \|\| ''\)\.trim\(\)\)\.length < 2/);
        assert.ok(c.includes('prisma-student-doc-value-label'));
        assert.ok(c.includes("$('#dniInscrit').val()"), 'academic document validation preserved');
    }
}
for (const [canonical,mirror] of [
    ['web/public/pagina_pagament_automatic.php',
     'sif/private/checkout-release/pagina_pagament_automatic.php'],
    ['web/public/pagina_confirmacio_inscripcio_automatic.php',
     'sif/private/checkout-release/pagina_confirmacio_inscripcio_automatic.php'],
]) {
    for(const file of [canonical,mirror]) {
        const c = read(file);
        assert.ok(c.includes('.prisma-course-student-document #doc'),
          'course-specific selector CSS missing: ' + file);
        assert.ok(c.includes('prisma-student-doc-value-label'),
          'document label overlap CSS missing: ' + file);
        assert.ok(c.includes('-uc014-doc-20261109'), 'JS cache must be refreshed');
    }
}

const page = read('web/public/pagina_confirmar_facturacio_automatic.php');
const mirror = read('sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php');
assert.equal(page, mirror, 'fiscal page and PAY mirror differ');
for (const required of [
    'billing-academic-reference', 'Format comprovat automàticament.',
    'id="billing-initial-summary"', 'id="billing-editable-fields"',
    'billing-review-section', 'billing-actions--center',
    'Continuar amb el pagament', 'billing-button-icon',
    'class="boto-blau billing-action-modify"', 'billing-fiscal-advisory',
    'id="billing-final-submit"', 'billing_review_nonce', 'billing_final_action',
    "CourseBillingConfirmation::review(", "CourseCheckoutPostGuard::authorize('POST'"
]) assert.ok(page.includes(required),'Missing fiscal/UI contract '+required);
assert.ok(page.includes("$billingError === null ? ' hidden' : ''"),
    'non-editing users must not be able to focus fiscal inputs');
assert.ok(page.includes('<noscript><style>'),
    'accessible native form must remain available without JavaScript');
for (const removed of [
    'Aquesta confirmació no efectua cap cobrament.',
    'Que una escola faci el pagament no determina, per si sol',
    'La revisió no emet cap factura ni registra cap cobrament.',
    "Dades de l'alumne introduïdes en accedir al pagament"
]) assert.ok(!page.includes(removed),'Technical/redundant buyer copy remains: '+removed);
assert.equal((page.match(/<form\b/g)||[]).length,2,
    'review and confirmation must remain separate native POST forms');
for(const heading of ['Dades de la matrícula','Destinatari de la factura','Dades del pagament']) {
    assert.ok(page.includes(heading),'Missing separated review section '+heading);
}
assert.ok(page.includes('boto-blau billing-continue'), 'centring must not replace PrisMa button');

const loader = read('sif/config/load-runtime-secrets.php');
const payment = read('web/public/pagina_efectuar_pagament_automatic.php');
const paymentMirror = read('sif/private/checkout-release/pagina_efectuar_pagament_automatic.php');
assert.equal(payment,paymentMirror,'TPV guard mirror differs');
for (const key of [
    'REDSYS_GATEWAY_URL','REDSYS_TERMINAL','REDSYS_MERCHANT_CODE','REDSYS_MERCHANT_KEY'
]) {
    assert.ok(loader.includes("'" + key + "' => true"),'Only explicit Redsys keys are allowed: '+key);
}
assert.ok(loader.includes("preg_match('/^SIF_[A-Z0-9_]+$/D'"));
assert.ok(loader.includes("isset($checkoutRedsysKeys[$name])"));
assert.ok(loader.includes("trim($processValue) !== ''"), 'process-level credentials must retain precedence');
assert.ok(payment.includes("El TPV de pagament no està configurat."),'must remain fail closed');
assert.ok(payment.includes("UC014_TPV_RUNTIME_MISSING"),'safe runtime readiness evidence missing');
assert.ok(payment.includes('http_response_code(503);'),'no missing key can authorize a payment');
assert.ok(payment.includes('X-Prisma-Pay-Revision: uc014-redsys-runtime-20261109'));
assert.ok(!page.includes('$_POST[\'REDSYS_MERCHANT_KEY\']'));
console.log('UC014 buyer corrections: course label, form layout, readable billing, Redsys private loader PASS');
