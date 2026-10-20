'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.resolve(__dirname, '../js/uc002-legacy-modal-guard.js'), 'utf8'
);

function element(tag) {
    return {
        tag,
        children: [],
        attributes: {},
        textContent: '',
        setAttribute(name, value) { this.attributes[name] = value; },
        appendChild(child) { this.children.push(child); },
        querySelector(query) {
            if (query === 'a') return this.children.find(item => item.tag === 'a') || null;
            return null;
        }
    };
}

const panel = {
    firstChild: null,
    children: [],
    inserted: 0,
    querySelector(query) {
        assert.equal(query, '[data-uc002-legacy-guard]');
        return this.children.find(item => item.attributes?.['data-uc002-legacy-guard'] === '1') || null;
    },
    insertBefore(node) { this.children.unshift(node); this.inserted++; }
};
const control = { closest(selector) {
    assert.equal(selector, '#dades-pagament');
    return panel;
} };
const bindings = [];
const document = {
    addEventListener(name, listener, capture) { bindings.push({ name, listener, capture }); },
    createElement: element,
    createTextNode(text) { return { tag: '#text', textContent: text }; }
};
vm.runInNewContext(source, { document });
assert.equal(bindings.length, 1);
assert.equal(bindings[0].name, 'click');
assert.equal(bindings[0].capture, true);
console.log('[PASS] capture-phase listener is installed before legacy delegated bubble handlers');

const selector = bindings[0].listener;
function click(inside) {
    const events = [];
    selector({
        target: { closest(query) {
            assert.match(query, /save-result/);
            assert.match(query, /send-result/);
            assert.match(query, /editar-apartat/);
            return inside ? control : null;
        } },
        preventDefault() { events.push('default'); },
        stopPropagation() { events.push('propagation'); },
        stopImmediatePropagation() { events.push('immediate'); }
    });
    return events;
}

assert.deepEqual(click(false), []);
assert.equal(panel.inserted, 0);
console.log('[PASS] unrelated controls remain untouched');

assert.deepEqual(click(true), ['default', 'propagation', 'immediate']);
assert.equal(panel.inserted, 1);
const notice = panel.children[0];
assert.equal(notice.attributes.role, 'alert');
assert.match(notice.textContent, /No s'ha desat res/);
assert.match(notice.textContent, /cap correu/);
assert.equal(notice.querySelector('a').href, '/alumnes/pagaments/');
assert.equal(notice.querySelector('a').rel, 'nofollow');
console.log('[PASS] legacy save and save-send are cancelled without money, notes or email writes');

assert.deepEqual(click(true), ['default', 'propagation', 'immediate']);
assert.equal(panel.inserted, 1);
assert.equal(notice.children.filter(x => x.tag === 'a').length, 1);
console.log('[PASS] repeated clicks reuse the warning; no duplicate actions or links');

assert.doesNotMatch(source, /fetch\s*\(|\$\.ajax\s*\(|XMLHttpRequest|guardarEnviarDadesPagament_ConsultaInformacio/);
assert.doesNotMatch(source, /innerHTML\s*=|window\.location\.assign/);
console.log('[PASS] bridge has no network request or unsafe HTML evaluation');
