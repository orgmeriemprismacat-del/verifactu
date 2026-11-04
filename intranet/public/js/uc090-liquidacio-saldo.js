'use strict';
(() => {
  const el=id=>document.getElementById(id);
  const ids=['c-case','c-name','c-request'];
  let preview=false,busy=false;
  const reset=()=>{preview=false;el('c-consent').checked=false;el('c-review').hidden=true;el('c-confirm').disabled=true;};
  ids.forEach(id=>el(id).addEventListener('input',reset));
  el('c-consent').addEventListener('change',()=>{el('c-confirm').disabled=busy||!preview||!el('c-consent').checked;});
  function money(cents){
    if(!Number.isSafeInteger(cents)||cents<1)throw new Error('Import de saldo incorrecte.');
    const n=BigInt(cents);return String(n/100n)+','+String(n%100n).padStart(2,'0')+' €';
  }
  async function run(action){
    if(busy||(action==='confirm'&&(!preview||!el('c-consent').checked)))return;
    const values=ids.map(id=>el(id).value.trim());
    // Recovery is always read-only and must use the ORIGINAL business request.
    // A new UUID here would look up another command after a lost commit ACK.
    if(action==='preview'&&!values[2]&&window.crypto&&window.crypto.randomUUID){
      try{values[2]=window.crypto.randomUUID();el('c-request').value=values[2];}
      catch(e){reset();el('c-status').textContent='No es pot generar la petició; introduïu un UUIDv4.';return;}
    }
    if(!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(values[2])){
      reset();el('c-status').textContent=action==='status'
        ? 'Introduïu el REQUEST_ID original per recuperar la liquidació. No se’n crearà cap de nou.'
        : 'Cal un identificador UUIDv4 de petició.';
      return;
    }
    busy=true;el('c-preview').disabled=true;el('c-confirm').disabled=true;el('c-status-check').disabled=true;
    const params=new URLSearchParams({
      csrf:document.querySelector('meta[name="uc090-credit-csrf"]').content,
      action,case_id:values[0],holder_name:values[1]
    });
    if(action==='confirm'||action==='status'){
      params.set('request_id',values[2]);
      if(action==='confirm')params.set('confirmed','1');
    }
    el('c-status').textContent='Consultant el SIF…';
    try{
      const res=await fetch('/intranet-dev/ajax/uc090-liquidacio-saldo.php',{
        method:'POST',body:params,credentials:'same-origin',cache:'no-store',redirect:'error'
      });
      const data=await res.json();
      if(!res.ok||data.ok!==true||!data.result)throw new Error('No es pot confirmar el dret; cal revisar-lo al SIF.');
      if(values[0]!==el('c-case').value.trim()||values[1]!==el('c-name').value.trim()
        ||values[2]!==el('c-request').value.trim()){
        throw new Error('L’expedient o la petició han canviat durant la consulta.');
      }
      const result=data.result;
      if(action==='preview'){
        if(result.status!=='CREDIT_READY_PREVIEW')throw new Error('Cal revisar el dret a saldo.');
        el('c-summary').textContent='Import verificat: '+money(result.amount_cents)+'. Titular revisat: '+result.holder_name+'. El pagador ja ha escollit saldo.';
        preview=true;el('c-consent').checked=false;el('c-review').hidden=false;
        el('c-status').textContent='Previsualització vinculada a la concessió fiscal, els fons i el consentiment original.';
      }else{
        reset();
        if(action==='status'&&result.status==='CHOICE_RECORDED_PENDING_SETTLEMENT'&&result.credit_recorded===false){
          el('c-status').textContent='Encara no consta la liquidació d’aquest expedient. No s’ha creat cap saldo durant la consulta.';return;
        }
        if(result.status!=='CANONICAL_EFFECTS_RECORDED'||result.choice!=='CREDIT_BALANCE')throw new Error('El registre no està confirmat.');
        el('c-status').textContent='Saldo registrat: '+money(result.amount_cents)+'. UUID: '+result.credit_uuid+'. '+(result.idempotency_reused?'Resposta recuperada sense duplicat.':'');
      }
    }catch(e){reset();el('c-status').textContent=(e.message||'Resposta incerta.')+' Conserveu el mateix identificador per reconciliar.';}
    finally{busy=false;el('c-preview').disabled=false;el('c-status-check').disabled=false;el('c-confirm').disabled=!preview||!el('c-consent').checked;}
  }
  el('c-preview').addEventListener('click',()=>run('preview'));
  el('c-confirm').addEventListener('click',()=>run('confirm'));
  el('c-status-check').addEventListener('click',()=>run('status'));
})();
