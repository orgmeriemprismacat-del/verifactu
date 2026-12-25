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
    assert.match(read('public/css/facturacio-analitzador-tpv.css'),/\.tpv-table th \{ position: sticky; top: 0/);
    assert.doesNotMatch(history,/ConnexioWeb|\b(?:INSERT INTO|UPDATE factures|DELETE FROM)\b/);
    assert.match(connection,/return 'SIF_LEGACY_HISTORY_DB'/);
    assert.match(connection,/return 'gestio_dev'/);
    assert.match(read('app/ConnexioWeb.php'),/return 'web_dev'/);
    assert.match(php,/GESTIÓ històrica/);
    assert.match(ajax,/getenv\('INTRA_TPV_RECONCILE_DEV_ENABLED'\) === '1'/);
    assert.match(ajax,/IntranetSectionAccess::WRITE/);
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
    elements['tpv-reconcile'].disabled=true;
    class FormDataDouble { constructor() { this.data={}; } set(k,v) { this.data[k]=v; } }
    const row = i => ({record:i,date:'2026-12-24',time:'10:00',order:String(i).padStart(8,'0'),type:'AUTHORIZATION',holder:'PROVA',concept:'<b>literal</b>',eur_cents:1234,status:i===101?'REVIEW':'PARSED',legacy_status:i===101?'NOT_CHECKED':'ORDER_CANDIDATE',reasons:[]});
    const rows = Array.from({length:101},(_,i)=>row(i+1));
    Object.assign(rows[1],{legacy_status:'NOT_FOUND',holder:'12345678X',concept:'Formació avançada'});
    Object.assign(rows[2],{legacy_status:'NOT_FOUND',holder:'X1234567L',type:'REFUND'});
    Object.assign(rows[3],{legacy_status:'AMOUNT_CONFLICT'});
    Object.assign(rows[4],{legacy_status:'HOLDER_CANDIDATE'});
    elements['tpv-page-size'].value='25';
    let calls=0, reconcileEnabled=false;
    const context={document:{getElementById:id=>elements[id],createElement:()=>new Element()},
        FormData:FormDataDouble,window:{confirm:()=>true},
        fetch:async (url,options)=>{
            calls++;
            assert.equal(url,'/ajax/facturacio/analitzadorTPV.php');
            assert.equal(options.headers['X-CSRF-Token'],'synthetic');
            const action=options.body.data.action;
            if(action==='ANALYZE') return {ok:true,json:async()=>({ok:true,result:{rows,attempt_id:'attempt',can_reconcile:reconcileEnabled}})};
            assert.equal(action,'RECONCILE');
            assert.equal(options.body.data.attempt_id,'attempt');
            return {ok:true,json:async()=>({ok:true,result:{uuid_run:'test',items:rows.filter(r=>r.status==='PARSED').map(r=>({record:r.record,status:r.record===2?'MISSING_SOURCE':'MATCHED'}))}})};
        }};
    vm.runInNewContext(read('public/js/facturacio-analitzador-tpv.js'),context);
    await elements['tpv-form'].fire('submit');
    assert.equal(elements['tpv-results'].hidden,false);
    assert.equal(elements['tpv-reconcile'].disabled,true);
    assert.equal(elements['tpv-counts'].children.length,4);
    assert.equal(elements['tpv-rows'].children.length,25);
    assert.match(elements['tpv-page'].textContent,/1–25 de 101/);
    assert.equal(elements['tpv-rows'].children[1].children[10].children[0].href,'/alumnes/mostrar-alumne/#/12345678X');
    assert.equal(elements['tpv-rows'].children[2].children[10].children[0].href,'/alumnes/factura/#/dni/X1234567L');
    assert.equal(elements['tpv-rows'].children[1].children[10].children.length,1); // no fiscal link before reconciliation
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
    await elements['tpv-reconcile'].fire('click');
    assert.equal(calls,1);
    reconcileEnabled=true;
    await elements['tpv-form'].fire('submit');
    assert.equal(elements['tpv-reconcile'].disabled,false);
    elements['tpv-search'].value='sense coincidencia'; elements['tpv-search'].fire('input');
    await elements['tpv-reconcile'].fire('click');
    assert.equal(elements['tpv-reconcile'].disabled,true);
    elements['tpv-reset'].fire('click');
    assert.equal(elements['tpv-rows'].children[1].children[10].children[1].href,'/facturacio/factures/crear-factura-manual/#tpv=00000002');
    assert.match(elements['tpv-reconcile-info'].textContent,/Execució SIF: test/);
    assert.equal(elements['tpv-counts'].children.length,7);
    assert.equal(calls,3);
    console.log('PASS FAC-001: shell, lectura GESTIÓ, gates, CSRF, filtres, paginació i conciliació simulada');
})().catch(error=>{console.error(error);process.exitCode=1;});
