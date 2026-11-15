'use strict';

// Real PHP views and shared controller, with a synthetic case whose staff actor
// has apartats READ but no WRITE. No case grants, DB, network or mail.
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
        this.read=true; this.lookupStatus=200;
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
                return json({ok:true,can_write:false,documentary_read:this.read,documentary_write:false,
                    novice_read:true,can_decide_novice:true,can_decide_usoc:true,can_decide_documentary:false,
                    decision_unavailable_reasons:{NOVICE:null,USOC:null,DOCUMENTARY:'READ_ONLY'},
                    documentary_read_unavailable_reason:reason,novice_read_unavailable_reason:null,
                    result:{kind:fields.kind,has_more:false,next_cursor:null,entries:fields.kind==='novices'?[]:[{
                        id_insc:'77',name:'Persona',surname:'Sintètica',dni:'TEST',email:'test@example.test',
                        discount_type:6,course:'CURS',edition:'2026-11',legacy_status:0,state:'PENDING',
                        record_count:1,record_unambiguous:true,can_start_decision:this.read,
                        decision_channel:'DOCUMENTARY',decision_unavailable_reason:reason
                    }]}});
            }
            if (url==='/ajax/uc116-justificants.php') {
                equal(fields,{action:'lookup',idInsc:'77',csrf:tokens.lookup},
                    'Staff READ uses exact enrollment binding with independent CSRF');
                return json({ok:this.lookupStatus===200,lookup:{id_insc:77,uuid_validation:validation}},this.lookupStatus);
            }
            assert.equal(url,'/ajax/alumnes/manageSensitiveDiscountEvidence.php',
                'no grant, price, decision or notification endpoint');
            assert.equal(fields.csrfToken,tokens.evidence);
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
        check(page.viewer()&&page.blobs.length===1,layout+' apartats READ opens its documentary case without any grant');
        equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).map(call=>call.action),
            ['lookup','preview','download'],layout+' never performs commercial preparation or a grant');
        check(page.control('send').disabled,layout+' READ-only staff cannot validate');
        check(page.control('grant').hidden,layout+' no secondary grant is visible');
        equal(page.window.sessionStorage.getItem('discount-validation-tables:v1:'+actor),null,
            layout+' reading creates no business request');
        page.control('send').click(); await settle();
        equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).length,3,
            layout+' disabled decision cannot make a mutation');
        equal(server.errors,[],layout+' READ invokes only safe signed endpoints');
        equal(page.errors,[],layout+' no browser exceptions');
        server.read=false;
        page.window.document.querySelector('[data-validation-kind="novices"] [data-action="refresh"]').click(); await settle();
        check(!page.viewer()&&page.revoked.length===1,layout+' live READ revocation closes and revokes document');
        check(page.control('document').disabled&&page.control('send').disabled,
            layout+' access revocation disables future reads and decisions');
        page.close();

        server=new Server(); server.lookupStatus=403;page=await app(server,layout);await page.open();
        check(!page.viewer()&&page.blobs.length===0,layout+' denied case binding never reaches private evidence');
        equal(server.calls.filter(call=>!call.url.includes('discountValidationQueue')).map(call=>call.action),
            ['lookup'],layout+' no evidence bytes after lookup denial');page.close();

        for (const phase of ['preview','download']) {
            server=new Server();server[phase+'Status']=403;page=await app(server,layout);await page.open();
            check(!page.viewer()&&page.blobs.length===0,layout+' revoked '+phase+' authority cannot open the document');
            check(page.control('send').disabled,layout+' revoked '+phase+' authority cannot enable validation');
            equal(server.errors,[],layout+' '+phase+' rejection stays fail-closed');page.close();
        }
    }
    console.log(JSON.stringify({suite:'discount-validation-read-grants-dom',checks,status:'PASS'}));
})().catch(error=>{console.error(error);process.exitCode=1;});
