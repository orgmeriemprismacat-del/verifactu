'use strict';
/**
 * UC088 explicit PAY selected-enrollment subset for one fiscal recipient.
 * Run in complete checkout with native Node. Uses source static tripwires
 * ONLY; it is not a PHP/DB payment authorization or runtime unit test.
 */
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const plan=read('sif/src/Service/PackRecipientPaymentSlicePlanner.php');
const scoped=read('sif/src/Service/PackRecipientScopedPaymentConsentPolicy.php');
const legacy=read('sif/src/Service/PackBillingConfirmationPolicy.php');
const legacyIntent=read('sif/src/Service/RedsysPackPaymentIntentService.php');
const fiscal=read('sif/src/Service/CourseBillingConfirmationPolicy.php');
const planTest=read('sif/tests/run-uc088-recipient-separated-payment-slices-no-db.php');
const scopedTest=read('sif/tests/run-uc088-pack-recipient-scoped-consent-no-db.php');
let count=0;
function check(label,yes){assert.ok(yes,'UC088 selected scope broken: '+label);count++;console.log('PASS UC088 selected subset: '+label);}
check('old writer rejects selected scopes (no new bank intent)',
  legacy.includes("'recipient_payment_scope'") && legacyIntent.includes("'recipient_payment_scope'"));
check('new policy uses only validated base fiscal confirmation',
  scoped.includes("unset($baseConfirmation['recipient_payment_scope']);") &&
  scoped.includes("PackBillingConfirmationPolicy::normalize(\n            $baseConfirmation"));
check('new policy rejects other root selectors',
  scoped.includes("array_key_exists($unsupported, $rawConfirmation)"));
check('no fallback when scoped payment absent',
  scoped.includes("!is_array($rawConfirmation['recipient_payment_scope'] ?? null)"));
check('no fallback when selected IDs absent',
  scoped.includes("!is_array($selectedIds)"));
check('exact selected enrollment list passed to locked planner',
  scoped.includes("$planner->selectPayment($recipientKey, $receiptAmount, $selectedIds)"));
check('recipient NIF compared with approved billing',
  scoped.includes("($billing['nif'] ?? null) !== substr($recipientKey, 4)"));
check('signed commercial membership checked',
  scoped.includes("!in_array($id, $signedMembers, true)"));
check('independent payment scope equality required',
  scoped.includes("($rawConfirmation['recipient_payment_scope'] ?? null) !== $expected"));
check('planner keeps old callers backward compatible',
  plan.includes("?array $selectedInscriptionIds = null"));
check('planner requires list and bound count',
  plan.includes("!array_is_list($selectedInscriptionIds)") &&
  plan.includes("count($selectedInscriptionIds) > 500"));
check('planner requires canonical positive selected IDs',
  plan.includes("!is_int($id) || $id <= 0 || isset($selected[$id])"));
check('planner filters only selected enrollments',
  plan.includes("array_filter(") && plan.includes("isset($selected[$line['id_insc']])"));
check('foreign or fully paid selected enrollment rejected',
  plan.includes("count($entries) !== count($selected)"));
check('selected-only cents cannot exceed own balance',
  plan.includes("$requested > $selectable"));
check('selected enrollment needs positive applied cents',
  plan.includes("$appliedIds !== $confirmedIds"));
check('global receipt cannot consume another recipient debt',
  plan.includes("$requested > $this->parts[$recipientKey]['cents']"));
check('remaining selected payment uses ordered locked entries',
  plan.includes("foreach ($entries as $entry)"));
check('PAY billing validator keeps 120 Unicode AEAT name',
  fiscal.includes("'name' => [2, 120]"));
check('PAY billing keeps declared payer provenance separate',
  fiscal.includes("'PAY_CHECKOUT_DECLARED'"));
check('native test covers selecting 702 only',
  planTest.includes("explicit selection cannot debit earlier same-recipient enrollment"));
check('native test covers cross-recipient selected enrollment',
  planTest.includes("other recipient enrollment cannot enter selected subset"));
check('native test covers overselected, duplicate and noncanonical IDs',
  ["all explicitly selected enrollments must receive positive cents",
   "duplicate selected enrollment invalid","associative selection invalid"].every(s=>planTest.includes(s)));
check('binder test compares separate route with legacy rejection',
  scopedTest.includes("legacy whole-PACK confirmation cannot accept selected payment scope"));
check('binder native test covers 702 alone',
  scopedTest.includes("explicit same-recipient subset allocates only selected inscription 702"));
check('binder test rejects cross receiver, excess and missing list',
  ["payment cannot claim an unallocated extra enrollment",
   "payment selection cannot include a different fiscal receiver",
   "missing per-payment selected enrollment list is not legacy fallback"].every(s=>scopedTest.includes(s)));
check('no SQL, bank call or state writes in pure planner/binder',
  !/->prepare\(|curl_exec\(|INSERT INTO|UPDATE payment_transaction|->commit\(/.test(plan+'\n'+scoped));
console.log('UC088 selected enrollment payment composite static: '+count+'/'+count+' PASS (PHP native not executed).');
