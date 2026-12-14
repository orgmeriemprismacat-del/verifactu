// Feed HTML from test-cancellation-transitional-draft-render.php --commands
const fs=require('node:fs');
const {JSDOM}=require('jsdom');
const assert=require('node:assert/strict');
const {window:w}=new JSDOM(fs.readFileSync(0,'utf8'),{runScripts:'outside-only'});
w.eval(fs.readFileSync(__dirname+'/../public/js/baixa-curs.js','utf8'));
const get=s=>w.document.querySelector(s);
const calls=[];
let review=null;
w.confirm=()=>true;
w.PrismaBaixa.init(w.document,(action,payload)=>{
    calls.push({action,payload});
    return {
        done(cb){cb(review || (action==='confirm'?{phase:'COMPLETE'}:{phase:'READY',ticket:'session-ticket'}));return this;},
        fail(){return this;},always(cb){cb();}
    };
});
get('[data-prepare]').click();
assert.equal(calls.length,0);
const edit=(el,value)=>{el.value=value;el.dispatchEvent(new w.Event('input',{bubbles:true}));};
edit(get('#prisma-cancellation-reason'),'Baixa de prova');
review={phase:'REVIEW',prior_invoice:true,invoices:2,review:{
    documents:[{number:'F-1',total:'90.00',role:'ROOT'},{number:'R-<img src=x>',total:'-30.00',role:'RECTIFICATIVE'}],
    issues:['RECTIFIED','SHARED'],refund:3000,keep:6000,hold:0}};
get('[data-prepare]').click();
const result=get('[data-result]');
assert(get('[data-confirm]').hidden);
assert(!result.querySelector('img'));
for (const part of ['factura prèvia','F-1','R-<img src=x>','-30,00','60,00','factura compartida','Ja hi ha rectificatives']) {
    assert(result.textContent.includes(part),part);
}
edit(get('#prisma-cancellation-reason'),'Motiu nou');
assert(!result.querySelector('li'));
review=null;
get('[data-prepare]').click();
assert.equal(calls[0].payload.choice,'NO_PAYMENT');
assert.equal(calls[0].payload.expectedPaid,0);
assert(!get('[data-confirm]').hidden);
edit(get('#prisma-cancellation-observations'),'Observacions');
assert(get('[data-confirm]').hidden);
get('[data-prepare]').click();
get('[data-confirm]').click();
assert.equal(calls.at(-1).payload.ticket,'session-ticket');
assert.equal(calls.at(-1).action,'confirm');
assert(get('[data-confirm]').hidden);
assert(get('fieldset').disabled);
console.log('OK prepare/confirm DOM');
