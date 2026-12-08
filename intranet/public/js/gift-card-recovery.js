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
  const recoveryForm=$('gift-confirmation-form');
  if(recoveryForm){
    const recoveryStatus=$('gift-confirmation-status'), result=$('gift-confirmation-result'), link=$('gift-confirmation-link'), submit=$('gift-confirmation-submit');
    const clear=()=>{link.value='';result.hidden=true;};
    let recovering=false, expiryTimer;
    recoveryForm.addEventListener('input',()=>{clear();clearTimeout(expiryTimer);});
    recoveryForm.addEventListener('submit',async e=>{
      e.preventDefault();if(recovering)return;
      clear();clearTimeout(expiryTimer);recovering=true;submit.disabled=true;
      const id=Number($('gift-enrollment').value);
      const cmd={action:'recover_confirmation',enrollment_id:id,recipient_identity:$('gift-recipient-id').value,
        recipient_document_type:$('gift-recipient-type').value,recipient_issuer_country:$('gift-recipient-country').value,
        verification_ref:$('gift-verification-ref').value,verified:$('gift-identity-verified').checked};
      for(const field of recoveryForm.elements)field.disabled=true;
      recoveryStatus.textContent='Verificant el bescanvi…';
      try{
        const r=await request(cmd);const data=await r.json();
        if(data.ok!==true||typeof data.url!=='string'||!/^https:\/\/pay-dev\.prisma\.cat\/bescanvia\/confirmacio\/#giftconf2\.[A-Za-z0-9_-]{1,502}$/.test(data.url))throw Error('Recuperació no disponible.');
        link.value=data.url;result.hidden=false;recoveryStatus.textContent='Confirmació recuperada. No s’ha modificat la matrícula ni enviat cap correu.';
        expiryTimer=setTimeout(()=>{clear();recoveryStatus.textContent='L’enllaç ha caducat.';},900000);
      }catch(e){clear();recoveryStatus.textContent='No s’ha pogut recuperar la confirmació. Revisa la verificació o la incidència amb Secretaria.';}
      finally{cmd.recipient_identity='';cmd.recipient_document_type='';cmd.recipient_issuer_country='';cmd.verification_ref='';recoveryForm.reset();for(const field of recoveryForm.elements)field.disabled=false;recovering=false;submit.disabled=false;}
    });
    $('gift-confirmation-copy').addEventListener('click',async()=>{
      if(result.hidden||!link.value)return;
      try{await navigator.clipboard.writeText(link.value);recoveryStatus.textContent='Enllaç copiat. Comparteix-lo només amb el titular verificat.';}
      catch(e){link.select();recoveryStatus.textContent='Copia manualment l’enllaç seleccionat.';}
    });
    window.addEventListener('pagehide',()=>{clear();clearTimeout(expiryTimer);recoveryForm.reset();});
  }
  buttons();
})();
