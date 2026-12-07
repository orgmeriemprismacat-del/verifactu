'use strict';

// Real Chromium DOM with synthetic transport. No PrisMa identities, DB or fiscal execution.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const source = fs.readFileSync(path.join(__dirname, '../js/invoice-treatment-review.js'), 'utf8');
const A = '11111111-1111-4111-8111-111111111111';
const B = '22222222-2222-4222-8222-222222222222';
const ROOT = 'http://treatment-status.test';
const markup = '<main><form id="treatment-search"><input id="treatment-uuid"><button type="submit">Consultar</button></form>' +
    '<p id="treatment-status" role="status"></p><section id="treatment-result"></section></main>';
function decision(extra = {}) {
    return {event_uuid: A, policy_version: 'recorded-policy', decision: 'RECTIFICATION',
        reason_code: 'RECORDED_REASON', executed: null, ...extra};
}
function view(uuid = A, extra = {}) {
    return {ok: true, invoice: {uuid, number: uuid === A ? 'A/1' : 'A/2', billing: {},
        state: 'ISSUED', payment_state: 'PAID', aeat_state: 'ACCEPTED', aeat_record_state: 'REJECTED',
        aeat_divergent: true, total: '100.00'},
        fiscal_record: {availability: 'ROW_EXPOSED', state: 'REJECTED', type: 'ALTA',
            created_at: '2026-10-25 10:00:00', sent_at: '2026-10-25 10:01:00'},
        decision: null, capabilities: {request_proposal: true, confirm_classification: true}, ...extra};
}

(async () => {
    let browser;
    let passed = 0;
    const pass = label => { passed++; process.stdout.write('PASS ' + label + '\n'); };
    try {
        browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium',
            headless: true, args: ['--no-sandbox']});
        const context = await browser.newContext({serviceWorkers: 'block'});
        const page = await context.newPage();
        let responseView = view();
        let responseStatus = 200;
        const requests = [];
        await page.route('**/*', async route => {
            const request = route.request();
            if (request.url() === ROOT + '/') return route.fulfill({status: 200, contentType: 'text/html', body: markup});
            if (request.url() === ROOT + '/ajax/alumnes/sifTractamentFactura.php') {
                requests.push({body: request.postDataJSON(), method: request.method(), url: request.url()});
                return route.fulfill({status: responseStatus, contentType: 'application/json', body: JSON.stringify(responseView)});
            }
            return route.abort();
        });
        await page.goto(ROOT + '/');
        await page.addScriptTag({content: source});
        async function lookup(uuid = A) {
            await page.locator('#treatment-uuid').fill(uuid);
            await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
        }
        async function ready(uuid = A) {
            await page.waitForFunction(uuid => document.querySelector('#treatment-status').dataset.state === 'ready'
                && document.querySelector('#treatment-result').textContent.includes(uuid), uuid);
        }
        async function load(extra = {}) {
            responseView = view(A, extra);
            responseStatus = 200;
            await lookup();
            await ready();
        }
        async function details(selector = '#treatment-invoice-details') {
            return page.locator(selector).evaluate(list => Object.fromEntries(
                Array.from(list.querySelectorAll('dt')).map(dt => [dt.textContent, dt.nextElementSibling.textContent])));
        }

        await load();
        const statuses = await details();
        assert.equal(statuses['Estat de la factura'], 'ISSUED');
        assert.equal(statuses['Estat de cobrament registrat'], 'PAID');
        assert.equal(statuses['Estat AEAT de la factura'], 'ACCEPTED');
        assert.equal(statuses['Estat AEAT de l’últim registre (resum)'], 'REJECTED');
        assert.equal(await page.locator('#treatment-aeat-divergence').count(), 1);
        assert.match(await page.locator('#treatment-aeat-divergence').textContent(), /SIF assenyala una divergència/);
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        pass('invoice, payment and two AEAT states remain distinct; a declared divergence does not enable fiscal actions');

        for (const flag of [false, null, undefined, 'true', 1, {}, []]) {
            await load({invoice: {...view().invoice, aeat_divergent: flag}});
            assert.equal(await page.locator('#treatment-aeat-divergence').count(), 0);
            const text = await page.locator('#treatment-result').textContent();
            assert.ok(!text.includes('Estats coherents') && !text.includes('Sense divergència'));
        }
        await load({invoice: {...view().invoice, aeat_state: 'SAME', aeat_record_state: 'SAME', aeat_divergent: true}});
        assert.equal(await page.locator('#treatment-aeat-divergence').count(), 1);
        pass('only the strict canonical true flag displays divergence; neither unequal nor equal strings recalculate it');

        await load({invoice: {uuid: A, number: 'A/1', state: 'HISTORICAL', payment_state: 'PENDING',
            aeat_state: 'NO_VERIFACTU', aeat_record_state: null, aeat_divergent: null},
            fiscal_record: {availability: 'NOT_EXPOSED', state: null}, decision: null});
        const minimal = await details();
        assert.equal(minimal['Estat de la factura'], 'HISTORICAL');
        assert.equal(minimal['Estat de cobrament registrat'], 'PENDING');
        assert.equal(minimal['Estat AEAT de la factura'], 'NO_VERIFACTU');
        assert.equal(minimal['Estat AEAT de l’últim registre (resum)'], 'No informat');
        assert.equal(minimal['Import facturat'], 'No informat');
        assert.match(await page.locator('#treatment-fiscal-record').textContent(), /no està exposat/);
        assert.match(await page.locator('#treatment-fiscal-record').textContent(), /no acredita que no existeixi/);
        assert.equal(await page.locator('#treatment-fiscal-record dl').count(), 0);
        assert.equal(await page.locator('#treatment-aeat-divergence').count(), 0);
        pass('MINIMAL authorized payment and invoice AEAT metadata stay visible while redacted record details stay unknown');

        for (const record of [undefined, null, {availability: 'NOT_EXPOSED', state: 'DO_NOT_INFER_RECORD', type: 'DO_NOT_INFER_TYPE'}]) {
            await load({fiscal_record: record});
            assert.equal(await page.locator('#treatment-fiscal-record dl').count(), 0);
            assert.ok(!(await page.locator('#treatment-fiscal-record').textContent()).includes('DO_NOT_INFER'));
        }
        await load({invoice: {...view().invoice, payment_state: null, aeat_state: null, aeat_record_state: null},
            fiscal_record: {availability: 'ROW_EXPOSED', state: 'PRIVATE_RECORD_STATE', type: null, created_at: null, sent_at: null}});
        const noFallback = await details();
        assert.equal(noFallback['Estat de cobrament registrat'], 'No informat');
        assert.equal(noFallback['Estat AEAT de la factura'], 'No informat');
        assert.equal(noFallback['Estat AEAT de l’últim registre (resum)'], 'No informat');
        assert.equal((await details('#treatment-fiscal-record dl'))['Estat AEAT del registre'], 'PRIVATE_RECORD_STATE');
        pass('missing record availability never exposes its fields and no state axis substitutes for another');

        await load({invoice: {...view().invoice, payment_state: '<img src=x onerror="window.statusXss=1">',
            aeat_state: '<script>window.statusXss=2</script>'},
            fiscal_record: {availability: 'ROW_EXPOSED', state: '<b>REJECTED</b>', type: '<img src=x onerror="window.statusXss=3">',
                created_at: '<svg onload="window.statusXss=4">', sent_at: null, XML: 'PRIVATE_XML', LAST_ERROR: 'PRIVATE_ERROR'}});
        assert.equal(await page.locator('#treatment-result img, #treatment-result script, #treatment-result svg, #treatment-result b').count(), 0);
        assert.equal(await page.evaluate(() => window.statusXss), undefined);
        assert.match(await page.locator('#treatment-fiscal-record').textContent(), /<b>REJECTED<\/b>/);
        assert.ok(!(await page.locator('#treatment-fiscal-record').textContent()).includes('PRIVATE_'));
        assert.equal(await page.locator('#treatment-fiscal-record').getAttribute('aria-labelledby'), 'treatment-fiscal-record-title');
        pass('recorded state and fiscal metadata are text-only, accessible and limited to displayed fields');

        await load({decision: decision({executed: true, execution: {uuid_invoice: B, result: 'SUCCEEDED'}})});
        assert.equal(await page.locator('.treatment-history h3').textContent(), 'Última classificació fiscal exposada');
        assert.match(await page.locator('.treatment-history').textContent(), /no un historial complet/);
        assert.match(await page.locator('.treatment-history').textContent(), /no és una proposta nova/);
        assert.equal((await details('.treatment-history dl'))['Execució registrada'], 'Consta execució fiscal');
        assert.equal((await details('.treatment-history dl'))['Document de l’execució'], B);
        pass('an explicit recorded execution is shown as the latest exposed classification, never a complete history or new proposal');

        await load({decision: decision({executed: false, execution: {uuid_invoice: 'CONTRADICTORY_TARGET', result: 'CONTRADICTORY_RESULT'}})});
        assert.equal((await details('.treatment-history dl'))['Execució registrada'],
            'La consulta no retorna cap execució associada a aquesta classificació.');
        assert.ok(!(await page.locator('.treatment-history').textContent()).includes('CONTRADICTORY_'));
        assert.ok(!(await page.locator('.treatment-history').textContent()).includes('Document de l’execució'));
        pass('explicit false describes the current query result and does not expose a contradictory execution object');

        for (const executed of [null, undefined, 'true', 'false', 0, 1, [], {}]) {
            await load({decision: decision({executed, execution: {uuid_invoice: 'UNCONFIRMED_TARGET', result: 'UNCONFIRMED_RESULT'}})});
            assert.equal((await details('.treatment-history dl'))['Execució registrada'], 'Execució no exposada en aquesta resposta.');
            assert.ok(!(await page.locator('.treatment-history').textContent()).includes('UNCONFIRMED_'));
            assert.ok(!(await page.locator('.treatment-history').textContent()).includes('cap execució associada'));
            assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        }
        pass('missing or nonboolean execution remains unknown instead of false, with no inferred execution from object fields');

        await load({decision: decision({executed: null}),
            documents: {availability: 'ROWS_EXPOSED', rows: [{id: '17', invoice_uuid: A, type: 'PDF', state: 'READY'}]},
            fiscal_family: {availability: 'ROWS_EXPOSED', rows: [{original_uuid: A, rectification_uuid: B}]},
            movements: {availability: 'ROWS_EXPOSED', rows: [{payment_uuid: B, type: 'REFUND', transaction_amount: '100.00', allocated_amount: '100.00', state: 'CONFIRMED'}]}});
        assert.equal((await details('.treatment-history dl'))['Execució registrada'], 'Execució no exposada en aquesta resposta.');
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.match(await page.locator('#treatment-result').textContent(), /no és el saldo retornable/);
        assert.equal(requests.filter(request => !request.url.endsWith('/sifTractamentFactura.php')).length, 0);
        pass('PDF, rectification family, confirmed refund and paid status cannot infer execution, proposal or approval');

        responseStatus = 403;
        responseView = {ok: false, error: 'PRIVATE DATABASE MESSAGE'};
        await lookup(B);
        await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
        assert.equal(await page.locator('#treatment-result').textContent(), '');
        assert.equal(await page.locator('#treatment-aeat-divergence, #treatment-fiscal-record').count(), 0);
        assert.ok(!(await page.locator('body').textContent()).includes('PRIVATE DATABASE'));
        pass('a denied new query removes previous states, divergence and fiscal details without leaking backend text');

        await page.goto(ROOT + '/');
        await page.evaluate(() => {
            window.statusReads = [];
            window.fetch = (url, options) => new Promise(resolve => window.statusReads.push({url, options, resolve}));
        });
        await page.addScriptTag({content: source});
        await lookup(A);
        await lookup(B);
        await page.evaluate(view => window.statusReads[1].resolve({ok: true, json: () => Promise.resolve(view)}),
            view(B, {invoice: {...view(B).invoice, aeat_divergent: false}, fiscal_record: {availability: 'NOT_EXPOSED'}}));
        await ready(B);
        await page.evaluate(view => window.statusReads[0].resolve({ok: true, json: () => Promise.resolve(view)}), view(A));
        await page.waitForTimeout(25);
        assert.equal(await page.locator('#treatment-aeat-divergence').count(), 0);
        assert.match(await page.locator('#treatment-fiscal-record').textContent(), /no està exposat/);
        assert.equal((await details())['UUID'], B);
        assert.equal(await page.evaluate(() => window.statusReads[0].options.signal.aborted), true);
        pass('a late response cannot restore a former invoice divergence or fiscal record after a newer query');

        await context.close();
        process.stdout.write(passed + ' PASS / 0 FAIL; real Chromium DOM, synthetic HTTP only\n');
    } finally {
        if (browser) await browser.close();
    }
})().catch(error => { process.stderr.write(String(error.stack || error) + '\n'); process.exitCode = 1; });
