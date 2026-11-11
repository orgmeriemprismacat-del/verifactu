'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const source = fs.readFileSync(path.join(__dirname, '../public/js/uc111-secretaria.js'), 'utf8');
const actor = 'c'.repeat(64), csrf = 'a'.repeat(64);
const key = 'uc111:secretaria:' + actor;
let passed = 0;
function check(value, expected, label) { assert.deepEqual(value, expected, label); ++passed; }
function html(canWrite = true) {
    return `<!doctype html><meta charset="utf-8"><meta name="csrf-token-validar-docent-novell" content="${csrf}">
    <section id="uc111-secretaria" data-actor-scope="${actor}" data-can-write="${canWrite ? 1 : 0}">
    <button id="uc111-carregar">Actualitzar</button><button id="uc111-seguents" hidden>Següents</button>
    <output id="uc111-cua-estat"></output><ul id="uc111-cua"></ul><ul id="uc111-reintents" hidden></ul>
    <form id="uc111-consulta"><input id="uc111-id"><button>Consultar</button></form><output id="uc111-resum"></output>
    <div id="uc111-decisio" hidden><select id="uc111-sentit"><option value="">Selecciona</option><option value="1">Aprovar</option><option value="0">Denegar</option></select>
    <input id="uc111-acreditacio" type="checkbox"><button id="uc111-confirmar">Registrar decisió</button></div>
    <output id="uc111-missatge"></output></section><script>${source}</script>`;
}
async function fixture(browser, options = {}) {
    const context = await browser.newContext();
    const page = await context.newPage();
    const calls = [], reads = [];
    let state = 0;
    if (options.noStorage) await page.addInitScript(() => {
        Storage.prototype.setItem = function () { throw new Error('storage disabled'); };
    });
    function entry(id = '7') {
        const duplicate = id === '8';
        return { id_insc: id, name: duplicate ? 'Registre duplicat' : '<img src=x onerror=alert(1)> Prova',
            course: 'JASOM', edition: '2026-NOV', legacy_status: duplicate ? null : state,
            state: duplicate ? 'REVIEW_REQUIRED' : state === 0 ? 'PENDING' : state === 1 ? 'VALIDATED' : 'REJECTED',
            record_unambiguous: !duplicate, can_start_decision: !duplicate && state === 0 };
    }
    await page.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.pathname === '/') return route.fulfill({ status: 200, contentType: 'text/html', body: html(options.canWrite !== false) });
        const body = Object.fromEntries(new URLSearchParams(req.postData() || ''));
        if (url.pathname.endsWith('uc111NoviceQueue.php')) {
            reads.push({ body, headers: req.headers() });
            const result = body.action === 'detail' ? { entry: entry(body.idInsc) }
                : { entries: [...(state === 0 ? [entry()] : []), entry('8')], has_more: false, next_after: null };
            return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ok: true, result, can_decide: true }) });
        }
        if (url.pathname.endsWith('sendMsgValidatProfessorNovell.php')) {
            calls.push(body);
            state = body.verificat === '1' ? 1 : 2;
            if (options.failFirst && calls.length === 1) return route.fulfill({ status: 503, contentType: 'application/json', body: '{"ok":false}' });
            if (options.delay) await new Promise(resolve => setTimeout(resolve, 200));
            return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ok: true,
                idInsc: options.mismatch ? '999' : body.idInsc, requestId: body.requestId,
                status: calls.length > 1 ? 'ALREADY_APPLIED' : 'APPLIED', notification_queued: true }) });
        }
        return route.abort();
    });
    await page.goto('https://intranet-dev.prisma.cat/');
    await page.locator('#uc111-cua button').first().waitFor();
    return { context, page, calls, reads };
}
async function choose(page, value = '1') {
    await page.locator('#uc111-cua button').first().click();
    await page.locator('#uc111-decisio').waitFor({ state: 'visible' });
    await page.selectOption('#uc111-sentit', value);
    await page.check('#uc111-acreditacio');
}

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless: true, args: ['--no-sandbox'] });
    try {
        const first = await fixture(browser, { failFirst: true });
        const { page, calls, reads } = first;
        check(await page.locator('#uc111-cua img').count(), 0, 'server metadata is rendered as text, never HTML');
        check(reads[0].body.csrfToken, csrf, 'queue uses dedicated novice CSRF');
        check(reads[0].headers['x-requested-with'], 'XMLHttpRequest', 'queue marks same-origin AJAX');
        await choose(page);
        await page.click('#uc111-confirmar');
        await page.waitForFunction(() => document.querySelector('#uc111-missatge').textContent.includes('No s’ha pogut confirmar'));
        check(calls.length, 1, 'one decision attempt');
        check(await page.isDisabled('#uc111-sentit'), true, 'ambiguous decision cannot change direction');
        const stored = await page.evaluate(k => JSON.parse(sessionStorage.getItem(k)), key);
        check(stored['7'].requestId, calls[0].requestId, 'request persisted before ambiguous response');
        check(calls[0].responseFormat, 'json', 'decision asks for correlated success envelope');
        await page.reload();
        await page.locator('#uc111-reintents button').waitFor();
        check(await page.locator('#uc111-cua button').count(), 1, 'committed WEB row leaves pending queue');
        await page.click('#uc111-reintents button');
        await page.locator('#uc111-decisio').waitFor({ state: 'visible' });
        check(await page.inputValue('#uc111-sentit'), '1', 'reload restores same decision for finalized WEB row');
        await page.check('#uc111-acreditacio');
        await page.click('#uc111-confirmar');
        await page.waitForFunction(() => document.querySelector('#uc111-missatge').textContent.includes('Decisió registrada'));
        check(calls.length, 2, 'explicit retry after reload');
        check(calls[1].requestId, calls[0].requestId, 'same durable request across reload');
        check(calls[1].verificat, calls[0].verificat, 'same direction across reload');
        check(await page.evaluate(k => JSON.parse(sessionStorage.getItem(k))['7'] || null, key), null, 'successful checkpoint clears pending');
        await page.locator('#uc111-cua button').first().click();
        await page.waitForFunction(() => document.querySelector('#uc111-resum').textContent.includes('Cal revisar'));
        check(await page.isVisible('#uc111-decisio'), false, 'duplicate records cannot start decision');
        await first.context.close();

        const readOnly = await fixture(browser, { canWrite: false });
        await readOnly.page.locator('#uc111-cua button').first().click();
        await readOnly.page.waitForFunction(() => document.querySelector('#uc111-resum').textContent.includes('JASOM'));
        check(await readOnly.page.isVisible('#uc111-decisio'), false, 'READ-only page does not offer write controls');
        await readOnly.page.evaluate(() => document.querySelector('#uc111-confirmar').click());
        check(readOnly.calls.length, 0, 'hidden-button synthetic click cannot cause write in READ-only UI');
        await readOnly.context.close();

        const mismatch = await fixture(browser, { mismatch: true });
        await choose(mismatch.page, '0');
        await mismatch.page.click('#uc111-confirmar');
        await mismatch.page.waitForFunction(() => document.querySelector('#uc111-missatge').textContent.includes('confirmació rebuda és incompleta'));
        check(await mismatch.page.evaluate(k => Object.keys(JSON.parse(sessionStorage.getItem(k))).length, key), 1, 'wrong enrollment success cannot clear recovery');
        check(await mismatch.page.isDisabled('#uc111-sentit'), true, 'mismatched success keeps decision locked');
        await mismatch.context.close();

        const storage = await fixture(browser, { noStorage: true });
        await choose(storage.page);
        await storage.page.click('#uc111-confirmar');
        await storage.page.waitForFunction(() => document.querySelector('#uc111-missatge').textContent.includes('no pot conservar'));
        check(storage.calls.length, 0, 'no mutation without preserving retry identity');
        await storage.context.close();

        const concurrent = await fixture(browser, { delay: true });
        await choose(concurrent.page);
        await concurrent.page.evaluate(() => { const button=document.querySelector('#uc111-confirmar'); button.click(); button.click(); });
        await concurrent.page.waitForFunction(() => document.querySelector('#uc111-missatge').textContent.includes('Decisió registrada'));
        check(concurrent.calls.length, 1, 'double click produces a single decision request');
        await concurrent.context.close();
        process.stdout.write(`PASS ${passed} UC111 browser assertions (Chromium, synthetic API; no live services)\n`);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
