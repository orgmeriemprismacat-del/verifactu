'use strict';

// Optional local browser fixture. This is not a real-session or hosting E2E.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.UC001_HISTORY_TEST_BASE_URL || '';
if (!/^http:\/\/127\.0\.0\.1:[0-9]+$/.test(base)) throw new Error('Local fixture URL required');
let playwright;
try { playwright = require('playwright'); }
catch (error) {
    if (!process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES) throw error;
    playwright = require(path.join(process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES, 'playwright'));
}

(async () => {
    const browser = await playwright.chromium.launch({headless: true,
        ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH
            ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH} : {})});
    let passed = 0;
    const check = name => { ++passed; console.log('PASS browser', name); };
    try {
        const context = await browser.newContext({extraHTTPHeaders: {'X-Fake-Role': 'FULL'}, acceptDownloads: true});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const response = await page.goto(base + '/factures-historiques.php');
        assert.equal(response.status(), 200);
        await page.getByRole('heading', {name: 'Documents de factures històriques'}).waitFor();
        check('authenticated page and self-hosted assets load');
        const input = page.getByLabel('Número complet de factura');
        const search = page.getByRole('button', {name: 'Cerca el document'});
        const pdf = page.getByRole('button', {name: 'Descarrega el PDF', exact: true});
        await input.fill('A2024/000123');
        await search.click();
        await pdf.waitFor();
        assert.match(await page.locator('#historical-status').innerText(), /A2024\/000123/);
        check('search exposes the existing PDF');
        if (process.env.UC001_HISTORY_TEST_SCREENSHOT) {
            await page.screenshot({path: process.env.UC001_HISTORY_TEST_SCREENSHOT, fullPage: true});
        }
        let downloadCalls = 0;
        page.on('request', request => {
            if (request.url().endsWith('/sifDocumentsHistorics.php') && request.postDataJSON()?.action === 'download') ++downloadCalls;
        });
        const pending = page.waitForEvent('download');
        await pdf.dispatchEvent('click');
        await pdf.dispatchEvent('click');
        const downloaded = await pending;
        assert.equal(downloaded.suggestedFilename(), 'factura-historica-17.pdf');
        assert.equal((await fs.readFile(await downloaded.path())).toString(), '%PDF-1.4\nsynthetic fixture only\n%%EOF\n');
        assert.equal(downloadCalls, 1);
        check('exact PDF bytes and one request on repeated clicks');
        await input.fill('A2024/000404');
        assert.equal(await pdf.count(), 0);
        check('editing the number removes stale download controls');
        await search.click();
        await page.locator('#historical-status').filter({hasText: 'No s’ha trobat'}).waitFor();
        assert.equal(await pdf.count(), 0);
        check('missing history is recoverable and has no download');
        await input.fill('A2024/000123');
        await search.click();
        await pdf.waitFor();
        check('a new search recovers after the error');
        await context.setExtraHTTPHeaders({'X-Fake-Role': 'MINIMAL'});
        await pdf.click();
        await page.locator('#historical-status').filter({hasText: 'No tens permís'}).waitFor();
        check('role change is rechecked at download time');
        await context.setExtraHTTPHeaders({'X-Fake-Role': 'FULL'});
        const retry = page.waitForEvent('download');
        await pdf.click();
        await retry;
        check('authorized retry uses the existing PDF');
        await page.setViewportSize({width: 390, height: 844});
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth), false);
        check('mobile viewport has no horizontal overflow');
        assert.deepEqual(errors, []);
        check('no uncaught JavaScript errors');
        await context.close();
    } finally {
        await browser.close();
    }
    console.log(`Historical documents browser: ${passed} PASS / 0 FAIL; simulated identity and SIF only`);
})().catch(error => { console.error(error); process.exitCode = 1; });
