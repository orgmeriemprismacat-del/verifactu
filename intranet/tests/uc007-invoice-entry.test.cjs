'use strict';

// Real adapter in a synthetic DOM. Navigation is captured; no browser or HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../public/js/uc007-invoice-entry.js'), 'utf8');

class Element {
    constructor(tag, id = '') {
        this.tagName = tag.toUpperCase(); this.id = id; this.children = [];
        this.attributes = {}; this.listeners = {}; this.value = ''; this.textContent = '';
    }
    setAttribute(key, value) { this.attributes[key] = String(value); }
    getAttribute(key) { return this.attributes[key] ?? null; }
    appendChild(child) { child.parentElement = this; this.children.push(child); return child; }
    remove() {
        if (this.parentElement) this.parentElement.children = this.parentElement.children.filter(x => x !== this);
        this.parentElement = null;
    }
    addEventListener(name, listener) { (this.listeners[name] ??= []).push(listener); }
    matches(selector) {
        if (selector[0] === '#') return this.id === selector.slice(1);
        if (selector === '.modal-body') return this.className === 'modal-body';
        return selector === '[data-uc007-enrollment]' && this.getAttribute('data-uc007-enrollment') !== null;
    }
    closest(selector) {
        for (let element = this; element; element = element.parentElement) if (element.matches(selector)) return element;
        return null;
    }
    querySelector(selector) {
        for (const child of this.children) {
            if (child.matches(selector)) return child;
            const found = child.querySelector(selector); if (found) return found;
        }
        return null;
    }
}

function fixture({enabled = true, readyState = 'complete', maximum = '9223372036854775807', jquery = false} = {}) {
    const body = new Element('body');
    const listeners = {}; const locations = []; const jqueryListeners = [];
    const document = {
        readyState,
        createElement: tag => new Element(tag),
        getElementById: id => body.querySelector('#' + id),
        addEventListener(name, callback, capture) { (listeners[name] ??= []).push({callback, capture}); }
    };
    let section, form, field, status;
    if (enabled) {
        section = body.appendChild(new Element('section', 'uc007-invoice-entry'));
        section.setAttribute('data-uc007-max-id', maximum);
        form = section.appendChild(new Element('form', 'uc007-invoice-entry-form'));
        field = form.appendChild(new Element('input', 'uc007-invoice-entry-id'));
        status = section.appendChild(new Element('output', 'uc007-invoice-entry-status'));
    }
    const modal = body.appendChild(new Element('div', 'modalConsultaInformacio'));
    const modalBody = modal.appendChild(new Element('div')); modalBody.className = 'modal-body';
    const enrollment = modalBody.appendChild(new Element('span', 'id-insc')); enrollment.textContent = '12';
    const window = {location: {assign(value) { locations.push(value); }},
        fetch() { throw new Error('Entry must not perform HTTP'); }};
    if (jquery) window.jQuery = () => ({on(name, selector, callback) { jqueryListeners.push({name, selector, callback}); }});
    vm.runInNewContext(source, {document, window}, {filename: 'uc007-invoice-entry.js'});
    const event = target => ({target, prevented: false, stopped: false,
        preventDefault() { this.prevented = true; }, stopPropagation() { this.stopped = true; }});
    const dispatch = (name, target) => {
        const e = event(target); for (const item of listeners[name] ?? []) item.callback(e); return e;
    };
    const submit = value => {
        field.value = value; const e = event(form);
        for (const listener of form.listeners.submit ?? []) listener(e);
        return e;
    };
    return {body, document, listeners, locations, jqueryListeners, form, field, status, modal, modalBody,
        enrollment, dispatch, submit, event};
}

const tests = [];
function test(name, callback) {
    try { callback(); tests.push({name, status: 'PASS'}); }
    catch (error) { tests.push({name, status: 'FAIL', detail: error.message}); }
}
test('Missing entry leaves unrelated Consulta alumne untouched', () => {
    const f = fixture({enabled: false}); assert.deepEqual(f.listeners, {}); assert.deepEqual(f.locations, []);
});
test('DOMContentLoaded initializes the real form', () => {
    const f = fixture({readyState: 'loading'}); assert.equal(f.form.listeners.submit, undefined);
    f.dispatch('DOMContentLoaded'); assert.equal(f.form.listeners.submit.length, 1);
    assert.equal(f.submit('12').prevented, true); assert.deepEqual(f.locations, ['/intranet-dev/alumnes/factura/#/enrollment/12']);
});
test('Ready document initializes without waiting for a missed event', () => {
    const f = fixture(); f.submit('13'); assert.equal(f.locations[0], '/intranet-dev/alumnes/factura/#/enrollment/13');
});
test('Identifier beyond JS safe integer is preserved as decimal text', () => {
    const f = fixture(); f.submit('9007199254740993');
    assert.equal(f.locations[0], '/intranet-dev/alumnes/factura/#/enrollment/9007199254740993');
});
test('Exact PHP integer maximum remains representable in navigation', () => {
    const f = fixture(); f.submit('9223372036854775807');
    assert.equal(f.locations[0], '/intranet-dev/alumnes/factura/#/enrollment/9223372036854775807');
});
test('Leading zeros normalize without numeric conversion', () => {
    const f = fixture(); f.submit(' 00000012 '); assert.equal(f.locations[0], '/intranet-dev/alumnes/factura/#/enrollment/12');
});
for (const value of ['0', '', '-1', '1.5', '1e3', '9223372036854775808', '9'.repeat(40), 'https://other.invalid/', '<img src=x>', '12/13']) {
    test('Invalid identifier cannot navigate: ' + JSON.stringify(value), () => {
        const f = fixture(); assert.equal(f.submit(value).prevented, true);
        assert.equal(f.locations.length, 0); assert.match(f.status.textContent, /vàlid/);
    });
}
test('Actual server bound also supports a 32-bit host', () => {
    const f = fixture({maximum: '2147483647'}); f.submit('2147483647'); f.submit('2147483648');
    assert.deepEqual(f.locations, ['/intranet-dev/alumnes/factura/#/enrollment/2147483647']);
});
test('Malformed server bound fails closed', () => {
    const f = fixture({maximum: 'not-a-number'}); assert.equal(f.form.listeners.submit, undefined);
    assert.deepEqual(f.locations, []);
});
test('Existing modal composes one canonical invoice link', () => {
    const f = fixture(); const link = f.modalBody.querySelector('#uc007-modal-invoice-entry');
    assert.equal(link.href, '/intranet-dev/alumnes/factura/#/enrollment/12');
    f.dispatch('shown.bs.modal', f.modal); assert.equal(f.modalBody.children.filter(x => x.id === link.id).length, 1);
});
test('Reused modal updates the current enrollment', () => {
    const f = fixture(); const link = f.modalBody.querySelector('#uc007-modal-invoice-entry');
    f.enrollment.textContent = '13'; f.dispatch('shown.bs.modal', f.modal);
    assert.equal(link.href, '/intranet-dev/alumnes/factura/#/enrollment/13');
});
test('Click re-reads selection instead of using the prior rendered ID', () => {
    const f = fixture(); const link = f.modalBody.querySelector('#uc007-modal-invoice-entry');
    f.enrollment.textContent = '14'; const e = f.dispatch('click', link);
    assert.ok(e.prevented && e.stopped); assert.equal(f.locations[0], '/intranet-dev/alumnes/factura/#/enrollment/14');
});
test('Invalid current modal selection cannot reuse a retained link', () => {
    const f = fixture(); const link = f.modalBody.querySelector('#uc007-modal-invoice-entry');
    f.enrollment.textContent = '0'; f.dispatch('click', link); assert.equal(f.locations.length, 0);
    f.dispatch('shown.bs.modal', f.modal); assert.equal(f.modalBody.querySelector('#uc007-modal-invoice-entry'), null);
});
test('Delegated opt-in control navigates only to the fixed local reader', () => {
    const f = fixture(); const button = f.body.appendChild(new Element('button'));
    button.setAttribute('data-uc007-enrollment', '00024'); const child = button.appendChild(new Element('span'));
    f.dispatch('click', child); assert.deepEqual(f.locations, ['/intranet-dev/alumnes/factura/#/enrollment/24']);
    assert.equal(f.listeners.click[0].capture, true);
});
test('Unrelated controls retain their normal events', () => {
    const f = fixture(); const e = f.dispatch('click', f.body.appendChild(new Element('button')));
    assert.equal(e.prevented, false); assert.equal(e.stopped, false); assert.equal(f.locations.length, 0);
});
test('Bootstrap jQuery modal events refresh the same canonical link', () => {
    const f = fixture({jquery: true}); assert.equal(f.jqueryListeners.length, 1);
    assert.equal(f.jqueryListeners[0].selector, '#modalConsultaInformacio');
    f.enrollment.textContent = '17'; f.jqueryListeners[0].callback();
    assert.equal(f.modalBody.querySelector('#uc007-modal-invoice-entry').href, '/intranet-dev/alumnes/factura/#/enrollment/17');
});

const failed = tests.filter(x => x.status === 'FAIL').length;
console.log(JSON.stringify({scope: 'UC007_CONSULTA_ALUMNE_ENTRY_SYNTHETIC_DOM',
    node: process.version, passed: tests.length - failed, failed, tests,
    limits: ['NO_REAL_BROWSER', 'NO_HTTP_OR_DATABASE', 'NO_AUTHORIZATION_CLAIM', 'NO_LEGACY_MUTATION', 'NO_UC080_DOCUMENT_EXECUTION']}, null, 2));
process.exitCode = failed ? 1 : 0;
