'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const endpoint=read('intranet/app/FinalDebtClaimEndpoint.php');
const reader=read('intranet/app/FinalDebtClaimReader.php');
const review=read('intranet/app/FinalDebtClaimReview.php');
const client=read('intranet/app/SifInternalApiClient.php');
const lifecycle=read('sif/src/Service/DebtClaimLifecycleService.php');
const api=read('sif/public/api/debt-claims/manage.php');
const history=read('sif/src/Service/FinalDebtClaimHistory.php');
const js=read('intranet/public/js/facturacio-reclamacio-final.js');
assert.match(endpoint,/Uc012DefaulterAccess::openFinal\(\$method==='POST'\)/);
assert.match(read('intranet/app/Uc012DefaulterAccess.php'),/ClaimLegacyMutationGuard::assertAllowed\(\$user, \$acl, 'FINAL'\)/);
assert.match(read('intranet/app/Uc012DefaulterAccess.php'),/SifAuthenticatedActor::fromUser\(\$user\)/);
assert.match(endpoint,/SIF_CLAIM_PAYMENT_UI_ENABLED/);
assert.match(endpoint,/hash_equals[\s\S]*FinalDebtClaimReview::inspect[\s\S]*hash_equals/);
assert.match(endpoint,/finalDebtClaimCommand\(\$actor,\$roles,\$id,'execute_final',[\s\S]*?finalCampusWithdrawal[\s\S]*?finalDebtClaimCommand\(\$actor,\$roles,\$id,'queue_final'/);
assert.match(reader,/i\.A_PAGAR-i\.PAGAMENT>0 AND DATEDIFF\(\?,c\.DATAF\)>7/);
assert.match(reader,/i\.`INSC CURS`='1'/);
assert.match(reader,/respGrups WHERE IDPAG=\?/);
assert.match(reader,/CIF=\?/);
assert.match(review,/'can_execute'=>false,'mutation_attempted'=>false/);
assert.match(client,/function viewFinalDebtClaimHistory[\s\S]*'action'=>'view_final_history','source_type'=>'LEGACY_INSCRIPTION'/);
assert.match(lifecycle,/function viewFinalHistory[\s\S]*?assertManageRole\(\$actor\)[\s\S]*?FinalDebtClaimHistory::read/);
assert.ok(api.indexOf('http_response_code(503)')<api.indexOf('view_final_history'));
assert.match(history,/LEFT JOIN debt_claim_event[\s\S]*?LEFT JOIN notification_outbox/);
assert.doesNotMatch(history,/WHERE [^\n]*STATE='OPEN'/);
assert.match(js,/X-CSRF-Token/);
assert.match(js,/for\(const row of rows\)[\s\S]*?await json/);
assert.doesNotMatch(js,/innerHTML|\.html\(|Math\.random|updLastClaimPay/);
for(const file of [endpoint,reader,review,history]) assert.doesNotMatch(file,/new MailSMTP|->prepareNotice\(|->completeNotice\(|\bUPDATE inscripcions\b|\bINSERT INTO\b|\bDELETE FROM\b/);
assert.match(read('intranet/public/.htaccess'),/\^facturacio\/reclamacio-final\/\?\$ facturacio-reclamacio-final\.php/);
assert.match(read('intranet/app/IntranetPublicBoundary.php'),/case 'facturacio-reclamacio-final.php'/);
const command=read('sif/src/Service/FinalDebtClaimExecution.php');
assert.match(command,/EnrollmentPaymentFlowLockRepository/);
assert.match(command,/prepareNotice[\s\S]*?\$this->sif->commit\(\)[\s\S]*?UPDATE inscripcions/);
assert.match(command,/inspectPayableFinal/);
assert.match(command,/PaymentLinkSourceBlockService\(\)/);
assert.match(command,/function queue\(.*[\s\S]*?approvedProof[\s\S]*?notifications->enqueue/);
assert.doesNotMatch(command,/UPDATE (?:factura|payment_transaction|enrollment_fund_movement)|SET PAGAMENT|new MailSMTP/);
assert.match(lifecycle,/stage === 'FINAL'\) throw SifException::conflict/);
assert.match(lifecycle,/FINAL delivery requires the post-academic adapter/);
assert.match(api,/preview_final[\s\S]*?execute_final[\s\S]*?queue_final/);
assert.ok(api.indexOf('http_response_code(503)')<api.indexOf('preview_final'));
assert.match(js,/registerPrepared\(row,article,'execute',data.final_ticket/);
assert.match(js,/registerPrepared\(row,article,'prepare_cancellation',data.cancellation_ticket/);
assert.match(js,/body:new URLSearchParams\(\{action,id_insc:row.id,fingerprint:row.fingerprint,ticket\}\)/);
assert.match(js,/for\(const entry of entries\)[\s\S]*?await runPrepared\(entry\)/);
assert.match(endpoint,/IntranetCancellationCommand::run[\s\S]*?'NO_PAYMENT':'REVIEW'/);
assert.match(command,/payerProof[\s\S]*?CoursePayerEvents::latest/);
assert.match(command,/ENTITY\|/);
assert.match(command,/SOURCE_TYPE='CURS' AND ID_INSC=\? AND IDPAG=\?/);
assert.match(command,/function queue[\s\S]*?payerProof[\s\S]*?notifications->enqueue/);
assert.match(read('intranet/app/FinalDebtClaimMailPreview.php'),/getTemplate_LastClaimPayApproveAlumn/);
assert.doesNotMatch(read('intranet/app/FinalDebtClaimMailPreview.php'),/MailSMTP|->send\(/);

assert.match(command,/GroupedPaymentInvitationPolicy::lockName\(\$sharedSource/);
assert.match(command,/GroupSchoolTakeoverLockedSnapshotReader[\s\S]*?GroupSchoolDebtReadModel/);
assert.match(command,/FINAL group WEB\/SIF member balance differs/);
assert.match(command,/if\(\$p\['payer_type'\]!=='GROUP'&&!isset\(\$p\['link_policy'\]\)&&!isset\(\$p\['pack_generation_hash'\]\)&&!isset\(\$p\['group_generation_hash'\]\)\)\{[\s\S]*?PaymentLinkSourceBlockService/);
assert.match(endpoint,/\['ENTITY','GROUP'\],true/);
const notification=read('sif/src/Service/DebtClaimNotificationService.php');
assert.match(command,/tutorDue[\s\S]*?modify\('\+16 days'\)/);
assert.match(command,/tutor_hash[\s\S]*?enqueueFinalBundle/);
assert.match(notification,/function enqueueFinalBundle[\s\S]*?NOTIFY\|UC012\|/);
assert.match(notification,/RESGUARD_TUTOR/);
assert.match(notification,/function reconcileFinalDelivery[\s\S]*?notification_delivery_attempt[\s\S]*?count\(\$receipts\)!==count\(\$targets\)[\s\S]*?completeNotice/);
assert.match(history,/ARCHIVE_STATUS[\s\S]*?TUTOR_ARCHIVE_STATUS/);
assert.doesNotMatch(notification,/MailSMTP|->send\(/);
console.log('FAC-027 source contracts: PASS');

// UC006 FINAL zero-payment route: a bound reason code, no ordinary copies,
// original academic scope (including PERENNE), and a durable post-ACK bundle.
const uc006=read('intranet/app/IntranetCancellationCommand.php');
const academic=read('intranet/app/EnrollmentCancellationAcademicService.php');
const finalize=read('sif/src/Service/EnrollmentCancellationFinalizeService.php');
const execute=read('sif/src/Service/EnrollmentCancellationExecutionService.php');
assert.match(uc006,/final_ticket/);
assert.match(uc006,/bind_final_cancellation[\s\S]*?self::phase\(\$db,\$request,\$phase\)/);
assert.match(uc006,/check_final_cancellation/);
assert.match(uc006,/queue_final_cancellation/);
assert.match(command,/function bindCancellation[\s\S]*?uc006_request_id[\s\S]*?prepareNotice/);
assert.match(command,/function queueCancellation[\s\S]*?cancellationAcknowledgement[\s\S]*?enqueueFinalBundle[\s\S]*?markCommunicationQueued/);
assert.match(academic,/\$perennial = !\$finalClaim/);
assert.match(academic,/\$finalClaim[\s\S]*?data_reclamacio=CURRENT_TIME[\s\S]*?pag_observacions=\?/);
assert.match(finalize,/Use the bound UC012 FINAL communication command/);
assert.match(execute,/requireCancellationBinding/);
assert.match(api,/queue_final_cancellation/);
console.log('FAC-027 UC006 X source contracts: PASS');

const delivery=read('sif/src/Service/FinalDebtClaimDelivery.php');
const finalMail=read('intranet/app/IntranetFinalDebtClaimMail.php');
assert.match(command,/function cancellationAcknowledgement[\s\S]*?requireCancellationBinding/);
assert.match(command,/function withFinalDelivery[\s\S]*?assertFinalEnvelope[\s\S]*?UC012_FINAL_QUEUED|function withFinalDelivery[\s\S]*?UC012_FINAL_QUEUED[\s\S]*?assertFinalEnvelope/);
assert.match(command,/despeses-gestio[\s\S]*?TransitionalCourseTerms::cents/);
assert.match(delivery,/READY_DRY_RUN[\s\S]*?outbox->claim[\s\S]*?transport->send[\s\S]*?outbox->complete[\s\S]*?reconcileFinalDelivery/);
assert.match(delivery,/AMBIGUOUS_REVIEW/);
assert.match(finalMail,/getTemplate_LastClaimPayNoApproveAlumnPayNothing/);
assert.match(finalMail,/getTemplate_LastClaimPayNoApproveTut/);
assert.match(finalMail,/'archive_payment_copy'=>false/);
assert.doesNotMatch(finalMail,/MailSMTP|->send\(/);
console.log('FAC-027 FINAL X delivery contracts: PASS');
assert.match(command,/function groupInvitation[\s\S]*?GroupedPaymentInvitationPolicy::readLocked/);
assert.match(command,/function approvedDelivery[\s\S]*?approvedProof[\s\S]*?assertGroupInvitation/);
const invitation=read('sif/src/Service/GroupedPaymentInvitationPolicy.php');
assert.match(invitation,/function readLocked[\s\S]*?IS_USED_LOCK\(\?\) = CONNECTION_ID\(\)[\s\S]*?return self::describe/);
assert.match(finalMail,/getTemplate_LastClaimPay_Responsable/);
assert.match(finalMail,/getTemplate_LastClaimPayApproveTut/);
assert.match(delivery,/renderApproved/);
console.log('FAC-027 FINAL approved group and tutor contracts: PASS');
const webApproval=read('sif/src/Service/EnrollmentCancellationWebApproval.php');
assert.match(webApproval,/validFinalIntent\(\$intent\)[\s\S]*?lockedIndividualFinalHash/);
assert.match(execute,/assertTransitionalApproval\(\$finalEvent,\$approval\)/);
assert.match(finalize,/assertCancellationApplied\(\$this->db,\$case,\$finalEvent,false\)/);
assert.match(command,/APPROVED_CANCELLATION_RELEASE[\s\S]*?released_cents/);
assert.match(command,/traceMatches[\s\S]*?EnrollmentCancellationReservation::current/);
assert.match(command,/function cancellationAcknowledgement[\s\S]*?matchesIntentDigest/);
assert.match(finalMail,/getTemplate_LastClaimPayNoApproveAlumnPay\(\)/);
console.log('FAC-027 FINAL partial payment approval source contracts: PASS');

const courseInvitation=read('sif/src/Service/CoursePayerInvitation.php');
const withdrawalPolicy=read('sif/src/Service/WithdrawalDebtEligibilityPolicy.php');
assert.match(command,/KEEP_CURRENT_PAYABLE[\s\S]*?invitation_hash/);
assert.match(command,/function assertPayableInvitation[\s\S]*?hash_equals\(\$p\['invitation_hash'\]/);
assert.match(command,/function execute[\s\S]*?assertPayableInvitation[\s\S]*?\$this->web->commit\(\)/);
assert.match(command,/function queue\([\s\S]*?assertPayableInvitation[\s\S]*?enqueueFinalBundle/);
assert.match(command,/function approvedDelivery[\s\S]*?assertPayableInvitation[\s\S]*?\$deliver/);
assert.match(courseInvitation,/function issueFinalLocked[\s\S]*?noticeInvitation[\s\S]*?proveAndResolve/);
assert.match(courseInvitation,/function eligible\([\s\S]*?eligibleForState\(\$row,\$job,\$profile,false,\$defaulter\)/);
assert.match(withdrawalPolicy,/\$payableFinal\?\['1','M'\]:\['1'\]/);
assert.match(finalMail,/getTemplate_LastClaimPayApproveAlumn\(\)/);
console.log('FAC-027 payable M CURS link source contracts: PASS');

assert.match(command,/function payableOriginalProof[\s\S]*?CourseReceiptCoveragePlanner[\s\S]*?InvoiceBeforePaymentCoverageRepository/);
assert.match(command,/function payableOriginalProof[\s\S]*?initializeLock:false/);
assert.match(command,/unset\(\$plan\['invoice_idempotency_key'\]\)/);
assert.match(delivery,/if\(\$reconcileOnly\) return self::reconcileRecorded/);
assert.match(delivery,/function reconcileRecorded[\s\S]*?assertFinalEnvelope[\s\S]*?reconcileFinalDelivery/);
assert.match(notification,/\['OPEN','CLOSED'\][\s\S]*?count\(\$receipts\)!==count\(\$targets\)/);
assert.match(reader,/SHARED_X_REQUIRES_PAY_SCOPE/);
console.log('FAC-027 canonical coverage and delivery-only reconciliation contracts: PASS');

// Operator can verify/reconcile and explicitly hand off to gated DEV QA only.
assert.match(history,/ARCHIVE_NOTIFICATION[\s\S]*TUTOR_ARCHIVE_NOTIFICATION/);
assert.match(reader,/HISTORICAL = "\(LOCATE\('\[SIF_UC012_FINAL:/);
assert.match(reader,/function reviewable[\s\S]*hasFinalMarker\(\$row\)/);
assert.match(review,/function deliveryActions[\s\S]*count\(\$events\)!==1[\s\S]*if\(\$sent\)/);
assert.match(endpoint,/viewFinalDebtClaimHistory[\s\S]*FinalDebtClaimReview::deliveryActions[\s\S]*inspectFinalDebtClaimDelivery/);
assert.match(client,/function inspectFinalDebtClaimDelivery[\s\S]*'mode'=>\$sendQa\?'send_qa':\(\$reconcile\?'reconcile':'dry_run'\)/);
assert.doesNotMatch(endpoint,/->send\(|new NotificationPhpMailerTransport/);
assert.match(js,/uuid_notification:task.uuid_notification/);
assert.match(api,/if\(\$payload\['mode'\]==='reconcile'\)[\s\S]*FinalDebtClaimDelivery::reconcileRecorded[\s\S]*return;[\s\S]*makeFinalAcademicWriter/);
assert.equal((api.match(/DebtClaimQaTransportFactory::make\(/g)||[]).length,2);
assert.doesNotMatch(api,/new NotificationPhpMailerTransport/);
assert.match(notification,/if\(\(\$event\['RESULT'\]\?\?null\)==='APPLIED'\)[\s\S]*assertFinalEnvelope[\s\S]*return \$bundle/);
console.log('FAC-027 operator receipt reconciliation and shared #2219 delivery contracts: PASS');

const groupEvidence=read('sif/src/Service/FinalGroupPayableDebtEvidence.php');
assert.match(command,/FinalGroupPayableDebtEvidence::incompleteCoverage[\s\S]*?->inspect/);
assert.match(command,/SET TRANSACTION ISOLATION LEVEL REPEATABLE READ/);
assert.match(command,/function assertGroupInvitation[\s\S]*?hash_equals/);
assert.match(groupEvidence,/Uc091GroupCommercialPreflight::previewAndBuild/);
assert.match(groupEvidence,/SharedInstallmentCommercialCoverageRepository[\s\S]*?SharedReceiptFundCoverageRepository/);
assert.match(groupEvidence,/PaymentFundAttributionIntegrityGuard/);
assert.match(groupEvidence,/FINAL group WEB\/SIF member balance differs/);
assert.match(groupEvidence,/ConfirmedReceiptInvoiceRoutingPolicy/);
assert.match(groupEvidence,/function memberAmounts[\s\S]*?'pending'=>\$parts\[\$id\]/);
assert.doesNotMatch(groupEvidence,/\b(?:INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM)\b/i);
console.log('FAC-027 canonical partial shared group evidence contracts: PASS');

assert.match(command,/sharedSource=\$scope\[0\]\['TIPUS_INSC'\]==='P'\?'PACK':'GRUP'/);
assert.match(command,/function packEvidence[\s\S]*?->inspect\([^;]*?null,'PACK',\$r\['ENTITAT'\]\)/);
assert.match(groupEvidence,/LegacyPackSnapshotRepository[\s\S]*?loadCommercialByIdpag/);
assert.match(groupEvidence,/PACK_PAYMENT/);
assert.match(groupEvidence,/FINAL PACK frozen commercial line differs/);
assert.match(command,/function groupedInvitationEvidence[\s\S]*?'generation_hash'=>self::hash\(\[\$source,\$order,\$invitation\['version'\],\$expires->getTimestamp\(\)\]\)/);
assert.doesNotMatch(command,/hash\('sha256',\$this->groupInvitation/);
assert.match(command,/function assertGroupInvitation[\s\S]*?group_generation_hash[\s\S]*?generation_hash/);
assert.match(command,/function assertPackInvitation[\s\S]*?pack_generation_hash[\s\S]*?generation_hash/);
assert.match(command,/function payerProof[\s\S]*?'source'=>'PACK'[\s\S]*?PACK_ALUMNE/);
assert.match(command,/function execute[\s\S]*?assertPackInvitation[\s\S]*?\$this->web->commit\(\)/);
assert.match(command,/function queue[\s\S]*?assertPackInvitation[\s\S]*?enqueueFinalBundle/);
assert.match(endpoint,/in_array\(\$p\['type'\],\['G','P'\],true\)/);
assert.match(finalMail,/payment_scope[\s\S]*?gp4\[.\]PACK/);
assert.match(reader,/PACK_X_REQUIRES_UC006_SCOPE/);
console.log('FAC-027 PACK M and stable encrypted invitation generation contracts: PASS');

// Main FAC028 and CUR010 retain their independent commands and shared UC012 identities.
assert.match(command,/DebtClaimDefaulterSharedScope::identity\(\$id,\$order,'P',''\)/);
assert.match(command,/payer_type'\]\?\?null,\['PACK','ENTITY'\],true\)[^\n]*pack_generation_hash/);
assert.match(notification,/in_array\(\$case\['PAYER_TYPE'\],\['INDIVIDUAL','PACK'\],true\)/);
assert.match(api,/reconcile_shared_defaulter[\s\S]*DebtClaimDefaulterSharedScope::reconcile/);
assert.match(api,/\['FIRST','COURSE_END','DEFAULTER'\]/);
assert.equal((api.match(/if \(\$action === 'deliver_reminder'\)/g)||[]).length,1);
assert.match(read('intranet/app/IntranetCancellationCommand.php'),/\$batch===null \|\| \$finalTicket===null/);
assert.match(read('intranet/app/IntranetCancellationCommand.php'),/function runCourseCancellationChild[\s\S]*runInternal\([\s\S]*\$binding,\$guard\)/);
assert.match(webApproval,/isset\(\$intent\['final_ticket'\]\) && isset\(\$intent\['course_cancellation'\]\)/);
console.log('FAC-027/FAC-028 shared lifecycle, PACK payer and CUR010 origin isolation: PASS');

// Current INTRA DEV login stores only Usuari, dev_seen_at and dev_csrf.
const access=read('intranet/app/Uc012DefaulterAccess.php');
const page=read('intranet/app/pages/facturacio-reclamacio-final.php');
const tpl=read('intranet/templates/facturacio/reclamacio-final.php');
const home=read('intranet/app/IntranetDevHome.php');
const shell=read('intranet/app/IntranetDevAccess.php');
assert.match(access,/openRoute\(self::FINAL_ROUTE, 'FINAL', \$write\)/);
assert.match(access,/BINARY URL = BINARY \?/);
assert.match(access,/assertUsernameRoute\(\$name,\$route,'READ'\)/);
assert.match(access,/assertUsernameRoute\(\$name,\$route,'WRITE'\)/);
assert.match(access,/dev_seen_at[\s\S]*?1800/);
assert.match(access,/function assertFinalCancellationAccess[\s\S]*?routePermissions\(\$user,self::CANCELLATION_ROUTE,true\)/);
assert.doesNotMatch(endpoint,/LegacyInvoiceReadContext|\$_SESSION\['intranet'\]/);
assert.match(page,/IntranetDevHome::render[\s\S]*?renderFinalClaimPortal/);
assert.match(home,/\/facturacio\/reclamacio-final\/.*SIF_CLAIM_PAYMENT_UI_ENABLED/);
assert.match(shell,/function renderFinalClaimPortal[\s\S]*?Content-Security-Policy[\s\S]*?finalClaims:true/);
assert.match(shell,/facturacio-reclamacio-final.css[\s\S]*?facturacio-reclamacio-final.js/);
assert.doesNotMatch(tpl,/<style|<script|<!doctype|<html/i);
assert.match(tpl,/data-csrf=/);
assert.match(js,/root.dataset.csrf/);
assert.match(tpl,/id="final-select-page"/);
assert.match(js,/for\(const row of renderedRows\) chosen.set\(row.id,row\)/);
assert.match(page,/canViewDefaulters/);
assert.match(tpl,/if \(\$canReconcile\):[\s\S]*href="\/facturacio\/morosos\/"/);
console.log('FAC-027 canonical DEV shell, normalized/legacy URL ACL, page selection and recovery navigation: PASS');

// Original responsible directory takes precedence over GRUP, while SIF still
// requires canonical economic scope, current native generation and mandate.
const sharedMandate=read('sif/src/Service/DebtClaimDefaulterSharedScope.php');
assert.match(reader,/if\(\$type==='G'&&\$entity===''\)/);
assert.doesNotMatch(reader,/AMBIGUOUS_GROUP_ENTITY/);
assert.match(command,/function sharedEntityRecipient[\s\S]*?GroupedPaymentAccessIdentity::contact[\s\S]*?readEntityMandate/);
assert.match(sharedMandate,/function readEntityMandate[\s\S]*?FOR SHARE[\s\S]*?validateEntityMandate/);
assert.match(sharedMandate,/function read\(PDO[\s\S]*?self::readEntityMandate/);
assert.match(groupEvidence,/function sameEntity[\s\S]*?\$member===null[\s\S]*?\$expected!==''/);
assert.match(command,/function payerProof[\s\S]*?sharedEntityRecipient[\s\S]*?DebtClaimDefaulterSharedScope::identity/);
assert.match(command,/function approvedDelivery[\s\S]*?payer_type'\]==='ENTITY'[^\n]*group_generation_hash[\s\S]*?authority_hash[\s\S]*?assertPackInvitation/);
assert.match(command,/function queue[\s\S]*?\['ENTITY','GROUP'\],true/);
assert.match(endpoint,/\['I','G','P'\],true\)/);
assert.match(finalMail,/\['GROUP','ENTITY'\],true\)[^\n]*gp4\[.\]GRUP/);
assert.match(finalMail,/\['PACK','ENTITY'\],true\)[^\n]*gp4\[.\]PACK/);
assert.match(api,/static fn\(\)=>ConnectionFactory::makeLegacyIntranet\(\$config\)/);
assert.match(command,/\$this->entityIntra->rollBack\(\)/);
console.log('FAC-027 shared entity original recipient, generation, locks and template contracts: PASS');

// Distinct operator modes; the signed worker alone owns the actual QA receipt.
assert.match(endpoint,/function qaEnabled[\s\S]*?SIF_ENV'\)==='development'&&getenv\('SIF_NOTIFICATION_SMTP_ENABLED'\)==='1'/);
assert.match(endpoint,/'send_qa_delivery'=>\['action','id_insc','fingerprint','uuid_notification','confirmed'\]/);
assert.match(endpoint,/\$action==='send_qa_delivery'&&\(!self::qaEnabled\(\)\|\|\(\$_POST\['confirmed'\]\?\?null\)!=='1'\)/);
assert.match(endpoint,/FinalDebtClaimReview::deliveryActions\(\$history\['history'\],self::qaEnabled\(\)\)/);
assert.match(review,/\$state==='PENDING'&&\$e\['STATE'\]==='OPEN'[\s\S]*?if\(\$qaEnabled\) \$actions\[\]=\['action'=>'send_qa_delivery'/);
assert.match(endpoint,/\$qaConfirmed=\$qa&&in_array\(\$reply\['status'\][\s\S]*?\$reply\['destinations'\]\[\$reply\['destination'\]\][\s\S]*?==='SENT'/);
assert.match(js,/if\(qa&&!window.confirm\([\s\S]*?if\(qa\)request.set\('confirmed','1'\)/);
assert.match(js,/AMBIGUOUS_REVIEW[\s\S]*?No repeteixis el lliurament/);
assert.match(api,/\$payload\['mode'\]!=='reconcile'\s*&&\s*\(\$claimConfig\['extension_guard_mode'\]/);
assert.doesNotMatch(command,/SIF_DEBT_CLAIM_EXTENSION_GUARD_MODE/);
assert.doesNotMatch(reader,/EXTENSION_UNVERIFIED/);
assert.match(command,/function assertAcademicNotQueued[\s\S]*?IDEMPOTENCY_KEY IN \(\?,\?,\?,\?\)[\s\S]*?FOR UPDATE/);
assert.match(command,/function preview\([\s\S]*?assertAcademicNotQueued\(\$event\)/);
assert.match(command,/function execute\([\s\S]*?assertAcademicNotQueued\(\$event\)[\s\S]*?UPDATE inscripcions/);
console.log('FAC-027 explicit QA handoff and communication-only recovery: PASS');

// No writer, ticket, notice or new authorization in shared X evidence.
const sharedReview=command.slice(command.indexOf('public function previewSharedCancellationReview'),command.indexOf('private function cancellationEvidence'));
assert.match(sharedReview,/source\(\$id,true,true\)/);
assert.match(sharedReview,/groupEvidence[\s\S]*?packEvidence[\s\S]*?payableOriginalProof/);
assert.match(sharedReview,/payerProof[\s\S]*?policy->evaluate\('FINAL',null,false/);
assert.match(sharedReview,/'status'=>'SHARED_X_REVIEW_REQUIRED'[\s\S]*?'read_only'=>true/);
assert.match(sharedReview,/\}\);/);
assert.doesNotMatch(sharedReview,/extension_guard|extensionsKnown/);
assert.doesNotMatch(sharedReview,/prepareNotice|enqueue|\bcommit\(|UPDATE inscripcions|'ticket'=>/);
assert.match(command,/\$cancellation&&!\$sharedReview&&\(\$r\['ENTITAT'\]!==null\|\|\$group\)/);
assert.match(api,/'review_shared_final_cancellation'=>\$final->previewSharedCancellationReview\(\$id\)/);
assert.match(endpoint,/\$sharedX[\s\S]*?review_shared_final_cancellation[\s\S]*?!array_key_exists\('ticket',\$gate\)[\s\S]*?recipientMatches/);
assert.match(js,/data.shared_cancellation_review[\s\S]*?data.can_execute\|\|data.cancellation_ticket/);
assert.match(endpoint,/if\(\$p\['legacy_plan'\]\['target'\]==='X'[^\n]*?\$p\['type'\]==='I'&&\$row\['ENTITAT'\]===null/);
console.log('FAC-027 shared X read-only original economic evidence and original FINAL eligibility: PASS');

assert.match(reader,/function hasFinalCancellationTrace[\s\S]*?Baixa no aprovat i no pagat[\s\S]*?\{64\}:10/);
assert.match(reader,/function reviewable[\s\S]*?hasFinalCancellationTrace\(\$row\)/);
assert.match(endpoint,/hasFinalCancellationTrace\(\$row\)/);
console.log('FAC-027 historical FINAL X recovery after a course reschedule: PASS');

// Original responsibility modal is available on exact URL READ, with no
// SIF command, ticket or caller-supplied payer scope. All mutation keys still
// live in the POST branch and retain the existing WRITE/origin/CSRF checks.
const readBranch=endpoint.slice(endpoint.indexOf("if($method==='GET')"),endpoint.indexOf("} elseif($method==='POST')"));
assert.match(readBranch,/\['action','id_insc','fingerprint'\]/);
assert.match(readBranch,/positiveInscriptionId[\s\S]*reviewable[\s\S]*hash_equals[\s\S]*responsibleForConsultation[\s\S]*hash_equals/);
assert.match(readBranch,/'read_only'=>true,'mutation_attempted'=>false/);
assert.doesNotMatch(readBranch,/finalDebtClaimCommand|'final_ticket'|'cancellation_ticket'|->execute\(|->send\(|IntranetCancellationCommand::run/); // comments do not authorize actions
assert.match(reader,/function responsibleForConsultation[\s\S]*IDPAG=\? AND TIPUS_INSC=\? AND COALESCE\(ENTITAT,''\)=\?/);
assert.match(endpoint,/function cancellationReviewUrl[\s\S]*rawurlencode\(\$doc\)/);
assert.match(endpoint,/assertFinalCancellationAccess\(\$user\);[\s\S]*cancellationReviewUrl\(\$row\)/);
assert.match(read('intranet/public/js/alumnes-mostrar-alumne.js'),/decodeURIComponent\(match\[1\]\)/);
assert.match(js,/if\(isCancellationReviewUrl\(data.cancellation_review_url\)\)/);
console.log('FAC-027 READ responsibility consultation and canonical UC006 navigation: PASS');

// Native UC006 PACK: frozen zero-payment/no-document scope, same owner and
// no ordinary notice or standalone fiscal path. Journal/outbox commit together.
const native=read('intranet/app/IndividualSpecialistCancellationExecutor.php');
const nativeBridge=read('intranet/app/IndividualSpecialistCancellationBridge.php');
assert.match(nativeBridge,/\$executor->run\(\$id,\$dni,\$action,\$payload,\$finalTicket\)/);
assert.match(native,/assertBoundFinalAccess[\s\S]*?GroupedPaymentInvitationPolicy::lockName\('PACK'/);
assert.match(native,/bindSpecialistPack[\s\S]*?INSERT INTO[\s\S]*?\$this->sif->commit\(\)/);
assert.match(native,/checkSpecialistPack[\s\S]*?->complete\(\$id,\$a\['request'\]/);
assert.match(native,/if\(!\$isFinal\)IndividualSpecialistCancellationNotices::enqueue/);
assert.match(native,/SET ack_json=\?[\s\S]*?queueSpecialistPack[\s\S]*?\$this->sif->commit\(\)/);
assert.match(command,/assertSpecialistPackPlan[\s\S]*?\['UNPAID'\][\s\S]*?invoice_ids[\s\S]*?receipt_proofs/);
assert.match(command,/specialistPackAcknowledgement[\s\S]*?individual_specialist_cancellation[\s\S]*?academic_economic_state_event[\s\S]*?REASON_CODE='UC012_FINAL'/);
assert.match(command,/\$native=\(\$p\['specialist_owner'\]\?\?null\)==='PACK'[\s\S]*?specialistPackAcknowledgement/);
assert.match(endpoint,/\$sharedX&&\$p\['type'\]==='P'&&\$row\['ENTITAT'\]===null&&\$p\['paid'\]===0/);
assert.match(read('sif/src/Service/DebtClaimNotificationService.php'),/\$nativePack=\$case\['PAYER_TYPE'\]==='PACK'[\s\S]*?specialist_request_id[\s\S]*?specialist_approval_hash/);
console.log('FAC-027 native PACK zero-payment UC006 origin, ACK and shared outbox: PASS');
