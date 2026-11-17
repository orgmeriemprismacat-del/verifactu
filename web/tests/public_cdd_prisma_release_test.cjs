#!/usr/bin/env node
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const {sourcePath}=require('./support/source-tree.cjs');
const read=p=>fs.readFileSync(sourcePath(path.join(root,p)),'utf8');
const page=read('app/inc/PublicCatalogReadOnlyPage.php');
const cms=read('app/inc/PublicCddCmsLayout.php');
const css=read('public/css1619773569/cdd.min.css');
const originalCss=fs.readFileSync(path.join(root,'../original/web/css1619773569/cdd.min.css'),'utf8').trim();
const shared=read('public/js1619773569/public-prisma-shell.js');
const summary=read('public/js1619773569/prisma-resum.js');
const legacyCDD=read('public/js1619773569/cdd-tastet.js');
const jsonAdapter=read('public/ajax/mostrar_tastet_cdd.php');
const htmlEndpoint=read('public/ajax/mostrar_tastet.php');
const model=read('app/inc/PublicPrismaSummary.php');
const chrome=read('app/inc/PublicPrismaShell.php');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'../sif/config/pay-domain-deployment.json'),'utf8'));

for(const code of [shared,summary,legacyCDD]) new Function(code);
for(const asset of ['inc/PublicCddCmsLayout.php','inc/PublicPrismaShell.php',
    'inc/PublicPrismaSummary.php','css1619773569/cdd.min.css',
    'css1619773569/prisma-resum.css','js1619773569/public-prisma-shell.js',
    'js1619773569/prisma-resum.js','ajax/mostrar_tastet.php']) {
 assert(manifest.webRuntimeFiles.includes(asset),'missing release '+asset);
}
assert(page.includes('PublicPrismaShell::csp()'),'canonical header CSP');
assert(page.includes('PublicPrismaShell::decorate($html)'),'canonical header HTML');
assert(page.includes('PublicCddCmsLayout::render('),'CMS insertion unchanged');
assert(page.includes("getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1'"),'DEV gate');
assert(page.includes('MIN(c.HORES), MAX(c.HORES)'),'real CDD duration');
assert(page.includes('i.CODI_CURS'),'original course code');
assert(page.includes('cdd-year-group'),'annual catalog wrapper');
assert(page.includes('data-toggle="collapse"'),'Bootstrap FAQ');
assert(page.includes('panel-heading collapsed'),'original FAQ style');
assert(page.includes('Mostra’n un tastet'),'trigger restored');
assert(page.includes("frame-src https://www.youtube-nocookie.com"),'iframe CSP');
assert(page.includes('prisma-resum.js?ver=6'),'shared summary JS');
assert(page.includes('prisma-resum.css?ver=6'),'shared summary CSS');
assert(!page.includes('cdd-tastet.js?ver=1'),'no second CDD summary logic');
assert(!page.includes('public-prisma-cdd-shell.js'),'no duplicate nav logic');
assert(chrome.includes('ajax/mostrar_header_2.php'),'shared header');
assert(shared.includes("fetch('/ajax/mostrar_footer_2.php'"),'shared footer');
assert(!summary.includes('/inscripcions/'),'summary does not send to PAY');
assert(model.includes('public static function renderHtml'),'single summary HTML renderer');
assert(htmlEndpoint.includes('PublicPrismaSummary::respondHtml()'),'legacy generic endpoint now shared in DEV');
assert(jsonAdapter.includes('PublicPrismaSummary::respondLegacyJson()'),'CDD JSON adapter delegates data ownership');
assert(!jsonAdapter.includes('SELECT'),'no CDD-specific SQL remaining');
assert(legacyCDD.includes('prisma-resum.js'),'cached clients use shared summary');
assert(css.includes('cdd-year-group'),'year wrappers retained');
assert(css.includes('.cdd-tastet-trigger'),'preview trigger retained');
assert(page.includes('aria-haspopup="dialog"'), 'CDD trigger announces shared dialog');
assert(page.includes('cdd-tastet-trigger') && page.includes('href="' + "' . $href . '"), 'CDD preview retains safe link without JS');
assert(css.includes('#contingut_perfils #accord,'), 'gap before initial accordion');
assert(css.includes('margin-top:1.75rem!important'), 'desktop accordion spacing');
assert(summary.includes("card.insertAdjacentElement('afterend', status)"), 'CDD error feedback is outside clipped card');
assert(summary.includes('SUMMARY_HTTP_'), 'capture failure HTTP status without leaking server details');
assert(cms.includes('hasContainerAncestor'), 'do not nest Bootstrap containers');
assert(cms.includes('cdd-catalog-container'), 'restore original AJAX container if CMS slot is full width');
assert(page.includes('enrichCddCardDetails($db, $courses)'), 'CDD gets its own historical card metadata');
assert(page.includes('cdd-card-levels'), 'educational levels visible on course cards');
assert(page.includes('cdd-card-profiles'), 'professional profiles visible on course cards');
assert(page.includes('/css1619773569/cdd.min.css?ver=7.2-web-dev-9'), 'CSS cache invalidation');
assert(css.includes('.cdd-year-group .curs-cdd-container'), 'scoped two-column cards');
assert(css.includes('.cdd-year-group .cdd-card-media'), 'responsive image column');

assert(css.startsWith(originalCss), 'original CDD styles are preserved as the immutable baseline');
assert(css.includes('WEB_CDD_STYLES_20261103_V9'), 'CSS release marker is present for FTP verification');
assert(page.includes('/css1619773569/estructura.min.css?ver=6.3'), 'CDD explicitly loads the base CSS');
assert(page.indexOf('/css1619773569/estructura.min.css?ver=6.3') < page.indexOf('/css1619773569/pagina.min.css?ver=7.0'), 'base CSS precedes page CSS');
assert(page.indexOf('/css1619773569/pagina.min.css?ver=7.0') < page.indexOf('/css1619773569/cdd.min.css?ver=7.2-web-dev-9'), 'page CSS precedes CDD CSS');
assert(chrome.includes('if (!str_contains($html, $key))'), 'shared shell deduplicates explicitly loaded base CSS');

assert(css.includes('#contingut_perfils #cdd::before'), 'original full-width background band');
assert(css.includes('width:100vw'), 'background extends to viewport rather than year boxes');
assert(css.includes('isolation:isolate'), 'background is scoped under the catalog content');
assert(css.includes('.cdd-year-group+.cdd-year-group'), 'single band contains separated academic years');
assert(css.includes('min-height:120px'), 'restore original compact desktop course card');
assert(css.includes('flex:0 0 66.666667%'), 'original 8-column information layout');
assert(css.includes('flex:0 0 33.333333%'), 'original 4-column image layout');
assert(css.includes('.consulta-edicions{'), 'inline original editions link');
assert(css.includes('margin:0;') && css.includes('flex:0 0 auto'),
    'the editions link is not forced onto another row');
assert(css.includes('object-fit:cover'), 'image is proportionally cropped');
assert(page.includes('p.MODIFICAT'), 'last-modified date from original pagina table');
assert(cms.includes('modificationLabel'), 'last-modified date displayed without AJAX');
assert(cms.includes('cdd-last-update'), 'original right-aligned date has a layout hook');


console.log('CDD page + shared modal contracts PASS (no MySQL or browser E2E)');
