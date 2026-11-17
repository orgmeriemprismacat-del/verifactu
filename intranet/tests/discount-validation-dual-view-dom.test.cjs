'use strict';

// Actual PHP presentations and shared browser controller. API, document bytes,
// session storage and mail states are synthetic; no live grants or sends.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {createHash, webcrypto} = require('node:crypto');
const {JSDOM, VirtualConsole} = require('jsdom');
const root = process.env.INTRA_TABLES_SOURCE_ROOT || path.resolve(__dirname, '..');
const php = process.env.INTRA_TABLES_PHP_BIN || 'php';
const source = fs.readFileSync(path.join(root,'public/js/validar-descomptes-taules.js'),'utf8');
const actor = 'b'.repeat(64);
const storageKey = 'discount-validation-tables:v1:' + actor;
const validation = '123e4567-e89b-42d3-a456-426614174000';
const tokens = {pending:'1'.repeat(64),usoc:'2'.repeat(64),novice:'3'.repeat(64),lookup:'4'.repeat(64),evidence:'5'.repeat(64)};
const ids = {NOVICE:'101',USOC:'201',DOCUMENTARY:'202'};
const kind = channel => channel === 'NOVICE' ? 'novices' : 'discounts';
let checks = 0;
function check(value,label) { assert.ok(value,label); ++checks; }
function equal(actual,expected,label) { assert.deepEqual(actual,expected,label); ++checks; }
const tick = () => new Promise(resolve=>setTimeout(resolve,2));
async function settle() { for (let i=0;i<20;++i) await tick(); }
function render(layout,options={}) {
    return execFileSync(php,['-r',
        'require $argv[1]; echo IntranetDiscountValidationView::render(json_decode($argv[2],true,16,JSON_THROW_ON_ERROR));',
        path.join(root,'app/IntranetDiscountValidationView.php'),
        JSON.stringify({actor_scope:actor,layout,can_write:true,documentary_read:true,
            documentary_write:true,novice_read:true,...options})],{encoding:'utf8'});
}
function enrollment(channel) {
    const id = ids[channel];
    return {id_insc:id,name:'Persona '+id,surname:'Sintètica',dni:'DOC-TEST-'+id,
        email:'prova-'+id+'@example.test',course:channel==='NOVICE'?'CURS-NO-JASOM':'CURS',edition:'2026-11',
        discount_type:channel==='NOVICE'?1:channel==='USOC'?4:6,
        legacy_status:0,state:'PENDING',record_count:1,record_unambiguous:true,
        can_start_decision:true,decision_channel:channel,decision_unavailable_reason:null};
}
function json(body,status=200) {
    let consumed=false;
    return {ok:status>=200&&status<300,status,headers:{get:key=>key.toLowerCase()==='content-type'?'application/json':null},
        json:async()=>{assert.equal(consumed,false,'each HTTP body is consumed once');consumed=true;return body;}};
}
class Server {
    constructor() {
        this.rows=Object.fromEntries(Object.keys(ids).map(channel=>[channel,enrollment(channel)]));
        this.calls=[];this.errors=[];this.canWrite=true;this.documentaryRead=true;this.projection=true;this.noviceRead=true;
        this.usocEnabled=true;this.needsCaseAccess=false;this.noviceStatus=200;this.downloadStatus=200;
        this.losses=new Map();this.deliveries={ALUMNE:'SENT',SECRETARIA:'FAILED'};
        this.mime='application/pdf';this.bytes=Buffer.from('%PDF-1.4\nSYNTHETIC PRIVATE PROOF\n%%EOF\n');
        this.resolution=null;this.projections=new Set();this.notifyCount=0;
    }
    availability() {
        const readReason=this.documentaryRead?null:'DOCUMENTARY_LOOKUP_DISABLED';
        return {can_write:this.canWrite,documentary_read:this.documentaryRead,
            documentary_write:this.canWrite&&this.documentaryRead&&this.projection,novice_read:this.noviceRead,
            can_decide_novice:this.canWrite&&this.noviceRead,can_decide_usoc:this.canWrite&&this.usocEnabled,
            can_decide_documentary:this.canWrite&&this.documentaryRead&&this.projection,
            decision_unavailable_reasons:{NOVICE:!this.canWrite?'READ_ONLY':this.noviceRead?null:'NOVICE_DECISION_DISABLED',
                USOC:!this.canWrite?'READ_ONLY':this.usocEnabled?null:'USOC_DISABLED',
                DOCUMENTARY:!this.canWrite?'READ_ONLY':readReason||(!this.projection?'DOCUMENTARY_PROJECTION_DISABLED':null)},
            documentary_read_unavailable_reason:readReason,novice_read_unavailable_reason:this.noviceRead?null:'NOVICE_DECISION_DISABLED'};
    }
    present(row) {
        const availability=this.availability();
        const reason=row.legacy_status!==0?'NOT_PENDING':!row.record_unambiguous?'AMBIGUOUS_RECORD':
            row.decision_unavailable_reason||availability.decision_unavailable_reasons[row.decision_channel];
        return {...row,can_start_decision:reason===null,decision_unavailable_reason:reason};
    }
    hash() { return createHash('sha256').update(this.bytes).digest('hex'); }
    binary(header,status=200) {
        return {ok:status===200,status,headers:{get:key=>({'content-type':this.mime,[header.toLowerCase()]:this.hash()})[key.toLowerCase()]||null},
            arrayBuffer:async()=>this.bytes.buffer.slice(this.bytes.byteOffset,this.bytes.byteOffset+this.bytes.byteLength)};
    }
    lose(label,times=1) { this.losses.set(label,times); }
    maybeLose(label) {
        const count=this.losses.get(label)||0;
        if(count>0){this.losses.set(label,count-1);throw new TypeError('Synthetic lost acknowledgement after durable commit');}
    }
    mutations() { return this.calls.filter(call=>/sendMsgValidat/.test(call.url)
        || call.url.endsWith('projectSensitiveDiscountPrice.php')&&call.data.action!=='inspect'
        || call.data.action==='resolve'); }
    async fetch(url,options={}) {
        const data=Object.fromEntries(new URLSearchParams(String(options.body||'')));
        const call={url,data};this.calls.push(call);
        try {
            assert.equal(options.method,'POST');assert.equal(options.credentials,'same-origin');
            assert.equal(options.redirect,'error');assert.equal(options.cache,'no-store');
            assert.equal(options.headers['X-Requested-With'],'XMLHttpRequest');
            if(url==='/ajax/alumnes/discountValidationQueue.php') {
                assert.equal(data.csrfToken,tokens.pending);
                const rows=Object.values(this.rows).filter(row=>kind(row.decision_channel)===data.kind);
                const result=data.action==='detail'?{kind:data.kind,entry:this.present(rows.find(row=>row.id_insc===data.idInsc))}
                    :{kind:data.kind,entries:rows.filter(row=>row.legacy_status===0).map(row=>this.present(row)),has_more:false,next_cursor:null};
                return json({ok:true,...this.availability(),result});
            }
            if(url==='/ajax/alumnes/reviewNoviceQualification.php') {
                assert.equal(data.csrfToken,tokens.novice);assert.equal(data.idInsc,ids.NOVICE);
                return this.binary('X-UC111-Content-SHA256',this.noviceStatus);
            }
            if(url==='/ajax/uc116-justificants.php') {
                assert.equal(data.csrf,tokens.lookup);assert.equal(data.action,'lookup');assert.equal(data.idInsc,ids.DOCUMENTARY);
                return json({ok:true,lookup:{id_insc:Number(ids.DOCUMENTARY),uuid_validation:validation}});
            }
            if(url==='/ajax/alumnes/manageSensitiveDiscountEvidence.php') {
                assert.equal(data.csrfToken,tokens.evidence);
                if(data.action==='prepare-enrollment') return json({ok:true,id_insc:Number(ids.DOCUMENTARY),uuid_validation:validation,
                    needs_case_access:this.needsCaseAccess,can_manage_case_access:false,
                    allowed_actions:this.needsCaseAccess?[]:['review-state','preview','download','resolve']});
                assert.equal(data.uuid_validation,validation);
                if(data.action==='review-state') return json({ok:true,uuid_validation:validation,evidence_state:'REVIEWABLE',
                    evidence_state_hash:this.hash(),allowed_decisions:['APPROVED','REJECTED']});
                if(data.action==='preview') return json({ok:true,uuid_validation:validation,content_hash:this.hash(),mime_type:this.mime,size_bytes:this.bytes.length});
                if(data.action==='download') return this.binary('X-UC020B-Content-SHA256',this.downloadStatus);
                assert.equal(data.action,'resolve');assert.equal(data.content_hash,this.hash());
                this.resolution={...data};
                return json({ok:true,uuid_validation:validation,status:data.decision,projection_status:'PENDING_PROJECTION',
                    idempotency_reused:false,payment_enabled:false,notification_sent:false});
            }
            if(url==='/ajax/alumnes/projectSensitiveDiscountPrice.php') {
                assert.equal(data.csrfToken,tokens.evidence);assert.equal(data.uuid_validation,validation);
                const result={ok:true,uuid_validation:validation,payment_enabled:false,request_id:data.request_id,idempotency_reused:false};
                switch(data.action) {
                    case 'bind-approved-amount':Object.assign(result,{status:'APPROVED_AMOUNT_BOUND',commercial_applied:false});break;
                    case 'inspect':Object.assign(result,{status:'QUOTE_PREVIEW',proposed_net:'45.00',quote_revision:'synthetic-v1',requires_reconfirmation:false,commercial_applied:false});break;
                    case 'prepare':Object.assign(result,{status:'READY_FOR_WEB',web_applied:false,requires_reconfirmation:false});break;
                    case 'complete':case 'reconcile':
                        Object.assign(result,{status:'DONE',web_applied:true,notification_sent:false});
                        this.rows.DOCUMENTARY.legacy_status=this.resolution.decision==='APPROVED'?1:2;
                        this.rows.DOCUMENTARY.state=this.rows.DOCUMENTARY.legacy_status===1?'VALIDATED':'REJECTED';
                        this.projections.add(data.request_id);this.maybeLose(data.action);break;
                    case 'reconcile-notification':
                        ++this.notifyCount;
                        Object.assign(result,{status:'NOTIFICATION_RECORDED',notification_recorded:true,notification_sent:false,
                            notification_deliveries:this.deliveries});break;
                    default:throw new Error('Unexpected projection action '+data.action);
                }
                return json(result);
            }
            if(/sendMsgValidat(ProfessorNovell|CurosDescomptes)\.php$/.test(url)) {
                const channel=url.includes('ProfessorNovell')?'NOVICE':'USOC';const row=this.rows[channel];
                assert.equal(data.csrfToken,channel==='NOVICE'?tokens.novice:tokens.usoc);assert.equal(data.idInsc,row.id_insc);
                assert.match(data.requestId,/^[a-f0-9-]{36}$/);assert.ok(['0','1'].includes(data.verificat));
                if(channel==='NOVICE')assert.equal(data.responseFormat,'json');else assert.equal(data.action,'decide');
                const previous=row.legacy_status;row.legacy_status=data.verificat==='1'?1:2;row.state=row.legacy_status===1?'VALIDATED':'REJECTED';
                this.maybeLose(channel);
                return json({ok:true,idInsc:Number(row.id_insc),requestId:data.requestId,status:previous?'ALREADY_APPLIED':'APPLIED',
                    notification_queued:true,validDesc:row.legacy_status,notificationStatus:'FAILED',notificationSent:false,
                    paymentLinkCreated:false,notification_deliveries:this.deliveries});
            }
            throw new Error('Unexpected API '+url+' '+data.action);
        } catch(error) {
            if(!(error instanceof TypeError&&error.message.startsWith('Synthetic lost'))) this.errors.push(error);
            throw error;
        }
    }
}
function feedbackFor(row) {
    if (!row) return null;
    return row.closest('[data-validation-kind]')?.querySelector('[data-feedback-id="' + row.dataset.enrollmentId + '"]') || null;
}
async function app(server,layout='original',{saved={},pageOptions={}}={}) {
    const names={pending:'validation-pending',usoc:'validar-descomptes',novice:'validar-docent-novell',lookup:'validation-lookup',evidence:'validation-evidence'};
    const head=Object.entries(tokens).map(([key,value])=>'<meta name="csrf-token-'+names[key]+'" content="'+value+'">').join('');
    const errors=[];const console=new VirtualConsole();console.on('jsdomError',error=>errors.push(error));
    const dom=new JSDOM('<!doctype html><html lang="ca"><head>'+head+'</head><body>'+render(layout,pageOptions)+'</body></html>',
        {url:'https://intranet-dev.prisma.cat/alumnes/validar-descomptes'+(layout==='alternative'?'-alternatiu':'')+'/',runScripts:'outside-only',virtualConsole:console});
    const {window}=dom;const blobs=[];const revoked=[];const anchorClicks=[];const confirmations=[];
    window.fetch=(...args)=>server.fetch(...args);
    window.confirm=message=>{confirmations.push(message);return true;};
    Object.defineProperty(window.crypto,'subtle',{value:webcrypto.subtle});
    window.URL.createObjectURL=blob=>{const url='blob:https://intranet-dev.prisma.cat/synthetic-'+blobs.length;blobs.push({blob,url});return url;};
    window.URL.revokeObjectURL=url=>revoked.push(url);
    window.HTMLAnchorElement.prototype.click=function(){anchorClicks.push({href:this.href,download:this.download});};
    for(const [key,value] of Object.entries(saved))if(value!==null)window.sessionStorage.setItem(key,value);
    window.eval(source);await settle();
    const row=channel=>window.document.querySelector('[data-validation-kind="'+kind(channel)+'"] [data-enrollment-id="'+ids[channel]+'"]');
    const control=(channel,action)=>{assert.ok(row(channel),'row '+channel+' exists');return row(channel).querySelector('[data-action="'+action+'"]')
        || feedbackFor(row(channel))?.querySelector('[data-action="'+action+'"]');};
    const page={window,document:window.document,errors,blobs,revoked,anchorClicks,confirmations,row,control,
        saved:()=>({[storageKey]:window.sessionStorage.getItem(storageKey)}),
        memo:channel=>JSON.parse(window.sessionStorage.getItem(storageKey)||'{}')[kind(channel)+':'+ids[channel]],
        pick:async(channel,value)=>{const input=control(channel,'verify');assert.equal(input.disabled,false,'choice enabled');
            if(layout==='alternative'){input.value=value;input.dispatchEvent(new window.Event('change',{bubbles:true}));}
            else if((input.textContent.startsWith('SÍ')?'1':'0')!==value)input.click();await settle();},
        open:async channel=>{const button=control(channel,'document');assert.ok(button&&!button.disabled,'proof control enabled');button.focus();button.click();await settle();},
        closeViewer:()=>window.document.querySelector('[data-action="close-document"]')?.click(),
        send:async channel=>{control(channel,'send').click();await settle();},
        refresh:async channel=>{window.document.querySelector('[data-validation-kind="'+kind(channel)+'"] [data-action="refresh"]').click();await settle();},
        close:()=>{window.dispatchEvent(new window.Event('pagehide'));window.close();}};
    equal(errors,[],'production controller has no initial DOM exceptions');return page;
}
function clean(page,server,label) { equal(page.errors,[],label+' has no DOM errors');equal(server.errors,[],label+' has no unexpected API calls');page.close(); }

(async()=>{
    for(const layout of ['original','alternative']) {
        const server=new Server();server.rows.NOVICE.name='<img src=x onerror=alert(1)>';
        const page=await app(server,layout);
        const headings=layout==='original'?['Tipus descompte','Nom','Cognoms','DNI','E-mail','Verificat','Aplicar i enviar']
            :['ID','Alumne/a','Curs','Descompte','Justificant','Validar','Acció'];
        for(const table of page.document.querySelectorAll('table'))equal([...table.querySelectorAll('th')].map(el=>el.textContent),headings,layout+' seven production columns');
        equal([...page.document.querySelectorAll('[data-validation-kind]')].map(el=>el.id),['inscripcions_recent_titulat','inscripcions'],layout+' same two queues');
        check(!page.row('NOVICE').querySelector('img')&&page.row('NOVICE').textContent.includes('<img src=x onerror=alert(1)>'),layout+' untrusted student text escaped');
        equal(page.control('NOVICE','verify').tagName,layout==='alternative'?'SELECT':'BUTTON',layout+' actual decision input');
        check(layout==='alternative'?page.control('NOVICE','verify').value==='':page.control('NOVICE','verify').textContent.startsWith('SÍ'),layout+' default choice preserved');
        equal(page.control('NOVICE','send').disabled,layout==='alternative',layout+' alternative requires explicit decision');
        equal(page.control('USOC','send').disabled,layout==='alternative',layout+' USOC explicit choice');
        check(page.control('DOCUMENTARY','send').disabled,layout+' documentary requires proof review');
        check(!page.control('USOC','document'),layout+' USOC does not invent a proof file');
        if(layout==='alternative') {
            check(page.row('NOVICE').querySelector('.validation-discount-tag').textContent.includes('Alumne PrisMa'), 'novice keeps its real discount category');
            equal([...page.row('NOVICE').children].map(el=>el.dataset.label),headings,'mobile labels retain the alternative fields');
            check(page.row('NOVICE').textContent.includes('CURS-NO-JASOM')&&page.row('NOVICE').textContent.includes('2026-11'),'alternative shows course and edition');
        }
        clean(page,server,layout+' rendering');
    }

    // Both presentations execute the same YES/NO callbacks for all three channels.
    for(const layout of ['original','alternative']) for(const channel of Object.keys(ids)) for(const decision of ['1','0']) {
        const server=new Server();const page=await app(server,layout);
        if(channel!=='USOC'){await page.open(channel);check(page.document.querySelector('#validation-document-viewer'),layout+' '+channel+' proof visible');page.closeViewer();}
        await page.pick(channel,decision);check(!page.control(channel,'send').disabled,layout+' '+channel+' chosen decision enabled');
        await page.send(channel);
        equal(server.rows[channel].legacy_status,decision==='1'?1:2,layout+' '+channel+' decision applied');
        if(channel==='DOCUMENTARY') {
            equal(server.resolution.decision,decision==='1'?'APPROVED':'REJECTED',layout+' document decision binding');
            equal(server.resolution.content_hash,server.hash(),layout+' decision uses reviewed bytes');
            equal(server.calls.filter(call=>call.data.action==='resolve').length,1,layout+' one documentary resolution');
            equal(server.calls.filter(call=>call.data.action==='bind-approved-amount').length,decision==='1'?1:0,layout+' denial never binds approved amount');
        }else {
            const request=server.calls.find(call=>/sendMsgValidat/.test(call.url));
            equal(request.data.verificat,decision,layout+' '+channel+' action gets selected direction');
        }
        check(page.control(channel,'send').disabled&&page.control(channel,'send').textContent.includes('APLICAT'),layout+' '+channel+' applied decision cannot resubmit');
        check(!page.row(channel).querySelector('[data-action="payment"]')
            && !feedbackFor(page.row(channel)).querySelector('[data-action="payment"]').hidden,
            layout+' '+channel+' keeps request payment control in results for both presentations');
        check(!page.row(channel).querySelector('.validation-row-status,.validation-mail-status,.validation-availability-status')
            &&!feedbackFor(page.row(channel)).hidden,
            layout+' '+channel+' keeps notification feedback below the table, not under APLICAT');
        if(channel!=='USOC')check(page.control(channel,'document').disabled,
            layout+' '+channel+' resolved document is not clickable');
        check(feedbackFor(page.row(channel)).querySelector('.validation-row-status').textContent.startsWith('Validació aplicada.'),layout+' '+channel+' decision status remains applied');
        check(!feedbackFor(page.row(channel)).querySelector('.validation-mail-status')
            && !feedbackFor(page.row(channel)).textContent.includes('enviament no consultat'),
            layout+' '+channel+' does not display stale per-recipient mail statuses');
        check(!page.memo(channel),layout+' '+channel+' confirmed decision clears memo despite independent mail failure');
        const count=server.mutations().length;await page.send(channel);equal(server.mutations().length,count,layout+' '+channel+' mail failure does not replay decision');
        clean(page,server,layout+' '+channel+' '+decision);
    }

    // Refresh really changes page permissions and documentary availability.
    for(const layout of ['original','alternative']) {
        const server=new Server();let page=await app(server,layout,{pageOptions:{can_write:false,documentary_read:false,documentary_write:false,novice_read:false}});
        check(!page.control('NOVICE','document').disabled&&!page.control('DOCUMENTARY','document').disabled,layout+' fresh queue replaces stale page read flags');
        check(page.document.querySelector('#validar-descomptes').dataset.canWrite==='1',layout+' fresh queue replaces stale WRITE');
        if(layout==='alternative')await page.pick('NOVICE','1');
        check(!page.control('NOVICE','send').disabled,layout+' fresh WRITE permits valid novice choice');
        server.canWrite=false;await page.refresh('NOVICE');
        check(page.control('NOVICE','send').disabled&&page.control('USOC','send').disabled,layout+' one live snapshot revokes WRITE in both panels');
        check(feedbackFor(page.row('NOVICE')).textContent.includes('Només consulta')&&!page.control('DOCUMENTARY','document').disabled,layout+' explicit READ-only reason while proof remains readable');
        server.canWrite=true;await page.refresh('NOVICE');if(layout==='alternative')await page.pick('NOVICE','0');
        check(!page.control('NOVICE','send').disabled,layout+' same-page refresh restores WRITE');
        server.projection=false;await page.refresh('DOCUMENTARY');
        check(!page.control('DOCUMENTARY','document').disabled&&page.control('DOCUMENTARY','send').disabled,layout+' projection OFF preserves proof read');
        check(feedbackFor(page.row('DOCUMENTARY')).textContent.includes('l’aplicació del descompte està desactivada'),layout+' explicit projection block');
        await page.open('DOCUMENTARY');check(page.document.querySelector('#validation-document-viewer'),'read-only projection still opens proof');page.closeViewer();
        check(server.calls.some(call=>call.url==='/ajax/uc116-justificants.php'),layout+' projection OFF uses authorized READ lookup');
        server.projection=true;await page.refresh('DOCUMENTARY');await page.open('DOCUMENTARY');page.closeViewer();
        if(layout==='alternative')await page.pick('DOCUMENTARY','1');
        check(!page.control('DOCUMENTARY','send').disabled,layout+' projection ON restores send after current proof');
        server.documentaryRead=false;await page.refresh('DOCUMENTARY');
        check(page.control('DOCUMENTARY','document').disabled&&feedbackFor(page.row('DOCUMENTARY')).textContent.includes('consulta dels justificants està desactivada'),layout+' disabled lookup is explicit');
        server.documentaryRead=true;await page.refresh('DOCUMENTARY');check(!page.control('DOCUMENTARY','document').disabled,layout+' lookup re-enabled without page reload');
        server.rows.DOCUMENTARY.decision_unavailable_reason='ENROLLMENT_NOT_ACTIVE';await page.refresh('DOCUMENTARY');
        check(page.control('DOCUMENTARY','send').disabled&&feedbackFor(page.row('DOCUMENTARY')).textContent.includes('La inscripció no està activa'),layout+' inactive enrollment reason remains actionable');
        clean(page,server,layout+' availability refresh');
    }

    // Recovery survives presentation changes with the very same operation identity.
    for(const channel of Object.keys(ids)) {
        const server=new Server();if(channel==='DOCUMENTARY'){server.lose('complete');server.lose('reconcile');}else server.lose(channel,2);
        let page=await app(server,'original');
        if(channel==='DOCUMENTARY'){await page.open(channel);page.closeViewer();}await page.pick(channel,'0');await page.send(channel);
        const initial=page.memo(channel);check(initial,'uncertain '+channel+' decision is saved');
        check(feedbackFor(page.row(channel)).textContent.includes('No s’ha pogut confirmar l’operació. Torna-ho a provar amb la mateixa validació.'),'exact uncertain operation message retained');
        let saved=page.saved();let count=server.mutations().length;page.close();
        page=await app(server,'alternative',{saved});
        equal(server.mutations().length,count,channel+' switching to alternative never retries automatically');
        equal(page.memo(channel).requestId,initial.requestId,channel+' original identity survives in alternative');
        check(page.control(channel,'verify').disabled&&page.control(channel,'verify').value==='0',channel+' recovery locks original direction in alternative');
        await page.send(channel);check(page.memo(channel),channel+' second uncertain acknowledgement keeps recovery');
        saved=page.saved();count=server.mutations().length;page.close();
        page=await app(server,'original',{saved});equal(server.mutations().length,count,channel+' switching back never retries automatically');
        equal(page.memo(channel).requestId,initial.requestId,channel+' identity survives round trip');
        await page.send(channel);check(!page.memo(channel)&&page.control(channel,'send').textContent.includes('APLICAT'),channel+' explicit third attempt confirms same operation');
        if(channel==='DOCUMENTARY') {
            equal(server.calls.filter(call=>call.data.action==='resolve').length,1,'document recovery never repeats resolution');
            equal(server.calls.filter(call=>call.data.action==='complete').length,1,'document recovery never repeats possibly committed complete');
            equal([...server.projections],[initial.projectionId],'document recovery preserves separate projection identity');
            equal(server.notifyCount,1,'document recovery records the notice once');
        } else equal([...new Set(server.calls.filter(call=>/sendMsgValidat/.test(call.url)).map(call=>call.data.requestId))],[initial.requestId],channel+' all retries keep same ID');
        clean(page,server,channel+' cross-layout recovery');
    }

    // Viewer uses verified blobs, never an automatic anchor download. Test both
    // document classes, all supported MIME types and the dialog fallback.
    for(const layout of ['original','alternative']) for(const channel of ['NOVICE','DOCUMENTARY']) for(const mime of ['application/pdf','image/jpeg','image/png']) {
        const server=new Server();server.mime=mime;
        if(mime==='image/png')server.bytes=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6TgAAAABJRU5ErkJggg==','base64');
        if(mime==='image/jpeg')server.bytes=Buffer.from([0xff,0xd8,0xff,0xe0,0,2,0xff,0xd9]);
        const page=await app(server,layout);await page.open(channel);
        const dialog=page.document.querySelector('#validation-document-viewer');check(dialog?.open,layout+' '+channel+' '+mime+' opens visible viewer');
        const content=dialog.querySelector(mime==='application/pdf'?'iframe':'img');
        check(content?.src===page.blobs[0].url&&page.blobs[0].blob.type===mime,'verified blob and MIME used by viewer');
        equal(page.anchorClicks,[],'opening proof never initiates an automatic download');
        check(dialog.querySelector('[data-action="open-document-tab"]').getAttribute('rel').includes('noopener'),'manual new tab is isolated');
        check(dialog.querySelector('[data-action="download-document"]').download.startsWith(channel==='NOVICE'?'titulacio.':'justificant.'),'download name contains no personal identifier');
        equal(page.document.activeElement,dialog.querySelector('[data-action="close-document"]'),'viewer receives focus');
        const last=dialog.querySelector('[data-action="download-document"]');last.focus();
        const next=new page.window.KeyboardEvent('keydown',{key:'Tab',bubbles:true,cancelable:true});last.dispatchEvent(next);
        check(next.defaultPrevented&&page.document.activeElement===dialog.querySelector('[data-action="close-document"]'),'fallback forward Tab stays in viewer');
        const previous=new page.window.KeyboardEvent('keydown',{key:'Tab',shiftKey:true,bubbles:true,cancelable:true});page.document.activeElement.dispatchEvent(previous);
        check(previous.defaultPrevented&&page.document.activeElement===last,'fallback reverse Tab stays in viewer');
        page.document.dispatchEvent(new page.window.KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}));
        check(!page.document.querySelector('#validation-document-viewer')&&!page.document.querySelector('.validation-document-backdrop'),'Escape closes viewer and fallback backdrop');
        equal(page.revoked,[page.blobs[0].url],'Escape revokes exactly the verified blob URL');
        equal(page.document.activeElement,page.control(channel,'document'),'closing restores focus to proof button');
        check(!Object.values(page.saved()).some(value=>String(value).includes('blob:')),'private blob URL never enters session storage');
        clean(page,server,layout+' '+channel+' '+mime+' viewer');
    }

    for(const layout of ['original','alternative']) {
        const server=new Server();server.needsCaseAccess=true;const page=await app(server,layout);await page.open('DOCUMENTARY');
        check(page.document.querySelector('#validation-document-viewer'),'verified apartats READ opens documentary proof independently of obsolete case-grant flags');
        check(server.calls.some(call=>call.data.action==='lookup')&&page.blobs.length===1,
            'documentary READ is a bound lookup, never an implicit grant');
        check(!page.control('DOCUMENTARY','send').disabled,'verified apartats WRITE can validate reviewed documentary proof');
        check(page.control('DOCUMENTARY','grant').hidden,'no secondary per-case permission is shown');
        server.documentaryRead=false;await page.refresh('DOCUMENTARY');
        check(!page.document.querySelector('#validation-document-viewer')&&page.revoked.length===1,'read availability revocation closes open proof');
        server.noviceStatus=403;await page.open('NOVICE');
        check(feedbackFor(page.row('NOVICE')).textContent.includes('No tens accés a aquest expedient')&&page.blobs.length===1,'novice case grant denial is explicit and has no blob');
        clean(page,server,layout+' live apartats ACL');
    }
    console.log('PASS '+checks+' dual-view/readiness/recovery/private-viewer assertions (real PHP views + shared JS; synthetic APIs and documents, no live services)');
})().catch(error=>{console.error(error);process.exitCode=1;});
