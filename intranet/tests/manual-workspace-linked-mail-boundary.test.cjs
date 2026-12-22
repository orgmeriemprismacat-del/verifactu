'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),read=f=>fs.readFileSync(path.join(root,f),'utf8');
const owner=read('sif/src/Service/ManualWorkspaceInvoiceMail.php');
assert.match(owner,/TERMINAL_RELEASED=false/);
assert.match(owner,/resguard\.gestio@formacio\.prisma\.cat/);
assert.match(owner,/InvoiceDocumentSnapshotRepository\(\)\)->loadFrozen/);
assert.match(owner,/FROM factura WHERE UUID_FACTURA=\? FOR UPDATE/);
assert.match(owner,/\$primary=\$repo->enqueue/);
assert.match(owner,/\$copy=\$repo->enqueue/);
assert(owner.indexOf('$copy=$repo->enqueue')<owner.indexOf('$db->commit()'));
assert.match(owner,/PrivateDocumentStore\(\$root\)\)->readVerified/);
assert.match(owner,/MANUAL_LINKED_INVOICE_MAIL/);
assert.doesNotMatch(owner,/->issueInvoice\(|->registerPayment\(|->send\(/);
for(const f of ['sif/public/api/factures/manual-workspace.php','intranet/app/ajax/facturacio/facturaManual.php','intranet/app/SifInternalApiClient.php','intranet/public/js/facturacio-crear-factura-manual.js'])
 assert.match(read(f),/LINKED_INVOICE_MAIL_QUEUE/);
assert.match(read('sif/src/Service/NotificationMailComposer.php'),/ManualWorkspaceInvoiceMail\(\)\)->prepare/);
assert.match(read('sif/src/Service/PrivatePaymentNotificationWorker.php'),/ManualWorkspaceInvoiceMail::COPY/);
console.log('manual linked invoice mail boundary: PASS');
