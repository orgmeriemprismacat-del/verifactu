'use strict';

// Real PHP/session/HMAC/CSRF/MySQL test. The caller starts a test-only server
// backed by a dedicated sif_test* database; no route or response is mocked.
const {chromium} = require('@playwright/test');
const {createHmac, randomUUID} = require('node:crypto');
const assert = require('node:assert/strict');
function localOrigin(value) {
    const url = new URL(value);
    assert.equal(url.protocol, 'http:');
    assert.ok(['127.0.0.1', 'localhost'].includes(url.hostname), 'HTTP tests require loopback');
    assert.equal(url.username + url.password + url.search + url.hash, '');
    assert.equal(url.pathname, '/');
    return url.origin;
}
const origin = localOrigin(process.env.UC008_HTTP_TEST_ORIGIN);
const unavailableOrigin = localOrigin(process.env.UC008_HTTP_UNAVAILABLE_ORIGIN);
const key = process.env.SIF_PANEL_LAUNCH_KEY_ID || 'uc008-http-test-key';
const secret = process.env.SIF_PANEL_LAUNCH_SECRET || 'uc008-synthetic-http-secret';
const launchPath = '/sif/incidencies/';
const endpoint = launchPath + 'actions.php';
const signed = (actor, roles, timestamp = Math.floor(Date.now() / 1000)) => {
    const requestId = randomUUID();
    const canonicalRoles = [...new Set(roles)].sort().join(',');
    const canonical = ['SIF_PANEL_LAUNCH', 'POST', launchPath, String(timestamp), requestId, actor, canonicalRoles].join('\n');
    return {key_id:key, timestamp:String(timestamp), request_id:requestId, actor_id:actor, roles:canonicalRoles,
        signature:createHmac('sha256', secret).update(canonical).digest('hex')};
};
let passed = 0;
const check = async (name, fn) => {await fn(); passed++; console.log('PASS ' + name);};
(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH});
    const manager = await browser.newContext();
    const reader = await browser.newContext();
    const anonymous = await browser.newContext();
    const page = await manager.newPage();
    const readerPage = await reader.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const requests = [];
    page.on('request', request => {
        if (request.url() === origin + endpoint && request.method() === 'POST') {
            requests.push(request.postDataJSON());
        }
    });
    const send = async (context, csrf, payload, base = origin) => {
        const response = await context.request.post(base + endpoint, {data:payload, headers:{'X-CSRF-Token':csrf}});
        return {status:response.status(), body:await response.json(), headers:response.headers()};
    };
    let csrf, readerCsrf, id, originalOpen, originalResolve;
    try {
        await check('anonymous request rejected before any mutation', async () => {
            const result = await send(anonymous, '', {action:'open'});
            assert.equal(result.status, 401);
        });
        await check('GET actions rejected', async () => {
            assert.equal((await manager.request.get(origin + endpoint)).status(), 405);
        });
        await check('expired and tampered signed launches rejected', async () => {
            for (const form of [signed('expired', ['SIF_ADMIN'], Math.floor(Date.now()/1000)-3600),
                {...signed('legitimate', ['SIF_ADMIN']), actor_id:'tampered'}]) {
                assert.equal((await anonymous.request.post(origin + launchPath, {form,maxRedirects:0})).status(), 401);
            }
        });
        await check('manager signed launch establishes protected session cookie', async () => {
            const form = signed('http-manager', ['SIF_ADMIN']);
            const response = await manager.request.post(origin + launchPath, {form,maxRedirects:0});
            assert.equal(response.status(), 303);
            assert.equal(response.headers().location, launchPath);
            const cookies = await manager.cookies();
            const cookie = cookies.find(item => item.name === 'SIFPANELSESSID');
            assert.ok(cookie); assert.equal(cookie.httpOnly, true);
            assert.equal(cookie.sameSite, 'Strict'); assert.equal(cookie.path, '/sif/');
            assert.equal((await manager.request.post(origin + launchPath, {form,maxRedirects:0})).status(), 409);
            await page.goto(origin + launchPath);
            await page.locator('#open-form').waitFor();
            csrf = await page.locator('#incident-app').getAttribute('data-csrf');
            assert.match(csrf, /^[0-9a-f]{64}$/);
        });
        await check('read-only launch renders no management form', async () => {
            assert.equal((await reader.request.post(origin + launchPath,
                {form:signed('http-reader', ['AUDITOR_FISCAL']), maxRedirects:0})).status(), 303);
            await readerPage.goto(origin + launchPath);
            readerCsrf = await readerPage.locator('#incident-app').getAttribute('data-csrf');
            assert.equal(await readerPage.locator('#open-form').count(), 0);
            assert.equal(await readerPage.locator('#assign-form').count(), 0);
            assert.equal((await send(reader, readerCsrf, {action:'summary'})).status, 200);
        });
        await check('CSRF failure and forged browser role cannot open', async () => {
            assert.equal((await send(manager, 'invalid', {action:'open'})).status, 403);
            const result = await send(reader, readerCsrf, {action:'open', actor_id:'http-manager', roles:['SIF_ADMIN'],
                type:'HTTP_TEST', message:'forged role', correlation_id:randomUUID(), idempotency_key:randomUUID()});
            assert.equal(result.status, 403);
        });
        await check('malformed JSON rejected with validation status', async () => {
            const response = await manager.request.post(origin + endpoint,
                {data:'{',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf}});
            assert.equal(response.status(), 422);
        });
        await check('manual form creates actual incident and OPEN journal', async () => {
            await page.locator('#open-form [name=type]').fill('HTTP_TEST');
            await page.locator('#open-form [name=message]').fill('Synthetic HTTP incident');
            await page.locator('#open-form button').click();
            await page.waitForFunction(() => document.querySelector('#alert').textContent === 'Incidència oberta.');
            id = Number((await page.locator('#detail-id').textContent()).replace('#',''));
            assert.ok(id > 0);
            originalOpen = requests.find(item => item.action === 'open');
            const result = await send(manager, csrf, {action:'view',incident_id:id});
            assert.equal(result.body.actions.length, 1);
            assert.equal(result.body.actions[0].ACTION_TYPE, 'OPEN');
            assert.equal(result.body.actions[0].ACTOR_ID, 'http-manager');
            assert.equal(result.body.actions[0].ACTOR_ROLE, 'SIF_ADMIN');
        });
        await check('same open command reuses identity; changed payload conflicts', async () => {
            const replay = await send(manager, csrf, originalOpen);
            assert.equal(replay.status, 200); assert.equal(replay.body.reused, true);
            assert.equal(replay.body.incident_id, id);
            assert.equal((await send(manager, csrf, {...originalOpen,message:'Changed message'})).status, 409);
        });
        await check('actual assignment and evidence recorded from browser forms', async () => {
            await page.locator('#assign-form [name=assignee_id]').fill('synthetic-staff');
            await page.locator('#assign-form button').click();
            await page.waitForFunction(() => document.querySelector('#alert').textContent === 'Assignació registrada.');
            await page.locator('#evidence-form [name=evidence_ref]').fill('synthetic-proof');
            await page.locator('#evidence-form button').click();
            await page.waitForFunction(() => document.querySelector('#alert').textContent === 'Evidència registrada.');
            const result = await send(manager, csrf, {action:'view',incident_id:id});
            assert.equal(result.body.incident.ESTAT, 'IN_PROGRESS');
            assert.deepEqual(result.body.actions.map(item => item.ACTION_TYPE), ['OPEN','ASSIGN','ADD_EVIDENCE']);
        });
        await check('resolution persists criterion/evidence; changed criterion conflicts', async () => {
            await page.locator('#close-form [name=closure_criteria]').fill('Verified synthetic proof');
            await page.locator('#close-form [name=resolution_notes]').fill('Synthetic resolution');
            await page.locator('#close-form [name=evidence_ref]').fill('synthetic-proof');
            await page.locator('#close-form button').click();
            await page.waitForFunction(() => document.querySelector('#alert').textContent === 'Expedient tancat.');
            originalResolve = requests.find(item => item.action === 'resolve');
            const result = await send(manager, csrf, {action:'view',incident_id:id});
            assert.equal(result.body.incident.ESTAT, 'RESOLVED');
            assert.equal(result.body.incident.CLOSURE_CRITERIA, 'Verified synthetic proof');
            assert.equal((await send(manager, csrf, {...originalResolve,closure_criteria:'Changed criterion'})).status, 409);
            assert.equal((await send(manager, csrf, originalResolve)).body.reused, true);
        });
        await check('reopen rejects stale resolution replay and preserves OPEN', async () => {
            await page.locator('#reopen-form button').click();
            await page.waitForFunction(() => document.querySelector('#alert').textContent === 'Incidència reoberta.');
            assert.equal((await send(manager, csrf, originalResolve)).status, 409);
            const result = await send(manager, csrf, {action:'view',incident_id:id});
            assert.equal(result.body.incident.ESTAT, 'OPEN');
            assert.equal(result.body.actions.length, 5);
        });
        await check('panel requires the viewed version for a new mutation', async () => {
            const result=await send(manager,csrf,{action:'assign',incident_id:id,
                assignee_id:'synthetic-staff',reason_code:'TRIAGE',
                correlation_id:randomUUID(),idempotency_key:randomUUID()});
            assert.equal(result.status,422);
            assert.equal((await send(manager,csrf,{action:'view',incident_id:id})).body.actions.length,5);
        });
        await check('stale browser decision conflicts until explicit refresh', async () => {
            const viewed=(await send(manager,csrf,{action:'view',incident_id:id})).body;
            const evidence={action:'evidence',incident_id:id,expected_version:viewed.version,
                reason_code:'NEW_INFORMATION',evidence:{reference:'other-manager-proof'},
                correlation_id:randomUUID(),idempotency_key:randomUUID()};
            assert.equal((await send(manager,csrf,evidence)).status,200);
            assert.equal((await send(manager,csrf,evidence)).body.reused,true);
            await page.locator('#assign-form [name=assignee_id]').fill('stale-tab-manager');
            await page.locator('#assign-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent.includes('Incident changed'));
            assert.equal(await page.locator('#assign-form [name=assignee_id]').inputValue(),'stale-tab-manager');
            assert.equal((await send(manager,csrf,{action:'view',incident_id:id})).body.actions.length,6);
            await Promise.all([
                page.waitForResponse(r=>r.url()===origin+endpoint && r.request().postDataJSON()?.action==='view'),
                page.locator('#refresh').click()
            ]);
            await page.waitForLoadState('networkidle');
            await page.locator('#assign-form [name=assignee_id]').fill('refreshed-tab-manager');
            await page.locator('#assign-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent==='Assignació registrada.');
            const current=(await send(manager,csrf,{action:'view',incident_id:id})).body;
            assert.equal(current.incident.ASSIGNED_TO,'refreshed-tab-manager');
            assert.equal(current.actions.length,7);
        });
        await check('reader sees journal without idempotency keys or hashes', async () => {
            const result = await send(reader, readerCsrf, {action:'view',incident_id:id});
            assert.equal(result.status, 200);
            for (const row of [result.body.incident,...result.body.actions]) {
                for (const field of ['IDEMPOTENCY_KEY','IDEMPOTENCY_PAYLOAD_HASH','PAYLOAD_HASH']) assert.equal(field in row, false);
            }
        });
        await check('unexpected database failure is redacted with 503', async () => {
            const result = await send(manager, csrf, {action:'summary'}, unavailableOrigin);
            assert.equal(result.status, 503);
            assert.equal(result.body.ok, false);
            assert.doesNotMatch(JSON.stringify(result.body), /SQLSTATE|sif_test_uc008_missing|PDO|mysql|Access denied|Unknown database/i);
        });
        await check('responses prohibit caching of authenticated incident data', async () => {
            const result = await send(manager, csrf, {action:'view',incident_id:id});
            assert.match(result.headers['cache-control'] || '', /no-store/);
        });
        await check('logout needs CSRF and invalidates real session', async () => {
            assert.equal((await send(manager, 'invalid', {action:'logout'})).status, 403);
            assert.equal((await send(manager, csrf, {action:'summary'})).status, 200);
            assert.equal((await send(manager, csrf, {action:'logout'})).status, 200);
            assert.equal((await send(manager, csrf, {action:'summary'})).status, 401);
        });
        await check('actual page has no uncaught JavaScript errors', async () => assert.deepEqual(errors, []));
        console.log(`${passed} HTTP/browser checks passed; real PHP/session/HMAC/CSRF/MySQL; synthetic data only`);
    } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
