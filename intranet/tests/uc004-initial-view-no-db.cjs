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
const ids = ['content-page','genera-factura-pas-1','genera-factura-pas-2','genera-factura-pas-3',
    'dni','cercar-alumne','resultats-cerca','insc-rel-fact-rel','continue-pas-2','continue-pas-3',
    'entitat-dispo','concepte1','preu','observacions','modalConsultaFactura','modalLoading','modalErrors','modalSuccess'];
test('initial view preserves all existing DOM hooks exactly once',()=>{
    for(const id of ids) assert.equal(view.split("id='"+id+"'").length-1,1,id);
    assert.match(view, /id='entitat-dispo'[\s\S]*?<ul class='select-list[^>]+><\/ul>/);
    assert.match(view, /id='concepte1' readonly/);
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
    assert.match(session,/\$root = dirname\(__DIR__\);/);
    assert.doesNotMatch(route,/\$root\s*\./);
    assert.match(route,/require dirname\(__DIR__\) \. '\/inc\/comprovarSessio\.php';/);
    assert.match(route,/\$viewFile = dirname\(__DIR__\) \. '\/Uc004InvoiceBeforePaymentPageView\.php';/);
    assert.match(route,/require_once dirname\(__DIR__\) \. '\/inc\/missatgesError\.php';/);
    assert.match(route,/UC004_VIEW_FILE_UNAVAILABLE/);
    assert.match(route,/UC004_VIEW_CLASS_UNAVAILABLE/);
    assert.match(route,/PHP_PARSE_ERROR/);
});
test('initial HTML has visible fallback and revised asset cache key',()=>{
    assert.match(page,/role="status">Carregant/);
    assert.match(page,/alumnes-genera-factura-abans-pagar\.js\?ver=20261225-uc004-initial-view/);
    assert.match(page,/SifInvoiceBeforePaymentAccess::devEnabled\(\)/);
    assert.match(page,/SifInvoiceBeforePaymentAccess::devUser\(\)/);
});
test('initial AJAX timeout, shape validation and independent failure callback',()=>{
    assert.match(js,/timeout: 30000/);
    assert.match(js,/fragment\.find\('#' \+ id\)\.length === 1/);
    assert.match(js,/showUc004InitialLoadError\(null, 'invalid_view'\)/);
    assert.match(js,/requestMain\.fail\(function\(jqXHR, textStatus\) \{\s*showUc004InitialLoadError\(jqXHR, textStatus\);/);
});
// Execute the actual error renderer with a tiny DOM/jQuery double. It records
// only text and attributes, so any use of HTML or the unavailable modal fails.
const renderer = js.slice(js.indexOf('function showUc004InitialLoadError'),js.indexOf('requestMain.done(function(message)'));
function render(status,reference,textStatus='error'){
    function el(){return { children:[], attrs:{}, textValue:'',
        addClass(){return this}, attr(key,value){if(typeof key==='object')Object.assign(this.attrs,key);else this.attrs[key]=value;return this},
        append(...items){this.children.push(...items);return this}, text(value){this.textValue=value;return this},
        empty(){this.children=[];return this}
    };}
    const main=el();const $=selector=>selector==='.mainpanel'?main:el();
    const context={$,urlPagina:'/alumnes/genera-factura-abans-pagar/',xhr:{status,getResponseHeader:()=>reference},textStatus};
    vm.runInNewContext(renderer+'\nshowUc004InitialLoadError(xhr,textStatus);',context);
    return JSON.stringify(main);
}
test('503 shows actionable message and safe reference',()=>{const out=render(503,'0123456789abcdef');assert.match(out,/HTTP 503/);assert.match(out,/0123456789abcdef/);assert.match(out,/Recarrega/);});
test('401 links to login',()=>{const out=render(401,'');assert.match(out,/Inicia sessió/);assert.match(out,/"href":"\/"/);});
test('403 preserves denial',()=>assert.match(render(403,''),/No tens autorització/));
test('timeout visible',()=>assert.match(render(0,'','timeout'),/temps previst/));
test('invalid diagnostic reference never inserted',()=>assert.doesNotMatch(render(503,'<script>SECRET</script>'),/SECRET|script/));
console.log(count+' UC004 initial-view checks passed (offline; no PHP/DB/HTTP).');
