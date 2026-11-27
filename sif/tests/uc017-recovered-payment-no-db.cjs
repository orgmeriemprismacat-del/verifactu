'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p));
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const pairs = [["web/app/PagamentRegalAutomatic.php","PagamentRegalAutomatic.php"],["web/public/pagina_pagament_regal_automatic.php","pagina_pagament_regal_automatic.php"],["web/public/js1619773569/mostrarPagamentRegal.min.js","js1619773569/mostrarPagamentRegal.min.js"]];
for(const [source,relative] of pairs){const a=read(source), b=read('sif/private/checkout-release/'+relative);assert.deepEqual(a,b);assert.equal(manifest.files.find(f=>f.path===relative).sha256,crypto.createHash('sha256').update(b).digest('hex'));}
const page=read(pairs[1][0]).toString(), php=read(pairs[0][0]).toString(), js=read(pairs[2][0]).toString();
for(const token of ['no-store','noindex','no-referrer','prisma-route-fallback-head','fresh-paid-access-code.js','uc017-recovered-payment-20261127'])assert.ok(page.includes(token),token);
for(const token of ['prisma-pay-otp-description','prisma-pay-otp-request','prisma-pay-otp-confirm','prisma-pay-otp-code-fields','aria-live','data-otp-locked'])assert.ok(php.includes(token),token);
assert.ok(js.includes('if (!protectedAccess)'));assert.ok(js.includes('codeStatus.value !== \'1\''));assert.ok(js.includes('No s’ha pogut recuperar el pagament'));
console.log('UC-017 recovered payment source/mirror contract OK');
