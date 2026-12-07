#!/usr/bin/env node
'use strict';

/**
 * UC014 — paquet selectiu del checkout CURS per a WEB-DEV + PAY-DEV.
 * Ús: node sif/scripts/build-uc014-payment-ui-dual-ftp.cjs /ruta/nova-de-sortida
 * No fa FTP ni executa pagaments. No copia secrets.
 */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const out = path.resolve(process.argv[2] || path.join(root, '.codex-temp/uc014-payment-ui-dual-ftp'));
if (out === root || fs.existsSync(out)) {
  throw new Error('UC014_OUTPUT_ALREADY_EXISTS_OR_INVALID: tria una carpeta nova');
}

const src = (file) => {
  const full = path.resolve(root, file);
  if (!full.startsWith(root + path.sep) || !fs.statSync(full).isFile()
      || fs.lstatSync(full).isSymbolicLink()) {
    throw new Error('UC014_UNSAFE_SOURCE: ' + file);
  }
  return fs.readFileSync(full);
};
const hash = data => crypto.createHash('sha256').update(data).digest('hex');
const privateRoot = 'sif/private/checkout-release/';
const revision = 'uc014-20261116f';

// WEB and PAY are different physical sites, although PAY serves the private
// checkout through the public router.
const logical = [
  {name:'PagamentCursAutomatic.php', web:'app/PagamentCursAutomatic.php'},
  {name:'templates/vistes/paginaPagaments/curs.php', web:'app/templates/vistes/paginaPagaments/curs.php'},
  {name:'templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php', web:'app/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php'},
  {name:'ajax/mostrar_pagina_pagament_automatic.php', web:'public/ajax/mostrar_pagina_pagament_automatic.php'},
  {name:'pagina_pagament_automatic.php', web:'public/pagina_pagament_automatic.php'},
  {name:'js1619773569/mostrarPagamentAutomatic.min.js', web:'public/js1619773569/mostrarPagamentAutomatic.min.js'},
  {name:'css1619773569/pagamentInscripcio.min.css', web:'public/css1619773569/pagamentInscripcio.min.css'}
];
const web = new Map(), pay = new Map();
for (const item of logical) {
  web.set(item.name, src('web/' + item.web));
  pay.set(item.name, src(privateRoot + item.name));
}
const exact = ['PagamentCursAutomatic.php',
  'templates/vistes/paginaPagaments/curs.php',
  'templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php', 'pagina_pagament_automatic.php',
  'js1619773569/mostrarPagamentAutomatic.min.js'];
for (const file of exact) {
  if (!web.get(file).equals(pay.get(file))) {
    throw new Error('UC014_WEB_PAY_MIRROR_DIVERGED: ' + file);
  }
}
// Existing CSS base has different WEB/PAY rules; the UC014 rules must match.
const cssMarker = Buffer.from('/* UC014 installment UX, local PrisMa style */');
const cssSuffix = bytes => {
  const pos = bytes.indexOf(cssMarker);
  if (pos < 0) throw new Error('UC014_CSS_SECTION_MISSING');
  return bytes.subarray(pos);
};
if (!cssSuffix(web.get('css1619773569/pagamentInscripcio.min.css'))
    .equals(cssSuffix(pay.get('css1619773569/pagamentInscripcio.min.css')))) {
  throw new Error('UC014_CSS_RULES_DIVERGED');
}
// Template.php is NOT overwritten: it contains unrelated current WEB/PAY differences.
// Verify that its existing route still includes the correct course template.
for (const bytes of [src('web/app/Template.php'), src(privateRoot + 'Template.php')]) {
  if (!bytes.includes(Buffer.from('getTemplate_Pagament_VistaCurs')) ||
      !bytes.includes(Buffer.from('templates/vistes/paginaPagaments/curs.php'))) {
    throw new Error('UC014_TEMPLATE_ROUTING_MISSING');
  }
}
// AJAX sources intentionally differ in private PAY logging/stages.
for (const data of [web.get('ajax/mostrar_pagina_pagament_automatic.php'),
  pay.get('ajax/mostrar_pagina_pagament_automatic.php')]) {
  if (!data.includes(Buffer.from('X-Prisma-Course-Payment-UI: '))) {
    throw new Error('UC014_MISSING_AJAX_REVISION_HEADER');
  }
}
for (const data of [web.get('templates/vistes/paginaPagaments/curs.php'),
  pay.get('templates/vistes/paginaPagaments/curs.php')]) {
  if (!data.includes(Buffer.from("data-prisma-payment-ui='" + revision + "'"))) {
    throw new Error('UC014_STALE_PHP_TEMPLATE');
  }
}
for (const data of [web.get('pagina_pagament_automatic.php'),
  pay.get('pagina_pagament_automatic.php')]) {
  if (!data.includes(Buffer.from('uc014-ui-20261116f'))) {
    throw new Error('UC014_STALE_ASSET_QUERY_VERSION');
  }
}
const manifest = JSON.parse(src(privateRoot + 'release-manifest.json').toString('utf8'));
for (const file of logical) {
  const expected = manifest.files.find(entry => entry.path === file.name);
  if (!expected || expected.sha256 !== hash(pay.get(file.name))) {
    throw new Error('UC014_PRIVATE_RELEASE_MANIFEST_STALE: ' + file.name);
  }
}

const entries = [];
const copy = (source, dest, bytes) => {
  const target = path.join(out, dest);
  fs.mkdirSync(path.dirname(target), {recursive:true});
  fs.writeFileSync(target, bytes);
  entries.push({source, destination:dest, sha256:hash(bytes)});
};
for (const item of logical) {
  copy('web/' + item.web, 'web-dev/htdocs/' + item.web, web.get(item.name));
  copy(privateRoot + item.name,
    'pay-dev/htdocs/private/checkout-release/' + item.name, pay.get(item.name));
}
copy(privateRoot + 'release-manifest.json',
  'pay-dev/htdocs/private/checkout-release/release-manifest.json',
  src(privateRoot + 'release-manifest.json'));
fs.mkdirSync(path.join(out, 'inventory'), {recursive:true});
fs.writeFileSync(path.join(out, 'inventory/uc014-files.json'),
  JSON.stringify({revision, kind:'static_release_inventory_not_remote_verification',
    targetHosts:['web-dev.prisma.cat','pay-dev.prisma.cat'],
    files:entries, remoteVerified:false}, null, 2) + '\n');
fs.writeFileSync(path.join(out, 'LLEGIU-ABANS-DE-PUJAR.txt'), [
  'UC014 — WEB-DEV + PAY-DEV (només canvi visual, no secrets ni BD)',
  '',
  '1. Fer còpia de seguretat dels fitxers físics actuals.',
  '2. Confirmar que WEB-DEV i PAY-DEV tenen DocumentRoot htdocs/public.',
  '3. Copiar el contingut de web-dev/htdocs/ dins el htdocs WEB-DEV.',
  '4. Copiar el contingut de pay-dev/htdocs/ dins el htdocs PAY-DEV.',
  '5. No crear cap carpeta htdocs/htdocs, sif/ ni public/public.',
  '6. El PHP de PAY executa SIF_PAY_WEB_ROOT, habitualment:',
  '   htdocs/private/checkout-release/. Verificar la ruta real al runtime.',
  '7. El CSS de la pàgina PAY es carrega de web-dev.prisma.cat.',
  '8. En Network, consultar ajax/mostrar_pagina_pagament_automatic.php:',
  '   X-Prisma-Course-Payment-UI: ' + revision,
  '   legacy-template = PHP actual amb plantilla antiga;',
  '   sense capçalera = AJAX encara antic o cap resposta CURS.',
  '9. Comprovar data-prisma-payment-ui=' + revision + ' al HTML de CURS',
  '   i ?ver=...uc014-ui-20261116f als recursos.',
  '10. Si el contingut remot coincideix però l\'HTML és antic:',
  '    revisar SIF_PAY_WEB_ROOT i OPcache, sense canviar flags fiscals.',
  '11. Provar CURS complet/fraccionat i OTP, sense repetir cobraments.',
  '',
  'No copiar secrets, no tocar BD, no tocar PRE/PROD.'
].join('\n') + '\n');
console.log(JSON.stringify({revision, files:entries.length, output:out,
  published:false, remoteVerified:false, readyForManualFtp:true}, null, 2));
