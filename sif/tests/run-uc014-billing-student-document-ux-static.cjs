'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.join(__dirname, '..', '..');
const canonical = fs.readFileSync(path.join(root, 'web/public/pagina_confirmar_facturacio_automatic.php'), 'utf8');
const payMirror = fs.readFileSync(path.join(root, 'sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php'), 'utf8');

assert.equal(payMirror, canonical, 'The deployed PAY checkout mirror must match the WEB canonical template.');
assert.match(canonical, /class="billing-student-document" role="note"/);
assert.match(canonical, /billing-student-document-heading/);
assert.match(canonical, /billing-student-document-divider/);
assert.match(canonical, /billingEscape\(\$studentDocument\['type'\]\)/);
assert.match(canonical, /billingEscape\(\$studentDocument\['country'\] === 'ES' \? 'Espanya'/);
assert.ok(canonical.includes('Hem comprovat el format del document, però no la seva autenticitat.'));
assert.ok(canonical.includes("El destinatari de la factura pot ser una persona o entitat diferent de l'alumne."));
assert.ok(!canonical.includes('Format comprovat; identitat no verificada.'));
assert.ok(!canonical.includes('border-left:3px solid #496baa'));
assert.ok(canonical.includes('.billing-checkout .billing-student-document-note{margin-left:0}'));



// The history-only return belongs to the final actions of the EDIT form,
// alongside Continue; it must never submit or expose a checkout URL.
const editFormStart = canonical.indexOf('<form id="billing-edit-form"');
const editActionsStart = canonical.indexOf('<div class="billing-actions billing-actions--split">');
const backButton = canonical.indexOf('id="billing-back-to-previous"');
const continueButton = canonical.indexOf('Continuar amb el pagament');
const editFormEnd = canonical.indexOf('</form>', editFormStart);
assert.ok(editFormStart < editActionsStart && editActionsStart < backButton && backButton < continueButton && continueButton < editFormEnd,
    'History return and Continue must share the final EDIT actions.');
assert.equal((canonical.match(/id="billing-back-to-previous"/g) || []).length, 1);
assert.match(canonical, /type="button" id="billing-back-to-previous" class="billing-back-link" hidden/);
assert.ok(canonical.includes('.billing-actions.billing-actions--split{justify-content:space-between}'));
assert.doesNotMatch(canonical, /class="billing-back-navigation"/);
console.log('UC-014 student-document card: template parity and static UX checks PASS (no live browser).');
