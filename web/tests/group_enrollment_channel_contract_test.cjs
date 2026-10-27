'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const page = read('web/pagina_descompte_grup.php');
const js = read('web/js1619773569/mostrarDescompteGrup.min.js');
const css = read('web/css1619773569/descompte-grup.min.css');
const routes = read('web/.htaccess');
assert.ok(css.length > 1000, 'GRUP CSS real required');
assert.match(page, /mostrarDescompteGrup\.min\.js\?ver=uc118-uc091-uc087-recovery-20261027/);
assert.doesNotMatch(page, /https:\/\/www\.prisma\.cat\//, 'WEB page must not use PROD assets');
assert.match(routes, /THE_REQUEST[\s\S]{0,100}pagina_descompte_grup/, 'Direct PHP guard must not break friendly rewrite');
assert.match(routes, /\^descompte-curs-grup \/pagina_descompte_grup\.php/);
const endpoints = [
    'mostrar_pagina_descompte_grup.php',
    'mostrar_formulari_inscripcions_grup.php',
    'mostrar_formulari_dades_contacte.php',
    'mostra_dades_curs_i_grup.php',
    'afegirAlumne_desompteGrup.php',
    'mostrar_resum_dades_descompte_grup.php',
    'mosrar_cursos_descompte_grup.php',
    'enviaDades_DescompteGrup.php',
];
for (const filename of endpoints) {
    const body = read('web/ajax/' + filename);
    assert.ok(body.startsWith('<?php'), filename + ' must be PHP');
    assert.match(js, new RegExp('url: "/ajax/' + filename.replace(/\./g, '\\.') + '"'),
        filename + ' must be used in the actual JS');
    assert.doesNotMatch(body, /\b(?:eval|shell_exec|exec)\s*\(/, filename + ' disallowed executor');
}
const participant = read('web/ajax/afegirAlumne_desompteGrup.php');
const submit = read('web/ajax/enviaDades_DescompteGrup.php');
const groupStep = read('web/ajax/mostra_dades_curs_i_grup.php');
const summary = read('web/ajax/mostrar_resum_dades_descompte_grup.php');
assert.match(participant, /REQUEST_METHOD.*POST/);
assert.match(participant, /hash_equals\(\$expectedCsrf, \$providedCsrf\)/);
assert.match(participant, /http_response_code\(403\)/);
assert.match(participant, /instanceof DescompteGrup/);
assert.match(submit, /REQUEST_METHOD.*POST/);
assert.match(submit, /hash_equals\(\$expectedCsrf, \$providedCsrf\)/);
assert.match(groupStep, /group_enrollment_csrf/);
assert.match(groupStep, /grup-inscripcio-csrf/);
assert.match(summary, /mostraResumDades/);
const addStart = js.indexOf('var afegirAlumne = $.ajax(');
const sendStart = js.indexOf('var requestDades = $.ajax(');
assert.ok(addStart >= 0 && sendStart > addStart);
const add = js.slice(addStart, addStart + 550);
const submitJs = js.slice(sendStart, sendStart + 450);
for (const request of [add, submitJs]) {
    assert.match(request, /method: "POST"/);
    assert.match(request, /csrf_token: \$\("#grup-inscripcio-csrf"\)\.val\(\)/);
}
assert.match(js, /uc091_quote_token: uc091QuoteToken/);
assert.match(js, /quote_token: uc118QuoteToken/);
assert.match(js, /PrismaPay\.url\('\/descompte-curs-grup\/confirmacio\/'\)/);
assert.doesNotMatch(js, /https:\/\/www\.prisma\.cat\//);
console.log('UC-015 GROUP WEB channel static contract PASS; no real MySQL/SMTP/HTTP.');
