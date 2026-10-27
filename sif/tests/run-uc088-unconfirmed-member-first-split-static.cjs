'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const planner=read('sif/src/Service/PackRecipientPaymentSlicePlanner.php');
const binder=read('sif/src/Service/PackRecipientScopedPaymentConsentPolicy.php');
const producer=read('sif/src/Service/PackRecipientCommercialPartyPreparation.php');
const test=read('sif/tests/run-uc088-first-split-with-unconfirmed-recipients-no-db.php');
const oldReader=read('sif/src/Repository/PackRecipientLockedUnbilledScopeRepository.php');
let n=0;const check=(label,pass)=>{assert.ok(pass,'UC088 first payment unconfirmed: '+label);n++;console.log('PASS UC088 unconfirmed: '+label);};
check('new selected-only unbilled factory',planner.includes('public static function fromSelectedUnbilledScope('));
check('commercial scope bounded and complete',planner.includes('count($completeLockedRows) < 2 || count($completeLockedRows) > 500'));
check('canonical IDPAG requirement',planner.includes('$idpag <= 0'));
check('canonical receiver NIF',planner.includes("preg_match('/^NIF:[A-Z0-9]{9}$/D', $recipientKey)"));
check('explicit unique selected enrollment IDs',planner.includes('isset($selected[$id])'));
check('complete scope UUID unique',planner.includes("isset($seenLines[$row['uuid_line']])"));
check('complete scope enrollment unique',planner.includes("isset($seenIds[$row['id_insc']])"));
check('complete scope locked reconciled',planner.includes("($row['coverage_status'] ?? null) !== 'LOCKED_RECONCILED'"));
check('full family must have NO past fiscal invoice',planner.includes("($row['invoice_uuid'] ?? null) !== null"));
check('recipient can be null for unselected enrollment',planner.includes('$assigned = $row[\'recipient_key\'] ?? null;') && planner.includes('if ($assigned !== null'));
check('selected member must match confirmed fiscal receiver',planner.includes('if ($assigned !== $recipientKey || $amount <= 0)'));
check('selected enrollment membership covered completely',planner.includes('count($entries) !== count($selected)'));
check('other enrollments never become payable in this plan',planner.includes('Unselected rows may remain recipient_key=NULL'));
check('selected-only cèntim sum',planner.includes("array_sum(array_column($entries, 'cents'))"));
check('selected allocations remain deterministic',planner.includes('usort($entries'));
check('keeps existing full multi-recipient factory for known scope',planner.includes('public static function fromReconciledScope('));
check('new constructor yields only selected recipient',planner.includes('$recipientKey => ['));
check('binder requires exact selected enrollment list',binder.includes('$planner->selectPayment($recipientKey, $receiptAmount, $selectedIds)'));
check('prepared fiscal commercial commands preserve unselected',producer.includes("'unselected_inscriptions' => $unselected"));
check('real PHP runner binds selected 702',test.includes('real binder accepts only selected payer-scoped A'));
check('runner confirms no fiscal assignment for 701 or 703',test.includes('unselected 701/703 never become payable'));
check('runner rejects prior invoices even on unselected',test.includes('prior invoice on unselected'));
check('runner rejects inference from PAYER',test.includes('unselected garbage recipient'));
check('strict reader and explicit selected mode remain separate',
  oldReader.includes('return $this->lockCompleteScope($db, $uuidOperation, $idpag, null, null);')
  && oldReader.includes('public function lockSelectedFirstPaymentScope(')
  && oldReader.includes("$selectedIds === null ? ['BILLING_RECIPIENT'] : ['BILLING_RECIPIENT', 'PAYER'], true)"));
check('selected reader verifies fiscal ownership before the selected planner',
  oldReader.includes('$fiscalKey !== $selectedRecipient')
  && oldReader.includes('Selected PACK enrollment does not have verified fiscal recipient party')
  && oldReader.includes('PackRecipientPaymentSlicePlanner::fromSelectedUnbilledScope('));
check('pure factory never touches bank, SQL or issuer',!/->prepare\(|INSERT INTO|->commit\(|curl_exec\(|RedsysClient/.test(planner));
console.log('UC088 selected first split while other recipient not known: '+n+'/'+n+' PASS (native PHP/SQL not run).');
