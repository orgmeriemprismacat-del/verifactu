// node cancellation-modal.cjs < fixture.html (jsdom available in test environment)
const {JSDOM}=require('jsdom');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const {window:w}=new JSDOM(fs.readFileSync(0,'utf8'),{runScripts:'outside-only'});
w.eval(fs.readFileSync(__dirname+'/../public/js/baixa-curs.js','utf8'));
const get=s=>w.document.querySelector(s);
get('.pr-baixa').insertAdjacentHTML('afterend','<details class="pr-baixa-cases"><summary>Gestió de devolucions</summary></details>');
w.PrismaBaixa.init(w.document);
assert(get('[data-show-refunds]').hidden);
assert(get('[value=KEEP]').checked);
assert(!get('[data-mail=KEEP]').hidden);
assert(get('[data-partial]').hidden);
assert(get('#prisma-cancellation-observations').required);
assert(!get('#prisma-cancellation-agreement').hidden);
get('[value=REFUND_TOTAL]').click();
assert(!get('#prisma-cancellation-observations').required);
assert(get('#prisma-cancellation-agreement').hidden);
assert.match(get('[data-guidance]').textContent,/retorn sigui efectiu/);
assert.match(get('[data-reserve]').textContent,/90,00.*Gestió de devolucions/);
assert(!get('[data-reserve]').hidden);
get('[value=REFUND_PARTIAL]').click();
assert(get('#prisma-cancellation-observations').required);
const input=get('#prisma-cancellation-partial');
function set(v){input.value=v;input.dispatchEvent(new w.Event('input',{bubbles:true}));}
for(const v of ['','0','90','100','-3','30.001','1e1']) {
    set(v);
    assert(!input.checkValidity() && !get('[data-student]').hidden);
    assert(get('[data-preview-content]').hidden && !get('[data-preview-warning]').hidden);
    assert.match(get('[data-preview-warning]').textContent,/90,00.*veure el correu/);
    assert(get('[data-reserve]').hidden && !get('[data-reserve]').textContent);
}
for(const v of ['30','30,00','30.0']){
    set(v);
    assert(input.checkValidity());
    assert(!get('[data-preview-content]').hidden && get('[data-preview-warning]').hidden);
    assert.match(get('[data-reserve]').textContent,/30,00.*60,00/);
    assert.match(get('[data-refund-limit]').textContent,/90,00/);
    assert.match(get('[data-rest]').textContent,/60,00/);
    assert.match(get('[data-refund]').textContent,/30,00/);
}
assert(!get('[data-show-refunds]').hidden);
get('[data-show-refunds]').click();
assert(get('.pr-baixa-cases').open && input.value==='30.0');
const cases=get('.pr-baixa-cases');
cases.dataset.reserved='1';
cases.dispatchEvent(new w.Event('baixa-reservations'));
assert(get('.pr-options').closest('fieldset').hidden && input.disabled);
assert(get('[data-student]').hidden && get('[data-reserve]').hidden);
assert(!get('[data-show-refunds]').hidden);
assert.match(get('[data-guidance]').textContent,/diners reservats/);
cases.dataset.reserved='0';
cases.dispatchEvent(new w.Event('baixa-reservations'));
assert(!get('.pr-options').closest('fieldset').hidden && !input.disabled);
assert(!get('[data-student]').hidden && input.value==='30.0');
set('90');
assert(!get('[data-refund]').textContent && !get('[data-rest]').textContent);
set('30');
get('#prisma-cancellation-notify').click();
assert(!get('[data-student]').hidden);
assert.match(get('[data-student] summary').textContent,/desactivat/);
assert(!get('[data-student] + p').hidden);
get('[value=REVIEW]').click();
assert.match(get('[data-guidance]').textContent,/La preparació no bloqueja.*ni retira l’accés.*validar la reserva/);
assert.match(get('[data-reserve]').textContent,/Gestió de devolucions.*90,00.*pendent de decisió/);
assert(get('[data-partial]').hidden);
assert(!get('form')&&!get('[type=submit]'));
console.log('OK baixa DOM');

