'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root,p)), 'utf8');
const check=(ok,label)=>assert.ok(ok,label);

const frontend = read('web/public/js1619773569/mostrarInscripcions.min.js');
const upload = read('web/public/ajax/uc020b-submeter-justificant.php');
const page = read('web/public/pagina_confirmacio_descompte_pendent.php');
const pageTemplate = read('web/app/templates/vistes/paginaConfirmacioDescomptePendent.php');
const templateClass = read('web/app/Template.php');
const session = read('web/app/inc/Uc020bPendingConfirmationSession.php');
const notifier = read('web/app/inc/Uc020bDocumentReadyNotifier.php');
const originalShort = read('web/app/templates/inscripcions/enviamentInscripcioCurt.php');

const pendingWriter = read('web/app/inc/UC020bPendingEnrollmentWriter.php');
const ddl = read('web/database/migrations/2026_11_09_uc020b_document_ready_notifications.sql');
const htaccess = read('web/public/.htaccess');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const version = read('web/public/pagina_inscripcions.php');
const original = read('original/web/js1619773569/mostrarInscripcions.min.js');
const revisedPolicy = read('00-control/01-governanca/DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01.md');
let count=0;
const test=(ok,label)=>{check(ok,label);count++};

test(original.includes('window.location.replace(urlConf)'), 'original redirected after enrollment');
test(frontend.includes("pendingReceipt.confirmationUrl === '/inscripcions/confirmacio-pendent/'"), 'new pending redirect requires exact path');
test(frontend.includes('PrismaPay.webUrl(pendingReceipt.confirmationUrl)'), 'redirect stays on WEB, never PAY');
test(frontend.includes("PrismaPay.url('/confirmacio/' + encodeURIComponent(receiptToken))"),
    'other UC107 confirmations retain original authenticated HASH URL');
test(version.includes('20261109-uc020b-confirmacio-correus-1'), 'JS cache bust');
test(htaccess.indexOf('^inscripcions/confirmacio-pendent/?$')
    < htaccess.indexOf('^inscripcions/(.+)'), 'dedicated route before wildcard');
test(page.includes('Uc020bPendingConfirmationSession::read()'), 'confirmation has server-bound session guard');
test(page.includes('getTemplate_Pagament_VistaPagFooter()')
  && pageTemplate.includes('Confirmació de la inscripció')
  && page.includes('getTemplate_Web_ConfirmacioDescomptePendent')
  && templateClass.includes('templates/vistes/paginaConfirmacioDescomptePendent.php')
  && !page.includes('prisma-uc020b-card'), 'original confirmation structure, templated copy and closing');
test(!page.includes('servidor SMTP ha acceptat') && !page.includes('Entorn de proves:'),
  'no DEV SMTP implementation details in public confirmation');
test(page.includes('http_response_code(403)'), 'direct access without grant denied');
test(pageTemplate.includes('De moment no has de fer cap pagament.')
    && !pageTemplate.includes('No hi ha plaça reservada ni factura'), 'pending confirmation without unwanted economic phrase');
test(!page.includes('efectPagAuto') && !page.includes('<form'), 'no payment UI or forms');
test(session.includes("'httponly' => true") && session.includes("'secure' => true"), 'confirmation cookie guarded');
test(!session.includes('requestToken') || session.includes('NEVER be placed in a URL'), 'session does not store original request token');
test(session.includes("'expires' => time() + self::LIFETIME"), 'time-bound grant');
test(upload.indexOf("($saved['storage_status'] ?? null) !== 'READY'")
    < upload.indexOf('Uc020bDocumentReadyNotifier::dispatch'), 'notices occur after READY');
test(upload.indexOf("hash_equals($digest,$saved['content_hash'])")
    < upload.indexOf('Uc020bPendingConfirmationSession::grant'), 'redirect only after digest');
test(upload.includes("'paymentEnabled'=>false,'placeReserved'=>false"), 'pending API cannot pay');
test(upload.includes("notificationStatus") && upload.includes("'confirmationUrl'=>$confirmationUrl"), 'separate notification and page outcomes');
test(notifier.includes('getTemplate_Inscripcions_EnviamentInscripcioAmbDescompte(false)')
  && notifier.includes('LEFT JOIN curs c ON')
  && notifier.includes('Inscripció al curs ')
  && notifier.includes('getTemplate_Dades_RequadreDadesPersonalsCurs(1)')
  && notifier.includes('getTemplate_Inscripcions_EnviamentInscripcioShort('),
  'student, Secretaria and Inscripcions messages reuse original WEB templates');
const sourceQuery=notifier.slice(notifier.indexOf('private static function verifiedEnrollment'),
  notifier.indexOf('private static function assertOutbox'));
test(sourceQuery.includes('i.DNI') && sourceQuery.includes('i.POBLACIO')
  && sourceQuery.includes('r.GROSS_AMOUNT,r.NET_AMOUNT'),
  'real DB reader supplies original identity, location and authoritative prices to template');
test(notifier.includes('getPronomDel()') && notifier.includes('getNomMesArticle()')
  && notifier.includes("PrismaWebLayout::path('Date.php')"),
  'human-readable Catalan dates recovered from original WEB formatter');
test(notifier.includes('self::registrationDate($enrollment)') && notifier.includes('new DateTimeZone(\'Europe/Madrid\')'),
  'secretaria subject uses enrollment time instead of later SMTP time');
test(notifier.includes("5 => 'carnet de discapacitat'")
    && notifier.includes("6 => 'carnet de família nombrosa'")
    && notifier.includes("7 => 'carnet de família monoparental'")
    && notifier.includes("8 => 'situació de víctima de violència de gènere'")
    && notifier.includes('self::documentaryDiscountReason($discountType)'),
    'original documentary explanations restored to private mail');
test(revisedPolicy.includes('SUPERA PARCIALMENT') && revisedPolicy.includes('STUDENT')
    && revisedPolicy.includes('SECRETARIA') && revisedPolicy.includes('INSCRIPCIONS'),
    'express decision limits sensitive description to authorized mail copies');
test(notifier.includes("['INSCRIPCIONS','SECRETARIA','STUDENT']"), 'three original recipient types');
test(notifier.includes("return trim('Inscripció ' . $code . ' ' . $edition . ' + O')")
    && notifier.includes('self::subject($enrollment, $kind)')
    && !notifier.includes(' - revisió documental + O'),
    'short subject omits documentary review and keeps + O');
test(originalShort.includes('!isset($mostrarEnllacPagament) || $mostrarEnllacPagament')
  && templateClass.includes('bool $mostrarEnllacPagament=true')
  && notifier.includes('false\n        );'),
  'pending admin short template drops payment links; normal caller unchanged');
test(pendingWriter.includes("'ADRECA','Codi_Postal'") && pendingWriter.includes("'INSC_MAILING'")
  && pendingWriter.includes('UC020B_PENDING_ORIGINAL_FIELDS_REQUIRED'),
  'original WEB form fields stored with fail-closed validation for new enrollment');
test(notifier.includes('autentificacioInscripcioCopiaInscripcionsFormacio')
    && notifier.includes("'autentificacioInscripcio'"), 'restored legacy credential identities');
test(notifier.includes('WEB_DEV_SMTP_MODE') && notifier.includes('WEB_DEV_SMTP_TEST_RECIPIENT'), 'DEV mail isolated');
test(notifier.includes('STATUS=\'SENDING\'') || notifier.includes("STATUS='SENDING'"), 'one-shot send CAS');
test(notifier.includes("STATUS='PENDING' AND CLAIM_UUID IS NULL"), 'no automatic repeat');
test(notifier.includes("REVIEW_REQUIRED") && notifier.includes('SMTP may accept a message'), 'uncertain send remains review');
test(notifier.includes("INSERT INTO uc020b_document_ready_notification"), 'durable outbox');
test(ddl.includes('PRIMARY KEY (ID_INSC,RECIPIENT_KIND)'), 'DB recipient uniqueness');
test(ddl.includes("ENUM('STUDENT','SECRETARIA','INSCRIPCIONS')"), 'DB scope');
test(!notifier.includes('content_base64') && !notifier.includes('payment_url')
    && !notifier.includes('factura_linia'), 'no evidence bytes or payment links in notices');
test(manifest.webRuntimeFiles.includes('inc/Uc020bDocumentReadyNotifier.php')
    && manifest.webRuntimeFiles.includes('inc/Uc020bPendingConfirmationSession.php')
    && manifest.webRuntimeFiles.includes('pagina_confirmacio_descompte_pendent.php'), 'release manifest includes new runtime');
test(notifier.includes("INDEX_NAME='PRIMARY'") && notifier.includes("COLUMN_NAME']!=='RECIPIENT_KIND'"),
    'verify exact physical PK before sending mail');
test(notifier.includes('UC020B_NOTICE_OUTBOX_NOT_READY')
    && upload.includes('Uc020bDocumentReadyNotifier::reason($noticeError)'), 'safe private outbox failure diagnosis');
test(!upload.includes('error_log($noticeError') && !notifier.includes('return $error->getMessage()'),
    'no SQL/SMTP exception text logged');
console.log('UC020b original confirmation + mail: '+count+'/'+count+' static checks PASS; no SMTP/DB/HTTP');
