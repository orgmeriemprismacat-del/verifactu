'use strict';
// Browser price chain regression: production functions, synthetic AJAX/DOM.
// No browser, HTTP, MySQL, payments, coupons, or user data.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const js = fs.readFileSync(path.resolve(__dirname,
    '../js1619773569/mostrarInscripcions.min.js'), 'utf8');
const first = js.indexOf('function validarRespostaIdPreuHores(');
const last = js.indexOf('//Comprovem si existeix el correu mail a la BD', first);
const discountFirst = js.indexOf('function iniciarCalculPreuUC020()');
const discountLast = js.indexOf('if (typeof vectUrlPagina[3]', discountFirst);
const renderFirst = js.indexOf('function mostrarPreu() {');
const renderLast = js.indexOf('// UC-087', renderFirst);
assert.ok(first > 0 && last > first && discountFirst > 0 && discountLast > discountFirst
    && renderFirst > 0 && renderLast > renderFirst, 'extract live JS functions');
const factory = new Function('$', 'path', 'errorFunction', 'actualitzarResumSaldoInscripcio',
    'tipusCurs',
    "var codiCurs='SIST',consultaPreuVersio=0,preuBaseDisponible=false,"
    + "idPreu=0,hores=0,preuCurs=0,preuInscripcio=0,tipusPreuAplicat=0,"
    + "promocioAplicada='',promocioATrobadaplicada='',uc020PriceRequestVersion=0,"
    + "uc020PriceCalculationPending=false,uc020PriceCalculationValid=false;\n"
    + js.slice(discountFirst, discountLast)
    + js.slice(first, last) + js.slice(renderFirst, renderLast)
    + '\nreturn {buscarIdPreu,iniciarCalculPreuUC020,finalitzarCalculPreuUC020,'
    + 'estat:()=>({idPreu,hores,preuCurs,preuInscripcio,preuBaseDisponible,'
    + 'uc020PriceCalculationValid,uc020PriceCalculationPending})};');
let assertions = 0;
function check(value, label) { assert.ok(value, label); assertions++; }
function createScenario(courseType = 'N') {
    const queue = [], dom = {text:'', html:'', disabled:null}, errors=[];
    const $ = selector => ({
        prop(name,value) {
            if (selector === '#form_enviar_dades' && name === 'disabled') dom.disabled = value;
            return this;
        },
        html(value) { if (selector === '#preu') dom.html = value; return this; },
        text(value) { if (selector === '#preu') dom.text = value; return this; }
    });
    $.ajax = options => {
        const call = {options,
            done(callback) {this.resolve=callback;return this;},
            fail(callback) {this.reject=callback;return this;}};
        queue.push(call); return call;
    };
    const api = factory($, '/', (...args)=>errors.push(args), ()=>{}, courseType);
    return {api, queue, dom, errors};
}
function run(idReply, priceReply, type='N') {
    const ctx=createScenario(type);
    ctx.api.buscarIdPreu();
    ctx.queue[0].resolve(idReply);
    if (ctx.queue[1] && priceReply !== undefined) ctx.queue[1].resolve(priceReply);
    return ctx;
}
for (const reply of [
    '', '<div>Error 1302</div>', 'NaN|30', '123error|30',
    '123|30error', '123|30|other', '123|0', '0|30', '01|30',
    '9007199254740992|30', '123|9007199254740992'
]) {
    const x=run(reply);
    check(x.queue.length===1, 'invalid ID never calls obtenirPreuCar: ' + reply);
    check(!x.api.estat().preuBaseDisponible && x.dom.disabled===true
        && x.dom.html.includes("no està disponible"),
        'invalid ID hides the price and blocks submission: ' + reply);
}
for (const reply of [
    '', '<h1>Error 1302</h1>', 'NaN', '123error', '123,45error',
    '123.4.5', '123,456', '1.23,45', '0', '-1', 'Infinity'
]) {
    const x=run('123|30',reply);
    check(x.queue.length===2 && x.queue[1].options.data.idPreu===123,
        'valid ID queried once');
    check(!x.api.estat().preuBaseDisponible && x.dom.disabled===true
        && x.dom.html.includes("no està disponible"),
        'invalid amount never reaches price rendering: '+reply);
}
for (const [reply,expected] of [
    ['123',123],['123.45',123.45],['123,45',123.45],
    ['1.234,50',1234.5],['12.345,67',12345.67],['0,50',0.5]
]) {
    const x=run('123|30',reply);
    const state=x.api.estat();
    check(x.queue[1].options.data.idPreu===123 && state.hores===30
        && state.preuCurs===expected && state.preuInscripcio===expected
        && state.preuBaseDisponible && x.dom.disabled===false,
        'exact valid price and existing purchase controls: ' + reply);
    check(x.dom.html.includes('euros') && !x.dom.html.includes('NaN'),
        'price presented correctly: '+reply);
}
const subvencionat=run('123|30','150','S');
check(subvencionat.api.estat().preuBaseDisponible
    && subvencionat.api.estat().uc020PriceCalculationValid
    && subvencionat.api.estat().preuInscripcio===0
    && subvencionat.dom.html.includes('subvencionat'),
    'legitimate subsidized course keeps its existing zero enrollment amount');
const unavailable=createScenario();
unavailable.api.buscarIdPreu();
unavailable.queue[0].reject({status:503},'error','Service unavailable');
check(unavailable.queue.length===1 && !unavailable.api.estat().preuBaseDisponible
    && unavailable.errors.length===1 && unavailable.dom.disabled===true,
    'ID lookup HTTP fail is closed with existing modal error');
const priceFailed=createScenario();
priceFailed.api.buscarIdPreu();priceFailed.queue[0].resolve('123|30');
priceFailed.queue[1].reject({status:503},'error','Service unavailable');
check(!priceFailed.api.estat().preuBaseDisponible
    && priceFailed.errors.length===1 && priceFailed.dom.disabled===true,
    'price lookup HTTP fail is closed');
const racing=createScenario();
racing.api.buscarIdPreu();
racing.api.buscarIdPreu();
racing.queue[0].resolve('123|30'); // obsolete success cannot issue a price request
check(racing.queue.length===2 && !racing.api.estat().preuBaseDisponible,
    'old ID response ignored');
racing.queue[1].resolve('124|40');
racing.api.buscarIdPreu();
racing.queue[2].resolve('999'); // old price response cannot unlock checkout
check(!racing.api.estat().preuBaseDisponible && racing.dom.disabled===true,
    'old price response ignored');
racing.queue[3].resolve('125|60');
racing.queue[4].resolve('120');
check(racing.api.estat().preuBaseDisponible && racing.api.estat().idPreu===125,
    'latest price request wins');
const discounted=createScenario();
discounted.api.buscarIdPreu();
const oldVersion=discounted.api.iniciarCalculPreuUC020();
discounted.api.finalitzarCalculPreuUC020(oldVersion, true);
check(!discounted.api.estat().uc020PriceCalculationValid,
    'successful discount preview alone cannot authorize an absent base tariff');
discounted.queue[0].resolve('<div>1302</div>');
check(!discounted.api.estat().uc020PriceCalculationValid,
    'invalid base tariff clears UC020 validity');
check(js.includes('if (!preuBaseDisponible || uc020PriceCalculationPending || !uc020PriceCalculationValid)')
    && js.includes('if (!preuBaseDisponible) return;'),
    'last enrollment handler and discount rendering retain fail-closed gates');
console.log('CoursePriceLookupChainNoNetwork: '+assertions
    +' PASS; production functions + mocked AJAX/DOM, no browser/HTTP/DB');
