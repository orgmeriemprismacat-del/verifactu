const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(base,p),'utf8');
const ajax = read('intranet/app/ajax/facturacio/facturaManual.php');
const js = read('intranet/public/js/facturacio-crear-factura-manual.js');
const pay = read('sif/public/api/factures/manual-workspace.php');
const workspace=read('sif/src/Service/ManualExternalTpvWorkspace.php');
const correction=read('sif/src/Service/ManualMigratedAllocationCorrection.php');
const runtime=read('sif/src/Service/ManualLinkedRuntime.php');
const client=read('intranet/app/SifInternalApiClient.php');
const action=ajax.indexOf('if(in_array($action,$externalActions,true))');
assert.ok(action > 0);
for(const guard of ['ManualInvoiceWorkspaceAccess::open(true','::assertSameOrigin(','IntranetMutationCsrf::assertValid(']){
  const pos=ajax.indexOf(guard);assert.ok(pos>=0&&pos<action,guard);
}
assert.ok(ajax.slice(action).includes('ManualInvoiceEnrollmentSelection::resolve'));
assert.ok(ajax.slice(action).includes('ManualWorkspaceSpecialistSession::resolve'));
assert.ok(ajax.slice(action).includes('session_write_close()'));
assert.ok(ajax.slice(action).includes("SifPanelLaunchToken('https://pay-dev.prisma.cat/sif/recuperacio-pagaments/'"));
assert.ok(js.includes("callApi('EXTERNAL_TPV_WORKSPACE_PREVIEW'"));
assert.ok(js.includes("callApi('EXTERNAL_TPV_WORKSPACE_APPLY'"));
assert.ok(js.includes("EXTERNAL_TPV_WORKSPACE_STATUS"));
assert.ok(js.includes("enrollmentSearchId===externalSearchId"));
assert.ok(pay.indexOf('->authenticate(')<pay.indexOf("if($action==='EXTERNAL_TPV_WORKSPACE')"));
assert.ok(pay.indexOf('ManualWorkspaceSectionAcl::configure')<pay.indexOf("if($action==='EXTERNAL_TPV_WORKSPACE')"));
assert.ok(workspace.includes("->authenticate($launch,'/sif/recuperacio-pagaments/')"));
assert.ok(workspace.includes('PrivatePaymentRecoveryAccess::assertAllowed($a)'));
assert.ok(workspace.includes('ManualLinkedRuntime::privateHistoricalAssignment'));
assert.ok(runtime.includes("self::begin($config,$db,$actor,'HISTORICAL_RECEIPT',true)"));
assert.ok(client.includes("if(($request['action']??null)==='EXTERNAL_TPV_WORKSPACE'&&getenv('SIF_ENV')!=='development')"));
assert.ok(correction.indexOf('SifAuditEventRepository())->append')<correction.indexOf('UPDATE payment_allocation SET UUID_FACTURA'));
assert.ok(!/UPDATE payment_transaction|DELETE FROM payment_allocation|UPDATE enrollment_fund_movement/.test(correction));
console.log('PASS static signed TPV workspace, existing ACL/CSRF/write gates and correction journal before active pointer update');

const reportUi=js.slice(js.indexOf('function appendReportTpvRegistration'),js.indexOf('function externalRecoveryControl'));
const receipt=read('sif/src/Service/ManualExternalTpvReceipt.php');
const acl=read('sif/src/Service/ManualWorkspaceSectionAcl.php');
const upload=read('intranet/app/ajax/facturacio/analitzadorTPV.php');
assert.match(upload,/hash_file\('sha256',\$file\['tmp_name'\]\)/);
assert.match(reportUi,/const proof=\{ds_order:collection.reference,date:collection.date,amount,confirmed:true\}/);
assert.doesNotMatch(reportUi,/bank_hash|commercial_hash|merchant_code|inscription_id/);
assert.match(reportUi,/Continuar amb la factura/);
assert.match(ajax,/IntranetTpvManualHandoff::evidence\(\$_SESSION,\$rectActor,\$proof\)/);
assert.match(workspace,/ManualExternalTpvReceipt::registerReport/);
assert.match(receipt,/ManualWorkspaceSectionAcl::roles\(\$config,\$db,\$actor,ManualWorkspaceSectionAcl::MANUAL\)/);
assert.match(receipt,/ManualWorkspaceSectionAcl::roles\(\$config,\$db,\$actor,ManualWorkspaceSectionAcl::TPV_ANALYZER,false\)/);
assert.match(receipt,/return self::registerOwned/);
assert.match(receipt,/if\(\$apply&&!self::enabled\(\$config\)\)/);
assert.match(acl,/ROLS_VISUALITZAR.*ROLS_EDITAR/);
console.log('PASS report-based workspace: exact source, ordinary ACL, native gated writer, no browser evidence hashes');

for(const mode of ['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT','REPORT_INDEPENDENT_EXISTING']){
  assert.ok(ajax.includes(mode));assert.ok(workspace.includes(mode));assert.ok(js.includes(mode));
}
assert.match(ajax,/\$proof\['native'\]=\$r\['_report_native'\]/);
assert.match(ajax,/unset\([^;]+\$r\['_report_native'\]/);
assert.match(workspace,/ManualExternalTpvFirstIssue::registerReport/);
assert.match(workspace,/ManualExternalTpvInvoiceReceipt::registerReport/);
assert.match(workspace,/->authorizeReport\(/);
assert.match(workspace,/->reconcileReport\(/);
assert.match(reportUi,/Destinació del cobrament/);
assert.match(reportUi,/cada participant/);
console.log('PASS report specialist and independent dispatch, frozen native proof and shared destinations');

const search=js.slice(js.indexOf('async function searchEnrollments('),js.indexOf('async function searchEnrollments(')+9000);
assert.doesNotMatch(search,/if\(!handoffToken&&tpvHandoff\)/);
assert.match(search,/Desvincular el rebut del CSV/);
assert.match(js,/fromReport.hidden=m!=='TPV'\|\|root.dataset.environment!=='development'/);
assert.match(js,/if\(operation&&root.dataset.environment==='development'\)/);
assert.match(js,/function validReportReceipt/);
assert.match(js,/function appendReportReceiptFields/);
assert.match(js,/for\(const control of choices.querySelectorAll\('input,select'\)\)control.disabled=true/);
assert.match(workspace,/projection_complete.*===true/);
assert.match(ajax,/Referència PAY: /);
console.log('PASS direct report entry, retained search context, frozen confirmation and safe recovery diagnostics');
