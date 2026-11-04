'use strict';

// Chromium composition of the real reader + workflow. Synthetic transport only;
// no real users, SIF writes, databases or operational flags.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const reader = fs.readFileSync(path.join(__dirname, '../public/js/invoice-treatment-review.js'), 'utf8');
const legacyWorkflow = fs.readFileSync(path.join(__dirname, '../public/js/invoice-treatment-workflow.js'), 'utf8');
const workflow = fs.readFileSync(path.join(__dirname, '../public/js/invoice-fiscal-case.js'), 'utf8');
const A = '11111111-1111-4111-8111-111111111111';
const B = '22222222-2222-4222-8222-222222222222';
const C = '33333333-3333-4333-8333-333333333333';
const ROOT = 'https://fiscal-case.test';
const HASH = 'a'.repeat(64), TOKEN = 'b'.repeat(64);
const markup = '<main><form id="treatment-search"><input id="treatment-uuid"><button type="submit">Consultar</button></form>' +
    '<p id="treatment-status" role="status"></p><section id="treatment-result"></section></main>';
const metas = '<meta name="uc074-workflow-enabled" content="1"><meta name="uc074-workflow-csrf" content="' + TOKEN + '">' +
    '<meta name="uc074-workflow-endpoint" content="/intranet-dev/ajax/alumnes/sifCasFiscal.php">';
function view(uuid = A) {
    return {ok: true, invoice: {uuid, number: 'A/1', billing: {}, total: '100.00', currency: 'EUR'},
        decision: null, capabilities: {request_proposal: true, confirm_classification: true}};
}
function proposal(extra = {}) {
    return {ok: true, case_uuid: C, uuid_factura: A, state: 'PROPOSED', policy_version: 'policy-1',
        proposal_fingerprint: HASH, proposal: {decision: 'RECTIFICATION', target_uc: 'UC-005',
            justification: 'Criteri justificat i comprovat pel servidor.', display: {original_total: '100.00', amount: '-10.00', currency: 'EUR'}, available: true},
        capabilities: {confirm: true}, result: null, ...extra};
}

(async () => {
    let browser, count = 0;
    function pass(label) { count++; process.stdout.write('PASS ' + label + '\n'); }
    try {
        browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
        const context = await browser.newContext({serviceWorkers: 'block'});
        const page = await context.newPage();
        let enabled = false, mode = 'proposal', response = proposal(), delayed = null;
        const calls = [], approvedCalls = [];
        await page.route('**/*', async route => {
            const req = route.request();
            if (req.url() === ROOT + '/') return route.fulfill({status: 200, contentType: 'text/html', body: (enabled ? metas : '') + markup});
            if (req.url() === ROOT + '/intranet-dev/ajax/alumnes/sifTractamentFactura.php') {
                return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(view(req.postDataJSON().uuid_factura))});
            }
            if (req.url() === ROOT + '/intranet-dev/ajax/alumnes/sifTractamentFacturaAccio.php') {
                const input = req.postDataJSON(); approvedCalls.push(input);
                return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify({
                    ok: true, state: input.action === 'load_approved' ? 'APPROVED' : 'NONE',
                    csrf: TOKEN, view_token: HASH, can_execute: true,
                    classification: {decision: 'RECTIFICATION', invoice_type: 'R1', rectification_mode: 'DIFERENCIES'}, totals: {total: '-10.00'}
                })});
            }
            if (req.url() === ROOT + '/intranet-dev/ajax/alumnes/sifCasFiscal.php') {
                calls.push({payload: req.postDataJSON(), headers: req.headers(), method: req.method()});
                if (mode === 'drop') return route.abort();
                if (mode === 'delayed') { delayed = route; return; }
                if (mode === 'conflict') return route.fulfill({status: 409, contentType: 'application/json', body: '{"ok":false,"private":"DO_NOT_RENDER_ERROR"}'});
                return route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(response)});
            }
            return route.abort();
        });
        async function scripts() {
            await page.evaluate(() => {
                window.confirm = () => true;
                window.Uc076InvoiceSelection = {mount: function (host, options) {
                    window.testBeforeUc076 = options.beforeNavigate;
                    return {destroy: function () {}};
                }};
            });
            await page.addScriptTag({content: reader});
            await page.addScriptTag({content: workflow});
            if (enabled) await page.addScriptTag({content: legacyWorkflow});
        }
        async function load(clearStorage = true) {
            await page.goto(ROOT + '/');
            if (clearStorage) await page.evaluate(() => sessionStorage.clear());
            await scripts();
            await lookup();
        }
        async function lookup(uuid = A) {
            await page.locator('#treatment-uuid').fill(uuid);
            await page.locator('#treatment-search').evaluate(form => form.requestSubmit());
            await page.waitForFunction(uuid => document.querySelector('#treatment-result').textContent.includes(uuid)
                && document.querySelector('#treatment-status').dataset.state === 'ready', uuid);
        }
        async function facts(cause = 'NO_CHANGE_REVIEW') {
            await page.locator('#uc074-cause').selectOption(cause);
            await page.locator('#treatment-facts').fill('Fets autoritzats de la revisió documental.');
            await page.locator('#uc074-legal-basis').fill('Justificació documentada per revisar el tractament.');
        }
        async function ask() {
            await page.locator('#treatment-request-proposal').click();
            await page.waitForFunction(() => document.querySelector('#uc074-case-status').dataset.state !== 'loading');
        }
        async function completed() {
            await page.waitForFunction(() => document.querySelector('#uc074-case-summary').textContent.includes('Tractament completat'));
        }

        await load();
        assert.equal(await page.locator('#uc074-cause').count(), 0);
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.equal(calls.length, 0);
        assert.equal(await page.evaluate(() => {
            for (const [name, content] of [['uc074-workflow-enabled', '1'], ['uc074-workflow-csrf', 'b'.repeat(64)],
                ['uc074-workflow-endpoint', 'https://foreign.test/write']]) {
                const meta = document.createElement('meta'); meta.name = name; meta.content = content; document.head.appendChild(meta);
            }
            return window.InvoiceFiscalCase.mount(document);
        }), null);
        assert.equal(await page.locator('#uc074-cause').count(), 0);
        pass('absent workflow bootstrap preserves read-only behavior despite forged read capabilities');

        enabled = true; await load();
        assert.ok(await page.locator('#treatment-request-proposal').isEnabled());
        assert.equal(await page.locator('#treatment-workflow-propose').count(), 0, 'Common workflow owns the active form');
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.equal(await page.locator('#treatment-operation').count(), 0);
        await ask();
        assert.equal(calls.length, 0);
        assert.match(await page.locator('#uc074-case-status').textContent(), /mínim de 12/);
        await page.locator('#treatment-switch-workflow').click();
        await page.waitForFunction(() => !document.querySelector('#treatment-workflow-load_approved').disabled);
        assert.equal(await page.locator('#uc074-cause').count(), 0);
        await page.locator('#treatment-workflow-load_approved').click();
        await page.waitForFunction(() => !document.querySelector('#treatment-workflow-preview').disabled);
        assert.deepEqual(approvedCalls, [{action: 'context', uuid_factura: A}, {action: 'load_approved', uuid_factura: A}]);
        assert.equal(calls.length, 0, 'Resuming an approval does not create a common case');
        await page.locator('#treatment-switch-workflow').click();
        assert.equal(await page.locator('#treatment-workflow-propose').count(), 0);
        assert.equal(await page.locator('#uc074-cause').count(), 1);
        pass('an existing UC074 approval remains reachable with common workflow enabled, through one selected form and no browser fiscal identifiers');
        pass('valid bootstrap enables a case request; missing facts and justification never reach transport');

        await facts('RECTIFICATION');
        await page.locator('#uc074-amount').fill('-10.00');
        await page.locator('#uc074-concept').fill('Ajust justificat');
        response = proposal({proposal: {...proposal().proposal, display: {...proposal().proposal.display,
            description: '<img src=x onerror="window.caseXss=1">', bank_secret: 'DO_NOT_RENDER_BANK', concept: 'Concepte aprovat',
            billing_name: 'Receptor fiscal correcte', billing_nif: '12345678Z', billing_address: 'Carrer de prova 1',
            billing_cp: '08001', billing_city: 'Barcelona', billing_province: 'Barcelona', billing_country: 'ES', difference: '-10.00'}, plan: 'DO_NOT_RENDER_PLAN'}});
        await ask();
        const first = calls.at(-1);
        assert.equal(first.payload.action, 'propose_case');
        assert.equal(first.payload.uuid_factura, A);
        assert.equal(first.payload.details.correction.amount, '-10.00');
        assert.equal(first.payload.details.correction.mode, 'DIFERENCIES');
        assert.equal(first.payload.details.invoice_type, 'R1');
        assert.match(first.payload.operation_request_id, /^[a-f0-9-]{36}$/);
        assert.equal(first.headers['x-csrf-token'], TOKEN);
        assert.equal(first.headers['x-requested-with'], 'XMLHttpRequest');
        assert.equal(first.method, 'POST');
        assert.equal(first.payload.source_id, undefined);
        assert.equal(first.payload.actor, undefined);
        const summary = await page.locator('#uc074-case-summary').textContent();
        assert.ok(summary.includes('-10.00') && summary.includes('100.00') && summary.includes('policy-1'));
        for (const visible of ['Concepte aprovat', 'Receptor fiscal correcte', '12345678Z', 'Carrer de prova 1', '08001', 'Barcelona', 'ES', 'Efecte fiscal net sobre l’original'])
            assert.ok(summary.includes(visible), 'confirmation preview includes ' + visible);
        assert.ok(summary.includes('<img src=x') && !summary.includes('DO_NOT_RENDER'));
        assert.equal(await page.evaluate(() => window.caseXss), undefined);
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.ok(!(await page.locator('#uc074-confirm-reviewed').isChecked()));
        pass('request freezes exact strings and canonical modes; proposal amounts render safely without private server fields');

        await page.locator('#uc074-confirm-reviewed').check();
        mode = 'delayed';
        const beforeConfirm = calls.length;
        await page.locator('#treatment-confirm-classification').dblclick({force: true});
        await page.waitForFunction(() => document.querySelector('#treatment-confirm-classification').disabled);
        await page.waitForTimeout(30);
        assert.equal(calls.length, beforeConfirm + 1);
        assert.deepEqual(calls.at(-1).payload, {action: 'confirm_case', case_uuid: C, proposal_fingerprint: HASH, confirmed: true});
        assert.ok(await page.locator('#treatment-facts').isDisabled());
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#uc074-amount').isDisabled());
        await delayed.abort(); delayed = null;
        await page.waitForFunction(() => document.querySelector('#uc074-case-status').dataset.state === 'error');
        assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        assert.ok(await page.locator('#uc074-case-recover').isEnabled());
        assert.ok(!(await page.locator('#uc074-confirm-reviewed').isChecked()));
        assert.ok(await page.locator('#uc074-confirm-reviewed').isDisabled());
        assert.ok(await page.locator('#uc074-case-renew').isHidden());
        assert.equal(await page.evaluate(() => window.InvoiceFiscalCase.mount(document).canLeave()), false);
        assert.equal(await page.evaluate(() => window.testBeforeUc076()), false);
        const beforeUncertainClear = calls.length;
        await page.locator('#treatment-clear').click();
        await page.locator('#treatment-switch-workflow').click();
        assert.equal(await page.locator('#uc074-case-recover').count(), 1);
        assert.equal(calls.length, beforeUncertainClear);
        pass('common workflow and legacy asset coexist with one form; an uncertain execution blocks clearing or navigating');
        mode = 'proposal'; response = proposal({state: 'COMPLETED', capabilities: {confirm: false}, result: {status: 'CREATED', uuid_factura: B, private: 'DO_NOT_RENDER_RESULT'}});
        await page.locator('#uc074-case-recover').click(); await completed();
        assert.deepEqual(calls.at(-1).payload, {action: 'case_status', case_uuid: C});
        assert.equal(calls.filter(call => call.payload.action === 'confirm_case').length, 1);
        assert.ok((await page.locator('#uc074-case-summary').textContent()).includes(B));
        assert.ok(!(await page.locator('#uc074-case-summary').textContent()).includes('DO_NOT_RENDER_RESULT'));
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.ok(await page.locator('#uc074-case-renew').isHidden());
        assert.equal(await page.evaluate(() => window.InvoiceFiscalCase.mount(document).canLeave()), true);
        assert.equal(await page.evaluate(() => window.testBeforeUc076()), true);
        pass('confirmation is explicit and single; lost ACK locks edits and recovers the same case by status without a second execution');

        const beforeReload = calls.length;
        await load(false);
        await completed();
        assert.equal(calls.length, beforeReload + 1);
        assert.deepEqual(calls.at(-1).payload, {action: 'case_status', case_uuid: C});
        assert.deepEqual(await page.evaluate(uuid => JSON.parse(sessionStorage.getItem('prisma.uc074.case.' + uuid)), A), {case_uuid: C, uuid_factura: A});
        assert.ok(!(await page.evaluate(uuid => sessionStorage.getItem('prisma.uc074.case.' + uuid), A)).includes('Fets'));
        pass('page recovery retains only case/invoice identifiers and reads the durable result without replaying a mutation');

        await facts(); response = proposal(); await ask();
        const oldRequest = calls.at(-1).payload.operation_request_id;
        await page.locator('#uc074-confirm-reviewed').check();
        await page.locator('#treatment-facts').fill('Uns altres fets autoritzats per a la revisió.');
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.ok(!(await page.locator('#uc074-confirm-reviewed').isChecked()));
        assert.equal(await page.locator('#uc074-case-summary').textContent(), '');
        await ask();
        assert.notEqual(calls.at(-1).payload.operation_request_id, oldRequest);
        pass('editing facts invalidates the proposal, explicit confirmation and functional request identity');

        await facts('NO_CHANGE_REVIEW'); mode = 'drop'; await ask();
        const dropped = calls.at(-1).payload;
        mode = 'proposal'; await ask();
        assert.deepEqual(calls.at(-1).payload, dropped);
        assert.deepEqual(dropped.details, {});
        pass('retry after a lost proposal response reuses the exact same functional request and review-only details');

        mode = 'conflict';
        await page.locator('#uc074-confirm-reviewed').check();
        await page.locator('#treatment-confirm-classification').click();
        await page.waitForFunction(() => document.querySelector('#uc074-case-status').dataset.state === 'error');
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.ok(!(await page.locator('#uc074-case-status').textContent()).includes('DO_NOT_RENDER_ERROR'));
        assert.ok(await page.locator('#treatment-facts').isDisabled());
        mode = 'proposal'; response = proposal({capabilities: {confirm: false}, state: 'REVIEW_REQUIRED', proposal: {...proposal().proposal, decision: 'REVIEW_REQUIRED', available: false}});
        await page.locator('#uc074-case-recover').click();
        await page.waitForFunction(() => document.querySelector('#uc074-case-summary').textContent.includes('Revisió requerida'));
        await page.locator('#uc074-confirm-reviewed').evaluate(input => { input.checked = true; input.dispatchEvent(new Event('change', {bubbles: true})); });
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        pass('policy/source conflict invalidates permission; a server review result remains non-executable even after user acknowledgment');

        await facts('RECIPIENT_CORRECTION');
        await page.locator('#uc074-billing-name').fill('Receptor de prova');
        await page.locator('#uc074-billing-nif').fill('12345678Z');
        await page.locator('#uc074-billing-cp').fill('08001');
        response = proposal(); await ask();
        assert.deepEqual(calls.at(-1).payload.details, {billing: {name: 'Receptor de prova', nif: '12345678Z', cp: '08001'}});
        assert.equal(calls.at(-1).payload.details.amount, undefined);
        assert.equal(calls.at(-1).payload.details.invoice_type, undefined);
        pass('recipient correction submits billing only and leaves amount/type/mode derivation to the canonical server');

        await facts('NEW_ORDINARY'); await page.locator('#uc074-operation-uuid').fill(B); await ask();
        assert.deepEqual(calls.at(-1).payload.details, {operation_uuid: B});
        await facts('REGISTRATION_SUBSANATION'); await page.locator('#uc074-correction-summary').fill('Recompondre el registre amb les dades autoritatives.'); await ask();
        assert.deepEqual(Object.keys(calls.at(-1).payload.details), ['correction_summary']);
        pass('ordinary and subsanation requests carry operation/summary evidence without arbitrary invoice or AEAT payloads');

        await facts(); mode = 'delayed';
        await page.locator('#treatment-request-proposal').click();
        await page.waitForTimeout(30);
        assert.ok(delayed);
        await lookup(B);
        await delayed.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(proposal())}).catch(() => {}); delayed = null;
        await page.waitForTimeout(30);
        assert.equal(await page.locator('#uc074-case-summary').textContent(), '');
        assert.ok(await page.locator('#treatment-confirm-classification').isDisabled());
        assert.ok((await page.locator('#treatment-invoice-details').textContent()).includes(B));
        pass('changing the invoice aborts and discards a stale proposal response instead of enabling an action for another invoice');

        // The reader captures its confirm callback on mount. Use a mutable callback
        // to exercise rejection and acceptance on the exact same legal-only draft.
        mode = 'proposal';
        await page.goto(ROOT + '/'); await page.evaluate(() => sessionStorage.clear());
        await page.evaluate(() => { window.__discardAllowed = false; window.confirm = () => window.__discardAllowed; });
        await page.addScriptTag({content: reader}); await page.addScriptTag({content: workflow}); await lookup();
        await page.locator('#uc074-legal-basis').fill('Justificació escrita sense cap altre camp omplert.');
        await page.locator('#treatment-discard').click();
        assert.equal(await page.locator('#uc074-legal-basis').inputValue(), 'Justificació escrita sense cap altre camp omplert.');
        await page.evaluate(() => { window.__discardAllowed = true; });
        await page.locator('#treatment-discard').click();
        assert.equal(await page.locator('#uc074-legal-basis').inputValue(), '');
        pass('legal-only draft participates in the native discard guard and survives a rejected discard');

        await facts();
        response = proposal({expires_at: Math.floor(Date.now() / 1000) - 60, capabilities: {confirm: false}});
        await ask();
        const expiredRequest = calls.at(-1).payload;
        assert.ok(await page.locator('#uc074-case-renew').isVisible());
        assert.ok(await page.locator('#uc074-confirm-reviewed').isDisabled());
        const beforeRenew = calls.length;
        await page.locator('#uc074-case-renew').click();
        assert.equal(calls.length, beforeRenew, 'preparing a fresh proposal must not execute or submit anything');
        assert.equal(await page.locator('#treatment-facts').inputValue(), expiredRequest.business_facts);
        assert.equal(await page.locator('#uc074-legal-basis').inputValue(), expiredRequest.legal_basis);
        assert.ok(!(await page.locator('#uc074-confirm-reviewed').isChecked()));
        response = proposal(); await ask();
        const renewedRequest = calls.at(-1).payload;
        assert.notEqual(renewedRequest.operation_request_id, expiredRequest.operation_request_id);
        assert.deepEqual({...renewedRequest, operation_request_id: null}, {...expiredRequest, operation_request_id: null});
        assert.ok(await page.locator('#uc074-case-renew').isHidden());
        pass('explicit renewal of an expired unexecuted case preserves facts and uses a fresh functional UUID only on the next request');

        for (const state of ['CONFIRMED', 'EXECUTION_STARTED', 'EXECUTION_UNCERTAIN', 'COMPLETED']) {
            response = proposal({state, expires_at: Math.floor(Date.now() / 1000) - 60, capabilities: {confirm: false}});
            await page.locator('#uc074-case-recover').click();
            await page.waitForFunction(() => document.querySelector('#uc074-case-status').dataset.state !== 'loading');
            assert.ok(await page.locator('#uc074-case-renew').isHidden(), state + ' must not be renewed');
            assert.deepEqual(calls.at(-1).payload, {action: 'case_status', case_uuid: C});
            if (state !== 'COMPLETED') assert.ok(await page.locator('#treatment-request-proposal').isDisabled());
        }
        pass('confirmed, started, uncertain and completed cases retain their recovery identity and never expose proposal renewal');

        process.stdout.write('PASS ' + count + ' workflow browser groups\n');
        await context.close();
    } catch (error) { process.stderr.write(error.stack + '\n'); process.exitCode = 1; }
    finally { if (browser) await browser.close(); }
})();
