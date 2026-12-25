(() => {
'use strict';
const el = id => document.getElementById(id);
const csrf = el('tpv-main').dataset.csrf;
const form = el('tpv-form'), message = el('tpv-message'), results = el('tpv-results');
let rows = [], page = 0, busy = false, activeFilter = '';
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
 TPV_PAY_AUTH_CONFIG:'Les credencials internes de PAY-DEV no estan configurades.',
 TPV_PAY_AUTH_JOURNAL:'El SIF no pot registrar la traça tècnica de la petició interna.',
 TPV_PAY_AUTH_REPLAY:'El SIF ha rebutjat una petició interna repetida.',
 TPV_PAY_SCHEMA:'Falta una taula o columna necessària a l’esquema DEV del SIF.',
 TPV_PAY_ROLE:'El teu rol no està autoritzat a consultar el TPV al SIF. Revisa SIF_PAYMENT_RECONCILE_ROLES al runtime de PAY-DEV.',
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
const groups = {'':'Totes les operacions',REGISTERED:'Registrats',MISSING:'No registrats',REVIEW:'Per revisar',UNCHECKED:'No comprovats',IGNORED:'Ignorats'};
const rowLabels = {REGISTERED:'Registrat',MISSING:'No registrat',REVIEW:'Per revisar',UNCHECKED:'No comprovat',IGNORED:'Ignorat'};
function bucket(r) {
 if (['MATCHED','HISTORICAL'].includes(r.status)) return 'REGISTERED';
 if (r.status==='MISSING_SOURCE') return 'MISSING';
 if (['SIF_UNAVAILABLE','INCOMPLETE'].includes(r.status)) return 'UNCHECKED';
 if (r.status==='IGNORED') return 'IGNORED';
 return 'REVIEW';
}
const explanations = {
 MATCHED:'El moviment ja consta registrat.', HISTORICAL:'El moviment ja consta registrat.',
 MISSING_SOURCE:'No s’ha trobat cap registre corresponent.', PENDING:'El moviment està pendent de confirmar.',
 CONFLICT:'Les dades no coincideixen o la coincidència és dubtosa.', DUPLICATE:'Hi ha més d’una coincidència o una operació repetida.',
 SIF_UNAVAILABLE:'No s’ha pogut completar la comprovació.', INCOMPLETE:'Falta informació per completar la comprovació.',
 REVIEW:'Cal revisar les dades del fitxer.', IGNORED:'Operació que no requereix registre.'
};
function setMessage(text, state = 'info') {
 message.textContent = text; message.dataset.state = state;
}
function setDiagnostic(text) {
 el('tpv-diagnostic-text').textContent=text;
 el('tpv-diagnostic').hidden=!text;
 el('tpv-diagnostic').open=false;
}
const normalizeSearch = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
function resetFilters() { activeFilter=''; el('tpv-search').value=''; page=0; }
function make(tag, value, className) {
 const node=document.createElement(tag); if (className) node.className=className;
 if (value!==undefined) node.textContent=value??'—'; return node;
}
function renderSummary() {
 summaryButtons=[];
 const summary=el('tpv-counts'); summary.replaceChildren();
 const counts=Object.fromEntries(Object.keys(groups).map(key=>[key,0]));
 counts['']=rows.length; for (const row of rows) counts[bucket(row)]++;
 for (const [status,label] of Object.entries(groups)) {
  const box=make('button',undefined,'tpv-stat'); box.type='button'; box.dataset.status=status;
  box.append(make('strong',String(counts[status])),make('span',label)); summary.append(box);
  box.addEventListener('click',()=>{activeFilter=status;page=0;render();});
  summaryButtons.push({box,status});
 }
}
function addLink(action, href, label) {
 const link=make('a',label); link.href=href; link.target='_blank'; link.rel='noopener noreferrer'; action.append(link);
}
function details(r) {
 const detail=make('details'); detail.append(make('summary','Detalls'));
 const reasons=[...(Array.isArray(r.reasons)?r.reasons:[]),r.difference_code].filter(Boolean).map(reason=>differenceLabels[reason]||reason);
 const lines=['Registre CSV: '+(r.record??'—'),'Resultat: '+(labels[r.status]||r.status||'—'),
  'SIF: '+(sifLabels[r.sif_status]||'No consultat'),
  'GESTIÓ històrica: '+(legacyLabels[r.legacy_status]||'No consultat')];
 if (Number.isInteger(r.sif_movement_count)) lines.push('Moviments del tipus al SIF: '+r.sif_movement_count);
 if (reasons.length) lines.push('Motius: '+[...new Set(reasons)].join(', '));
 if (r.resolution_action) lines.push('Indicació: '+r.resolution_action);
 for (const line of lines) detail.append(make('p',line));
 return detail;
}
function render() {
 const query=normalizeSearch(el('tpv-search').value);
 const size=Number(el('tpv-page-size').value), pageSize=[25,50,100].includes(size)?size:25;
 for (const {box,status} of summaryButtons) box.setAttribute('aria-pressed',String(status===activeFilter));
 const filtered=rows.filter(r=>(!activeFilter||bucket(r)===activeFilter)
  && (!query||[r.order,r.holder,r.concept].some(value=>normalizeSearch(value).includes(query))));
 const pages=Math.max(1,Math.ceil(filtered.length/pageSize)); page=Math.max(0,Math.min(page,pages-1));
 const body=el('tpv-rows'); body.replaceChildren();
 for (const r of filtered.slice(page*pageSize,(page+1)*pageSize)) {
  const tr=make('tr'), date=make('td'), identity=make('td'), result=make('td'), action=make('td');
  date.append(make('span',r.date||'—')); if (r.time) date.append(make('small',r.time));
  const holder=typeof r.holder==='string'?r.holder.trim():'';
  const concept=typeof r.concept==='string'?r.concept:'';
  let displayConcept=concept;
  if (holder && concept.includes('|') && normalizeSearch(concept.split('|')[0])===normalizeSearch(holder)) displayConcept=concept.slice(concept.indexOf('|')+1).trim();
  identity.append(make('strong',holder||'—')); if(displayConcept) identity.append(make('div',displayConcept));
  const group=bucket(r), tag=make('span',rowLabels[group],'tpv-status'); tag.dataset.status=group;
  result.append(tag,make('small',r.status==='IGNORED' && r.reasons?.includes('NOT_AUTHORIZED')?'Operació no autoritzada.':explanations[r.status]||'Cal revisar aquesta operació.'));
  const needsReview=!['REGISTERED','IGNORED'].includes(group);
  if (needsReview && r.status!=='REVIEW' && /^[A-Za-z0-9 .\/-]{3,30}$/.test(holder)) {
    if (r.type==='AUTHORIZATION') addLink(action,'/alumnes/mostrar-alumne/#/'+encodeURIComponent(holder),'Consultar alumne');
    else if (r.type==='REFUND') addLink(action,'/alumnes/factura/#/dni/'+encodeURIComponent(holder),'Consultar factures');
  }
  if (r.type==='AUTHORIZATION' && r.legacy_status==='NOT_FOUND' && r.status==='MISSING_SOURCE' && r.sif_movement_count===0 && typeof r.order==='string' && /^[A-Za-z0-9]{1,32}$/.test(r.order)) {
    addLink(action,'/facturacio/factures/crear-factura-manual/#tpv='+encodeURIComponent(r.order),'Revisar a Crear factura manual');
    action.append(make('small','Comprova la matrícula abans de registrar.'));
  } else if (needsReview && group==='UNCHECKED') action.append(make('small','Reintenta l’anàlisi abans de registrar.'));
  else if (needsReview && r.type==='REFUND') action.append(make('small','Revisa la devolució.'));
  else if (needsReview && r.type==='AUTHORIZATION') action.append(make('small','Revisa abans de facturar.'));
  action.append(details(r));
  tr.append(date,make('td',r.order),make('td',r.type==='AUTHORIZATION'?'Cobrament':r.type==='REFUND'?'Devolució':'Altres'),identity,make('td',money(r.eur_cents)),result,action);
  body.append(tr);
 }
 if (!filtered.length) {
  const tr=make('tr'), td=make('td','No hi ha operacions que coincideixin amb els filtres.'); td.colSpan=7;tr.append(td);body.append(tr);
 }
 el('tpv-page').textContent=`${filtered.length?page*pageSize+1:0}–${Math.min((page+1)*pageSize,filtered.length)} de ${filtered.length} · Pàgina ${page+1} / ${pages}`;
 el('tpv-prev').disabled=page===0; el('tpv-next').disabled=page+1>=pages;
 el('tpv-table-wrap').scrollTop=0;
}
el('tpv-search').addEventListener('input',()=>{page=0;render();});
el('tpv-page-size').addEventListener('change',()=>{page=0;render();});
el('tpv-reset').addEventListener('click',()=>{resetFilters();render();});
el('tpv-prev').addEventListener('click',()=>{page--;render();});
el('tpv-next').addEventListener('click',()=>{page++;render();});
form.addEventListener('submit',async e=>{
 e.preventDefault(); if(busy)return;
 busy=true;upload.disabled=true;results.hidden=true;rows=[];el('tpv-rows').replaceChildren();setDiagnostic('');setMessage('Comprovant els moviments del fitxer…');
 try {
  const data=new FormData(form);data.set('action','ANALYZE');
  const response=await fetch('/ajax/facturacio/analitzadorTPV.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body:data});
  const json=await response.json();if(!response.ok||!json.ok||!Array.isArray(json.result?.rows)) throw new Error(json.error||'No s’ha pogut analitzar el fitxer.');
  rows=json.result.rows;resetFilters();renderSummary();render();results.hidden=false;el('tpv-table-wrap').scrollLeft=0;
  if(json.result.sif_available!==true||json.result.history_available!==true) {
    setMessage('No hem pogut completar la comprovació de tots els moviments. Reintenta l’anàlisi; no registris operacions no comprovades.','error');
    const diagnostic=[json.result.sif_available!==true?'SIF no disponible.'+diagnosticText(json.result.sif_diagnostic):'',json.result.history_available!==true?'GESTIÓ històrica no disponible.':''].filter(Boolean).join(' ');
    setDiagnostic(diagnostic);
  } else setMessage('Anàlisi completada. No s’ha registrat cap moviment ni factura.');
 } catch(err) {setMessage('No s’ha pogut analitzar el fitxer. Comprova el fitxer i torna-ho a provar.','error');setDiagnostic(err.message||'Error de connexió.');} finally {busy=false;upload.disabled=false;}
});
})();
