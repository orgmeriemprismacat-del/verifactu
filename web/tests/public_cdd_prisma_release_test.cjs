#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const { sourcePath } = require('./support/source-tree.cjs');
const shell = fs.readFileSync(sourcePath(path.join(root,
    'public/js1619773569/public-prisma-cdd-shell.js')), 'utf8');
const page = fs.readFileSync(sourcePath(path.join(root,
    'app/inc/PublicCatalogReadOnlyPage.php')), 'utf8');
const css = fs.readFileSync(sourcePath(path.join(root,
    'public/css1619773569/cdd.min.css')), 'utf8');
const cmsLayout = fs.readFileSync(sourcePath(path.join(root,
    'app/inc/PublicCddCmsLayout.php')), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(root, '../sif/config/pay-domain-deployment.json'), 'utf8'));
new Function(shell);
for (const asset of ['css1619773569/cdd.min.css',
    'js1619773569/public-prisma-cdd-shell.js']) {
    assert(manifest.webRuntimeFiles.includes(asset), 'manifest must ship ' + asset);
}
assert(shell.includes("'/ajax/mostrar_header_2.php'"));
assert(shell.includes("'/ajax/mostrar_footer_2.php'"));
assert(shell.includes("'/ajax/mailingNou.php'"));
assert(shell.includes("method: 'POST'"), 'newsletter request only on POST');
assert(!shell.includes('placeCmsSections'), 'dynamic CMS reparenting is forbidden');
assert(shell.includes('initializeFooter'), 'mobile footer initialization');
assert(shell.includes('initializeHeader'), 'header responsive initialization');
assert(manifest.webRuntimeFiles.includes('inc/PublicCddCmsLayout.php'));
assert(cmsLayout.includes('WEB_CDD_CMS_AMBIGUOUS_SLOT'));
assert(cmsLayout.includes('class="container cdd-intro"') || cmsLayout.includes("'container cdd-intro'"));
assert(css.includes('.cdd-card-image-fallback'));

assert(shell.includes("'X-Requested-With': 'XMLHttpRequest'"));
assert(shell.includes('Sol·licitud registrada'), 'never claim active subscription');
assert(!shell.includes('www.prisma.cat'), 'no PROD XHR');
assert(!shell.includes('googletagmanager'), 'no external tracking');
assert(page.includes("getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1'"));
assert(page.includes("form-action 'none'"), 'no automatic form submits');
assert(page.includes("script-src 'self'"));
assert(css.includes('.curs-cdd-container'));
console.log('CDD release/static shell checks PASS (no DB or browser E2E)');
