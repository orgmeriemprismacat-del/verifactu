'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Execute the real bundles against DOM/AJAX doubles. No external requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(sourcePath(path.join(root, 'web', name)), 'utf8');
const helper = read('js1619773569/prisma-pay.js');
const endpoint = '/ajax/mostrar_pagina_pagament_automatic.php';
const targets = {
    '/ajax/mostrar_confirmacio_inscripcio_automatic.php': 'cnt-inscripcio',
    [endpoint]: 'cnt-pagament-inscripcio',
    '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php': 'cnt-pagament-grup',
    '/ajax/mostrar_pagina_pagament_grup_automatic.php': 'cnt-pagament-inscripcio',
    '/ajax/mostrar_confirmacio_taller_automatic.php': 'cnt-inscripcio',
    '/ajax/mostrar_confirmacio_regal_pagament_automatic.php': 'contingut',
    '/ajax/mostrar_pagina_pagament_regal_automatic.php': 'cnt-pagament-regal'
};
let recoveryCases = 0, requestsChecked = 0, fragmentCases = 0, pausedWaitlistCalls = 0;
class Element {
    constructor(tag) { this.tag = tag; this.children = []; this.events = {}; this.attrs = {}; this.disabled = false; this._text = ''; }
    set textContent(value) { this._text = value; this.children = []; }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(''); }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(name, value) { this.attrs[name] = value; }
    addEventListener(name, fn) { this.events[name] = fn; }
}
function fixture(host = 'pay-dev.prisma.cat') {
    const containers = {};
    for (const name of Object.values(targets)) containers[name] = new Element('main');
    const listeners = {};
    const document = {
        addEventListener: (name, fn) => { listeners[name] = fn; },
        removeEventListener: name => { delete listeners[name]; },
        getElementById: name => containers[name] || null,
        createElement: tag => new Element(tag)
    };
    const requests = [], filters = [];
    const $ = {
        ajaxPrefilter: filter => filters.push(filter),
        extend: Object.assign,
        ajax: original => {
            const options = Object.assign({}, original);
            const xhr = {
                handlers: [], status: 0,
                fail(fn) { this.handlers.push(fn); return this; },
                abort(reason) { this.aborted = reason; },
                reject(status, reason = 'error') {
                    this.status = status;
                    this.responseText = '<script>SECRET_CANARY</script>';
                    this.handlers.forEach(fn => fn(this, reason));
                }
            };
            filters.forEach(filter => filter(options, original, xhr));
            requests.push({options, original, xhr});
            return xhr;
        }
    };
    const window = {document, location: {hostname: host, origin: 'https://' + host,
        href: 'https://' + host + '/pagament/?view=0123456789abcdef'}};
    const context = vm.createContext({window, URL});
    vm.runInContext(helper, context); // jQuery not loaded yet.
    assert.equal(filters.length, 0);
    window.jQuery = $;
    if (listeners.load) listeners.load();
    if (listeners.DOMContentLoaded) listeners.DOMContentLoaded();
    if (host.startsWith('pay')) assert.equal(filters.length, 1, 'Install once after jQuery load');
    return {window, context, $, containers, requests};
}
const buttonIn = container => container.children[0]?.children.find(child => child.tag === 'button');
for (const [url, target] of Object.entries(targets)) {
    for (const status of [0, 408, 429, 500, 503, 504]) {
        const f = fixture();
        const onSuccess = () => {};
        const xhr = f.$.ajax({url: url + '?view=0123456789abcdef', type: 'GET',
            data: {id: 'synthetic'}, success: onSuccess});
        assert.equal(f.requests[0].options.timeout, 15000);
        xhr.reject(status, status === 0 ? 'timeout' : 'error');
        assert.equal(f.requests.length, 1, 'No automatic retry');
        const container = f.containers[target];
        assert.doesNotMatch(container.textContent, /SECRET_CANARY|<script>/);
        assert.match(container.textContent, /no tornis a pagar/);
        const retry = buttonIn(container);
        assert.ok(retry, 'Recoverable GET has a retry control');
        retry.events.click();
        retry.events.click();
        assert.equal(f.requests.length, 2, 'Repeated click does not resend twice');
        const repeated = f.requests[1].original;
        assert.equal(repeated.type, 'GET');
        assert.equal(new URL(repeated.url).origin, f.window.location.origin);
        assert.equal(new URL(repeated.url).pathname, url);
        assert.equal(repeated.success, onSuccess);
        assert.equal(repeated.data.id, 'synthetic');
        recoveryCases++;
    }
    for (const status of [400, 401, 403, 404, 409, 410, 422]) {
        const f = fixture();
        f.$.ajax({url, type: 'GET'}).reject(status);
        assert.equal(buttonIn(f.containers[target]), undefined, 'Expired/invalid authorization is not replayed');
        assert.match(f.containers[target].textContent, /enllaç original/);
        assert.equal(f.requests.length, 1);
        recoveryCases++;
    }
}
for (const request of [
    {url: endpoint, type: 'POST'},
    {url: '/api/redsys/course-intent.php', type: 'POST'},
    {url: '/ajax/enviarInscripcio.php', type: 'POST'},
    {url: '/ajax/enviarInscripcioTaller.php', type: 'GET'},
    {url: '/ajax/mailingNou.php', type: 'GET'},
    {url: '/ajax/mailingNou.php', type: 'POST'},
    {url: 'https://pay.prisma.cat' + endpoint, type: 'GET'},
    {url: endpoint, type: 'GET', dataType: 'script'},
    {url: endpoint, type: 'GET', dataType: 'jsonp'},
    {url: '/ajax/unknown.php', type: 'GET'}
]) {
    const f = fixture();
    const xhr = f.$.ajax(request);
    assert.equal(xhr.handlers.length, 0, 'No recovery for non-allowlisted requests');
    assert.equal(f.requests[0].options.timeout, undefined);
    xhr.reject(503);
    assert.equal(f.requests.length, 1);
    recoveryCases++;
}
{
    const f = fixture();
    const old = f.$.ajax({url: endpoint, type: 'GET'});
    f.$.ajax({url: endpoint, type: 'GET'}).reject(503);
    const displayed = f.containers[targets[endpoint]].children[0];
    old.reject(403);
    assert.equal(f.containers[targets[endpoint]].children[0], displayed, 'Stale failure cannot replace a newer view');
    recoveryCases++;
}
{
    const f = fixture();
    f.window.prismaPackTokenExchange = true;
    const xhr = f.$.ajax({url: '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php', type: 'GET'});
    assert.equal(xhr.aborted, 'pack-token-exchange');
    assert.equal(xhr.handlers.length, 0);
    recoveryCases++;
}
for (const [host, web] of [['pay-dev.prisma.cat', 'web-dev.prisma.cat'],
    ['pay-pre.prisma.cat', 'web-pre.prisma.cat'], ['pay.prisma.cat', 'www.prisma.cat'],
    ['pay-test.prisma.cat', null]]) {
    const f = fixture(host);
    f.$.ajax({url: endpoint, type: 'GET'}).reject(503);
    const link = f.containers[targets[endpoint]].children[0].children.find(child => child.tag === 'a');
    if (web) assert.equal(link.href, 'https://' + web + '/contacte');
    else assert.equal(link, undefined, 'TEST has no production fallback');
    recoveryCases++;
}
function postloadFixture(host, file) {
    const requests = [], mutations = [], valueReads = [];
    const values = {
        '#edicio': '10', '#email': 'test+tag@example.invalid', '#telf': '123456789',
        '#nom': 'Synthetic & Only', '#cog': 'Test', '#curs': 'SYNTH',
        '#comprovaSpam': '', '#email-no-rec': 'test+tag@example.invalid',
        '#telf-no-rec': '123456789', '#nom-no-rec': 'Synthetic', '#cog-no-rec': 'Test',
        '#obs-no-rec': 'A&B', '#comprovaSpam-no-rec': '',
        '#adreca-electronica': 'test@example.test', '#butlletiSpam': ''
    };
    function $(selector) {
        const chain = new Proxy({}, {get: (_, name) => (...args) => {
            if (name === 'val') { valueReads.push(selector); return values[selector] ?? ''; }
            if (name === 'html' && !args.length) return 'Synthetic & Only';
            mutations.push({selector, name, args});
            return chain;
        }});
        return chain;
    }
    $.trim = value => String(value).trim();
    $.ajax = options => { requests.push(options); return {}; };
    const window = {location: {hostname: host}};
    const context = vm.createContext({window, $, console, setTimeout, document: {}, navigator: {userAgent: ''}});
    vm.runInContext(helper, context); // no DOM, URL helper only.
    context.PrismaPay = window.PrismaPay;
    vm.runInContext(read('js1619773569/' + file), context);
    return {context, requests, mutations, valueReads};
}
for (const host of ['web-dev.prisma.cat', 'web-pre.prisma.cat', 'www.prisma.cat']) {
    for (const file of ['mostrarCursPostLoad.min.js', 'mostrarPackPostLoad.min.js', 'mostrarTallerPostLoad.min.js']) {
        const f = postloadFixture(host, file);
        // Direct calls and legacy UI validation must be safe even with stale HTML.
        for (const fn of ['validacioFormulariLlista', 'enviarConsultaLlista']) {
            assert.equal(f.context[fn](), false);
            assert.equal(f.requests.length, 0, 'Paused waitlist must not send any request');
            assert.equal(f.valueReads.length, 0, 'Paused waitlist must not collect personal fields');
            assert.ok(f.mutations.some(m => m.selector === '#modalLlistaBody'
                && m.name === 'text' && /llista d'espera no està disponible temporalment/.test(m.args[0])));
            assert.ok(f.mutations.some(m => m.selector === '#modalLlistaBody' && m.name === 'show'));
            assert.ok(f.mutations.some(m => m.name === 'hide' && m.selector.includes('.formulari-llista-espera')));
            pausedWaitlistCalls++;
        }
        for (const [fn, endpointName] of [['enviarConsultaNoRec', 'enviarConsultaCursNoRec.php'],
            ['news', 'mailingNou.php']]) {
            f.context[fn]();
            const request = f.requests.at(-1);
            const url = new URL(request.url);
            assert.equal(url.origin, 'https://' + host);
            assert.equal(url.pathname, '/ajax/' + endpointName);
            assert.equal(url.search, '', 'jQuery must encode data, not raw concatenated PII');
            if (fn === 'news') {
                assert.equal(request.data.comprova, '');
                assert.equal(request.data.correu, 'test@example.test');
            } else {
                const fields = Object.fromEntries(JSON.parse(request.data.apartats));
                assert.equal(fields.email, 'test+tag@example.invalid');
                assert.equal(fields.titol, 'Synthetic & Only');
                assert.equal(request.timeout, 15000);
                const count = f.requests.length;
                request.error({status: 503, responseText: 'SECRET_CANARY'});
                assert.equal(f.requests.length, count, 'Do not resend a possibly accepted mutation');
                assert.ok(f.mutations.some(m => m.name === 'text' && /confirmar/.test(m.args[0])));
                assert.ok(!f.mutations.some(m => JSON.stringify(m).includes('SECRET_CANARY')));
            }
            requestsChecked++;
        }
    }
}
const page = read('pagina_confirmacio_grup_automatic.php');
const inline = page.match(/\(function uc015FragmentMigration\(\) \{[\s\S]*?\}\)\(\);/)[0];
for (const fragment of ['#v2.SYNTHETIC', '#bad!', '#%ZZ', '#v2.' + 'a'.repeat(2050)]) {
    const submitted = [];
    const window = {location: {hash: fragment, hostname: 'pay-dev.prisma.cat'}, history: {replaceState() {}}};
    const document = {title: 'Synthetic', createElement: tag => {
        const element = new Element(tag);
        element.submit = () => submitted.push(element);
        return element;
    }, documentElement: new Element('html')};
    const context = vm.createContext({window, document});
    vm.runInContext(helper, context);
    context.PrismaPay = window.PrismaPay;
    vm.runInContext(inline, context);
    assert.equal(window.prismaPackTokenExchange, true);
    assert.equal(submitted.length, 1);
    assert.equal(submitted[0].method, 'POST');
    assert.equal(submitted[0].action, 'https://pay-dev.prisma.cat/packs/confirmacio/');
    assert.equal(submitted[0].children[0].value, fragment === '#v2.SYNTHETIC' ? 'v2.SYNTHETIC' : '');
    fragmentCases++;
}
const giftReturn = read('js1619773569/mostrarRespostaPagamentRegal.min.js');
assert.doesNotMatch(giftReturn, /css1606382329/);
assert.match(giftReturn, /css1619773569\/404\.min\.css/);
assert.match(giftReturn, /css1619773569\/mostrarRespostaOkPagamentAutomatic\.min\.css/);
console.log(JSON.stringify({ok: true, recovery_cases: recoveryCases,
    actual_postload_requests: requestsChecked, pack_fragment_cases: fragmentCases,
    paused_waitlist_calls: pausedWaitlistCalls,
    external_requests: 0, payment_mutations: 0}));
