#!/usr/bin/env node
'use strict';
// Offline regression: direct group URLs must initialize the same GET session
// and CSRF as the index before any POST of private enrollment fields.
// No DB, HTTP, cookies, payment gateway, mail or fiscal action is executed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const page = read('web/public/pagina_descompte_grup.php');
const initial = read('web/public/ajax/mostrar_pagina_descompte_grup.php');
const formTransport = read('web/app/inc/Uc118GroupFormTransport.php');

const block = (before, after) => {
  const i = js.indexOf(before), j = js.indexOf(after, i);
  assert.ok(i >= 0 && j > i, 'group bootstrap markers exist');
  return js.slice(i, j);
};
const page1 = block('if (pagina == 1) {', '} else if (pagina == 2) {');
const page2 = block('requestPagina2.done(function(page) {', 'requestPagina2.fail(function');
assert.equal((js.match(/url: "\/ajax\/mostrar_pagina_descompte_grup\.php"/g) || []).length, 1,
  'all URL variants share a single initial group request');
assert.match(page1, /method: "GET"[\s\S]*data:\s*\{\s*dispositiu: dispositiu/);
assert.match(page1, /const issuedToken = \$\('#contingut #grup-form-preview-csrf'\)\.val\(\)/);
assert.ok(page1.indexOf('const issuedToken = ') < page1.indexOf('paginaInicialDesti === 2'),
  'the group token is required before advancing to course selection');
assert.match(page2, /paginaInicialDesti === 3[\s\S]*pagina = 3;[\s\S]*mostrarPagina\(\)/);
assert.match(page1, /requestPagina1\.fail\([\s\S]*mostrarErrorCarregaGrup\(\)/,
  'a failed initial AJAX must show an accessible fallback');
assert.match(initial, /array_keys\(\$_GET\) !== \['dispositiu'\]/);
assert.match(initial, /Uc118GroupFormTransport::issueToken\(\)/);
assert.match(formTransport, /\$_SESSION\['group_enrollment_csrf'\]/);
assert.match(page, /mostrarDescompteGrup\.min\.js\?ver=uc118-step2-diagnostics-20261103/);
assert.match(page, /S'està carregant la pàgina de descomptes per a grups/);

const route = block('function mostrarErrorCarregaGrup() {', '//Mostra els cursos de X hores');
function simulate(url, response = 'ACOMP_DOL', networkFailure = false) {
  const calls = [], pages = [], html = [];
  const context = {
    urlPagina: url,
    grupFormCsrf: 'old',
    codiCurs: '',
    tipusInsc: '',
    pagina: 1,
    paginaInicialDesti: 1,
    mostrarPagina() { pages.push(context.pagina); }
  };
  function $(selector) {
    assert.equal(selector, '#contingut');
    return {html(value) { html.push(value); }};
  }
  $.ajax = options => {
    calls.push(options);
    return {
      done(callback) { if (!networkFailure) callback(response); return this; },
      fail(callback) { if (networkFailure) callback(); return this; }
    };
  };
  context.$ = $;
  vm.runInNewContext(route, context, {timeout: 500});
  return {calls, pages, html, context};
}
const base = simulate('/descompte-curs-grup');
assert.deepEqual(base.pages, [1]);
assert.equal(base.calls.length, 0);
const direct = simulate('/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol');
assert.deepEqual(direct.pages, [1]);
assert.equal(direct.calls.length, 1);
assert.equal(direct.calls[0].url, '/ajax/obtenirCodiCurs.php');
assert.equal(direct.calls[0].data.url, '/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol');
assert.equal(direct.context.codiCurs, 'ACOMP_DOL');
assert.equal(direct.context.paginaInicialDesti, 2);
assert.equal(direct.html.length, 0);
const typed = simulate('/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol/centre-escolar');
assert.equal(typed.context.paginaInicialDesti, 3);
assert.equal(typed.context.tipusInsc, 'centre-escolar');
for (const scenario of [
  simulate('/descompte-curs-grup/slug/invalid'),
  simulate('/descompte-curs-grup/slug', 'Url. Missatge: failed'),
  simulate('/descompte-curs-grup/slug', '<script>alert(1)</script>'),
  simulate('/descompte-curs-grup/slug', ''),
  simulate('/descompte-curs-grup/slug', 'ACOMP_DOL', true)
]) {
  assert.equal(scenario.pages.length, 0, 'invalid course never advances to enrollment');
  assert.equal(scenario.html.length, 1, 'invalid course yields visible fallback');
  assert.match(scenario.html[0], /No s'ha pogut carregar el formulari de grup/);
}
console.log('WEB GRUP direct-entry CSRF/route bootstrap: PASS (no DB/HTTP/payment)');
