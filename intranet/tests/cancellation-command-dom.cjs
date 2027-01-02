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
        done(cb){cb(review || (action==='confirm'?{ok:true,phase:'COMPLETE'}:{ok:true,phase:'READY',ticket:'1'.repeat(64),draft:{reason:payload.reason,notes:payload.notes,skip:payload.skip,paid:0,choice:'NO_PAYMENT',refund:0,keep:0,hold:0}}));return this;},
        fail(){return this;},always(cb){cb();}
    };
});
get('[data-prepare]').click();
assert.equal(calls.length,0);
const edit=(el,value)=>{el.value=value;el.dispatchEvent(new w.Event('input',{bubbles:true}));};
edit(get('#prisma-cancellation-reason'),'Baixa de prova');
review={ok:true,phase:'REVIEW',prior_invoice:true,invoices:2,review:{
    documents:[{number:'F-1',total:'90.00',role:'ROOT'},{number:'R-<img src=x>',total:'-30.00',role:'RECTIFICATIVE'}],
    issues:['RECTIFIED','SHARED'],refund:3000,keep:6000,hold:0}};
get('[data-prepare]').click();
const result=get('[data-result]');
assert(get('[data-confirm]').hidden);
assert(!result.querySelector('img'));
assert.match(get('[data-documents]').textContent,/Factura F-1.*90,00.*Emesa abans del cobrament/);
assert.match(get('[data-documents]').textContent,/Rectificativa R-<img src=x>.*-30,00/);
assert(!get('[data-documents]').querySelector('img'));
assert(!get('[data-tax]').hidden && get('[data-tax]').textContent.includes('rectificatives'));
for (const [issue,route] of [['EXCESS','money'],['PAID_WITHOUT_INVOICE','invoice']]) {
    const saved=review.review.issues;
    review.review.issues=[issue];
    get('[data-prepare]').click();
    assert.equal(result.querySelector('[data-baixa-review]').dataset.baixaReview,route);
    assert(get('[data-confirm]').hidden);
    review.review.issues=saved;
}
get('[data-prepare]').click();
for (const part of ['factura prèvia','F-1','R-<img src=x>','-30,00','60,00','factura compartida','Ja hi ha rectificatives']) {
    assert(result.textContent.includes(part),part);
}
review.review.documents=[
    {number:'F-1',total:'30.00',role:'ROOT',scope:'member'},
    {number:'F-2',total:'140.00',role:'ROOT',scope:'unattributed'}
];
review.review.issues=['MULTIPLE','SHARED','INSTALMENTS'];
get('[data-prepare]').click();
for (const el of [result,get('[data-documents]')]) {
    assert.match(el.textContent,/Part de la matrícula.*30,00/);
    assert.match(el.textContent,/sense atribució individual.*140,00/);
    assert(!el.textContent.includes('Emesa abans del cobrament'));
}
assert.match(result.textContent,/factura prèvia/);
assert.match(result.textContent,/fraccions/);
assert(get('[data-tax]').classList.contains('pr-pending'));
edit(get('#prisma-cancellation-reason'),'Motiu nou');
assert.equal(get('[data-documents]').childElementCount,2);
for (const line of get('[data-documents]').children) assert.equal(line.textContent.match(/Última comprovació desada/g)?.length,1);
assert(get('[data-web-invoice-placeholder]').hidden);
assert(get('[data-tax]').hidden);
assert(!result.querySelector('li'));
review=null;
get('[data-prepare]').click();
assert.equal(get('[data-documents]').childElementCount,0);
assert(!get('[data-web-invoice-placeholder]').hidden);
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
assert.equal(calls.at(-1).payload.ticket,'1'.repeat(64));
assert.equal(calls.at(-1).action,'confirm');
assert(get('[data-confirm]').hidden);
assert(get('fieldset').disabled);
console.log('OK prepare/confirm DOM');
const panel=originalPanel.cloneNode(true);
delete panel.dataset.ready;
panel.dataset.paid='9000';
const box=w.document.createElement('div');
const linkedCases=w.document.createElement('details');
linkedCases.className='pr-baixa-cases';
linkedCases.dataset.reserved='1';
box.append(panel,linkedCases);
w.document.body.append(box);
panel.querySelector('fieldset').disabled=false;
delete panel.querySelector('fieldset').dataset.locked;
panel.querySelector('fieldset').insertAdjacentHTML('beforeend','<input checked name="prisma-baixa" type="radio" value="REFUND_PARTIAL"><label data-partial><input id="prisma-cancellation-partial"></label>');
let confirmed=false;
w.PrismaBaixa.init(box,(action,payload)=>({
    done(cb){
        if (action==='resume') cb({ok:true,phase:'APPROVED',ticket:'2'.repeat(64),draft:{
            reason:'Baixa',notes:'',skip:false,paid:9000,choice:'REFUND_PARTIAL',refund:3000,keep:6000,hold:0}});
        else {
            assert.equal(action,'confirm');
            assert.deepEqual(Object.keys(payload),['ticket']);
            assert.equal(payload.ticket,'2'.repeat(64));
            confirmed=true;
            cb({ok:true,phase:'COMPLETE'});
        }
        return this;
    },fail(){return this;},always(cb){cb();}
}));
assert(panel.querySelector('[data-prepare]').hidden);
assert(!panel.querySelector('[data-resume]').disabled);
edit(panel.querySelector('#prisma-cancellation-reason'),'Baixa');
edit(panel.querySelector('#prisma-cancellation-partial'),'30');
panel.querySelector('[data-prepare]').click();
assert(!confirmed);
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
            if (action==='confirm') { confirmations++; cb({ok:true,phase:'COMPLETE'}); }
            else cb({ok:true,phase:'APPROVED',ticket:'2'.repeat(64),draft:{reason:'Baixa',notes:'Acord',skip:false,paid:9000,choice,refund,keep:choice==='REVIEW'?0:9000-refund,hold:choice==='REVIEW'?9000:0}});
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
const recoveryDraft={reason:'Motiu',notes:'',skip:true,paid:0,refund:0,keep:0,hold:0,choice:'NO_PAYMENT'};
w.PrismaBaixa.init(recoveryHost,(action,payload)=>{
    recoveryCalls.push({action,payload});
    const response=action==='prepare'?{ok:true,phase:'READY',ticket:'3'.repeat(64),draft:recoveryDraft}
        : {ok:true,phase:'BLOCKING_PAY',ticket:'3'.repeat(64),draft:recoveryDraft};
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
    return {done(cb){cb(action==='resume'?{ok:true,phase:'FINALIZING',ticket:'4'.repeat(64)}:{ok:true,phase:'COMPLETE'});return this;},
        fail(){return this;},always(cb){cb();}};
});
finish.querySelector('[data-resume]').click();
assert(finish.querySelector('[data-prepare]').hidden);
assert(!finish.querySelector('[data-confirm]').hidden);
finish.querySelector('[data-confirm]').click();
assert.match(finish.querySelector('[aria-label="Confirmació de baixa"]').textContent,/Només es completarà el registre dels avisos/);
finish.querySelector('[data-accept-context]').click();
assert.equal(finishCalls.at(-1).action,'confirm');
assert.equal(finishCalls.at(-1).payload.ticket,'4'.repeat(64));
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
        cb({ok:true,phase:'REVIEW',ticket:'not-confirmable',draft:recoveryDraft,review_stored:true,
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

// A failed signed application is ambiguous until the same pending case is read back.
const signedPanel=originalPanel.cloneNode(true);
delete signedPanel.dataset.ready;
signedPanel.dataset.paid='9000';
const signedHost=w.document.createElement('div');
const signedCases=w.document.createElement('details');
signedCases.className='pr-baixa-cases';
signedHost.append(signedPanel,signedCases);
w.document.body.append(signedHost);
const signedGet=selector=>signedPanel.querySelector(selector);
signedGet('fieldset').insertAdjacentHTML('beforeend','<input name="prisma-baixa" type="radio" value="REFUND_TOTAL" checked>');
const applicationTicket='e'.repeat(64);
let resumedTicket=applicationTicket;
let rectificationPresent=false;
let autoPresent=false, fiscalLocked=false, authorityPreflight=null, documentPreflight=null;
const sent=[];
w.PrismaBaixa.init(signedHost,(action,payload)=>{
    sent.push(action);
    return {
        done(cb){
            if (action==='resume') cb({ok:true,phase:'REVIEW',ticket:resumedTicket,
                approval_enabled:true,review_stored:true,fiscal_intent_locked:fiscalLocked,withdrawal_reference:'CANCEL-'+'b'.repeat(32),
                draft:{...recoveryDraft,paid:9000,refund:9000,choice:'REFUND_TOTAL'},
                review:{issues:[rectificationPresent?'RECTIFIED':'CLASSIFY','APPROVAL'],
                    documents:[{role:'ROOT',number:'F-1',total:'90.00'},...(rectificationPresent?[{role:'RECTIFICATIVE',number:'R-1',total:'-90.00'}]:[])],
                    pay_clear:true,refund:9000,keep:0,hold:0, ...(autoPresent?{native_fiscal_check:rectificationPresent?'DOCUMENTED':
                        documentPreflight==='MANUAL_REVIEW'?'REQUIRED':documentPreflight==='UNVERIFIED'?'SCOPE':'AUTO'}:{}),
                    ...(documentPreflight!==null?{fiscal_auto_document:documentPreflight}:{}),
                    ...(authorityPreflight!==null?{fiscal_auto_preflight:authorityPreflight}:{})}});
            return this;
        },
        fail(cb){if(action==='apply_signed'){assert.equal(payload.ticket,applicationTicket);cb({});}return this;},
        always(cb){cb();}
    };
});
signedGet('[data-resume]').click();
assert.equal(signedGet('[data-result] details button'),null);
assert.match(signedGet('[data-result]').textContent,/falta la resolució fiscal/);
rectificationPresent=true;
signedGet('[data-resume]').click();
assert.match(signedGet('[data-result]').textContent,/No consta bloqueig CURS.*no acredita que es pugui cobrar/);
const previousApply=signedGet('[data-baixa-apply]');
assert(!previousApply.disabled);
// A concurrent reservation may arrive after the review was already displayed.
signedCases.dataset.reserved='1';
signedCases.dispatchEvent(new w.Event('baixa-reservations'));
assert(previousApply.disabled && signedGet('[data-prepare]').hidden);
assert.match(signedGet('[data-baixa-reservation-warning]').textContent,/recupera la preparació/);
previousApply.dispatchEvent(new w.MouseEvent('click',{bubbles:true}));
assert.deepEqual(sent,['resume','resume']);
signedCases.dataset.reserved='0';
signedCases.dispatchEvent(new w.Event('baixa-reservations'));
assert(previousApply.disabled);
signedGet('[data-resume]').click();
assert(!signedGet('[data-baixa-apply]').disabled);
assert(!signedGet('[data-baixa-reservation-warning]'));
signedGet('[data-baixa-apply]').click();
assert(signedGet('[data-prepare]').hidden && signedGet('fieldset').disabled);
resumedTicket='f'.repeat(64);
signedGet('[data-resume]').click();
assert(signedGet('[data-prepare]').hidden && signedGet('fieldset').disabled);
resumedTicket=applicationTicket;
signedGet('[data-resume]').click();
assert(!signedGet('[data-prepare]').hidden && !signedGet('fieldset').disabled);
assert(signedGet('[data-confirm]').hidden);
assert.deepEqual(sent,['resume','resume','resume','apply_signed','resume','resume']);
console.log('OK recovery after unconfirmed signed application');
rectificationPresent=false;autoPresent=true;
authorityPreflight={ready:false,reason:'AL012_FISCAL_UC074_ROLES_CONFIG',message:'Cal revisar els rols fiscals UC074.'};
const sentBefore=sent.length;
signedGet('[data-resume]').click();
assert.equal(signedGet('[data-baixa-apply]'),null);
assert.match(signedGet('[data-result]').textContent,/Cal revisar els rols fiscals UC074/);
assert.match(signedGet('[data-tax]').textContent,/Emissió pendent de resoldre el bloqueig fiscal/);
assert(!signedGet('[data-prepare]').hidden && !signedGet('fieldset').disabled);
assert.deepEqual(sent.slice(sentBefore),['resume']);
authorityPreflight={ready:true};
signedGet('[data-resume]').click();
console.log('OK automatic rectification capability block and recovery DOM');
const beforeShape=sent.length;
documentPreflight='MANUAL_REVIEW';authorityPreflight=null;
signedGet('[data-resume]').click();
assert.equal(signedGet('[data-baixa-apply]'),null);
assert.match(signedGet('[data-result]').textContent,/no està dins l’abast de la rectificació automàtica/);
assert.equal(signedGet('[data-result] a[href*="#rectify="]').getAttribute('href'),'/facturacio/factures/crear-factura-manual/#rectify=F-1');
assert(!signedGet('[data-prepare]').hidden && !signedGet('fieldset').disabled);
documentPreflight='UNVERIFIED';
signedGet('[data-resume]').click();
assert.equal(signedGet('[data-baixa-apply]'),null);
assert.equal(signedGet('[data-result] a[href*="#rectify="]'),null);
assert.match(signedGet('[data-result]').textContent,/No s’ha pogut verificar la factura original/);
documentPreflight=null;authorityPreflight={ready:true};
signedGet('[data-resume]').click();
assert.deepEqual(sent.slice(beforeShape),['resume','resume','resume']);
console.log('OK document preflight manual navigation, unverified scope and recovery DOM');
assert.match(signedGet('[data-tax]').textContent,/Rectificativa prevista.*-90,00/);
assert.match(signedGet('[data-baixa-apply]').textContent,/Confirma la decisió i emet/);
signedGet('[data-baixa-apply]').click();
assert(signedGet('fieldset').disabled);
fiscalLocked=true;rectificationPresent=true;
signedGet('[data-resume]').click();
assert(signedGet('fieldset').disabled && signedGet('[data-prepare]').hidden);
assert.match(signedGet('[data-result]').textContent,/tramitació fiscal iniciada/);
assert.match(signedGet('[data-baixa-apply]').textContent,/Recupera i aplica/);
console.log('OK explicit fiscal confirmation and frozen intent recovery DOM');


const preparing=originalPanel.cloneNode(true);
delete preparing.dataset.ready;
const draftHost=w.document.createElement('div');draftHost.append(preparing);w.document.body.append(draftHost);
let availability='unverified';
w.PrismaBaixa.init(draftHost,action=>({
    done(cb){
        assert.equal(action,'resume');
        cb({ok:true,phase:'PREPARING',draft:recoveryDraft,sif_status:availability});
        return this;
    },fail(){return this;},always(cb){cb();}
}));
const draftResult=preparing.querySelector('[data-result]');
preparing.querySelector('[data-resume]').click();
assert.match(draftResult.textContent,/No s’ha pogut verificar l’expedient/);
assert(draftResult.classList.contains('alert-danger'));
assert(preparing.querySelector('[data-confirm]').hidden);
assert(preparing.querySelector('#prisma-cancellation-notify').checked);
availability='absent';
preparing.querySelector('[data-resume]').click();
assert.match(draftResult.textContent,/Encara no hi ha expedient/);
assert(!draftResult.classList.contains('alert-danger'));
assert(preparing.querySelector('[data-confirm]').hidden);
console.log('OK WEB draft and independent SIF status recovery');

for (const mode of ['lost','different','denied','unavailable','malformed','APPROVED','BLOCKING_PAY','COMPLETE']) {
    const node=originalPanel.cloneNode(true);
    delete node.dataset.ready;
    const host=w.document.createElement('div'); host.append(node); w.document.body.append(host);
    const actions=[];
    w.PrismaBaixa.init(host,(action,payload)=>{
        actions.push(action);
        const draft={...recoveryDraft,skip:node.querySelector('#prisma-cancellation-notify').checked,
            reason:mode==='different'?'Anterior':'Actual'};
        return {
            done(cb){
                if(action==='prepare' && mode==='malformed') cb(null);
                if(action==='resume' && mode!=='unavailable'){
                    assert.equal(Object.keys(payload).length,0);
                    cb({ok:true,phase:mode===mode.toUpperCase()?mode:'REVIEW',draft,review:{documents:[],issues:['PAY_PERMISSION'],pay_clear:false}});
                }
                return this;
            },
            fail(cb){
                if(mode==='denied') cb({status:403,responseJSON:{message:'Denegat'}});
                else if(mode==='unavailable'||(action==='prepare' && mode!=='malformed')) cb({status:502});
                return this;
            },always(cb){cb();}
        };
    });
    const field=node.querySelector('#prisma-cancellation-reason');
    field.value='Actual';
    node.querySelector('[data-prepare]').click();
    assert.deepEqual(actions,mode==='denied'?['prepare']:['prepare','resume']);
    assert.equal(field.value,'Actual');
    assert(node.querySelector('[data-confirm]').hidden);
    const message=node.querySelector('[data-result]').textContent;
    if(mode==='lost'||mode==='malformed') assert.match(message,/mateixa preparació.*PAY no autoritzada/);
    if(mode===mode.toUpperCase()){
        assert(node.querySelector('fieldset').disabled);
        assert(node.querySelector('[data-prepare]').hidden);
        assert(!node.querySelector('[data-resume]').disabled);
        assert.match(message,/avançat|completada/);
    }
    if(mode==='different') assert.match(message,/mantenen els canvis/);
    if(mode==='denied') assert.equal(message,'Denegat');
}
console.log('OK single recovery after lost prepare, no replay or overwrite');

for(const phase of ['READY','APPROVED']){
    const node=originalPanel.cloneNode(true);
    delete node.dataset.ready;
    const host=w.document.createElement('div');
    host.className='modal-body';
    host.append(node);
    host.insertAdjacentHTML('beforeend','<p data-baixa-pay-state>Estat anterior</p>');
    w.document.body.append(host);
    const history=host.querySelector('[data-baixa-pay-state]');
    const result=node.querySelector('[data-result]');
    const resume=node.querySelector('[data-resume]');
    const confirm=node.querySelector('[data-confirm]');
    let check;
    w.PrismaBaixa.init(host,action=>({
        done(cb){
            assert.equal(action,'resume');
            cb({ok:true,phase,draft:recoveryDraft,ticket:'5'.repeat(64),
                withdrawal_reference:'CANCEL-'+'c'.repeat(32),pay_check:check});
            return this;
        },fail(){return this;},always(cb){cb();}
    }));
    for (check of [undefined,{pay_clear:true,issues:['PAY_LINK']},{pay_clear:false,issues:['PAY_BLOCKED']},
        {pay_clear:false,issues:['PAY_UNAVAILABLE'],pay_diagnostic:{reason:'INTRA_ACL_UNAVAILABLE',reference:'a'.repeat(16)}}]) {
        resume.click();
        assert(confirm.hidden);
        assert.match(resume.textContent,/comprovar PAY/);
        assert.doesNotMatch(result.textContent,/Confirmar (tramitarà|bloquejarà)/);
        if(check?.issues.includes('PAY_BLOCKED')) assert.match(history.textContent,/Bloqueig CURS/);
    }
    assert.match(history.textContent,/INTRA_ACL_UNAVAILABLE/);
    assert.match(result.textContent,/aaaaaaaaaaaaaaaa/);
    check={pay_clear:true,issues:[]};
    resume.click();
    assert(!confirm.hidden);
    assert.match(history.textContent,/No consta bloqueig/);
    assert.doesNotMatch(result.textContent,/INTRA_ACL_UNAVAILABLE/);
}
console.log('OK resumed READY and APPROVED require current PAY evidence, history follows recheck');

for(const cents of [0,4500]){
    const node=originalPanel.cloneNode(true);
    node.dataset.specialist='1';
    const host=w.document.createElement('div');
    host.append(node);
    w.document.body.append(host);
    const find=selector=>node.querySelector(selector);
    const actions=[];
    const ticket='a'.repeat(64);
    const receipt={ok:true,phase:'COMPLETE',notice_states:{ALUMNE:'PENDING',TUTOR:'FAILED'},specialist_cases:{
        STUDENT:{case_id:null,cents:0},
        ENTITY:{case_id:cents?'11111111-2222-4333-8444-555555555555':null,cents}
    }};
    w.PrismaBaixa.init(host,(action,payload)=>({
        done(cb){
            actions.push([action,payload.ticket]);
            cb(actions.length===1 ? {ok:true,phase:'SPECIALIST_READY',owner:'USOC',ticket,draft:recoveryDraft,
                partitions:[{payer_role:'ALUMNE',receipt_cents:0,receipt_lots:0,documents:0},
                    {payer_role:'ENTITAT',receipt_cents:cents,receipt_lots:cents?1:0,documents:cents?1:0}]} : receipt);
            return this;
        },fail(){return this;},always(cb){cb();}
    }));
    find('[data-resume]').click();
    assert.equal(find('[data-confirm]').hidden,false);
    find('[data-confirm]').click();
    assert.match(find('[aria-label="Confirmació de baixa"] p').textContent,cents?/ENTITAT.*45,00/:/No s’obrirà cap expedient/);
    find('[data-accept-context]').click();
    const recorded=find('[data-result]').textContent;
    assert.match(recorded,cents?/Entitat USOC.*45,00.*reservats/:/no ha obert cap expedient/);
    assert.doesNotMatch(recorded,/11111111/);
    assert.match(recorded,/Pendent d’enviament.*Error d’enviament/);
    assert.equal(find('[data-resume]').hidden,false);
    assert.equal(find('[data-resume]').textContent,'Actualitza els avisos');
    receipt.notice_states={ALUMNE:'SENT',TUTOR:'unexpected@example.org'};
    find('[data-resume]').click();
    assert.match(find('[data-result]').textContent,/Acceptat pel servidor de correu.*Estat d’enviament no verificat/);
    assert.doesNotMatch(find('[data-result]').textContent,/unexpected|Pendent d’enviament/);
    assert.deepEqual(actions,[['resume',undefined],['confirm',ticket],['resume',undefined]]);
    host.remove();
}
console.log('OK specialist confirmation and replay with and without entity funds');

{
    const node=originalPanel.cloneNode(true);
    node.dataset.specialist='1';
    const host=w.document.createElement('div');
    host.append(node);
    w.document.body.append(host);
    const prepare=node.querySelector('[data-prepare]');
    prepare.setAttribute('data-usoc-quotas','');
    const student={payer_role:'ALUMNE',total_cents:1000,paid_cents:0,pending_cents:1000,invoice_issued:true,refund_authorized:false};
    const entity={...student,payer_role:'ENTITAT',paid_cents:800,pending_cents:200};
    let quotas=[student,entity];
    const requests=[];
    w.PrismaBaixa.init(host,(action,payload)=>({
        done(cb){
            requests.push([action,JSON.parse(JSON.stringify(payload))]);
            cb({ok:true,phase:'SPECIALIST_REVIEW',owner:'USOC',partitions:[],quotas});
            return this;
        },fail(){return this;},always(cb){cb();}
    }));
    prepare.click();
    assert.deepEqual(requests,[['prepare',{expectedPaid:0,quotasOnly:true}]]);
    assert.match(node.querySelector('[data-result]').textContent,/Quota de l’alumne.*Quota de l’entitat USOC.*8.00/);
    for(quotas of [[entity,entity],[student,null],[student,{...entity,refund_authorized:true}],[{...student,paid_cents:1000,pending_cents:0},entity]]){
        prepare.click();
        assert.match(node.querySelector('[data-result]').textContent,/No s’han pogut verificar/);
        assert.equal(node.querySelector('[data-confirm]').hidden,true);
    }
    host.remove();
}
console.log('OK scoped USOC read-only preview rejects inconsistent quota pairs');
