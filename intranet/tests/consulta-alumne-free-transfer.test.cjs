'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'../..',f),'utf8');
const ui=read('intranet/public/js/alumnes-mostrar-alumne.js');
const reader=read('intranet/app/IntranetEnrollmentWalletReader.php');
const endpoint=read('intranet/app/ajax/alumnes/consulta.php');
const owner=read('sif/src/Service/PendingRefundRuntimeOwner.php');
const transfer=read('sif/src/Service/StudentWalletDirectTransfer.php');
const projector=read('sif/src/Service/TransitionalEnrollmentPaymentProjection.php');
const route=read('sif/public/api/payments/pending-refunds.php');
const part=ui.slice(ui.indexOf('function mountFreeWalletTransfer'),ui.indexOf('// Incorporate ONLY'));
assert(part.includes("status.text('Sol·licitud preparada, sense autorització. No s’ha mogut cap import.')"));
assert(part.includes("d.executable!==false"));
assert(part.includes("call('wallet_transfer_confirm'") && part.includes('window.confirm(') && part.includes('review_token:r.review_token'));
assert(part.includes("call('wallet_transfer_recover'") && part.includes('delete cmd.review_token;delete cmd.amount_cents;'));
assert(part.includes('trackModalMutation(write(action,data))')&&part.includes('academicDetailVersion')&&part.includes('box[0].isConnected'));
assert(ui.includes('freeTransfer=mountFreeWalletTransfer(view,detail,spec[1])'));
assert(reader.includes('IntranetStudentConsultationAccess::requireEditPermission($user)')&&reader.includes('PendingRefundInbox::writable($actor,$roles)'));
assert(reader.includes('foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni)'));
assert(endpoint.includes("'wallet_transfer_preview', 'wallet_transfer_draft']")&&endpoint.includes("'wallet_transfer_confirm', 'wallet_transfer_recover']"));
assert(route.includes('resolveFull($identity)')&&route.includes('$owner->walletTransfer($db,$identity,$cmd)'));
assert(owner.includes('StudentWalletDirectTransfer::acquireRequest')&&owner.includes('StudentWalletDirectTransfer::releaseRequest'));
assert(owner.includes('capturePreEffectBaseline($sif,$web,$ids,$families)')&&owner.includes('StudentWalletDirectTransfer::freshPlan'));
assert(transfer.includes('openssl_verify(')&&transfer.includes('FAC044_FREE_SCOPED_APPROVAL_V1'));
assert(transfer.includes("'executable'=>false")&&transfer.includes('readPrivateFile')&&transfer.includes('PendingRefundScopedTransfer::writeSealed'));
assert(transfer.includes('PendingRefundCases::availabilityForLots')&&transfer.includes('TransitionalEnrollmentMultiInvoiceScopePlan::prepare'));
assert(transfer.includes('verifyDurableMultiScopeInTransaction')&&projector.includes('StudentWalletDirectTransfer::children'));
assert(!/INSERT INTO (pending_refund_case|payment_transaction|factura)\b/i.test(transfer));
const deployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const name of ['StudentWalletDirectTransfer','StudentWalletFamilyEvidence','CourseDestinationConsent','NativeCourseCancellationProjectionOwner',
    'NativeCourseCancellationReservation','CourseCancellationPendingDecision','PendingRefundCourseCancellationHandoffProvider',
    'PendingRefundRetentionEvidenceProvider','EnrollmentCancellationReservation','PendingRefundBankReceiptEvidence'])
    assert(deployment.sifFiles.includes('src/Service/'+name+'.php'),name);
assert(owner.includes('StudentWalletFamilyEvidence::transferLockIds')&&owner.includes('StudentWalletFamilyEvidence::transferEvidence'));
assert(projector.includes('StudentWalletDirectTransfer::assertSharedProjection')&&projector.includes('FAC044_SHARED_PROJECTION'));
assert(ui.includes("view.attr('data-wallet-kind')==='GIFT_ENTITLEMENT'"));
assert(ui.includes("view.find('[data-wallet-action=\"OUT\"],[data-wallet-action=\"IN\"]').prop('disabled',true)"));
console.log('Free wallet transfer: read-only draft, exact signed confirmation, original receipt recovery, flags and owner boundaries PASS');
