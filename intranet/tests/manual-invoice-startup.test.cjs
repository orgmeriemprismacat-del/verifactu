'use strict';
// Execute the real collection bootstrap in source order. No PAY call, DB,
// receipt or fiscal document is created by this frontend regression test.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const root=path.resolve(__dirname,'..');
const js=fs.readFileSync(path.join(root,'public/js/facturacio-crear-factura-manual.js'),'utf8');
const php=fs.readFileSync(path.join(root,'app/pages/facturacio-crear-factura-manual.php'),'utf8');
const start=js.indexOf("  const collectionPanel=document.getElementById('manual-tpv-collection');");
const call=js.indexOf('\n  updateCollectionControls();\n',start);
const flags=[...js.matchAll(/^  let (?:busy|linkedDispatching)\s*=\s*false\s*;/gm)];
assert.equal(flags.length,2,'each shared state has exactly one initialization');
assert.ok(start>0&&call>start,'real top-level collection bootstrap');
const bootEnd=call+'\n  updateCollectionControls();\n'.length;
// Preserve lexical declaration order, including a declaration after the
// call. The original source fails here with a temporal dead zone error.
const parts=[...flags.map(m=>({offset:m.index,code:m[0]})),{offset:start,code:js.slice(start,bootEnd)}].sort((a,b)=>a.offset-b.offset);
const elements=new Map();
const get=id=>{
  if(!elements.has(id))elements.set(id,{value:id==='manual-collection-method'?'TPV':'',options:[{},{}],
    addEventListener(){},replaceChildren(){},classList:{remove(){},toggle(){}}});
  return elements.get(id);
};
const context=vm.createContext({
  document:{getElementById:get},root:{dataset:{environment:'development'}},
  sessionStorage:{getItem:()=>null},lastIssuedResult:null,
  // Run the real decimal implementation used by collectionMoney.
  console
});
const decimal=js.match(/^  function decimalText\(raw\)\{[^\n]+\}/m);
assert.ok(decimal);
vm.runInContext(decimal[0]+'\n'+parts.map(p=>p.code).join('\n'),context);
assert.equal(get('manual-tpv-collection-status').disabled,false);
assert.equal(get('manual-tpv-collection-start').disabled,true);
assert.equal(get('manual-collection-method').disabled,true);
// Even after a valid invoice has been read, a pending linked dispatch must
// prevent another financial action and leave the reference read-only.
vm.runInContext("collectionSelected={num_visible:'A',outstanding:'10.00',execution_available:true,transfer_available:true};collectionInvoice.value='A';collectionAmount.value='10.00';linkedDispatching=true;updateCollectionControls();",context);
assert.equal(get('manual-tpv-collection-start').disabled,true);
assert.equal(get('manual-tpv-collection-status').disabled,true);
assert.equal(get('manual-tpv-invoice').readOnly,true);
vm.runInContext("linkedDispatching=false;updateCollectionControls();",context);
assert.equal(get('manual-tpv-collection-status').disabled,false);
assert.equal(get('manual-tpv-collection-start').disabled,false);

// Run the actual visibility transition after collection initialization.
const syncStart=js.indexOf('  function syncOrigin(){');
const syncEnd=js.indexOf('  function switchOrigin(',syncStart);
assert.ok(syncStart>call&&syncEnd>syncStart);
get('manual-invoice-type').value='POSITIVE';
get('manual-origin').value='LINKED';
get('manual-linked-enrollment').hidden=true;
get('manual-recover-current').hidden=true;
const tabs=[{dataset:{invoiceType:'POSITIVE'},setAttribute(){}},{dataset:{invoiceType:'RECTIFICATION'},setAttribute(){}}];
context.root.querySelectorAll=()=>tabs;
Object.assign(context,{invoiceType:get('manual-invoice-type'),origin:get('manual-origin'),linked:get('manual-linked-enrollment'),
  originalEntry:get('manual-rectification-entry'),recoverCurrent:get('manual-recover-current'),discardCurrent:get('manual-discard-current'),issueCommand:null,form:get('manual-invoice-form'),
  issueDispatched:false,issueRecoveryPending:true,issueParked:false,step:2,clearOriginalSearch(){},clearEnrollmentSearch(){},setWorkflowStage(){}});
vm.runInContext(js.slice(syncStart,syncEnd)+'syncOrigin();',context);
assert.equal(get('manual-linked-enrollment').hidden,false,'ordinary search is visible even while recovery is checked');
assert.equal(get('manual-independent-entry').disabled,true,'startup recovery gate is retained');
assert.equal(get('manual-discard-current').hidden,true,'no discard without original command');
vm.runInContext('issueRecoveryPending=false;syncOrigin();',context);
assert.equal(get('manual-independent-entry').disabled,false);
vm.runInContext("invoiceType.value='RECTIFICATION';syncOrigin();",context);
assert.equal(get('manual-rectification-entry').hidden,false);
assert.equal(get('manual-linked-enrollment').hidden,true);
vm.runInContext("invoiceType.value='POSITIVE';origin.value='INDEPENDENT';syncOrigin();",context);
assert.equal(get('manual-invoice-form').hidden,false);
assert.equal(get('manual-linked-enrollment').hidden,true);
vm.runInContext("issueDispatched=true;issueParked=true;issueCommand='11111111-1111-4111-8111-111111111111';origin.value='LINKED';recoverCurrent.hidden=false;syncOrigin();",context);
assert.equal(get('manual-invoice-form').hidden,true,'pending result view can be left');
assert.equal(get('manual-linked-enrollment').hidden,false,'consultation remains visible');
assert.equal(get('manual-independent-entry').disabled,true,'new fiscal entry locked while parked');
assert.equal(get('manual-linked-recovery-panel').inert,true,'other recovery actions not interactive while parked');
assert.equal(get('manual-recovery-notice').hidden,false,'original command remains recoverable');
assert.equal(get('manual-discard-current').hidden,false,'DEV can request discard of original parked command');
context.root.dataset.environment='preproduction';
vm.runInContext('syncOrigin();',context);
assert.equal(get('manual-discard-current').hidden,true,'do not advertise DEV-only PAY closure in PRE');
context.root.dataset.environment='development';
vm.runInContext("issueParked=false;origin.value='INDEPENDENT';syncOrigin();",context);
assert.equal(get('manual-invoice-form').hidden,false,'reopen original result');
assert.equal(get('manual-linked-recovery-panel').inert,false);
assert.equal(get('manual-discard-current').hidden,true,'no discard on the search notice when not parked');

assert.match(php,/id="manual-startup-status"/);
assert.match(js,/if\(startupStatus\)startupStatus.hidden=true/);
// An uncaught synchronous initialization error must now leave a visible
// diagnostic and disable partially initialized economic controls.
const startup={hidden:false,textContent:'',setAttribute(){}},control={disabled:false};
let diagnosed=false;
vm.runInNewContext(js,{
  document:{getElementById:id=>id==='manual-invoice-workspace'?{querySelectorAll:()=>[control]}:id==='manual-startup-status'?startup:null},
  // No window in this narrow fault-injection test: a synchronous error is intentional.
  console:{error(){diagnosed=true;}}
});
assert.equal(diagnosed,true);
assert.equal(startup.hidden,false);
assert.match(startup.textContent,/No s’ha pogut inicialitzar l’assistent/);
assert.equal(control.disabled,true);
console.log('PASS actual collection startup execution, dispatch lock and visible startup diagnostics (no DB)');
