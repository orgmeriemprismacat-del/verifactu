'use strict';
(() => {
  const root=document.getElementById('gift-recovery'); if(!root)return;
  const $=id=>document.getElementById(id);
  const input=$('gift-id'), details=$('gift-details'), status=$('gift-status'), download=$('gift-download'), send=$('gift-send'), confirm=$('gift-confirm');
  let active=null, busy=false, command=null;
  const setStatus=s=>{status.textContent=s;};
  function buttons(){
    const valid=active!==null && Number(input.value)===active.gift_id;
    download.disabled=busy||!valid||active.document_ready!==true;
    send.disabled=busy||!valid||!confirm.checked||active.document_ready!==true||active.smtp_accepted!==true||!root.dataset.canResend||root.dataset.canResend!=='1';
  }
  async function request(cmd){
    const r=await fetch('/regals/gestio/', {method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':root.dataset.csrf},
      body:JSON.stringify(cmd)});
    if(!r.ok)throw new Error('Operació no disponible. Revisa permisos, estat del regal o incidències.');
    return r;
  }
  function show(data){
    active=data;details.hidden=false;const fields=$('gift-fields');fields.replaceChildren();
    const documentStatus = ({AVAILABLE:'Disponible',NOT_AVAILABLE:'No disponible',NOT_ELIGIBLE:'No recuperable amb l’estat o vigència actual',REVIEW_REQUIRED:'Revisió necessària: document o identitat no verificables'})[data.document_status] ?? (data.document_ready?'Disponible':'No disponible');
    const fiscalScope = ({BUYER_SCOPE:'Mateix contacte fiscal; comprovar lliurament a la confirmació original.',SEPARATE_REQUIRED:'Contacte fiscal diferent. Revisar lliurament separat a UC-049.',REVIEW_REQUIRED:'Revisió fiscal necessària.'})[data.fiscal_delivery_scope] ?? 'Per verificar';
    for(const [label,value] of [
      ['Regal',data.gift_id],['Cobrament',data.payment_status??'Per verificar'],['Dret de bescanvi',data.entitlement_status],
      ['Caducitat',data.expires_at??'No acreditada'],['Document',documentStatus],
      ['Enviament original',data.smtp_accepted?'Acceptat SMTP':data.delivery_status],['Àmbit de lliurament fiscal',fiscalScope]
    ]){const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=label;dd.textContent=String(value??'—');fields.append(dt,dd);}
    $('gift-resend').hidden=root.dataset.canResend!=='1';const history=$('gift-history');history.replaceChildren();
    for(const item of Array.isArray(data.resends)?data.resends:[]){const li=document.createElement('li');li.textContent=String(item.status??'')+' · '+String(item.created_at??'');history.append(li);}
    if(!history.children.length){const li=document.createElement('li');li.textContent='Sense reenviaments registrats.';history.append(li);}
    buttons();
  }
  input.addEventListener('input',()=>{active=null;details.hidden=true;confirm.checked=false;buttons();});
  confirm.addEventListener('change',buttons);
  $('gift-search').addEventListener('submit',async e=>{
    e.preventDefault();if(busy)return;busy=true;buttons();setStatus('Consultant…');const id=Number(input.value);
    try{const r=await request({action:'inspect',gift_id:id});const data=await r.json();if(data.ok!==true||data.gift_id!==id||Number(input.value)!==id)throw Error('Consulta no disponible.');show(data);setStatus('Consulta actualitzada.');}
    catch(e){active=null;details.hidden=true;setStatus(e.message);}finally{busy=false;buttons();}
  });
  download.addEventListener('click',async()=>{
    if(download.disabled)return;busy=true;buttons();
    try{const r=await request({action:'download',gift_id:active.gift_id});if(!r.headers.get('Content-Type')?.startsWith('application/pdf'))throw Error('Document no disponible.');const blob=await r.blob();const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='targeta-regal.pdf';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);setStatus('Document original recuperat.');}
    catch(e){setStatus(e.message);}finally{busy=false;buttons();}
  });
  send.addEventListener('click',async()=>{
    if(send.disabled)return;busy=true;buttons();const id=active.gift_id;
    // Keep an uncertain command id for retry in this page, not a second order.
    if(command===null||command.gift_id!==id)command={action:'resend',gift_id:id,command_id:crypto.randomUUID(),confirmation:'RESEND_ORIGINAL_GIFT_CARD'};
    try{const r=await request(command);const data=await r.json();if(data.ok!==true)throw Error('No s’ha pogut confirmar la cua.');setStatus('Ordre registrada: '+String(data.status)+'. No implica lliurament del correu.');command=null;confirm.checked=false;active=null;details.hidden=true;}
    catch(e){setStatus(e.message+' Si reintentes aquesta ordre, es conservarà el mateix identificador.');}
    finally{busy=false;buttons();}
  });
  const recoveryForm=$('gift-redemption-search');
  if (recoveryForm) {
    const gift=$('redemption-gift-id'), enrollment=$('redemption-enrollment-id');
    const review=$('redemption-confirm'), retry=$('redemption-retry');
    const panel=$('redemption-details'), message=$('redemption-status');
    let inspected=null, recoveryBusy=false;
    const pair=()=>({gift_id:Number(gift.value),enrollment_id:Number(enrollment.value)});
    const matches=(a,b)=>a!==null&&b!==null&&a.gift_id===b.gift_id&&a.enrollment_id===b.enrollment_id;
    const valid=p=>Number.isSafeInteger(p.gift_id)&&p.gift_id>0&&p.gift_id<=2147483647
      &&Number.isSafeInteger(p.enrollment_id)&&p.enrollment_id>0&&p.enrollment_id<=2147483647;
    const recoveryButtons=()=>{
      retry.disabled=recoveryBusy||!review.checked||!matches(inspected,pair());
      recoveryForm.querySelector('button').disabled=recoveryBusy;
      gift.disabled=enrollment.disabled=recoveryBusy;
    };
    const resetRecovery=()=>{inspected=null;review.checked=false;panel.hidden=true;message.textContent='';recoveryButtons();};
    gift.addEventListener('input',resetRecovery);
    enrollment.addEventListener('input',resetRecovery);
    review.addEventListener('change',recoveryButtons);
    recoveryForm.addEventListener('submit',async e=>{
      e.preventDefault();if(recoveryBusy||!valid(pair()))return;
      resetRecovery();const original=pair();recoveryBusy=true;recoveryButtons();
      message.textContent='Consultant la matrícula original…';
      try {
        const response=await request({action:'inspect_recovery',...original});
        const data=await response.json();
        if(data.ok!==true||!matches(data,original)||!matches(original,pair())
          ||data.status!=='RECOVERY_REQUIRES_CONFIRMATION'||typeof data.review_token!=='string'||!/^\d{1,12}\.[a-f0-9]{64}$/.test(data.review_token))throw Error('Consulta no disponible.');
        inspected={...original,review_token:data.review_token};panel.hidden=false;
        const state=({ISSUED:'Sense consum',ACTIVE:'Sense consum',RESERVED:'Reservat',CONSUMED:'Consum registrat'})[data.entitlement_status]??'Per revisar';
        message.textContent=state+' · '+(data.legacy_link_status==='LINKED'?'Relació WEB registrada':'Conciliació WEB pendent')+'. Cal verificar la titularitat abans de recuperar.';
      } catch(e) {message.textContent=e.message;} finally {recoveryBusy=false;recoveryButtons();}
    });
    retry.addEventListener('click',async()=>{
      if(retry.disabled||!matches(inspected,pair()))return;
      const original=inspected;recoveryBusy=true;recoveryButtons();
      message.textContent='Recuperant la mateixa matrícula…';
      try {
        const response=await request({action:'recover_redemption',...original,confirmation:'RECOVER_VERIFIED_GIFT_ENROLLMENT'});
        const data=await response.json();
        if(data.ok!==true||!matches(data,original)||data.status!=='RECONCILED'||data.entitlement_status!=='CONSUMED'
          ||data.legacy_link_status!=='LINKED'||data.notification_count!==6)throw Error('Resultat encara no acreditat.');
        resetRecovery();
        message.textContent='Bescanvi conciliat. Sis notificacions registrades o recuperades; no acredita enviament SMTP.';
      } catch(e) {
        message.textContent='No s’ha pogut acreditar la recuperació. Les dades o l’estat poden haver canviat. Consulta de nou la mateixa matrícula i verifica la titularitat abans de reintentar.';
        inspected=null;review.checked=false;panel.hidden=true;
      } finally {recoveryBusy=false;recoveryButtons();}
    });
    recoveryButtons();
  }
  buttons();
})();
