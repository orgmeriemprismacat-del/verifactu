// Execute the actual presentation and contextual invoice resolver functions.
// No financial mutation or substitute runtime service: test-only inputs.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const css=fs.readFileSync(__dirname+'/../public/css/gestio-devolucions.css','utf8');
const row={case_id:'fixture',state:'AUTHORIZED',g:0,due:18000,reserved_cents:18000,undecided:0,
    requested_cents:18000,authorized_cents:18000,confirmed_cents:0,version:1,
    manage:true,decide:true,origin:'Baixa',enrollment_ids:[42,43],
    charges:[{method:'REDSYS',reference:'ORDER-1',owner:'fixture',cents:18000}],
    invoices:[{number:'A2026/2947',type:'F1',cents:18000}]};
const nodes={inbox:{dataset:{reconcile:'1',register:'1',invoiceQuery:'1',invoices:'0',invoiceDocument:'1'}}};
for(const id of ['total','partial','redsys','bank','value','balance','method']) nodes[id]={
    disabled:false,value:'',setAttribute(k,v){this[k]=v;},getAttribute(k){return this[k]??null;}
};
const requests=[];
let responses=[];
const context={
    $:id=>nodes[id], esc:v=>String(v), eur:n=>String(n), madridDay:()=> '2026-12-27',
    editable:true, staleCases:new Set(), canSettle:c=>c.g<2&&c.due>0, glyph:{},projectionLabels:{},
    fetch:async(url,options)=>{
        requests.push({url,options,body:JSON.parse(options.body)});
        const result=responses.shift();
        return {ok:result!==undefined,json:async()=>result};
    }
};
vm.runInNewContext(source.slice(source.indexOf('const returnStage='),source.indexOf('const badge ='))+
    source.slice(source.indexOf('const unresolvedFiscalAmount'),source.indexOf('const amountFor'))+
    source.slice(source.indexOf('const canLink='),source.indexOf('function bindReceipt('))+
    source.slice(source.indexOf('function bindPayment('),source.indexOf('const token='))+
    source.slice(source.indexOf('function facts('),source.indexOf('function pendingCourseChangeLink('))+
    source.slice(source.indexOf('function invoiceScope('),source.indexOf('function bindInvoiceDocuments('))+
    ';globalThis.api={isRedsysCharge,canLink,payment,bindPayment,workflowAccessNotice,invoiceScope,findCaseInvoice,facts};',context);
const a=context.api;
(async()=>{
    for(const method of ['REDSYS','Redsys','redsys',' REDSYS ']) assert.equal(a.isRedsysCharge({method}),true);
    for(const method of ['TRANSFERENCIA','TPV','NOT_REDSYS',null]) assert.equal(a.isRedsysCharge({method}),false);
    assert.ok(a.payment(row).includes('id="proof"'));
    a.bindPayment(row);
    assert.equal(nodes.redsys.disabled,false);
    assert.equal(nodes.redsys['aria-pressed'],'true');
    assert.match(nodes.method.innerHTML,/ORDER-1/);
    assert.doesNotMatch(nodes.method.innerHTML,/id="returnRef" disabled/);
    nodes.partial.onclick();
    nodes.value.value='72,50';
    nodes.partial.onclick();
    assert.equal(nodes.value.value,'72,50');
    // Re-selecting the same method must not replace the input node/value.
    const oldMethod=nodes.method.innerHTML;
    nodes.method.innerHTML='existing reference field';
    nodes.redsys.onclick();
    assert.equal(nodes.method.innerHTML,'existing reference field');
    nodes.method.innerHTML=oldMethod;
    nodes.bank.onclick();
    assert.match(nodes.method.innerHTML,/Referència de la transferència/);
    for(const version of [undefined,0,-1,'1',4294967296])assert.equal(a.canLink({...row,version}),false);
    const readOnly={...row,manage:false,decide:false};
    assert.equal(a.canLink(readOnly),false);
    assert.doesNotMatch(a.payment(readOnly),/id="proof"/);
    assert.match(a.payment(readOnly),/només de consulta/);
    assert.match(a.payment(readOnly),/id="returnRef" disabled/);
    assert.match(a.payment(readOnly),/id="redsys" disabled/);
    assert.match(a.payment(readOnly),/id="bank" disabled/);
    assert.match(a.payment(readOnly),/Seleccionar fitxer/);
    a.bindPayment(readOnly);
    const fiscal={...row,state:'FISCAL_REVIEW',g:2,requested_cents:0,authorized_cents:0,confirmed_cents:0,reserved_cents:0,due:0,undecided:0,charges:[],history:[],origin:'Anul·lació de curs',fiscal_status:'PENDING_REVIEW'};
    assert.match(a.facts(fiscal),/Cap retorn autoritzat · import pendent de revisió fiscal i econòmica/);
    assert.doesNotMatch(a.facts(fiscal),/Sense import a retornar/);
    assert.match(a.payment(fiscal),/Sense reserva acreditada · pendent de revisió/);
    assert.doesNotMatch(a.payment(fiscal),/id="proof"/);
    assert.match(a.facts({...fiscal,usoc_entity_account:true}),/Cap import autoritzat en aquest estat/);
    const decision={...readOnly,state:'DECISION_REQUIRED',g:2,due:0,origin:'Anul·lació de curs'};
    assert.match(a.workflowAccessNotice(decision),/No es poden registrar decisions/);
    nodes.inbox.dataset.reconcile='0';
    assert.match(a.payment(row),/verificació privada de justificants no està habilitada/);
    context.editable=false;
    assert.match(a.payment(row),/sessió només té accés de consulta/);
    context.editable=true;
    nodes.inbox.dataset.reconcile='1';
    assert.match(css,/#refund-workspace #modal header #title\{color:#fff/);
    assert.match(source,/Aquesta pantalla no ordena devolucions al banc/);
    assert.match(source,/data-invoice-row/);
    assert.match(source,/returnStage\(c\)&&!specialistCase\(c\)\?'<button id="reviewReturn"/);
    const uuid='11111111-1111-4111-8111-111111111111';
    const match={uuid_factura:uuid,num_visible:row.invoices[0].number,tipus_factura:'F1'};
    const success={ok:true,has_more:false,count:1,results:[match]};
    const view={ok:true,invoice:match,lines:[],documents:[]};
    responses=[success,view];
    assert.equal((await a.findCaseInvoice(row,row.invoices[0])).invoice.uuid_factura,uuid);
    assert.deepEqual(requests[0].body,{action:'search',criteria:{num_visible:'A2026/2947',source_type:'INSCRIPCIO',source_ids:[42,43]},limit:2});
    assert.deepEqual(requests[1].body,{action:'view',uuid_factura:uuid});
    responses=[success,view];
    assert.equal((await a.findCaseInvoice({...row,enrollment_ids:[42]},row.invoices[0])).invoice.uuid_factura,uuid);
    assert.deepEqual(requests[2].body,{action:'search',criteria:{num_visible:'A2026/2947',source_type:'INSCRIPCIO',source_ids:[42],enrollment_offset:0},limit:2});
    assert.ok(requests.every(r=>r.url==='/ajax/alumnes/sifFactures.php'&&r.options.credentials==='same-origin'));
    for(const result of [{...success,has_more:true},{...success,count:0,results:[]},
        {...success,count:2,results:[match,match]},{...success,results:[{...match,num_visible:'OTHER'}]}]){
        responses=[result];await assert.rejects(a.findCaseInvoice(row,row.invoices[0]));
    }
    responses=[success,{...view,invoice:{...match,uuid_factura:'22222222-2222-4222-8222-222222222222'}}];
    await assert.rejects(a.findCaseInvoice(row,row.invoices[0]));
    const before=requests.length;
    for(const ids of [[],[42,0],[42,'43'],Array.from({length:201},(_,i)=>i+1)]){
        await assert.rejects(a.findCaseInvoice({...row,enrollment_ids:ids},row.invoices[0]));
    }
    nodes.inbox.dataset.invoiceQuery='0';
    await assert.rejects(a.findCaseInvoice(row,row.invoices[0]));
    assert.equal(requests.length,before);
    console.log('PASS FAC044 uppercase Redsys, receipt/decision ACL, title, exact contextual invoice read and fail-closed paths');
})().catch(err=>{console.error(err);process.exitCode=1;});
