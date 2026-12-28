(() => {
'use strict';
const el = id => document.getElementById(id);
const csrf = el('tpv-main').dataset.csrf;
const form = el('tpv-form'), message = el('tpv-message'), results = el('tpv-results');
let rows = [], page = 0, busy = false, activeFilter = '';
let summaryButtons = [];
const orderHintMatch=/^#order=([0-9]{4}[A-Za-z0-9]{0,8})$/.exec(location.hash);
let initialOrder=orderHintMatch?orderHintMatch[1]:'';
if(initialOrder)setMessage('Carrega el CSV de Redsys que contingui la comanda '+initialOrder+'. Es filtrarà el resultat per aquesta comanda.');
const upload = form.querySelector("button");
const labels = {REGISTERED_EVIDENCE_PENDING:'Registrat · evidència TPV pendent',REVIEW:'Per revisar', IGNORED:'Ignorat', AUTHORIZATION:'Autorització', REFUND:'Devolució', MATCHED:'Registrat al SIF', HISTORICAL:'Només a GESTIÓ', POSSIBLE_MATCH:'Possible coincidència', PENDING:'Pendent', CONFLICT:'Discrepància', MISSING_SOURCE:'No registrat', DUPLICATE:'Duplicat', SIF_UNAVAILABLE:'SIF no consultat', INCOMPLETE:'Consulta incompleta'};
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
 SIF_CHARGE_WITH_UNCONFIRMED_SOURCE:'Cobrament confirmat i assignat a factures; falta una notificació Redsys validada',
 SIF_HISTORICAL_NO_TPV_EVIDENCE:'Cobrament importat de la migració històrica; no disposa d’evidència TPV original',
 SIF_INSPECTION_UNAVAILABLE:'No s’ha pogut consultar el SIF'
};
const legacyLabels = {ORDER_CANDIDATE:'Coincidència per comanda',HOLDER_CANDIDATE:'Possible coincidència per titular',AMOUNT_CONFLICT:'Import discrepant',AMBIGUOUS:'Diverses coincidències',NOT_FOUND:'No localitzat',NOT_CHECKED:'No consultat'};
const money = v => Number.isInteger(v) ? (v/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}) : '—';
const groups = {'':'Totes les operacions',REGISTERED:'Registrats al SIF',LEGACY_ONLY:'Només a GESTIÓ',MISSING:'No registrats',REVIEW:'Per revisar',UNCHECKED:'No comprovats',IGNORED:'Ignorats'};
const rowLabels = {REGISTERED:'Registrat',LEGACY_ONLY:'Només a GESTIÓ',MISSING:'No registrat',REVIEW:'Per revisar',UNCHECKED:'No comprovat',IGNORED:'Ignorat'};
function bucket(r) {
 if (['MATCHED','REGISTERED_EVIDENCE_PENDING'].includes(r.status)) return 'REGISTERED';
 if (r.status==='HISTORICAL') return 'LEGACY_ONLY';
 if (r.status==='MISSING_SOURCE') return 'MISSING';
 if (['SIF_UNAVAILABLE','INCOMPLETE'].includes(r.status)) return 'UNCHECKED';
 if (r.status==='IGNORED') return 'IGNORED';
 return 'REVIEW';
}
const explanations = {
 REGISTERED_EVIDENCE_PENDING:'Cobrament registrat i assignat a factures. Notificació TPV no validada.',
 MATCHED:'El moviment ja consta registrat al SIF.', HISTORICAL:'Consta a GESTIÓ històrica; no s’ha localitzat al SIF.',
 POSSIBLE_MATCH:'Possible coincidència a GESTIÓ per titular, import i data; sense coincidència al SIF.',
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
const iconPaths={
 user:'M20 21v-2a7 7 0 0 0-14 0v2 M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8',
 info:'M12 11v5 M12 7h.01 M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0',
 invoice:'M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-7-7z M13 2v7h7 M12 12v6 M9 15h6',
 refund:'M9 10l-5 5 5 5 M4 15h10a6 6 0 0 0 0-12h-2',
 flag:'M4 22V3 M4 4c6-5 10 5 16 0v12c-6 5-10-5-16 0'
};
function iconAction(label,icon,href,handler) {
 const control=make(href?'a':'button',undefined,'tpv-icon-action');
 control.title=label;control.dataset.icon=icon;control.setAttribute('aria-label',label);
 if(href){control.href=href;control.target='_blank';control.rel='noopener noreferrer';}
 else {control.type='button'; if(handler)control.addEventListener('click',handler);else control.disabled=true;}
 const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
 for(const [key,value] of Object.entries({viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':'1.8','stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true'}))svg.setAttribute(key,value);
 const path=document.createElementNS('http://www.w3.org/2000/svg','path');path.setAttribute('d',iconPaths[icon]);svg.append(path);control.append(svg);
 return control;
}
const dialog=el('tpv-detail-dialog');
el('tpv-detail-close').addEventListener('click',()=>dialog.close());
function manualEligible(r) {
 return r.type==='AUTHORIZATION'&&r.status==='MISSING_SOURCE'&&r.legacy_status==='NOT_FOUND'
    &&r.sif_movement_count===0&&typeof r.manual_handoff==='string'&&/^[a-f0-9]{32}$/.test(r.manual_handoff);
}
function invoiceReason(r) {
 if(manualEligible(r))return r.manual_registration_available===true?'Registrar el cobrament i completar la factura que falti.':'Obrir Factura manual: el rebut necessita revisió abans de registrar-lo.';
 if(r.type!=='AUTHORIZATION'||r.status==='IGNORED')return 'No és un cobrament autoritzat.';
 if(Number.isInteger(r.sif_movement_count)&&r.sif_movement_count>0)return 'El cobrament ja consta al SIF; no s’ha de duplicar.';
 if(r.legacy_status==='ORDER_CANDIDATE')return 'El cobrament consta a GESTIÓ històrica.';
 if(['INCOMPLETE','SIF_UNAVAILABLE'].includes(r.status))return 'Cal completar la comprovació.';
 if(r.status==='PENDING')return 'Hi ha un cobrament o evidència pendent de processar.';
 if(r.status==='MISSING_SOURCE')return 'No es pot identificar inequívocament el cobrament.';
 return 'Cal revisar les coincidències abans de crear una factura.';
}
function detailSection(parent,title,fields) {
 const section=make('section',undefined,'tpv-detail-section');
 section.append(make('h3',title));
 const grid=make('dl',undefined,'tpv-detail-grid');
 for(const [label,value,wide] of fields) {
  const field=make('div',undefined,'tpv-detail-field'+(wide?' tpv-detail-field-wide':''));
  field.append(make('dt',label),make('dd',value===null||value===undefined||value===''?'—':String(value)));
  grid.append(field);
 }
 section.append(grid);parent.append(section);
}
function renderDetails(content,r,includeInvoice) {
 content.replaceChildren();
 const outcome=make('div',undefined,'tpv-detail-result');outcome.dataset.status=r.status==='POSSIBLE_MATCH'?'POSSIBLE_MATCH':bucket(r);
 outcome.append(make('strong',labels[r.status]||r.status||'—'),make('p',explanations[r.status]||'Cal revisar aquesta operació.'));
 content.append(outcome);
 detailSection(content,'Dades del moviment',[
  ['Comanda',r.order],['Import',money(r.eur_cents)],['Titular / DNI-NIE',r.holder],
  ['Data i hora',[r.source_date||r.date,r.source_time||r.time].filter(Boolean).join(' ')],
  ['Tipus',labels[r.type]||r.source_type||r.type],['Registre CSV',r.record],
  ['Concepte',r.concept,true]
 ]);
 const checks=[['SIF',sifLabels[r.sif_status]||'No consultat'],['GESTIÓ històrica',legacyLabels[r.legacy_status]||'No consultat']];
 if(Number.isInteger(r.sif_movement_count))checks.push(['Moviments SIF',r.sif_movement_count]);
 const reasons=[...(Array.isArray(r.reasons)?r.reasons:[]),r.difference_code].filter(Boolean).map(reason=>differenceLabels[reason]||reason);
 if(reasons.length)checks.push(['Motius',[...new Set(reasons)].join(', '),true]);
 if(includeInvoice)checks.push(['Factura manual',invoiceReason(r),true]);
 if(r.resolution_action)checks.push(['Indicació',r.resolution_action,true]);
 detailSection(content,'Comprovacions',checks);
}
function showDetails(r) {
 renderDetails(el('tpv-detail-body'),r,true);
 dialog.showModal();dialog.scrollTop=0;
}
const incidentDialog=el('tpv-incident-dialog'), incidentForm=el('tpv-incident-form');
const incidentSubmit=el('tpv-incident-submit'), incidentClose=el('tpv-incident-close');
const incidentNotes=el('tpv-incident-notes'), incidentStatus=el('tpv-incident-status');
let incidentRow=null, incidentBusy=false;
const incidentResults=new Map();
function incidentFeedback(status,ref,code) {
 const diagnostics={SMTP_RUNTIME_DISABLED:'El correu de notificacions DEV està desactivat (SIF_NOTIFICATION_SMTP_ENABLED).',SMTP_QA_RECIPIENT:'Falta una bústia de proves interna vàlida (SIF_DEV_SMTP_TEST_RECIPIENT).',SMTP_QA_RECIPIENT_MISSING:'No es troba SIF_DEV_SMTP_TEST_RECIPIENT a la configuració efectiva de la intranet DEV. Revisa el runtime-secrets de la intranet, no el de PAY.',SMTP_QA_RECIPIENT_INVALID:'SIF_DEV_SMTP_TEST_RECIPIENT ha de contenir una sola adreça interna vàlida de prisma.cat o formacio.prisma.cat, no 1 ni una llista.',SMTP_PROFILE:'No s’ha pogut llegir el perfil SMTP de Secretaria.',SMTP_PROFILE_CONNECTION:'No s’ha pogut obrir la connexió de lectura WEB de DEV.',SMTP_PROFILE_QUERY:'La connexió WEB no permet consultar el perfil SMTP (params).',SMTP_PROFILE_MISSING:'No hi ha cap perfil SMTP de Secretaria vigent a WEB DEV (autentificacioSecretaria).',SMTP_PROFILE_AMBIGUOUS:'Hi ha més d’un perfil SMTP de Secretaria vigent a WEB DEV.',SMTP_PROFILE_INVALID:'El perfil de Secretaria no conté un compte intern vàlid i nom (Workspace o Comvive; només Comvive requereix contrasenya).',SMTP_TRANSPORT:'No s’ha pogut preparar el transport SMTP autoritzat per al domini del perfil de Secretaria.',SMTP_LIBRARY:'PHPMailer no està disponible.',SMTP_POLICY:'La política de destinataris o transport ha rebutjat el correu.',SMTP_UNCERTAIN:'Resposta SMTP no confirmada.'};
 const texts={sent:'Incidència enviada a la bústia de proves: el servidor de correu l’ha acceptat. Referència: ',
  review:'No s’ha pogut confirmar l’enviament. No el repeteixis sense revisar la referència: ',
  blocked:'Correu no enviat: la configuració SMTP de DEV no permet l’enviament. Referència: '};
 incidentStatus.textContent=(status==='blocked'&&diagnostics[code]?'Correu no enviat: '+diagnostics[code]+' Referència: ':texts[status]||'Enviament no confirmat. Referència: ')+(ref||'—');
 incidentStatus.dataset.state=status==='sent'?'success':'error';
 incidentSubmit.disabled=status!=='blocked';
}
function showIncident(r) {
 if(incidentBusy)return;
 incidentRow=r;
 renderDetails(el('tpv-incident-summary'),r,false);
 incidentNotes.value='';incidentStatus.textContent='';incidentStatus.dataset.state='';incidentSubmit.disabled=false;
 const prior=incidentResults.get(r.incident_token);
 if(prior)incidentFeedback(prior.status,prior.reference,prior.diagnostic_code);
 incidentDialog.showModal();incidentDialog.scrollTop=0;
}
incidentClose.addEventListener('click',()=>{if(!incidentBusy)incidentDialog.close();});
incidentDialog.addEventListener('cancel',e=>{if(incidentBusy)e.preventDefault();});
incidentForm.addEventListener('submit',async e=>{
 e.preventDefault();if(incidentBusy||!incidentRow||incidentSubmit.disabled)return;
 incidentBusy=true;incidentSubmit.disabled=true;incidentClose.disabled=true;
 incidentStatus.textContent='Enviant incidència…';incidentStatus.dataset.state='';
 const token=incidentRow.incident_token;
 try{
  const data=new FormData();data.set('action','REPORT_INCIDENT');data.set('incident_token',token);data.set('observations',incidentNotes.value);
  const response=await fetch('/ajax/facturacio/analitzadorTPV.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body:data});
  const json=await response.json();
  if(!response.ok||!json.ok||!['sent','review','blocked'].includes(json.report?.status)){
   if([401,403,409,422,429].includes(response.status)){
    incidentStatus.textContent=json.error||'No s’ha pogut comunicar la incidència.';
    incidentStatus.dataset.state='error';incidentSubmit.disabled=false;return;
   }
   throw new Error('Unconfirmed');
  }
  if(json.report.status!=='blocked')incidentResults.set(token,json.report);
  incidentFeedback(json.report.status,json.report.reference,json.report.diagnostic_code);
 }catch(err){
  // A retry is safe for the same token: server retains accepted/uncertain state.
  incidentStatus.textContent='No s’ha pogut confirmar la resposta. Torna a comprovar l’enviament amb el mateix registre.';
  incidentStatus.dataset.state='error';incidentSubmit.disabled=false;
 }finally{incidentBusy=false;incidentClose.disabled=false;}
});
function render() {
 const query=normalizeSearch(el('tpv-search').value);
 const size=Number(el('tpv-page-size').value), pageSize=[25,50,100].includes(size)?size:25;
 for (const {box,status} of summaryButtons) box.setAttribute('aria-pressed',String(status===activeFilter));
 const filtered=rows.filter(r=>(!activeFilter||bucket(r)===activeFilter)
  && (initialOrder?String(r.order)===initialOrder:!query||[r.order,r.holder,r.concept].some(value=>normalizeSearch(value).includes(query))));
 const eligibleCount=rows.filter(manualEligible).length;
 el('tpv-invoice-hint').textContent=eligibleCount?eligibleCount+' cobrament(s) no registrat(s) amb accés a Factura manual.':'Cap cobrament apte per a Factura manual en aquest fitxer. Els registres existents o pendents de revisar no es tornen a facturar.';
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
  const group=bucket(r), tag=make('span',r.status==='REGISTERED_EVIDENCE_PENDING'?'Registrat · avís':r.status==='POSSIBLE_MATCH'?'Possible coincidència':rowLabels[group],'tpv-status'); tag.dataset.status=r.status==='POSSIBLE_MATCH'?'POSSIBLE_MATCH':group;
  result.append(tag,make('small',r.status==='IGNORED' && r.reasons?.includes('NOT_AUTHORIZED')?'Operació no autoritzada.':explanations[r.status]||'Cal revisar aquesta operació.'));
  const actions=make('div',undefined,'tpv-row-actions');
  const student=/^[A-Za-z0-9 .\/-]{3,30}$/.test(holder)?'/alumnes/mostrar-alumne/#/'+encodeURIComponent(holder):null;
  actions.append(iconAction(student?'Consultar alumne':'Consultar alumne: titular no identificat','user',student));
  actions.append(iconAction('Consultar detalls','info',null,()=>showDetails(r)));
  const eligible=manualEligible(r);
  actions.append(iconAction(eligible?(r.manual_registration_available===true?'Registrar cobrament / Factura manual':'Revisar cobrament en Factura manual'):'Registrar cobrament / Factura manual: '+invoiceReason(r),'invoice',
    eligible?'/facturacio/factures/crear-factura-manual/#tpv-handoff='+encodeURIComponent(r.manual_handoff):null));
  if(r.type==='AUTHORIZATION'&&r.status==='MATCHED'&&Number.isInteger(r.sif_movement_count)&&r.sif_movement_count>0&&typeof r.order==='string'&&r.order!==''){
   actions.append(iconAction('Obrir expedient de devolució','refund',
    '/gestio/devolucions/?payment='+encodeURIComponent(r.order)));
  }
  const reportable=typeof r.incident_token==='string'&&/^[a-f0-9]{32}$/.test(r.incident_token);
  actions.append(iconAction('Comunicar incidència','flag',null,reportable?()=>showIncident(r):null));
  action.append(actions);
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
el('tpv-search').addEventListener('input',()=>{initialOrder='';page=0;render();});
el('tpv-page-size').addEventListener('change',()=>{page=0;render();});
el('tpv-reset').addEventListener('click',()=>{initialOrder='';resetFilters();render();});
el('tpv-prev').addEventListener('click',()=>{page--;render();});
el('tpv-next').addEventListener('click',()=>{page++;render();});
form.addEventListener('submit',async e=>{
 e.preventDefault(); if(busy)return;
 busy=true;upload.disabled=true;results.hidden=true;rows=[];incidentResults.clear();el('tpv-rows').replaceChildren();setDiagnostic('');setMessage('Comprovant els moviments del fitxer…');
 try {
  const data=new FormData(form);data.set('action','ANALYZE');
  const response=await fetch('/ajax/facturacio/analitzadorTPV.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body:data});
  const json=await response.json();if(!response.ok||!json.ok||!Array.isArray(json.result?.rows)) throw new Error(json.error||'No s’ha pogut analitzar el fitxer.');
  rows=json.result.rows;resetFilters();if(initialOrder)el('tpv-search').value=initialOrder;renderSummary();render();results.hidden=false;el('tpv-table-wrap').scrollLeft=0;
  const archiveNotice=json.csv_archived===true?' Fitxer CSV desat a l’arxiu privat.':json.csv_archived===false?' No s’ha pogut desar una còpia del CSV a l’arxiu privat.':'';
  if(json.result.sif_available!==true||json.result.history_available!==true) {
    setMessage('No hem pogut completar la comprovació de tots els moviments. Reintenta l’anàlisi; no registris operacions no comprovades.'+archiveNotice,'error');
    const diagnostic=[json.result.sif_available!==true?'SIF no disponible.'+diagnosticText(json.result.sif_diagnostic):'',json.result.history_available!==true?'GESTIÓ històrica no disponible.':''].filter(Boolean).join(' ');
    setDiagnostic(diagnostic);
  } else setMessage('Anàlisi completada. No s’ha registrat cap moviment ni factura.'+archiveNotice,json.csv_archived===false?'error':'info');
 } catch(err) {setMessage('No s’ha pogut analitzar el fitxer. Comprova el fitxer i torna-ho a provar.','error');setDiagnostic(err.message||'Error de connexió.');} finally {busy=false;upload.disabled=false;}
});
})();
