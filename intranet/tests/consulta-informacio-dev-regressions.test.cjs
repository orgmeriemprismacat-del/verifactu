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
 assert.ok(edit.includes('$personal,$humanNotesAvailable],JSON_THROW_ON_ERROR'));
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
 assert.ok(payment.includes('if ($completed === 0) throw'));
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
