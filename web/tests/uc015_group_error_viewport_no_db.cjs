'use strict';
// UC-015: viewport-filling PAY error with a footer at the bottom, without
// altering the healthy checkout or triggering any payment/network retry.
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = p => readFileSync(path.join(root, p), 'utf8');

const page = read('web/public/pagina_pagament_grup_automatic.php');
const js = read('web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js');
const payPage = read('sif/private/checkout-release/pagina_pagament_grup_automatic.php');
const payJs = read('sif/private/checkout-release/js1619773569/mostrarPagamentGrupAutomatic.min.js');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));

assert.equal(page, payPage, 'PAGE and PAY release mirror must match');
assert.equal(js, payJs, 'JS and PAY release mirror must match');
for (const [name, content] of [
    ['pagina_pagament_grup_automatic.php', payPage],
    ['js1619773569/mostrarPagamentGrupAutomatic.min.js', payJs],
]) {
    const matches = manifest.files.filter(file => file.path === name);
    assert.equal(matches.length, 1, name + ' exists exactly once in release manifest');
    assert.equal(matches[0].sha256, createHash('sha256').update(content).digest('hex'), name + ' digest');
}

assert.match(page, /body\[data-prisma-pay-page="grouped"\]\{[^}]*display:flex;flex-direction:column;min-height:100vh;min-height:100dvh\}/);
assert.match(page, /#cnt-pagament-inscripcio\{flex:1 0 auto;width:100%\}/);
assert.match(page, /#cnt-pagament-inscripcio\.prisma-pay-group-error-state\{[^}]*justify-content:center;[^}]*margin-bottom:0/);
assert.match(page, /@media\(max-width:575px\)/, 'mobile error layout keeps space for the footer');
assert.match(page, /pay-uc015-pack-card-20261116-error-layout-20261116/, 'updated JS cache key');
assert.match(js, /\.removeClass\("prisma-pay-group-error-state"\)\.html\(pagina\)/, 'normal checkout resets the error layout');

const start = js.indexOf('function mostrarPaginaPagament() {');
const end = js.indexOf('\nmostrarPaginaPagament();', start);
assert.ok(start >= 0 && end > start);
const main = {
    classes: new Set(), children: [],
    addClass(name) { this.classes.add(name); return this; },
    removeClass(name) { this.classes.delete(name); return this; },
    empty() { this.children = []; return this; },
    append(node) { this.children.push(node); return this; },
};
function element(tag) {
    return {
        tag, children: [], attrs: {}, bodyText: '',
        addClass(name) { this.className = name; return this; },
        attr(k, v) { if (typeof k === 'object') Object.assign(this.attrs, k); else this.attrs[k] = v; return this; },
        text(s) { this.bodyText = s; return this; },
        appendTo(parent) { parent.children.push(this); return this; },
        append(child) { this.children.push(child); return this; },
    };
}
const $ = selector => selector === '#cnt-pagament-inscripcio' ? main : element(selector);
let ajax, requests = 0;
$.ajax = options => { requests++; ajax = options; };
vm.runInNewContext(js.slice(start, end) + '\nmostrarPaginaPagament();', {
    $, path: 'https://pay-dev.prisma.cat/', URLSearchParams,
    window: {prismaPayBrowserView: '0123456789abcdef', location: {search: ''}},
    document: {body: {getAttribute: () => ''}},
}, {timeout: 1000});

assert.equal(requests, 1, 'only the initial read is sent');
assert.equal(ajax.type, 'GET', 'not a payment call');
ajax.error({status: 503, getResponseHeader: () => '0123456789abcdef'});
assert.ok(main.classes.has('prisma-pay-group-error-state'), 'centered layout enabled on error');
assert.equal(main.children.length, 1, 'one status panel');
const panel = main.children[0];
assert.equal(panel.attrs.role, 'alert');
const displayed = JSON.stringify(panel);
assert.match(displayed, /No podem carregar aquest pagament/);
assert.match(displayed, /Referència tècnica: 0123456789abcdef/);
assert.match(displayed, /No iniciïs un altre cobrament/);
assert.equal(requests, 1, 'a UI error must not initiate a retry');
console.log('PASS: UC015 grouped PAY error viewport + footer and release mirror (no DB/network)');
