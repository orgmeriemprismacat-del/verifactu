'use strict';
// Real navigation module with a DOM/fetch double; no browser/HTTP/fiscal write.
const assert = require('node:assert/strict');
const api = require('../js/uc076-invoice-selection.js');
class Element {
    constructor(doc) { this.ownerDocument = doc; this.children = []; this.listeners = {}; this.disabled = false; this.parent = null; this.textContent = ''; }
    append(...nodes) { nodes.forEach(n => { n.parent = this; this.children.push(n); }); }
    appendChild(n) { this.append(n); }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    setAttribute() {}
    contains(n) { return this === n || this.children.some(c => c.contains(n)); }
    remove() { if (this.parent) this.parent.children = this.parent.children.filter(n => n !== this); this.parent = null; }
    set innerHTML(v) { throw new Error('HTML injection'); }
}
function harness(options = {}) {
    const posts = [], calls = [], responses = [], events = [];
    const doc = {defaultView: {AbortController}, createElement(tag) {
        const el = new Element(doc);
        if (tag === 'form') el.submit = () => posts.push({action: el.action, method: el.method,
            fields: Object.fromEntries(el.children.map(n => [n.name, n.value]))});
        return el;
    }};
    doc.body = new Element(doc); const panel = new Element(doc); doc.body.append(panel);
    const wrap = value => ({ok: value.ok, status: value.status || (value.ok ? 200 : 503), headers: {get: () => 'application/json'}, json: async () => value});
    const controller = api.mount(panel, {uuid: '00000000-0000-4000-8000-000000000076', csrf: 'a'.repeat(64),
        beforeNavigate: options.beforeNavigate || (() => true), onNavigate: () => events.push('navigate'), fetch: async (url, init) => {
            calls.push({url, init, body: JSON.parse(init.body)}); const value = responses.shift();
            if (value instanceof Error) throw value;
            if (typeof value === 'function') return value();
            return wrap(value);
        }});
    return {controller, doc, panel, posts, calls, responses, events, wrap};
}
const selected = {ok: true, uuid_factura: '00000000-0000-4000-8000-000000000076', selection_id: 'b'.repeat(32)};
(async () => {
    let count = 0; const pass = label => { count++; console.log('[PASS] ' + label); };
    let h = harness(); assert.equal(h.calls.length, 0); pass('mount performs no automatic navigation request');
    h.responses.push(selected); await h.controller.open();
    assert.equal(h.calls[0].url, '/ajax/alumnes/uc076-invoice-selection.php');
    assert.equal(h.calls[0].init.headers['X-CSRF-Token'], 'a'.repeat(64)); assert.equal(h.calls[0].init.redirect, 'error');
    assert.deepEqual(h.calls[0].body, {uuid_factura: selected.uuid_factura}); pass('fixed same-origin POST carries only invoice identity with purpose token');
    assert.deepEqual(h.posts[0], {action: '/uc076-registre-subsanacio.php', method: 'POST', fields: {selection_id: selected.selection_id, entry_csrf: 'a'.repeat(64)}});
    assert.equal(JSON.stringify(h.posts).includes(selected.uuid_factura), false); assert.equal(h.events.length, 1);
    pass('navigation POST carries opaque context and CSRF without UUID in URL or form');
    h = harness({beforeNavigate: () => false}); await h.controller.open(); assert.equal(h.calls.length, 0); pass('pending operation or declined draft confirmation blocks handoff');
    h = harness(); let finish; h.responses.push(() => new Promise(resolve => { finish = () => resolve(h.wrap(selected)); }));
    const a = h.controller.open(), b = h.controller.open(); assert.equal(h.calls.length, 1); finish(); await Promise.all([a,b]);
    assert.equal(h.posts.length, 1); pass('double click creates one request and one navigation');
    h = harness(); h.responses.push({...selected, uuid_factura: 'foreign'}); await h.controller.open(); assert.equal(h.posts.length, 0); pass('foreign invoice response cannot navigate');
    h = harness(); h.responses.push({...selected, selection_id: '<script>'}); await h.controller.open(); assert.equal(h.posts.length, 0); pass('invalid context token cannot reach form');
    h = harness(); h.responses.push({ok: false, status: 403}); await h.controller.open(); assert.equal(h.posts.length, 0); assert(h.controller.message.textContent.includes('permís')); pass('authorization failure remains a visible denial');
    h = harness(); h.responses.push({ok: false, status: 409}); await h.controller.open(); assert(h.controller.message.textContent.includes('pendent')); pass('uncertain prior operation is preserved');
    h = harness(); h.responses.push(new Error('lost response')); await h.controller.open(); assert.equal(h.posts.length, 0); assert.equal(h.calls.length, 1); pass('transport error does not retry or navigate automatically');
    h = harness(); let release; h.responses.push(() => new Promise(resolve => { release = () => resolve(h.wrap(selected)); }));
    const late = h.controller.open(); const signal = h.calls[0].init.signal; h.controller.destroy(); release(); await late;
    assert.equal(signal.aborted, true); assert.equal(h.posts.length, 0); pass('changing invoice aborts and ignores stale selection response');
    console.log(`UC076 selection browser: ${count} PASS / 0 FAIL; DOM/fetch double only`);
})().catch(e => { console.error(e); process.exitCode = 1; });
