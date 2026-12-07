'use strict';

// Actual UC074/UC005/UC076 consumers together in Chromium. Every HTTP response
// is synthetic; no PHP, database, operational flag or fiscal write is used.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const A = '11111111-1111-4111-8111-111111111111';
const B = '22222222-2222-4222-8222-222222222222';
const C = '33333333-3333-4333-8333-333333333333';
const TOKEN = 'b'.repeat(64), HASH = 'a'.repeat(64);
const markup = '<meta name="uc074-workflow-enabled" content="1">' +
    '<meta name="uc074-workflow-csrf" content="' + TOKEN + '">' +
    '<meta name="uc074-workflow-endpoint" content="/ajax/alumnes/sifCasFiscal.php">' +
    '<main id="invoice-treatment-review" data-uc076-entry-csrf="' + TOKEN + '">' +
    '<form id="treatment-search"><input id="treatment-uuid"><button type="submit">Consulta</button></form>' +
    '<p id="treatment-status"></p><section id="treatment-result"></section></main>';

(async () => {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium',
        headless: true, args: ['--no-sandbox']});
    const calls = []; let count = 0, caseState = 'PROPOSED', rectificationState = 'NONE';
    const pass = label => { count++; console.log('PASS ' + label); };
    const proposal = () => ({ok: true, case_uuid: C, uuid_factura: A, state: caseState,
        policy_version: 'synthetic-policy', proposal_fingerprint: HASH,
        proposal: {decision: 'ANULACIO', target_uc: 'UC-075', available: true,
            justification: 'Registre improcedent revisat al servei fiscal.', display: {invoice_number: 'A/1'}},
        capabilities: {confirm: caseState === 'PROPOSED'}, result: caseState === 'COMPLETED'
            ? {executor_uc: 'UC-075', status: 'FISCAL_COMMITTED', uuid_factura: A} : null});
    try {
        const page = await browser.newPage();
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (url.pathname === '/') return route.fulfill({contentType: 'text/html', body: markup});
            const input = req.postDataJSON(); calls.push({path: url.pathname, input});
            if (url.pathname === '/ajax/alumnes/sifTractamentFactura.php') {
                return route.fulfill({json: {ok: true, invoice: {uuid: input.uuid_factura, number: 'A/1',
                    total: '100.00', currency: 'EUR', billing: {name: 'Synthetic original'}}, lines: [], decision: null}});
            }
            if (url.pathname === '/ajax/alumnes/sifCasFiscal.php') {
                if (input.action === 'confirm_case') { caseState = 'COMPLETED'; return route.abort(); }
                return route.fulfill({json: proposal()});
            }
            if (url.pathname === '/ajax/alumnes/sifTractamentFacturaAccio.php') {
                if (input.action === 'load_approved') rectificationState = 'APPROVED';
                if (input.action === 'preview') rectificationState = 'PREVIEWED';
                if (input.action === 'confirm') { rectificationState = 'COMMITTED'; return route.abort(); }
                return route.fulfill({json: {ok: true, state: rectificationState, csrf: TOKEN, view_token: HASH,
                    can_execute: true, classification: {decision: 'RECTIFICATION'},
                    execution: rectificationState === 'COMMITTED' ? {num_visible: 'R/1'} : null}});
            }
            return route.fulfill({status: 409, json: {ok: false}});
        });
        await page.goto('https://uc075-composition.synthetic/');
        await page.evaluate(() => { window.confirm = () => true; });
        for (const file of ['invoice-treatment-workflow.js', 'invoice-treatment-review.js',
            'invoice-fiscal-case.js', 'uc076-invoice-selection.js']) {
            await page.addScriptTag({content: fs.readFileSync(path.join(__dirname, '../js', file), 'utf8')});
        }
        async function lookup() {
            await page.fill('#treatment-uuid', A);
            await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
            await page.waitForFunction(() => document.querySelector('#treatment-workflow-load_approved')?.disabled === false
                && document.querySelector('#uc074-cause'));
        }
        const views = () => calls.filter(call => call.path.endsWith('/sifTractamentFactura.php')).length;
        const selections = () => calls.filter(call => call.path.endsWith('/uc076-invoice-selection.php')).length;
        const unloadBlocked = () => page.evaluate(() => {
            const event = new Event('beforeunload', {cancelable: true}); window.dispatchEvent(event); return event.defaultPrevented;
        });
        async function assertNavigationBlocked() {
            const before = views();
            await page.click('#treatment-clear');
            assert.equal(await page.locator('#treatment-query-link').count(), 1);
            await page.fill('#treatment-uuid', B);
            await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
            await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
            assert.equal(views(), before);
            await page.click('#treatment-subsanation-open');
            assert.equal(selections(), 0);
            assert.equal(await unloadBlocked(), true);
        }

        await lookup();
        assert.equal(await page.locator('.treatment-draft #uc074-cause').count(), 1);
        assert.equal(await page.locator('.treatment-draft #treatment-billing-name').count(), 0);
        assert.equal(await page.locator('.treatment-rectification #treatment-billing-name').count(), 1);
        assert.equal(await page.locator('#treatment-workflow-facts').count(), 1);
        pass('common UC074 case and specialized UC005 recovery retain independent fields and both mount with the UC076 entry');

        await page.selectOption('#uc074-cause', 'REGISTRATION_CANCELLATION');
        await page.fill('#treatment-facts', 'Fets de revisió autoritzats de la factura.');
        await page.fill('#uc074-legal-basis', 'Justificació documental de l’anul·lació.');
        await page.fill('#treatment-billing-name', 'Local UC005 draft retained');
        await page.click('#treatment-request-proposal');
        await page.waitForFunction(() => document.querySelector('#uc074-case-summary').textContent.includes('UC-075'));
        assert.equal(await unloadBlocked(), true);
        assert.equal(await page.locator('#treatment-billing-name').inputValue(), 'Local UC005 draft retained');
        pass('saving the common case does not clear the independent UC005 unsaved-draft warning');

        await page.check('#uc074-confirm-reviewed');
        await page.click('#treatment-confirm-classification');
        await page.waitForFunction(() => document.querySelector('#uc074-case-status').dataset.state === 'error');
        await assertNavigationBlocked();
        pass('lost UC075 confirmation blocks clear, invoice change, UC076 handoff and native exit until the same case is recovered');
        await page.click('#uc074-case-recover');
        await page.waitForFunction(() => document.querySelector('#uc074-case-summary').textContent.includes('Tractament completat'));
        assert.equal(calls.filter(call => call.input.action === 'confirm_case').length, 1);
        await page.click('#treatment-clear');
        assert.equal(await page.locator('#treatment-query-link').count(), 0);
        pass('status-only recovery releases the case guard without a second fiscal confirmation');

        await lookup();
        await page.click('#treatment-workflow-load_approved');
        await page.waitForFunction(() => !document.querySelector('#treatment-workflow-preview').disabled);
        await page.click('#treatment-workflow-preview');
        await page.waitForFunction(() => !document.querySelector('#treatment-workflow-confirm').disabled);
        await page.click('#treatment-workflow-confirm');
        await page.waitForFunction(() => !document.querySelector('#treatment-workflow-status').disabled
            && document.querySelector('.treatment-rectification').textContent.includes('No es reenvia'));
        await assertNavigationBlocked();
        pass('UC005 uncertainty remains protected beside the common UC074 consumer');
        await page.click('#treatment-workflow-status');
        await page.waitForFunction(() => document.querySelector('.treatment-proposal-summary').textContent.includes('R/1'));
        assert.equal(calls.filter(call => call.input.action === 'confirm').length, 1);
        await page.click('#treatment-clear');
        assert.equal(await page.locator('#treatment-query-link').count(), 0);
        pass('the specialized consumer recovers its own result without replay and permits a later explicit clear');
        console.log(`${count} PASS / 0 FAIL; actual Chromium, synthetic HTTP, no fiscal environment`);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
