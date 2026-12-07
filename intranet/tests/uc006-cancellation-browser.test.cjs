'use strict';
const { chromium } = require('@playwright/test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../public/js/alumnes-baixa-sif.js'), 'utf8');
const html = '<!doctype html><html><head><meta name="csrf-token-alumnes-lifecycle" content="' + 'a'.repeat(64) + '"></head><body><section id="modalDonarBaixa"><div class="modal-body"><div id="dades-baixa-inscripcio"><span id="id-baixa">10</span></div><div id="dades-baixa-motiu"><textarea id="motiu-baixa"></textarea></div><input type="checkbox" id="no-enviar-correu-alumne-baixa"></div><button class="confirma-baixa disabled">Confirmar</button></section></body></html>';
const preview = { ok: true, state: 'DECISION_REQUIRED', request_id: 'frozen-request',
    snapshot: { available_funds: '0.00', invoice_count: 0, invoices: [] },
    capabilities: { economic_actions: ['NO_RETURN'], fiscal_actions: ['NO_FISCAL_EFFECT'] } };
(async () => {
    const browser = await chromium.launch({ headless: true,
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || (fs.existsSync('/usr/bin/chromium') ? '/usr/bin/chromium' : undefined),
        args: ['--no-sandbox'] });
    let passed = 0;
    async function scenario(name, initial, responder, run) {
        const context = await browser.newContext();
        const page = await context.newPage(), calls = [], errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.route('http://uc006.test/**', async route => {
            const req = route.request();
            if (!req.url().includes('/ajax/')) return route.fulfill({ status: 200, contentType: 'text/html', body: html });
            assert.equal(req.method(), 'POST');
            assert.equal(req.headers()['x-csrf-token'], 'a'.repeat(64));
            assert.equal(req.headers()['x-requested-with'], 'XMLHttpRequest');
            const body = req.postDataJSON(); calls.push({ url: req.url(), body });
            const reply = body.action === 'preview' ? [200, initial] : await responder(req.url(), body, calls);
            await route.fulfill({ status: reply[0], contentType: 'application/json', body: JSON.stringify(reply[1]) });
        });
        try {
            await page.goto('http://uc006.test/fixture');
            await page.addScriptTag({ content: script });
            await page.waitForFunction(() => !document.querySelector('.confirma-baixa').classList.contains('disabled'));
            await run(page, calls);
            assert.deepEqual(errors, []);
            ++passed; console.log('[PASS] ' + name);
        } finally { await context.close(); }
    }
    try {
        await scenario('Completed rectification sends both invoice and classification evidence', {
            ...preview, snapshot: { ...preview.snapshot, invoice_count: 1 },
            capabilities: { economic_actions: ['NO_RETURN'], fiscal_actions: ['RECTIFICATION_COMPLETED'] }
        }, async (url, body) => url.endsWith('sifBaixa.php')
            ? [200, { ok: true, can_apply_academic: true, decision: body.decision }]
            : [200, { ok: true, state: 'COMPLETED' }], async (page, calls) => {
            await page.fill('#motiu-baixa', 'Approved cancellation');
            await page.fill('#sif-baixa-economic-reason', 'No funds');
            await page.fill('#sif-baixa-rectifying-invoice', 'rectifying-invoice');
            await page.fill('#sif-baixa-classification-event', 'approved-classification');
            await page.click('.confirma-baixa');
            await page.waitForFunction(() => document.querySelector('#sif-baixa-status').classList.contains('alert-success'));
            assert.equal(calls[1].body.decision.uuid_rectifying_invoice, 'rectifying-invoice');
            assert.equal(calls[1].body.decision.classification_event_uuid, 'approved-classification');
        });
        await scenario('Ordinary cancellation sends one economic operation then academic completion', preview,
            async (url, body) => url.endsWith('sifBaixa.php')
                ? [200, { ok: true, can_apply_academic: true, decision: body.decision }]
                : [200, { ok: true, state: 'COMPLETED' }],
            async (page, calls) => {
                await page.fill('#motiu-baixa', 'Approved cancellation');
                await page.fill('#sif-baixa-economic-reason', 'No collected funds');
                await page.click('.confirma-baixa');
                await page.waitForFunction(() => document.querySelector('#sif-baixa-status').classList.contains('alert-success'));
                assert.equal(calls.length, 3);
                assert.equal(calls[1].body.decision.administrative_reason, 'Approved cancellation');
                assert.equal(calls[2].body.motiu, 'Approved cancellation');
                assert.equal(calls[2].body.suppress_student_notification, false);
            });
        await scenario('Review-required economic result never invokes academic endpoint', preview,
            async () => [200, { ok: true, can_apply_academic: false, state: 'REVIEW_REQUIRED' }],
            async (page, calls) => {
                await page.fill('#motiu-baixa', 'Review cancellation');
                await page.fill('#sif-baixa-economic-reason', 'Review reason');
                await page.click('.confirma-baixa');
                await page.waitForFunction(() => document.querySelector('#sif-baixa-status').classList.contains('alert-warning'));
                assert.equal(calls.length, 2);
            });
        const frozen = { administrative_reason: 'Original reason', economic_action: 'CREDIT', credit_amount: '100.00', fiscal_action: 'NO_FISCAL_EFFECT' };
        await scenario('Reopened Moodle review reuses frozen decision and survives an uncertain finalizer', {
            ...preview, resume: true, state: 'ACADEMIC_REVIEW_REQUIRED', decision: frozen,
            snapshot: { ...preview.snapshot, available_funds: '100.00' },
            capabilities: { economic_actions: ['CREDIT'], fiscal_actions: ['NO_FISCAL_EFFECT'] }
        }, async (url, body, calls) => {
            if (url.endsWith('sifBaixa.php')) return [200, { ok: true, can_apply_academic: true, decision: frozen }];
            const finalizers = calls.filter(c => c.url.endsWith('confirmacioBaixaSif_DonarBaixa.php'));
            return finalizers.length === 1 ? [502, { ok: false, error: 'Synthetic response outage' }] : [200, { ok: true, state: 'COMPLETED' }];
        }, async (page, calls) => {
            assert.equal(await page.inputValue('#motiu-baixa'), 'Original reason');
            assert.equal(await page.isDisabled('#motiu-baixa'), true);
            assert.equal(await page.isDisabled('#sif-baixa-economic-action'), true);
            await page.click('.confirma-baixa');
            await page.waitForFunction(() => document.querySelector('#sif-baixa-status').classList.contains('alert-danger'));
            await page.click('.confirma-baixa');
            await page.waitForFunction(() => document.querySelector('#sif-baixa-status').classList.contains('alert-success'));
            const executions = calls.filter(c => c.body.action === 'execute');
            assert.equal(executions.length, 2);
            assert.deepEqual(executions[0].body.decision, frozen);
            assert.deepEqual(executions[1].body.decision, frozen);
        });
        await scenario('Concurrent clicks do not send duplicate in-flight commands', preview, async (url, body) => {
            await new Promise(resolve => setTimeout(resolve, 150));
            return url.endsWith('sifBaixa.php') ? [200, { ok: true, can_apply_academic: true, decision: body.decision }] : [200, { ok: true, state: 'COMPLETED' }];
        }, async (page, calls) => {
            await page.fill('#motiu-baixa', 'Approved');
            await page.fill('#sif-baixa-economic-reason', 'No funds');
            await page.evaluate(() => { const b = document.querySelector('.confirma-baixa'); b.click(); b.click(); });
            await page.waitForFunction(() => document.querySelector('#sif-baixa-status').classList.contains('alert-success'));
            assert.equal(calls.filter(c => c.body.action === 'execute').length, 1);
        });
        console.log('UC006 browser: ' + passed + ' PASS / 0 FAIL');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
