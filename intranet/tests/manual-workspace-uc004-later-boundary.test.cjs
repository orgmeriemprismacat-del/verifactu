const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');
const api=read('sif/public/api/factures/manual-workspace.php');
const before=read('sif/public/api/factures/before-payment.php');
const client=read('intranet/app/SifInternalApiClient.php');
const ajax=read('intranet/app/ajax/facturacio/facturaManual.php');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
for(const a of ['UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW']){
  for(const f of [api,client,ajax,js])assert(f.includes(a),a+' missing from boundary');
}
const u4=read('sif/src/Service/ManualWorkspaceUc004Command.php');
const later=read('sif/src/Service/ManualWorkspaceLaterInstallmentPreview.php');
assert.match(u4,/TERMINAL_RELEASED = false/);
assert.match(u4,/->issueBeforePayment\(/);
assert.match(u4,/->record\(\$db,\$confirmation,\$invoice\)/);
assert.doesNotMatch(api,/ManualWorkspaceUc004Command\(\)\)->confirm/);
assert(before.indexOf('http_response_code(503)')<before.indexOf('require dirname'));
assert.match(later,/Uc023LaterCommercialSnapshotProducer::build\(/);
assert.match(read('sif/src/Service/Uc023LaterCommercialSnapshotProducer.php'),/->buildLater\(/);
assert.doesNotMatch(later,/->issueInvoice\(|->registerPayment\(|->execute\(\$sif/);
assert.match(ajax,/\$command=ManualLinkedCollectionSession::pending/);
assert.match(ajax,/ManualWorkspaceUc023Session::reserve\(\$_SESSION,\$actor,\$id,'UC004',\$input\['delivery'\]\)/);
assert.match(ajax,/->settleWorkspaceUc004/);
assert.match(js,/noPayment\?'EXECUTE_UC004_WORKSPACE':'EXECUTE_UC023_WORKSPACE'/);
const fiscalForm=js.slice(js.indexOf('function appendUc023Fiscal'),js.indexOf('function appendExistingInvoiceAction'));
assert.doesNotMatch(fiscalForm,/\bpayerBox\b|\bshared&&/);
assert.match(fiscalForm,/Previsualitzar factura/);
assert.match(fiscalForm,/separateFiscalReview\(output,mail/);
assert.match(before,/CONFIRM_WORKSPACE_UC004/);
assert(before.indexOf('http_response_code(503)')<before.indexOf('CONFIRM_WORKSPACE_UC004'));
const m=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const f of ['src/Service/ManualWorkspaceUc004Command.php','src/Service/ManualWorkspaceLaterInstallmentPreview.php','src/Service/Uc023LaterCommercialSnapshotProducer.php','src/Service/ManualWorkspaceLaterInstallmentGuard.php','src/Service/ManualWorkspaceLaterInstallmentCommand.php'])
  assert.equal(m.sifFiles.filter(p=>p===f).length,1);
console.log('manual UC004 and later fraction preview boundaries: PASS');
