#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const {sourcePath} = require('./support/source-tree.cjs');
function read(logical) { return fs.readFileSync(sourcePath(path.join(root,logical)),'utf8'); }
const page=read('app/inc/PublicCatalogReadOnlyPage.php');
const cms=read('app/inc/PublicCddCmsLayout.php');
const css=read('public/css1619773569/cdd.min.css');
const shared=read('public/js1619773569/public-prisma-shell.js');
const chrome=read('app/inc/PublicPrismaShell.php');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'../sif/config/pay-domain-deployment.json'),'utf8'));
new Function(shared);
for(const asset of ['inc/PublicCddCmsLayout.php','inc/PublicPrismaShell.php',
 'css1619773569/cdd.min.css','js1619773569/public-prisma-shell.js']){
 assert(manifest.webRuntimeFiles.includes(asset),'missing release asset '+asset);
}
assert(page.includes('PublicPrismaShell::csp()'), 'canonical CSP');
assert(page.includes('PublicPrismaShell::decorate($html)'), 'canonical header/footer');
assert(page.includes('PublicCddCmsLayout::render('), 'safe CMS insertion');
assert(page.includes("getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1'"), 'DEV gate');
assert(page.includes('MIN(c.HORES), MAX(c.HORES)'), 'real hours');
assert(!page.includes('public-prisma-cdd-shell.js'), 'no duplicate chrome JS');
assert(chrome.includes('ajax/mostrar_header_2.php'), 'single canonical header');
assert(shared.includes("fetch('/ajax/mostrar_footer_2.php'"),'canonical footer');
assert(shared.includes("fetch('/ajax/mailingNou.php'"),'existing newsletter');
assert(shared.includes("method: 'POST'"), 'newsletter explicit POST');
assert(!shared.includes('www.prisma.cat/ajax'), 'no production AJAX');
assert(cms.includes('WEB_CDD_CMS_AMBIGUOUS_SLOT'), 'duplicate CMS slots denied');
assert(css.includes('.cdd-card-image-fallback'), 'missing image layout');
console.log('CDD layout/source contract after shared shell merge: PASS (no DB/browser)');
