'use strict';
// Candidate release static regression, not PHP/HTTP/MySQL acceptance.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const ordered=(s,...parts)=>{let from=-1;for(const part of parts){const at=s.indexOf(part,from+1);assert(at>from&&at>=0,part);from=at;}};
const runtime=read('sif/src/Service/ManualLinkedRuntime.php');
for(const f of ['SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'])assert(runtime.includes(f));
assert.match(runtime,/if \(getenv\('SIF_ENV'\)==='development'\) return self::devWriteEnabled/);
assert.match(runtime,/TransitionalCronEnvironment::runtimeTransitional\(\)/);
assert(runtime.includes("($config['aeat']['send_enabled']??null)!==false"));
assert(runtime.includes("($config['documents']['fiscal_qr_enabled']??null)!==false"));
ordered(runtime,'public static function begin','TransitionalBusinessRuntime::payRequest','TransitionalBusinessRuntime::assertDatabase','ConnectionFactory::makeLegacyIntranet','SELECT ROLS FROM usuaris','SELECT ROLS_VISUALITZAR, ROLS_EDITAR','self::$scope=$scope');
assert(runtime.includes("'/facturacio/factures/crear-factura-manual/'"));
const u23=read('sif/public/api/payments/uc023-first-manual-settlement.php');
ordered(u23,"ManualLinkedRuntime::writeEnabled('UC023'",'->authenticate(',"['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL']",'ManualLinkedRuntime::begin(','->execute(');
assert(!u23.includes("'ISSUE_FIRST_MANUAL_F1'"));
const u4=read('sif/public/api/factures/before-payment.php');
ordered(u4,'->authenticate(','Only linked UC004 command allowed','ManualLinkedRuntime::begin(','Direct UC004 transitional release disabled','->confirm(');
const api=read('sif/public/api/factures/manual-workspace.php');
ordered(api,'->authenticate(','Use the canonical linked terminal','ManualLinkedRuntime::begin(','->queue(');
assert(api.includes("TransitionalBusinessRuntime::assertDatabase($sif,'sif')"));
const rect=read('sif/public/api/factures/rectify.php');
ordered(rect,'->authenticate(','$workspaceMutation=','ManualLinkedRuntime::begin(','ManualWorkspaceRectificationGate::assert');
const intra=read('intranet/app/ManualLinkedRuntime.php');
assert(intra.includes("getenv('SIF_AEAT_ENABLED')!=='0'"));
assert(intra.includes("getenv('SIF_FISCAL_QR_ENABLED')!=='0'"));
const page=read('intranet/app/pages/alumnes-pagaments.php');
ordered(page,'IntranetRuntimeEnvironment::load()','Uc002PaymentAccess::devEntryEnabled()','Uc002PaymentAccess::open(true)','Location: /facturacio/factures/crear-factura-manual/');
assert.doesNotMatch(page,/registerPayment|issueInvoice|efectuarPagament|applyCredit/);
assert(read('intranet/app/IntranetNavigationRoutes.php').includes('if (!Uc002PaymentAccess::devEntryEnabled()) return null;'));
for(const f of ['intranet/app/ajax/alumnes/efectuarPagament.php','intranet/app/ajax/alumnes/uc023FirstManualSettlement.php','sif/public/api/payments/uc023-fiscal-approval.php','sif/public/api/payments/uc023-frozen-scope.php']){
 const content=read(f);ordered(content,'http_response_code(503);','return;','require');
}
assert(read('sif/config/manual-invoice.runtime.example.ini').includes('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED="0"'));
for(const f of ['sif/config/manual-invoice.runtime.example.ini','intranet/config/manual-invoice.runtime.example.ini']){
 assert.doesNotMatch(read(f),/^[A-Z_0-9]*(?:ENABLED|DEV)="1"$/m);
}
console.log('DEV linked release and preserved legacy boundaries: PASS (static only)');
