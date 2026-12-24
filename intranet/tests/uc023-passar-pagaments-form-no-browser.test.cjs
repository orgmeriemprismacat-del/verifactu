'use strict';

const assert = require('node:assert/strict');
const uc = require('../public/js/passar-pagaments-uc023-form.js');
let pass = 0, fail = 0;

function check(name, fn) {
    try { fn(); console.log('PASS ' + name); pass++; }
    catch (e) { console.error('FAIL ' + name + ': ' + e.message); fail++; }
}
function element(value = '') {
    return {
        value, checked: false, required: false, hidden: false,
        placeholder: '', textContent: '', attributes: {}, listeners: {},
        setAttribute(k, v) { this.attributes[k] = v; },
        addEventListener(event, fn) { this.listeners[event] = fn; },
        fire(event) {
            if (!this.listeners[event]) throw new Error('Missing listener ' + event);
            this.listeners[event]();
        }
    };
}

const selectors = [
    '[data-uc023-id-insc]',
    '[data-uc023-origin]', '[data-uc023-reference]',
    '[data-uc023-amount]', '[data-uc023-movement-date]',
    '[data-uc023-reference-label]', '[data-uc023-help]',
    '[data-uc023-help-button]', '[data-uc023-bank-review-group]',
    '[data-uc023-bank-review]', '[data-uc023-billing-mode]',
    '[data-uc023-saved-entity-group]', '[data-uc023-saved-entity]',
    '[data-uc023-custom-group]', '[data-uc023-fiscal-confirmation]',
    '[data-uc023-fiscal-province]','[data-uc023-fiscal-province-group]'
];
const controls = Object.fromEntries(selectors.map(s => [s, element()]));
for (const field of ['name', 'nif', 'address', 'city', 'province', 'country', 'cp']) {
    controls['[data-uc023-billing-' + field + ']'] = element();
}
controls['[data-uc023-id-insc]'].value = '17';
controls['[data-uc023-fiscal-province]'].value='Barcelona';
controls['[data-uc023-origin]'].value = 'TPV';
controls['[data-uc023-billing-mode]'].value = 'ORIGINAL';
controls['[data-uc023-reference]'].value = 'TPV-EXISTING';
controls['[data-uc023-amount]'].value = '40.50';
controls['[data-uc023-movement-date]'].value = '2026-10-23';
const host = {querySelector(selector) { return controls[selector] || null; }};
const selected = [];
const app = uc.mount(host, id => selected.push(id));

check('original mode shows no alternate fiscal fields', () => {
    assert.equal(controls['[data-uc023-saved-entity-group]'].hidden, true);
    assert.equal(controls['[data-uc023-custom-group]'].hidden, true);
});
check('TPV help points to real DS_ORDER', () => {
    assert.match(controls['[data-uc023-help]'].textContent, /número de comanda/);
    assert.equal(controls['[data-uc023-bank-review-group]'].hidden, true);
});
check('TPV never generates a human bank confirmation', () => {
    assert.equal(app.readDraft().bank_review_confirmed, false);
});
check('TPV reference belongs to original source', () => {
    assert.equal(app.readDraft().payment_reference, 'TPV-EXISTING');
});
check('TPV help button is accessible toggle', () => {
    controls['[data-uc023-help-button]'].fire('click');
    assert.equal(controls['[data-uc023-help]'].hidden, false);
    assert.equal(controls['[data-uc023-help-button]'].attributes['aria-expanded'], 'true');
});
check('changing source to BBVA clears stale TPV order', () => {
    controls['[data-uc023-origin]'].value = 'BBVA';
    controls['[data-uc023-origin]'].fire('change');
    assert.equal(controls['[data-uc023-reference]'].value, '');
    assert.equal(controls['[data-uc023-bank-review-group]'].hidden, false);
    assert.equal(controls['[data-uc023-bank-review]'].required, true);
});
check('movement amount and date remain exact text, not float', () => {
    const draft = app.readDraft();
    assert.equal(draft.amount, '40.50');
    assert.equal(draft.movement_date, '2026-10-23');
});
check('bank fields describe transfer references', () => {
    assert.equal(controls['[data-uc023-reference-label]'].textContent, 'Referència de la transferència');
    assert.match(controls['[data-uc023-help]'].textContent, /detall del moviment/);
});
check('bank checkbox is unchecked on source change', () => {
    assert.equal(controls['[data-uc023-bank-review]'].checked, false);
    controls['[data-uc023-reference]'].value = 'BBVA-TRANSF-01';
    controls['[data-uc023-bank-review]'].checked = true;
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
});
check('editing bank reference invalidates reviewed receipt', () => {
    controls['[data-uc023-reference]'].value = 'BBVA-TRANSF-02';
    controls['[data-uc023-reference]'].fire('input');
    assert.equal(controls['[data-uc023-bank-review]'].checked, false);
    assert.equal(app.readDraft().bank_review_confirmed, false);
});
check('silent reference mutation cannot preserve checked bank approval', () => {
    controls['[data-uc023-reference]'].value = 'BBVA-TRANSF-03';
    controls['[data-uc023-bank-review]'].checked = true;
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
    controls['[data-uc023-reference]'].value = 'BBVA-TRANSF-04';
    assert.equal(app.readDraft().bank_review_confirmed, false);
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
});
check('changing payment amount invalidates previous bank and fiscal approvals', () => {
    const amount = controls['[data-uc023-amount]'];
    amount.value = '40.50';
    controls['[data-uc023-bank-review]'].checked = true;
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
    amount.value = '41.00';
    amount.fire('input');
    assert.equal(app.readDraft().bank_review_confirmed, false);
    assert.equal(app.readDraft().amount, '41.00');
});
check('changing movement date invalidates prior bank approval', () => {
    const date = controls['[data-uc023-movement-date]'];
    date.value = '2026-10-23';
    controls['[data-uc023-bank-review]'].checked = true;
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
    date.value = '2026-10-22';
    date.fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, false);
    assert.equal(app.readDraft().movement_date, '2026-10-22');
});
check('changing bank to Caixa clears reference and check', () => {
    controls['[data-uc023-reference]'].value = 'BBVA-REF';
    controls['[data-uc023-origin]'].value = 'CAIXA';
    controls['[data-uc023-origin]'].fire('change');
    assert.equal(controls['[data-uc023-reference]'].value, '');
    assert.equal(controls['[data-uc023-bank-review]'].checked, false);
});
check('Caixa help does not claim a precise bank button name', () => {
    assert.match(uc.configForOrigin('CAIXA').help, /detall del moviment/);
});
check('saved-entity fiscal mode reveals lookup only', () => {
    controls['[data-uc023-billing-mode]'].value = 'SAVED_ENTITY';
    controls['[data-uc023-billing-mode]'].fire('change');
    assert.equal(controls['[data-uc023-saved-entity-group]'].hidden, false);
    assert.equal(controls['[data-uc023-saved-entity]'].required, true);
});
check('saved entity emits ID only and resets confirmation', () => {
    controls['[data-uc023-fiscal-confirmation]'].checked = true;
    controls['[data-uc023-saved-entity]'].value = '17';
    controls['[data-uc023-saved-entity]'].fire('change');
    assert.deepEqual(selected, ['17']);
    assert.equal(controls['[data-uc023-fiscal-confirmation]'].checked, false);
    assert.equal(app.readDraft().billing_entity_id, '17');
});
check('custom fiscal mode does not leak previous selected entity', () => {
    controls['[data-uc023-billing-mode]'].value = 'CUSTOM';
    controls['[data-uc023-billing-mode]'].fire('change');
    assert.equal(controls['[data-uc023-saved-entity-group]'].hidden, true);
    assert.equal(controls['[data-uc023-custom-group]'].hidden, false);
    assert.equal(app.readDraft().billing_entity_id, undefined);
});
check('editing custom fiscal data invalidates approval', () => {
    const name = controls['[data-uc023-billing-name]'];
    const address = controls['[data-uc023-billing-address]'];
    name.value = 'Empresa Sintètica';
    address.value = 'Adreça inicial';
    controls['[data-uc023-fiscal-confirmation]'].checked = true;
    controls['[data-uc023-fiscal-confirmation]'].fire('change');
    assert.equal(app.readDraft().fiscal_confirmed_in_ui, true);
    address.value = 'Adreça nova';
    address.fire('input');
    assert.equal(controls['[data-uc023-fiscal-confirmation]'].checked, false);
    assert.equal(app.readDraft().fiscal_confirmed_in_ui, false);
});
check('silent custom-data mutation invalidates frozen fiscal snapshot', () => {
    const field = controls['[data-uc023-billing-country]'];
    field.value = 'ES';
    controls['[data-uc023-fiscal-confirmation]'].checked = true;
    controls['[data-uc023-fiscal-confirmation]'].fire('change');
    assert.equal(app.readDraft().fiscal_confirmed_in_ui, true);
    field.value = 'FR';
    assert.equal(app.readDraft().fiscal_confirmed_in_ui, false);
});
check('changing bank source invalidates fiscal approval', () => {
    controls['[data-uc023-fiscal-confirmation]'].checked = true;
    controls['[data-uc023-fiscal-confirmation]'].fire('change');
    controls['[data-uc023-origin]'].value = 'BBVA';
    controls['[data-uc023-origin]'].fire('change');
    assert.equal(app.readDraft().fiscal_confirmed_in_ui, false);
});
check('silent amount mutation fails the frozen receipt comparison', () => {
    controls['[data-uc023-origin]'].value = 'BBVA';
    controls['[data-uc023-origin]'].fire('change');
    controls['[data-uc023-reference]'].value = 'BANK-REF-NEW';
    controls['[data-uc023-amount]'].value = '15.25';
    controls['[data-uc023-bank-review]'].checked = true;
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
    controls['[data-uc023-amount]'].value = '15.26';
    assert.equal(app.readDraft().bank_review_confirmed, false);
});
check('enrollment selection is a hint and never bank evidence', () => {
    assert.equal(app.readDraft().id_insc, '17');
    assert.equal(app.readDraft().uuid_operation, undefined);
});
check('changing selected enrollment invalidates bank approval', () => {
    controls['[data-uc023-origin]'].value = 'BBVA';
    controls['[data-uc023-origin]'].fire('change');
    controls['[data-uc023-reference]'].value = 'BANK-ENROLLMENT';
    controls['[data-uc023-bank-review]'].checked = true;
    controls['[data-uc023-bank-review]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, true);
    controls['[data-uc023-id-insc]'].value = '18';
    controls['[data-uc023-id-insc]'].fire('change');
    assert.equal(app.readDraft().bank_review_confirmed, false);
    assert.equal(app.readDraft().fiscal_confirmed_in_ui, false);
});
check('saved entity preview requires declared province and invalidates fiscal acceptance', () => {
    controls['[data-uc023-billing-mode]'].value = 'SAVED_ENTITY';
    controls['[data-uc023-billing-mode]'].fire('change');
    assert.equal(controls['[data-uc023-fiscal-province-group]'].hidden,false);
    assert.equal(app.readDraft().billing_province,'Barcelona');
    controls['[data-uc023-fiscal-confirmation]'].checked=true;
    controls['[data-uc023-fiscal-confirmation]'].fire('change');
    assert.equal(app.readDraft().fiscal_confirmed_in_ui,true);
    controls['[data-uc023-fiscal-province]'].value='Girona';
    controls['[data-uc023-fiscal-province]'].fire('input');
    assert.equal(app.readDraft().fiscal_confirmed_in_ui,false);
    assert.equal(app.readDraft().billing_province,'Girona');
});
check('custom billing conceals separate province field', () => {
    controls['[data-uc023-billing-mode]'].value='CUSTOM';
    controls['[data-uc023-billing-mode]'].fire('change');
    assert.equal(controls['[data-uc023-fiscal-province-group]'].hidden,true);
    assert.equal(app.readDraft().billing_province,undefined);
});
check('readDraft never claims bank MAC, verified_by or CHARGE', () => {
    const draft = app.readDraft();
    assert.equal(draft.bank_evidence_mac, undefined);
    assert.equal(draft.actor_id, undefined);
    assert.equal(draft.verified_by, undefined);
    assert.equal(draft.uuid_payment, undefined);
});
check('unknown origin fails closed', () => {
    assert.throws(() => uc.configForOrigin('BANCO'), TypeError);
});
check('unknown fiscal mode fails closed', () => {
    assert.equal(uc.modeIsValid('OTHER'), false);
    controls['[data-uc023-billing-mode]'].value = 'OTHER';
    assert.throws(() => controls['[data-uc023-billing-mode]'].fire('change'), TypeError);
});
console.log('UC023 staged form: ' + pass + ' PASS / ' + fail + ' FAIL');
process.exitCode = fail === 0 ? 0 : 1;
