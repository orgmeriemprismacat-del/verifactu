'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',headless:true,args:['--no-sandbox']});
 try{
  const page=await browser.newPage(), calls=[];let phase='NONE',lost=true,checks=0;
  const uuid='11111111-1111-4111-8111-111111111111';
  await page.route('**/*',async route=>{
   const request=route.request(),url=new URL(request.url());
   if(url.pathname==='/'){return route.fulfill({contentType:'text/html',body:'<form id="treatment-search"><input id="treatment-uuid"><button type="submit">Consultar</button></form><p id="treatment-status"></p><section id="treatment-result"></section>'});}
   const p=request.postDataJSON();calls.push({path:url.pathname,p,headers:request.headers()});
   if(url.pathname==='/ajax/alumnes/sifTractamentFactura.php')return route.fulfill({json:{ok:true,invoice:{uuid,number:'A2026/1',billing:{name:'Original',nif:'12345678Z'},total:'120.00'},lines:[],decision:null}});
   assert.equal(url.pathname,'/ajax/alumnes/sifTractamentFacturaAccio.php');
   if(p.action==='confirm'&&lost){lost=false;phase='COMMITTED';return route.fulfill({status:502,json:{ok:false,error:'Resultat incert'}});}
   if(p.action==='load_approved')phase='APPROVED';if(p.action==='propose')phase='PROPOSED';if(p.action==='approve')phase='APPROVED';if(p.action==='preview')phase='PREVIEWED';
   return route.fulfill({json:{ok:true,csrf:'a'.repeat(64),view_token:'b'.repeat(64),state:phase,can_execute:true,classification:{decision:'RECTIFICATION',invoice_type:'R4',rectification_mode:'SUBSTITUCIO'},billing:{name:'<img src=x onerror=alert(1)>',nif:'12345678Z'},totals:{total:'120.00'},preview:phase==='PREVIEWED'?{totals:{total:'120.00'},fiscal_effect:{amount:'0.00'}}:null,execution:phase==='COMMITTED'?{num_visible:'R2026/1'}:null}});
  });
  await page.goto('http://invoice-treatment.synthetic/');
  // Parent integration and the new module are both the real repository scripts.
  for(const file of ['invoice-treatment-workflow.js','invoice-treatment-review.js'])await page.addScriptTag({content:fs.readFileSync(path.join(__dirname,'../js',file),'utf8')});
  await page.fill('#treatment-uuid',uuid);await page.click('#treatment-search button[type=submit]');
  await page.waitForFunction(()=>document.getElementById('treatment-workflow-propose')?.disabled===false);checks++;
  await page.fill('#treatment-facts','Correcció documentada del domicili fiscal.');
  for(const [key,value]of Object.entries({address:'Carrer nou 2',cp:'08001',city:'Barcelona',province:'Barcelona'}))await page.fill('#treatment-billing-'+key,value);
  await page.click('#treatment-workflow-propose');await page.waitForFunction(()=>document.getElementById('treatment-workflow-approve').disabled===false);
  assert.equal(await page.locator('.treatment-proposal-summary img').count(),0);checks++;
  assert.ok((await page.locator('.treatment-proposal-summary').textContent()).includes('<img'));checks++;
  await page.fill('#treatment-facts','Fets corregits després de la primera proposta.');
  assert.equal(await page.locator('#treatment-workflow-approve').isDisabled(),true);checks++;
  await page.click('#treatment-workflow-propose');await page.waitForFunction(()=>document.getElementById('treatment-workflow-approve').disabled===false);checks++;
  page.on('dialog',dialog=>dialog.accept());
  await page.click('#treatment-workflow-approve');await page.waitForFunction(()=>document.getElementById('treatment-workflow-preview').disabled===false);checks++;
  await page.click('#treatment-workflow-preview');await page.waitForFunction(()=>document.getElementById('treatment-workflow-confirm').disabled===false);checks++;
  await page.click('#treatment-workflow-confirm');await page.waitForFunction(()=>!document.getElementById('treatment-workflow-status').disabled&&document.querySelector('.treatment-proposal-summary').parentElement.textContent.includes('No es reenvia'));checks++;
  assert.equal(await page.locator('#treatment-workflow-confirm').isDisabled(),true);checks++;
  // Uncertainty remains a navigation guard even if the other consumer reports
  // a clean draft. The main guard must survive single-form reconciliation.
  assert.equal(await page.evaluate(()=>{
   document.dispatchEvent(new CustomEvent('invoice-treatment-draft-state',{detail:{dirty:false}}));
   const event=new Event('beforeunload',{cancelable:true});window.dispatchEvent(event);return event.defaultPrevented;
  }),true);checks++;
  await page.click('#treatment-clear');
  assert.equal(await page.locator('#treatment-workflow-status').count(),1);checks++;
  assert.equal(calls.filter(x=>x.p.action==='confirm').length,1);checks++;
  await page.click('#treatment-workflow-status');await page.waitForFunction(()=>document.querySelector('.treatment-proposal-summary').textContent.includes('R2026/1'));checks++;
  assert.equal(await page.evaluate(()=>{const event=new Event('beforeunload',{cancelable:true});window.dispatchEvent(event);return event.defaultPrevented;}),false);checks++;
  assert.equal(calls.filter(x=>x.p.action==='confirm').length,1);checks++;
  for(const c of calls.filter(x=>['approve','preview','confirm'].includes(x.p.action))){
   assert.equal(c.headers['x-csrf-token'],'a'.repeat(64));assert.ok(!('correction'in c.p)&&!('expected_fingerprint'in c.p)&&!('classification_event_uuid'in c.p));checks+=2;
  }
  await page.click('#treatment-workflow-load_approved');await page.waitForFunction(()=>!document.getElementById('treatment-workflow-preview').disabled);checks++;
  assert.equal(calls.filter(x=>x.p.action==='confirm').length,1);checks++;
  assert.deepEqual(calls.filter(x=>x.p.action).map(x=>x.p.action),['context','propose','propose','approve','preview','confirm','status','load_approved']);checks++;
  console.log(JSON.stringify({suite:'actual Chromium treatment workflow',checks,result:'PASS',scope:'real parent/module DOM; intercepted synthetic HTTP only; no PHP/DB/issue'}));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
