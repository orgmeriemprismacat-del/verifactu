'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const controller = read('app/ajax/alumnes/certificat.php');
const readiness = read('tests/test-academic-certificate-dev-readiness.php');
const devWriter = read('app/IntranetCertificateDevWebWriter.php');
const writerPolicy = read('app/TransitionalDedicatedWebWriter.php');
const gateway = read('public/ajax/alumnes/certificat.php');
const service = read('app/IntranetAcademicCertificateService.php');
const access = read('app/IntranetStudentConsultationAccess.php');
const page = read('app/pages/alumnes-mostrar-alumne.php');
const js = read('public/js/alumnes-mostrar-alumne.js');
const oldGenerator = read('app/Intranet.php');
const css = read('public/css/alumnes-mostrar-alumne.css');
const asset = path.join(root, 'public/img/fons_certificat_prisma_sense_adreca.jpg');
const installed = path.join(root, 'vendor/autoload.php');
const license = path.join(root, 'vendor/DomPDF-LICENSE.LGPL');
const webSchema = read('../web/database/bootstrap/web_dev_2026-10-10.sql');
function tableDefinition(schema, table) {
  const begin = schema.indexOf('CREATE TABLE ' + String.fromCharCode(96) + table + String.fromCharCode(96) + ' (');
  if (begin < 0) return '';
  const end = schema.indexOf(') ENGINE=', begin);
  return end < 0 ? '' : schema.slice(begin, end + 120);
}
const enrollmentSql = tableDefinition(webSchema, 'inscripcions');
const courseSql = tableDefinition(webSchema, 'curs');
let passed = 0;
function check(condition, explanation) { assert.ok(condition, explanation); ++passed; }
check(gateway.includes('IntranetPublicBoundary::enforce(__FILE__)'), 'public boundary');
check(gateway.includes("require $intranetRoot . '/app/ajax/alumnes/certificat.php';"), 'fixed private routing');
check(controller.includes("IntranetStudentConsultationAccess::open($action === 'download')"), 'READ preview and WRITE download permissions distinguished');
check(controller.includes("IntranetAcademicCertificateService::preview(") && controller.includes("if ($action === 'preview')"), 'READ-only preview POST');
check(controller.includes("IntranetStudentConsultationAccess::requireEditPermission($user)"), 'INSCRIT preview also requires editor permission');
check(controller.includes("IntranetAcademicCertificateService::pdf("), 'POST PDF');
check(controller.includes("IntranetAcademicCertificateService::recordDownload("), 'journal after PDF');
check(controller.indexOf('::pdf(') < controller.indexOf('::recordDownload('), 'PDF before journal');
check(controller.includes("Content-Type: application/pdf"), 'PDF MIME');
check(controller.includes('Content-Disposition: attachment'), 'PDF attachment');
check(controller.includes("Content-Length: "), 'PDF response length');
check(controller.includes("application/json") && controller.includes("['preview', 'download']"), 'Both certificate operations require structured POST');
check(controller.includes("if ($method !== 'POST')") && controller.includes("header('Allow: POST')"), 'Legacy GET certificate preview denied');
check(controller.includes("IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE"), 'Read-only preview also requires CSRF');
check(controller.includes("if ($action === 'preview' && $type === 'INSCRIT')"), 'Enrollment letter preview retains WRITE permission');
check(!controller.includes("$_GET['id_insc']") && !controller.includes("$_GET['tipus']"), 'No enrollment identifier in certificate URL');
check(controller.includes("array_is_list($data)") && controller.includes("array_key_exists('id_insc', $data)") && controller.includes("array_key_exists('tipus', $data)") && controller.includes("array_key_exists('dni', $data)"), 'JSON certificate payload keys validated independently of order');
check(!controller.includes('unlink(') && !controller.includes('file_put_contents('), 'no legacy temp writer');
check(!service.includes('unlink(') && !service.includes('file_put_contents('), 'service never stores PDF');
check(service.includes("self::eligible($row, $type)"), 'fresh academic eligibility');
check(service.includes("LEFT JOIN curs c") && service.includes("LEFT JOIN jornades j") && service.includes("j.CODI_CURS"), 'original academic source');
check(!service.includes("INNER JOIN aula a"), 'do not silently exclude valid group enrollments from original certificate query');
check(service.includes("OBS CERT") && service.includes("<=> BINARY ?"), "null-safe atomic academic audit compare-and-swap");
check(service.includes("'UPDATE inscripcions AS i' . self::EDITION_JOIN") && service.includes('self::EDITION_GUARD . self::GIFT_GUARD'), 'eligibility rechecked in same atomic UPDATE');
check(service.includes('affected_rows === 1') && service.includes('$attempt <= 3'), 'three retries on competing journal update');
check(!service.includes('begin_transaction()') && !service.includes('->rollback()'), 'MyISAM-compatible audit: no ineffective transaction');
check(service.includes('appendJournal(?string $original, string $type, DateTimeImmutable $date)'), 'pure journal formatter');
check(enrollmentSql.includes('OBS CERT') && enrollmentSql.includes('varchar(150)'), 'original WEB schema documents exact OBS CERT length');
check(enrollmentSql.includes('ENGINE=MyISAM'), 'original WEB enrollment storage engine is MyISAM');
check(courseSql.includes('ENGINE=MyISAM'), 'original WEB course storage engine is MyISAM');
check(service.includes("mb_strlen($after, 'UTF-8') > 150"), 'historical WEB OBS CERT varchar 150 bound');
check(service.includes('Europe/Madrid') && service.includes('OBS CERT'), 'original academic annotation');
check(service.includes("if ($type === 'SOBRE') {") && service.includes("self::assertEligible($id, $type, $dni)"), 'envelope rechecked, does not write OBS CERT');
check(service.includes('isRemoteEnabled') && service.includes('false'), 'no remote PDF resources');
check(service.includes('isPhpEnabled') && service.includes('isJavascriptEnabled'), 'PDF script disabling');
check(service.includes('privateCacheDirectory()'), 'private temp');
check(service.includes("data:image/jpeg;base64,") && service.includes('base64_encode($raw)'), 'embedded local background');
check(service.includes('loadHTML(\'<?xml encoding="UTF-8"?>\' . $html') && service.includes('DOMProcessingInstruction'), 'Preserve UTF-8 Catalan text during PDF DOM sanitization');
check(service.includes("setPaper([0, 0, 311.75, 623.51], 'landscape')"), 'original envelope paper');
check(service.includes("setPaper('A4', 'portrait')"), 'original certificate paper');
check(service.includes("generaCertificat($id, $type, true, true, $expected['edition'])"), 'shared original print HTML without writers');
check(service.includes('private static function sanitizePdfHtml(') &&
    service.includes('$html = self::sanitizePdfHtml($html, $type, $trustedBackgroundUri)'), 'Pure sanitizer invoked by the PDF service');
check(service.includes("html{margin:0;}body{margin:07mm;}") &&
    service.includes("html{margin:0;}body{margin:60mm8mm0mm120mm;}") &&
    service.includes("styleNode->parentNode !== $head"), 'Only fixed original certificate/envelope CSS may survive');
check(service.includes("styleWithoutTrustedImage") &&
    service.includes("is_string($trustedBackgroundUri)") &&
    service.includes("//svg | //math | //base | //meta"), 'Reject injected CSS URLs, SVG and active markup');
const certStart = oldGenerator.indexOf('public function generaCertificat(');
const certEnd = oldGenerator.indexOf('/* ########################   INTRANET D\'ALUMNES', certStart);
const certHtml = oldGenerator.slice(certStart, certEnd);
check(certStart !== -1 && certEnd > certStart
    && (certHtml.match(/__escapeHtmlValue\(/g) || []).length >= 11,
    'Legacy certificate and envelope escape academic identity, course and recognition fields');
check(oldGenerator.includes('public function generaCertificat($idInsc, $tipus, $descarrega, $returnPrintHtmlOnly = false, $certificateEdition = null)'), 'backward-compatible renderer signature');
check((oldGenerator.match(/if \( \$returnPrintHtmlOnly === true \)/g) || []).length === 2, 'print HTML short circuit for both templates');
check(access.includes("if ($view === 'certificate')"), 'safe certificate HTML preview');
check(access.includes("$key === 'data-bs-dismiss' && $value === 'modal'"), 'sanitized certificate modal preserves safe close button');
check(css.includes('/img/fons_certificat_prisma_sense_adreca.jpg'), 'local preview image');
check(fs.existsSync(asset) && fs.statSync(asset).size > 100000, 'original certificate background copied');
check(fs.existsSync(installed) && fs.existsSync(license), 'private vendored Dompdf with license');
check(js.includes("certificateFormat('") || js.includes('certificateFormat(options[0][0])'), 'format selection');
check(service.includes('WHERE i.ID=? AND BINARY i.DNI=BINARY ?') && service.includes('BINARY i.DNI=BINARY ? AND (BINARY CONVERT'), 'certificate preview and journal scoped by DNI');
check(service.includes('self::assertSameContext($expected, $row)') && service.includes('self::CONTEXT_SQL'), 'recheck server certificate context before journal CAS');
check(js.includes('!certificate.ready') && js.includes('certificate.ready = true') && js.includes('context.refreshJournal'), 'PDF requires fresh preview and refreshes the journal');
check(js.includes('window.fetch') && js.includes("'X-CSRF-Token': csrf"), 'CSRF POST download');
check(js.includes('var certificateDownloadInFlight = false;') &&
    js.includes('if (certificateDownloadInFlight) return;') &&
    js.includes('certificateDownloadInFlight = false;'),
    'Certificate download in-flight lock prevents duplicate PDF requests');
check(js.includes('var formatVersion = certificatePreviewVersion;') &&
    js.includes('formatVersion === certificatePreviewVersion') &&
    js.includes('version === certificateInstanceVersion'),
    'Pending download cannot update a switched format or a different certificate');
check(js.includes('cancelPending(certificatePreviewRequest)') &&
    js.includes('certificate = null;'), 'Navigation invalidates stale academic previews');
check(js.includes("url: '/ajax/alumnes/certificat.php?action=preview'") &&
    js.includes("data: JSON.stringify({id_insc: String(certificate.id), tipus: type, dni: certificate.dni})"),
    'CSRF read-only certificate preview carries enrollment ID in POST body');
check(js.includes("id_insc: String(id), tipus: type, dni:context.dni"), 'only validated enrollment/type/DNI inputs');
check(js.includes("URL.createObjectURL(blob)") && js.includes("URL.revokeObjectURL(url)"), 'memory only browser download');
check(js.includes("modalConsultaCertificat") && !js.includes("mostrarCertificat.php"), 'original modal, not old GET writer');
check(page.includes('alumnes-mostrar-alumne.js?ver=qa-20261227-certificates') && page.includes('alumnes-mostrar-alumne.css?ver=qa-20261227-certificates'), 'cache-busted certificate JS and CSS');
check(!controller.includes('SIF_INTERNAL') && !service.includes('SIF_INTERNAL'), 'academic only, no fiscal writes');
new Function(js);
check(service.includes('self::GIFT_GUARD') && (service.match(/self::GIFT_GUARD/g)||[]).length===4, 'Original REGAL predicate enforced for list, read, renderer and final journal CAS');
check(service.includes('g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA') && oldGenerator.includes('g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA'), 'Actual REGAL entitlement, not an inferred inscription');
check(service.includes('self::documentDigest($html, $type)') && service.includes('$expected,$documentDigest') && service.includes('self::assertPreviewContext($id, $type, $expected, $revision, $context, self::documentDigest'), 'Digest of original document content required before rendering');
check(service.includes("$documents->length !== 1") && service.includes("$recipient->length !== 1"), 'Empty/ambiguous original render rejected');
check(js.includes('aria-pressed') && js.includes('.prop(\'disabled\',!enabled)') && js.includes('button type="button" class="btn download-certificat"'), 'Native accessible format and download controls');
check(css.includes('#modalConsultaCertificat .prisma-certificate-formats') && css.includes('background:#f0f8ff') && css.includes('background:#486aa9'), 'Scoped certificate visual palette');
check(page.includes('cert-edition-modes-20261228'), 'certificate mode script cache bust');
const consultation = read('app/ajax/alumnes/consulta.php');
const jornadaSql = tableDefinition(webSchema, 'jornades');
check(jornadaSql.includes('ENGINE=MyISAM') && ['CODI_CURS','TITOL','DATAI','DATAF','GTAF','FISS','DATA_RESOL'].every(field => jornadaSql.includes(field)), 'actual WEB jornada schema');
check(service.includes('SELECT COUNT(*) FROM curs cc') && service.includes('SELECT COUNT(*) FROM jornades jj') && (service.match(/self::EDITION_GUARD/g)||[]).length===4, 'ambiguous education source blocked in list, read, renderer and CAS');
check(service.includes('self::availableMode($row)') && service.includes("self::eligible($row,'DIGITAL')") && service.includes("self::eligible($row,'INSCRIT')"), 'list uses authoritative eligibility');
check(consultation.includes('::availableModes($dni)') && consultation.includes("readOnlyHtml($html, 'student', $certificateModes)") && consultation.includes('$certificateModes = []'), 'student profile uses WEB certificate modes and fails certificate actions closed');
check(access.includes('$certificateModes[(int)$match[1]]') && access.includes('cns-certificat-hide no-disponible'), 'list category cannot authorize certificate');
check(oldGenerator.includes('::jornadaDocumentSql()') && oldGenerator.includes('if (!$isJornada)') && oldGenerator.includes("$activityName = 'jornada'") && oldGenerator.includes("$modality = '';"), 'jornada renders actual edition without course-only recognition lookup or unsupported virtual modality');
check(js.includes("mode === 'cns-certificat-inscrit' && !canEdit"), 'READ users cannot open enrollment certificate');
check(oldGenerator.includes("$tipus != 'APROFITAMENT'") && oldGenerator.includes("DateTimeImmutable::createFromFormat('!Y-m-d', $dataRes)") && oldGenerator.includes('Reconeixement GTAF sense dades documentals completes'), 'nullable resolution only validated when GTAF is printed');
check((page.match(/cert-viewer-20261228/g)||[]).length===2, 'viewer CSS and JS cache bust together');
check(css.includes('height:94dvh!important') && css.includes('flex:1 1 0; min-height:0; min-width:0; overflow:auto'), 'fixed modal chrome and independent document scroll');
check(css.includes('width:709px!important') && css.includes('width:638px!important') && css.includes('zoom:var(--certificate-preview-zoom,1)'), 'complete original letterhead and envelope fit without touching PDF');
check(js.includes('function fitCertificatePreview()') && js.includes('previewObserver.disconnect()') && js.includes('Ajusta a la finestra'), 'responsive original preview, no stale observer');
check(js.includes('prisma-certificate-close') && js.includes('data-bs-dismiss="modal"') && js.includes('Certificat de finalització') && js.includes("['INSCRIT', 'Inscripció']"), 'clear original formats and close action');
check(js.includes("'aria-busy':'true'") && js.includes('role="region" tabindex="0"'), 'keyboard-accessible preview and pending state');
check(service.includes('trim($journal) ===') && service.includes('class="prisma-certificate-journal" hidden') && !service.includes('No consten anotacions.'), 'empty observations hidden without removing preview context');
check(controller.includes('ob_start();') && controller.includes('$discardOutput();') && controller.includes('CERTIFICATE_WEB_WRITER') && controller.includes('CERTIFICATE_PDF_CACHE'), 'binary response isolated and bounded operational diagnostics');
check(service.includes("new LegacyConnexioWeb('CERTIFICATE')") && service.includes('$db = self::openJournalWriter();') &&
  readiness.includes('IntranetAcademicCertificateService::openJournalWriter()'), 'same real certificate writer in PDF and private preflight');
for (const stage of ['CONFIG','CONNECT','VERIFY']) {
  const code='CERTIFICATE_WEB_WRITER_'+stage;
  check(service.includes(code) && controller.includes("['"+code+"'") && readiness.includes("'"+code+"' => 'WEB_WRITER_"+stage+"'"), 'bounded writer stage '+stage);
}
check(readiness.includes("PHP_SAPI !== 'cli'") && readiness.includes("getenv('SIF_ENV')!=='development'") &&
  readiness.includes('$writer->probe()') && devWriter.includes("prepare('SELECT 1')") && !readiness.includes('recordDownload('), 'preflight stays private, DEV-only, read-only');
check(js.includes('response.arrayBuffer()') && js.includes('new Uint8Array(bytes,0,5)') && js.includes('magic[4]!==45'), 'reject corrupt PDF despite MIME');
check(js.includes('prisma-certificate-pdf-ready') && js.includes('discardCertificatePdf(context)') && js.includes('No second POST/journal entry'), 'manual browser fallback without duplicate write');
check((page.match(/cert-download-20261228/g)||[]).length===2, 'download CSS and JS cache bust together');
check((page.match(/cert-modal-polish-20261228/g)||[]).length===2, 'modal polish assets versioned together');
check(!css.includes('#modalConsultaCertificat .modal-header {background:#145680') && css.includes('.prisma-certificate-format-options'), 'certificate-only corporate header and centered format group');
check(js.includes("viewMode:'width'") && js.includes("certificate.viewMode === 'page'") && js.includes('sheet.offsetHeight'), 'independent width, page and actual-size modes');
check(js.includes('$preview[0].scrollTop=0; $preview[0].scrollLeft=0;') && js.includes('Generant PDF…'), 'preview reset and accessible pending download');
check(service.includes("getenv('SIF_ENV') === 'development'") &&
    service.includes('new IntranetCertificateDevWebWriter()') && service.includes("new LegacyConnexioWeb('CERTIFICATE')"),
    'DEV canonical writer selected explicitly; original dedicated owner elsewhere');
check(writerPolicy.includes('public static function certificateDevSettings()') &&
    writerPolicy.includes("if (self::requested()) self::qualify('CERTIFICATE')") &&
    writerPolicy.includes("IntranetLegacyDatabaseConfig::read('WEB')") &&
    writerPolicy.includes("self::assertNoOtherCredentials($base['user'],$base['password'],'CERTIFICATE',true)"),
    'canonical WEB bundle and existing coherent fence; no new credential pair');
check(devWriter.includes('private ?mysqli $db') && devWriter.includes('private function prepare(') &&
    devWriter.includes('public function readEnrollment(') && devWriter.includes('public function appendJournal('),
    'no public raw mysqli or re-preparable statements from the certificate owner');
check(devWriter.includes("IntranetAcademicCertificateService::journalUpdateSql('INSCRIT',$this->anchor)") &&
    devWriter.includes("IntranetAcademicCertificateService::journalUpdateSql('DIGITAL',$this->anchor)") &&
    devWriter.includes("execute_query('EXPLAIN '.$sql") &&
    devWriter.includes('!in_array($sql,$this->statements,true)'),
    'actual exact native SELECT and CAS verified without test writes');
check(devWriter.includes('CURRENT_USER()') && devWriter.includes('@@autocommit') &&
    devWriter.includes('transaction_read_only') && devWriter.includes('STRICT_TRANS_TABLES') &&
    devWriter.includes('SET SESSION sql_mode=CONCAT_WS') && !devWriter.includes('SET GLOBAL') &&
    devWriter.includes("($row[0]??null)!=='web_dev'") && devWriter.includes("getenv('SIF_ENV')!=='development'"),
    'strict read-write DEV session, exact authorized schema and principal');
check(service.includes('$db->appendJournal($type,$after,$id,$dni,$original,$identitySnapshot,') &&
    devWriter.includes("$stmt->bind_param('sisssis'") && devWriter.includes("$stmt->bind_param('sisss'") &&
    devWriter.includes('!$this->projectionLocked'),
    'CAS binds, reviewed revision and projection lock preserved');
check(readiness.includes('canonical WEB DEV, native SQL EXPLAIN verified; no write') &&
    !readiness.includes('dedicated grants verified'), 'read-only DEV preflight reports logical scope, not physical isolation');
console.log('ACADEMIC CERTIFICATE STATIC: ' + passed + ' PASS / 0 FAIL (no HTTP/DB/actual PDF)');

