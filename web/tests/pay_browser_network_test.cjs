const {sourcePath} = require('./support/source-tree.cjs');
// Offline browser fixture: real PHP template, canonical JS/vendors, synthetic AJAX.
// npm install --no-save playwright && npx playwright install chromium
// Or use an installed browser: PAY_CHROMIUM_PATH=/usr/bin/chromium PHP_BINARY=php node web/tests/pay_browser_network_test.cjs
// PHP_BINARY=php node web/tests/pay_browser_network_test.cjs
// This is not a hosting, bank, DB, mobile or full checkout qualification.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname,'../..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(),'pay-browser-'));
const q = s => "'" + s.replace(/\\/g,'/').replace(/'/g,"\\'") + "'";
fs.mkdirSync(path.join(temp,'inc'));
for(const file of ['pagina_pagament_grup_automatic.php','inc/PrismaPayUrls.php'])
    fs.copyFileSync(sourcePath(path.join(root,'web',file)),path.join(temp,file));
fs.writeFileSync(path.join(temp,'inc/buscarMetaTags.php'),'<?php // synthetic metadata');
const php = process.env.PHP_BINARY || 'php';
const html = execFileSync(php,['-r',"putenv('SIF_ENV=development'); chdir("+q(temp)+"); require 'pagina_pagament_grup_automatic.php';"],{encoding:'utf8'});
const csp = execFileSync(php,['-r','require '+q(root+'/sif/src/Http/PayBrowserPrivacy.php')+"; echo Prisma\\Sif\\Http\\PayBrowserPrivacy::policy('development');"],{encoding:'utf8'});
const view = '0123456789abcdef';
const cookieName = 'pay_access_' + crypto.createHash('sha256').update('mostrar_pagina_pagament_grup_automatic.php').digest('hex').slice(0,16) + '_' + view;
let browser;
(async () => {
    const installed = process.env.PAY_CHROMIUM_PATH
        || ['/usr/bin/chromium', '/usr/bin/google-chrome', '/usr/bin/chromium-browser']
            .find(candidate => fs.existsSync(candidate));
    if (installed && !fs.existsSync(installed)) throw new Error('PAY_CHROMIUM_PATH does not exist: ' + installed);
    browser = await chromium.launch(installed
        ? {headless: true, executablePath: installed}
        : {headless: true});
    for(const consent of [false,true]) {
        const context = await browser.newContext();
        if(consent) await context.addInitScript(() => localStorage.setItem('acceptCookies','true'));
        await context.addCookies([{name:cookieName,value:'SYNTHETIC_BEARER',url:'https://pay-dev.prisma.cat/ajax/mostrar_pagina_pagament_grup_automatic.php',httpOnly:true,secure:true,sameSite:'Strict'}]);
        const external=[],sensitiveAjax=[];
        await context.route('**/*',async route => {
            const request = route.request(); const url = new URL(request.url());
            if(!['pay-dev.prisma.cat','web-dev.prisma.cat'].includes(url.hostname)) {
                external.push(url.hostname); await route.abort(); return;
            }
            if(url.pathname === '/pagaments/') {
                // Canary tags demonstrate browser CSP enforcement, not just a string assertion.
                const canary = '<script src="https://www.googletagmanager.com/gtag/js?id=SYNTHETIC"></script>'
                    + '<img src="https://external.invalid/pixel?token=SYNTHETIC">'
                    + '<script>fetch("https://external.invalid/collect?token=SYNTHETIC").catch(function(){});</script>';
                await route.fulfill({contentType:'text/html',body:html.replace('</body>',canary+'</body>'),headers:{'Content-Security-Policy':csp,'Referrer-Policy':'no-referrer','Cache-Control':'private, no-store'}});return;
            }
            if(url.pathname.startsWith('/js1619773569/')) {
                const file=path.basename(url.pathname),local=sourcePath(path.join(root,'web/js1619773569',file));
                await route.fulfill({contentType:'application/javascript',body:fs.existsSync(local)?fs.readFileSync(local,'utf8'):''});return;
            }
            if(url.pathname === '/ajax/mostrar_pagina_pagament_grup_automatic.php') {
                assert.equal(url.searchParams.get('view'),view);
                assert.equal(url.searchParams.has('keyEncr'),false);
                assert.doesNotMatch(request.url(),/SYNTHETIC_BEARER/);
                sensitiveAjax.push(url.pathname);
                await route.fulfill({contentType:'text/html',body:'<i class="fa-solid fa-check"></i><div id="privacy-modal" class="modal"><div class="modal-dialog"><div class="modal-content">Synthetic</div></div></div>'});return;
            }
            await route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/html',body:''});
        });
        const page = await context.newPage();
        await page.goto('https://pay-dev.prisma.cat/pagaments/?view='+view+'&email=SYNTHETIC',{waitUntil:'networkidle'});
        assert.equal(new URL(page.url()).search,'?view='+view);
        assert.equal(external.length,0,'CSP must prevent external requests from reaching the network');
        assert.ok(sensitiveAjax.length>0,'real checkout bundle must request cookie-backed AJAX');
        assert.equal(await page.evaluate(() => document.cookie.includes('SYNTHETIC_BEARER')),false);
        assert.equal(await page.evaluate(() => typeof window.gtag),'undefined');
        await page.waitForSelector('svg[data-icon="check"]');
        await page.evaluate(() => window.jQuery('#privacy-modal').modal('show'));
        await page.waitForSelector('#privacy-modal.show');
        await context.close();
    }
    console.log('PASS: Chromium offline fixture, CSP blocks canary script/image/fetch, no analytics with either consent state, HttpOnly token, clean selector, local SVG+JS and Bootstrap modal');
})().catch(e=>{console.error(e.message);process.exitCode=1;}).finally(async()=>{
    if(browser) await browser.close();fs.rmSync(temp,{recursive:true,force:true});
});
