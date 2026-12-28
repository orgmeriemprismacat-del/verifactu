'use strict';
/*
 * Contractes estàtics de Consulta alumne DEV.
 * Sense dades privades, autenticació real, MySQL, PHP HTTP ni navegador.
 * Executar: node intranet/tests/consulta-alumne-dev-seguretat.test.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const source = {
  page: read('app/pages/alumnes-mostrar-alumne.php'),
  boundary: read('app/IntranetStudentConsultationAccess.php'),
  endpoint: read('app/ajax/alumnes/consulta.php'),
  gateway: read('public/ajax/alumnes/consulta.php'),
  client: read('public/js/alumnes-mostrar-alumne.js'),
  legacy: read('app/Intranet.php'),
  listReader: read('app/IntranetStudentListReader.php'),
  academicReader: read('app/IntranetEnrollmentAcademicReader.php'),
  academicFields: read('app/IntranetConsultaInformacioFields.php'),
  academicEdit: read('app/IntranetConsultaInformacioEdit.php'),
  courseNavigation: read('app/IntranetEnrollmentCourseNavigation.php'),
  personalEditor: read('app/IntranetStudentPersonalEditor.php'),
  kindReader: read('app/IntranetEnrollmentKindReader.php'),
  methodFilter: read('app/IntranetStudentPaymentMethodFilter.php'),
  sifClient: read('app/SifInternalApiClient.php'),
  searchReader: read('app/IntranetStudentSearchReader.php'),
  notesReader: read('app/IntranetStudentNotesReader.php'),
  notesWriter: read('app/IntranetStudentNotesWriter.php'),
  history: read('app/IntranetEnrollmentEconomicHistory.php'),
};
let count = 0;
function check(value, why) {
  assert.ok(value, why);
  count++;
}
check(source.gateway.includes('IntranetPublicBoundary::enforce(__FILE__)'), 'Gateway validates host/path/DocumentRoot');
check(source.gateway.includes("'/app/ajax/alumnes/consulta.php'"), 'Gateway is fixed');
check(source.page.includes('csrf-token-alumne-consulta'), 'Page supplies scoped CSRF');
check(source.page.includes('IntranetMutationCsrf::token('), 'Server issues scoped CSRF');
check(/src="\/js\/alumnes-mostrar-alumne\.js\?ver=qa-[^"]+outline-row-wallet-acl-20261228-balances[^"]*-wallet-v3-flow[^"]*"/.test(source.page), 'Page uses new cache-busted JS');
check(/href="\/css\/alumnes-mostrar-alumne\.css\?ver=qa-[^"]+outline-row-wallet-acl-20261228-balances[^"]*-wallet-v3-flow[^"]*"/.test(source.page), 'Page uses matched cache-busted CSS');
check(!source.page.includes("getenv('SIF_COURSE_CHANGE_UI_ENABLED')"), 'Page does not attach course-change JS');
check(!source.page.includes("getenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED')"), 'Page does not attach cancellation JS');
check(source.boundary.includes("SIF_ENV") && source.boundary.includes("'development'"), 'Backend limited to DEV');
check(source.boundary.includes('assertCanView($user, self::ROUTE)'), 'RBAC read validated');
check(source.boundary.includes("assertUsernameRoute($actor, self::ROUTE, 'WRITE')"), 'Normalized WRITE checked');
check(source.boundary.includes("'SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2'"), 'Legacy WRITE checked');
check(source.boundary.includes("IntranetMutationCsrf::assertValid(self::CSRF_SCOPE"), 'POST requires token');
check(source.boundary.includes("'canvi-curs'") && source.boundary.includes("'donar-baixa'"), 'Lifecycle controls removed server-side');
check(source.boundary.includes('DOMDocument') && source.boundary.includes('sanitizeNode('), 'Source HTML sanitized');
check(source.boundary.includes('cns-informacio') && source.boundary.includes('modalConsultaInformacio') &&
    source.boundary.includes('cns-academic-enrollment') &&
    source.boundary.includes('info-academic-') &&
    source.boundary.includes("if ($view === 'student'"),
    'Server replaces original information control only for the student view and strips legacy modal');
check(source.boundary.includes("$class === 'editar-apartat'"), 'Server strips general personal-edit buttons');
check(source.endpoint.includes("$getActions = ['page']"), 'Only the public skeleton is loaded by GET');
check(source.endpoint.includes("$postReadActions = ['search', 'list', 'student', 'notes', 'enrollment_academic', 'personal_fields', 'identity_fields', 'identity_preview', 'identity_projection_fields', 'identity_projection_preview', 'enrollment_kind', 'refund_summary', 'economic_history', 'enrollment_invoices', 'course_change_context', 'course_change_target', 'course_change_preview', 'cancellation_context', 'withdrawal_transfer_options', 'withdrawal_transfer_preview', 'enrollment_campus', 'wallet_summary', 'wallet_intake_list', 'wallet_intake_preview', 'wallet_transfer_preview', 'wallet_transfer_draft']"), 'Personal-data searches, lists, students and notes are READ-only POST');
check(source.endpoint.includes("$write = $method === 'POST' && in_array($action, $postActions, true)"),
    'List read-only POST does not require WRITE ACL');
check(source.endpoint.includes("in_array($action, $postReadActions, true)") &&
    source.endpoint.includes("IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE"),
    'All read-only POST actions enforce CSRF without WRITE');
check(source.endpoint.includes("$input = $body(6000)") &&
    source.endpoint.includes("$hasExactFields($input, ['filters'])"),
    'Search POST validates bounded filter object');
check(source.endpoint.includes("$input = $body(3000)") &&
    source.endpoint.includes("$hasExactFields($input, ['dni', 'cercaPer'])"),
    'Student POST validates bounded document and label');
check(source.endpoint.includes("$input = $body(1000)") &&
    source.endpoint.includes("$hasExactFields($input, ['dni'])"),
    'Notes POST validates one document only');
check(source.endpoint.includes("$input = $body(85000)") &&
    source.endpoint.includes("$hasExactFields($input, ['ids', 'orderBy', 'asc'])"),
    'List POST validates bounded JSON input');
check(source.client.includes("function read(action, data, background)") &&
    source.client.includes("url: api + '?action=' + encodeURIComponent(action)") &&
    source.client.includes("method: 'POST'") &&
    source.client.includes("data: JSON.stringify(data)"),
    'Client transports private search, list, student and note data in POST JSON body');
check(!/request\('(search|list|student|notes)'/.test(source.client) &&
    !source.endpoint.includes("$_GET['dni']") && !source.endpoint.includes("$_GET['filters']"),
    'Sensitive identifiers and search fields are not passed as URL queries');
check(!source.endpoint.includes("if ($action === 'enrollment')") && !source.endpoint.includes('modalConsultaInformacio_resultatCerca('),
    'Full legacy enrollment detail cannot be called');
check(source.endpoint.includes("if ($action === 'enrollment_academic')") &&
    source.endpoint.includes("$hasExactFields($input, ['id', 'dni'])") &&
    source.endpoint.includes('IntranetEnrollmentAcademicReader::read($id, $dni,'),
    'Academic detail requires validated ID and selected DNI');
const modalRead = source.academicReader.slice(source.academicReader.indexOf('public static function read('),
    source.academicReader.indexOf('public static function readCancellationContext('));
check(source.academicFields.includes('WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2') &&
    modalRead.includes('$fields::enrollmentSql(') &&
    modalRead.includes("self::rows($web, $enrollmentSql, 'is', [$id, $dni])") &&
    modalRead.includes('count($enrollments) !== 1') &&
    modalRead.includes('sameEnrollment($e,$fresh[0])'),
    'Academic query requires exact student enrollment membership');
check(!/A_PAGAR|FACTURA_RELACIONADA|openssl_encrypt|keyEncriptar|SifInternalApiClient|ConnexioMoodleAntic|\b(?:INSERT INTO|UPDATE inscripcions|DELETE FROM)\b/.test(source.academicReader) && source.academicReader.includes('IDPAG') && source.academicReader.includes('SIF.') && source.academicReader.includes('readCancellationContext'),
    'Academic detail has no independent price calculations or writers; IDPAG only supports scoped PAY cancellation checks');
check(source.academicFields.includes("SELECT id FROM mdl_course WHERE BINARY shortname=BINARY ? LIMIT 2") &&
    source.academicFields.includes("SELECT id FROM mdl_user WHERE BINARY username=BINARY ? AND deleted=0 LIMIT 2") &&
    source.academicFields.includes("USUARI AS MOODLE_USERNAME") &&
    source.academicFields.includes('mdl_user_enrolments') && source.academicFields.includes('mdl_grade_grades') &&
    source.academicFields.includes('NOT (BINARY DNI <=> BINARY ?) LIMIT 1') &&
    source.academicReader.includes('IntranetConsultaInformacioFields::MOODLE_MEMBERSHIP_SQL') &&
    source.academicReader.includes("self::readCampus($code.$e['Grup'],$verified?($e['MOODLE_USERNAME']??null):null)") &&
    source.academicReader.includes('restrictCampus($campus,'),
    'Campus identifiers resolved from the selected enrollment only');
check(source.academicReader.includes("return ['status' => 'unavailable']") &&
    source.academicReader.includes("No s’ha pogut consultar el Moodle") &&
    source.academicReader.includes("referrerpolicy=\"no-referrer\""),
    'Campus lookup failure preserves the academic page and links do not leak referrer');
check(source.courseNavigation.includes("https://campus.prisma.cat") &&
    !source.courseNavigation.includes("https://intranet.prisma.cat") &&
    source.courseNavigation.includes("self::positiveId(") &&
    source.courseNavigation.includes("'Dades del curs a la intranet', 'icon' => 'fas fa-book', 'url' => null"),
    'Only validated IDs and fixed campus links; no fallback to production intranet');
check(source.academicReader.includes("IntranetEnrollmentCourseNavigation::timing(") &&
    source.academicReader.includes("'NOM' => 'NOM', 'COGNOMS' => 'COGNOMS'"),
    'Course timing and distinct name/surname fields retained');
check(source.academicReader.includes('ENT_QUOTES | ENT_SUBSTITUTE') &&
    source.academicReader.includes('self::escape($fields[$label])') &&
    source.academicReader.includes('self::escape($title)'),
    'All values rendered as escaped text');
check(source.page.includes('id="prisma-modal-academic-enrollment"') &&
    !source.page.includes('id="modalConsultaInformacio"') &&
    source.academicReader.includes('prisma-academic-payment-pending'),
    'Independent modal with payment section explicitly pending');
check(source.endpoint.includes("'add_note', 'hide_note'"), 'Bounded POST actions');
check(source.endpoint.includes("$hasExactFields = static function") && source.endpoint.includes("array_diff(array_keys($input), $expected) === []"), 'JSON notes payload has exact keys in any order');
check(source.endpoint.includes('IntranetStudentNotesWriter::add($dni,$note,$actor)') &&
    source.notesWriter.includes('IntranetStudentNotesReader::withStudent($dni') &&
    source.notesReader.includes('SELECT ID FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? LIMIT 1') &&
    source.notesWriter.includes('INSERT INTO aobservacions (dni, observacio, data, qui, VISIBLE) VALUES (?, ?, CURRENT_DATE, ?, 1)'), 'Observations insert verifies WEB and preserves GESTIO fields');
check(source.endpoint.includes('IntranetStudentNotesWriter::hide($id,$dni)') &&
    source.notesWriter.includes('UPDATE aobservacions SET VISIBLE = 0 WHERE ID = ? AND BINARY DNI = BINARY ? AND VISIBLE = 1'), 'Hide note atomically binds both ID and exact DNI');
check((source.notesWriter.match(/\$stmt->rowCount\(\)!==1/g) || []).length === 2, 'Both note writes verify exactly one affected row');
check(!source.endpoint.includes('afegirObservacioGeneral_resultatCerca(') &&
    !source.endpoint.includes('amagarObservacioGeneral_resultatCerca('), 'No unchecked legacy note writers from the new adapter');
check(!source.endpoint.includes("if ($action === 'contact')") && !source.endpoint.includes('UPDATE inscripcions SET') &&
    source.endpoint.includes("$postActions = ['add_note', 'hide_note', 'personal_save', 'identity_save', 'identity_projection_save', 'terms_preview', 'terms_confirm', 'payer_v2', 'cancellation_command', 'withdrawal_transfer_confirm', 'wallet_intake_confirm', 'wallet_transfer_confirm', 'wallet_transfer_recover']"),
    'Explicit allowlist of authorized adapter commands, not the legacy writer');
check(source.endpoint.includes("if ($action === 'personal_fields')") &&
    source.endpoint.includes('IntranetStudentConsultationAccess::requireEditPermission($user)') &&
    source.endpoint.includes("$hasExactFields($input, ['scope', 'id', 'dni'])"),
    'Editor snapshot is authorized and uses exact scope, row and DNI');
check(source.endpoint.includes("$auditedEnrollment?['scope','id','dni','changes','edit_token']:['scope','id','dni','changes']") &&
    source.endpoint.includes("$hasExactFields($input,$expected)") &&
    source.endpoint.includes("($input['scope']??null)==='enrollment'") &&
    source.endpoint.includes("IntranetConsultaInformacioEdit::save($actor,$id,$dni,$input['changes'],$input['edit_token'])") &&
    source.academicEdit.includes('hash_equals(self::anchor(') &&
    source.endpoint.includes("IntranetStudentPersonalEditor::save($input['scope'], $id, $dni, $input['changes'])"),
    'Personal save strictly validates keys and delegates to bounded editor');
check(source.personalEditor.includes("'nom' => ['NOM', 'Nom', 50") &&
    source.personalEditor.includes("'cognoms' => ['COGNOMS', 'Cognoms', 50") &&
    source.personalEditor.includes("array_slice(self::FIELDS, 0, 8, true)"),
    'Independent name and surname, eight general fields and two additional enrollment notes');
check(!/\['(?:CORREU|DNI|A_PAGAR|PAGAMENT|IDPAG|FACTURA_RELACIONADA|DATA_BAIXA|INSC CURS|CERTIFICAT|GENERAT)'/.test(source.personalEditor),
    'No sensitive identity, payment, lifecycle or certificate field in editable allowlist');
check(source.personalEditor.includes('WHERE i.ID = ? AND i.DNI = ?') &&
    source.personalEditor.includes('newer.ID IS NULL') &&
    source.personalEditor.includes('newer.ID > i.ID') &&
    source.legacy.includes('WHERE DNI = ? ORDER BY DATA_INSC DESC, ID DESC LIMIT 1'),
    'General editor atomically targets same latest row as original view');
check(source.personalEditor.includes('BINARY CONVERT(') &&
    source.personalEditor.includes('USING utf8mb4) <=> BINARY ?') &&
    source.personalEditor.includes('$stmt->affected_rows !== 1') &&
    source.personalEditor.includes('STRICT_ALL_TABLES'),
    'Null-safe byte-exact optimistic concurrency with checked affected rows');
check(source.personalEditor.includes("iconv('UTF-8', 'Windows-1252'") &&
    source.personalEditor.includes("iconv('Windows-1252', 'UTF-8'") &&
    source.personalEditor.includes('strpbrk($value'),
    'Legacy encoding and unsafe markup rejected before writing');
check(source.boundary.includes('prisma-edit-general') &&
    source.academicReader.includes('prisma-edit-enrollment') &&
    source.academicReader.includes('prisma-academic-field-'),
    'Distinct safe edit controls in both original sections');
check(source.endpoint.includes("($method === 'GET' && !in_array($action, $getActions, true))"), 'GET/POST separation');
check(source.endpoint.includes("($method === 'POST' && !in_array($action, array_merge($postReadActions, $postActions), true))"),
    'POST/GET separation supports only approved read and write actions');
check(source.endpoint.includes('IntranetStudentSearchReader::matching($web,$field,$value)') &&
    source.searchReader.includes('SELECT `DNI` FROM `inscripcions` WHERE `') &&
    source.searchReader.includes('GROUP BY `DNI`, BINARY `DNI`') &&
    source.searchReader.includes('LIKE ?') && source.searchReader.includes("self::COLUMNS[$field]") &&
    source.searchReader.includes("bind_param('s',$term)") &&
    source.searchReader.includes("self::predicate($field),'%'.$value.'%'") &&
    source.searchReader.includes('$seen!==(int)$stmt->num_rows'),
    'Original LIKE predicates use an allowlist, bound values and complete read');
check(source.endpoint.includes('IntranetStudentListReader::render(IntranetStudentListReader::read($ids),$order,$asc)'), 'Native escaped student chooser reused');
const originalListStart = source.legacy.indexOf('public function mostrarTaulaUsuaris_Alumnes(');
const originalListEnd = source.legacy.indexOf('public function mostrarTaulaUsuaris2_Alumnes(', originalListStart);
const originalList = source.legacy.slice(originalListStart, originalListEnd);
check(originalListStart >= 0 && originalListEnd > originalListStart
    && originalList.includes('IntranetStudentListReader::read($vectDni)')
    && !originalList.includes('buscaNomCogInscOrd'),
    'Original list delegates only its DB read to the batch adapter');
check(source.listReader.includes('BATCH_SIZE = 200') &&
    source.listReader.includes('array_chunk($ids, self::BATCH_SIZE)') &&
    source.listReader.includes("str_repeat('s', count($batch)), ...$batch"),
    'Bound document identifiers fetched in bounded batches');
check(source.listReader.includes('e.DNI IN (') &&
    source.listReader.includes('ORDER BY i.DATA_INSC ASC,i.ID ASC LIMIT 1') &&
    source.listReader.includes("(string)($nom??''),(string)($cog??'')"),
    'Original earliest enrollment, stable tie and blank names for a missing DNI');
check(source.listReader.includes('BINARY i.DNI=BINARY e.DNI') &&
    source.listReader.includes('$seen!==(int)$stmt->num_rows') &&
    source.listReader.includes('$byDocument[\'dni:\'.(string)$dni]'),
    'Exact identity mapping and complete fetch protect correct identity mapping');
check(source.endpoint.includes('mostrarInformacioUsuari_Alumnes'), 'Original student view reused');
const studentStart = source.legacy.indexOf('public function mostrarInformacioUsuari_Alumnes(');
const studentEnd = source.legacy.indexOf('private function __mostrarDadesPersonals_resultatCerca(', studentStart);
const studentRenderer = source.legacy.slice(studentStart, studentEnd);
check(studentStart !== -1 && studentEnd > studentStart
    && studentRenderer.includes('if ($stmt->num_rows() !== 1)')
    && studentRenderer.includes("throw new RuntimeException('Alumne no trobat', 404)")
    && studentRenderer.includes('if ($stmt->fetch() !== true)'),
    'Student details reject unknown DNI before rendering any personal data');
check(!source.client.includes('showEnrollment(') && !source.client.includes("#resultats-cerca .cns-informacio") &&
    source.client.includes("#resultats-cerca .cns-academic-enrollment") &&
    source.client.includes("(kindOnly ? 'enrollment_kind' : 'enrollment_academic'), { id: id, dni: dni })"),
    'Only the isolated academic modal can be opened');
check(source.client.includes('version !== academicDetailVersion') &&
    source.client.includes('navigation !== navigationVersion || currentDni !== dni') &&
    source.client.includes('cancelPending(academicDetailRequest)') &&
    source.client.includes('closeAcademicDetail();'),
    'Academic response cannot populate another student or closed modal');
check(source.endpoint.includes('IntranetStudentNotesReader::read($dni)') &&
    source.notesReader.includes('WHERE DNI=? AND BINARY DNI=BINARY ? AND VISIBLE=1') &&
    source.notesReader.includes('ORDER BY data DESC,ID DESC LIMIT 1001') &&
    source.notesReader.includes("self::SQL,'ss',[$dni,$dni]") &&
    source.notesReader.includes("ENT_QUOTES|ENT_SUBSTITUTE") &&
    source.notesReader.includes('Alumne no trobat'), 'Native visible notes use exact DNI, bounded read and escaping');
check(!source.client.includes("write('contact'") && !source.client.includes('startContactEdit(') &&
    source.client.includes("var payload = {scope: context.scope, id: context.id, dni: context.dni, changes: changes};") &&
    source.client.includes("if (context.scope === 'enrollment' && context.editToken) payload.edit_token = context.editToken;") &&
    source.client.includes("write('personal_save', payload)") &&
    source.client.includes("read('personal_fields', {scope: scope, id: id, dni: context.dni})"),
    'Only new authorized POST editor is available');
check(source.client.includes("var personalSaveInFlight = false;") &&
    source.client.includes("personalEditor === context && currentDni === context.dni") &&
    source.client.includes("navigationVersion === context.navigation") &&
    source.client.includes("cancelPending(personalReadRequest)") &&
    source.client.includes("context.conflict"),
    'Personal edit requests are scoped to current navigation and prevent duplicate or stale writes');
check(source.client.includes("changes[field.key] = {old: field.old, value: value}") &&
    source.client.includes(".val(certificateAction || appendOnly || field.value === null ? '' : field.value)") &&
    source.client.includes('field.appendOnly || field.old === null') &&
    source.personalEditor.includes('appendCertificateNote($old,$value)'),
    'Only changed fields sent, original bytes retained, no HTML interpolation');
check(!/guardarDadesPagament_|guardarEnviarDadesPagament_|confirmacioBaixa|registrarPagament|registerPayment\s*\(/.test(source.endpoint), 'No fiscal or lifecycle writer in adapter');
check(!/guardarDadesPagament_|guardarEnviarDadesPagament_|confirmacioBaixa|registrarPagament|registerPayment\s*\(/.test(source.client), 'Client never calls legacy fiscal writer');
check(!/\.on\(['"]click['"],\s*['"][^'"]*(?:canvi-curs|donar-baixa)/.test(source.client), 'Client never handles lifecycle actions');
check(source.client.includes('csrf-token-alumne-consulta') && source.client.includes("'X-CSRF-Token': csrf"), 'Client note mutation token');
check(source.client.includes('$(document).trigger(\'prisma:alumne:loaded\''), 'Existing student-loaded integration hook retained');
check(source.client.includes('var navigationVersion = 0;') && source.client.includes('nextNavigation()'), 'Navigation invalidates prior student/search AJAX responses');
check(source.client.includes('cancelPending(searchRequest)') && source.client.includes('cancelPending(viewRequest)'), 'Older search and student XHR are aborted');
check(source.client.includes("on('click', '#eliminar-filtres'") && source.client.includes("history.replaceState(null, '', window.location.pathname + window.location.search)"), 'Clearing filters invalidates navigation and URL selection');
check(source.client.includes('cancelPending(notesRequest)') && source.client.includes('version !== navigationVersion || currentDni !== dni'), 'Old notes cannot render under a different student');
check(source.client.includes('var noteMutationInFlight = false;') &&
    source.client.includes('return noteReadOnly || noteMutationInFlight || noteReadPending || noteReadFailed || noteUncertain;') &&
    source.client.includes('if (noteActionsBlocked() || !canEdit || personalEditor) return;') &&
    source.client.includes('if (!canEdit || noteActionsBlocked() || personalEditor'),
    'Observation add and hide share a single in-flight mutation guard');
check((source.client.match(/noteMutationInFlight = false;/g) || []).length >= 3 &&
    (source.client.match(/\.always\(function \(\)/g) || []).length >= 2,
    'Observation locks released when AJAX settles');
check((source.client.match(/if \(currentDni !== dni\) return;/g) || []).length >= 4, 'Note write completions never refresh another student');
const invoiceClick=source.client.slice(source.client.indexOf("function openEnrollmentInvoices("),
    source.client.indexOf("function economicHistoryPanel("));
check(invoiceClick.includes("var fullPage = $('meta[name=\"prisma-uc007-invoice-entry\"]').length") &&
    invoiceClick.includes("window.location.assign('/alumnes/factura/#/enrollment/' + id)") &&
    invoiceClick.includes("if (!queryReady && $('meta[name=\"prisma-enrollment-invoices\"]').attr('content') !== '1')") &&
    invoiceClick.includes("var queryReady = $('meta[name=\"prisma-uc007-query\"]').attr('content') === '1'") &&
    invoiceClick.includes("economicHistoryPanel(body, true, queryReady).load()") &&
    invoiceClick.includes("navigationAllowed()) openEnrollmentInvoices(id)") &&
    source.client.includes("openEnrollmentInvoices(match[1])") &&
    source.client.includes("read(invoicesOnly?'enrollment_invoices':'economic_history',{id:id,dni:student})") &&
    source.history.includes("getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'") &&
    source.history.includes("getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'") &&
    source.history.includes('WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2'),
    'Invoice page gate and isolated read-only fallback both preserve enrollment scope');
check(source.client.includes('chars.slice(0, 399)') && source.client.includes('chars.length > 400'),
    'Search display label respects the backend Unicode length without truncating filters');
check(source.endpoint.includes('IntranetStudentPaymentMethodFilter::read($user,$paymentMethod,$ids)') &&
    source.endpoint.includes('array_intersect($ids,$values)') &&
    source.endpoint.includes('count($ids ?? []) > 2000'),
    'Payment search is intersected by DNI with other original filters and final result is bounded');
check(!source.endpoint.includes('JOIN factures f') &&
    source.methodFilter.includes("array_chunk($candidates,200)") &&
    source.methodFilter.includes('array_chunk(array_keys($rows),500)') &&
    source.methodFilter.includes('count($result)>2000'),
    'Scoped search batches enrollments and global search counts distinct students');
check(source.methodFilter.includes("while ($after !== null)") &&
    source.methodFilter.includes("self::rows($db,'ID',$page['matches'])"),
    'Standalone method search pages until candidate exhaustion');
check(source.boundary.includes('IntranetStudentPaymentMethodFilter::OPTIONS') &&
    source.boundary.includes('createTextNode($label)'),
    'Original dropdown retains old options and adds escaped SIF choices');
check(source.sifClient.includes("'ATTRIBUTED_AND_VERIFIED_LEGACY'") &&
    source.sifClient.includes("pay-dev.prisma.cat") &&
    source.sifClient.includes("Hi ha pagaments pendents de conciliar"),
    'SIF transport distinguishes reconciliation from successful empty evidence');

check(source.endpoint.includes("if ($action === 'enrollment_kind')") &&
    source.endpoint.includes('IntranetEnrollmentKindReader::read($id, $dni, static function') &&
    source.endpoint.includes('readGiftRedemptionEvidence($actorId, $roles, $enrollment, $gift)') &&
    source.kindReader.includes('WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2'),
    'Kind modal binds enrollment ID and DNI under READ/CSRF');
check(source.boundary.includes("data-enrollment-id") &&
    source.boundary.includes("'enrollment-kind-' . $id") &&
    source.legacy.includes("data-enrollment-id='\".(int) $id."),
    'Type icon carries actual enrollment ID rather than IDPAG or gift ID');
check(source.client.includes("(kindOnly ? 'enrollment_kind' : 'enrollment_academic'), { id: id, dni: dni })") &&
    source.client.includes("openAcademicDetail(match[1], true)") &&
    source.client.includes("academicEnrollmentId = (kindOnly || cancellationOnly) ? '' : id"),
    'Type detail uses isolated read-only modal and cannot open personal editing');
check(source.kindReader.includes("INNER JOIN regal r ON r.USAT = i.ID") &&
    !source.kindReader.includes('r.ID = i.ID') &&
    source.kindReader.includes('CASE WHEN CHAR_LENGTH(r.CODI) >= 8 THEN RIGHT(r.CODI, 4) ELSE NULL END AS CODE_SUFFIX'),
    'Gift relation by consumed enrollment and only masked code selected');
check(source.kindReader.includes("INNER JOIN inscripcions m ON m.IDPAG = i.IDPAG") &&
    source.kindReader.includes("i.TIPUS_INSC = ? AND i.IDPAG > 0") &&
    source.kindReader.includes('self::validateMembers($root, $members)') &&
    source.kindReader.includes('self::edition($m) !== self::edition($root)') &&
    source.kindReader.includes('count($contacts) !== 1'),
    'PACK and GRUP fail closed for inconsistent membership and ambiguous/missing responsible');
check(source.kindReader.includes("LEFT JOIN curs c ON c.ID_CURS = CONCAT(m.ANY, m.CURS, m.MES)") &&
    !source.kindReader.includes('FROM packs') &&
    !source.kindReader.includes('pag_observacions'),
    'Actual academic enrollment courses, no current pack catalog or payment notes');
check(source.kindReader.includes('ENT_QUOTES | ENT_SUBSTITUTE') &&
    !/\b(?:INSERT INTO|UPDATE inscripcions|DELETE FROM)\b/.test(source.kindReader),
    'Type modal renders escaped read-only data');
check(source.personalEditor.includes('technicalObservation($column, $raw)') &&
    source.personalEditor.includes('!self::technicalObservation($field[0], $value)'),
    'Technical PACK and gift markers cannot be removed or inserted via free-form notes');
new Function(source.client); // syntax only; does not run the code
console.log('Consulta alumne DEV static contract: ' + count + ' PASS / 0 FAIL (sense HTTP/BD/Comvive)');

