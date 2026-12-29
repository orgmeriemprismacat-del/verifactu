'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const root=path.resolve(__dirname,'..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const js=read('public/js/facturacio-crear-factura-manual.js');
const php=read('app/pages/facturacio-crear-factura-manual.php');
const css=read('public/css/facturacio-crear-factura-manual.css');
const editor=php.slice(php.indexOf('data-step="2"'),php.indexOf('data-step="4"'));
for(const title of ['Operació i cobrament','Dades fiscals','Conceptes de la factura','Registrar una transferència','Consultar un cobrament ja registrat','Encara no s’ha cobrat','Registrar un TPV','Cobrar ara amb targeta'])assert.ok(editor.includes(title),title);
assert.ok(editor.includes('data-step="2"')&&editor.includes('data-step="3"'));
assert.ok(!editor.includes('data-step="1"'));
assert.ok(css.includes('grid-template-columns:repeat(2,minmax(0,1fr))'));
assert.ok(js.includes("if(newStep===1)newStep=2"));
assert.ok(js.includes("lookup.hidden=noReceipt"));
assert.ok(editor.includes('value="TPV_INTENT"'));
assert.ok(js.includes("TPV_COLLECTION_START"));
assert.ok(js.includes("TPV_COLLECTION_STATUS"));
assert.ok(js.includes("https://sis-t.redsys.es:25443/sis/realizarPago"));
assert.ok(js.includes("callApi('CHECK_BANK_REFERENCE',{term})"));
assert.ok(js.includes("node('h4','Resum de la factura')"));
assert.ok(js.includes("download.download='factura-mostra.pdf'"));
assert.match(js,/raw\.startsWith\('%PDF-'\)/);
assert.ok(js.includes("if(value('receipt_mode')==='BANK_DECLARED'&&!(await confirmBankReferenceBeforeContinue()))return;"));
assert.ok(js.includes("return showStep(3)"));
assert.ok(js.includes('validOrdinary=ordinary.status'));
assert.ok(php.includes('value="INVOICE"'));
assert.ok(js.includes('manual-payment-secondary'));
assert.ok(js.includes('Consulta'+'r un cobrament ja registrat'));
assert.ok(!editor.includes('name="receipt_amount" inputmode="decimal" value="0.00"'));
assert.ok(!php.includes('manual-register-collection'));
assert.ok(!php.includes('manual-historical-search-btn'));
assert.ok(php.includes('manual-before-payment-route'));
assert.ok(js.includes("if(mode==='NONE'&&(!field('service_completed').checked||!value('operation_date')))"));
assert.ok(!js.includes("newStep===2&&value('receipt_mode')==='NONE'"));
assert.ok(js.includes("serverMailPreviews?.[dest]"));
assert.ok(js.includes('draft_pdf_available'));
assert.ok(!editor.includes("El servei ja s'ha realitzat"));
assert.ok(!js.includes("Logotip original al PDF"));
const a=js.indexOf('function decimalText'),b=js.indexOf('function collectDraft',a);
const context={Intl,TextEncoder};
vm.createContext(context);
vm.runInContext(js.slice(a,b),context);
assert.equal(context.operationReference([{kind:'DISCOUNT',concept:'Descompte'},{kind:'CONCEPT',concept:'Formació'}]),'Formació');
assert.equal(Buffer.byteLength(context.operationReference([{kind:'CONCEPT',concept:'é'.repeat(50)}])),80);
for(const [raw,expected] of [['150,00',15000n],['150.00',15000n],['0,01',1n],['1.234',null],['1e2',null],['-1',null],['0',null]])assert.equal(context.exactHundredths(raw,9,true),expected,raw);
function element(){return {textContent:'',children:[],appendChild(x){this.children.push(x);},append(...x){this.children.push(...x);},replaceChildren(...args){this.children=args;}};}
const fields=(kind,quantity,unit_price,tax)=>{const subtotal=element();return {dataset:{kind},subtotal,querySelector(q){if(q==='.manual-line-subtotal')return subtotal;return {value:({quantity,unit_price,tax})[/data-line-field="(.*?)"/.exec(q)[1]]};}};};
const nodes={'manual-editor-totals':element(),'manual-operation-summary':element()};
context.document={getElementById:id=>nodes[id]};
context.node=(tag,text,className)=>({...element(),tag,textContent:text,className});
context.appendDefinition=(dl,label,text)=>dl.children.push([label,text]);
context.value=name=>name==='receipt_mode'?'BANK_DECLARED':'150,00';
context.lineBox={children:[fields('CONCEPT','1','150,00','EXEMPT_E1'),fields('DISCOUNT','1','20','EXEMPT_E1')]};
context.updateEditorTotals();
assert.match(nodes['manual-editor-totals'].children[1].textContent,/130,00/);
assert.match(nodes['manual-editor-totals'].children[2].textContent,/No coincideix/);
context.lineBox.children=[fields('CONCEPT','1','100','IVA_21')];context.updateEditorTotals();
assert.match(nodes['manual-editor-totals'].children[1].textContent,/121,00/);
context.lineBox.children=[fields('CONCEPT','1.01','0.01','EXEMPT_E1')];context.updateEditorTotals();
assert.match(nodes['manual-editor-totals'].children[1].textContent,/—/);
const start=js.indexOf('  function validateCurrentStep()'),end=js.indexOf('  async function callApi(',start);
const values={receipt_mode:'BANK_DECLARED',receipt_reference:'BANK-1',receipt_date:'2026-12-28',receipt_amount:'0.00'};
let message='';
const validate=new Function('value','field','root','alertMessage','exactHundredths','updateEditorTotals','euroCents','step','addingContact',
    js.slice(start,end)+'return validateCurrentStep;')(
    key=>values[key]||'',()=>({checked:false,focus(){}}),{querySelector:()=>({querySelectorAll:()=>[]})},msg=>message=msg,
    context.exactHundredths,()=>({valid:true,total:15000n}),context.euroCents,2,false);
assert.equal(validate(),false);assert.match(message,/superior a 0/);
values.receipt_amount='150,00';assert.equal(validate(),true);
const verifyInvoice=new Function('value','field','root','alertMessage','exactHundredths','updateEditorTotals','euroCents','step','addingContact',
    js.slice(start,end)+'return validateCurrentStep;')(
    key=>values[key]||'',()=>({checked:false,focus(){}}),{querySelector:()=>({querySelectorAll:()=>[]})},msg=>message=msg,
    context.exactHundredths,()=>({valid:true,total:40000n}),context.euroCents,3,false);
assert.equal(verifyInvoice(),false);assert.match(message,/400,00/);
values.receipt_amount='400';assert.equal(verifyInvoice(),true);
// Invalid line arithmetic must stop locally, including an unpaid invoice.
values.receipt_mode='NONE';
const invalidInvoice=new Function('value','field','root','alertMessage','exactHundredths','updateEditorTotals','euroCents','step','addingContact',
    js.slice(start,end)+'return validateCurrentStep;')(
    key=>values[key]||'',()=>({checked:false,focus(){}}),{querySelector:()=>({querySelectorAll:()=>[]})},msg=>message=msg,
    context.exactHundredths,()=>({valid:false,total:null}),context.euroCents,3,false);
assert.equal(invalidInvoice(),false);assert.match(message,/Revisa els conceptes/);

const ajax=read('app/ajax/facturacio/facturaManual.php');
const client=read('app/SifInternalApiClient.php');
assert.ok(ajax.includes('authorizeManualInvoiceDiscovery('));
assert.ok(client.includes("['action'=>'manual_invoice_discovery_access']"));
assert.ok(client.includes("getenv('SIF_ENV')!=='development'"));
console.log('PASS manual editor, exact decimals, taxes/discounts, visible payment modes, partial recovery, authorization/diagnostic contracts (no DB)');
