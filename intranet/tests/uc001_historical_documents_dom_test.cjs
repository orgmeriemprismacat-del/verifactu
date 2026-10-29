'use strict';

// Execute the real browser script with a small DOM/transport fixture. No browser
// layout, real session, SIF, database or network is exercised by these tests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../js/uc001-historical-documents.js'), 'utf8');
let passed = 0;

function fixture() {
    const requests = [], urls = [], revoked = [], clicks = [];
    class Element {
        constructor(tag) { this.tag = tag; this.events = {}; this.children = []; this.textContent = ''; this.disabled = false; this.value = ''; }
        addEventListener(name, handler) { this.events[name] = handler; }
        trigger(name) { return this.events[name]?.({preventDefault() {}}); }
        replaceChildren(...items) { this.children = items; }
        append(item) { this.children.push(item); }
        click() { clicks.push({href: this.href, download: this.download}); }
        remove() {}
    }
    const elements = Object.fromEntries(['historical-search', 'historical-number', 'historical-status', 'historical-results']
        .map(id => [id, new Element('div')]));
    const document = {getElementById: id => elements[id], createElement: tag => new Element(tag), body: new Element('body')};
    vm.runInNewContext(source, {document, AbortController,
        setTimeout: callback => callback(),
        URL: {createObjectURL: value => { urls.push(value); return 'blob:fixture'; }, revokeObjectURL: value => revoked.push(value)},
        fetch: (url, options) => new Promise((resolve, reject) => requests.push({url, options, payload: JSON.parse(options.body), resolve, reject}))
    });
    const reply = (index, data, status = 200) => requests[index].resolve(new Response(JSON.stringify(data), {
        status, headers: {'Content-Type': 'application/json'}
    }));
    return {requests, elements, urls, revoked, clicks, reply,
        form: elements['historical-search'], input: elements['historical-number'],
        status: elements['historical-status'], results: elements['historical-results']};
}
const found = (number = 'A2024/000123') => ({ok: true, invoice: {number}, documents: [{id: 17, type: 'PDF'}]});
async function ready(f) {
    f.input.value = 'A2024/000123';
    const request = f.form.trigger('submit');
    f.reply(f.requests.length - 1, found());
    await request;
    return f.results.children[0];
}
async function test(name, call) { await call(); ++passed; console.log('PASS DOM', name); }

(async () => {
    await test('exact read-only request and text-only results', async () => {
        const f = fixture(); await ready(f);
        assert.equal(f.requests[0].url, '/ajax/alumnes/sifDocumentsHistorics.php');
        assert.equal(f.requests[0].options.method, 'POST');
        assert.equal(f.requests[0].options.credentials, 'same-origin');
        assert.equal(f.requests[0].options.redirect, 'error');
        assert.equal(f.requests[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
        assert.deepEqual(f.requests[0].payload, {action: 'find', number: 'A2024/000123'});
        assert.equal(f.results.children[0].textContent, 'Descarrega el PDF');
    });
    await test('input change clears stale document buttons', async () => {
        const f = fixture(); await ready(f); f.input.trigger('input');
        assert.equal(f.results.children.length, 0);
        assert.equal(f.status.textContent, '');
    });
    await test('older search cannot overwrite a newer result', async () => {
        const f = fixture(); f.input.value = 'A2024/000123';
        const old = f.form.trigger('submit'); const current = f.form.trigger('submit');
        assert.equal(f.requests[0].options.signal.aborted, true);
        f.reply(1, found('NEW')); await current;
        f.reply(0, found('OLD')); await old;
        assert.equal(f.status.textContent, 'Documents de la factura NEW');
        assert.equal(f.results.children.length, 1);
    });
    await test('double download click sends one request and releases object URL', async () => {
        const f = fixture(); const button = await ready(f);
        const first = button.trigger('click'); await button.trigger('click');
        assert.equal(f.requests.length, 2);
        assert.deepEqual(f.requests[1].payload, {action: 'download', number: 'A2024/000123', document_id: 17});
        f.requests[1].resolve(new Response('%PDF-1.4\nfixture', {headers: {'Content-Type': 'application/pdf'}}));
        await first;
        assert.deepEqual(f.clicks, [{href: 'blob:fixture', download: 'factura-historica-17.pdf'}]);
        assert.deepEqual(f.revoked, ['blob:fixture']);
        assert.equal(button.disabled, false);
    });
    await test('editing selection during download suppresses stale delivery', async () => {
        const f = fixture(); const button = await ready(f); const pending = button.trigger('click');
        f.input.trigger('input');
        f.requests[1].resolve(new Response('%PDF-1.4\nfixture', {headers: {'Content-Type': 'application/pdf'}}));
        await pending; assert.equal(f.clicks.length, 0);
    });
    await test('missing PDF is explicit and cannot trigger regeneration', async () => {
        const f = fixture(); const pending = f.form.trigger('submit');
        f.reply(0, {ok: true, invoice: {number: 'A2024/000123'}, documents: []}); await pending;
        assert.match(f.status.textContent, /no té un PDF disponible/);
        assert.equal(f.results.children.length, 0); assert.equal(f.requests.length, 1);
    });
    await test('network failure has a safe message and retry recovers', async () => {
        const f = fixture(); const pending = f.form.trigger('submit');
        f.requests[0].reject(new TypeError('private implementation path')); await pending;
        assert.match(f.status.textContent, /No s’ha pogut connectar/);
        assert.doesNotMatch(f.status.textContent, /private/);
        await ready(f); assert.equal(f.results.children.length, 1);
    });
    await test('JSON parse failure never exposes engine diagnostics', async () => {
        const f = fixture(); const pending = f.form.trigger('submit');
        f.requests[0].resolve(new Response('<html>private stack</html>')); await pending;
        assert.equal(f.results.children.length, 0);
        assert.match(f.status.textContent, /La resposta no permet identificar/);
    });
    for (const data of [null, {}, {ok: false}, {ok: true, invoice: {number: 'X'}, documents: [null]},
        {ok: true, invoice: {number: 'X'}, documents: [{id: '17', type: 'PDF'}]}]) {
        await test('malformed metadata does not create a download button', async () => {
            const f = fixture(); const pending = f.form.trigger('submit'); f.reply(0, data); await pending;
            assert.equal(f.results.children.length, 0);
            assert.match(f.status.textContent, /La resposta no permet identificar/);
        });
    }
    await test('untrusted message remains text, not HTML', async () => {
        const f = fixture(); const pending = f.form.trigger('submit');
        f.reply(0, {ok: false, error: '<img src=x onerror=alert(1)>'}, 403); await pending;
        assert.equal(f.status.textContent, '<img src=x onerror=alert(1)>');
        assert.equal(f.status.children.length, 0);
    });
    for (const mime of ['text/html', 'application/json']) {
        await test('non-PDF response is not downloaded: ' + mime, async () => {
            const f = fixture(); const button = await ready(f); const pending = button.trigger('click');
            f.requests[1].resolve(new Response('private error', {headers: {'Content-Type': mime}}));
            await pending; assert.equal(f.clicks.length, 0); assert.equal(button.disabled, false);
        });
    }
    await test('authorization error on download allows a safe retry', async () => {
        const f = fixture(); const button = await ready(f); const pending = button.trigger('click');
        f.reply(1, {ok: false, error: 'No tens permís'}, 403); await pending;
        assert.equal(f.status.textContent, 'No tens permís');
        assert.equal(f.clicks.length, 0); assert.equal(button.disabled, false);
        const retry = button.trigger('click');
        f.requests[2].resolve(new Response('%PDF-1.4\nfixture', {headers: {'Content-Type': 'application/pdf'}}));
        await retry; assert.equal(f.clicks.length, 1);
    });
    console.log(`Historical documents DOM: ${passed} PASS / 0 FAIL; DOM/transport fixtures, no browser layout`);
})().catch(error => { console.error(error); process.exitCode = 1; });
