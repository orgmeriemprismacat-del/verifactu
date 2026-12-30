'use strict';
// Exercise the common invoice entry with no network or data writes.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const client=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const source=client.slice(client.indexOf('function openEnrollmentInvoices('),client.indexOf('function mountInvoiceEntry('));
const calls=[], tags=new Set(), headings=new Map();
let openFull;
const body={empty(){return this},append(){return this}};
const modal={0:{},length:1,find(){return body}};
const context={
    currentDni:'TEST',academicEnrollmentId:'',academicDetailActive:false,academicDetailVersion:0,navigationAllowed:()=>true,
    $:s=>{
        if(s.startsWith('meta')){const name=s.match(/name="([^"]+)"/)[1];return {length:tags.has(name)?1:0,attr:()=>tags.has(name)?'1':undefined};}
        return {text(value){headings.set(s,value);return this},attr(){return this},on(k,fn){openFull=fn;return this}};
    },
    window:{location:{assign:url=>calls.push(['route',url])},bootstrap:{Modal:{getOrCreateInstance:()=>({show(){calls.push('show')}})}}},
    academicModal:()=>modal,setEnrollmentModalContext:()=>{},invalidateAcademicDetail:()=>calls.push('invalidate'),
    notice:()=>calls.push('blocked'),legacyInvoicePanel:()=>calls.push('read-legacy-web'),economicHistoryPanel:(b,only,query)=>({load(){assert.equal(b,body);assert.equal(only,true);calls.push(query?'read-uc007':'read-selected-documents')}})
};
vm.createContext(context);vm.runInContext(source,context);
context.openEnrollmentInvoices('42');
assert.deepEqual(calls.splice(0),['blocked']);
tags.add('prisma-enrollment-invoices');
for(const id of ['0','-1','1/2','2147483648','a','42x']) context.openEnrollmentInvoices(id);
assert.deepEqual(calls,[]);
context.openEnrollmentInvoices('42');
assert.deepEqual(calls.splice(0),['invalidate','show','read-selected-documents']);
assert.equal(context.academicEnrollmentId,'42');
assert.equal(headings.get('#prisma-academic-context'),'Matrícula 42');
assert.equal(headings.get('#prisma-academic-title'),'Consulta factures');
tags.add('prisma-uc007-invoice-entry');
context.openEnrollmentInvoices('43');
assert.deepEqual(calls.splice(0),['invalidate','show','read-selected-documents']);
openFull();
assert.deepEqual(calls.splice(0),[['route','/alumnes/factura/#/enrollment/43']]);
tags.delete('prisma-enrollment-invoices');
context.openEnrollmentInvoices('43');
assert.deepEqual(calls.splice(0),['blocked']);
tags.delete('prisma-uc007-invoice-entry');
tags.add('prisma-uc007-query');
context.openEnrollmentInvoices('44');
assert.deepEqual(calls.splice(0),['invalidate','show','read-uc007']);
context.currentDni='';
context.openEnrollmentInvoices('43');
assert.deepEqual(calls,[]);
console.log('V12 invoice route: existing gates, exact enrollment, selected document fallback PASS');

assert(client.includes("data-v12-invoice-linked"));
assert(client.includes("!invoiceEnabled || !linked"));
assert(client.includes("function verifyVisibleInvoiceLinks()"));
assert(client.includes("active<2"));
assert(client.includes("result.coverage==='SELECTED_DOCUMENTS'"));
assert(client.includes("$(this).prop('disabled') || $(this).attr('data-v12-invoice-linked')!=='1'"));
console.log('V12 invoice row evidence: static gate PASS');


context.currentDni='TEST';tags.clear();tags.add('prisma-legacy-enrollment-invoices');
context.openEnrollmentInvoices('42');
assert.deepEqual(calls.splice(0),['invalidate','show','read-legacy-web']);
tags.add('prisma-uc007-query');
context.openEnrollmentInvoices('42');
assert.deepEqual(calls.splice(0),['invalidate','show','read-uc007','read-legacy-web']);
const endpoint=fs.readFileSync(path.join(__dirname,'../app/ajax/alumnes/consulta.php'),'utf8');
const legacy=fs.readFileSync(path.join(__dirname,'../app/IntranetLegacyEnrollmentInvoices.php'),'utf8');
assert.match(endpoint,/legacy_enrollment_invoice_pdf/);
assert.match(endpoint,/\$positiveId\(\$input\['document_id'\]\)/);
assert.match(legacy,/i\.ID=\? AND BINARY i\.DNI=BINARY \?/);
assert.match(legacy,/AND f\.id=\? LIMIT 2/);
assert.match(legacy,/LegacyInvoiceReadAuthorization::assertCanView/);
assert.doesNotMatch(legacy,/(?:UPDATE|INSERT|DELETE)\s+(?:INTO\s+|FROM\s+)?(?:factures|inscripcions)/i);
assert.match(client,/response\.headers\.get\('Content-Type'\)/);
console.log('Independent WEB historical entry and exact read-only document scope PASS');

assert.match(endpoint,/legacy_enrollment_invoice_preview/);
assert.match(endpoint,/Content-Security-Policy: sandbox/);
assert.match(legacy,/public static function preview\(array \$row\)/);
assert.match(client,/sandbox="" referrerpolicy="no-referrer"/);
assert.match(client,/parts\[0\]!==['"]%PDF-['"]/);
assert.match(legacy,/self::isCompletePdf\(\$bytes\)/);
console.log('WEB sandboxed preview, separate download and PDF signature PASS');

const css=fs.readFileSync(path.join(__dirname,'../public/css/alumnes-mostrar-alumne.css'),'utf8');
assert.match(css,/modal-content:has\(\.v12-invoice-panel\) > \.modal-header\s*\{\s*background:#486aa9!important/);
assert.match(css,/modal-content:has\(\.v12-invoice-panel\) \.v12-invoice-secondary\s*\{\s*background:#f0f8ff!important/);
assert.match(client,/v12-invoice-preview-head/);
console.log('Scoped invoice palette overrides common modal without altering other views PASS');

assert.match(css,/modal-content:has\(\.v12-invoice-panel\) > \.modal-header > \.btn-close\s*\{\s*background:transparent!important;color:#fff!important/);

// Execute the real visible-row probe. Only the authenticated read is stubbed.
const probeSource=client.slice(client.indexOf('    var invoiceLinkObserver ='),client.indexOf('    function toggleEnrollmentGroups('));
let records, pending;
function verifyRows(documents, expected, override={}, stale=false) {
    records=[{id:'factura-42',attrs:{},disabled:true},{id:'factura-43',attrs:{},disabled:true}];pending=[];
    function $probe(selector) {
        if (selector.startsWith('meta')) return {attr:()=>selector.includes('uc007-query')?'1':undefined};
        const collection=rows=>({filter(fn){return collection(typeof fn==='function'?rows.filter(row=>fn.call(row)):rows);},
            each(fn){rows.forEach(row=>fn.call(row));return this;},
            attr(k,v){rows.forEach(row=>row.attrs[k]=v);return this;},
            prop(k,v){rows.forEach(row=>row[k]=v);return this;}});
        return collection(records);
    }
    const p=vm.createContext({currentDni:'TEST',navigationVersion:1,$:$probe,window:{},
        read(action,data){assert.equal(action,'enrollment_invoice_query');assert.equal(data.dni,'TEST');
            const r={data,done(fn){this.success=fn;return this;},fail(fn){this.failure=fn;return this;},always(fn){this.final=fn;return this;}};
            pending.push(r);return r;}});
    vm.runInContext(probeSource,p);p.verifyVisibleInvoiceLinks();
    assert.equal(pending.length,2);
    if(stale)p.navigationVersion++;
    pending[0].success({ok:true,id:42,coverage:'SELECTED_DOCUMENTS',documents,...override});pending[0].final();
    pending[1].success({ok:true,id:43,coverage:'SELECTED_DOCUMENTS',documents:[]});pending[1].final();
    assert.equal(records[0].disabled,!expected);assert.equal(records[1].disabled,true);
}
verifyRows([{reference:''},{reference:'A2026/TEST'}],true);
verifyRows([{reference:'   '}],false);
verifyRows([{reference:'A2026/TEST'},null],false);
verifyRows([{reference:'A2026/TEST'}],false,{id:43});
verifyRows([{reference:'A2026/TEST'}],false,{},true);
console.log('Multiple documents, no positive reference, malformed/wrong/stale scope: row activation PASS');
