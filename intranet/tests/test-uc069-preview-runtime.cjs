'use strict';
// Execute the real preview/fencing functions with synthetic jQuery seams.
// No browser DOM, HTTP, session, HMAC, database or issuance is exercised.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/js/alumnes-genera-factura-abans-pagar.js'), 'utf8');
function fixture() {
    const values = { '#observacions': '', '#uc069-billing-province': ' Girona ', '#uc069-billing-country': 'ES', '#uc069-billing-id-type': 'NIF', '#uc069-billing-id-country': '' };
    const state = { fiscalAccepted: true, electronic: false };
    const requests = [], renders = [], errors = [], handlers = new Map();
    function $(selector) {
        return {
            length: 1,
            bind() { return this; }, remove() { return this; },
            html() { return this; }, click() { return this; }, keyup() { return this; },
            prop() { return this; }, attr() { return this; },
            on(event, target, fn) {
                handlers.set(String(selector) + '|' + event + '|' + (typeof target === 'string' ? target : ''), fn || target);
                return this;
            },
            val(value) { if (arguments.length) { values[selector] = value; return this; } return values[selector] || ''; },
            is() { return selector === '#uc069-accept-fiscal-preview' ? state.fiscalAccepted : (selector === '#uc004-e-fact' ? state.electronic : true); }, prev() { return this; }, addClass() { return this; }
        };
    }
    $.ajax = options => {
        const request = { options,
            done(fn) { this.resolve = fn; return this; },
            fail(fn) { this.reject = fn; return this; }
        };
        requests.push(request); return request;
    };
    $.when = () => ({ done() { return this; }, fail() { return this; } });
    const ctx = vm.createContext({ $, window: { location: { pathname: '/fixture' }, addEventListener() {} }, document: {}, console });
    vm.runInContext(source, ctx);
    requests[0].resolve('synthetic page');
    ctx.tePermisEdicio = true;
    ctx.recordRender = value => renders.push(value);
    ctx.recordError = value => errors.push(value);
    vm.runInContext(`
        uc004CsrfToken = '${'a'.repeat(64)}'; uc004EntityId = 7;
        selectedInscriptionIds = () => [11];
        renderUc004Preview = recordRender; showUc004Error = recordError;
    `, ctx);
    requests.length = 0;
    const run = code => vm.runInContext(code, ctx);
    const preview = () => { run('refreshUc004Preview(false)'); return requests.at(-1); };
    const response = province => ({ ok: true, contract_version: 'UC004-V3', emesa_abans_cobrament: 1, e_fact: state.electronic ? 1 : 0, fingerprint: 'b'.repeat(64), selection: { ids: [11] },
        billing: { entity_id: 7, province, country: 'ES', id_type: 'NIF' }, context: { billing_country_source: 'OPERATOR_DECLARED', billing_province_source: 'OPERATOR_DECLARED' } });
    return { state, values, requests, renders, errors, handlers, run, preview, response };
}
let passed = 0;
function test(name, action) { action(); passed++; console.log('[PASS] ' + name); }
test('Preview sends the normalized operator province', () => {
    const f = fixture(), request = f.preview();
    const payload = JSON.parse(request.options.data);
    assert.equal(payload.billing_province, 'Girona');
    assert.equal(payload.action, 'preview');
    assert.equal(payload.confirmed_fiscal_snapshot, undefined);
});
test('Missing province is omitted rather than inferred', () => {
    const f = fixture(); f.values['#uc069-billing-province'] = '';
    assert.equal('billing_province' in JSON.parse(f.preview().options.data), false);
});
test('Request immediately invalidates the previous acceptance', () => {
    const f = fixture(); f.run("uc004Fingerprint = 'c'.repeat(64); uc004Preview = {ok:true}");
    f.preview(); assert.equal(f.run('uc004Fingerprint'), ''); assert.equal(f.run('uc004Preview'), null);
});
test('Matching server declaration becomes the current preview', () => {
    const f = fixture(); f.preview().resolve(f.response('Girona'));
    assert.equal(f.renders.length, 1); assert.equal(f.run('uc004PreviewProvince'), 'Girona');
    assert.equal(f.run('uc004Fingerprint'), 'b'.repeat(64));
});
test('Province changed while request was in flight discards its response', () => {
    const f = fixture(), request = f.preview(); f.values['#uc069-billing-province'] = 'Barcelona';
    request.resolve(f.response('Girona')); assert.equal(f.renders.length, 0);
    assert.equal(f.run('uc004Fingerprint'), '');
});
test('Late success and late failure cannot replace a newer preview', () => {
    const f = fixture(), first = f.preview(), second = f.preview();
    second.resolve(f.response('Girona')); first.resolve(f.response('Girona')); first.reject({status:503});
    assert.equal(f.renders.length, 1); assert.equal(f.errors.length, 0);
    assert.equal(f.run('uc004Fingerprint'), 'b'.repeat(64));
});
test('Server dropped or changed the declared province: reject preview', () => {
    for (const province of [null, '', 'Barcelona']) {
        const f = fixture(); f.preview().resolve(f.response(province));
        assert.equal(f.renders.length, 0); assert.equal(f.errors.length, 1);
        assert.equal(f.run('uc004Fingerprint'), '');
    }
});
test('Unproven province cannot become an accepted preview', () => {
    const f = fixture(), response = f.response('Girona'); response.context = {};
    f.preview().resolve(response); assert.equal(f.renders.length, 0); assert.equal(f.errors.length, 1);
});
test('Different server entity or inscriptions cannot become current', () => {
    for (const mismatch of ['entity', 'selection']) {
        const f = fixture(), response = f.response('Girona');
        if (mismatch === 'entity') response.billing.entity_id = 8; else response.selection.ids = [12];
        f.preview().resolve(response); assert.equal(f.renders.length, 0); assert.equal(f.errors.length, 1);
    }
});
test('Actual confirm click sends the same province and explicit boolean consent', () => {
    const f = fixture(); f.preview().resolve(f.response('Girona'));
    f.handlers.get('#genera-factura-pas-2|click|#continue-pas-3')();
    const payload = JSON.parse(f.requests.at(-1).options.data);
    assert.equal(payload.action, 'confirm'); assert.equal(payload.confirmed_fiscal_snapshot, true);
    assert.equal(payload.billing_province, 'Girona'); assert.equal(payload.expected_fingerprint, 'b'.repeat(64));
});
test('Typing revokes acceptance immediately before any blur or request', () => {
    const f = fixture(); f.preview().resolve(f.response('Girona'));
    f.values['#uc069-billing-province'] = 'Barcelona';
    f.handlers.get('#observacions, #uc069-billing-province, #uc069-billing-country, #uc069-billing-id-type, #uc069-billing-id-country, #uc069-billing-document|input|')();
    assert.equal(f.run('uc004Fingerprint'), ''); assert.equal(f.run('uc004Preview'), null);
    assert.equal(f.requests.length, 1);
});
test('Confirm after a declaration change requests another preview first', () => {
    const f = fixture(); f.preview().resolve(f.response('Girona'));
    f.values['#uc069-billing-province'] = 'Barcelona';
    f.handlers.get('#genera-factura-pas-2|click|#continue-pas-3')();
    const payload = JSON.parse(f.requests.at(-1).options.data);
    assert.equal(payload.action, 'preview'); assert.equal(payload.billing_province, 'Barcelona');
});
test('Preview signs the visible fiscal country and document type', () => {
    const f = fixture(), payload = JSON.parse(f.preview().options.data);
    assert.equal(payload.billing_country, 'ES'); assert.equal(payload.billing_id_type, 'NIF');
    assert.equal('billing_id_country' in payload, false);
});
test('Changing fiscal country clears an inherited document classification', () => {
    const f = fixture(); f.values['#uc069-billing-country'] = 'FR';
    f.values['#uc069-billing-id-country'] = 'MA';
    f.handlers.get('#uc069-billing-country|input change|')();
    assert.equal(f.values['#uc069-billing-id-type'], ''); assert.equal(f.values['#uc069-billing-id-country'], '');
    assert.equal(f.run('uc004Fingerprint'), '');
});
test('Changing domicile during flight discards the previous preview', () => {
    const f = fixture(), pending = f.preview(); f.values['#uc069-billing-country'] = 'FR';
    pending.resolve(f.response('Girona')); assert.equal(f.renders.length, 0);
});
test('Server cannot silently restore the legacy ES domicile', () => {
    const f = fixture(); f.values['#uc069-billing-country'] = 'FR';
    f.preview().resolve(f.response('Girona')); assert.equal(f.renders.length, 0); assert.equal(f.errors.length, 1);
});
test('Foreign domicile and document jurisdiction are transmitted independently', () => {
    const f = fixture(); f.values['#uc069-billing-country'] = 'FR';
    f.values['#uc069-billing-id-type'] = '03'; f.values['#uc069-billing-id-country'] = 'MA';
    const payload = JSON.parse(f.preview().options.data);
    assert.equal(payload.billing_country, 'FR'); assert.equal(payload.billing_id_type, '03'); assert.equal(payload.billing_id_country, 'MA');
});
test('Unchecked explicit fiscal consent never dispatches a confirm request', () => {
    const f = fixture(); f.preview().resolve(f.response('Girona'));
    const countBefore = f.requests.length;
    f.state.fiscalAccepted = false;
    f.handlers.get('#genera-factura-pas-2|click|#continue-pas-3')();
    assert.equal(f.requests.length, countBefore);
    assert.match(f.errors.at(-1), /Revisa i confirma/);
});
test('Fiscal document changed during pending preview invalidates that result', () => {
    const f = fixture(), pending = f.preview();
    f.values['#uc069-billing-document'] = 'B12345674';
    pending.resolve(f.response('Girona'));
    assert.equal(f.renders.length, 0);
    assert.equal(f.run('uc004Fingerprint'), '');
});
test('Actual checked confirm sends the same electronic marker', () => {
    const f = fixture();
    f.state.electronic = true;
    f.preview().resolve(f.response('Girona'));
    f.handlers.get('#genera-factura-pas-2|click|#continue-pas-3')();
    const payload = JSON.parse(f.requests.at(-1).options.data);
    assert.equal(payload.action, 'confirm');
    assert.equal(payload.e_fact, 1);
});
test('Switching the checkbox invalidates the old preview and never confirms it', () => {
    const f = fixture();
    f.preview().resolve(f.response('Girona'));
    f.state.electronic = true;
    f.handlers.get('#genera-factura-pas-2|change|#uc004-e-fact')();
    const payload = JSON.parse(f.requests.at(-1).options.data);
    assert.equal(payload.action, 'preview');
    assert.equal(payload.e_fact, 1);
    assert.equal(f.run('uc004Fingerprint'), '');
});
console.log('UC-069 preview runtime seams: ' + passed + ' PASS / 0 FAIL');
