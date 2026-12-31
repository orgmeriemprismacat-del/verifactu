'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');

const repo = path.resolve(__dirname, '../..');
const files = [
    'web/public/js1619773569/mostrarInscripcions.min.js',
    'sif/private/checkout-release/js1619773569/mostrarInscripcions.min.js'
];

let scenarios = 0;
function harness(source, options = {}) {
    scenarios++;
    const pick = (start, end) => {
        const a = source.indexOf(start), b = source.indexOf(end, a);
        assert.ok(a >= 0 && b > a, start);
        return source.slice(a, b);
    };
    const calls = [], requests = [], fields = { '#promo': '', '#codi-promo': '', '#pais_emissor_document': 'ES',
        '#nif': 'TEST', '#pass': '', '#dni_erroni': '' };
    let visible = Object.hasOwn(options, 'visible') ? options.visible : '100 euros';
    let disabled = !!options.disabled, loading = false, throwRender = options.throwRender, pendingHidden;
    const elements = selector => {
        const element = {
            html(value) {
                if (!arguments.length) return selector === '#preu .preu' ? visible : (fields[selector] || '');
                if (selector === '#preu') {
                    if (throwRender) { throwRender = false; throw Error('render failure'); }
                    calls.push(['render', value]);
                    const match = /<span class='preu'>([^<]*)<\/span>/.exec(value);
                    visible = match ? match[1] : '';
                }
                fields[selector] = value;
                return element;
            },
            text(value) {
                if (!arguments.length) return selector === '#preu .preu' ? visible : (fields[selector] || '');
                if (selector === '#modalErrorsBody') calls.push(['error', value]);
                return element;
            },
            val(value) {
                if (!arguments.length) return fields[selector];
                fields[selector] = value;
                return element;
            },
            prop(name, value) {
                if (name === 'disabled' && selector === '.form-dades #form_enviar_dades') {
                    if (arguments.length === 1) return disabled;
                    disabled = value;
                }
                return element;
            },
            modal(value) {
                calls.push(['modal', selector, value]);
                if (selector === '#modalLoading') {
                    loading = value === 'show';
                    if (!loading && pendingHidden) { const cb = pendingHidden; pendingHidden = null; cb(); }
                }
                return element;
            },
            hasClass: () => selector === '#modalLoading' && loading,
            is: () => selector === '#modalLoading' && loading,
            one: (event, cb) => { pendingHidden = cb; return element; },
            off: () => { pendingHidden = null; return element; },
        };
        for (const method of ['attr','removeAttr','addClass','removeClass','next'])
            element[method] = () => element;
        if (selector === '#promo' || selector === '#codi-promo') {
            if (selector === '#promo' ? options.promoField : options.meetingField) element[0] = {};
        }
        return element;
    };
    elements.ajax = opts => {
        if (options.throwAjax) throw Error('ajax setup failure');
        const req = { options: opts, doneCallback: null, failCallback: null };
        requests.push(req);
        const api = {
            done(fn) { req.doneCallback = fn; return api; },
            fail(fn) { req.failCallback = fn; return api; }
        };
        return api;
    };

    const ctx = vm.createContext({
        $: elements, path: '/', codiCurs: 'TEST', tipusCurs: 'N', any: 2027, hores: 30,
        idPreu: 1, edicio: '01', checkCarnet: 0, checkUSOC: 0, checkDiscapacitat: 0,
        checkFamNum: 0, checkFamMono: 0, checkVictViolencia: 0, preuCurs: 100,
        preuInscripcio: 100, vectorTipusMsgPreu: [], tipusPreuAplicat: 0,
        promocionsTrobades: [], promocioATrobadaplicada: '', promocioAplicada: '',
        esDocumentEspanyol: () => true,
        numeroDocumentAlumne: () => fields['#nif'],
        tipusDocumentAlumne: () => 'DNI',
        actualitzarResumSaldoInscripcio() {},
        mostrarError: (...args) => calls.push(['fieldError', ...args]),
        PrismaPay: {webUrl: x => x},
        setTimeout() { throw Error('Artificial UI timer'); },
    });
    vm.runInContext(
        pick('function preuPromoPercentatgeCentims(', '// DEV-only, explicitly fictitious') +
        pick('var uc020PriceRequestVersion =', 'if (typeof vectUrlPagina[3]') +
        pick('function buscarPreuCar()', '//Comprovem si existeix el correu') +
        pick('function mostrarPreu()', '// UC-087: academic document types') +
        pick('function calcularPreu( desdeOnEstaConsultat )', '//Comprovar si l\'edicio sel·leccionada'), ctx);
    ctx.uc020PriceBaseReady = true;
    return {
        ctx, calls, requests, fields, disabled: () => disabled,
        start: (kind = 0) => ctx.calcularPreu(kind),
        done: (i, body) => requests[i].doneCallback(body),
        fail: (i, status, body = '', why = 'error') => requests[i].failCallback({status, responseText: body}, why),
        state: () => [ctx.uc020PriceCalculationPending, ctx.uc020PriceCalculationValid, disabled],
        renderCount: () => calls.filter(c => c[0] === 'render').length,
        errorCount: () => calls.filter(c => c[0] === 'error').length,
    };
}
const offer = '1|80|Alumne PrisMa|Tens descompte';
const ordinary = '0|0|0|0';
const promo0 = '1|1|0||TOTS|TOTS|10|0|0|0|0';
const promo1 = '1|1|0||TOTS|TOTS|10|0|0|0|1';

for (const filename of files) {
    const source = fs.readFileSync(path.join(repo, filename), 'utf8');
    scenarios = 0;
    let t = harness(source);
    t.start(1); t.start(1); t.start(0);
    assert.equal(t.requests.length, 1, 'change/blur same pending quote');
    assert.deepEqual(t.state(), [true, false, true]);
    assert.equal(t.requests[0].options.timeout, 20000);
    t.done(0, offer);
    assert.deepEqual(t.state(), [false, true, false]);
    assert.equal(t.ctx.preuInscripcio, 80);
    assert.equal(t.renderCount(), 1);
    assert.match(t.calls.find(x => x[0] === 'render')[1], /80 euros/);
    t.start(1);
    assert.equal(t.requests.length, 1, 'same successful quote does not restart');

    t = harness(source, {visible: ''});
    t.start(); t.done(0, offer);
    assert.equal(t.renderCount(), 1, 'missing initial price span recovers');
    assert.deepEqual(t.state(), [false, true, false]);
    t = harness(source, {visible: '80 euros'});
    t.start(); t.done(0, ordinary);
    assert.equal(t.renderCount(), 1);
    assert.equal(t.ctx.preuInscripcio, 100);
    t = harness(source);
    t.start(); t.done(0, ordinary);
    assert.equal(t.renderCount(), 0, 'unchanged ordinary price needs no render');
    assert.deepEqual(t.state(), [false, true, false]);
    t = harness(source, {visible: '80.50 euros'});
    t.start(); t.done(0, '1|80.50|Alumne PrisMa|Tens descompte');
    assert.equal(t.renderCount(), 0, 'decimal price compared in cents');

    t = harness(source, {throwRender: true});
    t.start(); t.done(0, offer);
    assert.deepEqual(t.state(), [false, false, false]);
    assert.equal(t.errorCount(), 1, 'exception does not leave pending');
    t.start(); t.done(1, offer);
    assert.deepEqual(t.state(), [false, true, false]);
    t = harness(source, {throwAjax: true});
    t.start();
    assert.deepEqual(t.state(), [false, false, false]);
    assert.equal(t.errorCount(), 1);

    for (const [status, body, why] of [[503, 'Error', 'error'], [0, '', 'timeout'], [0, '', 'error']]) {
        t = harness(source);
        t.start(); t.fail(0, status, body, why);
        assert.deepEqual(t.state(), [false, false, false]);
        assert.equal(t.errorCount(), 1);
        assert.equal(t.requests.length, 1, 'no automatic generic retry');
        if (why === 'timeout') assert.match(t.calls.find(c => c[0] === 'error')[1], /trigat massa/);
    }
    for (const body of ['invalid', '1|not-a-price|Alumne PrisMa|Tens descompte']) {
        t = harness(source);
        t.start(); t.done(0, body);
        assert.deepEqual(t.state(), [false, false, false]);
        assert.equal(t.errorCount(), 1);
    }

    t = harness(source);
    t.start();
    t.ctx.edicio = '02'; t.start();
    assert.equal(t.requests.length, 2, 'new edition is a new quote');
    t.done(0, offer);
    assert.deepEqual(t.state(), [true, false, true], 'stale response cannot unlock current request');
    t.done(1, ordinary);
    assert.deepEqual(t.state(), [false, true, false]);
    t.fields['#nif'] = 'OTHER'; t.ctx.invalidarPreuDocumentUC020(); t.start(1);
    assert.equal(t.requests.length, 3, 'changed document gets new quote');
    t.done(2, offer);
    assert.deepEqual(t.state(), [false, true, false]);
    t.fields['#pais_emissor_document'] = 'FR'; t.start(1);
    assert.equal(t.requests.length, 4, 'changed issuer gets fresh quote');
    t.done(3, ordinary);
    assert.deepEqual(t.state(), [false, true, false]);

    t = harness(source);
    t.start(); t.fields['#nif'] = 'AUTOFILL'; t.done(0, offer);
    assert.deepEqual(t.state(), [false, false, false], 'autofill cannot authorize stale identity');
    assert.equal(t.renderCount(), 0);
    t.start(); t.done(1, offer);
    assert.deepEqual(t.state(), [false, true, false]);

    t = harness(source);
    t.ctx.uc020PriceBaseReady = false; t.start(1);
    assert.equal(t.requests.length, 0, 'early event waits for actual base price');
    t.ctx.buscarPreuCar(); t.done(0, '100');
    assert.equal(t.requests.length, 2, 'base price response resumes deferred preview');
    t.done(1, offer);
    assert.deepEqual(t.state(), [false, true, false]);
    t = harness(source, {disabled: true});
    t.start(); t.done(0, ordinary);
    assert.deepEqual(t.state(), [false, true, true], 'does not unlock external button lock');

    t = harness(source, {promoField: true});
    t.fields['#promo'] = 'DEMO'; t.start(2); t.start(2);
    assert.equal(t.requests.length, 1, 'duplicate promotion lookup eliminated');
    assert.match(t.requests[0].options.url, /obtenirDadesPromo\.php$/);
    assert.equal(t.requests[0].options.timeout, 20000);
    t.done(0, promo0);
    assert.deepEqual(t.state(), [false, true, false]);
    assert.equal(t.ctx.preuInscripcio, 90);
    t.fields['#promo'] = ''; t.ctx.invalidarCalculPreuUC020(); t.start(2);
    assert.match(t.requests[1].options.url, /calcularPreu\.php$/);
    t.done(1, ordinary);
    assert.equal(t.ctx.preuInscripcio, 100);
    assert.deepEqual(t.state(), [false, true, false]);

    t = harness(source, {promoField: true});
    t.fields['#promo'] = 'ACUM'; t.start(2); t.done(0, promo1);
    assert.equal(t.requests.length, 2);
    assert.equal(t.requests[1].options.timeout, 20000);
    assert.deepEqual(t.state(), [true, false, true], 'chained request remains pending');
    t.done(1, '12|80|Temporal|Temporal');
    assert.deepEqual(t.state(), [false, true, false]);
    assert.equal(t.ctx.preuInscripcio, 72);
    t = harness(source, {promoField: true});
    t.fields['#promo'] = 'ACUM'; t.start(2); t.done(0, promo1);
    t.fail(1, 0, '', 'timeout');
    assert.deepEqual(t.state(), [false, false, false]);
    assert.equal(t.errorCount(), 1);
    t = harness(source, {promoField: true});
    t.fields['#promo'] = 'DEMO'; t.start(2);
    t.fail(0, 0, '', 'timeout');
    assert.deepEqual(t.state(), [false, false, false]);
    assert.equal(t.errorCount(), 1);

    t = harness(source);
    t.ctx.checkCarnet = 1; t.start(1);
    t.fail(0, 503, "No s'ha pogut verificar el Carnet Jove.");
    assert.equal(t.requests.length, 2, 'preserve explicit CJ fallback only');
    assert.equal(t.requests[1].options.data.checkCarnet, 0);
    t.done(1, offer);
    assert.deepEqual(t.state(), [false, true, false]);
    assert.equal(t.ctx.preuInscripcio, 80);
    assert.equal(t.ctx.checkCarnet, 0);
    t.start(1);
    assert.equal(t.requests.length, 2, 'normalized CJ quote is deduped');

    assert.ok(!source.includes("El preu encara s'està recalculant."));
    assert.ok(!source.includes('}, 3000);'));
    console.log('PASS ' + scenarios + ' scenarios: immediate price, missing DOM/exception, timeout, dedupe, stale input, promo/ACUM, CJ and button ownership:', filename);
}
const manifest = JSON.parse(fs.readFileSync(path.join(repo, 'sif/private/checkout-release/release-manifest.json'), 'utf8'));
const entry = manifest.files.find(f => f.path === 'js1619773569/mostrarInscripcions.min.js');
assert.ok(entry);
assert.equal(entry.sha256, crypto.createHash('sha256').update(fs.readFileSync(path.join(repo, files[1]))).digest('hex'));
console.log('PASS SHA-256 PAY mirror manifest');

for (const filename of ['web/public/pagina_inscripcions.php', 'sif/private/checkout-release/pagina_inscripcions.php']) {
    const page = fs.readFileSync(path.join(repo, filename), 'utf8');
    assert.match(page, /mostrarInscripcions\.min\.js\?ver=[^"]+-uc020-price-cycle-20261231-1"/,
        'cache key releases the corrected script: ' + filename);
}
const pageEntry = manifest.files.find(f => f.path === 'pagina_inscripcions.php');
assert.ok(pageEntry);
assert.equal(pageEntry.sha256, crypto.createHash('sha256').update(
    fs.readFileSync(path.join(repo, 'sif/private/checkout-release/pagina_inscripcions.php'))).digest('hex'));
console.log('PASS WEB/PAY cache key and PAY page manifest SHA-256');
