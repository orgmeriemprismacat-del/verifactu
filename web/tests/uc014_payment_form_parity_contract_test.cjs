'use strict';
// CURS UX regression: no DB, browser or payment calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const web = p => fs.readFileSync(sourcePath(path.join(root, 'web', p)), 'utf8');
const raw = p => fs.readFileSync(path.join(root, p), 'utf8');

for (const relative of [
  'templates/vistes/paginaPagaments/html/inputDNI.php',
  'templates/dades/pagaments/textManeresPagarVersioWebTargeta.php',
]) {
  assert.equal(web(relative), raw('sif/private/checkout-release/' + relative),
    'WEB/PAY checkout template parity: ' + relative);
}
const doc = web('templates/vistes/paginaPagaments/html/inputDNI.php');
assert.ok(doc.includes("prisma-payment-document-label'>Tipus de document"));
assert.ok(doc.includes('prisma-payment-document-row'));
assert.ok(doc.includes("id='doc'") && doc.includes("id='input_doc'"));
assert.ok(doc.includes("style='margin-top:0!important'"),
  'academic document selector must not inherit a 25px offset from older styles');

const payment = web('templates/dades/pagaments/textManeresPagarVersioWebTargeta.php');
assert.ok(payment.includes("id='frac' name='frac' value='0'"));
assert.ok(payment.includes("id='frac' name='frac' value='1'"));
assert.ok(payment.includes('$vistaImportAPagar = "[INPUT_FRACC]"'),
  'fraccionat remains editable only in its configured branch');
assert.ok(payment.includes("<input type='hidden' id='importPagare' name='importPagare' value='[PAY_FALTA]'"),
  'ordinary course amount remains a hidden POST field while the value is shown as explanatory text');
assert.ok(payment.includes('$vistaImportAPagar = $textImportAPagar;'),
  'the ordinary course amount must remain visible as plain text, not as an input');
assert.doesNotMatch(payment, /readonly aria-readonly='true'/,
  'do not present a non-editable amount as a form field');
assert.equal((payment.match(/id='importPagare'/g) || []).length, 1);
assert.ok(payment.includes('".$vistaImportAPagar."'),
  'the selected amount block is rendered in both modes');

for (const file of ['pagamentInscripcio.min.css','confirmacioInscripcio.min.css']) {
  const css = raw('web/public/css1619773569/' + file);
  assert.equal(css, raw('sif/private/checkout-release/css1619773569/' + file));
  assert.ok(css.includes('.form-dades .prisma-payment-document-label{'));
  assert.ok(css.includes('.form-dades .prisma-payment-document-row #doc.select{'));
  assert.ok(css.includes('height:44px;min-height:44px;margin-top:0!important'));
  assert.ok(css.includes('.form-dades .prisma-payment-document-row #input_doc .form-group>label.active{'));
}
for (const [page,css] of [
  ['pagina_pagament_automatic.php','pagamentInscripcio.min.css'],
  ['pagina_confirmacio_inscripcio_automatic.php','confirmacioInscripcio.min.css']
]) {
  for (const prefix of ['web/public/','sif/private/checkout-release/']) {
    const entry = raw(prefix + page);
    assert.ok(entry.includes(css + '?ver='));
    assert.ok(entry.includes('uc014-form-parity-20261109'),
      prefix + page + ' must bust old CSS and JS caches');
  }
}
const course = web('PagamentCursAutomatic.php');
assert.equal(course, raw('sif/private/checkout-release/PagamentCursAutomatic.php'));
assert.ok(course.includes('$this->obtenirFraccionat()'));
assert.ok(course.includes('CourseCheckoutToken::issue('));

/* PAY /pagament/G/... uses distinct assets from /confirmacio/HASH.
 * Validate the static SVG selector, labels and keyboard behavior without HTTP. */
const paymentJs = raw('web/public/js1619773569/mostrarPagamentAutomatic.min.js');
assert.equal(paymentJs, raw('sif/private/checkout-release/js1619773569/mostrarPagamentAutomatic.min.js'),
  'course payment JS source WEB/PAY mirror must match');
assert.ok(paymentJs.includes('aria-expanded') && paymentJs.includes('aria-selected'));
assert.ok(paymentJs.includes('.on("keydown", "li"'), 'selector accessible via keyboard');
assert.ok(paymentJs.includes("for='dni' class='prisma-payment-document-label'"),
  'academic ID field must display a fixed label as on confirmation');
assert.ok(!paymentJs.includes('triangle.removeClass("fa-angle-up")'),
  'do not toggle removed Font Awesome <i> classes');
const paymentCss = raw('web/public/css1619773569/pagamentInscripcio.min.css');
assert.ok(paymentCss.includes('#doc.select>svg'), 'Font Awesome svg arrow has visible CSS');
assert.ok(paymentCss.includes("#doc.select[aria-expanded='true']>svg"),
  'SVG arrow responds to expanded state');
assert.ok(paymentCss.includes('#doc.select:focus-visible'), 'keyboard focus visible');
const paymentPage = raw('web/public/pagina_pagament_automatic.php');
assert.equal(paymentPage, raw('sif/private/checkout-release/pagina_pagament_automatic.php'));
assert.ok(paymentPage.includes('pagamentInscripcio.min.css?ver=5.2-uc014-document-row-20261109-uc014-form-parity-20261109-uc014-form-svg-20261110'));
assert.ok(paymentPage.includes('uc014-path-hash-selector-20261109-uc014-form-svg-20261110'));
assert.ok(paymentPage.includes('footer.min.css?ver=6.2-uc014-svg'));
console.log('UC014 payment form parity: templates, styles, cache, fraction guards PASS (static only)');