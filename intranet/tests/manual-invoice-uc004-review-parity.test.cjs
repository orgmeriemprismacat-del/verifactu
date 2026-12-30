'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const read=f=>fs.readFileSync(path.resolve(__dirname,'../..',f),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const css=read('intranet/public/css/facturacio-crear-factura-manual.css');
const php=read('intranet/app/pages/facturacio-crear-factura-manual.php');
const analyzer=read('intranet/public/js/facturacio-analitzador-tpv.js');
const scope=js.slice(js.indexOf('function showScopeDetail('),js.indexOf('function showScopeDetail(')+6500);
assert.ok(scope.indexOf('Tornar a la cerca')<scope.indexOf('headerActions.append(link)'));
assert.match(scope,/manual-student-primary/);
assert.match(scope,/purchaseInfo.append\(members\);[\s\S]*?purchaseInfo.append\(headerActions\)/);
assert.match(css,/manual-before-payment-card\{text-align:center/);
assert.match(css,/manual-review-summary.manual-paper\{max-width:960px/);
assert.match(php,/manual-mail-columns manual-review-mail-panel/);
const blocked=js.slice(js.indexOf('const commercialReview=p.commercial_review'),js.indexOf('if(p.receipt){\n          result.append',js.indexOf('const commercialReview=p.commercial_review')));
assert.match(blocked,/const ready=readyActions.includes\(p.action\)&&!blocked/);
assert.match(blocked,/TPV anterior pendent de resoldre/);
assert.match(blocked,/controls.requestSubmit\(confirm\)/);
assert.match(blocked,/#order=/);
assert.match(blocked,/if\(blocked\)\{[\s\S]*?return;/);
assert.match(analyzer,/orderHintMatch=\/\^#order=/);
assert.match(analyzer,/el\('tpv-search'\).value=initialOrder/);
assert.match(js,/Object.hasOwn\(manualMailStyles,knownStyle\)/);
assert.match(js,/mailPreviewHeader\(message,choices.copy\),canonicalMailBody\(message\),mailAttachmentNote\(\)/);
assert.match(css,/\.manual-review-mail-panel \.manual-mail-frame\{max-height:none/);

// Execute the real view helpers against isolated DOM-shaped elements. No
// fiscal command, bank receipt or server response is synthesized or persisted.
function node(tag,text,className){return {tag,textContent:text??'',className,children:[],append(...children){this.children.push(...children);},setAttribute(k,v){this[k]=v;}};}
const appendDefinition=(dl,label,text)=>dl.append(node('dt',label),node('dd',text||'—'));
const euroText=x=>x==null?'—':String(x)+' €';
const source=js.slice(js.indexOf('  function draftPdfActions('),js.indexOf('  function appendUc023Fiscal('));
const {fiscalPaper,draftPdfActions}=new Function('node','appendDefinition','euroText',source+'return {fiscalPaper,draftPdfActions};')(node,appendDefinition,euroText);
function all(el){return [el,...el.children.flatMap(all)];}
const summary=fiscalPaper({billing:{name:'Destinatari de prova',nif:'NIF'},lines:[
 {concept:'Formació',detail:'Detall de la línia',quantity:'2.00',unit_price:'30.00',total:'60.00'},
 {concept:'Descompte',quantity:'1.00',unit_price:'-10.00',total:'-10.00'}],totals:{taxable_base:'50.00',iva_import:'0.00'}},'Factura','50.00');
const texts=all(summary).map(x=>x.textContent);
for(const expected of ['Resum de la factura','Esborrany sense número fiscal','Destinatari de prova','Formació','Detall de la línia','2','30.00 €','-10.00 €','50.00 €','TOTAL FACTURA'])assert.ok(texts.includes(expected),expected);
assert.equal(all(summary).filter(x=>x.tag==='iframe').length,0);
const missing=fiscalPaper({lines:[{concept:'Concepte',total:'2.00'}]},'Factura','2.00');
// The concurrently integrated common review hides quantity/price columns
// when the fiscal proposal has neither. Mixed rows must not invent values.
assert.deepEqual(all(missing).filter(x=>x.tag==='th').map(x=>x.textContent),['Concepte','Import']);
const mixed=fiscalPaper({lines:[{concept:'Amb dades',quantity:'1.00',unit_price:'3.00',total:'3.00'},{concept:'Sense dades',total:'2.00'}]},'Factura','5.00');
assert.deepEqual(all(mixed).filter(x=>x.tag==='th').map(x=>x.textContent),['Concepte','Q.','Preu','Import']);
assert.equal(all(mixed).filter(x=>x.tag==='td'&&x.textContent==='—').length,2);
const actions=draftPdfActions('blob:isolated-view-test');
const links=all(actions).filter(x=>x.tag==='a');
assert.equal(links.length,2);
assert.equal(links[0].target,'_blank');
assert.equal(links[1].download,'factura-mostra.pdf');
assert.equal(links[0].href,links[1].href);
console.log('PASS FAC036 scoped purchase, analyzer filter/recheck without bypass, verified summary/PDF actions and inert mail layout');
