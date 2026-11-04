'use strict';

// Offline V8/Node DOM fixture for Consulta alumne's minimal payment boundary.
// No browser, session, SQL, SMTP or payment endpoint is executed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
const guard = fs.readFileSync(path.join(root, 'public/js/uc002-legacy-modal-guard.js'), 'utf8');
const consumer = fs.readFileSync(path.join(root, 'public/js/uc002-legacy-modal-consumer.js'), 'utf8');
const page = fs.readFileSync(path.join(root, 'app/pages/alumnes-mostrar-alumne.php'), 'utf8');
const endpoint = fs.readFileSync(path.join(root, 'app/ajax/alumnes/uc002ModalConsulta.php'), 'utf8');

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
    getAttribute(k) { return this.attributes[k] ?? null; }
    remove() { if (this.parent) this.parent.children = this.parent.children.filter(x => x !== this); }
    appendChild(x) { x.parent = this; this.children.push(x); return x; }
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
    let releasePending = null;
    let deferSecond = false;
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
        if (deferSecond) return await new Promise(resolve => { releasePending = resolve; });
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
    assert.equal(link.href, '/intranet-dev/alumnes/pagaments/');
    assert.equal(button.disabled, false);
    listeners['shown.bs.modal'][0].fn({target: modal});
    assert.equal(body.children.length, 1, 'modal reopen must be idempotent');

    let prevented = false;
    form.listeners.submit({preventDefault() { prevented = true; }});
    for (let i = 0; i < 8; i++) await Promise.resolve();
    assert.equal(prevented, true);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/intranet-dev/ajax/alumnes/uc002ModalConsulta.php');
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
    assert.equal(notice.children.find(x => x.tag === 'a').href, '/intranet-dev/alumnes/pagaments/');

    // Reopening the same legacy modal for another enrollment must never keep
    // the previous form closure, even if an old asynchronous read completes.
    enrollment.textContent = '13';
    listeners['shown.bs.modal'][0].fn({target: modal});
    const nextPanel = body.children.find(x => x.id === 'uc002-legacy-modal-panel');
    assert.notEqual(nextPanel, panel);
    const nextForm = nextPanel.children.find(x => x.tag === 'form');
    assert.equal(nextForm.children[0].textContent, 'Matrícula 13');
    form.listeners.submit({preventDefault() {}});
    assert.equal(requests.length, 1, 'stale form cannot query prior enrollment');
    deferSecond = true;
    nextForm.listeners.submit({preventDefault() {}});
    await Promise.resolve();
    assert.equal(requests.length, 2);
    assert.equal(requests[1].options.body, '{\"id_insc\":13}');
    assert.equal(typeof releasePending, 'function');
    enrollment.textContent = '14';
    listeners['shown.bs.modal'][0].fn({target: modal});
    assert.equal(body.children.find(x => x.id === 'uc002-legacy-modal-panel').children.find(x => x.tag === 'form').children[0].textContent, 'Matrícula 14');
    releasePending({ok: false, status: 503});
    for (let i = 0; i < 8; i++) await Promise.resolve();
    assert.equal(status().textContent, '', 'obsolete response cannot overwrite current modal status');
    assert.equal(body.children.filter(x => x.id === 'uc002-legacy-modal-panel').length, 1);

    assert.match(page, /src="\/intranet-dev\/js\/alumnes-mostrar-alumne\.js\?ver=2\.1"/);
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
