const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const row={case_id:'fixture',due:18000,charges:[{method:'REDSYS'}]};
class Element {
    constructor(){this.value='';this.disabled=false;this.hidden=false;this.events={};this.attributes={};this.validity={valid:true};}
    addEventListener(name,fn){this.events[name]=fn;}
    setAttribute(name,val){this.attributes[name]=val;}
    getAttribute(name){return this.attributes[name];}
}
const ids=['proof','proofStatus','reviewReturn','returnForm','receiptMode','registrationFields',
    'attached','removeProof','drop','value','returnDay','returnRef','bank','redsys'];
const nodes=Object.fromEntries(ids.map(id=>[id,new Element()]));
nodes.bank.setAttribute('aria-pressed','false');
nodes.redsys.setAttribute('aria-pressed','true');
nodes.value.readOnly=true;
nodes.value.value='180.00';
const context={$:id=>nodes[id],madridDay:()=> '2026-12-28',isRedsysCharge:p=>p.method==='REDSYS',
    fetch:()=>{throw Error('Network forbidden in form-readiness test');}};
vm.runInNewContext(source.slice(source.indexOf('function bindReceipt('),source.indexOf('function bindPayment('))+
    ';globalThis.bind=bindReceipt;',context);
context.bind(row);
const check=disabled=>assert.equal(nodes.reviewReturn.disabled,disabled);
const input=id=>nodes.returnForm.events.input({target:nodes[id]});
const file=(size,type='application/pdf')=>({size,type,name:'test-ui-only.pdf'});
const drop=f=>nodes.drop.ondrop({preventDefault(){},dataTransfer:{files:[f]}});
check(true);
drop(file(100));check(true);
nodes.returnRef.value='REF-TEST';input('returnRef');check(true);
nodes.returnDay.value='2026-12-29';input('returnDay');check(true);
nodes.returnDay.value='2026-12-01';input('returnDay');check(false);
nodes.returnDay.validity.valid=false;input('returnDay');check(true);
nodes.returnDay.validity.valid=true;input('returnDay');check(false);
nodes.value.readOnly=false;
for(const value of ['','0','180','181','-2','NaN','1.234']){
    nodes.value.value=value;input('value');check(true);
}
nodes.value.value='72,50';input('value');check(false);
nodes.redsys.disabled=true;input('value');check(true);
nodes.bank.setAttribute('aria-pressed','true');input('returnRef');check(false);
nodes.returnRef.value='';input('returnRef');check(true);
nodes.returnRef.value='TRANSFER-REF';input('returnRef');check(false);
drop(file(4194305));check(true);
drop(file(100,'text/plain'));check(true);
drop(file(100));check(false);
nodes.removeProof.onclick();check(true);
assert.equal(nodes.attached.textContent,'');
console.log('PASS FAC044 form readiness: actual date, valid reference/amount, method, proof size/type; no requests');
