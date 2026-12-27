'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const view = read('app/Uc004InvoiceBeforePaymentPageView.php');
const ajax = read('app/ajax/mostrarMain.php');
const page = read('app/pages/alumnes-genera-factura-abans-pagar.php');
const js = read('public/js/alumnes-genera-factura-abans-pagar.js');
let count = 0;
const test = (name, f) => { f(); ++count; console.log('PASS '+name); };
const ids = ['content-page','genera-factura-pas-1','genera-factura-pas-2','genera-factura-pas-3','genera-factura-pas-4',
    'dni','cercar-alumne','resultats-cerca','insc-rel-fact-rel','continue-pas-2','continue-pas-3','continue-pas-4',
    'entitat-dispo','concepte1','preu','observacions','modalConsultaFactura','modalLoading','modalErrors','modalSuccess'];
test('initial view preserves all existing DOM hooks exactly once',()=>{
    for(const id of ids) assert.equal(view.split("id='"+id+"'").length-1,1,id);
    assert.match(view, /<select id='entitat-dispo'/);
    assert.match(view, /id='concepte1' aria-readonly='true'/);
    assert.doesNotMatch(view,/\b(?:new Intranet|new Connexio|new LegacyConnexio|require_once|SELECT |INSERT |UPDATE )/);
    assert.doesNotMatch(view,/https:\/\/intranet\.prisma\.cat/);
});
const route = ajax.slice(ajax.indexOf('// UC004 has its own'),ajax.indexOf("require_once $root . '/app/Uc001ReadChannelGate.php';"));
test('gate, origin, session and READ precede render; no legacy renderer',()=>{
    const order=['REQUEST_METHOD','array_keys($_GET)','::devEnabled()','::assertSameOrigin()','comprovarSessio.php','::devUser()','session_write_close()','::render()'];
    let last=-1; for(const key of order){const cursor=route.indexOf(key);assert.ok(cursor>last,key);last=cursor;}
    assert.doesNotMatch(route,/Intranet\.php|new Intranet|Uc001ReadChannelGate/);
    assert.match(route,/http_response_code\(\$status\)/);
    assert.match(route,/X-UC004-Reference:/);
    assert.match(route,/INTRA_UC004_INITIAL_VIEW_FAIL ref=/);
    assert.doesNotMatch(route,/getTraceAsString|getFile\(\)|\$error->getMessage\(\)/);
});
test('UC004 paths survive the real session bootstrap assigning its own $root',()=>{
    const session = read('app/inc/comprovarSessio.php');
    assert.match(session,/\$(?:root|intraSessionAppRoot) = dirname\(__DIR__\);/);
    assert.doesNotMatch(route,/\$root\s*\./);
    assert.match(route,/require dirname\(__DIR__\) \. '\/inc\/comprovarSessio\.php';/);
    assert.match(route,/\$viewFile = dirname\(__DIR__\) \. '\/Uc004InvoiceBeforePaymentPageView\.php';/);
    assert.match(route,/require_once dirname\(__DIR__\) \. '\/inc\/missatgesError\.php';/);
    assert.match(route,/UC004_VIEW_FILE_UNAVAILABLE/);
    assert.match(route,/UC004_VIEW_CLASS_UNAVAILABLE/);
    assert.match(route,/PHP_PARSE_ERROR/);
});
test('new shell authenticates before renderer; no legacy shell',()=>{
    for(const key of ['::devEnabled()', 'comprovarSessio.php', '::devUser()', 'IntranetDevHome::render(', '::renderUc004Portal(']) assert.ok(page.includes(key),key);
    assert.ok(page.indexOf('::devUser()') < page.indexOf('IntranetDevHome::render('));
    assert.doesNotMatch(page,/general\.js|sidebar|https:\/\//);
    assert.match(read('app/IntranetDevHome.php'), /'\/alumnes\/genera-factura-abans-pagar\/' => 'Generar factura abans de pagar'/);
});
test('all five endpoints anchor includes independently of session root',()=>{
    for(const name of ['sifFacturaAbansPagarToken','sifFacturaAbansPagarEntitats','mostrarInformacioInscripcio_generaFactura','sifFacturaAbansPagar','sifFacturaAbansPagarDocument']){
        const source = read('app/ajax/alumnes/'+name+'.php');
        assert.doesNotMatch(source,/\$root\s*\./,name);
        assert.match(source,/dirname\(__DIR__, 2\) \. '\/inc\/comprovarSessio\.php'/);
        assert.match(source,/::devEnabled\(\)/);
        assert.match(source,/::assertSameOrigin\(\)/);
    }
});
test('dedicated portal assets and same-origin referrer under strict policy',()=>{
    const access = read('app/IntranetDevAccess.php');
    const portal = access.slice(access.indexOf('public static function renderUc004Portal'));
    assert.match(portal,/Referrer-Policy: same-origin/);
    assert.match(portal,/script-src 'self'; connect-src 'self'/);
    assert.match(access,/jquery-3\.6\.1\.min\.js/);
    assert.match(access,/alumnes-genera-factura-abans-pagar\.js\?v=/);
    assert.ok(access.indexOf('jquery-3.6.1.min.js') < access.indexOf('alumnes-genera-factura-abans-pagar.js?v='));
});
test('direct render and native dialogs without legacy globals or image assets',()=>{
    assert.doesNotMatch(js,/requestMain|\.mainpanel|mostrarMain\.php|fadeIn|fadeOut/);
    assert.match(js,/dialog\.showModal\(\)/);
    assert.match(view,/<dialog id='modalErrors'/);
    assert.match(view,/<dialog id='modalSuccess'/);
    assert.doesNotMatch(view,/\/img\/|style=/);
    assert.match(view,/id='cercar-alumne'[^>]+disabled/);
    assert.match(js,/Array\.isArray\(entities\.entities\)/);
    assert.match(js,/populateUc004Entities\(entities\.entities\);\s*uc004CsrfToken[\s\S]*?tePermisEdicio = true/);
    assert.match(js,/timeout: 30000/);
});
test('safe init failure distinguishes auth, HTTP and timeout',()=>{
    const renderer = js.slice(js.indexOf('function uc004RequestFailure'),js.indexOf('function uc004Feedback'));
    const ctx = {};
    vm.runInNewContext(renderer+'\nthis.failure=uc004RequestFailure;',ctx);
    assert.match(ctx.failure({status:401},'error'),/sessió ha caducat/);
    assert.match(ctx.failure({status:403},'error'),/No tens autorització/);
    assert.match(ctx.failure({status:503,responseText:'SECRET'},'error'),/HTTP 503/);
    assert.doesNotMatch(ctx.failure({status:503,responseText:'SECRET'},'error'),/SECRET/);
    assert.match(ctx.failure({status:0},'timeout'),/temps previst/);
});
test('workspace separates homepage cards, fiscal fields and scoped tables',()=>{
    assert.doesNotMatch(view,/class='card(?: |')|card-blau|card-header|card-body|card-footer/);
    const css = read('public/css/alumnes-genera-factura-abans-pagar.css');
    assert.match(css,/#uc004-workspace \.uc004-form-layout\{display:grid/);
    assert.match(css,/linear-gradient\(105deg,#496baa,#264987\)/);
    assert.match(css,/#uc004-workspace \.uc004-inscription-table/);
    for(const id of ['uc004-e-fact','uc069-billing-province','uc069-billing-country','uc069-billing-id-type','uc069-billing-id-country','uc069-billing-document']) assert.equal(view.split("id='"+id+"'").length-1,1,id);
    assert.doesNotMatch(view,/id='uc069-billing-country'[^>]*value='ES'/);
    assert.match(view,/<option value='NIF'>NIF espanyol/);
    assert.match(read('app/SifUc004InscriptionSearchHtml.php'),/class="uc004-inscription-table"/);
    assert.match(js,/uc004-inscription-table/);
    assert.match(js,/confirmed_fiscal_snapshot: true/);
});
test('search accepts a validated literal prefix and preserves fiscal coverage filter',()=>{
    const source = read('app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php');
    const input = read('app/SifUc004InscriptionSearchInput.php');
    assert.match(source,/WHERE i\.DNI LIKE \?/);
    assert.match(source,/\$stmt->bind_param\('s', \$dniPattern\)/);
    assert.match(source,/::prefixPattern\(\$_GET\['dni'\]/);
    assert.match(source,/FACTURA_RELACIONADA IS NULL OR i\.FACTURA_RELACIONADA/);
    assert.match(source,/LIMIT 500/);
    assert.match(input,/return self::normalize\(\$raw\) \. '%';/);
});
test('search loading stays in the reserved results line, not in global status',()=>{
    const css = read('public/css/alumnes-genera-factura-abans-pagar.css');
    assert.match(view,/id='resultats-cerca'[^>]*><\/div>\s*<div id='uc004-search-status'/);
    assert.match(css,/\.uc004-search-status\{min-height:22px/);
    assert.match(css,/#modalLoading\{position:fixed/);
    const handler = js.slice(js.indexOf("$('#cercar-alumne').on('click'"),js.indexOf("$('#genera-factura-pas-1').on('click'"));
    assert.match(handler,/uc004SearchPending = true/);
    assert.match(handler,/\$\('#uc004-search-status'\)\.text\('Processant la consulta…'\)/);
    assert.match(handler,/\.always\(function\(\) \{[\s\S]*?uc004SearchPending = false[\s\S]*?\$\('#uc004-search-status'\)\.text\(''\)/);
    assert.doesNotMatch(js.match(/const ownRequest[^;]+/)[0],/mostrarInformacioInscripcio/);
    assert.match(handler,/selectedInscriptionIds\(\)\.forEach/);
    assert.doesNotMatch(handler,/includes\("error"\)/);
});
test('four steps: fiscal selection does not preview, invoice step requires explicit acceptance',()=>{
    assert.match(js,/\['Inscripcions','Dades fiscals','Dades de la factura','Factura emesa'\]/);
    const change = js.slice(js.indexOf("$('#entitat-dispo').on('change'"),js.indexOf("$('#dni').on('keydown'"));
    assert.match(change,/loadUc004FiscalProfile\(\)/);
    assert.doesNotMatch(change,/refreshUc004Preview/);
    assert.match(js,/if \(uc004Step !== 3\) \{ invalidateUc004Preview\(\); return; \}/);
    assert.match(js,/uc004SetStep\(4\)/);
    assert.match(js,/uc069-accept-fiscal-preview/);
    assert.match(view,/Emesa abans de pagar/);
    assert.match(js,/line\.unit_price/);
    assert.match(js,/line\.detail/);
    assert.doesNotMatch(view,/pendent d’habilitació fiscal|primers 3 caràcters/);
    assert.match(js,/showUc004Error\('Introdueix com a mínim 3 caràcters/);
});
test('entity fiscal profile is read-only and selected by authorised internal ID',()=>{
    const source=read('app/ajax/alumnes/sifFacturaAbansPagarEntitats.php');
    assert.match(source,/::devUser\(true\)/);
    assert.match(source,/WHERE e.ID = \? AND EXISTS/);
    assert.match(source,/intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT = \?/);
    assert.doesNotMatch(source,/INSERT INTO|UPDATE entitats|DELETE FROM/);
    const proxy=read('app/ajax/alumnes/sifFacturaAbansPagar.php');
    assert.match(proxy,/\$url !== 'https:\/\/pay-dev\.prisma\.cat\/api\/factures\/before-payment\.php'/);
    assert.match(proxy,/::assertCsrf\(/);
    assert.match(proxy,/::dispatch\(\$client, \$actor, \$validated\)/);
    assert.doesNotMatch(proxy,/SIF fiscal confirmation contract unavailable/);
});
test('grouped V5 requires a single signed fiscal line and binds editable detail to consent',()=>{
    assert.match(view,/id='uc004-participant-detail'/);
    assert.match(view,/id='uc004-additional-detail'/);
    assert.match(js,/response\.contract_version !== uc004ContractVersion\(requestRecipient\)/);
    assert.match(js,/fields\.responsible_contact \? 'UC004-V6' : 'UC004-V5'/);
    assert.match(js,/response\.lines\.length !== 1/);
    assert.match(js,/additionalDetail !== uc004PreviewAdditionalDetail/);
    assert.match(js,/additional_detail: additionalDetail/);
    assert.match(js,/participant_detail \+ \(additionalDetail/);
});
console.log(count+' UC004 initial-view checks passed (offline; no PHP/DB/HTTP).');
