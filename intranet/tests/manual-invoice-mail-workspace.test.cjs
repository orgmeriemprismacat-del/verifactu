'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=file=>fs.readFileSync(path.join(root,file),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const html=read('intranet/app/pages/facturacio-crear-factura-manual.php');
const intra=read('intranet/app/ajax/facturacio/facturaManual.php');
const entityJournal=read('intranet/app/ManualInvoiceEntitySessionJournal.php');
const entityWriter=read('intranet/app/ManualInvoiceEntityWriter.php');
const sif=read('sif/src/Service/ManualWorkspaceIndependentIssueService.php');
const note=read('sif/src/Service/ManualIndependentInvoiceNotice.php');
const builder=read('sif/src/Service/ManualWorkspaceIndependentInvoiceBuilder.php');
const centralIssuer=read('sif/src/Service/InvoiceService.php');
const previewContract=read('intranet/app/ManualInvoiceDraftPreview.php');
const pendingSql=read('sif/database/migrations/2026_11_20_000202_manual_independent_pending_invoice_dev.sql');
const pendingPayment=read('sif/src/Service/ManualIndependentPendingPaymentScope.php');
const pendingIssuePolicy=read('sif/src/Service/ManualIndependentPendingInvoiceIssuePolicy.php');
const pureRunner=read('sif/scripts/cron/factures-manuals-qa-pura.php');
const pendingBypassTest=read('sif/tests/manual-independent-pending-payment-bypass-no-db.php');
const uc002Scope=read('sif/src/Service/Uc002ManualInvoiceScopeGuard.php');
const uc002Api=read('sif/public/api/payments/register.php');
const uc002Workspace=read('intranet/app/SifPaymentWorkspace.php');
const uc002Ui=read('intranet/public/js/alumnes-pagaments.js');
const uc002GuardTest=read('sif/tests/manual-independent-pending-payment-scope-no-db.php');
const composer=read('sif/src/Service/ManualIndependentInvoiceResguardMailComposer.php');
const worker=read('sif/src/Service/PrivatePaymentNotificationWorker.php');
const cron=read('sif/scripts/comvive-manual-invoice-mail.php');
const cronAlias=read('sif/scripts/cron/correus-factures-manuals.php');
const cronRecorder=read('sif/src/Service/PostPaymentCronResultRecorder.php');
const dispatch=read('sif/src/Service/NotificationMailComposer.php');
const manifest=JSON.parse(read('sif/config/pay-domain-deployment.json'));
const flags=read('sif/config/manual-invoice.runtime.example.ini');
new Function(js);
assert.match(html,/id="manual-optional-mail"/);
// WEB form autocomplete restrictions must not leak into the Intranet editor.
assert.doesNotMatch(html,/<form[^>]*id="manual-invoice-form"[^>]*autocomplete=["']off["']/i);
assert.doesNotMatch(js,/\.autocomplete\s*=\s*['"]off['"]/i);
assert.match(html,/id="manual-send-optional"/);
assert.doesNotMatch(html,/name="ask_mail"/);
assert.doesNotMatch(js,/field\('ask_mail'\)/);
assert.match(js,/send_preference:'ASK_AFTER_READY'/);
assert.match(html,/id="manual-receipt-details"/);
assert.match(html,/id="manual-service-date-field"/);
assert.match(html,/id="manual-preview-warnings-outside"/);
assert.match(html,/id="manual-issue-preview"/);
assert.match(html,/id="manual-optional-mail-pending"/);
assert.match(html,/id="manual-optional-preview"/);
assert.match(html,/value="NONE">No enviar cap correu addicional/);
assert.match(js,/function syncReceiptFields\(clear=false\)/);
assert.match(js,/document\.getElementById\('manual-receipt-details'\)\.hidden=mode==='NONE'/);
assert.match(js,/function syncServiceDate\(\)/);
assert.match(js,/function renderOptionalSample\(\)/);
assert.match(js,/optionalSection\.hidden=!pdfReadyForMail/);
assert.match(js,/bank:value\('receipt_mode'\)==='BANK_DECLARED'/);
assert.match(js,/date:value\('receipt_mode'\)==='BANK_DECLARED'/);
assert.match(js,/amount:value\('receipt_mode'\)==='BANK_DECLARED'/);
assert.match(js,/manual-pdf-qr/);

assert.match(js,/callApi\('SEND_OPTIONAL'/);
assert.match(js,/restoreCurrentManualInvoice/);
// Reload of an uncertain Intranet entity command must be resolved from the
// original actor-bound audit, not from a newly minted browser command.
assert.match(html,/id="manual-check-entity"/);
assert.match(js,/async function recoverEntityFromAudit\(\)/);
assert.match(js,/callApi\('CURRENT_ENTITY',\{\}\)/);
assert.match(js,/entityRecoveryPending=!entityPendingRequest/);
assert.match(js,/let entityRecoveryPending = true;/);
assert.match(js,/if \(entityPendingRequest \|\| !button.hidden\)/);
assert.match(js,/if\(result.status==='NONE'\) \{[\s\S]*?entityRecoveryPending=false;/);
const auditRecoveryBlock=js.split('async function recoverEntityFromAudit()')[1]
    .split('async function restoreCurrentManualInvoice()')[0];
assert.match(auditRecoveryBlock,/catch\(error\)\s*\{[\s\S]*?entityRecoveryPending=true;/);
assert.match(auditRecoveryBlock,/button.hidden=false;/);
assert.match(js,/if \(entityRecoveryPending && !entityPendingRequest\)/);
assert.match(js,/if \(entityPendingRequest \|\| entityRecoveryPending\)/);
assert.match(intra,/ManualInvoiceEntitySessionJournal::reserve/);
assert.match(intra,/ManualInvoiceEntitySessionJournal::complete/);
assert.match(intra,/ManualInvoiceEntitySessionJournal::reconcile/);
assert.match(intra,/CURRENT_ENTITY/);
assert.match(intra,/ENTITY_OUTCOME_UNCERTAIN/);
assert.match(intra,/ENTITY_RECOVERED/);
assert.match(entityJournal,/private const KEY = '_intra_manual_entity_command'/);
assert.match(entityJournal,/request_sha256/);
assert.doesNotMatch(entityJournal,/\$session\[self::KEY\]\s*=\s*\$request/);
assert.match(entityWriter,/public function confirmedCommand/);
assert.match(entityWriter,/RESULT_SHA256,ACTOR_ID FROM intra_manual_invoice_entity_audit/);
assert.match(entityWriter,/hash_equals\(\$revision,\(string\)\$state\['revision'\]\)/);
// The entity writer canonicalizes NIF/email: after its COMMIT an exact
// read-back and revision equality are mandatory before fiscal preview.
assert.match(js,/function applySavedEntity\(p\)/);
assert.match(js,/entityPendingRequest=\{/);
assert.match(js,/const refreshed=await callApi\('DETAIL_ENTITY',\{entity_id:response.entity_id\}\)/);
assert.match(js,/refreshed.proposal\?\.revision!==response.revision/);
assert.match(js,/entityPendingRequest=null;\s*entityCommand=null;/);
const saveBlock=js.split('async function saveEntity()')[1].split('function addLine()')[0];
assert(saveBlock.indexOf('const {action,...originalPayload}=entityPendingRequest') <
       saveBlock.indexOf("const refreshed=await callApi('DETAIL_ENTITY'"),
       'replay must reuse original payload before verifying canonical entity');
assert(saveBlock.indexOf('applySavedEntity(refreshed.proposal)') <
       saveBlock.indexOf('entityPendingRequest=null;'),
       'do not retire an ambiguous entity command before read-back');
assert.match(intra,/CURRENT_ISSUE/);
assert.match(html,/manual-new-invoice/);
assert.match(js,/pdfReadyForMail/);
assert.match(html,/name="service_completed"/);
assert.match(html,/name="operation_date"/);
assert.match(js,/receipt_mode'\)==='NONE'/);
assert.match(sif,/private function issuePending/);
assert.match(sif,/private function attestPending/);
assert.match(sif,/private function economicPosition/);
assert.match(sif,/snapshot_consistent'=>false/);
assert.match(sif,/StrictMoneyCents::parse/);
assert.match(intra,/economic_position/);
assert.match(js,/Saldo pendent al SIF/);
const pendingService=sif.split('private function issuePending(')[1].split('private function attestPending(')[0];
assert.match(pendingService,/emesa_abans_cobrament/);
assert.match(pendingService,/ManualIndependentInvoiceNotice::enqueue/);
assert.match(pendingService,/InvoiceBeforePaymentFiscalConfirmationRepository/);
assert.doesNotMatch(pendingService,/PaymentActionGateway|registerPayment\(|createPayment\(/);
assert.match(sif,/manual_invoice_independent_pending_audit/);
assert.match(sif,/emesa_abans_cobrament/);
assert.match(sif,/SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED/);
assert.match(builder,/Independent manual invoice supports reviewed bank transfer or unpaid F1/);
assert.match(builder,/if \(\$paid\)/);
assert.match(builder,/self::text\(\$item\['concept'\],180\)/);
assert.match(builder,/'detail'=>trim\(\$item\['detail'\]\)/);
assert.match(previewContract,/'concept', 180/);
assert.match(previewContract,/'address'=>150/);
assert.match(js,/input.maxLength=name==='concept'\?180/);
assert.match(html,/name="address" maxlength="150"/);
assert.match(builder,/if \(\$operationDate!==''\)/);
assert.match(note,/'payment_uuid' => \$payment === null \? null/);
assert.match(composer,/manual_invoice_independent_pending_audit/);
assert.match(composer,/pendent de cobrament/);
assert.match(pendingSql,/HUMAN_SERVICE_COMPLETED/);
assert.match(pendingPayment,/class ManualIndependentPendingPaymentScope/);
assert.match(pendingPayment,/public function assertNoBypass/);
assert.match(pendingPayment,/\$listShape=array_is_list\(\$allocations\)/);
assert.match(pendingPayment,/\|\| !\$listShape/);
assert.match(pureRunner,/QA_INITIAL_BANK_PAYMENT/);
assert.match(builder,/BANK_REFERENCE\/BANK_REF/);
assert.doesNotMatch(builder,/'provider_ref'=>\$receipt\['reference'\]/);
assert.match(centralIssuer,/\$result\['bank'\]=\$bank/);
assert.match(pendingPayment,/SIF_API\/CLI\/ADMIN_TOOL consumer/);
assert.match(pendingPayment,/\(\$payload\['source_channel'\]\?\?null\)!=='INTRANET'/);
assert.match(pendingBypassTest,/signed SIF_API source cannot bypass/);
assert.match(pendingBypassTest,/signed ADMIN_TOOL source cannot bypass/);
assert.match(uc002Api,/assertNoBypass\(/);
assert.match(uc002Api,/unset\(\$payload\['bank_reviewed'\]\)/);
assert.match(pendingIssuePolicy,/ManualIndependentPendingInvoiceIssuePolicy/);
assert.match(pendingIssuePolicy,/MANUAL_INDEPENDENT_PENDING_V1/);
assert.match(pureRunner,/PHP_SAPI !== 'cli'/);
assert.match(pureRunner,/MANUAL_INVOICE_PURE_QA/);
assert.match(pureRunner,/ManualInvoiceQaFakeDb/);
assert.match(pureRunner,/safe_to_deploy'=>false/);
assert.match(pureRunner,/no_database'=>true/);
assert.doesNotMatch(pureRunner,/require\s+[^;]*\/tests\//);
assert.doesNotMatch(pureRunner,/ConnectionFactory::make|new PDO\(/);
assert.match(pendingIssuePolicy,/InvoiceOperationDate::normalize/);
assert.match(pendingIssuePolicy,/\$prepared\['emesa_abans_cobrament'\]=1/);
assert.match(pendingIssuePolicy,/InternalInvoiceIssuePayloadPolicy/);
assert.doesNotMatch(pendingIssuePolicy,/\$payload\['emesa_abans_cobrament'\]\s*=\s*1/);
assert.match(sif,/new ManualIndependentPendingInvoiceIssuePolicy/);
assert.doesNotMatch(pendingService,/\$fiscal\['emesa_abans_cobrament'\]\s*=\s*1/);
assert.match(pendingPayment,/SELECT COMMAND_ID,UUID_FACTURA,OPERATION_DATE,TOTAL,ATTESTATION_SOURCE/);
assert.match(pendingPayment,/SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED/);
assert.match(pendingPayment,/SIF_ENV'\) !== 'development'/);
assert.match(pendingPayment,/bank_reviewed'\] \?\? null\) !== true/);
assert.match(pendingPayment,/\['BBVA', 'CAIXA'\]/);
assert.match(pendingPayment,/FROM factura_rectificacio/);
assert.match(pendingPayment,/FROM factura_linia/);
assert.match(pendingPayment,/FROM fact_rels/);
assert.match(pendingPayment,/INVOICE_PAYMENT/);
assert.match(pendingPayment,/manual_invoice_independent_pending_audit/);
assert.doesNotMatch(pendingPayment,/registerPayment\(|createPayment\(/);
assert.match(uc002Scope,/ManualIndependentPendingPaymentScope::isCandidate/);
assert.match(uc002Scope,/return 'MANUAL_INDEPENDENT'/);
assert.match(uc002Scope,/return 'ORDINARY'/);
assert.match(uc002Api,/ManualIndependentSettlement|manualIndependentSettlement/);
assert.match(uc002Api,/!\$manualIndependentSettlement/);
assert.match(uc002Api,/receipt_email' => 'NOT_QUEUED'/);
assert.match(uc002Workspace,/\$payload\['bank_reviewed'\] = true/);
assert.match(uc002Ui,/sif-bank-reviewed/);
assert.match(uc002GuardTest,/ManualIndependentPendingPaymentScope::isCandidate/);
assert.match(flags,/SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED="0"/);
assert(manifest.sifFiles.includes('src/Service/ManualIndependentPendingPaymentScope.php'));
assert(manifest.sifFiles.includes('src/Service/ManualIndependentPendingInvoiceIssuePolicy.php'));
assert(manifest.sifFiles.includes('scripts/cron/factures-manuals-qa-pura.php'));
assert.match(read('intranet/app/ajax/alumnes/efectuarPagament.php'),/http_response_code\(503\)/);
assert.match(intra,/ManualInvoiceIssueSessionJournal::statusAllowed/);
assert.match(intra,/\['CONTACT','GESTIO'\]/);
assert.match(sif,/queueOptionalEmail/);
assert.match(sif,/SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED/);
assert.match(sif,/BILLING_EMAIL/);
assert.match(sif,/ManualIndependentInvoiceNotice::enqueue/);
assert.match(note,/NotificationOutboxRepository/);
assert.match(note,/MANUAL_INDEPENDENT_F1_RESGUARD/);
assert.match(note,/MANUAL_INDEPENDENT_F1_OPTIONAL/);
assert.match(composer,/readVerified/);
assert.match(composer,/payment_allocation/);
assert.match(composer,/BANK_NAME, REFERENCIA_BANCARIA FROM payment_transaction/);
assert.match(composer,/\$payment\['BANK_NAME'\]\?\?null\)!==\$review\['BANK_NAME'\]/);
assert.match(composer,/\$payment\['REFERENCIA_BANCARIA'\]\?\?null\)!==\$review\['BANK_REFERENCE'\]/);
assert.match(composer,/WAIT_DOCUMENT/);
assert.match(composer,/hash\('sha256', \$email\)/);
assert.match(worker,/ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE/);
assert.match(worker,/MANUAL_INVOICE_CODES/);
assert.match(worker,/assertManualInvoiceSmtpEnabled/);
assert.match(worker,/SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED/);
assert.match(cron,/PHP_SAPI !== 'cli'/);
assert.match(cron,/SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED/);
assert.match(cron,/MANUAL_INVOICE_SMTP_QA/);
assert.match(cron,/MANUAL_INVOICE_CODES/);
assert.match(cronAlias,/comvive-manual-invoice-mail.php/);
assert.match(cronRecorder,/correus-factures-manuals/);
assert.match(cronRecorder,/manual-invoice-mail-last.json/);
assert.doesNotMatch(read('sif/scripts/comvive-postpayment-receipt-mail.php'),/MANUAL_INVOICE_CODES/);
assert.doesNotMatch(worker.split('private const APPROVED_CODES = [')[1].split('];')[0],
  /ManualIndependentInvoiceNotice::/);
assert.match(composer,/Uc049FiscalMailRecipientResolver/);
assert.match(sif,/Uc049FiscalMailRecipientResolver/);
assert.match(sif,/InvoiceBeforePaymentFiscalConfirmationRepository/);
assert.match(sif,/\$profile->record\(\$tx,\$confirmation,\$result\)/);
assert.match(sif,/\$profile->assertRecorded\(\$tx,\$result,/);
assert(sif.indexOf('$profile->record($tx,$confirmation,$result)')<
       sif.indexOf('ManualIndependentInvoiceNotice::enqueue($tx'),
       'UC069 confirmation must be committed before outbox registration');
assert.match(sif,/'inscription_ids'=>\[\]/);
assert.match(sif,/'confirmed_preview_fingerprint'=>\$fingerprint/);
assert.match(worker,/ManualIndependentInvoiceNotice::TEMPLATE/);
assert.match(dispatch,/ManualIndependentInvoiceResguardMailComposer/);
assert.match(flags,/SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED="0"/);
assert.match(flags,/SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED="0"/);
assert.match(flags,/SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED="0"/);
assert.match(flags,/SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED="0"/);
for(const item of [
'src/Service/ManualIndependentInvoiceNotice.php',
'src/Service/ManualIndependentInvoiceResguardMailComposer.php',
'src/Service/ManualWorkspaceIndependentInvoiceBuilder.php',
'src/Service/ManualWorkspaceIndependentIssueService.php',
'public/api/factures/manual-workspace.php',
'scripts/comvive-manual-invoice-mail.php',
'scripts/cron/correus-factures-manuals.php',
'database/migrations/2026_11_20_000202_manual_independent_pending_invoice_dev.sql',
]) assert(manifest.sifFiles.includes(item),'PAY manifest missing '+item);
for(const unsafe of [
'intranet/app/ajax/alumnes/efectuarPagament.php',
'intranet/app/ajax/alumnes/sifFacturaAbansPagar.php',
'sif/public/api/factures/before-payment.php',
]) assert.match(read(unsafe),/http_response_code\(503\)/,'UC002/004 financial boundary must remain');
assert.match(html,/manual-add-discount/);
assert.match(js,/Línia /);
assert.match(js,/Afegir detall/);
assert.match(js,/createElement\(name==='detail'\?'textarea':'input'\)/);
assert.match(previewContract,/'gross'\s*=>/);
assert.match(builder,/'discount_origin'\]='DESCOMPTE'/);
assert.match(builder,/\$discountSum>=\$e1Gross/);
assert.match(read('sif/src/Service/VerifactuFiscalPdfRenderer.php'),/INTRANET\|INDEPENDENT\|/);
console.log('manual invoice mail boundary static checks: PASS');
