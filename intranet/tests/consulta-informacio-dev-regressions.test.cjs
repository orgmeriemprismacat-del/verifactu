const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=p=>fs.readFileSync(path.join(__dirname,'..',p),'utf8');
test('absent notes column is not selected or accepted by the audited ordinary editor',()=>{
 const edit=read('app/IntranetConsultaInformacioEdit.php');
 assert.match(edit,/self::hasHumanNotes\(\$db->connexio\)/);
 assert.ok(edit.includes("'NULL AS OBSERVACIONS_HUMANES'"));
 assert.ok(edit.includes("if ($col==='OBSERVACIONS_HUMANES' && !$humanNotesAvailable) continue"));
 assert.ok(edit.includes('if (!$humanNotesAvailable) throw new RuntimeException'));
 assert.ok(edit.includes('$context=[$actor,$dni,$row,$postal,$personal,$humanNotesAvailable,$certificateMailAvailable]'));
 assert.match(edit,/array_unshift\(\$context,getenv\('SIF_ENV'\)\)/);
 assert.match(edit,/json_encode\(\$context,JSON_THROW_ON_ERROR\)/);
 assert.ok(edit.includes("if ($humanNotesAvailable) $data['fields'][]"));
 assert.ok(edit.includes('self::secret()') && edit.includes('journal->insert'));
});
test('Moodle and follow-up diagnostics identify fixed stage without exposing arbitrary messages',()=>{
 const reader=read('app/IntranetEnrollmentAcademicReader.php');
 const fields=read('app/IntranetConsultaInformacioFields.php');
 assert.ok(reader.includes("stage='.$stage.' reference='.$reference"));
 assert.ok(reader.includes("No s’ha pogut connectar al campus."));
 assert.ok(reader.includes('INTRA_CONSULTA_INFO_FOLLOWUP_GESTIO_UNAVAILABLE'));
 assert.ok(fields.includes('SELECT s.seguiment FROM suspesos s'));
 assert.ok(!fields.includes('ORDER BY s.ids'));
 assert.ok(reader.includes('Mostra el registre tècnic original'));
});
test('only modal opts into partially available payment reads; authorization failure still throws',()=>{
 const payment=read('app/IntranetEnrollmentPaymentReader.php');
 const controller=read('app/ajax/alumnes/consulta.php');
 assert.equal((controller.match(/informationModal:true/g)||[]).length,1);
 assert.ok(controller.includes("static function (int $enrollment, string $document, callable $projection)"));
 assert.ok(payment.includes("bool $allowPartial = false"));
 assert.ok(payment.includes("if (!$allowPartial || !in_array($error->getCode(),[502,503,504],true)) throw $error"));
 assert.ok(payment.includes('count($unavailable)!==4') && payment.includes('$authorizePartial();'));
 assert.ok(payment.includes('IntranetEnrollmentEconomicHistory::read($user,$id,$dni)'));
 assert.ok(payment.includes('self::modalFailureStatus') && payment.includes('return 403;'));
 assert.ok(payment.includes('$onProjection !== null && $complete'));
 assert.ok(payment.includes('data-info-payment-unavailable="1"'));
 assert.ok(payment.includes("if ($complete) $html.=$history"));
});
test('failed modal read releases navigation, keeps the reference and permits a fresh edit',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const start=source.indexOf('function editorReadFailed(');
 assert.ok(start>0);
 const handler=source.slice(start,source.indexOf("personalReadRequest = read('personal_fields'",start)).trim();
 const events=[];
 const alert={text(m){events.push(m);return this},insertAfter(){return this},trigger(v){events.push(v)}};
 const run=(message,current=true,scope='enrollment',status='error',editPresent=true)=>{
   events.length=0;
   const fail=require('node:vm').runInNewContext('('+handler+')',{
     context:{},scope,personalContextCurrent:()=>current,errorMessage:()=>message,
     clearPersonalEditor:()=>events.push('clear'),section:{find:()=>({length:editPresent?1:0}),prepend(value){assert.equal(value,alert)}},$:()=>alert,
     personalStatus:()=>events.push('other')
   });
   fail({status:status==='timeout'?0:503},status);
   return events.slice();
 };
 assert.deepEqual(run('AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT Ref. ABC'),['clear','AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT Ref. ABC','focus']);
 assert.deepEqual(run('Ref. ABC'),['clear','Ref. ABC Pots tornar-ho a provar amb «Editar».','focus']);
 assert.deepEqual(run('',true,'enrollment','timeout'),['clear','S’ha esgotat el temps d’espera. Torna a prémer «Editar».','focus']);
 assert.deepEqual(run('late',false),[]);
 assert.deepEqual(run('abort',true,'enrollment','abort'),[]);
 assert.deepEqual(run('payment',true,'payment'),['clear','payment Pots tornar-ho a provar amb «Editar».','focus']);
 assert.deepEqual(run('',true,'payment','timeout'),['clear','S’ha esgotat el temps d’espera. Torna a prémer «Editar».','focus']);
 assert.deepEqual(run('late payment',false,'payment'),[]);
 assert.deepEqual(run('abort payment',true,'payment','abort'),[]);
 assert.deepEqual(run('general',true,'general'),['clear','general Pots tornar-ho a provar amb «Editar».','focus']);
 assert.deepEqual(run('Ref. ABC',true,'payment','error',false),['clear','Ref. ABC Pots tornar-ho a provar amb «Editar».','focus']);
 assert.ok(source.includes("enrollment.add(payment).children('.info-edit-failure').remove()"));
 assert.ok(source.includes("section.find('.info-edit-failure').remove()"));
 assert.ok(!handler.includes('write('));
});

test('modal-only corrective palette, exact follow-up source and audited schema compatibility',()=>{
 const css=read('public/css/alumnes-mostrar-alumne.css').split('/* Consulta informació only: approved mock-up palette').pop().split('/* Only the Consulta informació modal:')[0];
 assert.ok(css.includes('background:#486aa9!important') && css.includes('background:#f0f8ff!important;color:#486aa9!important') && css.includes('#e3effa!important'));
 for (const selector of css.matchAll(/^body[^{}]+\{/gm)) assert.ok(selector[0].includes('#prisma-modal-academic-enrollment .modal-content:has(.info-enrollment-tabs:not(.v3-off))'));
 const edit=read('app/IntranetConsultaInformacioEdit.php');
 assert.ok(edit.includes('NULL AS correu_curs_superat') && edit.includes("if ($col==='correu_curs_superat' && !$certificateMailAvailable) continue"));
 assert.ok(edit.includes('INTRA_CONSULTA_INFO_EDIT_CONNECT') && edit.includes('AUDIT_JOURNAL'));
 const reader=read('app/IntranetEnrollmentAcademicReader.php');
 assert.ok(reader.includes('!==1146') && reader.includes('canUseSelectedEditionFollowup') && reader.includes('FOLLOWUP_SELECTED_EDITION_SQL'));
 const preflight=read('bin/consulta-informacio-dev-preflight.php');
 assert.ok(preflight.includes('studentRead:true') && preflight.includes('GESTIO_FOLLOWUP'));
});

test('followup owner failure is isolated, and modal display does not turn a payment outage into absence',()=>{
 const reader=read('app/IntranetEnrollmentAcademicReader.php');
 const followup=reader.slice(reader.indexOf('if ($identityVerified) {'),reader.indexOf('$fresh ='));
 assert.match(followup,/\$gestio=null;\s*try \{\s*\$gestio=new ConnexioGestio\(\);/);
 assert.match(followup,/if \(\$gestio instanceof ConnexioGestio && \$gestio->connexio instanceof mysqli\)/);
 assert.ok(followup.includes('INTRA_CONSULTA_INFO_FOLLOWUP_GESTIO_CLOSE'));
 const fields=read('app/IntranetConsultaInformacioFields.php');
 assert.ok(fields.includes("!array_key_exists('seguiment',$row)"));
 assert.ok(fields.includes('public static function compactDateLabel'));
 assert.ok(reader.includes("[0]'=>'No generat'") && reader.includes("[1]'=>'Generat (registre WEB)'"));
 const payment=read('app/IntranetEnrollmentPaymentReader.php');
 assert.ok(payment.includes('$informationModal && $onProjection===null)'));
 assert.ok(payment.includes('IntranetConsultaInformacioFields::compactDateLabel($row[$field])'));
 assert.ok(payment.includes('Evidència incompleta; no es pot concloure que no hi hagi cobraments'));
});

test('native CUR010 cancellation marker is separated in the read-only information projection',()=>{
 const fields=read('app/IntranetConsultaInformacioFields.php');
 const reader=read('app/IntranetEnrollmentAcademicReader.php');
 assert.ok(fields.includes('public static function nativeCancellationObservation'));
 assert.ok(fields.includes("$state!=='X'") && fields.includes("$perenne!=='X'") && fields.includes("$reason!=='CURS ANUL·LAT'"));
 assert.ok(fields.includes('SIF_CUR010_NATIVE:[a-f0-9]{64}'));
 assert.ok(reader.includes("if ($native!==null && $technicalNotices)"));
 assert.ok(reader.includes("Mostra el marcador tècnic de la baixa"));
 const edit=read('app/IntranetConsultaInformacioEdit.php');
 assert.ok(edit.includes("if (array_key_exists('observacions',$base)) throw"));
});
test('private preflight identifies only missing fixed INTRA settings and outdated FTP journal',()=>{
 const preflight=read('bin/consulta-informacio-dev-preflight.php');
 assert.ok(preflight.includes("PHP_SAPI!=='cli'"));
 assert.ok(preflight.includes("$error->stage==='CONFIG_MISSING'"));
 assert.ok(preflight.includes("foreach ($error->missingSettings??[] as $key)"));
 assert.ok(preflight.includes("missing_setting='.$key"));
 assert.ok(preflight.includes('OLD_JOURNAL_DEPLOYMENT'));
 assert.ok(!preflight.includes("getenv('INTRA_STUDENT_AUDIT_DB_PASSWORD')"));
 assert.ok(!preflight.includes("echo $auditPassword") && !preflight.includes("echo $auditUser"));
});

test('journal reuses the established INTRA profile but opens an independently durable journal-only connection',()=>{
 const journal=read('app/IntranetStudentAuditJournal.php');
 assert.match(journal,/public const PROFILE='SIF_LEGACY_INTRANET_DB'/);
 assert.match(journal,/configurationPrefix\(\): string \{return IntranetStudentAuditConfiguration::PROFILE;\}/);
 assert.doesNotMatch(journal,/INTRA_STUDENT_AUDIT_DB|duplicateProfiles|CONFIG_NOT_INDEPENDENT/);
 assert.match(journal,/developmentDatabase\(\): string \{return 'intra_dev';\}/);
 const open=journal.slice(journal.indexOf('public static function open()'),journal.indexOf('protected function initializeReadConnection'));
 assert.match(open,/IntranetStudentAuditConfiguration::missingProfileKeys\('getenv'\)/);
 assert.match(open,/if \(!IntranetStudentAdminEnvironment::journalAllowed\(\)\)/);
 assert.match(open,/throw new IntranetStudentAuditJournalUnavailable\('CONFIG_MISSING',null,\$missing\)/);
 assert.match(open,/\$db=new self\(\);[\s\S]*?\$db->connectarBD\(\)/);
 assert.match(journal,/\$conn->autocommit\(true\)/);
 assert.match(journal,/SET SESSION TRANSACTION READ WRITE/);
 assert.match(journal,/SELECT DATABASE\(\),@@SESSION.autocommit/);
 assert.match(journal,/TABLE_NAME='intra_student_edit_audit'/);
 assert.match(journal,/\['SCHEMA_INSERT'=>self::INSERT_SQL,'SCHEMA_UPDATE'=>self::FINISH_SQL\]/);
 assert.match(journal,/SELECT GET_LOCK\(\?,3\)/);
 assert.match(journal,/outcome='UNKNOWN'/);
 const runtime=read('app/IntranetRuntimeEnvironment.php');
 assert.doesNotMatch(runtime,/INTRA_STUDENT_AUDIT_DB_/);
 assert.ok(runtime.includes("'SIF_LEGACY_INTRANET_DB'"));
});

test('only the existing Meriem DEV technical policy can disclose the fixed setting names',()=>{
 const api=read('app/ajax/alumnes/consulta.php');
 const diagnostic=api.slice(api.indexOf("if ($status===503 && in_array($action??null,['personal_fields','personal_save'],true)"),api.indexOf("if (in_array($action??null,['enrollment_invoice_query'"));
 assert.match(diagnostic,/isset\(\$actor\) && IntranetStudentConsultationAccess::technicalNotices\(\$actor\)/);
 assert.match(diagnostic,/\$error->getPrevious\(\) instanceof IntranetStudentAuditJournalUnavailable/);
 assert.match(diagnostic,/\$error instanceof IntranetStudentAuditJournalUnavailable\?\$error:null/);
 assert.match(diagnostic,/\$journalError->stage==='CONFIG_MISSING'/);
 assert.match(diagnostic,/\$missing=\$journalError->missingSettings\?\?\[\]/);
 assert.match(diagnostic,/implode\(', ',\$missing\)/);
 assert.doesNotMatch(diagnostic,/getenv\(|getTrace\(|getMessage\(|credencials independents/);
 const access=read('app/IntranetStudentConsultationAccess.php');
 assert.match(access,/function technicalNotices\(string \$actor\).*?[\s\S]*?development' && hash_equals\('meriem_developer',\$actor\)/);
});

test('general and payment editors check the same existing audit gates before displaying writable fields',()=>{
 const api=read('app/ajax/alumnes/consulta.php');
 const fields=api.slice(api.indexOf("if ($action === 'personal_fields')"),api.indexOf("if ($action === 'enrollment_kind')"));
 assert.match(fields,/\$generalAudit=\$input\['scope'\]==='general' && getenv\('INTRA_CONSULTA_INFO_EDIT_DEV'\)==='1'/);
 assert.match(fields,/\$paymentAudit=\$input\['scope'\]==='payment' && \(getenv\('INTRA_PAYMENT_AUDIT_DEV'\)==='1'\s*\|\| getenv\('INTRA_COURSE_TERMS_DEV'\)==='1'\)/);
 assert.ok(fields.indexOf('assertMetadataEditAccess')<fields.indexOf('IntranetStudentAuditJournal::open()'));
 assert.ok(fields.indexOf('IntranetStudentAuditJournal::open()')<fields.indexOf('$renderJson($snapshot)'));
 assert.match(fields,/INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET/);
 assert.match(fields,/IntranetPaymentNoteAudit::assertConfigured\(\)/);
 assert.match(api,/PAYMENT_AUDIT_SECRET/);
 assert.doesNotMatch(fields,/->insert\(|->finish\(|putenv\(/);
 const cli=read('bin/consulta-informacio-dev-preflight.php');
 assert.match(cli,/if \(\$personalAudit \|\| \$paymentAudit\) \{/);
 assert.match(cli,/PAYMENT_AUDIT_REQUIREMENTS/);
 assert.match(cli,/IntranetPaymentNoteAudit::assertConfigured\(\)/);
});
test('private preflight verifies both active PDF/query read gates without altering their flags',()=>{
 const source=read('bin/consulta-informacio-dev-preflight.php');
 assert.match(source,/'SIF_INVOICE_QUERY_GATE'=>'SIF_UC007_QUERY_ENABLED','SIF_INVOICE_DOCUMENT_GATE'=>'SIF_UC080_DOCUMENT_ENABLED'/);
 assert.match(source,/if \(getenv\(\$flag\)!=='1'\)/);
 assert.match(source,/Uc001ReadChannelGate::assertReady\(\$flag\)/);
 assert.match(source,/\$error instanceof Uc001ReadGateFailure/);
 assert.doesNotMatch(source,/putenv\(/);
});

test('historical document reads follow the WEB group to the GESTIO owner and revalidate it',()=>{
 const history=read('app/IntranetLegacyEnrollmentInvoices.php');
 const economic=read('app/IntranetEnrollmentEconomicHistory.php');
 const preflight=read('bin/consulta-informacio-dev-preflight.php');
 assert.match(history,/FROM inscripcions i WHERE i\.ID=\? AND BINARY i\.DNI=BINARY \? LIMIT 2/);
 assert.match(history,/\$gestio=new ConnexioGestio\(\);\$gestio->connectarBD\(\)/);
 assert.match(history,/FROM factures f WHERE f\.factura_relacionada=\?/);
 assert.match(history,/\$gestio->connexio,\$sql\.' AND f\.id=\? LIMIT 2','ii',\[\$group,\$documentId\]/);
 assert.match(history,/if \(\$readWeb\(\)!==\$group\) throw new RuntimeException/);
 assert.match(history,/return \['LEGACY_GROUP'=>\(string\)\$group\]\+\$rows\[0\]/);
 assert.match(history,/LegacyInvoiceReadAuthorization::assertCanView/);
 assert.doesNotMatch(history,/LEFT JOIN factures/);
 assert.doesNotMatch(economic,/LEFT JOIN factures/);
 assert.match(economic,/IntranetLegacyEnrollmentInvoices::readGroupRows\(\$id,\$dni\)/);
 assert.match(preflight,/WEB_LEGACY_INVOICE_GROUP/);
 assert.match(preflight,/GESTIO_LEGACY_INVOICE_SCHEMA/);
});

test('personal snapshot reads preserve the 25 second limit for the modal and shared request',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const fn=source.slice(source.indexOf('function read(action,'),source.indexOf('function readList('));
 const request=require('node:vm').runInNewContext('('+fn+')',{api:'',csrf:'', $:{ajax:opts=>opts}});
 for(const scope of ['general','payment','enrollment']){
   const opts=request('personal_fields',{scope});
   assert.equal(opts.timeout,25000);
   assert.equal(opts.method,'POST');
 }
 assert.equal(request('enrollment_academic',{}).timeout,25000);
 assert.equal(request('personal_fields',{scope:'enrollment'},true).timeout,18000);
});

test('invalid modal snapshots exit before any control is created',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const start=source.indexOf('.done(function (response)',source.indexOf("personalReadRequest = read('personal_fields'"));
 const end=source.indexOf('var unavailable = 0;',start);
 assert.ok(start>0 && end>start);
 for (const scope of ['enrollment','payment']) {
   let invalid=0;
   const validate=require('node:vm').runInNewContext('('+source.slice(start+6,end)+'return true;})',{
      scope,id:'17',context:{},personalContextCurrent:()=>true,
      editorReadFailed:(_,status)=>{assert.equal(status,'invalid');invalid++;}
   });
   const row={ok:true,scope,id:'17',fields:[{key:scope==='enrollment'?'obs_cert':'pag_observacions'}]};
   const malformed=[null,{...row,id:'18'},{...row,fields:[null]},{...row,fields:[{key:'.x'}]},
       {...row,fields:[row.fields[0],row.fields[0]]},{...row,ok:'true'}];
   if (scope==='enrollment') malformed.push({...row,edit_token:'broken'});
   for(const candidate of malformed) assert.equal(validate(candidate),undefined);
   assert.equal(invalid,malformed.length);
   assert.equal(validate(row),true);
   if(scope==='enrollment') assert.equal(validate({...row,edit_token:'a'.repeat(64)}),true);
 }
});

test('Moodle retries retain disabled slots, never an old link, and distinguish a 409',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const start=source.indexOf('if (campus.length===1) {',source.indexOf('var campus=$body.find'));
 const end=source.indexOf('var paymentContext =',start);
 assert.ok(start>0 && end>start);
 const fragment=source.slice(start,end);
 let current=true, requests=[], nodes=[], busy=false, reloads=0;
 const disabled={kind:'disabled',length:1,children(){return {length:4}},find(){return {length:0}},clone(){return {...this}}};
 const campus={length:1,children(){return disabled},empty(){nodes=[];return this},
   append(...items){nodes.push(...items);return this},attr(key,value){if(key==='aria-busy')busy=value==='true';return key==='data-campus-fingerprint'?'fingerprint':this;},
   removeAttr(){busy=false;return this},html(html){nodes=[{kind:'html',html}];return this},
   find(){return {length:nodes.some(n=>n.html?.includes('data-campus-retry'))?1:0,remove(){}}}};
 const $=markup=>({kind:markup?.includes('v12-retry-campus')?'retry':'message',text(message){this.message=message;return this},
   one(_,fn){this.click=fn;return this},appendTo(){nodes.push(this);return this}});
 function readRequest(action,data,background){
   assert.equal(action,'enrollment_campus');assert.equal(data.fingerprint,'fingerprint');assert.equal(background,true);
   const request={done(fn){this.success=fn;return this},fail(fn){this.failure=fn;return this},always(fn){this.finish=fn;return this},
     resolve(html){this.success(html);this.finish()},reject(status,reason='error'){this.failure({status},reason);this.finish()}};
   requests.push(request);return request;
 }
 const vm=require('node:vm');
 const {slot,fixture,documentFor}=require('./fixtures/consulta-informacio-campus.cjs');
 const valid=fixture([0,1,2,3].map(i=>slot(i)),{retry:true});
 const incomplete=fixture([slot(0,true)]);
 vm.runInNewContext(fragment,{document:documentFor(valid,incomplete),campus,$,current:()=>current,read:readRequest,id:'17',dni:'TEST',campusRequest:null,
   offerReload(region,tab,label){assert.equal(region,campus);assert.equal(label,'Actualitza la matrícula');reloads++;}});
 assert.equal(busy,true);assert.equal(nodes[0].kind,'disabled');
 requests[0].resolve(valid.html);
 assert.equal(busy,false);assert.equal(nodes[0].kind,'html');
 nodes.find(n=>n.kind==='retry').click();
 assert.equal(nodes[0].kind,'disabled');assert.ok(!nodes.some(n=>n.kind==='html'));
 requests[1].reject(503);
 assert.equal(nodes[0].kind,'disabled');assert.equal(busy,false);
 nodes.find(n=>n.kind==='retry').click();
 requests[2].resolve(incomplete.html);
 assert.equal(nodes[0].kind,'disabled');assert.ok(!nodes.some(n=>n.kind==='html'));
 nodes.find(n=>n.kind==='retry').click();
 requests[3].resolve('<html>Login</html>');
 assert.equal(nodes[0].kind,'disabled');
 nodes.find(n=>n.kind==='retry').click();
 requests[4].reject(409);
 assert.equal(nodes[0].kind,'disabled');assert.equal(reloads,1);
 assert.ok(!nodes.some(n=>n.kind==='html'||n.kind==='retry'));
 current=false;
});

test('missing or malformed information panels fail before the V3 controls are mounted',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const start=source.indexOf('function academicTabs(');
 const end=source.indexOf('        // Keep the original field nodes',start);
 const fn=require('node:vm').runInNewContext('('+source.slice(start,end)+'return true;})');
 function groups(count1,count2,countOther=0){
   return {length:count1+count2+countOther,filter(s){return {length:s.includes(',')?count1+count2:s.includes('"1"')?count1:count2}}};
 }
 function run(course,payment,nativeGroups,legacyBoundary=0,split=0){
   const fields={filter(){return {length:legacyBoundary,0:{}}},index(){return split}};
   const enrollment={length:1,find(selector){return selector==='.field-wrap'?fields:nativeGroups}};
   return fn({find(selector){return selector==='#prisma-academic-course'?{length:course}:selector==='#prisma-academic-enrollment'?enrollment:{length:payment}}});
 }
 assert.equal(run(1,1,groups(4,4)),true);
 assert.equal(run(1,1,groups(0,0),1,2),true);
 for (const args of [[0,1,groups(4,4)],[1,2,groups(4,4)],[1,1,groups(4,0)],[1,1,groups(4,4,1)],[1,1,groups(0,0),1,0]])
   assert.equal(run(...args),false);
 assert.match(source,/if \(!academicTabs\(\$body, initial\)\) \{\s*showReadFailure\([^;]+;\s*return;/);
});

test('Gestió de diners keeps the corporate primary action and synchronized asset revisions',()=>{
 const css=read('public/css/alumnes-mostrar-alumne.css');
 const wallet=css.slice(css.indexOf('/* Gestió de diners is the primary action'),css.indexOf('/* Only the Consulta informació modal:'));
 assert.match(wallet,/\.modal-content:has\(\.info-enrollment-tabs:not\(\.v3-off\)\) \.info-payment > \.v3-wallet \{\s*background:#486aa9!important;color:white!important/);
 const page=read('app/pages/alumnes-mostrar-alumne.php');
 assert.equal((page.match(/-info-payment-recovery-20261230-modal-save-review-20261230(?=[-" ])/g)||[]).length,2);
});

test('writer protection denial is operational, not a row conflict or unapplied audit intent',()=>{
 const api=read('app/ajax/alumnes/consulta.php'), modal=read('app/IntranetConsultaInformacioEdit.php');
 const editor=read('app/IntranetStudentPersonalEditor.php'), general=read('app/IntranetStudentEditAudit.php'), payment=read('app/IntranetPaymentNoteAudit.php');
 const writer=read('app/IntranetConsultaInformacioEdit.php').split('final class IntranetStudentAdminWebWriter')[1];
 assert.match(modal,/self::legacyWriterDenied\(\$error\)\) return new self\('WRITER_SCOPE',\$error\)/);
 assert.match(api,/IntranetConsultaInfoEditUnavailable::wrap\('WRITER_CONFIG',\$error\)/);
 for (const [source,scope] of [[general,'general'],[payment,'payment']]) {
   assert.ok(source.includes("IntranetStudentAdminWebWriter::applyPersonal('"+scope+"'"));
   assert.match(source,/\$outcome=\$affected===1\?'APPLIED':'CONFLICT'/);
   assert.ok(source.indexOf('->lock($id)')<source.indexOf('IntranetStudentAdminWebWriter::applyPersonal('));
 }
 assert.doesNotMatch(writer,/putenv\(|TransitionalLegacyWriterGuard::requested\(|public (?:static )?function (?:prepare|execute|open|apply)\(/);
 assert.match(writer,/self::assertPlan\(\$scope,\$id,\$dni,\$plan\)/);
 assert.match(writer,/self::explain\(\$db,\$plan\['sql'\]/);
 assert.match(writer,/SELECT DATABASE\(\),@@server_uuid/);
 assert.match(writer,/CURRENT_USER\(\)/);
 assert.match(api,/IntranetStudentAdminWebWriter::probe\(\$input\['scope'\],\$id,\$dni,\$snapshot\['fields'\]\)/);
 assert.match(modal,/IntranetStudentAdminWebWriter::probe\('enrollment',\$id,\$dni,\$data\['fields'\],\$db->connexio\)/);
 assert.match(editor,/BINARY i.DNI = BINARY \?/);
});

test('modal and both personal scopes bind the actual CAS before durable intent and never retry',()=>{
 const source=read('app/IntranetConsultaInformacioEdit.php');
 const save=source.slice(source.indexOf('public static function save('));
 const intent=save.indexOf("$journal->insert('MODAL_V1'");
 assert.ok(intent>0);
 for(const term of ['$writer->prepare(', '$query->bindValue(']) assert.ok(save.indexOf(term)>=0 && save.indexOf(term)<intent,term);
 assert.ok(save.indexOf('$query->execute()')>intent);
 assert.match(save,/finally \{\$query->closeCursor\(\);\}/);
 assert.match(save,/IntranetStudentAdminWebWriter::applyModal\(/);
 const writer=read('app/IntranetConsultaInformacioEdit.php').split('final class IntranetStudentAdminWebWriter')[1];
 const apply=writer.slice(writer.indexOf('private static function apply('));
 const sharedIntent=apply.indexOf('$journal->insert(');
 for(const term of ['self::validateStorage(', 'self::explain(', '$db->prepare(', '$stmt->bind_param(']) assert.ok(apply.indexOf(term)>=0 && apply.indexOf(term)<sharedIntent,term);
 assert.ok(apply.indexOf('$stmt->execute()')>sharedIntent);
 assert.equal((apply.match(/\$stmt->execute\(\)/g)||[]).length,1);
 assert.match(apply,/try \{ \$executed=\$stmt->execute\(\); \}/);
 assert.match(apply,/catch\(Throwable \$e\) \{ self::deny\('WRITER_DML_UNKNOWN',\$e\); \}/);
 assert.match(apply,/if \(!\$executed\) self::driverFailure\('WRITER_DML_UNKNOWN',\$stmt\)/);
 assert.match(apply,/if \(!in_array\(\$affected,\[0,1\],true\)\)/);
 assert.match(apply,/finally \{\$stmt->close\(\);\}/);
 assert.match(apply,/finally \{\$db->close\(\);\}/);
});

test('the academic modal never labels a historical enrollment with the latest profile while loading or on read failure',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const open=source.slice(source.indexOf('function openAcademicDetail('),source.indexOf('academicDetailRequest = read(',source.indexOf('function openAcademicDetail(')));
 assert.match(open,/\$\('#prisma-academic-context'\)\.text\('Matrícula '\+id\)\.attr\('title','Matrícula '\+id\)/);
 assert.doesNotMatch(open,/setEnrollmentModalContext\(id\)|#nom-cercat|#cognoms-cercat/);
 assert.match(source,/function decorateInfoContext\(course, enrollment, payment\)[\s\S]*?enrollment\.find\('#prisma-academic-field-nom'\)/);
 const page=read('app/pages/alumnes-mostrar-alumne.php');
 assert.equal((page.match(/-info-modal-anchor-20261230/g)||[]).length,2);
});


test('invoice consultation keeps the selected enrollment reference, not the latest profile or fiscal recipient',()=>{
 const js=read('public/js/alumnes-mostrar-alumne.js');
 const start=js.indexOf('function openEnrollmentInvoices(');
 const part=js.slice(start,js.indexOf("$('#prisma-academic-title').text('Consulta factures')",start));
 assert.match(part,/\$\('#prisma-academic-context'\)\.text\('Matrícula '\+id\)\.attr\('title','Matrícula '\+id\)/);
 assert.doesNotMatch(part,/setEnrollmentModalContext\(id\)|#nom-cercat|#cognoms-cercat/);
});

test('all audited editor probes use verified current values and preserve nested private diagnostics',()=>{
 const writer=read('app/IntranetConsultaInformacioEdit.php').split('final class IntranetStudentAdminWebWriter')[1], api=read('app/ajax/alumnes/consulta.php'), modal=read('app/IntranetConsultaInformacioEdit.php');
 const probe=writer.slice(writer.indexOf('public static function probePlan('),writer.indexOf('public static function applyPersonal('));
 assert.match(probe,/\$values\[\]=\$field\['value'\]/);
 assert.match(probe,/array_merge\(\$values,\[\$id,\$dni\],\$values\)/);
 assert.match(probe,/self::assertPlan\(\$scope,\$id,\$dni,\$plan\)/);
 assert.doesNotMatch(probe,/\$stmt->execute\(|array_fill\(/);
 assert.match(probe,/self::explain\(\$db,\$plan\['sql'\]/);
 assert.match(api,/INFO_EDIT_PERSONAL_SNAPSHOT/);
 assert.match(api,/INFO_EDIT_PAYMENT_ACCESS/);
 assert.match(api,/INFO_EDIT_JOURNAL/);
 assert.match(api,/INFO_EDIT_WEB_PROBE/);
 assert.match(api,/IntranetConsultaInfoEditUnavailable::diagnostic\(\$error\)/);
 assert.match(modal,/\$error=\$error->getPrevious\(\)/);
 assert.match(modal,/_php_kind=/);
 assert.doesNotMatch(modal.slice(modal.indexOf('public static function diagnostic('),modal.indexOf('public static function legacyWriterDenied(')),/getTrace\(|getTraceAsString\(|\$parts\[\]=\$message/);
 assert.match(read('app/IntranetStudentPersonalEditor.php'),/IntranetMysqliConnection::requireReadOnly\(\$db->connexio,'web_dev'\)/);
});


test('payment evidence prefers the original key, derives only from the DEV audit root and keeps the existing journal kind',()=>{
 const payment=read('app/IntranetPaymentNoteAudit.php');
 assert.match(payment,/strlen\(\$secret\)>=32\) return \[1,\$secret\]/);
 assert.match(payment,/\(\$secret===false\|\|\$secret===''\) && \$read\('SIF_ENV'\)==='development'/);
 assert.match(payment,/\$read\('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'\)/);
 assert.match(payment,/hash_hmac\('sha256','intranet-payment-note-audit\/v2',\$root,true\)/);
 assert.match(payment,/digest_version'=>2/);
 assert.match(payment,/\$version===1\?\[\$request,\$actor,\$id,\$plan\]:\['PAYMENT_NOTE_V2'/);
 assert.match(payment,/IntranetStudentAdminWebWriter::applyPersonal\('payment'/);
 assert.match(payment,/\$journal->finish\('PAYMENT_NOTE_V1'/);
 assert.doesNotMatch(payment,/SIF_LEGACY_.*PASSWORD|WEB_DB_PASSWORD|putenv\(/);
});

test('modal private preflight uses the real administrative writer, not the rejected legacy connector',()=>{
 const cli=read('bin/consulta-informacio-dev-preflight.php');
 assert.doesNotMatch(cli,/new LegacyConnexioWeb\(/);
 assert.match(cli,/EDITOR_WEB_DEPENDENCIES/);
 assert.match(cli,/IntranetStudentAdminWebWriter::assertDeployment\(\)/);
 assert.match(cli,/IntranetMysqliConnection::requireReadOnly\(\$db->connexio,'web_dev'\)/);
 assert.match(cli,/IntranetStudentAdminWebWriter::probe\('enrollment',1,'PREFLIGHT',\$fields,\$db->connexio,true\)/);
 assert.match(cli,/IntranetStudentAdminWebWriter::probe\('payment',1,'PREFLIGHT',\$fields,null,true\)/);
 assert.match(cli,/IntranetConsultaInfoEditUnavailable::diagnostic\(\$error\)/);
 assert.doesNotMatch(cli,/IntranetStudentAdminWebWriter::apply|putenv\(/);
});

test('editor entry points load the single administrative owner even without the old FTP shim',()=>{
 const modal=read('app/IntranetConsultaInformacioEdit.php');
 const writer=modal.split('final class IntranetStudentAdminWebWriter')[1];
 assert.ok(writer && !modal.includes("require_once __DIR__.'/IntranetStudentAdminWebWriter.php'"));
 for(const file of ['app/ajax/alumnes/consulta.php','app/IntranetStudentEditAudit.php','app/IntranetPaymentNoteAudit.php','bin/consulta-informacio-dev-preflight.php']){
   const source=read(file);
   assert.ok(source.includes('/IntranetConsultaInformacioEdit.php'));
   assert.doesNotMatch(source,/require_once[^;]+IntranetStudentAdminWebWriter\.php/);
 }
 const shim=read('app/IntranetStudentAdminWebWriter.php');
 assert.match(shim,/require_once __DIR__\.\'\/IntranetConsultaInformacioEdit\.php'/);
 assert.doesNotMatch(shim,/class IntranetStudentAdminWebWriter/);
 assert.match(writer,/method_exists\(TransitionalDedicatedWebWriter::class,'studentAdminDevSettings'\)/);
 assert.match(writer,/self::deny\('WRITER_DEPLOYMENT',\$e\)/);
 assert.match(writer,/self::assertGate\(\$scope\);self::assertDeployment\(\$scope\)/);
 assert.match(writer,/\$s=TransitionalDedicatedWebWriter::studentAdminDevSettings\(\)/);
 const api=read('app/ajax/alumnes/consulta.php');
 const notice=api.slice(api.indexOf("if ($status===503 && in_array($action??null,['personal_fields','personal_save'],true)"));
 assert.match(notice,/IntranetStudentConsultationAccess::technicalNotices\(\$actor\)/);
 assert.match(notice,/Diagnòstic: '\.IntranetConsultaInfoEditUnavailable::diagnostic\(\$error\)/);
});


test('storage validation uses the writer metadata and exact CAS, before creating UNKNOWN',()=>{
 const source=read('app/IntranetConsultaInformacioEdit.php');
 const writer=source.split('final class IntranetStudentAdminWebWriter')[1];
 const storage=writer.slice(writer.indexOf('public static function storageValues('),writer.indexOf('private static function apply('));
 assert.match(storage,/self::assertPlan\(\$scope,\$id,\$dni,\$plan\)/);
 assert.match(storage,/\$value=\$plan\['params'\]\[\$index\]/);
 assert.match(storage,/information_schema\.COLUMNS/);
 assert.match(storage,/WHERE TABLE_SCHEMA=DATABASE\(\) AND TABLE_NAME='inscripcions'/);
 assert.match(storage,/self::assertStorageValue\(\$scope,\$column,\$value/);
 assert.doesNotMatch(storage,/->insert\(|->execute\(|UPDATE inscripcions/);
});

test('private promotion diagnostic checks pinned schemas and gated writer preparation, never enables PRE/PROD',()=>{
 const cli=read('bin/consulta-informacio-dev-preflight.php');
 const start=cli.indexOf('if ($promotion) {');
 const stage=cli.slice(start,cli.indexOf('// Prepare exact production queries;',start));
 assert.match(stage,/IntranetIdentityEnvironment::assertPrepared\(\)/);
 assert.ok(stage.indexOf('if ($identityReady) {')<stage.indexOf('$db=new ConnexioWeb()'));
 assert.equal((stage.match(/IntranetMysqliConnection::requireReadOnly/g)||[]).length,3);
 assert.match(stage,/PREPARED_INTRA_AUDIT_READ_SCHEMA/);
 assert.match(stage,/PREPARED_WEB_CANDIDATE_CONFIG/);
 assert.match(stage,/NO_GO SESSION_AND_ROUTE_DEV_ONLY PAY_STUDENT_READ_DEV_ONLY ADMIN_WRITE_PERSISTENCE_NOT_VERIFIED/);
 assert.match(stage,/exit\(2\)/);
 assert.ok(stage.indexOf('if ($identityReady && IntranetStudentAdminEnvironment::promotionEnabled())')<stage.indexOf('IntranetStudentAuditJournal::open()'));
 assert.match(stage,/IntranetStudentAdminWebWriter::probe\(\$scope,1,'PREFLIGHT',\$fields,\$db->connexio,true\)/);
 assert.doesNotMatch(stage,/IntranetStudentAdminWebWriter::apply|->execute\(|->insert\(|putenv\(|(?:INSERT INTO|UPDATE) intra_student_edit_audit/);
 assert.match(cli,/IntranetStudentAdminWebWriter::probe\('general',1,'PREFLIGHT',\$fields,null,true\)/);
});

test('promotion preserves the public DEV access and separate academic correction owner',()=>{
 const policy=read('app/IntranetStudentAdminEnvironment.php');
 const writer=read('app/IntranetConsultaInformacioEdit.php');
 const access=read('app/IntranetStudentConsultationAccess.php');
 assert.match(policy,/INTRA_CONSULTA_INFO_EDIT_'.\$suffix.'_ENABLED/);
 assert.match(policy,/SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_/);
 assert.match(policy,/IntranetIdentityEnvironment::configuration\('SIF_LEGACY_DB'\)/);
 assert.match(policy,/IntranetIdentityEnvironment::configuration\('SIF_LEGACY_INTRANET_DB'\)/);
 assert.doesNotMatch(policy,/putenv\(|IntranetLegacyDatabaseConfig::read|new mysqli/);
 assert.match(writer,/IntranetStudentAdminEnvironment::preparedWebWriter\(\)/);
 assert.match(writer,/if \(getenv\('SIF_ENV'\)!=='development'\) throw new RuntimeException\('Correcció acadèmica/);
 assert.match(access,/if \(getenv\('SIF_ENV'\)!=='development'\) return false/);
});
