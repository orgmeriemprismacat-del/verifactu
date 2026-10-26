/* Production controller + synthetic owner transport. No real SIF/bank/email. */
const {chromium} = require(process.env.UC130_PLAYWRIGHT_MODULE || 'playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({executablePath: process.env.UC130_CHROMIUM || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
    const page = await browser.newPage({viewport: {width: 1200, height: 900}});
    page.setDefaultTimeout(10000);
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.route('https://intranet.test/', route => route.fulfill({contentType: 'text/html', body: '<html lang="ca"><meta charset="utf-8"><div id="uc130-app"><nav id="uc130-nav"></nav><div id="uc130-notice" hidden tabindex="-1"></div><div id="uc130-view"></div></div><script type="application/json" id="uc130-config">{"api_url":"https://intranet.test/api","csrf_token":"csrf-owner-fixture"}</script><dialog id="uc130-confirm-dialog"><form method="dialog"><div id="uc130-confirm-summary"></div></form></dialog></html>'}));
    await page.goto('https://intranet.test/');
    await page.addStyleTag({content: fs.readFileSync(path.join(__dirname, '../css/uc130-groups.css'), 'utf8')});
    const installFixture = () => page.evaluate(() => {
        const line = id => ({id_insc: id, display_name: 'Alumne ' + id, course_edition: 'Curs 1', commercial_cents: 8000, price_basis: 'tariff'});
        window.dto = {group: {group_id: 'group-owner', commercial_version: 2, label: 'Grup confirmat', company_reference: 'company-1', members: [line(1), line(2)]},
            draft: null, editor: {state: 'LOCKED', can_edit: false}};
        window.requests = []; window.handoffs = []; window.receipts = []; window.journals = {};
        window.consentAttempts = 0; window.consumeAttempts = 0; window.checkoutAvailable = true; window.reviewHardReject = false;
        const ok = data => ({ok: true, status: 200, json: async () => ({data: structuredClone(data)})});
        const fail = () => ({ok: false, status: 503, json: async () => ({error: {code: 'UC130_OWNER_REVIEW', message: 'Cal conciliar el resultat econòmic.'}})});
        window.fetch = async (raw, options) => {
            const url = new URL(raw), fields = options.method === 'POST' ? JSON.parse(options.body) : Object.fromEntries(url.searchParams);
            const action = fields.action;
            requests.push({action, fields, headers: options.headers});
            if (action === 'search') return ok({groups: [{...dto.group, member_count: 2}]});
            if (action === 'detail') return ok(dto);
            if (action === 'payment') return ok({coverage: {state: 'LOCKED', balance_verified: false}});
            if (action === 'payment_handoffs') return ok({handoffs});
            if (action === 'payment_checkout') return checkoutAvailable ? ok({enabled: true, handoffs: receipts, payment_authorized: false}) : fail();
            if (action === 'continuation_journal') return ok(journals[fields.request_id] ?? {state: 'REVIEW', retry_same_request_id: true});
            if (action === 'payment_consent') {
                consentAttempts++;
                if (consentAttempts === 1) { journals[fields.request_id] = {state: 'REVIEW', retry_same_request_id: true}; return fail(); }
                const result = {enrollment_ids: fields.enrollment_ids, consent_uuid: 'server-consent', payment_authorized: false};
                journals[fields.request_id] = {state: 'COMMITTED', result}; return ok(result);
            }
            if (action === 'payment_prepare') {
                if (reviewHardReject) return {ok: false, status: 409, json: async () => ({error: {code: 'UC130_HANDOFF_IN_REVIEW', message: 'Preparació bloquejada.'}})};
                // Emulate a stale COMMITTED result while the current handoff is REVIEW.
                if (handoffs[0]?.state === 'REVIEW') return ok({handoff: {...handoffs[0], state: 'QUEUED'}});
                const handoff = {handoff_id: 'handoff-owner', commercial_version: 2, enrollment_ids: fields.enrollment_ids,
                    state: 'QUEUED', total_cents: 8000, payment_authorized: false};
                handoffs = [handoff]; return ok({handoff});
            }
            if (action === 'payment_consume') {
                consumeAttempts++;
                if (consumeAttempts === 1) { journals[fields.request_id] = {state: 'REVIEW', retry_same_request_id: true}; return fail(); }
                const result = {handoff_id: fields.handoff_id, state: 'OWNER_PREPARED', payment_authorized: false,
                    owner_intents: [{id_insc: 1, uuid_intent: '00000000-0000-4000-a000-000000000001', commercial_cents: 8000,
                        requested_cents: 4000, status: '<img src=x onerror=alert(1)>', launch_url: 'javascript:alert(1)'}],
                    launch_url: 'https://pay.test/owner-prepared'};
                receipts = [result]; journals[fields.request_id] = {state: 'COMMITTED', result}; return ok(result);
            }
            throw new Error('Unexpected fixture action: ' + action);
        };
    });
    await installFixture();
    await page.addScriptTag({content: fs.readFileSync(path.join(__dirname, '../js/uc130-groups.js'), 'utf8')});
    let checks = 0;
    const check = condition => { assert.ok(condition, 'check ' + (checks + 1)); checks++; };
    const idle = () => page.waitForFunction(() => document.getElementById('uc130-app').getAttribute('aria-busy') === 'false');
    const posts = action => page.evaluate(action => requests.filter(row => row.action === action && row.fields.request_id), action);
    await idle(); await page.getByRole('button', {name: 'Consultar', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Preparar pagament', exact: true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('Editor bloquejat pel primer cobrament confirmat'));
    check(await page.getByRole('button', {name: 'Confirmar dades fiscals', exact: true}).isEnabled());
    const form = page.locator('#uc130-payment-consent-form');
    const values = {name: 'Receptor fiscal de prova', nif: 'B12345674', address: 'Carrer de prova 1', cp: '08001', city: 'Barcelona', province: 'Barcelona', country: 'es', email: 'fixture@example.invalid', id_type: '02', id_country: 'es'};
    for (const [key, value] of Object.entries(values)) await form.locator(`[name=billing_${key}]`).fill(value);
    await form.locator('[name=payer_name]').fill('Persona pagadora de prova');
    await form.locator('[name=payer_document]').fill('12345678Z');
    await form.locator('input[name=enrollment_ids][value="2"]').uncheck();
    check(!await page.locator('#uc130-payment-prepare-form input[value="2"]').isChecked());
    await page.getByRole('button', {name: 'Confirmar dades fiscals', exact: true}).click();
    check((await posts('payment_consent')).length === 0);
    await form.locator('[name=consent_confirmed]').check();
    await page.getByRole('button', {name: 'Confirmar dades fiscals', exact: true}).click(); await idle();
    let commands = await posts('payment_consent');
    check(commands.length === 1);
    const consent = commands[0];
    check(consent.fields.enrollment_ids.join(',') === '1' && consent.fields.group_version === 2);
    check(consent.fields.consent_confirmed === true && consent.fields.billing.country === 'ES' && consent.fields.billing.id_country === 'ES');
    check(consent.fields.payer.document === '12345678Z' && consent.fields.billing.email === values.email);
    check(consent.fields.billing.name === values.name && !('fiscalname' in consent.fields.billing));
    check(consent.headers['X-CSRF-Token'] === 'csrf-owner-fixture');
    check(!['actor','source','confirmed_at','expires_at','draft_id','draft_version','recipient_reference'].some(key => key in consent.fields));
    check(await page.getByRole('button', {name: 'Comprovar operació', exact: true}).count() === 1);
    check(await page.evaluate(() => !JSON.stringify(sessionStorage).includes('B12345674') && !JSON.stringify(sessionStorage).includes('12345678Z')));
    await page.getByRole('button', {name: 'Comprovar operació', exact: true}).click(); await idle();
    check((await posts('payment_consent')).length === 1);
    check(await page.getByRole('button', {name: 'Reprendre la mateixa petició', exact: true}).count() === 1);
    await page.getByRole('button', {name: 'Reprendre la mateixa petició', exact: true}).click(); await idle();
    commands = await posts('payment_consent');
    check(commands.length === 2 && JSON.stringify(commands[0].fields) === JSON.stringify(commands[1].fields));
    check((await page.locator('#uc130-view').innerText()).includes('Confirmació fiscal registrada per a les matrícules #1'));
    await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).click(); await idle();
    check((await posts('payment_prepare'))[0].fields.enrollment_ids.join(',') === '1');
    check(await page.getByRole('button', {name: 'Crear o recuperar intents econòmics', exact: true}).isEnabled());
    const consumeForm = page.locator('#uc130-payment-consume-form-handoff-owner');
    for (const value of ['1,001', '1.001', '1,2,3', '1e2', '-1', '0', '0.00', '1000000000']) {
        await consumeForm.locator('[name=requested_1]').fill(value);
        await consumeForm.evaluate(form => form.dispatchEvent(new Event('submit', {bubbles: true, cancelable: true})));
        await idle();
        check((await posts('payment_consume')).length === 0);
    }
    await consumeForm.locator('[name=requested_1]').fill('1.01');
    await page.getByRole('button', {name: 'Crear o recuperar intents econòmics', exact: true}).click(); await idle();
    commands = await posts('payment_consume');
    check(commands.length === 1 && commands[0].fields.handoff_id === 'handoff-owner');
    check(Object.keys(commands[0].fields).sort().join(',') === 'action,group_id,group_version,handoff_id,request_id,requested_cents');
    check(commands[0].fields.requested_cents['1'] === 101);
    await page.getByRole('button', {name: 'Comprovar operació', exact: true}).click(); await idle();
    check((await posts('payment_consume')).length === 1);
    await page.getByRole('button', {name: 'Reprendre la mateixa petició', exact: true}).click(); await idle();
    commands = await posts('payment_consume');
    check(commands.length === 2 && JSON.stringify(commands[0].fields) === JSON.stringify(commands[1].fields));
    const result = page.locator('[aria-label="Intents del circuit econòmic"]');
    check((await result.innerText()).includes('Intents econòmics creats o recuperats'));
    check((await result.innerText()).includes('80,00 €') && (await result.innerText()).includes('40,00 €'));
    check(await result.locator('img').count() === 0);
    check(await result.getByRole('link', {name: 'Obrir pagament', exact: true}).count() === 1);
    check(await result.getByRole('link', {name: 'Obrir pagament', exact: true}).getAttribute('href') === 'https://pay.test/owner-prepared');
    check((await result.innerText()).includes('no acredita cap cobrament'));
    check(await page.getByRole('button', {name: 'Intents econòmics disponibles', exact: true}).isDisabled());
    // The current QUEUED handoff must not bypass a DIFFERENT reviewed snapshot
    // affecting the same enrollment, even if its own state remains QUEUED.
    await page.evaluate(() => { handoffs.push({handoff_id: 'other-reviewed', state: 'REVIEW',
        enrollment_ids: [1], total_cents: 8000, commercial_version: 2, verification_state: 'REVIEW'}); });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.locator('#uc130-payment-consume-form-handoff-owner').count() === 0);
    check(await page.locator('#uc130-payment-verify-form').count() === 0);
    check(await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).isDisabled());
    check((await page.locator('[aria-label="Preparacions comercials de pagament"]').innerText()).includes('conciliar'));
    await page.evaluate(() => { handoffs = handoffs.filter(row => row.handoff_id !== 'other-reviewed'); receipts[0].launch_review_required = true; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.locator('#uc130-payment-consume-form-handoff-owner').count() === 0);
    await page.evaluate(() => { receipts[0].launch_review_required = false; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.locator('#uc130-payment-consume-form-handoff-owner').count() === 1);
    await page.evaluate(() => { receipts[0].owner_intents[0].status = 'CONFIRMED'; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Preparar fracció següent', exact: true}).isEnabled());
    await page.locator('#uc130-payment-consume-form-handoff-owner [name=requested_1]').fill('2,02');
    await page.getByRole('button', {name: 'Preparar fracció següent', exact: true}).click(); await idle();
    commands = await posts('payment_consume');
    check(commands.length === 3 && commands[2].fields.requested_cents['1'] === 202);
    check(commands[2].fields.request_id !== commands[1].fields.request_id);
    await page.evaluate(() => { receipts[0].owner_intents[0].status = 'CONFIRMED'; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Preparar fracció següent', exact: true}).click(); await idle();
    commands = await posts('payment_consume');
    check(commands.length === 4 && !('requested_cents' in commands[3].fields));
    check(commands[3].fields.request_id !== commands[2].fields.request_id);
    check(await page.evaluate(() => dto.group.members.every(member => member.commercial_cents === 8000)));
    check(commands.every(command => !('FRACCIONAT' in command.fields) && !('commercial_cents' in command.fields)));
    await page.evaluate(() => {
        handoffs[0].enrollment_ids = [1,2];
        receipts[0].owner_intents.forEach(intent => { intent.status = 'CONFIRMED'; });
    });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Preparar fracció següent', exact: true}).count() === 0);
    check((await page.locator('[aria-label="Preparacions comercials de pagament"]').innerText()).includes('selecciona una matrícula amb pendent'));
    await page.evaluate(() => { handoffs[0].enrollment_ids = [1]; });
    await page.evaluate(() => {
        receipts[0].state = 'REVIEW'; receipts[0].owner_intents = [];
        handoffs[0].state = 'REVIEW'; handoffs[0].verification_state = 'REVIEW';
    });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check((await result.innerText()).includes('Creació econòmica pendent de revisió'));
    check(await result.locator('table').count() === 0);
    check(await page.locator('form[data-owner-handoff]').count() === 0);
    check(await page.locator('#uc130-payment-verify-form').count() === 0);
    check((await page.locator('[aria-label="Preparacions comercials de pagament"]').innerText()).includes('requereixen conciliació'));
    check((await posts('payment_verify')).length === 0);
    await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).click(); await idle();
    check((await page.locator('#uc130-notice').innerText()).includes('requereix conciliació'));
    check((await posts('payment_prepare')).length === 2);
    await page.evaluate(() => { reviewHardReject = true; });
    await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).click(); await idle();
    check((await page.locator('#uc130-notice').innerText()).includes('La preparació està en revisió'));
    check((await page.locator('#uc130-notice').innerText()).includes('no es pot reactivar automàticament'));
    check((await posts('payment_prepare')).length === 3);
    await page.evaluate(() => { reviewHardReject = false; });
    await page.evaluate(() => { handoffs[0].state = 'ACKNOWLEDGED'; handoffs[0].verification_state = 'REVIEW'; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.locator('#uc130-payment-verify-form').count() === 0);
    check((await page.locator('[aria-label="Preparacions comercials de pagament"]').innerText()).includes('Verificació pendent de revisió'));
    await page.evaluate(() => { handoffs[0].state = 'QUEUED'; handoffs[0].verification_state = 'NOT_ACKNOWLEDGED'; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.locator('#uc130-payment-verify-form').count() === 1);
    await page.evaluate(() => { checkoutAvailable = false; });
    await page.getByRole('button', {name: 'Actualitzar preparacions comercials', exact: true}).click(); await idle();
    check(await page.locator('[aria-label="Intents del circuit econòmic"]').count() === 0);
    check(await page.getByRole('button', {name: 'Crear o recuperar intents econòmics', exact: true}).isDisabled());
    await page.evaluate(() => { checkoutAvailable = true; dto.draft = {draft_id: 'draft-pending', draft_version: 1, enrollment_ids: [1, 2], lines: dto.group.members}; });
    await page.getByRole('button', {name: 'Cerca', exact: true}).click();
    await page.getByRole('button', {name: 'Consultar', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Preparar pagament', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Desar preparació comercial', exact: true}).isDisabled());
    check(await page.getByRole('button', {name: 'Confirmar dades fiscals', exact: true}).isDisabled());
    await page.setViewportSize({width: 390, height: 844});
    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    // A reload retains request metadata, never billing/payer values. Without the
    // exact original command, REVIEW cannot silently become a new mutation.
    await page.evaluate(() => sessionStorage.setItem('uc130-pending-command', JSON.stringify({
        group_id: 'group-owner', request_id: 'original-owner-request', action: 'payment_consume', kind: 'continuation'})));
    await page.reload(); await installFixture();
    await page.addScriptTag({content: fs.readFileSync(path.join(__dirname, '../js/uc130-groups.js'), 'utf8')});
    await idle();
    await page.getByRole('button', {name: 'Comprovar operació', exact: true}).click(); await idle();
    check((await page.locator('#uc130-notice').innerText()).includes('ja no conserva les dades originals'));
    check(await page.getByRole('button', {name: 'Comprovar operació', exact: true}).count() === 1);
    check((await posts('payment_consume')).length === 0);
    await page.getByRole('button', {name: 'Consultar', exact: true}).click(); await idle();
    await page.getByRole('button', {name: 'Preparar pagament', exact: true}).click(); await idle();
    check(await page.getByRole('button', {name: 'Confirmar dades fiscals', exact: true}).isDisabled());
    check(errors.length === 0);
    console.log(JSON.stringify({checks, failed: 0, pageErrors: errors,
        scope: 'Production consent/owner UI with fixture HTTP only; no real hosting, SIF, bank or email'}, null, 2));
    await browser.close();
})().catch(error => { console.error(error); process.exit(1); });
