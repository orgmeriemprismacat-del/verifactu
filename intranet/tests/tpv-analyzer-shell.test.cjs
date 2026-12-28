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
    assert.match(css,/table-layout: fixed; width: 100%; min-width: 1140px/);
    assert.match(css,/\.tpv-col-result \{ width: 19%/);
    assert.match(css,/linear-gradient\(105deg,#496baa,#264987\)/);
    assert.match(css,/\.tpv-filters \.tpv-field \{[^}]*max-width: none/);
    assert.match(css,/\.tpv-status \{[^}]*word-break: normal/);
    const colors = {user:'#496baa',info:'#8054aa',invoice:'#087c72',flag:'#b65b25'};
    for (const [action,color] of Object.entries(colors)) {
        assert.ok(css.includes('.tpv-row-actions .tpv-icon-action[data-icon="'+action+'"] { color: '+color+'; }'), 'distinct color for '+action);
    }
    assert.ok(css.includes('.tpv-row-actions .tpv-icon-action:disabled { color: #a9afb8; background: transparent; cursor: not-allowed; }'));
    assert.equal(new Set(Object.values(colors)).size,4);
    assert.match(php,/id="tpv-table-wrap" class="ps tpv-table-wrap"/);
    assert.equal((php.match(/<col class="tpv-col-/g)||[]).length,7);
    assert.doesNotMatch(php,/Mode de treball/);
    assert.match(php,/Crear factura manual/);
    assert.match(php,/Comunicar incidència/);
    assert.match(ajax,/REPORT_INCIDENT[\s\S]*?IntranetTpvIncident::report/);
    assert.doesNotMatch(history,/ConnexioWeb|\b(?:INSERT INTO|UPDATE factures|DELETE FROM)\b/);
    assert.match(connection,/return 'SIF_LEGACY_HISTORY_DB'/);
    assert.match(connection,/return 'gestio_dev'/);
    assert.match(read('app/ConnexioWeb.php'),/return 'web_dev'/);
    assert.doesNotMatch(php,/GESTIÓ històrica|tpv-legacy-filter|tpv-legacy-counts|tpv-filter"/);
    assert.doesNotMatch(ajax,/INTRA_TPV_RECONCILE_DEV_ENABLED|IntranetSectionAccess::WRITE|reconcileTpvFile/);
    assert.match(ajax,/SifInternalApiClient::inspectTpvFileFromRuntime\(\$actor,\$roles,\$payload\)/);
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
        showModal() { this.open=true; }
        close() { this.open=false; }
    }
    const ids = [...php.matchAll(/id="(tpv-[\w-]+)"/g)].map(m=>m[1]);
    const elements = Object.fromEntries(ids.map(id=>[id,new Element()]));
    const button = new Element();
    elements['tpv-main'].dataset.csrf='synthetic';
    elements['tpv-results'].hidden=true;
    assert.equal(elements['tpv-reconcile'],undefined);
    class FormDataDouble { constructor() { this.data={}; } set(k,v) { this.data[k]=v; } }
    const treeText=n=>[n.textContent,...n.children.map(treeText)].join(' ');
    const row = i => ({record:i,date:'2026-12-24',time:'10:00',order:String(i).padStart(8,'0'),type:'AUTHORIZATION',holder:'PROVA',concept:'<b>literal</b>',eur_cents:1234,status:i===101?'REVIEW':'MATCHED',sif_status:i===101?null:'MATCHED',sif_movement_count:i===101?null:1,legacy_status:i===101?'NOT_CHECKED':'ORDER_CANDIDATE',reasons:[]});
    const rows = Array.from({length:101},(_,i)=>({...row(i+1),incident_token:(i+1).toString(16).padStart(32,'0')}));
    Object.assign(rows[1],{status:'MISSING_SOURCE',sif_status:'MISSING_SOURCE',sif_movement_count:0,legacy_status:'NOT_FOUND',holder:'12345678X',concept:'Formació avançada',manual_handoff:'0123456789abcdef0123456789abcdef'});
    Object.assign(rows[2],{status:'MISSING_SOURCE',sif_status:'MISSING_SOURCE',sif_movement_count:0,legacy_status:'NOT_FOUND',holder:'X1234567L',type:'REFUND'});
    Object.assign(rows[3],{status:'CONFLICT',legacy_status:'AMOUNT_CONFLICT'});
    Object.assign(rows[4],{status:'POSSIBLE_MATCH',sif_status:'MISSING_SOURCE',sif_movement_count:0,legacy_status:'HOLDER_CANDIDATE'});
    Object.assign(rows[5],{status:'HISTORICAL',sif_status:'MISSING_SOURCE'});
    Object.assign(rows[6],{status:'PENDING'});
    Object.assign(rows[7],{status:'SIF_UNAVAILABLE',legacy_status:'ORDER_CANDIDATE'});
    Object.assign(rows[8],{status:'INCOMPLETE'});
    Object.assign(rows[9],{status:'IGNORED',reasons:['NOT_AUTHORIZED']});
    Object.assign(rows[10],{status:'DUPLICATE'});
    Object.assign(rows[11],{status:'FUTURE_UNKNOWN'});
    Object.assign(rows[12],{status:'REGISTERED_EVIDENCE_PENDING',sif_status:'REGISTERED_EVIDENCE_PENDING',difference_code:'SIF_CHARGE_WITH_UNCONFIRMED_SOURCE'});
    elements['tpv-page-size'].value='25';
    let calls=0, reports=0, available=true, archived=true, delivery="blocked";
    const context={document:{getElementById:id=>elements[id],createElement:()=>new Element(),createElementNS:()=>new Element()},
        FormData:FormDataDouble,window:{confirm:()=>true},
        fetch:async (url,options)=>{
            assert.equal(url,'/ajax/facturacio/analitzadorTPV.php');
            assert.equal(options.headers['X-CSRF-Token'],'synthetic');
            const action=options.body.data.action;
            if(action==='REPORT_INCIDENT'){
                reports++;
                assert.deepEqual(Object.keys(options.body.data).sort(),['action','incident_token','observations']);
                assert.equal(options.body.data.incident_token,rows[5].incident_token);
                assert.equal(options.body.data.observations,'Revisar històric');
                return {ok:true,json:async()=>({ok:true,report:{status:delivery,reference:'0123456789abcdef'}})};
            }
            calls++;
            assert.equal(action,'ANALYZE');
            return {ok:true,json:async()=>({ok:true,csv_archived:archived,result:{rows:available?rows:rows.map(r=>({...r,status:r.status==='REVIEW'?'REVIEW':'SIF_UNAVAILABLE',sif_status:'SIF_UNAVAILABLE',sif_movement_count:null})),sif_available:available,history_available:true,sif_diagnostic:available?null:{code:'TPV_PAY_QUERY',reference:'0123456789abcdef',http_status:503,pay_reference:'fedcba9876543210'}}})};
        }};
    vm.runInNewContext(read('public/js/facturacio-analitzador-tpv.js'),context);
    await elements['tpv-form'].fire('submit');
    assert.equal(elements['tpv-results'].hidden,false);
    assert.match(elements['tpv-message'].textContent,/Fitxer CSV desat a l’arxiu privat/);
    assert.equal(elements['tpv-reconcile'],undefined);
    const cards=elements['tpv-counts'].children;
    assert.equal(cards.length,7);
    assert.deepEqual(cards.map(b=>[b.dataset.status,b.children[0].textContent]),[['','101'],['REGISTERED','89'],['LEGACY_ONLY','1'],['MISSING','2'],['REVIEW','6'],['UNCHECKED','2'],['IGNORED','1']]);
    assert.equal(elements['tpv-rows'].children.length,25);
    assert.match(elements['tpv-page'].textContent,/1–25 de 101/);
    const action = i=>elements['tpv-rows'].children[i].children[6];
    const icons=i=>action(i).children[0].children;
    assert.equal(icons(1).length,4);
    for(let i=0;i<13;i++) assert.equal(icons(i)[3].disabled,false);
    assert.equal(icons(12)[2].disabled,true);
    assert.match(icons(12)[2].title,/ja consta al SIF/);
    assert.match(treeText(elements['tpv-rows'].children[12]),/Registrat · avís/);
    assert.match(elements['tpv-invoice-hint'].textContent,/1 cobrament/);
    assert.equal(icons(12)[3].dataset.icon,'flag');
    assert.equal(icons(1)[0].href,'/alumnes/mostrar-alumne/#/12345678X');
    assert.equal(icons(2)[0].href,'/alumnes/mostrar-alumne/#/X1234567L');
    assert.equal(icons(1)[2].href,'/facturacio/factures/crear-factura-manual/#tpv-handoff=0123456789abcdef0123456789abcdef');
    for(const i of [0,2,3,5,7,9,10])assert.equal(icons(i)[2].disabled,true);
    assert.equal(icons(5)[0].href,'/alumnes/mostrar-alumne/#/PROVA');
    icons(5)[3].fire('click');
    assert.equal(elements['tpv-incident-dialog'].open,true);
    assert.ok(treeText(elements['tpv-incident-summary']).includes('Només a GESTIÓ'));
    elements['tpv-incident-notes'].value='Revisar històric';
    await elements['tpv-incident-form'].fire('submit');
    assert.match(elements['tpv-incident-status'].textContent,/Correu no enviat/);
    assert.equal(elements['tpv-incident-submit'].disabled,false);
    delivery='sent';
    await elements['tpv-incident-form'].fire('submit');
    assert.match(elements['tpv-incident-status'].textContent,/servidor de correu l’ha acceptat/);
    assert.equal(elements['tpv-incident-submit'].disabled,true);
    await elements['tpv-incident-form'].fire('submit');
    assert.equal(reports,2);
    elements['tpv-incident-close'].fire('click');
    icons(7)[1].fire('click');
    assert.equal(elements['tpv-detail-dialog'].open,true);
    assert.ok(treeText(elements['tpv-detail-body']).includes('SIF'));
    elements['tpv-detail-close'].fire('click');
    assert.equal(elements['tpv-detail-dialog'].open,false);
    assert.equal(elements['tpv-rows'].children[0].children[3].children[1].textContent,'<b>literal</b>');
    elements['tpv-next'].fire('click');
    assert.match(elements['tpv-page'].textContent,/26–50 de 101/);
    elements['tpv-page-size'].value='50'; elements['tpv-page-size'].fire('change');
    assert.equal(elements['tpv-rows'].children.length,50);
    elements['tpv-page-size'].value='100'; elements['tpv-page-size'].fire('change');
    elements['tpv-next'].fire('click');
    assert.equal(elements['tpv-rows'].children.length,1);
    for(const query of ['formacio avancada','12345678x','00000002']) {
        elements['tpv-search'].value=query; elements['tpv-search'].fire('input');
        assert.equal(elements['tpv-rows'].children.length,1);
        assert.equal(elements['tpv-rows'].children[0].children[1].textContent,'00000002');
    }
    elements['tpv-reset'].fire('click');
    for (const [status,count] of [['REGISTERED',89],['LEGACY_ONLY',1],['MISSING',2],['REVIEW',6],['UNCHECKED',2],['IGNORED',1]]) {
        const card=cards.find(b=>b.dataset.status===status); card.fire('click');
        assert.equal(card.attributes['aria-pressed'],'true');
        assert.equal(elements['tpv-rows'].children.length,count);
    }
    cards.find(b=>b.dataset.status==='MISSING').fire('click');
    elements['tpv-search'].value='inexistent';elements['tpv-search'].fire('input');
    assert.match(elements['tpv-rows'].children[0].children[0].textContent,/No hi ha operacions/);
    assert.equal(elements['tpv-rows'].children[0].children[0].colSpan,7);
    elements['tpv-reset'].fire('click');
    assert.equal(elements['tpv-rows'].children.length,100);
    assert.equal(calls,1);
    available=false;archived=false;
    await elements['tpv-form'].fire('submit');
    assert.match(elements['tpv-message'].textContent,/No hem pogut completar/);
    assert.match(elements['tpv-message'].textContent,/No s’ha pogut desar una còpia del CSV/);
    assert.equal(elements['tpv-results'].hidden,false);
    assert.doesNotMatch(elements['tpv-message'].textContent,/SIF|TPV_PAY_QUERY/);
    assert.equal(elements['tpv-diagnostic'].hidden,false);
    assert.match(elements['tpv-diagnostic-text'].textContent,/TPV_PAY_QUERY · HTTP 503 · Ref. 0123456789abcdef · PAY fedcba9876543210/);
    assert.equal(icons(1)[2].disabled,true);
    assert.equal(icons(1)[2].href,undefined);
    assert.equal(icons(1)[3].disabled,false);
    assert.match(elements['tpv-invoice-hint'].textContent,/Cap cobrament apte/);
    assert.equal(calls,2);
    console.log('PASS FAC-001: unified operational filters, read-only analysis, safe actions, pagination, incomplete coverage');
})().catch(error=>{console.error(error);process.exitCode=1;});
