'use strict';

// UC-088: the PURE receiver-scoped consent validator may inspect a frozen
// selection, but neither the browser nor an intent writer may silently use it
// as authorization for a real CHARGE. Static repository code contract only.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const pure = read('src/Service/PackRecipientScopedPaymentConsentPolicy.php');
const confirmation = read('src/Service/PackBillingConfirmationPolicy.php');
const ingress = read('src/Service/SharedPaymentFractionIngressBoundary.php');
const intent = read('src/Service/RedsysPackPaymentIntentService.php');
const manifest = JSON.parse(read('config/pay-domain-deployment.json'));
let passed = 0;
function check(ok, message) {
  if (!ok) throw new Error('UC-088 scoped consent isolation: ' + message);
  passed++;
}
check(pure.includes('PackBillingConfirmationPolicy::normalize('),
  'reuse ordinary tax/identity validation');
check(pure.includes("unset($ordinaryBillingConfirmation['recipient_payment_scope']);"),
  'strip only the auxiliary slice during pure billing validation');
check(pure.includes('$ordinaryBillingConfirmation, $trustedPackSnapshot'),
  'never hand original selection to the normal single-receiver validator');
check(pure.includes("array_key_exists('recipient_payment_scope', $rawConfirmation)"),
  'original scope must be present');
check(pure.includes("($rawConfirmation['recipient_payment_scope'] ?? null) !== $expected"),
  'original scope must match the SIF-selected slice exactly');
check(pure.includes("'recipient_payment_scope' => $expected"),
  'frozen result retains validated exact slice');
check(pure.includes('$planner->selectPayment($recipientKey, $receiptAmount)'),
  'selected funds come from locked SIF planner, not browser');
check(ingress.includes("'recipient_payment_scope'"),
  'prebank ingress keeps rejecting a user-provided payment scope');
const guard = 'SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);';
check(intent.indexOf(guard) > 0 && intent.indexOf(guard) < intent.indexOf('$snapshot = $input'),
  'PACK bank writer must reject any incoming selected scope before staging');
check(confirmation.includes('SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($raw);'),
  'public PACK billing normalization preserves fail-closed ingress');
check(Array.isArray(manifest.sifFiles) &&
  manifest.sifFiles.filter(x=>x==='src/Service/PackRecipientScopedPaymentConsentPolicy.php').length===1,
  'reviewed PAY SIF release includes pure consent verifier exactly once');
check(!pure.includes('->createSharedFractionIntent(') &&
  !pure.includes('->settleSharedConfirmedReceipt(') &&
  !pure.includes('->registerPayment('),
  'pure consent binder must never call real payment writers');
console.log('UC-088 pure consent / bank ingress isolation: ' + passed + ' PASS, 0 FAIL (static)');
