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
const composer=read('sif/src/Service/ManualIndependentInvoiceResguardMailComposer.php');
const worker=read('sif/src/Service/PrivatePaymentNotificationWorker.php');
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
assert.match(worker,/ManualIndependentInvoiceNotice::TEMPLATE/);
assert.match(dispatch,/ManualIndependentInvoiceResguardMailComposer/);
assert.match(flags,/SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED="0"/);
assert.match(flags,/SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED="0"/);
for(const item of [
'src/Service/ManualIndependentInvoiceNotice.php',
'src/Service/ManualIndependentInvoiceResguardMailComposer.php',
'src/Service/ManualWorkspaceIndependentInvoiceBuilder.php',
'src/Service/ManualWorkspaceIndependentIssueService.php',
'public/api/factures/manual-workspace.php',
]) assert(manifest.sifFiles.includes(item),'PAY manifest missing '+item);
for(const unsafe of [
'intranet/app/ajax/alumnes/efectuarPagament.php',
'intranet/app/ajax/alumnes/sifFacturaAbansPagar.php',
'sif/public/api/factures/before-payment.php',
]) assert.match(read(unsafe),/http_response_code\(503\)/,'UC002/004 financial boundary must remain');
console.log('manual invoice mail boundary static checks: PASS');
