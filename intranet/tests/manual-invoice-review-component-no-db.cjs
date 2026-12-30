'use strict';
// Exercise the real shared review renderer and stylesheet in Chromium, with
// synthetic, read-only proposals. No API, invoice, collection or mail call.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const js=read('public/js/facturacio-crear-factura-manual.js');
const css=read('public/css/facturacio-crear-factura-manual.css');
const php=read('app/pages/facturacio-crear-factura-manual.php');
const portion=(first,last)=>{
  const a=js.indexOf(first),b=js.indexOf(last,a+first.length);
  assert(a>=0&&b>a);return js.slice(a,b);
};
assert.match(php,/<section class="manual-panel" data-step="4" hidden><\/section>/);
assert.match(portion('  function renderPreview(', "  next.addEventListener('click'"),/renderFiscalReview\(root\.querySelector\('\[data-step="4"\]'\),p,p\.totals\.total,true\)/);
const linked=portion('  function appendUc023Fiscal(', '  function recoveryNeeded(');
assert.match(linked,/const review=renderFiscalReview\(output,data,data.total\)/);
assert.match(linked,/separateFiscalReview\(output,mail,.*review\.approval,edit\)/);
assert.match(linked,/if\(!mailStage\)return/);
assert.match(linked,/!review\.approval\.checked\|\|!valid\(\)/);
assert.match(linked,/form\.hidden=false;invalidate\(\)/);
assert.doesNotMatch(css,/\.manual-linked-paper\b/);
// Run the actual renderer without a browser as well, so absence of Chromium
// never turns the content and review regressions into a skipped test.
class El{
  constructor(tag,text=''){this.tag=tag;this.text=text;this.children=[];this.attrs={};this.events={};this.className='';this.checked=false;}
  set textContent(value){this.text=String(value);this.children=[];}
  get textContent(){return this.text+this.children.map(c=>c.textContent).join('');}
  get childNodes(){return this.children;}
  append(...nodes){for(const x of nodes){if(x.parent)x.parent.children=x.parent.children.filter(y=>y!==x);x.parent=this;this.children.push(x);}}
  appendChild(child){this.append(child);return child;}
  prepend(...nodes){for(const x of nodes.reverse()){if(x.parent)x.parent.children=x.parent.children.filter(y=>y!==x);x.parent=this;this.children.unshift(x);}}
  replaceChildren(...nodes){for(const c of this.children)c.parent=null;this.children=[];this.text='';this.append(...nodes);}
  addEventListener(name,fn){this.events[name]=fn;}
  setAttribute(name,value){this.attrs[name]=value;}
  get isConnected(){return !!this.parent;}
  querySelector(sel){return this.all(sel)[0]||null;}
  all(sel){const matches=e=>sel[0]==='.'?e.className.split(' ').includes(sel.slice(1)):e.tag===sel;return this.children.flatMap(e=>[...(matches(e)?[e]:[]),...e.all(sel)]);}
  cloneNode(deep){const copy=Object.assign(new El(this.tag,this.text),{className:this.className,attrs:{...this.attrs}});if(deep)copy.append(...this.children.map(c=>c.cloneNode(true)));return copy;}
}
const fixture={billing:{name:'Entitat de prova',nif:'TEST',address:'Carrer de prova'},contact:{email:'test@example.invalid'},
  lines:[{concept:'Curs de prova',detail:'Formació · període 2027-02-01 a 2027-02-23',total:'70.00'}, {concept:'Descompte aplicat',total:'-14.00'}],
  totals:{total:'56.00',taxable_base:'56.00',iva_amount:'0.00',iva_regim:'EXEMPT',exemption_reason:'E1'},warnings:['Avís fiscal de prova'],
  draft_pdf_available:true,draft_pdf_base64:Buffer.from('%PDF-1.4\n% local test only').toString('base64')};
const document={createElement:tag=>new El(tag),createTextNode:text=>new El('#text',text)};
const create=new Function('document','root','MutationObserver','URL',
  portion('  function node(', '  function setWorkflowStage(')+
  portion('  function appendDefinition(', '  let draftPdfUrl=')+
  js.match(/^  function euroText\(raw\)\{[^\n]+\}/m)[0]+
  portion('  function draftPdfActions(', '  function appendUc023Fiscal(')+
  'return renderFiscalReview;');
const renderer=create(document,new El('main'),class{observe(){} disconnect(){}},{createObjectURL:()=> 'blob:verified-local-fixture',revokeObjectURL(){}});
const i=new El('section'),l=new El('section'),a=renderer(i,fixture,'56.00',true),b=renderer(l,fixture,'56.00');
assert.equal(a.paper.textContent,b.paper.textContent);assert.equal(a.paper.className,b.paper.className);
assert.equal(a.approval.parent.textContent,b.approval.parent.textContent);assert(a.approval.required&&b.approval.required&&!a.approval.checked&&!b.approval.checked);
assert.equal(a.approval.id,'manual-confirm-draft');assert.equal(b.approval.id,undefined);
assert.deepEqual(a.paper.all('th').map(c=>c.textContent),['Concepte','Import']);
assert.match(a.paper.all('tbody')[0].textContent,/Descompte aplicat-14,00/);
assert.match(a.paper.querySelector('.manual-review-totals').textContent,/TOTAL FACTURA56,00/);
assert.equal(a.paper.all('a').length,2);assert.equal(a.paper.all('a')[1].download,'factura-mostra.pdf');
assert.equal(b.paper.all('a')[0].href,'blob:verified-local-fixture');
a.approval.checked=true;
const revised=renderer(i,{...fixture,lines:[{concept:'Formació',quantity:'2.00',unit_price:'35.00',total:'70.00'},fixture.lines[1]],draft_pdf_available:false},'56.00',true);
assert.equal(revised.approval.checked,false);
assert.deepEqual(revised.paper.all('th').map(c=>c.textContent),['Concepte','Q.','Preu','Import']);
assert.equal(revised.paper.all('tbody')[0].children[0].children[1].textContent,'2');
assert.equal(revised.paper.all('a').length,0);assert(revised.paper.querySelector('.manual-alert'));
const withoutPdf=renderer(l,{...fixture,draft_pdf_available:true,draft_pdf_base64:'not a PDF'},'56.00');
assert.equal(withoutPdf.paper.all('a').length,0);assert(withoutPdf.paper.querySelector('.manual-alert'));
console.log('PASS shared rendered summary and review approval (isolated DOM, no DB)');
let chromium;
try{({chromium}=require('playwright'));}catch{console.log('SKIP Chromium: playwright unavailable; shared integration assertions PASS');process.exit(0);}
const executablePath=[process.env.CHROMIUM_PATH,chromium.executablePath(),'/usr/lib/chromium/chromium'].find(p=>p&&fs.existsSync(p));
if(!executablePath){console.log('SKIP Chromium: executable unavailable; shared integration assertions PASS');process.exit(0);}
(async()=>{
  const browser=await chromium.launch({executablePath,headless:true,args:['--no-sandbox']});
  try{
    const page=await browser.newPage({viewport:{width:1044,height:980}});
    await page.route('**/*',r=>r.abort());
    await page.setContent('<main id="manual-invoice-workspace" class="manual-invoice"><section class="manual-panel" data-step="4"></section><div id="manual-issue-preview"></div><section class="manual-panel" id="manual-linked-enrollment"><section id="manual-enrollment-detail" class="manual-subsection manual-invoice-editing"><div class="manual-linked-collection manual-linked-invoice-stage"><div class="manual-subsection"><section class="manual-linked-fiscal-stage"><div id="linked" class="manual-subsection"></div></section></div></div></section></section></main>');
    await page.addStyleTag({content:css});
    await page.addScriptTag({content:`
      const root=document.querySelector('.manual-invoice');
      ${portion('  function node(', '  function setWorkflowStage(')}
      ${portion('  function appendDefinition(', '  next.addEventListener(')}
      ${js.match(/^  function euroText\(raw\)\{[^\n]+\}/m)[0]}
      ${portion('  function draftPdfActions(', '  function appendUc023Fiscal(')}
      ${portion('  function separateFiscalReview(', '  const linkedResultRefreshes=')}
      let step=4,busy=false,next={disabled:true},reviewedMailDraft=null;
      window.reviewTest={renderFiscalReview,renderPreview,separateFiscalReview,next};
    `});
    const result=await page.evaluate(()=>{
      const fixture={billing:{name:'Entitat de prova',nif:'TEST',address:'Carrer de prova',cp:'08000',city:'Barcelona',province:'Barcelona',country:'ES'},
        contact:{email:'test@example.invalid'},lines:[{concept:'Curs de prova',detail:'Formació · període 2027-02-01 a 2027-02-23',total:'70.00'}, {concept:'Descompte aplicat',total:'-14.00'}],
        totals:{total:'56.00',taxable_base:'56.00',iva_amount:'0.00',iva_regim:'EXEMPT',exemption_reason:'E1'},
        warnings:['Avís fiscal de prova'],draft_pdf_available:true,draft_pdf_base64:btoa('%PDF-1.4\n% local test only')};
      window.fixture=fixture;
      const independent=document.querySelector('[data-step="4"]'),linked=document.getElementById('linked');
      // Both owners deliberately use the identical fixture when comparing UI.
      const a=reviewTest.renderFiscalReview(independent,fixture,fixture.totals.total,true);
      const b=reviewTest.renderFiscalReview(linked,fixture,fixture.totals.total);
      const mail=document.createElement('section'),edit=document.createElement('button');edit.textContent='← Editar dades fiscals';edit.type='button';
      edit.addEventListener('click',()=>{window.invalidated=true;reviewTest.renderFiscalReview(linked,fixture,fixture.totals.total);});
      window.current=true;window.stages=[];
      reviewTest.separateFiscalReview(linked,mail,()=>current,s=>stages.push(s),b.approval,edit);
      const summarize=paper=>({class:paper.className,headers:Array.from(paper.querySelectorAll('th'),n=>n.textContent),
        rows:Array.from(paper.querySelectorAll('tbody tr'),r=>Array.from(r.cells,c=>c.textContent)),
        totals:paper.querySelector('.manual-review-totals').innerText,
        pdf:[...paper.querySelectorAll('.manual-draft-pdf a')].map(a=>[a.textContent,a.target,a.getAttribute('download'),a.href.startsWith('blob:')])});
      const style=el=>{const s=getComputedStyle(el);return [s.backgroundColor,s.borderRadius,s.padding,s.fontSize,Math.round(el.getBoundingClientRect().width)];};
      const visuals=()=>[a,b].map(r=>[style(r.paper),style(r.paper.querySelector('.manual-review-totals')),style(r.paper.parentElement.querySelector('h3'))]);
      window.visuals=visuals;
      return {a:summarize(a.paper),b:summarize(b.paper),styles:visuals(),ids:[a.approval.id,b.approval.id],initial:b.approval.checked,
        forward:linked.querySelector('.manual-fiscal-review-actions button:last-child').disabled,approvalText:a.approval.parentNode.textContent===b.approval.parentNode.textContent};
    });
    assert.deepEqual(result.a,result.b);assert.deepEqual(result.styles[0],result.styles[1]);
    assert.deepEqual(result.a.headers,['Concepte','Import']);
    assert.match(result.a.rows[0][0],/període 2027-02-01/);
    assert.match(result.a.rows[1][1],/-14,00/);assert.match(result.a.totals,/56,00/);
    assert.equal(result.a.pdf.length,2);assert(result.a.pdf.every(a=>a[3]));assert.deepEqual(result.ids,['manual-confirm-draft','']);
    assert.equal(result.initial,false);assert.equal(result.forward,true);assert(result.approvalText);
    const forward=page.locator('#linked .manual-fiscal-review-actions button:last-child');
    await forward.evaluate(e=>e.dispatchEvent(new MouseEvent('click')));assert.deepEqual(await page.evaluate(()=>stages),[]);
    await page.locator('#linked input[type=checkbox]').check();assert(await forward.isEnabled());
    await forward.click();assert.deepEqual(await page.evaluate(()=>stages),[4]);
    await page.locator('#linked button', {hasText:'Tornar a la revisió'}).click();assert.deepEqual(await page.evaluate(()=>stages),[4,3]);
    await page.evaluate(()=>{current=false;});
    await forward.evaluate(e=>e.dispatchEvent(new MouseEvent('click')));assert.deepEqual(await page.evaluate(()=>stages),[4,3]);
    // Edit invalidates the approval. Unit price and quantity appear only
    // when the original fiscal lines actually contain them.
    await page.evaluate(()=>{current=true;});
    await page.locator('#linked .manual-fiscal-review-actions button:first-child').click();
    assert.equal(await page.locator('#linked input[type=checkbox]').isChecked(),false);
    const mixed=await page.evaluate(()=>{
      const a=reviewTest.renderFiscalReview(document.querySelector('[data-step="4"]'),{...fixture,lines:[{concept:'Formació',quantity:'2.00',unit_price:'35.00',total:'70.00'},fixture.lines[1]],draft_pdf_available:false},'56.00',true);
      return {headers:[...a.paper.querySelectorAll('th')].map(x=>x.textContent),rows:[...a.paper.querySelectorAll('tbody tr')].map(x=>[...x.cells].map(c=>c.textContent)),pdf:!!a.paper.querySelector('.manual-draft-pdf'),alert:!!a.paper.querySelector('.manual-alert'),checked:a.approval.checked};
    });
    assert.deepEqual(mixed.headers,['Concepte','Q.','Preu','Import']);assert.equal(mixed.rows[0][1],'2');assert.match(mixed.rows[0][2],/35,00/);
    assert.equal(mixed.pdf,false);assert(mixed.alert);assert.equal(mixed.checked,false);
    // Real independent render uses the same component, preserves its IDs,
    // repeats the same fiscal lines in the final HTML sample and resets approval.
    await page.evaluate(()=>{reviewTest.renderPreview({...fixture,draft_pdf_available:undefined});document.getElementById('manual-confirm-draft').checked=true;reviewTest.renderPreview({...fixture,draft_pdf_available:undefined});});
    assert.equal(await page.locator('#manual-confirm-draft').isChecked(),false);
    assert.equal(await page.locator('#manual-issue-preview tr').count(),3);
    await page.setViewportSize({width:390,height:844});
    const mobile=await page.evaluate(()=>{
      const papers=[document.querySelector('#manual-preview'),document.querySelector('#linked article')];
      return papers.map(p=>({width:Math.round(p.getBoundingClientRect().width),layout:getComputedStyle(p.querySelector('.manual-review-identity')).gridTemplateColumns.split(' ').length,overflow:p.scrollWidth>p.clientWidth+1}));
    });
    assert.equal(mobile[0].width,mobile[1].width);assert(mobile.every(p=>p.layout===1&&!p.overflow));
    console.log('PASS shared ordinary fiscal review: real Chromium DOM/CSS, desktop/mobile parity, authoritative lines/PDF, approval and stale navigation (no DB)');
  }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
