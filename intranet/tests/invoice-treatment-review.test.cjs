'use strict';

// Real Chromium DOM; all HTTP routes are synthetic. No PHP/DB/fiscal calls.
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {chromium} = require('playwright');
const ui = require('../js/invoice-treatment-review.js');
const source = fs.readFileSync(path.join(__dirname, '../js/invoice-treatment-review.js'), 'utf8');
const A = '11111111-1111-4111-8111-111111111111';
const B = '22222222-2222-4222-8222-222222222222';
const markup = '<main class="invoice-treatment-review"><form id="treatment-search" action="/ajax/alumnes/sifTractamentFactura.php">' +
    '<label for="treatment-uuid">UUID</label><input id="treatment-uuid" name="uuid_factura"><button type="submit">Consulta</button></form>' +
    '<p id="treatment-status" role="status"></p><section id="treatment-result"></section></main>';
function view(uuid, extra = {}) {
    return {
        ok: true,
        invoice: {uuid, number: uuid === A ? 'A/1' : 'A/2', issued_at: '2026-10-24', state: 'ISSUED', type: 'F1',
            billing: {name: '<img src=x onerror="window.xss=1">', nif: 'SYNTHETIC'}, total: '100.00', currency: 'EUR'},
        lines: [{description: '<script>window.xss=2</script>', total: '100.00'}],
        fiscal_record: {state: 'PENDING'}, decision: null,
        capabilities: {request_proposal: false, confirm_classification: false},
        review_state: 'CLASSIFICATION_NOT_AVAILABLE', ...extra
    };
}

(async () => {
    let browser;
    let passed = 0;
    function pass(label) { passed++; process.stdout.write('PASS ' + label + '\n'); }
    try {
        assert.equal(ui.normalizeUuid('  ' + A.toUpperCase() + '  '), A);
        assert.equal(ui.normalizeUuid({uuid: A}), null);
        assert.equal(ui.normalizeUuid('not-a-uuid'), null);
        assert.equal(ui.normalizeUuid('00000000-0000-0000-0000-000000000000'), null);
        assert.equal(ui.normalizeUuid('11111111-1111-6111-8111-111111111111'), null);
        assert.equal(ui.normalizeUuid('11111111-1111-4111-7111-111111111111'), null);
        pass('identifier validation rejects malformed, nil, unsupported version/variant and non-scalar values');

        browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
        const context = await browser.newContext({serviceWorkers: 'block'});
        const page = await context.newPage();
        const requests = [];
        let handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(route.request().postDataJSON().uuid_factura))});
        await page.route('**/*', async route => {
            const request = route.request();
            if (request.url() === 'http://treatment.test/') {
                await route.fulfill({status: 200, contentType: 'text/html', body: markup});
            } else if (request.url() === 'http://treatment.test/ajax/alumnes/sifTractamentFactura.php') {
                requests.push({method: request.method(), body: request.postDataJSON(), url: request.url(), headers: request.headers()});
                await handler(route);
            } else await route.abort();
        });
        await page.goto('http://treatment.test/');
        await page.addScriptTag({content: source});
        async function lookup(uuid) {
            await page.locator('#treatment-uuid').fill(uuid);
            await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
        }
        async function ready(uuid = A) {
            await page.waitForFunction(value => document.querySelector('#treatment-status').dataset.state === 'ready' &&
                document.querySelector('#treatment-result').textContent.includes(value), uuid);
        }
        await lookup('incorrect');
        await lookup('00000000-0000-0000-0000-000000000000');
        await lookup('11111111-1111-6111-8111-111111111111');
        await lookup('11111111-1111-4111-7111-111111111111');
        assert.equal(requests.length, 0);
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        pass('invalid lookup sends no HTTP and shows no stale detail');

        await lookup(A);
        await ready();
        assert.deepEqual(requests[0].body, {uuid_factura: A});
        assert.equal(requests[0].method, 'POST');
        assert.equal(requests[0].headers['x-requested-with'], 'XMLHttpRequest');
        assert.equal(await page.evaluate(() => window.xss), undefined);
        assert.equal(await page.locator('#treatment-result img, #treatment-result script').count(), 0);
        assert.ok((await page.locator('#treatment-result').textContent()).includes('<img src=x'));
        pass('fixed POST lookup sends only UUID with required AJAX header and renders hostile values as text');
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.ok((await page.locator('#treatment-result').textContent()).includes('no és el saldo retornable'));
        assert.equal(await page.locator('#treatment-query-link').getAttribute('href'), '/alumnes/factura/#/uuid/' + A);
        pass('proposal and confirmation stay blocked; economics separate and query link bound to invoice');

        await page.locator('#treatment-operation').fill('LOCAL-OPERATION-ONLY');
        await page.locator('#treatment-facts').fill('LOCAL-FACTS-ONLY');
        assert.equal(requests.length, 1);
        assert.deepEqual(await page.evaluate(() => [localStorage.length, sessionStorage.length]), [0, 0]);
        assert.equal(page.url(), 'http://treatment.test/');
        pass('facts remain transient without network, storage, or URL changes');
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator('#treatment-clear').click();
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'LOCAL-FACTS-ONLY');
        assert.equal(requests.length, 1);
        pass('declining clear preserves the unsent draft and invoice');

        page.once('dialog', dialog => dialog.dismiss());
        await lookup(B);
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'LOCAL-FACTS-ONLY');
        assert.equal(requests.length, 1);
        pass('declining new lookup preserves draft and sends no new request');

        page.once('dialog', dialog => dialog.accept());
        await lookup(B);
        await ready(B);
        assert.equal(await page.locator('#treatment-facts').inputValue(), '');
        assert.equal(await page.locator('#treatment-operation').inputValue(), '');
        assert.deepEqual(requests[1].body, {uuid_factura: B});
        assert.ok(!JSON.stringify(requests).includes('LOCAL-'));
        pass('accepted invoice change discards facts instead of submitting them');

        await page.locator('#treatment-facts').fill('cancel me');
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator('#treatment-discard').click();
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'cancel me');
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#treatment-discard').click();
        assert.equal(await page.locator('#treatment-facts').inputValue(), '');
        assert.ok((await page.locator('#treatment-result').textContent()).includes(B));
        pass('draft cancellation confirms discard without altering invoice or requesting mutation');

        handler = async route => route.fulfill({status: 403, contentType: 'application/json', body: JSON.stringify({error: 'PRIVATE DATABASE DETAILS'})});
        await lookup(A);
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(await page.locator('#treatment-status').textContent(), ui.errorMessage(403));
        assert.ok(!(await page.locator('body').textContent()).includes('PRIVATE DATABASE'));
        pass('authorization failure clears previous invoice and does not echo backend details');

        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(B))});
        await lookup(A);
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        pass('wrong-invoice server response is rejected before display');

        const decision = {event_uuid: A, policy_version: 'historical-policy', decision: 'RECTIFICATION', reason_code: '<b>CAUSE</b>',
            invoice_type: 'R1', mode: 'DIFERENCIES', occurred_at: '2026-10-23', executed: true, execution: {uuid_invoice: B, result: 'SUCCESS'}};
        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(A, {decision,
            capabilities: {request_proposal: true, confirm_classification: true}}))});
        await lookup(A);
        await ready();
        assert.ok((await page.locator('.treatment-history').textContent()).includes('no és una proposta nova'));
        assert.ok((await page.locator('.treatment-history').textContent()).includes('historical-policy'));
        assert.equal(await page.locator('.treatment-history b').count(), 0);
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        pass('recorded execution displayed only as history; capability booleans cannot enable fiscal actions');

        await page.locator('#treatment-facts').fill('discard on clear');
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#treatment-clear').click();
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(await page.locator('#treatment-uuid').inputValue(), '');
        pass('accepted clear removes invoice and draft');

        for (const missing of [null, '', undefined]) {
            const unknown = view(A);
            unknown.invoice.total = missing;
            handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(unknown)});
            await lookup(A);
            await ready();
            assert.equal(await page.locator('dt').filter({hasText: 'Import facturat'}).locator('xpath=following-sibling::dd[1]').textContent(), 'No informat');
        }
        const zero = view(A);
        zero.invoice.total = 0;
        zero.invoice.currency = '';
        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(zero)});
        await lookup(A);
        await ready();
        assert.equal(await page.locator('dt').filter({hasText: 'Import facturat'}).locator('xpath=following-sibling::dd[1]').textContent(), '0');
        pass('unknown total is explicitly unavailable; zero total remains visible without phantom currency');

        // Replace fetch only in this test page with controllable promises that deliberately
        // ignore AbortSignal. Generation checks must still prevent stale disclosure.
        await page.goto('http://treatment.test/');
        await page.evaluate(() => {
            window.pendingResponses = [];
            window.fetch = (url, options) => new Promise(resolve => window.pendingResponses.push({url, options, resolve}));
        });
        await page.addScriptTag({content: source});
        await lookup(A);
        await lookup(B);
        await page.evaluate(data => window.pendingResponses[1].resolve({ok: true, json: () => Promise.resolve(data)}), view(B));
        await ready(B);
        await page.evaluate(data => window.pendingResponses[0].resolve({ok: true, json: () => Promise.resolve(data)}), view(A));
        await page.waitForTimeout(25);
        assert.ok((await page.locator('#treatment-result').textContent()).includes(B));
        assert.ok(!(await page.locator('#treatment-result').textContent()).includes(A));
        assert.equal(await page.evaluate(() => window.pendingResponses[0].options.signal.aborted), true);
        pass('new lookup aborts old request and ignores a late old success even if transport ignores abort');
        await lookup(A);
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        await page.locator('#treatment-clear').click();
        await page.evaluate(data => window.pendingResponses[2].resolve({ok: true, json: () => Promise.resolve(data)}), view(A));
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(await page.locator('#treatment-status').getAttribute('data-state'), 'idle');
        pass('clear immediately removes previous data and late completion cannot restore it');
        await context.close();
        process.stdout.write(passed + ' PASS / 0 FAIL; real Chromium DOM with synthetic HTTP only\n');
    } finally {
        if (browser) await browser.close();
    }
})().catch(error => { process.stderr.write(String(error.stack || error) + '\n'); process.exitCode = 1; });
