'use strict';
// UC-014: copy-only clarification of the CURS enrollment identity.
// The legacy POST names and SIF payload stay unchanged until a separate,
// fiscally reviewed declared_payer provenance reconciliation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { sourcePath } = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const canonical = (logical) => fs.readFileSync(sourcePath(path.join(root, logical)), 'utf8');
const direct = (pathName) => fs.readFileSync(path.join(root, pathName), 'utf8');

const course = canonical('web/PagamentCursAutomatic.php');
assert.equal(course, direct('sif/private/checkout-release/PagamentCursAutomatic.php'));
assert.equal((course.match(/Nom i cognoms de l'alumne inscrit/g) || []).length, 2);
assert.equal((course.match(/DNI\/NIE de l'alumne inscrit/g) || []).length, 2);
assert.doesNotMatch(course, /Nom i cognoms del titular de la targeta/);
assert.ok(course.includes("No cal que l'alumne sigui el titular de la targeta."));
assert.ok(course.includes("Les dades de facturació es revisaran al pas següent."));
assert.ok(course.includes("'nom-titular'"), 'legacy field name must stay for PAY compatibility');
assert.ok(course.includes("name='dniInscrit'"), 'academic document UI remains present');
assert.ok(course.includes("'/confirmarFacturacioAuto/'"), 'fiscal step retained');

for (const scriptName of [
  'mostrarPagamentAutomatic.min.js',
  'mostrarConfirmacioInscripcioAutomatic.min.js',
]) {
  const file = canonical('web/js1619773569/' + scriptName);
  const mirror = direct('sif/private/checkout-release/js1619773569/' + scriptName);
  for (const [name, input] of [['WEB',file],['PAY',mirror]]) {
    assert.ok(input.includes("Nom i cognoms de l'alumne inscrit"),
      name + ' error copy must reference student');
    assert.ok(input.includes("DNI/NIE de l'alumne inscrit"),
      name + ' document selector must reference student');
    assert.ok(input.includes("Passaport o document de l'alumne inscrit"),
      name + ' foreign document selector must reference student');
    assert.ok(!input.includes('Nom i cognoms del titular de la targeta'));
    assert.ok(input.includes("$('#dniInscrit').val()"),
      'old academic document browser check must not be removed in a copy PR');
    assert.ok(input.includes('"nom-titular"'),
      'legacy field id must not change in a presentation-only PR');
  }
}

// Retain the channel-specific existing JS revisions and bust each old URL
// cache key so PAY-DEV browsers do not keep stale cardholder labels.
for (const [source, mirror, script] of [
  ['web/public/pagina_pagament_automatic.php',
   'sif/private/checkout-release/pagina_pagament_automatic.php',
   'mostrarPagamentAutomatic.min.js'],
  ['web/public/pagina_confirmacio_inscripcio_automatic.php',
   'sif/private/checkout-release/pagina_confirmacio_inscripcio_automatic.php',
   'mostrarConfirmacioInscripcioAutomatic.min.js'],
]) {
  for (const [host, file] of [['WEB', canonical(source.replace(/^web\//, 'web/'))],
                               ['PAY', direct(mirror)]]) {
    assert.ok(file.includes(script + '?ver='), host + ' JS route must remain wired');
    assert.ok(file.includes('-uc014-student-20261109'),
      host + ' script cache key must change for student-identity copy');
  }
}

const billing = canonical('web/pagina_confirmar_facturacio_automatic.php');
assert.equal(billing, direct('sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php'));
assert.ok(billing.includes("La factura pot anar a nom de l'alumne o d'una altra persona o entitat"),
  'fiscal guidance must explain the recipient without showing academic document details');
assert.ok(!billing.includes('billing-student-document'), 'academic document card must stay removed');
assert.ok(billing.includes("Dades de l'alumne introduïdes en accedir al pagament"));
assert.doesNotMatch(billing, /<dt>Pagador declarat<\/dt>/);
assert.ok(billing.includes("CourseCheckoutPostGuard::authorize"));
assert.ok(billing.includes("name=\"billing_review_nonce\""), 'review session flow unchanged');
assert.ok(billing.includes("name=\"billing_final_action\""), 'final confirmation unchanged');

const service = canonical('web/inc/CourseBillingConfirmation.php');
const policy = direct('sif/src/Service/CourseBillingConfirmationPolicy.php');
assert.ok(service.includes("'source' => 'PAY_CHECKOUT_DECLARED'"));
assert.ok(policy.includes("'declared_payer'") ||
          direct('sif/src/Service/RedsysCoursePaymentIntentService.php').includes("'declared_payer'"),
    'existing SIF provenance is still a separate unresolved concern');

const decision = direct('00-control/01-governanca/DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01.md');
assert.ok(decision.includes('PENDENT DE DECISIÓ'));
assert.ok(direct('00-control/01-governanca/registre-decisions.md').includes(
  'DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01'));

// Field errors must have an actual DOM target in both checkout presentations.
assert.equal(course.split("'nom-titular', 'nom_cognom_titular_erroni'").length - 1, 2,
  'both CURS payment forms must provide the inline student-name error target');

const checkoutCss = direct('web/public/css1619773569/pagamentInscripcio.min.css');
assert.equal(checkoutCss, direct('sif/private/checkout-release/css1619773569/pagamentInscripcio.min.css'),
  'academic document CSS must match WEB and private PAY');
assert.ok(checkoutCss.includes('.form-dades #doc.select>ul{top:100%'),
  'document list must open below the control, not over the student label');
assert.ok(checkoutCss.includes('.form-dades #input_doc .form-group>label.active{position:static'),
  'student document label must stay outside its input on focus');
const confirmCss = direct('web/public/css1619773569/confirmacioInscripcio.min.css');
assert.equal(confirmCss, direct('sif/private/checkout-release/css1619773569/confirmacioInscripcio.min.css'),
  'confirmation CSS must match private PAY');
for (const css of [checkoutCss, confirmCss]) {
  assert.ok(css.includes('.form-dades .prisma-payment-document-row #doc.select{'));
  assert.ok(css.includes('.form-dades .prisma-payment-document-label{'));
  assert.ok(css.includes('.form-dades .prisma-payment-document-row #input_doc .form-group>label.active{'));
}

for (const paymentPagePath of [
  'web/public/pagina_pagament_automatic.php',
  'sif/private/checkout-release/pagina_pagament_automatic.php',
]) {
  const paymentPage = direct(paymentPagePath);
  assert.ok(paymentPage.includes('5.2-uc014-document-row-20261109'),
    'the document CSS must have a new version on both channels');
  assert.ok(paymentPage.includes('-uc014-reload-20261109c'),
    'the academic checkout JS must have a new cache key on both channels');
}

console.log('UC014 student identity copy: label, mirroring, checkout compatibility and semantic debt PASS');
