'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),read=f=>fs.readFileSync(path.join(root,f),'utf8');
const owner=read('sif/src/Service/ManualWorkspaceTpvRecovery.php');
assert.match(owner,/TERMINAL_RELEASED=false/);
assert.match(owner,/assertWorkerMaySettle/);
assert.match(owner,/findByExternalReceipt/);
assert.match(owner,/RedsysOrderCriticalSection::acquire/);
assert.match(owner,/SensitiveDiscountPaymentFence::lockAndAssertIds/);
assert.match(owner,/->enqueue\(\$db,\$e\['notification_id'\],\$e\['uuid_intent'\]\)/);
assert.doesNotMatch(owner,/->registerPayment\(|->issueInvoice\(|UPDATE redsys_callback_queue/);
assert(owner.indexOf('->enqueue($db')<owner.indexOf('->commit()'));
for(const f of ['sif/public/api/factures/manual-workspace.php','intranet/app/ajax/facturacio/facturaManual.php','intranet/app/SifInternalApiClient.php','intranet/public/js/facturacio-crear-factura-manual.js'])
 assert.match(read(f),/TPV_WORKSPACE_ENQUEUE/);
assert.match(read('sif/config/manual-invoice.runtime.example.ini'),/SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED="0"/);
assert.match(read('intranet/config/manual-invoice.runtime.example.ini'),/INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED="0"/);
console.log('manual TPV queue scope: PASS');
