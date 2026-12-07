'use strict';
// UC088 pure consent-to-locked-payment-slice contract. No native PHP or DB.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const consent = read('sif/src/Service/PackRecipientScopedPaymentConsentPolicy.php');
const test = read('sif/tests/run-uc088-pack-recipient-scoped-consent-no-db.php');
const full = read('sif/src/Service/PackBillingConfirmationPolicy.php');
const course = read('sif/src/Service/CourseBillingConfirmationPolicy.php');
const planner = read('sif/src/Service/PackRecipientPaymentSlicePlanner.php');
let passed = 0;
function check(label, condition) {
  assert.ok(condition, 'UC088 scoped consent check failed: ' + label);
  passed++;
  console.log('PASS UC088 consent: ' + label);
}
check('bind accepts typed locked planner object',
  consent.includes('PackRecipientPaymentSlicePlanner $planner'));
check('SIF PAY confirmation validator reused',
  consent.includes('PackBillingConfirmationPolicy::normalize('));
check('Course validator retains canonical fiscal name length',
  course.includes("'name' => [2, 120]"));
check('Course validator retains separately declared payer',
  course.includes("'PAY_CHECKOUT_DECLARED'"));
check('SIF full-pack scope still uses canonical hash',
  full.includes("'snapshot_sha256' => hash('sha256', $encoded)"));
check('selected recipient must be a typed NIF',
  consent.includes("preg_match('/^NIF:[A-Z0-9]{9}$/D', $recipientKey)"));
check('selection matches normalized fiscal NIF exactly',
  consent.includes("($billing['nif'] ?? null) !== substr($recipientKey, 4)"));
check('selection enforces fiscal classification NIF',
  consent.includes("($billing['id_type'] ?? 'NIF') !== 'NIF'"));
check('only planner can generate the explicitly selected allocation slice',
  consent.includes("$selectedIds = $rawConfirmation['recipient_payment_scope']['inscription_ids'] ?? null;")
  && consent.includes('$planner->selectPayment($recipientKey, $receiptAmount, $selectedIds)'));
check('locked and signed IDPAG must match',
  consent.includes("if ($payment['idpag'] !== $idpag)"));
check('selected member IDs must belong to PAY full pack',
  consent.includes('!in_array($id, $signedMembers, true)'));
check('selected amount, member IDs and hash fixed',
  ['recipient_key','receipt_amount','inscription_ids','snapshot_sha256'].every(
    key => consent.includes("'" + key + "' =>") || consent.includes("'" + key + "'  =>")));
check('opaque whole IDPAG-wide consent is insufficient',
  consent.includes("($rawConfirmation['recipient_payment_scope'] ?? null) !== $expected"));
check('immutability hash is not legal signature',
  consent.includes('not a signature or') && consent.includes("hash('sha256', json_encode("));
check('no SQL, bank, AEAT or persistent changes',
  !/->prepare\(|INSERT INTO|UPDATE payment_transaction|curl_exec\(|->commit\(|->beginTransaction\(/.test(consent));
check('independent payer and receiver positive case',
  test.includes("payer stays separate") && test.includes("B only its own enrollment"));
check('full-pack scope mismatch negative',
  test.includes('SIF selected enrollment outside signed PACK member family'));
check('mixed receiver selected scope negative',
  test.includes('mixed receiver enrollment in one payment'));
check('scope amount and hash tampering negative',
  test.includes('changed signed amount') && test.includes('foreign full PACK snapshot'));
check('recipient spoof and Unicode attacks negative',
  test.includes('different confirmed receiver') && test.includes('recipient invisible XML format character'));
check('payer spoofing and stale consent negative',
  test.includes('forged bank payer provenance') && test.includes('expired recipient consent'));
check('per-receiver overspend negative',
  test.includes('A overpayment / B transfer'));
check('original planner rejects cross-receiver overspend',
  planner.includes("if ($requested > $this->parts[$recipientKey]['cents'])"));
console.log('UC088 confirmed receiver-scoped PACK payment static: ' + passed + '/23 PASS (no native PHP).');
