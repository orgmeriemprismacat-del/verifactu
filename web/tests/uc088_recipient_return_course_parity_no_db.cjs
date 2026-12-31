'use strict';
// UC-088 / UC-015/016: read-only browser return parity with the CURS page.
// Synthetic DOM/status responses only; never calls PAY/SIF, MySQL, Redsys or SMTP.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const canonical = relative => fs.readFileSync(path.join(root, 'web/public', relative));
const privateFile = relative => fs.readFileSync(path.join(root, 'sif/private/checkout-release', relative));
const php = canonical('respostaPagamentReceptor.php').toString('utf8');
const js = canonical('js1619773569/pay-recipient-return.js').toString('utf8');
const reader = canonical('ajax/consultar_estat_pagament_receptor.php').toString('utf8');
const manifest = JSON.parse(privateFile('release-manifest.json').toString('utf8'));
let checks = 0;
function check(ok, label) { assert.ok(ok, label); checks++; }
for (const file of ['respostaPagamentReceptor.php', 'js1619773569/pay-recipient-return.js', 'ajax/consultar_estat_pagament_receptor.php']) {
    check(canonical(file).equals(privateFile(file)), 'PAY private mirror byte parity: ' + file);
    const entries = manifest.files.filter(entry => entry.path === file);
    check(entries.length === 1, 'single release manifest entry: ' + file);
    check(entries[0].sha256 === crypto.createHash('sha256').update(privateFile(file)).digest('hex'),
        'PAY manifest hash fresh: ' + file);
}
for (const literal of [
    'prisma-container container separacio-peu', 'prisma-course-return-spinner',
    'mostrarRespostaOkPagamentAutomatic.min.css', 'mostrarRespostaOkPagamentAutomatic.min.js',
    'pay-recipient-return.js?ver=5', 'recipient-payment-refresh', 'recipient-payment-continue',
    'recipient_previous_view', 'pack_checkout_token', 'group_checkout_token',
    'RecipientScopedReturnContext::resolve', 'RecipientScopedReturnContext::continuation',
    "form-action 'self'", "script-src 'self'", 'fontawesome-free-7.3.1.min.js'
]) check(php.includes(literal), 'corporate shell / strict SIF boundary: ' + literal);
check(!php.includes("script-src 'self' 'unsafe-inline'"), 'CSP never permits inline JS');
check(!php.includes('DS_MERCHANT_URLOK'), 'return page never prepares a gateway charge');
check(php.includes('Consultar la compra'), 'return offers a neutral purchase consultation');
check(reader.includes("['CONFIRMED', 'REJECTED']") && reader.includes("['has_pending_balance']"),
    'signed reader requests current SIF scope only for terminal follow-up');
check(reader.includes("RecipientScopedReturnContext::continuation"),
    'balance reader requires valid same-session continuation');
check(js.includes('hasPendingBalance === false') && js.includes('has_pending_balance'),
    'zero remaining balance hides continuation without changing receipt state');
for (const literal of [
    'consultar_estat_pagament_receptor.php?view=', 'redirect: \'error\'',
    "method: 'GET'", "credentials: 'same-origin'", 'data-payment-state',
    'STOP_MS = 120000', 'MAX_READS = 24', "doc.addEventListener('visibilitychange'",
    "root.addEventListener('pagehide'", "root.addEventListener('pageshow'",
    "allowedDocumentStates = ['NOT_CHECKED', 'PENDING', 'READY']",
]) check(js.includes(literal), 'signed read-only status and retry: ' + literal);
check(!js.includes('Ds_Merchant') && !js.includes('window.location.assign'),
    'no card charge/repost from browser status script');

function node() {
    return {
        textContent: '', hidden: false, disabled: false, attributes: {}, events: {},
        setAttribute(k, v) { this.attributes[k] = v; },
        addEventListener(type, cb) { this.events[type] = cb; },
        querySelector(css) { return (this.children || {})[css] || null; }
    };
}
function mock(states, search = '?view=' + 'a'.repeat(32)) {
    const title = node(), message = node(), advice = node(), progress = node();
    const contact = node(), documentNote = node(), retry = node(), continuation = node();
    continuation.hidden = true;
    const status = node(), panel = node();
    status.children = {'h1': title, '.prisma-course-return-message': message};
    panel.children = {
        '.prisma-course-return-advice': advice, '.prisma-course-return-progress': progress,
        '.prisma-course-return-contact': contact, '.prisma-course-return-document-note': documentNote
    };
    const ids = {
        'pay-course-return-status': panel, 'recipient-payment-status': status,
        'recipient-payment-refresh': retry, 'recipient-payment-continue': continuation
    };
    const timers = [];
    let nextId = 1;
    const calls = [];
    const queue = states.slice();
    const doc = {
        hidden: false, events: {}, getElementById(id) { return ids[id] || null; },
        addEventListener(type, cb) { this.events[type] = cb; }
    };
    class AbortController {
        constructor() { this.signal = {aborted: false}; }
        abort() { this.signal.aborted = true; }
    }
    const win = {
        document: doc, location: {hostname: 'pay-dev.prisma.cat', search},
        AbortController,
        fetch: async (url, opts) => {
            calls.push({url, opts});
            const next = queue.shift();
            if (!next) throw Error('SYNTHETIC_NO_MORE_RESPONSES');
            if (next.error) return {ok: false, status: next.error, json: async () => ({})};
            return {ok: true, status: 200, json: async () => ({
                ok: true, payment: {status: next.status, document_status: next.document || 'PENDING', has_pending_balance: next.balance, retry_verified: next.verified}
            })};
        },
        setTimeout: (cb, delay) => {
            const t = {id: nextId++, cb, delay, cancelled: false};
            timers.push(t); return t.id;
        },
        clearTimeout: id => { const t = timers.find(item => item.id === id); if (t) t.cancelled = true; },
        events: {}, addEventListener(type, cb) { this.events[type] = cb; }
    };
    vm.runInNewContext(js, {window: win, URLSearchParams, Date, Array}, {timeout: 1000});
    return {
        panel, title, message, advice, progress, contact, documentNote, retry,
        continuation, calls, timers, win, doc,
        tick(delay) { const t = timers.find(item => item.delay === delay && !item.cancelled); assert.ok(t); t.cancelled = true; t.cb(); }
    };
}
async function settle() { await new Promise(resolve => setImmediate(resolve)); }
async function run() {
    const pending = mock([{status: 'PENDING'}, {status: 'PROCESSING'}, {status: 'CONFIRMED', document: 'READY', balance: true}]);
    await settle();
    check(pending.title.textContent === 'Estem confirmant el teu pagament', 'pending uses CURS heading');
    check(pending.continuation.hidden === true, 'no next payment while pending');
    check(pending.calls.length === 1, 'first read occurs automatically');
    pending.tick(3000);
    await settle();
    check(pending.title.textContent === 'Estem confirmant el teu pagament', 'processing stays reassuring');
    check(pending.continuation.hidden === true, 'no continuation while processing');
    pending.tick(3000);
    await settle();
    check(pending.title.textContent === 'El pagament s’ha registrat correctament', 'confirmed matches CURS heading');
    check(pending.panel.attributes['data-state'] === 'CONFIRMED', 'success state enables same checkmark');
    check(!pending.documentNote.hidden && pending.documentNote.textContent === 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.',
        'confirmed payment offers an approximate email-arrival estimate');
    check(!pending.documentNote.textContent.includes('PDF') && !pending.documentNote.textContent.includes('no acredita'),
        'success page never exposes internal SIF/PDF disclaimer');
    check(!pending.continuation.hidden, 'valid checkout offers remaining balance after confirmation');
    const paidInFull = mock([{status: 'CONFIRMED', balance: false}]);
    await settle();
    check(paidInFull.continuation.hidden === true, 'zero balance: no redundant remaining-payment button');
    check(paidInFull.panel.attributes['data-state'] === 'CONFIRMED', 'zero balance stays confirmed');
    const unknownBalance = mock([{status: 'CONFIRMED', balance: null}]);
    await settle();
    check(unknownBalance.continuation.hidden === false,
        'unavailable SIF scope may offer only neutral review, not a debt claim');
    const rejectedWithoutDebt = mock([{status: 'REJECTED', balance: false}]);
    await settle();
    check(rejectedWithoutDebt.continuation.hidden === true, 'rejected but zero balance: no second charge');
    check(pending.calls.every(call => call.opts.method === 'GET' && call.opts.credentials === 'same-origin'),
        'all payment reads are same-origin GET');

    const rejected = mock([{status: 'REJECTED'}]);
    await settle();
    check(rejected.continuation.hidden === false, 'existing rejected-intent recovery preserved');
    check(rejected.panel.attributes['data-state'] === 'REJECTED', 'rejected cannot look successful');
    const review = mock([{status: 'REVIEW'}]);
    await settle();
    check(review.continuation.hidden === true && review.contact.hidden === false,
        'review blocks new payment and shows secretary');
    check(review.retry.hidden === false, 'review supports manual read-only recheck');
    check(review.documentNote.hidden === true, 'review never promises an email confirmation');
    const cancelled = mock([{status: 'CANCELLED'}]);
    await settle();
    check(cancelled.continuation.hidden === true, 'cancelled never offers immediate new payment');

    const recovered = mock([{status:'CANCELLED', verified:true, balance:true}]);
    await settle();
    check(!recovered.continuation.hidden, 'verified bank retirement permits fresh fiscal confirmation');
    check(recovered.title.textContent.includes('sense cobrament'), 'verified retirement is not a paid receipt');
    check(recovered.calls.length === 1 && recovered.calls[0].opts.method === 'GET', 'verified recovery cannot launch another bank order');
    const noBalance = mock([{status:'CANCELLED', verified:true, balance:false}]);
    await settle();
    check(noBalance.continuation.hidden, 'verified retirement with zero balance never offers a new payment');
    const unverified = mock([{status:'CANCELLED', verified:'true', balance:true}]);
    await settle();
    check(unverified.continuation.hidden, 'only a strict server boolean can permit verified renewal');

    const expired = mock([{error: 410}]);
    await settle();
    check(expired.panel.attributes['data-state'] === 'UNAVAILABLE'
        && expired.continuation.hidden === true && expired.contact.hidden === false,
        'expired session fails closed with secretary contact');
    const bad = mock([], '?view=bad');
    await settle();
    check(bad.calls.length === 0 && bad.panel.attributes['data-state'] === 'UNAVAILABLE',
        'malformed selector never hits reader');
    console.log('UC088 RECIPIENT RETURN COURSE PARITY: ' + checks + ' PASS / 0 FAIL; read-only, no external services');
}
run().catch(e => { console.error('UC088 recipient return test failed:', e); process.exitCode = 1; });
