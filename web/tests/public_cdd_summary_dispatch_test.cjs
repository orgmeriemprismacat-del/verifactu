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
const endpoint = read('public/ajax/mostrar_tastet.php');
new Function(js);

assert(catalog.includes('data-codi='), 'CDD cards expose the original course code');
assert(catalog.includes('prisma-resum.js?ver=2'), 'CDD must request the updated script');
assert(endpoint.includes('PublicPrismaSummary::respondHtml()'), 'shared HTML endpoint');
assert(summary.includes("c.PUBLIC=1"), 'shared model keeps public-course gate');
assert(summary.includes("c.ESTAT='1'"), 'shared model keeps active-course gate');

const listeners = {};
const requests = [];
class MockElement {
    constructor(kind) { this.kind = kind; this.parentElement = null; }
    getAttribute(name) { return name === 'data-codi' ? 'ACRE' : null; }
    closest(selector) {
        if (selector === '.cdd-tastet-trigger' && this.kind === 'button') return this;
        if (selector === '.cdd-card-photo' && this.kind === 'photo') return this;
        if (selector === '.curs-cdd-container' && this.kind === 'photo') return card;
        return null;
    }
}
const button = new MockElement('button');
const photo = new MockElement('photo');
const card = {querySelector(selector) {
    return selector === '.cdd-tastet-trigger' ? button : null;
}};
const document = {
    addEventListener(name, handler) { listeners[name] = handler; },
    getElementById() { return null; }
};
const window = {
    location: {hostname: 'web-dev.prisma.cat'},
    matchMedia() { return {matches: true}; }
};
const fetch = async url => {
    requests.push(url);
    // Reject after capturing the requested URL; no real HTTP, DB or DOM needed.
    return {ok: false, status: 404};
};
const DOMParser = class {};
new Function('window', 'document', 'Element', 'fetch', 'DOMParser', js)(
    window, document, MockElement, fetch, DOMParser
);
assert.equal(typeof listeners.click, 'function', 'delegated click handler registered');
assert.equal(typeof window.PrismaSummary.open, 'function', 'shared controller exported');

function click(target) {
    let prevented = false;
    listeners.click({target, preventDefault() { prevented = true; }});
    assert(prevented, 'CDD event must open the summary, not follow a link');
}
function assertGenericRequest(raw, why) {
    const u = new URL(raw, 'https://web-dev.prisma.cat');
    assert.equal(u.pathname, '/ajax/mostrar_tastet.php', why + ': generic endpoint');
    assert.equal(u.searchParams.get('codi'), 'ACRE', why + ': course identifier');
    assert.equal(u.searchParams.get('tipus'), '0', why + ': course type');
    assert.equal(u.searchParams.get('scope'), 'catalog', why + ': same generic summary scope');
}
(async function () {
    click(button);
    assert.equal(requests.length, 1, 'CDD button dispatched one request');
    assertGenericRequest(requests[0], 'CDD button');

    click(photo);
    assert.equal(requests.length, 2, 'CDD desktop photo dispatched one request');
    assertGenericRequest(requests[1], 'CDD photo');

    await window.PrismaSummary.open('ACRE', '0', 'catalog');
    assert.equal(requests.length, 3, 'generic course summary dispatched one request');
    assert.equal(requests[0], requests[2], 'CDD and standard course use identical URLs');

    window.location.hostname = 'www.prisma.cat';
    click /* no request must reach production */ ;
    assert.equal(await window.PrismaSummary.open('ACRE', '0', 'catalog'), false,
        'shared controller remains disabled outside WEB-DEV');
    assert.equal(requests.length, 3, 'no AJAX dispatched on the production host');
    console.log('CDD shared summary click/scope parity PASS (mocked DOM, no HTTP or DB)');
})().catch(err => { console.error(err); process.exitCode = 1; });
