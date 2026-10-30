// Synthetic browser regression. Run: node sif/tests/browser/incident-panel.cjs
// Optional: PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=/usr/bin/chromium
const {chromium} = require('@playwright/test');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const path = require('node:path');
const panel = path.resolve(__dirname, '../../public/sif/incidencies');
const source = fs.readFileSync(path.join(panel, 'index.php'), 'utf8');
// Use the actual template and script; session/API are synthetic in this test.
const template = source.slice(source.lastIndexOf('<!doctype html>')).replace(/<\?php[\s\S]*?\?>/g, '')
    .replace(/<\?=[\s\S]*?\?>/g, '1').replace('data-atomic-recovery="1"', 'data-atomic-recovery="0"').replace('data-intranet-base="1"', 'data-intranet-base="https://intranet-pre.prisma.cat/intranet-dev"');
(async () => {
    const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH});
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let requests = [], failure = null, hold = null, status = 'OPEN';
    await page.route('https://pay-dev.prisma.cat/sif/incidencies/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith('app.js')) return route.fulfill({contentType:'text/javascript', body:fs.readFileSync(path.join(panel, 'app.js'), 'utf8')});
        if (url.pathname.endsWith('style.css')) return route.fulfill({contentType:'text/css', body:fs.readFileSync(path.join(panel, 'style.css'), 'utf8')});
        if (!url.pathname.endsWith('actions.php')) return route.fulfill({contentType:'text/html', body:template});
        const request = route.request().postDataJSON();
        let body = {ok:true};
        if (request.action === 'summary') body.summary = {};
        else if (request.action === 'list') body.incidents = [];
        else if (request.action === 'view') body = {ok:true, version:'a'.repeat(64), incident:{ID:1, ESTAT:status, SEVERITY:'MEDIUM'}, actions:[]};
        else {
            requests.push(request);
            assert.equal(route.request().headers()['x-csrf-token'], '1');
            if (hold) await hold;
            if (failure === 'network') return route.abort();
            if (failure === 'server') return route.fulfill({status:500, json:{ok:false, error:'Prova de fallada'}});
            if (failure === 'invalid') return route.fulfill({status:422, json:{ok:false, error:'Dades invàlides'}});
            if (request.action === 'resolve') status = 'RESOLVED';
            if (request.action === 'reopen') status = 'OPEN';
            body.incident_id = 1;
        }
        return route.fulfill({json:body});
    });
    try {
        await page.goto('https://pay-dev.prisma.cat/sif/incidencies/');
        await page.locator('#open-form [name=type]').fill('MANUAL_REVIEW');
        await page.locator('#open-form [name=message]').fill('Incidència sintètica');
        failure = 'network';
        await page.locator('#open-form button').click();
        await page.waitForFunction(() => !document.querySelector('#alert').classList.contains('hidden'));
        assert.equal(requests.length, 1);
        failure = null;
        await page.locator('#open-form button').click();
        await page.locator('#detail').waitFor({state:'visible'});
        assert.equal(requests.length, 2);
        assert.deepEqual(requests[0], requests[1]);
        assert.equal(await page.locator('#open-form [name=message]').inputValue(), '');
        console.log('PASS manual open, network feedback, stable retry, detail and reset');
        await page.locator('#evidence-form [name=evidence_ref]').fill('synthetic-reference');
        failure = 'server';
        await page.locator('#evidence-form button').click();
        await page.waitForFunction(() => document.querySelector('#alert').textContent.includes('Prova de fallada'));
        assert.equal(await page.locator('#evidence-form [name=evidence_ref]').inputValue(), 'synthetic-reference');
        failure = null;
        await page.locator('#evidence-form button').click();
        await page.waitForFunction(() => document.querySelector('#alert').textContent === 'Evidència registrada.');
        assert.deepEqual(requests[2], requests[3]);
        console.log('PASS evidence 500 retry, form preserved, success feedback');
        await page.locator('#assign-form [name=assignee_id]').fill('synthetic-manager');
        let release;
        hold = new Promise(resolve => {release = resolve;});
        await page.locator('#assign-form button').click();
        await page.waitForFunction(() => document.querySelector('#assign-form button').disabled);
        await page.locator('#assign-form').evaluate(form => form.dispatchEvent(new Event('submit', {cancelable:true})));
        assert.equal(requests.length, 5);
        release(); hold = null;
        await page.waitForFunction(() => !document.querySelector('#assign-form button').disabled);
        console.log('PASS concurrent submit blocked');
        await page.locator('#close-form [name=closure_criteria]').fill('Verified synthetic condition');
        await page.locator('#close-form [name=resolution_notes]').fill('Synthetic resolution');
        await page.locator('#close-form button').click();
        await page.waitForFunction(() => document.querySelector('#alert').textContent.includes('exigeix evidència'));
        assert.equal(requests.length, 5);
        await page.locator('#close-form [name=evidence_ref]').fill('verified-reference');
        await page.locator('#close-form button').click();
        await page.locator('#reopen-form').waitFor({state:'visible'});
        assert.equal(await page.locator('#assign-form').isVisible(), false);
        await page.locator('#reopen-form button').click();
        await page.locator('#assign-form').waitFor({state:'visible'});
        assert.equal(await page.locator('#reopen-form').isVisible(), false);
        assert.deepEqual(errors, []);
        console.log('PASS resolution evidence, closed/open action visibility, reopen, no JS errors');
    } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
