'use strict';
// Actual common page JS + UC076 entry JS in Chromium, all HTTP responses synthetic.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const own = path.join(__dirname, '..');
const common = process.env.UC076_COMMON_ROOT || own;
const A = '11111111-1111-4111-8111-111111111111', B = '22222222-2222-4222-8222-222222222222';
const markup = '<main id="invoice-treatment-review" data-uc076-entry-csrf="'+'a'.repeat(64)+'">'+
    '<form id="treatment-search"><input id="treatment-uuid" name="uuid_factura"><button type="submit">Consulta</button></form>'+
    '<p id="treatment-status"></p><section id="treatment-result"></section></main>';
function view(uuid) { return {ok: true, invoice: {uuid, number: uuid===A?'A/1':'A/2', billing: {name: 'Synthetic'}, total: '120.00', state: 'ISSUED'},
    lines: [], fiscal_record: {availability: 'ROW_EXPOSED', state: 'REJECTED'}, decision: null, capabilities: {request_proposal: false}}; }
(async () => {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless: true,
        args: ['--no-sandbox', '--disable-background-networking']});
    let count=0; const pass=label=>{count++; console.log('[PASS] '+label);};
    try {
        const page = await browser.newPage(); const selections=[], navigations=[]; let held=null, release=null;
        await page.route('**/*', async route => {
            const req=route.request(), url=new URL(req.url());
            if (url.pathname==='/') return route.fulfill({contentType:'text/html',body:markup});
            if (url.pathname==='/ajax/alumnes/sifTractamentFactura.php') return route.fulfill({json:view(req.postDataJSON().uuid_factura)});
            if (url.pathname==='/ajax/alumnes/sifTractamentFacturaAccio.php') return route.fulfill({json:{ok:true,state:'NONE',csrf:'c'.repeat(64),view_token:'d'.repeat(64),can_execute:false}});
            if (url.pathname==='/ajax/alumnes/uc076-invoice-selection.php') {
                const data=req.postDataJSON();selections.push({method:req.method(),headers:req.headers(),data});
                if (held) await new Promise(resolve=>{release=resolve;});
                try { return await route.fulfill({json:{ok:true,uuid_factura:data.uuid_factura,selection_id:'b'.repeat(32)}}); }
                catch (error) { return; } // Aborted stale request is deliberately ignored.
            }
            if (url.pathname==='/uc076-registre-subsanacio.php') {
                navigations.push({url:req.url(),method:req.method(),body:Object.fromEntries(new URLSearchParams(req.postData()))});
                return route.fulfill({contentType:'text/html',body:'<h1>UC076 selected context</h1>'});
            }
            return route.abort();
        });
        await page.goto('http://uc076.synthetic.test/');
        for (const file of ['invoice-treatment-workflow.js','invoice-treatment-review.js']) await page.addScriptTag({content:fs.readFileSync(path.join(common,'public','js',file),'utf8')});
        await page.addScriptTag({content:fs.readFileSync(path.join(own,'public/js/uc076-invoice-selection.js'),'utf8')});
        await page.fill('#treatment-uuid',A);await page.click('#treatment-search button[type=submit]');
        await page.waitForSelector('#treatment-subsanation-open');
        assert.equal(selections.length,0);pass('authorized invoice view mounts real UC076 entry without automatic request');
        await page.fill('#treatment-facts','Unsaved facts must not enter a navigation request');
        page.once('dialog',d=>d.dismiss());await page.click('#treatment-subsanation-open');
        assert.equal(selections.length,0);pass('declining draft discard prevents selection and navigation');
        held=true;page.once('dialog',d=>d.accept());await page.click('#treatment-subsanation-open');
        await page.waitForFunction(()=>document.querySelector('#treatment-subsanation-open').disabled);
        for(let i=0;!release&&i<50;i++)await page.waitForTimeout(10);
        assert(release,'selection request must be in flight for the stale-response check');
        await page.fill('#treatment-uuid',B);page.once('dialog',d=>d.accept());await page.click('#treatment-search button[type=submit]');
        await page.waitForFunction(uuid=>{const link=document.querySelector('#treatment-query-link');return link&&link.getAttribute('href').includes(uuid);},B);
        assert.equal(navigations.length,0);held=false;if(release)release();
        await page.waitForTimeout(30);assert.equal(navigations.length,0);pass('actual read-controller disposal prevents stale navigation after changing invoice');
        await page.fill('#treatment-facts','Private temporary facts remain in the page');
        let dialogs=0;page.on('dialog',d=>{dialogs++;d.accept();});
        await Promise.all([page.waitForURL('http://uc076.synthetic.test/uc076-registre-subsanacio.php'),page.click('#treatment-subsanation-open')]);
        assert.equal(dialogs,1);pass('handoff confirms dirty text once and clears native unload warning before submission');
        assert.deepEqual(selections.at(-1).data,{uuid_factura:B});assert.equal(selections.at(-1).headers['x-csrf-token'],'a'.repeat(64));
        pass('real browser sends fixed same-origin JSON identity and purpose CSRF only');
        assert.equal(navigations.length,1);assert.equal(navigations[0].method,'POST');
        assert.deepEqual(navigations[0].body,{selection_id:'b'.repeat(32),entry_csrf:'a'.repeat(64)});
        assert.equal(navigations[0].url,'http://uc076.synthetic.test/uc076-registre-subsanacio.php');
        assert(!JSON.stringify(navigations).includes(B));assert(!JSON.stringify(navigations).includes('Private temporary'));
        pass('actual navigation is POST to clean URL carrying opaque session context, without invoice or facts');
        console.log(`UC076 common entry Chromium: ${count} PASS / 0 FAIL; real browser, synthetic HTTP only`);
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
