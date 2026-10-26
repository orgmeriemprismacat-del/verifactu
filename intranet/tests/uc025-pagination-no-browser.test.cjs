'use strict';
// Executes the production JS in a sandboxed DOM stub: no Chromium or enterprise network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

class Element {
    constructor(name) { this.name = name; this.hidden = true; this.children = []; this.handlers = {}; this.textContent = ''; }
    append(...children) { this.children.push(...children); }
    replaceChildren(...children) { this.children = [...children]; }
    addEventListener(event, handler) { this.handlers[event] = handler; }
    click() { if (this.handlers.click) this.handlers.click({preventDefault() {}}); }
}
class FormDataStub {
    constructor(form) {
        this.fields = new Map();
        if (form) for (const [name, element] of Object.entries(form.elements)) this.set(name, element.value);
    }
    set(name, value) { this.fields.set(name, String(value)); }
    get(name) { return this.fields.get(name); }
}
const form = new Element('form');
form.dataset = {mode: 'idpag'};
form.elements = {csrf_token: {value:'test-csrf'}, idpag: {value:'15'}};
const status = new Element('status');
const results = new Element('results');
const next = new Element('next');
const search = new Element('search');
const nodes = {'reconciliation-form':form, 'request-status':status, results,
    'next-candidates':next, 'search-candidates':search, 'new-review':null};
const documentStub = {getElementById:id => nodes[id] || null, createElement:name => new Element(name)};
const queue = [], calls = [];
const sandbox = {
    document:documentStub, FormData:FormDataStub,
    fetch: async (url, options) => {
        calls.push({url, action:options.body.get('action'), cursor:options.body.get('after_idpag')});
        const outcome = queue.shift();
        assert.ok(outcome, 'unexpected fetch');
        return {ok:outcome.ok, json:async () => outcome.body};
    },
};
vm.runInNewContext(
    fs.readFileSync(path.join(__dirname, '..', 'js', 'payment-reconciliation.js'), 'utf8'),
    sandbox, {timeout:2000}
);
const settle = () => new Promise(resolve => setImmediate(resolve));
let passed = 0;
function check(actual, expected, message) {
    assert.equal(actual, expected, message);
    ++passed; console.log('[PASS]', message);
}
(async () => {
    const page = {ok:true, body:{ok:true, candidates:[{IDPAG:15,ENROLLMENT_COUNT:2}], next_after_idpag:15}};
    queue.push(page);
    search.click(); await settle();
    check(next.hidden, false, 'candidate response exposes cursor');

    queue.push({ok:false, body:{ok:false, error:'synthetic 503'}});
    next.click(); await settle();
    check(next.hidden, true, 'failed pagination hides stale cursor');
    check(results.children.length, 0, 'failed pagination clears stale results');

    queue.push(page);
    search.click(); await settle();
    check(next.hidden, false, 'new search starts a fresh cursor');

    queue.push({ok:true, body:{ok:true, diagnostic_only:true, idpag:15,
        classification:'REVIEW_REQUIRED', findings:[], truncated_sources:[],
        snapshot:{enrollments:[],payments:[],allocations:[],notifications:[],
            signed_evidence:[],relations:[],receipt_claims:[]}}});
    form.handlers.submit({preventDefault() {}}); await settle();
    check(next.hidden, true, 'single IDPAG inspection clears page cursor');

    const count = calls.length;
    next.click(); await settle();
    check(calls.length, count, 'stale cursor cannot issue another request');
    check(status.textContent, 'Consulta completada.', 'final result acknowledged');
    console.log('UC025 pagination without browser: ' + passed + ' PASS / 0 FAIL');
})().catch(err => { console.error('[FAIL]',err); process.exitCode=1; });
