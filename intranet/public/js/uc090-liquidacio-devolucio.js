'use strict';
(() => {
  const el = id => document.getElementById(id);
  const caseId=el('r-case'), request=el('r-request'), checkbox=el('r-consent');
  let approvedRequest=null, busy=false;
  const reset=()=>{
    approvedRequest=null; checkbox.checked=false;el('r-review').hidden=true;
    el('r-confirm').disabled=true;
  };
  const money=cents=>{
    if(!Number.isSafeInteger(cents)||cents<1)throw new Error('Import bancari no verificat.');
    const n=BigInt(cents);
    return String(n/100n)+','+String(n%100n).padStart(2,'0')+' €';
  };
  caseId.addEventListener('input',reset);
  request.addEventListener('input',()=>{
    if(request.value.trim()!==approvedRequest)reset();
  });
  checkbox.addEventListener('change',()=>{
    el('r-confirm').disabled=busy||!checkbox.checked
      ||approvedRequest===null||request.value.trim()!==approvedRequest;
  });
  async function run(action){
    const caseBefore=caseId.value.trim(), requestBefore=request.value.trim();
    if(busy || !caseBefore || (action==='confirm'
      && (!checkbox.checked || requestBefore!==approvedRequest)))return;
    if(action==='status' && !requestBefore){
      el('r-status').textContent='Introduïu el REQUEST_ID original de la conciliació bancària.';
      return;
    }
    busy=true;
    for(const id of ['r-preview','r-confirm','r-status-check'])el(id).disabled=true;
    el('r-status').textContent='Consultant el SIF…';
    const data=new URLSearchParams({
      csrf:document.querySelector('meta[name="uc090-refund-csrf"]').content,
      action,case_id:caseBefore
    });
    if(action==='confirm'||action==='status')data.set('request_id',requestBefore);
    if(action==='confirm')data.set('confirmed','1');
    try{
      const response=await fetch('/intranet-dev/ajax/uc090-liquidacio-devolucio.php',{
        method:'POST',body:data,credentials:'same-origin',cache:'no-store',redirect:'error'
      });
      const payload=await response.json();
      if(!response.ok||payload.ok!==true||!payload.result) {
        throw new Error('La prova externa o el resultat econòmic requereixen revisió.');
      }
      if(caseId.value.trim()!==caseBefore
        || (action!=='preview'&&request.value.trim()!==requestBefore)){
        throw new Error('L’expedient ha canviat durant la consulta.');
      }
      const r=payload.result;
      if(action==='preview'){
        if(r.status!=='REFUND_CONFIRMED_READY_FOR_SIF'
          ||typeof r.request_id!=='string'||!r.request_id
          ||r.refund_registered!==false)throw new Error('Justificant extern no acreditat.');
        reset();
        request.value=r.request_id;
        approvedRequest=r.request_id;
        el('r-summary').textContent='Sortida bancària acreditada: '+money(r.amount_cents)
          +'. Petició de conciliació: '+r.request_id
          +'. Aquesta confirmació registra el REFUND a SIF però NO ordena una nova transferència.';
        el('r-review').hidden=false;
        el('r-status').textContent='Revisió completa: podeu confirmar només el registre econòmic.';
      }else{
        reset();
        if(action==='status'&&r.status==='REFUND_AWAITING_CANONICAL_LEDGER'
          &&r.refund_registered===false){
          el('r-status').textContent='No consta un certificat terminal de SIF per a aquesta petició. No s’ha registrat cap REFUND nou en consultar.';
          return;
        }
        if(r.status!=='CANONICAL_EFFECTS_RECORDED'||r.choice!=='REFUND'
          ||typeof r.refund_uuid_payment!=='string'
          ||!r.refund_uuid_payment)throw new Error('El registre canònic no està confirmat.');
        el('r-status').textContent='Devolució bancària prèviament executada i comptabilitzada: '
          +money(r.amount_cents)+'. UUID de REFUND: '+r.refund_uuid_payment+'. '
          +(r.idempotency_reused?'ACK recuperat sense duplicat.':'');
      }
    }catch(e){
      reset();
      el('r-status').textContent=(e.message||'No s’ha obtingut una confirmació fiable.')
        +' Manteniu el mateix REQUEST_ID i consulteu l’estat abans d’una nova actuació.';
    }finally{
      busy=false;
      el('r-preview').disabled=false;
      el('r-status-check').disabled=false;
      el('r-confirm').disabled=approvedRequest===null||!checkbox.checked;
    }
  }
  el('r-preview').addEventListener('click',()=>run('preview'));
  el('r-confirm').addEventListener('click',()=>run('confirm'));
  el('r-status-check').addEventListener('click',()=>run('status'));
})();
