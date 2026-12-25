'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
const read = f => fs.readFileSync(path.join(root,f),'utf8');

(async () => {
    const php = read('app/pages/facturacio-analitzador-tpv.php');
    const ajax = read('app/ajax/facturacio/analitzadorTPV.php');
    assert.match(php,/IntranetSectionAccess::authorize\(.*\$route\)/);
    assert.match(php,/IntranetDevHome::render\(/);
    assert.match(php,/IntranetDevAccess::renderTpvAnalyzerPortal\(/);
    assert.doesNotMatch(php,/cdn\.jsdelivr|general_v5\.js|<div class="sidebar/);
    assert.match(read('app/IntranetDevHome.php'),/'\/facturacio\/analitzador-tpv\/' => 'Analitzador TPV'/);
    assert.match(read('app/IntranetDevAccess.php'),/tpvAnalyzer: true/);
    assert.match(ajax,/\$historyReader = new ConnexioGestio\(\);[\s\S]*?\$historyReader->connectarBD\(\);[\s\S]*?findMany\(\$parsed\['rows'\]\)[\s\S]*?finally\s*\{\s*\$historyReader->desconectarBD\(\)/);
    const history=read('app/IntranetTpvLegacyReader.php');
    const connection=read('app/ConnexioGestio.php');
    assert.match(ajax,/require_once \$root\.'\/ConnexioGestio\.php'/);
    assert.doesNotMatch(ajax,/new ConnexioWeb\(|\$connexioWeb/);
    assert.match(history,/private readonly ConnexioGestio \$history/);
    assert.match(history,/\$this->history->prepare\(/);
    assert.match(history,/FROM factures WHERE/);
    assert.match(history,/\(num_comanda IS NULL OR num_comanda = 0\) AND import = \? AND cif = \?/);
    const css=read('public/css/facturacio-analitzador-tpv.css');
    assert.match(css,/\.tpv-table th \{ position: sticky; top: 0/);
    assert.match(css,/table-layout: fixed; width: max\(100%, 1880px\)/);
    assert.match(css,/\.tpv-col-sif \{ width: 155px/);
    assert.match(css,/\.tpv-status \{[^}]*word-break: normal/);
    assert.match(php,/id="tpv-table-wrap" class="ps tpv-table-wrap"/);
    assert.equal((php.match(/<col class="tpv-col-/g)||[]).length,12);
    assert.doesNotMatch(php,/Mode de treball/);
    assert.match(php,/Crear factura manual/);
    assert.doesNotMatch(history,/ConnexioWeb|\b(?:INSERT INTO|UPDATE factures|DELETE FROM)\b/);
    assert.match(connection,/return 'SIF_LEGACY_HISTORY_DB'/);
    assert.match(connection,/return 'gestio_dev'/);
    assert.match(read('app/ConnexioWeb.php'),/return 'web_dev'/);
    assert.match(php,/GESTIÓ històrica/);
    assert.doesNotMatch(ajax,/INTRA_TPV_RECONCILE_DEV_ENABLED|IntranetSectionAccess::WRITE|reconcileTpvFile/);
    assert.match(ajax,/->inspectTpvFile\(\$actor,\$roles,\$payload\)/);
    assert.doesNotMatch(php,/id="tpv-reconcile"|Conciliar amb SIF/);
    const client=read('app/SifInternalApiClient.php');
    assert.match(client,/function inspectTpvFile[\s\S]*?\/api\/payments\/inspect-tpv\.php/);
    const sif=read('../sif/public/api/payments/inspect-tpv.php');
    const service=read('../sif/src/Service/TpvMovementInspection.php');
    assert.match(sif,/InternalApiAuthenticator/);
    assert.match(sif,/reconcile_roles/);
    assert.match(sif,/READ ONLY/);
    assert.doesNotMatch(sif,/PaymentActionGateway|TpvReconciliationService/);
    assert.match(service,/FROM payment_transaction/);
    assert.match(service,/FROM payment_allocation/);
    assert.doesNotMatch(service,/INSERT INTO|UPDATE payment|DELETE FROM/);
    assert.match(ajax,/IntranetMutationCsrf::assertValid\('analitzador_tpv'/);
    assert.doesNotMatch(ajax,/->registerPayment\(|->issueInvoice\(/);

    // Small DOM double: run the actual browser script with synthetic responses.
    class Element {
        constructor() { this.children=[]; this.dataset={}; this.value=''; this.textContent=''; this.handlers={}; this.attributes={}; this.disabled=false; this.hidden=false; }
        setAttribute(k,v) { this.attributes[k]=v; }
        append(...nodes) { this.children.push(...nodes); }
        replaceChildren(...nodes) { this.children=nodes; }
        addEventListener(event,fn) { this.handlers[event]=fn; }
        querySelector() { return button; }
        fire(event) { return this.handlers[event]({preventDefault(){}}); }
    }
    const ids = [...php.matchAll(/id="(tpv-[\w-]+)"/g)].map(m=>m[1]);
    const elements = Object.fromEntries(ids.map(id=>[id,new Element()]));
    const button = new Element();
    elements['tpv-main'].dataset.csrf='synthetic';
    elements['tpv-results'].hidden=true;
    assert.equal(elements['tpv-reconcile'],undefined);
    class FormDataDouble { constructor() { this.data={}; } set(k,v) { this.data[k]=v; } }
    const row = i => ({record:i,date:'2026-12-24',time:'10:00',order:String(i).padStart(8,'0'),type:'AUTHORIZATION',holder:'PROVA',concept:'<b>literal</b>',eur_cents:1234,status:i===101?'REVIEW':'MATCHED',sif_status:i===101?null:'MATCHED',sif_movement_count:i===101?null:1,legacy_status:i===101?'NOT_CHECKED':'ORDER_CANDIDATE',reasons:[]});
    const rows = Array.from({length:101},(_,i)=>row(i+1));
    Object.assign(rows[1],{status:'MISSING_SOURCE',sif_status:'MISSING_SOURCE',sif_movement_count:0,legacy_status:'NOT_FOUND',holder:'12345678X',concept:'Formació avançada'});
    Object.assign(rows[2],{status:'MISSING_SOURCE',sif_status:'MISSING_SOURCE',sif_movement_count:0,legacy_status:'NOT_FOUND',holder:'X1234567L',type:'REFUND'});
    Object.assign(rows[3],{status:'CONFLICT',legacy_status:'AMOUNT_CONFLICT'});
    Object.assign(rows[4],{status:'CONFLICT',sif_status:'MISSING_SOURCE',sif_movement_count:0,legacy_status:'HOLDER_CANDIDATE'});
    elements['tpv-page-size'].value='25';
    let calls=0, available=true;
    const context={document:{getElementById:id=>elements[id],createElement:()=>new Element()},
        FormData:FormDataDouble,window:{confirm:()=>true},
        fetch:async (url,options)=>{
            calls++;
            assert.equal(url,'/ajax/facturacio/analitzadorTPV.php');
            assert.equal(options.headers['X-CSRF-Token'],'synthetic');
            const action=options.body.data.action;
            assert.equal(action,'ANALYZE');
            return {ok:true,json:async()=>({ok:true,result:{rows:available?rows:rows.map(r=>({...r,status:r.status==='REVIEW'?'REVIEW':'SIF_UNAVAILABLE',sif_status:'SIF_UNAVAILABLE',sif_movement_count:null})),sif_available:available,history_available:true,sif_diagnostic:available?null:{code:'TPV_PAY_QUERY',reference:'0123456789abcdef',http_status:503,pay_reference:'fedcba9876543210'}}})};
        }};
    vm.runInNewContext(read('public/js/facturacio-analitzador-tpv.js'),context);
    await elements['tpv-form'].fire('submit');
    assert.equal(elements['tpv-results'].hidden,false);
    assert.equal(elements['tpv-reconcile'],undefined);
    assert.equal(elements['tpv-counts'].children.length,11);
    assert.equal(elements['tpv-rows'].children.length,25);
    assert.match(elements['tpv-page'].textContent,/1–25 de 101/);
    assert.equal(elements['tpv-rows'].children[1].children[11].children[0].href,'/alumnes/mostrar-alumne/#/12345678X');
    assert.equal(elements['tpv-rows'].children[2].children[11].children[0].href,'/alumnes/factura/#/dni/X1234567L');
    assert.equal(elements['tpv-rows'].children[1].children[11].children[1].href,'/facturacio/factures/crear-factura-manual/#tpv=00000002');
    elements['tpv-next'].fire('click');
    assert.match(elements['tpv-page'].textContent,/26–50 de 101/);
    elements['tpv-page-size'].value='50'; elements['tpv-page-size'].fire('change');
    assert.equal(elements['tpv-rows'].children.length,50);
    elements['tpv-page-size'].value='100'; elements['tpv-page-size'].fire('change');
    assert.equal(elements['tpv-rows'].children.length,100);
    assert.equal(elements['tpv-rows'].children[0].children[5].textContent,'<b>literal</b>');
    elements['tpv-next'].fire('click');
    assert.equal(elements['tpv-rows'].children.length,1);
    elements['tpv-search'].value='formacio avancada'; elements['tpv-search'].fire('input');
    assert.equal(elements['tpv-rows'].children.length,1);
    assert.equal(elements['tpv-rows'].children[0].children[0].textContent,2);
    elements['tpv-search'].value='00000003'; elements['tpv-search'].fire('input');
    assert.equal(elements['tpv-rows'].children[0].children[0].textContent,3);
    elements['tpv-search'].value='12345678x'; elements['tpv-search'].fire('input');
    assert.equal(elements['tpv-rows'].children[0].children[0].textContent,2);
    elements['tpv-reset'].fire('click');
    const missing=elements['tpv-legacy-counts'].children.find(b=>b.dataset.status==='NOT_FOUND');
    missing.fire('click');
    assert.equal(missing.attributes['aria-pressed'],'true');
    assert.equal(elements['tpv-rows'].children.length,2);
    elements['tpv-review'].fire('click');
    assert.equal(elements['tpv-rows'].children.length,5);
    elements['tpv-counts'].children[0].fire('click');
    assert.equal(elements['tpv-rows'].children.length,100);
    elements['tpv-counts'].children.find(b=>b.dataset.status==='REVIEW').fire('click');
    assert.equal(elements['tpv-rows'].children.length,1);
    elements['tpv-filter'].value='REVIEW'; elements['tpv-filter'].fire('change');
    assert.equal(elements['tpv-rows'].children.length,1);
    elements['tpv-legacy-filter'].value='ORDER_CANDIDATE'; elements['tpv-legacy-filter'].fire('change');
    assert.match(elements['tpv-rows'].children[0].children[0].textContent,/No hi ha registres/);
    assert.equal(calls,1);
    available=false;
    await elements['tpv-form'].fire('submit');
    assert.match(elements['tpv-message'].textContent,/Consulta incompleta: SIF/);
    assert.match(elements['tpv-message'].textContent,/TPV_PAY_QUERY · HTTP 503 · Ref. 0123456789abcdef · PAY fedcba9876543210/);
    assert.equal(elements['tpv-rows'].children[1].children[11].children.length,1); // no fiscal review link without SIF coverage
    assert.equal(calls,2);
    console.log('PASS FAC-001: one read-only analysis, filters, pagination, incomplete coverage');
})().catch(error=>{console.error(error);process.exitCode=1;});
