'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),read=f=>fs.readFileSync(path.join(root,f),'utf8');
const service=f=>read('sif/src/Service/'+f+'.php');
const proof=service('ManualUc004NetCoverage');
for(const source of ['invoice_before_payment_coverage','billing_profile_history','CONFIRM_FISCAL_SNAPSHOT','UC004_WORKSPACE_COMMAND','factura_rectificacio','factura_registres'])
 assert(proof.includes(source));
assert.match(proof,/calculateHash\(\$snapshot\)/);
assert.doesNotMatch(proof,/INSERT INTO|UPDATE factura|DELETE FROM/);
for(const consumer of ['ManualLinkedCollectionCommand','Uc002ManualInvoiceScopeGuard','OrderedEnrollmentPaymentPlan','PaymentEnrollmentFundAllocationService','OrdinaryEnrollmentPaymentProjection'])
 assert.match(service(consumer),/ManualUc004NetCoverage::read\(/);
assert.match(service('Uc002ManualInvoiceScopeGuard'),/manual_linked_confirmed/);
assert.match(service('OrdinaryEnrollmentPaymentProjection'),/\$workspace\?\['I'\]:\[null, ''\]/);
assert.match(service('PaymentEnrollmentFundAllocationService'),/DISCOUNT_LINE_IDS/);
assert.match(read('sif/config/manual-invoice.runtime.example.ini'),/SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED="0"/);
assert.match(service('ManualWorkspaceUc004Command'),/TERMINAL_RELEASED = false/);
assert.match(read('sif/public/api/factures/before-payment.php'),/http_response_code\(503\)/);
console.log('manual UC004 net collection boundary: PASS');
