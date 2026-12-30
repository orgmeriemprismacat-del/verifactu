'use strict';
// Exercise the production history-panel callbacks against synthetic Deferreds.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const source=read('public/js/alumnes-mostrar-alumne.js');
const slice=source.slice(source.indexOf('    function legacyInvoicePanel('),source.indexOf('    // One Bootstrap shell, two views.'));
assert(slice.length>100);
const made=[], requests=[];
let flag=true, pdfChannel='READY';
const downloads=[], revoked=[], fetches=[], saved=[];
function node(key) {
    const n={key,value:'',length:1,0:{isConnected:true,focus(){}},children:[],handlers:{},disabled:false,
        appendTo(parent){parent.append(this);return this;},insertAfter(parent){parent.append(this);return this;},insertBefore(parent){parent.append(this);return this;},
        append(...items){items.forEach(i=>this.children.push(i));return this;},
        empty(){this.children=[];this.value='';return this;},
        text(v){if(v===undefined)return this.value;this.value=v;return this;},
        prop(k,v){if(k==='disabled'&&v===undefined)return this.disabled;if(k==='disabled')this.disabled=v;return this;},on(k,fn){this.handlers[k]=fn;return this;},
        attr(k,v){this[k]=v;return this;},addClass(){return this;},remove(){this[0].isConnected=false;return this;}};
    made.push(n);return n;
}
function $(key='') {
    if(key===''||key.startsWith('meta')) return {length:key&&flag?1:0,attr(){return pdfChannel;}};
    return node(key);
}
const c=vm.createContext({$,academicEnrollmentId:'42',currentDni:'TEST',academicDetailVersion:1,academicDetailActive:true,
    economicRequest:null,csrf:'test-csrf',api:'/ajax/alumnes/consulta.php',errorMessage:(_,fallback)=>fallback,
    document:{createElement(){return {click(){saved.push(this.download)},remove(){}}},body:{appendChild(){}}},
    window:{AbortController, setTimeout(fn,ms){const t=setTimeout(fn,ms);if(ms===15000)t.unref();return t;}, clearTimeout, fetch(url,opts){return new Promise(resolve=>fetches.push({url,opts,resolve}));},
        URL:{createObjectURL(){downloads.push('blob:fixture');return 'blob:fixture';},revokeObjectURL(url){revoked.push(url);}}},
    read(action,data){
        const r={action,data,done(f){this.success=f;return this;},fail(f){this.failure=f;return this;},always(f){this.final=f;return this;},
            resolve(x){this.success(x);this.final();},reject(xhr={}){this.failure(xhr,'error');this.final();}};
        requests.push(r);return r;
    }});
vm.runInContext(slice,c);
vm.runInContext(source.slice(source.indexOf('    var enrollmentInvoicePreview ='),source.indexOf('    var enrollmentInvoicePreview =')+
    source.slice(source.indexOf('    var enrollmentInvoicePreview =')).indexOf('\n    }')+7),c);
const valid={ok:true,id:42,coverage:'SELECTED_DOCUMENTS_AND_MOVEMENTS',
    documents:[{reference:'DOC <img>',scope:'document',pending:'5,00'}],
    movements:[{origin:42,destination:44,amount:'12,30',currency:'EUR'}],
    payments:[{type:'CHARGE',state:'CONFIRMED',transaction_amount:'100,25',allocations:[{invoice:'DOC',amount:'17,30'}]}],
    actions:[{kind:'Acció de pagament',action:'REFUND',state:'REQUESTED'}],
    fund_balances:[{IMPORT_DISPONIBLE:'OTHER'}]};
const panel=c.economicHistoryPanel(node('payment'));
assert.equal(requests.length,0,'explicit load');
const button=made.find(n=>n.key.includes('Consulta les gestions SIF'));
panel.load();panel.load();
assert.equal(requests.length,1);assert.equal(button.disabled,true);
assert.equal(requests[0].action,'economic_history');assert.deepEqual(JSON.parse(JSON.stringify(requests[0].data)),{id:'42',dni:'TEST'});
requests[0].resolve(valid);
const content=made.find(n=>n.key.includes('v3-history-content'));
function flatten(n){return typeof n==='string'?n:[n.value,...n.children.map(flatten)].join(' ');}
assert.match(flatten(content),/Pendent documental SIF: 5,00 €/);
assert.match(flatten(content),/Import de la transacció completa: 100,25 €/);
assert.match(flatten(content),/Assignació a factura DOC · 17,30 €/);
assert(!flatten(content).includes('OTHER'));
assert.equal(button.disabled,false);
panel.load();assert.equal(requests.length,1,'same panel reused when navigating');
button.handlers.click();assert.equal(requests.length,2);
assert.equal(flatten(content),'','old data cleared on re-read');
requests[1].resolve({...valid,id:43});
assert.equal(flatten(content),'','wrong scope must not render');
button.handlers.click();requests[2].reject();assert.equal(button.disabled,false,'retry after error');
button.handlers.click();c.academicEnrollmentId='43';c.academicDetailVersion++;
requests[3].resolve(valid);assert.equal(flatten(content),'','late response cannot render');
c.academicEnrollmentId='42';c.currentDni='OTHER';
const p2=c.economicHistoryPanel(node('new-payment'));p2.load();
c.currentDni='TEST';requests[4].resolve(valid);
assert.equal(made.filter(n=>n.key.includes('v3-history-content')).at(-1).children.length,0,'changed DNI');
flag=false;c.academicDetailVersion++;
const p3=c.economicHistoryPanel(node('flags-off'));p3.load();assert.equal(requests.length,5,'flags off: no request');
flag=true;c.academicDetailVersion++;
const invoicePanel=c.economicHistoryPanel(node('invoice-only'),true);
invoicePanel.load();
assert.equal(requests.length,6);
assert.equal(requests[5].action,'enrollment_invoices');
requests[5].resolve({...valid,coverage:'SELECTED_DOCUMENTS',documents:[
    {...valid.documents[0],historical:true,pdf_ids:[],pdf_diagnostic:'NO_RECORD'},
    {reference:'R-1',rectificative:true,pdf_ids:[],pdf_diagnostic:'NOT_READY',invoice_total:'-1234.56',date:'2026-11-19 09:43:01',state:'ISSUED',payment_state:'PAID'},
    {reference:'F-1',rectified_original:true,pdf_ids:[]}
],payments:[],movements:[],actions:[]});
const invoiceContent=made.filter(n=>n.key.includes('v3-history-content')).at(-1);
assert.match(flatten(invoiceContent),/DOC <img> · Històrica/);
assert.match(flatten(invoiceContent),/R-1 · Rectificativa/);
assert.match(flatten(invoiceContent),/F-1 · Original rectificada/);
assert.match(flatten(invoiceContent),/19\/11\/2026 · Emesa/);
assert.match(flatten(invoiceContent),/Total factura: -1\.234,56 €/);
assert.match(flatten(invoiceContent),/Pagada/);
assert.match(flatten(invoiceContent),/no retorna cap registre PDF accessible/);
assert.match(flatten(invoiceContent),/encara no és apte/);
assert(!flatten(invoiceContent).includes('Pagaments i devolucions relacionats'));
// An operation can finish while the old history request is in flight.
const refreshed=c.economicHistoryPanel(node('money'));
refreshed.load();assert.equal(requests.length,7);
refreshed.refresh();refreshed.refresh();
const refreshedContent=made.filter(n=>n.key.includes('v3-history-content')).at(-1);
requests[6].resolve(valid);
assert.equal(flatten(refreshedContent),'','pre-operation response cannot repaint the money view');
assert.equal(requests.length,8,'coalesce overlapping refreshes into a fresh scoped read');
requests[7].resolve({...valid,movements:[{origin:42,destination:44,amount:'23,45',currency:'EUR'}]});
assert.match(flatten(refreshedContent),/23,45 €/);
refreshed.refresh();assert.equal(requests.length,9);
assert.equal(flatten(refreshedContent),'','old amounts cleared immediately');
c.academicDetailVersion++;requests[8].resolve(valid);
assert.equal(flatten(refreshedContent),'','refresh cannot update a replaced modal');
const api=read('app/ajax/alumnes/consulta.php'),server=read('app/IntranetEnrollmentEconomicHistory.php');
assert(api.includes("'refund_summary', 'economic_history', 'enrollment_invoices', 'course_change_context'"));
assert(api.includes("$hasExactFields($input, ['id','dni'])"));
assert(api.includes('IntranetEnrollmentEconomicHistory::read($user,$positiveId'));
assert(server.includes("'projection']??null)!=='FULL'")&&server.includes("['DNI']??null)!==$dni"));
assert(server.includes('SIF_UC042_ECONOMIC_UI_ENABLED')&&server.includes('SIF_STUDENT_ECONOMIC_READ_ENABLED'));
assert(server.includes('assertDevStudentEconomicsTransport()') && read('app/SifInternalApiClient.php').includes("!=='pay-dev.prisma.cat'") && server.includes('WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2'));
const selectedResponse=server.slice(server.indexOf('private static function selectedResponse('),server.indexOf('public static function readCaseInvoice('));
const ordinaryRead=server.slice(server.indexOf('public static function read('),server.indexOf('public static function readiness('));
const caseRead=server.slice(server.indexOf('public static function readCaseInvoice('),server.indexOf('public static function selectCaseInvoice('));
assert.equal((selectedResponse.match(/self::assertEnrollment\(\$id,\$dni\);/g)||[]).length,1,'scope checked before signed read');
assert.equal((ordinaryRead.match(/self::assertEnrollment\(\$id,\$dni\);/g)||[]).length,1,'scope rechecked after ordinary projection');
assert.equal((caseRead.match(/self::assertEnrollment\(\$id,\$dni\);/g)||[]).length,1,'scope rechecked after exact FAC044 document selection');
assert(!/\b(?:INSERT INTO|UPDATE |DELETE FROM|fund_balances|credit_balances|active_credit|invoice_outstanding_total)/.test(server));
assert(source.includes('payment.append(history.panel)')&&source.includes('history.load()'));
// The independent UC007 reader pages through visible invoices without the UC042 flag.
flag=false;pdfChannel='DISABLED';c.academicDetailVersion++;
const paged=c.economicHistoryPanel(node('uc007-context'),true,true);
paged.load();
assert.equal(requests.at(-1).action,'enrollment_invoice_query');
assert.equal(requests.at(-1).data.offset,0);
const firstPage={...valid,coverage:'SELECTED_DOCUMENTS',documents:[{reference:'A'}],
    payments:[],movements:[],actions:[],offset:0,next_offset:1,has_more:true};
requests.at(-1).resolve(firstPage);
assert.match(flatten(made.filter(n=>n.key.includes('v3-history-content')).at(-1)),/UC080 desactivat/);
made.filter(n=>n.key.includes('>Següents<')).at(-1).handlers.click();
assert.equal(requests.at(-1).data.offset,1);
requests.at(-1).resolve({...firstPage,documents:[{reference:'B'}],offset:1,next_offset:2,has_more:false});
made.filter(n=>n.key.includes('>Anteriors<')).at(-1).handlers.click();
assert.equal(requests.at(-1).data.offset,0);
requests.at(-1).resolve(firstPage);
// An empty authorized SIF result is not proof of PDF channel readiness.
pdfChannel='READ_GATE_BOOTSTRAP_MISMATCH';c.academicDetailVersion++;
const emptyPanel=c.economicHistoryPanel(node('empty-invoices'),true,true);
emptyPanel.load();
const emptyContent=made.filter(n=>n.key.includes('v3-history-content')).at(-1);
const emptyStatus=made.filter(n=>n.key.includes('<p class="small mb-2"')).at(-1);
const emptyResponse={...firstPage,documents:[],offset:0,next_offset:0,has_more:false};
requests.at(-1).resolve(emptyResponse);
assert.match(emptyStatus.value,/Cap factura accessible al SIF/);
assert.match(flatten(emptyContent),/versió desplegada de la sessió no coincideix/);
emptyPanel.refresh();
requests.at(-1).reject({status:503,getResponseHeader:k=>k==='X-Intra-Invoice-Reference'?'1234567890abcdef':null,responseJSON:{message:'untrusted'}});
assert.match(emptyStatus.value,/temporalment no disponible.*1234567890abcdef/);
assert(!emptyStatus.value.includes('untrusted'));
assert.match(flatten(emptyContent),/versió desplegada de la sessió no coincideix/);
emptyPanel.refresh();
requests.at(-1).reject({status:403,getResponseHeader:()=>'<img>'});
assert.match(emptyStatus.value,/denegat/);
assert(!emptyStatus.value.includes('<img>'));
flag=true;pdfChannel='READY';
emptyPanel.refresh();requests.at(-1).resolve(emptyResponse);
assert(!flatten(emptyContent).includes('UC080'));
assert(api.includes("['enrollment_invoice_query','enrollment_invoices','legacy_enrollment_invoices','legacy_enrollment_invoice_preview','legacy_enrollment_invoice_pdf']"));
async function testPdfViewer(){
    c.academicDetailVersion++;
    const p=c.economicHistoryPanel(node('pdf-panel'),true);
    p.load();
    const response={...valid,coverage:'SELECTED_DOCUMENTS',documents:[{reference:'R-2',rectificative:true,pdf_ids:[17]}],
        payments:[],movements:[],actions:[]};
    requests.at(-1).resolve(response);
    let view=made.filter(n=>n.key.includes('>Veure factura<')).at(-1);
    view.handlers.click();
    assert.equal(fetches[0].url,'/ajax/alumnes/sifDocument.php');
    assert.equal(fetches[0].opts.method,'POST');
    assert.deepEqual(JSON.parse(fetches[0].opts.body),{document_id:17,enrollment_context:{id:'42',dni:'TEST',channel:'UC042',offset:0}});
    assert.equal(fetches[0].opts.headers['X-CSRF-Token'],'test-csrf');
    fetches[0].resolve({ok:false,status:403,headers:{get:k=>k==='X-Intra-Invoice-Reference'?'1234567890abcdef':'application/json'}});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(downloads.length,0,'JSON error never becomes a PDF');
    assert.match(made.filter(n=>n.key.includes('role="status"')&&n.key.includes('<p')).at(-1).value,/Accés al PDF denegat.*1234567890abcdef/);
    assert.equal(view.disabled,false);
    view.handlers.click();
    const refresh=made.filter(n=>n.key.includes('>Consulta factures<')).at(-1);
    refresh.handlers.click();
    assert.equal(fetches[1].opts.signal.aborted,true,'changing page aborts pending PDF');
    fetches[1].resolve({ok:true,headers:{get:()=> 'application/pdf'},blob:()=>Promise.resolve(new Blob(['%PDF-1.4 fixture %%EOF']))});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(downloads.length,0,'stale PDF cannot enter refreshed viewer');
    requests.at(-1).resolve(response);
    view=made.filter(n=>n.key.includes('>Veure factura<')).at(-1);
    view.handlers.click();
    fetches[2].resolve({ok:true,headers:{get:()=> 'application/pdf'},blob:()=>Promise.resolve(new Blob(['%PDF-1.4 truncated']))});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(downloads.length,0,'truncated PDF must not open');
    view.handlers.click();
    fetches[3].resolve({ok:true,headers:{get:()=> 'application/pdf'},blob:()=>Promise.resolve(new Blob(['%PDF-1.4 fixture %%EOF']))});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(made.filter(n=>n.key.includes('Visor de factura PDF')).at(-1).src,'blob:fixture');
    made.filter(n=>n.key.includes('>Tanca el visor<')).at(-1).handlers.click();
    assert.deepEqual(revoked,['blob:fixture']);
}
async function testLegacyViewer(){
    c.academicDetailVersion++;
    c.legacyInvoicePanel(node('legacy-panel'));
    assert.equal(requests.at(-1).action,'legacy_enrollment_invoices');
    assert.deepEqual(JSON.parse(JSON.stringify(requests.at(-1).data)),{id:'42',dni:'TEST'});
    const response={ok:true,id:42,coverage:'LEGACY_WEB_GROUP',status:'LINKED',pdf_readiness:'READY',documents:[
        {id:101,reference:'LEGACY/A',date:'2023-10-12',total:'90.00',rectificative:false,copy_available:true},
        {id:102,reference:'LEGACY/R',date:'2023-11-12',total:'-90.00',rectificative:true,copy_available:true},
        {id:103,reference:'DRAFT',date:'2023-12-12',total:'90.00',rectificative:false,copy_available:false,preview_available:true},
        {id:104,reference:'INCOMPLETE',date:'',total:'',rectificative:false,copy_available:false,preview_available:false}]};
    requests.at(-1).resolve(response);
    const legacyContent=made.filter(n=>n.key.includes('v3-history-content')).at(-1);
    const legacyStatus=made.filter(n=>n.key.includes('class="small mb-2"')&&n.key.includes('role="status"')).at(-1);
    assert.match(flatten(legacyContent),/LEGACY\/R · Rectificativa/);
    assert.match(flatten(legacyContent),/No consta emesa o completa/);
    assert.match(flatten(legacyContent),/Generació no acreditada/);
    const draftView=made.filter(n=>n.key.includes('>Veure dades<')).at(-1);
    const draftDownloads=saved.length;
    draftView.handlers.click();
    assert.equal(fetches.at(-1).url,'/ajax/alumnes/consulta.php?action=legacy_enrollment_invoice_preview');
    assert.equal(JSON.parse(fetches.at(-1).opts.body).document_id,'103');
    fetches.at(-1).resolve({ok:true,headers:{get:()=> 'text/html'},text:()=>Promise.resolve('<!DOCTYPE html><html><meta http-equiv="Content-Security-Policy"><body>VISTA INFORMATIVA</body></html>')});
    await new Promise(resolve=>setImmediate(resolve));
    assert.match(legacyStatus.value,/Vista informativa/);
    assert.equal(saved.length,draftDownloads);
    made.filter(n=>n.key.includes('>Tanca el visor<')).at(-1).handlers.click();
    const view=made.filter(n=>n.key.includes('>Veure factura<')).at(-1);
    view.handlers.click();
    assert.equal(fetches.at(-1).url,'/ajax/alumnes/consulta.php?action=legacy_enrollment_invoice_preview');
    assert.deepEqual(JSON.parse(fetches.at(-1).opts.body),{id:'42',dni:'TEST',document_id:'102'});
    const before=downloads.length;
    fetches.at(-1).resolve({ok:false,status:403,headers:{get:key=>key==='X-Intra-Invoice-Reference'?'1234567890abcdef':'application/json'}});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(downloads.length,before,'legacy JSON cannot open a viewer');
    assert.match(legacyStatus.value,/Referència: 1234567890abcdef/);
    const html='<!DOCTYPE html><html><meta http-equiv="Content-Security-Policy"><body>Factura TEST</body></html>';
    view.handlers.click();
    fetches.at(-1).resolve({ok:true,headers:{get:()=> 'text/html; charset=utf-8'},text:()=>Promise.resolve(html)});
    await new Promise(resolve=>setImmediate(resolve));
    const frame=made.filter(n=>n.key.includes('Visor de còpia de factura històrica')).at(-1);
    assert.equal(frame.srcdoc,html);assert.match(frame.key,/sandbox=""/);
    made.filter(n=>n.key.includes('>Tanca el visor<')).at(-1).handlers.click();
    const download=made.filter(n=>n.key.includes('>Descarregar PDF<')).at(-1);
    download.handlers.click();
    assert.equal(fetches.at(-1).url,'/ajax/alumnes/consulta.php?action=legacy_enrollment_invoice_pdf');
    fetches.at(-1).resolve({ok:true,headers:{get:()=> 'application/pdf'},blob:()=>Promise.resolve(new Blob(['not a PDF']))});
    await new Promise(resolve=>setImmediate(resolve));assert.equal(saved.length,0);
    download.handlers.click();
    fetches.at(-1).resolve({ok:true,headers:{get:()=> 'application/pdf'},blob:()=>Promise.resolve(new Blob(['%PDF-1.4 truncated']))});
    await new Promise(resolve=>setImmediate(resolve));assert.equal(saved.length,0);
    assert.match(legacyStatus.value,/PDF complet i vàlid/);
    download.handlers.click();
    fetches.at(-1).resolve({ok:true,headers:{get:()=> 'application/pdf'},blob:()=>Promise.resolve(new Blob(['%PDF-1.4 fixture %%EOF\n']))});
    await new Promise(resolve=>setImmediate(resolve));assert.deepEqual(saved,['factura-historica-102.pdf']);
    view.handlers.click();
    const cancelled=fetches.at(-1);
    c.releaseEnrollmentInvoicePreview();
    assert.equal(cancelled.opts.signal.aborted,true);
    assert.match(legacyStatus.value,/cancel·lada/);
    cancelled.resolve({ok:true,headers:{get:()=> 'text/html'},text:()=>Promise.resolve(html)});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(view.disabled,false);
    const refresh=made.filter(n=>n.key.includes('Actualitza l’històric WEB')).at(-1);
    refresh.handlers.click();
    requests.at(-1).resolve({...response,pdf_readiness:'VENDOR_MISSING'});
    assert.match(flatten(legacyContent),/Falta el motor PDF/);
    const noPdfDownload=made.filter(n=>n.key.includes('>Descarregar PDF<')).at(-1);
    const noPdfView=made.filter(n=>n.key.includes('>Veure factura<')).at(-1);
    assert.equal(noPdfDownload.disabled,true);
    noPdfView.handlers.click();
    fetches.at(-1).resolve({ok:true,headers:{get:()=> 'text/html'},text:()=>Promise.resolve(html)});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(made.filter(n=>n.key.includes('Visor de còpia de factura històrica')).at(-1).srcdoc,html);
    assert.equal(noPdfDownload.disabled,true,'preview never enables unavailable download');
    refresh.handlers.click();
    requests.at(-1).resolve({...response,status:'MISSING_ROWS',documents:[]});
    assert.match(legacyStatus.value,/no hi ha documents/);
    refresh.handlers.click();c.academicDetailVersion++;requests.at(-1).resolve(response);
    assert.equal(legacyContent.children.length,0,'legacy response stale after changing enrollment');
}
testPdfViewer().then(testLegacyViewer).then(()=>console.log('Consulta alumne economic history: UI race, retry, PDF error/selection and static boundary PASS'))
    .catch(error=>{console.error(error);process.exitCode=1;});
