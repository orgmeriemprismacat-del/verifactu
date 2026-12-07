'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-015: pure browser-transport test. No network, database or payment effects.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const script = fs.readFileSync(sourcePath(path.join(root, 'web/js1619773569/pay-browser-privacy.js')), 'utf8');

function run(pathname, search = '', hash = '') {
    const submitted = [], replaced = [], forms = [];
    const document = {
        documentElement: {appendChild(form) { forms.push(form); }},
        createElement(tag) {
            if (tag === 'form') return {
                children: [], appendChild(input) { this.children.push(input); },
                submit() { submitted.push(this); },
            };
            return {};
        },
    };
    const window = {
        location: { pathname, search, hash },
        history: { replaceState(_state, _title, target) { replaced.push(target); } },
    };
    vm.runInNewContext(script, {window, document, URLSearchParams, decodeURIComponent}, {timeout: 1000});
    return {submitted, replaced, forms};
}

let passed = 0;
const check = (condition, name) => {assert.ok(condition, name); ++passed;};
const gp2 = 'gp2.' + 'A'.repeat(120);
let result = run('/pagaments/', '?email=SYNTHETIC&view=0123456789abcdef', '#' + gp2);
check(result.submitted.length === 1, 'gp2 submits exactly once without waiting for DOM');
check(result.submitted[0].method === 'POST', 'gp2 uses POST');
check(result.submitted[0].action === '/pagaments/', 'gp2 action remains same-origin PAY');
check(result.submitted[0].children[0].name === 'accessToken', 'token body field');
check(result.submitted[0].children[0].value === gp2, 'opaque gp2 preserved');
check(result.replaced.length === 1 && result.replaced[0] === '/pagaments/?view=0123456789abcdef', 'URL scrubbed before submission');
check(result.forms.length === 1, 'one form inserted');

result = run('/pagaments/', '', '#%ZZ');
check(result.submitted.length === 1 && result.submitted[0].children[0].value === '', 'malformed URL-encoding submits blank token');
result = run('/pagaments/', '', '#gp2.' + 'A'.repeat(3000));
check(result.submitted.length === 1 && result.submitted[0].children[0].value === '', 'oversized fragment fails closed');
result = run('/pagaments/', '', '');
check(result.submitted.length === 0, 'clean path does not trigger exchange');
result = run('/pagaments/', '', '#a%2Bb%2Fc%3D');
check(result.submitted.length === 1 && result.submitted[0].children[0].value === 'a+b/c=', 'V1 compatible fragment transport');
result = run('/packs/confirmacio/', '?email=SYNTHETIC', '#v2.SYNTHETIC');
check(result.submitted.length === 0, 'separate PACK enrollment-confirmation fragment stays with its owner');
check(result.replaced[0] === '/packs/confirmacio/#v2.SYNTHETIC', 'unrelated route only strips query');
console.log('UC015 GP2 existing PAY browser exchange: ' + passed + ' PASS / 0 FAIL (synthetic)');
