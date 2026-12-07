'use strict';
// Real Chromium, real page markup/controller; API responses are synthetic fixtures.
const {chromium} = require('playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
    const root = path.join(__dirname, '..');
    const source = fs.readFileSync(path.join(root, 'alumnes-compensacio-saldo.php'), 'utf8');
    const html = source.slice(source.indexOf('<!doctype html>')).replace(/<\?= .*?\?>/g, value => value.includes('$today') ? '2026-10-27' : 'a'.repeat(64));
    const browser = await chromium.launch({executablePath: process.env.UC029A_CHROMIUM || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
    let checks = 0;
    const check = value => {assert.ok(value); checks++;};
    try {
        const page = await browser.newPage();
        const errors = []; page.on('pageerror', e => errors.push(e.message));
        let draft = null, prepareCount = 0, confirmCount = 0, failInitial = false;
        const calls = [];
        await page.route('https://intranet.test/**', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/alumnes-compensacio-saldo.php') return route.fulfill({contentType: 'text/html', body: html});
            if (url.pathname.startsWith('/js/') || url.pathname.startsWith('/css/')) return route.fulfill({contentType: url.pathname.startsWith('/js/') ? 'application/javascript' : 'text/css', body: fs.readFileSync(path.join(root, 'public', url.pathname), 'utf8')});
            if (url.pathname !== '/ajax/alumnes/compensarSaldo.php') throw new Error('Unexpected browser request: ' + url.pathname);
            const body = route.request().postDataJSON(); calls.push(body);
            check(route.request().headers()['x-csrf-token'] === 'a'.repeat(64));
            check(route.request().headers()['x-requested-with'] === 'XMLHttpRequest');
            if (failInitial) return route.fulfill({status: 503, json: {ok: false}});
            if (body.action === 'prepare') {
                prepareCount++;
                check(body.amount === '20.00'); check(body.target_enrollment_id === '20'); check(body.uuid_credit === '11111111-1111-4111-8111-111111111111');
                draft = {id: 'draft-' + prepareCount, status: 'PREPARED', preview: {
                    holder_name: '<img src=x onerror=alert(1)>', holder_tax_id: '12345678Z', source_type: 'BAIXA',
                    import_disponible: '80.00', num_visible: 'A2026/1', invoice_outstanding: '120.00', amount: '20.00',
                    movement_date: '2026-10-27 00:00:00', notes: 'Notes de prova',
                    target_enrollment_id: 20, review_after: '2020-01-01', review_required: true
                }};
            } else if (body.action === 'confirm') {
                confirmCount++; check(body.draft_id === draft.id); check(body.confirmed === true);
                if (confirmCount === 1) { draft.status = 'UNCERTAIN'; return route.abort('failed'); }
                draft.status = 'CONFIRMED'; draft.result = {uuid_payment: '33333333-3333-4333-8333-333333333333', import_disponible: '60.00'};
            } else if (body.action === 'reset') draft = null;
            return route.fulfill({json: {ok: true, draft}});
        });
        await page.goto('https://intranet.test/alumnes-compensacio-saldo.php');
        await page.waitForFunction(() => !document.getElementById('uc029a-fields').disabled);
        async function fill() {
            await page.locator('[name=uuid_credit]').fill('11111111-1111-4111-8111-111111111111');
            await page.locator('[name=uuid_factura]').fill('22222222-2222-4222-8222-222222222222');
            await page.locator('[name=amount]').fill('20.00'); await page.locator('[name=target_enrollment_id]').fill('20');
            await page.getByRole('button', {name: 'Revisar compensació', exact: true}).click();
            await page.locator('#uc029a-review').waitFor({state: 'visible'});
        }
        await fill();
        check(await page.locator('#uc029a-confirm').isDisabled());
        check(await page.locator('#uc029a-old-credit').isVisible());
        check((await page.locator('#uc029a-summary').innerText()).includes('<img src=x'));
        check(await page.locator('#uc029a-summary img').count() === 0);
        check(confirmCount === 0);
        await page.locator('#uc029a-ack').check(); await page.locator('#uc029a-confirm').click();
        await page.waitForFunction(() => !document.getElementById('uc029a-resume').disabled && !document.getElementById('uc029a-resume').hidden);
        check(await page.locator('#uc029a-reset').isDisabled());
        check(await page.locator('[name=amount]').isDisabled());
        await page.reload(); await page.locator('#uc029a-resume').waitFor({state: 'visible'});
        check(confirmCount === 1); check(prepareCount === 1);
        await page.locator('#uc029a-resume').click();
        await page.waitForFunction(() => document.getElementById('uc029a-notice').textContent === 'Compensació confirmada.');
        check((await page.locator('#uc029a-result').innerText()).includes('60.00'));
        check(calls.filter(c => c.action === 'confirm').every(c => c.draft_id === 'draft-1'));
        await page.locator('#uc029a-reset').click();
        await page.waitForFunction(() => !document.getElementById('uc029a-fields').disabled);
        await fill(); check(prepareCount === 2);
        await page.locator('#uc029a-ack').check(); await page.locator('#uc029a-confirm').click();
        await page.waitForFunction(() => document.getElementById('uc029a-notice').textContent === 'Compensació confirmada.');
        check(calls.filter(c => c.action === 'confirm').at(-1).draft_id === 'draft-2');
        failInitial = true; await page.reload();
        await page.waitForFunction(() => document.getElementById('uc029a-notice').textContent.includes('No s’ha pogut'));
        check(await page.locator('[name=amount]').isDisabled());
        check(errors.length === 0);
        console.log(checks + ' browser checks passed; real Chromium, fixture API, no financial writes');
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
