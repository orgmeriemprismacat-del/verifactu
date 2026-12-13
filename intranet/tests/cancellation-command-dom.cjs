// Feed HTML from test-cancellation-transitional-draft-render.php --commands
const fs=require('node:fs');
const {JSDOM}=require('jsdom');
const assert=require('node:assert/strict');
const {window:w}=new JSDOM(fs.readFileSync(0,'utf8'),{runScripts:'outside-only'});
w.eval(fs.readFileSync(__dirname+'/../public/js/baixa-curs.js','utf8'));
const get=s=>w.document.querySelector(s);
const calls=[];
w.confirm=()=>true;
w.PrismaBaixa.init(w.document,(action,payload)=>{
    calls.push({action,payload});
    return {
        done(cb){cb(action==='confirm'?{phase:'COMPLETE'}:{phase:'READY',ticket:'session-ticket'});return this;},
        fail(){return this;},always(cb){cb();}
    };
});
get('[data-prepare]').click();
assert.equal(calls.length,0);
const edit=(el,value)=>{el.value=value;el.dispatchEvent(new w.Event('input',{bubbles:true}));};
edit(get('#prisma-cancellation-reason'),'Baixa de prova');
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
