const fs=require('node:fs');
const {JSDOM}=require('jsdom');
const assert=require('node:assert/strict');
const {window:w}=new JSDOM(fs.readFileSync(0,'utf8'),{runScripts:'outside-only'});
w.eval(fs.readFileSync(__dirname+'/../public/js/baixa-curs.js','utf8'));
const get=selector=>w.document.querySelector('.pr-baixa '+selector);
const calls=[];
let response;
w.PrismaBaixa.init(w.document,(action,payload)=>{
    calls.push(action);
    return {done(cb){cb(response);return this;},fail(){return this;},always(cb){cb();}};
});
const draft=get('[data-registered-draft]');
assert(draft.hidden && get('fieldset').disabled);
assert(!get('[data-prepare]') && get('[data-confirm]').hidden);
assert(w.document.querySelector('.pr-baixa').textContent.includes('Motiu <registrat>'));
assert(!get('registrat'));
const ticket='a'.repeat(64);
const saved={paid:9000,choice:'REFUND_PARTIAL',refund:3000,keep:6000,hold:0,
    reason:'Motiu original',notes:'Acord',skip:true};
for (const [phase, label] of [['BLOCKING_PAY',/PAY/],['MOODLE_REVIEW',/Moodle/],['FINALIZING',/avisos/]]) {
    response={ok:true,phase,ticket,...(phase==='FINALIZING'?{}:{draft:saved})};
    get('[data-resume]').click();
    assert.equal(draft.hidden,phase==='FINALIZING');
    assert(get('fieldset').disabled && !get('[data-confirm]').hidden);
    assert.match(get('[data-confirm]').textContent,label);
    if (!draft.hidden) {
        assert(get('[value=REFUND_PARTIAL]').checked);
        assert.equal(get('#prisma-cancellation-partial').value,'30.00');
        assert.equal(get('#prisma-cancellation-reason').value,saved.reason);
    }
    get('[data-confirm]').click();
    assert.match(get('[aria-label="Confirmació de baixa"] h3').textContent,label);
    get('[data-cancel-context]').click();
}
response={ok:true,phase:'COMPLETE'};
get('[data-resume]').click();
assert(draft.hidden && get('[data-confirm]').hidden);
assert.deepEqual(calls,['resume','resume','resume','resume']);
console.log('OK registered cancellation recovery, PAY, Moodle and notifications');
response={ok:true,phase:'COMPLETE',recorded_decision:saved,expects_case:true,
    withdrawal_reference:'CANCEL-'+'b'.repeat(32),notice_states:{},tutor_notice_expected:true};
get('[data-resume]').click();
const result=get('[data-result]');
assert.match(result.textContent,/Motiu original.*Desactivat.*TutoriaEstat d’enviament no verificat/);
assert.equal(get('[data-resume]').textContent,'Actualitza els avisos');
response.notice_states={RESGUARD:'SENT_QA',TUTOR:'SENDING',RESGUARD_TUTOR:'PENDING',INSCRIPCIONS:'CANCELLED'};
get('[data-resume]').click();
assert.match(result.textContent,/Motiu original.*Desactivat.*prova acceptat.*cancel·lat.*conciliació.*Pendent d’enviament/);
assert(get('[data-confirm]').hidden && calls.length===6 && calls.every(action=>action==='resume'));
console.log('OK ordinary receipt refresh, unavailable status, suppression and QA');
