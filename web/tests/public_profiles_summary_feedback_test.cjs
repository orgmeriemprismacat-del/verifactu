#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const common = fs.readFileSync(path.join(__dirname, '..', 'public', 'js1619773569', 'prisma-resum.js'), 'utf8');
const profiles = fs.readFileSync(path.join(__dirname, '..', 'public', 'js1619773569', 'prisma-perfils.js'), 'utf8');
new Function(common);
new Function(profiles);

assert(profiles.includes("PrismaSummary.open(code, '0', 'profile', trigger)"));
assert(!profiles.includes('.then(function (ok)'), 'no second expected-error message');
assert(common.includes('curs-cdd-container,.curs-perfil-container'),
    'shared errors must be outside either image overlay');

const targetCard = {
    nextElementSibling: null, inserted: 0,
    insertAdjacentElement(side, element) {
        assert.equal(side, 'afterend');
        ++this.inserted;
        this.nextElementSibling = element;
    }
};
class FakeElement {
    closest(selector) {
        return selector.includes('curs-perfil-container') ? targetCard : null;
    }
}
const trigger = new FakeElement();
const events = {};
const documentMock = {
    addEventListener(name, cb) { events[name] = cb; },
    getElementById() { return null; },
    createElement() {
        return {
            className: '',
            textContent: '',
            setAttribute() {},
            remove() { targetCard.nextElementSibling = null; },
            get classList() {
                const el = this;
                return {contains(name) { return el.className.split(/\s+/).includes(name); }};
            }
        };
    }
};
const windowMock = {location: {hostname: 'web-dev.prisma.cat'}};
const requests = [];
const fetchMock = async function (url) {
    requests.push(url);
    return {
        ok: false, status: 503,
        headers: {get(name) {
            assert.equal(name, 'X-Prisma-Summary-Diagnostic');
            return 'WEB_SUMMARY_NOT_READY';
        }}
    };
};

new Function('window', 'document', 'Element', 'fetch', common)(
    windowMock, documentMock, FakeElement, fetchMock
);

(async () => {
    const ok = await windowMock.PrismaSummary.open('ABC', '0', 'profile', trigger);
    assert.equal(ok, false);
    assert.equal(requests.length, 1);
    assert(requests[0].includes('scope=profile'), 'correct eligibility scope');
    assert.equal(targetCard.inserted, 1, 'one error node after the card');
    assert(targetCard.nextElementSibling.textContent.includes('HTTP 503 · WEB_SUMMARY_NOT_READY'),
        'the exact safe diagnostic is visible in DEV');
    assert(events.click && events.keydown, 'shared modal listeners still wired');
    console.log('WEB profiles summary scope and feedback placement PASS (no HTTP/MySQL)');
})().catch(err => { console.error(err); process.exit(1); });
