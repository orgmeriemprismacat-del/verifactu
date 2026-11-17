#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const {sourcePath} = require('./support/source-tree.cjs');
function read(p) { return fs.readFileSync(sourcePath(path.join(root,p)), 'utf8'); }
const sharedJS = read('public/js1619773569/prisma-resum.js');
const sharedCSS = read('public/css1619773569/prisma-resum.css');
const provider = read('app/inc/PublicPrismaSummary.php');
const legacyEndpoint = read('public/ajax/mostrar_tastet.php');
const cddAdapter = read('public/ajax/mostrar_tastet_cdd.php');
const cddPage = read('app/inc/PublicCatalogReadOnlyPage.php');
const oldCddScript = read('public/js1619773569/cdd-tastet.js');
const manifest = JSON.parse(fs.readFileSync(path.join(root,'../sif/config/pay-domain-deployment.json'), 'utf8'));

new Function(sharedJS);
new Function(oldCddScript);
for(const file of ['inc/PublicPrismaSummary.php','css1619773569/prisma-resum.css',
 'js1619773569/prisma-resum.js','ajax/mostrar_tastet.php','ajax/mostrar_tastet_cdd.php']) {
 assert(manifest.webRuntimeFiles.includes(file), 'release needs '+file);
}

assert(legacyEndpoint.includes('PublicPrismaSummary::respondHtml()'),
    'DEV existing generic endpoint uses shared provider');
assert(legacyEndpoint.includes("X-Prisma-Summary-Dispatch: shared"),
    'shared endpoint exposes a stable dispatcher marker');
assert(legacyEndpoint.includes("getenv('SIF_ENV') === 'development'") &&
    legacyEndpoint.includes("['catalog', 'cdd', 'profile', 'tastet']") &&
    legacyEndpoint.includes("$webDevHost || $devScopedRequest"),
    'scoped development requests never fall back silently to legacy Curs');
assert(legacyEndpoint.includes("PublicPrismaSummary::respondHtml()"),
    'same master handles catalog and professional-profile summary');

assert(legacyEndpoint.includes('$curs->crearTastet()'),
    'historical production fallback is retained');
assert(cddAdapter.includes('PublicPrismaSummary::respondLegacyJson()'),
    'old CDD JSON URL is only a compatibility wrapper');
assert(!cddAdapter.includes('SELECT'), 'CDD adapter has no duplicate data queries');
assert(cddPage.includes('prisma-resum.js?ver=6'), 'CDD loads common JS');
assert(cddPage.includes('prisma-resum.css?ver=7'), 'CDD loads updated common CSS');
assert(!cddPage.includes('cdd-tastet.js?ver='), 'CDD specific JS is not loaded');
assert(oldCddScript.includes('prisma-resum.css?ver=7'),
       'CDD fallback uses the fresh shared CSS URL');
assert(oldCddScript.includes('/js1619773569/prisma-resum.js'),
    'stale cached CDD pages redirect to the common controller');
assert(!oldCddScript.includes('async function openPreview'),
    'no second client modal master');
assert(provider.includes('public static function readPack') ||
       provider.includes('private static function readPack'),
       'one pack model');
assert(provider.includes('private static function readCourse'),
       'one course model');
assert(provider.includes('public static function renderHtml'),
       'one HTML renderer');
assert(provider.includes('public static function safeDescription'),
       'safe rich-text summary formatting');
assert(provider.includes('htmlspecialchars('),
       'escaped metadata');
assert(provider.includes('LIBXML_NONET'),
       'DOM sanitizer does not retrieve remote resources');
assert(provider.includes('SELECT CODI FROM videos'),
       'video reference validated against source DB');
assert(provider.includes("videoId"), 'video data normalized');
assert(!provider.includes('INSERT INTO') && !provider.includes('UPDATE ')
       && !provider.includes('DELETE FROM'), 'summary is read-only');
assert(provider.includes("getenv('SIF_ENV') !== 'development'"),
       'DEV gate retained');
assert(provider.includes("'WEB_CATALOG_READ_ONLY_ENABLED'") &&
       provider.includes("getenv($flag) !== '1'"),
       'existing catalog gate remains enforced by scope');
assert(sharedJS.includes('youtube-nocookie.com/embed/'), 'one controlled video');
assert(sharedJS.includes("media.querySelectorAll('iframe')"), 'video stopped on modal close');
assert(sharedJS.includes("$(modal).on('hide.bs.modal'"), 'Bootstrap 4 hide event');
assert(sharedJS.includes('event.stopPropagation()'), 'no duplicate close delegation');
assert(sharedJS.includes("scope === 'cdd'"), 'same modal supports CDD scope');
assert(sharedJS.includes("scope === 'profile'"), 'shared modal supports profiles scope');
assert(sharedJS.includes(".curs-cdd-container,.curs-perfil-container"),
    'profile loading errors appear after the card, never inside the image');
assert(provider.includes("assertProfileEligibility("), 'profile summary has a source-specific eligibility check');
assert(provider.includes("'WEB_PROFILES_READ_ONLY_ENABLED'"),
    'profile scope has independent DEV-only flag');
assert(provider.includes("p.CURS_ESCOLAR IN (?,?) LIMIT 1"),
    'profile summary only exposes same-year or previous-year approved courses');
assert(provider.includes("c.ESTAT NOT IN ('0','P')"),
    'published but closed profile editions can have a read-only preview');

assert(provider.includes('ORDER BY i.ID DESC LIMIT 1'),
       'deterministic current course info when archived duplicates are active');
const courseStart = provider.indexOf('private static function readCourse(');
const packStart = provider.indexOf('private static function readPack(', courseStart);
const courseReader = provider.slice(courseStart, packStart);
const metricIndex = courseReader.indexOf('$metrics =');
const metricReader = courseReader.slice(metricIndex);
assert(metricReader.includes('$stmt->store_result();'),
       'course metrics are buffered before any optional query');
assert(metricReader.indexOf('$stmt->close();') <
       metricReader.indexOf("self::optionalName($db"),
       'metrics statement closes before CDD label lookup');
assert(sharedJS.includes('SUMMARY_MARKUP_INVALID') &&
       sharedJS.includes('HTML inesperat'), 'malformed HTML error is visible');
assert(sharedJS.includes('X-Prisma-Summary-Diagnostic'),
       'safe typed server diagnostic is propagated to WEB-DEV');

assert(sharedJS.includes('clearFeedback(trigger)'),
       'remove CDD loading status when modal is loaded');

assert(sharedCSS.includes('.prisma-summary-modal .summary-description'), 'rich text styling');
assert(sharedCSS.includes('.prisma-summary-modal .summary-facts'), 'shared facts styling');
assert(sharedCSS.includes('object-fit:contain') &&
       sharedCSS.includes('.prisma-summary-modal .summary-media.has-video'),
       'shared styling restores the original full-width video poster');
assert(provider.includes('data-summary-layout="original"') &&
       provider.includes('video-responsive video-tastet') &&
       provider.includes('mesinformacio position-relative'),
       'the single renderer mirrors the legacy DOM and footer');
assert(provider.includes('aspect-ratio:16/9') &&
       provider.includes('object-fit:contain'),
       'critical inline CSS preserves original media proportions');
// The supplied original screenshot is a release contract, not merely
// an 8/4 DOM structure. Inline AJAX fallback must survive stale FTP CSS.
assert(provider.includes('data-summary-build="20261117-original-sidebar"'),
       'summary AJAX carries a visual-parity deployment marker');
for (const part of [
 'var(--bg-button-close-modal,#212121)',
 'var(--bg-mes-info,#e8ecf5)',
 'font-size:1.2rem;line-height:27px',
 'aspect-ratio:16/9',
 'flex:0 0 66.666667%',
 'flex:0 0 33.333333%'
]) assert(provider.includes(part), 'critical historical style: '+part);
for (const part of [
 'var(--bg-button-close-modal,#212121)',
 'var(--bg-mes-info,#e8ecf5)',
 '.prisma-summary-modal .modal-titol-curs',
 'flex:0 0 66.666667%',
 'flex:0 0 33.333333%'
]) assert(sharedCSS.includes(part), 'public historical style: '+part);
assert(provider.includes("is_file(PrismaWebLayout::path(ltrim($image, '/')))"),
       'missing video cover falls back to the course image');
const profilePage=read('app/inc/PublicProfilesOriginalLayout.php');
assert(profilePage.includes('prisma-resum.css?ver=7') &&
       profilePage.includes('prisma-resum.js?ver=6'),
       'profiles do not keep outdated summary CSS/JS cached');
assert(read('public/js1619773569/cdd-tastet.js').includes('prisma-resum.css?ver=7'),
       'CDD legacy fallback uses current summary stylesheet');

// Screenshot-driven markup contract: same element/class structure as
// original/web/Curs.php::crearTastet(), not merely similar custom CSS.
assert(provider.includes('d-flex flex-row summary-content') &&
       provider.includes('col-md-8 summary-primary') &&
       provider.includes('col-md-4 d-flex flex-column border-left'),
       'the original 8/4 grid and legacy class selectors are rendered');
assert(provider.includes('<p class="modal-descripcio-curta summary-description">') &&
       provider.includes('substr_count($description,'),
       'a single original short description renders as a real paragraph');
assert(provider.includes("loading=\"eager\" decoding=\"async\""),
       'AJAX poster loads upon opening the summary');
assert(provider.includes('private static function courseCover(') &&
       provider.includes('COALESCE(imgLarge.URL') &&
       provider.includes('COALESCE(imgProfile.URL'),
       'course cover fallback checks both real WEB assets, not DB nonempty strings');
assert(sharedCSS.includes('aspect-ratio:16/9') &&
       sharedCSS.includes('flex:0 0 auto') &&
       sharedCSS.includes('.modal-body .summary-aside') &&
       provider.includes('.modal-body .summary-aside{border-left:1px'),
       'media aspect ratio and divider survive the legacy <=992px CSS override');
assert(!sharedCSS.includes('padding-bottom:47%'),
       'mobile CSS never combines padding with the explicit 16:9 ratio');

// Original screenshot's RIGHT SIDEBAR is not a generic profile tag:
// show enrollment/gift controls, academic levels, price and a +info link.
const sidebarStart=provider.indexOf('summary-aside');
const sidebarSource=provider.slice(sidebarStart);
for(const expected of [
 'summary-enroll','summary-gift','summary-level-values',
 'Edicions amb perfil','summary-profile-link','Preu',
 'readNextPublicEdition','readIndicativePrice',
 "self::courseAction($url, 'inscripcions')",
 "self::courseAction($url, 'regal')",
 "self::courseAction($url, 'perfils-professionals')"
]) assert(provider.includes(expected), 'original sidebar: '+expected);
assert(provider.includes("TIPUS=1") &&
       provider.includes("ID_PREU=?") &&
       provider.includes("CURRENT_TIMESTAMP"),
       'public price comes only from the dated WEB base/discount tariff');
assert(provider.includes("c.DATAI >= CURRENT_DATE") &&
       provider.includes("c.PUBLIC=1") && provider.includes("c.ESTAT='1'"),
       'enrollment navigation only on a published upcoming edition');
assert(provider.includes('return [false,') &&
       provider.includes('publicPriceCents(') &&
       provider.includes("is_file(PrismaWebLayout::path"),
       'missing tariff/edition/image does not fabricate data');
for(const klass of ['.summary-enroll','.summary-gift',
    '.summary-level-values','.summary-profile-link']) {
 assert(sharedCSS.includes(klass), 'shared CSS for original sidebar '+klass);
 assert(provider.includes(klass), 'inline modal fallback for '+klass);
}
assert(!sidebarSource.includes("'<span class=\"text summary-fact-label\">Perfils</span>' ."),
       'course sidebar no longer flattens professional profiles');

assert(sharedJS.includes(".summary-media.has-video .summary-poster"),
       'clicking the poster starts video as in the original modal');

const entrypoints = [
 'public/index.php', 'public/pagina_cursos.php', 'public/pagina_packs.php',
 'public/pagina_curs.php', 'public/pagina_pack.php', 'public/pagina_taller.php'
];
const scripts = [
 'public/js1619773569/mostrarHomePostLoad.min.js',
 'public/js1619773569/mostrarCursosPostLoad.min.js',
 'public/js1619773569/mostrarPacksPostLoad.min.js',
 'public/js1619773569/mostrarCursPostLoad.min.js',
 'public/js1619773569/mostrarPackPostLoad.min.js',
 'public/js1619773569/mostrarTallerPostLoad.min.js'
];
for(const file of entrypoints) {
 const page=read(file);
 assert(page.includes("getenv('SIF_ENV') === 'development'"), file+' DEV-only');
 assert(page.includes("WEB_CATALOG_READ_ONLY_ENABLED"), file+' catalog gate');
 assert(page.includes('prisma-resum.js?ver=6'), file+' shared script');
 assert(page.includes('prisma-resum.css?ver=7'), file+' shared style');
}
const homepage = read('public/js1619773569/mostrarHomePostLoad.min.js');
assert(homepage.includes("if (window.location.hostname === 'web-dev.prisma.cat')"),
       'home refuses stale legacy modal on DEV when shared JS is unavailable');
assert(read('public/index.php').includes('mostrarHomePostLoad.min.js?ver=20.4-shared-summary-20261105'),
       'home JS has an updated cache version');
for(const file of scripts) {
 const code=read(file);
 new Function(code);
 assert(code.includes('window.PrismaSummary.open'), file+' delegates in DEV');
 assert(code.includes('window.PrismaSummary.enabled()'), file+' host gating');
 assert(code.includes('/ajax/mostrar_tastet.php'), file+' preserves old fallback');
}
(async function() {
 const registered={};
 const mockWindow={location:{hostname:'web-dev.prisma.cat'}};
 const mockDoc={addEventListener(name,fn){registered[name]=fn;}};
 new Function('window','document','Element',sharedJS)(mockWindow,mockDoc,class Element {});
 assert(mockWindow.PrismaSummary.enabled(), 'DEV controller enabled');
 assert.equal(await mockWindow.PrismaSummary.open('../not-safe','0','cdd'),false,
     'reject traversal before requesting');
 mockWindow.location.hostname='www.prisma.cat';
 assert.equal(mockWindow.PrismaSummary.enabled(),false,'production host disabled');
 assert.equal(await mockWindow.PrismaSummary.open('ABC','0','catalog'),false,
     'do not take over legacy prod script');
 assert(registered.click && registered.keydown, 'one delegated set of modal controls');
 console.log('WEB shared summary source, scripts, guards PASS (no DB / E2E)');
})().catch(error=>{console.error(error);process.exit(1);});
