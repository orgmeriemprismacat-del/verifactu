'use strict';
/**
 * PAY / UC-016 GROUP+PACK page shell contract. No DB, HTTP, bearer, SMTP or
 * Redsys actions. Checks actual files that will be deployed to private PAY.
 *
 * node sif/tests/run-pay-group-page-mirror-no-db.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const pagePath = 'pagina_pagament_grup_automatic.php';
const jsPath = 'js1619773569/mostrarPagamentGrupAutomatic.min.js';
const page = read('web/public/' + pagePath);
const pagePrivate = read('sif/private/checkout-release/' + pagePath);
const groupJs = read('web/public/' + jsPath);
const groupJsPrivate = read('sif/private/checkout-release/' + jsPath);
const routes = read('sif/config/pay-web-routes.php');
const privacy = read('sif/src/Http/PayBrowserPrivacy.php');
let checks = 0;
const check = (value, name) => { assert.ok(value, name); checks++; };
const verify = (relative, source) => {
  const entries = manifest.files.filter(entry => entry.path === relative);
  check(entries.length === 1, 'exactly one manifest entry for ' + relative);
  check(entries[0].sha256 === createHash('sha256').update(source, 'utf8').digest('hex'),
    'private release SHA-256 matches ' + relative);
};

check(page === pagePrivate, 'GROUP shell matches the PAY private mirror byte-for-byte');
check(groupJs === groupJsPrivate, 'GROUP JS matches the PAY private mirror byte-for-byte');
verify(pagePath, pagePrivate);
verify(jsPath, groupJsPrivate);
check(routes.includes("'pagaments' => 'pagina_pagament_grup_automatic.php'"),
  'group payment route uses its own PHP page, not individual checkout');
check(privacy.includes("'pagaments' => 'mostrar_pagina_pagament_grup_automatic.php'"),
  'group browser selector is scoped to the group AJAX reader');
check(page.includes('data-prisma-pay-page="grouped"') &&
  page.includes("htmlspecialchars($payView, ENT_QUOTES, 'UTF-8')"),
  'group page keeps an escaped opaque view selector');
check(page.includes('Pagament de grup · PrisMa') &&
  page.includes('prisma-route-fallback-head') &&
  page.includes('prisma-route-fallback-foot'),
  'group page owns its heading and accessible fallback shell');
check(page.includes('Cache-Control: private, no-store, max-age=0') &&
  page.includes('Referrer-Policy: no-referrer') &&
  page.includes('X-Robots-Tag: noindex, nofollow, noarchive'),
  'group payment shell has private response headers');
check(page.includes('pagamentGrup.min.css') &&
  page.includes('mostrarPagamentGrupAutomatic.min.js') &&
  !page.includes('pagamentInscripcio.min.css') &&
  !page.includes('mostrarPagamentAutomatic.min.js'),
  'group page loads only its own stylesheet and JS');
check(groupJs.includes('ajax/mostrar_pagina_pagament_grup_automatic.php?view=') &&
  !groupJs.includes('ajax/mostrar_pagina_pagament_automatic.php'),
  'group JS reads the group-only AJAX endpoint');
check(groupJs.includes('X-Prisma-Pay-Group-Trace') &&
  groupJs.includes('/^[a-f0-9]{16}$/.test(rawReference)') &&
  groupJs.includes(".text('Referència tècnica: ' + reference)"),
  'technical reference is validated and displayed as text');
check(groupJs.includes('suport.informatic@prisma.cat') &&
  groupJs.includes("'role': 'alert'") &&
  groupJs.includes("$('#cnt-pagament-inscripcio').empty().append(panel)"),
  'a failed GET shows accessible group-only support without replacing main');
check(!groupJs.includes('comprova\'n l\'estat amb secretaria'),
  'group payment errors no longer direct technical incidents to Secretaria');
check(groupJs.includes('function confirmarPagament()') &&
  groupJs.includes('confirmarPagament();'),
  'existing group payment action is preserved, not replaced by diagnostics');
console.log('PAY GRUP page and private mirror: ' + checks +
  ' PASS / 0 FAIL (source-only; no DB/HTTP)');
