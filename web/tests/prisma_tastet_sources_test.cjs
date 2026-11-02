#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '..');
function read(p) { return fs.readFileSync(sourcePath(path.join(root, p)), 'utf8'); }

const shared = read('public/js1619773569/prisma-tastet.js');
new Function(shared);
assert(shared.includes('window.PrismaTastet ='), 'single shared JS owner');
assert(shared.includes('window.mostrarTaset = window.PrismaTastet.openLegacy'), 'legacy public API');
assert(shared.includes("url = '/ajax/mostrar_tastet.php'"), 'legacy AJAX source');
assert(shared.includes("url = '/ajax/mostrar_tastet_cdd.php'"), 'CDD gated adapter');
assert(shared.includes('https://www.youtube-nocookie.com/embed/'), 'privacy-enhanced player');
assert(shared.includes("event.target.closest('.prisma-tastet-modal .video-tastet')"), 'click on original poster');
assert(shared.includes('stopVideo(node)'), 'player cleaned up');

for (const page of [
  'public/index.php', 'public/pagina_curs.php', 'public/pagina_pack.php',
  'public/pagina_cursos.php', 'public/pagina_packs.php',
  'public/pagina_taller.php', 'app/inc/PublicCatalogReadOnlyPage.php'
]) {
  assert(read(page).includes('/js1619773569/prisma-tastet.js'), 'common tastet missing: '+page);
}
for (const script of [
  'public/js1619773569/mostrarHomePostLoad.min.js',
  'public/js1619773569/mostrarCursPostLoad.min.js',
  'public/js1619773569/mostrarPackPostLoad.min.js',
  'public/js1619773569/mostrarCursosPostLoad.min.js',
  'public/js1619773569/mostrarPacksPostLoad.min.js',
  'public/js1619773569/mostrarTallerPostLoad.min.js'
]) {
  const contents = read(script);
  new Function(contents);
  assert(contents.includes('PrismaTastet.openLegacy(codi, tipus)'), 'shared adapter: '+script);
  assert(!contents.includes('/ajax/mostrar_tastet.php'), 'duplicate AJAX removed: '+script);
}
assert(read('app/Curs.php').includes('PrismaTastetModal::render(['), 'course uses one renderer');
assert(read('app/Pack.php').includes('PrismaTastetModal::render(['), 'pack uses one renderer');
assert(read('public/ajax/mostrar_tastet_cdd.php').includes('PrismaTastetModal::render(['),
  'CDD uses one renderer');
assert(read('public/ajax/mostrar_tastet.php').includes('$entity->crearTastet()'),
  'legacy GET retains its public entity source');
assert(read('app/Video.php').includes('function dadesTastet()'), 'single video data contract');
assert(read('app/inc/PrismaTastetPricing.php').includes('function pack('), 'shared prices');
console.log('Shared tastet source contracts PASS (no DB/browser)');
