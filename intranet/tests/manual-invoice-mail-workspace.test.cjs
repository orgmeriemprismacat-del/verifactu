'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=file=>fs.readFileSync(path.join(root,file),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const html=read('intranet/app/pages/facturacio-crear-factura-manual.php');
const intra=read('intranet/app/ajax/facturacio/facturaManual.php');
const sif=read('sif/src/Service/ManualWorkspaceIndependentIssueService.php');
const note=read('sif/src/Service/ManualIndependentInvoiceNotice.php');
const builder=read('sif/src/Service/ManualWorkspaceIndependentInvoiceBuilder.php');
const pendingSql=read('sif/database/migrations/2026_11_20_000202_manual_independent_pending_invoice_dev.sql');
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
assert.match(html,/id="manual-send-optional"/);
assert.match(js,/callApi\('SEND_OPTIONAL'/);
assert.match(js,/restoreCurrentManualInvoice/);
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
assert.match(builder,/if \(\$operationDate!==''\)/);
assert.match(note,/'payment_uuid' => \$payment === null \? null/);
assert.match(composer,/manual_invoice_independent_pending_audit/);
assert.match(composer,/pendent de cobrament/);
assert.match(pendingSql,/HUMAN_SERVICE_COMPLETED/);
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
console.log('manual invoice mail boundary static checks: PASS');
