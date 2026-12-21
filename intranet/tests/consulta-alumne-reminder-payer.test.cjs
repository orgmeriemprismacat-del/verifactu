'use strict';
// Unit/contract fixtures, no real payments, DB, mail, or network.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const root={};
new Function('window',read('public/js/consulta-pagament-v3.js'))(root);
new Function('window',read('public/js/gestio-pagador-v2.js'))(root);
const {reminderCommand}=root.PrismaPaymentPreview;
assert.deepEqual(reminderCommand('120,50','20.25','Sí'),{
    old_price:12050,old_paid:2025,old_partial:true,price:'120,50',partial:true,
    reason:'',reminder:true,send:true,above_accepted:false
});
for(const args of [['10','1','No'],['10','-1','Sí'],['','1','Sí'],['20','10','No consta']])
    assert.equal(reminderCommand(...args),null);
assert.ok(reminderCommand('20','20','Sí'),'server (not browser) must decide whether pending exists');
const {validContext,confirmed,uncertainResult}=root.PrismaPayerV2;
const valid={ok:true,course:'Curs',payer:'Pagador',email:'p@example.test',paid:1000,pending:3900,version:'a'.repeat(64)};
assert.equal(validContext(valid),true);
for(const partial of [{ok:false},{pending:null},{pending:'3900'},{pending:0},{paid:-1},{version:'old'},{email:null}])
    assert.equal(validContext({...valid,...partial}),false);
assert.equal(confirmed({ok:true,saved:true,queued:true},true),true);
assert.equal(confirmed({ok:true,saved:true,queued:false},false),true);
for(const r of [{ok:false,saved:true,queued:true},{ok:true,saved:true},{ok:true,saved:true,queued:false},null])
    assert.equal(confirmed(r,true),false);
assert.equal(uncertainResult(false,503),true);
assert.equal(uncertainResult(false,undefined),true);
assert.equal(uncertainResult(false,409),false);
assert.equal(uncertainResult(true,409),true,'after ambiguous outcome preserve recovery until reviewed');
const js=read('public/js/alumnes-mostrar-alumne.js');
const payer=read('public/js/gestio-pagador-v2.js');
const reader=read('app/IntranetEnrollmentPaymentReader.php');
const page=read('app/pages/alumnes-mostrar-alumne.php');
assert(js.includes('mountTerms(context,{block:block') && js.includes('if (context.reminderOnly) command.reminder = true'));
assert(js.includes("write(commit ? 'terms_confirm' : 'terms_preview', payload)"));
assert(js.includes("context.termsUncertain = uncertain"));
assert(js.includes('No acreditat') && !js.includes('r.price - payload.command.old_paid'));
assert(payer.includes('pending(data.pending)') && payer.includes('!confirmed(res,expectedSend)') &&
    payer.includes("request({op:'confirm',ticket:res.ticket}"));
assert(payer.includes('api.refresh(false,true)') && payer.includes('if(busy || uncertain ||'));
assert(reader.includes("getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'") || reader.includes("getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'"));
assert(!page.includes('src="/js/uc106-course-payment-navigation.js'));
console.log('Consulta alumne: standalone reminder and payer response contracts PASS');

// Exercise the actual payer mount/read callbacks with synthetic elements and
// manually ordered responses. No editor or provider is invoked.
const els=new Map();
function element(key) {
    if (els.has(key)) return els.get(key);
    const e={length:1,0:{isConnected:true},value:'',handlers:{},disabled:false,
        find(sel){return element(sel);},add(){return this;},
        text(v){if(v===undefined)return this.value;this.value=v;return this;},
        on(ev,fn){this.handlers[ev]=fn;return this;},
        prop(k,v){if(k==='disabled')this.disabled=v;return this;},
        append(x){this.value+=' '+x.value;return this;}
    };
    els.set(key,e);return e;
}
const reqs=[];
let active=true;
function post(command) {
    assert.equal(command.op,'open');
    const req={done(fn){this.success=fn;return this;},fail(fn){this.failure=fn;return this;},always(fn){this.final=fn;return this;}};
    reqs.push(req);return req;
}
root.PrismaPayerV2.mount(element,element('body'),element('payment'),{
    current:()=>active, canOpen:()=>true,post
});
const open=element('.payer-v2-open'),summary=element('.payer-v2-summary'),amount=element('.v3-pending-value');
assert.equal(reqs.length,1);
assert.equal(open.disabled,true);
open.handlers.click();
assert.equal(reqs.length,1,'no duplicate pending read');
reqs[0].success(valid);reqs[0].final();
assert.match(amount.value,/39,00/);
assert.match(summary.value,/Pagador/);
assert.equal(open.disabled,false);
open.handlers.click();
assert.equal(amount.value,'No acreditat','clear old figure while revalidating');
reqs[1].success({...valid,pending:'3900'});reqs[1].final();
assert.equal(amount.value,'No acreditat');
assert.match(summary.value,/No s’ha pogut/);
open.handlers.click();active=false;
reqs[2].success({...valid,pending:999999});reqs[2].final();
assert.equal(amount.value,'No acreditat','late reply cannot write to old view');
console.log('Consulta alumne: payer loading, malformed reply and stale read PASS');
