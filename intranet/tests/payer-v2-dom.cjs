// node intranet/tests/payer-v2-dom.cjs path/to/jquery.min.js > fixture.html
const read=p=>require('fs').readFileSync(p,'utf8');
console.log(`<!doctype html><meta charset="utf-8"><div class="modal-content"><h2 id="prisma-academic-title">Informació</h2><main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main></div>
<script>${read(process.argv[2])}</script><script>${read(__dirname+'/../public/js/prisma-fiscal-province.js')}</script><script>${read(__dirname+'/../public/js/gestio-pagador-v2.js')}</script>
<script>
try {
let confirmed=0,stale=true,changedDebtor=false;
const check=(v,m)=>{if(!v)throw Error(m)};
const press=t=>$('button').filter(function(){return $(this).text()===t}).click();
const ticket='a'.repeat(32), version='b'.repeat(64);
const canonicalPreview=x=>({draft:Object.assign({release:false},x.data),mail:{text:'<img src=x>\\n[ENLLAC_PAY]\\nMoltes gràcies',subject:'Prova'},
 reason:x.data.reason,blocked:false,missing:[],ticket:x.preview_mode==='CONFIRM'?ticket:null});
const item={revision:'version-A',company:'Escola',entity:'3',responsible:'7',name:'Joana',surname:'Pou',email:'j@example.org',nif:'TEST',zip:'17486',country:'ES',province:''};
PrismaPayerV2.mount($,$('main'),$('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>confirmed++,
 post:x=>{
 const r={ok:true,qa:true,events:{debt:{company:'Centre inicial',nif:'TEST-A',entity:'11'},debt_pending_cents:900,link:'ROTATE',history:[{operation:'ASSIGN',actor:'Secretaria',created_at:'AVUI',reason:'<img src=x>',pending_cents:900,entity:{company:'Centre inicial',nif:'TEST-A',entity:'11'},request_key:ticket}]},delivery:{qa:1,directory_state:'DONE',mail_state:'REVIEW'},course:'Curs',payer:'Alumne',email:'',version,paid:100,pending:900,price:1000,fiscal_coverage:'NO_LINK_FOUND',enrollment_id:8,idpag:123,fiscal_documents:{state:'VISIBLE_RELATIONS',invoice_entry:true,items:[{reference:'R-TEST',rectificative:true,rectified_original:false,state:'ISSUED'}]},debt_status:'ASSIGNED'};
 if(x.op==='search') r.entities=[item];
 if(x.op==='entity_detail') Object.assign(r,{profile:item,contacts:[],fiscal_fields_available:true,additional_contacts_available:true});
 if(x.op==='preview'){
 check(x.revision==='version-A','directory revision');
 check(x.data.entity==='3'&&!x.data.sync&&x.data.email==='j@example.org','directory');
 if(stale) r.pending=800;
 if(changedDebtor) r.events.debt.nif='TEST-B';
 Object.assign(r,canonicalPreview(x));
 if(x.preview_mode==='CONFIRM') Object.assign(r.draft,{company:'Escola normalitzada pel servidor',province:'Barcelona',country:'ES'});
 }
 if(x.op==='confirm'){check(x.ticket===ticket,'ticket'); Object.assign(r,{saved:true,queued:true,receipt:ticket});}
 return $.Deferred().resolve(r).promise();
 }});
check($('.payer-v2-summary').text().includes('Responsable registrat del pendent: Centre inicial · NIF TEST-A')&&$('.payer-v2-summary details').text().includes('Centre inicial · NIF TEST-A'),'debt identity in summary and history');
check($('.payer-v2-summary').text().includes('Rectificativa')&&$('.payer-v2-summary').text().includes('R-TEST'),'canonical linked document visible');
check($('.payer-v2-summary').text().includes('Directori · actualitzat')&&$('.payer-v2-summary').text().includes('Correu de prova · cal revisar'),'delivery');
press('Open');
check($('details').text().includes('Assumpció')&&!$('img').length,'history');
const release=$('label:contains("Retirar") input'),debt=$('label:contains("Assignar") input');
check(!debt.prop('checked'),'no implicit reassignment');
check($('.payer-v2-impact').text().includes('Es manté Centre inicial · NIF TEST-A'),'current debt owner remains visible independently of OTP contact');
check(!$('label:contains("Facturar") input').prop('checked'),'no implicit fiscal proposal');
release.click();check(!debt.prop('checked')&&release.prop('checked'),'release');
debt.click();check(!release.prop('checked')&&debt.prop('checked'),'replace'); $('input[type=search]').val('Es');press('Cercar');$('select').first().val('3').change();
check(!debt.prop('checked')&&!release.prop('checked'),'entity selection clears old assignment');
const fiscalInput=t=>$('label').filter(function(){return $(this).contents().first().text()===t}).find('input')[0];
const cp=fiscalInput('Codi postal'), country=fiscalInput('País · ISO'), province=fiscalInput('Província');
const edit=(el,value,event='input')=>{el.value=value;el.dispatchEvent(new Event(event,{bubbles:true}));};
check(province.value==='Girona','saved entity missing province: ES postal suggestion');
edit(cp,'08001');check(province.value==='Barcelona','same draft changes postal prefix');
edit(province,'Barcelona','change');edit(cp,'28001');check(province.value==='Barcelona','explicit change-only province retained');
release.click();press('+ Nova entitat');
check(!release.prop('checked')&&!debt.prop('checked'),'new entity clears release');
check(province.value===''&&country.value==='ES','new recipient does not inherit previous province');
edit(cp,'43001');check(province.value==='Tarragona','new entity province');
edit(country,'FR');check(province.value==='','foreign proposal clears only automatically created province');
edit(country,'ES');check(province.value==='Tarragona','Spanish country restores proposal');
item.country='';
$('input[type=search]').val('Es');press('Cercar');$('select').first().val('3').change();
check(country.value===''&&province.value==='','existing entity with unknown country is never assumed Spanish');
edit(country,'ES');check(province.value==='Girona','explicitly choosing Spain allows postal proposal');
debt.click();
$('input[type=text]').last().val('intern').trigger('input'); $('label:contains("Facturar") input').prop('checked',true).trigger('change');
press('Guardar i enviar');check(!$('.payer-confirm').length&&$('[role=status]').text().includes('ha canviat'),'stale balance');
stale=false;changedDebtor=true;
press('Guardar i enviar');check(!$('.payer-confirm').length&&$('[role=status]').text().includes('ha canviat'),'same company with changed NIF is not same scope');
changedDebtor=false;
press('Correu al responsable');check($('.payer-v2').text().includes('bústia de proves')&&$('#prisma-academic-title').text()==='Previsualització del correu','DEV routing and mail title');check(!$('img').length&&$('main').text().includes('<img src=x>')&&!$('.payer-confirm').length,'escape and no confirm for mail');
check($('.payer-v2-letter').length===1&&$('.payer-v2-letter').text().includes('Prova')&&$('.payer-v2-footer').text().includes('Veure PAY'),'mail letter and PAY navigation');
press('Accedeix al pagament →');check($('.payer-v2-pay').text().includes('TEST')&&!$('.payer-v2-pay').text().includes('intern')&&!$('.payer-confirm').length,'PAY read-only');
check($('#prisma-academic-title').text()==='Vista del pagador'&&$('.payer-v2-pay').text().includes('Verifica el teu correu')&&$('.payer-v2-pay').text().includes('No s’ha emès cap OTP'),'PAY preview title and explicit non-execution');
check($('.payer-v2-pay input,.payer-v2-pay button,.payer-v2-pay a').length===0,'no fake OTP or payment action');
check($('.payer-v2-verification').text().includes('j•••@example.org')&&!$('.payer-v2-verification').text().includes('j@example.org'),'mask before verification');
check($('.payer-v2-after-verification').text().includes('TEST'),'fiscal details separated from verification');
press('← Tornar al gestor');press('Guardar i enviar');check(!confirmed,'early write');
check(!$('.payer-v2-letter').text().includes('[ENLLAC_PAY]')&&!$('.payer-v2-letter').find('button,a').length,'no internal placeholder or live link in confirmation');
check(!$('.payer-v2-review').text().includes('El contacte anterior perd'),'no invented previous access');
check($('.payer-v2-review').text().includes('Escola normalitzada pel servidor')&&$('#prisma-academic-title').text()==='Confirmació del canvi'&&!$('.payer-v2 .v3-tabs').is(':visible'),'exact server draft and confirmation title');
press('Confirmar i enviar');
check(confirmed===1,'confirm');
// Separate fixture: asynchronous open responses must not leak across enrollment navigation.
let active=true, requests=[], refreshes=0;
const fixture=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
PrismaPayerV2.mount($,fixture,fixture.find('article'),{
 current:()=>active,canOpen:()=>true,refresh:()=>refreshes++,
 post:x=>{const d=$.Deferred();requests.push({x,d});return d.promise();}
});
const old=requests.shift();
check(old.x.op==='open','initial asynchronous read');
active=false;
old.d.resolve({ok:true,payer:'STALE-ENROLLMENT',course:'Old',paid:0,pending:100});
check(!fixture.text().includes('STALE-ENROLLMENT')&&!fixture.find('.payer-v2').length&&!refreshes,'stale enrollment read ignored');
fixture.remove();
// Permission may disappear while an open request is pending.
let allowed=true;
const restricted=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
PrismaPayerV2.mount($,restricted,restricted.find('article'),{
 current:()=>true,canOpen:()=>allowed,refresh:()=>refreshes++,
 post:x=>{const d=$.Deferred();requests.push({x,d});return d.promise();}
});
const projection={ok:true,payer:'Alumne',course:'Curs',paid:0,pending:100,price:100,email:'',version,enrollment_id:8,idpag:123,debt_status:'UNASSIGNED'};
requests.shift().d.resolve(projection);
restricted.find('.payer-v2-open').click();
allowed=false;
requests.shift().d.resolve(projection);
check(!restricted.find('.payer-v2').length&&!refreshes,'permission lost during open');
// A refused open must leave the existing summary and document actions intact.
const beforeGuard=restricted.find('.payer-v2-summary').text();
restricted.find('.payer-v2-open').click();
check(restricted.find('.payer-v2-summary').text().includes(beforeGuard)&&restricted.find('.payer-v2-busy-note').text().includes('Guarda o cancel·la'),'busy open preserves read-only summary');
restricted.remove();
// Confirmation concurrency and uncertain transport recovery.
const concurrent=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let confirmationCalls=[], recoveryRefresh=0;
const base={ok:true,payer:'Alumne',course:'Curs',paid:100,pending:900,price:1000,email:'',version,enrollment_id:8,idpag:123,debt_status:'UNASSIGNED'};
PrismaPayerV2.mount($,concurrent,concurrent.find('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>recoveryRefresh++,
 post:x=>{
 if(x.op==='confirm'){const d=$.Deferred();confirmationCalls.push({x,d});return d.promise();}
 if(x.op==='preview')return $.Deferred().resolve(Object.assign({},base,canonicalPreview(x))).promise();
 return $.Deferred().resolve(base).promise();
 }});
concurrent.find('.payer-v2-open').click();
concurrent.find('input[type=text]').last().val('Prova concurrència').trigger('input');
concurrent.find('button').filter(function(){return $(this).text()==='Guardar'}).click();
const confirmButton=concurrent.find('.payer-confirm');
check(confirmButton.length===1,'confirmation available');
confirmButton.click();
confirmButton.triggerHandler('click');
check(confirmationCalls.length===1&&!recoveryRefresh,'duplicate confirmation suppressed');
confirmationCalls[0].d.reject({status:503});
check(confirmButton.text()==='Recuperar la mateixa operació','uncertain recovery offered');
check(concurrent.find('.v3-tabs button').filter(':enabled').length===0,'new proposal blocked during uncertainty');
confirmButton.click();
check(confirmationCalls.length===2&&JSON.stringify(confirmationCalls[0].x)===JSON.stringify(confirmationCalls[1].x),'recovery reuses exact confirmation');
confirmationCalls[1].d.resolve({ok:true,saved:true,queued:false,receipt:ticket});
check(recoveryRefresh===1&&!concurrent.find('.payer-v2').length,'single refresh after recovery');
concurrent.remove();
// Legacy mandate errors remain failures, with localized authorization feedback.
for (const message of ['Mandate required','Mandate scope mismatch','Payer authorization changed']) {
 const panel=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
 let writes=0, refreshCount=0;
 PrismaPayerV2.mount($,panel,panel.find('article'),{
  current:()=>true,canOpen:()=>true,refresh:()=>refreshCount++,
  post:x=>{
   if(x.op==='confirm'){writes++;return $.Deferred().reject({status:409,responseJSON:{message}}).promise();}
   if(x.op==='preview'){
    check(!Object.keys(x.data).some(k=>/mandate|consent/i.test(k)),'no mandatory mandate payload');
    return $.Deferred().resolve(Object.assign({},base,canonicalPreview(x))).promise();
   }
   return $.Deferred().resolve(base).promise();
  }
 });
 panel.find('.payer-v2-open').click();
 panel.find('input[type=text]').last().val('Prova autorització').trigger('input');
 panel.find('button').filter(function(){return $(this).text()==='Guardar'}).click();
 panel.find('.payer-confirm').click();
 const feedback=panel.find('[role=status]').text();
 check(feedback===(message.startsWith('Mandate')?'No s’ha pogut validar l’autorització per a aquesta operació. Cal revisar-la abans de continuar.':message),'authorization feedback');
 check(writes===1&&!refreshCount&&!panel.find('.payer-confirm').length&&panel.find('.payer-v2').length===1,'rejected authorization never saved');
 panel.remove();
}
// A confirmation already sent for the previous enrollment must not refresh the new one.
const navigating=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let enrollmentCurrent=true, lateRefresh=0, lateCalls=[];
PrismaPayerV2.mount($,navigating,navigating.find('article'),{
 current:()=>enrollmentCurrent,canOpen:()=>true,refresh:()=>lateRefresh++,
 post:x=>{
 if(x.op==='confirm'){const d=$.Deferred();lateCalls.push({x,d});return d.promise();}
 if(x.op==='preview')return $.Deferred().resolve(Object.assign({},base,canonicalPreview(x))).promise();
 return $.Deferred().resolve(base).promise();
 }});
navigating.find('.payer-v2-open').click();
navigating.find('input[type=text]').last().val('Prova canvi matrícula').trigger('input');
navigating.find('button').filter(function(){return $(this).text()==='Guardar'}).click();
navigating.find('.payer-confirm').click();
check(lateCalls.length===1,'confirmation started before navigation');
enrollmentCurrent=false;
lateCalls[0].d.resolve({ok:true,saved:true,queued:false,receipt:ticket});
check(lateRefresh===0,'late confirmation ignored');
navigating.remove();
// A detached or obsolete editor must not initiate a new confirmation.
const obsolete=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let obsoleteCurrent=true, obsoleteWrites=0;
PrismaPayerV2.mount($,obsolete,obsolete.find('article'),{
 current:()=>obsoleteCurrent,canOpen:()=>true,refresh:()=>{},
 post:x=>{
 if(x.op==='confirm'){obsoleteWrites++;return $.Deferred().resolve({ok:true,saved:true,queued:false,receipt:ticket}).promise();}
 if(x.op==='preview')return $.Deferred().resolve(Object.assign({},base,canonicalPreview(x))).promise();
 return $.Deferred().resolve(base).promise();
 }});
obsolete.find('.payer-v2-open').click();
obsolete.find('input[type=text]').last().val('Prova context obsolet').trigger('input');
obsolete.find('button').filter(function(){return $(this).text()==='Guardar'}).click();
const obsoleteConfirm=obsolete.find('.payer-confirm');
check(obsoleteConfirm.length===1,'obsolete fixture prepared');
obsoleteCurrent=false;
obsoleteConfirm.triggerHandler('click');
check(obsoleteWrites===0,'obsolete context must not send confirmation');
obsolete.remove();
// The exact receipt is mandatory, even if a transport says saved=true.
const receiptPanel=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let receiptRefresh=0;
PrismaPayerV2.mount($,receiptPanel,receiptPanel.find('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>receiptRefresh++,
 post:x=>$.Deferred().resolve(x.op==='confirm'?{ok:true,saved:true,queued:false,receipt:'c'.repeat(32)}:
 x.op==='preview'?Object.assign({},base,canonicalPreview(x)):base).promise()
});
receiptPanel.find('.payer-v2-open').click();
receiptPanel.find('input[type=text]').last().val('Resguard').trigger('input');
receiptPanel.find('button').filter(function(){return $(this).text()==='Guardar'}).click();
receiptPanel.find('.payer-confirm').click();
check(!receiptRefresh&&receiptPanel.find('.payer-confirm').text()==='Recuperar la mateixa operació','mismatched receipt rejected');
receiptPanel.remove();
const paidPanel=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
const paid=Object.assign({},base,{pending:0,paid:1000,debt_status:'SETTLED',
 events:{debt:{company:'Centre'},history:[{created_at:'avui',actor:'Secretaria',reason:'motiu',operation:'ASSIGN',pending_cents:900,entity:{company:'Centre'},request_key:ticket}]},
 contact_history:[{PAYER_NAME:'Contacte anterior',PAYER_EMAIL:'a@example.org',STATUS:'REVOKED'}]});
PrismaPayerV2.mount($,paidPanel,paidPanel.find('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>{},post:x=>{check(x.op==='open','paid is read only');return $.Deferred().resolve(paid).promise();}
});
paidPanel.find('.payer-v2-open').click();
check(!paidPanel.find('.payer-v2').length&&paidPanel.text().includes('Sense pendent')&&paidPanel.text().includes('Resguard '+ticket)&&paidPanel.text().includes('Contacte anterior'),'paid history retained');
paidPanel.remove();
// Withdrawal remains usable at zero pending; no parallel editor or write before preview.
const withdrawPanel=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let withdrawRefresh=0, withdrawAttempts=0, withdrawPreview, withdrawConfirm;
const withdrawalProjection=Object.assign({},paid,{payer:'Centre',email:'p@example.org',withdrawal_available:true});
// Replicate the real Consulta host's canOpen and payer:closing contracts.
const wCanOpen=()=>!withdrawPanel.find('.payer-v2,.v3-money').length;
const wClosing=()=>{const e=$.Event('payer:closing');withdrawPanel.find('.payer-v2').trigger(e);return e.isDefaultPrevented();};
PrismaPayerV2.mount($,withdrawPanel,withdrawPanel.find('article'),{
 current:()=>true,canOpen:wCanOpen,refresh:(queued)=>{check(!queued,'no mail');withdrawRefresh++;},
 post:x=>{
  const d=$.Deferred();
  if(x.op==='open') return d.resolve(withdrawalProjection).promise();
  if(x.op==='withdraw_preview'){check(x.reason==='Motiu intern'&&x.version===version,'withdrawal preview scope');
    withdrawPreview=d;return d.promise();}
  check(x.op==='confirm'&&x.ticket===ticket,'same withdrawal ticket');
  withdrawAttempts++;
  withdrawConfirm=d;return d.promise();
 }
});
const wpress=t=>withdrawPanel.find('button').filter(function(){return $(this).text()===t}).click();
const wProposal=()=>Object.assign({},withdrawalProjection,{ticket,reason:'Motiu intern'});
const wStart=()=>{wpress('Retirar l’accés OTP del pagador');withdrawPanel.find('textarea').val('Motiu intern');wpress('Revisar retirada');};
wStart();
check(wClosing()&&!wCanOpen(),'navigation guarded during withdrawal preview');
withdrawPreview.resolve(wProposal());
check(!withdrawAttempts&&!withdrawRefresh&&wClosing()&&!wCanOpen(),'preview only and owns navigation guard');
wpress('Open');check(!withdrawPanel.find('section.payer-v2').length,'no parallel editor');
wpress('Cancel·lar');check(!wClosing()&&wCanOpen(),'cancel releases prepared withdrawal guard');
wStart();withdrawPreview.reject({status:403});
check(!wClosing()&&wCanOpen(),'failed preview releases guard');
wpress('Revisar retirada');withdrawPreview.resolve({...wProposal(),idpag:124});
check(!wClosing()&&wCanOpen()&&!withdrawAttempts&&withdrawPanel.find('[role=status]').text().includes('proposta ha canviat'),'mismatched withdrawal has no confirmable ticket');
wpress('Revisar retirada');withdrawPreview.resolve(wProposal());
wpress('Confirmar retirada de l’accés');
check(withdrawAttempts===1&&wClosing()&&!wCanOpen(),'in-flight withdrawal guarded');
withdrawPanel.find('button').filter(function(){return $(this).text()==='Confirmar retirada de l’accés'}).triggerHandler('click');
check(withdrawAttempts===1,'duplicate withdrawal suppressed');
withdrawConfirm.reject({status:503});
check(withdrawAttempts===1&&!withdrawRefresh&&wClosing()&&!wCanOpen(),'uncertain withdrawal retains guard');
wpress('Recuperar la mateixa retirada');
check(withdrawAttempts===2,'recovery works despite own host guard');
withdrawConfirm.reject({status:409});
check(!withdrawRefresh&&wClosing()&&!wCanOpen(),'later conflict does not unlock uncertain operation');
wpress('Recuperar la mateixa retirada');
withdrawConfirm.resolve({ok:true,saved:true,queued:false,receipt:ticket});
check(withdrawAttempts===3&&withdrawRefresh===1&&!wClosing()&&wCanOpen(),'same receipt recovery unlocks after success');
withdrawPanel.remove();
// Existing enrollment snapshot may differ from today's directory. Reopen
// and offer actual choices, without overwriting fields or enabling sync.
const reopened=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let lookups=0,unexpected=0;
const savedProfile={entity:'3',responsible:'7',company:'Centre desat',name:'Joana',surname:'Pou',email:'j@example.org',nif:'NIF',invoice:true};
PrismaPayerV2.mount($,reopened,reopened.find('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>unexpected++,
 post:x=>{
  if(x.op==='open')return $.Deferred().resolve({...base,profile:savedProfile,fiscal_coverage:'NO_LINK_FOUND'}).promise();
  if(x.op==='entity_detail'){
   check(x.entity==='3','exact saved entity');lookups++;
   return $.Deferred().resolve({ok:true,profile:{...savedProfile,company:'Centre actualitzat',name:'Maria',email:'m@example.org',revision:'rev'},
    contacts:[{name:'Núria',surname:'Serra',email:'n@example.org',primary:false}],additional_contacts_available:true}).promise();
  }
  unexpected++;return $.Deferred().reject({status:422}).promise();
 }
});
reopened.find('.payer-v2-open').click();
check(lookups===1&&!unexpected,'read current directory once on reopen');
check(reopened.find('input[type=email]').val()==='j@example.org','saved contact preserved');
check(reopened.find('label:contains("Raó social") input').val()==='Centre desat','saved fiscal proposal preserved');
check(reopened.find('label:contains("Facturar") input').prop('checked'),'saved fiscal choice preserved');
const lookup=reopened.find('input[type=search]');
lookup.val('Ent').trigger('input');
reopened.find('button').filter(function(){return $(this).text()==='Guardar';}).click();
check(!unexpected&&reopened.find('[role=status]').text().includes('esborra la cerca'),'pending search blocks old proposal');
lookup.val('').trigger('input');
check(reopened.find('select[aria-label="Entitat"]').val()==='3'&&reopened.find('label:contains("Facturar") input').prop('checked'),'clear restores selection without resetting fiscal scope');
const reopenedPeople=reopened.find('select[aria-label="Responsable"]');
check(reopenedPeople.find('option').length===4&&reopenedPeople.val()==='current','available current, primary, secondary, new');
reopenedPeople.val('1').change();
check(reopened.find('input[type=email]').val()==='n@example.org','select additional owner');
check(reopened.find('label:contains("Actualitzar també") input').prop('disabled'),'secondary contact never implies directory write');
reopened.remove();
// The selected-enrollment fiscal list remains visible during a refused open,
 // read errors and mismatched pages. No document controls are mutations.
const fiscalPanel=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let fiscalRequests=[], fiscalCurrent=true, fiscalCanOpen=true;
const doc=(reference,rectificative=false)=>({reference,rectificative,rectified_original:false,historical:false});
const page0={state:'VISIBLE_RELATIONS',source:'UC007',offset:0,has_more:true,next_offset:20,invoice_entry:true,items:Array.from({length:20},(_,i)=>doc('F-'+i))};
const page20={state:'VISIBLE_RELATIONS',source:'UC007',offset:20,has_more:false,next_offset:21,items:[doc('R-20',true)]};
PrismaPayerV2.mount($,fiscalPanel,fiscalPanel.find('article'),{
 current:()=>fiscalCurrent,canOpen:()=>fiscalCanOpen,refresh:()=>{throw Error('fiscal read refresh')},
 post:x=>{
  if(x.op==='open')return $.Deferred().resolve({...base,fiscal_documents:page0}).promise();
  check(x.op==='fiscal_page'&&x.version===version,'fiscal read-only exact version');
  const d=$.Deferred();fiscalRequests.push({x,d});return d.promise();
 }
});
const fiscalPress=t=>fiscalPanel.find('button').filter(function(){return $(this).text()===t}).click();
const fiscalText=()=>fiscalPanel.find('.payer-v2-fiscal').text();
const fiscalLink=()=>fiscalPanel.find('.payer-v2-fiscal a').attr('href');
const fiscalReply=p=>({ok:true,enrollment_id:8,version,fiscal_documents:p});
fiscalCanOpen=false;
fiscalPress('Open');
check(fiscalText().includes('F-19')&&fiscalLink()==='/alumnes/factura/#/enrollment/8','document history and route retained while busy');
fiscalCanOpen=true;
fiscalPress('Més factures');fiscalPress('Més factures');
check(fiscalRequests.length===1&&fiscalRequests[0].x.offset===20,'duplicate fiscal page suppressed');
fiscalRequests[0].d.resolve({...fiscalReply(page20),enrollment_id:9});
check(fiscalText().includes('F-19')&&!fiscalText().includes('R-20')&&fiscalText().includes('acreditar la pàgina'),'mismatched fiscal page retains verified view');
fiscalPress('Més factures');fiscalRequests[1].d.reject({status:503});
check(fiscalText().includes('F-19')&&fiscalText().includes('no disponible'),'fiscal failure retains page');
fiscalPress('Més factures');fiscalRequests[2].d.resolve(fiscalReply(page20));
check(fiscalText().includes('Rectificativa')&&fiscalText().includes('R-20')&&!fiscalText().includes('F-19')&&fiscalLink()==='/alumnes/factura/#/enrollment/8','next page and canonical invoice route');
fiscalPress('Anteriors');check(fiscalRequests[3].x.offset===0,'previous fiscal offset');
fiscalCurrent=false;fiscalRequests[3].d.resolve(fiscalReply(page0));
check(fiscalText().includes('R-20')&&!fiscalText().includes('F-19'),'late fiscal response ignored');
fiscalPanel.remove();
// Save errors belong next to the contextual action controls, not above the
// long payer form where the operator may no longer be able to see them.
const errorPanel=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let errorCalls=0;
PrismaPayerV2.mount($,errorPanel,errorPanel.find('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>{throw Error('rejected preview refreshed');},
 post:x=>{
  if(x.op==='preview'){errorCalls++;return $.Deferred().reject({status:422,responseJSON:{message:'Completa les dades obligatòries.'}}).promise();}
  return $.Deferred().resolve(base).promise();
 }
});
const errorPress=t=>errorPanel.find('button').filter(function(){return $(this).text()===t}).click();
errorPress('Open');
errorPress('Guardar');
const actionStatus=errorPanel.find('.payer-v2-action-status');
check(actionStatus.length===1&&actionStatus.next().hasClass('payer-v2-footer'),'action feedback adjacent to contextual footer');
check(actionStatus.text()==='Indica el motiu del canvi.'&&!errorCalls,'local validation next to Guardar; no preview');
errorPanel.find('input[type=text]').last().val('Prova').trigger('input');
check(actionStatus.text()==='','obsolete validation feedback cleared on edit');
errorPress('Guardar');
check(actionStatus.text()==='Completa les dades obligatòries.'&&errorCalls===1&&!errorPanel.find('.payer-confirm').length,'server validation next to Guardar');
errorPanel.remove();
// A server failure in the initial open must be visible and retryable; no
// context, editor or operation is fabricated until the owner responds.
const failedOpen=$('<main><article><button class="payer-v2-open">Open</button><span class="payer-v2-summary"></span></article></main>').appendTo('body');
let opening=0;
PrismaPayerV2.mount($,failedOpen,failedOpen.find('article'),{
 current:()=>true,canOpen:()=>true,refresh:()=>{throw Error('read caused refresh');},
 post:x=>{
  check(x.op==='open','failed open must never trigger writes');
  opening++;
  if(opening===1) return $.Deferred().reject({status:503,
      getResponseHeader:k=>k==='X-Intra-Payer-Stage'?'CONTACT_RESPONSE':null,
      responseJSON:{message:'Consulta d’alumne temporalment no disponible. Referència: a1234567890bcdef'}}).promise();
  return $.Deferred().resolve({...base,fiscal_documents:{state:'UNAVAILABLE',items:[],invoice_entry:false}}).promise();
 }
});
check(failedOpen.find('.payer-v2-summary').text().includes('El servei del pagador de SIF no ha pogut completar la consulta.')&&
    failedOpen.find('.payer-v2-summary').text().includes('a1234567890bcdef')&&!failedOpen.find('.payer-v2').length,
    'fixed diagnostic visible without fabricating a payer');
check(!failedOpen.find('.payer-v2-open').prop('disabled'),'retry remains enabled');
failedOpen.find('.payer-v2-open').click();
check(opening===2&&failedOpen.find('.payer-v2').length===1,'successful retry opens verified context');
check(failedOpen.find('.payer-v2-fiscal').text().includes('Consulta documental SIF no disponible o no autoritzada.'),
    'optional fiscal outage explicit; no fabricated empty documents');
failedOpen.remove();
document.title='PASS payer V2 DOM';
} catch(e){document.title='FAIL '+e.message}
</script>`);
