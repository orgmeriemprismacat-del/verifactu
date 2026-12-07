#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '..');
const read = logical => fs.readFileSync(sourcePath(path.join(root, logical)), 'utf8');

const js = read('public/js1619773569/prisma-resum.js');
const catalog = read('app/inc/PublicCatalogReadOnlyPage.php');
const summary = read('app/inc/PublicPrismaSummary.php');
new Function(js);
assert(catalog.includes('prisma-resum.js?ver=6'), 'CDD script version invalidated');
assert(catalog.includes('aria-haspopup="dialog"'), 'enhanced trigger announces dialog');
assert(catalog.includes('cdd-tastet-trigger') && catalog.includes('$href'),
    'safe course link retained without JavaScript');
assert(summary.includes('ORDER BY i.ID DESC LIMIT 1'), 'deterministic active info row');
assert(summary.includes('c.PUBLIC=1'), 'public course gate retained');

const listeners = {}, requests = [], statuses = [];
const card = {
    nextElementSibling: null,
    insertAdjacentElement(where, node) {
        assert.equal(where, 'afterend');
        this.nextElementSibling = node;
        statuses.push(node);
    },
    querySelector(selector) { return selector === '.cdd-tastet-trigger' ? button : null; }
};
class MockElement {
    constructor(kind) { this.kind = kind; this.parentElement = null; }
    getAttribute(name) { return name === 'data-codi' ? 'ACRE' : null; }
    closest(selector) {
        if (selector === '.cdd-tastet-trigger' && this.kind === 'button') return this;
        if (selector === '.cdd-card-photo' && this.kind === 'photo') return this;
        if (selector === '.curs-cdd-container' && ['button', 'photo'].includes(this.kind)) return card;
        return null;
    }
}
const button = new MockElement('button');
const photo = new MockElement('photo');
const document = {
    addEventListener(name, fn) { listeners[name] = fn; },
    getElementById() { return null; },
    createElement(tag) {
        assert.equal(tag, 'p');
        const node = {
            className: '', textContent: '', attributes: {},
            setAttribute(key, value) { this.attributes[key] = value; },
            remove() { if (card.nextElementSibling === this) card.nextElementSibling = null; }
        };
        node.classList = {contains(value) { return node.className.split(/\s+/).includes(value); }};
        return node;
    }
};
const window = {
    location: {hostname: 'web-dev.prisma.cat'},
    matchMedia() { return {matches: true}; }
};
let responseMode = 'http';
const fetch = async url => {
    requests.push(url);
    if (responseMode === 'network') throw new TypeError('Failed to fetch');
    if (responseMode === 'html') return {
        ok: true, status: 200, text: async () => '<p>Unexpected HTML response</p>'
    };
    return {
        ok: false, status: 503,
        headers: {get(name) {
            return name === 'X-Prisma-Summary-Diagnostic'
                ? 'WEB_SUMMARY_METRICS_UNAVAILABLE' : null;
        }}
    };
};
new Function('window', 'document', 'Element', 'fetch', 'DOMParser', js)(
    window, document, MockElement, fetch, class {
        parseFromString() { return {querySelector() { return null; }}; }
    }
);
assert.equal(typeof listeners.click, 'function', 'delegated click listener installed');
function click(target) {
    let prevented = false;
    listeners.click({target, preventDefault() { prevented = true; }});
    assert(prevented, 'enhanced link intercepted by common modal');
}
function checkRequest(url) {
    const u = new URL(url, 'https://web-dev.prisma.cat');
    assert.equal(u.pathname, '/ajax/mostrar_tastet.php');
    assert.equal(u.searchParams.get('codi'), 'ACRE');
    assert.equal(u.searchParams.get('tipus'), '0');
    assert.equal(u.searchParams.get('scope'), 'catalog');
}
const tick = () => new Promise(resolve => setImmediate(resolve));
(async () => {
    click(button);
    await tick();
    assert.equal(requests.length, 1);
    checkRequest(requests[0]);
    assert.equal(statuses.length, 1, 'CDD error is outside clipped flex card');
    assert.equal(card.nextElementSibling, statuses[0]);
    assert.match(card.nextElementSibling.textContent, /HTTP 503/);
    assert.match(card.nextElementSibling.textContent,
        /WEB_SUMMARY_METRICS_UNAVAILABLE/, 'safe PHP diagnostic is surfaced');
    assert(!card.nextElementSibling.textContent.includes('SQL'));

    click(photo);
    await tick();
    assert.equal(requests.length, 2);
    checkRequest(requests[1]);
    assert.equal(statuses.length, 1, 'avoid duplicate feedback');

    await window.PrismaSummary.open('ACRE', '0', 'catalog');
    assert.equal(requests.length, 3);
    assert.equal(requests[2], requests[0], 'CDD and generic pages share request');

    // HTTP 200 is not enough: invalid server markup needs a different,
    // visible diagnostic instead of the previous unhelpful generic failure.
    responseMode = 'html';
    await window.PrismaSummary.open('ACRE', '0', 'catalog', button);
    assert.match(card.nextElementSibling.textContent, /HTML inesperat/);

    responseMode = 'network';
    await window.PrismaSummary.open('ACRE', '0', 'catalog', button);
    assert.match(card.nextElementSibling.textContent, /error de connexió/);

    window.location.hostname = 'www.prisma.cat';
    assert.equal(await window.PrismaSummary.open('ACRE', '0', 'catalog'), false);
    assert.equal(requests.length, 5, 'never dispatch on production host');
    console.log('CDD preview HTTP/HTML/network diagnostics and PROD gate PASS (mocked DOM)');
})().catch(e => { console.error(e); process.exitCode = 1; });
