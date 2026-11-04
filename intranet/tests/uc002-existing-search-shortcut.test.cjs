'use strict';

// UC002 bridge to the *existing* UC116 exact-document enrollment search.
// Offline DOM fixture only, NEVER claims browser, session or database coverage.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'public/js/uc002-legacy-modal-consumer.js'), 'utf8');
const page = fs.readFileSync(path.join(root, 'app/pages/alumnes-mostrar-alumne.php'), 'utf8');

class Element {
    constructor(tag) {
        this.tag = tag;
        this.children = [];
        this.attributes = {};
        this.listeners = {};
        this.id = '';
        this.className = '';
        this.textContent = '';
        this.value = '';
        this.open = false;
        this.disabled = false;
    }
    setAttribute(k, v) { this.attributes[k] = v; }
    getAttribute(k) { return this.attributes[k] ?? null; }
    appendChild(item) { item.parent = this; this.children.push(item); return item; }
    replaceChildren(...elements) {
        this.children = [];
        for (const element of elements) this.appendChild(element);
    }
    remove() { if (this.parent) this.parent.children = this.parent.children.filter(x => x !== this); }
    addEventListener(type, listener) { this.listeners[type] = listener; }
    querySelector(selector) {
        if (selector === '.modal-body') return this.children.find(x => x.className === 'modal-body') || null;
        if (selector.startsWith('#')) {
            const id = selector.slice(1);
            const search = element => element.id === id ? element
                : element.children.map(search).find(Boolean) || null;
            return search(this);
        }
        return null;
    }
    showModal() { this.open = true; }
    close() { this.open = false; }
}

(async () => {
    const body = new Element('body');
    const shortcut = new Element('button');
    const currentEnrollment = new Element('input');
    const notice = new Element('output');
    const registry = {
        'uc002-open-from-existing-search': shortcut,
        'uc116-discount-direct-id': currentEnrollment,
        'uc002-existing-search-status': notice
    };
    const listeners = {};
    const requests = [];
    const document = {
        body,
        readyState: 'loading',
        addEventListener(type, listener, capture) { (listeners[type] ??= []).push({listener, capture}); },
        createElement: tag => new Element(tag),
        getElementById: id => registry[id] || body.querySelector('#' + id),
        querySelector: selector => selector.includes('csrf-token-uc002-legacy-modal')
            ? {getAttribute: () => 'a'.repeat(64)} : null
    };
    const window = {fetch: async (url, options) => {
        requests.push({url, options});
        return {ok: false, status: 503};
    }};
    vm.runInNewContext(source, {window, document, Set});
    listeners.DOMContentLoaded[0].listener();

    currentEnrollment.value = 'invalid';
    shortcut.listeners.click();
    assert.equal(body.children.length, 0);
    assert.match(notice.textContent, /matrícula vàlida/);
    currentEnrollment.value = '12';
    shortcut.listeners.click();
    assert.equal(body.children.length, 1);
    const dialog = body.children[0];
    assert.equal(dialog.id, 'uc002-consulta-readonly-dialog');
    assert.equal(dialog.open, true);
    assert.equal(dialog.querySelector('#id-insc').textContent, '12');
    const section = dialog.querySelector('#uc002-legacy-modal-panel');
    assert.ok(section);
    const form = section.querySelector('#uc002-legacy-modal-search');
    const workspaceLink = section.children.find(x => x.tag === 'a');
    assert.equal(workspaceLink.href, '/intranet-dev/alumnes/pagaments/');
    form.listeners.submit({preventDefault() {}});
    for (let i = 0; i < 8; i++) await Promise.resolve();
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/intranet-dev/ajax/alumnes/uc002ModalConsulta.php');
    assert.equal(requests[0].options.method, 'POST');
    assert.equal(requests[0].options.body, '{"id_insc":12}');
    assert.equal(requests[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));

    currentEnrollment.value = '13';
    shortcut.listeners.click();
    assert.equal(dialog.open, true);
    assert.equal(body.children.length, 1, 'one standalone modal only');
    assert.equal(dialog.querySelector('#id-insc').textContent, '13');
    assert.equal(dialog.querySelector('#uc002-legacy-modal-panel').querySelector('#uc002-legacy-modal-search')
        .children[0].textContent, 'Matrícula 13');
    // Old form closure must NOT emit payment or query an obsolete enrollment.
    form.listeners.submit({preventDefault() {}});
    assert.equal(requests.length, 1);
    // The original search and discount form remain completely unchanged.
    assert.match(page, /id="uc1120-discount-document-form"/);
    assert.match(page, /id="uc116-discount-direct-form"/);
    assert.match(page, /SIF_UC002_LEGACY_MODAL_READ_ENABLED/);
    assert.doesNotMatch(source, /guardar(?:Enviar)?DadesPagament_ConsultaInformacio\\.php|efectuarPagament\\.php/);

    console.log('UC002 existing search readonly shortcut: PASS (synthetic DOM)');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
