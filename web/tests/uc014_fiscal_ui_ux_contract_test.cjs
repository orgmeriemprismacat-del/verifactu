'use strict';
// UI-only regression contract for the 11-field review reported on PAY-DEV.
// These checks do not replace PHP, real browser, hosting or Redsys tests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = (p) => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const raw = (p) => fs.readFileSync(path.join(root, p), 'utf8');

const page = read('web/pagina_confirmar_facturacio_automatic.php');
const shell = read('web/js1619773569/pay-billing-confirmation-shell.js');
const payment = read('web/PagamentCursAutomatic.php');
const pageMirror = raw('sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php');
const scriptMirror = raw('sif/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js');
const courseMirror = raw('sif/private/checkout-release/PagamentCursAutomatic.php');
assert.equal(page, pageMirror, 'new fiscal UX must reach tracked PAY checkout-release');
assert.equal(shell, scriptMirror, 'new fiscal UX script must reach tracked PAY checkout-release');
assert.equal(payment, courseMirror, 'new student name constraints must reach tracked PAY checkout-release');

// The canonical shared header/footer fragments remain the sole sources of chrome.
for (const ajax of ['/ajax/mostrar_header_2.php', '/ajax/mostrar_footer_2.php']) {
  assert.ok(shell.includes(ajax), 'must reuse PrisMa shared fragment ' + ajax);
}
assert.ok(shell.includes("credentials: 'omit'"), 'fragments cannot send fiscal cookies');
assert.ok(shell.includes("fragment.querySelectorAll(blocked)"), 'header/footer remain sanitized');

// The icon font CSS refers to these exact two CDNs. Only font-src is allowed
// to load them; no new script/connect/form destinations are authorised.
for (const csp of [
  page,
  raw('sif/public/.htaccess'),
  raw('sif/src/Http/PayBrowserPrivacy.php'),
]) {
  for (const host of ['https://cdnjs.cloudflare.com', 'https://use.fontawesome.com']) {
    assert.ok(csp.includes(host), 'Font Awesome icon font host missing from CSP: ' + host);
  }
}
assert.ok(page.includes("script-src 'self'") && page.includes("connect-src 'self'")
  && page.includes("form-action 'self'"), 'the sensitive fiscal page must keep strict destinations');

// No fake "safe purchase" kicker, no misleading navigation link.
assert.ok(!page.includes('PrisMa · Compra segura'));
assert.ok(page.includes("Dades de l'alumne</li>"));
assert.ok(page.includes('id="billing-back-to-previous"'));
assert.ok(shell.includes('window.history.back()'));
assert.match(page, /\.billing-card h1\{color:var\(--text-dark-gray/);
assert.match(page, /\.billing-intro\{margin:15px 0 0/);
assert.ok(page.includes('.billing-actions .boto-blau') && page.includes('white-space:nowrap'));
assert.ok(!page.includes('.billing-actions button:hover,.billing-actions button:focus-visible'),
  'shared PrisMa button hover should not be overridden');

// Default is a text summary (not a disabled-looking form). The blue edit button
// belongs in the summary title row, while the actual form opens only on edit/invalid.
const summary = page.indexOf('id="billing-initial-summary"');
const summaryHeader = page.indexOf('class="billing-initial-summary-header"', summary);
const toggle = page.indexOf('id="billing-edit-toggle"');
const summaryList = page.indexOf('<dl class="billing-review-grid">', summary);
const summaryEnd = page.indexOf('</section>', summary);
const editable = page.indexOf('id="billing-editable-fields"');
const advisory = page.indexOf('id="billing-fiscal-advisory-heading"');
const reviewButton = page.indexOf('billing-continue-button" type="submit">');
assert.ok(summary > 0 && summary < summaryHeader && summaryHeader < toggle
  && toggle < summaryList && summaryList < summaryEnd && summaryEnd < editable
  && editable < advisory && advisory < reviewButton,
  'PrisMa edit button must sit beside the title, inside the fiscal summary');
assert.match(page, /id="billing-edit-toggle" class="boto-blau billing-icon-button billing-edit-primary"/);
assert.equal((page.match(/id="billing-edit-toggle"/g) || []).length, 1);
assert.ok(page.includes('.billing-initial-summary .billing-edit-primary{width:100%;min-height:44px'),
  'on a phone the blue edit button must fit below the title and retain a 44px touch target');
assert.ok(page.includes('.billing-initial-summary{margin:0;padding:0;border:0;background:transparent;border-radius:0}'),
  'fiscal summary must not add a second grey border or grey fill inside the checkout card');
assert.ok(page.includes('.billing-initial-summary .billing-edit-primary{display:inline-flex')
  && page.includes('min-height:40px;max-width:100%;width:auto;margin:0;padding:8px 12px;')
  && page.includes('font-size:.86rem'), 'desktop edit action must be visually compact');
assert.ok(page.includes('.billing-initial-summary .billing-edit-primary svg{width:16px;height:16px}'),
  'compact button icon stays proportionate to its text');
assert.ok(shell.includes('summary.hidden = false') && shell.includes('fields.hidden = true')
  && shell.includes("toggle.addEventListener('click'"), 'read-only summary must be progressive enhancement');
assert.ok(shell.includes('fields.hidden = false') && shell.includes("editForm.addEventListener('invalid'"),
  'invalid fields must reveal the editor before the browser tries to focus');
assert.ok(!page.includes('<dt>Pagador declarat</dt>'));
assert.ok(page.includes('Dades de la matrícula') && page.includes('Destinatari de la factura')
  && page.includes('Dades del pagament'), 'review keeps student, fiscal and payment identities distinct');
// The academic document card is redundant at the fiscal step; format checks still run server-side.
assert.ok(!page.includes('billing-student-document'), 'academic document card and unused CSS must be removed');
assert.ok(!page.includes('billing-student-context'), 'old academic/payment context must be removed');
assert.ok(!page.includes('Hem comprovat el format del document, però no la seva autenticitat.'));
assert.ok(page.includes('Uc087StudentDocument::fromRequest(['), 'UC-087 academic validation remains active');
assert.equal((page.match(/class="billing-fiscal-recipient-note"/g) || []).length, 2,
  'one short fiscal recipient guidance must be present for both enhanced and no-JS views');
assert.ok(page.includes("La factura pot anar a nom de l'alumne o d'una altra persona o entitat"));

assert.ok(page.includes('id="billing-document-details"'), 'foreign identification details are only additional fiscal fields');
assert.ok(page.includes('FiscalRecipientIdentification::fieldsHtml($billing)'));
assert.ok(page.includes("billing_client_error") || page.includes('id="billing-client-error"'),
  'client errors must have an accessible place');

// One-character academic name is blocked before checkout and native fallback.
assert.equal((payment.match(/minlength='2'/g) || []).length, 2, 'both CURS presentations must require two chars');
for (const jsPath of [
  'web/js1619773569/mostrarPagamentAutomatic.min.js',
  'web/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js',
]) {
  const js = read(jsPath);
  const mirror = raw('sif/private/checkout-release/js1619773569/' + path.basename(jsPath));
  assert.ok(js.includes('Array.from(String(valor ||'), 'missing academic name length preflight');
  assert.ok(js.includes("Escriu almenys 2 caràcters del nom de l'alumne inscrit"));
  assert.ok(mirror.includes("Escriu almenys 2 caràcters del nom de l'alumne inscrit"));
}
for (const checkout of [
  'web/public/pagina_pagament_automatic.php',
  'sif/private/checkout-release/pagina_pagament_automatic.php',
  'web/public/pagina_confirmacio_inscripcio_automatic.php',
  'sif/private/checkout-release/pagina_confirmacio_inscripcio_automatic.php',
]) assert.ok(raw(checkout).includes('-ux-validation-20261109'),
  'course scripts must be cache-busted after native validation changes');

// Incomplete prefilled address/province must be explained before a POST 422.
assert.ok(page.includes('billingPrefillWarnings'));
assert.ok(page.includes("L'adreça fiscal") || page.includes("l'adreça fiscal"));
assert.ok(page.includes('Cal completar la província del domicili fiscal'));
assert.ok(shell.includes("message: 'Cal completar la província del domicili fiscal.'"));
assert.ok(page.includes('id="billing-summary-province"'));
assert.ok(page.includes('data-billing-province-warning'));
assert.ok(page.includes('id="billing-province-hint"'));
assert.ok(shell.includes('suggestProvinceFromPostalCode'));
assert.ok(shell.includes("'17':'Girona'"));
assert.ok(page.includes('-postal-20261109'), 'the fiscal UX must refresh the browser cache');
assert.ok(shell.includes("get('bill-address')") || shell.includes("'bill-address':"));
assert.ok(page.includes('data-billing-error-field=') && shell.includes('data-billing-error-field'),
  'server-side 422 must focus only the invalid fiscal field, not echo personal data');

// Mandatory pre-intent barriers are unchanged.
assert.ok(page.includes('CourseCheckoutPostGuard::authorize'));
assert.ok(page.includes('CourseBillingConfirmation::review('));
assert.ok(page.includes('name="billing_review_nonce"'));
assert.ok(page.includes('name="billing_final_action" value="confirm"'));
assert.equal((page.match(/<form\b/g) || []).length, 2);
assert.ok(!/checkout_token|billing_csrf|billing_confirmation_nonce|localStorage|sessionStorage/.test(shell),
  'UI JavaScript must not handle fiscal credentials');
console.log('UC014 fiscal UI: 11 issues, CSP, validation and PAY mirror invariants PASS');
