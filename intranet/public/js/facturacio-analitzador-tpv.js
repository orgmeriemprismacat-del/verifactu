(() => {
'use strict';
const el = id => document.getElementById(id);
const csrf = el('tpv-main').dataset.csrf;
const form = el('tpv-form'), message = el('tpv-message'), results = el('tpv-results');
let rows = [], page = 0, attempt = null, busy = false;
const reconcile = el("tpv-reconcile"), info = el("tpv-reconcile-info");
const upload = form.querySelector("button");
const labels = {PARSED:'Llegit (no conciliat)', REVIEW:'Per revisar', IGNORED:'Ignorat', AUTHORIZATION:'Autorització', REFUND:'Devolució', MATCHED:'Conciliat', PENDING:'Pendent', CONFLICT:'Discrepància', MISSING_SOURCE:'Origen no localitzat'};
const legacyLabels = {ORDER_CANDIDATE:'Coincidència per comanda',HOLDER_CANDIDATE:'Possible coincidència per titular',AMOUNT_CONFLICT:'Import discrepant',AMBIGUOUS:'Diverses coincidències',NOT_FOUND:'No localitzat',NOT_CHECKED:'No consultat'};
const money = v => Number.isInteger(v) ? (v/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}) : '—';
const legacyStatus = r => Object.hasOwn(legacyLabels,r.legacy_status) ? r.legacy_status : 'NOT_CHECKED';
function setMessage(text, state = 'info') {
 message.textContent = text; message.dataset.state = state;
}
function renderSummary(statuses) {
 const summary = el('tpv-counts');
 summary.replaceChildren();
 for (const [label, count] of [['Total', rows.length], ...statuses.map(status=>[labels[status],rows.filter(r=>r.status===status).length])]) {
  const box=document.createElement('div'); box.className='tpv-stat';
  const value=document.createElement('strong'); value.textContent=String(count);
  const title=document.createElement('span'); title.textContent=label;
  box.append(value,title); summary.append(box);
 }
}
function render() {
 const legacyFilter = el('tpv-legacy-filter').value;
 const counts = Object.fromEntries(Object.keys(legacyLabels).map(k=>[k,0]));
 for (const r of rows) counts[legacyStatus(r)]++;
 el('tpv-legacy-counts').textContent = 'GESTIÓ històrica (total del fitxer): ' + Object.entries(counts).map(([k,n])=>`${legacyLabels[k]}: ${n}`).join(' · ');
 const filter = el('tpv-filter').value;
 const filtered = rows.filter(r => (!filter || r.status === filter) && (!legacyFilter || legacyStatus(r) === legacyFilter));
 const pages = Math.max(1,Math.ceil(filtered.length/100)); page = Math.max(0,Math.min(page,pages-1));
 const body = el('tpv-rows'); body.replaceChildren();
 for (const r of filtered.slice(page*100,(page+1)*100)) {
  const tr = document.createElement('tr');
  const values = [r.record,[r.date,r.time].filter(Boolean).join(" "),r.order,labels[r.type] || r.type,r.holder,r.concept,money(r.eur_cents),labels[r.status] || r.status,legacyLabels[r.legacy_status] || 'No consultat',[...(r.reasons || []),r.difference_code,r.resolution_action].filter(Boolean).join(', ')];
  values.forEach((value,i)=>{
   const td = document.createElement('td');
   if (i===7 || i===8) {
    const tag=document.createElement('span'); tag.className='tpv-status'; tag.dataset.status=i===7?r.status:legacyStatus(r);
    tag.textContent=value??'—'; td.append(tag);
   } else { td.textContent=value??'—'; }
   tr.append(td);
  });
  const action = document.createElement('td');
  if (r.type === 'AUTHORIZATION' && r.legacy_status === 'NOT_FOUND' && ['PENDING','MISSING_SOURCE','CONFLICT'].includes(r.status) && typeof r.order === 'string' && /^[A-Za-z0-9]{1,32}$/.test(r.order)) {
   const link = document.createElement('a');
   link.href = '/facturacio/factures/crear-factura-manual/#tpv=' + encodeURIComponent(r.order);
   link.target = '_blank'; link.rel = 'noopener noreferrer';
   link.textContent = 'Revisar a Crear factura manual';
   action.append(link);
   const note = document.createElement('small'); note.className = 'd-block';
   note.textContent = 'Selecciona la matrícula i comprova el TPV amb DS_ORDER: ' + r.order;
   action.append(note);
  } else if (['REVIEW','IGNORED'].includes(r.status)) { action.textContent = '—'; } else if (r.type === 'AUTHORIZATION' && r.legacy_status !== 'NOT_FOUND' && r.status !== 'MATCHED') { action.textContent = 'Revisar GESTIÓ abans de facturar'; } else if (r.type === 'REFUND' && r.status !== 'MATCHED') { action.textContent = 'Circuit de devolucions'; }
  tr.append(action); body.append(tr);
 }
 if (!filtered.length) {
  const tr=document.createElement('tr'), td=document.createElement('td');
  td.colSpan=11; td.textContent='No hi ha registres que coincideixin amb els filtres.'; tr.append(td); body.append(tr);
 }
 el('tpv-page').textContent = `${page+1} / ${pages} · ${filtered.length} registres`;
 el('tpv-prev').disabled = page===0; el('tpv-next').disabled = page+1>=pages;
}
el('tpv-filter').addEventListener('change',()=>{page=0;render();});
el('tpv-legacy-filter').addEventListener('change',()=>{page=0;render();});
el('tpv-prev').addEventListener('click',()=>{page--;render();});
el('tpv-next').addEventListener('click',()=>{page++;render();});
form.addEventListener('submit',async e=>{
 e.preventDefault(); const button=form.querySelector('button'); if(busy)return;
 busy=true; attempt=null; reconcile.disabled=true; info.textContent="";
 button.disabled=true; results.hidden=true; rows=[]; el('tpv-rows').replaceChildren(); setMessage('Analitzant…');
 try {
  const data=new FormData(form); data.set('action','ANALYZE');
  const response=await fetch('/ajax/facturacio/analitzadorTPV.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body:data});
  const json=await response.json(); if(!response.ok || !json.ok || !Array.isArray(json.result?.rows)) throw new Error(json.error || 'No s’ha pogut analitzar el fitxer.');
  rows=json.result.rows; attempt=json.result.attempt_id; reconcile.disabled=json.result.can_reconcile!==true || typeof attempt!=='string'; info.textContent=reconcile.disabled?'Conciliació no disponible per a aquesta anàlisi.':'La conciliació desa un registre a SIF.'; page=0; el('tpv-filter').value=''; el('tpv-legacy-filter').value='';
  renderSummary(['PARSED','REVIEW','IGNORED']);
  render(); results.hidden=false; setMessage('Lectura completada. Moviments encara no conciliats.');
 } catch(err) {setMessage(err.message || 'Error de connexió.', 'error');} finally {busy=false;button.disabled=false;}
});
reconcile.addEventListener('click',async ()=>{
 if(busy || reconcile.disabled || !attempt)return;
 if(!window.confirm('Confirmes la conciliació? Es desarà el resultat a SIF, sense crear cobraments ni factures.'))return;
 busy=true; upload.disabled=true; reconcile.disabled=true; info.textContent='Conciliant…';
 let completed=false;
 try {
  const data=new FormData(); data.set('action','RECONCILE'); data.set('attempt_id',attempt);
  const response=await fetch('/ajax/facturacio/analitzadorTPV.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body:data});
  const json=await response.json();
  if(!response.ok || !json.ok || !Array.isArray(json.result?.items))throw new Error(json.error || 'Resposta no confirmada.');
  const expected=new Set(rows.filter(r=>r.status==='PARSED').map(r=>r.record));
  const items=new Map();
  for(const item of json.result.items){
   if(!expected.has(item.record)||items.has(item.record)||!['MATCHED','PENDING','CONFLICT','MISSING_SOURCE'].includes(item.status))throw new Error('Resultat inconsistent.');
   items.set(item.record,item);
  }
  if(items.size!==expected.size)throw new Error('Resultat incomplet.');
  rows=rows.map(r=>items.has(r.record)?{...r,...items.get(r.record)}:r);
  completed=true; attempt=null; page=0; el('tpv-filter').value='';
  renderSummary(['MATCHED','PENDING','CONFLICT','MISSING_SOURCE','REVIEW','IGNORED']);
  render(); setMessage('Conciliació completada.'); info.textContent=`Execució SIF: ${json.result.uuid_run}`;
 }catch(err){info.textContent=(err.message||'Error de connexió.')+' Si cal, reintenta aquesta mateixa anàlisi; no tornis a importar el CSV.';}
 finally{busy=false;upload.disabled=false;reconcile.disabled=completed||!attempt;}
});
})();
