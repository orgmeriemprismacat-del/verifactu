'use strict';
// Source-only regression: PAY transactional pages must never query CMS metadata.
// A /packs/confirmacio/v2.* or /pagaments/HASH URL has no amigable row.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const pages = [
  ['pagina_confirmacio_grup_automatic.php', 'Confirmació del pagament | PrisMa'],
  ['pagina_pagament_grup_automatic.php', 'Pagament segur | PrisMa'],
];
for (const [name, title] of pages) {
  const web = fs.readFileSync(path.join(root, 'web/public', name), 'utf8');
  const pay = fs.readFileSync(path.join(root, 'sif/private/checkout-release', name), 'utf8');
  assert.equal(web, pay, name + ': WEB and PAY private mirror must match');
  assert.ok(web.includes('<title>' + title + '</title>'), name + ': explicit title');
  assert.ok(web.includes('noindex,nofollow,noarchive'), name + ': robots noindex');
  assert.ok(!web.includes('buscarMetaTags.php'), name + ': no dynamic CMS metadata lookup');
  assert.ok(web.includes('PrismaPayUrls::webBase()'), name + ': keep existing asset origin');
}
console.log('PAY PACK/GRUP transactional metadata PASS (source-only, no MySQL/HTTP/FTP)');
