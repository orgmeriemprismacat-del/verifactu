'use strict';

// Offline V8/Node DOM fixture for Consulta alumne's minimal payment boundary.
// No browser, session, SQL, SMTP or payment endpoint is executed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
const guard = fs.readFileSync(path.join(root, 'js/uc002-legacy-modal-guard.js'), 'utf8');
const consumer = fs.readFileSync(path.join(root, 'js/uc002-legacy-modal-consumer.js'), 'utf8');
const page = fs.readFileSync(path.join(root, 'alumnes-mostrar-alumne.php'), 'utf8');
const endpoint = fs.readFileSync(path.join(root, 'ajax/alumnes/uc002ModalConsulta.php'), 'utf8');

class Element {
    constructor(tag) {
        this.tag = tag;
        this.children = [];
        this.attributes = {};
        this.listeners = {};
        this.id = '';
        this.textContent = '';
        this.disabled = false;
    }
    setAttribute(k, v) { this.attributes[k] = v; }
    appendChild(x) { this.children.push(x); return x; }
    insertBefore(x) { this.children.unshift(x); }
    replaceChildren() { this.children = []; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    querySelector(selector) {
        if (selector === 'a') return this.children.find(x => x.tag === 'a') || null;
        if (selector === '[data-uc002-legacy-guard]') {
            return this.children.find(x => x.attributes?.['data-uc002-legacy-guard'] === '1') || null;
        }
        if (selector === '#uc002-legacy-modal-panel') {
            return this.children.find(x => x.id === 'uc002-legacy-modal-panel') || null;
        }
        return null;
    }
}

(async () => {
    const body = new Element('div');
    const enrollment = new Element('span');
    enrollment.textContent = '12';
    const modal = new Element('div');
    modal.id = 'modalConsultaInformacio';
    modal.querySelector = selector =>
        selector === '.modal-body' ? body : selector === '#id-insc' ? enrollment : null;

    const listeners = {};
    const requests = [];
    const status = () => body.children.flatMap(x => x.children)
        .find(x => x.id === 'uc002-legacy-modal-status');
    const document = {
        readyState: 'loading',
        activeElement: null,
        addEventListener(name, fn, capture) { (listeners[name] ??= []).push({fn, capture}); },
        createElement: tag => new Element(tag),
        createTextNode: text => ({tag: '#text', textContent: text}),
        querySelector: selector => selector.includes('csrf-token-uc002')
            ? {getAttribute: () => 'a'.repeat(64)} : null,
        getElementById: name => name === 'modalConsultaInformacio'
            ? modal : name === 'uc002-legacy-modal-status' ? status() : null
    };
    const window = {fetch: async (url, options) => {
        requests.push({url, options});
        return {ok: false, status: 503};
    }};

    vm.runInNewContext(guard, {document});
    vm.runInNewContext(consumer, {document, window, Set});

    assert.equal(listeners.click.length, 2);
    assert.ok(listeners.click.every(item => item.capture === true));
    assert.equal(body.children.length, 0);
    listeners.DOMContentLoaded[0].fn();
    assert.equal(body.children.length, 1);
    const panel = body.children[0];
    assert.equal(panel.id, 'uc002-legacy-modal-panel');
    const form = panel.children.find(x => x.tag === 'form');
    const link = panel.children.find(x => x.tag === 'a');
    const button = form.children.find(x => x.tag === 'button');
    assert.equal(form.children[0].textContent, 'Matrícula 12');
    assert.equal(link.href, '/alumnes/pagaments/');
    assert.equal(button.disabled, false);
    listeners['shown.bs.modal'][0].fn({target: modal});
    assert.equal(body.children.length, 1, 'modal reopen must be idempotent');

    let prevented = false;
    form.listeners.submit({preventDefault() { prevented = true; }});
    for (let i = 0; i < 8; i++) await Promise.resolve();
    assert.equal(prevented, true);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/ajax/alumnes/uc002ModalConsulta.php');
    assert.equal(requests[0].options.method, 'POST');
    assert.equal(requests[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
    assert.equal(requests[0].options.body, '{"id_insc":12}');
    assert.match(status().textContent, /temporalment no disponible/);
    assert.equal(button.disabled, false);

    const economicControl = new Element('button');
    economicControl.closest = selector => selector === '#dades-pagament'
        ? body : selector.includes('.save-result') ? economicControl : null;
    const event = {
        target: economicControl,
        preventDefault() { this.prevented = true; },
        stopPropagation() { this.stopped = true; },
        stopImmediatePropagation() { this.immediate = true; }
    };
    listeners.click[0].fn(event);
    assert.ok(event.prevented && event.stopped && event.immediate);
    assert.equal(requests.length, 1, 'legacy action cannot transport money');
    const notice = body.children.find(x => x.attributes['data-uc002-legacy-guard'] === '1');
    assert.equal(notice.children.find(x => x.tag === 'a').href, '/alumnes/pagaments/');

    assert.match(page, /src="\/js\/alumnes-mostrar-alumne\.js\?ver=2\.1"/);
    assert.ok(page.indexOf('uc002-legacy-modal-guard.js') <
        page.indexOf('Uc002LegacyModalPageTag::render()'));
    assert.ok(endpoint.indexOf('http_response_code(503);') <
        endpoint.indexOf('require_once $root'));
    assert.doesNotMatch(consumer,
        /guardar(?:Enviar)?DadesPagament_ConsultaInformacio\.php|efectuarPagament\.php/);
    console.log('UC002 Consulta alumne minimal read-only bridge: PASS (synthetic DOM)');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
