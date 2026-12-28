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
 assert.ok(edit.includes('self::secret()') && edit.includes('INSERT INTO intra_consulta_info_edit_audit'));
});
test('Moodle and follow-up diagnostics identify fixed stage without exposing arbitrary messages',()=>{
 const reader=read('app/IntranetEnrollmentAcademicReader.php');
 const fields=read('app/IntranetConsultaInformacioFields.php');
 assert.ok(reader.includes("stage='.$stage.' reference='.$reference"));
 assert.ok(reader.includes("No s’ha pogut connectar al campus."));
 assert.ok(reader.includes('INTRA_CONSULTA_INFO_FOLLOWUP_UNAVAILABLE'));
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
test('retry only reopens the read-only editor for transient modal failures',()=>{
 const source=read('public/js/alumnes-mostrar-alumne.js');
 const retry=source.slice(source.indexOf("if (scope === 'enrollment' && xhr && [502,503,504]"),source.indexOf('function savePersonalEdit()'));
 assert.ok(retry.includes("startPersonalEdit('enrollment')"));
 assert.ok(retry.includes('!personalContextCurrent(context) || mutationBusy() || personalSaveInFlight'));
 assert.ok(!retry.includes("write("));
});

test('modal-only corrective palette, exact follow-up source and audited schema compatibility',()=>{
 const css=read('public/css/alumnes-mostrar-alumne.css').split('/* Consulta informació only: corporate palette').pop();
 assert.ok(css.includes('#486aa9!important') && css.includes('#f0f8ff!important'));
 for (const selector of css.matchAll(/^body[^{}]+\{/gm)) assert.ok(selector[0].includes('#prisma-modal-academic-enrollment .modal-content:has(.info-enrollment-tabs:not(.v3-off))'));
 const edit=read('app/IntranetConsultaInformacioEdit.php');
 assert.ok(edit.includes('NULL AS correu_curs_superat') && edit.includes("if ($col==='correu_curs_superat' && !$certificateMailAvailable) continue"));
 assert.ok(edit.includes('INTRA_CONSULTA_INFO_EDIT_CONNECT') && edit.includes('AUDIT_JOURNAL'));
 const reader=read('app/IntranetEnrollmentAcademicReader.php');
 assert.ok(reader.includes('===1146') && reader.includes('canUseSelectedEditionFollowup') && reader.includes('FOLLOWUP_SELECTED_EDITION_SQL'));
 const preflight=read('bin/consulta-informacio-dev-preflight.php');
 assert.ok(preflight.includes('studentRead:true') && preflight.includes('WEB_FOLLOWUP_SELECTED_EDITION'));
});
