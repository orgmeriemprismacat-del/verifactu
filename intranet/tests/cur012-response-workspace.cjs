const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM||undefined});
 try {
 const root=__dirname+'/../';
 const source=fs.readFileSync(root+'app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php','utf8').split("<<<'HTML'")[1].split('HTML;')[0];
 for(const width of [390,1280]) {
  const page=await browser.newPage({viewport:{width,height:850}});
  const reqs=[],errors=[];
  page.on('pageerror',e=>errors.push(String(e)));
  const state={text:'',version:'a'.repeat(64),state:'NONE',history_count:0};
  await page.route('https://test.invalid/**',async route=>{
   const req=route.request();
   if(req.method()==='GET')return route.fulfill({contentType:'text/html;charset=utf-8',body:source.replace('__QA__','1').replace('__PREVIEW__','1').replace('__CAN_RESPONSE__','1').replace('__CAN_PREPARE__','0').replace('__CAN_EDIT_OBSERVATIONS__','0').replace('__YEAR__','2099').replace('__CSRF__','a'.repeat(64))});
   const d=req.postDataJSON(); reqs.push(d);
   const base={ok:true,email_sent:false,mutation_performed:false,has_more:false,next_after:null};
   if(d.action==='editions')return route.fulfill({json:{...base,editions:[{curs:'ABC',any:'2099',mes:'01',title:'Prova'}]}});
   if(d.action==='list')return route.fulfill({json:{...base,source:'WEB_INSCRIPCIONS',course_scope:'LEGACY_PENDING_COURSE',entries:[{id_insc:19,nom:'Anna',correu:'student@example.org',notice_eligible:false,notice_state:'SENT',payment_state:'UNPAID',amount_due:'10',recorded_payment:'0',mes:'01',curs:'ABC',any:'2099',observacions:'Observacions originals',response:state}]}});
   if(d.action==='preview')return route.fulfill({json:{ok:true,id_insc:19,token:'a'.repeat(48),subject:'Resposta enregistrada',body_text:'Prova de confirmació',saved:false,email_sent:false}});
   if(d.action==='commit'){
    assert.equal(d.response,'Confirmació <img src=x>');
    assert.equal(d.version,'a'.repeat(64)); assert.equal(d.token,'a'.repeat(48));
    Object.assign(state,{text:d.response,version:'b'.repeat(64),state:'SENT',history_count:1});
    return route.fulfill({json:{ok:true,id_insc:19,saved:true,email_sent:true,response:state,delivery:'sent'}});
   }
   throw Error('unexpected request');
  });
  await page.goto('https://test.invalid/');
  await page.addStyleTag({path:root+'public/css/intra-pending-notice.css'});
  for(const name of ['intra-pending-notice','intra-pending-notice-list']) await page.addScriptTag({path:root+'public/js/'+name+'.js'});
  await page.locator('#pending-notice-edition').selectOption({index:1});
  await page.getByText('Enregistrar resposta',{exact:true}).click();
  const dialog=page.locator('#cur012-response');
  await dialog.locator('textarea').fill('Confirmació <img src=x>');
  await dialog.getByText('Previsualitzar correu',{exact:true}).click();
  await dialog.getByText('Resposta enregistrada',{exact:true}).waitFor();
  assert.deepEqual(reqs.map(r=>r.action),['editions','list','preview']);
  assert(await dialog.getByText('Desar i enviar a proves',{exact:true}).isVisible());
  await dialog.getByText('Desar i enviar a proves',{exact:true}).click();
  await dialog.locator('output').getByText(/acceptats a proves/).waitFor();
  await dialog.getByText('Tanca',{exact:true}).click();
  assert.deepEqual(reqs.map(r=>r.action),['editions','list','preview','commit']);
  assert.equal(await page.locator('img').count(),0);
  assert.equal(await page.getByText('Observacions originals',{exact:true}).count(),1);
  assert.equal(await page.getByText('Confirmació <img src=x>',{exact:true}).count(),1);
  assert(await page.locator('tbody input[type=checkbox]').isDisabled());
  await page.getByText('Editar resposta',{exact:true}).click();
  await dialog.getByText('Previsualitzar correu',{exact:true}).click();
  await dialog.locator('output').getByText('La resposta no ha canviat.').waitFor();
  assert.equal(reqs.length,4);
  await dialog.getByText('Tanca',{exact:true}).click();
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth));
  assert.deepEqual(errors,[]);
  console.log('PASS response workspace',width);
  await page.close();
 }
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
