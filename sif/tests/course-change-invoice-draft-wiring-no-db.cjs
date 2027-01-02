'use strict';
// Static wiring only: companion PHP test covers actual composition.
// DEV MySQL and HTTP are necessary to verify the lock/issuer integration.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const service=path.join(__dirname,'../src/Service');
const read=name=>fs.readFileSync(path.join(service,name+'.php'),'utf8');
const manual=read('ManualWorkspaceUc004Command');
const owner=read('TransitionalCourseChangeInvoiceDraft');
const producer=read('Uc023ManualCommercialSnapshotProducer');
const fiscal=read('TransitionalCourseChangeFiscalResolution');
const section=(s,start,end)=>{
  const a=s.indexOf(start),b=s.indexOf(end,a+start.length);
  assert.ok(a>=0&&b>a,`missing section ${start}`);
  return s.slice(a,b);
};
const ordered=(s,...tokens)=>{
  let last=-1;
  for(const token of tokens){
    const i=s.indexOf(token,last+1);
    assert.ok(i>last,`missing/out of order: ${token}`);
    last=i;
  }
};
assert.match(manual,/TERMINAL_RELEASED\s*=\s*false/);
const prepare=section(manual,'private function prepare(','private static function commercialContract(');
ordered(prepare,'TransitionalCourseChangeInvoiceDraft::find','self::commercialContract','self::courseChangeSource',
    'TransitionalCourseChangeInvoiceDraft::compose','InvoiceBeforePaymentPayloadBuilder','InvoiceBeforePaymentFiscalConfirmation::fromPreview','InvoicePayloadValidator');
const confirm=section(manual,'public function confirm(','private function confirmScoped(');
ordered(confirm,'if(!self::enabled','!$confirmed','self::authorize','TransitionalCourseChangeInvoiceDraft::withOwnerLocks','confirmScoped');
const issue=section(manual,'private function confirmScoped(','private function reserve(');
ordered(issue,'self::assertCourseChangeReady','$this->reserve','self::assertCourseChangeReady','issueBeforePayment',
    '$assertStage();','sourceForDraftLocked','self::assertCourseChangeReady','TransitionalCourseChangeInvoiceDraft::compose',
    'InvoiceBeforePaymentFiscalConfirmationRepository())->record','continueCommitted');
const lock=section(owner,'public static function withOwnerLocks(','private static function release(');
ordered(lock,'intra-cc-command-2007:','CourseCancellationIngressFence::withStagedCourseChange','TransitionalCourseChangeOwner::lockPlan',
    'self::find','assertStagedCourseChangeApproval','$validate();','return $run($validate)','while(count($held)>1)','array_pop($held)');
const compose=section(owner,'public static function compose(','private static function feeApproval(');
ordered(compose,'$gross-$discount===$course','ManualWorkspaceUc004Command::buildInput','self::feeApproval','Despeses de gestió acumulades','uc071_course_change');
assert.ok(!compose.includes("'payment'=>"));
ordered(producer,'public static function observeUnpaidContract','public static function observeCourseChangeUnpaidContract',
    'TransitionalCourseChangeInvoiceDraft::find','private static function observeUnpaidFiscalContract','self::readContext',
    'LegacyPrismaStudentPriceSnapshotResolver','TransitionalCourseChangeInvoiceDraft::adjustedPrice','self::digestValue([$scope,$context,$price,$stage])');
const source=section(fiscal,'public static function sourceForDraftLocked','public static function receiptScopes(');
ordered(source,'assertNoPending','assertOriginalBlock','findUnnotifiedBySource','reservations','count($docs)===1',
    'identifyFeeLine','assertOriginalCourseLine','discoverRectificationLocked','verifyRectificationEvidence','FiscalCorrectionSourceFingerprint');
assert.match(source,/MANUAL_UNPAID_NEW/);
assert.match(fiscal,/public static function assertOriginalCourseLine/);
assert.match(fiscal,/\$gross===\$amount\+\$discount/);
assert.match(manual,/SIF_UC071_MANAGEMENT_FEE_FISCAL_CLASSIFICATION/);
assert.match(owner,/UC071 management fee requires approved fiscal classification/);
assert.match(owner,/\$adjustment===\$reviewed-\$m\['price'\]/);
assert.match(owner,/\$actual<=\$gross/);
assert.match(owner,/Ajust comercial canvi de curs/);
console.log('PASS UC071 draft scope, fiscal owner gates, lock/recheck ordering and no initial payment (static)');
const multi=section(fiscal,'public static function multiUnpaidSourcesLocked','public static function sourceForDraftLocked');
ordered(multi,'unpaidOriginalList','payment_transaction','enrollment_fund_movement','reservations','SELECT DISTINCT f.UUID_FACTURA',
    'findClaims','fiscalInvoiceLocked','FiscalCorrectionSourceGuard','invoice_before_payment_coverage',
    'GroupedUc004Coverage::isShared','IDPAG','assertOriginalCourseLine','discoverRectificationLocked',
    'payment_allocation','assertRectificationProofLocked','source_price_cents','rectification_ready');
assert.match(source,/return self::multiUnpaidSourcesLocked\(\$db,\$scope\)/);
const discover=section(fiscal,'public static function discoverUnpaidLocked','private static function discoverRectificationLocked');
ordered(discover,'assertCollectibleUnpaidInvoice','IDPAG','multiUnpaidSourcesLocked','pendingDocumentStatus',
    'assertUnpaidLocked');
const locked=section(fiscal,'public static function assertUnpaidLocked','private static function exclusive');
ordered(locked,'unpaidEnvelope','multiUnpaidSourcesLocked','rectification_ready','assertReplacementLocked',
    'assertCollectibleUnpaidInvoice','IDPAG','InvoiceBeforePaymentFiscalConfirmationRepository');
assert.match(read('TransitionalCourseChangeUnpaidFiscalEvent'),/fiscal_resolution_sha256/);
console.log('PASS multiple zero-paid F1 source and rectifier re-checks, one real destination, IDPAG and UC069 wiring (static)');
const paid=section(fiscal,'public static function discoverPaidLocked','public static function assertPaidCandidate');
ordered(paid,'assertReplacementLocked',"$scope['source_idpag'],$destinationIdpag",'assertPaidCollectionReadyLocked','return [\'source_invoice\'');
const ready=section(fiscal,'private static function assertPaidCollectionReadyLocked','private static function fiscalInvoiceLocked');
ordered(ready,'paidCoverage','FULL_OBLIGATION','assertCollectibleUnpaidInvoice','assertPriorIssueConfirmation');
const newPaid=section(fiscal,'public static function assertLocked','public static function assertPaidFiscalIdentity');
ordered(newPaid,'assertReplacementLocked','assertFeePairLocked','assertPaidCollectionReadyLocked');
const replacement=fiscal.slice(fiscal.indexOf('private static function assertReplacementLocked'));
ordered(replacement,'verifyReplacement','assertPaidFiscalIdentity','FiscalCorrectionSourceFingerprint');
const debit=read('TransitionalEnrollmentFundTransferGuard');
ordered(debit,'self::assertIssuedInvoicePair','transferScopedChildInTransaction','private static function assertIssuedInvoicePair','TransitionalCourseChangeFiscalResolution::assertLocked');
assert.match(read('TransitionalCourseChangeEvidenceContext'),/discoverPaidLocked\(\$sif,\$scope,\$amounts,\s*\$destination,\$target\['idpag'\],\$groups,\$fiscalWait\)/);
console.log('PASS single paid prior F1: original/new IDPAG, issue order, UC004 and UC069 before signing and NEW debit (static)');
