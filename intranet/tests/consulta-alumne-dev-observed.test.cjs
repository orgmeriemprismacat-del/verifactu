'use strict';
// DEV audit regressions: render repository CSS and extracted presentation code;
// no authenticated HTTP, database, economic operation or flag changes.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(__dirname,'..'),asset=p=>path.join(root,'public',p);
const source=fs.readFileSync(asset('js/alumnes-mostrar-alumne.js'),'utf8');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const part=(first,last)=>source.slice(source.indexOf('    function '+first+'('),source.indexOf('    function '+last+'('));
const helpers=source.match(/function balanceCurrency[^\n]+/)[0]+'\n'+part('webAmountLabel','paymentSummary')+part('enrollmentStateLabel','decorateInfoContext');
const ctx=vm.createContext({});vm.runInContext(helpers,ctx);
const normalize=s=>s.replace(/\s/g,' ');
for (const [input,expected] of [['20.00','20,00 €'],['77','77,00 €'],['0,00','0,00 €'],['-8.5','-8,50 €'],['No acreditat','No acreditat'],['','No consta'],['1.234','1.234']]) {
    assert.equal(normalize(ctx.webAmountLabel(input)),expected);
}
assert.equal(ctx.enrollmentStateLabel('No inscrit [0]'),'No inscrit');
assert.equal(ctx.enrollmentStateLabel('Inscrit [1]'),'Inscrit');
assert.equal(ctx.enrollmentStateLabel('Valor original no interpretat [Z]'),'Valor original no interpretat [Z]');
const ajax=read('app/ajax/alumnes/consulta.php'),wallet=read('app/IntranetEnrollmentWalletReader.php');
for(const stage of ['WALLET_SUMMARY_GATE','WALLET_SUMMARY_INTRANET_ACL','WALLET_SUMMARY_WEB_ANCHOR','WALLET_SUMMARY_PAY_READ','WALLET_SUMMARY_PROJECTION','WALLET_SUMMARY_WEB_REVALIDATION']) assert(wallet.includes(stage));
for(const stage of ['WALLET_SUMMARY_INPUT','ENROLLMENT_KIND_INPUT','ENROLLMENT_KIND_WEB','ENROLLMENT_KIND_FAMILY_EVIDENCE','ENROLLMENT_KIND_WEB_REVALIDATION']) assert(ajax.includes(stage));
assert(wallet.includes("getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'"));
assert.match(read('public/js/alumnes-mostrar-alumne-uc111.js'),/if \(!validResponse\(res, id\)\)[\s\S]*?if \(res.rights.length === 0\)[\s\S]*?body.closest\('#promocio-docent-novell'\).remove\(\)/);
console.log('DEV observed presentation / diagnostic contract PASS');
if(!process.env.PRISMA_CHROMIUM){console.log('SKIP DEV observed browser layout (set PRISMA_CHROMIUM)');process.exit(0);}
(async()=>{
 const {chromium}=require('playwright');
 const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,args:['--no-sandbox']});
 try{
  const page=await browser.newPage();
  const issues=[];page.on('pageerror',err=>issues.push(err.message));
  await page.setContent('<body data-consulta-alumne-shell="1"><div id="prisma-modal-academic-enrollment"><div class="modal-dialog"><div class="modal-content"><header class="modal-header"><div class="v12-dialog-title"><div id="prisma-academic-context">ALUMNE / EDEM · NO INSCRIT</div><h2 class="modal-title">Consulta informació</h2></div><button class="btn-close" aria-label="Tancar"></button></header><main class="modal-body"><section class="info-course"><div class="info-course-access-list"><div class="info-campus-region"><div data-info-campus-links="1" class="d-flex"><a class="btn btn-outline-primary">Inscrits</a><a class="btn btn-outline-primary">Qualificacions</a><a class="btn btn-outline-primary">Participacions</a><a class="btn btn-outline-primary">Curs Moodle</a></div><p data-campus-retry="1">Configuració del campus no disponible.</p><button class="btn btn-outline-primary">Torna-ho a provar</button></div><div class="info-edition-access"><button disabled class="btn btn-outline-secondary">Dades del curs</button><p>Accés no verificat.</p></div></div></section><section id="prisma-academic-payment" class="info-payment"><div class="titol-apartat">Pagament</div><div class="v3-refund-panel info-payment-refund"></div><div class="apartat"><div class="field-wrap"><p id="prisma-payment-field-pag_observacions" class="form-control no-edit">Observacions</p></div><div class="field-wrap"><p id="prisma-payment-field-reclamat" class="form-control no-edit">Reclamat</p></div><div class="field-wrap"><p id="prisma-payment-field-a_pagar">20.00</p><p id="prisma-payment-field-pagament">20.00</p></div></div></section></main></div></div></div></body>');
  for(const name of ['assets/vendor/bootstrap.min.css','assets/css/general_v5.min.css','css/forms.min.css','css/modals.min.css','css/alumnes-mostrar-alumne.css']) await page.addStyleTag({path:asset(name)});
  await page.addScriptTag({path:asset('assets/vendor/jquery-3.6.1.min.js')});
  await page.addScriptTag({content:'var refundSummary={enabled:true,items:[]}, academicEnrollmentId="42",canEdit=false,currentDni="",academicDetailVersion=1; function mutationBusy(){return false;} function loadRefunds(){}\n'+helpers+part('renderIncomingWithdrawal','withdrawalCaseReference')+part('renderRefunds','loadRefunds')+part('paymentSummary','setEnrollmentModalContext')});
  await page.evaluate(()=>{paymentSummary($('.modal-body'));renderRefunds();});
  const panel=page.locator('.info-payment-refund');
  assert.equal(await panel.locator('details:not([open])').count(),1);
  assert.match(await panel.locator('details').textContent(),/no acredita disponibilitat/);
  assert.equal(normalize(await page.locator('.v3-summary strong').first().textContent()),'20,00 €');
  assert.equal(await page.locator('#prisma-payment-field-a_pagar').textContent(),'20.00');
  for(const width of [1280,768,390]){
   await page.setViewportSize({width,height:1000});
   const info=await page.evaluate(()=>{
    const rect=q=>document.querySelector(q).getBoundingClientRect();
    const h=rect('.modal-header'),c=rect('.btn-close'),title=rect('.v12-dialog-title');
    const actions=[...document.querySelectorAll('.info-course-access-list a,.info-edition-access button')].map(e=>e.getBoundingClientRect());
    return {gap:h.right-c.right,button:c.width,titleRight:title.right,buttonLeft:c.left,note:rect('#prisma-payment-field-pag_observacions').height,claim:rect('#prisma-payment-field-reclamat').height,actionRows:new Set(actions.map(x=>Math.round(x.top))).size,actionsFit:actions.every(x=>x.left>=h.left-1&&x.right<=h.right+1)};
   });
   assert(info.gap>=12&&info.gap<=30,JSON.stringify(info));
   assert(info.button>=35&&info.titleRight<=info.buttonLeft+1,JSON.stringify(info));
   assert(info.note>=66&&info.claim>=66,JSON.stringify(info));
   assert(info.actionsFit,JSON.stringify(info));
   if(width===1280) assert.equal(info.actionRows,1,JSON.stringify(info));
  }
  await page.evaluate(()=>{refundSummary={enabled:true,items:null};renderRefunds();});
  assert.equal(await panel.locator('details').count(),0);
  assert.match(await panel.textContent(),/No s’han pogut consultar/);
  await page.evaluate(()=>{refundSummary={enabled:true,items:[{id:42,open:true,reference:'TEST',label:'Pendent de retornar',pending_return:8000}]};renderRefunds();});
  assert.match(await panel.textContent(),/TEST/);
  assert.equal(await panel.locator('.v12-related-case').count(),1);
  assert.deepEqual(issues,[]);
  console.log('DEV observed local Chromium: 1280/768/390 px, header, payment fields, course accesses and refund states PASS');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
