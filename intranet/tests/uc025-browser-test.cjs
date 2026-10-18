// Exact renderer + JS, fixture actor/CSRF. All browser requests intercepted.
// Does NOT validate PHP sessions, real ACLs, SIF transport, or hosting.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');

(async () => {
    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc025-ui-'));
    let browser;
    let passed = 0;
    const check = (value, message) => {assert.ok(value, message); console.log('[PASS]', message); ++passed;};
    try {
        fs.copyFileSync(path.join(root, 'PaymentReconciliationPage.php'), path.join(temp, 'PaymentReconciliationPage.php'));
        fs.writeFileSync(path.join(temp, 'PaymentReconciliationContext.php'),
            "<?php final class PaymentReconciliationContext {const TPV_ROUTE='/alumnes/pagaments/'; const IDPAG_ROUTE='/facturacio/comprovar-idpags/'; public static function actor(...$args){return ['fixture',['FINANCE']];} public static function csrf(){return 'fixture-csrf';} public static function reviewId(string $actor){return '00000000-0000-0000-0000-000000000001';}}");
        const html = mode => execFileSync('php', ['-r',
            "$_SERVER['REQUEST_METHOD']='GET'; require " + JSON.stringify(path.join(temp, 'PaymentReconciliationPage.php')) + "; PaymentReconciliationPage::render('" + mode + "');"], {encoding:'utf8'});
        browser = await chromium.launch({headless:true});
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        let mode = 'tpv', fail = false, calls = 0;
        let result = {ok:true, uuid_run:'test-run', idempotency_reused:false, ignored_rows:[],
            items:[{SOURCE_REFERENCE:'<img src=x onerror=alert(1)>', RESULT:'CONFLICT', DIFFERENCE_CODE:'TEST',
                difference:{source_line:2,movement_type:'CHARGE',amount:'23.40'}}]};
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname.endsWith('.js')) return route.fulfill({contentType:'text/javascript', body:fs.readFileSync(path.join(root,'js/payment-reconciliation.js'),'utf8')});
            if (url.pathname.endsWith('.css')) return route.fulfill({contentType:'text/css', body:fs.readFileSync(path.join(root,'css/payment-reconciliation.css'),'utf8')});
            if (url.pathname.startsWith('/ajax/')) {
                ++calls;
                return route.fulfill({status:fail?503:200, contentType:'application/json',
                    body:JSON.stringify(fail?{ok:false,error:'Synthetic source outage'}:result)});
            }
            return route.fulfill({contentType:'text/html',body:html(mode)});
        });
        await page.goto('https://intranet-dev.prisma.cat/fixture');
        await page.locator('input[type=file]').setInputFiles({name:'test.csv',mimeType:'text/csv',buffer:Buffer.from('synthetic')});
        const review = await page.locator('[name=review_id]').inputValue();
        await page.locator('button[type=submit]').click();
        await page.waitForFunction(() => document.querySelector('#request-status').textContent==='Consulta completada.');
        check(await page.locator('#results td').filter({hasText:'<img src=x onerror=alert(1)>'}).count()===1
            && await page.locator('#results img').count()===0, 'TPV results escape source text');
        fail = true;
        await page.locator('button[type=submit]').click();
        await page.waitForFunction(() => document.querySelector('#request-status').textContent==='Synthetic source outage');
        check(await page.locator('#results').textContent()==='', 'failed request clears stale results');
        check(await page.locator('[name=review_id]').inputValue()===review, 'network failure preserves review identity');
        await page.locator('#new-review').click();
        check(await page.locator('[name=review_id]').inputValue()!==review, 'new review explicitly changes identity');
        mode = 'idpag'; fail = false;
        result = {ok:true, diagnostic_only:true, candidates:[{IDPAG:15,ENROLLMENT_COUNT:2}], next_after_idpag:15};
        await page.goto('https://intranet-dev.prisma.cat/fixture');
        await page.locator('#search-candidates').click();
        await page.waitForFunction(() => document.querySelector('#request-status').textContent==='Consulta completada.');
        check(await page.locator('#next-candidates').isVisible(), 'candidate paging remains available');
        fail = true;
        await page.locator('#next-candidates').click();
        await page.waitForFunction(() => document.querySelector('#request-status').textContent==='Synthetic source outage');
        check(await page.locator('#next-candidates').isHidden(), 'failed IDPAG page hides obsolete cursor');
        fail = false;
        result = {ok:true, diagnostic_only:true, candidates:[{IDPAG:15,ENROLLMENT_COUNT:2}], next_after_idpag:15};
        await page.locator('#search-candidates').click();
        await page.waitForFunction(() => document.querySelector('#next-candidates').hidden===false);
        result = {ok:true, diagnostic_only:true, candidates:[],next_after_idpag:null};
        await page.locator('#next-candidates').click();
        await page.waitForFunction(() => document.querySelector('#next-candidates').hidden);
        check(await page.locator('#results').innerText().then(t => t.includes('No hi ha més resultats.')), 'last candidate page is explicit');
        result = {ok:true, diagnostic_only:true, candidates:[{IDPAG:15,ENROLLMENT_COUNT:2}], next_after_idpag:15};
        await page.locator('#search-candidates').click();
        await page.waitForFunction(() => document.querySelector('#next-candidates').hidden===false);
        result = {ok:true, diagnostic_only:true,idpag:15,classification:'REVIEW_REQUIRED',findings:['MULTIPLE_ENROLLMENTS_FOR_IDPAG'],
            truncated_sources:[],snapshot:{enrollments:[{ID:1,TIPUS_INSC:'P',ANY:2026,MES:'10',CURS:'Curs <script>',ACADEMIC_STATUS:'1'}],
                intents:[{UUID_INTENT:'intent-15',DS_ORDER:'00015',SOURCE_TYPE:'GRUP',EXPECTED_AMOUNT:'25.50',CURRENCY:'EUR',STATUS:'PENDING'}],
                jobs:[{UUID_JOB:'job-15',UUID_INTENT:'intent-15',DS_ORDER:'00015',STATUS:'RETRY',ATTEMPTS:2}],
                payments:[],allocations:[],notifications:[],signed_evidence:[],relations:[],receipt_claims:[]}};
        await page.locator('[name=idpag]').fill('15');
        await page.locator('button[type=submit]').click();
        await page.waitForFunction(() => document.querySelector('#results h2')?.textContent==='IDPAG 15');
        check(await page.locator('#results').innerText().then(t => t.includes('Diverses inscripcions comparteixen aquest IDPAG.')),
            'shared IDPAG displays review evidence');
        check(await page.locator('#results script').count()===0, 'IDPAG course text cannot inject HTML');
        check(await page.locator('#results').innerText().then(t => t.includes('intent-15') && t.includes('job-15')),
            'IDPAG pending Redsys intent and queue job are visible without bank payload');
        check(await page.locator('#next-candidates').isHidden(), 'single-IDPAG inspection clears candidate cursor');
        check(calls===8 && errors.length===0, 'eight UI requests, no JavaScript errors');
        if (process.env.UC025_TEST_SCREENSHOT) await page.screenshot({path:process.env.UC025_TEST_SCREENSHOT,fullPage:true});
        console.log('UC025 browser fixture: '+passed+' PASS / 0 FAIL');
    } finally {
        if (browser) await browser.close();
        fs.rmSync(temp,{recursive:true,force:true});
    }
})().catch(error => {
    if (String(error.message).includes("Executable doesn't exist")) {
        console.error('[NO EXECUTAT] UC025 browser fixture: Chromium is not installed');
        process.exitCode = 2;
    } else {
        console.error(error); process.exitCode = 1;
    }
});
