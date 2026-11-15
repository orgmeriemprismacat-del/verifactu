'use strict';
/* No HTTP, DB, SMTP, REDSYS or private runtime needed.
 * Protect original WEB branding + UC020b pending/non-payment boundaries.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');
let checks = 0;
const test = (condition, message) => { assert.ok(condition, message); checks++; };

const page = read('web/public/pagina_confirmacio_descompte_pendent.php');
const pageTemplate = read('web/app/templates/vistes/paginaConfirmacioDescomptePendent.php');
const templateClass = read('web/app/Template.php');
const css = read('web/public/css1619773569/uc020b-pending-confirmation.css');
const js = read('web/public/js1619773569/uc020b-pending-confirmation.js');
const notifier = read('web/app/inc/Uc020bDocumentReadyNotifier.php');
const session = read('web/app/inc/Uc020bPendingConfirmationSession.php');
const endpoint = read('web/public/ajax/uc020b-submeter-justificant.php');
const htaccess = read('web/public/.htaccess');
const original = read('original/web/pagina_confirmacio_inscripcio.php');

test(page.includes('Uc020bPendingConfirmationSession::read()')
  && page.includes('http_response_code(403)'), 'private session guarded');
test(session.includes("public const PATH = '/inscripcions/confirmacio-pendent/';"),
  'pending URL remains WEB-only');
test(htaccess.indexOf('^inscripcions/confirmacio-pendent/?$')
  < htaccess.indexOf('^inscripcions/(.+)'), 'WEB route wins before enrollment wildcard');
test(endpoint.includes('Uc020bPendingConfirmationSession::grant($id,$notification'),
  'session grant remains tied to verified document flow');
test(endpoint.indexOf("($saved['storage_status'] ?? null) !== 'READY'")
  < endpoint.indexOf('Uc020bPendingConfirmationSession::grant'),
  'no pending page authorization before READY');
test(page.includes('PrismaPayUrls::webBase()'), 'brand shell uses configured WEB base');
test(page.includes('class="index prisma-uc020b-receipt"')
  && page.includes('class="prisma-container container separacio-peu prisma-uc020b-main"'),
  'original WEB main container classes');
test(page.includes('class="prisma-footer"'), 'same WEB footer class');
test(original.includes('/css1619773569/estructura.min.css')
  && page.includes('/css1619773569/estructura.min.css'),
  'original WEB estructura loaded');
test(page.includes('/css1619773569/header.min.css')
  && page.includes('/css1619773569/header_mbl.min.css')
  && page.includes('/css1619773569/header_wind.min.css')
  && page.includes('/css1619773569/footer.min.css')
  && page.includes('/css1619773569/confirmacioInscripcio.min.css'),
  'original responsive header/footer and enrollment confirmation CSS');
test(js.includes("'/ajax/mostrar_header_2.php'")
  && js.includes("'/ajax/mostrar_footer_2.php'"), 'original WEB AJAX fragments');
test(js.includes('.prisma-header') && js.includes('.prisma-footer-content'),
  'fallbacks not replaced with SQL/HTTP error responses');
test(page.includes('/css1619773569/uc020b-pending-confirmation.css')
  && page.includes('/js1619773569/uc020b-pending-confirmation.js'),
  'scoped assets loaded');
test(css.includes('var(--text-blue-link') && css.includes('var(--bg-mes-info'),
  'scoped page follows PrisMa brand tokens');
test(page.includes("script-src 'self'") && page.includes("connect-src 'self'"),
  'scripts and browser requests only same origin');
test(page.includes("noindex, nofollow, noarchive") && page.includes("no-referrer")
  && page.includes('private, no-store'), 'privacy and no-cache');
test(pageTemplate.includes('De moment no has de fer cap pagament.')
  && !pageTemplate.includes('No hi ha plaça reservada ni factura.')
  && !page.includes('efectPagAuto') && !page.includes('<form'), 'no checkout or payment forms');
test(page.includes('getTemplate_Web_ConfirmacioDescomptePendent')
  && templateClass.includes('templates/vistes/paginaConfirmacioDescomptePendent.php'),
  'pending page reads copy from the existing WEB Template.php mechanism');
test(!js.includes('pay-dev.prisma.cat') && !js.includes('/confirmacio/')
  && !js.includes('DS_ORDER') && !js.includes('request_token'),
  'branding script cannot navigate PAY or expose capabilities');
test(!page.includes('Entorn de proves:') && !page.includes('servidor SMTP')
  && !page.includes('prisma-uc020b-dev-note'),
  'transport and DEV mail diagnostics never reach the public confirmation');
test(page.includes('getTemplate_Pagament_VistaPagFooter()')
  && pageTemplate.includes('Confirmació de la inscripció')
  && !page.includes('prisma-uc020b-card')
  && !css.includes('.prisma-uc020b-card'),
  'original confirmation content and shared footer without custom card');
test(notifier.includes("['INSCRIPCIONS','SECRETARIA','STUDENT']")
  && notifier.includes('autentificacioInscripcioCopiaInscripcionsFormacio')
  && notifier.includes("'autentificacioInscripcio'"), 'three original notification audiences and auth identities');
test(notifier.includes('getTemplate_Inscripcions_EnviamentInscripcioAmbDescompte(false)')
  && notifier.includes('Hem rebut la teva sol·licitud amb les dades següents')
  && !notifier.includes('Secretaria revisarà la documentació abans de confirmar la plaça.')
  && notifier.includes("['[NOM_ALUMNE]', '[TEXT_INTRO_CAS_DESCOMPTE]', '[TEXT_DADES_ALUMNECURS]"),
  'mail reuses original discounted-enrollment copy without added explanatory paragraphs');
test(notifier.includes("5 => 'carnet de discapacitat'")
  && notifier.includes("6 => 'carnet de família nombrosa'")
  && notifier.includes("7 => 'carnet de família monoparental'")
  && notifier.includes("8 => 'situació de víctima de violència de gènere'"),
  'original documentary explanations restored for four discount kinds');
test(notifier.indexOf("if ($kind === 'INSCRIPCIONS')") <
  notifier.indexOf('self::documentaryDiscountReason($discountType)'),
  'sensitive explanations are not appended to generic Inscripcions copy');
test(notifier.includes("WEB_DEV_SMTP_MODE") && notifier.includes("WEB_DEV_SMTP_TEST_RECIPIENT")
  && notifier.includes("REVIEW_REQUIRED"), 'DEV redirect and uncertain-send recovery guarded');

console.log('UC020b original WEB shell + pending mail boundary: '
    + checks + '/' + checks + ' static checks PASS (no HTTP/SMTP/DB)');
