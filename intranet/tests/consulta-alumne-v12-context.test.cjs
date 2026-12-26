'use strict';
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const page=read('app/pages/alumnes-mostrar-alumne.php'),js=read('public/js/alumnes-mostrar-alumne.js');
assert(page.includes('id="consulta-alumne-content"') && page.includes('prisma-uc007-invoice-entry'));
for(const retired of ['uc116-discount-direct-form','uc1120-discount-document-form','uc002-open-from-existing-search','Uc007InvoiceEntryPageTag::render()'])
    assert(!page.includes(retired),retired);
assert(js.includes("host.html(html)") && js.includes("Uc002LegacyModalReadOnly.mountContext(paymentContext[0], id, current)") &&
    js.includes("PrismaDiscountSummary.mountContext(enrollmentContext[0], id, current)"));
const endpoint=read('app/ajax/alumnes/consulta.php');
assert(endpoint.includes('new Intranet(serialize($user), true)'));
const notesWriter=read('app/IntranetStudentNotesWriter.php');
assert(endpoint.includes('IntranetStudentNotesWriter::add(') && endpoint.includes('IntranetStudentNotesWriter::hide('));
assert(!endpoint.includes('INSERT INTO aobservacions') && !endpoint.includes('UPDATE aobservacions'));
assert(notesWriter.includes('INSERT INTO aobservacions') && notesWriter.includes('UPDATE aobservacions') && notesWriter.includes('INTRA_STUDENT_NOTES_WRITE_DSN') && notesWriter.includes('gestio_dev') && notesWriter.includes('IntranetStudentNotesReader::withStudent'));
const readDb=read('app/InvoiceReadDatabaseConnection.php');
assert(readDb.includes('prepareIndependent') && readDb.includes('FOR\\s+UPDATE|GET_LOCK'));
for(const file of ['IntranetStudentListReader','IntranetEnrollmentAcademicReader','IntranetEnrollmentKindReader','IntranetEnrollmentPaymentReader','IntranetEnrollmentEconomicHistory','IntranetEnrollmentRefundSummary','IntranetStudentPaymentMethodFilter'])
    assert(read('app/'+file+'.php').includes('new ConnexioWeb()'),file);
const personal=read('app/IntranetStudentPersonalEditor.php');
assert(personal.split('public static function save(')[0].includes('new ConnexioWeb()'));
assert(personal.split('public static function save(')[1].includes('new LegacyConnexioWeb()'));
if(fs.existsSync(path.join(__dirname,'../app/Intranet.php'))){
    const legacy=read('app/Intranet.php');
    assert(legacy.includes('return $this->consultaAlumneReadOnly ? new ConnexioWeb() : new LegacyConnexioWeb();'));
    assert.equal((legacy.match(/\$this->consultaAlumneWebConnection\(\)/g)||[]).length,17);
}
class Element {
    constructor(tag){this.tagName=tag;this.children=[];this.handlers={};this.isConnected=true;this.disabled=false;this.textContent='';}
    append(...nodes){this.children.push(...nodes);}
    appendChild(n){this.append(n);return n;}
    setAttribute(k,v){this[k]=v;}
    replaceChildren(...nodes){this.children=nodes;this.textContent='';}
    addEventListener(k,v){this.handlers[k]=v;}
}
const document={
    readyState:'complete',
    querySelector(sel){return sel.includes('csrf-token')?{content:'a'.repeat(64),getAttribute:()=> 'a'.repeat(64)}:null;},
    getElementById(){return null;},addEventListener(){},createElement(tag){return new Element(tag);}
};
let pending=[];
const fetch=(url,options)=>new Promise(resolve=>pending.push({url,options,resolve}));
const window={fetch};
const context={document,window,fetch,URLSearchParams};
vm.runInNewContext(read('public/js/uc116-descompte-consulta.js'),context);
vm.runInNewContext(read('public/js/uc002-legacy-modal-consumer.js'),context);
const result=(payload)=>({ok:true,json:async()=>payload});
async function run(){
    let valid=true;
    const container=new Element('section');
    window.PrismaDiscountSummary.mountContext(container,'42',()=>valid);
    const [discount]=container.children,[discountButton,discountOutput]=discount.children;
    const call=discountButton.handlers.click();
    assert.equal(pending[0].options.body.get('id_insc'),'42');
    valid=false;
    pending.shift().resolve(result({ok:true,result:{entry:{id_insc:42,discount_label:'OLD'}}}));
    await call;
    assert.equal(discountOutput.children.length,0);
    valid=true;
    const wrong=discountButton.handlers.click();
    pending.shift().resolve(result({ok:true,result:{entry:{id_insc:99}}}));
    await wrong;
    assert.match(discountOutput.textContent,/No es pot/);
    const good=discountButton.handlers.click();
    pending.shift().resolve(result({ok:true,result:{entry:{id_insc:42,discount_label:'D',validation_label:'V',payable_recorded:10}}}));
    await good;
    assert.equal(discountOutput.children[0].className,'uc116-discount-metadata');

    const pay=new Element('section');
    window.Uc002LegacyModalReadOnly.mountContext(pay,'42',()=>valid);
    const [section]=pay.children,[button,link,status,output]=section.children;
    const q=button.handlers.click();
    assert.equal(JSON.parse(pending[0].options.body).id_insc,42);
    assert.equal(pending[0].options.method,'POST');
    assert.equal(link.href,'/alumnes/pagaments/');
    valid=false;
    const payload={ok:true,resolution:'NO_SIF_INVOICE',id_insc:42,mutation_allowed:false,legacy_save_allowed:false,legacy_send_allowed:false,invoice_issuance_allowed:false,has_more:false,count:0,invoices:[]};
    pending.shift().resolve(result(payload));
    await q;
    assert.equal(output.children.length,0);
    valid=true;
    const q2=button.handlers.click();
    pending.shift().resolve(result(payload));
    await q2;
    assert.match(output.children[0].textContent,/No hi ha factures/);
    assert.match(status.textContent,/completada/);
    console.log('V12 context: isolated reads, exact IDs, stale response guards and writer boundary PASS');
}
run().catch(e=>{console.error(e);process.exitCode=1;});
