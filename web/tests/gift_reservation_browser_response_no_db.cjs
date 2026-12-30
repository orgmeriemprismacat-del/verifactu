const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const src = fs.readFileSync(path.join(__dirname, '../public/js1619773569/mostrarRegal.min.js'), 'utf8');
const script = src.slice(src.indexOf('let giftReservationBusy = false;'), src.indexOf('// UC-087:', src.indexOf('let giftReservationBusy = false;')));
assert.ok(script.includes('function enviarInscripcioRegal()'));
function fixture() {
    const state = { calls: 0, hidden: 0, disabled: false, messages: [], nav: [], posts: [] };
    const $ = sel => ({
        val: () => 'fixture', prop: (key, value) => { if (key === 'disabled') state.disabled = value; },
        modal: value => { if (sel === '#modalLoading' && value === 'hide') state.hidden++; }
    });
    $.ajax = options => {
        state.calls++; assert.equal(options.method, 'POST'); assert.equal(options.timeout, 60000);
        const handle = { done(f) { state.done = f; return handle; }, fail(f) { state.fail = f; return handle; } };
        return handle;
    };
    const ctx = vm.createContext({
        $, validarDocumentRegal: () => '', dadesDocumentRegal: () => ({dni:'fixture'}),
        domini:'https://web-dev.prisma.cat/', PrismaPostalAddress:{country:()=>'ES'},
        codiCurs:'fixture', giftPreviewToken:'fixture', estilRegal:'estil-1',
        formAfort_PerQqui:'fixture', formAfort_DeQui:'fixture', formAfort_Dedicatoria:'',
        PrismaPay:{url:p=>'https://pay-dev.prisma.cat'+p},
        mostrarModalError:m=>state.messages.push(m),
        window:{location:{replace:p=>state.nav.push(p)}},
        document:{body:{appendChild(){}},createElement(tag){return tag==='form'
            ? {inputs:[],appendChild(i){this.inputs.push(i);},submit(){state.posts.push(this);}} : {};}}
    });
    vm.runInContext(script,ctx);
    state.send = () => vm.runInContext('enviarInscripcioRegal()',ctx);
    return state;
}
const header = (status, values={}) => ({status,getResponseHeader:k=>values[k]||null});
const ref = '0123456789abcdef';
let s = fixture();
s.send(); s.send(); assert.equal(s.calls,1,'in-flight duplicate suppressed');
s.fail(header(503,{'X-Prisma-Gift-Reservation-Incident':ref}));
assert.equal(s.hidden,1); assert.equal(s.disabled,true); assert.match(s.messages[0],new RegExp(ref)); assert.equal(s.nav.length,0);
s.send(); assert.equal(s.calls,1,'uncertain result cannot be re-submitted');
for (const status of [0,400,409,500,503]) {
    s=fixture(); s.send(); s.fail(header(status,{'X-Prisma-Gift-Reservation-Incident':'<script>bad</script>'}));
    assert.equal(s.hidden,1); assert.equal(s.disabled,true); assert.ok(!s.messages[0].includes('<script>')); assert.equal(s.nav.length,0);
}
for (const [status,error] of [[422,'INPUT_VALIDATION'],[422,'CARD_OVERFLOW'],[503,'CARD_PREPARATION']]) {
    s=fixture(); s.send(); s.fail(header(status,{'X-Prisma-Gift-Reservation-Error':error}));
    assert.equal(s.hidden,1); assert.equal(s.disabled,false); s.send(); assert.equal(s.calls,2,'only explicit same-preview correction');
}
for (const bad of ['', '<p>Reserva</p>', '/regal/pagament/test', 'Error: failure', 'v2.short']) {
    s=fixture(); s.send(); s.done(bad,'success',header(200));
    assert.equal(s.hidden,1); assert.equal(s.disabled,true); assert.equal(s.nav.length,0);
}
// A base64url token may coincidentally contain the letters "error".
const token='v2.error'+'A'.repeat(44);
s=fixture(); s.send(); s.done(' '+token+' ','success',header(200));
assert.deepEqual(s.nav,['https://pay-dev.prisma.cat/regal/confirmacio/'+token]);
s=fixture(); s.send(); s.done(token,'success',header(200,{'X-Prisma-Fresh-Confirmation-Ticket':'fc1.REGAL.fixture'}));
assert.equal(s.posts.length,1); assert.equal(s.posts[0].action,'https://pay-dev.prisma.cat/entradaConfirmacio/');
assert.equal(s.posts[0].inputs.find(i=>i.name==='confirmation_token').value,token);
assert.equal(s.nav.length,0);
console.log('PASS REGAL response: uncertain 503/timeout/400/409/500, duplicate, retryable, malformed 200, v2 confirmation and fresh ticket');
