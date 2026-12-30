'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC118: executable read-only source contract, no DB or SMTP.
// From repository root: node web/tests/uc118_group_locked_price_wiring_test.cjs
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..', '..');
const read = x => fs.readFileSync(sourcePath(path.join(root, x)), 'utf8');
const group = read('web/DescompteGrup.php');
const guard = read('web/inc/Uc118GroupCurrentPriceGuard.php');
const storageGuard = read('web/inc/Uc118GroupStorageEngineGuard.php');
const editionDetails = read('web/inc/Uc118GroupEditionDetailsReader.php');
const confirmationKey = read('web/inc/Uc118GroupConfirmationKeyReader.php');
const smtpCredentials = read('web/inc/Uc118GroupSmtpCredentialsReader.php');
const legacyCrypto = read('web/inc/Uc118GroupLegacyConfirmationEncoder.php');
const endpoint = read('web/ajax/enviaDades_DescompteGrup.php');
const addMemberEndpoint = read('web/ajax/afegirAlumne_desompteGrup.php');
const previewEndpoint = read('web/ajax/mostrar_resum_dades_descompte_grup.php');
const browser = read('web/js1619773569/mostrarDescompteGrup.min.js');
const upload = group.slice(group.indexOf('public function enviarDades('));
const location = token => {
  const i = upload.indexOf(token);
  assert.ok(i >= 0, 'missing source token: ' + token);
  return i;
};
const replay = location('$completedGroupToken = $this->groupEnrollmentCommittedToken(');
const preflight = location("$priceGuard->loadCurrent(");
const reserve = location('$connexio->reserveIdPag()');
const begin = location('$connexio->beginTransaction()');
const keyPreflight = location('Uc118GroupConfirmationKeyReader::read(');
const smtpPreflight = location('Uc118GroupSmtpCredentialsReader::read(');
const ivPreflight = location('Uc118GroupLegacyConfirmationEncoder::prepareIv(');
const legacyIssue = location('Uc118GroupLegacyConfirmationEncoder::issue(');
const receiptStart = location('$uc107GroupBatch->startReceipts(');
assert.ok(keyPreflight >= 0 && keyPreflight < receiptStart && receiptStart < reserve,
  'unique active keyEncriptar must be read before UC107 claims and IDPAG reservation');
assert.ok(smtpPreflight >= 0 && smtpPreflight < keyPreflight
  && keyPreflight < receiptStart && receiptStart < reserve,
  'both SMTP configurations and confirmation key are checked before durable claims');
assert.equal((upload.match(/Uc118GroupSmtpCredentialsReader::read\(/g)||[]).length, 1);
assert.doesNotMatch(upload, /\$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=\?/,
  'legacy duplicate credential queries must not remain');
assert.match(smtpCredentials, /LIMIT 3/);
assert.match(smtpCredentials, /\$fetched !== null \|\| \$stmt->errno !== 0/);
assert.ok(keyPreflight < ivPreflight && ivPreflight < receiptStart
  && reserve < legacyIssue && legacyIssue < begin,
  'IV must be strong before IDPAG; V1 bearer only minted using reserved IDPAG');
assert.match(legacyCrypto, /AES-128-CBC/);
assert.match(legacyCrypto, /hash_hmac\('sha256', \$ciphertext, \$existingKey, true\)/);
assert.match(legacyCrypto, /base64_encode\(\$iv \. \$mac \. \$ciphertext\)/);
assert.doesNotMatch(upload, /\$ciphertext_raw = openssl_encrypt\(/);
assert.match(confirmationKey, /LIMIT 2/);
assert.match(confirmationKey, /\$stmt->fetch\(\) !== null \|\| \$stmt->errno !== 0/);
assert.doesNotMatch(confirmationKey, /INSERT INTO|UPDATE |DELETE FROM|new MailSMTPComvive/);
const smtp = location('new MailSMTPComvive(');
const second = upload.indexOf('$priceGuard->loadCurrent(', preflight + 1);
const insert = location('INSERT INTO group_enrollment_attempts');
const committed = location('$connexio->commitTransaction()');
assert.ok(replay < preflight && preflight < reserve && reserve < begin);
assert.ok(begin < second && second < insert && insert < committed && committed < smtp,
  'All SMTP must follow the single enrollment/UC091 COMMIT');
const beforeCommit = upload.slice(0, committed);
const afterCommit = upload.slice(committed);
assert.doesNotMatch(beforeCommit, /new MailSMTPComvive\(/,
  'A rolled back WEB enrollment must never send a group email');
assert.equal((afterCommit.match(/new MailSMTPComvive\(/g) || []).length, 10,
  'All ten legacy notifications still exist only after commit');
assert.equal((afterCommit.match(/\$this->groupRequireSmtpAccepted\(/g) || []).length, 10,
  'Every SMTP acknowledgement is checked after the WEB commit');
assert.match(afterCommit, /groupEnrollmentNotificationStatus\(\$connexio, \$groupRequestKey, 'SMTP_ACCEPTED'\)/);
assert.match(afterCommit, /groupEnrollmentNotificationStatus\(\$connexio, \$groupRequestKey, 'REVIEW_REQUIRED'\)/);
assert.doesNotMatch(beforeCommit, /\$this->groupRequireSmtpAccepted\(/);
assert.match(upload.slice(begin, insert), /'UC118_GROUP_LOCKED_RECHECK_REVIEW_REQUIRED'/);
const lockedRecheckSection = upload.slice(begin, insert);
assert.ok(lockedRecheckSection.indexOf('try {') <
          lockedRecheckSection.indexOf('$lockedCurrentGroupPrice = $priceGuard->loadCurrent('),
          'locked SELECT must also be inside the review-required exception boundary');
assert.match(lockedRecheckSection, /catch \(Throwable \$changedAfterEmail\)/);
assert.match(upload.slice(begin, insert), /Uc118GroupCurrentPriceGuard::assertSameOffer/);
assert.match(upload.slice(second, insert), /, true\s*\)/);
assert.match(guard, /bool \$lockRows = false/);
assert.match(guard, /\(string\) \(int\) \$priceRaw !== \(string\) \$priceRaw/);
assert.match(guard, /\$lockSuffix = \$lockRows \? ' FOR UPDATE' : ''/);
const selects = [...guard.matchAll(/'SELECT /g)];
assert.equal(selects.length, 3, 'guard must query only three sources');
const lockUses = [...guard.matchAll(/\.\s*\$lockSuffix\s*,/g)];
assert.equal(lockUses.length, 3, 'each source must lock in final recheck');
assert.match(endpoint, /UC118_GROUP_OFFER_STALE/);
assert.match(endpoint, /http_response_code\(409\)/);
assert.match(endpoint, /http_response_code\(503\)/);
assert.doesNotMatch(endpoint, /UC118_GROUP_OFFER_CHANGED_AFTER_INTERNAL_MAIL[\s\S]{0,180}http_response_code\(409\)/);
assert.match(group, /VALUES \(\?,\?,\?,CURRENT_TIMESTAMP,\?/);
assert.doesNotMatch(group, /VALUES \(\?,\?,\?,CURRENT_TIME,\?/);
assert.match(group, /groupEnrollmentCommittedToken/);
assert.match(group, /uc107GroupBatch->assertOwned\(\)/);
const enginePreflight = upload.indexOf('Uc118GroupStorageEngineGuard::assertReady(');
assert.ok(enginePreflight >= 0 && enginePreflight < reserve,
  'writer must check all WEB InnoDB engines before reserving IDPAG');
const editionRead = upload.indexOf('Uc118GroupEditionDetailsReader::read(');
const editionLocked = upload.indexOf('Uc118GroupEditionDetailsReader::read(', editionRead + 1);
const editionCompare = upload.indexOf('Uc118GroupEditionDetailsReader::assertUnchanged(');
assert.ok(editionRead > preflight && editionRead < reserve,
  'initial authoritative course edition read must precede IDPAG');
assert.ok(editionLocked > begin && editionLocked < insert
  && editionCompare > editionLocked && editionCompare < insert,
  'academic dates/hours/resolution must be checked under RR locks before quote stage');
assert.equal((upload.match(/Uc118GroupEditionDetailsReader::read\(/g) || []).length, 2,
  'one pre-IDPAG read and one locked pre-COMMIT recheck, never two unrelated legacy selects');
assert.match(upload.slice(editionLocked, editionCompare), /\['priceId'\], true/);
assert.match(editionDetails, /bool \$lockRow = false/);
assert.match(editionDetails, /\$lockRow \? ' FOR SHARE' : ''/);
assert.match(editionDetails, /public static function assertUnchanged\(/);
assert.doesNotMatch(upload, /SELECT DATAI, DATAF, HORES, DATA_RESOL FROM curs WHERE CURS=\?/,
  'legacy unchecked course detail SQL was removed');
assert.match(editionDetails, /AND ID_PREU = \?/);
assert.match(editionDetails, /LIMIT 2/);
assert.match(editionDetails, /\$stmt->fetch\(\) !== null \|\| \$stmt->errno !== 0/);

assert.match(storageGuard, /private const REQUIRED_TABLES/);
assert.match(storageGuard, /\$result->fetch_assoc\(\)/);
assert.match(storageGuard, /if \(\$row === null\)/);
assert.match(storageGuard, /if \(count\(\$seen\) !== count\(self::REQUIRED_TABLES\)\)/);
for (const table of ['respGrups', 'inscripcions', 'poblacions_validar',
  'group_enrollment_attempts', 'curs', 'preu', 'descomptes_grup', 'uc091_group_quote_snapshot']) {
  assert.ok(storageGuard.includes("'" + table + "'"), 'InnoDB guard must require ' + table);
}
assert.match(browser, /if \(jqXHR\.status === 409\)/);
assert.match(browser, /else if \(jqXHR\.status === 422\)/);
assert.match(browser, /function consultarAltaGrupConfirmada\(/);
assert.match(browser, /recuperar_confirmada: "1"/);
assert.match(browser, /No tornis a enviar-la/);
assert.match(browser, /requereixen una nova confirmació/);
assert.match(browser, /mostrarComprovacioAltaGrup\(/);
assert.ok(browser.includes("$('#modalLoading').modal('hide')"), 'loading modal closes on error');
assert.match(browser, /errorFunction\(jqXHR, textStatus, errorThrown/);
const groupFormStart = group.indexOf('public function mostraFormulariInscripcionsGrup(');
const groupFormEnd = group.indexOf('public function mostraFormulariDadesContacte(', groupFormStart);
assert.ok(groupFormStart >= 0 && groupFormEnd > groupFormStart);
const groupForm = group.slice(groupFormStart, groupFormEnd);
assert.match(groupForm, /\$this->preus = \[\]/);
assert.ok(groupForm.indexOf('$this->preus = []') < groupForm.indexOf('require_once'), 'stale tier reset must happen before DB load');
assert.match(groupForm, /UC118_GROUP_COURSE_NOT_AVAILABLE/);
assert.match(groupForm, /ctype_digit\(\(string\) \$idPreu\)/);
assert.match(groupForm, /WHERE ID_PREU = \?/);
assert.match(groupForm, /ORDER BY NUM_ALUMN_MIN, NUM_ALUMN_MAX, ID/);
assert.match(groupForm, /Uc118GroupCurrentPriceGuard::normalizeActiveTiers/);
assert.match(groupForm, /\$stmtGrupsPart->bind_param\('i', \$idPreu\)/);
assert.doesNotMatch(groupForm, /GROUP BY NUM_ALUMN_MIN, NUM_ALUMN_MAX/);
assert.doesNotMatch(groupForm, /SELECT preu FROM descomptes_grup WHERE ID_PREU=\?/);
assert.match(guard, /public static function normalizeActiveTiers\(array \$rows\): array/);
assert.match(guard, /UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS/);
const previewStart = group.indexOf('public function mostraResumDades(');
const previewEnd = group.indexOf('public function ', previewStart + 32);
assert.ok(previewStart >= 0 && previewEnd > previewStart);
const preview = group.slice(previewStart, previewEnd);
const selected = preview.indexOf('Uc118GroupCurrentPriceGuard::assertSelectedEdition(');
const current = preview.indexOf('$previewGuard->loadCurrent(');
const total = preview.indexOf('Uc118GroupCurrentPriceGuard::formatGroupTotal(');
const quoteId = preview.indexOf("$this->groupQuotedPriceId = $currentPreview['priceId']");
const quotedTier = preview.indexOf('$this->preus = [[');
const markup = preview.indexOf('$dadesCurs =');
assert.ok(selected >= 0 && selected < current && current < total
  && total < quoteId && quoteId < quotedTier && quotedTier < markup,
  'WEB summary must show a fresh edition price before making it confirmable');
assert.match(group, /private \$groupQuotedPriceId = null/);
assert.match(upload.slice(replay, reserve), /assertSamePriceId/);
assert.match(upload.slice(begin, insert), /assertSamePriceId/);
assert.match(guard, /public static function assertSamePriceId/);
assert.match(previewEndpoint, /if \(!\(\$descompteGrup instanceof DescompteGrup\)\)/);
assert.match(previewEndpoint, /http_response_code\(409\)/);
const academicMarkup = read('web/inc/Uc118GroupSummaryHtml.php');
const academicDisplay = previewEndpoint.indexOf('Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(');
const academicToken = previewEndpoint.indexOf('Uc118GroupPresentedQuoteGate::present(');
assert.ok(academicDisplay > previewEndpoint.indexOf('Uc118GroupEditionDetailsReader::read(')
  && academicDisplay < academicToken,
  'GET must show the authoritative academic edition before signing its bearer');
assert.match(academicMarkup, /substr_count\(\$html, \$old\) !== 1/);
assert.match(academicMarkup, /return str_replace\(\$old, \$new, \$html\)/);
assert.match(academicMarkup, /Inici del curs/);
assert.match(academicMarkup, /Final del curs/);
assert.match(academicMarkup, /Durada:/);
assert.match(academicMarkup, /Resolució:/);

assert.match(previewEndpoint, /http_response_code\(422\)/);
assert.match(previewEndpoint, /http_response_code\(503\)/);
assert.match(previewEndpoint, /Uc118GroupFormTransport::persistDraft\(serialize\(\$descompteGrup\)\)/);
const previewFail = browser.slice(browser.indexOf('requestPagina5.fail(function'), browser.indexOf('requestPagina5.fail(function') + 1050);
assert.match(previewFail, /jqXHR.status === 409/);
assert.match(previewFail, /jqXHR.status === 422/);
assert.match(previewFail, /pagina = 2/);
assert.match(previewFail, /pagina = 4/);
assert.match(guard, /public static function assertSelectedEdition/);
assert.match(guard, /public static function formatGroupTotal\(/);
assert.match(preview, /formatGroupTotal\(/);
assert.doesNotMatch(preview, /new Numero\(floatval\( floatval\(\$preuSenseDescompte\)/);
const totalEmail = upload.slice(upload.indexOf('$preuSenseDescompte = $numPreuSenseDescompte->obtenirNumero()'), upload.indexOf('/* ######################################################################### */', upload.indexOf('$preuSenseDescompte = $numPreuSenseDescompte->obtenirNumero()') + 80));
assert.equal((totalEmail.match(/formatGroupTotal\(/g) || []).length, 2, 'email commercial totals require integer cents');
assert.doesNotMatch(totalEmail, /floatval\(/);
assert.match(previewEndpoint, /UC118_GROUP_COURSE_NOT_AVAILABLE/);
assert.match(guard, /ESTAT NOT IN \('0','T'\)/);
assert.match(preview, /htmlspecialchars\(\(string\) \$dates, ENT_QUOTES, 'UTF-8'\)/);
assert.match(preview, /htmlspecialchars\(\(string\) \$conegut, ENT_QUOTES, 'UTF-8'\)/);
assert.match(preview, /\$datesVisuals/);
assert.match(preview, /\$conegutVisual/);
const hashBlock = group.slice(
  group.indexOf('private function groupEnrollmentPayloadHashes('),
  group.indexOf('public function consultarInscripcioConfirmada(')
);
assert.match(hashBlock, /is_int\(\$this->groupQuotedPriceId\)/);
assert.match(hashBlock, /uc118_quoted_price_id/);
assert.match(hashBlock, /hash\('sha256', serialize\(\$fields\)\)/);
assert.match(hashBlock, /\$legacyHash = hash\('sha256', serialize\(\$fields\)\)/);
assert.match(upload, /\[\$groupLegacyPayloadHash, \$groupPayloadHash\] = \$this->groupEnrollmentPayloadHashes\(/);
const recovery = group.slice(
  group.indexOf('public function consultarInscripcioConfirmada('),
  group.indexOf('private function groupRequireSmtpAccepted(')
);
assert.match(recovery, /\$this->groupEnrollmentPayloadHashes\(/);
assert.match(recovery, /\$this->groupEnrollmentCommittedToken\(/);
assert.match(recovery, /UC118_GROUP_RECOVERY_CONTEXT_INVALID/);
assert.doesNotMatch(recovery, /INSERT INTO|reserveIdPag\(|new MailSMTPComvive|commitTransaction\(/);
assert.ok(endpoint.indexOf("($_POST['recuperar_confirmada'] ?? null) === '1'") <
          endpoint.indexOf('Uc118GroupPresentedQuoteGate::verify('));
assert.match(endpoint, /http_response_code\(202\)/);
assert.match(browser, /recuperar_confirmada: "1"/);
assert.match(browser, /function consultarAltaGrupConfirmada\(/);
assert.match(upload, /\$completedGroupToken = \$this->groupEnrollmentCommittedToken\([\s\S]*?\$groupLegacyPayloadHash\s*\)/);
assert.match(upload, /\$completedAfterConflict = \$this->groupEnrollmentCommittedToken\([\s\S]*?\$groupLegacyPayloadHash\s*\)/);
const replayPolicy = group.slice(
  group.indexOf('private function groupEnrollmentCommittedToken('),
  group.indexOf('private function groupEnrollmentNotificationStatus(')
);
assert.match(replayPolicy, /\$legacyPayloadHash === null/);
assert.match(replayPolicy, /hash_equals\(\$previousHash, \(string\) \$legacyPayloadHash\)/);
assert.match(replayPolicy, /LIMIT 2/);
assert.match(replayPolicy, /\$stmt->num_rows !== 1/);
assert.match(replayPolicy, /UC087_GROUP_REPLAY_LOOKUP_UNAVAILABLE/);
assert.doesNotMatch(replayPolicy, /INSERT INTO|new MailSMTPComvive|reserveIdPag/);

assert.match(preview, /\$this->groupQuotedPriceId = \$currentPreview\['priceId'\]/);
assert.match(preview, /\$this->preus = \[\[/);
assert.match(preview, /\$this->preuSenseDescompte = new Numero\(\$basePreview\)/);
assert.match(preview, /Els imports s'han revisat per a l'edició seleccionada/);
assert.match(guard, /'priceId' => \$priceId/);
assert.match(guard, /public static function assertSamePriceId/);
assert.match(groupForm, /\$this->groupQuotedPriceId = null/);
// UC-118: membership/contact changes invalidate the exact offer shown.
const memberStart = group.indexOf('public function afegirDadesAlumne(');
const memberEnd = group.indexOf('private function groupQuoteFingerprint()', memberStart);
assert.ok(memberStart >= 0 && memberEnd > memberStart);
const memberMutation = group.slice(memberStart, memberEnd);
const appendMember = memberMutation.indexOf('$this->dadesGrup[] = ');
assert.ok(memberMutation.indexOf('UC118_GROUP_ENROLLMENT_ALREADY_COMMITTED') < appendMember);
assert.ok(memberMutation.indexOf('UC118_GROUP_DUPLICATE_MEMBER') < appendMember);
assert.ok(memberMutation.indexOf('Uc087StudentDocument::fromRequest') < appendMember);
assert.ok(appendMember >= 0 && appendMember < memberMutation.indexOf('$this->groupQuotedPriceId = null'));
assert.ok(appendMember < memberMutation.indexOf('$this->groupQuotedSnapshotHash = null'));
const contactStart = group.indexOf('public function mostraFormulariDadesCursIGrup(');
const contactBlock = group.slice(contactStart, contactStart + 600);
assert.match(contactBlock, /\$this->groupQuotedPriceId = null/);
assert.match(contactBlock, /\$this->groupQuotedSnapshotHash = null/);
assert.match(groupForm, /\$this->groupQuotedSnapshotHash = null/);
assert.match(group, /private function groupQuoteFingerprint\(\)/);
assert.match(preview, /\$this->groupQuotedSnapshotHash = \$this->groupQuoteFingerprint\(\)/);
const quoteAtEntry = location('$quoteFingerprintAtEntry = $this->groupQuoteFingerprint()');
const quoteCheck = location("throw new DomainException('UC118_GROUP_QUOTE_CHANGED')");
assert.ok(quoteAtEntry < replay && replay < quoteCheck && quoteCheck < reserve,
  'new registration must verify quote after completed replay and before side effects');
assert.match(endpoint, /UC118_GROUP_QUOTE_CHANGED/);
assert.match(addMemberEndpoint, /http_response_code\(409\)/);
assert.match(addMemberEndpoint, /http_response_code\(422\)/);
const addRequest = browser.indexOf('var afegirAlumne = $.ajax(');
const addDone = browser.indexOf('afegirAlumne.done(function(page)');
const clientAppend = browser.indexOf('dadesGrup[numAlumnesGrup] = participantPendent;', addRequest);
assert.ok(addRequest < addDone && addDone < clientAppend, 'client updates members only after ACK');
assert.match(browser.slice(addDone, clientAppend), /serverCount !== numAlumnesGrup \+ 1/);
assert.match(browser.slice(addDone, clientAppend), /page.trim\(\) === 'OK'/);
assert.match(browser, /tipus_document: tipusDocumentAlumneGrup/);
assert.match(browser, /pais_emissor_document: paisDocumentAlumneGrup/);
assert.match(addMemberEndpoint, /'tipus_document', 'pais_emissor_document'/);
const addFail = browser.slice(browser.indexOf('afegirAlumne.fail(function'),browser.indexOf('afegirAlumne.fail(function')+840);
assert.match(addFail, /jqXHR.status === 422/);
assert.match(addFail, /errorAfegirAlumneGrup/);
assert.doesNotMatch(addFail, /\$\.ajax\(/);
const courseAndGroup = group.slice(
  group.indexOf('public function mostraFormulariDadesCursIGrup('),
  group.indexOf('private function __buscarEdicions(')
);
const realMembers = courseAndGroup.indexOf('$numAlumnes = count($this->dadesGrup)');
const shownMembers = courseAndGroup.indexOf("id='num-alumnes'");
assert.ok(realMembers >= 0 && shownMembers > realMembers, 'page 4 count must derive from actual session members');
const page4Ack = browser.slice(
  browser.indexOf('requestPagina4.done(function(page)'),
  browser.indexOf('requestPagina4.fail(function')
);
assert.match(page4Ack, /recompteParticipantsGrup\(page, 'staged'\)/);
assert.match(page4Ack, /if \(serverCount === null \|\| serverCount < numAlumnesGrup\)/);
assert.match(page4Ack, /numAlumnesGrup = serverCount/);
assert.match(page4Ack, /grupParticipantsPerRevisar = false/);
assert.match(group, /groupParticipantCountMarker\('staged'\)/);
assert.match(group, /groupParticipantCountMarker\('initialized'\)/);
const uncertainAdd = browser.slice(
  browser.indexOf('afegirAlumne.fail(function'),
  browser.indexOf('afegirAlumne.fail(function') + 1400
);
assert.match(uncertainAdd, /errorAfegirAlumneGrup/);
assert.match(browser, /function errorConsultaGrup\(/);
assert.match(browser, /grupParticipantsPerRevisar = true/);
assert.doesNotMatch(uncertainAdd, /\$\.ajax\(/);
// GET -> explicit user confirmation -> POST must happen before any enrollment effects.
const presented = read('web/inc/Uc118GroupPresentedQuoteGate.php');
assert.match(presented, /private const TTL_SECONDS = 900;/);
assert.match(presented, /public static function fingerprint\(/);
assert.match(presented, /'academic' => \[/);
const getAcademic = previewEndpoint.indexOf('Uc118GroupEditionDetailsReader::read(');
const getBearer = previewEndpoint.indexOf('Uc118GroupPresentedQuoteGate::present(');
assert.ok(getAcademic >= 0 && getAcademic < getBearer,
  'GET must read academic edition before presenting bearer');
const postAcademic = endpoint.indexOf('Uc118GroupEditionDetailsReader::read(');
const postBearer = endpoint.indexOf('Uc118GroupPresentedQuoteGate::verify(');
assert.ok(postAcademic >= 0 && postAcademic < postBearer,
  'POST must reread academic edition before validating previous GET');
const writerAcademic = upload.indexOf('Uc118GroupEditionDetailsReader::read(');
const writerBearer = upload.indexOf('Uc118GroupPresentedQuoteGate::verify(');
assert.ok(writerAcademic >= 0 && writerAcademic < writerBearer && writerBearer < reserve,
  'writer must independently check academic bearer before IDPAG');
assert.match(endpoint, /\$uc091Handoff\['uc118_quote_token'\]/);
assert.match(upload.slice(writerAcademic, reserve), /\$uc091Handoff\['uc118_quote_token'\]/);
assert.match(presented, /self::assertMethod\('GET'\)/);
assert.match(presented, /self::assertMethod\('POST'\)/);
assert.match(presented, /'token_sha256' => hash\('sha256', \$token\)/);
assert.match(group, /public function obtenirEmpremtaOfertaGrup\(\): string/);
assert.match(group, /id='uc118_confirmar_oferta'/);
assert.ok(previewEndpoint.indexOf('Uc118GroupPresentedQuoteGate::present(') >
          previewEndpoint.indexOf('mostraResumDades('));
assert.ok(endpoint.indexOf('Uc118GroupPresentedQuoteGate::verify(') <
          endpoint.indexOf('->enviarDades('));
assert.ok(endpoint.indexOf('Uc118GroupPresentedQuoteGate::verify(') >
          endpoint.indexOf('hash_equals($expectedCsrf, $providedCsrf)'));
assert.match(browser, /quote_token: uc118QuoteToken/);
assert.match(browser, /confirmacio_oferta: "1"/);
assert.match(endpoint, /UC118_GROUP_PRESENTATION_REQUIRED/);
assert.match(upload, /if \(\$uc118PresentedQuoteVerified !== true\)/);
// UC118+UC091 integration: a raw boolean cannot bypass the signed
// presentation evidence and its separate frozen commercial digest.
assert.match(endpoint, /->enviarDades\(\s*\$comentaris,\s*\$mailing,\s*\$tipusInsc,\s*true,\s*\$uc091Handoff\s*\)/);
assert.ok(endpoint.indexOf('Uc118Uc091GroupHandoff::verifyPost(') <
          endpoint.indexOf('->enviarDades('));
assert.match(group, /Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects\(/);
const preEffects = upload.indexOf('Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects(');
const dbIngress = upload.indexOf('new ConnexioBBDDSTMT()');
assert.ok(preEffects >= 0 && preEffects < dbIngress,
          'signed evidence must be verified before opening the legacy DB');
assert.ok(upload.indexOf('Uc118Uc091GroupHandoff::stageBeforeCommit(') <
          upload.indexOf('$connexio->commitTransaction()'));
assert.match(group, /uc091_group_quote_snapshot/);
assert.match(previewEndpoint, /Uc118Uc091GroupHandoff::present\(/);
assert.match(browser, /uc091_quote_token: uc091QuoteToken/);
const tierScope = read('web/inc/Uc118GroupTierScopeGuard.php');
const quoteReader = read('web/inc/Uc091GroupTierQuoteReader.php');
const quotePolicy = read('web/inc/Uc091GroupTierQuotePolicy.php');
assert.match(guard, /SELECT ID_PREU, HORES FROM curs/);
assert.match(guard, /SELECT CURS, MES, NUM_ALUMN_MIN/);
assert.match(guard, /Uc118GroupTierScopeGuard::assertApplicable\(/);
assert.match(quoteReader, /SELECT c.ID_PREU, c.HORES, p.IMPORT/);
assert.match(quoteReader, /SELECT ID_PREU, CURS, MES, NUM_ALUMN_MIN/);
assert.match(quoteReader, /'course' => \$courseCode, 'edition' => \$month/);
assert.match(quotePolicy, /Uc118GroupTierScopeGuard::assertApplicable\(/);
assert.match(quotePolicy, /\$pricing\['tier_scope_curs'\]/);
assert.match(quotePolicy, /\$pricing\['tier_scope_mes'\]/);
assert.match(tierScope, /UC118_GROUP_TIER_SCOPE_MISMATCH/);
assert.doesNotMatch(tierScope, /ORDER BY|UPDATE |INSERT /);
const uc091Handoff = read('web/inc/Uc118Uc091GroupHandoff.php');
assert.match(uc091Handoff, /static function assertVerifiedBeforeEffects\(/);
assert.match(uc091Handoff, /Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary\(/);
assert.doesNotMatch(uc091Handoff, /'secret' => \$secret/);
// The real UC107 500-member cap is stricter than the pure UC091 reader and
// forbids mutating the session before returning HTTP 422.
const memberAppend = group.slice(
  group.indexOf('public function afegirDadesAlumne('),
  group.indexOf('private function groupQuoteFingerprint(')
);
assert.match(memberAppend, /count\(\$this->dadesGrup\) >= 500/);
assert.ok(memberAppend.indexOf("UC118_GROUP_MEMBER_LIMIT_EXCEEDED") <
          memberAppend.indexOf('$this->dadesGrup[]'));
assert.match(upload.slice(0, upload.indexOf('new ConnexioBBDDSTMT()')),
             /UC118_GROUP_MEMBER_LIMIT_EXCEEDED/);
assert.match(addMemberEndpoint, /UC118_GROUP_MEMBER_LIMIT_EXCEEDED/);
assert.match(previewEndpoint, /UC118_GROUP_MEMBER_LIMIT_EXCEEDED/);
assert.match(endpoint, /UC118_GROUP_MEMBER_LIMIT_EXCEEDED/);
assert.match(browser, /includes\('500 participants'\)/);
console.log('UC-118 and UC-091 frozen WEB quote source contract PASS (static, no DB/SMTP)');
