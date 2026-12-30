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
 assert.ok(edit.includes('$personal,$humanNotesAvailable,$certificateMailAvailable],JSON_THROW_ON_ERROR'));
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
 const run=(message,current=true,scope='enrollment',status='error')=>{
   events.length=0;
   const fail=require('node:vm').runInNewContext('('+handler+')',{
     context:{},scope,personalContextCurrent:()=>current,errorMessage:()=>message,
     clearPersonalEditor:()=>events.push('clear'),section:{find:()=>({})},$:()=>alert,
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
 assert.deepEqual(run('payment',true,'payment'),['other']);
 assert.ok(source.includes("enrollment.children('.info-edit-failure').remove()"));
 assert.ok(source.includes("section.children('.info-edit-failure').remove()"));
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
test('private preflight reports only the journal independence stage and conflicting profile names',()=>{
 const preflight=read('bin/consulta-informacio-dev-preflight.php');
 assert.ok(preflight.includes("PHP_SAPI!=='cli'"));
 assert.ok(preflight.includes("$error->stage==='CONFIG_NOT_INDEPENDENT'"));
 assert.ok(preflight.includes("duplicate_profile='.$prefix.'_USER'"));
 assert.ok(preflight.includes("duplicate_profile='.$prefix.'_PASSWORD'"));
 assert.ok(!preflight.includes("echo $auditPassword") && !preflight.includes("echo $auditUser"));
});

test('only enrollment snapshot reads gain a 25 second limit',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const fn=source.slice(source.indexOf('function read(action,'),source.indexOf('function readList('));
 const request=require('node:vm').runInNewContext('('+fn+')',{api:'',csrf:'', $:{ajax:opts=>opts}});
 for(const scope of ['general','payment','enrollment']){
   const opts=request('personal_fields',{scope});
   assert.equal(opts.timeout,scope==='enrollment'?25000:0);
   assert.equal(opts.method,'POST');
 }
 assert.equal(request('enrollment_academic',{}).timeout,25000);
 assert.equal(request('personal_fields',{scope:'enrollment'},true).timeout,18000);
});

test('invalid enrollment snapshots exit before any control is created',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const start=source.indexOf('.done(function (response)',source.indexOf("personalReadRequest = read('personal_fields'"));
 const end=source.indexOf('var unavailable = 0;',start);
 assert.ok(start>0 && end>start);
 const validate=require('node:vm').runInNewContext('('+source.slice(start+6,end)+'return true;})',{
    scope:'enrollment',id:'17',context:{},personalContextCurrent:()=>true,
    editorReadFailed:(_,status)=>assert.equal(status,'invalid')
 });
 const row={ok:true,scope:'enrollment',id:'17',fields:[{key:'obs_cert'}]};
 for(const malformed of [null,{...row,id:'18'},{...row,fields:[null]},{...row,fields:[{key:'.x'}]},{...row,edit_token:'broken'}]){
   assert.equal(validate(malformed),undefined);
 }
 assert.equal(validate(row),true);
 assert.equal(validate({...row,edit_token:'a'.repeat(64)}),true);
});
