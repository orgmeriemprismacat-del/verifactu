'use strict';

// Production PHP view/controller; synthetic queue, custody and decision IO.
// Regressions: cross-panel availability, revoked asynchronous proof reads, and
// USOC recovery after a denial changes the enrollment's current discount type.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {createHash, webcrypto} = require('node:crypto');
const {JSDOM, VirtualConsole} = require('jsdom');
const appRoot = process.env.INTRA_TABLES_SOURCE_ROOT || path.resolve(__dirname, '..');
const php = process.env.INTRA_TABLES_PHP_BIN || 'php';
const script = fs.readFileSync(path.join(appRoot, 'public/js/validar-descomptes-taules.js'), 'utf8');
const actor = 'a'.repeat(64), storageKey = 'discount-validation-tables:v1:' + actor;
const uuid = '123e4567-e89b-42d3-a456-426614174000';
const tokens = {pending:'1'.repeat(64),usoc:'2'.repeat(64),novice:'3'.repeat(64),lookup:'4'.repeat(64),evidence:'5'.repeat(64)};
const proof = Buffer.from('%PDF-1.4\nSYNTHETIC REVIEW DOCUMENT\n%%EOF');
const hash = createHash('sha256').update(proof).digest('hex');
const bytes = () => proof.buffer.slice(proof.byteOffset, proof.byteOffset + proof.byteLength);
let checks = 0;
function check(value, label) { assert.ok(value, label); ++checks; }
function equal(actual, expected, label) { assert.deepEqual(actual, expected, label); ++checks; }
const settle = async () => { for (let i=0;i<12;i++) await new Promise(resolve => setTimeout(resolve, 2)); };
const waitFor = async predicate => {
    for (let i=0;i<100;i++) {
        if(predicate())return;
        await new Promise(resolve=>setTimeout(resolve,5));
    }
    throw new Error('Synthetic deadline did not release the UI within 500ms');
};
function deferred() { let release; const promise = new Promise(resolve => {release=resolve;}); return {promise,release,started:false}; }
function availability({write=true,documentary=true,novice=true}={}) {
    return {can_write:write,documentary_read:documentary,documentary_write:write&&documentary,novice_read:novice,
        can_decide_novice:write&&novice,can_decide_usoc:write,can_decide_documentary:write&&documentary,
        decision_unavailable_reasons:{NOVICE:!write?'READ_ONLY':novice?null:'NOVICE_DECISION_DISABLED',
            USOC:write?null:'READ_ONLY',DOCUMENTARY:!write?'READ_ONLY':documentary?null:'DOCUMENTARY_LOOKUP_DISABLED'},
        documentary_read_unavailable_reason:documentary?null:'DOCUMENTARY_LOOKUP_DISABLED',
        novice_read_unavailable_reason:novice?null:'NOVICE_DECISION_DISABLED'};
}
function entry(id,channel,extra={}) {
    return {id_insc:String(id),name:'Synthetic',surname:'Person '+id,dni:'FIXTURE-'+id,email:'fixture@example.test',
        course:'CURS',edition:'2026-11',discount_type:channel==='NOVICE'?0:channel==='USOC'?4:6,
        legacy_status:0,state:'PENDING',record_unambiguous:true,record_count:1,can_start_decision:true,
        decision_channel:channel,decision_unavailable_reason:null,...extra};
}
const json = body => ({ok:true,status:200,headers:{get:()=>null},json:async()=>body});
class Server {
    constructor() {
        this.rows={novices:[entry(101,'NOVICE')],discounts:[entry(201,'DOCUMENTARY')]};
        this.current=availability();this.calls=[];this.downloadPause=null;this.detailFailure=null;
    }
    async fetch(url,options) {
        const data=Object.fromEntries(new URLSearchParams(String(options.body)));
        this.calls.push({url,data});
        assert.equal(options.method,'POST');assert.equal(options.credentials,'same-origin');
        assert.equal(options.redirect,'error');assert.equal(options.cache,'no-store');
        if(url.endsWith('/discountValidationQueue.php')) {
            assert.equal(data.csrfToken,tokens.pending);
            if(data.action==='detail' && this.detailFailure) return {
                ok:false,status:this.detailFailure,headers:{get:()=>null},
                json:async()=>({ok:false,code:this.detailFailure===409
                    ?'DISCOUNT_QUEUE_ENTRY_UNAVAILABLE':'DISCOUNT_QUEUE_UNAVAILABLE',ref:'b'.repeat(16)})
            };
            const rows=this.rows[data.kind];
            const result=data.action==='detail'
                ? {kind:data.kind,entry:{...rows.find(row=>row.id_insc===data.idInsc)}}
                : {kind:data.kind,entries:rows.filter(row=>row.legacy_status===0||row.legacy_status===null).map(row=>({...row})),
                    has_more:false,next_cursor:null};
            return json({ok:true,...this.current,result});
        }
        if(url.endsWith('/manageSensitiveDiscountEvidence.php')) {
            assert.equal(data.csrfToken,tokens.evidence);
            if(data.action==='prepare-enrollment') return json({ok:true,id_insc:Number(data.id_insc),uuid_validation:uuid,
                needs_case_access:false,can_manage_case_access:false,allowed_actions:['preview','download','resolve']});
            if(data.action==='review-state') return json({ok:true,uuid_validation:uuid,evidence_state:'REVIEWABLE',
                evidence_state_hash:hash,allowed_decisions:['APPROVED','REJECTED']});
            if(data.action==='preview') return json({ok:true,uuid_validation:uuid,content_hash:hash,
                mime_type:'application/pdf',size_bytes:proof.byteLength});
            if(data.action!=='download') throw new Error('Wrong documentary action '+data.action);
        } else if(url.endsWith('/sendMsgValidatCurosDescomptes.php')) {
            assert.equal(data.csrfToken,tokens.usoc);
            if(data.action==='payment-access') return json({ok:true,status:'ACCESS_CREATED',access:{id_insc:Number(data.idInsc),
                purpose:'ENROLLMENT_ACCESS_ONLY',payment_created:false,notification_sent:false,
                url:'https://pay-dev.prisma.cat/pagament/usoc2.synthetic-recovery'}});
            assert.equal(data.action,'decide');
            return json({ok:true,idInsc:Number(data.idInsc),requestId:data.requestId,status:'ALREADY_APPLIED',
                validDesc:2,notificationSent:false,notificationStatus:'PENDING',
                notification_deliveries:{ALUMNE:'SENT',SECRETARIA:'PENDING'}});
        } else if(url.endsWith('/reviewNoviceQualification.php')) {
            assert.equal(data.csrfToken,tokens.novice);
        } else throw new Error('Unexpected synthetic route '+url);
        return {ok:true,status:200,headers:{get:name=>({
            'content-type':'application/pdf','x-uc020b-content-sha256':hash,'x-uc111-content-sha256':hash,
        })[name.toLowerCase()]||null},arrayBuffer:async()=>{
            const pause=this.downloadPause;
            if(pause){pause.started=true;await pause.promise;}
            return bytes();
        }};
    }
}
function feedbackFor(row) {
    if (!row) return null;
    return row.closest('[data-validation-kind]')?.querySelector('[data-feedback-id="' + row.dataset.enrollmentId + '"]') || null;
}
async function app(server,layout,{saved={},digestPause=null,shortDeadline=false}={}) {
    const html=execFileSync(php,['-r',
        'require $argv[1]; echo IntranetDiscountValidationView::render(json_decode($argv[2],true,16,JSON_THROW_ON_ERROR));',
        path.join(appRoot,'app/IntranetDiscountValidationView.php'),
        JSON.stringify({actor_scope:actor,layout,...server.current})],{encoding:'utf8'});
    const metaNames={pending:'validation-pending',usoc:'validar-descomptes',novice:'validar-docent-novell',lookup:'validation-lookup',evidence:'validation-evidence'};
    const head=Object.entries(tokens).map(([key,value])=>'<meta name="csrf-token-'+metaNames[key]+'" content="'+value+'">').join('');
    const errors=[],created=[],revoked=[];
    const virtualConsole=new VirtualConsole();virtualConsole.on('jsdomError',error=>errors.push(error));
    const route=layout==='alternative'?'/alumnes/validar-descomptes-alternatiu/':'/alumnes/validar-descomptes/';
    const dom=new JSDOM('<!doctype html><html><head>'+head+'</head><body>'+html+'</body></html>',
        {url:'https://intranet-dev.prisma.cat'+route,runScripts:'outside-only',virtualConsole});
    const {window}=dom;window.confirm=()=>true;window.fetch=(...args)=>server.fetch(...args);
    if(shortDeadline){
        const originalTimeout=window.setTimeout.bind(window);
        window.setTimeout=(handler,delay,...args)=>originalTimeout(handler,delay===45000?40:delay,...args);
    }
    Object.defineProperty(window.crypto,'subtle',{value:{digest:async(...args)=>{
        if(digestPause&&!digestPause.completed){digestPause.started=true;await digestPause.promise;digestPause.completed=true;}
        return webcrypto.subtle.digest(...args);
    }}});
    window.URL.createObjectURL=blob=>{created.push(blob);return 'blob:synthetic-'+created.length;};
    window.URL.revokeObjectURL=url=>revoked.push(url);
    for(const[key,value]of Object.entries(saved))window.sessionStorage.setItem(key,value);
    window.eval(script);await settle();
    const row=(kind,id)=>window.document.querySelector('[data-validation-kind="'+kind+'"] [data-enrollment-id="'+id+'"]');
    return {window,document:window.document,errors,created,revoked,row,
        control:(kind,id,action)=>row(kind,id)?.querySelector('[data-action="'+action+'"]')
            || feedbackFor(row(kind,id))?.querySelector('[data-action="'+action+'"]'),
        refresh:async kind=>{window.document.querySelector('[data-validation-kind="'+kind+'"] [data-action="refresh"]').click();await settle();},
        close:()=>window.close()};
}

(async()=>{
    for(const layout of ['original','alternative']) {
        let server=new Server();server.current=availability({write:false});
        server.rows.discounts=[entry(201,'USOC',{can_start_decision:false,decision_unavailable_reason:'READ_ONLY'}),
            entry(202,'USOC',{can_start_decision:false,decision_unavailable_reason:'ENROLLMENT_NOT_ACTIVE'}),
            entry(203,'USOC',{can_start_decision:false,decision_unavailable_reason:'AMBIGUOUS_RECORD',
                legacy_status:null,state:'REVIEW_REQUIRED',record_unambiguous:false,record_count:2})];
        let page=await app(server,layout);
        check(page.control('discounts',201,'verify').disabled,layout+': initially readonly row cannot change decision');
        server.current=availability();server.rows.discounts[0].can_start_decision=true;
        server.rows.discounts[0].decision_unavailable_reason=null;
        await page.refresh('novices');
        check(!page.control('discounts',201,'verify').disabled,layout+': refreshing other panel enables eligible restored WRITE');
        if(layout==='alternative') {
            const select=page.control('discounts',201,'verify');select.value='1';
            select.dispatchEvent(new page.window.Event('change',{bubbles:true}));
        }
        check(!page.control('discounts',201,'send').disabled,layout+': restored WRITE permits an explicit USOC decision');
        for(const id of [202,203])check(page.control('discounts',id,'verify').disabled&&page.control('discounts',id,'send').disabled,
            layout+': runtime enablement cannot repair inactive/ambiguous row '+id);
        check(!feedbackFor(page.row('discounts',201)).querySelector('.validation-availability-status').textContent,
            layout+': readonly explanation does not survive a coherent current WRITE snapshot');
        equal(page.errors,[],layout+': cross-panel refresh has no DOM exceptions');page.close();

        for(const status of [409,503]) {
            server=new Server();server.rows.discounts=[];server.detailFailure=status;
            const saved={[storageKey]:JSON.stringify({'discounts:201':{
                channel:'USOC',decision:'0',requestId:uuid,stage:'decide'
            }})};
            page=await app(server,layout,{saved});
            const queueStatus=()=>page.document.querySelector(
                '[data-validation-kind="discounts"] [data-role="queue-status"]').textContent;
            const review=()=>page.document.querySelector(
                '[data-validation-kind="discounts"] .validation-recovery-review');
            const stored=()=>JSON.parse(page.window.sessionStorage.getItem(storageKey)||'{}');
            const reads=()=>server.calls.filter(call=>call.data.action==='detail').length;
            if(status===409) {
                check(!queueStatus().includes('(409)') && review() && !review().hidden,
                    layout+': orphan 409 is isolated outside the normal pending queue');
                check(review().textContent.includes('Inscripció 201:') && review().textContent.includes('(409)')
                    && review().textContent.includes('No s’ha perdut la petició original')
                    && review().textContent.includes('Referència tècnica: '+ 'b'.repeat(16)),
                    layout+': orphan review shows enrollment and safe technical reference');
                const firstReads=reads();await page.refresh('discounts');
                equal(reads(),firstReads,layout+': known orphan does not repeat detail 409 on each refresh');
                const reviewKey='discount-validation-review:v1:'+actor;
                const savedReview=JSON.parse(page.window.sessionStorage.getItem(reviewKey));
                equal(savedReview['discounts:201'].requestId,uuid,
                    layout+': blocked local recovery stays bound to the original request ID');
                equal(savedReview['discounts:201'].reason,'ENTRY_UNAVAILABLE',
                    layout+': a stored 409 stays isolated across browser session restore');
                check(Number.isSafeInteger(stored()['discounts:201'].createdAt)
                    && stored()['discounts:201'].requestId===uuid,
                    layout+': a legacy memo is migrated with creation date but no identity change');
                const restored={
                    [storageKey]:page.window.sessionStorage.getItem(storageKey),
                    [reviewKey]:page.window.sessionStorage.getItem(reviewKey)
                };
                page.close();server=new Server();server.rows.discounts=[];server.detailFailure=409;
                page=await app(server,layout,{saved:restored});
                equal(reads(),0,layout+': restored Chrome session does not repeat blocked 409');
                check(!review().hidden,layout+': review state survives a restored tab');
                review().querySelectorAll('button')[0].click();await settle();
                equal(reads(),1,layout+': manual read-only recheck is explicitly triggered');
                check(!review().hidden,layout+': repeated 409 remains in review');
                review().querySelectorAll('button')[1].click();await settle();
                equal(stored(),{},layout+': explicit operator confirmation discards only the orphan local memo');
                await page.refresh('discounts');
                equal(reads(),1,layout+': discarded memo does not resurrect or query the deleted enrollment');
            } else {
                check(queueStatus().includes('Inscripció 201:')
                    && queueStatus().includes('Referència tècnica: '+ 'b'.repeat(16))
                    && queueStatus().includes('(503)'),
                    layout+': temporary 503 retains actionable technical error for investigation');
                await page.refresh('discounts');
                equal(reads(),2,layout+': transient DB read is retried on next manual refresh');
            }
            equal(server.calls.filter(call=>call.data.action==='decide').length,0,
                layout+': status '+status+' recovery never starts a new decision');
            equal(page.errors,[],layout+': status '+status+' recovery has no DOM exceptions');page.close();
        }
        // Twenty-four-hour TTL applies even when Chrome restores a saved tab.
        for(const rowVisible of [false,true]) {
            server=new Server();
            server.rows.discounts=rowVisible?[entry(201,'USOC')]:[];
            server.detailFailure=409;
            const old=Date.now()-25*60*60*1000;
            const saved={[storageKey]:JSON.stringify({'discounts:201':{
                channel:'USOC',decision:'0',requestId:uuid,stage:'decide',createdAt:old
            }})};
            page=await app(server,layout,{saved});
            const review=()=>page.document.querySelector(
                '[data-validation-kind="discounts"] .validation-recovery-review');
            check(!review().hidden && review().textContent.includes('caducat (24 h)'),
                layout+': 24h TTL quarantines expired retry with row visible='+rowVisible);
            equal(server.calls.filter(call=>call.data.action==='detail').length,0,
                layout+': expired retry does not automatically query detail');
            check(JSON.parse(page.window.sessionStorage.getItem(storageKey))['discounts:201'].requestId===uuid,
                layout+': expiration preserves the original request ID');
            if(rowVisible) {
                check(page.control('discounts',201,'send').disabled,
                    layout+': expired retry cannot send a decision without operator intervention');
            }
            server.detailFailure=null;
            server.rows.discounts=[entry(201,'USOC')];
            review().querySelectorAll('button')[0].click();await settle();
            const resumed=JSON.parse(page.window.sessionStorage.getItem(storageKey))['discounts:201'];
            check(resumed.requestId===uuid && resumed.createdAt>old && review().hidden,
                layout+': explicit verified WEB read renews active TTL without replacing request ID');
            check(page.row('discounts',201) && !page.control('discounts',201,'send').disabled,
                layout+': restored same-request retry becomes available only after explicit recheck');
            equal(server.calls.filter(call=>call.data.action==='decide').length,0,
                layout+': TTL renewal makes no decision or notification by itself');
            equal(page.errors,[],layout+': 24h expiry has no DOM exceptions');page.close();
        }

        for(const type of [0,1]) {
            server=new Server();server.rows.discounts=[entry(201,'USOC',{discount_type:type,decision_channel:null,
                legacy_status:2,state:'REJECTED',can_start_decision:false,decision_unavailable_reason:'NOT_PENDING'})];
            const saved={[storageKey]:JSON.stringify({'discounts:201':{channel:'USOC',decision:'0',requestId:uuid,stage:'decide'}})};
            page=await app(server,layout,{saved});
            check(page.row('discounts',201),layout+': denied USOC recovered outside the pending queue, type '+type);
            page.control('discounts',201,'send').click();await settle();
            check(page.control('discounts',201,'send').textContent.includes('APLICAT'),layout+': original decision confirmed on recovery');
            equal(JSON.parse(page.window.sessionStorage.getItem(storageKey)||'{}'),{},layout+': only completed original memo cleared');
            check(!page.row('discounts',201).querySelector('[data-action="payment"]')
                && !feedbackFor(page.row('discounts',201)).querySelector('[data-action="payment"]').hidden,
                layout+': recovered payment request belongs to results, not the row');
            page.control('discounts',201,'payment').click();await settle();
            const access=server.calls.at(-1);
            equal([access.url,access.data.action],['/ajax/alumnes/sendMsgValidatCurosDescomptes.php','payment-access'],
                layout+': payment still belongs to USOC after memo cleared and discount type '+type);
            const paymentLink=feedbackFor(page.row('discounts',201)).querySelector('a[target="_blank"]');
            check(!page.row('discounts',201).querySelector('a[target="_blank"]') && paymentLink && !paymentLink.hidden,
                layout+': recovered USOC exposes its verified payment access below the table');
            equal(page.errors,[],layout+': recovery payment has no DOM exceptions');page.close();
        }

        for(const kind of ['novices','discounts'])for(const phase of ['download','digest']) {
            server=new Server();const pause=deferred();
            if(phase==='download')server.downloadPause=pause;
            page=await app(server,layout,{digestPause:phase==='digest'?pause:null});
            const id=kind==='novices'?101:201;
            page.control(kind,id,'document').click();await settle();
            check(pause.started,layout+': '+kind+' read is paused during '+phase);
            server.current=availability(kind==='novices'?{novice:false}:{documentary:false});
            const other=kind==='novices'?'discounts':'novices';await page.refresh(other);
            // Enabling again must not authorize bytes requested under the old
            // read generation. A new explicit open is required after revocation.
            server.current=availability();await page.refresh(other);
            pause.release();await settle();
            equal(page.created.length,0,layout+': revoked '+kind+' '+phase+' creates no blob even after re-enable');
            check(!page.document.querySelector('#validation-document-viewer'),layout+': revoked asynchronous proof opens no viewer');
            check(!feedbackFor(page.row(kind,id)).querySelector('.validation-row-status').textContent.includes('obert al visor'),
                layout+': obsolete proof cannot claim successful visual review');
            server.downloadPause=null;
            page.control(kind,id,'document').click();await settle();
            equal(page.created.length,1,layout+': a fresh authorized '+kind+' read succeeds after revocation');
            check(page.document.querySelector('#validation-document-viewer'),layout+': fresh proof viewer is visible');
            page.document.querySelector('[data-action="close-document"]').click();await settle();
            equal(page.revoked.length,1,layout+': closing fresh proof releases its object URL');
            equal(page.errors,[],layout+': asynchronous proof recovery has no DOM exceptions');page.close();
        }

        // A response may deliver headers promptly and then never finish its
        // JSON body. The 45s production timeout is accelerated to 40ms here.
        server=new Server();let held=deferred(),stall=true;
        let baseFetch=server.fetch.bind(server);
        server.fetch=async(url,options)=>{
            const response=await baseFetch(url,options);
            const data=Object.fromEntries(new URLSearchParams(String(options.body)));
            if(stall&&url.endsWith('/discountValidationQueue.php')&&data.kind==='novices') {
                held.started=true;return {...response,json:async()=>{await held.promise;return response.json();}};
            }
            return response;
        };
        page=await app(server,layout,{shortDeadline:true});
        await waitFor(()=>!page.document.querySelector('[data-validation-kind="novices"] [data-action="refresh"]').disabled);
        check(held.started&&!page.row('novices',101),layout+': stalled JSON queue releases refresh without inventing rows');
        stall=false;held.release();await page.refresh('novices');
        check(page.row('novices',101),layout+': queue can recover after stalled JSON body');
        equal(page.errors,[],layout+': queue deadline leaves no DOM exception');page.close();

        server=new Server();held=deferred();server.downloadPause=held;
        page=await app(server,layout,{shortDeadline:true});
        page.control('novices',101,'document').click();
        await waitFor(()=>held.started);await waitFor(()=>!page.control('novices',101,'document').disabled);
        equal(page.created.length,0,layout+': stalled binary response body releases row without creating a blob');
        check(!page.control('novices',101,'document').disabled,layout+': document can be opened again after body timeout');
        server.downloadPause=null;held.release();await settle();
        equal(page.created.length,0,layout+': late timed-out body cannot reopen the viewer');
        page.control('novices',101,'document').click();await settle();
        equal(page.created.length,1,layout+': fresh document read succeeds after a body timeout');
        page.document.querySelector('[data-action="close-document"]').click();await settle();
        equal(page.errors,[],layout+': binary deadline leaves no DOM exception');page.close();

        server=new Server();server.rows.discounts=[entry(201,'USOC')];held=deferred();stall=true;
        baseFetch=server.fetch.bind(server);
        server.fetch=async(url,options)=>{
            const response=await baseFetch(url,options);
            const data=Object.fromEntries(new URLSearchParams(String(options.body)));
            if(url.endsWith('/sendMsgValidatCurosDescomptes.php')&&data.action==='decide') {
                server.rows.discounts[0].legacy_status=2;server.rows.discounts[0].state='REJECTED';
                if(stall){held.started=true;return {...response,json:async()=>{await held.promise;return response.json();}};}
            }
            return response;
        };
        page=await app(server,layout,{shortDeadline:true});
        const choice=page.control('discounts',201,'verify');
        if(layout==='alternative'){choice.value='0';choice.dispatchEvent(new page.window.Event('change',{bubbles:true}));}
        else choice.click();
        page.control('discounts',201,'send').click();await waitFor(()=>held.started);
        await waitFor(()=>!page.control('discounts',201,'send').disabled);
        const firstRequest=server.calls.find(call=>call.data.action==='decide').data.requestId;
        const saved=JSON.parse(page.window.sessionStorage.getItem(storageKey)||'{}');
        check(saved['discounts:201']?.requestId===firstRequest&&saved['discounts:201']?.decision==='0',
            layout+': a timed-out committed write keeps the exact original recovery identity and direction');
        check(feedbackFor(page.row('discounts',201)).textContent.includes('No s’ha pogut confirmar l’operació. Torna-ho a provar amb la mateixa validació.'),
            layout+': uncertain JSON body retains the exact requested retry message');
        stall=false;held.release();await settle();
        check(JSON.parse(page.window.sessionStorage.getItem(storageKey)||'{}')['discounts:201']?.requestId===firstRequest,
            layout+': a late timed-out reply cannot erase pending recovery');
        equal(server.calls.filter(call=>call.data.action==='decide').length,1,layout+': timeout never automatically repeats decision');
        page.control('discounts',201,'send').click();await settle();
        equal(server.calls.filter(call=>call.data.action==='decide').map(call=>call.data.requestId),[firstRequest,firstRequest],
            layout+': explicit retry reuses the same business request');
        check(page.control('discounts',201,'send').textContent.includes('APLICAT'),layout+': bounded body timeout remains recoverable');
        equal(page.errors,[],layout+': decision deadline leaves no DOM exception');page.close();

        for(const denial of [401,403]) {
            server=new Server();held=deferred();let deny=false;
            baseFetch=server.fetch.bind(server);
            server.fetch=async(url,options)=>{
                const response=await baseFetch(url,options);
                const data=Object.fromEntries(new URLSearchParams(String(options.body)));
                if(url.endsWith('/discountValidationQueue.php')) {
                    if(data.kind==='novices'&&!held.started){
                        held.started=true;return {...response,json:async()=>{await held.promise;return response.json();}};
                    }
                    if(data.kind==='discounts'&&deny)return {...response,ok:false,status:denial,json:async()=>({ok:false})};
                }
                return response;
            };
            page=await app(server,layout);
            check(held.started,layout+': initial parallel queue is still outstanding before '+denial);
            page.control('discounts',201,'document').click();await settle();
            check(page.document.querySelector('#validation-document-viewer'),layout+': proof initially opens before READ rejection');
            deny=true;await page.refresh('discounts');
            check(!page.document.querySelector('#validation-document-viewer')&&page.control('discounts',201,'document').disabled,
                layout+': '+denial+' closes current proof and invalidates availability');
            held.release();await settle();
            check(!page.row('novices',101)&&page.control('discounts',201,'document').disabled,
                layout+': older parallel success cannot restore READ after '+denial);
            deny=false;await page.refresh('discounts');
            check(!page.control('discounts',201,'document').disabled,layout+': explicit fresh authorized read recovers after '+denial);
            equal(page.errors,[],layout+': authority change has no DOM exceptions');page.close();
        }
    }
    console.log('discount-validation-refresh-recovery-dom: '+checks+' checks PASS; synthetic IO only');
})().catch(error=>{console.error(error);process.exitCode=1;});
