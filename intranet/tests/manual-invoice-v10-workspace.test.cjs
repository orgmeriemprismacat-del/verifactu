'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const read=f=>fs.readFileSync(path.resolve(__dirname,'..',f),'utf8');
const html=read('app/pages/facturacio-crear-factura-manual.php');
const js=read('public/js/facturacio-crear-factura-manual.js');
const css=read('public/css/facturacio-crear-factura-manual.css');
const model=read('app/ManualInvoiceEnrollmentReadModel.php');
new Function(js);
assert.match(html,/id="manual-positive-steps" aria-label="Passos de la factura">/);
assert.ok(html.indexOf('id="manual-positive-steps"')<html.indexOf('id="manual-invoice-type-panel"'));
assert.match(html,/id="manual-independent-entry" disabled/);
assert.match(html,/id="manual-return-search" hidden disabled/);
assert.match(html,/value="EMAIL"/);
assert.match(js,/if\(issueRecoveryPending\|\|issueDispatched\|\|busy\|\|linkedDispatching\)return/);
assert.match(js,/function fiscalPaper\(data,title,total\)/);
assert.match(js,/Esborrany sense número fiscal/);
assert.match(js,/markLinkedStage\(output,3\)/);
assert.match(js,/markLinkedStage\(target,5\)/);
assert.match(css,/\.manual-invoice \[hidden\]/);
assert.match(model,/\$db->prepareIndependent\(\$sql\)/);
assert.match(model,/i\.CORREU LIKE \? ESCAPE '!'/);
assert.match(model,/r\.CORREU LIKE \? ESCAPE '!'/);
// Exercise the actual stage and native radio mirroring functions with isolated DOM nodes.
function node(tag,text){return {tag,textContent:text,children:[],events:{},append(...children){this.children.push(...children);},
  addEventListener(event,cb){this.events[event]=cb;},setAttribute(){}};}
const steps=Array.from({length:6},(_,i)=>({dataset:{stepLabel:String(i+1)},attrs:{},done:false,
  setAttribute(k,v){this.attrs[k]=v;},removeAttribute(k){delete this.attrs[k];},
  classList:{toggle(k,v){steps[i].done=v;}}}));
const root={querySelectorAll:()=>steps};
const stage=js.slice(js.indexOf('function setWorkflowStage('),js.indexOf('function markLinkedStage('));
const receipt=js.slice(js.indexOf('let receiptChoiceId=0;'),js.indexOf('let independentChoices=null;'));
const {setWorkflowStage,receiptChoices,setParked}=new Function('root','node','let issueParked=false;'+stage+receipt+'return {setWorkflowStage,receiptChoices,setParked:value=>issueParked=value};')(root,node);
for(const n of [1,2,3,4,5,6,1]){
  setWorkflowStage(n);
  assert.deepEqual(steps.map(s=>s.attrs['aria-current']==='step'),steps.map((_,i)=>i===n-1));
  assert.deepEqual(steps.map(s=>s.done),steps.map((_,i)=>i<n-1));
}
setParked(true);setWorkflowStage(6);assert.equal(steps[0].attrs['aria-current'],'step');setParked(false);
const select={value:'NONE',options:['NONE','EXISTING','TRANSFER','TPV'].map(value=>({value,textContent:value}))};
let calls=0;
const choices=receiptChoices(select,()=>calls++);
const radios=choices.box.children.slice(1).flatMap(group=>group.children.map(label=>label.children[0]));
assert.deepEqual(radios.map(r=>r.value),['NONE','TRANSFER','TPV']);
assert.deepEqual(radios.map(r=>r.checked),[true,false,false]);
radios[1].checked=true;radios[1].events.change();
assert.equal(select.value,'TRANSFER');assert.equal(calls,1);
select.value='TPV';choices.sync();assert.deepEqual(radios.map(r=>r.checked),[false,false,true]);
select.value='EXISTING';choices.sync();assert.deepEqual(radios.map(r=>r.checked),[false,false,true]);
const independent=receiptChoices({value:'NONE',options:[{value:'NONE'}]},()=>{},true);
assert.equal(independent.box.children[1].children[0].children[2].children[0].textContent,'Emetre sense registrar un cobrament');
const sel2={value:'SIF_EXISTING',options:['NONE','TPV_HISTORICAL','SIF_EXISTING'].map(value=>({value,textContent:value}))};
const mergedIndependent=receiptChoices(sel2,()=>{},true);
assert.equal(mergedIndependent.box.children[1].children.length,2);
assert.equal(mergedIndependent.box.children[1].children[1].children[0].checked,true);
assert.equal(mergedIndependent.box.children[2].children[0].value,'SIF_EXISTING');
assert.match(js,/if\(key==='TPV_NEW'&&!prior.length&&scope.kind!=='CURS'\)continue/);
assert.match(js,/manual-recovery-diagnostics/);
assert.match(js,/for\(const message of diagnostics\)list.append\(node\('li',message\)\)/);
console.log('manual invoice V10 navigation, payment choices and read boundary: PASS');
