'use strict';

// Real PHP views and shared controller, with a synthetic case whose staff actor
// can READ_EVIDENCE but lacks decision/projection grants. No DB, network or mail.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {createHash, webcrypto} = require('node:crypto');
const {JSDOM, VirtualConsole} = require('jsdom');
const root = process.env.INTRA_TABLES_SOURCE_ROOT || path.resolve(__dirname, '..');
const php = process.env.INTRA_TABLES_PHP_BIN || 'php';
const controller = fs.readFileSync(path.join(root, 'public/js/validar-descomptes-taules.js'), 'utf8');
const validation = '123e4567-e89b-42d3-a456-426614174000';
const proof = Buffer.from('%PDF-1.4\nSYNTHETIC READ-ONLY CASE\n%%EOF\n');
const hash = createHash('sha256').update(proof).digest('hex');
const actor = 'e'.repeat(64);
const tokens = {pending:'1'.repeat(64),usoc:'2'.repeat(64),novice:'3'.repeat(64),lookup:'4'.repeat(64),evidence:'5'.repeat(64)};
let checks = 0;
function check(condition, label) { assert.ok(condition, label); ++checks; }
function equal(actual, expected, label) { assert.deepEqual(actual, expected, label); ++checks; }
async function settle() { for (let i=0; i<20; ++i) await new Promise(resolve=>setTimeout(resolve, 2)); }
function json(body, status=200) {
    return {ok:status===200,status,headers:{get:name=>name.toLowerCase()==='content-type'?'application/json':null},json:async()=>body};
}
class Server {
    constructor() {
        this.actions=['preview','download']; this.read=true; this.owner=false;
        this.previewStatus=200; this.downloadStatus=200; this.calls=[]; this.errors=[];
    }
    async fetch(url, options) {
        const fields=Object.fromEntries(new URLSearchParams(String(options.body)));
        this.calls.push({url,action:fields.action});
        try {
            assert.equal(options.method,'POST'); assert.equal(options.credentials,'same-origin');
            if (url==='/ajax/alumnes/discountValidationQueue.php') {
                assert.equal(fields.csrfToken,tokens.pending);
                const reason=this.read?null:'DOCUMENTARY_LOOKUP_DISABLED';
                return json({ok:true,can_write:true,documentary_read:this.read,documentary_write:this.read,
                    novice_read:true,can_decide_novice:true,can_decide_usoc:true,can_decide_documentary:this.read,
                    decision_unavailable_reasons:{NOVICE:null,USOC:null,DOCUMENTARY:reason},
                    documentary_read_unavailable_reason:reason,novice_read_unavailable_reason:null,
                    result:{kind:fields.kind,has_more:false,next_cursor:null,entries:fields.kind==='novices'?[]:[{
                        id_insc:'77',name:'Persona',surname:'Sintètica',dni:'TEST',email:'test@example.test',
                        discount_type:6,course:'CURS',edition:'2026-11',legacy_status:0,state:'PENDING',
                        record_count:1,record_unambiguous:true,can_start_decision:this.read,
                        decision_channel:'DOCUMENTARY',decision_unavailable_reason:reason
                    }]}});
            }
            assert.equal(url,'/ajax/alumnes/manageSensitiveDiscountEvidence.php','no grant, price, decision or notification endpoint');
            assert.equal(fields.csrfToken,tokens.evidence);
            if (fields.action==='prepare-enrollment') {
                assert.equal(fields.id_insc,'77');
                return json({ok:true,id_insc:77,uuid_validation:validation,status:'PENDING',
                    needs_case_access:true,can_manage_case_access:this.owner,allowed_actions:this.actions});
            }
            assert.equal(fields.uuid_validation,validation);
            if (fields.action==='preview') return json({ok:true,uuid_validation:validation,
                content_hash:hash,mime_type:'application/pdf',size_bytes:proof.length},this.previewStatus);
            assert.equal(fields.action,'download','reading never asks for review-state or a decision');
            return {ok:this.downloadStatus===200,status:this.downloadStatus,
                headers:{get:name=>({'content-type':'application/pdf','x-uc020b-content-sha256':hash})[name.toLowerCase()]||null},
                arrayBuffer:async()=>proof.buffer.slice(proof.byteOffset,proof.byteOffset+proof.byteLength)};
        } catch (error) { this.errors.push(error); throw error; }
    }
}
async function app(server, layout) {
    const content=execFileSync(php,['-r',
        'require $argv[1]; echo IntranetDiscountValidationView::render(json_decode($argv[2],true,16,JSON_THROW_ON_ERROR));',
        path.join(root,'app/IntranetDiscountValidationView.php'),
        JSON.stringify({actor_scope:actor,layout,can_write:true,documentary_read:true,documentary_write:true,novice_read:true})],{encoding:'utf8'});
    const meta={pending:'validation-pending',usoc:'validar-descomptes',novice:'validar-docent-novell',lookup:'validation-lookup',evidence:'validation-evidence'};
    const head=Object.entries(tokens).map(([name,value])=>'<meta name="csrf-token-'+meta[name]+'" content="'+value+'">').join('');
    const errors=[]; const console=new VirtualConsole(); console.on('jsdomError',error=>errors.push(error));
    const dom=new JSDOM('<!doctype html><html><head>'+head+'</head><body>'+content+'</body></html>',{
        url:'https://intranet-dev.prisma.cat/alumnes/validar-descomptes/',runScripts:'outside-only',virtualConsole:console});
    const {window}=dom; const blobs=[]; const revoked=[];
    window.fetch=(...args)=>server.fetch(...args); window.confirm=()=>{throw new Error('Reading must not confirm a grant or validation');};
    Object.defineProperty(window.crypto,'subtle',{value:webcrypto.subtle});
    window.URL.createObjectURL=blob=>{blobs.push(blob);return 'blob:https://intranet-dev.prisma.cat/synthetic-read-'+blobs.length;};
    window.URL.revokeObjectURL=url=>revoked.push(url);
    window.eval(controller); await settle();
    const row=()=>window.document.querySelector('[data-validation-kind="discounts"] [data-enrollment-id="77"]');
    const control=action=>row().querySelector('[data-action="'+action+'"]');
    return {window,errors,blobs,revoked,row,control,
        open:async()=>{control('document').click();await settle();},
        viewer:()=>window.document.querySelector('#validation-document-viewer'),
        close:()=>{window.dispatchEvent(new window.Event('pagehide'));window.close();}};
}

(async()=>{
    for (const layout of ['original','alternative']) {
        let server=new Server(); let page=await app(server,layout);
        await page.open();
        check(page.viewer()&&page.blobs.length===1,layout+' opens a granted document when only case mutation grants are missing');
        equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).map(call=>call.action),
            ['prepare-enrollment','preview','download'],layout+' reads without asking for decision/projection permissions');
        check(page.control('send').disabled,layout+' READ_EVIDENCE never enables ENVIA');
        check(page.control('grant').hidden,layout+' ordinary staff cannot grant access');
        check(page.row().textContent.includes('accés per aplicar la validació continua pendent'),layout+' explains read access and remaining validation block separately');
        equal(page.window.sessionStorage.getItem('discount-validation-tables:v1:'+actor),null,layout+' reading creates no business request');
        page.control('send').click(); await settle();
        equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).length,3,layout+' disabled decision cannot call a mutation');
        equal(server.errors,[],layout+' reads only the allowed synthetic endpoints');
        equal(page.errors,[],layout+' has no DOM error');
        server.read=false;
        page.window.document.querySelector('[data-validation-kind="novices"] [data-action="refresh"]').click(); await settle();
        check(!page.viewer()&&page.revoked.length===1,layout+' live read revocation closes and revokes the document');
        check(page.control('document').disabled&&page.control('send').disabled,layout+' refresh keeps revoked document and decision inaccessible');
        page.close();

        server=new Server(); server.owner=true; page=await app(server,layout); await page.open();
        check(page.viewer()&&!page.control('grant').hidden,layout+' configured owner may read and sees an explicit grant action');
        check(page.control('send').disabled,layout+' owner identity alone does not grant case mutation');
        equal(server.calls.filter(call=>call.url.includes('Grants')).length,0,layout+' opening never automatically grants access');
        equal(server.errors,[],layout+' owner read has no hidden mutation'); page.close();

        for (const actions of [[],['preview'],['download']]) {
            server=new Server(); server.actions=actions; page=await app(server,layout); await page.open();
            check(!page.viewer()&&page.blobs.length===0,layout+' missing preview/download pair keeps document closed: '+actions.join(','));
            equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).map(call=>call.action),
                ['prepare-enrollment'],layout+' unavailable read grant stops before private bytes');
            check(page.control('send').disabled,layout+' missing grants keep validation disabled');
            equal(server.errors,[],layout+' absent grant fails closed without extra calls'); page.close();
        }
        for (const phase of ['preview','download']) {
            server=new Server(); server[phase+'Status']=403; page=await app(server,layout); await page.open();
            check(!page.viewer()&&page.blobs.length===0,layout+' revoked '+phase+' access cannot open document');
            check(page.control('send').disabled,layout+' revoked '+phase+' access cannot enable validation');
            check(page.row().textContent.includes('No tens accés a aquest expedient'),layout+' reports actual per-case read denial');
            equal(server.errors,[],layout+' revoked '+phase+' remains a read-only attempt'); page.close();
        }
    }
    console.log(JSON.stringify({suite:'discount-validation-read-grants-dom',checks,status:'PASS'}));
})().catch(error=>{console.error(error);process.exitCode=1;});
