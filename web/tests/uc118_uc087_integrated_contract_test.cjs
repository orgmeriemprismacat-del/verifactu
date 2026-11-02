'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-118/UC-087/UC-091 source-level regression. Does not replace native PHP,
// MySQL8, HTTP/CSRF or PAY/SIF functional tests.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const read = f => fs.readFileSync(sourcePath(path.join(root, f)), 'utf8');

const group = read('web/DescompteGrup.php');
const js = read('web/js1619773569/mostrarDescompteGrup.min.js');
const add = read('web/ajax/afegirAlumne_desompteGrup.php');
const enroll = read('web/ajax/enviaDades_DescompteGrup.php');
const preview = read('web/ajax/mostrar_resum_dades_descompte_grup.php');
const gate = read('web/inc/Uc118Uc091GroupHandoff.php');
const uc107 = read('web/inc/Uc107MysqliEnrollmentMutexStore.php');
const confirm = read('web/inc/GroupEnrollmentConfirmation.php');
const groupPage = read('web/pagina_descompte_grup.php');
const confirmPage = read('web/pagina_confirmacio_inscripcio_grup.php');
const payRoutes = read('sif/config/pay-web-routes.php');
const deployment = JSON.parse(read('sif/config/pay-domain-deployment.json'));
let checks = 0;
function check(cond, label) { assert.ok(cond, label); ++checks; }
function order(source, ...tokens) {
  const indices = tokens.map(token => source.indexOf(token));
  return indices.every((pos, i) => pos >= 0 && (i === 0 || pos > indices[i-1]));
}
function functionBlock(start, end) {
  const a = group.indexOf(start), b = group.indexOf(end, a+1);
  check(a >= 0 && b > a, 'source block boundaries '+start);
  return group.slice(a,b);
}
const addMember = functionBlock('public function afegirDadesAlumne(', 'private function groupQuoteFingerprint(');
check(addMember.includes('$tipusDocument = null, $paisEmissor = null'), 'typed academic input signature');
check(order(addMember, 'UC118_GROUP_ENROLLMENT_ALREADY_COMMITTED',
  'count($this->dadesGrup) >= 500', 'Uc087StudentDocument::fromRequest(',
  'UC118_GROUP_DUPLICATE_MEMBER', '$this->dadesGrup[] =',
  '$this->groupQuotedSnapshotHash = null'), 'validate documents/cap/invalidate before session append');
check(addMember.includes("$document['type'], $document['country']"), 'append academic type/issuer after 11 historical fields');

const upload = group.slice(group.indexOf('public function enviarDades('));
const replay = functionBlock('private function groupEnrollmentCommittedToken(',
  'private function groupEnrollmentNotificationStatus(');
check(replay.includes('LIMIT 2') && replay.includes('$stmt->num_rows !== 1')
  && replay.includes('$stmt->fetch() !== null') && replay.includes('$stmt->errno !== 0'),
  'complete committed replay read never treats failure as EOF');
check(replay.includes('$legacyPayloadHash === null') && replay.includes('hash_equals($previousHash'),
  'historical hash only resolves an already committed operation');
check(order(upload, 'Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects(',
  'new ConnexioBBDDSTMT()', '$completedGroupToken = $this->groupEnrollmentCommittedToken(',
  'Uc087GroupStudentDocument::map($this->dadesGrup)',
  'Uc087EnrollmentSchemaGuard::assertReady(', 'Uc087LegacyStudentAccount::assertStorageReady(',
  'Uc087LegacyStudentAccount::fromDocument(', '$connexio->reserveIdPag()'),
  'signed offer, replay, academic schema/doc/account preflight before reservation');
check(upload.includes('new Uc107MysqliEnrollmentMutexStore($connexio->connexio, null, $uc087GroupDocuments)'),
  'UC107 locks check typed student identity');
check(uc107.includes('hasMatchingTypedEnrollment') &&
  uc107.includes('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION'), 'UC107 same-number type/issuer collision guard intact');
check(upload.includes('count($this->dadesGrup)') && upload.includes('if ($numAlumnes > 500)'),
  'max group members are 500 at enrollment ingress');

const insertStart = upload.indexOf('$insertBD = "INSERT INTO inscripcions');
const insertEnd = upload.indexOf('";', insertStart);
check(insertStart >= 0 && insertEnd > insertStart, 'one explicit typed enrollment SQL');
const statement = upload.slice(insertStart, insertEnd);
check(statement.includes('TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT'),
  'document type and issuer persisted in same enrollment INSERT');
check(statement.includes('CURRENT_TIMESTAMP'), 'original full timestamp preserved');
const bindStart = upload.indexOf('$stmt->bind_param("dssss', insertEnd);
const bindEnd = upload.indexOf(');', bindStart);
check(bindStart >= 0 && bindEnd > bindStart, 'typed mysqli parameter binding');
const binding = upload.slice(bindStart, bindEnd);
const types = /bind_param\("([^"]+)"/.exec(binding)?.[1];
const args = binding.slice(binding.indexOf(types)+types.length+3).split(',').filter(s => s.trim());
check((statement.match(/\?/g)||[]).length === 27 && types.length === 27 && args.length === 27,
  '27 SQL placeholders, 27 parameter types, 27 actual arguments');
check(binding.includes('$uc087StudentType') && binding.includes('$uc087Issuer') &&
  binding.includes('$usuariAlumne'), 'typed document and verified account bound to INSERT');
check(upload.includes('$usuariAlumne = $uc087GroupAccounts[$i]') &&
  !upload.includes("preg_match_all('!\\d+!'"), 'USUARI uses preflight checked mapping, not unchecked digits');
check(order(upload, '$uc091InsertedIds[] = $uc107LastGroupId',
 'Uc118Uc091GroupHandoff::stageBeforeCommit(',
 '$uc107GroupBatch->assertOwned();\n\t\t\t$connexio->commitTransaction();'),
 'exact inserted IDs frozen before one WEB commercial COMMIT');

check(add.includes("'tipus_document', 'pais_emissor_document'"), 'POST must include academic fields');
check(add.includes('UC118_GROUP_MEMBER_LIMIT_EXCEEDED') && add.includes('http_response_code(422)'),
  'member cap is reported before any new session append');
check(order(enroll, 'hash_equals($expectedCsrf, $providedCsrf)',
 'Uc118GroupPresentedQuoteGate::verify(', 'Uc118Uc091GroupHandoff::verifyPost(',
 '$descompteGrup->enviarDades('), 'CSRF and presented signed offer precede commercial enrollment');
check(enroll.includes('UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE') &&
  enroll.includes('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION'), 'pre-effect UC087 error boundaries retained');
check(enroll.includes('http_response_code(503)'), 'uncertain result remains REVIEW/503');
check(preview.includes('Uc118Uc091GroupHandoff::present('), 'HMAC token issued only on prior GET');
check(order(enroll, "($_POST['recuperar_confirmada'] ?? null) === '1'",
  'Uc118GroupPresentedQuoteGate::verify('), 'only explicit recovery may precede new-offer acceptance');
const recovery = functionBlock('public function consultarInscripcioConfirmada(',
  'private function groupRequireSmtpAccepted(');
check(recovery.includes('groupEnrollmentPayloadHashes(') &&
  recovery.includes('groupEnrollmentCommittedToken('), 'recovery uses EXACT existing journal hashes');
check(recovery.includes('return $token;') &&
  !/INSERT INTO|reserveIdPag\(|MailSMTPComvive|commitTransaction\(/.test(recovery),
  'recovery cannot issue invoices, email, IDPAG or enrollment SQL');
check(enroll.includes("http_response_code(202)") && enroll.includes("'PENDENT_REVISIO'"),
  'unconfirmed recovery does not authorize retry of the original enrollment POST');
check(js.includes("recuperar_confirmada: \"1\"") &&
  js.includes("function consultarAltaGrupConfirmada(") &&
  js.includes(".on('click', '#comprovar-alta-grup'"),
  'explicit browser action for read-only recovery, no automatic submission retry');
check(js.includes("form.method = 'POST'") &&
  js.includes("field.name = 'confirmationToken'"), 'only recovered original bearer goes to PAY');


check(js.includes("recompteParticipantsGrup(page, 'staged')") &&
  js.includes('grupParticipantsPerRevisar = true') && js.includes('grupParticipantEnviant = true'),
  'UC087 single-flight and server-derived membership verification retained');
check(js.includes('tipus_document: tipusDocumentAlumneGrup') &&
  js.includes('pais_emissor_document: paisDocumentAlumneGrup'), 'browser submits typed academic identity');
check(js.includes('uc091_quote_token: uc091QuoteToken') &&
  js.includes('quote_token: uc118QuoteToken') && js.includes('confirmacio_oferta: "1"'),
  'two independent prior-GET tokens and explicit confirmation retained');
check(js.includes('respostaConfirmacioGrupValida(page)') &&
  js.includes("PrismaPay.url('/descompte-curs-grup/confirmacio/')") &&
  js.includes("formConfirmacio.method = 'POST'"), 'PAY confirmation uses signed original bearer POST');
check(groupPage.includes('uc118-uc091-uc087-recovery-20261027'), 'browser bundle revision actually referenced');
check(confirmPage.includes('GroupEnrollmentConfirmation::validEnvelope'), 'PAY confirmation page requires original journal bearer');
check(confirm.includes('WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2'), 'original confirmation bearer compared in binary with bounded rows');
check(payRoutes.includes("'descompte-curs-grup/confirmacio' => 'pagina_confirmacio_inscripcio_grup.php'"),
  'router points to UC087 safe confirmation path');
check(gate.includes('count($insertedIds) > 500') &&
  gate.includes('count(array_unique($insertedIds, SORT_REGULAR)) !== count($insertedIds)'),
  'UC091 freezes only bounded distinct inserted IDs');

const manifestPaths = [
  ['webFiles','DescompteGrup.php'], ['webFiles','pagina_descompte_grup.php'],
  ['webFiles','pagina_confirmacio_inscripcio_grup.php'],
  ['webFiles','ajax/mostrar_confirmacio_inscripcio_grup.php'],
  ['webFiles','js1619773569/mostrarConfirmacioInscripcioGrup.js'],
  ['webFiles','ajax/afegirAlumne_desompteGrup.php'],
  ['webFiles','ajax/enviaDades_DescompteGrup.php'],
  ['webFiles','ajax/mostrar_resum_dades_descompte_grup.php'],
  ['webFiles','js1619773569/mostrarDescompteGrup.min.js'],
  ...['GroupEnrollmentConfirmation','Uc087StudentDocument','Uc087GroupStudentDocument',
  'Uc087LegacyStudentAccount','Uc087EnrollmentSchemaGuard','Uc118GroupCurrentPriceGuard',
  'Uc118GroupTierScopeGuard','Uc118Uc091GroupHandoff','Uc091GroupTierQuoteJournal'
  ].map(name => ['webRuntimeFiles','inc/'+name+'.php'])
];
const all = [...deployment.webFiles,...deployment.webRuntimeFiles];
check(new Set(all).size === all.length,'release candidate WEB manifest has no duplicate paths');
for (const [section, file] of manifestPaths) {
  check(deployment[section].includes(file),'missing WEB release dependency '+section+'/'+file);
}
const commitPosition=upload.indexOf('$connexio->commitTransaction();');
check(commitPosition > 0 && !upload.slice(0,commitPosition).includes('new MailSMTPComvive('),
  'no group enrollment SMTP before immutable WEB/UC091 COMMIT');
check((upload.slice(commitPosition).match(/new MailSMTPComvive\(/g)||[]).length===10,
  'all ten legacy email notifications retained after successful COMMIT');
check((upload.slice(commitPosition).match(/groupRequireSmtpAccepted\(/g)||[]).length===10,
  'all ten postcommit email deliveries explicitly acknowledged');
check(upload.slice(commitPosition).includes("groupEnrollmentNotificationStatus($connexio, $groupRequestKey, 'REVIEW_REQUIRED')"),
  'postcommit SMTP failure is manual review, never an enrollment retry');

console.log('UC118/087/091 group integrated source contract: '+checks+' PASS / 0 FAIL; no HTTP/DB/SMTP');
