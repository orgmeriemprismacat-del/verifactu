#!/usr/bin/env node
'use strict';
// Regression: an invalid AJAX URL under /packs used to return pagina_cursos.php
// and insert a second document, filter layout and navigation into a pack detail.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const script = read('public/js1619773569/mostrarPack.min.js');
const page = read('public/pagina_pack.php');
const endpoint = read('public/ajax/mostrar_pack.php');
const htaccess = read('public/.htaccess');

assert.match(htaccess, /RewriteRule \^packs\/\(\.\+\) \/pagina_pack\.php/,
    'Single-slug pack route must render its own page');
assert.match(page, /id="contingut_curs"/, 'Detail page owns its content container');
assert.match(page, /mostrarPack\.min\.js\?ver=8\.1-ajax-route-20261102/,
    'Updated client must bypass the previous cached bundle');
assert.match(endpoint, /prisma-course-details-1x/,
    'The AJAX response is only the content fragment');
assert.match(script, /\$\("body > header"\)\.html\(pagina\)/,
    'Header injection is scoped to the page shell');
assert.match(script, /\$\("body > footer"\)\.html\(pagina\)/,
    'Footer injection is scoped to the page shell');

const calls = [];
const writes = [];
const errors = [];
let onPackResponse;
function $(selector) {
    const el = {
        width() { return 1200; },
        html(html) {
            if (arguments.length) writes.push({selector, html});
            return this;
        },
        on() { return this; },
        click() { return this; },
        scroll() { return this; },
        css() { return this; },
        addClass() { return this; },
        removeClass() { return this; }
    };
    return el;
}
$.ajax = (request) => {
    calls.push(request);
    return {
        done(callback) {
            if (request.url.endsWith('/ajax/mostrar_pack.php')) onPackResponse = callback;
            return this;
        },
        fail() { return this; }
    };
};

const slug = '/packs/activitats-competencials-microhabilitats-comunicatives';
const ctx = {
    $, console: {error: (message) => errors.push(message)},
    navigator: {userAgent: 'Desktop test'},
    window: {location: {pathname: slug}},
    PrismaPay: {webUrl: (route) => 'https://web-dev.prisma.cat' + route}
};
vm.runInNewContext(script, ctx, {timeout: 2000});
const requests = calls.filter((request) =>
    String(request.url).endsWith('/ajax/mostrar_pack.php'));
assert.equal(requests.length, 1, 'Pack detail issues one AJAX content request');
assert.equal(requests[0].url,
    'https://web-dev.prisma.cat/ajax/mostrar_pack.php',
    'The resolved endpoint cannot be relative or contain literal JS expressions');
assert.equal(requests[0].method, 'GET', 'No checkout or mutation');
assert.equal(requests[0].data.url, slug, 'Original slug preserved');
assert.equal(requests[0].data.dispositiu, 'ordinador');
assert.equal(typeof onPackResponse, 'function');

// A misrouted response must not mount a full document or a duplicate header.
const wrongPage = '<!DOCTYPE html><html><head><title>Filtres</title></head>' +
    '<body><header id="duplicate">Header</header><div id="cursos">Filtres</div></body></html>';
onPackResponse(wrongPage);
const errorHtml = writes.filter((entry) => entry.selector === '#contingut_curs').at(-1).html;
assert.ok(errorHtml.includes('No s\'ha pogut carregar'));
assert.ok(!errorHtml.includes('id="duplicate"'));
assert.ok(!errorHtml.includes('id="cursos"'));
assert.ok(errors.includes('WEB_PACK_UNEXPECTED_DOCUMENT'));

// Valid legacy pack markup still mounts unmodified.
const valid = "<div class='prisma-course-details-1x'><h1>Fitxa del pack</h1></div>";
onPackResponse(valid);
const validHtml = writes.filter((entry) => entry.selector === '#contingut_curs').at(-1).html;
assert.equal(validHtml, valid);

console.log('WEB pack detail AJAX route and full-document guard PASS (no DB, no network)');
