'use strict';
// Synthetic-only UI and static backend boundary regression. No network, DB or PAY.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=f=>fs.readFileSync(path.join(__dirname,'../..',f),'utf8');
const root={};
const client=read('intranet/public/js/gestio-pagador-v2.js');
new Function('window',client)(root);
const {validInvitation,mount}=root.PrismaPayerV2;
const context={ok:true,course:'Curs sintètic',payer:'Pagador',email:'qa@example.test',enrollment_id:42,price:4900,paid:1000,pending:3900,debt_status:'UNASSIGNED',
    version:'a'.repeat(64),idpag:123,link_available:true};
const reply={ok:true,idpag:123,version:context.version,url:'https://pay-dev.prisma.cat/pagament/#cp2.123.'+'b'.repeat(64)};
assert.equal(validInvitation(reply,context),true);
for(const invalid of [{ok:false},{idpag:124},{idpag:'123'},{version:'old'},{url:null},
    {url:reply.url.replace('123','124')},{url:reply.url.replace('pay-dev','pay')},
    {url:reply.url+'\n'},{url:reply.url+'?x=1'},{url:'javascript:alert(1)'},{url:'https://pay-dev.prisma.cat.evil.test/pagament/#cp2.123.'+'b'.repeat(64)},
    {url:reply.url.replace('https://','http://')},{url:reply.url.replace('#cp2.','#')}]) {
    assert.equal(validInvitation({...reply,...invalid},context),false,JSON.stringify(invalid));
}
assert.equal(validInvitation(reply,{...context,link_available:false}),false);

// Exercise the actual mount and deferred callbacks. DOM stand-in tracks detach
// and zeroes old nodes when a new summary replaces their parent.
function scenario() {
    const fixed=new Map(), reqs=[], nodes=[];
    let active=true, canOpen=true;
    function element(key) {
        if (!key.startsWith('<') && fixed.has(key)) return fixed.get(key);
        const e={key,length:1,0:{isConnected:true},value:'',children:[],handlers:{},attrs:{},disabled:false,
            find(sel){return element(sel);},add(){return this;},
            detach(){this[0].isConnected=false;this.children.forEach(c=>c?.detach?.());},
            empty(){this.children.forEach(c=>c?.detach?.());this.children=[];this.value='';return this;},
            text(v){if(v===undefined)return this.value;this.empty();this.value=v;return this;},
            on(ev,fn){this.handlers[ev]=fn;return this;},
            prop(k,v){if(k==='disabled')this.disabled=v;return this;},
            append(...items){items.forEach(c=>this.children.push(c));return this;},
            appendTo(parent){parent.append(this);return this;},
            addClass(){return this;},attr(k,v){this.attrs[k]=v;return this;},trigger(){return this;}
        };
        nodes.push(e);
        if (!key.startsWith('<')) fixed.set(key,e);
        return e;
    }
    function post(command) {
        const req={command,done(fn){this.success=fn;return this;},fail(fn){this.failure=fn;return this;},
            always(fn){this.final=fn;return this;},respond(data){this.success(data);this.final();},
            reject(){this.failure();this.final();}};
        reqs.push(req);return req;
    }
    mount(element,element('body'),element('payment'),{current:()=>active,canOpen:()=>canOpen,post});
    const findText=value=>nodes.find(n=>n[0].isConnected&&n.value===value);
    const open=element('.payer-v2-open');
    return {reqs,open,findText,links:()=>nodes.filter(n=>n[0].isConnected&&n.attrs.href),
        setActive:x=>active=x,setCanOpen:x=>canOpen=x};
}
let s=scenario();
assert.deepEqual(s.reqs[0].command,{op:'open'});
s.reqs[0].respond(context);
let lookup=s.findText('Consulta l’enllaç PAY vigent');
assert.ok(lookup);
assert.equal(s.reqs.length,1,'never retrieve link automatically');
lookup.handlers.click();
lookup.handlers.click();
assert.equal(s.reqs.length,2,'duplicate click blocked');
assert.equal(lookup.disabled,true);
assert.deepEqual(s.reqs[1].command,{op:'link',version:context.version},'no URL, IDPAG or contact supplied by client');
s.reqs[1].respond(reply);
assert.equal(s.links().length,1);
assert.equal(s.links()[0].attrs.href,reply.url);
assert.equal(lookup.disabled,false);
s.findText('Oculta l’enllaç').handlers.click();
assert.equal(s.links().length,0);
lookup.handlers.click();s.reqs[2].reject();
assert.equal(s.links().length,0);
assert.equal(lookup.disabled,false);
lookup.handlers.click();s.reqs[3].respond({...reply,idpag:999});
assert.equal(s.links().length,0);
lookup.handlers.click();s.setActive(false);s.reqs[4].respond(reply);
assert.equal(s.links().length,0,'response after matrícula change never renders');

s=scenario();s.reqs[0].respond(context);lookup=s.findText('Consulta l’enllaç PAY vigent');
lookup.handlers.click();s.open.handlers.click(); // starts replacement READ
s.reqs[1].respond(reply);
assert.equal(s.links().length,0,'response after summary invalidation never renders');
s.reqs[2].respond({...context,ok:false});
assert.equal(s.links().length,0);

s=scenario();s.reqs[0].respond(context);
s.findText('Consulta l’enllaç PAY vigent').handlers.click();
s.setCanOpen(false);s.reqs[1].respond(reply);
assert.equal(s.links().length,0,'response while another editor is open never renders');
s=scenario();s.reqs[0].respond({...context,link_available:false});
assert.equal(s.findText('Consulta l’enllaç PAY vigent'),undefined);
assert.equal(s.reqs.length,1);
console.log('Consulta alumne: versioned PAY link validation, disclosure, retry and stale responses PASS');
// Actual payer card with the new UC007 page. Changing page never reopens
// or confirms a payer; stale enrollment/version and unavailable results fail closed.
const doc={reference:'Visible',rectificative:false,rectified_original:false,historical:false,classification_known:false};
const pg={state:'VISIBLE_RELATIONS',source:'UC007',offset:0,has_more:true,next_offset:20,items:Array(20).fill(doc)};
const invoiceContext={...context,enrollment_id:42,fiscal_documents:pg};
const later={...pg,offset:20,next_offset:21,has_more:false,items:[{...doc,reference:'Second page'}]};
s=scenario();s.reqs[0].respond(invoiceContext);
assert.ok(s.findText('Document fiscal'));
let next=s.findText('Més factures');
assert.ok(next);
next.handlers.click();next.handlers.click();
assert.deepEqual(s.reqs[1].command,{op:'fiscal_page',version:context.version,offset:20});
assert.equal(s.reqs.length,2);
s.reqs[1].respond({ok:true,enrollment_id:42,version:context.version,fiscal_documents:later});
assert.ok(s.findText('Second page'));
assert.equal(s.findText('Més factures'),undefined);
s.findText('Anteriors').handlers.click();
assert.deepEqual(s.reqs[2].command,{op:'fiscal_page',version:context.version,offset:0});
s.reqs[2].respond({ok:true,enrollment_id:999,version:context.version,fiscal_documents:pg});
assert.ok(s.findText('Second page'),'wrong enrollment never replaces the page');
s.findText('Anteriors').handlers.click();s.setActive(false);
s.reqs[3].respond({ok:true,enrollment_id:42,version:context.version,fiscal_documents:pg});
assert.equal(s.findText('Més factures'),undefined,'late response never replaces the page');
console.log('PASS payer UC007 contextual pagination, duplicate click and stale response guards');


const handler=read('sif/public/api/payment-access/current-invitation.php');
assert(handler.includes("resolveFull($actor)")&&handler.includes("CurrentCoursePayerInvitationReader::read"));
assert(handler.indexOf("INTRANET_PAYMENT_LINK_REVOCATION_GRANTED")<handler.indexOf("CurrentCoursePayerInvitationReader::read"));
assert(handler.includes("'/api/payment-access/current-invitation.php'")&&handler.includes('Cache-Control: private, no-store'));
assert(!read('sif/public/api/payment-access/contact.php').includes('READ_LINK'));
assert(!read('sif/src/Service/CoursePayerV2.php').includes('CurrentCoursePayerInvitationReader'));
const server=read('sif/src/Service/CurrentCoursePayerInvitationReader.php');
for(const contract of ["count($command)!==5","CoursePayerInvitation::enabled()","CoursePayerEvents::canRotate()",
    "['send_rotated']","['qa']","prisma:payment-otp:","sif:uc014:course:","LIMIT 2 FOR UPDATE","hash_equals($command['scope_dni']",
    "CoursePayerEvents::current","$event['authorization_uuid']!==$uuid","$event['request_key']","($job['mail_state']??null)!=='SENT'","($job['mail_state']??null)==='NONE'",
    "array_key_exists('qa_sha256',$mail)","CoursePayerV2::currentBalance","($profile['send']??null)!==true",
    "($profile['rotate']??null)!==true","EMAIL_SHA256","PaymentLinkSourceBlockGuard","/config/course-terms.php","CourseTermsFundEvidence::supported",
    "CoursePayerInvitation::consult","rollBack()","RELEASE_LOCK"]) assert(server.includes(contract),contract);
assert(!/(?:INSERT INTO|UPDATE course_payer|DELETE FROM|commit\(|::consume\(|::rotate\(|bookmarkableInvitationUrl)/i.test(server));
const adapter=read('intranet/app/IntranetPayerV2.php');
const op=adapter.slice(adapter.indexOf("if ($op==='link')"),adapter.indexOf("if ($op!=='preview'"));
assert(adapter.includes("['capabilities']['send_rotated']") && op.includes("count($in)!==4")&&op.includes("hash_equals($previewVersion")&&op.includes("!$linkAvailable"));
assert(op.includes("'scope_dni'=>hash('sha256',$dni)")&&op.includes("'idpag'=>$order")&&op.includes("'expected'=>$version"));
assert(op.includes("($result['id_insc']??null)!==$id")&&op.includes("($result['idpag']??null)!==$order")&&op.includes("return ['url'"));
assert(!op.includes('$_SESSION')&&op.includes('readCurrentCoursePayerInvitation'));
assert(read('intranet/app/SifInternalApiClient.php').includes("$path='/api/payment-access/current-invitation.php'") );
console.log('Consulta alumne: PAY read-only adapter static boundary contracts PASS');
