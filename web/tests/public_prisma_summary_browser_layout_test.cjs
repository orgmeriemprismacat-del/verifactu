#!/usr/bin/env node
'use strict';
/**
 * Browser-level geometry checks for the screenshot-approved 750 px original
 * "Mostrar un resum" modal. No network, database, enrollment or YouTube calls.
 * Requires local PHP CLI and @playwright/test from the repository package.
 *
 * Run: node web/tests/public_prisma_summary_browser_layout_test.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('@playwright/test');
const root = path.resolve(__dirname, '..');
const fixture = path.join(__dirname, 'fixtures/public_summary_original_visual.php');
const html = execFileSync(process.env.PHP_BIN || 'php', [fixture],
  {encoding:'utf8', timeout:15000});
assert(html.includes('data-summary-build="20261117-original-sidebar"'));
assert(html.includes('<p class="modal-descripcio-curta summary-description">'));
assert(!html.includes('<iframe'), 'video must load only on user interaction');
const legacyCss = fs.readFileSync(
  path.join(root, 'public/css1619773569/estructura.min.css'), 'utf8');
const summaryCss = fs.readFileSync(
  path.join(root, 'public/css1619773569/prisma-resum.css'), 'utf8');

async function measure(browser, width, height) {
  const page = await browser.newPage({viewport:{width,height}});
  try {
    // Everything is local. The image src deliberately does not exist;
    // geometry must not depend on downloading a poster or loading YouTube.
    await page.route('**/*', route => route.abort());
    await page.setContent('<!doctype html><html lang="ca"><head>' +
      '<meta charset="utf-8"></head><body>' + html + '</body></html>',
      {waitUntil:'domcontentloaded'});
    await page.addStyleTag({content:legacyCss});
    await page.addStyleTag({content:summaryCss});
    return await page.evaluate(() => {
      const modal=document.querySelector('.prisma-summary-modal');
      modal.classList.add('show');
      modal.style.display='flex';
      document.body.classList.add('modal-open');
      function rect(selector) {
        const r=document.querySelector(selector).getBoundingClientRect();
        return {x:r.x,y:r.y,width:r.width,height:r.height};
      }
      const aside = document.querySelector('.summary-aside');
      const footer=document.querySelector('.summary-course-link');
      return {
        modal:rect('.modal-content'),
        media:rect('.summary-media'),
        primary:rect('.summary-primary'),
        aside:rect('.summary-aside'),
        footer:rect('.summary-course-link'),
        divider:getComputedStyle(aside).borderLeftWidth,
        footerBackground:getComputedStyle(footer).backgroundColor,
        descriptionTag:document.querySelector('.modal-descripcio-curta').tagName,
        close:rect('.modal-close'),
        play:rect('.summary-play'),
        sidebarLinks:Array.from(document.querySelectorAll('.summary-aside > a'))
          .map(a=>({text:a.textContent.trim(),href:a.getAttribute('href')})),
        labels:Array.from(document.querySelectorAll('.summary-fact-label'))
          .map(x=>x.textContent.trim()),
        profileHref:document.querySelector('.summary-profile-link')?.getAttribute('href'),
        price:document.querySelector('.summary-facts li:nth-child(3)')?.textContent.trim(),
        levels:Array.from(document.querySelectorAll('.summary-level-values span'))
          .map(x=>x.textContent.trim()),
      };
    });
  } finally {
    await page.close();
  }
}
function near(actual,expected,tolerance,message){
  assert(Math.abs(actual-expected)<=tolerance,
    message+': '+actual+' (expected '+expected+' ± '+tolerance+')');
}
(async()=>{
  const browser=await chromium.launch({headless:true});
  try {
    const desktop=await measure(browser, 1024, 800);
    near(desktop.modal.width,750,3,'original modal width');
    near(desktop.media.width/desktop.media.height,16/9,.02,'original poster aspect');
    near(desktop.primary.width/(desktop.primary.width+desktop.aside.width),
       2/3,.02,'original 8/4 columns');
    near(desktop.footer.width,desktop.modal.width,3,'full-width footer');
    assert.equal(desktop.descriptionTag,'P','original paragraph selector');
    assert.equal(desktop.divider,'1px','desktop academic-facts separator');
    assert.equal(desktop.footerBackground,'rgb(232, 236, 245)',
      'original pale-blue PrisMa footer');
    near(desktop.play.x+desktop.play.width/2,
      desktop.media.x+desktop.media.width/2,3,'centered video control');

    assert.deepEqual(desktop.sidebarLinks,[
      {text:'Inscripció',href:'/inscripcions/curs-exemple'},
      {text:'Regala aquest curs',href:'/regal/curs-exemple'}
    ],'original top-right actions point to current same-host WEB routes');
    assert.deepEqual(desktop.labels,
      ['Durada','Nivells','Preu','Edicions amb perfil'],
      'the original four academic/price/profile rows are restored in order');
    assert.deepEqual(desktop.levels,['Primària (CS)','Secundària'],
      'original stacked educational levels');
    assert.equal(desktop.profileHref,
      '/perfils-professionals/curs-exemple','original +info destination');
    assert(desktop.price.includes('80–90 €'),'verified fixture tariff range');

    // This viewport previously lost the right-hand divider via the legacy
    // media query (<=992px). It remains a two-column desktop layout.
    const intermediate=await measure(browser,784,747);
    near(intermediate.media.width/intermediate.media.height,16/9,.02,
      'original screenshot poster proportions');
    assert.equal(intermediate.divider,'1px','separator at screenshot viewport');
    near(intermediate.primary.width/(intermediate.primary.width+intermediate.aside.width),
      2/3,.02,'screenshot 8/4 split');

    const mobile=await measure(browser,390,844);
    near(mobile.media.width/mobile.media.height,16/9,.02,
      'mobile video remains 16:9, not padding ratio');
    near(mobile.primary.width,mobile.aside.width,2,
      'mobile content stacks to the same width');
    near(mobile.footer.width,mobile.modal.width,3,
      'mobile footer remains full-width');
    console.log('WEB original summary browser geometry PASS (synthetic model, no WEB-DEV HTTP)');
  } finally {
    await browser.close();
  }
})().catch(error=>{console.error(error);process.exit(1);});
