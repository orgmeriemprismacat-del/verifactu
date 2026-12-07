#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '..');
const script = fs.readFileSync(
    sourcePath(path.join(root, 'public/js1619773569/prisma-resum.js')), 'utf8'
);
new Function(script);

const active = new Set();
const bodyClasses = new Set();
const handlers = {};
let cardStatus = null, appendedModal = null, lastRequest = '', restored = false;

class MockElement {
    constructor(type) {
        this.type = type;
        this.isConnected = true;
        this.dataset = type === 'modal' ? {summaryKind: 'course'} : {};
        this.id = type === 'modal' ? 'veure_tastet_ACRE' : '';
        this.style = {};
        this.attributes = {};
        this.className = type === 'modal' ? 'prisma-summary-modal' : '';
        this.classList = {
            contains: name => this.type === 'modal'
                ? (name === 'prisma-summary-modal' || active.has(name))
                : this.className.split(/\s+/).includes(name),
            add: name => active.add(name),
            remove: name => active.delete(name)
        };
    }
    closest(name) {
        if (this.type === 'trigger' && name === '.curs-cdd-container') return card;
        return null;
    }
    querySelector(name) {
        if (name === 'script,iframe,form,object') return null;
        if (name === '.summary-media' || name === '.modal-close') return null;
        return null;
    }
    setAttribute(key, value) { this.attributes[key] = value; }
    removeAttribute(key) { delete this.attributes[key]; }
    focus() { restored = true; }
    remove() { this.removed = true; }
}
const trigger = new MockElement('trigger');
const card = {
    nextElementSibling: null,
    insertAdjacentElement(location, node) {
        assert.equal(location, 'afterend');
        this.nextElementSibling = node;
        cardStatus = node;
    }
};
const body = {
    classList: {
        add(name) { bodyClasses.add(name); },
        remove(name) { bodyClasses.delete(name); }
    },
    appendChild(node) {
        if (node.type === 'modal') appendedModal = node;
    }
};
const doc = {
    activeElement: trigger, body,
    addEventListener(name, callback) { handlers[name] = callback; },
    getElementById(id) {
        return appendedModal && appendedModal.id === id ? appendedModal : null;
    },
    createElement(tag) {
        const node = new MockElement(tag === 'p' ? 'status' : 'backdrop');
        node.remove = function () {
            this.removed = true;
            if (this === cardStatus) card.nextElementSibling = null;
        };
        return node;
    },
    importNode(node) { return node; }
};
class Parser {
    parseFromString(html, mime) {
        assert.equal(mime, 'text/html');
        assert(html.includes('prisma-summary-modal'));
        return {querySelector(name) {
            return name === '.prisma-summary-modal' ? new MockElement('modal') : null;
        }};
    }
}
const win = {location: {hostname: 'web-dev.prisma.cat'}};
async function fetchMock(url) {
    lastRequest = url;
    return {
        ok: true, status: 200,
        text: async () => '<div id="veure_tastet_ACRE" ' +
            'class="veure-tastet prisma-summary-modal modal fade" ' +
            'data-summary-kind="course"></div>'
    };
}
new Function('window','document','Element','fetch','DOMParser',script)(
    win, doc, MockElement, fetchMock, Parser
);

(async () => {
    const opened = await win.PrismaSummary.open('ACRE','0','catalog',trigger);
    assert.equal(opened, true, 'valid HTML opens the shared modal');
    const query = new URL(lastRequest, 'https://web-dev.prisma.cat');
    assert.equal(query.pathname, '/ajax/mostrar_tastet.php');
    assert.equal(query.searchParams.get('scope'), 'catalog');
    assert.equal(query.searchParams.get('codi'), 'ACRE');
    assert(appendedModal && active.has('show'), 'rendered modal is actually shown');
    assert(bodyClasses.has('modal-open'), 'fallback backdrop state is active');
    assert.equal(card.nextElementSibling, null, 'CDD loading text removed on success');

    handlers.keydown({key: 'Escape',preventDefault(){}});
    assert(!active.has('show'), 'Escape closes the modal');
    assert(!bodyClasses.has('modal-open'), 'closing removes the backdrop state');
    assert(restored, 'focus returns to the original CDD trigger');
    console.log('CDD summary successful HTML render and modal lifecycle PASS (mocked DOM)');
})().catch(error => { console.error(error); process.exitCode = 1; });
