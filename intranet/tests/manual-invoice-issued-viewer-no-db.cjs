'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const read=p=>fs.readFileSync(path.resolve(__dirname,'../..',p),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const controller=read('intranet/app/ajax/facturacio/facturaManual.php');
const transport=read('intranet/app/SifInternalDocumentClient.php');
const endpoint=read('sif/public/api/documents/download.php');
const shell=read('intranet/app/IntranetDevAccess.php');
const workspace=controller.slice(controller.indexOf("if(in_array($action,['VIEW_ISSUED_INVOICE'"),controller.indexOf("require_once $root.'/app/ManualWorkspaceRectificationSession.php'"));
const guard=controller.slice(0,controller.indexOf("if(in_array($action,['VIEW_ISSUED_INVOICE'"));
assert.match(guard,/ManualInvoiceWorkspaceAccess::open\(true/);
assert.match(guard,/ManualInvoiceWorkspaceAccess::assertSameOrigin/);
assert.match(guard,/IntranetMutationCsrf::assertValid/);
assert.match(workspace,/getenv\('SIF_ENV'\)!=='development'/);
assert.match(workspace,/viewInvoice\(\$actor,\$roles,\$uuid\)/);
assert.match(workspace,/\['invoice'\]\['uuid_factura'\].+!==\$uuid/);
assert.match(workspace,/x-sif-invoice-uuid.+!==\$uuid/);
assert.match(workspace,/%PDF-/);
assert.match(workspace,/%%EOF/);
assert.doesNotMatch(workspace,/issueInvoice\(|registerPayment\(/);
assert.match(transport,/\['manual_workspace'=>true,'uuid_factura'=>strtolower\(\$manualInvoiceUuid\)\]/);
assert.match(endpoint,/ManualWorkspaceSectionAcl::roles\(/);
assert.match(endpoint,/WHERE ID=\? AND TIPUS='PDF' AND ESTAT IN \('READY','ARCHIVED'\)/);
assert.match(endpoint,/\$q->fetchColumn\(\)!==\$expectedInvoice/);
assert.ok(endpoint.indexOf('->authenticate(')<endpoint.indexOf('ManualWorkspaceSectionAcl::roles('));
assert.ok(endpoint.indexOf('$q->fetchColumn()!==$expectedInvoice')<endpoint.indexOf('$service->download('));
assert.match(js,/manualDev \? viewerBase\+'#invoice='/);
assert.match(js,/a.target='_blank';a.rel='noopener noreferrer'/);
assert.match(js,/\['READY','ARCHIVED'\].includes\(pdf\?\.ESTAT\)/);
assert.match(js,/URL\.revokeObjectURL/);
const manualShell=shell.slice(shell.indexOf('function renderManualInvoicePortal'),shell.indexOf('function renderDiscountPortal'));
assert.match(manualShell,/frame-src blob:; object-src 'none'/);
assert.match(manualShell,/script-src 'self'/);
assert.doesNotMatch(manualShell,/unsafe-inline|unsafe-eval/);
console.log('PASS DEV manual read-only invoice/PDF scope, CSRF, HMAC, exact document identity, readiness, CSP blob and separate legacy route (static contract)');

const css=read('intranet/public/css/facturacio-crear-factura-manual.css');
const viewer=js.slice(js.indexOf('function showIssuedViewer('),js.indexOf('const viewerMatch='));
assert.match(viewer,/manual-panel manual-issued-viewer/);
assert.match(viewer,/manual-viewer-toolbar/);
assert.match(viewer,/Import total/);
assert.match(viewer,/manual-viewer-total/);
assert.match(viewer,/collectionState==='PAID'\?'manual-state-confirmed'/);
assert.match(viewer,/\['PARTIAL','PENDING'\]\.includes\(collectionState\)\?'manual-state-pending'/);
assert.match(viewer,/manual-viewer-document-actions/);
assert.match(viewer,/docStatus\.setAttribute\('role','status'\)/);
assert.doesNotMatch(viewer,/\.innerHTML\s*=|issueInvoice\(|registerPayment\(/);
for(const selector of ['manual-viewer-title','manual-viewer-layout','manual-viewer-concepts','manual-viewer-document-actions','manual-viewer-pdf'])assert.ok(css.includes('.manual-invoice .manual-issued-viewer .'+selector),selector);
assert.match(css,/@media\(max-width:480px\)\{\s*\.manual-invoice \.manual-issued-viewer/);
console.log('PASS viewer-only layout, visible status labels, responsive scope and read-only presentation (static contract)');

assert.match(css,/grid-template-areas:"detail sidebar"/);
assert.match(css,/grid-template-areas:"sidebar preview" "detail preview"/);
assert.match(css,/grid-template-areas:"sidebar" "preview" "detail"/);
assert.match(viewer,/close\.onclick=\(\)=>\{preview\.hidden=true;frame\.removeAttribute\('src'\);clearPdf\(\);/);
assert.match(viewer,/preview\.hidden=false;layout\.classList\.add\('manual-viewer-pdf-open'\)/);

// Execute the actual viewer in an isolated minimal DOM fixture. No HTTP, fiscal
// data, or PDF is produced; the test exercises the client presentation contract.
const vm=require('node:vm');
class El {
  constructor(tag){this.tagName=tag;this.children=[];this.attrs={};this.className='';this.hidden=false;this.disabled=false;this._text='';this.dataset={};
    this.classList={add:c=>{this.className=[...new Set([...this.className.split(/\s+/).filter(Boolean),c])].join(' ');},remove:c=>{this.className=this.className.split(/\s+/).filter(x=>x!==c).join(' ');},contains:c=>this.className.split(/\s+/).includes(c)};}
  get textContent(){return this._text+this.children.map(n=>n.textContent).join('');}
  set textContent(v){this._text=String(v);this.children=[];}
  get lastElementChild(){return this.children.at(-1);}
  append(...nodes){for(const node of nodes){node.parent=this;this.children.push(node);}}
  prepend(...nodes){for(const node of nodes)node.parent=this;this.children.unshift(...nodes);}
  replaceChildren(...nodes){this.children=[];this._text='';this.append(...nodes);}
  setAttribute(k,v){this.attrs[k]=String(v);}
  removeAttribute(k){delete this.attrs[k];delete this[k];}
  focus(){this.focused=true;}
  click(){this.clicked=true;}
  remove(){if(this.parent)this.parent.children=this.parent.children.filter(n=>n!==this);}
}
const all=(n,p)=>[...(p(n)?[n]:[]),...n.children.flatMap(c=>all(c,p))];
const byClass=(n,c)=>all(n,x=>x.classList.contains(c))[0];
const byText=(n,t)=>all(n,x=>x.tagName==='button'&&x.textContent===t)[0];
async function exercise(){
  const root=new El('root'),body=new El('body');root.dataset={api:'/fixture',csrf:'fixture'};
  const uuid='00000000-0000-4000-8000-000000000001',calls=[],revoked=[];
  let id=7,docState='READY',collection='PAID',pdfType='application/pdf',deferPdf=null,seq=0;
  const response=()=>({ok:true,headers:{get:k=>k==='Content-Type'?pdfType:null},blob:async()=>({fixture:true})});
  const fixture=()=>({ok:true,invoice:{uuid_factura:uuid,num_visible:'FIXTURE/1',totals:{total:150},billing:{name:'Entitat fixture'},estat_cobrament:collection},lines:[{CONCEPTE:'Concepte fixture',TOTAL:150}],payments:[{METODE:'BANK',IMPORT_ASSIGNAT:150}],documents:[{ID:id,TIPUS:'PDF',ESTAT:docState}]});
  const ctx={root,viewerBase:'/fixture',invoiceUuidPattern:/^[a-f0-9-]{36}$/i,document:{createElement:t=>new El(t),body},window:{addEventListener(){}},history:{replaceState(){}},URL:{createObjectURL:()=> 'blob:fixture-'+ ++seq,revokeObjectURL:u=>revoked.push(u)},setTimeout:f=>f(),fetch:async(url,opts)=>{
    const req=JSON.parse(opts.body);calls.push(req);assert.equal(opts.headers['X-CSRF-Token'],'fixture');
    if(req.action==='VIEW_ISSUED_INVOICE')return {ok:true,json:async()=>fixture()};
    assert.equal(req.action,'DOWNLOAD_ISSUED_PDF');assert.equal(req.uuid_factura,uuid);assert.equal(req.document_id,id);
    if(deferPdf)return new Promise(resolve=>{deferPdf.resolve=()=>resolve(response());});
    return response();
  }};
  vm.runInNewContext(viewer+'\nshowIssuedViewer('+JSON.stringify(uuid)+');',ctx);
  const tick=()=>new Promise(resolve=>setImmediate(resolve));await tick();
  let layout=byClass(root,'manual-viewer-layout'),preview=byClass(root,'manual-viewer-preview');
  assert.equal(layout.children[0].className,'manual-viewer-sidebar');assert.equal(layout.children[1].className,'manual-viewer-detail');
  assert.match(layout.children[0].textContent,/Import total.*150.*Cobrada/);assert.match(layout.children[1].textContent,/Dades fiscals.*Concepte fixture.*Moviments econòmics/);
  assert.equal(preview.hidden,true);assert.equal(calls.length,1); // no PDF auto-fetch
  const open=byText(root,'Obrir PDF'),close=byText(root,'Tancar PDF');
  await open.onclick();assert.equal(preview.hidden,false);assert.equal(layout.classList.contains('manual-viewer-pdf-open'),true);assert.equal(open.attrs['aria-expanded'],'true');assert.equal(close.focused,true);
  assert.equal(byClass(preview,'manual-viewer-pdf').src,'blob:fixture-1');
  await open.onclick();assert.equal(calls.length,2); // do not fetch an open PDF twice
  close.onclick();assert.equal(preview.hidden,true);assert.equal(layout.classList.contains('manual-viewer-pdf-open'),false);assert.equal(open.attrs['aria-expanded'],'false');assert.equal(open.focused,true);assert.deepEqual(revoked,['blob:fixture-1']);assert.equal(byClass(preview,'manual-viewer-pdf').src,undefined);
  await byText(root,'Descarregar PDF').onclick();await tick();assert.equal(preview.hidden,true);assert.deepEqual(revoked,['blob:fixture-1','blob:fixture-2']);
  pdfType='text/html';await open.onclick();assert.equal(preview.hidden,true);assert.match(root.textContent,/No s’ha pogut obtenir el PDF fiscal/);
  pdfType='application/pdf';deferPdf={};const opening=open.onclick();await tick();docState='PENDING';collection='PARTIAL';await byText(root,'Actualitzar estat').onclick();await tick();deferPdf.resolve();await opening;
  layout=byClass(root,'manual-viewer-layout');assert.equal(layout.classList.contains('manual-viewer-pdf-open'),false);assert.equal(byText(root,'Obrir PDF'),undefined);assert.equal(byClass(root,'manual-viewer-preview'),undefined);
  assert.match(root.textContent,/Cobrada parcialment/);assert.match(root.textContent,/El PDF definitiu encara no està disponible/);assert.equal(seq,2); // stale PDF never materializes
  console.log('PASS B+C isolated DOM contract: default summary, open/close, blob cleanup, download, MIME failure, pending and stale response');
}
exercise().catch(e=>{console.error(e);process.exitCode=1;});
