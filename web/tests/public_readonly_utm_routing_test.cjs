#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Pure PHP subprocess route checks. Every valid request uses gate OFF;
// all credential-like query parameters must fail *before* opening a DB.
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '..');
const php = process.env.PHP_BINARY || 'php';
const entries = [
  ['pagina_curs_cdd.php','/competencia-digital/curs-exemple','WEB_ACCREDITATION_DETAIL_ENABLED','WEB_ACCREDITATION_DETAIL_NOT_READY'],
  ['pagina_autor.php','/autors/anna-vidal','WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED','WEB_AUTHOR_DETAIL_NOT_READY'],
  ['pagina_cdd.php','/competencia-digital','WEB_CATALOG_READ_ONLY_ENABLED','WEB_CATALOG_NOT_READY'],
  ['pagina_contacte.php','/contacte','WEB_CONTACT_READ_ONLY_ENABLED','WEB_CONTACT_NOT_READY'],
  ['pagina.php','/qui-som','WEB_GENERIC_PAGES_ENABLED','WEB_GENERIC_PAGE_NOT_READY'],
  ['pagina_sortejos.php','/sortejos','WEB_CONTESTS_READ_ONLY_ENABLED','WEB_CONTESTS_NOT_READY'],
  ['pagina_descomptes.php','/descomptes','WEB_DISCOUNT_INFO_ENABLED','WEB_DISCOUNT_INFO_NOT_READY'],
  ['pagina_jornades.php','/jornades','WEB_JORNADES_READ_ONLY_ENABLED','WEB_JORNADES_NOT_READY'],
  ['pagina_trobades.php','/trobades-en-linia','WEB_MEETINGS_READ_ONLY_ENABLED','WEB_MEETINGS_NOT_READY'],
  ['pagina_docents.php','/docents','WEB_PEOPLE_LIST_ENABLED','WEB_PEOPLE_LIST_NOT_READY'],
  ['pagina_perfils.php','/perfils-professionals','WEB_PROFILES_READ_ONLY_ENABLED','WEB_PROFILES_NOT_READY'],
  ['pagina_cursos_escola_estiu.php','/cursos-estiu','WEB_SUMMER_CATALOG_READ_ONLY_ENABLED','WEB_SUMMER_CATALOG_NOT_READY'],
  ['pagina_tastets.php','/tastets','WEB_TASTETS_READ_ONLY_ENABLED','WEB_TASTETS_NOT_READY'],
  ['pagina_tutor.php','/docents/anna-vidal','WEB_TUTOR_DETAIL_READ_ONLY_ENABLED','WEB_TUTOR_DETAIL_NOT_READY'],
  ['pagina_tallers.php','/tallers','WEB_WORKSHOPS_READ_ONLY_ENABLED','WEB_WORKSHOPS_NOT_READY']
];
let cases = 0;
for (const [file, uri, flag, gated] of entries) {
  const entry = sourcePath(path.join(root, file));
  const source = fs.readFileSync(entry,'utf8');
  const target = source.match(/require_once __DIR__ \. '\/inc\/(Public[A-Za-z]+\.php)'/);
  assert.ok(target, 'Missing staged entrypoint include: ' + file);
  const handler = fs.readFileSync(sourcePath(path.join(root,'inc',target[1])),'utf8');
  assert.match(handler,/PublicReadOnlyRouteUri::path/, 'No route parser in '+target[1]);
  for (const [requestUri, enabled, expected] of [
    [uri + '?utm_source=newsletter&utm_medium=email', '0', gated],
    [uri + '?token=legacy', '1', file === 'pagina_descomptes.php' ? 'WEB_DISCOUNT_PAGE_NOT_FOUND' : 'PAGE_NOT_FOUND'],
    [uri + '?utm_source=newsletter&token=legacy', '1', file === 'pagina_descomptes.php' ? 'WEB_DISCOUNT_PAGE_NOT_FOUND' : 'PAGE_NOT_FOUND']
  ]) {
    const r = spawnSync(php, ['-d','display_errors=1','-r',
      '$_SERVER["REQUEST_METHOD"]="GET";$_SERVER["HTTP_HOST"]="web-dev.prisma.cat";$_SERVER["REQUEST_URI"]=$argv[1];require $argv[2];',
      requestUri,entry], {
      encoding:'utf8',timeout:7000,
      env:{...process.env,SIF_ENV:'development',[flag]:enabled}
    });
    if (r.error) throw r.error;
    assert.equal(r.status,0,'PHP process exit: '+file);
    assert.equal(r.stderr.trim(),'','No warnings: '+file+' '+requestUri);
    assert.equal(r.stdout.trim(),expected,'Routing gate: '+file+' '+requestUri);
    cases++;
  }
}
console.log('WEB URI gate regression PASS: '+cases+' PHP CLI cases on '+entries.length+' staged read-only handlers (no DB/network)');
