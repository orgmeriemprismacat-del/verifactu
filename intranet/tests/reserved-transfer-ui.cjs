// Execute the actual wallet controller against a minimal jQuery adapter.
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/alumnes-mostrar-alumne.js','utf8');
const code=source.slice(source.indexOf('    function reservedTransfer('),source.indexOf('    function moneyView('));
const controls=[],requests=[];
class Control {
    constructor(tag){this.tag=tag;this.handlers={};this.items=[];this[0]={isConnected:true};this.length=1;controls.push(this);}
    on(name,fn){this.handlers[name]=fn;return this;}
    append(...items){this.items.push(...items);return this;}
    appendTo(parent){parent.append(this);return this;}
    prop(key,value){this[key]=value;return this;}
    add(other){const group=[this,other];const chain={add(c){group.push(c);return chain;},on(k,f){group.forEach(c=>c.on(k,f));return chain;},prop(k,v){group.forEach(c=>c.prop(k,v));return chain;}};return chain;}
    empty(){this.items=[];return this;}
    children(){return this.items;}
    val(v){if(arguments.length){this.value=v;return this;}return this.value;}
    text(v){this.message=v;return this;}
    attr(){return 'csrf';}
}
function $(tag){
    if(tag==='#resultats-cerca .cns-academic-enrollment')return {each(fn){for(const id of [17,18,18])fn.call({id:'info-academic-'+id});}};
    if(typeof tag==='object')return {closest(){return this;},children(){return this;},slice(){return this;},map(){return this;},get(){return ['Curs'];}};
    return new Control(tag);
}
$.ajax=function(options){
    const req={data:JSON.parse(options.data),done(fn){this.success=fn;return this;},fail(fn){this.error=fn;return this;},always(fn){this.finish=fn;return this;}};
    requests.push(req);return req;
};
const ctx={$,academicEnrollmentId:'17',currentDni:'synthetic',navigationVersion:1,
    refundSummary:{items:[{id:17,case_id:'case',reference:'ref',open:true,pending_decision:3000,reserved:3000,authorized:0,confirmed:0}]},
    loadRefunds(){ctx.refreshed=true;}};
vm.runInNewContext(code,ctx);
const view=new Control('view');ctx.reservedTransfer(view,'17',new Control('back'));
const find=label=>controls.find(c=>c.tag.includes(label));
const cases=find('Expedient de devolució'),target=find('Matrícula de destí'),review=find('Revisa el traspàs'),confirm=find('Confirma el traspàs');
assert.equal(target.items.length,1);assert.equal(target.items[0].value,'18');
cases.val('case');target.val('18');target.handlers.change();
review.handlers.click();review.handlers.click();assert.equal(requests.length,1);
assert.deepEqual(requests[0].data,{action:'transfer_preview',origin:17,destination:18,case_id:'case'});
const token='a'.repeat(64);
function preview(i){
    requests[i].success({ok:true,transfer:{status:'PREVIEW',origin:17,destination:18,amount:2250,remaining:750,token}});
    requests[i].finish();
}
preview(0);assert.equal(confirm.hidden,false);
target.handlers.change();confirm.handlers.click();assert.equal(requests.length,1);
review.handlers.click();preview(1);confirm.handlers.click();confirm.handlers.click();
assert.equal(requests.length,3);assert.deepEqual(requests[2].data,{action:'transfer_confirm',token});
requests[2].success({ok:true,transfer:{status:'PROJECTION_PENDING',amount:2250,remaining:750}});
requests[2].finish();assert.equal(ctx.refreshed,true);assert.match(find('role="status"').message,/Pendent de confirmació WEB/);
review.handlers.click();assert.equal(requests.length,3);
const check=find('Comprova la confirmació WEB');
assert.equal(check.hidden,false);
check.handlers.click();check.handlers.click();
assert.equal(requests.length,4);assert.deepEqual(requests[3].data,{action:'transfer_status',token});
requests[3].success({ok:true,transfer:{status:'UNVERIFIED'}});
requests[3].finish();
assert.match(find('role="status"').message,/Encara no s’ha pogut verificar/);
check.handlers.click();
requests[4].success({ok:true,transfer:{status:'ACKNOWLEDGED',amount:2250,remaining:750}});
requests[4].finish();
assert.equal(check.hidden,true);
assert.match(find('role="status"').message,/Projecció WEB confirmada/);
console.log('PASS wallet preview, reset, double click, confirmation, pending and verified ACK');
