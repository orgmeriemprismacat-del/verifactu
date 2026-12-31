/* Standalone Node regression for the real shared OTP client (DOM/HTTP mocked). */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../../../web/public/js1619773569/fresh-paid-access-code.js'), 'utf8');
const controller = fs.readFileSync(path.resolve(__dirname, '../../src/Http/HistoricalPaymentAccessController.php'), 'utf8');
const gateway = fs.readFileSync(path.resolve(__dirname, '../../public/pay-web.php'), 'utf8');
const otp = controller.slice(controller.indexOf('public static function otp('));
assert.ok(gateway.includes('ConnectionFactory::makePaymentAccessWebReader($config)'));
assert.ok(otp.includes('ConnectionFactory::makePaymentAccessWebReader($config)'));
assert.ok(!otp.includes('ConnectionFactory::makeLegacy($config)'));
assert.ok(otp.indexOf('makePaymentAccessWebReader($config)') < otp.indexOf('$service->resolve('));
assert.ok(otp.includes("getenv('SIF_ENV') === 'development'"));
assert.match(otp, /return \['ok' => true, 'already_verified' => false\]/);
console.log('PASS historical OTP reuses guarded WEB reader and retains neutral response');

function element(value = '') {
    return {value, dataset: {}, hidden: false, disabled: false, attrs: {}, events: {},
        addEventListener(name, fn) { this.events[name] = fn; },
        setAttribute(name, val) { this.attrs[name] = val; },
        removeAttribute(name) { delete this.attrs[name]; },
        focus() {}, click() { this.events.click(); }};
}
const tick = () => new Promise(resolve => setImmediate(resolve));
function setup(historical, prefix, results) {
    const nodes = Object.fromEntries(['checkout_token','prisma-pay-request-code','prisma-pay-verify-code','prisma-pay-code','prisma-pay-code-step','prisma-pay-code-status','prisma-pay-otp-verified','form_enviar_dades'].map(id => ['#' + id, element()]));
    const panel = element();
    panel.dataset.prismaHistoricalAccess = historical ? '1' : '0';
    panel.querySelector = s => nodes[s] || null;
    if (historical) delete nodes['#form_enviar_dades'];
    nodes['#checkout_token'].value = historical ? 'h1.0123456789abcdef' : 'normal-synthetic-token';
    const root = {querySelector: s => s === '.prisma-pay-otp' ? panel : nodes[s] || null};
    const requests = [], navigations = [];
    const window = {location:{pathname: prefix, replace: url => navigations.push(url)}};
    vm.runInNewContext(source, {window, URLSearchParams, fetch: async (url, opts) => {
        requests.push({url, body: Object.fromEntries(new URLSearchParams(opts.body)), opts});
        const result = results.shift();
        assert.ok(result, 'unexpected request');
        return {ok: true, json: async () => result};
    }});
    window.prismaPaidAccessCodeInit(root);
    return {nodes, panel, root, requests, navigations, window};
}
(async () => {
    for (const prefix of ['/pagament/', '/pagaments/', '/regal/pagament/']) {
        const next = prefix + '?view=1234567890abcdef';
        const t = setup(true, prefix, [{ok:true,verified:false},{ok:true,already_verified:false},{ok:true,verified:true,redirect:next}]);
        await tick();
        assert.deepEqual(t.navigations, []);
        t.nodes['#prisma-pay-request-code'].click();
        await tick();
        assert.deepEqual(t.requests[1].body, {checkout_token:'h1.0123456789abcdef'});
        assert.equal(t.nodes['#prisma-pay-code-step'].hidden,false);
        t.nodes['#prisma-pay-code'].value='123456';
        t.nodes['#prisma-pay-verify-code'].click();
        await tick();
        assert.deepEqual(t.requests[2].body, {checkout_token:'h1.0123456789abcdef',code:'123456'});
        assert.deepEqual(t.navigations,[next]);
    }
    for (const redirect of ['https://evil.example/', '//evil.example/', '/pagaments/?view=1234567890abcdef', '/pagament/?view=1234567890abcdef&x=1', undefined]) {
        const t = setup(true,'/pagament/',[{ok:true,verified:true,redirect}]);
        await tick();
        assert.deepEqual(t.navigations, []);
        assert.equal(t.nodes['#prisma-pay-otp-verified'].value,'0');
    }
    const normal = setup(false,'/regal/pagament/',[{ok:true,verified:true}]);
    await tick();
    assert.equal(normal.nodes['#form_enviar_dades'].dataset.otpLocked,'0');
    assert.equal(normal.nodes['#prisma-pay-otp-verified'].value,'1');
    assert.deepEqual(normal.navigations,[]);
    normal.window.prismaPaidAccessCodeInit(normal.root);
    await tick();
    assert.equal(normal.requests.length,1);
    console.log('PASS 3 historic route flows, 5 unsafe redirect denials, normal OTP and repeat initialization');
})().catch(err => {console.error(err); process.exitCode = 1;});
