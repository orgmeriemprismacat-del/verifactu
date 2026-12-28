'use strict';
// Exercise the common invoice entry with no network or data writes.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const client=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const source=client.slice(client.indexOf('function openEnrollmentInvoices('),client.indexOf('function mountInvoiceEntry('));
const calls=[], tags=new Set();
let openFull;
const body={empty(){return this},append(){return this}};
const modal={0:{},length:1,find(){return body}};
const context={
    currentDni:'TEST',academicEnrollmentId:'',academicDetailActive:false,academicDetailVersion:0,navigationAllowed:()=>true,
    $:s=>{
        if(s.startsWith('meta')){const name=s.match(/name="([^"]+)"/)[1];return {length:tags.has(name)?1:0,attr:()=>tags.has(name)?'1':undefined};}
        return {text(){return this},on(k,fn){openFull=fn;return this}};
    },
    window:{location:{assign:url=>calls.push(['route',url])},bootstrap:{Modal:{getOrCreateInstance:()=>({show(){calls.push('show')}})}}},
    academicModal:()=>modal,setEnrollmentModalContext:()=>{},invalidateAcademicDetail:()=>calls.push('invalidate'),
    notice:()=>calls.push('blocked'),economicHistoryPanel:(b,only,query)=>({load(){assert.equal(b,body);assert.equal(only,true);calls.push(query?'read-uc007':'read-selected-documents')}})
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
tags.add('prisma-uc007-invoice-entry');
context.openEnrollmentInvoices('43');
assert.deepEqual(calls.splice(0),['invalidate','show','read-selected-documents']);
openFull();
assert.deepEqual(calls.splice(0),[['route','/alumnes/factura/#/enrollment/43']]);
tags.delete('prisma-enrollment-invoices');
context.openEnrollmentInvoices('43');
assert.deepEqual(calls.splice(0),[['route','/alumnes/factura/#/enrollment/43']]);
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
