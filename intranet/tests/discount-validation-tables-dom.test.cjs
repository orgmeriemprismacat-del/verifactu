'use strict';

// Render the production PHP view and execute the production browser controller.
// The API and session storage contain synthetic records only. No live services.
// Runner: PHP must be on PATH and jsdom available through Node resolution.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { createHash, webcrypto } = require('node:crypto');
const { JSDOM, VirtualConsole } = require('jsdom');

const appRoot = process.env.INTRA_TABLES_SOURCE_ROOT || path.resolve(__dirname, '..');
const php = process.env.INTRA_TABLES_PHP_BIN || 'php';
const controller = fs.readFileSync(path.join(appRoot, 'public/js/validar-descomptes-taules.js'), 'utf8');
const actor = 'a'.repeat(64);
const tokens = {
    pending: '1'.repeat(64), usoc: '2'.repeat(64), novice: '3'.repeat(64),
    lookup: '4'.repeat(64), evidence: '5'.repeat(64),
};
let passed = 0;
function check(condition, message) { assert.ok(condition, message); passed++; }
function equal(actual, expected, message) { assert.deepEqual(actual, expected, message); passed++; }
const tick = () => new Promise(resolve => setTimeout(resolve, 2));
async function settle() { for (let index = 0; index < 8; index++) await tick(); }
function rendered(options = {}) {
    return execFileSync(php, ['-r',
        'require $argv[1]; echo IntranetDiscountValidationView::render(json_decode($argv[2],true,16,JSON_THROW_ON_ERROR));',
        path.join(appRoot, 'app/IntranetDiscountValidationView.php'),
        JSON.stringify({ actor_scope: actor, can_write: true, documentary_read: true, documentary_write: true, ...options }),
    ], { encoding: 'utf8' });
}
function fixtureRow(id, channel, extra = {}) {
    return {
        id_insc: String(id), name: 'Nom ' + id, surname: 'Cognom ' + id,
        dni: 'DOC-FIXTURE-' + id, email: 'person-' + id + '@example.test',
        discount_type: channel === 'NOVICE' ? 0 : channel === 'USOC' ? 4 : 6,
        course: channel === 'NOVICE' ? 'JASOM' : 'CURS', edition: '2026-11',
        legacy_status: 0, state: 'PENDING', record_unambiguous: true, record_count: 1,
        can_start_decision: true, decision_channel: channel, decision_unavailable_reason: null,
        ...extra,
    };
}
function available(options = {}) {
    const canWrite = options.can_write !== false;
    const documentRead = options.documentary_read !== false;
    const documentWrite = canWrite && documentRead && options.documentary_write !== false;
    const noviceRead = options.novice_read !== false;
    return {can_write:canWrite,documentary_read:documentRead,documentary_write:documentWrite,novice_read:noviceRead,
        can_decide_novice:canWrite&&noviceRead,can_decide_usoc:canWrite,can_decide_documentary:documentWrite,
        decision_unavailable_reasons:{NOVICE:!canWrite?'READ_ONLY':noviceRead?null:'NOVICE_DECISION_DISABLED',
            USOC:canWrite?null:'READ_ONLY',DOCUMENTARY:!canWrite?'READ_ONLY':!documentRead?'DOCUMENTARY_LOOKUP_DISABLED':documentWrite?null:'DOCUMENTARY_PROJECTION_DISABLED'},
        documentary_read_unavailable_reason:documentRead?null:'DOCUMENTARY_LOOKUP_DISABLED',
        novice_read_unavailable_reason:noviceRead?null:'NOVICE_DECISION_DISABLED'};
}
class Server {
    constructor(rows = {}) {
        this.rows = { novices: [fixtureRow(101, 'NOVICE')],
            discounts: [fixtureRow(201, 'USOC'), fixtureRow(202, 'DOCUMENTARY')], ...rows };
        this.calls = [];
        this.lose = new Set();
        this.hold = null;
        this.modifyResponse = null;
        this.beforeMutation = null;
        this.queueFailures = new Map();
        this.mutationStatus = 200;
        this.availability = available();
        this.proofBytes=Buffer.from('%PDF-1.4\nSYNTHETIC QUALIFICATION\n%%EOF');
        this.proofHash=createHash('sha256').update(this.proofBytes).digest('hex');
    }
    mutations() { return this.calls.filter(call => /sendMsgValidat/.test(call.url)&&call.data.action!=='payment-access'); }
    async fetch(url, options = {}) {
        const pathname = new URL(url, 'https://intranet-dev.prisma.cat').pathname;
        const data = Object.fromEntries(new URLSearchParams(String(options.body || '')));
        const call = { url: pathname, data, options }; this.calls.push(call);
        const headers = Object.fromEntries(Object.entries(options.headers || {}).map(([key, value]) => [key.toLowerCase(), value]));
        assert.equal(headers['x-requested-with'], 'XMLHttpRequest', 'all private routes require the actual XHR marker');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.redirect, 'error');
        const response = (body, status = 200) => ({ ok: status >= 200 && status < 300, status,
            headers: { get: key => key.toLowerCase() === 'content-type' ? 'application/json' : null },
            json: async () => body, text: async () => JSON.stringify(body) });
        if (pathname === '/ajax/alumnes/discountValidationQueue.php') {
            assert.equal(options.method, 'POST'); assert.equal(data.csrfToken, tokens.pending);
            assert.ok(['novices', 'discounts'].includes(data.kind));
            const failure = this.queueFailures.get(data.action + ':' + data.kind + (data.idInsc ? ':' + data.idInsc : ''));
            if (failure === 'network') throw new TypeError('Synthetic queue connection failed');
            if (failure === 'timeout') throw Object.assign(new Error('Synthetic queue timeout'), { name: 'AbortError' });
            if (failure === 'invalid-json') return { ok: true, status: 200,
                json: async () => { throw new SyntaxError('Synthetic non-JSON reply'); } };
            if (failure) return response({ ok: false, code: 'DISCOUNT_QUEUE_UNAVAILABLE' }, failure);
            if (data.action === 'detail') {
                const entry = this.rows[data.kind].find(row => row.id_insc === data.idInsc);
                if (!entry) return response({ ok: false }, 409);
                return response({ ok: true, result: { kind: data.kind, entry: { ...entry } },
                    ...this.availability });
            }
            assert.equal(data.action, 'pending');
            return response({ ok: true, result: { kind: data.kind,
                entries: this.rows[data.kind].filter(row => row.legacy_status === 0).map(row => ({ ...row })),
                has_more: false, next_cursor: null },
                ...this.availability });
        }
        if(pathname==='/ajax/alumnes/reviewNoviceQualification.php') {
            assert.equal(data.csrfToken,tokens.novice);assert.equal(options.method,'POST');
            assert.ok(this.rows.novices.some(row=>row.id_insc===data.idInsc));
            return {ok:true,status:200,headers:{get:key=>({'content-type':'application/pdf',
                'x-uc111-content-sha256':this.proofHash})[key.toLowerCase()]||null},
                arrayBuffer:async()=>this.proofBytes.buffer.slice(this.proofBytes.byteOffset,this.proofBytes.byteOffset+this.proofBytes.byteLength)};
        }
        if(pathname==='/ajax/alumnes/novicePaymentAccess.php'){
            assert.equal(data.csrfToken,tokens.novice);
            return response({ok:true,id_insc:Number(data.idInsc),available:true,payment_created:false,notification_sent:false,
                url:'https://pay-dev.prisma.cat/pagament/#v2.novice-token-for-test-only',expires_in_seconds:1800});
        }
        if(pathname==='/ajax/alumnes/sendMsgValidatCurosDescomptes.php'&&data.action==='payment-access'){
            assert.equal(data.csrfToken,tokens.usoc);
            return response({ok:true,status:'ACCESS_CREATED',access:{id_insc:Number(data.idInsc),purpose:'ENROLLMENT_ACCESS_ONLY',
                payment_created:false,notification_sent:false,url:'https://pay-dev.prisma.cat/pagament/usoc2.synthetic-test-token',expires_in_seconds:86400}});
        }
        if (/sendMsgValidatProfessorNovell\.php$/.test(pathname)
            || /sendMsgValidatCurosDescomptes\.php$/.test(pathname)) {
            const novice = /ProfessorNovell/.test(pathname);
            assert.equal(options.method, 'POST');
            assert.equal(data.csrfToken, novice ? tokens.novice : tokens.usoc);
            const kind = novice ? 'novices' : 'discounts';
            const entry = this.rows[kind].find(row => row.id_insc === data.idInsc);
            assert.ok(entry, 'decision must target a displayed synthetic enrollment');
            assert.ok(data.requestId, 'decision must have a stable request identity');
            this.beforeMutation?.(data);
            const previous = entry.legacy_status;
            entry.legacy_status = data.verificat === '1' ? 1 : 2;
            entry.state = entry.legacy_status === 1 ? 'VALIDATED' : 'REJECTED';
            entry.can_start_decision = false;
            entry.decision_unavailable_reason = 'NOT_PENDING';
            if (this.hold) await this.hold;
            if (this.lose.delete(kind + ':' + data.idInsc)) throw new TypeError('Synthetic response lost after WEB commit');
            const completed = novice ? {
                ok: true, idInsc: Number(data.idInsc), requestId: data.requestId,
                status: previous === 0 ? 'APPLIED' : 'ALREADY_APPLIED', notification_queued: true,
                notification_deliveries:{ALUMNE:'RECORDED',SECRETARIA:'RECORDED'},
                message: 'Synthetic novice checkpoint completed',
            } : {
                ok: true, idInsc: Number(data.idInsc), requestId: data.requestId,
                status: previous === 0 ? 'APPLIED' : 'ALREADY_APPLIED', validDesc: entry.legacy_status,
                notificationStatus: 'PENDING', notificationSent: false, paymentLinkCreated: false,
                notification_deliveries:{ALUMNE:'PENDING',SECRETARIA:'PENDING'},
            };
            return response(this.modifyResponse ? this.modifyResponse(completed, call) : completed, this.mutationStatus);
        }
        if (pathname === '/ajax/alumnes/sifUsoc.php' && data.action === 'preview') {
            const row = this.rows.discounts.find(entry => entry.id_insc === data.idInsc);
            return response({ ok: true, enrollment: { id_insc: Number(row.id_insc),
                payment_model: 'AFFILIATE_DISCOUNT', valid_desc: row.legacy_status,
                name: row.name, course: row.course, edition: row.edition,
                notification_status: row.legacy_status === 0 ? 'NOT_QUEUED' : 'PENDING' } });
        }
        throw new Error('Unexpected synthetic API call: ' + pathname + ' ' + data.action);
    }
}
function feedbackFor(row) {
    if (!row) return null;
    return row.closest('[data-validation-kind]')?.querySelector('[data-feedback-id="' + row.dataset.enrollmentId + '"]') || null;
}
async function app(server, { options = {}, saved = {}, failStorage = false } = {}) {
    server.availability = available(options);
    const html = '<!doctype html><html lang="ca"><head>'
        + '<meta name="csrf-token-validation-pending" content="' + tokens.pending + '">'
        + '<meta name="csrf-token-validar-descomptes" content="' + tokens.usoc + '">'
        + '<meta name="csrf-token-validar-docent-novell" content="' + tokens.novice + '">'
        + '<meta name="csrf-token-validation-lookup" content="' + tokens.lookup + '">'
        + '<meta name="csrf-token-validation-evidence" content="' + tokens.evidence + '">'
        + '</head><body>' + rendered(options) + '</body></html>';
    const errors = [];
    const virtualConsole = new VirtualConsole();
    virtualConsole.on('jsdomError', error => errors.push(error));
    const dom = new JSDOM(html, { url: 'https://intranet-dev.prisma.cat/alumnes/validar-descomptes/',
        runScripts: 'outside-only', virtualConsole });
    const { window } = dom;
    window.fetch = (...args) => server.fetch(...args);
    window.confirm = () => true;
    const downloads=[];
    Object.defineProperty(window.crypto,'subtle',{value:webcrypto.subtle});
    window.URL.createObjectURL=blob=>{downloads.push(blob);return 'blob:synthetic-private-qualification';};
    window.URL.revokeObjectURL=()=>{};
    window.HTMLAnchorElement.prototype.click=function(){};
    for (const [key, value] of Object.entries(saved)) window.sessionStorage.setItem(key, value);
    if (failStorage) {
        window.Storage.prototype.setItem = () => { throw new Error('Synthetic storage unavailable'); };
    }
    server.beforeMutation = data => {
        const persisted = Array.from({ length: window.sessionStorage.length }, (_, index) =>
            window.sessionStorage.getItem(window.sessionStorage.key(index)));
        assert.ok(persisted.some(value => value.includes(data.requestId)),
            'request identity must be persisted before the first mutation crosses the IO boundary');
    };
    window.eval(controller);
    await settle();
    assert.deepEqual(errors, [], 'controller must execute without DOM exceptions');
    return {
        dom, window, document: window.document, downloads,
        row: (kind, id) => window.document.querySelector('[data-validation-kind="' + kind
            + '"] [data-enrollment-id="' + id + '"]'),
        saved: () => Object.fromEntries(Array.from({ length: window.sessionStorage.length }, (_, i) => {
            const key = window.sessionStorage.key(i); return [key, window.sessionStorage.getItem(key)];
        })),
        close: () => window.close(),
    };
}
function control(row, action) {
    assert.ok(row, 'expected row exists');
    return row.querySelector('[data-action="' + action + '"]')
        || feedbackFor(row)?.querySelector('[data-action="' + action + '"]');
}

(async () => {
    const server = new Server({ novices: [fixtureRow(101, 'NOVICE', { name: '<img src=x onerror=alert(1)>' })] });
    let page = await app(server);
    equal([...page.document.querySelectorAll('[data-validation-kind]')].map(node => node.id),
        ['inscripcions_recent_titulat', 'inscripcions'], 'original two cards and their order are preserved');
    for (const table of page.document.querySelectorAll('table')) {
        equal([...table.querySelectorAll('thead th')].map(node => node.textContent),
            ['Tipus descompte', 'Nom', 'Cognoms', 'DNI', 'E-mail', 'Verificat', 'Aplicar i enviar'],
            'seven original table columns are preserved');
    }
    check(!page.document.querySelector('#uc116-historic-list'), 'history is absent from validation tables');
    equal(server.calls.filter(call => call.data.action === 'pending').map(call => call.data.kind).sort(),
        ['discounts', 'novices'], 'both pending queues load on entry');
    check(page.row('novices', 101) && page.row('discounts', 201) && page.row('discounts', 202), 'both queues render their records');
    const noviceRow = page.row('novices', 101);
    check(noviceRow.textContent.includes('<img src=x onerror=alert(1)>') && !noviceRow.querySelector('img'),
        'student content is text, never executable markup');
    check(!page.document.querySelector('a[href*="resguards"]'), 'no legacy public proof URL is reconstructed');
    const noviceToggle = control(noviceRow, 'verify');
    const noviceSend = control(noviceRow, 'send');
    check(noviceToggle && noviceSend && noviceSend.textContent.includes('ENVIA'), 'each actionable novice row offers SÍ/NO and ENVIA');
    noviceToggle.click(); await settle();
    check(noviceToggle.textContent.includes('NO'), 'verification toggles to NO in the same row');
    equal(server.mutations().length, 0, 'changing SÍ/NO alone does not apply anything');
    server.lose.add('novices:101');
    noviceSend.click(); await settle();
    equal(server.mutations().length, 1, 'ENVIA issues exactly one decision');
    const first = server.mutations()[0];
    equal(first.data.verificat, '0', 'ENVIA sends the row decision');
    check(first.data.responseFormat === 'json', 'novice completion uses the explicit JSON contract');
    equal(server.rows.novices[0].legacy_status, 2, 'recovery fixture loses the response after the WEB state really changed');
    const saved = page.saved();
    check(Object.values(saved).some(value => value.includes(first.data.requestId)), 'uncertain outcome keeps request identity in session storage');
    page.close();

    page = await app(server, { saved });
    equal(server.mutations().length, 1, 'reload does not automatically repeat a mutation');
    const retryRow = page.row('novices', 101);
    check(retryRow, 'finalized WEB row is recovered even after leaving the pending queue');
    const retryToggle = control(retryRow, 'verify');
    check(!retryToggle || retryToggle.disabled, 'ambiguous decision direction is locked after reload');
    control(retryRow, 'send').click(); await settle();
    const retried = server.mutations()[1];
    equal(retried.data.requestId, first.data.requestId, 'manual retry preserves exact identity after reload');
    equal(retried.data.verificat, first.data.verificat, 'manual retry preserves exact direction');
    check(!Object.values(page.saved()).some(value => value.includes(first.data.requestId)), 'matching complete checkpoint clears recovery state');
    page.close();

    // USOC uses its own endpoint/token and includes the chosen legacy outcome.
    const usoc = new Server();
    let release;
    usoc.hold = new Promise(resolve => { release = resolve; });
    page = await app(usoc);
    const usocRow = page.row('discounts', 201);
    const usocSend = control(usocRow, 'send');
    usocSend.click();
    usocSend.dispatchEvent(new page.window.Event('click', { bubbles: true }));
    await settle();
    equal(usoc.mutations().length, 1, 'in-flight row blocks a forced second ENVIA click');
    const usocRequest = usoc.mutations()[0];
    equal(usocRequest.data.verificat, '1', 'initial SÍ sends an affirmative USOC decision');
    equal(usocRequest.data.action, 'decide', 'USOC keeps the existing decision action');
    equal(usocRequest.data.csrfToken, tokens.usoc, 'USOC uses its scoped CSRF token');
    check(control(usocRow, 'verify').disabled, 'in-flight decision locks the row toggle');
    release(); await settle();
    check(usocSend.textContent.includes('APLICAT') && usocSend.disabled,
        'matching USOC checkpoint completes the row without a second mutation');
    check(!Object.values(page.saved()).some(value => value.includes(usocRequest.data.requestId)),
        'matching USOC completion clears its saved request');
    page.close();

    // A 200/ok response for another enrollment/request/outcome is still ambiguous.
    for (const [field, invalid] of [['idInsc', 999], ['requestId', 'ffffffff-ffff-4fff-8fff-ffffffffffff'], ['validDesc', 2]]) {
        const mismatched = new Server();
        mismatched.modifyResponse = body => ({ ...body, [field]: invalid });
        page = await app(mismatched);
        const row = page.row('discounts', 201);
        control(row, 'send').click(); await settle();
        const request = mismatched.mutations()[0];
        check(Object.values(page.saved()).some(value => value.includes(request.data.requestId)),
            'mismatched ' + field + ' retains recovery identity');
        check(control(row, 'send').textContent.includes('REPRÈN') && control(row, 'verify').disabled,
            'mismatched ' + field + ' offers only the same pending decision');
        page.close();
    }

    const unsupported = new Server({ discounts: [fixtureRow(301, 'USOC', {
        discount_type: 2, decision_channel: null, can_start_decision: false,
        decision_unavailable_reason: 'UNSUPPORTED_DISCOUNT',
    })] });
    page = await app(unsupported);
    check(page.row('discounts', 301), 'unknown decision channel remains visible as a non-actionable row');
    check(control(page.row('discounts', 301), 'send').disabled, 'unsupported discount cannot be sent through another channel');
    page.close();

    const readServer = new Server();
    page = await app(readServer, { options: { can_write: false, documentary_write: false } });
    check(page.row('novices', 101) && page.row('discounts', 201), 'READ-only users still see both queues');
    for (const row of page.document.querySelectorAll('[data-enrollment-id]')) {
        for (const action of ['verify', 'send']) {
            const button = control(row, action);
            check(!button || button.disabled, 'READ-only row has no usable ' + action + ' control');
            if (button) button.dispatchEvent(new page.window.Event('click', { bubbles: true }));
        }
    }
    await settle();
    equal(readServer.mutations().length, 0, 'scripted clicks cannot send a READ-only decision');
    page.close();

    const noStore = new Server();
    page = await app(noStore, { failStorage: true });
    control(page.row('novices', 101), 'send')?.click(); await settle();
    equal(noStore.mutations().length, 0, 'no decision is sent when recovery cannot be saved');
    page.close();

    // Read failures must never be described as an uncertain mutation.
    for (const failure of [503, 'network', 'invalid-json']) {
        const unavailable = new Server();
        unavailable.queueFailures.set('pending:novices', failure);
        page = await app(unavailable);
        const panel = page.document.querySelector('[data-validation-kind="novices"]');
        const message = panel.querySelector('[data-role="queue-status"]').textContent;
        check(message.includes('No s’han pogut carregar les inscripcions pendents')
            && !message.includes('confirmar l’operació'), 'queue ' + failure + ' has a consultation error');
        check(panel.querySelector('[data-role="empty"]').hidden, 'failed initial query never claims no results: ' + failure);
        check(page.row('discounts', 201), 'another queue remains available after ' + failure);
        equal(unavailable.mutations().length, 0, 'queue failure never performs a mutation: ' + failure);
        page.close();
    }
    for (const status of [401, 403]) {
        const denied = new Server();denied.queueFailures.set('pending:novices', status);
        page = await app(denied);
        const message = page.document.querySelector('[data-validation-kind="novices"] [data-role="queue-status"]').textContent;
        check(message.includes(status === 401 ? 'La sessió ha caducat' : 'No tens permís per consultar'),
            'queue ' + status + ' identifies the consultation boundary');
        page.close();
    }

    const empty = new Server({novices:[],discounts:[]});
    page = await app(empty);
    const emptyPanel = page.document.querySelector('[data-validation-kind="novices"]');
    const emptyMessage = emptyPanel.querySelector('[data-role="empty"]');
    check(!emptyMessage.hidden, 'confirmed empty response can show no results');
    empty.queueFailures.set('pending:novices', 503);
    emptyPanel.querySelector('[data-action="refresh"]').click();
    check(emptyMessage.hidden, 'refresh immediately hides the earlier empty result');
    await settle();
    check(emptyMessage.hidden && emptyPanel.querySelector('[data-role="queue-status"]').classList.contains('validation-error'),
        'failed refresh cannot retain an earlier no-results claim');
    empty.queueFailures.clear();empty.rows.novices=[fixtureRow(101,'NOVICE')];
    emptyPanel.querySelector('[data-action="refresh"]').click();await settle();
    check(page.row('novices',101)&&emptyMessage.hidden,'refresh after service recovery displays the pending enrollment');
    empty.queueFailures.set('pending:novices',503);
    emptyPanel.querySelector('[data-action="refresh"]').click();await settle();
    check(page.row('novices',101)&&emptyMessage.hidden,'failed refresh preserves previously loaded rows without claiming an empty list');
    equal(empty.mutations().length,0,'all refresh attempts remain read-only');
    page.close();

    const recovery = new Server({novices:[fixtureRow(101,'NOVICE',{
        legacy_status:1,state:'VALIDATED',can_start_decision:false,decision_unavailable_reason:'NOT_PENDING',
    })]});
    const recoveryKey='discount-validation-tables:v1:'+actor;
    const recoveryMemos={
        'novices:999':{requestId:'11111111-1111-4111-8111-111111111111',decision:'1',channel:'NOVICE',stage:'decide'},
        'novices:998':{requestId:'22222222-2222-4222-8222-222222222222',decision:'0',channel:'NOVICE',stage:'decide'},
        'novices:101':{requestId:'33333333-3333-4333-8333-333333333333',decision:'1',channel:'NOVICE',stage:'decide'},
    };
    recovery.queueFailures.set('detail:novices:998',503);
    page=await app(recovery,{saved:{[recoveryKey]:JSON.stringify(recoveryMemos)}});
    equal(recovery.calls.filter(call=>call.data.action==='detail').map(call=>call.data.idInsc),['999','998','101'],
        'detail 409 and 503 do not prevent recovery of later saved requests');
    check(page.row('novices',101),'a later finalized enrollment remains available for its exact retry');
    equal(JSON.parse(page.saved()[recoveryKey]),recoveryMemos,'failed and successful detail reads preserve all request IDs and decisions');
    equal(recovery.mutations().length,0,'recovery consultation never automatically repeats a write');
    const recoveryPanel=page.document.querySelector('[data-validation-kind="novices"]');
    check(recoveryPanel.querySelector('[data-role="queue-status"]').textContent.includes('No s’ha pogut consultar una validació')
        &&recoveryPanel.querySelector('[data-role="empty"]').hidden,'partial recovery reports a read problem without an empty claim');
    control(page.row('novices',101),'send').click();await settle();
    equal(recovery.mutations()[0].data.requestId,recoveryMemos['novices:101'].requestId,'recovered row uses its original write identity');
    equal(recovery.mutations()[0].data.verificat,recoveryMemos['novices:101'].decision,'recovered row uses its original decision');
    const remaining={...recoveryMemos};delete remaining['novices:101'];
    equal(JSON.parse(page.saved()[recoveryKey]),remaining,'confirming one retry leaves every unavailable memo intact');
    page.close();
    const missingRecovery=new Server({novices:[]});
    missingRecovery.queueFailures.set('detail:novices:998',503);
    page=await app(missingRecovery,{saved:{[recoveryKey]:JSON.stringify(remaining)}});
    const missingPanel=page.document.querySelector('[data-validation-kind="novices"]');
    check(missingPanel.querySelector('[data-role="empty"]').hidden
        &&missingPanel.querySelector('[data-role="queue-status"]').classList.contains('validation-error'),
        'no recovered rows plus failed details is unavailable, not a confirmed empty result');
    equal(JSON.parse(page.saved()[recoveryKey]),remaining,'all failed detail reads retain every saved memo');
    equal(missingRecovery.mutations().length,0,'all failed detail reads still perform no mutations');
    page.close();
    for (const failure of ['network','timeout',401,403]) {
        const stopped=new Server({novices:[fixtureRow(101,'NOVICE',{
            legacy_status:1,state:'VALIDATED',can_start_decision:false,decision_unavailable_reason:'NOT_PENDING',
        })]});
        stopped.queueFailures.set('detail:novices:999',failure);
        page=await app(stopped,{saved:{[recoveryKey]:JSON.stringify(recoveryMemos)}});
        equal(stopped.calls.filter(call=>call.data.action==='detail').map(call=>call.data.idInsc),['999'],
            'global detail failure stops remaining recovery requests: '+failure);
        equal(JSON.parse(page.saved()[recoveryKey]),recoveryMemos,
            'global detail failure retains every memo unchanged: '+failure);
        check(page.document.querySelector('[data-validation-kind="novices"] [data-role="empty"]').hidden
            &&!page.row('novices',101),'interrupted recovery does not claim a complete or empty result: '+failure);
        page.close();
    }

    const uncertain = new Server();uncertain.mutationStatus=503;
    page=await app(uncertain);const uncertainRow=page.row('discounts',201);
    control(uncertainRow,'send').click();await settle();
    check(feedbackFor(uncertainRow).querySelector('.validation-row-status').textContent.includes('No s’ha pogut confirmar l’operació. Torna-ho a provar amb la mateixa validació.'),
        'actual mutation uncertainty keeps its original message');
    const uncertainRequest=uncertain.mutations()[0].data;
    check(Object.values(page.saved()).some(value=>value.includes(uncertainRequest.requestId)),
        'mutation 503 keeps its saved retry identity');
    uncertain.mutationStatus=200;control(uncertainRow,'send').click();await settle();
    equal(uncertain.mutations()[1].data.requestId,uncertainRequest.requestId,'mutation retry after 503 preserves identity');
    equal(uncertain.mutations()[1].data.verificat,uncertainRequest.verificat,'mutation retry after 503 preserves decision');
    page.close();
    for(const decision of ['1','0']) {
        const otherCourse=new Server({novices:[fixtureRow(401,'NOVICE',{course:'ALTRE',discount_type:6})]});
        page=await app(otherCourse);const row=page.row('novices',401);
        check(!control(row,'send').disabled,'Administrative novice validation works for non-JASOM course');
        if(decision==='0')control(row,'verify').click();
        control(row,'send').click();await settle();
        check(otherCourse.mutations().length===1&&otherCourse.mutations()[0].data.verificat===decision,
            'Non-JASOM retains explicit novice decision '+decision);
        check(row.textContent.includes('APLICAT'),'Non-JASOM response is durably confirmed');page.close();
    }
    const qualification=new Server();page=await app(qualification);
    control(page.row('novices',101),'document').click();await settle();
    check(qualification.calls.some(call=>call.url.endsWith('reviewNoviceQualification.php')&&call.data.idInsc==='101'),
        'Qualification viewer requests the exact enrollment through private endpoint');
    check(page.downloads.length===1,'Matching qualification MIME, header digest and bytes permit private download');
    equal(qualification.mutations().length,0,'Viewing qualification never decides, grants or sends');page.close();
    const changedQualification=new Server();changedQualification.proofHash='f'.repeat(64);page=await app(changedQualification);
    control(page.row('novices',101),'document').click();await settle();
    check(page.downloads.length===0&&feedbackFor(page.row('novices',101)).textContent.includes('no coincideix'),
        'Altered qualification cannot be downloaded as verified');page.close();
    const accessServer=new Server();page=await app(accessServer);
    for(const [kind,id,url] of [['novices',101,'novicePaymentAccess.php'],['discounts',201,'sendMsgValidatCurosDescomptes.php']]){
        const row=page.row(kind,id);control(row,'send').click();await settle();
        const requestButton = feedbackFor(row).querySelector('[data-action="payment"]');
        check(!row.querySelector('[data-action="payment"]') && requestButton && !requestButton.hidden,
            'Payment request button is below the table, for '+kind);
        const count=accessServer.mutations().length;control(row,'payment').click();await settle();
        check(accessServer.calls.some(call=>call.url.endsWith(url)&&call.data.idInsc===String(id)
            &&(kind==='novices'||call.data.action==='payment-access')),'Payment access uses its authorized channel: '+kind);
        check(!row.querySelector('a') && [...feedbackFor(row).querySelectorAll('a')].some(link=>
            !link.hidden && link.href.startsWith('https://pay-dev.prisma.cat/pagament/')),
            'Verified payment access displayed only in the per-inscription results block for '+kind);
        equal(accessServer.mutations().length,count,'Payment access does not replay '+kind+' decision');
    }
    page.close();
    for(const status of ['FAILED','CANCELLED','NOT_QUEUED']){
        const mailFailure=new Server();mailFailure.modifyResponse=body=>({...body,notificationStatus:status});page=await app(mailFailure);
        const row=page.row('discounts',201);control(row,'send').click();await settle();
        check(row.textContent.includes('APLICAT')&&feedbackFor(row).textContent.includes('requereix revisió'),
            'Mail '+status+' is distinguished from an unconfirmed validation');
        check(!Object.values(page.saved()).some(value=>value.includes('USOC')),'Confirmed validation does not invite duplicate decision after mail '+status);
        page.close();
    }
    console.log('PASS ' + passed + ' validation table DOM assertions (actual PHP view and JS; jsdom/synthetic API)');
})().catch(error => { console.error(error); process.exitCode = 1; });
