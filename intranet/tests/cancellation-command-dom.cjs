// Feed HTML from test-cancellation-transitional-draft-render.php --commands
const fs=require('node:fs');
const {JSDOM}=require('jsdom');
const assert=require('node:assert/strict');
const {window:w}=new JSDOM(fs.readFileSync(0,'utf8'),{runScripts:'outside-only'});
w.eval(fs.readFileSync(__dirname+'/../public/js/baixa-curs.js','utf8'));
const get=s=>w.document.querySelector(s);
const calls=[];
let review=null;
const originalPanel=get('.pr-baixa').cloneNode(true);
w.confirm=()=>{throw new Error('Legacy confirmation must not be used');};
w.PrismaBaixa.init(w.document,(action,payload)=>{
    calls.push({action,payload});
    return {
        done(cb){cb(review || (action==='confirm'?{phase:'COMPLETE'}:{phase:'READY',ticket:'session-ticket',draft:{reason:payload.reason,notes:payload.notes,skip:payload.skip,paid:0,choice:'NO_PAYMENT',refund:0}}));return this;},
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
assert(get('[aria-label="Confirmació de baixa"]').textContent.includes('Motiu nou'));
assert(get('[aria-label="Confirmació de baixa"]').textContent.includes('Observacions'));
assert.equal(calls.at(-1).action,'prepare');
get('[data-accept-context]').click();
assert.equal(calls.at(-1).payload.ticket,'session-ticket');
assert.equal(calls.at(-1).action,'confirm');
assert(get('[data-confirm]').hidden);
assert(get('fieldset').disabled);
console.log('OK prepare/confirm DOM');
const panel=originalPanel.cloneNode(true);
delete panel.dataset.ready;
panel.dataset.paid='9000';
const box=w.document.createElement('div');
box.append(panel);
w.document.body.append(box);
panel.querySelector('fieldset').disabled=false;
delete panel.querySelector('fieldset').dataset.locked;
panel.querySelector('fieldset').insertAdjacentHTML('beforeend','<input checked name="prisma-baixa" type="radio" value="REFUND_PARTIAL"><label data-partial><input id="prisma-cancellation-partial"></label>');
let confirmed=false;
w.PrismaBaixa.init(box,(action,payload)=>({
    done(cb){
        if (action==='resume') cb({phase:'APPROVED',ticket:'bound',draft:{
            reason:'Baixa',notes:'',skip:false,paid:9000,choice:'REFUND_PARTIAL',refund:3000}});
        else {
            assert.equal(action,'confirm');
            assert.deepEqual(Object.keys(payload),['ticket']);
            assert.equal(payload.ticket,'bound');
            confirmed=true;
            cb({phase:'COMPLETE'});
        }
        return this;
    },fail(){return this;},always(cb){cb();}
}));
panel.querySelector('[data-resume]').click();
assert(panel.querySelector('fieldset').disabled);
assert(!panel.querySelector('[data-confirm]').hidden);
panel.querySelector('[data-confirm]').click();
assert(!confirmed);
panel.querySelector('[data-accept-context]').click();
assert(confirmed);
console.log('OK approved cancellation resume DOM');

for (const [choice,refund,expected] of [
    ['KEEP',0,'90,00'],
    ['REFUND_TOTAL',9000,'90,00'],
    ['REFUND_PARTIAL',3000,'60,00'],
    ['REVIEW',0,'90,00'],
    ['REFUND_PARTIAL',9000,null],
    ['REFUND_TOTAL',3000,null],
    ['KEEP',100,null],
    ['UNKNOWN',0,null]
]) {
    const node=originalPanel.cloneNode(true);
    delete node.dataset.ready;
    node.dataset.paid='9000';
    const host=w.document.createElement('div');
    host.append(node);
    w.document.body.append(host);
    const fieldset=node.querySelector('fieldset');
    fieldset.disabled=false;
    delete fieldset.dataset.locked;
    for (const key of ['KEEP','REFUND_TOTAL','REFUND_PARTIAL','REVIEW','UNKNOWN']) {
        fieldset.insertAdjacentHTML('beforeend','<input name="prisma-baixa" type="radio" value="'+key+'">');
    }
    fieldset.querySelector('input[value="KEEP"]').checked=true;
    if (!node.querySelector('#prisma-cancellation-partial')) fieldset.insertAdjacentHTML('beforeend','<label data-partial><input id="prisma-cancellation-partial"></label>');
    let confirmations=0;
    w.PrismaBaixa.init(host,(action,payload)=>({
        done(cb){
            if (action==='confirm') { confirmations++; cb({phase:'COMPLETE'}); }
            else cb({phase:'APPROVED',ticket:'bound',draft:{reason:'Baixa',notes:'Acord',skip:false,paid:9000,choice,refund}});
            return this;
        },fail(){return this;},always(cb){cb();}
    }));
    node.querySelector('[data-resume]').click();
    const button=node.querySelector('[data-confirm]');
    assert.equal(button.hidden,expected===null,choice);
    if (expected!==null) {
        assert(node.querySelector('[data-result]').textContent.includes(expected),choice);
        button.click();
        assert(node.querySelector('[aria-label="Confirmació de baixa"]').textContent.includes(expected),choice);
        node.querySelector('[data-cancel-context]').click();
        assert.equal(confirmations,0);
        button.click();
        node.querySelector('[data-accept-context]').click();
        assert.equal(confirmations,1);
    } else {
        button.click();
        node.querySelector('[data-accept-context]').click();
        assert.equal(confirmations,0);
    }
    host.remove();
}
console.log('OK server decision messages and confirmation guards');


// A confirmation can commit before the transport response fails. Only resume
// the existing ticket; never allow a new preparation while the result is uncertain.
const failed=originalPanel.cloneNode(true);
delete failed.dataset.ready;
const recoveryHost=w.document.createElement('div'); recoveryHost.append(failed); w.document.body.append(recoveryHost);
const recoveryCalls=[];
const recoveryDraft={reason:'Motiu',notes:'',skip:true,paid:0,refund:0,choice:'NO_PAYMENT'};
w.PrismaBaixa.init(recoveryHost,(action,payload)=>{
    recoveryCalls.push({action,payload});
    const response=action==='prepare'?{phase:'READY',ticket:'same',draft:recoveryDraft}
        : {phase:'BLOCKING_PAY',ticket:'same',draft:recoveryDraft};
    return {done(cb){if(action!=='confirm') cb(response); return this;},
        fail(cb){if(action==='confirm') cb({});return this;},always(cb){cb();}};
});
failed.querySelector('#prisma-cancellation-reason').value='Motiu';
failed.querySelector('[data-prepare]').click();
failed.querySelector('[data-confirm]').click();
failed.querySelector('[data-accept-context]').click();
assert(failed.querySelector('[data-prepare]').hidden);
assert(failed.querySelector('fieldset').disabled);
assert(failed.querySelector('[data-confirm]').hidden);
failed.querySelector('[data-resume]').click();
assert.equal(recoveryCalls.at(-1).action,'resume');
assert(!failed.querySelector('[data-confirm]').hidden);
assert.match(failed.querySelector('[data-confirm]').textContent,/mateixa baixa/);
console.log('OK ambiguous confirmation recovery DOM');

// Once academic ACK is durable, the original paid amount may no longer
// match WEB. A notification-only ticket does not need a new money draft.
const finish=originalPanel.cloneNode(true);
delete finish.dataset.ready;
const finishHost=w.document.createElement('div'); finishHost.append(finish); w.document.body.append(finishHost);
const finishCalls=[];
w.PrismaBaixa.init(finishHost,(action,payload)=>{
    finishCalls.push({action,payload});
    return {done(cb){cb(action==='resume'?{phase:'FINALIZING',ticket:'notify-only'}:{phase:'COMPLETE'});return this;},
        fail(){return this;},always(cb){cb();}};
});
finish.querySelector('[data-resume]').click();
assert(finish.querySelector('[data-prepare]').hidden);
assert(!finish.querySelector('[data-confirm]').hidden);
finish.querySelector('[data-confirm]').click();
assert.match(finish.querySelector('[aria-label="Confirmació de baixa"]').textContent,/Només es completarà el registre dels avisos/);
finish.querySelector('[data-accept-context]').click();
assert.equal(finishCalls.at(-1).action,'confirm');
assert.equal(finishCalls.at(-1).payload.ticket,'notify-only');
assert.match(finish.querySelector('[data-result]').textContent,/Baixa acadèmica registrada/);
console.log('OK notification-only recovery DOM');

// A reopened modal restores the persisted fiscal review as historical context,
 // never as a new authorization or confirmation ticket.
const stored=originalPanel.cloneNode(true);
delete stored.dataset.ready;
const storedHost=w.document.createElement('div'); storedHost.append(stored); w.document.body.append(storedHost);
w.PrismaBaixa.init(storedHost,(action,payload)=>({
    done(cb){
        assert.equal(action,'resume');
        cb({phase:'REVIEW',ticket:'not-confirmable',draft:recoveryDraft,review_stored:true,
            prior_invoice:true,invoices:1,review:{documents:[{role:'ROOT',number:'F-1',total:'90.00'}],
                issues:['CLASSIFY'],refund:0,keep:0,hold:0}});
        return this;
    },fail(){return this;},always(cb){cb();}
}));
stored.querySelector('[data-resume]').click();
const storedResult=stored.querySelector('[data-result]');
assert.match(storedResult.textContent,/última comprovació desada/);
assert.match(storedResult.textContent,/F-1/);
assert.match(storedResult.textContent,/rectificativa/);
assert(stored.querySelector('[data-confirm]').hidden);
assert(!stored.querySelector('[data-prepare]').hidden);
console.log('OK persisted review resume DOM');
