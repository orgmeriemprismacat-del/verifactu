'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.join(__dirname, '..', '..');
const canonical = fs.readFileSync(path.join(root, 'web/public/pagina_confirmar_facturacio_automatic.php'), 'utf8');
const payMirror = fs.readFileSync(path.join(root, 'sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php'), 'utf8');

assert.equal(payMirror, canonical, 'The deployed PAY checkout mirror must match the WEB canonical template.');
// The redundant academic card is removed, but server UC-087 validation remains.
assert.doesNotMatch(canonical, /billing-student-document/, 'no academic document card or dead CSS');
assert.doesNotMatch(canonical, /billing-student-context/, 'no old repeated help text');
assert.ok(!canonical.includes('Hem comprovat el format del document, però no la seva autenticitat.'));
assert.ok(canonical.includes('Uc087StudentDocument::fromRequest(['), 'student document format still checked server-side');
assert.ok(canonical.includes('UC087_STUDENT_DOCUMENT_INVALID'), 'UC-087 fail-closed path retained');
assert.equal((canonical.match(/class="billing-fiscal-recipient-note"/g) || []).length, 2,
    'exactly one fiscal recipient explanation is shown in each mutually exclusive display mode');
assert.ok(canonical.includes("La factura pot anar a nom de l'alumne o d'una altra persona o entitat"));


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
console.log('UC-014 billing recipient guidance: template parity and static UX checks PASS (no live browser).');
