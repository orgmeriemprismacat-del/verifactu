const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const js=fs.readFileSync(path.join(__dirname,'../public/js/facturacio-crear-factura-manual.js'),'utf8');
class El{
 constructor(tag,value,cls){this.tag=tag;this.text=value??'';this.cls=cls;this.children=[];}
 append(...nodes){this.children.push(...nodes);}
 setAttribute(){}
 get textContent(){return this.text+this.children.map(x=>x.textContent).join(' ');}
}
const context={node:(tag,text,cls)=>new El(tag,text,cls)};
vm.createContext(context);
const start=js.indexOf('  function uc023NotDispatched('),end=js.indexOf('  function appendUc023Fiscal(',start);
assert(start>=0&&end>start);
vm.runInContext(js.slice(start,end),context);
const result={status:'UC023_NOT_DISPATCHED',command_id:'original',dispatch_started:false,creates_invoice:false,creates_payment:false};
assert(context.uc023NotDispatched(result,'original'));
for(const data of [
 null,{}, {...result,command_id:'alien'}, {...result,dispatch_started:true}, {...result,dispatch_started:null},
 {...result,creates_invoice:true}, {...result,creates_payment:true}, {...result,status:'UC023_OUTCOME_UNCERTAIN'}
])assert(!context.uc023NotDispatched(data,'original'),'ambiguous or alien outcome must not permit edit');
const target=new El('div');
context.appendUc023AdmissionNotice(target,['PAY_BANK_ACCOUNT_NOT_READY','INTRA_SIF_REDSYS_COURSE_CUTOVER_ENABLED','<script>test</script>']);
assert.match(target.textContent,/Compte del banc seleccionat no qualificat a PAY/);
assert.match(target.textContent,/INTRANET: SIF_REDSYS_COURSE_CUTOVER_ENABLED/);
assert.doesNotMatch(target.textContent,/<script>/);
const empty=new El('div');context.appendUc023AdmissionNotice(empty,[]);
assert.match(empty.textContent,/No s’ha pogut determinar el requisit/);
assert.match(js,/if\(!historicalFiscal&&!shared&&!noPayment&&uc023NotDispatched\(result,id\)\)/);
assert.match(js,/dispatched=false;\s*for\(const \[input,disabled\] of controls\)input.disabled=disabled;\s*form.hidden=false;invalidate\(\);/);
assert.match(js,/catch\(error\)\{showResult\(item,\{command_id:id,status:uncertain\}\);\}/);
console.log('PASS UC023 admission notice, exact pre-dispatch proof and uncertain-result guard');
