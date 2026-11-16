'use strict';
// Presentation-only contract: PAY reuses the canonical PrisMa header/footer,
// and never changes UC-014 POST/CSRF/nonce/SIF authority or drops PAY privacy.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { sourcePath } = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = (relative) => fs.readFileSync(sourcePath(path.join(root, relative)), 'utf8');
const raw = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');

const page = read('web/pagina_confirmar_facturacio_automatic.php');
const sharedStyles = read('web/inc/PrismaBillingSharedStyles.php');
const script = read('web/js1619773569/pay-billing-confirmation-shell.js');
const routes = raw('sif/config/pay-web-routes.php');
const manifest = JSON.parse(raw('sif/config/pay-domain-deployment.json'));
const deps = JSON.parse(raw('sif/config/pay-web-dependencies.json'));

assert.equal(page, raw('sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php'),
    'the committed PAY fiscal mirror must match the canonical WEB source');
assert.equal(script, raw('sif/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js'),
    'the committed PAY shell mirror must match the canonical WEB source');

for (const marker of [
    'id="prisma-checkout-header"', 'id="prisma-checkout-footer"',
    'class="prisma-container container billing-page"',
    'class="billing-fields"', 'class="billing-card"',
    'Confirma les dades de facturació',
    'CSS1619773569', // checked case-insensitively below
]) {
    if (marker === 'CSS1619773569') assert.ok(page.includes('/css1619773569/'));
    else assert.ok(page.includes(marker), 'missing PrisMa presentation component ' + marker);
}

for (const source of [
    'estructura.min.css', 'header.min.css', 'header_wind.min.css',
    'header_mbl.min.css', 'footer.min.css', 'font-awesome-prisma.min.css',
]) assert.ok(page.includes(source), 'page must share PrisMa style source ' + source);

assert.ok(page.includes("script-src 'self'") && !page.includes("script-src 'self' 'unsafe-inline'"),
    'fiscal page may execute only PAY-hosted external scripts');
assert.ok(page.includes("connect-src 'self'") && page.includes("form-action 'self'"),
    'PAY fiscal page must keep form and fragment requests on its own origin');
assert.ok(page.includes("header('Referrer-Policy: no-referrer');"),
    'the privacy policy that produces Origin:null remains intact');
assert.match(page, /CourseBillingConfirmation::isPrivacyNullOriginSameOriginNavigation/);

for (const unchanged of [
    'CourseCheckoutPostGuard::authorize',
    'CourseBillingConfirmation::begin',
    'CourseBillingConfirmation::confirm',
    'Uc019DeniedOfferConsentPolicy::identity',
    'FiscalRecipientIdentification::fieldsHtml($billing)',
    'name="idPag"', 'name="checkout_token"', 'name="importPagare"',
    'name="billing_csrf"', 'name="billing_action"',
    'name="billing_review_nonce"', 'name="billing_final_action"', 'name="uc019_accept_offer"',
    'name="billing_name"', 'name="billing_nif"', 'name="billing_address"',
    'name="billing_cp"', 'name="billing_city"', 'name="billing_province"',
    'name="billing_country"', 'name="billing_email"',
    "PrismaPayUrls::url('/efectPagAuto/')",
    "PrismaPayUrls::url('/confirmarFacturacioAuto/')",
]) assert.ok(page.includes(unchanged), 'fiscal contract changed or missing: ' + unchanged);
assert.equal((page.match(/<form\b/g) || []).length, 2, 'the two intended POST forms must remain');

assert.ok(routes.includes("'pay-billing-confirmation-shell.js'"));
assert.ok(manifest.webFiles.includes('js1619773569/pay-billing-confirmation-shell.js'));
assert.ok(deps.includes('js1619773569/pay-billing-confirmation-shell.js'));
assert.ok(page.includes('src="/js1619773569/pay-billing-confirmation-shell.js?ver='));

for (const url of ['/ajax/mostrar_header_2.php', '/ajax/mostrar_footer_2.php']) {
    assert.ok(script.includes("loadFragment('" + url + "'"), 'use only canonical PAY AJAX GETs: ' + url);
}
for (const security of [
    "method: 'GET'", "mode: 'same-origin'", "credentials: 'omit'",
    "redirect: 'error'", "node.removeAttribute(attribute.name)",
    "fragment.querySelectorAll(blocked)", ".form-footer", "#modalLoginForm",
    "header.replaceChildren", "footer.replaceChildren"
]) assert.ok(script.includes(security), 'fragment safety or rendering missing: ' + security);
assert.doesNotMatch(script, /method:\s*['"]POST['"]/,
    'the chrome script must never submit billing or other data');
assert.doesNotMatch(script, /checkout_token|billing_csrf|billing_confirmation_nonce|Redsys|localStorage|sessionStorage/,
    'the chrome script must not touch PAY private state or browser storage');

// L'avís fiscal és informatiu (sense checkbox ni nova transacció) i només
// apareix a l'edició de les dades, després dels camps i abans del botó.
const advisory = page.indexOf('class="billing-fiscal-advisory"');
const fiscalFields = page.indexOf('FiscalRecipientIdentification::fieldsHtml($billing)');
const fiscalSubmit = page.indexOf('billing-continue-button" type="submit">');
const verifiedSection = page.indexOf('<?php if ($reviewScreen): ?>');
const editableSection = page.indexOf('<?php else: ?>', verifiedSection);
assert.ok(advisory > fiscalFields && advisory < fiscalSubmit && advisory > editableSection,
    'fiscal advisory must be inside the editable form, immediately before submit');
assert.equal((page.match(/class="billing-fiscal-advisory"/g) || []).length, 1,
    'advisory must be displayed only once, not in the confirmed/payment view');
assert.match(page, /aria-labelledby="billing-fiscal-advisory-heading"/);
assert.match(page, /class="billing-fiscal-advisory-icon" aria-hidden="true"/);
assert.match(sharedStyles, /\.billing-fiscal-advisory\{[^}]*background:#f2f4f7/,
    'fiscal notice must use a light grey PrisMa panel');
for (const text of [
    'Important: revisa les dades de facturació abans de continuar',
    'Un cop emesa una factura, no es pot modificar directament',
    'canviar-ne la data, el número o el titular',
    'Si necessites una factura a nom d\'una empresa, entitat o una altra persona',
    'Secretaria de PrisMa',
    'Quan legalment correspongui, es podrà tramitar una factura rectificativa',
    'farà referència a la factura original',
    'no permet canviar retroactivament la data de compra',
]) assert.ok(page.includes(text), 'missing legal copy: ' + text);
assert.doesNotMatch(page, /name="billing_acknowledge_legal_notice"/,
    'information must not introduce a new SIF consent or hidden payment field');

console.log('UC-014 PrisMa billing shell: assets, mirrors, static security and form contract PASS');
