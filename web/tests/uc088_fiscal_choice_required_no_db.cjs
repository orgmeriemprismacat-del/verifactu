'use strict';
// No network, credentials, real fiscal records, TPV or database.
// Structural regression for the mandatory, CURS-style fiscal step on PACK/GRUP
// payment and the non-editability of a launched immutable SIF receipt.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const paths = [
  ['web/public/pagina_confirmar_facturacio_receptor.php', 'pagina_confirmar_facturacio_receptor.php'],
  ['web/app/inc/RecipientScopedCheckout.php', 'inc/RecipientScopedCheckout.php'],
  ['web/app/inc/RecipientScopedBillingConfirmation.php', 'inc/RecipientScopedBillingConfirmation.php'],
  ['web/public/js1619773569/pay-recipient-fiscal-choice.js', 'js1619773569/pay-recipient-fiscal-choice.js']
];
let checked = 0;
function check(condition, message) { assert.ok(condition, message); checked++; }
for (const [web, file] of paths) {
  const canonical = read(web), mirror = read('sif/private/checkout-release/' + file);
  check(canonical === mirror, file + ' has byte-identical WEB/PAY private release');
  const hash = crypto.createHash('sha256').update(mirror).digest('hex');
  check(manifest.files.some(entry => entry.path === file && entry.sha256 === hash),
    file + ' has current SHA-256');
}
const billing = read('web/public/pagina_confirmar_facturacio_receptor.php');
const session = read('web/app/inc/RecipientScopedBillingConfirmation.php');
const scope = read('web/app/inc/RecipientScopedCheckout.php');
const service = read('sif/src/Service/SharedRecipientPaymentIntentService.php');
const router = read('sif/config/pay-web-routes.php');
for (const required of [
  'name="billing_source_choice"',
  'name="selected_inscription_ids[]"',
  'name="recipient_amount"',
  'name="payer_name"',
  'name="payer_document"',
  'name="recipient_confirm"',
  'RecipientScopedBillingConfirmation::confirm',
  "PrismaPayUrls::url('/pagamentReceptor/')",
  'pay-recipient-fiscal-choice.js',
  'id="recipient-payment-options"',
  'Necessites fraccionar o separar el pagament?',
  'role="group" aria-label="Inscripcions per a aquest rebut"',
  'name="billing_source_choice"',
  'name="payer_name"',
  'name="payer_document"',
  'Pots corregir les dades fiscals abans de revisar-les.',
  'name="recipient_edit" value="1"',
  'Tornar a les dades fiscals',
  'RecipientScopedBillingConfirmation::editConfirmed'
]) check(billing.includes(required), 'Mandatory fiscal screen marker: ' + required);
for (const removedCopy of [
  "Inscripcions d'aquest pagament",
  'Selecciona les inscripcions que pagaràs ara',
  'Quines dades fiscals vols utilitzar?',
  'Destinatari de la factura</h2>',
  'Pagador declarat</h2>'
]) check(!billing.includes(removedCopy), 'Legacy edit screen removed: ' + removedCopy);
const coursePage = read('web/public/pagina_confirmar_facturacio_automatic.php');
const notice = source => source.match(/<section class="billing-fiscal-advisory"[\s\S]*?<\/section>/)?.[0].replace(/\s+/g, ' ').trim();
check(notice(billing) === notice(coursePage), 'PACK/GRUP billing warning matches CURS exactly');
for (const marker of [
  'data-recipient-summary=', 'recipient-billing-initial-summary', 'recipient-billing-edit-toggle',
  'recipient-billing-editable-fields', 'billing-pack-courses', 'purchase_title',
  'recipient-header-amount'
]) check(billing.includes(marker), 'PACK course-style fiscal summary: ' + marker);
check(billing.includes('count($billingProposals) === 1')
    && billing.includes("($billingProposals[0]['choice'] ?? null) === 'responsible'"),
  'PACK uses deduplicated inscription proposals and GRUP uses its single responsible proposal');
check(billing.includes('Aquestes són les dades del responsable del grup'),
  'GROUP initial fiscal summary identifies its responsible, not participants');
check(billing.includes('data-recipient-summary=')
    && billing.includes('recipientFiscalSummaryAvailable'),
  'PACK and GRUP share the same course-style default fiscal summary');
check(!billing.includes('data-pack-summary='),
  'Obsolete PACK-only presentation switch is retired');
check(billing.includes('!($editAttempt ?? false)'),
  'Back from final review leaves editable fields open');
const fiscalScript = read('web/public/js1619773569/pay-recipient-fiscal-choice.js');
check(fiscalScript.includes("form.getAttribute('data-recipient-summary') === '1'"),
  'Client fiscal summary works for either authorized source');
check(fiscalScript.includes('form.noValidate = true')
    && fiscalScript.includes("form.addEventListener('submit'")
    && fiscalScript.includes('showEditor(false)'),
  'A hidden required field reveals the editor rather than bypassing validation');
check(fiscalScript.includes("editButton.addEventListener('click'")
    && fiscalScript.includes('form.noValidate = false'),
  'PACK editor always reopens on request');
check(fiscalScript.includes('if (paymentOptions) paymentOptions.open = true')
    && fiscalScript.includes("form.addEventListener('invalid'"),
  'Split/partial options reopen on invalid selection or hidden invalid amount');
check(billing.includes("$_POST['nif'] ?? $_POST['dni']")
    && billing.includes("$_POST['dni'] ?? $_POST['nif']")
    && billing.includes("count($trustedPayerProposals) === 1"),
  'GROUP nif / PACK dni payer handoffs and unique trusted fallback preserved');
check(service.includes("'purchase_title' => $purchaseTitle")
    && service.includes("$snapshot['pack']['TITOL']"),
  'The PACK name is derived only from the SIF commercial source');
check(scope.includes("'purchase_title' => $purchaseTitle"),
  'PAY retains the SIF-backed purchase title');
check(!billing.includes('La confirmació de les dades fiscals encara no ha efectuat cap cobrament.'),
  'Redundant green review notice is removed');
check(billing.includes('billing-actions billing-actions--split'),
  'Final review offers accessible edit and continue actions');
check(billing.includes('name="<?= $escape($tokenField) ?>" value="<?= $escape($token) ?>"'),
  'Back to fiscal entry posts the source-specific PACK/GRUP token, not the bank token name');
check(session.includes('public static function editConfirmed('),
  'Unlaunched review has an authenticated edit path');
check(session.includes("if (!empty($confirmed['attempted']))"),
  'Editing remains forbidden after the bank launch');
check(session.includes("if ($csrf === null && empty($confirmed['attempted']))"),
  'Unlaunched review cannot skip the mandatory fiscal screen');
check(session.includes('RECIPIENT_FISCAL_CHOICE_REQUIRED'),
  'Fiscal source travels in the POST and is validated before creating a receipt');
check(session.includes("if (!empty($entry['confirmed']['attempted']))"),
  'Launched bank intent remains immutable');
check(scope.includes("billing_proposals") && service.includes("billingProposals($snapshot, $type)"),
  'SIF-proven enrollment data can prefill the form, not browser-supplied');
check(service.includes("if ($type === 'GRUP')") && service.includes("$snapshot['responsible']"),
  'Group proposal comes from responsible, not member documents');
check(router.includes("'pay-recipient-fiscal-choice.js'"),
  'PAY only serves its allowlisted local script');
check(!billing.includes('billing_final_action"'),
  'Recipient-scoped route does not invent a course-specific final action');
console.log('UC088 CURS-parity fiscal editor contract PASS ' + checked + '/' + checked);
