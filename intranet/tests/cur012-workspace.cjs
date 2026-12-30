const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
(async()=>{
const browser=await chromium.launch({executablePath:process.env.CHROMIUM || undefined});
try {
const root=__dirname+'/../';
const source=fs.readFileSync(root+'app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php','utf8').split("<<<'HTML'")[1].split('HTML;')[0];
for (const preview of ['0','1']){
const page=await browser.newPage({viewport:{width:390,height:850}});
page.setDefaultTimeout(2500);
const errors=[],requests=[];
let postpone=false, resume;
page.on('pageerror',e=>errors.push(String(e)));
page.on('console',m=>{if(m.type()==='error')errors.push(m.text())});
await page.route('https://test.invalid/**',async route=>{
const r=route.request();
if(r.method()==='GET')return route.fulfill({contentType:'text/html; charset=utf-8',body:source.replace('__QA__',preview).replace('__PREVIEW__',preview).replace('__CAN_PREPARE__',preview).replace('__YEAR__','2026').replace('__CSRF__','a'.repeat(64))});
const d=r.postDataJSON(); requests.push(d);
if(postpone && d.action==='preview')await new Promise(resolve=>{resume=resolve});
let json={ok:true,email_sent:false,mutation_performed:false,has_more:false,next_after:null};
if(d.action==='editions')json.editions=['11','12'].map(mes=>({curs:'AB-C',any:'2026',mes,title:'Prova'}));
else if(d.action==='list')json={...json,source:'WEB_INSCRIPCIONS',course_scope:'LEGACY_PENDING_COURSE',entries:[1,2].map(n=>({id_insc:Number(d.mes)*10+n,nom:'<img src=x>',correu:'a@example.org',notice_eligible:n===1,notice_state:n===1?'NOT_SENT':'SENT',payment_state:'UNPAID',amount_due:'15.00',recorded_payment:'0.00',qa_notice_state:'NOT_SENT',default_notice_selection:true,mes:d.mes,curs:d.curs,any:d.any}))};
else if(d.action==='preview')json={...json,batch:'a'.repeat(48),drafts:[{id_insc:d.ids[0],recipient:'a@example.org',body_text:'Prova avís'}],blocked:[]};
else if(d.action==='prepare')json={ok:true,prepared:[],held:[],emails_sent_by_request:0,smtp_enabled:false};
else if(d.action==='send_qa')json={status:'sent'};
else errors.push('unexpected request');
if(d.action==='list'&&d.mes==='12'){
 const first=json.entries[0];
 json.entries=Array.from({length:d.after?1:30},(_,i)=>({...first,id_insc:121+(d.after?30:0)+i}));
 json.has_more=!d.after;
 json.next_after=d.after?null:150;
}
await route.fulfill({json});
});
await page.goto('https://test.invalid/');
await page.addStyleTag({path:root+'public/css/intra-pending-notice.css'});
for(let name of ['intra-pending-notice','intra-pending-notice-list'])await page.addScriptTag({path:root+'public/js/'+name+'.js'});
const edition=page.locator('#pending-notice-edition'),drafts=page.locator('#intra-pending-notice-drafts');
await edition.selectOption({index:1});
await page.getByText('111',{exact:true}).waitFor();
assert.equal(await page.locator('img').count(),0);
assert.equal(await page.getByText('0.00 €',{exact:false}).count(),2);
assert.equal(await drafts.isVisible(),preview==='1');
if(preview==='1'){
assert.equal(await page.locator('input:checked').count(),1);
assert.equal(await page.locator('input[type=checkbox]').last().isDisabled(),true);
await page.locator('[data-clear]').click();
assert(await drafts.isDisabled());
await page.locator('[data-select]').click();
assert.equal(await page.locator('input:checked').count(),1);
await drafts.click();await page.getByText('Prova avís').waitFor();
assert.deepEqual(requests.at(-1).ids,[111]);
await page.locator('#intra-pending-notice-prepare').click();
await page.getByText('Cancel·lar').click();
await page.locator('#notice-confirm').waitFor({state:'hidden'});
await page.getByText('Envia a la bústia de proves',{exact:true}).click();
assert.deepEqual(requests.map(r=>r.action),['editions','list','preview']);
await page.locator('#cur012-confirm [data-confirm]').click();
await page.locator('#cur012-confirm output').getByText(/acceptats/).waitFor();
await page.locator('tr[data-enrollment="111"] .notice-qa-status').getByText('Enviat a proves').waitFor();
assert.deepEqual(requests.at(-1),{action:'send_qa',id:111,batch:'a'.repeat(48)});
await page.locator('#cur012-confirm [value=close]').click();
await page.locator('#intra-pending-notice-prepare').click();
await page.locator('#notice-confirm [value=prepare]').click();
await page.locator('#intra-pending-notice-queue-status').getByText(/avisos a la cua/).waitFor();
assert.equal(requests.at(-1).batch,'a'.repeat(48));
await page.locator('#pending-notice-edition-refresh').click();
await page.locator('#intra-pending-notice-drafts-output').waitFor({state:'hidden'});
await page.getByText('111',{exact:true}).waitFor();
assert.equal(requests.at(-1).action,'list');
// A delayed preview for the same IDs must not revive a cleared selection.
postpone=true;
const waiting=page.waitForRequest(r=>r.url().endsWith('-esborrany.php'));
await drafts.click();
await waiting;
await page.locator('[data-clear]').click();
await page.locator('[data-select]').click();
const finished=page.waitForResponse(r=>r.url().endsWith('-esborrany.php'));
resume();
await (await finished).finished();
await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
assert(await page.locator('#intra-pending-notice-drafts-output').isHidden());
assert(await page.locator('#intra-pending-notice-prepare').isHidden());
}
await edition.selectOption({index:2});
await page.getByText('121',{exact:true}).waitFor();
assert.equal(await page.getByText('111',{exact:true}).count(),0);
assert.equal(await page.getByText('Prova avís').count(),0);
if(preview==='1'){
 await page.locator('#intra-pending-notice-next').click();
 await page.getByText('151',{exact:true}).waitFor();
 assert.equal(requests.at(-1).after,150);
 await page.locator('[data-clear]').click();
 await page.locator('[data-select]').click();
 assert.equal(await page.locator('input:checked').count(),30);
 assert.equal(await page.locator('input[type=checkbox]').last().isChecked(),false);
}
assert.deepEqual(errors,[]);
console.log('PASS',preview,requests.map(r=>r.action));
await page.close();
}
// QA-only: a previously accepted pair and an uncertain claim are not
// selectable, while a confirmed notice with a missing copy can be completed.
const qaPage=await browser.newPage({viewport:{width:1280,height:800}});
await qaPage.route('https://test.invalid/**',async route=>{
 const req=route.request();
 if(req.method()==='GET')return route.fulfill({contentType:'text/html; charset=utf-8',body:source.replace('__QA__','1').replace('__PREVIEW__','1').replace('__CAN_PREPARE__','0').replace('__YEAR__','2026').replace('__CSRF__','a'.repeat(64))});
 const d=req.postDataJSON();
 if(d.action==='editions')return route.fulfill({json:{ok:true,email_sent:false,mutation_performed:false,has_more:false,next_after:null,editions:[{curs:'AB-C',any:'2026',mes:'12',title:'Prova'}]}});
 if(d.action==='list')return route.fulfill({json:{ok:true,email_sent:false,mutation_performed:false,source:'WEB_INSCRIPCIONS',course_scope:'LEGACY_PENDING_COURSE',has_more:false,next_after:null,entries:['SENT','COPY_PENDING','REVIEW','NOTICE_PENDING'].map((state,i)=>({id_insc:201+i,nom:'Prova',correu:'a@example.org',notice_eligible:true,notice_state:'NOT_SENT',payment_state:'UNPAID',amount_due:'15.00',recorded_payment:'0.00',qa_notice_state:state,default_notice_selection:true,mes:'12',curs:'AB-C',any:'2026'}))}});
 if(d.action==='preview')return route.fulfill({json:{ok:true,email_sent:false,mutation_performed:false,batch:'a'.repeat(48),drafts:d.ids.map(id=>({id_insc:id,recipient:'a@example.org',body_text:'Prova avís'})),blocked:[]}});
 if(d.action==='send_qa'){assert([202,204].includes(d.id));return route.fulfill({json:{status:'sent',qa_notice_state:'SENT'}});}
 throw Error('Unexpected request');
});
await qaPage.goto('https://test.invalid/');
await qaPage.addStyleTag({path:root+'public/css/intra-pending-notice.css'});
for(let name of ['intra-pending-notice','intra-pending-notice-list'])await qaPage.addScriptTag({path:root+'public/js/'+name+'.js'});
await qaPage.locator('#pending-notice-edition').selectOption({index:1});
await qaPage.getByText('Resguard pendent',{exact:false}).waitFor();
assert.equal(await qaPage.locator('tbody input:disabled').count(),2);
await qaPage.getByText('Avís pendent',{exact:false}).waitFor();
assert.equal(await qaPage.locator('tbody input:checked').count(),2);
await qaPage.locator('#intra-pending-notice-drafts').click();
await qaPage.getByText('Prova avís',{exact:true}).first().waitFor();
await qaPage.getByText('Envia a la bústia de proves',{exact:true}).click();
await qaPage.locator('#cur012-confirm [data-confirm]').click();
await qaPage.locator('#cur012-confirm output').getByText(/acceptats/).waitFor();
assert.equal(await qaPage.locator('tbody input:disabled').count(),4);
assert.equal(await qaPage.locator('tbody input:checked').count(),0);
assert.equal(await qaPage.locator('tbody .notice-qa-status').getByText('Enviat a proves',{exact:true}).count(),3);
await qaPage.close();
console.log('PASS QA-only: existing pairs, both incomplete directions, uncertain claim');
}finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1})

