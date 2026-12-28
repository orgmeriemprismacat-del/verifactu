'use strict';
// Local rendering of the actual wallet with no authenticated services or economic data.
if(!process.env.PRISMA_CHROMIUM){console.log('SKIP wallet layout (set PRISMA_CHROMIUM)');process.exit(0);}
const {chromium}=require('playwright'),fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const asset=name=>path.resolve(__dirname,'../public',name);
const src=fs.readFileSync(asset('js/alumnes-mostrar-alumne.js'),'utf8');
const part=(first,last)=>src.slice(src.indexOf('    function '+first+'('),src.indexOf('    function '+last+'('));
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,args:['--no-sandbox']});
 try{
  const page=await browser.newPage();
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.setContent('<body data-consulta-alumne-shell="1"><div id="prisma-modal-academic-enrollment"><div class="modal-dialog"><div class="modal-content"><header class="modal-header"><h2 id="prisma-academic-title"></h2></header><div class="modal-body"><nav></nav><section id="prisma-academic-course"><div class="titol-apartat">Dades del curs «Consulta alumne»</div><p class="v12-field-label">DATES</p><p class="v12-field-value">01/12/2026 - 28/12/2026</p></section><section id="prisma-academic-payment"><div class="titol-apartat">Pagament</div></section></div></div></div></div></body>');
  for(const name of ['assets/vendor/bootstrap.min.css','assets/css/general_v5.min.css','css/forms.min.css','css/modals.min.css','css/alumnes-mostrar-alumne.css'])
    await page.addStyleTag({path:asset(name)});
  await page.addScriptTag({path:asset('assets/vendor/jquery-3.6.1.min.js')});
  await page.addScriptTag({content:`var academicEnrollmentId='42',academicDetailVersion=1,academicDetailActive=true,
   personalEditor=null,personalSaveInFlight=false,currentDni='',refundSummary=null,canEdit=false,walletRequest=null;
   function mutationBusy(){return false;}
   `+part('renderRefunds','loadRefunds')+part('economicHistoryPanel','mountGiftRightTransfer')+part('moneyView','decoratePaymentFields')});
  await page.evaluate(()=>moneyView($('.modal-body'),$('nav'),$('#prisma-academic-payment'),true));
  const card=page.locator('.v3-money');
  assert.equal(await card.locator('[data-wallet-card]').count(),6);
  assert.equal(await card.locator('.v12-wallet-dates').textContent(),'01/12/2026 - 28/12/2026');
  assert.deepEqual(await card.locator('[data-wallet-action]').evaluateAll(nodes=>nodes.map(n=>n.dataset.walletAction)),['KEEP','OUT','IN','REFUND','REVIEW','HISTORY']);
  for(const width of [1280,768,390,320]){
   await page.setViewportSize({width,height:1100});
   const info=await card.evaluate(el=>{
    const css=q=>getComputedStyle(el.querySelector(q));
    return [css('.v12-wallet-metrics').gridTemplateColumns.split(' ').length,css('.v12-wallet-layout').gridTemplateColumns.split(' ').length,
     css('[data-wallet-action]').backgroundColor,css('[data-wallet-card=available]').backgroundColor,css('[data-wallet-card=committed]').backgroundColor,
     el.scrollWidth<=el.clientWidth+1,el.clientWidth>0];
   });
   if(process.env.WALLET_CAPTURE)await card.screenshot({path:'/tmp/wallet-'+width+'.png'});
   assert.deepEqual(info,[width<=680?2:3,width<=680?1:2,'rgb(240, 248, 255)','rgb(220, 244, 237)','rgb(255, 242, 218)',true,true]);
  }
  await card.locator('[data-wallet-action=HISTORY]').click();
  assert.equal(await card.locator('[aria-pressed=true]').count(),1);
  assert.equal(await page.evaluate(()=>document.activeElement.classList.contains('v3-economic-history')),true);
  assert.deepEqual(errors,[]);
  console.log('Wallet V3: desktop, tablet, mobile, colors, history focus PASS');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
