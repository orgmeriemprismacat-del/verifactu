'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const canonical = (name) => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');
const page = canonical('web/pagina_confirmar_facturacio_automatic.php');
const shell = canonical('web/js1619773569/pay-billing-confirmation-shell.js');
const privatePage = fs.readFileSync(path.join(root, 'sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php'), 'utf8');
const privateShell = fs.readFileSync(path.join(root, 'sif/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js'), 'utf8');
const routes = canonical('sif/config/pay-web-routes.php');
const manifest = JSON.parse(canonical('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(canonical('sif/config/pay-web-dependencies.json'));

// The tracked PAY checkout-release is also used by operators via git pull.
assert.equal(privatePage, page, 'PAY-DEV checkout must match the canonical HTML');
assert.equal(privateShell, shell, 'PAY-DEV shell must match the canonical script');

// Reuse the two reviewed generic fragments from PAY, with a static branded
// fallback when WEB's footer DB or any public page fragment is unavailable.
for (const marker of [
  'id="prisma-checkout-header"',
  'id="prisma-checkout-footer"',
  'prisma-footer',
  'prisma-container',
  'billing-form',
  'class="form-control"',
  'class="boto-blau"',
]) assert.ok(page.includes(marker), 'Missing brand/form layout: ' + marker);
for (const fragment of ['/ajax/mostrar_header_2.php', '/ajax/mostrar_footer_2.php']) {
  assert.ok(shell.includes(fragment), 'Missing generic same-origin fragment ' + fragment);
}
assert.match(shell, /credentials:\s*'omit'/, 'Shell must not send billing session cookies');
assert.match(shell, /cache:\s*'no-store'/, 'Shell must not cache fragment data');
assert.match(shell, /redirect:\s*'error'/, 'Shell must not follow fragment redirects');
assert.match(shell, /form,object,embed/, 'Shell must strip unrelated forms');
assert.match(shell, /name\.slice\(0,\s*2\)\s*===\s*'on'/, 'Shell must remove inline event handlers');

// The page remains a POST-only fiscal step; presentation must not change the
// hidden checkout identity, server-side CSRF/nonce, or protected destinations.
for (const field of [
  'name="idPag"', 'name="checkout_token"', 'name="importPagare"',
  'name="billing_csrf"', 'name="billing_action"',
  'name="billing_review_nonce"', 'name="billing_final_action"', 'name="billing_name"',
  'name="billing_nif"', 'name="billing_address"',
  'name="billing_email"', 'name="uc019_accept_offer"',
]) assert.ok(page.includes(field), 'Missing fiscal POST field: ' + field);
for (const guard of [
  'CourseCheckoutPostGuard::authorize', 'CourseBillingConfirmation::confirm',
  'CourseBillingConfirmation::begin', 'http_response_code(403)',
  'http_response_code(409)', 'http_response_code(422)',
]) assert.ok(page.includes(guard), 'Lost fiscal guard ' + guard);
assert.ok(page.includes("script-src 'self'") && page.includes("connect-src 'self'")
  && page.includes("form-action 'self'"), 'Checkout CSP must stay tightly scoped');
assert.ok(!/billing_(?:csrf|confirmation_nonce)\b/.test(shell), 'Chrome script must never read billing challenges');
assert.ok(!/checkout_token\b/.test(shell), 'Chrome script must never read browser handoff tokens');

// New PAY script must be served by the canonical PAY router and packaged from
// WEB sources. Do not rely on an unversioned file sitting on the FTP server.
assert.ok(routes.includes("'pay-billing-confirmation-shell.js'"), 'Missing PAY router script');
assert.ok(manifest.webFiles.includes('js1619773569/pay-billing-confirmation-shell.js'), 'Missing PAY web manifest');
assert.ok(dependencies.includes('js1619773569/pay-billing-confirmation-shell.js'), 'Missing PAY dependency inventory');
console.log('UC-014 Prisma billing shell: static route, mirror, CSP and checkout contract PASS');
