// node intranet/tests/refund-inbox-v5.cjs > /tmp/inbox-test.html
// Open the generated offline fixture and inspect the PASS title.
const fs=require('node:fs');
const read=p=>fs.readFileSync(__dirname+'/../'+p,'utf8');
const item={enrollment_ids:[1234],manage:true,decide:true,version:1,case_id:'11111111-1111-4111-8111-111111111111',reference:'DEV-001',student:'Alumna <b>TEST</b>',dni:'12345678Z',course:'Curs',course_code:'2026CUR-10112',
 origin:'Baixa',kept_at_origin_cents:2500,age_days:3,requested_cents:10000,authorized_cents:10000,confirmed_cents:0,reserved_cents:10000,state:'AUTHORIZED',
 invoices:[{type:'Original',number:'F-1',cents:10000}],history:[{actor:'Gestió',event:'Alta',date:'2026-12-11'}],
 charges:[{method:'Redsys',owner:'Titular',reference:'TPV-1',cents:10000}]};
const cases=[item,{...item,case_id:'2',reference:'DEV-002',state:'PARTIAL',projection_status:'ACKNOWLEDGED',history:[{action:'PARTIAL',version:2,date:'2026-12-10',actor:'Operador',event:'Parcial',projection_status:'ACKNOWLEDGED'}],confirmed_cents:3500,reserved_cents:6500,dni:'2',course_code:'X'},
 {...item,case_id:'3',reference:'DEV-003',retention_preview_only:process.env.FAC044_FULL_FIXTURE!=='1',state:'DECISION_REQUIRED',decision_lots:[{enrollment:1234,short:'a',cents:6000},{enrollment:1234,short:'b',cents:4000}],authorized_cents:0,dni:'3',course_code:'Y'},
 {...item,case_id:'4',reference:'DEV-004',state:'REVIEW',authorized_cents:4000,reserved_cents:5500,dni:'4',course_code:'Z'},
 {...item,case_id:'5',reference:'DEV-005',dni:'5',course_code:'REG'},
 {...item,case_id:'6',reference:'DEV-006',dni:'6',course_code:'INC',origin:'Pagament duplicat'}];
const closureMode=process.env.FAC044_CLOSURE_FIXTURE==='1';
if (closureMode) cases.splice(0,cases.length,...[undefined,'PENDING','REVIEW','ACKNOWLEDGED'].map((projection_status,i)=>({
    ...item,case_id:'C'+i,reference:'CLOSURE-'+i,projection_status,state:'COMPLETED',authorized_cents:10000,
    confirmed_cents:10000,reserved_cents:0,history:[{action:'COMPLETED',version:2,date:'2026-12-10',actor:'Operador',event:'Retorn registrat',projection_status}]
})));
const retentionMode=process.env.FAC044_RETENTION_FIXTURE==='1';
if (retentionMode) {
 const base={...item,case_id:'RET-0',reference:'RETENTION-0',state:'DECISION_REQUIRED',version:7,
    confirmed_cents:3500,authorized_cents:3500,reserved_cents:6500,projection_status:'ACKNOWLEDGED',
    resolution:'DECISION_PENDING',kept_at_origin_cents:0,retention_preview_only:false,
    decision_lots:[{enrollment:1234,short:'a',cents:4000},{enrollment:1234,short:'b',cents:2500}]};
 cases.splice(0,cases.length,base,
    {...base,case_id:'RET-1',reference:'RETENTION-1',retention_preview_only:true},
    {...base,case_id:'RET-2',reference:'RETENTION-2',projection_status:'REVIEW'},
    {...base,case_id:'RET-3',reference:'RETENTION-3',decide:false},
    {...base,case_id:'RET-4',reference:'RETENTION-4',state:'COMPLETED',reserved_cents:0,
        resolution:'RETAINED',retained_decision_cents:6500,history:[{action:'retain',actor:'Gestió',event:'Conservat a origen: 65 EUR',date:'2026-12-20'}]});
}
const transferMode=process.env.FAC044_TRANSFER_FIXTURE==='1';
if (transferMode) {
 const base={...item,case_id:'11111111-1111-4111-8111-111111111111',reference:'TRANSFER-0',
    origin:'Anul·lació de curs',version:3,state:'REVIEW',confirmed_cents:3500,authorized_cents:3500,
    reserved_cents:0,projection_status:'ACKNOWLEDGED',resolution:'TRANSFER_PROJECTION_PENDING',
    transferred_cents:6500,transfer_projection_status:'PENDING',destination_enrollment_id:1235,
    history:[{action:'transfer_pending',version:3,date:'2026-12-20',actor:'Gestió',event:'Traspàs registrat',transfer_projection_status:'PENDING'}]};
 const variant=(n,status,patch={})=>({...base,...patch,reference:'TRANSFER-'+n,
    case_id:'11111111-1111-4111-8111-11111111111'+(n+1),transfer_projection_status:status,
    history:[{...base.history[0],transfer_projection_status:status}]});
 cases.splice(0,cases.length,base,variant(1,'PENDING',{manage:false}),variant(2,'REVIEW'),
    variant(3,'ACKNOWLEDGED'),variant(4,'ACKNOWLEDGED',{resolution:'TRANSFERRED',state:'COMPLETED',version:4}));
}
const page=read('app/pages/gestio-devolucions.php');
const start=page.indexOf('<div id="refund-workspace">'), end=page.indexOf('</div>\n<?php',page.indexOf('id="cases"',start));
if(start<0||end<0)throw Error('Missing current FAC044 workspace');
let html='<!doctype html><html><head><style>'+read('public/css/gestio-devolucions.css')+'</style></head><body>'+
    page.slice(start,end+6).replace('<?= $payload ?>',JSON.stringify(cases).replaceAll('<','\\u003c'))+'</body></html>';
html=html.replace(/data-invoices="[^"]*"/,'data-invoices="1"').replace(/data-csrf="[^"]*"/,'data-csrf="'+'a'.repeat(64)+'"');
html=html.replace(/data-intake="[^"]*"/,'data-intake="1"');
html=html.replace(/data-register="[^"]*"/,'data-register="1"');
html=html.replace(/data-direct="[^"]*"/,'data-direct="'+(process.env.FAC044_RECOVERY_FIXTURE==='1'||process.env.FAC044_DIRECT_CREATE_FIXTURE==='1'?'1':'0')+'"');
html=html.replace(/data-recovery="[^"]*"/,'data-recovery="'+(process.env.FAC044_RECOVERY_FIXTURE==='1'?'1':'0')+'"');
html=html.replace(/data-transfer-recovery="[^"]*"/,'data-transfer-recovery="'+(transferMode?'1':'0')+'"');
html=html.replace(/data-reconcile="[^"]*"/,'data-reconcile="'+(process.env.FAC044_DIRECT_CREATE_FIXTURE==='1'?'0':'1')+'"');
html=html.replace(/<\?[\s\S]*?\?>/g,'');
const test=async()=>{
 const el=id=>document.getElementById(id);
 function check(ok){if(!ok)throw Error('FAC-044 assertion failed');}
 const intake=document.querySelector('input[aria-label="Prova signada preparada"]');
 const importButton=intake.closest('details').querySelector('button');
 const staged=name=>{Object.defineProperty(intake,'files',{value:[new File(['PRIVATE'],name)],configurable:true});intake.onchange();};
 staged('bad.json');check(importButton.disabled);
 const evidence='e'.repeat(64);
 staged(evidence+'.json');check(!importButton.disabled);
 let received;
 window.fetch=async (url,options)=>{received=options;return {status:503};};
 await importButton.onclick();
 check(!importButton.disabled && received.body===JSON.stringify({action:'import_staged',evidence_id:evidence}));
 check(received.headers['X-CSRF-Token']==='a'.repeat(64));
 window.fetch=async()=>({status:204});
 await importButton.onclick();
 check(importButton.disabled && intake.closest('details').textContent.includes('verificada i importada'));
 check(!el('inbox').hidden && el('rows').children.length===6 && !el('rows').querySelector('.link b'));
 check(el('rows').textContent.includes('Edició: 12/2026') && el('rows').textContent.includes('Edició: No disponible'));
 el('q').value='12/2026';el('q').oninput();check(el('rows').children.length===1 && el('rows').textContent.includes('DEV-001'));
 el('q').value='';el('q').oninput();
 check(el('cards').children[0].textContent.includes('405,00') && el('cards').children[1].textContent.includes('115,00'));
 check(Array.from(el('originFilter').options).some(option=>option.value==='Pagament duplicat'));
 el('originFilter').value='Pagament duplicat';el('originFilter').onchange();
 check(el('rows').children.length===1 && el('rows').textContent.includes('DEV-006'));
 el('q').value='DEV-001';el('q').oninput();check(!el('rows').querySelector('.link'));
 el('q').value='';el('originFilter').value='';el('originFilter').onchange();
 check(el('rows').children.length===6);
 el('q').value='cur101 DEV-001';el('q').oninput();check(el('rows').children.length===1);
 for(const term of ['12.345.678-Z','cur101']){
   el('q').value=term;el('q').oninput();check(el('rows').children.length===1);
 }
 el('rows').querySelector('button').click();
 check(el('inside').textContent.includes('Conservat a origen') && el('inside').textContent.includes('25,00'));
 el('partial').click(); el('value').value='35,00'; el('value').oninput();
 check(el('balance').textContent.includes('65,00'));
 el('bank').click();check(el('method').textContent.includes('IBAN'));
 el('tabs').children[1].click();check(el('inside').innerText.includes('F-1'));check(el('inside').querySelector('a').getAttribute('href')==='/alumnes/factura/#/enrollment/1234');
 el('tabs').children[2].click();check(el('inside').innerText.includes('Alta'));
 el('tabs').children[0].click();check(el('value').value==='35,00' && el('reviewReturn').disabled);
 let sent;
 el('returnDay').value='2026-12-10';
 el('returnRef').value='R-12';
 const drop=f=>el('drop').ondrop({preventDefault(){},dataTransfer:{files:[f]}});
 drop(new File(['x'],'bad.txt',{type:'text/plain'}));
 check(el('reviewReturn').disabled);
 drop(new File(['proof'],'proof.pdf',{type:'application/pdf'}));
 check(!el('reviewReturn').disabled);
 let finishReview;
 window.fetch=(url,options)=>{sent=options;return new Promise(resolve=>finishReview=resolve);};
 const reviewing=el('reviewReturn').onclick();
 check(el('close').disabled && el('tabs').children[1].disabled && document.querySelector('[data-command=incident]').disabled);
 const cancel=new Event('cancel',{cancelable:true});el('modal').dispatchEvent(cancel);check(cancel.defaultPrevented);
 el('close').onclick();check(el('modal').open);
 finishReview({ok:true,json:async()=>({approval:'a'.repeat(64),issued:123,remaining:6500,beneficiary:'Prova'})});
 await reviewing;
 check(!el('close').disabled);
 window.fetch=async (url,options)=>{sent=options;return {ok:true,json:async()=>({approval:'a'.repeat(64),issued:123,remaining:6500,beneficiary:'Prova'})};};
 check(sent.body.get('action')==='review_receipt' && sent.body.get('method')==='TRANSFERENCIA' && sent.body.get('cents')==='3500');
 check(el('returnReview').textContent.includes('65,00') && el('returnForm').hidden);
 el('modifyReturn').click();check(!el('returnForm').hidden&&el('attached').textContent==='proof.pdf');
 el('redsys').click();
 el('returnRef').value='R-13';el('returnRef').dispatchEvent(new Event('input',{bubbles:true}));
 await el('reviewReturn').onclick();
 check(sent.body.get('action')==='review_receipt' && sent.body.get('method')==='REDSYS');
 window.fetch=async (url,options)=>{sent=options;return {ok:false};};
 await el('reviewReturn').onclick();
 check(sent.body.get('action')==='link_receipt' && sent.body.get('issued')==='123' && el('reviewReturn').disabled);
 el('modal').close();
 await new Promise(resolve=>setTimeout(resolve,80));
 el('rows').querySelector('button').click();
 check(!el('proof') && !document.querySelector('[data-command]') && el('inside').textContent.includes('Resultat pendent de verificar'));
 el('modal').close();
 await new Promise(resolve=>setTimeout(resolve,80));
 el('q').value='DEV-005';el('q').oninput();el('rows').querySelector('button').click();
 el('receiptMode').value='register';el('receiptMode').onchange();
 check(!el('registrationFields').hidden);
 el('returnDay').value='2026-12-10';el('returnRef').value='R-12';
 drop(new File(['proof'],'proof.pdf',{type:'application/pdf'}));
 check(!el('evidenceId') && !el('registrationReason'));
 window.fetch=async (url,options)=>{sent=options;return {ok:true,json:async()=>({link_required:true})};};
 await el('reviewReturn').onclick();
 check(el('receiptMode').value==='link' && !el('reviewReturn').disabled && el('proofStatus').textContent.includes('pendent de vincular'));
 check(sent.body.get('action')==='preview_registration');
 el('receiptMode').value='register';el('receiptMode').onchange();
 window.fetch=async()=>({ok:true,json:async()=>({preview_only:true,remaining:0,beneficiary:'Prova'})});
 await el('reviewReturn').onclick();
 check(el('reviewReturn').disabled && !el('receiptMode').disabled && el('proofStatus').textContent.includes('no s’ha registrat'));
 el('returnRef').dispatchEvent(new Event('input',{bubbles:true}));
 check(!el('reviewReturn').disabled);
 window.fetch=async (url,options)=>{sent=options;return {ok:true,json:async()=>({approval:'a'.repeat(64),
     registration:'b'.repeat(64),preview_hash:'c'.repeat(64),issued:123,remaining:0,beneficiary:'Prova'})};};
 await el('reviewReturn').onclick();
 check(sent.body.get('action')==='preview_registration' && !sent.body.has('evidence_id') && !sent.body.has('reason') && sent.body.has('proof'));
 check(el('reviewReturn').textContent.includes('Confirmar el registre'));
 el('receiptMode').value='link';el('receiptMode').onchange();
 check(el('registrationFields').hidden);
 await el('reviewReturn').onclick();check(sent.body.get('action')==='review_receipt' && !sent.body.has('registration'));
 el('receiptMode').value='register';el('receiptMode').onchange();
 el('returnRef').dispatchEvent(new Event('input',{bubbles:true}));
 await el('reviewReturn').onclick();check(sent.body.get('action')==='preview_registration');
 window.fetch=async (url,options)=>{sent=options;return {ok:false};};
 await el('reviewReturn').onclick();
 check(sent.body.get('action')==='confirm_registration' && sent.body.get('registration')==='b'.repeat(64)
   && sent.body.get('preview_hash')==='c'.repeat(64) && el('reviewReturn').disabled);
 check(el('proofStatus').textContent.includes('sense repetir-lo'));
 el('modal').close();
 await new Promise(resolve=>setTimeout(resolve,80));
 el('q').value='DEV-006';el('q').oninput();el('rows').querySelector('button').click();
 sent=null;
 window.fetch=async (url,options)=>{sent=options;return {status:409};};
 document.querySelector('[data-command=incident]').click();
 el('submitCase').click();check(!sent);
 el('issueKind').selectedIndex=1;el('reason').value='Rebutjat';
 await el('submitCase').onclick();
 check(sent.method==='POST' && sent.headers['X-CSRF-Token']==='a'.repeat(64));
 const command=JSON.parse(sent.body);
 check(command.version===1 && command.action==='incident' && !command.actor && !command.amount);
 check(el('feedback').textContent.includes('Actualitza'));
 el('modal').close();el('menu').querySelector('[data-page="1"]').click();
 check(el('rows').textContent.includes('65,00'));
 await new Promise(resolve=>setTimeout(resolve,80));
 el('rows').querySelector('button').click();
 el('tabs').children[2].click();
 const download=document.querySelector('[data-proof]');
 await download.onclick();
 check(download.textContent.includes('no disponible') && !download.disabled);
 const request=JSON.parse(sent.body);
 check(request.action==='download_receipt' && request.case_id==='2' && request.version===2);
 let saved;
 const original=HTMLAnchorElement.prototype.click;
 HTMLAnchorElement.prototype.click=function(){saved=this.download;};
 window.fetch=async()=>({ok:true,blob:async()=>new Blob(['%PDF-1.4'],{type:'application/pdf'})});
 await download.onclick();
 HTMLAnchorElement.prototype.click=original;
 check(!el('receiptPreview').hidden&&el('receiptPreview').querySelector('iframe'));
 check(el('receiptPreview').querySelector('a').download==='justificant-2-2.pdf');
 window.fetch=async (url,options)=>{sent=options;return {status:409};};
 el('modal').close();
 await new Promise(resolve=>setTimeout(resolve,80));
 el('menu').querySelector('[data-page="2"]').click();
 el('rows').querySelector('button').click();
 document.querySelector('[data-command=authorize_partial]').click();
 check(el('submitCase').disabled && !el('agreement'));
 el('allocation0').value='61';el('allocation0').oninput();check(el('submitCase').disabled);
 el('allocation0').value='35';el('allocation0').oninput();
 check(el('splitInfo').textContent.includes('65,00') && el('splitInfo').textContent.includes('continua reservat'));
 el('backCase').click();
 const retainAction=document.querySelector('[data-command=retain]');
 if(retainAction){retainAction.click();check(el('agreement'));el('backCase').click();}
 else check(el('workflow').textContent.includes('continuen reservats'));
 document.querySelector('[data-command=authorize]').click();
 check(el('submitCase') && el('reason'));
 el('backCase').click();
 document.querySelector('[data-command=authorize_partial]').click();
 el('allocation0').value='35';el('allocation0').oninput();
 sent=null;el('submitCase').click();check(!sent);
 el('reason').value='Retorn acordat';await el('submitCase').onclick();
 check(JSON.parse(sent.body).action==='authorize_partial'
   && JSON.parse(sent.body).selected.join(',')==='3500,0'
   && JSON.parse(sent.body).reason==='Retorn acordat');
 el('modal').close();
 await new Promise(resolve=>setTimeout(resolve,80));
 location.hash='#cas/aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
 await new Promise(resolve=>setTimeout(resolve,80));
 check(!el('modal').open && el('status').textContent.includes('no disponible'));
 location.hash='#cas/11111111-1111-4111-8111-111111111111';
 await new Promise(resolve=>setTimeout(resolve,80));
 check(el('modal').open && el('title').textContent.includes('DEV-001'));
 document.title='PASS FAC-044';console.error(document.title);
};
const directReviewMode=process.env.FAC044_DIRECT_REVIEW_FIXTURE==='1';
const directCreateMode=process.env.FAC044_DIRECT_CREATE_FIXTURE==='1';
const closureTest=async()=>{
 const el=id=>document.getElementById(id);
 function check(ok){if(!ok)throw Error('FAC044 closure assertion failed');}
 const intake=document.querySelector('input[aria-label="Identificador de la petició acreditada"]');
 check(Boolean(intake)===(el('inbox').dataset.direct==='1'));
 if(intake){
   const submit=intake.closest('details').querySelector('button');
   intake.value='invalid';intake.oninput();check(submit.disabled);
   intake.value='11111111-1111-4111-8111-111111111111';intake.oninput();check(!submit.disabled);
   let sent;const commands=[];
   window.fetch=async(url,options)=>{
     sent=options;commands.push(JSON.parse(options.body));
     if(commands.at(-1).action==='list_direct_requests') return {status:200,json:async()=>({requests:[
       {request_id:'11111111-1111-4111-8111-111111111111',status:'READY_FOR_REVIEW',preview:{
         kind:'EXCESS',cents:3500,student:'<b>Alumna</b>',course:'Curs',payment:'22222222-2222-4222-8222-222222222222'}}
     ]})};
     return DIRECT_REVIEW_MODE
       ? {status:200,json:async()=>({status:'REVIEW_EXISTING',case_id:'11111111-1111-4111-8111-111111111111'})}
       : commands.at(-1).action==='preview_direct_request'
         ? {status:200,json:async()=>({status:'READY_FOR_REVIEW',preview:{kind:'EXCESS',cents:3500,
             student:'<b>Alumna</b>',course:'Curs',payment:'22222222-2222-4222-8222-222222222222'},review_token:'c'.repeat(64)})}
         : DIRECT_CREATE_MODE
           ? {status:200,json:async()=>({status:'INCORPORATED',case_id:'11111111-1111-4111-8111-111111111111'})}
           : {status:409};
   };
   // Discovery returns only independently verified request selectors.
   // Selecting a result goes through the normal live preview (never create).
   const queue=intake.closest('details').querySelector('[data-intake-list]');
   await queue.onclick();
   check(sent.body===JSON.stringify({action:'list_direct_requests',after:''}));
   const items=intake.closest('details').querySelector('[data-intake-requests]');
   check(items.children.length===1&&items.textContent.includes('<b>Alumna</b>')&&!items.querySelector('b'));
   check(intake.closest('details').querySelector('[data-intake-more]').hidden);
   commands.length=0;
   items.querySelector('button').click();
   await new Promise(resolve=>setTimeout(resolve,0));
   check(sent.body===JSON.stringify({action:'preview_direct_request',request_id:intake.value}));
   check(sent.headers['X-CSRF-Token']==='a'.repeat(64));
   if(DIRECT_REVIEW_MODE){
     check(submit.disabled&&intake.disabled&&commands.length===1);
     const link=intake.closest('details').querySelector('a');
     check(link&&link.getAttribute('href')==='/gestio/devolucions/#cas/11111111-1111-4111-8111-111111111111');
     check(intake.closest('details').textContent.includes('ja té expedient'));
   }else{
     check(!submit.disabled&&!intake.disabled&&submit.textContent==='Incorporar a devolucions');
     check(intake.closest('details').textContent.includes('<b>Alumna</b>')&&!intake.closest('details').querySelector('b'));
     check(intake.closest('details').textContent.includes('35,00'));
     // Editing the ID after review invalidates it, including returning to
     // the original ID. No implicit create on a different request.
     intake.value='33333333-3333-4333-8333-333333333333';intake.oninput();
     check(submit.textContent==='Revisar petició');
     await submit.onclick();
     check(commands.at(-1).action==='preview_direct_request');
     await submit.onclick();
     check(commands.at(-1).action==='create_direct_request'&&commands.length===3);
     check(sent.body===JSON.stringify({action:'create_direct_request',request_id:intake.value,review_token:'c'.repeat(64)}));
     check(submit.disabled&&intake.disabled);
     if(DIRECT_CREATE_MODE){
       check(el('inbox').dataset.reconcile==='0');
       check(intake.closest('details').textContent.includes('Petició incorporada'));
       check(intake.closest('details').querySelector('a').getAttribute('href')==='/gestio/devolucions/#cas/11111111-1111-4111-8111-111111111111');
     }else check(intake.closest('details').textContent.includes('ja existeix un expedient'));
   }
 }
 check(el('rows').children.length===3);
 check(el('cards').children[0].textContent.includes('0,00'));
 for (const i of [0,1,2]) {
   el('q').value='CLOSURE-'+i;el('q').oninput();
   check(el('rows').children.length===1 && el('rows').textContent.includes('Retorn registrat'));
   el('rows').querySelector('button').click();
   check(el('inside').textContent.includes('No hi ha cap import pendent de retornar'));
   check(!el('value')&&!el('reviewReturn')&&!document.querySelector('[data-command]'));
   check(el('inside').textContent.includes(i===1?'Projecció WEB pendent de confirmació':'Projecció WEB pendent de revisió'));
   el('tabs').children[2].click();check(Boolean(document.querySelector('[data-proof]'))===(el('inbox').dataset.reconcile==='1'));
   const recovery=document.querySelector('[data-recover]');
   check(Boolean(recovery)===(i!==0 && document.getElementById('inbox').dataset.recovery==='1'));
   if (recovery && i===1) {
     let sent;
     window.fetch=async (url,options)=>{sent=options;return {status:503};};
     await recovery.onclick();
     check(sent.body===JSON.stringify({action:'recover_projection',case_id:'C1',version:2}));
     check(sent.headers['X-CSRF-Token']==='a'.repeat(64));
     check(recovery.disabled && recovery.textContent.includes('no confirmada'));
     check(!el('value')&&!el('reviewReturn'));
   }
   el('modal').close();await new Promise(resolve=>setTimeout(resolve,80));
 }
 el('q').value='';el('q').oninput();
 el('menu').querySelector('[data-page="4"]').click();
 check(el('rows').children.length===1 && el('rows').textContent.includes('CLOSURE-3'));
 el('rows').querySelector('button').click();
 check(el('inside').textContent.includes('completat i conciliat')&&!el('value')&&!el('reviewReturn'));
 el('tabs').children[2].click();check(!document.querySelector('[data-recover]'));

 document.title='PASS FAC044 closure';
};
const gapMode=process.env.FAC044_GAP_FIXTURE==='1';
const gapTest=async()=>{
 const el=id=>document.getElementById(id);
 function check(ok){if(!ok)throw Error('FAC044 gap assertion failed');}
 el('q').value='DEV-001';el('q').oninput();el('rows').querySelector('button').click();
 // A receipt can be reviewed if the owner is OFF, but must not receive a
 // confirmation ticket or make a claim about a new return.
 el('returnDay').value='2026-12-10';el('returnRef').value='R-12';
 el('drop').ondrop({preventDefault(){},dataTransfer:{files:[new File(['proof'],'proof.pdf',{type:'application/pdf'})]}});
 window.fetch=async()=>({ok:true,json:async()=>({preview_only:true,remaining:0,beneficiary:'Prova'})});
 await el('reviewReturn').onclick();
 check(el('reviewReturn').disabled&&el('proofStatus').textContent.includes('vinculació està pendent'));
 el('tabs').children[2].click();
 const gap=el('recoverGap');
 check(Boolean(gap)===(el('inbox').dataset.recovery==='1'));
 if(!gap){document.title='PASS FAC044 gap OFF';return;}
 let sent,done;
 window.fetch=(url,options)=>{sent=options;return new Promise(resolve=>done=resolve);};
 const pending=gap.onclick();
 check(gap.disabled&&el('close').disabled&&el('tabs').children[0].disabled);
 const payload=JSON.parse(sent.body);
 check(payload.action==='recover_unlinked_registration'&&payload.case_id==='11111111-1111-4111-8111-111111111111'&&payload.version===1);
 check(Object.keys(payload).length===3&&sent.headers['X-CSRF-Token']==='a'.repeat(64));
 done({status:200,json:async()=>({status:'NO_UNLINKED_REGISTRATION'})});
 await pending;
 check(gap.disabled&&!el('close').disabled&&el('gapStatus').textContent.includes('No consta cap registre UC028'));
 el('modal').close();await new Promise(resolve=>setTimeout(resolve,80));
 el('rows').querySelector('button').click();el('tabs').children[2].click();
 check(!el('recoverGap')&&(!el('reviewReturn')||el('reviewReturn').disabled));
 el('modal').close();await new Promise(resolve=>setTimeout(resolve,80));
 el('q').value='DEV-005';el('q').oninput();el('rows').querySelector('button').click();
 el('tabs').children[2].click();
 window.fetch=async()=>({status:503});
 await el('recoverGap').onclick();
 check(el('recoverGap').disabled&&el('gapStatus').textContent.includes('No repeteixis el retorn'));
 el('modal').close();await new Promise(resolve=>setTimeout(resolve,80));
 el('q').value='DEV-003';el('q').oninput();el('rows').querySelector('button').click();
 el('tabs').children[2].click();check(!el('recoverGap'));
 document.title='PASS FAC044 gap recovery';
};
const retentionTest=async()=>{
 const el=id=>document.getElementById(id);
 function check(ok){if(!ok)throw Error('FAC044 retention DOM assertion failed');}
 const open=n=>{el('q').value='RETENTION-'+n;el('q').oninput();check(el('rows').children.length===1);el('rows').querySelector('button').click();};
 const close=async()=>{el('modal').close();await new Promise(r=>setTimeout(r,80));};
 const retain=()=>el('workflow').querySelector('[data-command=retain]');
 open(0);
 check(el('inside').textContent.includes('65,00')&&retain()?.textContent==='Conservar els diners');
 retain().click();check(el('agreement')&&el('submitCase'));
 let sent=[],done;
 window.fetch=(url,options)=>{sent.push({url,options});return new Promise(resolve=>done=resolve);};
 await el('submitCase').onclick();check(sent.length===0);
 el('agreement').value='RET-1';await el('submitCase').onclick();check(sent.length===0);
 el('reason').value='Acord acreditat';
 const pending=el('submitCase').onclick();
 check(el('submitCase').disabled&&el('close').disabled&&el('tabs').children[2].disabled);
 await el('submitCase').onclick();check(sent.length===1);
 const cmd=JSON.parse(sent[0].options.body);
 check(cmd.action==='retain_protected'&&cmd.case_id==='RET-0'&&cmd.version===7
    &&cmd.selected.length===0&&Object.keys(cmd).length===5&&cmd.reason.includes('RET-1')
    &&sent[0].options.headers['X-CSRF-Token']==='a'.repeat(64));
 done({status:409});await pending;
 check(el('submitCase').disabled&&!el('close').disabled&&el('feedback').textContent.includes('Actualitza'));
 await close();open(0);check(!retain());await close();
 open(1);check(!retain()&&!el('submitCase')&&el('workflow').textContent.includes('continuen reservats'));await close();
 for(const n of [2,3]){open(n);check(!retain());await close();}
 el('menu').querySelector('[data-page="4"]').click();open(4);check(!retain()&&el('inside').textContent.includes('Conservat per acord')&&el('inside').textContent.includes('65,00'));
 check(sent.length===1);
 document.title='PASS FAC044 protected retention';
};
const transferTest=async()=>{
 const el=id=>document.getElementById(id);
 function check(ok){if(!ok)throw Error('FAC044 transfer DOM assertion failed');}
 const open=n=>{el('q').value='TRANSFER-'+n;el('q').oninput();check(el('rows').children.length===1);el('rows').querySelector('button').click();};
 const close=async()=>{el('modal').close();await new Promise(r=>setTimeout(r,80));};
 let sent;
 window.fetch=async (url,options)=>{sent=options;return {status:503};};
 open(0);
 check(el('inside').textContent.includes('Traspàs registrat sense nou retorn')&&!el('value')&&!el('reviewReturn'));
 check(!document.querySelector('[data-command="confirm_transfer"]'));
 el('tabs').children[2].click();
 const recover=document.querySelector('[data-transfer="1"]');check(recover&&!recover.disabled);
 await recover.onclick();
 check(sent.body===JSON.stringify({action:'recover_transfer_projection',case_id:'11111111-1111-4111-8111-111111111111',version:3}));
 check(sent.headers['X-CSRF-Token']==='a'.repeat(64)&&recover.disabled&&recover.textContent.includes('aquest traspàs'));
 await close();
 for(const n of [1,2]){open(n);el('tabs').children[2].click();check(!document.querySelector('[data-transfer="1"]'));await close();}
 open(3);check(document.querySelector('[data-command="confirm_transfer"]'));
 el('tabs').children[2].click();check(!document.querySelector('[data-transfer="1"]'));await close();
 el('menu').querySelector('[data-page="4"]').click();open(4);
 check(el('inside').textContent.includes('Traspàs conciliat')&&!document.querySelector('[data-command="confirm_transfer"]'));
 document.title='PASS FAC044 reserved transfer recovery DOM';
};
console.log(html.replace('</body>',()=>'<script>'+read('public/js/gestio-devolucions.js')+'</script><script>const DIRECT_REVIEW_MODE='+JSON.stringify(directReviewMode)+';const DIRECT_CREATE_MODE='+JSON.stringify(directCreateMode)+';('+(transferMode?transferTest:retentionMode?retentionTest:gapMode?gapTest:closureMode?closureTest:test)+')().catch(e=>console.error(e.message,e.stack))</script></body>'));

