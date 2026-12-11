'use strict';

// Production renderer/controller and real PHP public response gates, with
// synthetic API records only. No browser, network, grants or live writes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { createHash, webcrypto } = require('node:crypto');
const { JSDOM, VirtualConsole } = require('jsdom');

const sourceRoot = process.env.INTRA_TABLES_SOURCE_ROOT || path.resolve(__dirname, '..');
const php = process.env.INTRA_TABLES_PHP_BIN || 'php';
const script = fs.readFileSync(path.join(sourceRoot, 'public/js/validar-descomptes-taules.js'), 'utf8');
const actor = 'a'.repeat(64);
const storageKey = 'discount-validation-tables:v1:' + actor;
const uuid = '123e4567-e89b-42d3-a456-426614174000';
const otherUuid = '223e4567-e89b-42d3-a456-426614174000';
const resolveId = '323e4567-e89b-42d3-a456-426614174000';
const projectionId = '423e4567-e89b-42d3-a456-426614174000';
const tokens = { pending:'1'.repeat(64), usoc:'2'.repeat(64), novice:'3'.repeat(64), lookup:'4'.repeat(64), evidence:'5'.repeat(64) };
const evidence = Buffer.from('%PDF-1.4\nSYNTHETIC PRIVATE DOCUMENT\n%%EOF\n');
const hash = createHash('sha256').update(evidence).digest('hex');
let checks = 0;
const check = (condition, label) => { assert.ok(condition, label); ++checks; };
const equal = (actual, expected, label) => { assert.deepEqual(actual, expected, label); ++checks; };
const pause = () => new Promise(resolve => setTimeout(resolve, 1));
async function settle() { for (let i=0; i<20; ++i) await pause(); }
function rendered(options = {}) {
    return execFileSync(php, ['-r',
        'require $argv[1]; echo IntranetDiscountValidationView::render(json_decode($argv[2],true,16,JSON_THROW_ON_ERROR));',
        path.join(sourceRoot, 'app/IntranetDiscountValidationView.php'),
        JSON.stringify({actor_scope:actor,can_write:true,documentary_read:true,documentary_write:true,...options})], {encoding:'utf8'});
}
function gate(mode, action, raw, extra = '') {
    return JSON.parse(execFileSync(php, ['-r',
        'require $argv[1]."/app/UC020bSecretaryEvidenceGate.php"; require $argv[1]."/app/UC020bSecretaryProjectionGate.php";'
        + '$raw=json_decode($argv[4],true,16,JSON_THROW_ON_ERROR); $extra=$argv[6]===""?null:$argv[6];'
        + 'echo json_encode($argv[2]==="enrollment"?UC020bSecretaryEvidenceGate::enrollmentResult($argv[3],$raw,77):($argv[2]==="evidence"?UC020bSecretaryEvidenceGate::publicResult($argv[3],$raw,$argv[5],$extra)'
        + ':UC020bSecretaryProjectionGate::publicResult($argv[3],$raw,$argv[5],$extra)),JSON_THROW_ON_ERROR);',
        sourceRoot, mode, action, JSON.stringify(raw), uuid, extra], {encoding:'utf8'}));
}
function entry(extra = {}) {
    return {id_insc:'77',name:'Synthetic',surname:'Student',dni:'FIXTURE-DOC',email:'fixture@example.test',
        discount_type:6,course:'CURS',edition:'2026-11',legacy_status:0,state:'PENDING',
        record_count:1,record_unambiguous:true,can_start_decision:true,decision_channel:'DOCUMENTARY',
        decision_unavailable_reason:null,...extra};
}
const jsonReply = (body, status = 200) => ({ok:status>=200&&status<300,status,
    headers:{get:name=>name.toLowerCase()==='content-type'?'application/json':null},json:async()=>body});

class Server {
    constructor() {
        this.row = entry(); this.calls = []; this.canDecide = true;
        this.alterLookup = null; this.alterPreview = null; this.alterDownload = null;
        this.forcedDocument409 = null;
        this.alterReply = null; this.lose = new Set(); this.failed = [];
        this.needsCaseAccess=false; this.owner=false; this.evidenceState='REVIEWABLE';
        this.canRead=true; this.reviewForbidden=false;
        this.payment={id_insc:77,available:true,payment_created:false,notification_sent:false,
            url:'https://pay-dev.prisma.cat/pagament/#v2.synthetic-renewed-token',expires_in_seconds:1800};
    }
    mutations() { return this.calls.filter(call => ['resolve','resolve-without-evidence','bind-approved-amount','prepare','complete','reconcile','reconcile-notification'].includes(call.data.action)); }
    async fetch(url, options) {
        const data = Object.fromEntries(new URLSearchParams(String(options.body)));
        const call = {url, data, options}; this.calls.push(call);
        try {
            assert.equal(options.method, 'POST');
            assert.equal(options.credentials, 'same-origin');
            assert.equal(options.redirect, 'error');
            assert.equal(options.cache, 'no-store');
            if (url === '/ajax/alumnes/discountValidationQueue.php') {
                assert.equal(data.csrfToken, tokens.pending);
                const capabilities = {can_write:true,documentary_read:true,documentary_write:this.canDecide,novice_read:true,
                    can_decide_novice:true,can_decide_usoc:true,can_decide_documentary:this.canDecide,
                    decision_unavailable_reasons:{NOVICE:null,USOC:null,DOCUMENTARY:this.canDecide?null:'DOCUMENTARY_PROJECTION_DISABLED'},
                    documentary_read_unavailable_reason:null,novice_read_unavailable_reason:null};
                if (data.action === 'detail') {
                    assert.equal(data.kind, 'discounts'); assert.equal(data.idInsc, '77');
                    return jsonReply({ok:true,...capabilities,result:{kind:data.kind,entry:{...this.row}}});
                }
                assert.equal(data.action, 'pending');
                return jsonReply({ok:true,...capabilities,result:{kind:data.kind,
                    entries:data.kind==='discounts'&&this.row.legacy_status===0?[{...this.row}]:[],has_more:false,next_cursor:null}});
            }
            if (url === '/ajax/uc116-justificants.php') {
                equal(data, {action:'lookup',idInsc:'77',csrf:tokens.lookup}, 'Enrollment lookup uses its own token and the displayed row');
                const result = {ok:true,lookup:{id_insc:77,uuid_validation:uuid}};
                return jsonReply(this.alterLookup ? this.alterLookup(result) : result);
            }
            if (url === '/ajax/alumnes/manageSensitiveDiscountEvidence.php') {
                assert.equal(data.csrfToken,tokens.evidence);
                if(data.action==='prepare-enrollment'){
                    assert.equal(data.id_insc,'77');
                    const result=gate('enrollment',data.action,{id_insc:77,uuid_validation:uuid,status:'PENDING',
                        needs_case_access:this.needsCaseAccess,allowed_actions:this.needsCaseAccess?[]:
                            ['review-state','resolve','resolve-without-evidence',...(this.canRead?['preview','download']:[])]});
                    const binding=this.alterLookup?this.alterLookup({lookup:{id_insc:77,uuid_validation:uuid}}).lookup:{};
                    return jsonReply({...result,...binding,can_manage_case_access:this.owner});
                }
                if(data.action==='review-state'){
                    if (this.reviewForbidden) return jsonReply({ok:false,status:'UNAVAILABLE'},403);
                    return jsonReply(gate('evidence',data.action,{uuid_validation:uuid,evidence_state:this.evidenceState,
                        evidence_state_hash:hash,allowed_decisions:this.evidenceState==='REVIEWABLE'?['APPROVED','REJECTED']:
                            this.evidenceState==='IN_PROGRESS'?[]:['REJECTED']}));
                }
                if(data.action==='payment-access'){
                    assert.equal(data.id_insc,'77');return jsonReply(gate('enrollment',data.action,this.payment));
                }
                if (data.action === 'preview' && this.forcedDocument409)
                    return jsonReply({ok:false,code:this.forcedDocument409},409);
                if (data.action === 'preview') {
                    const result = gate('evidence','preview',{uuid_validation:uuid,content_hash:hash,mime_type:'application/pdf',size_bytes:evidence.length});
                    return jsonReply(this.alterPreview?this.alterPreview(result):result);
                }
                if (data.action === 'download') {
                    const download = {bytes:evidence,mime:'application/pdf',hash,status:200};
                    if (this.alterDownload) this.alterDownload(download);
                    return {ok:download.status===200,status:download.status,
                        headers:{get:name=>({'content-type':download.mime,'x-uc020b-content-sha256':download.hash})[name.toLowerCase()]||null},
                        arrayBuffer:async()=>download.bytes.buffer.slice(download.bytes.byteOffset,download.bytes.byteOffset+download.bytes.byteLength)};
                }
                assert.ok(['resolve','resolve-without-evidence'].includes(data.action));
                if(data.action==='resolve-without-evidence'){
                    assert.equal(data.decision,'REJECTED');assert.equal(data.reason,this.evidenceState);
                    assert.equal(data.evidence_state_hash,hash);assert.equal(data.content_hash,undefined);
                }
                let result = gate('evidence',data.action,{uuid_validation:uuid,status:data.decision,
                    projection_status:'PENDING_PROJECTION',idempotency_reused:false},data.decision);
                if (this.lose.delete(data.action)) throw new TypeError('Synthetic lost resolution acknowledgment');
                if (this.alterReply) result = this.alterReply(data.action,result);
                return jsonReply(result);
            }
            if(url==='/ajax/alumnes/manageSensitiveDiscountGrants.php'){
                equal(data,{action:'grant-current-case',id_insc:'77',uuid_validation:uuid,csrfToken:tokens.evidence},
                    'Owner request cannot choose another actor, role or permission duration');
                assert.ok(this.owner&&(this.needsCaseAccess||!this.canRead));this.needsCaseAccess=false;this.canRead=true;
                return jsonReply({ok:true,result:{id_insc:77,uuid_validation:uuid,access_prepared:true}});
            }
            assert.equal(url,'/ajax/alumnes/projectSensitiveDiscountPrice.php');
            equal(Object.keys(data).sort(),['action','csrfToken','request_id','uuid_validation'],
                'Projection accepts no browser price, category, subject, actor or proof');
            assert.equal(data.csrfToken,tokens.evidence);
            const raw = {uuid_validation:uuid,payment_enabled:false,request_id:data.request_id,idempotency_reused:false};
            switch(data.action) {
                case 'bind-approved-amount': Object.assign(raw,{status:'APPROVED_AMOUNT_BOUND',commercial_applied:false}); break;
                case 'inspect': Object.assign(raw,{status:'QUOTE_PREVIEW',proposed_net:'42.00',quote_revision:'fixture-v1',requires_reconfirmation:false,commercial_applied:false}); break;
                case 'prepare': Object.assign(raw,{status:'READY_FOR_WEB',web_applied:false,requires_reconfirmation:false}); break;
                case 'complete':
                case 'reconcile':
                    Object.assign(raw,{status:'DONE',web_applied:true});
                    this.row.legacy_status = this.calls.find(call=>['resolve','resolve-without-evidence'].includes(call.data.action))?.data.decision==='REJECTED'?2:1;
                    this.row.state = this.row.legacy_status===1?'VALIDATED':'REJECTED';
                    this.row.can_start_decision = false; this.row.decision_unavailable_reason='NOT_PENDING'; break;
                case 'reconcile-notification': Object.assign(raw,{status:'NOTIFICATION_RECORDED',notification_recorded:true,notification_delivery_performed:false}); break;
                default: throw new Error('Unexpected projection action '+data.action);
            }
            let result = gate('projection',data.action,raw,data.request_id);
            if (this.lose.delete(data.action)) throw new TypeError('Synthetic lost '+data.action+' acknowledgment');
            if (this.alterReply) result = this.alterReply(data.action,result);
            return jsonReply(result);
        } catch (error) { this.failed.push(error); throw error; }
    }
}
function feedbackFor(row) {
    if (!row) return null;
    return row.closest('[data-validation-kind]')?.querySelector('[data-feedback-id="' + row.dataset.enrollmentId + '"]') || null;
}
async function app(server, {saved={},options={},failStorage=false}={}) {
    const metaNames = {pending:'validation-pending',usoc:'validar-descomptes',novice:'validar-docent-novell',lookup:'validation-lookup',evidence:'validation-evidence'};
    const head = Object.entries(tokens).map(([name,value])=>'<meta name="csrf-token-'+metaNames[name]+'" content="'+value+'">').join('');
    const errors=[];
    const virtualConsole = new VirtualConsole(); virtualConsole.on('jsdomError',error=>errors.push(error));
    const dom = new JSDOM('<!doctype html><html><head>'+head+'</head><body>'+rendered(options)+'</body></html>',
        {url:'https://intranet-dev.prisma.cat/alumnes/validar-descomptes/',runScripts:'outside-only',virtualConsole});
    const {window}=dom; const downloads=[];
    window.fetch=(...args)=>server.fetch(...args); window.confirm=()=>true;
    Object.defineProperty(window.crypto,'subtle',{value:webcrypto.subtle});
    window.URL.createObjectURL=blob=>{downloads.push(blob);return 'blob:synthetic-private-proof';};
    window.URL.revokeObjectURL=()=>{};
    window.HTMLAnchorElement.prototype.click=function(){};
    for(const [key,value] of Object.entries(saved))window.sessionStorage.setItem(key,value);
    if(failStorage)window.Storage.prototype.setItem=()=>{throw new Error('Synthetic storage disabled');};
    window.eval(script); await settle();
    const row=()=>window.document.querySelector('[data-validation-kind="discounts"] [data-enrollment-id="77"]');
    const control=action=>{assert.ok(row(),'documentary row is rendered');return row().querySelector('[data-action="'+action+'"]')
        || feedbackFor(row())?.querySelector('[data-action="'+action+'"]');};
    return {window,downloads,errors,row,control,
        saved:()=>({[storageKey]:window.sessionStorage.getItem(storageKey)}),
        memo:()=>JSON.parse(window.sessionStorage.getItem(storageKey)||'{}')['discounts:77'],
        open:async()=>{control('document').click();await settle();},
        send:async()=>{control('send').click();await settle();},close:()=>window.close()};
}

(async()=>{
    let server=new Server(); let page=await app(server);
    check(page.control('send').disabled,'Documentary ENVIA starts disabled before private review');
    await page.open();
    check(!page.control('send').disabled&&page.downloads.length===1,'Matching preview, headers, bytes and SHA256 enable reviewed decision');
    equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).map(call=>call.data.action),
        ['lookup','review-state','preview','download'],'Document opens with read-only case binding, current permissions and exact evidence state');
    equal(server.mutations().length,0,'Reviewing a document never decides, applies a price or sends a message');
    await page.send();
    equal(server.mutations().map(call=>call.data.action),['resolve','bind-approved-amount','prepare','complete','reconcile-notification'],
        'Approval resolves, binds server amount, prepares, applies and records notification once');
    equal(server.calls.filter(call=>call.url.endsWith('projectSensitiveDiscountPrice.php')).map(call=>call.data.action),
        ['bind-approved-amount','inspect','prepare','complete','reconcile-notification'],'Server quote inspection precedes projection preparation');
    const resolution=server.calls.find(call=>call.data.action==='resolve');
    const projected=server.calls.filter(call=>call.url.endsWith('projectSensitiveDiscountPrice.php'));
    check(resolution.data.content_hash===hash&&resolution.data.decision==='APPROVED'&&resolution.data.uuid_validation===uuid,
        'Resolution carries the exact reviewed case, hash and operator decision');
    check(projected.every(call=>call.data.request_id===projected[0].data.request_id&&call.data.uuid_validation===uuid)
        &&resolution.data.request_id!==projected[0].data.request_id,'All projection stages retain their own single request identity');
    check(!page.memo()&&page.control('send').disabled&&page.row().textContent.includes('APLICAT'),'Only confirmed notification clears recovery and marks complete');
    // Once confirmed, the proof icon is inert and cannot trigger an extra
    // review-state / download request, even for a synthetic click.
    const readsBeforeFinalClick=server.calls.filter(call=>['lookup','review-state','preview','download'].includes(call.data.action)).length;
    check(page.control('document').disabled,'Resolved discount locks the documentary icon');
    page.control('document').dispatchEvent(new page.window.Event('click',{bubbles:true})); await settle();
    equal(server.calls.filter(call=>['lookup','review-state','preview','download'].includes(call.data.action)).length,
        readsBeforeFinalClick,'Resolved proof never reopens or requests document bytes');
    check(!page.row().querySelector('.validation-row-status,.validation-mail-status,.validation-availability-status')
        &&feedbackFor(page.row()).textContent.includes('Validació aplicada.'),
        'The original action column has buttons only; messages live below its table');
    equal(page.errors,[],'Documentary flow has no DOM exceptions'); page.close();

    // READ is repeatable: closing the temporary blob viewer must not consume
    // case access or require a new case / grant / review mutation.
    server=new Server(); page=await app(server);
    await page.open();
    const firstViewer=page.window.document.querySelector('#validation-document-viewer');
    check(firstViewer!==null&&page.downloads.length===1,'First permitted document view creates a private blob');
    firstViewer.querySelector('[data-action="close-document"]').click();
    check(page.window.document.querySelector('#validation-document-viewer')===null,
        'Closing the private viewer releases the temporary dialog');
    await page.open();
    check(page.downloads.length===2&&!page.control('send').disabled,
        'Second view retrieves a fresh verified document and remains eligible to decide');
    equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).map(call=>call.data.action),
        ['lookup','review-state','preview','download','lookup','review-state','preview','download'],
        'Every open reauthenticates lookup, preview and download rather than reusing expired browser data');
    equal(server.mutations().length,0,'Repeated private document views are read-only'); page.close();

    // A denied WRITE-only review-state must not suppress separately permitted
    // READ_EVIDENCE, but cannot enable the administrative ENVIA button either.
    server=new Server(); page=await app(server);
    await page.open();
    page.window.document.querySelector('#validation-document-viewer [data-action="close-document"]').click();
    server.reviewForbidden=true;
    await page.open();
    check(page.downloads.length===2,'A denied decision preflight still permits reopening authorized READ bytes');
    check(page.control('send').disabled,'No new manual decision can be sent without a verified decision preflight');
    check(page.row().textContent.includes('Document obert només per consultar'),
        'The operator sees an explicit read-only status after the WRITE-only preflight fails');
    equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).slice(-4).map(call=>call.data.action),
        ['lookup','review-state','preview','download'],
        'Read-only fallback rechecks the exact case and private bytes on the second open');
    equal(server.mutations().length,0,'A denied decision preflight causes no SIF/WEB mutation'); page.close();

    server=new Server(); page=await app(server); page.control('verify').click(); await page.open(); await page.send();
    check(page.control('document').disabled,'Resolved rejected discount cannot reopen the justification');
    check(server.calls.find(call=>call.data.action==='resolve').data.decision==='REJECTED','NO binds rejection to the reviewed document');
    check(!server.calls.some(call=>call.data.action==='bind-approved-amount'),'Rejection never calls approved amount binding');
    check(page.row().textContent.includes('APLICAT'),'Rejection completes using its own server projection'); page.close();

    for(const [label,alter] of [
        ['other enrollment',result=>({...result,lookup:{...result.lookup,id_insc:78}})],
        ['malformed case UUID',result=>({...result,lookup:{...result.lookup,uuid_validation:'invalid'}})],
    ]) {
        server=new Server(); server.alterLookup=alter; page=await app(server); await page.open();
        check(page.control('send').disabled&&page.downloads.length===0,label+' cannot enable a decision');
        check(!server.calls.some(call=>call.data.action==='preview'),label+' stops before private preview'); page.close();
    }
    for(const [label,patch] of [
        ['preview from another case',{uuid_validation:otherUuid}],['preview with invalid hash',{content_hash:'invalid'}],
        ['preview with unexpected MIME',{mime_type:'text/html'}],['oversize preview',{size_bytes:2097153}],
    ]) {
        server=new Server(); server.alterPreview=result=>({...result,...patch}); page=await app(server); await page.open();
        check(page.control('send').disabled&&!server.calls.some(call=>call.data.action==='download'),label+' stops before download'); page.close();
    }
    for(const [label,alter] of [
        ['header hash mismatch',download=>{download.hash='f'.repeat(64);}],
        ['MIME mismatch',download=>{download.mime='image/png';}],
        ['truncated bytes',download=>{download.bytes=evidence.subarray(1);}],
        ['altered bytes',download=>{download.bytes=Buffer.alloc(evidence.length,65);}],
    ]) {
        server=new Server(); server.alterDownload=alter; page=await app(server); await page.open();
        check(page.control('send').disabled&&page.downloads.length===0,label+' never marks the proof reviewed');
        equal(server.mutations().length,0,label+' cannot cause any mutation'); page.close();
    }

    for(const [code,expected] of [
        ['UC116_CASE_RESOLVED','ja està resolta'],
        ['UC116_DOCUMENT_ABSENT','No consta cap justificant'],
        ['UC116_DOCUMENT_INTEGRITY','integritat del justificant'],
        ['UC116_DOCUMENT_CONFLICT','conflicte 409']
    ]) {
        server=new Server();server.forcedDocument409=code;page=await app(server);await page.open();
        check(feedbackFor(page.row()).textContent.includes(expected),'Typed 409 has a precise below-table explanation: '+code);
        check(!page.row().querySelector('.validation-row-status')&&page.control('send').disabled,
            '409 does not add an error under ENVIA: '+code);
        equal(server.mutations().length,0,'409 never performs a fiscal or commercial mutation: '+code);
        if (code === 'UC116_CASE_RESOLVED') {
            const requestsBefore = server.calls.length;
            check(page.control('document').disabled,'A typed resolved-case 409 disables the icon immediately');
            page.control('document').dispatchEvent(new page.window.Event('click',{bubbles:true})); await settle();
            equal(server.calls.length,requestsBefore,'Resolved-case 409 never repeats lookup or preview');
        }
        page.close();
    }
    server=new Server(); server.lose.add('complete'); page=await app(server); await page.open(); await page.send();
    const originalProjection=server.calls.find(call=>call.data.action==='complete').data.request_id;
    check(page.memo()?.stage==='reconcile'&&page.memo()?.projectionId===originalProjection,
        'Potentially committed WEB completion is stored as same-ID reconciliation before the call');
    const saved=page.saved(); const beforeReload=server.mutations().length; page.close();
    page=await app(server,{saved});
    check(page.row()&&server.calls.some(call=>call.data.action==='detail'),'Recovery restores a resolved enrollment absent from pending queue');
    equal(server.mutations().length,beforeReload,'Reload never automatically replays a documentary mutation');
    await page.send();
    equal(server.calls.filter(call=>call.data.action==='complete').length,1,'Recovery never repeats a possibly committed complete');
    check(server.calls.some(call=>call.data.action==='reconcile'&&call.data.request_id===originalProjection),
        'Explicit retry reconciles the original projection identity');
    check(!page.memo()&&page.row().textContent.includes('APLICAT'),'Confirmed recovery completes the same row'); page.close();

    server=new Server(); server.alterReply=(action,result)=>action==='complete'?{...result,request_id:otherUuid}:result;
    page=await app(server); await page.open(); await page.send();
    check(page.memo()?.stage==='reconcile'&&!server.calls.some(call=>call.data.action==='reconcile-notification'),
        'Completion for another request remains uncertain and cannot queue an apparent success'); page.close();

    server=new Server(); server.lose.add('reconcile-notification'); page=await app(server); await page.open(); await page.send();
    check(page.memo()?.stage==='notify','Lost notification acknowledgment preserves a notification-only retry');
    const savedNotify=page.saved(); const beforeNotify=server.mutations().length; page.close(); page=await app(server,{saved:savedNotify}); await page.send();
    equal(server.mutations().slice(beforeNotify).map(call=>call.data.action),['reconcile-notification'],
        'Notification retry cannot resolve or apply the commercial result again'); page.close();

    const memo={requestId:resolveId,decision:'1',channel:'DOCUMENTARY',stage:'resolve',validation:otherUuid,hash,projectionId};
    server=new Server(); page=await app(server,{saved:{[storageKey]:JSON.stringify({'discounts:77':memo})}});
    await page.send();
    equal(server.mutations().length,0,'Recovery rebinds the saved case to its row before any mutation');
    check(server.calls.some(call=>call.data.action==='lookup'),'Recovery independently verifies current enrollment binding without an extra grant'); page.close();

    server=new Server(); server.canDecide=false;
    page=await app(server,{saved:{[storageKey]:JSON.stringify({'discounts:77':{...memo,validation:uuid}})}});
    check(page.control('send').disabled,'Current documentary capability can revoke a recovered action');
    page.control('send').dispatchEvent(new page.window.Event('click',{bubbles:true})); await settle();
    equal(server.mutations().length,0,'Programmatic click cannot bypass current documentary capability'); page.close();

    server=new Server(); page=await app(server,{failStorage:true}); await page.open(); await page.send();
    equal(server.mutations().length,0,'Unpersistable recovery identity prevents the first documentary mutation'); page.close();
    for(const state of ['NOT_PROVIDED','UNAVAILABLE','LEGACY_UNVERIFIED']) {
        server=new Server();server.evidenceState=state;page=await app(server);await page.open();
        check(page.downloads.length===0&&!page.control('send').disabled,'Explicit administrative denial available for '+state);
        check(page.control('verify').disabled&&page.control('verify').textContent.includes('NO'),'Missing proof cannot be approved for '+state);
        equal(server.mutations().length,0,'Opening missing-proof state never decides for '+state);
        await page.send();
        const call=server.calls.find(call=>call.data.action==='resolve-without-evidence');
        check(call?.data.decision==='REJECTED'&&call.data.evidence_state_hash===hash&&call.data.reason===state,
            'Administrative denial binds current missing-proof reason and digest: '+state);
        check(!server.calls.some(call=>['download','resolve','bind-approved-amount'].includes(call.data.action)),
            'No fabricated evidence or approval path for '+state);
        check(server.calls.some(call=>call.data.action==='lookup'),'Missing-proof denial uses read-only enrollment binding for '+state);
        check(page.row().textContent.includes('APLICAT')&&!page.memo(),'Administrative denial completes same price/notification pipeline for '+state);
        page.close();
    }
    server=new Server();server.evidenceState='IN_PROGRESS';page=await app(server);await page.open();
    check(page.control('send').disabled&&page.downloads.length===0,'In-flight upload cannot be denied as missing or approved');
    equal(server.mutations().length,0,'In-flight proof remains pending');page.close();

    server=new Server();server.evidenceState='NOT_PROVIDED';server.lose.add('resolve-without-evidence');
    page=await app(server);await page.open();await page.send();
    const adminCall=server.calls.find(call=>call.data.action==='resolve-without-evidence');const adminSaved=page.saved();
    check(page.memo()?.mode==='WITHOUT_EVIDENCE'&&page.memo()?.reason==='NOT_PROVIDED','Lost administrative reply preserves exact mode and reason');
    page.close();page=await app(server,{saved:adminSaved});await page.send();
    const adminRetries=server.calls.filter(call=>call.data.action==='resolve-without-evidence');
    check(adminRetries.length===2&&adminRetries.every(call=>call.data.request_id===adminCall.data.request_id
        &&call.data.evidence_state_hash===hash),'Administrative retry reuses exact case digest and request identity');
    check(server.calls.some(call=>call.data.action==='lookup'),'Administrative retry rechecks enrollment without a per-case grant');
    check(!page.memo()&&page.row().textContent.includes('APLICAT'),'Recovered administrative denial finishes');page.close();

    // Even stale per-case grant flags cannot override a verified current
    // section READ/WRITE. No administrative grant is presented or requested.
    server=new Server();server.needsCaseAccess=true;server.owner=false;
    page=await app(server);await page.open();
    check(page.downloads.length===1&&!page.control('send').disabled,
        'Authorized editor reviews the matching document without a per-case grant');
    check(page.control('grant').hidden,
        'No owner-only grant action is visible in the validation table');
    check(!server.calls.some(call=>call.url.endsWith('manageSensitiveDiscountGrants.php')),
        'Documentary review never requests an administrative case grant');
    equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).slice(0,4).map(call=>call.data.action),
        ['lookup','review-state','preview','download'],
        'Review is independent of commercial preparation and grant administration');
    page.close();

    server=new Server();page=await app(server);
    check(page.control('payment').hidden && !page.row().querySelector('[data-action="payment"]'),
        'Payment access is hidden in results and absent from the row until resolution');
    await page.open();await page.send();
    check(!page.row().querySelector('[data-action="payment"]')
        && !feedbackFor(page.row()).querySelector('[data-action="payment"]').hidden,
        'Payment request is available only under the enrollment results');
    page.control('payment').click();await settle();
    const openedLink = feedbackFor(page.row()).querySelector('[data-action="payment-link"]');
    check(!page.row().querySelector('a') && openedLink && !openedLink.hidden && openedLink.href===server.payment.url,
        'Completed case shows the verified payment link only in its feedback below the table');
    equal([openedLink.target,openedLink.rel],['_blank','noopener noreferrer'],
        'Payment link opens separately without leaking a referrer');
    equal(server.calls.filter(call=>call.data.action==='payment-access').length,1,'Payment access is an explicit separate request');
    const decisionsBefore=server.mutations().length;page.control('payment').click();await settle();
    equal(server.mutations().length,decisionsBefore,'Renewing access never repeats the validation or correspondence');
    for(const reason of ['VALIDATION_PENDING','NO_PENDING_AMOUNT']){
        server.payment={id_insc:77,available:false,url:null,payment_created:false,notification_sent:false,reason};
        page.control('payment').click();await settle();
        check(openedLink.hidden && !openedLink.hasAttribute('href'),
            'Unavailable payment access leaves no usable stale link: '+reason);
        check(feedbackFor(page.row()).textContent.includes(reason==='VALIDATION_PENDING'?'Falta resoldre':'no té cap import pendent'),
            'Payment unavailability is explained: '+reason);
    }
    page.close();
    console.log('discount-validation-documentary-dom: '+checks+' checks OK');
})().catch(error=>{console.error(error.stack||error);process.exitCode=1;});
