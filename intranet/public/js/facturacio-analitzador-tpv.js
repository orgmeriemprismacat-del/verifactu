(() => {
'use strict';
const el = id => document.getElementById(id);
const csrf = el('tpv-main').dataset.csrf;
const form = el('tpv-form'), message = el('tpv-message'), results = el('tpv-results');
let rows = [], page = 0, busy = false, reviewOnly = false;
let summaryButtons = [];
const upload = form.querySelector("button");
const labels = {REVIEW:'Per revisar', IGNORED:'Ignorat', AUTHORIZATION:'Autorització', REFUND:'Devolució', MATCHED:'Correcte al SIF', HISTORICAL:'Històric (GESTIÓ)', PENDING:'Pendent', CONFLICT:'Discrepància', MISSING_SOURCE:'No registrat', DUPLICATE:'Duplicat', SIF_UNAVAILABLE:'SIF no consultat', INCOMPLETE:'Consulta incompleta'};
const sifLabels={...labels,MISSING_SOURCE:'Moviment no localitzat'};
const diagnosticLabels={
 TPV_CLIENT_CONFIG:'Configuració de connexió interna al SIF incompleta o no vàlida.',
 TPV_CLIENT_ENVIRONMENT:'La connexió interna no correspon a PAY-DEV.',
 TPV_TRANSPORT:'No s’ha pogut connectar amb PAY-DEV (xarxa, TLS o temps d’espera).',
 TPV_ENDPOINT:'L’endpoint de consulta TPV no és accessible: revisa el desplegament a PAY-DEV.',
 TPV_AUTH:'PAY-DEV ha rebutjat l’autenticació HMAC.',
 TPV_ROLE_OR_ENVIRONMENT:'PAY-DEV ha denegat els permisos o l’entorn.',
 TPV_REDIRECT:'La ruta de consulta PAY-DEV retorna una redirecció inesperada.',
 TPV_UPSTREAM:'PAY-DEV ha retornat un error de servidor.',
 TPV_NON_JSON:'PAY-DEV no ha retornat una resposta JSON vàlida.',
 TPV_CONTRACT:'La resposta del SIF és incompleta o incompatible.',
 TPV_PAY_CONFIG:'Error de configuració del SIF.',
 TPV_PAY_ENVIRONMENT:'L’entorn de PAY no correspon a DEV.',
 TPV_PAY_INPUT:'El SIF ha rebutjat el format de la consulta.',
 TPV_PAY_DATABASE:'El SIF no pot accedir a la seva base de dades DEV.',
 TPV_PAY_AUTH:'El SIF no ha pogut validar l’autenticació HMAC.',
 TPV_PAY_ROLE:'El teu rol no està autoritzat a consultar el TPV al SIF.',
 TPV_PAY_SNAPSHOT:'El SIF no ha pogut obrir o tancar la consulta de només lectura.',
 TPV_PAY_QUERY:'Error en la consulta de moviments del SIF.',
 TPV_UNAVAILABLE:'No s’ha pogut confirmar la disponibilitat del SIF.'
};
function diagnosticText(d) {
 if (!d || typeof d!=='object' || !Object.hasOwn(diagnosticLabels,d.code)) return '';
 const parts=[diagnosticLabels[d.code],d.code];
 if (Number.isInteger(d.http_status)) parts.push('HTTP '+d.http_status);
 if (typeof d.reference==='string' && /^[a-f0-9]{16}$/.test(d.reference)) parts.push('Ref. '+d.reference);
 if (typeof d.pay_reference==='string' && /^[a-f0-9]{16}$/.test(d.pay_reference)) parts.push('PAY '+d.pay_reference);
 return ' '+parts.join(' · ')+'.';
}
const differenceLabels={
 NOT_AUTHORIZED:'Operació no autoritzada', UNKNOWN_STATUS:'Estat Redsys desconegut', UNKNOWN_TYPE:'Tipus d’operació desconegut',
 COLUMN_COUNT:'Nombre de columnes incorrecte', INVALID_ORDER:'Número de comanda no vàlid', INVALID_AMOUNT:'Import no vàlid',
 INVALID_EUR:'Import EUR no vàlid', INVALID_RETURNED:'Import retornat no vàlid', INVALID_DATE:'Data no vàlida',
 INVALID_TIME:'Hora no vàlida', MISSING_HOLDER:'Titular no indicat',
 DUPLICATE_CSV_MOVEMENT:'Operació repetida al CSV', MULTIPLE_SIF_MOVEMENTS:'Diversos moviments SIF compatibles amb la comanda',
 SIF_AMOUNT_OR_DATE_MISMATCH:'L’import o la data no coincideix amb el SIF', SIF_MOVEMENT_TYPE_MISMATCH:'Tipus de moviment discrepant',
 SIF_ORDER_CASE_MISMATCH:'Comanda SIF amb format discrepant', AMBIGUOUS_REDSYS_EVIDENCE:'Evidències Redsys ambigües',
 INVALID_REDSYS_NOTIFICATION:'Notificació Redsys no vàlida', REDSYS_AMOUNT_MISMATCH:'Import de la notificació Redsys discrepant',
 SIGNED_EVIDENCE_MISMATCH:'Evidències Redsys contradictòries', REDSYS_MOVEMENT_NOT_REGISTERED:'Evidència Redsys sense moviment registrat',
 NO_SIF_MOVEMENT:'No hi ha moviment corresponent al SIF', SIF_METHOD_MISMATCH:'Mètode de pagament discrepant',
 SIF_MOVEMENT_NOT_CONFIRMED:'Moviment SIF no confirmat', SIF_INVALID_ALLOCATION:'Assignació fiscal no vàlida',
 SIF_ALLOCATION_AMOUNT_MISMATCH:'Assignacions a factures inexistents o amb import discrepant',
 SIF_CHARGE_WITH_UNCONFIRMED_SOURCE:'Cobrament registrat però notificació no confirmada',
 SIF_INSPECTION_UNAVAILABLE:'No s’ha pogut consultar el SIF'
};
const legacyLabels = {ORDER_CANDIDATE:'Coincidència per comanda',HOLDER_CANDIDATE:'Possible coincidència per titular',AMOUNT_CONFLICT:'Import discrepant',AMBIGUOUS:'Diverses coincidències',NOT_FOUND:'No localitzat',NOT_CHECKED:'No consultat'};
const money = v => Number.isInteger(v) ? (v/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}) : '—';
const legacyStatus = r => Object.hasOwn(legacyLabels,r.legacy_status) ? r.legacy_status : 'NOT_CHECKED';
function setMessage(text, state = 'info') {
 message.textContent = text; message.dataset.state = state;
}
const normalizeSearch = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
const needsReview = r => !['MATCHED','HISTORICAL','IGNORED'].includes(r.status);
function resetFilters() {
 reviewOnly=false; el('tpv-filter').value=''; el('tpv-legacy-filter').value=''; el('tpv-search').value=''; page=0;
}
function selectSummary(group,status) {
 if (group==='all') resetFilters();
 else {
  reviewOnly=false;
  el('tpv-filter').value=group==='sif'?status:'';
  el('tpv-legacy-filter').value=group==='legacy'?status:'';
  page=0;
 }
 render();
}
function renderSummary(statuses) {
 summaryButtons=[];
 const summary=el('tpv-counts'), legacy=el('tpv-legacy-counts');
 summary.replaceChildren(); legacy.replaceChildren();
 function add(container,group,status,label,count) {
  const box=document.createElement('button'); box.type='button'; box.className='tpv-stat'; box.dataset.status=status;
  const value=document.createElement('strong'); value.textContent=String(count);
  const title=document.createElement('span'); title.textContent=label;
  box.append(value,title); container.append(box);
  box.addEventListener('click',()=>selectSummary(group,status));
  summaryButtons.push({box,group,status});
 }
 add(summary,'all','','Total',rows.length);
 for (const status of statuses) add(summary,'sif',status,labels[status],rows.filter(r=>r.status===status).length);
 for (const status of Object.keys(legacyLabels)) add(legacy,'legacy',status,legacyLabels[status],rows.filter(r=>legacyStatus(r)===status).length);
}
function render() {
 const legacyFilter=el('tpv-legacy-filter').value, filter=el('tpv-filter').value;
 const query=normalizeSearch(el('tpv-search').value);
 const size=Number(el('tpv-page-size').value), pageSize=[25,50,100].includes(size)?size:25;
 for (const {box,group,status} of summaryButtons) {
  const active=!reviewOnly && (group==='all'?!filter&&!legacyFilter&&!query:group==='sif'?filter===status&&!legacyFilter:legacyFilter===status&&!filter);
  box.setAttribute('aria-pressed',String(active));
 }
 el('tpv-review').setAttribute('aria-pressed',String(reviewOnly));
 const filtered=rows.filter(r=>(!filter||r.status===filter) && (!legacyFilter||legacyStatus(r)===legacyFilter)
  && (!reviewOnly||needsReview(r)) && (!query||[r.order,r.holder,r.concept].some(value=>normalizeSearch(value).includes(query))));
 const pages=Math.max(1,Math.ceil(filtered.length/pageSize)); page=Math.max(0,Math.min(page,pages-1));
 const body = el('tpv-rows'); body.replaceChildren();
 for (const r of filtered.slice(page*pageSize,(page+1)*pageSize)) {
  const tr = document.createElement('tr');
  const values = [r.record,[r.date,r.time].filter(Boolean).join(" "),r.order,labels[r.type] || r.type,r.holder,r.concept,money(r.eur_cents),labels[r.status] || r.status,sifLabels[r.sif_status] || 'No consultat',legacyLabels[r.legacy_status] || 'No consultat',[...(r.reasons || []).map(reason=>differenceLabels[reason]||reason),differenceLabels[r.difference_code]||r.difference_code,r.resolution_action].filter(Boolean).join(', ')];
  values.forEach((value,i)=>{
   const td = document.createElement('td');
   if (i===7 || i===8 || i===9) {
    const tag=document.createElement('span'); tag.className='tpv-status'; tag.dataset.status=i===7?r.status:i===8?r.sif_status||'NOT_CHECKED':legacyStatus(r);
    tag.textContent=value??'—'; td.append(tag);
    if (i===8 && Number.isInteger(r.sif_movement_count)) {const count=document.createElement('small');count.className='d-block';count.textContent=r.sif_movement_count+' moviment(s) del tipus al SIF';td.append(count);}
   } else { td.textContent=value??'—'; }
   tr.append(td);
  });
  const action = document.createElement('td');
  const holder=typeof r.holder==='string'?r.holder.trim():'';
  if (needsReview(r) && !['REVIEW','IGNORED'].includes(r.status) && /^[A-Za-z0-9 .\/-]{3,30}$/.test(holder)) {
   const link=document.createElement('a');
   if (r.type==='AUTHORIZATION') { link.href='/alumnes/mostrar-alumne/#/'+encodeURIComponent(holder); link.textContent='Consultar alumne'; }
   else if (r.type==='REFUND') { link.href='/alumnes/factura/#/dni/'+encodeURIComponent(holder); link.textContent='Consultar factures'; }
   if (link.href) { link.target='_blank'; link.rel='noopener noreferrer'; action.append(link); }
  }
  if (r.type === 'AUTHORIZATION' && r.legacy_status === 'NOT_FOUND' && r.status==='MISSING_SOURCE' && r.sif_movement_count===0 && typeof r.order === 'string' && /^[A-Za-z0-9]{1,32}$/.test(r.order)) {
   const link = document.createElement('a');
   link.href = '/facturacio/factures/crear-factura-manual/#tpv=' + encodeURIComponent(r.order);
   link.target = '_blank'; link.rel = 'noopener noreferrer';
   link.textContent = 'Revisar a Crear factura manual';
   action.append(link);
   const note = document.createElement('small'); note.className = 'd-block';
   note.textContent = 'Selecciona la matrícula i comprova el TPV amb DS_ORDER: ' + r.order;
   action.append(note);
  } else if (['REVIEW','IGNORED'].includes(r.status)) { action.textContent = '—'; } else if (needsReview(r) && r.type === 'AUTHORIZATION' && r.legacy_status !== 'NOT_FOUND') { const note=document.createElement('small'); note.textContent='Revisar abans de facturar'; action.append(note); } else if (needsReview(r) && r.type === 'REFUND') { const note=document.createElement('small'); note.textContent='Circuit de devolucions'; action.append(note); }
  tr.append(action); body.append(tr);
 }
 if (!filtered.length) {
  const tr=document.createElement('tr'), td=document.createElement('td');
  td.colSpan=12; td.textContent='No hi ha registres que coincideixin amb els filtres.'; tr.append(td); body.append(tr);
 }
 el('tpv-page').textContent = `${filtered.length?page*pageSize+1:0}–${Math.min((page+1)*pageSize,filtered.length)} de ${filtered.length} · Pàgina ${page+1} / ${pages}`;
 el('tpv-prev').disabled = page===0; el('tpv-next').disabled = page+1>=pages;
}
el('tpv-search').addEventListener('input',()=>{page=0;render();});
el('tpv-page-size').addEventListener('change',()=>{page=0;render();});
el('tpv-review').addEventListener('click',()=>{reviewOnly=!reviewOnly;el('tpv-filter').value='';el('tpv-legacy-filter').value='';page=0;render();});
el('tpv-reset').addEventListener('click',()=>{resetFilters();render();});
el('tpv-filter').addEventListener('change',()=>{reviewOnly=false;page=0;render();});
el('tpv-legacy-filter').addEventListener('change',()=>{reviewOnly=false;page=0;render();});
el('tpv-prev').addEventListener('click',()=>{page--;render();el('tpv-table-wrap').scrollTop=0;});
el('tpv-next').addEventListener('click',()=>{page++;render();el('tpv-table-wrap').scrollTop=0;});
form.addEventListener('submit',async e=>{
 e.preventDefault(); if(busy)return;
 busy=true; upload.disabled=true; results.hidden=true; rows=[]; el('tpv-rows').replaceChildren(); setMessage('Comprovant els moviments al SIF i a GESTIÓ…');
 try {
  const data=new FormData(form); data.set('action','ANALYZE');
  const response=await fetch('/ajax/facturacio/analitzadorTPV.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body:data});
  const json=await response.json(); if(!response.ok || !json.ok || !Array.isArray(json.result?.rows)) throw new Error(json.error || 'No s’ha pogut analitzar el fitxer.');
  rows=json.result.rows; resetFilters();
  renderSummary(['MATCHED','HISTORICAL','MISSING_SOURCE','PENDING','CONFLICT','DUPLICATE','SIF_UNAVAILABLE','INCOMPLETE','REVIEW','IGNORED']);
  render(); results.hidden=false; el('tpv-table-wrap').scrollTop=0; el('tpv-table-wrap').scrollLeft=0;
  const missing=[];
  if(json.result.sif_available!==true) missing.push('SIF');
  if(json.result.history_available!==true) missing.push('GESTIÓ');
  if(missing.length) setMessage('Consulta incompleta: '+missing.join(' i ')+' no disponible. No es pot confirmar l’absència dels moviments.'+diagnosticText(json.result.sif_diagnostic),'error');
  else setMessage('Comprovació completada al SIF i a GESTIÓ. No s’ha registrat cap moviment ni factura.');
 } catch(err) {setMessage(err.message || 'Error de connexió.', 'error');} finally {busy=false;upload.disabled=false;}
});
})();
