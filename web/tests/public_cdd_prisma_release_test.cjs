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
const tastet = read('public/js1619773569/prisma-tastet.js');
const modal = read('app/inc/PrismaTastetModal.php');
const endpoint = read('public/ajax/mostrar_tastet_cdd.php');
const shared=read('public/js1619773569/public-prisma-shell.js');
const chrome=read('app/inc/PublicPrismaShell.php');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'../sif/config/pay-domain-deployment.json'),'utf8'));
new Function(shared);
new Function(tastet);
for(const asset of ['inc/PublicCddCmsLayout.php','inc/PublicPrismaShell.php',
 'css1619773569/cdd.min.css','js1619773569/public-prisma-shell.js']){
 assert(manifest.webRuntimeFiles.includes(asset),'missing release asset '+asset);
}
assert(page.includes('PublicPrismaShell::csp()'), 'canonical CSP');
assert(page.includes('PublicPrismaShell::decorate($html)'), 'canonical header/footer');
assert(page.includes('PublicCddCmsLayout::render('), 'safe CMS insertion');
assert(page.includes("getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1'"), 'DEV gate');
assert(page.includes('MIN(c.HORES), MAX(c.HORES)'), 'real hours');
assert(page.includes('i.CODI_CURS'), 'catalog carries original course code');
assert(page.includes('cdd-year-group'), 'year groups use original background');
assert(page.includes('data-toggle="collapse"'), 'Bootstrap 4 collapsible FAQ');
assert(page.includes('panel-heading collapsed'), 'original accordion heading styles');
assert(page.includes('Mostra’n un tastet'), 'course tastet trigger');
assert(page.includes("frame-src https://www.youtube-nocookie.com"), 'video frame policy CDD-only');
assert(page.includes('/js1619773569/prisma-tastet.js?ver=1'), 'shared tastet script');
assert(!page.includes('public-prisma-cdd-shell.js'), 'no duplicate chrome JS');
assert(chrome.includes('ajax/mostrar_header_2.php'), 'single canonical header');
assert(shared.includes("fetch('/ajax/mostrar_footer_2.php'"),'canonical footer');
assert(shared.includes("fetch('/ajax/mailingNou.php'"),'existing newsletter');
assert(shared.includes("method: 'POST'"), 'newsletter explicit POST');
assert(!shared.includes('www.prisma.cat/ajax'), 'no production AJAX');
assert(cms.includes('WEB_CDD_CMS_AMBIGUOUS_SLOT'), 'duplicate CMS slots denied');
assert(css.includes('.cdd-card-image-fallback'), 'missing image layout');
assert(css.includes('.cdd-year-group'), 'annual background');
assert(css.includes('var(--bg-body-destacat-color)'), 'original gray background');
assert(css.includes('.cdd-tastet-trigger'), 'visible tastet button');
for (const asset of ['ajax/mostrar_tastet_cdd.php', 'js1619773569/prisma-tastet.js',
  'inc/PrismaTastetModal.php', 'inc/PrismaTastetPricing.php']) {
 assert(manifest.webRuntimeFiles.includes(asset), 'manifest missing ' + asset);
}
assert(tastet.includes('https://www.youtube-nocookie.com/embed/'), 'privacy-enhanced click-to-play');
assert(tastet.includes('document.addEventListener(\'click\''), 'delegated preview interaction');
assert(tastet.includes("url = '/ajax/mostrar_tastet_cdd.php'"), 'CDD uses gated source');
assert(tastet.includes("url = '/ajax/mostrar_tastet.php'"), 'course and pack reuse legacy read source');
assert(!tastet.includes('www.prisma.cat/ajax'), 'no legacy production AJAX');
assert(!tastet.includes('/inscripcions/'), 'no purchase action in preview');
assert(endpoint.includes("getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1'"), 'preview shares CDD gate');
assert(endpoint.includes("getenv('SIF_ENV') !== 'development'"), 'preview DEV-only');
assert(endpoint.includes('FROM curs WHERE CDD <> 0 AND PUBLIC = 1'), 'public CDD ownership gate');
assert(endpoint.includes('FROM videos v'), 'poster and video use original CDD course data');
assert(endpoint.includes('PrismaTastetModal::render(['), 'CDD uses common HTML modal renderer');
assert(endpoint.includes("'actions' => []"), 'CDD preview has no enrollment actions');
assert(modal.includes('data-video-id'), 'shared modal has click-to-play placeholder');
assert(!modal.includes('youtube.com/embed/'), 'shared modal never includes eager iframe');
assert(!endpoint.includes('include PrismaWebLayout::path(\'Curs.php\')'), 'no legacy checkout modal');

console.log('CDD layout/source contract after shared shell merge: PASS (no DB/browser)');
