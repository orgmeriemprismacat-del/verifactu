/* Actual production UI, synthetic HTTP transport. No backend/SIF claim. */
const {chromium} = require(process.env.UC130_PLAYWRIGHT_MODULE || 'playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({executablePath: process.env.UC130_CHROMIUM || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
    const page = await browser.newPage({viewport: {width: 1200, height: 900}});
    page.setDefaultTimeout(10000);
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.route('https://intranet.test/', route => route.fulfill({contentType: 'text/html', body: '<html lang="ca"><meta charset="utf-8"><div id="uc130-app"><nav id="uc130-nav"></nav><div id="uc130-notice" hidden tabindex="-1"></div><div id="uc130-view"></div></div><script type="application/json" id="uc130-config">{"api_url":"https://intranet.test/api","csrf_token":"session-csrf","uc107_url":"/uc130-enrollment.php"}</script><dialog id="uc130-confirm-dialog"><form method="dialog"><div id="uc130-confirm-summary"></div><button value="cancel">Tornar a revisar</button><button value="confirm">Confirmar conjuntament</button></form></dialog></html>'}));
    await page.goto('https://intranet.test/');
    await page.addStyleTag({content: fs.readFileSync(path.join(__dirname, '../css/uc130-groups.css'), 'utf8')});
    await page.evaluate(() => {
        const line = id => ({id_insc: id, display_name: 'Alumne ' + id, course_edition: 'Edició exacta ' + id, commercial_cents: 8000,
            current_cents: 8000, candidate_cents: 8000, price_basis: 'tariff', web_amount_cents: 5000});
        window.dto = {group: {group_id: 'group-real', company_reference: 'company-real', label: 'Grup existent', commercial_version: 2,
            members: [line(1), line(2)]}, draft: null, preview: null, editor: {state: 'EDITABLE', can_edit: true}};
        window.associations = []; window.handoffs = []; window.requests = []; window.journals = {};
        window.academicIds = [1, 2, 4]; window.resumeUncertain = true; window.prepareUncertain = true;
        const ok = data => ({ok: true, status: 200, json: async () => ({data: structuredClone(data)})});
        const fail = (status, code, message) => ({ok: false, status, json: async () => ({error: {code, message}})});
        window.fetch = async (raw, options) => {
            const url = new URL(raw), command = options.method === 'POST' ? JSON.parse(options.body) : null;
            const action = command?.action ?? url.searchParams.get('action');
            requests.push({action, fields: command ?? Object.fromEntries(url.searchParams), headers: options.headers});
            if (action === 'search') return ok({groups: [{...dto.group, member_count: dto.group.members.length}], next_cursor: null});
            if (action === 'detail') return ok(dto);
            if (action === 'associations') return ok({associations});
            if (action === 'payment_handoffs') return ok({handoffs});
            if (action === 'payment') return ok({coverage: {state: dto.editor.state, balance_verified: false}, links: [{label: 'Circuit econòmic propietari', url: '/alumnes/pagaments/'}]});
            if (action === 'continuation_journal') return ok(journals[url.searchParams.get('request_id')] ?? {state: 'NOT_FOUND'});
            if (action === 'association_register') {
                const association = {association_id: 'assoc-1', group_id: dto.group.group_id, enrollment_id: command.enrollment_id,
                    state: 'READY', effective: false, register_request_id: command.request_id, last_error: '<img src=x onerror=alert(1)>'};
                associations = [association]; const result = {association}; journals[command.request_id] = {state: 'COMMITTED', result}; return ok(result);
            }
            if (action === 'association_resume') {
                const association = associations[0];
                association.last_stage_request_id = command.request_id;
                if (resumeUncertain) {
                    association.state = 'REVIEW'; association.last_error = 'UC107_ASSOCIATION_REVIEW';
                    journals[command.request_id] = {state: 'COMMITTED', result: {association}};
                    return fail(503, 'UC107_ASSOCIATION_REVIEW', 'Cal comprovar el resultat de l’adscripció.');
                }
                association.state = 'STAGED'; association.last_error = null;
                dto.draft = {draft_id: 'draft-uc107', draft_version: 1, payload_hash: 'a'.repeat(64), enrollment_ids: [1, 2, 4], lines: [line(1), line(2), line(4)]};
                dto.preview = {complete: true, before_total_cents: 16000, after_total_cents: 24000, changes: []};
                const result = {association, detail: dto}; journals[command.request_id] = {state: 'COMMITTED', result}; return ok(result);
            }
            if (action === 'payment_prepare') {
                const handoff = {handoff_id: 'handoff-1', group_id: dto.group.group_id, commercial_version: dto.group.commercial_version,
                    enrollment_ids: command.enrollment_ids, state: 'QUEUED', total_cents: command.enrollment_ids.length * 8000,
                    payload_hash: 'b'.repeat(64), recipient_reference: 'server-recipient', request_id: command.request_id,
                    owner_snapshot_verified: false, payment_authorized: false};
                handoffs = [handoff]; const result = {handoff}; journals[command.request_id] = {state: 'COMMITTED', result};
                if (prepareUncertain) throw new Error('Synthetic connection loss after durable preparation');
                return ok(result);
            }
            if (action === 'payment_verify') {
                const handoff = handoffs[0];
                if (command.owner_intent_uuid === 'wrong-owner-intent') {
                    handoff.state = 'REVIEW'; return fail(409, 'UC130_OWNER_SNAPSHOT_MISMATCH', 'La instantània econòmica no coincideix.');
                }
                handoff.state = 'ACKNOWLEDGED'; handoff.owner_intent_uuid = command.owner_intent_uuid; handoff.owner_snapshot_verified = true;
                const result = {handoff}; journals[command.request_id] = {state: 'COMMITTED', result}; return ok(result);
            }
            return fail(422, 'UNKNOWN_FIXTURE_ACTION', 'Acció inesperada: ' + action);
        };
    });
    await page.addScriptTag({content: fs.readFileSync(path.join(__dirname, '../js/uc130-groups.js'), 'utf8')});
    let checks = 0;
    const check = condition => { assert.ok(condition, 'check ' + (checks + 1)); ++checks; };
    const idle = () => page.waitForFunction(() => document.getElementById('uc130-app').getAttribute('aria-busy') === 'false');
    await idle(); await page.getByRole('button', {name: 'Consultar', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Membres', exact: true}).click(); await idle();
    await page.locator('#uc130-association-form [name=enrollment_id]').fill('4');
    await page.getByRole('button', {name: 'Registrar matrícula UC-107', exact: true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('Preparada per incorporar'));
    check(await page.locator('#uc130-view img').count() === 0);
    let post = await page.evaluate(() => requests.filter(r => r.fields.action === 'association_register').at(-1));
    check(post.fields.enrollment_id === 4 && post.fields.group_id === 'group-real');
    check(post.headers['X-CSRF-Token'] === 'session-csrf' && typeof post.fields.request_id === 'string');
    check(!('actor' in post.fields) && !('receipt' in post.fields));
    await page.getByRole('button', {name: 'Reprendre adscripció', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Comprovar operació', exact: true}).count() === 1);
    check(await page.getByRole('button', {name: 'Registrar matrícula UC-107', exact: true}).isDisabled());
    const resumes = await page.evaluate(() => requests.filter(r => r.action === 'association_resume').length);
    await page.getByRole('button', {name: 'Comprovar operació', exact: true}).click(); await idle();
    check(await page.evaluate(() => requests.filter(r => r.action === 'association_resume').length) === resumes);
    post = await page.evaluate(() => requests.filter(r => r.action === 'continuation_journal').at(-1));
    check(post.fields.original_action === 'association_resume' && post.fields.action === 'continuation_journal');
    check((await page.locator('#uc130-view').innerText()).includes('Pendent de revisió'));
    check(await page.evaluate(() => academicIds.join(',')) === '1,2,4');
    await page.evaluate(() => { resumeUncertain = false; });
    await page.getByRole('button', {name: 'Reprendre adscripció', exact: true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('A l’esborrany, encara no efectiva'));
    check(await page.evaluate(() => dto.group.members.length === 2 && dto.draft.enrollment_ids.includes(4)));
    await page.getByRole('button', {name: 'Pagament', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).isDisabled());
    await page.evaluate(() => { dto.draft = null; dto.preview = null; });
    await page.getByRole('button', {name: 'Cerca', exact: true}).click();
    await page.getByRole('button', {name: 'Consultar', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Membres', exact: true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('Proposta anterior; adscripció pendent'));
    check(await page.getByRole('button', {name: 'Reprendre adscripció', exact: true}).isEnabled());
    await page.evaluate(() => { dto.draft = null; dto.preview = null; dto.editor = {state: 'LOCKED', can_edit: false}; });
    await page.getByRole('button', {name: 'Cerca', exact: true}).click();
    await page.getByRole('button', {name: 'Consultar', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Preparar pagament', exact: true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('Editor bloquejat pel primer cobrament confirmat'));
    check(await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).isEnabled());
    check(await page.getByRole('link', {name: 'Circuit econòmic propietari', exact: true}).count() === 1);
    await page.locator('#uc130-payment-prepare-form input[value="2"]').uncheck();
    await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Comprovar operació', exact: true}).count() === 1);
    post = await page.evaluate(() => requests.filter(r => r.action === 'payment_prepare').at(-1));
    check(post.fields.enrollment_ids.join(',') === '1');
    check(!('recipient_reference' in post.fields) && !('cents' in post.fields) && !('owner_snapshot_verified' in post.fields));
    const prepares = await page.evaluate(() => requests.filter(r => r.action === 'payment_prepare').length);
    await page.getByRole('button', {name: 'Comprovar operació', exact: true}).click(); await idle();
    check(await page.evaluate(() => requests.filter(r => r.action === 'payment_prepare').length) === prepares);
    check((await page.locator('#uc130-view').innerText()).includes('Preparació pendent del circuit econòmic'));
    check((await page.locator('#uc130-view').innerText()).includes('no acredita pagament ni autoritza un càrrec'));
    await page.locator('#uc130-payment-verify-form [name=owner_intent_uuid]').fill('wrong-owner-intent');
    await page.getByRole('button', {name: 'Verificar instantània econòmica', exact: true}).click(); await idle();
    check(await page.evaluate(() => handoffs[0].state === 'REVIEW' && handoffs[0].owner_snapshot_verified === false));
    await page.locator('#uc130-payment-verify-form [name=owner_intent_uuid]').fill('00000000-0000-4000-a000-000000000001');
    await page.getByRole('button', {name: 'Verificar instantània econòmica', exact: true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('Instantània verificada pel circuit econòmic'));
    check(await page.evaluate(() => handoffs[0].payment_authorized === false));
    check((await page.locator('#uc130-notice').innerText()).includes('no acredita cap pagament ni autoritza un càrrec'));
    await page.evaluate(() => { handoffs[0].owner_snapshot_verified = false; handoffs[0].verification_state = 'REVIEW'; handoffs[0].stale_commercial_version = true; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check((await page.locator('[aria-label="Preparacions comercials de pagament"] .badge').innerText()) === 'REVIEW');
    check((await page.locator('#uc130-view').innerText()).includes('Verificació pendent de revisió'));
    check(await page.evaluate(() => requests.filter(r => r.fields?.action).every(r => !/charge|invoice|enroll_create/.test(r.action))));
    await page.setViewportSize({width: 390, height: 844});
    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    check(errors.length === 0);
    console.log(JSON.stringify({checks, failed: 0, scope: 'Production continuation UI with fixture transport only; no backend/UC107/SIF operation', pageErrors: errors}, null, 2));
    await browser.close();
})().catch(error => { console.error(error); process.exit(1); });
