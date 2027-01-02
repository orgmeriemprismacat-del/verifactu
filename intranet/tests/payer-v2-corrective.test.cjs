'use strict';
// Dedicated offline contract for the payer manager. No DB, mail or network.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=f=>fs.readFileSync(path.join(__dirname,'..','..',f),'utf8');
const root={};
const js=read('intranet/public/js/gestio-pagador-v2.js');
new Function('window',js)(root);
const {validContext,confirmed,uncertainResult}=root.PrismaPayerV2;
const v={ok:true,course:'Curs',payer:'Centre',email:'p@example.org',version:'a'.repeat(64),paid:1000,pending:500,price:1500,enrollment_id:8,idpag:123,debt_status:'ASSIGNED'};
assert(validContext(v));
assert(validContext({...v,pending:0,price:1000,debt_status:'SETTLED'}));
assert(validContext({...v,pending:0,price:1000,debt_status:'UNASSIGNED'}));
assert(!validContext({...v,pending:0}));
assert(!validContext({...v,idpag:0}));
assert(!validContext({...v,enrollment_id:undefined}));
assert(!validContext({...v,price:undefined}));
assert(!validContext({...v,pending:400}));
assert(!validContext({...v,debt_status:'SETTLED'}));
assert(!validContext({...v,debt_status:'UNKNOWN'}));
assert(validContext({...v,price:900,pending:0,debt_status:'SETTLED'}));
assert(!validContext({...v,pending:-1,debt_status:'SETTLED'}));
assert(confirmed({ok:true,saved:true,queued:false},false));
assert(uncertainResult(true,409));
assert(js.includes("res.receipt!==data.ticket"),'same receipt required');
assert(js.includes("option('debt','Assignar a l’entitat els '+eur(context.pending)+' pendents',false)"));
assert(js.includes("option('invoice','Facturar a nom de l’entitat',false)"));
assert(js.includes("Retirar l’assumpció no revoca per si sol l’accés OTP"));
assert(js.includes("data.link_current===true"));
const app=read('intranet/app/IntranetPayerV2.php');
const svc=read('sif/src/Service/CoursePayerV2.php');
const api=read('sif/public/api/payment-access/contact.php');
const events=read('sif/src/Service/CoursePayerEvents.php');
assert(app.indexOf("'action'=>'READ_RECEIPT'")<app.indexOf("return self::confirmedResult($saved,$send($saved['command']))"));
assert(app.includes("!hash_equals($scope,$saved['scope'])"));
assert(app.includes("($saved['actor']??null)!==$actor"));
assert(api.includes("($original['id_insc']??null)!==$id"));
assert(api.indexOf('CoursePayerV2::hasReceipt')<api.indexOf('ConnectionFactory::makeLegacy'));
assert(api.indexOf('CoursePayerV2::record')<api.indexOf('$db->commit()'));
assert(api.includes("if ($db->inTransaction()) $db->rollBack()"));
assert(svc.includes("CourseTermsSharedChecks::verify"));
assert(svc.includes("CoursePayerEvents::debt($db,$cmd,$actor,$uuid,$providers['mandate']??null)"));
assert(events.includes('if ($mandate!==null)'));
assert(events.includes("SELECT UUID_AUTHORIZATION,IDPAG,AUTHORIZED_BY"));
assert(events.includes("request_key,entity_json"));
assert(!/\b(?:UPDATE|INSERT INTO|DELETE FROM)\s+(?:enrollment_fund|invoice|redsys|inscripcions)/i.test(svc+events+api));
console.log('PASS payer context, explicit choices, exact receipt/rollback/ACL boundaries and no money writes (unit/static)');
const withdrawal=read('sif/src/Service/CoursePayerWithdrawal.php');
assert(withdrawal.includes('EnrollmentPaymentFlowLockRepository'));
assert(withdrawal.includes("AND STATUS='ACTIVE' FOR UPDATE"));
assert(withdrawal.includes('CoursePayerEvents::revoke($db'));
assert(!withdrawal.includes('CoursePayerEvents::debt('));
assert(!/\b(?:UPDATE|INSERT INTO|DELETE FROM)\s+(?:enrollment_fund|invoice|redsys|inscripcions|course_payer_v2)/i.test(withdrawal));
assert(api.indexOf('CoursePayerWithdrawal::prepare')<api.indexOf('$revoked=$db->prepare'));
assert(api.indexOf('CoursePayerWithdrawal::record')<api.indexOf('$db->commit()'));
assert(api.includes('($withdraw&&$revoked->rowCount()!==1)'));
assert(api.includes('CoursePayerWithdrawal::hasReceipt($db,$original'));
assert(app.includes("if ($op==='withdraw_preview')"));
assert(app.includes("'action'=>'WITHDRAW_ACCESS'"));
assert(app.includes("($pending===0 && $saved['command']['action']!=='WITHDRAW_ACCESS')"));
assert(js.includes("op:'withdraw_preview',version:data.version"));
assert(js.includes('reply.receipt!==ticket'));
assert(js.includes('Recuperar la mateixa retirada'));
console.log('PASS withdrawal isolation, exact contact/receipt and transaction contracts (static)');

const transport=read('intranet/app/SifInternalApiClient.php');
const fiscal=read('intranet/app/IntranetPayerFiscalContext.php');
assert(transport.includes("$this->devScope==='PAYER' && $path==='/api/payment-access/current-invitation.php'"));
assert(transport.includes("($payload['action']??null)!=='READ_LINK'"));
assert(svc.includes('findInvoiceUuidsForEnrollments($db,[$id])'));
assert(svc.includes("self::fiscalCoverage($db,$id,(int)$row['FACTURA_RELACIONADA'],true)!=='NO_LINK_FOUND'"));
assert(app.includes("$blocked=$data['invoice'] && $coverage!=='NO_LINK_FOUND'"));
assert(fiscal.includes('LegacyInvoiceReadAuthorization::assertCanView($user)'));
assert(fiscal.includes('viewSelectedEnrollmentDocuments($actor,$roles,$id)'));
assert(fiscal.includes('IntranetEnrollmentEconomicHistory::project($response,$id,$dni,true)'));
assert(!/\b(?:UPDATE|INSERT INTO|DELETE FROM)\s/i.test(fiscal));
assert(js.includes("Factures i rectificatives vinculades"));
assert(js.includes("El canvi de pagador no modifica ni rectifica factures emeses."));
assert(js.includes("op:'entity_detail',entity:id"));
assert(js.includes('selectionPending'));
assert(app.includes("(new ManualInvoiceEntityReadModel())->detail($db,$id)"));
assert(app.includes("$mode==='CONFIRM' && $missing===[]"));
assert(app.includes("$data['send']||$mode==='MAIL'"));
console.log('PASS payer scoped invitation, selected docs, fiscal guard, real directory and read-only previews (static)');

// Closure of residuals: READ_LINK is a consultation, not a dispatch;
// QA/unknown/in-flight delivery remain blocked and cannot be bypassed.
const reader=read('sif/src/Service/CurrentCoursePayerInvitationReader.php');
const invitation=read('sif/src/Service/CoursePayerInvitation.php');
const directory=read('intranet/app/IntranetPayerDirectory.php');
const worker=read('sif/bin/course-payer-v2.php');
assert(reader.includes("($job['mail_state']??null)==='NONE'"));
assert(reader.includes("$job['mail_json']===null"));
assert(reader.includes("($caps['qa']??null)!==false"));
assert(reader.includes('CoursePayerInvitation::consult($db,$web,$job,$profile,$providers)'));
assert(invitation.includes('self::readEligible($db,$web,$job,$profile,false,false,true)'));
assert(app.includes("($delivery['mail_state']??null)==='NONE'"));
assert(app.includes("($current['capabilities']['consult_rotated']??false)===true"));
assert(app.includes("if ($fiscal!==[])"));
assert(app.indexOf("if ($fiscal!==[])")<app.indexOf("$out['fiscal_fields_available']=trim"));
assert(fiscal.indexOf("['is_rectificative','is_rectified_original','is_historical']")<fiscal.indexOf('IntranetEnrollmentEconomicHistory::project($response,$id,$dni,true)'));
assert(directory.includes('ManualInvoiceEntitySnapshot::input'));
assert(directory.indexOf('INSERT INTO intra_manual_invoice_entity_fiscal')<directory.indexOf('INSERT INTO intra_payer_directory_receipt'));
assert(directory.includes('function confirmedReceipt'));
assert(svc.includes("UPDATE course_payer_v2 SET directory_state='DONE' WHERE request_key=? AND directory_state='REVIEW'"));
assert(svc.includes('retryBeforeEffect($db,$key,$column)'));
const recover=svc.slice(svc.indexOf('public static function reconcileDirectory'),svc.indexOf('private static function retryBeforeEffect'));
assert(!/\['(?:deliver|directory)'\]|::dispatch\(/.test(recover));
assert(worker.includes('--reconcile-directory'));
const payerDeployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
assert.equal(payerDeployment.sifFiles.filter(f=>f==='bin/course-payer-v2.php').length,1,
    'the DEV code release includes the private CLI worker exactly once');
console.log('PASS saved-only invitation, persisted fiscal data, exact directory recovery and fail-closed classification (static)');

// UC007 compatibility in the payer only; preserve UC042 fallback and
// independent fiscal permissions, and reject stale/invalid page responses.
const first={state:'VISIBLE_RELATIONS',source:'UC007',offset:0,items:Array(20).fill({}),has_more:true,next_offset:20};
assert(root.PrismaPayerV2.validFiscalPage(first,0));
assert(!root.PrismaPayerV2.validFiscalPage(first,20));
assert(!root.PrismaPayerV2.validFiscalPage({...first,next_offset:19},0));
assert(!root.PrismaPayerV2.validFiscalPage({...first,items:[]},0));
assert(!root.PrismaPayerV2.validFiscalPage({...first,source:'UC042'},0));
assert(root.PrismaPayerV2.validFiscalPage({...first,offset:20,items:[],has_more:false,next_offset:20},20));
assert(fiscal.includes('IntranetEnrollmentInvoiceQuery::read($user,$id,$dni,$offset)'));
assert(fiscal.includes("getenv('SIF_UC007_QUERY_ENABLED')") && fiscal.indexOf("getenv('SIF_UC007_QUERY_ENABLED')")<fiscal.indexOf("getenv('SIF_UC042_ECONOMIC_UI_ENABLED')"));
assert(fiscal.includes("'classification_known'=>false"));
assert(app.includes("if ($op==='fiscal_page')")&&app.indexOf("if ($op==='fiscal_page')")<app.indexOf("if ($op==='withdraw_preview')"));
assert(js.includes("reply.enrollment_id!==data.enrollment_id||reply.version!==data.version"));
console.log('PASS payer UC007 page scope, negative classification and fallback boundary (unit/static)');

// A read-only preview must neither replace nor disclose the session's active
// exact confirmation/withdrawal ticket. Only an eligible CONFIRM creates one.
const preview=app.slice(app.indexOf("if ($op!=='preview'"));
assert.equal((preview.match(/self::retireTicket\(\$_SESSION,\$id\)/g)||[]).length,1);
assert(preview.includes("if ($mode==='CONFIRM') self::retireTicket($_SESSION,$id);"));
assert(preview.indexOf("$mode=$in['preview_mode']")<preview.indexOf("self::retireTicket("));
assert(preview.indexOf("$ticket=null;")<preview.indexOf("if ($mode==='CONFIRM' && $missing"));
assert(preview.indexOf("if ($mode==='CONFIRM' && $missing")<preview.indexOf("random_bytes(16)"));
assert(preview.includes("'ticket'=>$ticket,")&&!preview.includes("'ticket'=>$_SESSION"));
assert(js.includes("renderImpact(review,p,res)") && js.includes("payer-v2-review"));
assert(!js.includes('impact.clone()'));
const scoped={...v,enrollment_id:8,idpag:123};
const profile=Object.fromEntries(['entity','responsible','company','nif','address','zip','city','province','country','name','surname','email'].map(k=>[k,'value']));
Object.assign(profile,{debt:false,release:false,invoice:true,rotate:true,sync:false,send:false});
const draft={...scoped,draft:profile,reason:'Motiu',blocked:false,missing:[],ticket:'c'.repeat(32)};
const valid=(reply,context,mode,requested)=>root.PrismaPayerV2.validPreview(reply,context,mode,{...requested,reason:'Motiu'});
assert(valid(draft,scoped,'CONFIRM',profile));
assert(valid({...draft,ticket:null},scoped,'PAY',profile));
assert(valid({...draft,ticket:null,mail:{subject:'Assumpte',text:'Missatge'}},scoped,'MAIL',profile));
assert(!valid(draft,scoped,'PAY',profile));
assert(!valid(draft,scoped,'MAIL',profile));
assert(!valid({...draft,ticket:null},scoped,'MAIL',profile));
assert(!valid({...draft,blocked:true},scoped,'CONFIRM',profile));
assert(!valid({...draft,missing:['debt']},scoped,'CONFIRM',profile));
assert(!valid({...draft,enrollment_id:9},scoped,'CONFIRM',profile));
assert(!valid({...draft,idpag:124},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,invoice:null}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,nif:undefined}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,send:true}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,debt:true}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,release:true}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,sync:true}},scoped,'CONFIRM',profile));
assert(valid({...draft,draft:{...profile,company:'Nom normalitzat'}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,entity:'un altre ID'}},scoped,'CONFIRM',profile));
assert(!valid({...draft,draft:{...profile,responsible:'un altre responsable'}},scoped,'CONFIRM',profile));
assert(!valid({...draft,reason:'Un altre motiu'},scoped,'CONFIRM',profile));
assert(!valid({...draft,debt_status:'REVIEW'},scoped,'CONFIRM',profile));
assert(!valid({...draft,fiscal_coverage:'PRIOR'},scoped,'CONFIRM',profile));
console.log('PASS isolated read-only preview tickets and exact server draft scope (unit/static)');

// HTML Pagador V2: distinct letter/PAY/review cards, real proposal only.
for(const label of ['payer-v2-identity','payer-v2-letter','payer-v2-pay','payer-v2-review',
    'payer-v2-footer','Previsualització del correu','Vista del pagador','Confirmació del canvi','Veure PAY',
    '← Tornar a Pagament','← Tornar al gestor','Torna a editar','Afegir l’entitat i el responsable al directori'])
    assert(js.includes(label),label);
assert(js.includes("nav.toggle(n!==3)"));
assert(js.includes("if(n===1) mailPreview(res,p,true)"));
assert(js.includes("if(n===2) payPreview(res,p)"));
assert(js.includes("if(send) mailPreview(res,p,false)"));
assert(js.includes("res.mail.text.split('[ENLLAC_PAY]')"));
assert(js.includes("button('Accedeix al pagament →',()=>draft(2,false),true)"));
assert(js.includes("No s’ha emès cap OTP ni s’ha iniciat cap cobrament"));
assert(!js.includes("123456")&&!js.includes("pgdemoPay")&&!js.includes("pgverify"));
assert(js.includes("if(res.blocked)")&&js.includes("Pagament en revisió"));
assert(js.includes("res.fiscal_coverage==='PRIOR'"));
console.log('PASS payer HTML V2 preview layout, navigation and no fictitious PAY (static)');

// Exercise the actual guard adapter with the host's .payer-v2 exclusion
// rule. No DOM/browser or backend is claimed by this isolated unit test.
let guardState={busy:false,ticket:null,uncertain:false},hasClass=false,otherEditor=false,closingHandler;
const guardNode={
    toggleClass:(name,active)=>{assert.equal(name,'payer-v2');hasClass=active;},
    hasClass:name=>name==='payer-v2'&&hasClass,
    on:(event,handler)=>{assert.equal(event,'payer:closing');closingHandler=handler;}
};
const guard=root.PrismaPayerV2.withdrawalGuard(guardNode,()=>guardState,()=>!hasClass&&!otherEditor);
function prevented(){let blocked=false;closingHandler({preventDefault:()=>{blocked=true;}});return blocked;}
assert(guard.permits()&&!prevented());
otherEditor=true;assert(!guard.permits());otherEditor=false;
for(const state of [
    {busy:true,ticket:null,uncertain:false},
    {busy:false,ticket:'receipt',uncertain:false},
    {busy:true,ticket:'receipt',uncertain:false},
    {busy:false,ticket:'receipt',uncertain:true},
    {busy:true,ticket:'receipt',uncertain:true}
]){
    guardState=state;guard.sync();
    assert(hasClass&&guard.locked()&&guard.permits()&&prevented());
}
guardState={busy:false,ticket:null,uncertain:false};guard.sync();
assert(!hasClass&&!guard.locked()&&guard.permits()&&!prevented());
const guardSource=js.slice(js.indexOf('function withdrawal(data)'),js.indexOf('function load(show)'));
assert(guardSource.includes("withdrawalGuard(guard,()=>({busy,ticket,uncertain}),()=>api.canOpen())"));
assert(guardSource.includes("box[0].isConnected && permits()"));
assert(guardSource.includes("ticket=null; uncertain=false; api.refresh(false,false);"));
assert(guardSource.includes("return locked;"));
console.log('PASS inline withdrawal navigation and recovery contract (unit/static)');

/* Scoped diagnostics must not replace the independently attributed money read. */
const {openFailure}=root.PrismaPayerV2;
assert.match(openFailure({status:401}),/sessió ha caducat/);
assert.match(openFailure({status:403}),/permís/);
assert.match(openFailure({status:409}),/atribu/);
assert.match(openFailure({status:503,responseJSON:{message:'Consulta d’alumne temporalment no disponible. Referència: a1234567890bcdef'}}),/Referència: a1234567890bcdef$/);
assert(!openFailure({status:503,responseJSON:{message:'Private SQL or DNI: 12345678X'}}).includes('12345678X'));
assert(!/v3-pending-(?:value|source)|\.v3-money[^\n]*\.text\(/.test(js),'payer must not overwrite independently attributed money');
assert(js.includes("line(summary,'Pendent de la matrícula segons WEB',eur(data.pending)"));
const entryScope=read('intranet/app/IntranetPayerEnrollmentScope.php');
const paymentReader=read('intranet/app/IntranetEnrollmentPaymentReader.php');
assert(entryScope.includes("AND i.`INSC CURS`='1'"),'existing active individual enrollment rule retained');
assert(app.includes('IntranetPayerEnrollmentScope::SQL_SUFFIX'),'entry and dispatcher share exact WEB scope');
assert(app.includes("IntranetEnrollmentPaymentReader::assertMetadataEditAccess($id,$user)"),'FULL-scope access still mandatory');
assert(app.includes("stage=ECONOMIC_EVIDENCE")&&app.includes("stage=CONTACT_TRANSPORT")&&app.includes("stage=CONTACT_RESPONSE")&&app.includes("stage=WEB_ELIGIBILITY"));
assert(app.includes("return $action==='READ'&&is_int($status)"),'writes and receipt recovery retain uncertain HTTP result semantics');
console.log('PASS payer diagnostics, safe references, independent money projection and unchanged eligibility (unit/static)');

/* AL-021: a failed/ambiguous optional tariff is not the payer entry's scope. */
assert(entryScope.includes("i.TIPUS_INSC='I'")&&entryScope.includes('BINARY i.DNI=BINARY ?'));
assert(entryScope.includes('NOT EXISTS(SELECT 1 FROM inscripcions x WHERE x.IDPAG=i.IDPAG AND x.ID<>i.ID) LIMIT 2'));
assert(!/JOIN preu|\.IMPORT|ID_PREU|\b(?:UPDATE|INSERT|DELETE)\b/i.test(entryScope));
assert(entryScope.includes("(string)$orders[0]===(string)$projectedOrder?'ELIGIBLE':'UNAVAILABLE'"));
assert(paymentReader.includes("$payerEntry=$onProjection===null && (!$informationModal || $complete) && self::canOpenPayerManagement($row,$user)"));
assert(paymentReader.includes("if ($payerEntry && $complete && getenv('INTRA_PAYER_V2_DEV')==='1' && getenv('SIF_ENV')==='development')"));
assert(paymentReader.includes("IntranetPayerEnrollmentScope::entry($web,$id,$dni,$row['IDPAG'])"));
const payerRender=paymentReader.slice(paymentReader.indexOf("if ($payerEntry && $complete && ($row['TIPUS_INSC'] ?? null) === 'I')"),paymentReader.indexOf('$termsEntry ='));
assert(payerRender.includes("$review===[]")&&payerRender.includes("$payerScope==='ELIGIBLE'")&&payerRender.includes("$payerEntry && $complete"));
assert(!payerRender.includes("$source['active']")&&!payerRender.includes('PREVIEW'));
assert(payerRender.includes('No s’ha pogut acreditar l’accés al gestor del pagador'));
assert(paymentReader.includes("$preview = $complete && is_array($source) && $source['active']"));
assert(app.indexOf("'action'=>'READ_RECEIPT'")<app.indexOf('IntranetPayerEnrollmentScope::SQL_SUFFIX'));
console.log('PASS payer entry independent of optional tariff, exact shared eligibility, gates, recovery and no projection bypass (static)');

// Superseded tickets retain only exact receipt recovery; absence is checked
// before WEB/economic reads or any possible new write.
const receiptBranch=app.slice(app.indexOf("if ($op==='confirm')"),app.indexOf("stage=WEB_SCOPE"));
assert(receiptBranch.includes("self::resolveTicket($_SESSION,$id,$actor,$dni,$in['ticket']??null)"));
assert(receiptBranch.indexOf("'action'=>'READ_RECEIPT'")<receiptBranch.indexOf("if (!$resolved['active'])"));
assert(receiptBranch.indexOf("if (!$resolved['active'])")<receiptBranch.indexOf("IntranetPayerEnrollmentScope::SQL_SUFFIX"));
assert(app.includes("array_slice($archive,-16,null,true)"));
assert(app.includes("($old['attempted']??true)===false"));
assert(app.indexOf("$_SESSION['payer_v2'][$id]['attempted']=true")<app.indexOf("return self::confirmedResult($saved,$send($saved['command']))"));
assert(app.includes("($archived['id']??null)!==$id"));
assert(app.includes("self::confirmationTicket($archived['saved']??null,$actor,$dni,$ticket)"));
assert(app.slice(app.indexOf("if ($op==='withdraw_preview')"),app.indexOf("if ($pending===0) throw",app.indexOf("if ($op==='withdraw_preview')"))).includes('self::retireTicket($_SESSION,$id)'));
const css=read('intranet/public/css/gestio-pagador-v2.css');
assert(js.includes("css.href='/css/gestio-pagador-v2.css?v=20261230-3'"));
assert(css.includes('background:#486aa9!important;color:#fff!important'));
assert(css.includes('background:#f0f8ff!important;color:#486aa9!important'));
assert(css.includes(':has(section.payer-v2) > .modal-header'));
for(const selector of css.replace(/\/\*[\s\S]*?\*\//g,'').matchAll(/([^{}]+)\{/g)){
    if(selector[1].trim().startsWith('@media')) continue;
    assert(selector[1].split(',\n').every(x=>x.includes('#prisma-modal-academic-enrollment')&&x.includes('payer-v2')));
}
const inserted=[];
const fakeDocument={getElementById:id=>inserted.find(el=>el.id===id),createElement:tag=>({tag}),head:{appendChild:el=>inserted.push(el)}};
const fakeWindow={document:fakeDocument};
new Function('window',js)(fakeWindow);
new Function('window',js)(fakeWindow);
assert.equal(inserted.length,1);
assert.deepEqual(inserted[0],{tag:'link',id:'prisma-payer-v2-style',rel:'stylesheet',href:'/css/gestio-pagador-v2.css?v=20261230-3'});
console.log('PASS superseded-ticket read-only recovery, strict monetary context and isolated corporate palette (unit/static)');

// Reopening an existing profile needs the real directory choices without
// replacing the enrollment snapshot or granting a directory-update revision.
const {directoryContactChoices,validDirectorySearch}=root.PrismaPayerV2;
const stored={entity:'3',name:'Joana',surname:'Pou',email:'j@example.org'};
const primary={entity:'3',responsible:'7',name:'Maria',surname:'Pou',email:'m@example.org',revision:'r'};
const secondary={name:'Núria',surname:'Serra',email:'n@example.org',primary:false};
const detail={profile:primary,contacts:[secondary,{...stored,primary:false},{...primary,primary:false},{primary:false,email:12}]};
assert.deepEqual(directoryContactChoices(stored,detail,'3'),[
    {name:'Maria',surname:'Pou',email:'m@example.org',responsible:'7',primary:true},
    {name:'Núria',surname:'Serra',email:'n@example.org',responsible:'',primary:false}
]);
assert.deepEqual(directoryContactChoices(primary,detail,'3'),[
    {name:'Núria',surname:'Serra',email:'n@example.org',responsible:'',primary:false},
    {name:'Joana',surname:'Pou',email:'j@example.org',responsible:'',primary:false}
]);
assert.equal(directoryContactChoices(stored,detail,'4'),null);
assert.equal(directoryContactChoices(stored,{...detail,contacts:null},'3'),null);
assert(validDirectorySearch([{entity:'3',company:'Centre',nif:'TEST'}]));
assert(validDirectorySearch([]));
assert(!validDirectorySearch(null));
assert(!validDirectorySearch([{entity:'0',company:'Centre',nif:'TEST'}]));
assert(!validDirectorySearch([{entity:'3',company:{},nif:'TEST'}]));
assert(!validDirectorySearch(Array(41).fill({entity:'3',company:'Centre',nif:'TEST'})));
const reopen=js.slice(js.indexOf('// The saved enrollment profile is not the current directory card.'));
assert(reopen.includes("request({op:'entity_detail',entity:initialEntity}"));
assert(reopen.includes('if(selected!==initial||entity!==initialEntity)return;'));
assert(!/populate\(|revision=|flags\.(?:sync|invoice)/.test(reopen),'no silent change of profile or scope on lookup');
console.log('PASS reopening payer directory: exact contact choices, malformed results, no implicit sync or fiscal replacement');

// An echoed version is not sufficient to authorize a different context.
const {validWithdrawalPreview,debtImpact}=root.PrismaPayerV2;
const ctx={...v,qa:true,contact_active:true,course_code:'TEST',fiscal_coverage:'NO_LINK_FOUND',
    withdrawal_available:true,events:{debt:{company:'Centre deutor',nif:'TEST-A',entity:'3'},debt_pending_cents:500,link:'ROTATE',link_authorization_uuid:'version-1'}};
const w={...ctx,ticket:'b'.repeat(32),reason:'Motiu'};
assert(validWithdrawalPreview(w,ctx,'Motiu'));
const fullDraft={...ctx,draft:profile,reason:'Motiu',blocked:false,missing:[],ticket:'c'.repeat(32)};
assert(valid(fullDraft,ctx,'CONFIRM',profile));
for(const change of [{enrollment_id:9},{idpag:124},{paid:900,price:1400},{payer:'Altre autoritzat'},{email:'alt@example.org'},
    {course:'Altre curs'},{course_code:'ALT'},{qa:false},{contact_active:false},{fiscal_coverage:'PRIOR'},
    {events:{...ctx.events,debt:{...ctx.events.debt,company:'Altre deutor'}}},
    {events:{...ctx.events,debt:{...ctx.events.debt,nif:'TEST-B'}}},
    {events:{...ctx.events,debt:{...ctx.events.debt,entity:'4'}}},
    {events:{...ctx.events,debt_pending_cents:600}},
    {events:{...ctx.events,link_authorization_uuid:'version-2'}},
    {events:{...ctx.events,link:'REVOKE'}}]) {
    assert(!validWithdrawalPreview({...w,...change},ctx,'Motiu'));
    assert(!valid({...fullDraft,...change},ctx,'CONFIRM',profile));
}
assert(!validWithdrawalPreview({...w,withdrawal_available:false},ctx,'Motiu'));
assert(!validWithdrawalPreview({...w,reason:'Altre motiu'},ctx,'Motiu'));
assert(!validWithdrawalPreview(w,ctx,''));
const money=n=>String(n)+' cents';
assert.equal(debtImpact({debt:false,release:false},ctx,money),'Es manté Centre deutor · NIF TEST-A · 500 cents pendents');
assert.equal(debtImpact({debt:true,company:'Nova entitat',nif:'TEST-B'},ctx,money),'Proposta: Nova entitat · NIF TEST-B · 500 cents pendents');
assert.equal(debtImpact({release:true},ctx,money),'Retirar l’assumpció de Centre deutor · NIF TEST-A · 500 cents pendents');
assert.equal(debtImpact({}, {...ctx,debt_status:'UNASSIGNED',events:{}},money),'Sense assumpció registrada · 500 cents pendents');
assert.equal(debtImpact({debt:true,company:'Nova entitat'},{...ctx,debt_status:'REVIEW'},money),'Assumpció anterior · Centre deutor · NIF TEST-A · 500 cents · Cal revisar el pendent');
assert.equal(debtImpact({}, {...ctx,debt_status:'SETTLED',pending:0},money),'Sense pendent · Assumpció anterior: Centre deutor · NIF TEST-A');
assert.equal(debtImpact({}, {...ctx,events:{}},money),'Responsable no acreditat · 500 cents pendents');
assert(js.includes("validWithdrawalPreview(reply,data,reason.val().trim())"));
assert(js.includes("line(target,'Responsable del pendent',debtImpact(p,scope,eur))"));
assert(css.includes('.payer-v2-impact > div')&&css.includes('.payer-v2-impact-note'));
console.log('PASS exact withdrawal and proposal context; distinguish debt owner, OTP and outstanding amount in V2 impact');

// Exercise the actual editor search callbacks with a deterministic clock and deferred responses.
{
    const handlers={}, timers=new Map(), pending=[], options=[];
    let next=0, term='', notice='', live=true;
    const clock={setTimeout(fn,ms){assert.equal(ms,300);timers.set(++next,fn);return next;},
        clearTimeout(id){timers.delete(id);}};
    const query={on(event,fn){handlers[event]=fn;},val(v){if(v===undefined)return term;term=v;}};
    const results={empty(){options.length=0;return this;},append(item){options.push(item);return this;}};
    const status={empty(){notice='';},text(v){notice=v;}};
    const api={post(data){assert.equal(data.op,'search');const req={data,
        done(fn){this.success=fn;return this;},fail(fn){this.error=fn;return this;}};
        pending.push(req);return req;}};
    const start=js.indexOf('let searchVersion='),end=js.indexOf("heading('Entitat pagadora'",start);
    assert(start>=0&&end>start);
    const setup=new Function('root','query','results','status','actionFeedback','api','Option','valid','validDirectorySearch',
        "let busy=false,uncertain=false,selectionPending=false,entity='9',selected={company:'Original'};"+
        js.slice(start,end)+';return {resetSearch,blocked:()=>selectionPending};');
    const ui=setup(clock,query,results,status,{empty(){}},api,function Option(label,value){this.label=label;this.value=value;},
        ()=>live,validDirectorySearch);
    const type=v=>{term=v;handlers.input();};
    const tick=()=>{const jobs=[...timers.values()];timers.clear();jobs.forEach(fn=>fn());};
    type('A');tick();assert(ui.blocked());assert.equal(pending.length,0);
    type('AB');type('ABC');tick();assert.equal(pending.length,1);assert.equal(pending[0].data.query,'ABC');
    type('DEF');handlers.keydown({key:'Enter',preventDefault(){}});tick();assert.equal(pending.length,2);
    const row={company:'Centre',entity:'3',nif:'TEST'};
    pending[1].success({ok:true,entities:[row,row]});
    pending[0].success({ok:true,entities:[]});
    assert.deepEqual(options.map(x=>x.value),['','3']);assert(ui.blocked());
    type('ZZ');assert.equal(options.length,1);tick();pending[2].success({ok:true,entities:[]});
    assert.match(notice,/Cap coincidència/);type('');assert(!ui.blocked());assert.equal(options[0].label,'Original');
    type('old');tick();ui.resetSearch();pending[3].error();assert.equal(notice,'');assert(!ui.blocked());
    type('new');tick();pending[4].error();assert(ui.blocked());assert.match(notice,/directori/);
    type('gone');live=false;tick();assert.equal(pending.length,5);
    console.log('PASS payer live directory search, debounce, stale responses, clear, failures and closing');
}

const fillEntity=js.slice(js.indexOf('function populate(p,additional)'),js.indexOf('let initial=context.profile'));
assert(fillEntity.includes("flags.debt.prop('checked',false)"));
assert(fillEntity.includes("if(flags.release) flags.release.prop('checked',false)"));
assert(!js.slice(js.indexOf('function resetSearch()'),js.indexOf('function search(delayed)')).includes('populate('));
assert(css.includes('.v12-payer-form:not(.v3-off)'));
assert(css.includes('grid-template-columns:minmax(0,1.9fr) minmax(0,1fr);gap:22px'));
assert(css.includes('@media (max-width:740px)')&&css.includes('grid-template-columns:minmax(0,1fr);gap:0'));
console.log('PASS payer V2 layout boundaries and explicit debt choice after entity selection');

assert(css.includes('grid-template-columns:repeat(6,minmax(0,1fr));gap:10px 12px'));
assert(css.includes('.payer-v2-fields > .col-sm-8')&&css.includes('grid-column:span 4'));
assert(css.includes('.payer-v2-fields > .col-sm-4')&&css.includes('grid-column:span 2'));
assert(css.includes('.payer-v2-fields > label')&&css.includes('grid-column:span 6'));
assert(js.includes("const actionFeedback=$(")&&js.includes("actionFeedback[0].scrollIntoView({block:'nearest'})"));
console.log('PASS dedicated V2 field grid and action feedback');

// AL-021: optional directory/template/fiscal loading cannot block the core
// authenticated payer read. Diagnostics preserve the original HTTP failure.
const coreRequirements=app.slice(0,app.indexOf('final class IntranetPayerV2'));
for (const dependency of ['PayerV2Template.php','IntranetPayerDirectory.php','IntranetPayerFiscalContext.php'])
    assert(!coreRequirements.includes(dependency));
const optionalFiscal=app.slice(app.indexOf('private static function fiscalDocuments'),app.indexOf('private static function reportOpenStage'));
assert(optionalFiscal.indexOf('try {')<optionalFiscal.indexOf("require_once __DIR__.'/IntranetPayerFiscalContext.php'"));
assert(optionalFiscal.includes("'state'=>'UNAVAILABLE','items'=>[],'invoice_entry'=>false"));
assert(app.includes("if ($op==='open') return $summary+['fiscal_documents'=>self::fiscalDocuments($user,$id,$dni)]"));
assert(app.includes("if ($data['send']||$mode==='MAIL') require_once __DIR__.'/PayerV2Template.php'"));
assert(app.includes('$stmt->store_result()') && app.includes('$stmt->num_rows') && app.includes('$stmt->errno!==0'));
const dispatcher=app.slice(app.indexOf('public static function dispatch'),app.indexOf('private static function dispatchAuthorized'));
assert(dispatcher.indexOf('assertSameOrigin()')<dispatcher.indexOf('self::dispatchAuthorized'));
assert(dispatcher.indexOf('signedRolesFor($user)')<dispatcher.indexOf('self::dispatchAuthorized'));
assert(dispatcher.includes("if ($op==='open') self::reportOpenStage($stage,$e);\n            throw $e;"));
const stageResponse=(stage,status=503)=>({status,getResponseHeader:key=>key==='X-Intra-Payer-Stage'?stage:null,
    responseJSON:{message:'Consulta d’alumne temporalment no disponible. Referència: a1234567890bcdef'}});
for (const [stage,message] of [
    ['WEB_SCOPE',/matrícula a WEB/],['WEB_AMOUNTS',/imports a WEB/],
    ['ECONOMIC_EVIDENCE',/atribució econòmica a SIF/],['CONTACT_TRANSPORT',/connectar amb el servei/],
    ['CONTACT_RESPONSE',/no ha pogut completar/],['CONTACT_CONTEXT',/resposta del gestor/]
]) {
    const actual=openFailure(stageResponse(stage));
    assert.match(actual,message);
    assert.match(actual,/Referència: a1234567890bcdef$/);
    assert(app.includes("'"+stage+"'"));
}
assert.match(openFailure(stageResponse('CONTACT_TRANSPORT',403)),/permís/);
assert.match(openFailure(stageResponse('Private SQL / DNI 12345678X')),/^No s’ha pogut consultar el pagador/);
assert(!openFailure(stageResponse('Private SQL / DNI 12345678X')).includes('12345678X'));
console.log('PASS isolated core read dependencies, buffered WEB reads and allowlisted open-stage diagnostics (unit/static)');

// AL-021: both contact screens must use the existing signed, PAYER-only
// DEV owner rather than depend on unrelated invoice and payment writers.
const payerScopeStart=transport.indexOf("if ($scope==='PAYER') {");
const payerScopeEnd=transport.indexOf("return;",payerScopeStart);
assert(payerScopeStart>=0&&payerScopeStart<transport.indexOf('$canonicalQuery='));
const payerConfig=transport.slice(payerScopeStart,payerScopeEnd);
assert(payerConfig.includes("getenv('SIF_ENV')!=='development'"));
assert(payerConfig.includes("getenv('SIF_INTERNAL_API_KEY_ID')")&&payerConfig.includes("getenv('SIF_INTERNAL_API_SECRET')"));
assert(payerConfig.includes("$this->signedPath='/api/payment-access/contact.php'"));
assert(payerConfig.includes("$this->url='https://pay-dev.prisma.cat'.$this->signedPath"));
assert(!/canonicalQuery|SIF_INTERNAL_(?:API_URL|QUERY_API_URL|API_SIGNED_PATH)|SIF_PAYMENT_API_URL/.test(payerConfig));
const contactGuardStart=transport.indexOf("if ($this->devScope==='PAYER') {");
const contactGuard=transport.slice(contactGuardStart,transport.indexOf('return;',contactGuardStart));
assert(contactGuard.includes("$path!=='/api/payment-access/contact.php'"));
assert(contactGuard.includes("$url!=='https://pay-dev.prisma.cat'.$path"));
assert(contactGuard.includes("['READ','SET','REVOKE','READ_RECEIPT','WITHDRAW_ACCESS']"));
assert(transport.includes("($payload['action']??null)!=='READ_LINK'"));
const otpPage=read('intranet/app/pages/alumnes-autoritzar-pagador.php');
assert(otpPage.includes("SifInternalApiClient::forStudentConsultation('PAYER')->managePaymentAccessContact("));
assert(!otpPage.includes('new SifInternalApiClient()'));
assert(otpPage.indexOf('IntranetMutationCsrf::assertValid')<otpPage.indexOf('managePaymentAccessContact('));
assert(otpPage.indexOf('IntranetPaymentLinkAuthorization::signedRolesFor($user)')<otpPage.indexOf('managePaymentAccessContact('));
assert(app.includes("SifInternalApiClient::forStudentConsultation('PAYER')"));
console.log('PASS dedicated PAYER owner configuration, exact action allowlist and legacy OTP transport isolation (static)');
