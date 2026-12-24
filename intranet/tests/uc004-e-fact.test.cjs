const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../public/js/alumnes-genera-factura-abans-pagar.js'), 'utf8');
function harness() {
    let checked = false;
    const pending = [], errors = [], rendered = [];
    const chain = {bind() { return this; }, remove() { return this; }, done() { return this; }, fail() { return this; }};
    function $(selector) {
        if (selector === '#uc004-e-fact') return {is: () => checked};
        if (selector === '#observacions') return {val: () => ''};
        return chain;
    }
    $.ajax = () => chain;
    const ctx = vm.createContext({window: {location: {pathname: '/alumnes/'}, addEventListener() {}}, document: {}, $});
    vm.runInContext(source, ctx);
    ctx.selectedInscriptionIds = () => [11, 12];
    ctx.uc069DeclaredProvince = () => '';
    ctx.uc069RecipientFields = () => ({billing_country: 'ES'});
    ctx.clearUc004PreviewFields = () => {};
    ctx.renderUc004Preview = response => rendered.push(response);
    ctx.showUc004Error = message => errors.push(message);
    ctx.secureUc004Request = payload => {
        const request = {payload}; pending.push(request);
        return {done(callback) {request.resolve = callback; return this;}, fail() {return this;}};
    };
    vm.runInContext('uc004EntityId = 51', ctx);
    const preview = () => vm.runInContext('refreshUc004Preview(false)', ctx);
    const state = () => vm.runInContext('uc004PreviewElectronicFlag', ctx);
    const response = (flag, version = 'UC004-V4') => ({
        ok: true, contract_version: version, e_fact: flag, emesa_abans_cobrament: 1,
        fingerprint: 'a'.repeat(64), selection: {ids: [11, 12]},
        billing: {entity_id: 51, country: 'ES'}, context: {billing_country_source: 'OPERATOR_DECLARED'}
    });
    return {pending, errors, rendered, setChecked: value => {checked = value;}, preview, state, response, ctx};
}
test('unchecked and checked preview send exactly 0 and 1', () => {
    const h = harness();
    h.preview();
    assert.equal(h.pending[0].payload.e_fact, 0);
    assert.equal(h.pending[0].payload.mail_review, true);
    h.pending[0].resolve(h.response(0));
    assert.equal(h.state(), 0);
    h.setChecked(true);
    h.preview();
    assert.equal(h.state(), null);
    assert.equal(h.pending[1].payload.e_fact, 1);
    h.pending[1].resolve(h.response(1));
    assert.equal(h.state(), 1);
});
test('late response after checkbox change cannot restore old preview', () => {
    const h = harness();
    h.preview();
    h.setChecked(true);
    h.preview();
    h.pending[0].resolve(h.response(0));
    assert.equal(h.state(), null);
    h.pending[1].resolve(h.response(1));
    assert.equal(h.state(), 1);
    assert.equal(h.rendered.length, 1);
});
test('wrong electronic flag or old server contract fails closed', () => {
    const h = harness();
    h.setChecked(true);
    h.preview();
    h.pending[0].resolve(h.response(0));
    assert.equal(h.state(), null);
    h.preview();
    h.pending[1].resolve(h.response(1, 'UC004-V2'));
    assert.equal(h.state(), null);
    h.preview();
    h.pending[2].resolve(h.response(1, 'UC004-V3'));
    assert.equal(h.state(), null);
    assert.equal(h.errors.length, 3);
    assert.equal(h.rendered.length, 0);
});
test('one optional checkbox and same confirm request carry preview flag', () => {
    assert.match(source, /id: 'uc004-e-fact', type: 'checkbox'/);
    assert.match(source, /Es farà factura electrònica\?/);
    assert.match(source, /electronicFlag !== uc004PreviewElectronicFlag/);
    assert.match(source, /action: 'confirm',[\s\S]*?e_fact: electronicFlag/);
    assert.match(source, /response\.contract_version !== 'UC004-V4' \|\| response\.e_fact !== electronicFlag/);
    assert.match(source, /on\('change', '#uc004-e-fact', function\(\) \{\s*invalidateUc004Preview\(\)/);
});
