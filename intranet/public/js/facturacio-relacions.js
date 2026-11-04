'use strict';
(() => {
  const root=document.getElementById('uc044');
  if (!root) return;
  const el=id=>document.getElementById(id);
  const storageKey='uc044.pending.'+root.dataset.actor;
  let pending=null, preview=null, selectedUuid='', busy=false, historyRows=[], historyCursor=null;
  const say=text=>{el('message').textContent=text;};
  const table=(target,headers,rows)=>{
    const t=document.createElement('table'), head=document.createElement('tr');
    headers.forEach(label=>{const th=document.createElement('th');th.textContent=label;head.append(th);});
    const thead=document.createElement('thead');thead.append(head);t.append(thead);
    const body=document.createElement('tbody');
    rows.forEach(row=>{const tr=document.createElement('tr');row.forEach(value=>{const td=document.createElement('td');td.textContent=value==null?'—':String(value);tr.append(td);});body.append(tr);});
    t.append(body);el(target).replaceChildren(t);
  };
  // Do not dispatch a mutation unless its exact command can be reloaded from
  // this tab's sessionStorage. Incognito/quota/storage-policy failures are not
  // recoverable after a reload, even if the HTTP request eventually commits.
  const save=()=>{
    try{
      if(pending){
        const serialized=JSON.stringify(pending);
        sessionStorage.setItem(storageKey,serialized);
        if(sessionStorage.getItem(storageKey)!==serialized) throw new Error('pending_not_persisted');
      }else sessionStorage.removeItem(storageKey);
      return true;
    }catch(e){
      say('No es pot desar l’operació per recuperar-la després d’una recàrrega. No s’ha enviat cap ordre nova.');
      return false;
    }
  };
  const controls=()=>{
    el('fields').disabled=busy||!!pending;
    el('lookup').querySelectorAll('input,button').forEach(x=>{x.disabled=busy||!!pending;});
    el('confirm').disabled=busy||(!pending&&(!preview||!el('ack').checked));
    el('confirm').textContent=pending?'Reintentar la mateixa operació':'Confirmar';
  };
  async function api(payload) {
    const abort=new AbortController(),timer=setTimeout(()=>abort.abort(),30000);
    try {
      const response=await fetch('/intranet-dev/ajax/sif/sifFactRelations.php',{method:'POST',credentials:'same-origin',signal:abort.signal,
        headers:{'Content-Type':'application/json','X-CSRF-Token':root.dataset.csrf,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(payload)});
      const data=await response.json();
      if(response.status>=500) throw new Error('result_uncertain');
      return {data,status:response.status};
    } finally {clearTimeout(timer);}
  }
  const invalidate=()=>{if(!pending){preview=null;el('preview').hidden=true;el('ack').checked=false;}controls();};
  async function history(older=false) {
    const payload={action:'history',uuid_factura:selectedUuid};
    if(older&&historyCursor)payload.before_item=historyCursor;
    const {data}=await api(payload);
    if(!data.ok)return;
    historyRows=older?historyRows.concat(data.history):data.history;
    historyCursor=data.next_cursor;
    table('historyRows',['Operació','Estat','Qui','Motiu','Canvi de grup','Data'],historyRows.map(r=>[r.OPERATION,r.STATUS,r.ACTOR_ID,r.REASON_CODE,
      (r.BEFORE?.FACTURA_RELACIONADA??'—')+' → '+(r.AFTER?.FACTURA_RELACIONADA??'—'),r.CREATED_AT]));
    el('history').hidden=false;el('older').hidden=!historyCursor;
  }
  el('older').addEventListener('click',async()=>{
    if(busy||!historyCursor)return;busy=true;controls();
    try{await history(true);}catch(e){say('No s’ha pogut recuperar l’historial anterior.');}
    finally{busy=false;controls();}
  });
  el('planning').addEventListener('input',invalidate);
  el('ack').addEventListener('change',controls);
  el('lookup').addEventListener('submit',async event=>{
    event.preventDefault();if(busy||pending)return;
    const uuid=el('invoice').value.trim().toLowerCase();invalidate();busy=true;controls();
    el('evidence').hidden=true;el('maintenance').hidden=true;el('history').hidden=true;
    try {
      const {data}=await api({action:'view',uuid_factura:uuid});
      if(!data.ok) {say('No s’ha pogut consultar la factura. Revisa la referència i els permisos.');return;}
      selectedUuid=uuid;const s=data.snapshot;
      el('invoiceInfo').textContent=uuid+' · '+s.invoice.TIPUS_FACTURA+' · '+s.invoice.ESTAT_FACTURA;
      table('sources',['Origen','Identificador','Grup','Línia','Relació'],s.relations.map(r=>[r.SOURCE_TYPE,r.SOURCE_ID,r.FACTURA_RELACIONADA,r.ID_FACTURA_LINIA,r.RELATION_RESOLUTION]));
      table('links',['Vincle','Grup','Document','Estat'],s.links.map(r=>[r.ID,r.FACTURA_RELACIONADA,r.TIPUS_DOCUMENT,r.SYNC_STATE]));
      el('link').replaceChildren(...s.links.map(r=>{const opt=document.createElement('option');opt.value=r.ID;opt.textContent=r.ID+' · grup '+r.FACTURA_RELACIONADA+' · '+r.SYNC_STATE;return opt;}));
      el('evidence').hidden=false;el('maintenance').hidden=root.dataset.write!=='1'||s.links.length===0;
      say(s.links.length?'Consulta carregada. Selecciona el vincle que vols revisar.':'No hi ha vincles WEB. La projecció de vincles nous correspon al procés de sincronització.');
      await history();
    }catch(e){say('El servei no ha retornat una resposta vàlida. Torna a consultar.');}
    finally{busy=false;controls();}
  });
  el('planning').addEventListener('submit',async event=>{
    event.preventDefault();if(busy||pending||!selectedUuid)return;
    busy=true;invalidate();controls();
    const p={action:'preview',uuid_factura:selectedUuid,link_id:Number(el('link').value),operation:el('operation').value};
    if(p.operation==='REPAIR_GROUP')p.target_group=Number(el('target').value);
    try{
      const {data}=await api(p);
      if(!data.ok){say('El canvi no es pot validar. Revisa l’origen, l’estat i el grup abans de continuar.');return;}
      const v=data.preview;
      preview={...p,action:'confirm',confirmed:true,reason:el('reason').value,
        expected_fingerprint:v.fingerprint,idempotency_key:crypto.randomUUID(),correlation_id:crypto.randomUUID()};
      table('difference',['Camp','Abans','Després'],[['Grup',v.before.FACTURA_RELACIONADA,v.after.FACTURA_RELACIONADA],['Estat',v.before.SYNC_STATE,v.after.SYNC_STATE],['UUID',v.before.SIF_UUID_FACTURA,v.after.SIF_UUID_FACTURA]]);
      el('preview').hidden=false;say('Revisa el resultat previst abans de confirmar.');
    }catch(e){say('No s’ha pogut previsualitzar el canvi. Torna a intentar-ho.');}
    finally{busy=false;controls();}
  });
  el('confirm').addEventListener('click',async()=>{
    if(busy||(!pending&&(!preview||!el('ack').checked)))return;
    const recovering=!!pending;
    if(!recovering) pending=preview;
    if(!save()){
      // A newly prepared command has not left the browser. Keep its preview so
      // the operator can try again after restoring session storage.
      if(!recovering) pending=null;
      controls();
      return;
    }
    busy=true;controls();
    try{
      const {data,status}=await api(pending);
      if(status>=400&&!data.uuid_item){say('Petició denegada. Es conserva la mateixa operació per poder revisar-ne els permisos i reintentar.');return;}
      pending=null;preview=null;save();el('preview').hidden=true;
      say(data.ok?'Operació registrada. Torna a consultar per veure l’estat actual.':'El canvi ha quedat pendent de revisió. Torna a consultar i prepara una previsualització nova.');
    }catch(e){say('El resultat encara no està confirmat. Reintenta la mateixa operació; no preparis un canvi nou.');}
    finally{busy=false;controls();}
  });
  try{const saved=sessionStorage.getItem(storageKey);if(saved){pending=JSON.parse(saved);if(!pending||pending.action!=='confirm')pending=null;}}catch(e){pending=null;}
  if(pending){el('maintenance').hidden=false;el('preview').hidden=false;el('difference').textContent='Operació anterior amb resultat pendent de confirmar: '+pending.uuid_factura;el('ack').checked=true;say('Reintenta la mateixa operació per recuperar-ne el resultat.');}
  controls();
})();
