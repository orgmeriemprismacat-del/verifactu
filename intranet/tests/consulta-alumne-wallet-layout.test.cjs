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
  await page.setContent('<body data-consulta-alumne-shell="1"><div id="prisma-modal-academic-enrollment"><div class="modal-dialog"><div class="modal-content"><header class="modal-header"><div class="v12-dialog-title"><p id="prisma-academic-context" class="mb-1">Matrícula 42 · Prova</p><h2 class="modal-title h5" id="prisma-academic-title"></h2></div><button type="button" class="btn-close" aria-label="Tanca"></button></header><div class="modal-body"><nav></nav><section id="prisma-academic-course"><div class="titol-apartat">Dades del curs «Consulta alumne»</div><p class="v12-field-label">DATES</p><p class="v12-field-value">01/12/2026 - 28/12/2026</p></section><section id="prisma-academic-payment"><div class="titol-apartat">Pagament</div></section></div></div></div></div></body>');
  for(const name of ['assets/vendor/bootstrap.min.css','assets/css/general_v5.min.css','css/forms.min.css','css/modals.min.css','css/alumnes-mostrar-alumne.css'])
    await page.addStyleTag({path:asset(name)});
  await page.addScriptTag({path:asset('assets/vendor/jquery-3.6.1.min.js')});
  await page.addScriptTag({content:`var academicEnrollmentId='42',academicDetailVersion=1,academicDetailActive=true,
   personalEditor=null,personalSaveInFlight=false,currentDni='',refundSummary=null,canEdit=false,walletRequest=null,
   rowWalletSnapshot=null,rowWalletGeneration=0,navigationVersion=0;
   function mutationBusy(){return false;}
   `+part('combineBalance','syncPaymentOtherWalletPill')+part('renderRefunds','loadRefunds')+part('economicHistoryPanel','mountGiftRightTransfer')+part('moneyView','decoratePaymentFields')});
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
   const header=await page.locator('#prisma-modal-academic-enrollment .modal-header').evaluate(el=>{
    const rect=el.getBoundingClientRect(),title=el.querySelector('.v12-dialog-title').getBoundingClientRect(),close=el.querySelector('.btn-close').getBoundingClientRect();
    const center=r=>(r.left+r.right)/2;
    return [getComputedStyle(el).backgroundColor,getComputedStyle(el.querySelector('.modal-title')).textAlign,
      Math.abs(center(rect)-center(title))<=1,close.right<=rect.right,close.width>=36];
   });
   assert.deepEqual(header,['rgb(72, 106, 169)','center',true,true,true]);
   if(process.env.WALLET_CAPTURE)await page.locator('#prisma-modal-academic-enrollment .modal-header').screenshot({path:'/tmp/wallet-header-'+width+'.png'});
  }
  await card.locator('[data-wallet-action=HISTORY]').click();
  assert.equal(await card.locator('[aria-pressed=true]').count(),1);
  assert.equal(await page.evaluate(()=>document.activeElement.classList.contains('v3-economic-history')),true);
  // DOM-only fixture. No HTTP, authenticated session or financial mutation.
  await page.addScriptTag({content:part('mountWalletRetention','mountWalletIntake')+
    src.match(/function balanceCurrency[^\n]+/)[0]});
  await page.evaluate(()=>{
    canEdit=true;
    $('head').append('<meta name="prisma-wallet-retention" content="1">');
    refundSummary={items:[{id:42,open:true,case_id:'fixture',reserved:500,pending_decision:500,reference:'Test'}]};
    syncWalletChoices($('.v3-money'));
    window.read=()=>$.Deferred().resolve({ok:true,id:42,case_id:'fixture',version:1,review_token:'test',
        reserved_cents:500,lots:[{short:'aaaaaaaa',cents:300},{short:'bbbbbbbb',cents:200}]});
  });
  await card.locator('[data-wallet-action=KEEP]').click({timeout:2000});
  const form=card.locator('.v12-wallet-retention');
  assert.equal(await form.count(),1);
  const fields=form.locator('input.form-control'),save=form.locator('.btn-primary');
  assert.ok(await save.isDisabled());
  await fields.nth(0).fill('Document');
  await fields.nth(1).fill('Baixa');
  assert.ok(await save.isEnabled());
  await form.locator('[type=checkbox]').check();
  assert.ok(await save.isDisabled());
  await fields.nth(2).fill('3,01');
  assert.ok(await save.isDisabled());
  await fields.nth(2).fill('3');
  await fields.nth(3).fill('2');
  assert.ok(await save.isDisabled());
  await fields.nth(3).fill('1,99');
  assert.ok(await save.isEnabled());
  assert.match(await form.innerText(),/0,01.*4,99/);
  assert.ok(await card.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
  await form.locator('.btn-outline-primary').click();
  assert.equal(await form.count(),0);
  assert.deepEqual(errors,[]);
  await page.addScriptTag({content:part('firstUsocTransferMessage','mountUsocEntityInvoice')});
  await page.evaluate(()=>{
    $('head').append('<meta name="prisma-wallet-transfer" content="1">');
    $('body').append('<div id="resultats-cerca"><table id="tots-cursos"><tr><td><button class="cns-academic-enrollment" id="info-academic-43"></button></td><td></td><td></td><td></td><td></td><td>Inscripció de destinació</td></tr></table></div>');
    window.rowWalletGeneration=1;window.navigationVersion=2;currentDni='test';
    window.rowWalletSnapshot={student:'test',generation:1,navigation:2,available:{42:12345,43:0},scopes:{42:10,43:11},
      balances:{43:{status:'SIF_VERIFIED',total_cents:15000,paid_cents:0,pending_cents:15000}}};
    $('.v3-money').attr({'data-wallet-kind':'CALCULATED','data-wallet-free-cents':'12345'});
    syncWalletChoices($('.v3-money'));
  });
  await card.locator('[data-wallet-action=OUT]').click();
  const transfer=card.locator('.v12-free-transfer');
  await transfer.locator('select').selectOption('43');
  const amount=transfer.locator('[inputmode=decimal]');
  assert.ok(await transfer.locator("input,select").evaluateAll(nodes=>nodes.length===3 && nodes.every(n=>getComputedStyle(n).borderTopStyle==="solid" && n.offsetHeight>=38)));
  await page.evaluate(()=>{
    rowWalletSnapshot.balances[43]={status:'SIF_VERIFIED',total_cents:15000,paid_cents:13000,pending_cents:2000};
    $('.v12-free-transfer').trigger('wallet:source-update');
  });
  await transfer.getByText('Utilitza tot l’import disponible').click();
  assert.equal(await amount.inputValue(),'20,00');
  assert.match(await transfer.innerText(),/previst: 103,45/);
  await page.evaluate(()=>{
    rowWalletSnapshot.balances[43]={status:'SIF_VERIFIED',total_cents:15000,paid_cents:0,pending_cents:15000};
    $('.v12-free-transfer').trigger('wallet:source-update');
  });
  await amount.fill('23,46');
  await card.locator('[data-wallet-action=OUT]').click();
  assert.equal(await transfer.count(),1);
  assert.equal(await transfer.locator('select').inputValue(),'43');
  assert.equal(await amount.inputValue(),'23,46');
  assert.match(await transfer.innerText(),/99,99/);
  await amount.fill('123.46');
  await transfer.getByText('Prepara el traspàs').click();
  assert.match(await transfer.innerText(),/redueix l’import/);
  await transfer.getByText('Utilitza tot l’import disponible').click();
  assert.equal(await amount.inputValue(),'123,45');
  assert.match(await transfer.innerText(),/previst: 0,00/);
  if(process.env.WALLET_CAPTURE)await transfer.screenshot({path:'/tmp/wallet-transfer.png'});
  assert.ok(await card.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
  await transfer.locator('[maxlength="36"]').fill('11111111-2222-4333-8444-555555555555');
  await page.evaluate(()=>{
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,
      status:'FISCAL_REVIEW',review_token:'a'.repeat(64),preview:{invoice_count:1,lot_count:1,
      cents:2500,target_after_cents:2500,retained_cents:9845}});
  });
  await transfer.getByText('Revisa l’autorització').click();
  assert.match(await transfer.innerText(),/L’import autoritzat és 25,00/);
  assert.equal(await transfer.locator('.btn-primary').count(),0);
  await amount.fill('25');
  await transfer.getByText('Revisa l’autorització').click();
  assert.equal(await transfer.getByText('Confirma l’emissió fiscal').count(),1);
  await page.evaluate(()=>{
    const readOriginal=window.read;
    window.read=(action,data)=>{
      window.read=readOriginal;
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'FISCAL_READY'});
    };
  });
  await amount.fill('24');
  await transfer.getByText('Revisa l’autorització').click();
  assert.ok(await amount.isDisabled());
  await transfer.getByText('Revisa l’autorització').click();
  assert.ok(await amount.isEnabled());
  assert.ok(await transfer.locator('select').isDisabled());
  await amount.fill('25');
  await transfer.getByText('Revisa l’autorització').click();
  assert.ok(await amount.isDisabled());
  // Local browser contract only. Never call a payment endpoint from this test.
  await page.evaluate(()=>{
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'PROJECTION_PENDING'});
    window.refreshWalletAfterEffect=()=>{};
    window.trackModalMutation=req=>req;
    window.recoveries=[];
    window.write=(action,data)=>{
      recoveries.push({action,data});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'ACKNOWLEDGED'});
    };
  });
  await transfer.getByText('Revisa l’autorització').click();
  assert.ok(await transfer.getByText('Revisa l’autorització').isDisabled());
  assert.ok(await transfer.getByText('Recupera el traspàs original').isEnabled());
  assert.match(await transfer.innerText(),/Projecció WEB pendent/);
  assert.match(await transfer.innerText(),/11111111-2222-4333-8444-555555555555/);
  await card.locator('[data-wallet-action=IN]').click();
  assert.equal(await card.locator('[data-wallet-action=OUT]').getAttribute('aria-pressed'),'true');
  assert.equal(await card.locator('[data-wallet-action=IN]').getAttribute('aria-pressed'),'false');
  assert.equal(await amount.inputValue(),'25');
  await transfer.getByText('Recupera el traspàs original').click();
  assert.match(await transfer.innerText(),/projecció WEB confirmada/);
  assert.ok(await transfer.getByText('Revisa l’autorització').isDisabled());
  assert.deepEqual(await page.evaluate(()=>recoveries.map(r=>[r.action,r.data.request_id,r.data.direction])),[
    ['wallet_transfer_recover','11111111-2222-4333-8444-555555555555','OUT']]);
  await card.locator('[data-wallet-action=IN]').click();
  assert.equal(await transfer.count(),1);
  assert.equal(await transfer.locator('input[inputmode=decimal]').inputValue(),'');
  await page.evaluate(()=>{
    window.rowWalletGeneration=1;window.navigationVersion=2;currentDni='test';
    window.rowWalletSnapshot={student:'test',generation:1,navigation:2,available:{43:7540},scopes:{42:10,43:11},
      balances:{42:{status:'SIF_VERIFIED',total_cents:10000,paid_cents:0,pending_cents:10000},
        43:{status:'SIF_VERIFIED',total_cents:15000,paid_cents:0,pending_cents:15000}}};
    $('.v12-free-transfer').trigger('wallet:source-update');
  });
  await transfer.locator('select').selectOption('43');
  assert.match(await transfer.innerText(),/Disponible a l’origen: 75,40/);
  await amount.fill('50,41');
  assert.match(await transfer.innerText(),/previst: 24,99/);
  await transfer.getByText('Utilitza tot l’import disponible').click();
  assert.equal(await amount.inputValue(),'75,40');
  await amount.fill('75,41');
  await transfer.getByText('Prepara el traspàs').click();
  assert.match(await transfer.innerText(),/redueix l’import/);
  await page.evaluate(()=>{rowWalletSnapshot.scopes[43]=10;});
  await transfer.getByText('Utilitza tot l’import disponible').click();
  assert.match(await transfer.innerText(),/No hi ha cap import aplicable/);
  await page.evaluate(()=>{rowWalletGeneration++;$('.v12-free-transfer').trigger('wallet:source-update');});
  assert.match(await transfer.innerText(),/pendent de verificar/);
  // A more recent destination read invalidates an otherwise positive
  // row snapshot, including the amount offered in the transfer form.
  await page.evaluate(()=>{
    rowWalletGeneration=1;rowWalletSnapshot.scopes[43]=11;
    $('.modal-body').data('v12-payment-proof',{status:'CONFLICT',payment_scope_id:10});
    $('.v12-free-transfer').trigger('wallet:source-update');
  });
  assert.match(await transfer.innerText(),/pendent de verificar/);
  await page.evaluate(()=>{
    $('.modal-body').data('v12-payment-proof',{status:'SIF_VERIFIED',payment_scope_id:10,total_cents:10000,paid_cents:0,pending_cents:10000});
    $('.v12-free-transfer').trigger('wallet:source-update');
  });
  await transfer.getByText('Utilitza tot l’import disponible').click();
  assert.equal(await amount.inputValue(),'75,40');
  await page.evaluate(()=>$('.modal-body').removeData('v12-payment-proof'));

  // Native retained money: the lost confirm may have committed or may
  // never have reached PAY. Re-review the SAME typed amount and ref via
  // the existing read-only native draft; no automatic financial write.
  await card.locator('[data-wallet-action=OUT]').click();
  await transfer.locator('select').selectOption('43');
  await amount.fill('25');
  const nativeRef='abcd1111-2222-4333-8444-555555555555';
  await transfer.locator('[maxlength="36"]').fill(nativeRef);
  await page.evaluate(()=>{
    window.nativeOriginalRead=window.read;window.nativeOriginalWrite=window.write;
    window.nativeCalls=[];window.nativeReads=0;window.nativeWrites=0;window.confirm=()=>true;
    window.read=(action,data)=>{
      nativeCalls.push({action,data});
      if(action!=='wallet_transfer_draft')throw Error('wrong native read');
      nativeReads++;
      if(nativeReads===2)return $.Deferred().reject({status:503});
      if(nativeReads===3)return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'UNSIGNED_REQUEST'});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'READY_FOR_REVIEW',
        review_token:(nativeReads===1?'a':'b').repeat(64),preview:{invoice_count:1,lot_count:1,cents:2500,target_after_cents:2500,retained_cents:9845}});
    };
    window.write=(action,data)=>{
      nativeCalls.push({action,data});
      if(action==='wallet_transfer_confirm'){
        nativeWrites++;
        if(nativeWrites===1)return $.Deferred().reject({status:503});
        return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'PROJECTION_PENDING'});
      }
      if(action==='wallet_transfer_recover')
        return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'ACKNOWLEDGED'});
      throw Error('wrong native write');
    };
  });
  await transfer.getByText('Prepara el traspàs').click();
  await transfer.getByText('Confirma el traspàs acreditat').click();
  assert.ok(await transfer.locator('[maxlength="36"]').isDisabled());
  assert.ok(await amount.isDisabled());
  assert.ok(await transfer.getByText('Prepara el traspàs').isDisabled());
  assert.match(await transfer.innerText(),/Resultat incert/);
  await transfer.getByText('Revisa l’autorització').click();
  assert.ok(await transfer.getByText('Recupera el traspàs original').isEnabled());
  assert.equal(await transfer.getByText('Confirma el traspàs acreditat').count(),0);
  await transfer.getByText('Revisa l’autorització').click();
  assert.match(await transfer.innerText(),/El circuit original necessita revisió/);
  assert.ok(await transfer.getByText('Recupera el traspàs original').isEnabled());
  assert.equal(await transfer.getByText('Confirma el traspàs acreditat').count(),0);
  await transfer.getByText('Revisa l’autorització').click();
  assert.equal(await page.evaluate(()=>nativeWrites),1);
  assert.equal(await transfer.getByText('Confirma el traspàs acreditat').count(),1);
  assert.equal(await amount.inputValue(),'25');
  await transfer.getByText('Confirma el traspàs acreditat').click();
  assert.ok(await transfer.getByText('Revisa l’autorització').isDisabled());
  await transfer.getByText('Recupera el traspàs original').click();
  assert.match(await transfer.innerText(),/projecció WEB confirmada/);
  const nativeCalls=await page.evaluate(()=>window.nativeCalls);
  assert.equal(nativeCalls.length,7);
  assert.ok(nativeCalls.slice(0,-1).every(r=>r.data.request_id===nativeRef&&r.data.amount_cents===2500&&r.data.counterpart==='43'&&r.data.direction==='OUT'));
  assert.equal(nativeCalls[5].data.review_token,'b'.repeat(64));
  assert.equal(nativeCalls[6].action,'wallet_transfer_recover');
  assert.equal(nativeCalls[6].data.amount_cents,undefined);

  // The other outcome of the lost response: PAY already committed the
  // original transfer. Read-only re-review must switch to projection
  // recovery, not request a second confirmation.
  await card.locator('[data-wallet-action=OUT]').click();
  await transfer.locator('select').selectOption('43');
  await amount.fill('25');
  await transfer.locator('[maxlength="36"]').fill('abcd2222-2222-4333-8444-555555555555');
  await page.evaluate(()=>{
    window.nativeCalls=[];window.nativeReads=0;window.nativeWrites=0;
    window.read=(action,data)=>{
      nativeCalls.push({action,data});
      if(action!=='wallet_transfer_draft')throw Error('wrong native read');
      nativeReads++;
      const response={ok:true,id:42,request_id:data.request_id,status:nativeReads===1?'READY_FOR_REVIEW':'PROJECTION_PENDING'};
      return $.Deferred().resolve(Object.assign(response,nativeReads===1?{review_token:'a'.repeat(64),
        preview:{invoice_count:1,lot_count:1,cents:2500,target_after_cents:2500,retained_cents:9845}}:{}));
    };
    window.write=(action,data)=>{
      nativeCalls.push({action,data});
      if(action==='wallet_transfer_confirm'){nativeWrites++;return $.Deferred().reject({status:503});}
      if(action==='wallet_transfer_recover')return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'ACKNOWLEDGED'});
      throw Error('wrong native write');
    };
  });
  await transfer.getByText('Prepara el traspàs').click();
  await transfer.getByText('Confirma el traspàs acreditat').click();
  await transfer.getByText('Revisa l’autorització').click();
  assert.match(await transfer.innerText(),/Projecció WEB pendent de completar/);
  assert.equal(await transfer.getByText('Confirma el traspàs acreditat').count(),0);
  assert.ok(await transfer.getByText('Revisa l’autorització').isDisabled());
  await transfer.getByText('Recupera el traspàs original').click();
  assert.match(await transfer.innerText(),/projecció WEB confirmada/);
  assert.equal(await page.evaluate(()=>nativeWrites),1);
  assert.deepEqual(await page.evaluate(()=>nativeCalls.map(r=>r.action)),['wallet_transfer_draft','wallet_transfer_confirm','wallet_transfer_draft','wallet_transfer_recover']);
  await page.evaluate(()=>{window.read=nativeOriginalRead;window.write=nativeOriginalWrite;});
  await page.addScriptTag({content:part('mountMultiOriginWallet','mountWalletRetention')});
  await page.evaluate(()=>{mountMultiOriginWallet($('.v3-money'),$('.v12-wallet-detail'));});
  const multi=card.locator('.v12-specialist-money'),origins=multi.locator('.v12-wallet-origin');
  assert.equal(await origins.count(),2);
  assert.ok(await origins.first().locator('button').isDisabled());
  await origins.nth(0).locator('[inputmode=decimal]').fill('10,01');
  await origins.nth(1).locator('[inputmode=decimal]').fill('20.02');
  assert.match(await multi.innerText(),/Total introduït: 30,03/);
  await multi.getByText('Afegeix origen').click();
  assert.equal(await origins.count(),3);
  assert.doesNotMatch(await multi.innerText(),/Total introduït/);
  await origins.last().locator('button').click();
  assert.match(await multi.innerText(),/Total introduït: 30,03/);
  for(const width of [320,768,1280]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await origins.first().evaluate(el=>el.scrollWidth<=el.clientWidth+1&&
      Array.from(el.querySelectorAll('input')).every(input=>input.offsetWidth>=100)));
  }
  // The same total with swapped allocations must never unlock confirmation.
  for(const [i,id] of ['44','43'].entries()){
    await origins.nth(i).locator('[data-origin-field=id]').fill(id);
    await origins.nth(i).locator('[data-origin-field=dni]').fill('TEST'+id);
  }
  await multi.locator('[maxlength="36"]').fill('11111111-2222-4333-8444-555555555555');
  await page.evaluate(()=>{
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,
      status:'READY_FOR_REVIEW',review_token:'a'.repeat(64),preview:{origin_count:2,invoice_count:2,lot_count:2,
      cents:3003,target_after_cents:4003,amount_by_origin:{43:1001,44:2002},retained_by_origin:{43:0,44:25}}});
  });
  const review=multi.getByText('Revisa l’autorització'),confirm=multi.getByText('Confirma el traspàs conjunt');
  await review.click();
  assert.match(await multi.innerText(),/El repartiment no coincideix/);
  assert.equal(await confirm.count(),0);
  await origins.nth(0).locator('[inputmode=decimal]').fill('20,02');
  await origins.nth(1).locator('[inputmode=decimal]').fill('10.01');
  await review.click();
  assert.match(await multi.innerText(),/Matrícula 44 · Import autoritzat 20,02.*Romanent 0,25/);
  assert.equal(await confirm.count(),1);
  await origins.nth(1).locator('[inputmode=decimal]').fill('10.00');
  assert.equal(await confirm.count(),0);
  await page.evaluate(()=>{
    const writeOriginal=window.write;
    window.write=(action,data)=>{
      window.write=writeOriginal;
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'FISCAL_READY'});
    };
  });
  await multi.getByText('Recupera el traspàs original').click();
  await review.click();
  assert.equal(await confirm.count(),0);
  assert.ok(await multi.locator('[maxlength="36"]').isDisabled());
  assert.ok(await origins.nth(1).locator('[data-origin-field=id]').isDisabled());
  await origins.nth(1).locator('[inputmode=decimal]').fill('10,01',{timeout:2000});
  assert.equal(await confirm.count(),0);
  await review.click();
  assert.equal(await confirm.count(),1);
  assert.ok(await origins.nth(1).locator('[inputmode=decimal]').isDisabled());
  await page.evaluate(()=>{
    const writeOriginal=window.write;
    window.write=(action,data)=>{
      window.write=writeOriginal;
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'PROJECTION_PENDING'});
    };
  });
  await multi.getByText('Recupera el traspàs original').click();
  assert.ok(await review.isDisabled());
  assert.equal(await confirm.count(),0);
  await multi.getByText('Recupera el traspàs original').click();
  assert.match(await multi.innerText(),/Traspàs conjunt conciliat/);
  assert.ok(await multi.getByText('Recupera el traspàs original').isDisabled());
  assert.equal(await page.evaluate(()=>recoveries[1].action),'wallet_multi_origin_recover');
  await multi.getByText('Nou traspàs conjunt').click();
  assert.equal(await multi.locator('[maxlength="36"]').inputValue(),'');
  assert.equal(await origins.count(),2);
  assert.equal(await origins.first().locator('[inputmode=decimal]').inputValue(),'');
  assert.ok(await review.isEnabled());
  // An existing signed request may have blank input amounts. Pin the
  // reviewed per-origin cents before a mutation, not just the total.
  for(const [i,id] of ['44','43'].entries()){
    await origins.nth(i).locator('[data-origin-field=id]').fill(id);
    await origins.nth(i).locator('[data-origin-field=dni]').fill('TEST'+id);
  }
  await multi.locator('[maxlength="36"]').fill('11111111-2222-4333-8444-555555555556');
  await page.evaluate(()=>{
    window.multiWrites=[];window.multiSplit={43:1001,44:2002};window.multiTotal=3003;window.sharedOriginals=1;window.jointOriginals=0;
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'READY_FOR_REVIEW',
      review_token:'a'.repeat(64),preview:{origin_count:2,invoice_count:2,lot_count:2,cents:multiTotal,target_after_cents:4003,
        amount_by_origin:multiSplit,retained_by_origin:{43:0,44:25},shared_fiscal_original_count:sharedOriginals,...(jointOriginals?{joint_fiscal_original_count:jointOriginals}:{})}});
    window.write=(action,data)=>{
      multiWrites.push({action,data});
      return $.Deferred().reject({status:503});
    };
  });
  await review.click();
  assert.match(await multi.innerText(),/1 factura d’origen compartida amb rectificatives diferenciades ja emeses/);
  assert.match(await multi.innerText(),/2 factures de destí/);
  await page.evaluate(()=>{jointOriginals=2;});
  await review.click();
  assert.match(await multi.innerText(),/Resposta no acreditada/);
  assert.equal(await confirm.count(),0);
  await page.evaluate(()=>{jointOriginals=1;});
  await review.click();
  assert.match(await multi.innerText(),/1 factura d’origen compartida · 1 amb una rectificativa conjunta ja emesa per factura/);

  for(const width of [1280,768,390,320]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await multi.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.clientWidth>0));
  }
  await confirm.click();
  assert.match(await multi.innerText(),/Resultat incert/);
  assert.equal(await origins.nth(0).locator('[inputmode=decimal]').inputValue(),'20.02');
  assert.equal(await origins.nth(1).locator('[inputmode=decimal]').inputValue(),'10.01');
  await page.evaluate(()=>{multiSplit={43:2002,44:1001};});
  await review.click();
  assert.match(await multi.innerText(),/repartiment de la referència original ha canviat/);
  assert.equal(await confirm.count(),0);
  assert.ok(await origins.nth(0).locator('[inputmode=decimal]').isDisabled());
  await page.evaluate(()=>{multiSplit={43:1001,44:2002};multiTotal=3004;});
  await review.click();
  assert.match(await multi.innerText(),/Resposta no acreditada/);
  assert.equal(await confirm.count(),0);
  await page.evaluate(()=>{multiTotal=3003;sharedOriginals=2;});
  await review.click();
  assert.match(await multi.innerText(),/Resposta no acreditada/);
  assert.equal(await confirm.count(),0);
  await page.evaluate(()=>{sharedOriginals=1;});
  await review.click();
  assert.equal(await confirm.count(),1);
  await page.evaluate(()=>{jointOriginals=0;});
  await review.click();
  assert.match(await multi.innerText(),/cobertura fiscal de la referència original ha canviat/i);
  assert.equal(await confirm.count(),0);
  await page.evaluate(()=>{jointOriginals=1;});
  // A changed but syntactically valid legacy response cannot resume this
  // confirmed common-source scope after an uncertain monetary response.
  await page.evaluate(()=>{
    const prior=window.read;
    window.read=(action,data)=>{const d=$.Deferred();prior(action,data).done(r=>{delete r.preview.shared_fiscal_original_count;delete r.preview.joint_fiscal_original_count;d.resolve(r);});return d;};
  });
  await review.click();
  assert.match(await multi.innerText(),/cobertura fiscal de la referència original ha canviat/i);
  assert.equal(await confirm.count(),0);
  assert.equal(await page.evaluate(()=>multiWrites.length),1);
  await page.evaluate(()=>{
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'PROJECTION_PENDING'});
  });
  await review.click();
  assert.equal(await confirm.count(),0);
  assert.ok(await review.isDisabled());
  // Mixed fiscal review: never advertise the whole transfer as issuance.
  // Local browser only; confirm is deliberately an uncertain fixture.
  await page.evaluate(()=>{
    $('.v12-specialist-money').remove();
    mountMultiOriginWallet($('.v3-money'),$('.v12-wallet-detail'));
    window.fiscalSplit={43:0,44:2002};window.fiscalCount=1;
    window.promptText='';window.fiscalWrites=[];
    window.confirm=message=>{promptText=message;return true;};
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'FISCAL_REVIEW',
      review_token:'a'.repeat(64),preview:{origin_count:2,invoice_count:2,lot_count:2,cents:3003,target_after_cents:4003,
        amount_by_origin:{43:1001,44:2002},retained_by_origin:{43:0,44:25},
        fiscal_by_origin:fiscalSplit,fiscal_invoice_count:fiscalCount}});
    window.write=(action,data)=>{fiscalWrites.push({action,data});return $.Deferred().reject({status:503});};
  });
  for(const [i,id] of ['44','43'].entries()){
    await origins.nth(i).locator('[data-origin-field=id]').fill(id);
    await origins.nth(i).locator('[data-origin-field=dni]').fill('TEST'+id);
  }
  await multi.locator('[maxlength="36"]').fill('11111111-2222-4333-8444-555555555557');
  await review.click();
  const confirmFiscal=multi.getByText('Confirma la preparació fiscal');
  assert.match(await multi.innerText(),/Matrícula 44 · Import autoritzat 20,02.*Preparació fiscal/);
  assert.match(await multi.innerText(),/Matrícula 43 · Import autoritzat 10,01.*Cobertura fiscal existent/);
  assert.match(await multi.innerText(),/Preparació fiscal: 20,02.*Cobertura fiscal existent: 10,01/);
  assert.equal(await confirmFiscal.count(),1);
  for(const width of [320,390,768,1280]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await multi.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.clientWidth>0));
  }
  await page.evaluate(()=>{fiscalSplit={43:0,44:2001};});
  await review.click();
  assert.equal(await confirmFiscal.count(),0);
  assert.match(await multi.innerText(),/Resposta no acreditada/);
  await page.evaluate(()=>{fiscalSplit={43:0,44:2002};fiscalCount=2;});
  await review.click();
  assert.equal(await confirmFiscal.count(),0);
  await page.evaluate(()=>{fiscalCount=1;});
  await review.click();
  await confirmFiscal.click();
  assert.match(await page.evaluate(()=>promptText),/20,02.*sense moure diners/);
  assert.equal(await page.evaluate(()=>fiscalWrites.length),1);
  assert.match(await multi.innerText(),/Resultat incert/);
  await page.evaluate(()=>{fiscalSplit={43:1001,44:0};});
  await review.click();
  assert.match(await multi.innerText(),/abast fiscal de la referència original ha canviat/i);
  assert.equal(await confirmFiscal.count(),0);
  await page.evaluate(()=>{fiscalSplit={43:0,44:2002};});
  await review.click();
  assert.equal(await confirmFiscal.count(),1);
  assert.equal(await page.evaluate(()=>fiscalWrites.length),1);
  // A joint V3 review is distinct from mixed fiscal coverage, and a
  // lost response cannot be retried with a different native plan.
  await page.evaluate(()=>{
    $('.v12-specialist-money').remove();
    mountMultiOriginWallet($('.v3-money'),$('.v12-wallet-detail'));
    window.fiscalSplit={43:1001,44:2002};window.fiscalCount=2;window.fiscalJoint=1;
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'FISCAL_REVIEW',
      review_token:'a'.repeat(64),preview:{origin_count:2,invoice_count:2,lot_count:2,cents:3003,target_after_cents:4003,
        amount_by_origin:{43:1001,44:2002},retained_by_origin:{43:0,44:25},
        fiscal_by_origin:fiscalSplit,fiscal_invoice_count:fiscalCount,...(fiscalJoint?{fiscal_joint_original_count:fiscalJoint}:{})}});
  });
  for(const [i,id] of ['44','43'].entries()){
    await origins.nth(i).locator('[data-origin-field=id]').fill(id);
    await origins.nth(i).locator('[data-origin-field=dni]').fill('TEST'+id);
  }
  await multi.locator('[maxlength="36"]').fill('11111111-2222-4333-8444-555555555558');
  await review.click();
  assert.match(await multi.innerText(),/Una rectificativa conjunta per a la factura d’origen compartida i 2 factures de destí/);
  for(const width of [320,390,768,1280]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await multi.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.clientWidth>0));
  }

  await page.evaluate(()=>{fiscalJoint=2;});
  await review.click();
  assert.equal(await confirmFiscal.count(),0);
  await page.evaluate(()=>{fiscalJoint=1;fiscalSplit={43:0,44:2002};fiscalCount=1;});
  await review.click();
  assert.equal(await confirmFiscal.count(),0);
  await page.evaluate(()=>{fiscalSplit={43:1001,44:2002};fiscalCount=2;});
  await review.click();
  await confirmFiscal.click();
  assert.match(await multi.innerText(),/Resultat incert/);
  await page.evaluate(()=>{fiscalJoint=0;});
  await review.click();
  assert.match(await multi.innerText(),/abast fiscal de la referència original ha canviat/i);
  assert.equal(await confirmFiscal.count(),0);
  await page.evaluate(()=>{fiscalJoint=1;});
  await review.click();
  assert.equal(await confirmFiscal.count(),1);
  await page.evaluate(()=>{$('.v12-specialist-money').remove();window.write=nativeOriginalWrite;window.confirm=()=>true;});
  await page.addScriptTag({content:part('mountWalletDecision','mountWalletIntake')+part('mountWalletIntake','moneyView')});
  await page.evaluate(()=>{
    $('head').append('<meta name="prisma-wallet-case" content="1">');
    window.read=(action,data)=>{
      if(action!=='wallet_case_preview'||data.id!=='42'||data.intent!=='REFUND'||data.cents!==1250)throw Error('wrong scope');
      return $.Deferred().resolve({ok:true,id:42,status:'READY_FOR_REVIEW',review_token:'a'.repeat(64),cents:1250});
    };
  });
  await card.locator('[data-wallet-action=REFUND]').click();
  const decision=card.locator('.v12-wallet-decision');
  await decision.locator('select').selectOption('DUPLICATE');
  await decision.locator('input').nth(0).fill('TPV-18');
  await decision.locator('input').nth(1).fill('TPV-18');
  await decision.locator('[inputmode=decimal]').fill('12,50');
  await decision.locator('textarea').fill('Revisió');
  await decision.getByText('Comprova el cobrament').click();
  assert.match(await decision.innerText(),/Revisa les referències/);
  await decision.locator('input').nth(1).fill('TPV-17');
  await decision.getByText('Comprova el cobrament').click();
  assert.match(await decision.innerText(),/verificat per reservar · 12,50/);
  assert.ok(await decision.locator('.btn-primary').isVisible());
  await decision.locator('textarea').fill('Canvi');
  assert.ok(await decision.locator('.btn-primary').isHidden());
  await card.locator('[data-wallet-action=REVIEW]').click();
  assert.equal(await decision.count(),1);
  assert.match(await decision.innerText(),/Decidir-ho més endavant/);
  assert.equal(await decision.locator('textarea').inputValue(),'');
  await page.setViewportSize({width:320,height:1100});
  assert.ok(await decision.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
  if(process.env.WALLET_CAPTURE)await decision.screenshot({path:'/tmp/decision.png'});
  await page.evaluate(()=>{
    window.read=()=>$.Deferred().reject({status:409,responseJSON:{error_code:'FAC044_OPERATOR_AMOUNT_UNAVAILABLE'}});
  });
  await decision.locator('input').first().fill('TPV-19');
  await decision.locator('[inputmode=decimal]').fill('5.00');
  await decision.locator('textarea').fill('Pendent de decisió');
  await decision.getByText('Comprova el cobrament').click();
  assert.match(await decision.innerText(),/supera el que es pot reservar/);
  assert.ok(await decision.locator('.btn-primary').isHidden());
  await page.evaluate(()=>{
    window.read=(action,data)=>{
      if(data.intent!=='REVIEW'||data.duplicate_of!==null)throw Error('wrong decision');
      return $.Deferred().resolve({ok:true,id:42,status:'REVIEW_EXISTING',case_id:'11111111-2222-4333-8444-555555555555'});
    };
    window.refreshWalletAfterEffect=()=>{};
  });
  await decision.getByText('Comprova el cobrament').click();
  assert.equal(await decision.locator('a').getAttribute('href'),'/gestio/devolucions/#cas/11111111-2222-4333-8444-555555555555');
  assert.equal(await decision.locator('button').count(),0);
  await card.locator('[data-wallet-action=HISTORY]').click();
  assert.equal(await decision.count(),0);
  // The actual USOC form preserves the fiscal ACK independently of mail
  // recovery and cannot reissue after a lost response. Local DOM fixture only.
  await page.addScriptTag({content:part('mountUsocEntityInvoice','mountMultiOriginWallet')});
  await page.evaluate(()=>{
    canEdit=true;window.confirm=()=>true;
    window.usocCalls=[];
    window.usocRef='aaaa1111-2222-4333-8444-555555555555';
    window.usocInvoice='bbbb1111-2222-4333-8444-555555555555';
    const bill={name:'Entitat de prova',nif:'B12345674',address:'Carrer Prova',cp:'08001',city:'Barcelona',province:'Barcelona',email:'entitat@example.org'};
    window.read=(action,data)=>{
      usocCalls.push({action,data});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'READY_FOR_REVIEW',total:'80.00',
        billing:bill,execution_available:true,review_token:'a'.repeat(64),delivery:{GESTIO:{to:'gestio@example.org',fingerprint:'b'.repeat(64)}}});
    };
    window.usocRecovery=0;
    window.write=(action,data)=>{
      usocCalls.push({action,data});
      if(action==='usoc_entity_invoice_confirm')return $.Deferred().reject({status:503});
      if(action!=='usoc_entity_invoice_recover')throw Error('wrong action');
      usocRecovery++;
      if(usocRecovery===3)return $.Deferred().reject({status:503});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'ISSUED',total:usocRecovery===1?'81.00':'80.00',
        uuid_factura:usocRecovery===4?'cccc1111-2222-4333-8444-555555555555':usocInvoice,num_visible:'A/2026/42',
        mail_reservation:usocRecovery===5?'RESERVED':'PENDING_RECOVERY'});
    };
    mountUsocEntityInvoice($('.v3-money'),$('.v12-wallet-detail'));
  });
  const usoc=card.locator('.v12-specialist-money').filter({hasText:'Nova factura de l’entitat USOC'});
  const usocRef=usoc.getByLabel('Referència de facturació USOC');
  for(const field of ['name','nif','address','cp','city','province','email'])
    await usoc.locator('[data-billing-field='+field+']').fill(field==='email'?'entitat@example.org':'Prova');
  await usocRef.fill('aaaa1111-2222-4333-8444-555555555555');
  await usoc.getByText('Previsualitza la factura').click();
  assert.match(await usoc.innerText(),/Quota pendent de facturar: 80.00/);
  await usoc.getByLabel('Destinatari de la factura').selectOption('GESTIO');
  await usoc.getByText('Confirma l’emissió fiscal').click();
  assert.ok(await usocRef.isDisabled());
  assert.ok(await usoc.getByText('Previsualitza la factura').isDisabled());
  assert.match(await usoc.innerText(),/Resultat incert/);
  await usoc.getByText('Recupera la factura original').click();
  assert.match(await usoc.innerText(),/Resposta no acreditada/);
  assert.doesNotMatch(await usoc.innerText(),/81.00/);
  await usoc.getByText('Recupera la factura original').click();
  assert.match(await usoc.innerText(),/Factura A\/2026\/42 emesa.*Reserva del correu pendent/);
  await usoc.getByText('Recupera el correu de la factura original').click();
  assert.match(await usoc.innerText(),/Factura A\/2026\/42 emesa.*Reserva del correu no comprovada/);
  await usoc.getByText('Recupera el correu de la factura original').click();
  assert.match(await usoc.innerText(),/Factura A\/2026\/42 emesa.*Resposta de correu no acreditada/);
  await usoc.getByText('Recupera el correu de la factura original').click();
  assert.match(await usoc.innerText(),/Correu i còpia de resguard reservats.*No acredita l’enviament/);
  assert.ok(await usoc.getByText('Recupera el correu de la factura original').isDisabled());
  assert.equal(await usocRef.inputValue(),'aaaa1111-2222-4333-8444-555555555555');
  assert.equal(await page.evaluate(()=>usocCalls.filter(x=>x.action==='usoc_entity_invoice_confirm').length),1);
  assert.ok(await page.evaluate(()=>usocCalls.filter(x=>x.action==='usoc_entity_invoice_recover').every(x=>x.data.request_id===window.usocRef&&Object.keys(x.data).length===3)));
  // No DISPATCH is an explicit native outcome, not the generic 503.
  // Never unlock a different reference, invoice total or billing details.
  await page.evaluate(()=>{
    window.usocAgainCalls=[];window.usocAgainTotal='80.00';window.usocAgainToken='a'.repeat(64);
    window.usocAgainOutcome='REVIEW_REQUIRED';
    const bill={name:'Entitat de prova',nif:'B12345674',address:'Carrer Prova',cp:'08001',city:'Barcelona',province:'Barcelona',email:'entitat@example.org'};
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'READY_FOR_REVIEW',total:usocAgainTotal,
      billing:bill,execution_available:true,review_token:usocAgainToken,delivery:{GESTIO:{to:'gestio@example.org',fingerprint:'b'.repeat(64)}}});
    window.write=(action,data)=>{
      usocAgainCalls.push({action,data});
      if(action==='usoc_entity_invoice_confirm')return $.Deferred().reject({status:503});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:usocAgainOutcome});
    };
    mountUsocEntityInvoice($('.v3-money'),$('.v12-wallet-detail'));
  });
  const again=card.locator('.v12-usoc-invoice').first();
  for(const field of ['name','nif','address','cp','city','province','email'])
    await again.locator('[data-billing-field='+field+']').fill(field==='email'?'entitat@example.org':'Prova');
  const againRef=again.getByLabel('Referència de facturació USOC'),againPreview=again.getByText('Previsualitza la factura');
  await againRef.fill('aaaa1111-2222-4333-8444-555555555556');
  await againPreview.click();
  await again.getByLabel('Destinatari de la factura').selectOption('GESTIO');
  await again.getByText('Confirma l’emissió fiscal').click();
  assert.ok(await againPreview.isDisabled());
  await again.getByText('Recupera la factura original').click();
  assert.match(await again.innerText(),/no s’ha iniciat l’emissió/);
  assert.ok(await againPreview.isEnabled());
  assert.ok(await againRef.isDisabled());
  assert.ok(await again.locator('[data-billing-field=name]').isDisabled());
  await page.evaluate(()=>{usocAgainTotal='81.00';});
  await againPreview.click();
  assert.equal(await again.getByText('Confirma l’emissió fiscal').count(),0);
  await page.evaluate(()=>{usocAgainTotal='80.00';usocAgainToken='c'.repeat(64);});
  await againPreview.click();
  assert.equal(await again.getByText('Confirma l’emissió fiscal').count(),1);
  assert.equal(await page.evaluate(()=>usocAgainCalls.filter(x=>x.action==='usoc_entity_invoice_confirm').length),1);
  await again.getByLabel('Destinatari de la factura').selectOption('GESTIO');
  await again.getByText('Confirma l’emissió fiscal').click();
  await page.evaluate(()=>{usocAgainOutcome='OUTCOME_UNCERTAIN';});
  await again.getByText('Recupera la factura original').click();
  assert.ok(await againPreview.isDisabled());
  assert.equal(await again.getByText('Confirma l’emissió fiscal').count(),0);
  const sent=await page.evaluate(()=>usocAgainCalls.filter(x=>x.action==='usoc_entity_invoice_confirm'));
  assert.equal(sent.length,2);
  assert.equal(sent[0].data.request_id,sent[1].data.request_id);
  assert.equal(sent[1].data.review_token,'c'.repeat(64));
  await again.evaluate(el=>el.remove());
  await page.mouse.move(0,0);
  for(const width of [320,390,768,1280]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await usoc.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&
      [...el.querySelectorAll('.v12-usoc-billing input')].every(n=>n.offsetWidth>=150)));
    await usoc.getByText('Recupera el correu de la factura original').evaluate(el=>{el.style.transition='none';});
    assert.equal(await usoc.getByText('Recupera el correu de la factura original').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(240, 248, 255)');
  }
  if(process.env.WALLET_CAPTURE)await usoc.screenshot({path:'/tmp/wallet-usoc.png'});
  await usoc.evaluate(el=>el.remove());
  // Student USOC uses a different command namespace and reports the
  // native bank receipt and WEB projection independently from the fiscal ACK.
  await page.evaluate(()=>{
    window.studentCalls=[];window.studentRecover=0;
    window.read=(action,data)=>{
      studentCalls.push({action,data});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'READY_FOR_REVIEW',total:'10.00',
        billing:data.billing,execution_available:true,review_token:'a'.repeat(64),delivery:{GESTIO:{to:'gestio@example.org',fingerprint:'b'.repeat(64)}}});
    };
    window.write=(action,data)=>{
      studentCalls.push({action,data});
      if(action==='usoc_student_invoice_confirm')return $.Deferred().reject({status:503});
      studentRecover++;
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'ISSUED',total:'10.00',
        uuid_factura:'11111111-2222-4333-8444-555555555555',num_visible:'A/2026/43',
        uuid_payment:'22222222-2222-4333-8444-555555555555',student_balance:{paid:'10.00',pending:'5.00'},
        web_projection_status:studentRecover===1?'PENDING':'PROJECTED',mail_reservation:'RESERVED'});
    };
    mountUsocEntityInvoice($('.v3-money'),$('.v12-wallet-detail'),true);
  });
  const student=card.locator('.v12-usoc-student-invoice');
  for(const field of ['name','nif','address','cp','city','province','email'])
    await student.locator('[data-billing-field='+field+']').fill(field==='email'?'alumne@example.org':'Prova');
  await student.getByLabel('Referència de facturació USOC').fill('bbbb1111-2222-4333-8444-555555555555');
  await student.getByText('Previsualitza la factura').click();
  assert.match(await student.innerText(),/Completa el justificant bancari real/);
  assert.equal(await page.evaluate(()=>studentCalls.length),0);
  for(const [field,value] of [['amount','10,00'],['date','2026-01-02'],['reference','REBUT-BANCARI']])
    await student.locator('[data-collection-field='+field+']').fill(value);
  await student.locator('[data-collection-field=bank]').selectOption('BBVA');
  await student.getByText('Previsualitza la factura').click();
  assert.match(await student.innerText(),/Import de l’ingrés i de la nova factura: 10.00/);
  await student.getByLabel('Destinatari de la factura').selectOption('GESTIO');
  await student.getByText('Confirma l’emissió fiscal').click();
  assert.match(await student.innerText(),/Resultat incert/);
  assert.ok(await student.locator('[data-collection-field=amount]').isDisabled());
  await student.getByText('Recupera la factura original').click();
  assert.match(await student.innerText(),/Factura A\/2026\/43 emesa.*Actualització WEB pendent/);
  assert.ok(await student.getByText('Recupera la factura i l’actualització WEB').isEnabled());
  await student.getByText('Recupera la factura i l’actualització WEB').click();
  assert.match(await student.innerText(),/WEB actualitzat/);
  assert.ok(await student.getByText('Recupera la factura i l’actualització WEB').isDisabled());
  assert.deepEqual(await page.evaluate(()=>studentCalls.map(x=>x.action)),['usoc_student_invoice_preview','usoc_student_invoice_confirm','usoc_student_invoice_recover','usoc_student_invoice_recover']);
  assert.ok(await page.evaluate(()=>studentCalls.every(x=>x.data.request_id==='bbbb1111-2222-4333-8444-555555555555')&&studentCalls[1].data.collection.amount==='10.00'&&Object.keys(studentCalls[2].data).length===3));
  for(const width of [320,390,768,1280]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await student.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&[...el.querySelectorAll('.v12-usoc-billing input')].every(n=>n.offsetWidth>=150)));
  }
  await student.evaluate(el=>el.remove());
  // The actual REGAL UI must retain the original edition/reference after an
  // uncertain confirm, and only the owning recovery is then enabled.
  await page.addScriptTag({content:part('mountGiftRightTransfer','mountFreeWalletTransfer')});
  await page.evaluate(()=>{
    canEdit=true;
    window.confirm=()=>true;
    window.read=(action,data)=>$.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:'READY',
      scope_hash:'a'.repeat(64),review_token:'b'.repeat(64)});
    window.giftCalls=[];
    window.giftMode='timeout';
    window.write=(action,data)=>{
      giftCalls.push({action,data});
      if(giftMode==='timeout')return $.Deferred().reject({status:503});
      return $.Deferred().resolve({ok:true,id:42,request_id:data.request_id,status:giftMode==='pending'?'MOODLE_PENDING':'ACKNOWLEDGED',
        scope_hash:(giftMode==='wrongScope'?'e':'a').repeat(64),destination:giftMode==='wrongDestination'?44:43});
    };
    mountGiftRightTransfer($('.v3-money'),$('.v12-wallet-detail'));
  });
  const gift=card.locator('.v12-gift-right'),stage=gift.locator('details');
  const giftRef='11111111-2222-4333-8444-555555555555';
  await gift.locator('select').selectOption('43');
  await gift.getByLabel('Referència del dret REGAL').fill(giftRef);
  await gift.getByText('Revisa l’autorització',{exact:true}).first().click();
  await stage.locator('summary').click();
  await stage.getByLabel('Any de destí').fill('2027');
  await stage.getByLabel('Mes de destí').fill('03');
  await stage.getByLabel('Codi del curs de destí').fill('TEST');
  await stage.getByLabel('Referència del canvi REGAL').fill(giftRef);
  await stage.getByText('Revisa l’autorització',{exact:true}).click();
  await gift.getByText('Confirma el traspàs del dret',{exact:true}).click();
  assert.match(await gift.innerText(),/Resultat incert/);
  assert.ok(await gift.locator('select').isDisabled());
  assert.ok(await gift.getByLabel('Referència del dret REGAL').isDisabled());
  assert.ok(await stage.getByText('Recupera el canvi',{exact:true}).isDisabled());
  const rightRecovery=gift.getByText('Recupera la referència original',{exact:true});
  assert.ok(await rightRecovery.isEnabled());
  assert.equal(await stage.getByText('Confirma el canvi de curs REGAL',{exact:true}).count(),0);
  await page.evaluate(()=>giftMode='wrongScope');
  await rightRecovery.click();
  assert.match(await gift.innerText(),/Resposta no acreditada/);
  assert.ok(await rightRecovery.isEnabled());
  await page.evaluate(()=>giftMode='ack');
  await rightRecovery.click();
  assert.match(await gift.innerText(),/Dret de REGAL traslladat i conciliat/);
  assert.ok(await rightRecovery.isDisabled());
  assert.deepEqual(await page.evaluate(()=>giftCalls.map(x=>[x.action,x.data.request_id,x.data.counterpart])),
    [['gift_right_confirm',giftRef,'43'],['gift_right_recover',giftRef,'43'],['gift_right_recover',giftRef,'43']]);

  await page.evaluate(()=>{
    $('.v12-gift-right').remove();giftCalls=[];giftMode='pending';
    mountGiftRightTransfer($('.v3-money'),$('.v12-wallet-detail'));
  });
  await stage.locator('summary').click();
  await stage.getByLabel('Any de destí').fill('2027');
  await stage.getByLabel('Mes de destí').fill('03');
  await stage.getByLabel('Codi del curs de destí').fill('TEST');
  await stage.getByLabel('Referència del canvi REGAL').fill(giftRef);
  await stage.getByText('Revisa l’autorització',{exact:true}).click();
  await stage.getByText('Confirma el canvi de curs REGAL',{exact:true}).click();
  assert.match(await stage.innerText(),/pendent de conciliació de Moodle i SIF/);
  assert.ok(await stage.getByLabel('Any de destí').isDisabled());
  assert.ok(await stage.getByLabel('Referència del canvi REGAL').isDisabled());
  assert.ok(await rightRecovery.isDisabled());
  const stageRecovery=stage.getByText('Recupera el canvi',{exact:true});
  assert.ok(await stageRecovery.isEnabled());
  await page.evaluate(()=>giftMode='wrongDestination');
  await stageRecovery.click();
  assert.match(await stage.innerText(),/Destí no acreditat/);
  assert.ok(await stageRecovery.isEnabled());
  await page.evaluate(()=>giftMode='ack');
  await stageRecovery.click();
  assert.match(await stage.innerText(),/Nova matrícula: 43/);
  assert.ok(await stageRecovery.isDisabled());
  assert.deepEqual(await page.evaluate(()=>giftCalls.map(x=>[x.action,x.data.request_id,x.data.year,x.data.month,x.data.course])),
    [['gift_course_confirm',giftRef,'2027','03','TEST'],['gift_course_recover',giftRef,'2027','03','TEST'],['gift_course_recover',giftRef,'2027','03','TEST']]);
  await page.mouse.move(0,0);
  for(const width of [320,390,768,1280]){
    await page.setViewportSize({width,height:1100});
    assert.ok(await gift.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
  }
  assert.deepEqual(errors,[]);
  console.log('Wallet V3: desktop, tablet, mobile, colors, history focus PASS');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
