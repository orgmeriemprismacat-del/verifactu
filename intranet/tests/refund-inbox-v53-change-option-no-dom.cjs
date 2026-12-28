// Test the actual FAC044 workflow functions and command payload with a minimal
// in-memory element adapter. A full browser fixture is a separate check.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const item={case_id:'11111111-1111-4111-8111-111111111111',version:3,
    state:'DECISION_REQUIRED',origin:'Anul·lació de curs',g:2,manage:true,decide:true,
    confirmed_cents:0,reserved_cents:6500,authorized_cents:0};
let nodes,requests,navigations;
class Element {
    constructor(){this.children=[];this.dataset={};this.value='';this.disabled=false;}
    append(...children){this.children.push(...children);}
    set innerHTML(html){
        this.html=html;
        for(const m of html.matchAll(/id="([^"]+)"/g))nodes[m[1]]=new Element();
    }
}
const reset=()=>{nodes={workflow:new Element()};requests=[];navigations=[];};
const context={
    document:{getElementById:id=>nodes[id],createElement:()=>new Element()},
    editable:true,staleCases:new Set(),token:'test',
    window:{location:{assign:url=>navigations.push(url)}},
    location:{reload:()=>navigations.push('reload')},history:{replaceState:(_a,_b,hash)=>navigations.push(hash)},
    eur:v=>String(v),beginCaseRequest:()=>({}),endCaseRequest:()=>{},
    fetch:async(url,params)=>{requests.push({url,params});return {status:409};},
};
const code='const $=id=>document.getElementById(id);'+
	source.slice(source.indexOf('const glyph ='),source.indexOf('const $ ='))+
    source.slice(source.indexOf('const canDecide ='),source.indexOf('function choice('))+
    source.slice(source.indexOf('const changeOptionLabel ='),source.indexOf('const badge ='))+
    source.slice(source.indexOf('function pendingCourseChangeLink('),source.indexOf('function openCase('))+
    ';globalThis.run=bindWorkflow;globalThis.label=changeOptionLabel;';
vm.runInNewContext(code,context);
const descendants=element=>[element,...(element.children??[]).flatMap(descendants)];
const allButtons=()=>descendants(nodes.workflow).filter(b=>b.dataset?.command);
const cards=()=>descendants(nodes.workflow).filter(b=>b.className?.startsWith('decision-card decision-card--'));
const buttons=()=>allButtons().filter(b=>!b.disabled);
const command=name=>buttons().find(b=>b.dataset.command===name);
(async()=>{
 reset();context.run(item);
 assert.ok(command('authorize')&&command('change_pending'));
 assert.equal(command('authorize').textContent,'Sol·licitar una devolució');
 assert.ok(allButtons().find(b=>b.dataset.command==='retain').disabled);
 assert.deepEqual(cards().map(card=>card.children.find(b=>b.dataset.command)?.dataset.command),['authorize','retain','change_pending']);
 assert.equal(command('change_pending').textContent,'Marcar canvi de curs');
 for(const card of cards()){
    assert.ok(card.children.some(el=>el.className==='decision-card-icon'));
    assert.ok(card.children.some(el=>el.className==='decision-card-description'));
 }
 assert.ok(cards()[1].children.some(el=>el.className==='decision-card-unavailable'));
 assert.equal(allButtons().filter(b=>b.dataset.command==='authorize').length,1);
 command('change_pending').onclick();
 assert.equal(nodes.submitCase.disabled,true);
 await nodes.submitCase.onclick();assert.equal(requests.length,0);
 nodes.changeDiscount.value='25';nodes.changeDiscount.onchange();
 assert.equal(nodes.submitCase.disabled,false);
 assert.match(nodes.changeInfo.textContent,/no PACK ni GRUP/);
 await nodes.submitCase.onclick();
 assert.deepEqual(JSON.parse(requests[0].params.body),{
    case_id:item.case_id,version:3,action:'change_pending',selected:[],reason:'',change_discount_percent:25});
 assert.equal(requests[0].params.headers['X-CSRF-Token'],'test');
 const pending={...item,resolution:'CHANGE_PENDING',version:4,change_discount_percent:25};
 reset();context.run(pending);
 assert.deepEqual(buttons().map(b=>b.dataset.command),['change_pending','note']);
 assert.equal(cards().length,0);
 assert.match(context.label(pending),/25%/);
 const linked={...pending,dni:'12345678Z',enrollment_ids:[42],requested_cents:6500};
 reset();context.run(linked);
 assert.equal(buttons()[0].textContent,'Tramitar canvi de curs');
 command('open_course_change').onclick();
 assert.deepEqual(navigations,['/alumnes/mostrar-alumne/#/canvi-devolucio/'+item.case_id+'/42/12345678Z']);
 assert.equal(requests.length,0);
 for(const patch of [{decide:false},{resolution:'DECISION_PENDING'},{origin:'Baixa'},{enrollment_ids:[42,43]},
     {enrollment_ids:[0]},{change_discount_percent:undefined},{reserved_cents:0},{case_id:'bad'},
     {confirmed_cents:1000,authorized_cents:1000,requested_cents:7500,projection_status:'PENDING'}]) {
     reset();context.run({...linked,...patch});assert.equal(command('open_course_change'),undefined);
 }
 reset();context.run({...linked,confirmed_cents:1000,authorized_cents:1000,requested_cents:7500,projection_status:'ACKNOWLEDGED'});
 assert.ok(command('open_course_change'));
 reset();context.run(pending);
 command('change_pending').onclick();
 assert.equal(nodes.changeDiscount.value,'25');
 nodes.changeDiscount.value='0';nodes.changeDiscount.onchange();
 await nodes.submitCase.onclick();
 assert.equal(JSON.parse(requests[0].params.body).change_discount_percent,0);
 assert.equal(JSON.parse(requests[0].params.body).version,4);
 reset();context.run({...pending,change_discount_percent:undefined});
 command('change_pending').onclick();assert.equal(nodes.submitCase.disabled,true);
 assert.match(context.label({...pending,change_discount_percent:undefined}),/no registrada/);
 reset();context.run({...pending,decide:false});assert.equal(command('change_pending'),undefined);
 reset();context.run({...item,origin:'Baixa'});assert.equal(command('change_pending'),undefined);
 assert.ok(!allButtons().some(b=>b.dataset.command==='change_pending'));
 assert.equal(cards().length,2);
 reset();context.run({...item,manage:false,decide:false});
 for(const name of ['authorize','retain','change_pending']){
     const disabled=allButtons().find(b=>b.dataset.command===name);
     assert.ok(disabled&&disabled.disabled&&!disabled.onclick,name);
 }
 reset();context.run({...item,confirmed_cents:3500,projection_status:'ACKNOWLEDGED'});
 assert.ok(command('change_pending'));
 reset();context.run({...item,confirmed_cents:3500,projection_status:'PENDING'});
 assert.equal(command('change_pending'),undefined);
 // Cancellation is an economic decision, not an incident or a refund.
 const cancellable={...item,requested_cents:6500,authorized_cents:6500,state:'AUTHORIZED',g:0,due:6500};
 reset();context.run(cancellable);
 assert.ok(command('incident')&&command('cancel_return'));
 assert.equal(command('cancel_return').textContent,'Cancelar retorn');
 command('cancel_return').onclick();
 assert.match(nodes.workflow.children[1].html,/factura rectificativa ja emesa/);
 await nodes.submitCase.onclick();assert.equal(requests.length,0);
 nodes.reason.value='Revisar el retorn';
 await nodes.submitCase.onclick();
 assert.deepEqual(JSON.parse(requests[0].params.body),{
    case_id:item.case_id,version:3,action:'cancel_return',selected:[],reason:'Revisar el retorn'});
 for(const patch of [{manage:false},{decide:false},{state:'COMPLETED',g:4},{state:'REVIEW',g:3},
     {state:'DECISION_REQUIRED',g:2,authorized_cents:0},{reserved_cents:3000},
     {state:'PARTIAL',g:1,requested_cents:10000,confirmed_cents:3500,projection_status:'PENDING'}]){
    reset();context.run({...cancellable,...patch});assert.equal(command('cancel_return'),undefined);
 }
 reset();context.run({...cancellable,state:'PARTIAL',g:1,requested_cents:10000,
     confirmed_cents:3500,authorized_cents:10000,projection_status:'ACKNOWLEDGED'});
 assert.ok(command('cancel_return'));
 const transferred={...item,version:8,state:'REVIEW',g:1,resolution:'TRANSFER_PROJECTION_PENDING',
    transferred_cents:6500,reserved_cents:0,decide:false,transfer_projection_status:'PENDING'};
 reset();context.run(transferred);assert.equal(buttons().length,0);
 reset();context.run({...transferred,transfer_projection_status:'ACKNOWLEDGED',manage:false});
 assert.equal(buttons().length,0);
 reset();context.run({...transferred,transfer_projection_status:'ACKNOWLEDGED'});
 assert.deepEqual(buttons().map(b=>b.dataset.command),['confirm_transfer']);
 command('confirm_transfer').onclick();
 await nodes.submitCase.onclick();assert.equal(requests.length,0);
 nodes.reason.value='Traspàs conciliat';
 await nodes.submitCase.onclick();
 assert.deepEqual(JSON.parse(requests[0].params.body),{
    case_id:item.case_id,version:8,action:'confirm_transfer',selected:[],reason:'Traspàs conciliat'});
 reset();context.run({...transferred,resolution:'TRANSFERRED',transfer_projection_status:'ACKNOWLEDGED',g:5});
 assert.equal(buttons().length,0);
 const retention={...item,origin:'Baixa',version:7,enrollment_ids:[12],requested_cents:10000,
     confirmed_cents:3500,authorized_cents:3500,reserved_cents:6500,projection_status:'ACKNOWLEDGED',
     retention_preview_only:false};
 reset();context.run(retention);
 assert.equal(command('retain').textContent,'Conservar els diners');
 command('retain').onclick();
 await nodes.submitCase.onclick();assert.equal(requests.length,0);
 nodes.agreement.value='RET-1';
 await nodes.submitCase.onclick();assert.equal(requests.length,0);
 nodes.reason.value='Acord comprovat';
 await nodes.submitCase.onclick();
 assert.deepEqual(JSON.parse(requests[0].params.body),{
     case_id:retention.case_id,version:7,action:'retain_protected',selected:[],
     reason:'Acord acreditat: RET-1 · Justificació: Acord comprovat'});
 assert.equal(requests[0].params.headers['X-CSRF-Token'],'test');
 assert.match(nodes.feedback.textContent,/Actualitza/);
 for(const patch of [{retention_preview_only:true},{retention_preview_only:undefined},
     {origin:'Canvi de curs'},{enrollment_ids:[12,13]},{reserved_cents:6499},
     {authorized_cents:10000}]){
     reset();context.run({...retention,...patch});
     assert.equal(command('retain'),undefined);
     assert.ok(nodes.workflow.children.some(n=>typeof n.textContent==='string' && n.textContent.includes('continuen reservats')));
     assert.equal(nodes.submitCase,undefined);
     assert.equal(requests.length,0);
 }
 for(const patch of [{decide:false},{resolution:'CHANGE_PENDING'},{projection_status:'REVIEW'}]){
     reset();context.run({...retention,...patch});assert.equal(command('retain'),undefined);
 }
 // Real return footer placement and non-destructive editor/back.
 reset();
 nodes.barActions=new Element();nodes.paymentPanel=new Element();nodes.reviewReturn=new Element();
 Element.prototype.scrollIntoView=function(){};
 context.run({...cancellable,due:6500});
 const footer=nodes.barActions.children[0];
 const cancel=footer.children.find(b=>b.dataset.command==='cancel_return');
 assert.ok(cancel);
 assert.ok(footer.children.find(b=>b.dataset.command==='incident'));
 cancel.onclick();
 assert.equal(nodes.paymentPanel.hidden,true);
 assert.equal(nodes.reviewReturn.hidden,true);
 assert.equal(nodes.workflow.dataset.editing,'true');
 nodes.backCase.onclick();
 assert.equal(nodes.paymentPanel.hidden,false);
 assert.equal(nodes.reviewReturn.hidden,false);
 assert.equal(nodes.workflow.dataset.editing,'false');
 assert.equal(requests.length,0);
 reset();nodes.barActions=new Element();
 context.run({...cancellable,manage:false,decide:false});
 for(const name of ['incident','cancel_return']){
     const control=nodes.barActions.children[0].children.find(b=>b.dataset.command===name);
     assert.ok(control.disabled&&!control.onclick);
 }
 reset();
 context.run({...retention,dni:'12345678Z'});
 const link=nodes.workflow.children[0].children.find(b=>b.className==='wallet-link');
 assert.equal(link.href,'/alumnes/mostrar-alumne/#/12345678Z');
 assert.equal(requests.length,0);
 console.log('PASS FAC044 V5.3 explicit option, pending edit, legacy choice, protected remainder, preview and ACL');
})().catch(e=>{console.error(e);process.exitCode=1;});
