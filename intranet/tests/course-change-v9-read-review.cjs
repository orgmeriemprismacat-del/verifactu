'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = p => fs.readFileSync(path.join(__dirname,'..',p),'utf8');
const source = read('public/js/alumnes-canvi-curs.js');
const anchor = 'root.PrismaCourseChange={mount};';
assert.equal(source.split(anchor).length,2);
class Element {
    constructor(tag) { this.tag=tag; this.children=[]; this.textContent=''; }
    append(...children) { this.children.push(...children); }
    get text() { return [this.textContent,...this.children.map(c=>c.text)].join(' '); }
}
const scope={window:{},document:{createElement:tag=>new Element(tag)}};
vm.runInNewContext(source.replace(anchor,'root.PrismaCourseChange={mount,origin,originTariff,reviewAmounts,failureReference,documents};'),scope);
const {origin,originTariff,reviewAmounts,failureReference,documents}=scope.window.PrismaCourseChange;
let reviewed=0;
// 3 price directions × 3 payment states × fee/no fee, and every excess treatment.
for (const price of [5000,8000,11000]) for (const paid of [0,4000,8000]) for (const fee of [0,1500]) {
    const due=price+fee-paid, excess=Math.max(0,-due);
    const treatments=excess?[['reserva',0,0],['devolucio-total',excess,excess],
        ['devolucio-parcial',Math.floor(excess/2),Math.floor(excess/2)],['decisio-pendent',0,excess],['reserva-vinculada',0,excess],
        ['parcial-pendent',Math.floor(excess/2),excess]]:[['',0,0]];
    for (const [treatment,refund,hold] of treatments) {
        const a=reviewAmounts({due,paid,refund,treatment});
        assert.equal(a.destinationPaid+hold,paid);
        assert.equal(a.originPending,hold);
        assert.equal(a.pending,Math.max(0,due));
        assert.equal(a.destinationExcess,excess-hold);
        reviewed++;
    }
}
assert.equal(originTariff({discount_type:null}),'No verificada');
assert.equal(originTariff({discount_type:'0'}),'Sense descompte registrat');
assert.match(originTariff({discount_type:'4',discount_status:'1'}),/validat$/);
assert.match(originTariff({discount_type:'4',discount_status:'0'}),/pendent de validar$/);
const panel=new Element('div');
origin(panel,{state:'1',course:'TEST',month:'01',year:2027,group:'A',kind:'I',
    academic_review:{course_access:'CHECK_MOODLE',open_classroom:true},
    original_context:{title:'Curs de prova',certificate_present:null},
    legacy_projection:{a_pagar:'80.00',pagament:'100.00',split:true,discount_type:'4',discount_status:'1'}});
assert.match(panel.text,/Inscripció d’origen.*Codi.*Mes i any.*Moodle.*Aula oberta segons WEB.*Grup A.*Accés a Moodle pendent de comprovar/);
assert.match(panel.text,/Certificat No verificat/);
for(const [open,status,pattern] of [
    [true,'VERIFIED',/Matrícules del curs i aula oberta verificades a Moodle.*Grup A/],
    [false,'VERIFIED',/Matrícula del curs verificada a Moodle.*Grup A/],
    [true,'REVIEW',/Aula oberta segons WEB.*Matrícula Moodle pendent de conciliació/],
    [false,'UNAVAILABLE',/Grup A.*Consulta Moodle no disponible/]
]) {
    const actual=new Element('div');
    origin(actual,{state:'1',course:'TEST',month:'01',year:2027,group:'A',kind:'I',
        academic_review:{course_access:'CHECK_MOODLE',open_classroom:open,moodle_status:status},
        original_context:{title:'Curs de prova',certificate_present:null},
        legacy_projection:{a_pagar:'80.00',pagament:'20.00',split:false}});
    assert.match(actual.text,pattern);
    assert.doesNotMatch(actual.text,/Baixa feta|Accés actiu|Sense baixa de curs prevista/);
}
assert.match(panel.text,/Tarifa aplicada USOC · validat/);
assert.equal(originTariff({discount_type:'1',discount_status:'1'}),'Alumne PrisMa · validat');
assert.equal(originTariff({discount_type:'2',discount_status:'0'}),'Carnet Jove · pendent de validar');
assert.equal(originTariff({discount_type:'99',discount_status:'0'}),'Descompte 99 · pendent de validar');
assert.match(panel.text,/Pendent 0,00.*Excés segons WEB 20,00/);
const methodsPanel=new Element('div');
origin(methodsPanel,{state:'0',course:'TEST',month:'01',year:2027,kind:'I',
    original_context:{title:'Curs de prova'},legacy_projection:{a_pagar:'80.00',pagament:'20.00',split:false,discount_type:'0'},
    payment_methods:{TPV:'MATCH','Transferència':'UNAVAILABLE',Manual:'NO_MATCH','Compensació':'REVIEW'}});
assert.match(methodsPanel.text,/Formes de pagament acreditades TPV/);
assert.match(methodsPanel.text,/Pendents de contrastar Transferència, Compensació/);

assert.doesNotMatch(panel.text,/Sense certificat/);
assert.equal(failureReference({status:503,responseJSON:{message:'Error. Referència: 0123456789abcdef'}}),' Referència: 0123456789abcdef');
assert.equal(failureReference({status:503,responseJSON:{message:'Referència: 0123456789abcdef <private>'}}),'');
assert.equal(failureReference({status:409,responseJSON:{message:'Referència: 0123456789abcdef'}}),'');
assert.equal(failureReference(), '');
const gateway=read('app/ajax/alumnes/consulta.php'), reader=read('app/IntranetTransitionalCourseChangeReader.php'), review=read('app/IntranetCourseChangeReview.php');
for(const stage of ['WEB_CONNECT','SOURCE_PREPARE','SOURCE_READ','SOURCE_PROJECT','CONTEXT','PROGRESS','MOODLE_READ','CATALOG','TARGET','PRICING'])
    assert(reader.includes(`$markStage('COURSE_CHANGE_${stage}')`));
for(const stage of ['ACL','INPUT'])
    assert(gateway.includes(`$stage = 'COURSE_CHANGE_${stage}'`));
for(const stage of ['READER','ECONOMIC_EVIDENCE','TERMS','REFUNDS','REVISION','PREVIEW','PAY_PREFLIGHT','RESPONSE'])
    assert(review.includes(`$markStage('COURSE_CHANGE_${stage}')`));
assert(gateway.includes('use (&$stage): void { $stage=$checkpoint; }'));
assert(gateway.includes('stage=\' . $stage'));
const diagnostic=gateway.slice(gateway.indexOf("$courseChangeDiagnostic = '';"),gateway.indexOf("error_log('INTRA_DEV_STUDENT_CONSULTATION_FAIL"));
for(const kind of ['MISSING_METHOD','MISSING_FUNCTION','MISSING_TYPE','REQUIRE_FAILED','MISSING_CONSTANT','TYPE_ERROR','PARSE_ERROR','OTHER_PHP_ERROR']) assert(diagnostic.includes(`'${kind}'`));
assert(diagnostic.includes('basename($error->getFile())'));
assert(diagnostic.includes("php_kind='.$kind.' php_site='.$safeFile.':'.$error->getLine()"));
assert(diagnostic.includes('&& $error instanceof Error'));
assert(!diagnostic.includes('getTrace') && !diagnostic.includes('error_log('));
const log=gateway.slice(gateway.indexOf("error_log('INTRA_DEV_STUDENT_CONSULTATION_FAIL"));
assert(log.includes('. $courseChangeDiagnostic') && !log.slice(0,log.indexOf(';')).includes('getMessage()'));
assert(gateway.includes("$status>=500?'Consulta d’alumne temporalment no disponible. Referència: '"));
assert(source.includes("button(reviewActions,'Confirma el canvi · Pendent de validació',null,true).disabled=true"));
assert(gateway.includes("'course_change_command'"));
assert(gateway.includes('IntranetCourseChangeCommand::canConfirmEvidence($result)'));
assert(gateway.includes('if (!$linkedCase)'));
assert(source.includes("confirmation?.enabled===true&&confirmation.status==='NONE'&&confirmation.can_confirm===true"));
assert(source.includes('confirmation=r.confirmation||null'));
assert(read('app/IntranetRuntimeEnvironment.php').includes("'INTRA_COURSE_CHANGE_2007_DEV'"));
const commandOwner=read('app/IntranetCourseChangeCommand.php');
for(const code of ['ENVIRONMENT_NOT_SUPPORTED','CONFIRMATION_DISABLED','WRITER_OR_JOURNAL_UNAVAILABLE','REQUEST_STATE_UNAVAILABLE',
    'WRITER_FENCE_UNAVAILABLE','WRITER_TRANSITION_UNVERIFIED','WRITER_PROFILE_MISSING','WRITER_PROFILE_USER_MISSING','WRITER_PROFILE_PASSWORD_MISSING','WRITER_PROFILE_UNAVAILABLE','WRITER_SESSION_UNAVAILABLE','WRITER_CONNECT_UNAVAILABLE','WRITER_SESSION_IDENTITY','WRITER_SESSION_STATE','WRITER_SESSION_PROBE',
    'WRITER_WEB_PERMISSION','WRITER_NOTICE_PROFILE','WRITER_NOTICE_CONNECT','WRITER_NOTICE_SESSION','WRITER_NOTICE_PERMISSION','WRITER_WEB_SCHEMA','WRITER_NOTICE_SCHEMA','WRITER_PROBE_UNSUPPORTED','WRITER_WEB_PREFLIGHT','WRITER_NOTICE_PREFLIGHT','JOURNAL_READ_UNAVAILABLE',
    'ENROLLMENT_STORAGE','CHANGE_JOURNAL','REQUEST_JOURNAL','CANCELLATION_JOURNAL','NOTICE_JOURNAL','NOTICE_OWNER_RELEASE_MISMATCH','NOTICE_WEB_CHECK','NOTICE_WEB_SOURCE_ACTIVE','NOTICE_INTRA_CHECK','NOTICE_INTRA_TABLE','NOTICE_INTRA_ENGINE','NOTICE_INTRA_READ','NOTICE_LOCK_CHECK','WRITER_SQL_MODE']){
    assert(commandOwner.includes("'"+code+"'") || read('app/IntranetCourseChangeWebScope.php').includes("'"+code+"'") || read('app/IntranetCourseChangeNoticeOwner.php').includes("'"+code+"'"));
    assert(source.includes(code+':'));
}
assert(commandOwner.includes("'execution_provider_present'=>$caps['unpaid_fence']&&$caps['paid_fence']"));
assert(commandOwner.includes("is_file($path)&&realpath($path)===$path&&!is_link($path)&&is_readable($path)"));
assert(source.includes('confirmation.execution_provider_present===false'));
assert(source.includes('Cal verificar les evidències econòmiques i de devolució abans de confirmar.'));
console.log(`PASS ${reviewed} V9 review partitions, original fields, correlation reference and read/confirm diagnostics (no browser/DB)`);

// Exercise the actual controller with isolated DOM / request fixtures.
class Control extends Element {
    constructor(tag) {
        super(tag);
        this.options=[]; this.value=''; this.className='';
        this.classList={add:name=>this.className+=' '+name};
    }
    set textContent(value){this.label=value;this.children=[];}
    get textContent(){return this.label;}
    append(...items){items.forEach(item=>{item.parentElement=this;this.children.push(item);});}
    prepend(item){item.parentElement=this;this.children.unshift(item);}
    setAttribute(k,v){this[k]=v;}
    add(option){this.options.push(option);}
    focus(){}
    cloneNode(){return this;}
    all(){return [this,...this.children.flatMap(c=>c.all())];}
    contains(el){return this.all().includes(el);}
    querySelectorAll(q){return this.all().filter(el=>el.className.split(' ').some(c=>q.split(',').includes('.'+c)));}
    querySelector(q){return this.querySelectorAll(q)[0];}
}
scope.document.createElement=tag=>new Control(tag);
scope.Option=class {constructor(label,value){this.label=label;this.value=value;}};
assert(reader.includes('FROM jornades j')&&reader.includes('NOT EXISTS (SELECT 1 FROM curs'));
assert(reader.includes('$event=$stmt->num_rows===0;'));
assert(reader.includes('self::EVENT.$lock'));
assert(reader.includes("IntranetCourseChangeNoticeData::eventScope($result['target'])"));
assert(commandOwner.includes("if (!empty($review['target']['event'])&&!self::eligibleEvent($review)) return false;"));
const canonicalTreatment=d=>({NONE:'',KEEP:'reserva',REFUND_ALL:'devolucio-total',REFUND_PART:'devolucio-parcial',LINK_HOLD:'reserva-vinculada',REFUND_PART_HOLD:'parcial-pendent',DECIDE_LATER:'decisio-pendent'})[d.choice];
let eventTarget=false, reviewOverride={}, sourceOverride={}, targetOverride={}, feeIssue='MISSING', verifiedFee=null;
let confirmationOverride={enabled:true,status:'NONE',can_confirm:true};
const commands=[];
const body=new Control('main'), pending=[];
const frameTitle=new Control('h2');
body.closest=q=>q==='#prisma-modal-academic-enrollment'?{querySelector:q=>q==='#prisma-academic-title'?frameTitle:null}:null;
const initial={id:1,state:'1',kind:'I',course:'A',year:2026,month:'12',original_context:{title:'Origen',generated:0,history_status:'NO_VERIFIED_RELATION',journal_count:0},
    academic_review:{},refunds:[],terms_history:Array.from({length:50},(_,i)=>'Gestió '+(i+1)),terms_history_limited:true,terms_history_review:true,legacy_projection:{a_pagar:'100',pagament:'60',split:false}};
const catalog=[initial,...['10','02'].map(month=>({year:2027,month,course:'A',title:'Destí'}))];
scope.window.PrismaCourseChange.mount(body,{source:initial,catalog},()=>true,(target,draft)=>({
    done(fn){
        pending.push(()=>fn({source:{...initial,...sourceOverride},target:{...target,title:'Destí',event:eventTarget,...targetOverride},status:'NOT_AUTHORIZED',
            edition_relation:'SAME_COURSE_CODE_OTHER_EDITION',review_version:'abc',
            commercial_preview:{status:'ESTIMATE_ONLY',rule:'STANDARD',standard_cents:9000,
                origin_price_cents:10000,target_price_cents:9000,projected_difference_without_fee_cents:3000,origin_management_fee_cents:verifiedFee,...(verifiedFee===null?{fee_issue:feeIssue}:{})},
            confirmation:draft&&confirmationOverride,review:draft&&{...draft,treatment:canonicalTreatment(draft),adjustment:0,due:3000,refund:0,excess:0,destination_paid:6000,reserved_at_origin:0,kept_at_destination:0,pending:3000,mail:[],notice:[],...reviewOverride}}));
        return this;
    },fail(){}
}),()=>{},(action,payload)=>{
    commands.push({action,payload});
    return {done(){return this;},fail(){}};
});
const [year,month,course,kind]=body.all().filter(el=>el.tag==='select');
const go=body.querySelector('.cc-submit');
function select(el,value){el.value=value;el.onchange({target:el});}
assert.equal(year.options.length,2);
for(const [name,label] of [['BookOpen','Inscripció d’origen'],['Calendar','Nova inscripció'],
    ['ClipboardList','Dades del canvi'],['CreditCard','Import de la nova inscripció'],['History','Sense canvis registrats']]){
    const glyph=body.querySelector('.cc-icon-'+name);
    assert(glyph&&glyph.innerHTML.includes('<svg')&&glyph.innerHTML.includes('aria-hidden="true"'),name);
    assert(glyph.parentElement.text.includes(label),label);
}
assert.doesNotMatch(body.text,/Mode transitori · Revisió sense desar ni enviar/);
assert.doesNotMatch(body.text,/Sense baixa de curs prevista/);
assert.match(body.text,/Últimes gestions de pagament · 50.*Gestió 1.*Gestió 50.*Consulta limitada als 50 registres més recents.*identitat pendent de verificar/);
assert.doesNotMatch(body.text,/Sense gestions de pagament registrades/);

select(year,'2027');
assert.equal(month.options[1].value,'02');
for(const m of ['02','10']){select(month,m);select(course,'A');}
pending.shift()();
assert(go.disabled);
pending.shift()();
assert.match(body.text,/Canvi de convocatòria/);
assert.match(body.text,/Generats 0/);
select(kind,'4');
assert(go.disabled);
assert.match(body.text,/No hi ha cap tarifa de gestió vigent/);
// Re-read the same selected edition without accepting a missing tariff as zero.
const feeRetry=body.all().find(el=>el.label==='Torna a consultar la tarifa');
assert(feeRetry&&!feeRetry.hidden);
feeIssue='EMPTY';feeRetry.onclick();
assert(go.disabled&&feeRetry.hidden);
pending.shift()();
assert(go.disabled&&!feeRetry.hidden&&kind.value==='4'&&course.value==='A'&&month.value==='10');
assert.match(body.text,/no té cap import configurat/);
// A configured zero is valid, in contrast to an empty/null amount.
verifiedFee=0;feeRetry.onclick();
assert(go.disabled&&feeRetry.hidden);
pending.shift()();
assert(!go.disabled&&feeRetry.hidden);
assert.doesNotMatch(body.text,/no té cap import configurat/);
console.log('PASS UC071 empty tariff stays blocked, contextual retry re-reads the edition and explicit zero is accepted');
select(kind,'0');
assert(!go.disabled);
// A separate mail preview uses the same server review, never the command.
// Editing during the request invalidates its response.
const previewMail=()=>body.all().find(el=>el.label==='Previsualitza els correus');
body.querySelector('.cc-fold-moodle').open=true;
body.querySelector('.cc-fold-tutor').open=false;
body.querySelector('.cc-fold-pay').open=true;
previewMail().onclick();
assert(go.disabled);
const reasonInput=body.all().find(el=>el.tag==='input'&&el.value==='Canvi de curs');
reasonInput.value='Canvi revisat';reasonInput.oninput({target:reasonInput});
pending.shift()();
assert(!go.disabled&&previewMail());
assert(body.querySelector('.cc-fold-moodle').open);
assert(!body.querySelector('.cc-fold-tutor').open);
assert(body.querySelector('.cc-fold-pay').open);
const recover=()=>body.all().find(el=>el.label==='Recuperar càlcul').onclick();
previewMail().onclick();
recover();
pending.shift()();
assert(!go.disabled&&previewMail());
go.onclick();
recover();
pending.shift()();
assert(!go.disabled&&!body.children[0].hidden&&body.children[1].hidden);
reviewOverride={treatment:'reserva'};
go.onclick();pending.shift()();
assert(!go.disabled&&body.children[1].hidden);
assert.match(body.text,/distribució prevista dels imports no coincideix/);
reviewOverride={adjustment:1};
go.onclick();pending.shift()();
assert(body.children[1].hidden&&commands.length===0);
reviewOverride={};
previewMail().onclick();
pending.shift()();
assert(!go.disabled&&commands.length===0);
assert.match(body.querySelector('.cc-draft-mails').text,/No hi ha correus previsualitzables/);
assert.match(body.querySelector('.cc-figures').text,/Total de destí.*Ja pagat.*Pendent/);
go.onclick();
assert(go.disabled);
pending.shift()();
const [editor,reviewPanel]=body.children;
assert(editor.hidden&&!reviewPanel.hidden);
assert.equal(frameTitle.textContent,'Revisió del canvi');
assert.doesNotMatch(reviewPanel.text,/Revisió del canvi/);
assert.match(reviewPanel.text,/Efectes del canvi.*Previsualització dels correus/);
assert.match(editor.text,/Sense canvis registrats al diari.*factura vinculada/);
reviewPanel.all().find(el=>el.label==='Tornar a editar').onclick();
assert(reviewPanel.hidden&&!editor.hidden&&!go.disabled&&month.value==='10');
assert.equal(frameTitle.textContent,'Canvi de curs');
assert.doesNotMatch(body.querySelector('.cc-to').text,/Curs Destí/);
const adjustButton=body.querySelector('.cc-adjust-toggle');
const adjustPanel=body.querySelector('.cc-adjust');
assert(adjustButton&&!adjustButton.hidden);
assert(adjustPanel.hidden);
adjustButton.onclick();assert(!adjustPanel.hidden&&adjustButton['aria-expanded']==='true');
adjustButton.onclick();assert(adjustPanel.hidden&&adjustButton['aria-expanded']==='false');
console.log('PASS V9 controller: stale selection, preview and edit');

// The same read-only V9 review stays available when the owner configuration
// is incomplete, without issuing any command or disclosing credential values.
for (const [code,message] of [
    ['WRITER_PROFILE_MISSING',/No s’ha pogut carregar la connexió WEB existent/],
    ['WRITER_PROFILE_USER_MISSING',/Falta l’usuari de la connexió WEB existent/],
    ['WRITER_PROFILE_PASSWORD_MISSING',/Falta la contrasenya de la connexió WEB existent/],
    ['WRITER_PROFILE_UNAVAILABLE',/No s’ha pogut validar la configuració de la connexió WEB existent/]
]) {
    confirmationOverride={enabled:false,status:'UNAVAILABLE',can_resume:false,availability_code:code};
    go.onclick();pending.shift()();
    assert(editor.hidden&&!reviewPanel.hidden);
    assert.match(reviewPanel.text,message);
    assert(reviewPanel.all().find(el=>el.label==='Confirma el canvi · Pendent de validació').disabled);
    assert(!reviewPanel.all().some(el=>el.label==='Confirma el canvi'));
    assert.equal(commands.length,0);
    reviewPanel.all().find(el=>el.label==='Tornar a editar').onclick();
    assert(!editor.hidden&&reviewPanel.hidden&&!go.disabled);
}
confirmationOverride={enabled:true,status:'NONE',can_confirm:true};
assert(read('app/IntranetRuntimeEnvironment.php').includes(
    "$bundles[] = ['SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER',\n            'SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD'];"));
assert(commandOwner.includes("default=>self::writerProfileStage()"));
console.log('PASS UC071 writer profile diagnostic and read-only review without commands (DOM/source fixtures)');
confirmationOverride={enabled:false,status:'UNAVAILABLE',can_resume:false,availability_code:'NOTICE_WEB_SOURCE_ACTIVE',availability_issues:[
    {availability_code:'NOTICE_WEB_SOURCE_ACTIVE',availability_probe:'NOTICE_WEB_SOURCE',availability_mysql_errno:0},
    {availability_code:'NOTICE_INTRA_READ',availability_probe:'NOTICE_READ',availability_mysql_errno:1142}
]};
go.onclick();pending.shift()();
assert(editor.hidden&&!reviewPanel.hidden);
assert.match(reviewPanel.text,/Encara existeix la taula activa d’avisos a WEB DEV.*UC071 · NOTICE_WEB_SOURCE/);
assert.match(reviewPanel.text,/El compte INTRANET existent no ha pogut llegir els camps.*UC071 · NOTICE_READ · 1142/);
assert(reviewPanel.all().find(el=>el.label==='Confirma el canvi · Pendent de validació').disabled);
reviewPanel.all().find(el=>el.label==='Tornar a editar').onclick();
confirmationOverride={enabled:true,status:'NONE',can_confirm:true};
console.log('PASS UC071 both owner diagnostics, safe references and blocked confirmation');

// A stale PHP owner is distinct from a physical permissions failure; the
// revision is a finite status field, not a feature flag or authorization.
for(const [state,message] of [
    [{availability_code:'NOTICE_JOURNAL'},/versió PHP anterior a la de la pantalla/],
    [{availability_code:'NOTICE_OWNER_RELEASE_MISMATCH',availability_probe:'NOTICE_RELEASE',notice_qualification_revision:'9.32-uc071'},/no corresponen a la mateixa versió.*UC071 · NOTICE_RELEASE/],
    [{availability_code:'NOTICE_JOURNAL',notice_qualification_revision:'9.32-uc071'},/Cal verificar la disponibilitat i els permisos del diari/]
]){
    confirmationOverride={enabled:false,status:'UNAVAILABLE',can_resume:false,...state};
    go.onclick();pending.shift()();
    assert.match(reviewPanel.text,message);
    assert(reviewPanel.all().find(el=>el.label==='Confirma el canvi · Pendent de validació').disabled);
    assert.equal(commands.length,0);
    reviewPanel.all().find(el=>el.label==='Tornar a editar').onclick();
}
confirmationOverride={enabled:true,status:'NONE',can_confirm:true};


// Identical tariffs/version cannot compensate for a different source or
// destination identity, nor a course/jornada that changed since selection.
for(const [sourcePatch,targetPatch] of [
    [{course:'B'},{}],[{id:2},{}],[{year:2025},{}],
    [{original_context:{...initial.original_context,event:true,event_scope:'a'.repeat(64)}},{}],
    [{},{month:'02'}],[{},{event:true,event_scope:'a'.repeat(64)}]
]) {
    sourceOverride=sourcePatch;targetOverride=targetPatch;
    go.onclick();pending.shift()();
    assert(reviewPanel.hidden&&go.disabled&&commands.length===0);
    assert.match(body.text,/Les dades han canviat/);
    sourceOverride={};targetOverride={};
    body.all().find(el=>el.label==='Torna a consultar').onclick();pending.shift()();
    assert(!go.disabled);
}
eventTarget=true;
body.all().find(el=>el.label==='Torna a consultar').onclick();pending.shift()();
go.onclick();
pending.shift()();
assert.match(reviewPanel.text,/Jornada · Només previsualització/);
assert(!reviewPanel.all().some(el=>el.label==='Confirma el canvi'));
reviewPanel.all().find(el=>el.label==='Tornar a editar').onclick();
eventTarget=false;
body.all().find(el=>el.label==='Torna a consultar').onclick();pending.shift()();
go.onclick();
pending.shift()();
const confirmButton=reviewPanel.all().find(el=>el.label==='Confirma el canvi');
confirmButton.onclick();
confirmButton.onclick();
assert.equal(commands.length,1);
assert.equal(commands[0].action,'confirm');
assert.equal(commands[0].payload.target.month,'10');
assert.equal(commands[0].payload.draft.paid,6000);
assert(reviewPanel.all().find(el=>el.label==='Tornar a editar').disabled);
console.log('PASS V9 single confirmation with reviewed target and payment');

const withdrawnBody=new Control('main');
const withdrawnSource={...initial,state:'X',change_progress:'CANCELLED',
    pending_refund_case:{reference:'F1',case_id:'case',reserved_cents:5000,discount_percent:25},
    withdrawn_quote:{status:'RESERVED_REVIEW',reference:'F1',reserved_cents:5000}};
scope.window.PrismaCourseChange.mount(withdrawnBody,{source:withdrawnSource,catalog},()=>true,
    (target,draft)=>({done(fn){
        assert.equal(draft,null);
        fn({source:withdrawnSource,target,status:'NOT_AUTHORIZED',review_version:'abc',
            commercial_preview:{status:'WITHDRAWN_QUOTE_ONLY',target_price_cents:8000,origin_price_cents:10000,price_difference_cents:-2000},
            offer_quote:{base_cents:9000,discount_cents:2250,net_cents:6750}});
        return this;
    },fail(){}}),()=>{},()=>assert.fail('quote must never write'));
const [wy,wm,wc]=withdrawnBody.all().filter(el=>el.tag==='select');
select(wy,'2027');select(wm,'02');select(wc,'A');
assert(!withdrawnBody.querySelector('.cc-to').hidden);
assert.match(withdrawnBody.text,/Preu amb l’oferta.*67,50/);
assert(withdrawnBody.querySelector('.cc-submit').hidden);
assert(!withdrawnBody.all().some(el=>el.label==='Confirma el canvi'));
// A closed individual source with no open case (or unavailable FAC044) can
// compare catalogue tariffs, but even a fabricated client click cannot write.
for(const reason of ['NO_CASE','UNAVAILABLE','REVIEW']) {
    const quoteBody=new Control('main');
    const quoteSource={...initial,state:'X',kind:'I',change_progress:'CANCELLED',shared_idpag:false,gift_relation:false,
        withdrawn_quote:{status:'TARIFF_ONLY',reason}};
    scope.window.PrismaCourseChange.mount(quoteBody,{source:quoteSource,catalog},()=>true,
        (target,draft)=>({done(fn){
            assert.equal(draft,null);
            fn({source:quoteSource,target,review_version:'abc',status:'NOT_AUTHORIZED',
                commercial_preview:{status:'WITHDRAWN_QUOTE_ONLY',target_price_cents:8000,origin_price_cents:10000,price_difference_cents:-2000}});
            return this;
        },fail(){}}),()=>{},()=>assert.fail('withdrawn catalogue comparison must not write'));
    const [y,m,c]=quoteBody.all().filter(el=>el.tag==='select');
    select(y,'2027');select(m,'02');select(c,'A');
    assert(!quoteBody.querySelector('.cc-to').hidden);
    assert.match(quoteBody.text,/Preu origen.*100,00.*Preu destí.*80,00/);
    assert.doesNotMatch(quoteBody.querySelector('.cc-amounts').text,/Import reservat|Import traspassable|Ja pagat|Pendent/);
    assert(quoteBody.querySelector('.cc-submit').hidden&&quoteBody.querySelector('.cc-submit').disabled);
    assert(quoteBody.querySelector('.cc-adjust-toggle').hidden);
}
const ordinaryClosed=new Control('main');
scope.window.PrismaCourseChange.mount(ordinaryClosed,{source:{...initial,state:'X',change_progress:'REVIEW'},catalog},()=>true,
    ()=>assert.fail('unresolved in-flight change must not read target'),()=>{},()=>assert.fail('must not write'));
assert(ordinaryClosed.querySelector('.cc-to').hidden);
assert(ordinaryClosed.querySelector('.cc-submit').hidden);

assert(gateway.includes('IntranetCourseChangeCommand::confirmationBlock($result)'));
assert(commandOwner.indexOf('self::confirmationBlock($review)===null')>0);
assert(commandOwner.indexOf('self::confirmationBlock($review)===null')<commandOwner.indexOf("INSERT INTO '.self::TABLE"));
console.log('PASS linked FAC044 offer, quote only and pre-insert validation');
const feeCommands=[];
const feeBody=new Control('main');
const feeSource={...initial,legacy_projection:{...initial.legacy_projection,pagament:'120'}};
scope.window.PrismaCourseChange.mount(feeBody,{source:feeSource,catalog},()=>true,
    (target,draft)=>({done(fn){
        fn({source:feeSource,target,status:'NOT_AUTHORIZED',review_version:'abc',
            commercial_preview:{status:'ESTIMATE_ONLY',rule:'STANDARD',standard_cents:9000,
                origin_price_cents:10000,target_price_cents:9000,projected_difference_without_fee_cents:-3000,origin_management_fee_cents:1500},
            confirmation:{enabled:true,status:'NONE',can_confirm:true},
            review:draft&&{...draft,treatment:canonicalTreatment(draft),adjustment:0,fee_prior:0,fee_increment:1500,due:-1500,refund:0,excess:1500,
                destination_paid:12000,reserved_at_origin:0,kept_at_destination:1500,pending:0,mail:[],notice:[],
                ...(draft.choice==='LINK_HOLD'?{destination_paid:10500,reserved_at_origin:1500,kept_at_destination:0,treatment:'reserva-vinculada'}:{}),
                ...(draft.choice==='REFUND_PART_HOLD'?{destination_paid:10500,reserved_at_origin:1500,
                    kept_at_destination:0,refund:600,treatment:'parcial-pendent'}:{})}});
        return this;
    },fail(){}}),()=>{},(action,payload)=>{feeCommands.push(payload);return {done(){return this;},fail(){}};});
const [fy,fm,fc,fk,disposition]=feeBody.all().filter(el=>el.tag==='select');
select(fy,'2027');select(fm,'02');select(fc,'A');select(fk,'4');
disposition.selectedOptions=[{textContent:'Conservar a la nova inscripció'}];
feeBody.querySelector('.cc-submit').onclick();
assert(!feeBody.children[1].hidden);
assert.match(feeBody.children[1].text,/circuit fiscal no admet/);
assert(!feeBody.all().some(el=>el.label==='Confirma el canvi'));
assert.equal(feeCommands.length,0);
const reroute=feeBody.all().find(el=>el.label==='Previsualitza la reserva vinculada');
reroute.onclick();reroute.onclick();
assert.equal(disposition.value,'LINK_HOLD');
assert.equal(feeCommands.length,0);
assert.match(feeBody.children[1].text,/Reserva vinculada al destí.*15,00/);
assert(feeBody.all().some(el=>el.label==='Confirma el canvi'));
feeBody.all().find(el=>el.label==='Tornar a editar').onclick();
select(disposition,'REFUND_PART');
disposition.selectedOptions=[{textContent:'Sol·licitar devolució parcial'}];
const partialInput=feeBody.querySelector('.cc-extra').all().find(el=>el.tag==='input');
partialInput.value='6';partialInput.oninput({target:partialInput});
feeBody.querySelector('.cc-submit').onclick();
assert.match(feeBody.children[1].text,/Pendent de decisió a l’origen.*9,00/);
feeBody.all().find(el=>el.label==='Confirma el canvi').onclick();
assert.equal(feeCommands[0].draft.choice,'REFUND_PART_HOLD');
assert.equal(feeCommands[0].draft.partial,600);
console.log('PASS fee surplus preview and partial hold confirmation');

for(const paid of [0,6000]){
const eventBody=new Control('main'),eventOrders=[];
const unpaid={...initial,legacy_projection:{...initial.legacy_projection,pagament:String(paid/100)}};
const eventScope='a'.repeat(64);
scope.window.PrismaCourseChange.mount(eventBody,{source:unpaid,catalog},()=>true,
    (target,draft)=>({done(fn){
        fn({source:unpaid,target:{...target,event:true,event_scope:eventScope},status:'NOT_AUTHORIZED',review_version:'abc',
            commercial_preview:{status:'ESTIMATE_ONLY',rule:'STANDARD',standard_cents:9000,
                origin_price_cents:10000,target_price_cents:9000,projected_difference_without_fee_cents:9000-paid},
            confirmation:{enabled:true,status:'NONE',can_confirm:true},equal_price_review:'PAY_OPEN',
            review:draft&&{...draft,treatment:canonicalTreatment(draft),adjustment:0,due:9000-paid,refund:0,excess:0,destination_paid:paid,
                reserved_at_origin:0,kept_at_destination:0,pending:9000-paid,mail:[],notice:[]}});
        return this;
    },fail(){}}),()=>{},(action,payload)=>{
        eventOrders.push({action,payload});return {done(){return this;},fail(){}};
    });
const [ey,em,ec,ek]=eventBody.all().filter(el=>el.tag==='select');
select(ey,'2027');select(em,'02');select(ec,'A');select(ek,'1');
eventBody.querySelector('.cc-submit').onclick();
const eventButton=eventBody.all().find(el=>el.label==='Confirma el canvi');
eventButton.onclick();eventButton.onclick();
assert.equal(eventOrders.length,1);
assert.equal(eventOrders[0].payload.draft.event_scope,eventScope);
assert.equal(eventOrders[0].payload.draft.paid,paid);
}
const shell=read('public/js/alumnes-mostrar-alumne.js');
assert(shell.includes('renderWithdrawalTransfer(transfer,item,null,{current:current'));
assert(shell.includes('if (r.approval_ready)'));
assert(shell.includes('r.version===item.withdrawal_transfer_version+1'));
assert(shell.includes('String(item.id)===id'));
console.log('PASS paid and unpaid event command identity and FAC044 integration contract');

scope.document.createTextNode=text=>{const el=new Control('span');el.textContent=text;return el;};
for(const choice of ['LINK_HOLD','REFUND_PART_HOLD']){
    const terminal=new Control('main');
    const result={destination_id:12,destination_course:'B',destination_month:'02',destination_year:2027,
        destination_state:'1',destination_price_cents:10500,destination_paid_cents:10500,
        destination_pending_cents:0,destination_excess_cents:0,origin_paid_cents:900,
        original_surplus:{choice,excess:1500,reserved:1500,refund_requested:choice==='LINK_HOLD'?0:600,kept:0}};
    const source={...initial,state:'C',refunds:[{reference:'R-1',label:'En revisió',reserved:900,authorized:null,confirmed:600}]};
    scope.window.PrismaCourseChange.mount(terminal,{source,catalog:[],confirmation:{enabled:true,status:'COMPLETE',target_id:12,result}},
        ()=>true,()=>assert.fail('unexpected read'),()=>{},()=>assert.fail('unexpected write'));
    assert.match(terminal.text,/Repartiment de l’excés.*15,00/);
    assert.match(terminal.text,/Gestió de devolucions.*R-1.*Reservat.*9,00.*Sense atribuir.*Retornat.*6,00/);
    if(choice==='LINK_HOLD')assert.match(terminal.text,/Reserva vinculada al destí/);
    else assert.match(terminal.text,/Devolució sol·licitada.*6,00.*Pendent de decisió en confirmar.*9,00/);
    assert(terminal.querySelector('.cc-submit').hidden);
}
console.log('PASS terminal history separated from current FAC044 amounts');

// A terminal row which lacks its immutable receipt must never be treated as
// an outstanding mail job. Only the actual acknowledged Moodle checkpoint resumes.
for(const [state,issue,resume,expected] of [
    ['REVIEW','TERMINAL_RECEIPT_UNVERIFIED',false,/resguard final verificable/],
    ['REVIEW','SOURCE_CHANGED',false,/matrícula d’origen ha canviat/],
    ['REVIEW','CHECKPOINT_REVIEW_REQUIRED',false,/fase registrada no permet reprendre/],
    ['REVIEW','REQUEST_STATE_UNAVAILABLE',false,/No s’ha pogut rellegir el resultat/],
    ['UNPAID_NOTICE_PENDING',null,true,/Falta confirmar les comunicacions/],
    ['PAID_MOODLE_PENDING','ADVANCE_REVIEW',true,/S’ha rellegit el punt de control original/]
]) {
    const box=new Control('main');
    scope.window.PrismaCourseChange.mount(box,{source:{...initial,state:'C'},catalog:[],confirmation:{
        enabled:true,status:state,can_resume:resume,resume_issue:issue}},()=>true,
        ()=>assert.fail('unexpected read'),()=>{},()=>assert.fail('unexpected write'));
    assert.match(box.text,expected);
    assert.equal(box.all().some(e=>e.tag==='button'&&e.label==='Reprèn el canvi'),resume);
    assert(box.querySelector('.cc-submit').hidden);
}
assert(commandOwner.includes("if ($phase==='COMPLETE') return $verified"));
assert(commandOwner.includes("'resume_issue'=>'TERMINAL_RECEIPT_UNVERIFIED'"));
assert(commandOwner.includes("'UNPAID_MOODLE_ACKNOWLEDGED'?'UNPAID_NOTICE_PENDING':$phase"));
assert(commandOwner.includes("if ($beforeAdvance['can_resume']!==true) return ['ok'=>true]+$beforeAdvance;"));
assert(commandOwner.indexOf("$beforeAdvance=self::publicState")<commandOwner.indexOf("self::advance($web,$request"));
assert(commandOwner.includes("$fresh=self::projection($actor,$id,$dni)"));
assert(commandOwner.includes("'resume_issue'=>'REQUEST_STATE_UNAVAILABLE'"));
console.log('PASS UC071 9.25 terminal receipt, resumable checkpoints and uncertain result recovery (DOM/source fixtures)');



// Generated source restriction is visible in the actual controller, not only
// in the result row. An unverified jornada source remains inspectable but not confirmable.
for(const generated of [1,2]){
    const box=new Control('main');
    scope.window.PrismaCourseChange.mount(box,{source:{...initial,original_context:{...initial.original_context,generated}},catalog},
        ()=>true,()=>assert.fail('Generated source must not start a change'),()=>{},()=>assert.fail('No command'));
    assert(box.querySelector('.cc-to').hidden);
    assert(box.querySelector('.cc-submit').hidden);
    assert.match(box.text,/Certificat generat/);
}
const eventOrigin={...initial,original_context:{title:'Jornada anterior',event:true,generated:0,tutor_status:'UNAVAILABLE'}};
const eventOriginBody=new Control('main');
scope.window.PrismaCourseChange.mount(eventOriginBody,{source:eventOrigin,catalog},()=>true,
    (target,draft)=>({done(fn){
        fn({source:eventOrigin,target,status:'NOT_AUTHORIZED',review_version:'abc',
            commercial_preview:{status:'ESTIMATE_ONLY',rule:'STANDARD',standard_cents:9000,origin_price_cents:10000,
                target_price_cents:9000,projected_difference_without_fee_cents:3000},
            confirmation:{enabled:true,status:'NONE',can_confirm:true},
            review:draft&&{...draft,treatment:canonicalTreatment(draft),adjustment:0,due:3000,refund:0,excess:0,destination_paid:6000,reserved_at_origin:0,
                kept_at_destination:0,pending:3000,mail:[{role:'alumne',subject:'Prova',recipient:'fixture@example.invalid',html:'<p>Text</p>'}],notice:[]}});
        return this;
    },fail(){}}),()=>{},()=>assert.fail('Jornada source cannot confirm'));
const [oy,om,oc,ok]=eventOriginBody.all().filter(el=>el.tag==='select');
select(oy,'2027');select(om,'02');select(oc,'A');select(ok,'1');
eventOriginBody.querySelector('.cc-submit').onclick();
assert.match(eventOriginBody.children[1].text,/Jornada d’origen · Només previsualització/);
assert.match(eventOriginBody.children[1].text,/fixture@example.invalid/);
assert(!eventOriginBody.children[1].all().some(el=>el.label==='Confirma el canvi'));
assert(reader.includes('i.GENERAT')&&reader.includes("'generated' => match"));
assert(read('app/IntranetTransitionalCourseChangeContext.php').includes('INNER JOIN jornades j'));
assert(read('app/IntranetTransitionalCourseChangePricing.php').includes('SELECT HORES FROM jornades'));
assert(commandOwner.includes("!in_array((string)$current['GENERAT'],['1','2'],true)"));
assert(commandOwner.includes("return 'GENERATED_CERTIFICATE'")&&commandOwner.includes("return 'SOURCE_EVENT_QUOTE'"));
console.log('PASS generated source guard and jornada origin quote with canonical mail recipient');

for (const paid of [0,6000]) for (const targetEvent of [false,true]) {
    const box=new Control('main'),orders=[];
    const pendingOrigin={...initial,state:'0',idpag_present:true,shared_idpag:false,gift_relation:false,
        academic_review:{course_access:'NO_COURSE_WITHDRAWAL',open_classroom:false},
        original_context:{...initial.original_context,event:true,event_scope:'a'.repeat(64),event_lockable:true,certificate_present:false,generated:0},
        legacy_projection:{...initial.legacy_projection,pagament:String(paid/100)}};
    scope.window.PrismaCourseChange.mount(box,{source:pendingOrigin,catalog},()=>true,
        (target,draft)=>({done(fn){
            fn({source:pendingOrigin,target:{...target,event:targetEvent,...(targetEvent?{event_scope:'b'.repeat(64)}:{})},
                status:'NOT_AUTHORIZED',review_version:'abc',equal_price_review:'PAY_OPEN',
                commercial_preview:{status:'ESTIMATE_ONLY',rule:'STANDARD',standard_cents:9000,origin_price_cents:10000,
                    target_price_cents:9000,projected_difference_without_fee_cents:9000-paid},
                confirmation:{enabled:true,status:'NONE',can_confirm:true},
                review:draft&&{...draft,treatment:canonicalTreatment(draft),adjustment:0,due:9000-paid,refund:0,excess:0,destination_paid:paid,
                    reserved_at_origin:0,kept_at_destination:0,pending:9000-paid,mail:[],notice:[]}});
            return this;
        },fail(){}}),()=>{},(action,payload)=>{orders.push({action,payload});return {done(){return this;},fail(){}};});
    const [y,m,c,k]=box.all().filter(el=>el.tag==='select');
    select(y,'2027');select(m,'02');select(c,'A');select(k,'1');
    box.querySelector('.cc-submit').onclick();
    const button=box.all().find(el=>el.label==='Confirma el canvi');
    assert(button);button.onclick();button.onclick();
    assert.equal(orders.length,1);assert.equal(orders[0].payload.draft.source_event_scope,'a'.repeat(64));
    assert.equal(orders[0].payload.draft.event_scope,targetEvent?'b'.repeat(64):undefined);
    assert.equal(orders[0].payload.draft.paid,paid);
}
console.log('PASS pending source jornada with distinct immutable source/destination markers in controller (fixtures only)');


// The LINK_HOLD choice must not leak as an empty/invalid treatment when
// the operator modifies the amount from surplus to a pending payment.
const editedBody=new Control('main'),editedSource={...initial,legacy_projection:{...initial.legacy_projection,pagament:'120'}};
let submitted;
scope.window.PrismaCourseChange.mount(editedBody,{source:editedSource,catalog},()=>true,
    (target,draft)=>({done(fn){
        if(draft) {
            submitted=draft;
            assert.equal(draft.choice,'NONE');
            assert.equal(draft.partial,0);
        }
        fn({source:editedSource,target,status:'NOT_AUTHORIZED',review_version:'abc',
            commercial_preview:{status:'ESTIMATE_ONLY',rule:'STANDARD',standard_cents:14000,origin_price_cents:10000,
                target_price_cents:9000,projected_difference_without_fee_cents:-3000,origin_management_fee_cents:1500},
            confirmation:{enabled:true,status:'NONE',can_confirm:true},
            review:draft&&{...draft,treatment:canonicalTreatment(draft),adjustment:9000-draft.price,fee_prior:0,fee_increment:1500,due:2500,refund:0,excess:0,
                destination_paid:12000,reserved_at_origin:0,kept_at_destination:0,pending:2500,mail:[],notice:[]}});
        return this;
    },fail(){}}),()=>{},()=>assert.fail('Only preview'));
const [ny,nm,nc,nk,nchoice]=editedBody.all().filter(el=>el.tag==='select');
select(ny,'2027');select(nm,'02');select(nc,'A');select(nk,'4');select(nchoice,'LINK_HOLD');
const edits=editedBody.querySelector('.cc-adjustments').all().filter(el=>el.tag==='input');
edits[0].value='130';edits[0].oninput({target:edits[0]});
edits[2].value='Ajust justificat';edits[2].oninput({target:edits[2]});
assert.equal(nchoice.value,'');
assert(!editedBody.querySelector('.cc-submit').disabled);
editedBody.querySelector('.cc-submit').onclick();
assert.equal(submitted.price,13000);
assert.match(editedBody.children[1].text,/Pendent · 25,00/);
console.log('PASS surplus to pending transition: canonical NONE treatment and review');


// Read-only recovery preserves the original context and never calls command.
let retryCount=0, liveContext=true;
for (const state of [{source:{...initial,catalog_unavailable:true},catalog:[]},
    {source:initial,catalog:[],events_unavailable:true}]) {
    const box=new Control('main');
    scope.window.PrismaCourseChange.mount(box,state,()=>liveContext,
        ()=>assert.fail('retry must reopen the initial context'),()=>{},()=>assert.fail('retry is not a command'),undefined,
        {retry:()=>retryCount++});
    const retry=box.all().find(el=>el.label==='Torna a consultar les dades');
    assert(retry);
    liveContext=true;retry.onclick();
    liveContext=false;retry.onclick();
    if(state.events_unavailable) assert.match(box.text,/jornades estan pendents de verificar/);
}
assert.equal(retryCount,2);
assert(shell.includes('if (current()) openCourseChangeContext(id, refundCaseId);'));
assert(shell.includes("contextFailure(errorMessage(xhr, 'No s’ha pogut recuperar el context del canvi.'));"));
console.log('PASS contextual retry for unavailable source/catalog and jornada reads');

// Only the source-exclusive SIF documents can reach the authorized PDF callback.
const docs={status:'DOCUMENTS_ONLY',incomplete:false,rows:[
    {number:'F-1',total:'100',direct:true,exclusive:true,lines:[],allocations:[],pdf:[3,3,0,-1,'4',2147483648]},
    {number:'F-2',total:'100',direct:false,exclusive:false,lines:[],allocations:[],pdf:[5]}
]};
const panelPdf=new Control('main'),pdfCalls=[];
documents(panelPdf,{economic_evidence:docs},{title:'Destí'},{origin_price_cents:10000},{},{price:10000,fee:0,paid:6000},'REVIEW',
    (id,control,status)=>pdfCalls.push({id,control,status}));
const downloads=panelPdf.all().filter(el=>el.label==='Descarregar PDF');
assert.equal(downloads.length,1);downloads[0].onclick();
assert.equal(pdfCalls[0].id,3);assert.equal(pdfCalls[0].control,downloads[0]);
downloads[0].disabled=true;downloads[0].onclick();assert.equal(pdfCalls.length,1);
const noPdf=new Control('main');
documents(noPdf,{economic_evidence:docs},{title:'Destí'},{origin_price_cents:10000},{},{price:10000,fee:0,paid:6000},'REVIEW');
assert(!noPdf.all().some(el=>el.label==='Descarregar PDF'));
assert.match(noPdf.text,/PDF no disponible en aquest canal/);
assert.match(noPdf.text,/Factura del SIF localitzada/);
assert.match(noPdf.text,/Cal verificar l’atribució íntegra/);
assert.doesNotMatch(noPdf.text,/Document complet/);
const partialInvoice=new Control('main');
documents(partialInvoice,{economic_evidence:{status:'DOCUMENTS_ONLY',incomplete:false,rows:[
    {number:'FIXTURE',total:'180.00',direct:true,exclusive:false,lines:[{label:'Curs',amount:'200.00'}],allocations:[],pdf:[]}
]}},{title:'Destí'},{origin_price_cents:18000},{},{price:6000,fee:0,paid:18000},'REVIEW');
assert.match(partialInvoice.text,/Total factura 180,00/);
assert.match(partialInvoice.text,/Total de les línies vinculades 200,00/);
assert.match(partialInvoice.text,/Factura del SIF localitzada/);
for(const direct of [true,false]) {
    const docPanel=new Control('main');
    documents(docPanel,{economic_evidence:{status:'DOCUMENTS_ONLY',incomplete:false,rows:[
        {number:'FIXTURE-DIRECT',total:'100.00',type:'F1',direct,exclusive:true,historical:false,before_payment:false,corrects:[],
            lines:[{label:'Curs',amount:'100.00'}],allocations:[{type:'CHARGE',amount:'100.00'}],pdf:[]}
    ]}},{title:'Destí'},{origin_price_cents:10000,target_price_cents:6000,standard_cents:6000,rule:'STANDARD'},
        {},{price:6000,fee:0,paid:10000,adjustment:0,due:-4000},'REVIEW',undefined,true);
    assert(docPanel.querySelector('.cc-fold-invoices').open);
    assert.equal(docPanel.text.includes('Rectificativa orientativa'),direct);
}


const corporateCss=read('public/css/alumnes-canvi-curs.css');
const scopedCss=corporateCss.slice(corporateCss.indexOf('/* UC071 owns the V9 palette'));
for(const [selector,background] of [
    ['.modal-content .modal-header','#486aa9'],
    ['.modal-content .btn-close','#f0f8ff'],
    [':is(.btn-primary,.btn-info)','#486aa9'],
    [':is(.btn-outline-primary,.btn-outline-secondary)','#f0f8ff']
]) {
    const prefix='body[data-consulta-alumne-shell="1"] #prisma-modal-academic-enrollment.cc9-modal '+selector;
    const pos=scopedCss.indexOf(prefix+' {');
    assert(pos>=0,prefix);
    assert(scopedCss.slice(pos,scopedCss.indexOf('}',pos)).includes('background:'+background+'!important'),prefix);
}
assert(scopedCss.includes('margin:0 0 0 auto!important'));
assert(scopedCss.includes('justify-content:space-between!important'));
assert(read('app/pages/alumnes-mostrar-alumne.php').includes('alumnes-canvi-curs.css?ver=20270101-v9-review'));
console.log('PASS scoped corporate palette and partial-invoice explanation (source/DOM fixtures)');

// Exercise the actual scoped callback, with transport fixtures only. No
// browser, real credentials or external document requests in this test.
(async()=>{
    const start=shell.indexOf('        function downloadCourseChangePdf(');
    const end=shell.indexOf('        function line($parent',start);
    assert(start>=0&&end>start);
    let attached=true,gate=true,clicks=0,fetches=0,request,finish;
    const context={
        current:()=>true,$body:[{contains:()=>attached}],id:'31',dni:'TEST',csrf:'fixture',
        $:()=>({length:gate?1:0}),enrollmentInvoicePdfRequest:null,
        releaseEnrollmentInvoicePreview(){},Number,Error,
        document:{body:{appendChild(){}},createElement(){return {click(){clicks++;},remove(){}};}},
        window:{AbortController,setTimeout:()=>1,clearTimeout(){},
            URL:{createObjectURL:()=> 'blob:fixture',revokeObjectURL(){}},
            fetch(url,args){fetches++;request={url,args};return new Promise(resolve=>{finish=resolve;});}}
    };
    vm.runInNewContext(shell.slice(start,end),context);
    const button={disabled:false},status={textContent:''};
    const response=type=>({ok:true,headers:{get:()=>type},blob:()=>Promise.resolve({})});
    const flush=()=>new Promise(resolve=>setImmediate(resolve));
    context.downloadCourseChangePdf(3,button,status);
    assert(button.disabled);assert.equal(request.url,'/ajax/alumnes/sifDocument.php');
    assert.deepEqual(JSON.parse(request.args.body),{document_id:3,enrollment_context:{id:'31',dni:'TEST',channel:'UC042',offset:0}});
    assert.equal(request.args.headers['X-CSRF-Token'],'fixture');
    finish(response('application/pdf'));await flush();assert.equal(clicks,1);assert(!button.disabled);
    context.downloadCourseChangePdf(3,button,status);
    attached=false;finish(response('application/pdf'));await flush();assert.equal(clicks,1);
    attached=true;button.disabled=false;
    context.downloadCourseChangePdf(3,button,status);
    finish(response('text/html'));await flush();assert.equal(clicks,1);
    assert.match(status.textContent,/No s’ha pogut obtenir/);
    gate=false;context.downloadCourseChangePdf(3,button,status);assert.equal(fetches,3);
    console.log('PASS exclusive PDF action, contextual UC080 scope, MIME and stale-view guard (no network)');
})().catch(err=>{console.error(err);process.exitCode=1;});

// Scope boundaries for DEV 9.17. These are source checks, not a live SIF call.
const economics=read('app/IntranetCourseChangeEconomicEvidence.php');
const transport=read('app/SifInternalApiClient.php');
const endpoint=read('../sif/public/api/students/economics.php');
const direct=endpoint.slice(endpoint.indexOf('$uc071Direct ='),endpoint.indexOf("if (in_array($payload['action'] ?? null,['payment_method_search'"));
assert(economics.includes('viewStudentEconomics($actor,$roles,$id,null,true,false,true)'));
assert(economics.includes("($data['projection'] ?? null) !== 'FULL'"));
assert(economics.includes('readCourseChangeDirectCharge($actor,$roles,$id)'));
assert(transport.includes('directChargeRows($actorId,$roles,$enrollmentIds,false)'));
assert(transport.includes('directChargeRows($actorId,$roles,[$id],true)'));
assert(transport.includes("$courseChange ? 'uc071_consultation_direct_charge' : 'direct_charge_methods'"));
for(const token of ['uc071_consultation_direct_charge','StudentConsultationSectionAcl::readResolver',
    'new InternalStudentEconomicScopeResolver',"!== 'FULL'","count($payload['enrollment_ids'])!==1",
    'EnrollmentDirectChargeMethodReader::plan','DIRECT_CONFIRMED_ONLY'])assert(direct.includes(token),token);
assert(endpoint.indexOf('$authenticator->authenticate(')<endpoint.indexOf('$uc071Direct ='));
const mailOwner=read('app/IntranetCourseChangePreview.php');
assert(mailOwner.includes('new ConnexioWeb()')&&!mailOwner.includes('new LegacyConnexioWeb('));
assert(mailOwner.includes("prepareIndependent('SELECT NOM,COGNOMS,CORREU,TELEFON FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2')"));
assert(mailOwner.includes("CanviCursMail::preparar('preview'"));
assert(read('app/IntranetCourseChangeTerms.php').includes('new ConnexioWeb()'));
assert(commandOwner.includes("new LegacyConnexioWeb('COURSE_CHANGE_INTRA')"));
assert(commandOwner.includes("($engines[$table]??null)==='InnoDB'")&&commandOwner.includes('STRICT_TRANS_TABLES'));
const historyOwner=read('app/IntranetTransitionalCourseChangeContext.php');
assert(historyOwner.includes('IntranetCourseChangeFeeHistory::predecessors('));
assert(historyOwner.includes('!array_diff($origins,array_keys($seen))'));
assert(read('app/pages/alumnes-mostrar-alumne.php').includes('alumnes-canvi-curs.js?ver=9.38-uc071-partial-multi'));
console.log('PASS UC071 DEV 9.22 source contracts for SIF, WEB, history and writer (no PHP/network)');

const batchStart=endpoint.indexOf("if (($payload['action'] ?? null) === 'uc071_consultation_payment_methods')");
const batchEnd=endpoint.indexOf("if (in_array($payload['action'] ?? null,['payment_method_search'",batchStart);
assert(batchStart>endpoint.indexOf('$authenticator->authenticate(')&&batchEnd>batchStart);
const batch=endpoint.slice(batchStart,batchEnd);
for(const token of ["count($payload)!==2","StudentConsultationSectionAcl::readResolver",
    "->resolveFull($actor)","ConnectionFactory::makeStudentConsultationReader($config,'web',$actor)",
    "EnrollmentPaymentMethodSearch()","->read($sifDb,$web,$method,0,[$id],$history)","UC071_ATTRIBUTED_AND_VERIFIED_LEGACY",
    "'MATCH':'NO_MATCH'","='REVIEW'","='UNAVAILABLE'"]) assert(batch.includes(token),token);
assert(transport.includes("'uc071_consultation_payment_methods','id_insc'=>$id"));
assert(transport.includes("courseChangePaymentMethodProjection($response,$id)"));
assert(batch.includes("ConnectionFactory::makeLegacyHistory($config)"));
assert(batch.includes("$historyDb??=ConnectionFactory::makeLegacyHistory($config)"));
assert(!batch.includes("'AL-012'"));
assert(economics.includes("self::lineMatches($line,$lineRelations[$key][$lineId]??[],$id)"));
assert(economics.includes("$sum===self::exactCents($total)"));
assert(economics.includes("'pdf' => $exclusive ?"));
const pricing=read('app/IntranetTransitionalCourseChangePricing.php');
assert(pricing.includes("SELECT TIPUS,VALOR FROM params WHERE PARAM = ?"));
assert(pricing.includes("DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 1001"));
assert(pricing.includes("$stmt->num_rows>1000")&&pricing.includes("count($rows)!==(int)$stmt->num_rows"));
assert(pricing.includes("self::durationKey($duration)!==$key"));
assert(pricing.includes("if ($found) throw new RuntimeException('Tarifa o paràmetre ambigu',409)"));
assert(pricing.includes("self::selectManagementFee($key,self::activeManagementFees($intra))"));
assert(pricing.includes("$feeIssue=self::feeError($error)"));
assert(pricing.includes("'Tarifa vigent de despeses sense import'=>'EMPTY'"));
assert(pricing.includes("return ['status'=>'VERIFIED','cents'=>self::feeForHours($hours,$formatIssue)]"));
const audit=read('scripts/audit-course-change-dev.php');
assert(audit.includes("PHP_SAPI!=='cli'")&&audit.includes("getenv('SIF_ENV')!=='development'"));
assert(audit.includes("IntranetCourseChangeCommand::auditWriter()")&&audit.includes("IntranetTransitionalCourseChangePricing::auditFee($hour)"));
console.log('PASS UC071 scoped payment batch, exact line attribution, fee diagnostic and CLI scope contracts (source only)');

// The additional evidence is generated solely for the signed, authorized UC071
// summary and cannot leak a line to the minimal projection or another consumer.
assert(endpoint.includes("($result['projection']??null)==='FULL'"));
assert(endpoint.indexOf('$authenticator->authenticate(')<endpoint.indexOf("array_key_exists('uc071',$payload)"));
assert(endpoint.indexOf('$gateway->view(')<endpoint.indexOf('CourseChangeInvoiceReadEvidence::project'));
assert(economics.includes("UC071_COURSE_ONLY_DISCOUNT_LINES_V1"));
assert(economics.includes("count($proofLines)+1!==count($view['lines']??[])"));
assert(economics.includes("[400,422],true"));
const discountOwner=read('../sif/src/Service/CourseChangeInvoiceReadEvidence.php');
assert(discountOwner.includes('TransitionalCourseChangeFiscalResolution::assertCourseOnlyLine'));
assert(discountOwner.includes("($data['projection']??null)!=='FULL'"));
const terms=read('app/IntranetCourseChangeTerms.php'), termsOwner=read('app/IntranetCourseTermsHistory.php');
assert(terms.includes('IntranetCourseTermsHistory::readItems('));
assert(termsOwner.includes('self::assertCutover($web)')&&termsOwner.includes('new ConnexioIntranet()'));
assert(termsOwner.includes('self::anchor($web,$id,$dni)!==$anchor'));
assert(termsOwner.includes('LIMIT 51'));
assert(terms.includes('terms_history_review')&&terms.includes('terms_history_limited'));
assert(source.includes("heading('ReceiptText','Facturació i cobraments')"));
assert(source.includes("No hi ha cap factura vinculada a l’històric WEB anterior."));
assert(source.includes('Consulta limitada als 50 registres més recents.'));
assert(pricing.includes("format_issue")&&pricing.includes("INTRA_PARAMS format="));
console.log('PASS UC071 V9 discount owner, typed history, tariff diagnosis (source contracts)');

const release=commandOwner.slice(commandOwner.indexOf('private static function releaseOwnedLock'),commandOwner.indexOf('private static function source('));
assert(release.includes('end($locks)===$expected'));
assert(release.indexOf('SELECT RELEASE_LOCK(?) AS ok')<release.indexOf('self::check((int)'));
assert(release.indexOf('self::check((int)')<release.indexOf('array_pop($locks)'));
const run=commandOwner.slice(commandOwner.indexOf('public static function run('),commandOwner.indexOf('public static function confirmationBlock('));
assert(run.indexOf("self::releaseOwnedLock($db,$locks,'intra-cancel-2008:'.$id)")<run.indexOf('self::advance('));
assert(run.indexOf("self::releaseOwnedLock($db,$locks,'intra-cc-command-2007:'.$id)")<run.indexOf('->advanceTransitionalCourseChange'));
assert(run.includes('array_reverse($locks)')&&run.includes('finally {$web->desconectarBD();}'));
console.log('PASS UC071 9.23 source/edition/event identity and WEB lock handoff (controller/source fixtures)');

const fraction=(number,total)=>({number,total,type:'F1',direct:true,exclusive:true,historical:false,before_payment:false,corrects:[],
    lines:[{label:'Curs',amount:total}],allocations:[{type:'CHARGE',amount:total}],pdf:[]});
const fractions=[fraction('FIXTURE-1','60.00'),fraction('FIXTURE-2','40.00')];
function fractionPanel(rows,price,paid=10000,fee=0,incomplete=false) {
    const panel=new Control('main');
    documents(panel,{economic_evidence:{status:'DOCUMENTS_ONLY',incomplete,rows}},{title:'Destí'},
        {origin_price_cents:10000,target_price_cents:price,rule:'STANDARD'}, {},
        {price,fee,paid,adjustment:0,due:price+fee-paid},'REVIEW');
    return panel;
}
for(const [price,fee] of [[7000,0],[12000,0],[8000,1500]]) {
    const panel=fractionPanel(fractions,price,10000,fee);
    assert.match(panel.text,/2 factures cobrades/);
    assert.match(panel.text,/Rectificativa orientativa · FIXTURE-1.*−?[-]?60,00.*Rectificativa orientativa · FIXTURE-2.*−?[-]?40,00/);
    assert.match(panel.text,/Import de destí cobert \(orientatiu\)/);
    assert.match(panel.text,/cada rebut, titular i fracció/);
    assert.doesNotMatch(panel.text,/Nova factura de destí/);
}
assert.doesNotMatch(fractionPanel(fractions,10000).text,/Rectificativa orientativa/);
assert.doesNotMatch(fractionPanel(fractions,8000,9000).text,/Rectificativa orientativa/);
assert.doesNotMatch(fractionPanel(fractions,8000,10000,0,true).text,/Rectificativa orientativa/);
for(const patch of [{number:'FIXTURE-1'},{exclusive:false},{historical:true},{before_payment:true},{direct:false},
    {allocations:[{type:'CHARGE',amount:'30.00'}]},{allocations:[{type:'REFUND',amount:'40.00'}]},
    {lines:[{label:'Curs',amount:'50.00'}]},{corrects:['FIXTURE-1']}]) {
    assert.doesNotMatch(fractionPanel([fractions[0],{...fractions[1],...patch}],7000).text,/Rectificativa orientativa/);
}
console.log('PASS multi-invoice V9 preview and nonexclusive/ambiguous/incomplete evidence refusal (DOM fixtures)');

const nativeMoodle=read('app/IntranetCourseChangeMoodle.php');
const readMoodle=nativeMoodle.slice(nativeMoodle.indexOf('public function reviewSource('),nativeMoodle.indexOf('public function planUnique('));
assert(readMoodle.includes("if (getenv('SIF_ENV')!=='development') return 'UNAVAILABLE'"));
assert(readMoodle.includes('$this->plan($scope)')&&readMoodle.includes('self::sameMembership($entry[2],$entry[2])'));
assert(readMoodle.indexOf('self::reviewScope($web,')<readMoodle.indexOf('$this->plan($scope)'));
assert(readMoodle.lastIndexOf('self::reviewScope($web,')>readMoodle.indexOf('$this->plan($scope)'));
assert(!/->finish\(|DELETE |INSERT |UPDATE /.test(readMoodle));
assert(nativeMoodle.includes('BINARY o.DNI<>BINARY i.DNI'));
assert(reader.includes("['academic_review']['moodle_status']=(new IntranetCourseChangeMoodle())->reviewSource($db,$source,$dni)"));
assert(reader.indexOf(`if ($transaction === null) {
                $markStage('COURSE_CHANGE_PROGRESS')`)<reader.indexOf("['academic_review']['moodle_status']"));
console.log('PASS UC071 9.24 Moodle native read-only evidence and V9 labels (source/DOM fixtures)');

assert(terms.includes("$source['terms_history']=null;"));
assert(terms.indexOf("$source['terms_history']=null;")<terms.indexOf("if (!in_array($status,['MATCH','NO_MATCH'],true)"));
assert(terms.includes('IntranetStudentConsultationAccess::requireEditPermission($user)'));
console.log('PASS unavailable payment terms history remains distinct from empty history without relaxing the ACL');

