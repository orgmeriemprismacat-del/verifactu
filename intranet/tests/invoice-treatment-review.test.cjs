'use strict';

// Real Chromium DOM; all HTTP routes are synthetic. No PHP/DB/fiscal calls.
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {chromium} = require('playwright');
const ui = require('../public/js/invoice-treatment-review.js');
const source = fs.readFileSync(path.join(__dirname, '../public/js/invoice-treatment-review.js'), 'utf8');
const A = '11111111-1111-4111-8111-111111111111';
const B = '22222222-2222-4222-8222-222222222222';
const C = '55555555-5555-4555-8555-555555555555';
const D = '33333333-3333-4333-8333-333333333333';
const markup = '<main class="invoice-treatment-review"><form id="treatment-search" action="/ajax/alumnes/sifTractamentFactura.php">' +
    '<label for="treatment-uuid">UUID</label><input id="treatment-uuid" name="uuid_factura"><button type="submit">Consulta</button></form>' +
    '<p id="treatment-status" role="status"></p><section id="treatment-result"></section></main>';
const numberMarkup = markup.replace('<label for="treatment-uuid">UUID</label>',
    '<label for="treatment-criterion">Cerca per</label><select id="treatment-criterion">' +
    '<option value="num_visible" selected>Número de factura</option><option value="uuid_factura">UUID</option></select>' +
    '<label for="treatment-uuid" id="treatment-identifier-label">Número de factura</label>');
function view(uuid, extra = {}) {
    return {
        ok: true,
        invoice: {uuid, number: uuid === A ? 'A/1' : 'A/2', issued_at: '2026-10-24', state: 'ISSUED', type: 'F1',
            billing: {name: '<img src=x onerror="window.xss=1">', nif: 'SYNTHETIC'}, total: '100.00', currency: 'EUR'},
        lines: [{description: '<script>window.xss=2</script>', total: '100.00'}],
        fiscal_record: {availability: 'ROW_EXPOSED', state: 'PENDING'}, decision: null,
        capabilities: {request_proposal: false, confirm_classification: false},
        review_state: 'CLASSIFICATION_NOT_AVAILABLE', ...extra
    };
}

function contextView(uuid = A) {
    return view(uuid, {
        relations: {availability: 'ROWS_EXPOSED', rows: [
            {source_type: 'INSCRIPCIO', source_id: '0007', relation_type: 'PARTICIPANT',
                source_invoice_uuid: uuid, resolution: 'DIRECT', legacy_relation: '00042', idpag: '0009'},
            {source_type: '<img src=x onerror="window.contextXss=1">', source_id: 'INHERITED-ORIGIN', relation_type: 'ORIGIN',
                source_invoice_uuid: B, resolution: 'RECTIFIED_ORIGIN', legacy_relation: null, idpag: null,
                student_name: 'DO_NOT_RENDER_PERSONAL_DATA', DS_ORDER: 'DO_NOT_RENDER_ORDER'}
        ]},
        movements: {availability: 'ROWS_EXPOSED', rows: [
            {payment_uuid: '33333333-3333-4333-8333-333333333333', type: 'CHARGE', method: 'TRANSFER',
                transaction_amount: '100.00', allocated_amount: '0.00', allocation_type: 'INVOICE_PAYMENT',
                state: 'CONFIRMED', occurred_at: '2026-10-25', PROVIDER_REF: 'DO_NOT_RENDER_PROVIDER'},
            {payment_uuid: '33333333-3333-4333-8333-333333333333', type: 'REFUND', method: '<script>window.contextXss=2</script>',
                transaction_amount: '100.00', allocated_amount: '-12.30', allocation_type: 'REFUND_ALLOCATION',
                state: 'PENDING', occurred_at: null, REFERENCIA_BANCARIA: 'DO_NOT_RENDER_BANK'}
        ]}
    });
}

function familyView(uuid = A) {
    return view(uuid, {
        fiscal_family: {availability: 'ROWS_EXPOSED', rows: [
            {original_uuid: D, original_number: '<img src=x onerror="window.familyXss=1">',
                rectification_uuid: A, rectification_number: 'A/1', reason: '<b>RECORDED CAUSE</b>',
                mode: 'SUBSTITUCIO', created_at: '2026-10-25', DETAILS: 'DO_NOT_RENDER_FAMILY_DETAILS'},
            {original_uuid: A, original_number: 'A/1', rectification_uuid: B, rectification_number: 'R/2',
                reason: 'Second recorded relation', mode: 'DIFERENCIES', created_at: null},
            {original_uuid: D, original_number: 'ORIGINAL/3', rectification_uuid: C, rectification_number: 'R/5',
                reason: 'Sibling recorded relation', mode: null, created_at: null}
        ]},
        capabilities: {request_proposal: true, confirm_classification: true}
    });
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
        assert.equal(ui.normalizeNumber('  a2026/0007  '), 'A2026/0007');
        assert.equal(ui.normalizeNumber('é/0007'), 'é/0007');
        assert.equal(ui.normalizeNumber('ß/ab0007'), 'ß/AB0007');
        assert.equal(ui.normalizeNumber('\u00a0a/0007\u00a0'), '\u00a0A/0007\u00a0');
        assert.equal(ui.normalizeNumber('000007'), '000007');
        assert.equal(ui.normalizeNumber('🙂'.repeat(40)), '🙂'.repeat(40));
        assert.equal(ui.normalizeNumber('🙂'.repeat(41)), null);
        for (const invalid of ['', '   ', 'A'.repeat(41), 'A\n/1', '\tA/1', 'A\x7f/1', 'A\x85/1', '\ud800', null, 7, {num_visible: 'A/1'}]) {
            assert.equal(ui.normalizeNumber(invalid), null);
        }
        pass('visible-number normalization preserves zero padding, separators and Unicode with strict character/control validation');

        browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
        const context = await browser.newContext({serviceWorkers: 'block'});
        const page = await context.newPage();
        const requests = [];
        let pageMarkup = markup;
        let handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(route.request().postDataJSON().uuid_factura))});
        await page.route('**/*', async route => {
            const request = route.request();
            if (request.url() === 'http://treatment.test/') {
                await route.fulfill({status: 200, contentType: 'text/html', body: pageMarkup});
            } else if (request.url() === 'http://treatment.test/intranet-dev/ajax/alumnes/sifTractamentFactura.php') {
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
        assert.equal(await page.locator('#treatment-query-link').getAttribute('href'), '/intranet-dev/alumnes/factura/#/uuid/' + A);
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

        pageMarkup = numberMarkup;
        handler = async route => {
            const query = route.request().postDataJSON();
            const data = view(query.uuid_factura || A);
            if (query.num_visible) data.invoice.number = query.num_visible;
            return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(data)});
        };
        await page.goto('http://treatment.test/');
        await page.addScriptTag({content: source});
        assert.equal(await page.locator('#treatment-criterion').inputValue(), 'num_visible');
        assert.equal(await page.locator('#treatment-uuid').getAttribute('name'), 'num_visible');
        assert.equal(await page.locator('#treatment-identifier-label').textContent(), 'Número de factura');
        await lookup('  a2026/0007  ');
        await ready(A);
        assert.deepEqual(requests.at(-1).body, {num_visible: 'A2026/0007'});
        assert.equal(await page.locator('#treatment-uuid').inputValue(), 'A2026/0007');
        assert.equal(await page.locator('#treatment-query-link').getAttribute('href'), '/intranet-dev/alumnes/factura/#/uuid/' + A);
        pass('real number selector defaults to visible number and sends only normalized exact text, preserving padding');

        handler = async route => route.fulfill({status: 409, contentType: 'application/json', body: JSON.stringify({error: 'PRIVATE DUPLICATE ROWS'})});
        await lookup('A2026/0007');
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-status').textContent(), ui.errorMessage(409));
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.ok(!(await page.locator('body').textContent()).includes('PRIVATE DUPLICATE'));
        pass('ambiguous duplicate number fails closed with generic review message and no stale detail');

        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(A))});
        await lookup('A2026/0007');
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        pass('valid invoice UUID with mismatched visible number is rejected');
        for (const badUuid of [null, '00000000-0000-0000-0000-000000000000', 'not-a-uuid']) {
            const bad = view(A);
            bad.invoice.number = 'A2026/0007';
            bad.invoice.uuid = badUuid;
            handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(bad)});
            await lookup('A2026/0007');
            await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
            assert.equal(await page.locator('#treatment-result').textContent(), '');
        }
        pass('number lookup cannot disclose a response without a valid returned invoice UUID');

        handler = async route => {
            const data = view(A);
            data.invoice.number = 'A2026/0007';
            return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(data)});
        };
        await lookup('A2026/0007');
        await ready(A);
        await page.locator('#treatment-facts').fill('KEEP MODE DRAFT');
        const beforeSwitch = requests.length;
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator('#treatment-criterion').selectOption('uuid_factura');
        assert.equal(await page.locator('#treatment-criterion').inputValue(), 'num_visible');
        assert.equal(await page.locator('#treatment-uuid').getAttribute('name'), 'num_visible');
        assert.equal(await page.locator('#treatment-identifier-label').textContent(), 'Número de factura');
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'KEEP MODE DRAFT');
        assert.equal(requests.length, beforeSwitch);
        assert.ok((await page.locator('#treatment-result').textContent()).includes(A));
        pass('declining mode change restores previous selector, label and name while preserving invoice and draft');
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#treatment-criterion').selectOption('uuid_factura');
        assert.equal(await page.locator('#treatment-uuid').inputValue(), '');
        assert.equal(await page.locator('#treatment-uuid').getAttribute('name'), 'uuid_factura');
        assert.equal(await page.locator('#treatment-identifier-label').textContent(), 'UUID de factura');
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(requests.length, beforeSwitch);
        pass('accepted mode change discards draft and old criteria without submitting facts');

        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(route.request().postDataJSON().uuid_factura))});
        await lookup(B);
        await ready(B);
        assert.deepEqual(requests.at(-1).body, {uuid_factura: B});
        pass('explicit UUID selector retains the strict UUID-only request contract');

        // As above, a deliberately uncooperative transport must not restore a response
        // after the criterion has changed, even before a replacement lookup exists.
        await page.goto('http://treatment.test/');
        await page.evaluate(() => {
            window.pendingResponses = [];
            window.fetch = (url, options) => new Promise(resolve => window.pendingResponses.push({url, options, resolve}));
        });
        await page.addScriptTag({content: source});
        await lookup('A2026/0007');
        await page.locator('#treatment-criterion').selectOption('uuid_factura');
        assert.equal(await page.locator('#treatment-uuid').inputValue(), '');
        assert.equal(await page.evaluate(() => window.pendingResponses[0].options.signal.aborted), true);
        const previousNumberResponse = view(A);
        previousNumberResponse.invoice.number = 'A2026/0007';
        await page.evaluate(data => window.pendingResponses[0].resolve({ok: true, json: () => Promise.resolve(data)}), previousNumberResponse);
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(await page.locator('#treatment-status').getAttribute('data-state'), 'idle');
        await lookup(B);
        await page.evaluate(data => window.pendingResponses[1].resolve({ok: true, json: () => Promise.resolve(data)}), view(B));
        await ready(B);
        assert.ok(!(await page.locator('#treatment-result').textContent()).includes(A));
        pass('changing mode aborts lookup and rejects late old number response; fresh UUID lookup stays isolated');

        // Canonical read context is rendered row by row. Each movement row is an
        // allocation; repeating a transaction must not invent a total or balance.
        pageMarkup = markup;
        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(contextView(A))});
        await page.goto('http://treatment.test/');
        await page.addScriptTag({content: source});
        await lookup(A);
        await ready(A);
        assert.equal(await page.locator('#treatment-relations tbody tr').count(), 2);
        assert.equal(await page.locator('#treatment-relations caption').count(), 1);
        assert.equal(await page.locator('#treatment-relations th:not([scope="col"])').count(), 0);
        assert.equal(await page.locator('#treatment-relations .treatment-table-scroll').getAttribute('role'), 'region');
        assert.equal(await page.locator('#treatment-relations .treatment-table-scroll').getAttribute('tabindex'), '0');
        const relationsText = await page.locator('#treatment-relations').textContent();
        assert.ok(relationsText.includes('0007') && relationsText.includes('00042') && relationsText.includes('0009'));
        assert.ok(relationsText.includes('Heretada de la factura original rectificada'));
        assert.ok(relationsText.includes('no és un recompte d’alumnes'));
        assert.ok(relationsText.includes('ni acredita l’estat acadèmic'));
        assert.equal(await page.locator('#treatment-relations img, #treatment-relations script').count(), 0);
        assert.equal(await page.evaluate(() => window.contextXss), undefined);
        pass('relation graph displays exact references and inherited origin safely in an accessible table without academic inference');

        const movementRows = page.locator('#treatment-movements tbody tr');
        assert.equal(await movementRows.count(), 2);
        assert.equal(await movementRows.nth(0).locator('td').nth(4).textContent(), '100.00');
        assert.equal(await movementRows.nth(1).locator('td').nth(4).textContent(), '100.00');
        assert.equal(await movementRows.nth(0).locator('td').nth(5).textContent(), '0.00');
        assert.equal(await movementRows.nth(1).locator('td').nth(5).textContent(), '-12.30');
        assert.equal(await movementRows.nth(0).locator('td').nth(0).textContent(), await movementRows.nth(1).locator('td').nth(0).textContent());
        assert.ok((await page.locator('#treatment-movements').textContent()).includes('Un mateix moviment pot aparèixer en diverses files'));
        assert.ok((await page.locator('#treatment-movements').textContent()).includes('no es sumen aquí'));
        assert.equal(await page.locator('#treatment-movements tfoot, #treatment-movements input, #treatment-movements button').count(), 0);
        assert.equal(await page.locator('#treatment-movements img, #treatment-movements script').count(), 0);
        assert.ok(!(await page.locator('#treatment-result').textContent()).includes('DO_NOT_RENDER_'));
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.deepEqual(requests.at(-1).body, {uuid_factura: A});
        pass('repeated movement allocations preserve zero and negative decimals without totals, deduplication, private fields or new actions');

        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(A, {
            relations: {availability: 'EMPTY_PROJECTION', rows: []}, movements: {availability: 'EMPTY_PROJECTION', rows: []}
        }))});
        await lookup(A);
        await ready(A);
        for (const section of ['relations', 'movements']) {
            assert.ok((await page.locator('#treatment-' + section).textContent()).includes('això no acredita inexistència'));
            assert.equal(await page.locator('#treatment-' + section + ' tbody tr').count(), 0);
        }
        pass('empty authorized projections do not assert that relations or economic movements do not exist');

        for (const unavailable of [undefined, null, {availability: 'NOT_EXPOSED', rows: []},
            {availability: 'UNKNOWN', rows: [{source_id: 'MUST_NOT_GUESS'}]},
            {availability: 'ROWS_EXPOSED', rows: [null]}]) {
            handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(A, {
                relations: unavailable, movements: unavailable
            }))});
            await lookup(A);
            await ready(A);
            for (const section of ['relations', 'movements']) {
                assert.ok((await page.locator('#treatment-' + section).textContent()).includes('Dades no disponibles en aquesta resposta'));
                assert.equal(await page.locator('#treatment-' + section + ' tbody tr').count(), 0);
            }
            assert.ok(!(await page.locator('#treatment-result').textContent()).includes('MUST_NOT_GUESS'));
        }
        pass('missing, redacted and malformed context stays unavailable instead of becoming invented rows or balances');

        handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(contextView(A))});
        await lookup(A);
        await ready(A);
        await page.locator('#treatment-clear').click();
        assert.equal(await page.locator('#treatment-relations, #treatment-movements').count(), 0);
        assert.deepEqual(await page.evaluate(() => [localStorage.length, sessionStorage.length]), [0, 0]);
        pass('clearing a review removes both context sections without persisting them');

        await lookup(A);
        await ready(A);
        handler = async route => route.fulfill({status: 403, contentType: 'application/json', body: JSON.stringify({error: 'PRIVATE CONTEXT'})});
        await lookup(B);
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-relations, #treatment-movements').count(), 0);
        assert.ok(!(await page.locator('body').textContent()).includes('INHERITED-ORIGIN'));
        assert.ok(!(await page.locator('body').textContent()).includes('PRIVATE CONTEXT'));
        pass('a failed replacement lookup removes the previous invoice context and hides raw failure data');

        pageMarkup = numberMarkup;
        handler = async route => {
            const data = contextView(A);
            data.invoice.number = route.request().postDataJSON().num_visible;
            return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(data)});
        };
        await page.goto('http://treatment.test/');
        await page.addScriptTag({content: source});
        await lookup('A2026/0007');
        await ready(A);
        await page.locator('#treatment-facts').fill('CONTEXT DRAFT');
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator('#treatment-criterion').selectOption('uuid_factura');
        assert.equal(await page.locator('#treatment-relations tbody tr').count(), 2);
        assert.equal(await page.locator('#treatment-movements tbody tr').count(), 2);
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#treatment-criterion').selectOption('uuid_factura');
        assert.equal(await page.locator('#treatment-relations, #treatment-movements').count(), 0);
        pass('criterion change preserves context when discard is declined and removes it when confirmed');

        await page.goto('http://treatment.test/');
        await page.evaluate(() => {
            window.pendingResponses = [];
            window.fetch = (url, options) => new Promise(resolve => window.pendingResponses.push({options, resolve}));
        });
        await page.addScriptTag({content: source});
        await lookup('A2026/0007');
        await page.locator('#treatment-clear').click();
        const staleContext = contextView(A);
        staleContext.invoice.number = 'A2026/0007';
        await page.evaluate(data => window.pendingResponses[0].resolve({ok: true, json: () => Promise.resolve(data)}), staleContext);
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-relations, #treatment-movements').count(), 0);
        pass('a late response cannot restore origin or movement context after review clear');

        // A canonical fiscal family can include siblings and multi-hop edges
        // that do not directly touch the current invoice. Both endpoints stay
        // explicit, and opening any other invoice is a new authorized read.
        pageMarkup = numberMarkup;
        handler = async route => route.fulfill({status: 200, contentType: 'application/json',
            body: JSON.stringify(familyView(route.request().postDataJSON().uuid_factura || A))});
        await page.goto('http://treatment.test/');
        await page.addScriptTag({content: source});
        await lookup('A/1');
        await ready(A);
        assert.equal(await page.locator('#treatment-fiscal-family tbody tr').count(), 3);
        assert.equal(await page.locator('#treatment-fiscal-family caption').count(), 1);
        assert.equal(await page.locator('#treatment-fiscal-family th:not([scope="col"])').count(), 0);
        assert.equal(await page.locator('#treatment-fiscal-family .treatment-table-scroll').getAttribute('role'), 'region');
        assert.equal(await page.locator('#treatment-fiscal-family .treatment-family-current').count(), 2);
        assert.equal(await page.locator('[data-family-uuid="' + A + '"]').count(), 0);
        assert.equal(await page.locator('[data-family-uuid="' + D + '"]').count(), 2);
        assert.equal(await page.locator('[data-family-uuid="' + B + '"]').getAttribute('data-family-role'), 'rectification');
        assert.equal(await page.locator('#treatment-fiscal-family a').count(), 0);
        assert.equal(await page.locator('#treatment-fiscal-family img, #treatment-fiscal-family script, #treatment-fiscal-family b').count(), 0);
        assert.equal(await page.evaluate(() => window.familyXss), undefined);
        assert.ok((await page.locator('#treatment-fiscal-family').textContent()).includes('<img src=x'));
        assert.ok(!(await page.locator('#treatment-fiscal-family').textContent()).includes('DO_NOT_RENDER_FAMILY_DETAILS'));
        assert.ok((await page.locator('#treatment-fiscal-family').textContent()).includes('no autoritza a rectificar-la ni a retornar diners'));
        pass('fiscal family renders both endpoints, multi-hop and sibling rows safely with accessible markup and current-invoice markers');

        await page.locator('#treatment-operation').fill('FAMILY LOCAL OPERATION');
        await page.locator('#treatment-facts').fill('FAMILY LOCAL FACTS');
        const beforeFamilyNavigation = requests.length;
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator('[data-family-uuid="' + B + '"]').click();
        assert.equal(requests.length, beforeFamilyNavigation);
        assert.equal(await page.locator('#treatment-criterion').inputValue(), 'num_visible');
        assert.equal(await page.locator('#treatment-uuid').inputValue(), 'A/1');
        assert.equal(await page.locator('#treatment-facts').inputValue(), 'FAMILY LOCAL FACTS');
        assert.equal(await page.locator('#treatment-fiscal-family tbody tr').count(), 3);
        pass('declining a linked-invoice read preserves number mode, input, family and unsent draft without HTTP');

        let familyDialogs = 0;
        const acceptFamilyDiscard = async dialog => { familyDialogs++; await dialog.accept(); };
        page.on('dialog', acceptFamilyDiscard);
        await page.locator('[data-family-uuid="' + B + '"]').click();
        await ready(B);
        page.off('dialog', acceptFamilyDiscard);
        assert.equal(familyDialogs, 1);
        assert.equal(requests.length, beforeFamilyNavigation + 1);
        assert.deepEqual(requests.at(-1).body, {uuid_factura: B});
        assert.equal(requests.at(-1).url, 'http://treatment.test/intranet-dev/ajax/alumnes/sifTractamentFactura.php');
        assert.equal(await page.locator('#treatment-criterion').inputValue(), 'uuid_factura');
        assert.equal(await page.locator('#treatment-uuid').inputValue(), B);
        assert.equal(await page.locator('#treatment-facts').inputValue(), '');
        assert.equal(await page.locator('#treatment-operation').inputValue(), '');
        assert.ok(!JSON.stringify(requests).includes('FAMILY LOCAL'));
        assert.equal(page.url(), 'http://treatment.test/');
        assert.equal(await page.locator('[data-family-uuid="' + B + '"]').count(), 0);
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        pass('accepted linked-invoice read asks once, switches to UUID and sends no facts or fiscal action');

        await page.locator('[data-family-uuid="' + A + '"][data-family-role="original"]').click();
        await ready(A);
        assert.deepEqual(requests.at(-1).body, {uuid_factura: A});
        await page.locator('[data-family-uuid="' + D + '"]').first().click();
        await ready(D);
        assert.deepEqual(requests.at(-1).body, {uuid_factura: D});
        await page.locator('[data-family-uuid="' + C + '"]').click();
        await ready(C);
        assert.deepEqual(requests.at(-1).body, {uuid_factura: C});
        assert.equal(await page.locator('#treatment-query-link').getAttribute('href'), '/intranet-dev/alumnes/factura/#/uuid/' + C);
        assert.equal(await page.locator('[data-family-uuid="' + C + '"]').count(), 0);
        pass('original and sibling navigation uses each endpoint UUID rather than assuming every edge touches the current invoice');

        handler = async route => route.fulfill({status: 403, contentType: 'application/json', body: JSON.stringify({error: 'PRIVATE FAMILY DENIAL'})});
        await page.locator('[data-family-uuid="' + B + '"]').click();
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.ok(!(await page.locator('body').textContent()).includes('PRIVATE FAMILY DENIAL'));
        assert.equal(await page.locator('#treatment-status').textContent(), ui.errorMessage(403));
        pass('linked invoice access denial clears the previous family and does not leak raw details or reuse related-invoice access');

        for (const family of [undefined, null, {availability: 'NOT_EXPOSED', rows: []},
            {availability: 'ROWS_EXPOSED', rows: [{original_uuid: 'javascript:alert(1)', rectification_uuid: B}]},
            {availability: 'ROWS_EXPOSED', rows: [{original_uuid: A, rectification_uuid: A}]}]) {
            handler = async route => route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(A, {fiscal_family: family}))});
            await lookup(A);
            await ready(A);
            assert.equal(await page.locator('#treatment-fiscal-family .treatment-family-open').count(), 0);
            assert.ok((await page.locator('#treatment-fiscal-family').textContent()).includes('Família de factures no disponible'));
        }
        handler = async route => route.fulfill({status: 200, contentType: 'application/json',
            body: JSON.stringify(view(A, {fiscal_family: {availability: 'EMPTY_PROJECTION', rows: []}}))});
        await lookup(A);
        await ready(A);
        assert.ok((await page.locator('#treatment-fiscal-family').textContent()).includes('això no acredita que no existeixin'));
        assert.equal(await page.locator('#treatment-fiscal-family .treatment-family-open').count(), 0);
        pass('missing, minimal or malformed family data creates no inferred absence, unsafe target or fiscal authority');

        await page.goto('http://treatment.test/');
        await page.evaluate(() => {
            window.pendingResponses = [];
            window.fetch = (url, options) => new Promise(resolve => window.pendingResponses.push({options, resolve}));
        });
        await page.addScriptTag({content: source});
        await lookup('A/1');
        await page.evaluate(data => window.pendingResponses[0].resolve({ok: true, json: () => Promise.resolve(data)}), familyView(A));
        await ready(A);
        await page.locator('[data-family-uuid="' + B + '"]').click();
        assert.equal(await page.locator('#treatment-fiscal-family').count(), 0);
        await lookup(C);
        await page.evaluate(data => window.pendingResponses[2].resolve({ok: true, json: () => Promise.resolve(data)}), familyView(C));
        await ready(C);
        await page.evaluate(data => window.pendingResponses[1].resolve({ok: true, json: () => Promise.resolve(data)}), familyView(B));
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-query-link').getAttribute('href'), '/intranet-dev/alumnes/factura/#/uuid/' + C);
        assert.equal(await page.locator('#treatment-uuid').inputValue(), C);
        assert.equal(await page.evaluate(() => window.pendingResponses[1].options.signal.aborted), true);
        assert.equal(await page.locator('[data-family-uuid="' + C + '"]').count(), 0);
        pass('a stale linked-invoice response cannot overwrite a fresh authorized read even if transport ignores abort');
        await context.close();
        process.stdout.write(passed + ' PASS / 0 FAIL; real Chromium DOM with synthetic HTTP only\n');
    } finally {
        if (browser) await browser.close();
    }
})().catch(error => { process.stderr.write(String(error.stack || error) + '\n'); process.exitCode = 1; });
