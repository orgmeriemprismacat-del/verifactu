'use strict';
(function () {
  const root = document.getElementById('manual-invoice-workspace');
  if (!root) return;
  const startupStatus=document.getElementById('manual-startup-status');
  try {
  const manualDev = root.dataset.environment === 'development';
  const provinceApi=typeof window!=='undefined'?window.PrismaFiscalProvince:null;
  function bindFiscalProvince(fields,reflect=()=>{},automatic=''){
    return fields.cp&&fields.country&&fields.province?provinceApi?.bind(fields.cp,fields.country,fields.province,reflect,automatic):null;
  }
  function originalProvince(scope){
    const data=scope?.original_billing;
    if(!data?.billing)return '';
    return data.billing.province||data.province_suggestion||provinceApi?.suggest(data.billing.country||'ES',data.billing.cp)||'';
  }
  const viewerBase='/facturacio/factures/crear-factura-manual/';
  const invoiceUuidPattern=/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
  function invoiceViewUrl(uuid) {
    return manualDev ? viewerBase+'#invoice='+encodeURIComponent(uuid) : '/alumnes/factura/#/uuid/'+encodeURIComponent(uuid);
  }
  function invoiceListUrl() { return manualDev ? viewerBase+'#invoices' : '/alumnes/factura/'; }
  // Existing general UC001 retains its release gate. Within the already
  // authorized DEV manual workspace, consultation is a separate read-only view.
  function showIssuedViewer(initialUuid) {
    const make=(tag,text,cls)=>{const n=document.createElement(tag);if(text!=null)n.textContent=String(text);if(cls)n.className=cls;return n;};
    const money=v=>v==null?'—':Number.isFinite(Number(v))?Number(v).toLocaleString('ca-ES',{style:'currency',currency:'EUR'}):String(v);
    const api=(action,payload)=>fetch(root.dataset.api,{method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Content-Type':'application/json','X-CSRF-Token':root.dataset.csrf,'X-Requested-With':'XMLHttpRequest'},
      body:JSON.stringify({action,...payload})});
    async function read(action,payload){
      const res=await api(action,payload),data=await res.json();
      if(!res.ok||data.ok!==true)throw new Error(data.message||'Consulta no disponible ('+res.status+').');
      return data;
    }
    root.replaceChildren();
    const card=make('section',null,'manual-panel manual-issued-viewer');
    const inside=make('div',null,'manual-viewer-body');
    const nav=make('div',null,'manual-inline manual-viewer-nav'),back=make('a','Crear una altra factura','manual-button manual-outline');
    back.href=viewerBase;nav.append(back);
    const form=make('form',null,'manual-inline manual-viewer-search'), label=make('label','Número de factura'), number=make('input');
    number.maxLength=40;number.required=true;number.placeholder='A2026/125';label.append(number);
    const search=make('button','Cercar','manual-button');search.type='submit';form.append(label,search);
    const status=make('p',null,'manual-note');status.setAttribute('role','status');
    const toolbar=make('div',null,'manual-viewer-toolbar');toolbar.append(form,nav);
    const content=make('div',null,'manual-viewer-content');inside.append(toolbar,status,content);card.append(inside);root.append(card);
    let generation=0,objectUrl=null;
    const clearPdf=()=>{if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=null;}};
    window.addEventListener('pagehide',clearPdf);
    function line(parent,label,value){const row=make('div',null,'manual-viewer-line');row.append(make('span',label),make('strong',value??'—'));parent.append(row);}
    async function view(uuid){
      if(!invoiceUuidPattern.test(uuid))return;
      uuid=uuid.toLowerCase();const token=++generation;clearPdf();content.replaceChildren();status.textContent='Carregant la factura…';
      try{
        const data=await read('VIEW_ISSUED_INVOICE',{uuid_factura:uuid});
        if(token!==generation)return;
        const inv=data.invoice;
        if(!inv||inv.uuid_factura!==uuid)throw new Error('La factura recuperada no coincideix.');
        status.textContent='';history.replaceState(null,'',viewerBase+'#invoice='+uuid);
        const title=make('div',null,'manual-viewer-title');
        title.append(make('h2','Factura '+inv.num_visible));
        content.append(title);
        const layout=make('div',null,'manual-viewer-layout');
        const detail=make('div',null,'manual-viewer-detail');
        const sidebar=make('aside',null,'manual-viewer-sidebar');sidebar.setAttribute('aria-label','Resum de la factura');
        const fiscal=make('section',null,'manual-viewer-card'),state=make('section',null,'manual-viewer-card manual-viewer-summary');
        const total=make('div',null,'manual-viewer-total');
        total.append(make('span','Import total'),make('strong',money(inv.totals?.total)));
        fiscal.append(make('h4','Dades fiscals'));
        line(fiscal,'Destinatari',inv.billing?.name);line(fiscal,'NIF / CIF',inv.billing?.nif);
        line(fiscal,'Adreça',[inv.billing?.address,inv.billing?.postal_code,inv.billing?.city].filter(Boolean).join(' · ')||'—');
        line(fiscal,'Correu',inv.billing?.email);
        state.append(make('h4','Resum de la factura'),total);
        line(state,'Emissió',inv.data_emissio);
        const collectionState=inv.estat_cobrament;
        line(state,'Cobrament',({PAID:'Cobrada',PARTIAL:'Cobrada parcialment',PENDING:'Pendent de cobrament'})[collectionState]||collectionState);
        state.lastElementChild.lastElementChild.className='manual-state-badge '+(collectionState==='PAID'?'manual-state-confirmed':['PARTIAL','PENDING'].includes(collectionState)?'manual-state-pending':'manual-state-neutral');
        line(state,'Registre AEAT',inv.estat_aeat_registre||inv.estat_aeat_factura||inv.estat_aeat);
        detail.append(fiscal);sidebar.append(state);
        const concepts=make('section',null,'manual-viewer-card manual-viewer-concepts');concepts.append(make('h4','Conceptes'));
        for(const l of data.lines||[]){line(concepts,l.CONCEPTE||'Concepte',money(l.TOTAL));if(l.DETALL)concepts.append(make('p',l.DETALL,'manual-note'));}
        detail.append(concepts);
        if((data.payments||[]).length){
          const paid=make('section',null,'manual-viewer-card manual-viewer-movements');paid.append(make('h4','Moviments econòmics'));
          for(const p of data.payments)line(paid,[p.DATA_MOVIMENT,p.METODE,p.ESTAT].filter(Boolean).join(' · '),money(p.IMPORT_ASSIGNAT??p.IMPORT));
          detail.append(paid);
        }
        const docs=make('section',null,'manual-viewer-card manual-viewer-document');docs.append(make('h4','PDF de la factura'));
        const buttons=make('div',null,'manual-inline manual-viewer-document-actions'),docStatus=make('p',null,'manual-note');docStatus.setAttribute('role','status');
        const pdf=(data.documents||[]).filter(d=>d.TIPUS==='PDF').sort((a,b)=>Number(b.ID)-Number(a.ID))[0];
        const id=Number(pdf?.ID);const available=['READY','ARCHIVED'].includes(pdf?.ESTAT)&&Number.isSafeInteger(id)&&id>0&&id<=2147483647;
        docStatus.textContent=available?'PDF disponible.':'El PDF definitiu encara no està disponible. Actualitza l’estat quan s’hagi generat.';
        const refresh=make('button','Actualitzar estat','manual-button manual-outline');refresh.type='button';refresh.onclick=()=>view(uuid);
        buttons.append(refresh);
        if(available){
          const open=make('button','Obrir PDF','manual-button'),download=make('button','Descarregar PDF','manual-button manual-outline');
          open.type=download.type='button';
          const preview=make('section',null,'manual-viewer-card manual-viewer-preview');preview.id='manual-issued-preview';preview.hidden=true;
          const previewHeading=make('div',null,'manual-viewer-preview-heading');
          const close=make('button','Tancar PDF','manual-button manual-outline');close.type='button';
          previewHeading.append(make('h4','PDF de la factura'),close);
          const frame=make('iframe',null,'manual-viewer-pdf');frame.title='PDF fiscal de la factura';preview.append(previewHeading,frame);
          open.setAttribute('aria-controls',preview.id);open.setAttribute('aria-expanded','false');
          close.onclick=()=>{preview.hidden=true;frame.removeAttribute('src');clearPdf();layout.classList.remove('manual-viewer-pdf-open');open.setAttribute('aria-expanded','false');(open.disabled?refresh:open).focus();};
          async function getPdf(save){
            open.disabled=download.disabled=true;docStatus.textContent='Comprovant el PDF fiscal…';
            try{
              const response=await api('DOWNLOAD_ISSUED_PDF',{uuid_factura:uuid,document_id:id});
              if(!response.ok||!/^application\/pdf(?:;|$)/i.test(response.headers.get('Content-Type')||''))throw new Error('No s’ha pogut obtenir el PDF fiscal.');
              const blob=await response.blob();if(token!==generation)return;
              const url=URL.createObjectURL(blob);
              if(save){const a=make('a');a.href=url;a.download=(response.headers.get('Content-Disposition')||'').match(/filename="([A-Za-z0-9._-]+\.pdf)"/i)?.[1]||'factura-'+id+'.pdf';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),2000);}
              else{clearPdf();objectUrl=url;frame.src=url;preview.hidden=false;layout.classList.add('manual-viewer-pdf-open');open.setAttribute('aria-expanded','true');close.focus();}
              docStatus.textContent=save?'Descàrrega sol·licitada.':'PDF fiscal verificat.';
            }catch(e){if(token===generation)docStatus.textContent=e.message;}
            finally{if(token===generation)open.disabled=download.disabled=false;}
          }
          open.onclick=()=>{if(!preview.hidden){close.focus();return;}return getPdf(false);};download.onclick=()=>getPdf(true);buttons.prepend(open,download);
          docs.append(buttons,docStatus);
          layout.append(sidebar,detail,preview);
        }else{docs.append(buttons,docStatus);layout.append(sidebar,detail);}
        sidebar.append(docs);content.append(layout);
      }catch(e){if(token===generation)status.textContent=e.message;}
    }
    form.onsubmit=async e=>{
      e.preventDefault();const token=++generation;clearPdf();content.replaceChildren();status.textContent='Cercant…';
      try{
        const data=await read('SEARCH_ISSUED_INVOICES',{number:number.value.trim()});if(token!==generation)return;
        const results=Array.isArray(data.results)?data.results.filter(r=>invoiceUuidPattern.test(r.uuid_factura||'')):[];
        if(results.length===1){view(results[0].uuid_factura);return;}
        status.textContent=results.length?results.length+' factures trobades.':'No s’ha trobat cap factura.';
        for(const r of results){const b=make('button',(r.num_visible||'Factura')+' · '+money(r.totals?.total),'manual-button manual-outline');b.type='button';b.onclick=()=>view(r.uuid_factura);b.classList.add('manual-viewer-search-result');content.append(b);}
      }catch(e){if(token===generation)status.textContent=e.message;}
    };
    if(initialUuid)view(initialUuid);
  }
  const viewerMatch=/^#invoice=([a-f0-9-]{36})$/i.exec(location.hash);
  if(manualDev&&(location.hash==='#invoices'||(viewerMatch&&invoiceUuidPattern.test(viewerMatch[1])))){
    showIssuedViewer(viewerMatch?.[1]);return;
  }
  // Never replace an active (and potentially already dispatched) wizard.
  root.addEventListener('click',e=>{
    const a=e.target.closest('a');
    if(manualDev&&a&&a.getAttribute('href')?.startsWith(viewerBase+'#invoice')){
      a.target='_blank';a.rel='noopener noreferrer';
    }
  },true);
  const form = document.getElementById('manual-invoice-form');
  // Referència orientativa de l’analitzador: mai acredita un cobrament.
  // Contextual reference from the individual cancellation review. A fragment
  // is a search suggestion, never an identity, fiscal proof or command.
  function rectificationSearchSuggestion(hash) {
    const match=/^#rectify=([^#]{1,160})$/.exec(hash);
    if(!match)return null;
    try {
      const number=decodeURIComponent(match[1]);
      return /^[A-Za-z0-9][A-Za-z0-9./_-]{0,39}$/.test(number)?number:null;
    } catch {return null;}
  }
  const suggestedOriginal=manualDev?rectificationSearchSuggestion(location.hash):null;
  const tpvMatch = /^#tpv=([A-Za-z0-9]{1,32})$/.exec(window.location.hash);
  const tpvHandoffMatch=/^#tpv-handoff=([a-f0-9]{32})$/.exec(window.location.hash);
  const tpvHandoffToken=tpvHandoffMatch?.[1]||null;
  let tpvHandoff=null, tpvHandoffHint=null, recentExternalReceipt=null;
  let suggestedTpvOrder = tpvMatch && !/^0+$/.test(tpvMatch[1]) ? tpvMatch[1] : null;
  if (tpvMatch||tpvHandoffMatch) history.replaceState(history.state, '', location.pathname + location.search);
  if (suggestedTpvOrder) {
    const hint = document.createElement('p');
    hint.className = 'manual-note';
    hint.textContent = 'Referència suggerida per l’Analitzador TPV: ' + suggestedTpvOrder + '. Selecciona la matrícula i comprova el cobrament.';
    root.querySelector('.manual-invoice-heading').append(hint);
  }

  const apiUrl = root.dataset.api;
  const csrf = root.dataset.csrf;
  const status = document.getElementById('manual-status');
  const next = document.getElementById('manual-next');
  const back = document.getElementById('manual-back');
  const resultBox = document.getElementById('manual-search-results');
  const lineBox = document.getElementById('manual-invoice-lines');
  let step = 2;
  let selectedEntity = null;
  let savedContacts=[],additionalContactsAvailable=false,addingContact=false;
  let chosenContactIndex=0;
  let selectedRevision = null;
  let entityCommand = null;
  // Retain the ORIGINAL save payload when an ACK or the confirming reread is lost.
  let entityPendingRequest = null;
  // After a reload only the opaque server-side command survives: no browser
  // tax data or mutable form fields can be used for an automatic replay.
  // No new entity/issue action may start before the initial audit check.
  let entityRecoveryPending = true;
  let recoveringEntity = false;
  let preview = null, independentReportKey=null;
  let busy = false;
  // Shared by the independent PENDING collection and the linked terminal.
  // Initialize before the first synchronous updateCollectionControls().
  let linkedDispatching=false;
  let receiptLookupGeneration = 0;
  let issueCommand = null;
  let sifPreview = null;
  let reviewedMailDraft=null;
  let issueDispatched = false;
  let issueRecoveryPending = true;
  // Leaving the result is only navigation; the original server journal and
  // command ID survive. A parked search must never start a second operation.
  let issueParked = false;

  function field(name) { return form.elements.namedItem(name); }
  function value(name) { return String(field(name)?.value || '').trim(); }
  function alertMessage(text) {
    status.hidden = !text;
    status.textContent = text || '';
  }
  function newCommandId() {
    if (!globalThis.crypto || typeof globalThis.crypto.randomUUID !== 'function') {
      throw new Error('No es pot generar una referència segura de comanda fiscal.');
    }
    return globalThis.crypto.randomUUID();
  }
  function node(tag, text, className) {
    const el = document.createElement(tag);
    if (text !== null && text !== undefined) el.textContent = String(text);
    if (className) el.className = className;
    return el;
  }
  function setWorkflowStage(stage) {
    if(issueParked)stage=1;
    for (const label of root.querySelectorAll('[data-step-label]')) {
      const current=Number(label.dataset.stepLabel);
      if (current===stage) label.setAttribute('aria-current','step');
      else label.removeAttribute('aria-current');
      label.classList.toggle('completed',current<stage);
    }
  }
  function markLinkedStage(target,stage){
    if(!linked.hidden&&target.closest('#manual-enrollment-detail'))setWorkflowStage(stage>=3?stage+1:stage);
    else if(!originalEntry.hidden&&target.closest('#manual-rectification-entry'))setWorkflowStage(stage>=3?stage+1:stage);
  }
  let receiptChoiceId=0;
  // The select remains the one value read by the established API client.
  function receiptChoices(select,onChange,independent=false){
    const box=node('fieldset',null,'manual-payment-choices');
    box.append(node('legend','Com vols gestionar el cobrament?'));
    const primary=node('div',null,'manual-payment-primary'),secondary=node('div',null,'manual-payment-secondary');
    const words={
      NONE:independent?['Emetre sense registrar un cobrament','Crear la factura del servei prestat. Els cobraments es poden registrar després.','schedule']:['Factura pendent de cobrament','Emetre la factura abans de rebre els diners.','schedule'],
      TRANSFER:['Registrar una transferència','Els diners ja han arribat al banc.','account_balance'],
      BANK_DECLARED:['Registrar una transferència','Els diners ja han arribat al banc.','account_balance'],
      TPV:['Registrar un TPV efectuat','El pagament ja s’ha fet, amb factura o sense. No es tornarà a cobrar.','credit_card'],
      TPV_HISTORICAL:['Registrar un TPV efectuat','El pagament ja s’ha fet; cal acreditar la comanda original.','credit_card'],
      TPV_NEW:['Cobrar ara amb targeta','Obrir un nou pagament segur per a l’alumne.','payment'],
      TPV_INTENT:['Cobrar ara amb targeta','Preparar un pagament segur; emetre en confirmar el banc.','payment'],
      EXISTING:['Consultar un cobrament ja registrat','Comprovar-ne la factura o l’assignació.','search'],
      SIF_EXISTING:['Consultar un cobrament ja registrat','Comprovar-ne la factura o l’assignació.','search']
    };
    const radios=[],name='manual-choice-'+(++receiptChoiceId);
    const values=Array.from(select.options,o=>o.value),tpvKey=independent?'TPV_HISTORICAL':'TPV',existingKey=independent?'SIF_EXISTING':'EXISTING';
    const merged=values.includes(tpvKey)&&values.includes(existingKey);
    if(merged)words[tpvKey]=['Registrar un TPV efectuat','Si el cobrament ja consta, es recuperarà sense duplicar-lo.','credit_card'];
    for(const option of select.options){
      if(merged&&option.value===existingKey)continue;
      const label=node('label',null,'manual-payment-choice'),radio=node('input');
      const [title,description,glyph]=words[option.value]||[option.textContent,'','receipt'];
      radio.type='radio';radio.name=name;radio.value=option.value;
      const icon=node('i',glyph,'material-icons');icon.setAttribute('aria-hidden','true');
      const copy=node('span',null,'manual-payment-copy');
      copy.append(node('strong',title),node('small',description));
      label.append(radio,icon,copy);
      const isSecondary=['EXISTING','SIF_EXISTING'].includes(option.value);
      (isSecondary?secondary:primary).append(label);radios.push(radio);
      radio.addEventListener('change',()=>{if(radio.checked){select.value=radio.value;onChange();}});
    }
    if(primary.children.length)box.append(primary);
    if(secondary.children.length)box.append(secondary);
    let subtype=null,subtypeLabel=null;
    if(independent&&merged){
      subtypeLabel=node('label','Tipus de cobrament');subtype=node('select');
      for(const [key,title] of [[tpvKey,'TPV efectuat sense factura'],[existingKey,'Consultar un cobrament ja registrat']]){
        const option=node('option',title);option.value=key;subtype.append(option);
      }
      subtypeLabel.append(subtype);box.append(subtypeLabel);
      subtype.addEventListener('change',()=>{select.value=subtype.value;onChange();});
    }
    function sync(){
      for(const radio of radios)radio.checked=radio.value===select.value||(merged&&radio.value===tpvKey&&select.value===existingKey);
      if(subtype){subtypeLabel.hidden=![tpvKey,existingKey].includes(select.value);subtype.value=select.value;}
    }
    sync();return {box,sync};
  }
  let independentChoices=null;
  function showStep(newStep) {
    if (newStep < 1 || newStep > 6) return;
    if(newStep===1)newStep=2;
    const moved=newStep!==step;
    if (moved) clearReceiptLookup();
    step = newStep;
    for (const panel of root.querySelectorAll('[data-step]')) {
      panel.hidden = Number(panel.dataset.step) !== newStep;
    }
    if(!form.hidden)setWorkflowStage(newStep===6&&!issueDispatched?5:Math.max(2,newStep));
    back.hidden = newStep === 2 || issueDispatched;
    next.hidden = newStep === 6 || issueDispatched;
    next.disabled=newStep===4&&!document.getElementById('manual-confirm-draft')?.checked;
    back.textContent=newStep===4?'← Editar dades fiscals':'Anterior';
    next.textContent = newStep===3?'Previsualitzar →':newStep===4?'Continuar al correu →':'Continuar →';
    const returnSearch=document.getElementById('manual-return-search');
    returnSearch.hidden=form.hidden||issueDispatched;
    alertMessage('');
    if(moved&&!form.hidden&&!issueRecoveryPending&&!issueDispatched)root.querySelector('[data-step-label]')?.parentElement?.scrollIntoView?.({block:'start'});
  }
  // Visual-only state: changing the receipt mode must never carry over
  // hidden bank data into a different fiscal request.
  function syncReceiptFields(clear=false) {
    const mode=value('receipt_mode');
    const noReceipt=mode==='NONE'||mode==='TPV_INTENT';
    const historical=mode==='TPV_HISTORICAL';
    document.getElementById('manual-historical-operation-field').hidden=!historical;
    if(clear||!historical)field('historical_operation_reference').value='';
    if(independentChoices)independentChoices.sync();
    document.getElementById('manual-before-payment-route').hidden=mode!=='NONE';
    document.getElementById('manual-bank-lookup-area').parentElement.hidden=noReceipt;
    if(step===2)next.hidden=false;
    document.getElementById('manual-service-completed-field').hidden=!noReceipt&&!historical;
    // Changing the collection mode clears the previous service declaration too.
    // Otherwise an unchecked date from NONE can block the separate TPV draft.
    if(clear||(!noReceipt&&!historical))field('service_completed').checked=false;
    syncServiceDate();
    const bankMode=mode==='BANK_DECLARED';
    const existing=mode==='SIF_EXISTING';
    document.getElementById('manual-receipt-details').hidden=noReceipt;
    document.getElementById('manual-bank-field').hidden=!bankMode;
    document.getElementById('manual-date-field').hidden=!bankMode&&!historical;
    document.getElementById('manual-amount-field').hidden=!bankMode&&!historical;
    document.getElementById('manual-method-field').hidden=true;
    const notesField=document.getElementById('manual-receipt-notes-field');
    notesField.hidden=!bankMode;
    if(clear||!bankMode)field('receipt_notes').value='';
    document.getElementById('manual-reference-field').hidden=noReceipt;
    document.getElementById('manual-reference-label').textContent=
      historical?'Número de comanda Redsys (DS_ORDER)':existing?'Referència bancària, DS_ORDER o UUID':'Referència de la transferència';
    const info=document.getElementById('manual-receipt-help');
    if(info) info.textContent=historical?'Indica la comanda original i la referència de l’operació. Si encara falta acreditar el cobrament, indica també la data i l’import exactes del CSV original de Redsys analitzat. No es tornarà a cobrar.':mode==='TPV_INTENT'?'Es prepararà un pagament segur pel total. La factura s’emetrà quan el banc confirmi el pagament.':mode==='NONE'
      ? 'No es registrarà cap moviment en aquest pas. Si ja s’ha rebut una part, es podrà registrar després sobre aquesta mateixa factura, sense duplicar-la.'
      : existing
        ? 'El TPV s’ha de contrastar amb la comanda original. Consulta el cobrament després de seleccionar l’entitat; per emetre una factura vinculada, torna a la cerca d’inscripcions.'
        : 'Cal comprovar la transferència al banc abans d’emetre la factura.';
    field('receipt_reference').maxLength=historical?12:120;
    const lookup=document.getElementById('manual-receipt-lookup');
    lookup.hidden=noReceipt||historical;
    document.getElementById('manual-existing-receipt-area').hidden=!existing;
    document.getElementById(existing?'manual-existing-receipt-area':'manual-bank-lookup-area').append(lookup);
    document.getElementById('manual-find-receipt').textContent=existing?'Consultar el pagament de l’entitat':'Comprovar si ja consta';
    clearReceiptLookup();
    field('receipt_reference').placeholder=historical?'DS_ORDER exacte':existing?'Referència bancària, DS_ORDER, UUID…':'Referència bancària';
    if(clear || noReceipt) {
      field('receipt_reference').value='';
      field('receipt_date').value='';
      field('receipt_amount').value='';
    }
    updateEditorTotals();
  }
  function clearReceiptLookup() {
    receiptLookupGeneration++;
    document.getElementById('manual-receipt-result').replaceChildren();
  }
  function settlementTile(target,caption,amount,tone='invoice'){
    if(projectedMoney(amount)===null)return;
    const t=node('div',null,'manual-settlement-tile manual-tile-'+tone);
    t.append(node('span',caption),node('strong',euroText(amount)));target.append(t);
  }
  function settlementSummary(title,description,ready){
    const summary=node('section',null,'manual-settlement-summary');
    const heading=node('div',null,'manual-settlement-heading '+(ready?'manual-settlement-ready':'manual-settlement-review'));
    const icon=node('span',ready?'check_circle':'info','material-icons');icon.setAttribute('aria-hidden','true');
    const copy=node('div');copy.append(node('strong',title),node('p',description));
    heading.append(icon,copy);summary.append(heading);return summary;
  }
  async function checkManualBankReference(term){
    const res=await callApi('CHECK_BANK_REFERENCE',{term});
    if(res.status!=='BANK_REFERENCE_CHECK'||res.no_fiscal_write!==true||
        !['FOUND','NOT_FOUND','REVIEW_REQUIRED'].includes(res.position))
      throw new Error('No es pot confirmar el resultat de la consulta.');
    return res.position;
  }
  async function confirmBankReferenceBeforeContinue(){
    const term=value('receipt_reference'),generation=receiptLookupGeneration;
    const current=()=>step===2&&value('receipt_mode')==='BANK_DECLARED'
      &&value('receipt_reference')===term&&receiptLookupGeneration===generation;
    busy=true;next.disabled=true;
    try{
      const position=await checkManualBankReference(term);
      if(!current())return false;
      if(position==='NOT_FOUND')return true;
      alertMessage(position==='FOUND'?'Aquesta referència bancària ja consta al SIF. Consulta el cobrament i la factura originals; no els tornis a registrar.':
        'Aquesta referència bancària té una acreditació anterior o inconsistent al SIF. Cal conciliar-la abans de continuar.');
      field('receipt_reference').focus();
      return false;
    }catch(error){
      if(current())alertMessage('No es pot comprovar la referència bancària al SIF. '+error.message);
      return false;
    }finally{busy=false;if(step===2)next.disabled=false;}
  }
  async function lookupReceipt() {
    clearReceiptLookup();
    const generation=receiptLookupGeneration;
    const entity=selectedEntity;
    const mode=value('receipt_mode');
    const term=value('receipt_reference');
    const box=document.getElementById('manual-receipt-result');
    const bank=mode==='BANK_DECLARED';
    if (!term || (!bank && (!Number.isInteger(entity) || entity<1))) {
      box.textContent=bank?'Introdueix la referència bancària.':'Selecciona una entitat guardada i introdueix una referència.';
      return;
    }
    const current=()=>generation===receiptLookupGeneration && step===(bank?2:3)
      && value('receipt_mode')===mode && (bank||selectedEntity===entity)
      && value('receipt_reference')===term;
    box.textContent='Cercant…';
    try {
      if(bank){
        const position=await checkManualBankReference(term);
        if(!current())return;
        const found=position==='FOUND',unseen=position==='NOT_FOUND';
        const summary=settlementSummary(found?'Cobrament ja registrat':unseen?'Referència no localitzada':'Cal revisar el cobrament',
          found?'No registris el cobrament una altra vegada.':unseen?'Comprova el banc i l’històric abans de registrar-lo. No acredita que sigui nou.':'La referència requereix conciliació. No es pot confirmar com a nova.',found);
        const facts=node('dl',null,'manual-settlement-facts');appendDefinition(facts,'Referència bancària',term);summary.append(facts);
        box.replaceChildren(summary);
        return;
      }
      const res=await callApi('LOOKUP_RECEIPT',{command_id:newCommandId(),entity_id:entity,term});
      if (!current()) return;
      const r=res.receipt;
      box.replaceChildren();
      if (!r || r.eligible!==false || r.available!=='0.00'
          || !['FULLY_ALLOCATED','REVIEW_REQUIRED'].includes(r.position)) {
        box.textContent='No s’ha localitzat cap cobrament consultable per a aquesta entitat. Cal revisar la conciliació.';
        return;
      }
      const fully=r.position==='FULLY_ALLOCATED';
      const summary=settlementSummary(fully?'Comprovació completada':'Cal revisar el cobrament',fully?'Cobrament ja assignat íntegrament. No es tornarà a cobrar.':'Cobrament pendent de conciliació.',fully);
      const tiles=node('div',null,'manual-settlement-tiles');
      settlementTile(tiles,'Cobrament existent',r.total,'receipt');
      settlementTile(tiles,'Import assignat',r.assigned);
      if(!fully)settlementTile(tiles,'Import no conciliat',r.unreconciled,'pending');
      settlementTile(tiles,'Disponible per assignar',r.available,'receipt');
      summary.append(tiles);const facts=node('dl',null,'manual-settlement-facts');appendDefinition(facts,'Referència consultada',term);summary.append(facts);
      if(!fully)summary.append(node('p','No es pot assignar sense acreditar-ne la procedència.','manual-note'));
      box.append(summary);
      for (const invoice of r.invoices||[]) {
        if (typeof invoice.uuid_factura!=='string'
            || !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(invoice.uuid_factura)) continue;
        const link=node('a','Consultar factura '+invoice.number);
        link.href=invoiceViewUrl(invoice.uuid_factura);
        box.appendChild(link);
      }
      if(r.linked_tpv&&Number.isInteger(r.linked_tpv.idpag)&&r.linked_tpv.idpag>0
          &&typeof r.linked_tpv.order==='string'&&/^[0-9]{4}[A-Za-z0-9]{0,8}$/.test(r.linked_tpv.order)){
        const hint=r.linked_tpv;
        box.appendChild(node('p','Comanda TPV: '+hint.order));
        const linkedButton=node('button','Consultar la compra i el TPV originals','manual-button manual-outline');
        linkedButton.type='button';
        linkedButton.addEventListener('click',()=>{
          if(!current()||issueRecoveryPending||issueDispatched||busy||linkedDispatching)return;
          suggestedTpvOrder=hint.order;
          switchOrigin('LINKED');
          enrollmentCriterion.value='IDPAG';
          enrollmentCriterion.dispatchEvent(new Event('change'));
          enrollmentTerm.value=String(hint.idpag);
          searchEnrollments('ALL');
        });
        box.appendChild(linkedButton);
      }
      box.appendChild(node('p','No es pot emetre una segona factura positiva amb aquest cobrament.'));
    } catch (error) {
      if (current()) box.textContent=error.message||'No s’ha pogut consultar el cobrament. Torna-ho a provar.';
    }
  }
  function syncServiceDate() {
    const completed=field('service_completed').checked;
    document.getElementById('manual-service-date-field').hidden=!completed;
    if(!completed)field('operation_date').value='';
  }

  function validateCurrentStep() {
    const panel = root.querySelector('[data-step="' + step + '"]');
    for (const input of panel.querySelectorAll('input[required],select[required]')) {
      if (!input.checkValidity()) {
        input.reportValidity();
        input.focus();
        return false;
      }
    }
    if (step === 2) {
      const mode = value('receipt_mode');
      if(mode==='NONE'&&(!field('service_completed').checked||!value('operation_date'))){
        alertMessage('Confirma que el servei independent ja s’ha prestat i indica la data real, o utilitza Generar factura abans de pagar.');
        return false;
      }
      if(mode==='TPV_HISTORICAL'&&(!/^[0-9]{4}[A-Za-z0-9]{0,8}$/.test(value('receipt_reference'))||!value('historical_operation_reference'))){
        alertMessage('Indica el DS_ORDER autoritzat i la referència acreditada de l’operació.');return false;
      }
      if ((mode === 'BANK_DECLARED' || mode === 'SIF_EXISTING')
          && !value('receipt_reference')) {
        alertMessage('Cal indicar la referència del moviment o del cobrament SIF.');
        field('receipt_reference').focus();
        return false;
      }
      if(field('service_completed').checked && !value('operation_date')){
        alertMessage('Si confirmes el servei, indica la data real en què es va prestar.');
        field('operation_date').focus();return false;
      }
      if(mode==='BANK_DECLARED'){
        if(!value('receipt_date')){
          alertMessage('Indica la data en què es va rebre la transferència.');
          field('receipt_date').focus();return false;
        }
        if(exactHundredths(value('receipt_amount'),9,true)===null){
          alertMessage('Indica l’import real rebut per transferència (superior a 0 €, amb un màxim de dos decimals).');
          field('receipt_amount').focus();return false;
        }
      }
    }
    if(step===3){
      const totals=updateEditorTotals();
      if(!totals.valid){
        alertMessage('Revisa els conceptes: la quantitat i el preu han de ser positius, els imports han de quadrar en cèntims i el descompte no pot superar la base de formació.');
        return false;
      }
      if(value('receipt_mode')==='BANK_DECLARED'){
        const received=exactHundredths(value('receipt_amount'),9,true);
        if(received===null){
          showStep(2);alertMessage('Indica l’import real rebut per transferència abans de preparar la factura.');field('receipt_amount').focus();return false;
        }
        if(totals.total!==received){
          alertMessage('La transferència rebuda ('+euroCents(received)+') no coincideix amb el total de la factura ('+euroCents(totals.total)+'). Revisa els conceptes o torna al pas anterior per corregir l’import; si és un pagament parcial d’un servei ja prestat, emet sense registrar el moviment i després registra l’import real sobre la factura existent.');
          return false;
        }
      }
      if(addingContact){alertMessage('Desa o cancel·la el responsable nou abans de continuar.');return false;}
      if(value('receipt_mode')==='SIF_EXISTING'){
        alertMessage('Consulta el pagament existent. L’assignació requereix conciliació i acreditació del SIF; no es pot generar cap duplicat.');
        return false;
      }
    }
    return true;
  }
  async function callApi(action, payload) {
    const parkedIssueAction=issueParked&&['ISSUE_STATUS','CLOSE_ISSUE'].includes(action)
      &&issueDispatched&&typeof issueCommand==='string'&&payload?.command_id===issueCommand
      &&Object.keys(payload).length===1;
    if(issueParked&&!parkedIssueAction&&!['SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS','SELECT_ENROLLMENT_SCOPE',
      'CURRENT_ENTITY','LINKED_COLLECTION_RECENT','UC023_WORKSPACE_RECENT','UC004_WORKSPACE_RECENT',
      'SHARED_WORKSPACE_FISCAL_RECENT','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT','HISTORICAL_FISCAL_RECENT',
      'SPECIALIST_WORKSPACE_RECENT','EXTERNAL_TPV_WORKSPACE_CURRENT'].includes(action)){
      throw new Error('Recupera l’emissió pendent abans de continuar amb una altra operació.');
    }
    const response = await fetch(apiUrl, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({action, ...payload})
    });
    let data;
    try { data = await response.json(); } catch (_) { throw new Error('Resposta del servidor no disponible.'); }
    if (!response.ok || data.ok !== true) {
      const error=new Error(data.message || 'No s’ha pogut completar l’operació (' + response.status + ').');
      if(action==='PREVIEW_SIF'&&response.status===409&&data.reason_code==='BANK_REFERENCE_REVIEW_REQUIRED')
        error.bankReferenceConflict=true;
      throw error;
    }
    return data;
  }
  // Private external receipt: evidence, preview, confirmation and exact
  // recovery remain in the workspace, through its same-origin signed API.
  function appendExternalMailPreview(target,message){
    if(typeof message?.html!=='string'||typeof message.subject!=='string')return;
    const disclosure=node('details',null,'manual-viewer-card');
    disclosure.append(node('summary','Previsualitzar el correu de la factura'),node('p','Per a: '+message.to),
      node('p','Còpia interna: resguard.gestio@formacio.prisma.cat'),node('strong',message.subject),canonicalMailBody(message));
    target.append(disclosure);
  }
  function showExternalTpvResult(target,r,simple=false){
    target.replaceChildren();
    const statuses={AUTHORIZED:'Cobrament acreditat; falta emetre la factura',CONSUMED:'Cobrament ja utilitzat',RECONCILED:'Cobrament registrat a la factura original',ELIGIBLE:'Proposta acreditada',REGISTERED:'Cobrament original acreditat',PROJECTED:'Operació completada',REGISTERED_PENDING_PROJECTION:'Cobrament registrat; projecció pendent',HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW:'Assignacions pendents acreditades',HISTORICAL_RECEIPT_COMMITTED:'Assignacions recuperades',CORRECTION_PREVIEW:'Regularització acreditada',CORRECTION_COMMITTED:'Assignació econòmica regularitzada',REVIEW_REQUIRED:'Requereix regularització',MULTIFISCAL_ASSIGNMENTS_VERIFIED:'Repartiment multifiscal acreditat',ASSIGNMENTS_VERIFIED:'Assignacions acreditades'};
    target.append(node('h5',simple&&r.status==='PROJECTED'?'Cobrament registrat correctament':simple&&r.status==='ELIGIBLE'?'Cobrament preparat per registrar':statuses[r.status]||'Resultat de la comprovació'));
    if(r.billing?.name)target.append(node('p','Destinatari fiscal: '+r.billing.name));
    if(r.mail_to)target.append(node('p','Correu: '+r.mail_to));
    appendExternalMailPreview(target,r.mail_preview);
    if(r.total||r.amount)target.append(node('p','Import: '+euroText(r.total||r.amount)));
    if(r.uuid_payment&&!simple)target.append(node('p','Cobrament: '+r.uuid_payment,'manual-note'));
    for(const part of r.partitions||[]){
      const card=node('div',null,'manual-enrollment-member');
      card.append(node('strong',part.action==='SETTLE_EXISTING'?'Assignar a factura existent':'Emetre factura nova'));
      card.append(node('p',(part.billing?.name||part.recipient||'')+' · '+euroText(part.total)));
      if(part.idpag)card.append(node('p',part.kind+' · IDPAG '+part.idpag,'manual-note'));
      if(part.uuid_factura)card.append(node('p',part.uuid_factura,'manual-note'));
      if(part.mail_to)card.append(node('p','Correu: '+part.mail_to,'manual-note'));
      appendExternalMailPreview(card,part.mail_preview);
      for(const line of part.lines||[])card.append(node('p',line.concept+' · '+euroText(line.total)));
      target.append(card);
    }
    for(const line of r.lines||[])target.append(node('p',line.concept+' · '+euroText(line.total)));
    for(const a of r.allocations||[])target.append(node('p',(a.invoice||(simple?'Factura':a.uuid_factura)||'Factura')+' · '+(a.before!==undefined?euroText(a.before)+' → ':'')+euroText(a.amount||((a.amount_cents||0)/100).toFixed(2))+(a.compatible===false?' · Assignació incompatible':'')));
    const presented=new Set();
    if(simple)for(const invoice of r.fiscal_results||[]){
      if(!validFiscalUuid(invoice.uuid_factura)||typeof invoice.num_visible!=='string')continue;
      presented.add(invoice.uuid_factura);
      const item=node('section',null,'manual-enrollment-member');
      appendFiscalResultSummary(item,invoice,r.new_invoices?.includes(invoice.uuid_factura)?'Factura emesa':'Factura original');
      const link=node('a','Veure factura','manual-button manual-outline');
      link.href=invoiceViewUrl(invoice.uuid_factura);link.target='_blank';link.rel='noopener noreferrer';
      item.append(link);appendLinkedDocument(item,{...invoice,payment_registered:false});
      const mailLabels={PENDING:'A la cua',SENDING:'En enviament',SENT:'Acceptat pel servidor de correu',FAILED:'Incidència; cal revisar',REVIEW:'Cal revisar',CANCELLED:'Cancel·lat'};
      if(invoice.primary_mail_status)item.append(node('p','Correu de factura: '+(mailLabels[invoice.primary_mail_status]||'Pendent de verificar')));
      if(invoice.copy_mail_status)item.append(node('p','Còpia interna: '+(mailLabels[invoice.copy_mail_status]||'Pendent de verificar')));
      target.append(item);
    }
    for(const uuid of new Set([...(r.invoices||[]),r.uuid_factura].filter(Boolean))){if(!validFiscalUuid(uuid)||presented.has(uuid))continue;const link=node('a',simple?'Obrir factura':'Obrir factura '+uuid,'manual-button manual-outline');link.href=invoiceViewUrl(uuid);link.target='_blank';link.rel='noopener noreferrer';target.append(link);}
    if(simple&&r.mail?.status==='PENDING_RECOVERY')target.append(node('p','El cobrament consta; cal recuperar la preparació del correu.','manual-alert'));
    if(r.resolution==='RECTIFICATION_OR_ECONOMIC_CORRECTION_REQUIRED')target.append(node('p','Hi ha assignacions existents incompatibles. No s’han mogut diners ni rectificat cap document.','manual-alert'));
    if(r.execution_available===false)target.append(node('p','Consulta disponible. El terminal d’escriptura no està habilitat.','manual-note'));
    if(r.status==='PROJECTED'||r.status==='RECONCILED'||r.status==='HISTORICAL_RECEIPT_COMMITTED'||r.status==='CORRECTION_COMMITTED')target.append(node('p','No s’ha fet cap càrrec nou. Actualitza la cerca per veure l’estat econòmic vigent.','manual-note'));
  }
  function appendExternalReportRefresh(target,r,token,mode){
    if(!['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT_EXISTING'].includes(mode)
        ||!['PROJECTED','RECONCILED'].includes(r.status)||r.pending||!token)return;
    const refresh=node('button','Actualitzar estat del PDF i del correu','manual-button manual-outline');refresh.type='button';
    refresh.addEventListener('click',async()=>{
      if(refresh.disabled||linkedDispatching)return;
      refresh.disabled=true;
      try{
        const result=await callApi('EXTERNAL_TPV_WORKSPACE_STATUS',{token});
        if(!target.isConnected)return;
        showExternalTpvResult(target,result,true);appendExternalReportRefresh(target,result,token,mode);
      }catch(e){if(target.contains(refresh)){target.append(node('p',e.message,'manual-alert'));refresh.disabled=false;}}
    });
    target.append(refresh);
  }
  function externalTpvPending(target,pending,valid=()=>true){
    const group=node('div',null,'manual-route-card');
    group.append(node('strong','Cobrament TPV enviat: '+pending.order),node('p','Consulta o recupera exactament la mateixa operació. No preparis un altre cobrament.','manual-note'));
    const output=node('div'),status=node('button','Comprovar resultat','manual-button manual-outline'),retry=node('button','Recuperar la mateixa operació','manual-button');
    status.type=retry.type='button';group.append(status,retry,output);target.append(group);
    async function run(action){
      if(!valid()||status.disabled)return;status.disabled=retry.disabled=true;
      try{
        const r=await callApi(action,{token:pending.token});
        if(!valid())return;showExternalTpvResult(output,r,String(pending.mode||'').startsWith('REPORT_'));
        if(!r.pending){status.hidden=retry.hidden=true;appendExternalReportRefresh(output,r,pending.token,pending.mode);loadLinkedHistory();}
      }catch(e){if(valid())output.replaceChildren(node('p',e.message,'manual-alert'));}
      finally{status.disabled=retry.disabled=false;}
    }
    status.addEventListener('click',()=>run('EXTERNAL_TPV_WORKSPACE_STATUS'));
    retry.addEventListener('click',()=>run('EXTERNAL_TPV_WORKSPACE_APPLY'));
  }
  function validReportReceipt(receipt){
    return /^[A-Za-z0-9]{1,32}$/.test(receipt.reference)&&/^\d{4}-\d{2}-\d{2}$/.test(receipt.date)
      &&exactHundredths(receipt.amount,9,true)!==null;
  }
  function matchesReportHandoff(receipt){
    return !tpvHandoff?.report_available||(receipt.reference===tpvHandoff.order&&receipt.date===tpvHandoff.date
      &&exactHundredths(receipt.amount,9,true)===exactHundredths(tpvHandoff.amount,9,true));
  }
  // The actual bank evidence is recovered by the server, not from these inputs.
  function appendReportReceiptFields(target,current,prepare){
    const fields=node('div',null,'manual-grid'),result=node('div',null,'manual-subsection');
    result.setAttribute('aria-live','polite');
    function input(label,type,initial){
      const l=node('label',label),f=node('input');f.type=type;f.value=initial||'';l.append(f);fields.append(l);return f;
    }
    const order=input('Número de comanda (DS_ORDER)','text',tpvHandoff?.order);
    const date=input('Data del cobrament','date',tpvHandoff?.date);
    const amount=input('Import cobrat (€)','text',tpvHandoff?.amount);amount.inputMode='decimal';
    const button=node('button','Preparar el registre del TPV','manual-button');button.type='button';
    let revision=0;
    fields.addEventListener('input',()=>{revision++;result.replaceChildren();});
    button.addEventListener('click',()=>{
      if(!current()||linkedDispatching)return;
      const receipt={reference:order.value.trim(),date:date.value,amount:amount.value.trim()};
      result.replaceChildren();
      if(!validReportReceipt(receipt)||!matchesReportHandoff(receipt)){
        result.append(node('p','Indica el DS_ORDER, la data i l’import exactes del cobrament del CSV.','manual-alert'));return;
      }
      const generation=++revision;
      prepare(result,receipt,()=>current()&&generation===revision,locked=>{
        for(const field of [order,date,amount,button])field.disabled=locked;
      });
    });
    target.append(node('p','Analitza primer el CSV original de Redsys. No es farà cap càrrec nou.','manual-note'),fields,button,result);
  }
  // Ordinary external TPV: the analyzed original bank report is retained
  // on the server. Only the three visible receipt fields enter the request.
  function appendReportTpvRegistration(target,context,scope,collection,current,options=null){
    const card=node('div',null,'manual-route-card'),output=node('div');
    card.append(node('strong',options?.mode==='REPORT_INDEPENDENT'?'Acreditar el cobrament abans d’emetre la factura':'Registrar el cobrament TPV que falta'),
      node('p',collection.reference+' · '+collection.date+' · '+euroText(collection.amount)),
      node('p','Utilitza el CSV original de Redsys analitzat per acreditar el cobrament. No es farà cap càrrec nou.','manual-note'));
    const choices=node('div',null,'manual-grid');card.append(choices);
    function control(label,type='text',initial=''){
      const l=node('label',label),f=node('input');f.type=type;f.value=initial;l.append(f);choices.append(l);return f;
    }
    function selector(label,entries){
      const l=node('label',label),f=node('select');for(const [v,t] of entries){const o=node('option',t);o.value=v;f.append(o);}l.append(f);choices.append(l);return f;
    }
    let reportMode='REPORT_LINKED',getChoice=()=>null;
    if(options?.mode==='REPORT_INDEPENDENT'||options?.mode==='REPORT_INDEPENDENT_EXISTING'){
      reportMode=options.mode;getChoice=()=>options.choice;
    }else if(options&&options.mode!=='REPORT_LINKED'){
      const invoices=(options.invoices||[]).filter(inv=>validFiscalUuid(inv.uuid_factura)&&inv.invoice_status==='ISSUED'&&['PENDING','UNPAID','PARTIAL'].includes(inv.payment_status));
      const destinations=[...(options.first?[['FIRST','Emetre la factura que falta']]:[]),...invoices.map(inv=>[inv.uuid_factura,'Factura '+(inv.num_visible||inv.number)])];
      if(!destinations.length){card.append(node('p','No hi ha una factura o operació compatible per registrar aquest rebut.','manual-alert'));target.append(card);return;}
      const destination=selector('Destinació del cobrament',destinations);
      const shared=['PACK','GRUP'].includes(scope.kind),firstFields=node('div',null,'manual-grid');choices.append(firstFields);
      const extra=node('div',null,'manual-grid');choices.append(extra);
      let billing={},delivery,family,parts=[];
      function add(parent,label,type='text',initial=''){
        const l=node('label',label),f=node('input');f.type=type;f.value=initial;l.append(f);parent.append(l);return f;
      }
      function rebuild(){
        firstFields.replaceChildren();extra.replaceChildren();billing={};parts=[];
        const first=destination.value==='FIRST';reportMode=first?'REPORT_FIRST':'REPORT_INVOICE';
        if(first){
          family=scope.kind==='USOC'?options.family:scope.kind;
          if(shared)billing.province=add(firstFields,'Província fiscal original','text',originalProvince(scope));
          else for(const [key,label] of Object.entries({name:'Nom o raó social',nif:'NIF',address:'Adreça',cp:'Codi postal',city:'Població',province:'Província',country:'País (ISO)',email:'Correu fiscal'}))
            billing[key]=add(firstFields,label,key==='email'?'email':'text',key==='country'?'ES':'');
          if(!shared)bindFiscalProvince(billing);
          const l=node('label','Enviar factura a'),f=node('select');
          for(const [v,t] of [['CONTACT','Destinatari habitual'],['GESTIO','Gestió']]){const opt=node('option',t);opt.value=v;f.append(opt);}l.append(f);firstFields.append(l);delivery=f;
        }
        if(shared){
          extra.append(node('p','Si és un cobrament parcial, indica l’import real que correspon a cada participant. Si és el total pendent, deixa-ho en blanc.','manual-note'));
          for(const member of scope.members||[]){
            const id=Number(member.enrollment_id); if(!Number.isSafeInteger(id)||id<1)continue;
            const key=first?'M:'+id:destination.value+'/'+id;
            const f=add(extra,(member.name||member.student||member.title||'Inscripció '+id)+' · Import (€)');f.inputMode='decimal';parts.push([key,f]);
          }
        }
        getChoice=()=>{
          const split={};
          for(const [key,f] of parts)if(f.value.trim()){
            const n=exactHundredths(f.value,9,true);if(n===null)throw new Error('Revisa els imports del repartiment.');split[key]=Number(n);
          }
          if(!first)return {invoice_uuid:destination.value,split:Object.keys(split).length?split:[]};
          const b=Object.fromEntries(Object.entries(billing).map(([k,f])=>[k,f.value.trim()]));
          return {family,billing:shared?{mode:'ORIGINAL',province:b.province}:b,delivery:delivery.value,split:Object.keys(split).length?split:[]};
        };
      }
      destination.addEventListener('change',rebuild);rebuild();
    }
    const analyzer=node('a','Obrir l’Analitzador TPV','manual-button manual-outline');
    analyzer.href='/facturacio/analitzador-tpv/';analyzer.target='_blank';analyzer.rel='noopener noreferrer';
    const label=node('label',null,'manual-check'),check=node('input');check.type='checkbox';
    label.append(check,node('span','Confirmo que el CSV correspon al comerç de PrisMa, que el cobrament està liquidat, sense devolució, i correspon a l’operació seleccionada.'+(reportMode==='REPORT_INDEPENDENT'?' Confirmo que no existeix cap factura ni proposta fiscal original.':'')));
    const verify=node('button','Comprovar dades del registre','manual-button');verify.type='button';verify.disabled=true;
    card.append(analyzer,label,verify,output);target.append(card);
    let running=false, version=0;
    choices.addEventListener('input',()=>{version++;output.replaceChildren();});
    choices.addEventListener('change',()=>{version++;output.replaceChildren();});
    check.addEventListener('change',()=>{verify.disabled=!check.checked||running;output.replaceChildren();});
    verify.addEventListener('click',async()=>{
      if(!current()||running||!check.checked)return;
      const generation=++version;running=true;verify.disabled=true;check.disabled=true;output.replaceChildren(node('p','Comprovant l’original i el saldo…'));
      const normalized=exactHundredths(collection.amount,9,true);
      if(normalized===null){output.replaceChildren(node('p','Import no vàlid.','manual-alert'));running=false;verify.disabled=false;check.disabled=false;return;}
      const amount=(Number(normalized)/100).toFixed(2);
      try{
        const choice=getChoice();
        const proof={ds_order:collection.reference,date:collection.date,amount,confirmed:true};
        const r=await callApi('EXTERNAL_TPV_WORKSPACE_PREVIEW',{context,mode:reportMode,
          proof:choice===null?proof:{...proof,choice}});
        if(!current()||generation!==version)return;showExternalTpvResult(output,r,true);
        if(['AUTHORIZED','RECONCILED'].includes(r.status)&&options?.onComplete){options.lock?.(true);options.onComplete();return;}
        if(!r.token)return;
        const apply=node('button','Confirmar registre del cobrament','manual-button');apply.type='button';output.append(apply);
        apply.addEventListener('click',async()=>{
          if(!current()||running||linkedDispatching||!check.checked||!apply.isConnected||generation!==version)return;
          running=true;linkedDispatching=true;apply.disabled=true;check.disabled=true;verify.disabled=true;
          for(const control of choices.querySelectorAll('input,select'))control.disabled=true;
          options?.lock?.(true);
          updateCollectionControls();
          try{
            const done=await callApi('EXTERNAL_TPV_WORKSPACE_APPLY',{token:r.token});
            showExternalTpvResult(output,done,true);
            if(done.pending)externalTpvPending(output,done.pending);
            else appendExternalReportRefresh(output,done,r.token,reportMode);
            if(['PROJECTED','RECONCILED'].includes(done.status)&&!done.pending&&done.uuid_factura)markLinkedStage(output,5);
            if(['AUTHORIZED','RECONCILED','PROJECTED'].includes(done.status)&&!done.pending&&options?.onComplete)options.onComplete();
            if(done.status==='PROJECTED'&&reportMode==='REPORT_LINKED'){
              recentExternalReceipt={scopeKey:scope.key,order:collection.reference,date:collection.date,amount};
              const next=node('button','Continuar amb la factura','manual-button');next.type='button';output.append(next);
              next.addEventListener('click',async()=>{
                if(linkedDispatching)return;
                await searchEnrollments('EXISTING');
                const found=Array.from(enrollmentList.querySelectorAll('[data-scope-key]')).some(x=>x.dataset.scopeKey===scope.key);
                if(found)await selectEnrollment(scope.key,true);
              });
            }
          }catch(e){output.replaceChildren(node('p',e.message,'manual-alert'));externalTpvPending(output,{token:r.token,order:collection.reference,mode:reportMode});}
          finally{running=false;linkedDispatching=false;updateCollectionControls();loadLinkedHistory();}
        });
      }catch(e){if(current())output.replaceChildren(node('p',e.message,'manual-alert'));}
      finally{running=false;verify.disabled=!check.checked;check.disabled=false;}
    });
  }
  function externalRecoveryControl(context,order,current,selection,declared={}){
    const box=node('div',null,'manual-route-card'),start=node('button','Revisió avançada de cobraments TPV','manual-button manual-outline');
    start.type='button';const body=node('div');body.hidden=true;box.append(start,body);
    function control(parent,caption,type='text',initial=''){
      const label=node('label',caption),f=node('input');f.type=type;if(type!=='checkbox')f.value=String(initial??'');label.append(f);parent.append(label);return f;
    }
    function select(parent,caption,items){const l=node('label',caption),f=node('select');for(const [v,t] of items){const o=node('option',t);o.value=v;f.append(o);}l.append(f);parent.append(l);return f;}
    start.addEventListener('click',async()=>{
      if(!current())return;body.hidden=!body.hidden;if(body.hidden)return;
      body.replaceChildren();start.disabled=true;
      try{const r=await callApi('EXTERNAL_TPV_WORKSPACE_CURRENT',{});if(!current())return;if(r.pending){externalTpvPending(body,r.pending,current);return;}}
      catch(e){if(current())body.replaceChildren(node('p',e.message,'manual-alert'));return;}
      finally{start.disabled=false;}
      if(!current())return;
      const group=['PACK','GRUP'].includes(selection.kind),special=!!context.kind,anchor=Number(special?context.id:selection.root_id||selection.members?.[0]?.enrollment_id||0),defaults=Number(selection.idpag||0);
      const opts=[['REVIEW','Consultar cobrament i assignacions'],...(special?[]:[['ASSIGN','Recuperar assignacions que falten']]),...(!special&&!group?[['CORRECT','Regularitzar assignacions migrades errònies']]:[]),...(group||special?[['INVOICE','Registrar el TPV sobre una factura existent']]:[]),[group||special?'FIRST':'LINKED',group||special?'Registrar el TPV i emetre la factura que falta':'Registrar un TPV extern ja cobrat']];
      const mode=select(body,'Què vols fer?',opts);
      const fields=node('div',null,'manual-enrollment-member'),preview=node('button','Comprovar evidència','manual-button'),result=node('div');preview.type='button';body.append(fields,preview,result);
      let getProof,revision=0;
      function rebuild(){
        ++revision;fields.replaceChildren();result.replaceChildren();
        const kind=mode.value==='FIRST'?(special&&context.kind==='USOC'?select(fields,'Cobrament USOC',[['USOC_STUDENT','Quota de l’alumne'],['USOC_ENTITY','Finançament de l’entitat']]):null):null;
        const idpag=mode.value==='FIRST'||mode.value==='LINKED'?control(fields,'IDPAG','number',context.kind==='REGAL'?0:defaults||''):null;
        if(idpag&&context.kind==='REGAL')idpag.readOnly=true;
        const vals={};
        if(['FIRST','LINKED','INVOICE'].includes(mode.value)){
          for(const [key,label,val] of [['recipient_nif','NIF fiscal acreditat',''],['operation_reference','Referència comercial acreditada',''],['amount','Import cobrat (€)',declared.amount?.value||''],['movement_date','Data i hora del cobrament (AAAA-MM-DD HH:MM:SS)',declared.date?.value||''],['merchant_code','Codi de comerç Redsys',''],['terminal','Terminal',''],['bank_reference','Referència bancària única',''],['bank_hash','SHA-256 del justificant bancari',''],['commercial_hash','SHA-256 de la prova comercial',''],['verified_at','Data i hora de la verificació (UTC)','']])vals[key]=control(fields,label,'text',val);
          vals.bank_settled=control(fields,'He verificat que el rebut està liquidat, sense devolució.','checkbox');
          vals.commercial_confirmed=control(fields,'He verificat la vinculació del rebut, el pagador i tots els destinataris.','checkbox');
        }
        let payerType,payerHash,recipientMode,operationUuid,delivery,billingFields={},splitInput,invoiceUuid,otherFamilies;
        if(mode.value==='INVOICE'){
          invoiceUuid=control(fields,'UUID de la factura existent');payerType=select(fields,'Pagador acreditat',[['PERSON','Persona'],['ENTITY','Entitat']]);payerHash=control(fields,'SHA-256 del document acreditat del pagador');
          if(group)splitInput=control(fields,'Repartiment parcial (ID inscripció:import en euros, separat per comes)');
        }
        if(mode.value==='FIRST'){
          payerType=select(fields,'Pagador acreditat',[['PERSON','Persona'],['ENTITY','Entitat']]);payerHash=control(fields,'SHA-256 del document acreditat del pagador');
          if(group){
            recipientMode=select(fields,'Destinataris fiscals',[['ORIGINAL','Un destinatari original'],['MULTIFISCAL','Diversos destinataris de la mateixa compra'],['CROSS_FAMILY','Un cobrament de diversos expedients i quotes']]);
            operationUuid=control(fields,'UUID de l’operació SIF (opcional, si hi ha diversos destinataris)');
            billingFields.province=control(fields,'Província fiscal original');
            billingFields.province.value=originalProvince(selection);
            otherFamilies=control(fields,'Altres expedients (PACK, GRUP, CURS, USOC_STUDENT o USOC_ENTITY : IDPAG; REGAL : ID regal)');
            const toggle=()=>{otherFamilies.parentElement.hidden=recipientMode.value!=='CROSS_FAMILY';operationUuid.parentElement.hidden=recipientMode.value!=='MULTIFISCAL';billingFields.province.parentElement.hidden=recipientMode.value!=='ORIGINAL';};recipientMode.addEventListener('change',toggle);toggle();
            splitInput=control(fields,'Repartiment acreditat: ID inscripció:euros, G:ID regal:euros, U:IDPAG entitat USOC:euros','text','');
          }else{
            for(const [key,label] of Object.entries({name:'Nom o raó social',nif:'NIF',address:'Adreça',cp:'Codi postal',city:'Població',province:'Província',country:'País (ISO)',email:'Correu fiscal'}))
              billingFields[key]=control(fields,label,key==='email'?'email':'text',key==='country'?'ES':'');
            bindFiscalProvince(billingFields);
          }
          delivery=select(fields,'Enviar la factura a',[['CONTACT','Destinatari habitual'],['GESTIO','Gestió']]);
        }
        getProof=()=>{
          const ds=order.value.trim();if(!/^[0-9]{4}[A-Za-z0-9]{0,8}$/.test(ds))throw new Error('Indica el DS_ORDER original.');
          if(mode.value==='REVIEW')return {order:ds};
          if(!Number.isInteger(anchor)||anchor<1)throw new Error('Torna a seleccionar l’operació.');
          if(['ASSIGN','CORRECT'].includes(mode.value))return {order:ds,anchor};
          const p={ds_order:ds};for(const [key,f] of Object.entries(vals))p[key]=f.type==='checkbox'?f.checked:f.value.trim();
          p.amount=p.amount.replace(',','.');if(/^\d+$/.test(p.amount))p.amount+='.00';if(/^\d+\.\d$/.test(p.amount))p.amount+='0';
          if(!p.bank_settled||!p.commercial_confirmed)throw new Error('Confirma la prova bancària i comercial.');
          if(mode.value==='INVOICE'){
            const uid=invoiceUuid.value.trim();if(!validFiscalUuid(uid))throw new Error('Indica la factura existent.');
            const split={};if(splitInput?.value.trim())for(const item of splitInput.value.split(',')){
              const m=item.trim().match(/^(\d+):(\d+)(?:\.(\d{1,2}))?$/);if(!m||split[uid+'/'+m[1]])throw new Error('Repartiment no vàlid.');
              const n=Number(m[2])*100+Number((m[3]||'').padEnd(2,'0'));if(!Number.isSafeInteger(n)||n<=0)throw new Error('Import no vàlid.');
              split[uid+'/'+m[1]]=n;
            }
            return {...p,invoice_uuid:uid,payer_type:payerType.value,payer_hash:payerHash.value.trim(),split};
          }
          const pag=Number(idpag.value);if(!Number.isInteger(pag)||pag<0||(context.kind!=='REGAL'&&pag===0))throw new Error('Indica l’IDPAG original.');
          if(mode.value==='LINKED')return {...p,inscription_id:anchor,idpag:pag};
          const k=kind?kind.value:selection.kind;let billing,split={};
          if(group){
            billing=recipientMode.value==='MULTIFISCAL'?{mode:'MULTIFISCAL',uuid_operation:operationUuid.value.trim()}:{mode:'ORIGINAL',province:billingFields.province.value.trim()};
            if(recipientMode.value==='CROSS_FAMILY'){
              const families=[{kind:k,idpag:pag}],seen=new Set(['P:'+pag]);
              for(const token of otherFamilies.value.split(',')){const match=token.trim().toUpperCase().match(/^(PACK|GRUP|CURS|USOC_STUDENT|USOC_ENTITY|REGAL):([1-9]\d{0,9})$/);if(!match||seen.has((match[1]==='REGAL'?'G:':'P:')+match[2]))throw new Error('Indica expedients diferents. Exemple: PACK:123, CURS:456');seen.add((match[1]==='REGAL'?'G:':'P:')+match[2]);families.push({kind:match[1],idpag:Number(match[2])});}
              billing={mode:'CROSS_FAMILY',families};
              p.operation_reference=families.map(f=>f.kind+':'+f.idpag).sort().join('|');if(p.operation_reference.length>80)throw new Error('La referència conjunta supera 80 caràcters. Cal revisar l’evidència comercial.');
            }
            if(splitInput.value.trim())for(const item of splitInput.value.split(',')){
              const m=item.trim().toUpperCase().match(/^(?:(M|G|U):)?(\d+):(\d+)(?:\.(\d{1,2}))?$/);const key=m?(m[1]||'M')+':'+m[2]:null;if(!m||split[key]||(m[1]&&m[1]!=='M'&&recipientMode.value!=='CROSS_FAMILY'))throw new Error('Repartiment no vàlid. Exemple: 123:60.00, G:124:40.00');
              const cents=Number(m[3])*100+Number((m[4]||'').padEnd(2,'0'));if(!Number.isSafeInteger(cents)||cents<=0)throw new Error('Import de repartiment no vàlid.');
              split[key]=cents;
            }
          }else billing=Object.fromEntries(Object.entries(billingFields).map(([k,f])=>[k,f.value.trim()]));
          return {kind:k,anchor,idpag:pag,billing,delivery:delivery.value,...p,payer_type:payerType.value,payer_hash:payerHash.value.trim(),split};
        };
      }
      mode.addEventListener('change',rebuild);fields.addEventListener('input',()=>{revision++;result.replaceChildren();});
      fields.addEventListener('change',()=>{revision++;result.replaceChildren();});order.addEventListener('input',()=>{revision++;result.replaceChildren();});
      rebuild();
      preview.addEventListener('click',async()=>{
        if(!current()||preview.disabled)return;const gen=++revision;preview.disabled=true;result.replaceChildren();
        try{
          const proof=getProof(),r=await callApi('EXTERNAL_TPV_WORKSPACE_PREVIEW',{context,mode:mode.value,proof});
          if(!current()||gen!==revision)return;showExternalTpvResult(result,r);
          if(typeof r.token!=='string')return;
          const confirm=control(result,'Confirmo la proposta acreditada i el registre del cobrament ja efectuat.','checkbox');
          const apply=node('button',mode.value==='ASSIGN'?'Recuperar assignacions':mode.value==='CORRECT'?'Confirmar regularització':'Confirmar operació','manual-button');apply.type='button';apply.disabled=true;result.append(apply);
          confirm.addEventListener('change',()=>{apply.disabled=!confirm.checked;});
          apply.addEventListener('click',async()=>{
            if(!current()||gen!==revision||!confirm.checked||apply.disabled)return;
            apply.disabled=preview.disabled=true;mode.disabled=true;linkedDispatching=true;
            try{const done=await callApi('EXTERNAL_TPV_WORKSPACE_APPLY',{token:r.token});showExternalTpvResult(result,done);if(done.pending)externalTpvPending(result,done.pending);}
            catch(e){result.replaceChildren(node('p',e.message,'manual-alert'));externalTpvPending(result,{token:r.token,order:proof.ds_order||proof.order});}
            finally{linkedDispatching=false;loadLinkedHistory();}
          });
        }catch(e){if(current()&&gen===revision)result.replaceChildren(node('p',e.message,'manual-alert'));}
        finally{preview.disabled=false;}
      });
    });
    return box;
  }
  function setForm(name, supplied) {
    const el = field(name);
    if (el) el.value = supplied === null || supplied === undefined ? '' : String(supplied);
  }
  let independentProvince=null;
  function syncFiscalDefaults(infer=true){
    const country=value('country').toUpperCase(),idType=value('id_type'),issuer=field('id_country');
    if(idType==='NIF'){issuer.value='ES';issuer.readOnly=true;}else{if(infer&&issuer.readOnly)issuer.value='';issuer.readOnly=false;}
    if(!independentProvince)independentProvince=bindFiscalProvince({cp:field('cp'),country:field('country'),province:field('province')});
    else if(infer)independentProvince.update();
  }
  function newEntity() {
    if (entityPendingRequest || entityRecoveryPending) {
      alertMessage('Hi ha una alta o edició d’entitat pendent de conciliació. Recupera la mateixa comanda abans de començar una fitxa nova.');
      return;
    }
    selectedEntity = null;
    savedContacts=[];additionalContactsAvailable=false;addingContact=false;chosenContactIndex=0;syncContactControls();
    selectedRevision = null;
    entityCommand = null;
    for (const key of ['name','nif','address','cp','city','province','contact_name',
                       'contact_surname','contact_email','id_country']) setForm(key, '');
    setForm('country','ES');
    setForm('id_type','NIF');independentProvince?.reset();syncFiscalDefaults();
    document.getElementById('manual-entity-state').textContent =
      'Entitat nova en preparació. Les dades encara no es desaran a la fitxa.';
    resultBox.replaceChildren();
  }
  function applySavedEntity(p) {
    if (!p || !Number.isInteger(p.entity_id) || p.entity_id < 1
        || typeof p.revision !== 'string' || !/^[a-f0-9]{64}$/.test(p.revision)
        || !p.billing || typeof p.billing !== 'object') {
      throw new Error('La resposta de la fitxa fiscal desada no és vàlida.');
    }
    selectedEntity = p.entity_id;
    selectedRevision = p.revision;
    for (const key of ['name','nif','address','cp','city','province','country','id_type','id_country']) {
      setForm(key, p.billing[key]);
    }
    const legacyProvince=!value('province')&&value('country').toUpperCase()==='ES'&&value('id_type')==='NIF';
    if(legacyProvince&&p.province_suggestion)setForm('province',p.province_suggestion);
    independentProvince?.reset(legacyProvince?String(p.province_suggestion||''):'');
    syncFiscalDefaults(legacyProvince);
    // Always show the canonical NIF and contact as read from Intranet,
    // not the unnormalized values that were submitted before the COMMIT.
    savedContacts=Array.isArray(p.contacts)?p.contacts:(p.contact?[{...p.contact,primary:true}]:[]);
    additionalContactsAvailable=p.additional_contacts_available===true;
    chosenContactIndex=0;addingContact=false;
    setContactFields(savedContacts[0]||p.contact);
    syncContactControls();
    document.getElementById('manual-entity-state').textContent =
      'Entitat #' + selectedEntity + ' seleccionada. '+(legacyProvince?'La fitxa no té província desada: revisa la proposta i confirma expressament la província per a aquesta factura. No es modifica la fitxa.':'Revisa i confirma la província, el país i el NIF.');
    resultBox.replaceChildren();
  }
  function setContactFields(c){
    setForm('contact_name',c?.name||'');setForm('contact_surname',c?.surname||'');setForm('contact_email',c?.email||'');
  }
  function syncContactControls(){
    const area=document.getElementById('manual-contact-selector'),select=document.getElementById('manual-responsible');
    const writable=root.dataset.entityWriteEnabled==='1';
    area.hidden=selectedEntity===null;
    select.replaceChildren();
    for(const [index,c] of savedContacts.entries())select.add(new Option([c.name,c.surname,c.email].filter(Boolean).join(' · ')+(c.primary?' (principal)':''),String(index)));
    if(savedContacts.length===0)select.add(new Option('Cap responsable desat',''));
    select.value=savedContacts.length?String(chosenContactIndex):'';
    select.disabled=addingContact||!!entityPendingRequest||savedContacts.length===0;
    document.getElementById('manual-add-contact').disabled=!(writable&&additionalContactsAvailable&&selectedEntity!==null&&!addingContact&&!entityPendingRequest);
    document.getElementById('manual-contact-add-actions').hidden=!addingContact;
    const secondary=savedContacts[chosenContactIndex]?.primary===false;
    for(const f of ['contact_name','contact_surname','contact_email'])field(f).readOnly=secondary&&!addingContact;
    document.getElementById('manual-save-entity').disabled=!writable||addingContact||secondary;
    document.getElementById('manual-save-contact').disabled=!writable;
    document.getElementById('manual-contact-availability').textContent=!additionalContactsAvailable&&selectedEntity!==null
      ?'La consulta de responsables complementaris no està disponible. Cal la migració i permisos SELECT.'
      :secondary&&!addingContact?'Responsable complementari desat. Per modificar la fitxa fiscal, selecciona el principal.'
      :'';
  }
  function selectResponsible(index) {
    if(busy||addingContact||entityPendingRequest||!savedContacts[index])return;
    chosenContactIndex=index;setContactFields(savedContacts[index]);syncContactControls();
    preview=null;sifPreview=null;issueCommand=null;entityCommand=null;clearReceiptLookup();
  }
  function startAdditionalContact(){
    if(busy||entityPendingRequest||entityRecoveryPending||!additionalContactsAvailable||root.dataset.entityWriteEnabled!=='1'||selectedEntity===null)return;
    addingContact=true;setContactFields(null);syncContactControls();field('contact_name').focus();
    preview=null;sifPreview=null;issueCommand=null;entityCommand=null;
  }
  function cancelAdditionalContact(){
    if(busy||entityPendingRequest)return;
    addingContact=false;setContactFields(savedContacts[chosenContactIndex]);syncContactControls();
    preview=null;sifPreview=null;issueCommand=null;entityCommand=null;
  }
  async function loadEntity(id) {
    if (busy) return;
    if (entityPendingRequest || entityRecoveryPending) {
      alertMessage('Cal conciliar primer l’alta o edició anterior abans de seleccionar una altra entitat.');
      return;
    }
    busy = true;
    try {
      const res = await callApi('DETAIL_ENTITY', {entity_id:id});
      applySavedEntity(res.proposal);
      entityCommand = null;
    } catch (error) { alertMessage(error.message); }
    finally { busy = false; }
  }
  async function searchEntity() {
    if (busy) return;
    const term = String(document.getElementById('manual-search-term').value).trim();
    if (term.length < 2) return alertMessage('Escriu com a mínim dues lletres per cercar.');
    busy = true;
    try {
      const res = await callApi('SEARCH_ENTITY', {term});
      resultBox.replaceChildren();
      if (!res.entities.length) {
        resultBox.appendChild(node('p','No s’han trobat entitats.','manual-note'));
      }
      for (const e of res.entities) {
        const button = node('button',null,'manual-entity-item');
        button.append(node('strong',[e.name,e.nif].filter(Boolean).join(' · ')),node('small',[e.address,e.city,e.responsible_name?'Responsable: '+e.responsible_name:null,'ID '+e.id].filter(Boolean).join(' · ')));
        button.type='button';
        button.addEventListener('click', () => loadEntity(e.id));
        resultBox.appendChild(button);
      }
      alertMessage('');
    } catch (error) { alertMessage(error.message); }
    finally { busy = false; }
  }


  async function saveEntity() {
    if (busy || root.dataset.entityWriteEnabled !== '1') return;
    if(!entityPendingRequest&&!addingContact&&savedContacts[chosenContactIndex]?.primary===false)return;
    if (entityRecoveryPending && !entityPendingRequest) {
      alertMessage('Després de la recàrrega només queda l’identificador opac al servidor: consulta l’auditoria, no generis una altra alta.');
      return;
    }
    if (!entityPendingRequest) {
      for (const required of (addingContact?[]:['name','nif','address','cp','city','province','country'])) {
        const input=field(required);
        if(!input.checkValidity()){input.reportValidity();return;}
      }
      for (const required of ['contact_name','contact_surname','contact_email']) {
        if(!value(required)){alertMessage('Per desar l’entitat, completa el contacte responsable.');return;}
      }
      const data=collectDraft();
      if(addingContact&&savedContacts.some(c=>c.email.toLowerCase()===data.contact.email.toLowerCase())){
        alertMessage('Aquest correu ja correspon a un responsable desat. Selecciona’l de la llista.');return;
      }
      if(!field('contact_email').checkValidity()){field('contact_email').reportValidity();return;}
      const action=addingContact?'ADD_ENTITY_CONTACT':selectedEntity===null?'CREATE_ENTITY':'UPDATE_ENTITY';
      if(!entityCommand) {
        if(!globalThis.crypto || typeof globalThis.crypto.randomUUID !== 'function'){
          alertMessage('No es pot generar un identificador segur d’operació.');return;
        }
        entityCommand=globalThis.crypto.randomUUID();
      }
      // Freeze ALL original inputs before sending. Replays after an
      // uncertain ACK must not create another entity or change the command.
      entityPendingRequest={
        action,command_id:entityCommand,entity_id:selectedEntity,
        expected_revision:selectedRevision,billing:addingContact?{}:data.billing,contact:data.contact
      };
    }
    busy=true;
    const button=document.getElementById(entityPendingRequest.action==='ADD_ENTITY_CONTACT'?'manual-save-contact':'manual-save-entity');
    button.disabled=true;syncContactControls();button.disabled=true;
    try {
      const {action,...originalPayload}=entityPendingRequest;
      const response=await callApi(action,originalPayload);
      if (!Number.isInteger(response.entity_id)
          || typeof response.revision !== 'string'
          || !/^[a-f0-9]{64}$/.test(response.revision)) {
        throw new Error('No s’ha pogut verificar la identitat de la fitxa fiscal.');
      }
      // CREATE/UPDATE normalizes NIF/contact. Re-read the committed fiscal
      // state before continuing to SIF; never use the pre-save form values.
      const refreshed=await callApi('DETAIL_ENTITY',{entity_id:response.entity_id});
      if (refreshed.status!=='READ_ONLY'
          || refreshed.proposal?.entity_id!==response.entity_id
          || refreshed.proposal?.revision!==response.revision) {
        throw new Error('La fitxa desada no coincideix amb la revisió confirmada. Cal conciliar la comanda original.');
      }
      const addedEmail=action==='ADD_ENTITY_CONTACT'?originalPayload.contact.email.toLowerCase():null;
      applySavedEntity(refreshed.proposal);
      if(addedEmail){
        const index=savedContacts.findIndex(c=>c.email===addedEmail);
        if(index<0)throw new Error('El responsable desat no consta a la lectura confirmada.');
        chosenContactIndex=index;setContactFields(savedContacts[index]);
      }
      document.getElementById('manual-save-entity-status').textContent=
        response.idempotency_reused?'Operació recuperada sense duplicar dades.':'Alta/edició confirmada i dades fiscals recarregades.';
      entityPendingRequest=null;
      entityCommand=null;
      entityRecoveryPending=false;
      document.getElementById('manual-check-entity').hidden=true;
      preview=null;sifPreview=null;issueCommand=null;
      alertMessage('');
    } catch(error) {
      document.getElementById('manual-check-entity').hidden=false;
      alertMessage(error.message+' No generis una altra comanda: comprova l’auditoria o utilitza «Desar dades» per reintentar exactament l’operació original.');
    } finally {
      busy=false;syncContactControls();
    }
  }

  function renumberLines() {
    Array.from(lineBox.children).forEach((el,i)=>{el.querySelector('.manual-line-title').textContent='Línia '+(i+1)+' · '+(el.dataset.kind==='DISCOUNT'?'Descompte manual':'Concepte addicional');el.querySelector('.manual-remove-line').disabled=lineBox.children.length===1;});
    updateEditorTotals();
  }
  function addLine(kind='CONCEPT') {
    if (lineBox.children.length >= 30) return alertMessage('Com a màxim, 30 línies per factura.');
    const discount=kind==='DISCOUNT';
    if(discount && value('operation_kind')!=='INDEPENDENT') return alertMessage('Els descomptes de la inscripció es corregeixen abans de generar la factura.');
    const wrap = node('div',null,'manual-line');
    wrap.dataset.kind=kind;
    const head=node('div',null,'manual-line-heading');head.appendChild(node('strong','','manual-line-title'));wrap.append(head);
    const body=node('div',null,'manual-line-body');wrap.append(body);
    const defs = [
      [discount?'Concepte del descompte':'Concepte','concept','text',discount?'Descompte aplicat':'Concepte',''],
      ['Detall','detail','text','Informació opcional',''],
      ['Quantitat','quantity','text','1.00','1.00'],
      [discount?'Import del descompte (€)':'Preu unitari (€)','unit_price','text','0.00',''],
    ];
    for (const [title,name,type,placeholder,initial] of defs) {
      const label = node(name==='detail'?'div':'label', name==='detail'?null:title);
      if(name==='concept')label.classList.add('manual-full-row');
      const input = document.createElement(name==='detail'?'textarea':'input');
      if(name!=='detail') input.type=type; else { input.rows=3; input.hidden=true; input.setAttribute('aria-label','Detall del concepte'); }

      input.dataset.lineField=name;
      input.placeholder=placeholder;
      input.maxLength=name==='concept'?180:name==='detail'?500:20;
      if(discount&&name==='concept')input.maxLength=165;
      input.value=initial;
      if(discount&&name==='quantity')input.readOnly=true;
      if(name==='detail'){
        label.classList.add('manual-line-detail');
        const toggle=node('input');toggle.type='checkbox';
        const toggleLabel=node('label',null,'manual-check');toggleLabel.append(toggle,node('span','Afegir detall opcional'));
        toggle.addEventListener('change',()=>{input.hidden=!toggle.checked;if(input.hidden)input.value='';else input.focus();});
        label.appendChild(toggleLabel);
      }
      // INTRANET: staff may use browser autocomplete (WEB-only ban does not apply).
      if (name!=='detail') input.required=true;
      label.appendChild(input);
      body.appendChild(label);
    }
    const taxLabel=node('label','IVA');
    const taxSelect=document.createElement('select');
    taxSelect.dataset.lineField='tax';
    for (const [v,text] of [
      ['EXEMPT_E1','Exempt E1'],
      ['IVA_21','IVA 21%'],
      ['IVA_10','IVA 10%'],
      ['IVA_4','IVA 4%']
    ]) {
      const option=new Option(text,v);
      taxSelect.add(option);
    }
    if(discount)taxSelect.disabled=true;
    taxLabel.appendChild(taxSelect);
    body.appendChild(taxLabel);
    body.append(node('p','Import abans d’IVA: —','manual-line-subtotal'));
    const del=node('button','Eliminar','manual-button manual-outline manual-remove-line');
    del.type='button';
    del.addEventListener('click',()=>{if(lineBox.children.length > 1){ wrap.remove();renumberLines(); }});
    head.appendChild(del);
    lineBox.appendChild(wrap);renumberLines();
  }

  // Local estimate only; exact authoritative validation is still PREVIEW on the server.
  function decimalText(raw){return String(raw).trim().replace(',','.');}
  function exactHundredths(raw,maxDigits,positive){
    const value=decimalText(raw);
    if(!new RegExp('^(?:0|[1-9][0-9]{0,'+(maxDigits-1)+'})(?:\\.[0-9]{1,2})?$').test(value))return null;
    const [whole,fraction='']=value.split('.');
    const result=BigInt(whole)*100n+BigInt(fraction.padEnd(2,'0'));
    return positive&&result===0n?null:result;
  }
  function euroCents(cents){return cents===null?'—':new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'}).format(Number(cents)/100);}
  function euroText(raw){const n=Number(raw);return raw==null||raw===''||!Number.isFinite(n)?'—':new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'}).format(n);}
  function updateEditorTotals(){
    let gross=0n,e1=0n,discount=0n,vat=0n,valid=true;
    for(const line of lineBox.children){
      const read=name=>line.querySelector('[data-line-field="'+name+'"]').value;
      const q=exactHundredths(read('quantity'),4,true),u=exactHundredths(read('unit_price'),9,true),tax=read('tax');
      let base=null;
      if(q!==null&&q>=100n&&u!==null&&(q*u)%100n===0n){
        base=q*u/100n;
        if(line.dataset.kind==='DISCOUNT'){discount+=base;base=-base;}
        else{gross+=base;if(tax==='EXEMPT_E1')e1+=base;}
        vat+=(base*BigInt({EXEMPT_E1:0,IVA_4:4,IVA_10:10,IVA_21:21}[tax]||0)+50n)/100n;
      }else valid=false;
      line.querySelector('.manual-line-subtotal').textContent='Import abans d’IVA: '+euroCents(base);
    }
    const base=gross-discount,total=base+vat;
    valid=valid&&total>0n&&total<=999999999999n&&gross<=999999999999n&&(discount===0n||discount<e1);
    const target=document.getElementById('manual-editor-totals'),op=document.getElementById('manual-operation-summary');
    const dl=node('dl');
    for(const [label,cents] of [['Preu original / import brut',gross],['Descomptes',discount],['Base imposable',base],['IVA',vat]])appendDefinition(dl,label,euroCents(valid?cents:null));
    target.replaceChildren(dl,node('p','Total factura: '+euroCents(valid?total:null),'manual-editor-grandtotal'));
    const mode=value('receipt_mode'),amount=mode==='BANK_DECLARED'?exactHundredths(value('receipt_amount'),9,true):null;
    if(mode==='BANK_DECLARED'){
      const received=node('p','Transferència rebuda: '+euroCents(amount),'manual-note');
      if(valid&&amount!==null&&amount!==total)received.textContent+=' · No coincideix amb el total de la factura; revisa els imports.';
      target.append(received);
    }
    const summary=node('dl');appendDefinition(summary,'Nova factura (proposta)',euroCents(valid?total:null));
    appendDefinition(summary,'Cobrament declarat',mode==='NONE'?'Cap cobrament':mode==='SIF_EXISTING'?'Pendent de conciliació':mode==='TPV_INTENT'?'TPV segur després de confirmar':mode==='TPV_HISTORICAL'?'TPV històric autoritzat (es verificarà al SIF)':euroCents(amount));
    op.hidden=false;
    op.replaceChildren(node('strong','Resultat previst'),summary,node('small','Pendent de validació SIF; no s’ha registrat cap moviment.'));
    return {valid,total};
  }

  function operationReference(lines){
    const first=lines.find(line=>line.kind==='CONCEPT'&&line.concept);
    let ref='';const encoder=new TextEncoder();
    for(const ch of (first?.concept||'')){if(encoder.encode(ref+ch).length>80)break;ref+=ch;}
    return ref.trim();
  }
  function collectDraft() {
    const billing = {};
    for (const name of ['name','nif','address','cp','city','province','country','id_type','id_country']) {
      billing[name] = name==='id_country'&&value('id_type')==='NIF'?'':value(name);
    }
    const contact={
      name:value('contact_name'),
      surname:value('contact_surname'),
      email:value('contact_email')
    };
    const lines=Array.from(lineBox.children).map(el=>{
      const obj={};
      for(const fld of el.querySelectorAll('[data-line-field]')) {
        obj[fld.dataset.lineField]=['quantity','unit_price'].includes(fld.dataset.lineField)?decimalText(fld.value):String(fld.value).trim();
      }
      obj.kind=el.dataset.kind||'CONCEPT';
      return obj;
    });
    return {
      billing,contact,entity_id:selectedEntity,
      operation:{
        kind:value('operation_kind'),reference:value('receipt_mode')==='TPV_HISTORICAL'?value('historical_operation_reference'):operationReference(lines),
        date:value('operation_date'),completed:field('service_completed').checked
      },
      lines,
      receipt:{
        mode:value('receipt_mode'),
        bank:value('receipt_mode')==='BANK_DECLARED' ? value('bank') : '',
        reference:['NONE','TPV_INTENT'].includes(value('receipt_mode')) ? '' : value('receipt_reference'),
        date:value('receipt_mode')==='BANK_DECLARED' ? value('receipt_date') : '',
        amount:value('receipt_mode')==='BANK_DECLARED' ? decimalText(value('receipt_amount')) : '',
        notes:value('receipt_mode')==='BANK_DECLARED'?value('receipt_notes').replace(/\r\n/g,'\n'):''
      },
      send_preference:document.getElementById('manual-mail-destination').value||'ASK_AFTER_READY'
    };
  }
  function appendDefinition(dl,label,text) {
    dl.appendChild(node('dt',label));
    dl.appendChild(node('dd',text || '—'));
  }
  let draftPdfUrl=null, serverMailPreviews=null;
  function renderPreview(p) {
    serverMailPreviews=null;reviewedMailDraft=null;
    if(draftPdfUrl){URL.revokeObjectURL(draftPdfUrl);draftPdfUrl=null;}
    // The compact summary is not a PDF, invoice or working QR. Load the
    // exact SIF document separately, as in the UC004 review.
    const review=renderFiscalReview(root.querySelector('[data-step="4"]'),p,p.totals.total,true);
    review.approval.addEventListener('change',()=>{if(step===4)next.disabled=busy||!review.approval.checked;});
    const issuePreview=document.getElementById('manual-issue-preview');
    issuePreview.replaceChildren(...Array.from(review.paper.childNodes).map(x=>x.cloneNode(true)));
  }

  next.addEventListener('click', async () => {
    if (issueRecoveryPending) {
      alertMessage('Cal recuperar l’operació fiscal anterior abans de continuar.');
      return;
    }
    if (entityPendingRequest || entityRecoveryPending) {
      alertMessage('Cal confirmar o conciliar l’alta/edició de l’entitat abans de continuar cap al SIF.');
      return;
    }
    if(busy || linkedDispatching || !validateCurrentStep()) return;
    if(step === 1) return showStep(2);
    if(step === 2){
      if(value('receipt_mode')==='BANK_DECLARED'&&!(await confirmBankReferenceBeforeContinue()))return;
      return showStep(3);
    }
    if(step === 3) {
      if(value('receipt_mode')==='TPV_HISTORICAL'&&(tpvHandoff?.report_available||value('receipt_date')||value('receipt_amount'))){
        const d=collectDraft(),amount=exactHundredths(value('receipt_amount'),9,true),order=d.receipt.reference,day=value('receipt_date');
        if(updateEditorTotals().total!==amount){alertMessage('L’import cobrat ha de coincidir amb el total de la factura. Per a un cobrament parcial, emet la factura pendent i registra el rebut sobre la factura existent.');return;}
        const panel=root.querySelector('[data-step="3"]'),selection=JSON.stringify([d.entity_id,d.billing,d.operation,order,day,String(amount)]);
        if(!d.entity_id||!validReportReceipt({reference:order,date:day,amount:value('receipt_amount')})||!matchesReportHandoff({reference:order,date:day,amount:value('receipt_amount')})){
          alertMessage('Selecciona l’entitat desada i comprova el DS_ORDER, la data i l’import del rebut de Redsys.');return;
        }
        if(independentReportKey!==selection){
          panel.querySelector('.manual-independent-report')?.remove();
          const card=node('div',null,'manual-independent-report');panel.append(card);
          appendReportTpvRegistration(card,{entity_id:Number(d.entity_id)},null,{reference:order,date:day,amount:value('receipt_amount')},
            ()=>step===3&&value('receipt_mode')==='TPV_HISTORICAL'&&card.isConnected&&selection===JSON.stringify([selectedEntity,collectDraft().billing,collectDraft().operation,value('receipt_reference'),value('receipt_date'),String(exactHundredths(value('receipt_amount'),9,true))]),
            {mode:'REPORT_INDEPENDENT',choice:{operation_reference:d.operation.reference,no_original_document:true,service_completed:d.operation.completed,service_date:d.operation.date},
              onComplete:()=>{independentReportKey=selection;card.append(node('p','Ara pots previsualitzar i emetre la factura.','manual-note'));}});
          card.prepend(node('p','Confirma que aquest cobrament independent no té factura ni proposta fiscal original.','manual-note'));
          return;
        }
      }
      busy=true;next.disabled=true;
      try {
        const result=await callApi('PREVIEW',{draft:collectDraft()});
        preview=result.preview;
        document.getElementById('manual-mail-destination').value='';
        sifPreview=null;issueCommand=null;
        renderPreview(preview);
        showStep(4);
        const status=document.getElementById('manual-preview-status');
        status.textContent='Carregant la mostra amb el renderitzador de factures del SIF…';
        try{
          const fiscal=await callApi('PREVIEW_SIF',{command_id:newCommandId(),draft:collectDraft()});
          if(fiscal.total===preview.totals.total)serverMailPreviews=fiscal.mail_previews||null;
          if(fiscal.total!==preview.totals.total||fiscal.draft_pdf_available!==true||typeof fiscal.draft_pdf_base64!=='string'||fiscal.draft_pdf_base64.length>6000000)throw new Error('El PDF de mostra no està disponible.');
          const raw=atob(fiscal.draft_pdf_base64);
          if(!raw.startsWith('%PDF-'))throw new Error('Document de mostra invàlid.');
          draftPdfUrl=URL.createObjectURL(new Blob([Uint8Array.from(raw,c=>c.charCodeAt(0))],{type:'application/pdf'}));
          for(const id of ['manual-preview','manual-issue-preview']){
            const panel=document.getElementById(id);panel.querySelector('.manual-draft-pdf')?.remove();
            panel.append(draftPdfActions(draftPdfUrl));
          }
          status.textContent='Resum i PDF de mostra preparats pel SIF. No s’ha emès cap factura.';
        }catch(error){
          if(error.bankReferenceConflict){showStep(2);alertMessage(error.message);field('receipt_reference').focus();}
          else status.textContent='Resum orientatiu: el PDF del SIF no està disponible. '+error.message;
        }

      } catch(error) {alertMessage(error.message);}
      finally {busy=false;next.disabled=step===4&&!document.getElementById('manual-confirm-draft')?.checked;}
      return;
    }
    if(step === 4 && preview) {
      if (!document.getElementById('manual-confirm-draft').checked) {
        alertMessage('Cal revisar i confirmar la previsualització.');return;
      }
      showStep(5);
      renderPrimarySample();
      if(primaryDestination.value)await refreshPrimaryMail();
      return;
    }
    if(step === 5 && preview) {
      if(!['CONTACT','GESTIO'].includes(document.getElementById('manual-mail-destination').value)){
        alertMessage('Selecciona el destinatari del correu.');return;
      }
      if(!hasReviewedIssueDraft()){
        alertMessage('Cal recuperar i revisar la mostra del correu del SIF abans de continuar.');return;
      }
      showStep(6);
      await loadSifPreview();
    }
  });
  back.addEventListener('click',()=>{if(!busy&&!issueDispatched){showStep(step-1);if(step===5)renderPrimarySample();}});

  const issueButton=document.getElementById('manual-issue');
  const reconcileButton=document.getElementById('manual-reconcile');
  const closeUnissuedButton=document.getElementById('manual-close-unissued');
  const availability=document.getElementById('manual-sif-availability');
  const issuedResult=document.getElementById('manual-invoice-issued-result');
  const optionalSection=document.getElementById('manual-optional-mail');
  const optionalDestination=document.getElementById('manual-optional-destination');
  const optionalButton=document.getElementById('manual-send-optional');
  const optionalResult=document.getElementById('manual-optional-result');
  const primaryDestination=document.getElementById('manual-mail-destination');
  let legacyOfferOptional=false;
  let primaryMailError='';
  primaryDestination.addEventListener('change',()=>{
    issueCommand=null;sifPreview=null;serverMailPreviews=null;reviewedMailDraft=null;primaryMailError='';
    renderPrimarySample();
    if(primaryDestination.value)refreshPrimaryMail();
  });
  document.getElementById('manual-mail-retry').addEventListener('click',refreshPrimaryMail);
  async function refreshPrimaryMail(){
    if(busy||step!==5||!preview||!['CONTACT','GESTIO'].includes(primaryDestination.value))return;
    busy=true;next.disabled=true;back.disabled=true;primaryDestination.disabled=true;
    const retry=document.getElementById('manual-mail-retry');retry.disabled=true;
    const target=document.getElementById('manual-mail-preview');
    target.hidden=false;target.replaceChildren(node('p','Carregant la plantilla real del SIF…','manual-note'));
    primaryMailError='';serverMailPreviews=null;sifPreview=null;reviewedMailDraft=null;
    try{
      if(!issueCommand)issueCommand=newCommandId();
      const command=issueCommand,draft=collectDraft(),snapshot=JSON.stringify(draft),destination=primaryDestination.value;
      const res=await callApi('PREVIEW_SIF',{command_id:command,draft});
      if(res.total!==preview.totals.total||res.receipt_mode!==preview.receipt.mode
          ||res.command_id!==command||!(/^[a-f0-9]{64}$/).test(res.fingerprint||''))
        throw new Error('La proposta local no coincideix amb el SIF.');
      if(res.mail_previews?.template_version!=='v4')throw new Error('La plantilla de Factura manual a PAY no està actualitzada. Cal sincronitzar els fitxers de PAY i INTRANET abans de continuar.');
      const mail=res.mail_previews?.[destination];
      if(!mail?.html||!mail.subject||!mail.to)throw new Error('El SIF no ha retornat la mostra del destinatari seleccionat.');
      if(step!==5||issueCommand!==command||primaryDestination.value!==destination||JSON.stringify(collectDraft())!==snapshot)
        throw new Error('Les dades han canviat. Torna a revisar la proposta.');
      sifPreview=res;serverMailPreviews=res.mail_previews;reviewedMailDraft=snapshot;
    }catch(error){
      primaryMailError=error.message;
      if(error.bankReferenceConflict){showStep(2);alertMessage(error.message);field('receipt_reference').focus();}
    }
    finally{busy=false;back.disabled=false;primaryDestination.disabled=false;retry.disabled=false;renderPrimarySample();}
  }
  const manualMailStyles=Object.freeze({
  "font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#293747": "manual-mail-style-1",
  "max-width:640px;border:1px solid #e0e6ec;border-radius:10px": "manual-mail-style-2",
  "padding:20px;text-align:center": "manual-mail-style-3",
  "color:#496baa": "manual-mail-style-4",
  "padding:20px;text-align:center;border-top:1px solid #e0e6ec": "manual-mail-style-5",
  "background:#eff6fb;padding:14px;border-radius:6px": "manual-mail-style-6",
  "background:#edf1f5;padding:16px 8px;font:14px/1.6 Arial,Helvetica,sans-serif;color:#293747": "manual-mail-style-7",
  "max-width:640px;margin:auto;background:#fff;border:1px solid #e0e6ec;border-radius:8px": "manual-mail-style-8",
  "padding:18px;color:#496baa;font-size:21px;font-weight:bold": "manual-mail-style-9",
  "background:#496baa;color:#fff;text-align:center;padding:12px;font-weight:bold": "manual-mail-style-10",
  "padding:16px": "manual-mail-style-11",
  "background:#f1f6fa;border:1px solid #dce5eb;border-radius:7px;padding:15px": "manual-mail-style-12",
  "margin:0 0 14px;padding-bottom:10px;border-bottom:1px solid #dce5eb;color:#496baa": "manual-mail-style-13",
  "font-size:12px;color:#687584": "manual-mail-style-14",
  "font-size:12px;color:#687584;margin-top:12px": "manual-mail-style-15",
  "font-size:12px;color:#687584;margin-top:8px": "manual-mail-style-16",
  "padding-left:22px;margin:4px 0": "manual-mail-style-17",
  "border-top:1px solid #dce5eb;margin-top:14px;padding-top:12px": "manual-mail-style-18",
  "font-size:20px;color:#496baa;font-weight:bold": "manual-mail-style-19",
  "background:#f1f6fa;margin:12px 0;padding:12px;border-radius:6px;color:#496baa": "manual-mail-style-20",
  "color:#496baa;margin:20px 0 8px": "manual-mail-style-21",
  "border:1px solid #dce5eb;border-radius:7px;padding:14px;text-align:center": "manual-mail-style-22",
  "font-size:20px;color:#496baa": "manual-mail-style-23",
  "display:block;color:white;text-decoration:none;background:#25558e;padding:12px;border-radius:5px;font-weight:bold": "manual-mail-style-24",
  "background:#25558e;color:#fff;padding:12px;border-radius:5px;font-weight:bold": "manual-mail-style-25",
  "border-top:1px solid #dce5eb;padding-top:14px": "manual-mail-style-26",
  "text-align:left;background:#f1f6fa;padding:12px;border-radius:5px": "manual-mail-style-27",
  "margin:0;padding:0;text-align:left;": "manual-mail-style-28",
  "color:#496baa;text-decoration:none;font-size:16px;": "manual-mail-style-29",
  "padding-top:6px;padding-bottom:6px;border-bottom:1px solid #7a7a7b;max-width:352px;text-align:left;": "manual-mail-style-30",
  "font-size:10px;line-height:1.5;text-align:justify;margin:8px 0 0 0;": "manual-mail-style-31",
  "color:#496baa;": "manual-mail-style-32",
  "width:100%;max-width:640px;border:1px solid #e0e6ec;border-radius:10px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#293747": "manual-mail-style-33",
  "padding:22px 22px 18px;text-align:center": "manual-mail-style-34",
  "margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b": "manual-mail-style-35",
  "margin:0 0 16px;font-size:14px;line-height:1.6": "manual-mail-style-36",
  "margin:12px 0 0;font-size:12px;line-height:1.5;color:#667585": "manual-mail-style-37",
  "padding:22px;border-top:1px solid #e0e6ec;text-align:center": "manual-mail-style-38",
  "background:#eff6fb;border-radius:6px": "manual-mail-style-39",
  "padding:14px 16px;border-bottom:1px solid #d0e4ef;line-height:1.6;text-align:center": "manual-mail-style-40",
  "padding:14px 16px;line-height:1.6;text-align:center": "manual-mail-style-41",
  "margin:14px 0 0;font-size:12px;line-height:1.6;color:#667585": "manual-mail-style-42",
  "line-height:1.6": "manual-mail-style-43",
  "display:inline-block;background-color:#285691;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:13px 50px;border-radius:6px;text-align:center": "manual-mail-style-44",
  "background:#ffffff;padding:16px 8px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#293747": "manual-mail-style-45",
  "font-size:12px;color:#687584;margin-top:5px": "manual-mail-style-46",
  "white-space:pre-line": "manual-mail-style-47",
  "margin-top:14px": "manual-mail-style-48",
  "font-weight:bold": "manual-mail-style-49",
  "color:#23643d;font-weight:bold": "manual-mail-style-50",
  "background:#fff;border:1px solid #dce5eb;margin:12px 0;padding:12px;border-radius:6px;color:#496baa": "manual-mail-style-51",
  "text-align:left;background:#fff;padding:12px;border-radius:5px": "manual-mail-style-52"
});
  function canonicalMailBody(message){
    if(typeof message?.html!=='string')return node('pre',message?.text||'','manual-mail-sample');
    // Parse in an inert template, rebuild as inert elements, set individual
    // CSSOM properties (CSP style-src does not permit a srcdoc inline style).
    // No executable HTML, navigation, external image requests or arbitrary CSS.
    const source=document.createElement('template');source.innerHTML=message.html;
    const frame=node('div',null,'manual-mail-frame');frame.setAttribute('aria-label','Mostra del correu de factura');
    const allowed=new Set('div table tbody thead tfoot tr td th p h1 h2 h3 h4 span strong b em i small br ul li ol hr a img'.split(' '));
    const safeStyle=/^(?:background|background-color|color|border(?:-(?:top|right|bottom|left|color|width|style|radius))*|padding(?:-(?:top|right|bottom|left))?|margin(?:-(?:top|right|bottom|left))?|font(?:-family|-size|-weight|-style)?|line-height|text-align|text-decoration(?:-line)?|display|width|max-width|min-width|height|vertical-align|white-space|list-style-type|border-collapse|border-spacing)$/;
    function copy(item,parent){
      if(item.nodeType===3){parent.append(document.createTextNode(item.textContent));return;}
      if(item.nodeType!==1)return;
      const tag=item.localName;if(!allowed.has(tag))return;
      if(tag==='img'){const alt=item.getAttribute('alt');if(alt)parent.append(node('span',alt,'manual-mail-image-label'));return;}
      const el=node(tag==='a'?'span':tag);
      const knownStyle=item.getAttribute('style');if(knownStyle&&Object.hasOwn(manualMailStyles,knownStyle))el.classList.add(manualMailStyles[knownStyle]);
      if(tag==='div'&&item.getAttribute('data-prisma-section')==='invoice-data')el.classList.add('manual-mail-invoice-data');
      for(const attr of ['align','width','cellspacing','cellpadding','colspan','rowspan','role','lang']){
        const value=item.getAttribute(attr);if(value&&/^[a-zA-Z0-9 %_-]{1,30}$/.test(value))el.setAttribute(attr,value);
      }
      for(const key of Array.from(item.style)){const value=item.style.getPropertyValue(key);
        if(safeStyle.test(key)&&!/[()@\\]/.test(value.replace(/rgba?\([0-9., %]+\)/g,'')))el.style.setProperty(key,value);
      }
      // RGB colors from the browser's parser are safe values.
      for(const key of ['color','background-color','border-color','border-top-color','border-right-color','border-bottom-color','border-left-color']){
        const value=item.style.getPropertyValue(key);
        if(/^rgba?\([0-9., %]+\)$/.test(value))el.style.setProperty(key,value);
      }
      for(const child of item.childNodes)copy(child,el);parent.append(el);
    }
    for(const child of source.content.childNodes)copy(child,frame);
    if(!frame.childNodes.length)return node('pre',message.text||'','manual-mail-sample');
    return frame;
  }
  function mailPreviewHeader(message,copy){
    const metadata=node('dl',null,'manual-review-mail-meta');
    appendDefinition(metadata,'A',message.to);
    appendDefinition(metadata,'Còpia interna',copy);
    appendDefinition(metadata,'Assumpte',message.subject);
    return metadata;
  }
  function mailAttachmentNote(){
    return node('p','Adjunt: factura.pdf · El PDF definitiu s’adjunta després de l’emissió.','manual-note manual-review-attachment');
  }
  function renderPrimarySample() {
    const target=document.getElementById('manual-mail-preview');
    target.replaceChildren();
    const dest=primaryDestination.value;
    const contact=primaryDestination.querySelector('option[value="CONTACT"]');
    const email=preview?.contact?.email||'';
    contact.textContent='Responsable / destinatari habitual'+(email?' · '+email:'');
    contact.disabled=!email||email.toLowerCase()==='gestio@prisma.cat';
    target.hidden=!preview||!['CONTACT','GESTIO'].includes(dest);
    const retryWrap=document.getElementById('manual-mail-retry-wrap');
    retryWrap.hidden=true;
    if(step===5)next.disabled=true;
    if(target.hidden)return;
    const draft=serverMailPreviews?.[dest];
    if(!draft||typeof draft.html!=='string'||typeof draft.subject!=='string'){
      target.append(node('p',primaryMailError?'No s’ha pogut validar la mostra al SIF. '+primaryMailError:'Cal carregar la plantilla del correu del SIF.','manual-alert'));
      retryWrap.hidden=false;
      return;
    }
    target.append(mailPreviewHeader(draft,serverMailPreviews.copy),canonicalMailBody(draft),mailAttachmentNote());
    if(step===5)next.disabled=!hasReviewedIssueDraft();

  }
  let pdfReadyForMail=false;
  let lastIssuedResult=null;
  let issuedRefresh=null;
  const RESULT_POLL_MS=10000,RESULT_POLL_WINDOW_MS=300000;
  function resultHasPending(data){
    const waiting=value=>['PENDING','PROCESSING','SENDING','QUEUED','PENDING_OR_REVIEW'].includes(String(value||'').toUpperCase());
    return waiting(data.document_status)||waiting(data.resguard_status)||waiting(data.primary_mail?.status)||waiting(data.receipt_notice_status)
      ||(data.aeat_transmission_enabled===true&&waiting(data.aeat_status??data.fiscal_status));
  }
  function stopIssuedRefresh(){
    if(issuedRefresh?.timer)clearTimeout(issuedRefresh.timer);
    issuedRefresh=null;
    const label=document.getElementById('manual-result-refresh-status');if(label)label.textContent='';
  }
  function scheduleIssuedRefresh(res){
    const label=document.getElementById('manual-result-refresh-status');
    if(!issueCommand||!validFiscalUuid(res.uuid_factura)||issuedResult.hidden||step!==6){stopIssuedRefresh();return;}
    if(!issuedRefresh||issuedRefresh.command!==issueCommand||issuedRefresh.uuid!==res.uuid_factura){
      stopIssuedRefresh();issuedRefresh={command:issueCommand,uuid:res.uuid_factura,until:Date.now()+RESULT_POLL_WINDOW_MS,timer:null};
    }
    const token=issuedRefresh;
    if(token.timer)clearTimeout(token.timer);token.timer=null;
    const pending=resultHasPending(res);
    label.textContent=!pending?'Estats actualitzats.':Date.now()>=token.until?'Actualització automàtica finalitzada. Pots consultar l’estat de nou.':'Actualització automàtica cada 10 segons mentre hi hagi estats pendents.';
    if(!pending||Date.now()>=token.until)return;
    token.timer=setTimeout(async()=>{
      if(issuedRefresh!==token||step!==6||issuedResult.hidden||issueCommand!==token.command||lastIssuedResult?.uuid_factura!==token.uuid)return;
      if(Date.now()>=token.until){scheduleIssuedRefresh(lastIssuedResult);return;}
      if(document.hidden||busy||optionalSection.contains(document.activeElement)){scheduleIssuedRefresh(lastIssuedResult);return;}
      token.timer=null;busy=true;
      try{
        const fresh=await callApi('ISSUE_STATUS',{command_id:token.command});
        if(issuedRefresh!==token||step!==6||issuedResult.hidden||issueCommand!==token.command)return;
        if(fresh.status!=='ISSUED'||fresh.command_id!==token.command||fresh.uuid_factura!==token.uuid||fresh.num_visible!==lastIssuedResult?.num_visible)
          throw new Error('La resposta no correspon a la factura original.');
        showIssued(fresh);
      }catch(error){
        if(issuedRefresh===token&&lastIssuedResult?.uuid_factura===token.uuid){
          scheduleIssuedRefresh(lastIssuedResult);label.textContent='No s’ha pogut actualitzar ara. Es tornarà a consultar l’estat; es conserva el darrer resultat verificat.';
        }
      }finally{busy=false;}
    },RESULT_POLL_MS);
  }
  let restoringCommand=false;
  function hasReviewedIssueDraft(){
    return !!sifPreview && !!reviewedMailDraft && sifPreview.command_id===issueCommand
      && reviewedMailDraft===JSON.stringify(collectDraft())
      && !!serverMailPreviews?.[primaryDestination.value]?.html;
  }
  function issueReady(allowed) { issueButton.disabled=(!allowed || issueDispatched || !document.getElementById('manual-confirm-sif').checked); }
  document.getElementById('manual-confirm-sif').addEventListener('change',()=>{
    issueReady(step===6&&hasReviewedIssueDraft()&&sifPreview.eligible_for_issue===true&&!sifPreview.already_issued);
  });

  async function loadSifPreview() {
    issueReady(false);closeUnissuedButton.hidden=true;reconcileButton.hidden=true;parkIssueButton.hidden=true;
    document.getElementById('manual-independent-issue-sample').hidden=false;
    document.getElementById('manual-confirm-title').textContent='Confirmar operació';
    document.getElementById('manual-confirm-intro').hidden=false;
    const confirmSummary=document.getElementById('manual-confirm-summary');
    confirmSummary.hidden=true;confirmSummary.replaceChildren();
    availability.classList.remove('manual-success','manual-validated','manual-awaiting');
    document.getElementById('manual-result-grid').hidden=true;
    document.getElementById('manual-aeat-confirmation').hidden=false;
    document.getElementById('manual-mail-confirmation').hidden=false;
    document.querySelector('#manual-invoice-workspace .manual-review-confirmations').hidden=false;issueButton.hidden=false;
    if (entityPendingRequest || entityRecoveryPending) {
      availability.textContent='La fitxa fiscal està pendent de conciliació i no es pot previsualitzar al SIF.';
      return;
    }
    if(!preview)return;
    const kind=preview.operation.kind;
    const mode=preview.receipt.mode;
    issueButton.textContent=mode==='TPV_INTENT'?'Preparar pagament TPV':'Emetre factura amb el SIF';
    document.getElementById('manual-confirm-intro').textContent=mode==='TPV_INTENT'?'La factura només s’emetrà després de confirmar el TPV amb la notificació bancària signada.':'Confirma les dades per emetre la factura. El PDF, el registre AEAT i el correu tenen estats independents.';
    if(kind!=='INDEPENDENT') {
      availability.textContent='CURS, PACK i GRUP han de continuar pel seu circuit de cobrament i emissió SIF. No s’emetran com a factura independent.';
      return;
    }
    if(mode==='SIF_EXISTING') {
      availability.textContent='Un cobrament ja existent al SIF s’ha de conciliar. No es crearà cap segona factura ni cobrament.';
      return;
    }
    if(mode==='NONE' && (!preview.operation.completed || !preview.operation.date)) {
      availability.textContent='Cal confirmar la data del servei realitzat per emetre una F1 independent pendent.';
      return;
    }
    if(busy)return;
    busy=true;
    try {
      // The exact proposal shown in step 5 is the one reserved in the
      // server journal. Never silently replace its fiscal fingerprint here.
      if(!hasReviewedIssueDraft())throw new Error('Torna al correu i revisa la mateixa proposta fiscal.');
      const res=sifPreview;
      const facts=node('dl',null,'manual-settlement-facts');
      appendDefinition(facts,'Destinatari fiscal',preview.billing?.name||'—');
      appendDefinition(facts,'Total de la factura',euroText(preview.totals.total));
      appendDefinition(facts,'Operació',mode==='NONE'?'Pendent de cobrament':mode==='TPV_INTENT'?'Nou pagament segur':mode==='TPV_HISTORICAL'?'TPV ja efectuat':'Transferència rebuda');
      const hero=node('div',null,'manual-confirm-hero');hero.append(node('span','task_alt','material-icons'),node('h4','Revisa i confirma la factura'),node('strong',euroText(preview.totals.total),'manual-result-total'));
      appendDefinition(facts,'Enviament a',serverMailPreviews[primaryDestination.value].to);
      confirmSummary.append(hero,facts);confirmSummary.hidden=false;
      document.getElementById('manual-aeat-confirmation').textContent=res.aeat_transmission_enabled===false?'Registre AEAT: tramesa no activa · Mode transitori':res.aeat_transmission_enabled===true?'Registre AEAT: tramesa segons configuració SIF':'Registre AEAT: estat pendent de confirmar';
      availability.textContent=res.eligible_for_issue
        ? (mode==='NONE'
          ? 'Proposta fiscal de factura pendent validada. Confirma les dades i emet sense registrar cap cobrament.'
          : mode==='TPV_HISTORICAL'?'Proposta validada amb el rebut històric autoritzat. Confirma per emetre i assignar el rebut existent, sense tornar a cobrar.':mode==='TPV_INTENT'?'El SIF ha validat la proposta. Confirma per reservar la comanda TPV; no s’emetrà fins al cobrament signat.':'El SIF ha validat aquesta proposta. Confirma la transferència bancària i les dades fiscals abans d’emetre.')
        : 'El SIF ha validat la proposta però aquesta modalitat d’emissió no està activada en l’entorn.';
      availability.classList.add(res.eligible_for_issue?'manual-validated':'manual-awaiting');
      if(!res.eligible_for_issue&&Array.isArray(res.blocking_flags)&&res.blocking_flags.length){
        availability.append(node('p','Flags encara desactivats a PAY: '+res.blocking_flags.join(' · '),'manual-note'));
      }
      const sample=document.getElementById('manual-issue-preview');
      try{
        if(res.draft_pdf_available!==true||typeof res.draft_pdf_base64!=='string'||res.draft_pdf_base64.length>6000000)
          throw new Error('El PDF de mostra no està disponible.');
        const raw=atob(res.draft_pdf_base64);
        if(!raw.startsWith('%PDF-'))throw new Error('Document de mostra invàlid.');
        const url=URL.createObjectURL(new Blob([Uint8Array.from(raw,c=>c.charCodeAt(0))],{type:'application/pdf'}));
        if(draftPdfUrl)URL.revokeObjectURL(draftPdfUrl);
        draftPdfUrl=url;
        for(const id of ['manual-preview','manual-issue-preview']){
          const panel=document.getElementById(id);panel.querySelector('.manual-draft-pdf')?.remove();
          panel.append(draftPdfActions(draftPdfUrl));
        }
        document.getElementById('manual-preview-status').textContent='Resum i PDF de mostra preparats pel SIF. No s’ha emès cap factura.';
      }catch(error){
        const paper=fiscalPaper(preview,'Factura ordinària',preview.totals.total);
        document.getElementById('manual-preview').querySelector('.manual-draft-pdf')?.remove();
        if(draftPdfUrl){URL.revokeObjectURL(draftPdfUrl);draftPdfUrl=null;}
        sample.replaceChildren(node('p','Mostra HTML orientativa: '+error.message,'manual-note'),...paper.childNodes);
      }
      document.getElementById('manual-confirm-sif').checked=false;
      document.getElementById('manual-confirm-sif-text').textContent=mode==='BANK_DECLARED'
        ? 'Confirmo les dades i els imports, el destinatari del correu i que he comprovat que la transferència indicada està rebuda per l’import i data declarats.'
        : mode==='TPV_HISTORICAL'?'Confirmo la nova proposta fiscal i la seva assignació al cobrament històric acreditat. No es farà cap nou càrrec.':'Confirmo les dades fiscals, els imports i el destinatari del correu.';
      document.getElementById('manual-mail-confirmation').textContent='Enviar factura a: '
        +(serverMailPreviews[primaryDestination.value].to)
        +' · Còpia interna: '+serverMailPreviews.copy;
      issueReady(res.eligible_for_issue && !res.already_issued);
      if(res.already_issued) {
        reconcileButton.hidden=false;
        availability.textContent='La comanda ja té factura emesa: consulta el seu resultat; no generis una altra.';
      }
    }catch(error){
      document.getElementById('manual-confirm-title').textContent='Proposta no validada';
      document.querySelector('#manual-invoice-workspace .manual-review-confirmations').hidden=true;
      issueButton.hidden=true;
      availability.textContent='No s’ha pogut validar la proposta al SIF. '+error.message;
      const fix=node('button','Tornar al correu','manual-button manual-outline');fix.type='button';fix.addEventListener('click',()=>{showStep(5);renderPrimarySample();refreshPrimaryMail();});availability.append(document.createElement('br'),fix);
      alertMessage('');
    }finally{busy=false;}
  }
  function showIssued(res) {
    setWorkflowStage(6);
    lastIssuedResult=res;closeUnissuedButton.hidden=true;parkIssueButton.hidden=true;
    document.getElementById('manual-independent-issue-sample').hidden=true;
    document.getElementById('manual-tpv-issue-result').replaceChildren();
    const collectButton=document.getElementById('manual-tpv-collection-from-result');
    const canCollect=root.dataset.environment==='development'&&res.receipt_mode==='NONE'&&res.payment_status!=='PAID'&&validFiscalUuid(res.uuid_factura)&&Number(res.economic_position?.outstanding_amount||0)>0;
    collectButton.hidden=!canCollect;
    collectButton.disabled=!!collectionRecovery&&collectionRecovery.invoice_uuid!==res.uuid_factura;
    issuedResult.hidden=false;
    document.getElementById('manual-confirm-title').textContent='Factura emesa';
    document.getElementById('manual-confirm-intro').hidden=true;
    document.getElementById('manual-confirm-summary').hidden=true;
    document.getElementById('manual-result-grid').hidden=false;
    document.getElementById('manual-aeat-confirmation').hidden=true;
    document.getElementById('manual-mail-confirmation').hidden=true;
    document.querySelector('#manual-invoice-workspace .manual-review-confirmations').hidden=true;
    issueButton.hidden=true;
    document.getElementById('manual-new-invoice').hidden=false;
    pdfReadyForMail=['READY','ARCHIVED'].includes(String(res.document_status||'').toUpperCase());
    optionalSection.hidden=!legacyOfferOptional || !!res.primary_mail || !pdfReadyForMail;
    document.getElementById('manual-optional-mail-pending').hidden=!legacyOfferOptional || !!res.primary_mail || pdfReadyForMail;
    const mail=document.getElementById('manual-primary-mail-status');
    document.getElementById('manual-primary-mail-row').hidden=!res.primary_mail;
    mail.hidden=!res.primary_mail;
    if(res.primary_mail) {
      const delivery={PENDING:'Pendent d’enviament',SENDING:'En procés o pendent de conciliació',SENT:'Acceptat pel servidor de correu (recepció no confirmada)',FAILED:'Incidència; cal revisar',CANCELLED:'Cancel·lat'};
      document.getElementById('manual-primary-mail-label').textContent=res.primary_mail.destination==='CONTACT'?'Correu al destinatari':'Correu a Gestió';
      mail.textContent=delivery[res.primary_mail.status]||'Estat no acreditat.';
      mail.className='manual-state-badge '+(res.primary_mail.status==='SENT'?'manual-state-confirmed':['FAILED','CANCELLED'].includes(res.primary_mail.status)?'manual-state-pending':'manual-state-neutral');
    }
    reconcileButton.hidden=false;
    reconcileButton.replaceChildren(node('span','refresh','material-icons'),node('span','Actualitzar ara'));
    reconcileButton.setAttribute('aria-label','Actualitzar l’estat de la factura, el PDF i el correu');
    renderOptionalSample();
    optionalButton.disabled=!pdfReadyForMail || !['NONE','CONTACT','GESTIO'].includes(optionalDestination.value);
    document.getElementById('manual-issued-number').textContent=
      String(res.num_visible||'—');
    const issuedTotal=res.total??res.totals?.total??(res.economic_position?.read_only===true?res.economic_position.total:null);
    document.getElementById('manual-issued-total').textContent=euroText(issuedTotal);
    document.getElementById('manual-issued-total').hidden=issuedTotal==null;
    document.getElementById('manual-issued-identity').textContent=
      'Identificador SIF: '+String(res.uuid_factura||'—');
    // UC007 view and UC080 PDF delivery retain their independent ACL and
    // environment gates. A READY row does not itself authorize bytes.
    const view=document.getElementById('manual-view-issued');
    view.hidden=true;view.removeAttribute('href');
    if(typeof res.uuid_factura==='string'
        && /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(res.uuid_factura)){
      view.href=invoiceViewUrl(res.uuid_factura);
      view.hidden=false;
    }
    const documentId=Number(res.pdf_document_id);
    document.getElementById('manual-download-pdf').disabled=
      !pdfReadyForMail || !Number.isSafeInteger(documentId) || documentId<=0 || documentId>2147483647;
    document.getElementById('manual-pdf-status').textContent=
      ({READY:'Preparat',ARCHIVED:'Arxivat',PENDING:'Pendent de generar',PROCESSING:'En preparació',FAILED:'Incidència de generació',ERROR:'Incidència de generació',REVIEW:'Cal revisar'})[String(res.document_status||'').toUpperCase()]||'Pendent de confirmar';
    const economicStatus=String(res.payment_status||'').toUpperCase();
    const balance=res.economic_position;
    const outstanding=balance && balance.read_only===true
      ? String(balance.outstanding_amount||'') : '';
    document.getElementById('manual-economic-status').className='manual-state-badge '+(economicStatus==='PAID'?'manual-state-confirmed':['PARTIAL','PENDING','UNPAID'].includes(economicStatus)?'manual-state-pending':'manual-state-neutral');
    document.getElementById('manual-economic-status').textContent=
      ({PAID:'Pagada',PARTIAL:'Cobrada parcialment',PENDING:'Pendent de cobrament',UNPAID:'Pendent de cobrament'})[economicStatus]||'Estat del cobrament pendent de confirmar';
    if(outstanding && /^\d{1,12}\.\d{2}$/.test(outstanding)) {
      document.getElementById('manual-economic-status').textContent+=' · Pendent: '+Number(outstanding).toLocaleString('ca-ES',{style:'currency',currency:'EUR'});
    }
    document.getElementById('manual-document-result').textContent=pdfReadyForMail?'':'El PDF definitiu encara no està disponible. Actualitza l’estat quan s’hagi generat.';
    const paymentLink=document.getElementById('manual-issued-payment-link');paymentLink.replaceChildren();
    paymentLink.hidden=!appendPaymentLink(paymentLink,res.payment_url);
    document.getElementById('manual-aeat-status').textContent=
      res.aeat_transmission_enabled===false?'Tramesa no activa · Mode transitori':String(res.aeat_status||res.fiscal_status||'Estat pendent de confirmar');
    const archiveState=String(res.resguard_status||'').toUpperCase();
    document.getElementById('manual-resguard-status').textContent={
      PENDING:'A la cua del SIF',
      SENDING:'Enviament en curs o pendent de conciliació',
      SENT:'Acceptat pel servidor de correu (recepció no confirmada)',
      FAILED:'Incidència: cal revisar el correu',
      CANCELLED:'Enviament cancel·lat',
    }[archiveState]||'Estat del resguard no acreditat';
    document.getElementById('manual-pdf-status').className='manual-state-badge '+(pdfReadyForMail?'manual-state-confirmed':'manual-state-neutral');
    document.getElementById('manual-resguard-status').className='manual-state-badge '+(archiveState==='SENT'?'manual-state-confirmed':'manual-state-neutral');
    document.getElementById('manual-aeat-status').className='manual-state-badge manual-state-neutral';
    availability.textContent='Factura emesa correctament.';
    availability.classList.remove('manual-validated','manual-awaiting');
    availability.classList.add('manual-success');
    issueReady(false);
    const mailNote=document.getElementById('manual-mail-queue-note');
    const mailPending=[res.resguard_status,res.primary_mail?.status].some(v=>['PENDING','SENDING'].includes(v));
    mailNote.hidden=!mailPending;
    mailNote.textContent=res.mail_worker_configured===false?'Els correus estan a la cua, però el servei de correu manual de PAY no està habilitat o configurat per a aquest entorn. No s’han reenviat.':'El correu s’envia en segon pla quan el PDF està preparat. Si continua pendent, cal revisar el cron de correu de PAY.';
    scheduleIssuedRefresh(res);
  }
  document.getElementById('manual-download-pdf').addEventListener('click',async()=>{
    const button=document.getElementById('manual-download-pdf');
    const outcome=document.getElementById('manual-document-result');
    const id=Number(lastIssuedResult?.pdf_document_id);
    if(button.disabled || !pdfReadyForMail || !Number.isSafeInteger(id)||id<=0||id>2147483647)return;
    const uuid=lastIssuedResult.uuid_factura;
    button.disabled=true;outcome.textContent='Comprovant el PDF fiscal…';
    try {
      const response=await fetch(manualDev?apiUrl:'/ajax/alumnes/sifDocument.php',{
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest',...(manualDev?{'X-CSRF-Token':csrf}:{})},
        body:JSON.stringify(manualDev?{action:'DOWNLOAD_ISSUED_PDF',uuid_factura:uuid.toLowerCase(),document_id:id}:{document_id:id})
      });
      if(!response.ok || !/^application\/pdf(?:;|$)/i.test(response.headers.get('Content-Type')||'')) {
        throw new Error('El PDF no està disponible o no tens el permís de descàrrega.');
      }
      const blob=await response.blob();
      // Prevent a late download from a superseded result.
      if(lastIssuedResult?.uuid_factura!==uuid || Number(lastIssuedResult?.pdf_document_id)!==id)return;
      const name=(response.headers.get('Content-Disposition')||'').match(/filename="([A-Za-z0-9._-]+\.pdf)"/i)?.[1]||'factura-document-'+id+'.pdf';
      const url=URL.createObjectURL(blob);
      const link=node('a');link.href=url;link.download=name;
      document.body.appendChild(link);link.click();link.remove();
      setTimeout(()=>URL.revokeObjectURL(url),1000);
      outcome.textContent='S’ha sol·licitat la descàrrega del PDF fiscal.';
    }catch(error){if(lastIssuedResult?.uuid_factura===uuid)outcome.textContent=error.message;}
    finally{
      if(lastIssuedResult?.uuid_factura===uuid && Number(lastIssuedResult?.pdf_document_id)===id)
        button.disabled=!pdfReadyForMail;
    }
  });
  function renderOptionalSample() {
    const view=document.getElementById('manual-optional-preview');
    const dest=optionalDestination.value;
    view.replaceChildren();
    view.hidden=!['CONTACT','GESTIO'].includes(dest);
    if(view.hidden)return;
    const sample=serverMailPreviews?.[dest];
    if(sample?.html&&sample.subject){
      view.append(node('p','Mostra revisada abans de l’emissió. El número i l’adjunt definitius corresponen a la factura emesa.','manual-note'),node('p','Per a: '+sample.to),node('strong',sample.subject),canonicalMailBody(sample));
    }else{
      view.append(node('p','La mostra prèvia no està disponible per a aquesta factura recuperada. La còpia adjuntarà el PDF definitiu i utilitzarà el destinatari acreditat.','manual-note'));
    }
  }
  optionalDestination.addEventListener('change',()=>{
    optionalButton.disabled=!pdfReadyForMail || !['NONE','CONTACT','GESTIO'].includes(optionalDestination.value);
    optionalResult.textContent='';
    renderOptionalSample();
  });
  optionalButton.addEventListener('click',async()=>{
    if(busy || !pdfReadyForMail || !issueCommand
      || !['NONE','CONTACT','GESTIO'].includes(optionalDestination.value))return;
    if(optionalDestination.value==='NONE') {
      optionalResult.textContent='No s’ha sol·licitat cap correu addicional. Es manté el resguard intern obligatori.';
      return;
    }
    busy=true; optionalButton.disabled=true;
    try {
      const res=await callApi('SEND_OPTIONAL',{
        command_id:issueCommand,destination:optionalDestination.value
      });
      const deliveryMessages={
        QUEUED_OR_REUSED:'Correu pendent a la cua del SIF. No se n’ha creat cap duplicat.',
        DELIVERY_UNCERTAIN:'El correu consta en procés o pendent de conciliació. No el reintentis automàticament.',
        ACCEPTED_BY_SMTP:'El servidor de correu ja ha acceptat aquest missatge. No se n’ha creat cap altre; la recepció no està confirmada.',
        DELIVERY_REQUIRES_REVIEW:'Hi ha una incidència o un estat no recuperable automàticament. Cal revisar la notificació del SIF.',
        WAIT_DOCUMENT:'El PDF encara no està preparat. Actualitza l’estat abans de tornar-ho a provar.'
      };
      optionalResult.textContent=deliveryMessages[res.status]||'Estat de correu opcional desconegut: cal revisió.';
    }catch(error){
      optionalResult.textContent='Enviament no confirmat: '+error.message+
        '. Revisa el mateix destinatari i la mateixa factura abans de repetir.';
    }finally{busy=false;optionalButton.disabled=!pdfReadyForMail || !optionalDestination.value;}
  });
  function appendPaymentLink(target,url){
    if(typeof url!=='string'||!/^https:\/\/pay-dev\.prisma\.cat\/factura\/#(?:mi1|mi2)\.[a-f0-9]{32}\.[1-9][0-9]{9}\.[a-f0-9]{64}$/.test(url))return false;
    const share=node('div',null,'manual-tpv-share');
    share.append(node('strong','Enllaç segur de pagament'),node('p',url.includes('#mi1.')?'Comparteix aquest enllaç amb el pagador. És vàlid fins a la caducitat de la comanda original.':'Comparteix aquest enllaç amb el pagador. El SIF tornarà a comprovar el saldo de la factura abans de preparar el TPV.','manual-note'));
    const link=node('a','Obrir pàgina de pagament','manual-button manual-outline');link.href=url;link.target='_blank';link.rel='noopener noreferrer';
    const copy=node('button','Copiar enllaç','manual-button');copy.type='button';
    const manualCopy=node('div',null,'manual-subsection');manualCopy.hidden=true;
    const originalLink=node('input');originalLink.type='text';originalLink.readOnly=true;
    originalLink.value=url;originalLink.setAttribute('aria-label','Enllaç de pagament original complet');
    originalLink.setAttribute('autocomplete','off');originalLink.setAttribute('spellcheck','false');
    manualCopy.append(node('p','Copia l’enllaç complet seleccionat. No copiïs l’adreça que apareix després d’obrir-lo.','manual-note'),originalLink);
    copy.addEventListener('click',async()=>{
      try{await navigator.clipboard.writeText(url);copy.textContent='Enllaç copiat';manualCopy.hidden=true;}
      catch(_){manualCopy.hidden=false;originalLink.focus();originalLink.select();copy.textContent='Seleccionar l’enllaç original';}
    });
    share.append(link,copy,manualCopy);target.append(share);return true;
  }
  // The signed form is constructed by PAY; only a fixed Redsys gateway is accepted.
  function renderTpvCheckout(result,target) {
    target.replaceChildren();
    target.append(node('p',result.status==='TPV_SETTLED'?'Cobrament confirmat al SIF.':
      result.status==='TPV_RETIRED'?'Comanda retirada amb prova bancària. No reutilitzis la comanda antiga.':
      result.status==='TPV_REVIEW'?'La comanda requereix conciliació. No la tornis a pagar.':
      'Comanda '+String(result.ds_order||'')+' · '+String(result.amount||'')+' € · pendent de confirmació bancària.'));
    if(result.status!=='TPV_PENDING'||!result.checkout)return;
    appendPaymentLink(target,result.payment_url);
    const c=result.checkout;
    if(c.gateway!=='https://sis-t.redsys.es:25443/sis/realizarPago'||typeof c.params!=='string'||typeof c.signature!=='string')return;
    const button=node('button','Accedir a Redsys','manual-button');button.type='button';
    button.addEventListener('click',()=>{
      const bankForm=document.createElement('form');bankForm.method='POST';bankForm.action=c.gateway;
      for(const [name,value] of Object.entries({Ds_SignatureVersion:'HMAC_SHA512_V2',Ds_MerchantParameters:c.params,Ds_Signature:c.signature})){
        const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;bankForm.append(input);
      }
      document.body.append(bankForm);button.disabled=true;bankForm.submit();
    });target.append(button);
  }
  function showTpvPending(res) {
    issueButton.hidden=true;reconcileButton.hidden=false;closeUnissuedButton.hidden=true;parkIssueButton.hidden=false;
    document.getElementById('manual-independent-issue-sample').hidden=!preview;
    document.getElementById('manual-confirm-title').textContent=res.status==='TPV_SETTLED'?'Cobrament TPV confirmat':res.status==='TPV_RETIRED'?'Comanda TPV retirada':res.status==='TPV_REVIEW'?'TPV pendent de conciliació':'Pagament TPV pendent';
    document.getElementById('manual-confirm-intro').hidden=true;
    document.getElementById('manual-confirm-summary').hidden=true;
    document.querySelector('#manual-invoice-workspace .manual-review-confirmations').hidden=true;
    document.getElementById('manual-aeat-confirmation').hidden=true;
    document.getElementById('manual-mail-confirmation').hidden=true;
    availability.classList.remove('manual-success','manual-validated','manual-awaiting');
    availability.textContent=res.status==='TPV_SETTLED'?'El cobrament consta confirmat al SIF. Recupera el resultat fiscal de la mateixa comanda; no tornis a cobrar.':'Encara no consta emissió confirmada. El retorn del banc no acredita el cobrament.';
    reconcileButton.textContent=res.status==='TPV_SETTLED'?'Recuperar resultat de la factura':'Actualitzar estat del cobrament TPV';
    const target=document.getElementById('manual-tpv-issue-result');
    renderTpvCheckout(res,target);
    if(res.status==='TPV_RETIRED'){
      availability.textContent='Comanda retirada. Pots preparar un nou TPV per la mateixa proposta, sense emetre una altra factura.';
      const retry=node('button','Preparar un nou TPV','manual-button');retry.type='button';target.append(retry);
      retry.addEventListener('click',async()=>{if(busy||!window.confirm('Preparar un nou TPV per la mateixa proposta fiscal?'))return;busy=true;retry.disabled=true;
        try{showTpvPending(await callApi('TPV_ISSUE_RETRY',{command_id:res.command_id}));}catch(error){alertMessage(error.message);retry.disabled=false;}finally{busy=false;}});
    }
  }
  async function refreshIssuedAfterCollection(invoice){
    if(lastIssuedResult?.uuid_factura!==invoice||!issueCommand)return;
    const previous=lastIssuedResult;
    try{
      const data=await callApi('ISSUE_STATUS',{command_id:issueCommand});
      if(data.status!=='ISSUED'||data.uuid_factura!==invoice||data.num_visible!==previous.num_visible)
        throw new Error('Factura original no acreditada');
      showIssued(data);
    }catch(_){
      document.getElementById('manual-economic-status').textContent='Cobrament confirmat. Actualitza l’estat de la factura per comprovar el saldo actual.';
      document.getElementById('manual-issued-payment-link').hidden=true;
      document.getElementById('manual-tpv-collection-from-result').hidden=true;
      reconcileButton.hidden=false;
    }
  }
  const collectionPanel=document.getElementById('manual-tpv-collection');
  const collectionInvoice=document.getElementById('manual-tpv-invoice');
  const collectionAmount=document.getElementById('manual-tpv-amount');
  const collectionResult=document.getElementById('manual-tpv-collection-result');
  const collectionStart=document.getElementById('manual-tpv-collection-start');
  const collectionStatus=document.getElementById('manual-tpv-collection-status');
  let collectionSelected=null,collectionRecovery=null,transferPreview=null;
  const collectionMethod=document.getElementById('manual-collection-method');
  const transferPanel=document.getElementById('manual-collection-transfer');
  const transferReference=document.getElementById('manual-collection-reference');
  const transferBank=document.getElementById('manual-collection-bank');
  const transferDate=document.getElementById('manual-collection-date');
  const transferReviewed=document.getElementById('manual-collection-reviewed');
  const transferReviewLabel=document.getElementById('manual-collection-review-label');
  const transferPreviewButton=document.getElementById('manual-collection-transfer-preview');
  const transferConfirmButton=document.getElementById('manual-collection-transfer-confirm');
  // User input may omit cents or use a decimal comma. Canonical SIF
  // responses remain subject to the strict two-decimal collectionMoney check.
  function normalizeCollectionAmount(value){
    const raw=decimalText(value);
    const match=/^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(raw);
    return match?Number(match[1])+'.'+(match[2]||'').padEnd(2,'0'):null;
  }
  function transferDraft(){
    const amount=normalizeCollectionAmount(collectionAmount.value)??decimalText(collectionAmount.value);
    return {bank:transferBank.value,reference:transferReference.value.trim(),date:transferDate.value,amount};
  }
  function invalidateTransferPreview(){
    if(transferPreview){transferPreview=null;collectionResult.textContent='Les dades han canviat. Torna a comprovar la transferència.';}
    transferReviewed.checked=false;
  }
  const collectionStorage='prisma-manual-tpv-collection';
  const collectionOpen=document.getElementById('manual-tpv-collection-open');
  const collectionFromResult=document.getElementById('manual-tpv-collection-from-result');
  function collectionMoney(raw){
    const amount=decimalText(raw);
    return /^\d{1,9}\.\d{2}$/.test(amount)?Number(amount.replace('.','')):null;
  }
  function updateCollectionControls(){
    const amount=collectionMoney(normalizeCollectionAmount(collectionAmount.value));
    const selected=!linkedDispatching&&!collectionRecovery&&collectionSelected?.num_visible===collectionInvoice.value.trim();
    const available=selected&&collectionSelected?.execution_available===true;
    const transferAvailable=selected&&collectionSelected?.transfer_available===true;
    const transfer=collectionMethod.value==='TRANSFER';
    const validAmount=amount!==null&&amount>0&&amount<=collectionMoney(collectionSelected?.outstanding||'');
    collectionAmount.disabled=busy||!(transfer?transferAvailable:available);
    collectionMethod.disabled=busy||(!available&&!transferAvailable);
    collectionMethod.options[0].disabled=!available;
    collectionMethod.options[1].disabled=!transferAvailable;
    collectionStart.hidden=transfer||collectionRecovery?.method==='TRANSFER';
    collectionStart.disabled=busy||!available||!validAmount||transfer;
    transferPanel.hidden=!transfer;
    for(const field of [transferReference,transferBank,transferDate])field.disabled=busy||!transferAvailable;
    transferPreviewButton.hidden=!transfer||!!transferPreview||!!collectionRecovery;
    transferPreviewButton.disabled=busy||!transferAvailable||!validAmount||!transferReference.value.trim()||!transferDate.value;
    transferReviewLabel.hidden=!transfer||!transferPreview||!!collectionRecovery;
    transferReviewed.disabled=busy||!transferPreview;
    transferConfirmButton.hidden=!transfer||!transferPreview||!!collectionRecovery;
    transferConfirmButton.disabled=busy||!transferAvailable||!transferPreview||!transferReviewed.checked;
    collectionStatus.disabled=busy||linkedDispatching;
    collectionInvoice.readOnly=busy||linkedDispatching||!!collectionRecovery;
    collectionStatus.textContent=collectionRecovery?.method==='TRANSFER'?'Recuperar o tancar l’intent de transferència':collectionRecovery?'Comprovar comanda original':'Consultar factura i saldo';
    collectionOpen.textContent=collectionRecovery?'Recuperar cobrament':'Cobrar factura existent';
    collectionFromResult.disabled=!!collectionRecovery&&collectionRecovery.invoice_uuid!==lastIssuedResult?.uuid_factura;
  }
  function clearCollectionSelection(){
    invalidateTransferPreview();collectionSelected=null;collectionAmount.value='';transferReference.value='';transferDate.value='';collectionResult.replaceChildren();updateCollectionControls();
  }
  function openIndependentCollection(){
    if(root.dataset.environment!=='development'||busy||linkedDispatching||collectionPanel.open)return;
    collectionPanel.showModal();
    updateCollectionControls();
  }
  collectionOpen.addEventListener('click',openIndependentCollection);
  collectionFromResult.addEventListener('click',()=>{
    if(busy||linkedDispatching||!validFiscalUuid(lastIssuedResult?.uuid_factura)||!lastIssuedResult?.num_visible)return;
    if(collectionRecovery&&collectionRecovery.invoice_uuid!==lastIssuedResult.uuid_factura)return;
    if(!collectionRecovery){
      collectionInvoice.value=lastIssuedResult.num_visible;
      clearCollectionSelection();
    }
    openIndependentCollection();
    collectIndependentTpv(false);
  });
  document.getElementById('manual-tpv-collection-close').addEventListener('click',()=>{if(!linkedDispatching)collectionPanel.close();});
  collectionPanel.addEventListener('cancel',e=>{if(linkedDispatching)e.preventDefault();});
  try {
    const saved=JSON.parse(sessionStorage.getItem(collectionStorage)||'null');
    if(root.dataset.environment==='development'&&saved&&validFiscalUuid(saved.invoice_uuid)&&validFiscalUuid(saved.command_id)){
      collectionRecovery={invoice_uuid:saved.invoice_uuid,command_id:saved.command_id,...(saved.method==='TRANSFER'?{method:'TRANSFER'}:{})};
      if(saved.method==='TRANSFER')collectionMethod.value='TRANSFER';
      collectionInvoice.placeholder='Factura original pendent de recuperar';
      collectionResult.textContent='Hi ha una comanda pendent de confirmar. Consulta la comanda original.';
    }
  }catch(_){}
  function saveCollectionRecovery(invoice_uuid,command_id,method='TPV'){
    // Persist only opaque identifiers before starting, never the number,
    // recipient, amount or bank credentials.
    collectionRecovery={invoice_uuid,command_id,...(method==='TRANSFER'?{method}:{})};
    sessionStorage.setItem(collectionStorage,JSON.stringify(collectionRecovery));
  }
  function clearCollectionRecovery(){
    sessionStorage.removeItem(collectionStorage);collectionRecovery=null;
    collectionInvoice.placeholder='Ex. A2026/125';
  }
  async function collectIndependentTpv(start) {
    if(busy||linkedDispatching||root.dataset.environment!=='development')return;
    if(collectionRecovery?.method==='TRANSFER'){if(!start)await collectIndependentTransfer('RECOVER');return;}
    invalidateTransferPreview();
    const invoiceNumber=collectionInvoice.value.trim();
    const selected=collectionSelected;
    if(!collectionRecovery&&!/^[A-Za-z0-9._/-]{1,30}$/.test(invoiceNumber)){
      collectionResult.textContent='Indica el número exacte de la factura independent.';return;
    }
    const amount=normalizeCollectionAmount(collectionAmount.value);
    if(start){
      if(collectionRecovery||selected?.execution_available!==true||selected.num_visible!==invoiceNumber||
        !validFiscalUuid(selected.invoice_uuid)||amount===null||collectionMoney(amount)===null||collectionMoney(amount)<=0||
        collectionMoney(amount)>collectionMoney(selected.outstanding))return;
      if(!window.confirm('Confirma que vols preparar el cobrament TPV de '+amount+' € per a la factura '+invoiceNumber+'.'))return;
      try{saveCollectionRecovery(selected.invoice_uuid,newCommandId());}
      catch(_){collectionRecovery=null;collectionResult.textContent='No es pot custodiar la comanda TPV. No s’ha enviat.';updateCollectionControls();return;}
    }
    busy=true;updateCollectionControls();
    // Invalidate any previous authorization before a new read or write.
    collectionSelected=null;
    collectionResult.textContent=start?'Preparant la comanda TPV…':'Consultant la factura al SIF…';
    try{
      const data=collectionRecovery
        ?await callApi(start?'TPV_COLLECTION_START':'TPV_COLLECTION_STATUS',
          {invoice_uuid:collectionRecovery.invoice_uuid,command_id:collectionRecovery.command_id,...(start?{amount,confirmed:true}:{})})
        :await callApi('TPV_COLLECTION_LOOKUP',{invoice_number:invoiceNumber});
      if(!validFiscalUuid(data.invoice_uuid)||typeof data.num_visible!=='string'||
        (collectionRecovery?data.invoice_uuid!==collectionRecovery.invoice_uuid:data.num_visible!==invoiceNumber)||
        !['NOT_RESERVED','TPV_PENDING','TPV_REVIEW','TPV_SETTLED','TPV_RETIRED'].includes(data.status))
        throw new Error('No s’ha pogut confirmar la factura original.');
      collectionInvoice.value=data.num_visible;
      if(data.status==='NOT_RESERVED'){
        if(collectionMoney(data.outstanding)===null)throw new Error('Saldo no acreditat.');
        clearCollectionRecovery();
        collectionSelected=data;
        collectionAmount.value=data.outstanding;
        if(data.execution_available!==true&&data.transfer_available===true)collectionMethod.value='TRANSFER';
        else if(data.execution_available===true&&data.transfer_available!==true)collectionMethod.value='TPV';
        const summary=node('div',null,'manual-collection-summary');
        summary.append(node('strong','Factura '+data.num_visible),node('p','Import de la factura: '+data.invoice_total+' €'),
          node('p','Saldo pendent: '+data.outstanding+' €'));
        if(collectionMoney(data.outstanding)===0)summary.append(node('p','La factura ja està pagada. No cal preparar cap cobrament.','manual-note'));
        else if(data.execution_available!==true&&data.transfer_available!==true)summary.append(node('p','No hi ha cap forma de cobrament autoritzada o hi ha una reserva pendent de conciliació al SIF.','manual-note'));
        else if(data.execution_available!==true)summary.append(node('p','TPV no disponible. Es pot registrar una transferència rebuda.','manual-note'));
        else if(data.transfer_available!==true)summary.append(node('p','Transferència no disponible. Es pot preparar un cobrament TPV.','manual-note'));
        collectionResult.replaceChildren(summary);
        if(collectionMoney(data.outstanding)>0&&root.dataset.environment==='development'){
          const report=node('div',null,'manual-route-card'),open=node('button','Registrar un TPV efectuat','manual-button manual-outline');
          open.type='button';collectionResult.append(open,report);report.hidden=true;
          open.addEventListener('click',()=>{if(!linkedDispatching)report.hidden=!report.hidden;});
          const current=()=>collectionSelected===data&&collectionInvoice.value.trim()===data.num_visible&&!collectionRecovery&&!busy;
          appendReportReceiptFields(report,current,(target,receipt,valid,lock)=>{
            if(collectionMoney(receipt.amount)>collectionMoney(data.outstanding)){target.append(node('p','L’import supera el saldo pendent de la factura.','manual-alert'));return;}
            appendReportTpvRegistration(target,[],null,receipt,valid,
              {mode:'REPORT_INDEPENDENT_EXISTING',choice:{invoice_uuid:data.invoice_uuid},lock,onComplete:()=>{collectionSelected=null;updateCollectionControls();}});
          });
        }
      }else{
        renderTpvCheckout(data,collectionResult);
        collectionResult.prepend(node('strong','Factura '+data.num_visible));
        collectionAmount.value='';
        if(['TPV_SETTLED','TPV_RETIRED'].includes(data.status)){
          clearCollectionRecovery();
          collectionResult.append(node('p','Torna a consultar el saldo abans de preparar un altre cobrament.','manual-note'));
          if(data.status==='TPV_SETTLED'&&lastIssuedResult?.uuid_factura===data.invoice_uuid)
            await refreshIssuedAfterCollection(data.invoice_uuid);
        }else if(validFiscalUuid(data.command_id)){
          saveCollectionRecovery(data.invoice_uuid,data.command_id);
        }
        // A reservation belonging to another operator cannot expose a
        // checkout or enable START. No fictitious recovery ID is persisted.
      }
    }catch(error){collectionResult.textContent=(collectionRecovery?'Consulta la comanda original abans de repetir: ':'No s’ha pogut completar la consulta: ')+error.message;}
    finally{busy=false;updateCollectionControls();}
  }
  async function collectIndependentTransfer(action){
    if(busy||linkedDispatching||root.dataset.environment!=='development')return;
    const recovery=action==='RECOVER';
    const confirming=action==='CONFIRM';
    if(recovery&&collectionRecovery?.method!=='TRANSFER')return;
    if(!recovery&&(collectionRecovery||collectionMethod.value!=='TRANSFER'||collectionSelected?.transfer_available!==true
        ||collectionSelected.num_visible!==collectionInvoice.value.trim()))return;
    const draft=transferDraft();
    let identity;
    if(recovery){
      if(!window.confirm('Comprova el registre original. Si no s’ha registrat, el SIF tancarà aquest intent i impedirà una confirmació tardana.'))return;
      identity={invoice_uuid:collectionRecovery.invoice_uuid,command_id:collectionRecovery.command_id};
    }else if(confirming){
      if(!transferPreview||!transferReviewed.checked||JSON.stringify(draft)!==JSON.stringify(transferPreview.draft))return;
      identity=transferPreview.identity;
      try{saveCollectionRecovery(identity.invoice_uuid,identity.command_id,'TRANSFER');}
      catch(_){collectionRecovery=null;collectionResult.textContent='No es pot custodiar la comanda. No s’ha enviat.';updateCollectionControls();return;}
    }else{
      const amount=collectionMoney(draft.amount);
      if(!draft.reference||!draft.date||amount===null||amount<=0||amount>collectionMoney(collectionSelected.outstanding))return;
      identity={invoice_uuid:collectionSelected.invoice_uuid,command_id:newCommandId()};
      invalidateTransferPreview();
    }
    const fingerprint=transferPreview?.fingerprint;
    busy=true;updateCollectionControls();
    collectionResult.textContent=recovery?'Recuperant el cobrament original…':confirming?'Registrant la transferència…':'Comprovant referència i saldo…';
    try{
      const data=await callApi('INDEPENDENT_TRANSFER_'+action,{...identity,...(recovery?{}:{transfer:draft}),
        ...(confirming?{fingerprint,bank_reviewed:true}:{})});
      if(data.invoice_uuid!==identity.invoice_uuid||data.command_id!==identity.command_id)throw new Error('Identitat de la comanda no acreditada.');
      if(!confirming&&!recovery&&data.status==='TRANSFER_PREVIEW'&&data.no_money_write===true
          &&data.reference_status==='NOT_FOUND'&&/^[a-f0-9]{64}$/.test(data.fingerprint)
          &&collectionMoney(data.amount)===collectionMoney(draft.amount)&&collectionMoney(data.remaining)!==null){
        transferPreview={identity,draft,fingerprint:data.fingerprint};
        const summary=node('div',null,'manual-collection-summary');
        summary.append(node('strong','Factura '+data.num_visible),node('p','Referència: no registrada al SIF.'),
          node('p','Saldo actual: '+data.outstanding+' €'),node('p','Transferència: '+data.amount+' €'),
          node('p','Saldo després del cobrament: '+data.remaining+' €'));
        collectionResult.replaceChildren(summary);
      }else if(!confirming&&!recovery&&data.status==='TRANSFER_REFERENCE_CHECK'&&data.no_money_write===true
          &&['FOUND','REVIEW_REQUIRED'].includes(data.reference_status)){
        collectionResult.textContent=data.reference_status==='FOUND'
          ?'Aquesta referència bancària ja consta al SIF. Cal conciliar el cobrament original; no es pot registrar de nou.'
          :'La referència bancària requereix conciliació. No s’ha registrat cap cobrament.';
      }else if((confirming||recovery)&&data.status==='TRANSFER_COMMITTED'&&validFiscalUuid(data.uuid_payment)
          &&typeof data.num_visible==='string'&&collectionMoney(data.amount)>0&&collectionMoney(data.remaining)!==null){
        clearCollectionRecovery();transferPreview=null;collectionSelected=null;collectionInvoice.value=data.num_visible;
        collectionAmount.value='';transferReference.value='';transferDate.value='';transferReviewed.checked=false;
        const summary=node('div',null,'manual-collection-summary');
        summary.append(node('strong','Transferència registrada correctament'),node('p','Factura '+data.num_visible),
          node('p','Import registrat: '+data.amount+' €'),node('p','Saldo després del registre: '+data.remaining+' €'),
          node('p','No s’ha creat cap altra factura. Torna a consultar el saldo abans d’un nou cobrament.','manual-note'));
        collectionResult.replaceChildren(summary);
        if(lastIssuedResult?.uuid_factura===data.invoice_uuid)await refreshIssuedAfterCollection(data.invoice_uuid);
      }else if((confirming||recovery)&&data.status==='TRANSFER_CLOSED'){
        clearCollectionRecovery();transferPreview=null;collectionSelected=null;transferReviewed.checked=false;
        collectionResult.textContent='Intent tancat sense registrar cap cobrament. Torna a consultar la factura abans de continuar.';
      }else throw new Error('Resposta del SIF no acreditada.');
    }catch(error){
      if(!collectionRecovery)invalidateTransferPreview();
      collectionResult.textContent=(collectionRecovery?'Recupera o tanca l’intent original abans de repetir: ':'No s’ha pogut comprovar la transferència: ')+error.message;
    }finally{busy=false;updateCollectionControls();}
  }
  for(const field of [collectionMethod,collectionAmount,transferReference,transferBank,transferDate]){
    field.addEventListener('input',()=>{invalidateTransferPreview();updateCollectionControls();});
  }
  transferReviewed.addEventListener('change',updateCollectionControls);
  transferPreviewButton.addEventListener('click',()=>collectIndependentTransfer('PREVIEW'));
  transferConfirmButton.addEventListener('click',()=>collectIndependentTransfer('CONFIRM'));
  collectionInvoice.addEventListener('input',clearCollectionSelection);
  collectionAmount.addEventListener('input',updateCollectionControls);
  collectionStart.addEventListener('click',()=>collectIndependentTpv(true));
  collectionStatus.addEventListener('click',()=>collectIndependentTpv(false));
  updateCollectionControls();
  issueButton.addEventListener('click',async()=>{
    if(busy||issueDispatched||issueRecoveryPending||entityPendingRequest||entityRecoveryPending
        ||!hasReviewedIssueDraft()||sifPreview.eligible_for_issue!==true||sifPreview.already_issued)return;
    if(!document.getElementById('manual-confirm-sif').checked){
      alertMessage('Confirma les dades i, si escau, el cobrament indicat abans d’emetre.');return;
    }
    issueDispatched=true;setWorkflowStage(6);busy=true;issueReady(false);reconcileButton.hidden=false;back.hidden=true;next.hidden=true;
    document.getElementById('manual-invoice-type').disabled=true;
    document.getElementById('manual-origin').disabled=true;
    try {
      const res=await callApi('ISSUE',{
        command_id:issueCommand,draft:collectDraft(),
        confirmed_fiscal_snapshot:true,
        bank_reviewed:preview?.receipt.mode==='BANK_DECLARED'
      });
      if(['TPV_PENDING','TPV_REVIEW','TPV_RETIRED','TPV_SETTLED'].includes(res.status)){showTpvPending(res);return;}
      if(res.status!=='SIF_MANUAL_INVOICE_ISSUED')throw new Error('Confirmació fiscal diferent de l’esperada.');
      showIssued(res);alertMessage('');
    }catch(error){
      showUnknownIssue(null);
      alertMessage('Resultat d’emissió incert. No repeteixis l’emissió: '
        +'utilitza «Comprovar resultat». '+error.message);
    }finally{busy=false;}
  });
  function showUnknownIssue(res){
    issueButton.hidden=true;issueReady(false);reconcileButton.hidden=false;parkIssueButton.hidden=false;
    document.getElementById('manual-independent-issue-sample').hidden=!preview;
    document.getElementById('manual-confirm-title').textContent='Resultat pendent de verificar';
    document.getElementById('manual-tpv-issue-result').replaceChildren();
    document.getElementById('manual-confirm-intro').hidden=true;
    document.getElementById('manual-confirm-summary').hidden=true;
    document.querySelector('#manual-invoice-workspace .manual-review-confirmations').hidden=true;
    document.getElementById('manual-aeat-confirmation').hidden=true;
    document.getElementById('manual-mail-confirmation').hidden=true;
    availability.classList.remove('manual-success','manual-validated','manual-awaiting');
    closeUnissuedButton.hidden=!(res?.status==='NOT_ISSUED'&&res.command_id===issueCommand);
    availability.textContent=closeUnissuedButton.hidden
      ?'No es coneix encara el resultat de la comanda original. Comprova’l al SIF abans de continuar.'
      :'El SIF encara no localitza cap factura. Pots tancar l’intent només si el SIF confirma que no existeix cap emissió o reserva de cobrament. No repeteixis l’emissió.';
    reconcileButton.textContent='Comprovar resultat de l’emissió';
  }
  function isClosedIssue(res){
    return res?.status==='ISSUE_CLOSED'&&res.command_id===issueCommand&&res.can_repeat_issue===false
      &&res.no_fiscal_write===true&&res.no_money_write===true;
  }
  function resolveIssueStatus(res){
    if(res.command_id!==issueCommand)throw new Error('La resposta no correspon a la comanda original.');
    if(lastIssuedResult && (res.status!=='ISSUED'||res.uuid_factura!==lastIssuedResult.uuid_factura||res.num_visible!==lastIssuedResult.num_visible)){
      document.getElementById('manual-economic-status').textContent='No s’ha pogut actualitzar l’estat de la factura emesa. Verifica-la al SIF.';
      document.getElementById('manual-issued-payment-link').hidden=true;
      document.getElementById('manual-tpv-collection-from-result').hidden=true;
      throw new Error('El resultat fiscal no coincideix amb la factura original.');
    }
    if(res.status==='ISSUED'){showIssued(res);alertMessage('');}
    else if(['TPV_PENDING','TPV_REVIEW','TPV_RETIRED'].includes(res.status)){showTpvPending(res);alertMessage('');}
    else if(isClosedIssue(res)){issueDispatched=false;issueRecoveryPending=false;resetManualInvoice();alertMessage('Intent anterior tancat sense emissió ni cobrament.');}
    else showUnknownIssue(res);
  }
  reconcileButton.addEventListener('click',async()=>{
    if(busy||!issueCommand)return;
    busy=true;closeUnissuedButton.hidden=true;
    if(issuedRefresh)issuedRefresh.until=Date.now()+RESULT_POLL_WINDOW_MS;
    try{
      const res=await callApi('ISSUE_STATUS',{command_id:issueCommand});
      busy=false;resolveIssueStatus(res);
    }catch(error){
      if(!lastIssuedResult)showUnknownIssue(null);
      alertMessage('No es pot consultar el resultat del SIF: '+error.message);
    }finally{busy=false;}
  });
  // Both entry points use the original journal command and the same durable
  // PAY closure. NOT_ISSUED alone never releases the local issue reservation.
  async function discardIndependentIssue(fromNotice=false){
    if(busy||linkedDispatching||restoringCommand||!issueDispatched||!issueCommand||lastIssuedResult
        ||(fromNotice?(root.dataset.environment!=='development'||!issueParked||discardCurrent.hidden):closeUnissuedButton.hidden))return;
    if(!window.confirm('Descartar definitivament aquesta operació? El SIF comprovarà que no s’ha emès cap factura ni registrat o reservat cap cobrament.'))return;
    const commandId=issueCommand;
    busy=true;closeUnissuedButton.hidden=true;
    recoverCurrent.disabled=true;discardCurrent.disabled=true;
    const noticeMessage=document.getElementById('manual-recovery-message');
    if(fromNotice)noticeMessage.textContent='Comprovant l’operació original al SIF…';
    function acceptResult(res){
      if(res.command_id!==commandId)throw new Error('La resposta no correspon a la comanda original.');
      if(fromNotice&&!isClosedIssue(res)){
        // A factura/TPV result must be recovered, not discarded.
        if(!['ISSUED','TPV_PENDING','TPV_REVIEW','TPV_RETIRED'].includes(res.status))
          throw new Error('El SIF no acredita el descart de l’operació.');
        issueParked=false;recoverCurrent.hidden=true;
        invoiceType.value='POSITIVE';origin.value='INDEPENDENT';syncOrigin();
        showStep(6);showUnknownIssue(null);
      }
      resolveIssueStatus(res);
      if(fromNotice&&['ISSUED','TPV_PENDING','TPV_REVIEW','TPV_RETIRED'].includes(res.status))
        alertMessage('No s’ha descartat l’operació: s’ha recuperat el resultat original.');
    }
    function failed(message){
      const text='No s’ha pogut descartar l’operació. '+message;
      if(fromNotice&&issueParked)noticeMessage.textContent=text;
      alertMessage(text);
    }
    try{
      if(fromNotice){
        const current=await callApi('ISSUE_STATUS',{command_id:commandId});
        if(current.command_id!==commandId)throw new Error('La resposta no correspon a la comanda original.');
        if(current.status!=='NOT_ISSUED'){
          busy=false;acceptResult(current);return;
        }
      }
      const res=await callApi('CLOSE_ISSUE',{command_id:commandId});
      if(!isClosedIssue(res))throw new Error('Tancament no acreditat.');
      busy=false;acceptResult(res);
    }catch(error){
      // A refused/lost closure ACK is not a closure. Recheck the SAME command
      // read-only; never unlock on a missing or uncertain response.
      busy=true;
      try{
        const fresh=await callApi('ISSUE_STATUS',{command_id:commandId});
        if(fresh.command_id!==commandId)throw new Error('Identitat de recuperació incorrecta.');
        busy=false;
        if(fromNotice&&issueParked&&fresh.status==='NOT_ISSUED'){
          failed(error.message);
        }else{
          acceptResult(fresh);
          if(fresh.status==='NOT_ISSUED')failed(error.message);
        }
      }catch(_){
        if(!issueParked)showUnknownIssue(null);
        failed('Comprova el resultat original. '+error.message);
      }
    }finally{
      busy=false;recoverCurrent.disabled=false;discardCurrent.disabled=false;
    }
  }
  closeUnissuedButton.addEventListener('click',()=>discardIndependentIssue());

  const parkIssueButton=document.getElementById('manual-park-issue');
  function parkIndependentIssue(){
    if(busy||linkedDispatching||!issueDispatched||!issueCommand||lastIssuedResult)return;
    issueParked=true;stopIssuedRefresh();recoverCurrent.hidden=false;
    invoiceType.value='POSITIVE';origin.value='LINKED';syncOrigin();
    alertMessage('');enrollmentTerm.focus();
  }
  async function resumeIndependentIssue(){
    if(busy||linkedDispatching||!issueParked||!issueDispatched||!issueCommand)return;
    issueParked=false;recoverCurrent.hidden=true;
    invoiceType.value='POSITIVE';origin.value='INDEPENDENT';syncOrigin();
    showStep(6);showUnknownIssue(null);
    reconcileButton.click();
  }
  parkIssueButton.addEventListener('click',parkIndependentIssue);

  document.getElementById('manual-new-invoice').addEventListener('click',()=>{
    if(busy || issuedResult.hidden || entityPendingRequest || entityRecoveryPending)return;
    resetManualInvoice();
  });
  function resetManualInvoice(){
    stopIssuedRefresh();
    issueParked=false;recoverCurrent.hidden=true;parkIssueButton.hidden=true;
    form.reset();
    document.getElementById('manual-invoice-type').disabled=false;
    document.getElementById('manual-origin').disabled=false;
    selectedEntity=null;selectedRevision=null;entityCommand=null;
    preview=null;sifPreview=null;issueCommand=null;issueDispatched=false;reviewedMailDraft=null;serverMailPreviews=null;
    if(draftPdfUrl){URL.revokeObjectURL(draftPdfUrl);draftPdfUrl=null;}
    closeUnissuedButton.hidden=true;document.getElementById('manual-tpv-issue-result').replaceChildren();
    document.getElementById('manual-result-grid').hidden=true;
    pdfReadyForMail=false;lastIssuedResult=null;legacyOfferOptional=false;optionalSection.hidden=true;issuedResult.hidden=true;
    document.getElementById('manual-download-pdf').disabled=true;
    document.getElementById('manual-document-result').textContent='';
    document.getElementById('manual-mail-preview').hidden=true;
    document.getElementById('manual-primary-mail-status').hidden=true;
    document.getElementById('manual-new-invoice').hidden=true;
    optionalResult.textContent='';
    document.getElementById('manual-entity-state').textContent='Cap entitat seleccionada.';
    savedContacts=[];additionalContactsAvailable=false;addingContact=false;chosenContactIndex=0;syncContactControls();
    resultBox.replaceChildren();
    lineBox.replaceChildren();
    addLine();
    syncReceiptFields(true);
    syncServiceDate();
    optionalDestination.value='';
    reconcileButton.textContent='Comprovar resultat de l’emissió';
    reconcileButton.hidden=true;issueReady(false);origin.value='LINKED';syncOrigin();showStep(1);
  }
  async function recoverEntityFromAudit() {
    if (recoveringEntity || busy) return;
    recoveringEntity=true;
    const button=document.getElementById('manual-check-entity');
    button.disabled=true;
    try {
      const result=await callApi('CURRENT_ENTITY',{});
      if(result.status==='NONE') {
        // NONE clears the startup gate only if there has been no earlier
        // uncertain command on this page (the recovery button stays hidden).
        if (entityPendingRequest || !button.hidden) {
          throw new Error('La sessió no acredita el resultat de l’alta. Cal revisió abans de repetir-la.');
        }
        entityRecoveryPending=false;
        return;
      }
      if(result.status==='ENTITY_OUTCOME_UNCERTAIN') {
        // The original payload is available only until this page reloads.
        // After a reload, never regenerate a different command using the
        // possibly stale form: only the immutable Intranet audit can resolve it.
        entityRecoveryPending=!entityPendingRequest;
        button.hidden=false;
        if (!issueDispatched&&!form.hidden) showStep(3);
        alertMessage('No hi ha resultat acreditat de l’alta/edició. Comprova de nou l’auditoria; no generis una altra alta.');
        return;
      }
      if(result.status!=='ENTITY_RECOVERED'
          || !Number.isInteger(result.entity_id)
          || !/^[a-f0-9]{64}$/.test(String(result.revision||''))) {
        throw new Error('La recuperació de l’entitat no ha retornat una identitat fiscal verificable.');
      }
      const detail=await callApi('DETAIL_ENTITY',{entity_id:result.entity_id});
      if (detail.status!=='READ_ONLY'
          || detail.proposal?.entity_id!==result.entity_id
          || detail.proposal?.revision!==result.revision) {
        throw new Error('La revisió actual de l’entitat és diferent de la registrada a l’auditoria.');
      }
      if (!issueDispatched) {
        applySavedEntity(detail.proposal);
        if(!form.hidden)showStep(3);
        document.getElementById('manual-save-entity-status').textContent=
          'Alta/edició original recuperada a partir de l’auditoria, sense duplicar cap entitat.';
      }
      entityPendingRequest=null;
      entityCommand=null;
      entityRecoveryPending=false;
      preview=null;sifPreview=null;
      button.hidden=true;
      if (!issueDispatched) alertMessage('');
    } catch(error) {
      // A failed initial audit read is NOT proof that there was no prior
      // COMMIT. Even after reload (no original browser payload), fail closed.
      entityRecoveryPending=true;
      button.hidden=false;
      alertMessage('Recuperació de l’alta/edició no confirmada: '+error.message+
        '. Comprova la mateixa comanda abans de continuar.');
    } finally {
      button.disabled=false;
      recoveringEntity=false;syncContactControls();
    }
  }
  const invoiceType=document.getElementById('manual-invoice-type');
  const recoverCurrent=document.getElementById('manual-recover-current');
  const discardCurrent=document.getElementById('manual-discard-current');
  discardCurrent.addEventListener('click',()=>discardIndependentIssue(true));
  const originalCriterion=document.getElementById('manual-original-criterion');
  const originalEntry=document.getElementById('manual-rectification-entry');
  const originalResults=document.getElementById('manual-original-results');
  const originalStatus=document.getElementById('manual-original-status');
  const originalTerm=document.getElementById('manual-original-term');
  const originalSearchButton=document.getElementById('manual-original-search-btn');
  let originalGeneration=0;
  function clearOriginalSearch(){
    originalGeneration++;originalResults.replaceChildren();originalStatus.textContent='';originalSearchButton.disabled=false;
    if(!originalEntry.hidden)setWorkflowStage(1);
  }

  const origin=document.getElementById('manual-origin');
  const linked=document.getElementById('manual-linked-enrollment');
  const enrollmentCriterion=document.getElementById('manual-enrollment-criterion');
  const enrollmentTerm=document.getElementById('manual-enrollment-term');
  const enrollmentList=document.getElementById('manual-enrollment-results');
  const enrollmentDetail=document.getElementById('manual-enrollment-detail');
  const enrollmentStatus=document.getElementById('manual-enrollment-status');
  const enrollmentSearchButton=document.getElementById('manual-enrollment-search-btn');
  const enrollmentFilter=document.getElementById('manual-enrollment-filter');
  const enrollmentFilterField=document.getElementById('manual-enrollment-filter-field');
  let enrollmentGeneration=0;
  let enrollmentDetailGeneration=0;
  let enrollmentInfoGeneration=0;
  const enrollmentInfoDialog=document.getElementById('manual-enrollment-info-dialog');
  const enrollmentInfoBody=document.getElementById('manual-enrollment-info-body');
  document.getElementById('manual-enrollment-info-close').addEventListener('click',()=>enrollmentInfoDialog.close());
  enrollmentInfoDialog.addEventListener('close',()=>{if(!enrollmentInfoDialog.open){enrollmentInfoGeneration++;enrollmentInfoBody.replaceChildren();}});
  let enrollmentSearchId=null;
  let selectedScopeKey=null;
  function clearEnrollmentSearch(){
    enrollmentGeneration++;enrollmentDetailGeneration++;enrollmentInfoGeneration++;
    if(enrollmentInfoDialog.open)enrollmentInfoDialog.close();
    enrollmentSearchId=null;selectedScopeKey=null;
    linked.classList.remove('manual-linked-active');enrollmentDetail.classList.remove('manual-invoice-editing');
    enrollmentList.replaceChildren();enrollmentDetail.replaceChildren();enrollmentDetail.hidden=true;
    enrollmentStatus.textContent='';enrollmentSearchButton.disabled=false;
    document.getElementById('manual-enrollment-results-heading').hidden=true;
    
    if(!linked.hidden){setWorkflowStage(1);document.getElementById('manual-invoice-type-panel').hidden=false;}
  }
  function syncOrigin(){
    const rectifying=invoiceType.value==='RECTIFICATION'&&!issueDispatched;
    const independent=!issueParked&&(issueDispatched||(!rectifying&&origin.value==='INDEPENDENT'));
    const locked=issueRecoveryPending||issueDispatched||busy||linkedDispatching;
    origin.disabled=locked;
    for(const tab of root.querySelectorAll('[data-invoice-type]')){tab.disabled=locked;tab.setAttribute('aria-pressed',String(tab.dataset.invoiceType===invoiceType.value));}
    document.getElementById('manual-recovery-notice').hidden=recoverCurrent.hidden;
    discardCurrent.hidden=root.dataset.environment!=='development'||recoverCurrent.hidden||!issueParked||!issueDispatched||!issueCommand||!!lastIssuedResult;
    document.getElementById('manual-recovery-message').textContent=issueParked
      ?(discardCurrent.hidden?'Pots cercar i consultar inscripcions i factures. Per emetre o registrar un cobrament, recupera primer l’intent original.':'Pots cercar i consultar inscripcions i factures. Recupera l’operació anterior o descarta-la si el SIF acredita que no té efectes.')
      :'Consulta el resultat abans de tornar a emetre o registrar el cobrament.';
    document.getElementById('manual-linked-recovery-panel').inert=issueParked;
    const enter=document.getElementById('manual-independent-entry'),returnSearch=document.getElementById('manual-return-search');
    enter.disabled=locked;returnSearch.hidden=!independent||issueDispatched;returnSearch.disabled=locked;
    document.getElementById('manual-tpv-collection-open').disabled=locked;
    form.hidden=!independent;
    document.getElementById('manual-invoice-type-panel').hidden=independent;
    originalEntry.hidden=!rectifying;
    if(!rectifying)clearOriginalSearch();
    linked.hidden=rectifying||independent;
    if(linked.hidden)clearEnrollmentSearch();
    setWorkflowStage(independent?Math.max(2,step):1);
  }
  function switchOrigin(mode){
    if(issueRecoveryPending||issueDispatched||busy||linkedDispatching)return;
    origin.value=mode;
    syncOrigin();alertMessage('');
    if(mode==='INDEPENDENT'){
      showStep(1);
      if(tpvHandoff?.report_available&&Array.from(field('receipt_mode').options).some(o=>o.value==='TPV_HISTORICAL')){
        setForm('receipt_mode','TPV_HISTORICAL');syncReceiptFields(true);
        setForm('receipt_reference',tpvHandoff.order);setForm('receipt_date',tpvHandoff.date);setForm('receipt_amount',tpvHandoff.amount);
      }
    }
    else enrollmentTerm.focus();
  }
  document.getElementById('manual-independent-entry').addEventListener('click',()=>switchOrigin('INDEPENDENT'));
  document.getElementById('manual-return-search').addEventListener('click',()=>switchOrigin('LINKED'));
  for(const tab of root.querySelectorAll('[data-invoice-type]'))tab.addEventListener('click',()=>{if(tab.disabled)return;invoiceType.value=tab.dataset.invoiceType;invoiceType.dispatchEvent(new Event('change'));});
  invoiceType.addEventListener('change',()=>{
    if(issueDispatched||issueRecoveryPending||busy||linkedDispatching){invoiceType.value=originalEntry.hidden?'POSITIVE':'RECTIFICATION';return;}
    syncOrigin();alertMessage('');
  });
  origin.addEventListener('change',()=>{
    if(issueRecoveryPending||issueDispatched||busy){origin.value='INDEPENDENT';return;}
    syncOrigin();alertMessage('');
  });
  const criteriaLabels={NAME:['Nom','Nom de l’alumne'],SURNAME:['Cognoms','Cognoms de l’alumne'],
    DNI:['DNI / NIE','Document identificatiu'],SCHOOL:['Escola / entitat','Raó social o CIF'],
    IDPAG:['IDPAG','Identificador de pagament'],PHONE:['Telèfon','Número de telèfon'],EMAIL:['Correu electrònic','Correu electrònic (també parcial)'],INVOICE:['Número de factura','Número fiscal exacte'],REGALA:['Referència REGALA','Referència exacta de la targeta']};
  enrollmentCriterion.addEventListener('change',()=>{
    clearEnrollmentSearch();
    const [label,placeholder]=criteriaLabels[enrollmentCriterion.value]||criteriaLabels.NAME;
    document.getElementById('manual-enrollment-term-label').textContent=label;
    enrollmentTerm.placeholder=placeholder;enrollmentTerm.value='';
    enrollmentTerm.inputMode=enrollmentCriterion.value==='IDPAG'?'numeric':enrollmentCriterion.value==='PHONE'?'tel':enrollmentCriterion.value==='EMAIL'?'email':'text';
    const exact=['INVOICE','REGALA'].includes(enrollmentCriterion.value);
    enrollmentFilterField.hidden=exact;enrollmentFilter.disabled=exact;
    if(exact)enrollmentFilter.value='ALL';
    enrollmentTerm.focus();
  });
  enrollmentTerm.addEventListener('input',clearEnrollmentSearch);
  enrollmentFilter.addEventListener('change',clearEnrollmentSearch);
  function projectedMoney(raw){
    return typeof raw==='string'&&/^\d+\.\d{2}$/.test(raw)?Number(raw):null;
  }
  function defaultLinkedCollectionMode(options,scope,prior){
    // No suggestion that a new receipt has arrived when none has been verified.
    if(scope.historical_search===true||(!prior.length&&projectedMoney(scope.pending)===0)){
      if(options.includes('EXISTING'))return 'EXISTING';
    }
    if(options.includes('NONE'))return 'NONE';
    if(options.includes('TRANSFER'))return 'TRANSFER';
    return options[0]||'';
  }
  function projectedTotals(scope){
    const box=node('div',null,'manual-enrollment-totals');
    for(const [caption,key] of [['Preu net','net'],['Cobrat','paid'],['Pendent de pagar','pending']]){
      const amount=projectedMoney(scope[key]);
      const state=amount===null?'unverified':key==='pending'?(amount>0?'pending':'paid'):'';
      const cell=node('div',null,state);
      cell.append(node('span',caption),node('strong',amount===null?'Per confirmar':euroText(scope[key])));box.append(cell);
    }
    return box;
  }
  function refreshScopeHighlight(){
    enrollmentList.querySelectorAll('.manual-enrollment-card').forEach(el=>{
      const selected=el.dataset.scopeKey===selectedScopeKey;
      el.classList.toggle('selected',selected);
      const btn=el.querySelector('.manual-select-scope');
      if(!btn)return;
      btn.textContent=selected?'Seleccionada':'Seleccionar';
      btn.setAttribute('aria-pressed',String(selected));
    });
  }
  const linkedHistory=document.getElementById('manual-linked-history');
  const linkedRecover=document.getElementById('manual-linked-recover');
  let linkedHistoryGeneration=0;
  function validLinkedCommand(id){return typeof id==='string'&&/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(id);}
  // A verified command status provides metadata, not permission to read bytes.
  // Download uses the same UC080 endpoint and independent ACL as the invoice tab.
  function appendLinkedDocument(target,data){
    const state=String(data.document_status||'PENDING_OR_REVIEW');
    const pdfLabels={READY:'Disponible',ARCHIVED:'Disponible',PENDING:'Pendent de generar',
      PROCESSING:'En preparació',FAILED:'Incidència; cal revisar',ERROR:'Incidència; cal revisar'};
    target.append(node('p','PDF: '+(pdfLabels[state]||'Pendent de verificar')));
    const id=Number(data.pdf_document_id);
    const b=node('button','Descarregar PDF','manual-button');
    b.type='button';
    const available=(!manualDev||invoiceUuidPattern.test(data.uuid_factura||''))&&['READY','ARCHIVED'].includes(state)&&Number.isSafeInteger(id)&&id>0&&id<=2147483647;
    b.disabled=!available;
    const message=node('p',null,'manual-note');
    b.addEventListener('click',async()=>{
      if(!available||b.disabled)return;
      b.disabled=true;message.textContent='Comprovant el PDF fiscal…';
      try{
        const response=await fetch(manualDev?apiUrl:'/ajax/alumnes/sifDocument.php',{
          method:'POST',credentials:'same-origin',cache:'no-store',
          headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest',...(manualDev?{'X-CSRF-Token':csrf}:{})},
          body:JSON.stringify(manualDev?{action:'DOWNLOAD_ISSUED_PDF',uuid_factura:String(data.uuid_factura||'').toLowerCase(),document_id:id}:{document_id:id})
        });
        if(!response.ok||!/^application\/pdf(?:;|$)/i.test(response.headers.get('Content-Type')||''))
          throw new Error('El PDF no està disponible o no tens el permís de descàrrega.');
        const blob=await response.blob();
        if(!target.isConnected||!target.contains(b))return;
        const name=(response.headers.get('Content-Disposition')||'').match(/filename="([A-Za-z0-9._-]+\.pdf)"/i)?.[1]||'factura-document-'+id+'.pdf';
        const url=URL.createObjectURL(blob),link=node('a');
        link.href=url;link.download=name;document.body.appendChild(link);link.click();link.remove();
        setTimeout(()=>URL.revokeObjectURL(url),1000);
        message.textContent='S’ha sol·licitat la descàrrega del PDF fiscal.';
      }catch(error){if(target.contains(b))message.textContent=error.message;}
      finally{if(target.contains(b))b.disabled=!available;}
    });
    target.append(b,message);
    if(data.payment_registered===false)return; // UC004 has no receipt from issuance
    const delivery={PENDING:'A la cua',SENDING:'En enviament o pendent de conciliació',
      SENT:'Acceptat pel servidor de correu (recepció no confirmada)',FAILED:'Incidència; cal revisar',
      CANCELLED:'Cancel·lat',REVIEW:'Cal revisar'};
    const status=delivery[data.receipt_notice_status]||'Pendent de verificar';
    target.append(node('p','Resguard de cobrament'+(data.receipt_notice_recipient==='ALUMNE'?' a l’alumne':'')+': '+status));
  }
  function appendLinkedInvoiceMail(target,mode,command,data){
    if(!validFiscalUuid(command)||!validFiscalUuid(data.uuid_factura))return;
    const panel=node('div',null,'manual-subsection');
    const open=node('button','Previsualitzar el correu de la factura','manual-button manual-outline');open.type='button';
    const result=node('div');panel.append(open,result);target.append(panel);
    const select=node('select');
    let revision=0;
    async function preview(destination){
      panel.dataset.mailInspectorOpen='true';
      const gen=++revision;open.disabled=true;result.replaceChildren(node('p','Recuperant el correu de la factura…'));
      const args={mode,command_id:command,uuid_factura:data.uuid_factura,destination};
      try{
        const r=await callApi('LINKED_INVOICE_MAIL_PREVIEW',args);
        if(gen!==revision||!panel.isConnected)return;
        if(r.status!=='LINKED_INVOICE_MAIL_PREVIEW')throw new Error('Previsualització no verificada.');
        select.replaceChildren();
        const gestio=node('option','Gestió · '+r.to);gestio.value='GESTIO';gestio.textContent='Gestió · gestio@prisma.cat';select.append(gestio);
        if(r.contact_email){const option=node('option','Responsable / destinatari habitual · '+r.contact_email);option.value='CONTACT';select.append(option);}
        destination=r.destination||destination;args.destination=destination;
        select.value=destination;select.disabled=r.selection_locked===true;
        const label=node('label','Enviar factura a');label.append(select);
        result.replaceChildren(label,node('p','Per a: '+r.to),node('p','Còpia interna: '+r.copy),node('strong','Assumpte: '+r.subject),
          canonicalMailBody(r));
        if(r.payment_options_verified_at_delivery===true)result.append(node('p','El saldo i l’enllaç segur es comproven de nou abans de l’enviament. La mostra no inclou cap enllaç actiu.','manual-note'));
        const labels={PENDING:'A la cua',SENDING:'En enviament / resultat incert',SENT:'Acceptat pel servidor de correu',FAILED:'Cal revisar',CANCELLED:'Cancel·lat'};
        if(r.primary_status||r.copy_status){
          result.append(node('p','Correu principal: '+(labels[r.primary_status]||'Pendent de verificar')+' · Còpia: '+(labels[r.copy_status]||'Pendent de verificar')));
          if(r.chosen_destination&&r.chosen_destination!==destination)
            result.append(node('p','El destinatari ja s’ha fixat en el lliurament original.','manual-note'));
        }
        if(r.execution_available===true&&!r.primary_status){
          const send=node('button','Confirmar destinatari i preparar enviament','manual-button');send.type='button';
          send.addEventListener('click',async()=>{
            if(gen!==revision||send.disabled)return;send.disabled=true;select.disabled=true;
            try{await callApi('LINKED_INVOICE_MAIL_QUEUE',{...args,fingerprint:r.fingerprint});}
            catch(error){if(panel.isConnected)result.append(node('p','Resultat incert. Revisa l’estat del correu original.','manual-alert'));}
            finally{select.disabled=r.selection_locked===true;if(panel.isConnected)await preview(destination);}
          });result.append(send);
        }else if(!r.primary_status)result.append(node('p','Mode transitori: mostra del correu; enviament desactivat.','manual-note'));
      }catch(error){if(gen===revision&&panel.isConnected)result.replaceChildren(node('p',error.message,'manual-alert'));}
      finally{if(gen===revision)open.disabled=false;}
    }
    open.addEventListener('click',()=>preview('GESTIO'));
    select.addEventListener('change',()=>preview(select.value));
  }
  function linkedPaymentStatus(value){
    return {PAID:'Pagada',PARTIAL:'Pagada parcialment',PENDING:'Pendent de cobrar',
      UNPAID:'Pendent de cobrar',REFUNDED:'Retornada'}[String(value||'').toUpperCase()]||'Estat de cobrament pendent de verificar';
  }
  function invoiceTypeLabel(value){
    const type=String(value||'').toUpperCase();
    if(/^R[1-5]$/.test(type)||type==='RECTIFICATION')return 'Rectificativa';
    return {F1:'Ordinària',F2:'Simplificada',F3:'Substitutiva'}[type]||'Factura';
  }
  function invoiceStateBadge(value){
    const key=String(value||'').toUpperCase();
    const text={ISSUED:'Emesa',DRAFT:'Esborrany',CANCELLED:'Anul·lada',RECTIFIED:'Rectificada'}[key]||'Estat fiscal per verificar';
    return node('span',text,'manual-state-badge '+(key==='ISSUED'?'manual-state-confirmed':'manual-state-neutral'));
  }
  function paymentStateBadge(value){
    const key=String(value||'').toUpperCase();
    return node('span',linkedPaymentStatus(value),'manual-state-badge '+(key==='PAID'?'manual-state-confirmed':['PARTIAL','PENDING','UNPAID'].includes(key)?'manual-state-pending':'manual-state-neutral'));
  }
  function separateFiscalReview(target,mail,current,stage,approval=null,edit=null){
    const review=node('section',null,'manual-fiscal-review-stage');
    for(const child of [...target.childNodes])review.append(child);
    const forward=node('button','Continuar al correu →','manual-button');
    const backToReview=node('button','← Tornar a la revisió','manual-button manual-outline');
    forward.type=backToReview.type='button';
    function screen(showMail){
      if(!current()||(showMail&&approval&&!approval.checked))return;
      review.hidden=showMail;mail.hidden=!showMail;
      stage(showMail?4:3);
      (showMail?mail:review).scrollIntoView?.({block:'start'});
    }
    forward.addEventListener('click',()=>screen(true));
    backToReview.addEventListener('click',()=>screen(false));
    if(approval){
      const actions=node('div',null,'manual-actions manual-fiscal-review-actions');
      if(edit)actions.append(edit);
      actions.append(forward);review.append(actions);
      const sync=()=>{forward.disabled=!approval.checked||!current();};
      approval.addEventListener('change',sync);sync();
    }else review.append(forward);
    mail.prepend(backToReview);mail.hidden=true;
    target.append(review,mail);
    return mail;
  }
  const linkedResultRefreshes=new WeakMap();
  function scheduleLinkedResultRefresh(target,data,action,render){
    const previous=linkedResultRefreshes.get(target);
    if(previous?.timer)clearTimeout(previous.timer);
    if(!['LINKED_COLLECTION_STATUS','UC004_WORKSPACE_STATUS','UC023_WORKSPACE_STATUS','SHARED_WORKSPACE_FISCAL_STATUS','RECTIFICATION_WORKSPACE_STATUS','HISTORICAL_FISCAL_STATUS'].includes(action)
      ||!validLinkedCommand(data?.command_id)||!validFiscalUuid(data.uuid_factura)||data.can_repeat!==false||!resultHasPending(data)){linkedResultRefreshes.delete(target);return;}
    const token=previous?.command===data.command_id?previous:{command:data.command_id,uuid:data.uuid_factura,until:Date.now()+RESULT_POLL_WINDOW_MS,timer:null};
    if(token.uuid!==data.uuid_factura)return;
    if(Date.now()>=token.until){const status=target.querySelector('.manual-linked-refresh-status');if(status)status.textContent='Pots actualitzar l’estat manualment.';return;}
    linkedResultRefreshes.set(target,token);
    let status=target.querySelector('.manual-linked-refresh-status');
    if(!status){status=node('p','Actualització automàtica dels estats pendents.','manual-note manual-linked-refresh-status');target.append(status);}
    token.timer=setTimeout(async()=>{
      if(!target.isConnected||target.closest('[hidden]')||linkedResultRefreshes.get(target)!==token)return;
      if(Date.now()>=token.until){status.textContent='Pots actualitzar l’estat manualment.';return;}
      if(document.hidden||busy||linkedDispatching||target.contains(document.activeElement)||target.querySelector('[data-mail-inspector-open="true"]')){
        scheduleLinkedResultRefresh(target,data,action,render);return;
      }
      try{
        const fresh=await callApi(action,{command_id:token.command});
        if(!target.isConnected||target.closest('[hidden]')||linkedResultRefreshes.get(target)!==token||!target.contains(status))return;
        if(fresh.command_id!==token.command||fresh.uuid_factura!==token.uuid||fresh.status!==data.status||fresh.can_repeat!==false)throw new Error('Resultat no acreditat');
        const fields=['document_status','pdf_document_id','receipt_notice_status','payment_status','aeat_status','web_projection_status','postcommit_recovery_available'];
        if(target.contains(document.activeElement)||linkedDispatching||busy){scheduleLinkedResultRefresh(target,data,action,render);return;}
        if(fields.some(key=>fresh[key]!==data[key]))render(target,fresh);
        else scheduleLinkedResultRefresh(target,fresh,action,render);
      }catch(error){if(target.contains(status)){status.textContent='No s’ha pogut actualitzar ara. Pots consultar el resultat original.';scheduleLinkedResultRefresh(target,data,action,render);}}
    },RESULT_POLL_MS);
  }
  function appendFiscalResultSummary(target,data,title,extra=null){
    const card=node('section',null,'manual-fiscal-result-summary');
    const hero=node('div',null,'manual-fiscal-result-hero');
    hero.append(node('span','check_circle','material-icons manual-result-check'),node('h5',title));
    if(data.num_visible)hero.append(node('strong',data.num_visible,'manual-fiscal-result-number'));
    const total=data.total??data.amount;
    if(total!==undefined&&total!==null)hero.append(node('strong',euroText(total),'manual-result-total'));
    if(data.payment_status)hero.append(paymentStateBadge(data.payment_status));
    card.append(hero);
    const facts=node('dl');
    if(data.payment_status)appendDefinition(facts,'Cobrament',linkedPaymentStatus(data.payment_status));
    if(data.aeat_status)appendDefinition(facts,'Registre AEAT',data.aeat_transmission_enabled===false?'Tramesa no activa · Mode transitori ('+String(data.aeat_status)+')':String(data.aeat_status));
    if(facts.childNodes.length)card.append(facts);
    if(extra)card.append(node('p',extra,'manual-note'));
    if(target.closest('#manual-enrollment-detail')&&data.can_repeat===false&&validFiscalUuid(data.uuid_factura)){
      const again=node('button','Crear una altra factura →','manual-button manual-outline');again.type='button';
      again.addEventListener('click',()=>{if(linkedDispatching)return;clearEnrollmentSearch();enrollmentTerm.focus({preventScroll:true});});card.append(again);
    }
    target.append(card);
  }
  function showLinkedResult(target,data){
    markLinkedStage(target,5);
    target.replaceChildren();
    if(data?.status==='COLLECTION_COMMITTED'&&data.can_repeat===false&&data.new_invoice===false
        &&Array.isArray(data.invoices)&&data.invoices.length>0){
      target.append(node('h5','Cobrament registrat'),node('p','Import total: '+data.amount+' € · Assignat a factures existents.'));
      for(const invoice of data.invoices){
        if(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(invoice.uuid_factura))continue;
        const item=node('div',null,'manual-enrollment-member');
        item.append(node('p',invoice.num_visible+' · '+invoice.amount+' € · '+linkedPaymentStatus(invoice.payment_status)));
        const link=node('a','Veure factura');link.href=invoiceViewUrl(invoice.uuid_factura);
        link.target='_blank';link.rel='noopener noreferrer';item.append(link);
        appendLinkedDocument(item,{...invoice,payment_registered:false});target.append(item);
        appendLinkedInvoiceMail(item,'COLLECTION',data.command_id,invoice);
      }
      target.append(node('p','Cap factura nova. Projecció WEB: '+(data.web_projection_status==='PROJECTED'?'Confirmada':'Pendent')+'. Comunicació pendent de verificar.','manual-note'));
      if(data.postcommit_recovery_available===true&&data.web_projection_status!=='PROJECTED'&&validLinkedCommand(data.command_id)){
        const recover=node('button','Recuperar projecció del cobrament','manual-button');recover.type='button';
        recover.addEventListener('click',async()=>{recover.disabled=true;try{
          showLinkedResult(target,await callApi('SHARED_WORKSPACE_RECOVER_PROJECTION',{command_id:data.command_id}));
        }catch(error){target.append(node('p',error.message,'manual-alert'));recover.disabled=false;}});target.append(recover);
      }
    }else if(data?.status==='COLLECTION_COMMITTED'&&data.can_repeat===false&&data.new_invoice===false
        &&typeof data.uuid_factura==='string'&&/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(data.uuid_factura)){
      appendFiscalResultSummary(target,data,'Cobrament registrat','S’ha imputat a la factura original. No s’ha emès cap factura nova.');
      const link=node('a','Veure factura');link.href=invoiceViewUrl(data.uuid_factura);
      link.target='_blank';link.rel='noopener noreferrer';target.append(link);
      appendLinkedDocument(target,data);
      appendLinkedInvoiceMail(target,'COLLECTION',data.command_id,data);
      if(data.web_projection_status)target.append(node('p','Projecció WEB: '+data.web_projection_status));
      
      if(!data.web_projection_status)target.append(node('p','El cobrament està confirmat. Consulta la recuperació canònica de projecció i correu.','manual-note'));
    }else if(data?.status==='REJECTED_REVIEW_REQUIRED'&&data.can_repeat===false){
      target.append(node('strong','Comanda rebutjada'),node('p','Revisa les dades i prepara una nova proposta si escau. No es pot tornar a enviar aquesta comanda.','manual-alert'));
    }else{
      target.append(node('strong','Resultat pendent de verificar'),node('p','No tornis a registrar el cobrament. Recupera la comanda original.','manual-alert'));
    }
    if(validLinkedCommand(data?.command_id)){
      target.append(node('p','Comanda: '+data.command_id,'manual-note'));
      const committed=!!target.querySelector('.manual-fiscal-result-summary');
      const button=node('button',committed?'Actualitzar ara':'Comprovar resultat',committed?'manual-button manual-outline manual-linked-refresh-button':'manual-button');button.type='button';
      button.addEventListener('click',async()=>{
        button.disabled=true;
        try{showLinkedResult(target,await callApi('LINKED_COLLECTION_STATUS',{command_id:data.command_id}));}
        catch(error){target.append(node('p',error.message,'manual-alert'));button.disabled=false;}
      });target.append(button);
    }
    if(target.querySelector('.manual-fiscal-result-summary')){target.classList.add('manual-linked-result');scheduleLinkedResultRefresh(target,data,'LINKED_COLLECTION_STATUS',showLinkedResult);}
  }
  function showUc004Result(target,data){
    markLinkedStage(target,5);
    target.replaceChildren();
    if(data?.status==='UC004_COMMITTED'&&data.can_repeat===false&&data.payment_registered===false
        &&typeof data.uuid_factura==='string'&&/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(data.uuid_factura)){
      appendFiscalResultSummary(target,data,'Factura emesa sense registrar cobrament');
      const link=node('a',manualDev||data.payment_status==='PAID'?'Consultar factura':'Consultar factura i enllaç de pagament');link.href=invoiceViewUrl(data.uuid_factura);
      link.target='_blank';link.rel='noopener noreferrer';target.append(link);appendLinkedDocument(target,data);appendLinkedInvoiceMail(target,'UC004',data.command_id,data);
    }else target.append(node('strong','Emissió pendent de verificar'),
      node('p','No repeteixis l’emissió. Recupera la comanda original.','manual-alert'));
    if(validLinkedCommand(data?.command_id)){
      const committed=!!target.querySelector('.manual-fiscal-result-summary');
      const b=node('button',committed?'Actualitzar ara':'Comprovar resultat',committed?'manual-button manual-outline manual-linked-refresh-button':'manual-button');b.type='button';
      b.addEventListener('click',async()=>{b.disabled=true;try{
        showUc004Result(target,await callApi('UC004_WORKSPACE_STATUS',{command_id:data.command_id}));
      }catch(error){target.append(node('p',error.message,'manual-alert'));b.disabled=false;}});target.append(b);
    }
    if(target.querySelector('.manual-fiscal-result-summary')){target.classList.add('manual-linked-result');scheduleLinkedResultRefresh(target,data,'UC004_WORKSPACE_STATUS',showUc004Result);}
  }
  function showUc023Result(target,data){
    markLinkedStage(target,5);
    target.replaceChildren();
    if(data?.status==='UC023_COMMITTED'&&data.can_repeat===false&&typeof data.uuid_factura==='string'
      &&/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(data.uuid_factura)){
      appendFiscalResultSummary(target,data,'Factura emesa i cobrament registrat');
      const link=node('a','Veure factura');link.href=invoiceViewUrl(data.uuid_factura);
      link.target='_blank';link.rel='noopener noreferrer';target.append(link);
      appendLinkedDocument(target,data);
      appendLinkedInvoiceMail(target,'UC023',data.command_id,data);
      target.append(node('p','Projecció WEB: '+(data.web_projection_status||'Pendent de verificar')));
      if(data.postcommit_recovery_available===true&&validLinkedCommand(data.command_id)){
        const recover=node('button','Recuperar projecció i resguard','manual-button');
        recover.type='button';
        recover.addEventListener('click',async()=>{
          recover.disabled=true;
          try{
            const result=await callApi('UC023_WORKSPACE_POSTCOMMIT_RECOVERY',{command_id:data.command_id});
            if(target.contains(recover))showUc023Result(target,result);
          }catch(error){
            if(target.contains(recover)){
              target.append(node('p','No s’ha pogut verificar la recuperació. Consulta el resultat original.','manual-alert'));
              recover.disabled=false;
            }
          }
        });target.append(recover);
      }
    }else{
      target.append(node('strong','Resultat de factura pendent de verificar'),
        node('p',data?.preparation==='BANK_REVIEW_RECORDED'?'Dades fiscals i evidència bancària registrades.':
          data?.preparation==='FISCAL_APPROVAL_RECORDED'?'Dades fiscals registrades; cobrament no verificat.':'No hi ha confirmació fiscal i econòmica durable.'),
        node('p','No repeteixis l’emissió ni el cobrament. Recupera la comanda original.','manual-alert'));
    }
    if(validLinkedCommand(data?.command_id)){
      target.append(node('p','Comanda: '+data.command_id,'manual-note'));
      const committed=!!target.querySelector('.manual-fiscal-result-summary');
      const b=node('button',committed?'Actualitzar ara':'Comprovar resultat',committed?'manual-button manual-outline manual-linked-refresh-button':'manual-button');b.type='button';
      b.addEventListener('click',async()=>{
        b.disabled=true;
        try{showUc023Result(target,await callApi('UC023_WORKSPACE_STATUS',{command_id:data.command_id}));}
        catch(error){target.append(node('p',error.message,'manual-alert'));b.disabled=false;}
      });target.append(b);
    }
    if(target.querySelector('.manual-fiscal-result-summary')){target.classList.add('manual-linked-result');scheduleLinkedResultRefresh(target,data,'UC023_WORKSPACE_STATUS',showUc023Result);}
  }
  function showHistoricalReceiptResult(target,data){
    markLinkedStage(target,5);
    target.replaceChildren();
    if(data?.status==='HISTORICAL_RECEIPT_COMMITTED'&&data.can_repeat===false&&data.creates_invoice===false&&data.creates_payment===false){
      target.append(node('h5','Cobrament original conciliat'),
        node('p','Import original: '+data.amount+' € · '+data.allocation_count+' assignacions fiscals verificades.'),
        node('p','No s’ha emès cap factura ni registrat un cobrament nou. Consulta les factures originals de la inscripció.','manual-note'));
    }else target.append(node('strong','Conciliació pendent de verificar'),
      node('p','No tornis a registrar el cobrament. Recupera la comanda original.','manual-alert'));
    if(validLinkedCommand(data?.command_id)){
      const committed=!!target.querySelector('.manual-fiscal-result-summary');
      const b=node('button',committed?'Actualitzar ara':'Comprovar resultat',committed?'manual-button manual-outline manual-linked-refresh-button':'manual-button');b.type='button';
      b.addEventListener('click',async()=>{b.disabled=true;try{
        showHistoricalReceiptResult(target,await callApi('HISTORICAL_RECEIPT_ASSIGNMENT_STATUS',{command_id:data.command_id}));
      }catch(error){target.append(node('p',error.message,'manual-alert'));b.disabled=false;}});target.append(b);
    }
  }
  function showSharedFiscalResult(target,data){
    markLinkedStage(target,5);
    target.replaceChildren();
    if(data?.status==='SHARED_FISCAL_COMMITTED'&&data.can_repeat===false&&validFiscalUuid(data.uuid_factura)&&typeof data.payment_registered==='boolean'){
      appendFiscalResultSummary(target,data,data.payment_registered?'Factura emesa i cobrament registrat':'Factura emesa sense registrar cobrament');
      const link=node('a','Veure factura');link.href=invoiceViewUrl(data.uuid_factura);
      link.target='_blank';link.rel='noopener noreferrer';target.append(link);
      appendLinkedDocument(target,data);
      appendLinkedInvoiceMail(target,'SHARED_FISCAL',data.command_id,data);
      if(data.payment_registered){
        if(data.collection_amount)target.append(node('p','Cobrament total: '+data.collection_amount+' €'));
        for(const invoice of data.invoices||[]){
          if(invoice.uuid_factura===data.uuid_factura||!validFiscalUuid(invoice.uuid_factura))continue;
          const previous=node('a','Factura existent '+invoice.num_visible+' · '+invoice.amount+' €');
          previous.href=invoiceViewUrl(invoice.uuid_factura);
          previous.target='_blank';previous.rel='noopener noreferrer';target.append(previous);
        }
        target.append(node('p','Projecció WEB: '+(data.web_projection_status||'Pendent de verificar')));
      }
      if(data.postcommit_recovery_available===true&&validLinkedCommand(data.command_id)){
        const recover=node('button','Recuperar projecció del cobrament','manual-button');recover.type='button';
        recover.addEventListener('click',async()=>{recover.disabled=true;try{
          await callApi('SHARED_WORKSPACE_RECOVER_PROJECTION',{command_id:data.command_id});
          showSharedFiscalResult(target,await callApi('SHARED_WORKSPACE_FISCAL_STATUS',{command_id:data.command_id}));
        }catch(error){target.append(node('p',error.message,'manual-alert'));recover.disabled=false;}});target.append(recover);
      }
    }else target.append(node('strong','Emissió PACK/GRUP pendent de verificar'),
      node('p','No repeteixis l’emissió ni el cobrament. Recupera la comanda original.','manual-alert'));
    if(validLinkedCommand(data?.command_id)){
      const committed=!!target.querySelector('.manual-fiscal-result-summary');
      const b=node('button',committed?'Actualitzar ara':'Comprovar resultat',committed?'manual-button manual-outline manual-linked-refresh-button':'manual-button');b.type='button';
      b.addEventListener('click',async()=>{b.disabled=true;try{
        showSharedFiscalResult(target,await callApi('SHARED_WORKSPACE_FISCAL_STATUS',{command_id:data.command_id}));
      }catch(error){target.append(node('p',error.message,'manual-alert'));b.disabled=false;}});target.append(b);
    }
    if(target.querySelector('.manual-fiscal-result-summary')){target.classList.add('manual-linked-result');scheduleLinkedResultRefresh(target,data,'SHARED_WORKSPACE_FISCAL_STATUS',showSharedFiscalResult);}
  }
  function showHistoricalFiscalResult(target,data){
    markLinkedStage(target,5);
    target.replaceChildren();
    if(data?.status==='HISTORICAL_FISCAL_COMMITTED'&&data.can_repeat===false&&validFiscalUuid(data.uuid_factura)&&data.payment_registered===false&&data.payment_reused===true){
      appendFiscalResultSummary(target,data,'Factura emesa amb el cobrament original');
      const link=node('a','Veure factura');link.href=invoiceViewUrl(data.uuid_factura);
      link.target='_blank';link.rel='noopener noreferrer';target.append(link);
      appendLinkedDocument(target,data);
      appendLinkedInvoiceMail(target,'HISTORICAL_FISCAL',data.command_id,data);
      target.append(node('p','Cobrament històric reutilitzat. No s’ha registrat cap moviment nou.','manual-note'));
    }else target.append(node('strong','Emissió històrica pendent de verificar'),
      node('p','No repeteixis l’emissió ni el cobrament. Recupera la comanda original.','manual-alert'));
    if(validLinkedCommand(data?.command_id)){
      const committed=!!target.querySelector('.manual-fiscal-result-summary');
      const b=node('button',committed?'Actualitzar ara':'Comprovar resultat',committed?'manual-button manual-outline manual-linked-refresh-button':'manual-button');b.type='button';
      b.addEventListener('click',async()=>{b.disabled=true;try{
        showHistoricalFiscalResult(target,await callApi('HISTORICAL_FISCAL_STATUS',{command_id:data.command_id}));
      }catch(error){target.append(node('p',error.message,'manual-alert'));b.disabled=false;}});target.append(b);
    }
    if(target.querySelector('.manual-fiscal-result-summary')){target.classList.add('manual-linked-result');scheduleLinkedResultRefresh(target,data,'HISTORICAL_FISCAL_STATUS',showHistoricalFiscalResult);}
  }
  function draftPdfActions(url){
    const sample=node('section',null,'manual-draft-pdf');
    const actions=node('div',null,'manual-draft-pdf-actions');
    const open=node('a','Obrir el PDF','manual-button');open.href=url;open.target='_blank';open.rel='noopener noreferrer';
    const download=node('a','Descarregar el PDF','manual-button manual-outline');download.href=url;download.download='factura-mostra.pdf';
    actions.append(open,download);
    sample.append(node('p','Consulta la maquetació exacta del SIF. Esborrany sense número ni QR fiscal.','manual-note'),actions);
    return sample;
  }
  function fiscalPaper(data,title,total){
    const paper=node('article',null,'manual-paper manual-review-summary');
    paper.setAttribute('aria-label','Previsualització fiscal no emesa');
    const lines=Array.isArray(data.display_lines)&&data.display_lines.length?data.display_lines:(data.lines||[]);
    const billing=data.billing||{},t=data.totals||{};
    const header=node('header',null,'manual-review-heading');
    header.append(node('h4','Resum de la factura'),node('span','Esborrany sense número fiscal','manual-review-state'));paper.append(header);
    const identity=node('div',null,'manual-review-identity'),recipient=node('section'),details=node('section');
    recipient.append(node('h4','Receptor fiscal'),node('strong',billing.name||'—'),node('p',billing.nif||'—'),
      node('p',[billing.address,billing.cp,billing.city].filter(Boolean).join(' · ')),
      node('p',[billing.province,billing.country].filter(Boolean).join(' · ')));
    details.append(node('h4','Dades de la factura'),node('p',title),node('p','Línies: '+lines.length));
    const contact=data.contact?.email||billing.email;
    if(contact)details.append(node('p','Contacte de lliurament: '+contact));
    if(t.iva_regim)details.append(node('p','Règim IVA: '+t.iva_regim+(t.exemption_reason?' · '+t.exemption_reason:'')));
    identity.append(recipient,details);paper.append(identity);
    const table=node('table',null,'manual-preview-table'),thead=node('thead'),tr=node('tr');
    // Only show columns supplied by the fiscal proposal, never derive a unit
    // price or quantity from a linked total (discounts/fractions may differ).
    const hasValue=value=>value!==null&&value!==undefined&&value!=='';
    const showQuantity=lines.some(line=>hasValue(line.quantity)),showPrice=lines.some(line=>hasValue(line.unit_price));
    const captions=['Concepte',...(showQuantity?['Q.']:[]),...(showPrice?['Preu']:[]),'Import'];
    for(const caption of captions){const th=node('th',caption);th.scope='col';tr.append(th);}
    thead.append(tr);table.append(thead);
    const body=node('tbody');
    for(const [i,line] of lines.entries()){
      const row=node('tr'),concept=node('td',line.concept||(i===0?data.product?.concept:line.discount_text)||'Línia '+(i+1),'manual-pdf-concept');
      if(line.detail)concept.append(node('div',line.detail,'manual-pdf-detail'));
      row.append(concept);
      if(showQuantity)row.append(node('td',hasValue(line.quantity)?String(line.quantity).replace(/\.00$/,''):'—'));
      if(showPrice)row.append(node('td',hasValue(line.unit_price)?euroText(line.unit_price):'—'));
      row.append(node('td',euroText(line.total),'manual-pdf-amount'));body.append(row);
    }
    table.append(body);const tableWrap=node('div',null,'manual-review-table-wrap');tableWrap.append(table);paper.append(tableWrap);
    const totals=node('dl',null,'manual-totals manual-pdf-totals manual-review-totals');
    if(t.discount&&t.discount!=='0.00'){
      appendDefinition(totals,'Preu original',euroText(t.gross??t.import_base));
      appendDefinition(totals,'Descomptes','−'+euroText(t.discount));
    }
    if(t.taxable_base!=null)appendDefinition(totals,'Base imposable',euroText(t.taxable_base));
    if((t.iva_amount??t.iva_import)!=null)appendDefinition(totals,'IVA',euroText(t.iva_amount??t.iva_import));
    appendDefinition(totals,'TOTAL FACTURA',euroText(total));paper.append(totals);
    if((data.lines||[]).some(x=>x.tax==='EXEMPT_E1'))paper.append(
      node('p','Classificació proposada: formació exempta E1, art. 20.Uno.9 LIVA. Pendent de validació fiscal.','manual-note'));
    if(Object.hasOwn(data,'draft_pdf_available')){
      try{
        if(data.draft_pdf_available!==true||typeof data.draft_pdf_base64!=='string'||data.draft_pdf_base64.length>6000000)throw new Error('Unavailable');
        const raw=atob(data.draft_pdf_base64);
        if(!raw.startsWith('%PDF-'))throw new Error('Invalid PDF');
        const url=URL.createObjectURL(new Blob([Uint8Array.from(raw,c=>c.charCodeAt(0))],{type:'application/pdf'}));
        paper.append(draftPdfActions(url));
        const observer=new MutationObserver(()=>{if(!paper.isConnected){observer.disconnect();URL.revokeObjectURL(url);}});
        observer.observe(root,{childList:true,subtree:true});
      }catch(error){paper.append(node('p','El PDF de mostra del SIF no està disponible. Torna a previsualitzar.','manual-alert'));}
    }
    return paper;
  }
  // One review component for ordinary independent and enrollment invoices.
  // Owners supply the fiscal proposal; this component never recalculates it.
  function renderFiscalReview(target,data,total,independent=false){
    const paper=fiscalPaper(data,'Factura ordinària',total);
    const heading=node('h3',"Previsualització abans d'emetre");
    const status=node('div',paper.querySelector('.manual-draft-pdf')
      ?'Resum i PDF de mostra preparats pel SIF. No s’ha emès cap factura.'
      :'Previsualització calculada pel servidor. Cap factura ni pagament no s’ha generat.','manual-note manual-fiscal-review-status');
    status.setAttribute('role','status');
    const warnings=node('div',null,'manual-preview-warnings manual-fiscal-review-warnings');
    warnings.setAttribute('role','note');
    if(Array.isArray(data.warnings)&&data.warnings.length){
      const list=node('ul');for(const warning of data.warnings)list.append(node('li',warning));warnings.append(list);
    }
    if(data.receipt?.notes)warnings.append(node('strong','Observacions internes del cobrament'),node('p',data.receipt.notes,'manual-internal-notes'));
    warnings.hidden=!warnings.children.length;
    const extras=node('div',null,'manual-fiscal-review-extras');
    const note=node('p','El resum és orientatiu. Quan estigui disponible, obre o descarrega la mostra PDF del SIF per comprovar-ne la maquetació. El número fiscal i el QR només es generen després de l’emissió.','manual-note');
    const approval=node('input');approval.type='checkbox';approval.required=true;approval.checked=false;
    const label=node('label',null,'manual-check');
    label.append(approval,document.createTextNode(" He revisat expressament el destinatari fiscal, les línies i la classificació proposada. Aquesta confirmació no autoritza encara l'emissió SIF."));
    if(independent){
      paper.id='manual-preview';status.id='manual-preview-status';warnings.id='manual-preview-warnings-outside';approval.id='manual-confirm-draft';
    }
    // Same inner structure and style regardless of the owner; the external
    // workflow controls remain with their original state machines.
    const content=node('div',null,'manual-fiscal-review-content');
    content.append(heading,status,paper,warnings,extras,note,label);target.replaceChildren(content);
    return {paper,status,approval,extras};
  }
  function uc023NotDispatched(result,id){
    return result?.status==='UC023_NOT_DISPATCHED'&&result.command_id===id
      &&result.dispatch_started===false&&result.creates_invoice===false&&result.creates_payment===false;
  }
  function appendUc023AdmissionNotice(target,codes){
    const panel=node('div',null,'manual-alert');
    panel.setAttribute('role','status');
    panel.append(node('strong','Emissió i cobrament no disponibles'),
      node('p','La proposta és correcta, però falta acreditar l’admissió del circuit. Aquesta proposta no ha iniciat cap emissió ni cobrament.'));
    const labels={
      PAY_CONFIG_ENV:'Entorn fiscal PAY no concordant',
      PAY_CONFIG_FISCAL_PAUSE:'Pausa fiscal de PAY no acreditada',
      PAY_UC023_EXECUTION_UNAVAILABLE:'Admissió fiscal PAY no acreditada',
      PAY_BANK_ACCOUNT_NOT_READY:'Compte del banc seleccionat no qualificat a PAY',
      INTRA_UC023_EXECUTION_UNAVAILABLE:'Admissió del transport INTRANET no acreditada',
      INTRA_PREVIOUS_FISCAL_COMMAND:'Recupera primer l’operació fiscal anterior',
      INTRA_PREVIOUS_COLLECTION_COMMAND:'Recupera primer el cobrament anterior'
    };
    const list=node('ul');
    for(const code of Array.isArray(codes)?codes:[]){
      if(typeof code!=='string')continue;
      const label=Object.hasOwn(labels,code)?labels[code]
        :/^(PAY|INTRA)_(SIF|INTRA)_([A-Z0-9_]{1,93})$/.test(code)
          ?(code.startsWith('PAY_')?'PAY: ':'INTRANET: ')+code.slice(code.indexOf('_')+1):null;
      if(label)list.append(node('li',label));
    }
    if(!list.children.length)list.append(node('li','No s’ha pogut determinar el requisit que bloqueja l’operació.'));
    panel.append(list,node('p','Cal revisar aquests requisits i tornar a previsualitzar la factura. No s’ha modificat cap configuració.','manual-note'));
    target.append(panel);
  }
  function appendUc023Fiscal(target,scope,collection,current,payerDocument=null,proposedAmount=null){
    const historicalFiscal=collection.mode==='EXISTING';
    const noPayment=collection.mode==='NONE',later=!noPayment&&scope.paid!=='0.00';
    const shared=scope.kind==='PACK'||scope.kind==='GRUP';
    const action=historicalFiscal?'HISTORICAL_FISCAL_PREVIEW':shared?'SHARED_WORKSPACE_FISCAL_PREVIEW':noPayment?'UC004_WORKSPACE_PREVIEW':later?'UC023_LATER_WORKSPACE_PREVIEW':'UC023_WORKSPACE_PREVIEW';
    const expectedStatus=historicalFiscal?'HISTORICAL_FISCAL_PREVIEW':shared?'SHARED_WORKSPACE_FISCAL_PREVIEW':noPayment?'UC004_FISCAL_PREVIEW':later?'UC023_LATER_FISCAL_PREVIEW':'UC023_FISCAL_PREVIEW';
    const wrapper=node('section',null,'manual-linked-fiscal-stage');
    const form=node('form',null,'manual-editor-grid manual-linked-editor');
    const fiscal=node('section',null,'manual-panel manual-editor-card manual-billing-card');
    fiscal.append(node('h3','Dades fiscals'));
    const mode=node('select');
    const modes=[['ORIGINAL',scope.kind==='GRUP'?'Dades del responsable del grup':'Dades de l’alumne'],['SAVED_ENTITY','Cercar entitat'],['CUSTOM','Introduir dades noves']];
    for(const [key,label] of modes){const option=node('option',label);option.value=key;mode.append(option);}
    function labelled(text,input,wide=false){const label=node('label',text,wide?'manual-full-row':null);label.append(input);return label;}
    fiscal.append(labelled('Recuperar dades fiscals',mode,true));
    const entityPanel=node('div',null,'manual-search');
    const term=node('input');term.maxLength=120;term.placeholder='Nom o NIF de l’entitat';term.type='search';
    const find=node('button','Cercar','manual-button');find.type='button';
    const entities=node('select');entities.required=false;
    const searchRow=node('div',null,'manual-inline');searchRow.append(term,find);
    entityPanel.append(node('label','Cercar entitat per raó social o CIF'),searchRow,labelled('Resultats',entities,true));
    fiscal.append(entityPanel);
    const fields=node('div',null,'manual-grid'),customFields={};
    for(const [key,label,max,wide] of [['name','Raó social / nom fiscal',160,false],['nif','CIF / NIF',32,false],['address','Adreça',200,true],['cp','Codi postal',20,false],['city','Població',100,false],['province','Província',100,false]]){
      const input=node('input');input.maxLength=max;customFields[key]=input;fields.append(labelled(label,input,wide));
    }
    const province=customFields.province;
    const country=node('input');country.value='ES';country.readOnly=true;fields.append(labelled('País',country));
    const linkedProvince=bindFiscalProvince({cp:customFields.cp,country,province});
    fiscal.append(fields);
    const person=node('section',null,'manual-subsection');person.append(node('h4','Responsable d’aquesta factura'));
    const personFields=node('div',null,'manual-grid'),personInputs={};
    for(const [key,label] of [['name','Nom'],['surname','Cognoms'],['email','Correu del responsable']]){
      const input=node('input');input.readOnly=true;personInputs[key]=input;personFields.append(labelled(label,input,key==='email'));
    }
    const contactNote=node('p',null,'manual-note');person.append(personFields,contactNote);fiscal.append(person);
    const concepts=node('section',null,'manual-panel manual-editor-card manual-concepts-card');
    concepts.append(node('h3','Conceptes de la factura'));
    const lineList=node('div',null,'manual-linked-lines');
    function renderLinkedLines(lines,canonical=false){
      lineList.replaceChildren();
      for(const [index,line] of lines.entries()){
        const wrap=node('article',null,'manual-line manual-linked-line');
        const discount=line.kind==='DISCOUNT'||line.source_type==='DISCOUNT'||String(line.amount??line.total??'').startsWith('-');
        const heading=node('div',null,'manual-line-heading');
        heading.append(node('strong','Línia '+(index+1)+' · '+(discount?'Descompte':'Concepte de la factura'),'manual-line-title'));
        const body=node('div',null,'manual-line-body');
        function fieldRead(label,value,wide=false){
          const labelBox=node('div',null,wide?'manual-full-row':'manual-linked-line-field');
          labelBox.append(node('span',label,'manual-line-label'),node('div',value||'Per validar','manual-line-value'));body.append(labelBox);
        }
        fieldRead('Concepte',line.concept,true);
        if(line.detail&&!(mode.value==='ORIGINAL'&&scope.kind!=='GRUP'))fieldRead('Detall',line.detail,true);
        fieldRead('Quantitat',line.quantity??'1');
        fieldRead(discount?'Import del descompte (€)':'Preu unitari (€)',line.unit_price??line.amount??null);
        const tax=canonical?(line.iva_regim==='EXEMPT'?'0 % · Exempt '+(line.exemption_reason??''):line.iva_pct!=null?line.iva_pct+' %':null)
          :(verifiedCoursePrice?'0 % · Exempt E1':null);
        fieldRead('IVA',tax);
        if(line.proposed_net!=null)fieldRead('Import net proposat',euroText(line.proposed_net),true);
        const subtotal=line.import_base??line.base??line.amount??null;
        body.append(node('p','Import abans d’IVA: '+(subtotal===null?'Per validar':euroText(subtotal)),'manual-line-subtotal'));
        wrap.append(heading,body);lineList.append(wrap);
      }
    }
    const original=scope.original_pricing;
    const whole=projectedMoney(proposedAmount)!==null&&projectedMoney(proposedAmount)===projectedMoney(scope.net);
    const verifiedCoursePrice=scope.kind==='CURS'&&whole&&original?.state==='VERIFIED_ORIGINAL_PRICE'&&Array.isArray(original.lines)&&original.lines.length>0;
    const provisionalLines=whole&&original?.state==='VERIFIED_ORIGINAL_PRICE'&&Array.isArray(original.lines)&&original.lines.length
      ?original.lines:scope.members.map(member=>({
        concept:member.title,proposed_net:scope.members.length===1?proposedAmount:null,detail:[member.student,member.start&&member.end?member.start.split('-').reverse().join('/')+' – '+member.end.split('-').reverse().join('/'):''].filter(Boolean).join(' · ')
      }));
    renderLinkedLines(provisionalLines);
    concepts.append(lineList);
    const totalCard=node('div',null,'manual-editor-totals');
    const totalLabel=node('div',null,'manual-original-line');
    totalLabel.append(node('strong','Total factura proposat'),node('strong',projectedMoney(proposedAmount)===null?'A validar al SIF':euroText(proposedAmount)));
    totalCard.append(totalLabel,node('p','Els imports de línia i l’IVA es confirmen amb la proposta fiscal del SIF.','manual-note'));
    concepts.append(totalCard);
    const preview=node('button','Previsualitzar factura →','manual-button');preview.type='submit';
    const actions=node('div',null,'manual-actions manual-full-row');actions.append(preview);
    const output=node('div',null,'manual-subsection');output.setAttribute('aria-live','polite');
    const sourceNotice=node('p',null,'manual-note');fiscal.append(sourceNotice);
    let revision=0,entityLoad=0,selectedEntity=null,loadingEntity=false,dispatched=false;
    function invalidate(){revision++;output.replaceChildren();previous.hidden=false;renderLinkedLines(provisionalLines);preview.disabled=mode.value==='SAVED_ENTITY'&&(!selectedEntity||loadingEntity);setWorkflowStage(3);}
    function fill(data){
      for(const [key,input] of Object.entries(customFields))input.value=String(data?.billing?.[key]??'');
      country.value=String(data?.billing?.country||'ES');
      const suggestion=String(data?.province_suggestion||'');
      if(!province.value&&suggestion)province.value=suggestion;
      linkedProvince?.reset(!data?.billing?.province?suggestion:'');
      for(const [key,input] of Object.entries(personInputs))input.value=String(data?.contact?.[key]??'');
    }
    function sync(){
      entityLoad++;loadingEntity=false;selectedEntity=null;entities.value='';
      const saved=mode.value==='SAVED_ENTITY',custom=mode.value==='CUSTOM';
      entityPanel.hidden=!saved;entities.required=saved;
      for(const [key,input] of Object.entries(customFields)){input.readOnly=!custom&&key!=='province';input.required=custom||key==='province';}
      fill(mode.value==='ORIGINAL'?scope.original_billing:null);
      if(custom){sourceNotice.textContent='Introdueix les dades fiscals noves.';contactNote.textContent='Per enviar a un responsable nou, cerca una entitat amb contacte desat. Si no consta un contacte acreditat, el correu s’envia a Gestió.';}
      else if(saved){sourceNotice.textContent='Selecciona una entitat per recuperar les seves dades fiscals.';contactNote.textContent='Es recupera el responsable principal desat.';}
      else{sourceNotice.textContent=scope.original_billing?'Dades de la inscripció. El SIF les validarà abans d’emetre.':'No s’han pogut recuperar totes les dades originals. El SIF comprovarà el destinatari; pots cercar una entitat o completar dades noves.'; contactNote.textContent='Es recupera el contacte original de la compra.';}
      invalidate();
    }
    mode.addEventListener('change',sync);
    const changedFiscalField=e=>{if(e.target!==term&&e.target!==mode&&e.target!==entities)invalidate();};
    // Native autofill can commit only a change event. A delayed preview for
    // the previous postal address must not be approved against new fields.
    form.addEventListener('input',changedFiscalField);
    form.addEventListener('change',changedFiscalField);
    find.addEventListener('click',async()=>{
      selectedEntity=null;fill(null);loadingEntity=false;invalidate();const gen=++entityLoad;find.disabled=true;entities.replaceChildren();
      try{
        const found=await callApi('SEARCH_ENTITY',{term:term.value.trim()});
        if(!current()||gen!==entityLoad||mode.value!=='SAVED_ENTITY')return;
        const empty=node('option','Selecciona una entitat');empty.value='';entities.append(empty);
        for(const e of found.entities||[]){if(!Number.isInteger(e.id)||e.id<1)continue;
          const option=node('option',[e.name,e.nif,e.city].filter(Boolean).join(' · '));option.value=String(e.id);entities.append(option);}
        sourceNotice.textContent=entities.options.length>1?'Selecciona una entitat dels resultats.':'No s’han trobat entitats.';
      }catch(error){if(current()&&gen===entityLoad)sourceNotice.textContent=error.message;}
      finally{find.disabled=false;}
    });
    entities.addEventListener('change',async()=>{
      const id=Number(entities.value),gen=++entityLoad;selectedEntity=null;loadingEntity=Number.isSafeInteger(id)&&id>0;fill(null);invalidate();
      if(!loadingEntity)return;
      try{
        const result=await callApi('DETAIL_ENTITY',{entity_id:id});
        if(!current()||gen!==entityLoad||mode.value!=='SAVED_ENTITY'||Number(entities.value)!==id)return;
        if(result.status!=='READ_ONLY'||!result.proposal?.billing)throw new Error('Dades de l’entitat no disponibles.');
        selectedEntity=id;fill(result.proposal);sourceNotice.textContent='Entitat recuperada. Revisa les dades i la província.';
        if(!result.proposal.contact?.email)contactNote.textContent='No consta un responsable principal amb correu acreditat. Es podrà enviar a Gestió.';
        else contactNote.textContent='Responsable principal de l’entitat.';
      }catch(error){if(current()&&gen===entityLoad)sourceNotice.textContent=error.message;}
      finally{if(gen===entityLoad){loadingEntity=false;invalidate();}}
    });
    form.append(fiscal,concepts,actions);wrapper.append(form,output);
    const advance=node('button','Continuar a factura →','manual-button manual-linked-fiscal-next');advance.type='button';
    const previous=node('button','← Tornar a operació i cobrament','manual-button manual-outline');previous.type='button';
    wrapper.prepend(previous);wrapper.hidden=true;target.append(advance,wrapper);
    const collectionPanel=target.closest('.manual-linked-collection');
    function invoiceScreen(open){
      if(!current()||linkedDispatching||dispatched)return;
      wrapper.hidden=!open;target.classList.toggle('manual-linked-invoice-stage',open);
      collectionPanel?.classList.toggle('manual-linked-invoice-stage',open);
      enrollmentDetail.classList.toggle('manual-invoice-editing',open);
      form.hidden=false;
      setWorkflowStage(open?3:2);
      if(open){mode.focus({preventScroll:true});if(root.getBoundingClientRect().top<0)root.scrollIntoView({block:'start',behavior:'instant'});}else advance.focus({preventScroll:true});
    }
    advance.addEventListener('click',()=>invoiceScreen(true));
    previous.addEventListener('click',()=>{if(dispatched||linkedDispatching)return;invalidate();invoiceScreen(false);});
    sync();setWorkflowStage(2);
    form.addEventListener('submit',async e=>{
      e.preventDefault();if(!current()||linkedDispatching||dispatched||loadingEntity||(mode.value==='SAVED_ENTITY'&&!selectedEntity))return;
      const gen=++revision,valid=()=>current()&&gen===revision&&wrapper.isConnected;
      let billing={mode:mode.value};
      if(mode.value==='CUSTOM'){
        billing.custom=Object.fromEntries(Object.entries(customFields).map(([k,v])=>[k,v.value.trim()]));
        billing.custom.country='ES';billing.custom.nif=billing.custom.nif.toUpperCase();
      }else{
        billing.province=province.value.trim();
        if(mode.value==='SAVED_ENTITY')billing.entity_id=selectedEntity;
      }
      preview.disabled=true;output.replaceChildren(node('p','Preparant la factura amb les dades del SIF…'));
      try{
        const request={search_id:enrollmentSearchId,scope_key:scope.key,collection,billing};
        if(payerDocument!==null)request.payer_document=payerDocument;
        const data=await callApi(action,request);
        if(!valid())return;
        if(data.status!==expectedStatus||data.simulation!==true||data.creates_invoice!==false
          ||data.creates_payment!==false||!Array.isArray(data.lines)||!data.billing)throw new Error('Previsualització fiscal no verificada.');
        renderLinkedLines(data.lines,true);
        const review=renderFiscalReview(output,data,data.total);
        form.hidden=true;previous.hidden=true;
        const edit=node('button','← Editar dades fiscals','manual-button manual-outline');edit.type='button';
        edit.addEventListener('click',()=>{if(!valid()||linkedDispatching)return;form.hidden=false;invalidate();mode.focus({preventScroll:true});});
        markLinkedStage(output,3);
        if(historicalFiscal&&data.historical_routing){
          const route=data.historical_routing,summary=node('dl');
          appendDefinition(summary,'Cobrament original (ja registrat)',route.original_amount+' €');
          if(route.already_assigned_amount&&route.already_assigned_amount!=='0.00')appendDefinition(summary,'Import ja assignat',route.already_assigned_amount+' €');
          appendDefinition(summary,'Assignació a factures existents',route.existing_amount+' €');
          appendDefinition(summary,'Nova factura (import descobert)',route.new_amount+' €');
          review.extras.append(summary,node('p','No es registrarà cap moviment bancari nou.','manual-note'));
          if(data.tpv_handoff===true)review.extras.append(node('p','Es completarà la vinculació de l’operació original de Redsys.','manual-note'));
        }
        if(data.recipient_compatible===false)review.extras.append(node('p','La factura anterior fixa un destinatari fiscal diferent. Per canviar-lo cal rectificar-la; no es pot emetre una segona factura amb aquestes dades.','manual-alert'));
        let delivery=null,mailConfirm=null,consent=null;
        let mailStage=null;
        if(data.mail_previews?.GESTIO&&data.mail_previews.copy==='resguard.gestio@formacio.prisma.cat'){
          const mail=node('section',null,'manual-subsection manual-review-mail-panel'),recipient=node('select'),sample=node('div',null,'manual-email-preview');
          mail.append(node('h5','Previsualització del correu'));
          const choices=data.mail_previews;
          const empty=node('option','Selecciona el destinatari');empty.value='';empty.disabled=true;recipient.append(empty);
          for(const [key,label] of [['GESTIO','Gestió'],['CONTACT',mode.value==='SAVED_ENTITY'||scope.kind==='GRUP'?'Persona responsable':'Destinatari habitual']]){
            if(!choices[key])continue;
            const option=node('option',label+' · '+choices[key].to);option.value=key;recipient.append(option);
          }
          function showDraftMail(){
            delivery=recipient.value||null;const message=choices[recipient.value];
            if(!mail.hidden)markLinkedStage(output,4);
            if(consent)consent.checked=false;
            if(mailConfirm)mailConfirm.disabled=!message?.html||!consent?.checked;
            if(!message?.html){
              delivery=null;sample.replaceChildren(node('p','Selecciona a qui enviem la factura per veure el correu.','manual-note'));return;}
            sample.replaceChildren(mailPreviewHeader(message,choices.copy),canonicalMailBody(message),mailAttachmentNote());
          }
          recipient.addEventListener('change',showDraftMail);mail.append(labelled('Enviar factura a',recipient),sample);
          recipient.value=choices.CONTACT?'CONTACT':'GESTIO';mail.hidden=true;showDraftMail();
          mail.append(node('p','El número real s’assignarà en emetre. El destinatari quedarà reservat amb la comanda original.','manual-note'));
          mailStage=separateFiscalReview(output,mail,()=>valid()&&!linkedDispatching,n=>markLinkedStage(output,n),review.approval,edit);
        }else{
          review.extras.append(node('p','No s’ha pogut recuperar la plantilla del correu del SIF. Torna a previsualitzar la factura abans de continuar.','manual-alert'));
          const actions=node('div',null,'manual-actions manual-fiscal-review-actions');actions.append(edit);output.append(actions);
        }

        const showResult=historicalFiscal?showHistoricalFiscalResult:shared?showSharedFiscalResult:noPayment?showUc004Result:showUc023Result;
        const uncertain=historicalFiscal?'HISTORICAL_FISCAL_OUTCOME_UNCERTAIN':shared?'SHARED_FISCAL_OUTCOME_UNCERTAIN':noPayment?'UC004_OUTCOME_UNCERTAIN':'UC023_OUTCOME_UNCERTAIN';
        if(validLinkedCommand(data.pending_command)){
          dispatched=true;previous.hidden=true;const item=node('div');output.replaceChildren(item);showResult(item,{command_id:data.pending_command,status:uncertain});
        }else if(validLinkedCommand(data.execution_command)){
          if(!mailStage)return;
          const id=data.execution_command;const confirm=node('button',historicalFiscal?'Confirmar i emetre factura del cobrament existent':noPayment?'Confirmar i emetre factura pendent de cobrament':'Confirmar i emetre factura amb cobrament','manual-button');confirm.type='button';
          mailConfirm=confirm;confirm.disabled=true;
          const confirmPanel=node('section',null,'manual-confirm-card');
          const facts=node('dl',null,'manual-settlement-facts');
          appendDefinition(facts,'Destinatari fiscal',data.billing.name||'—');
          appendDefinition(facts,'Total de la factura',euroText(data.total));
          appendDefinition(facts,'Operació',historicalFiscal?'Cobrament existent':noPayment?'Factura pendent de cobrament':collection.mode==='TRANSFER'?'Transferència rebuda':'Cobrament acreditat');
          consent=node('input');consent.type='checkbox';
          const consentLabel=node('label',null,'manual-check');
          consentLabel.append(consent,document.createTextNode(' Confirmo les dades, els imports i el destinatari del correu'+(collection.mode==='TRANSFER'?' i que he comprovat la transferència.':'.')));
          consent.addEventListener('change',()=>{confirm.disabled=!delivery||!consent.checked;});
          confirmPanel.append(node('h4','Confirmar operació'),facts,consentLabel,confirm);
          mailStage.append(confirmPanel);
          confirm.addEventListener('click',async()=>{
            if(!delivery||!consent?.checked||!review.approval.checked||!valid()||linkedDispatching||!confirm.isConnected||!mailStage||mailStage.hidden)return;
            dispatched=true;previous.hidden=true;linkedDispatching=true;confirm.disabled=true;
            markLinkedStage(output,5);const item=node('div');output.replaceChildren(node('p','Enviant la comanda original…'),item);
            const controls=Array.from(form.querySelectorAll('input,select,button'),input=>[input,input.disabled]);
            for(const [input] of controls)input.disabled=true;
            try{
              const result=await callApi(historicalFiscal?'EXECUTE_HISTORICAL_FISCAL':shared?'EXECUTE_SHARED_WORKSPACE_FISCAL':noPayment?'EXECUTE_UC004_WORKSPACE':'EXECUTE_UC023_WORKSPACE',{command_id:id,delivery});
              if(!historicalFiscal&&!shared&&!noPayment&&uc023NotDispatched(result,id)){
                // Explicit server proof: exact command remained PREPARED.
                // All other failures must preserve the uncertain outcome.
                dispatched=false;
                for(const [input,disabled] of controls)input.disabled=disabled;
                form.hidden=false;invalidate();
                appendUc023AdmissionNotice(output,result.execution_blockers);
              }else showResult(item,result);
            }catch(error){showResult(item,{command_id:id,status:uncertain});}
            finally{linkedDispatching=false;loadLinkedHistory();}
          });
        }else if(!historicalFiscal&&!shared&&!noPayment)appendUc023AdmissionNotice(mailStage||output,data.execution_blockers);
        else output.append(node('p',historicalFiscal?'Mode transitori: emissió del cobrament existent desactivada. No es generarà cap moviment nou.':noPayment?'Mode transitori: factura pendent de cobrament; no es registra cap moviment. Emissió desactivada.':'Mode transitori: emissió i cobrament encara desactivats.','manual-note'));
      }catch(error){if(valid()){form.hidden=false;previous.hidden=false;setWorkflowStage(3);output.replaceChildren(node('p',error.message,'manual-alert'));}}
      finally{if(valid()&&!dispatched)preview.disabled=false;}
    });
  }
  function recoveryNeeded(c,pending){return (validLinkedCommand(pending)&&c?.command_id===pending)||/UNCERTAIN|PENDING|REVIEW/.test(String(c?.status))||c?.postcommit_recovery_available===true;}
  async function loadLinkedHistory(){
    const gen=++linkedHistoryGeneration;linkedRecover.disabled=true;
    const recoveryPanel=document.getElementById('manual-linked-recovery-panel');
    linkedHistory.replaceChildren(node('p','Recuperant operacions…'));
    try{
      const [ordinary,first,before,sharedFiscal,historical,historicalFiscal,specialist]=await Promise.allSettled([callApi('LINKED_COLLECTION_RECENT',{}),callApi('UC023_WORKSPACE_RECENT',{}),callApi('UC004_WORKSPACE_RECENT',{}),callApi('SHARED_WORKSPACE_FISCAL_RECENT',{}),callApi('HISTORICAL_RECEIPT_ASSIGNMENT_RECENT',{}),callApi('HISTORICAL_FISCAL_RECENT',{}),callApi('SPECIALIST_WORKSPACE_RECENT',{})]);
      if(gen!==linkedHistoryGeneration)return;
      linkedHistory.replaceChildren();
      const diagnostics=[];
      const validOrdinary=ordinary.status==='fulfilled'&&ordinary.value.status==='LINKED_COLLECTION_RECENT'&&Array.isArray(ordinary.value.commands);
      const data=validOrdinary?ordinary.value:{commands:[]};
      if(!validOrdinary)diagnostics.push('Cobraments ordinaris: '+(ordinary.reason?.message||'Resposta no confirmada.'));
      const list=[...data.commands];
      if(validLinkedCommand(data.pending_command)&&!list.some(x=>x.command_id===data.pending_command))
        list.unshift({command_id:data.pending_command,status:'OUTCOME_UNCERTAIN',can_repeat:false});
      for(const entry of list.filter(c=>recoveryNeeded(c,data.pending_command))){
        if(!validLinkedCommand(entry?.command_id))continue;
        const item=node('div',null,'manual-enrollment-member');showLinkedResult(item,entry);linkedHistory.append(item);
      }
      if(first.status==='fulfilled'&&Array.isArray(first.value.commands)){
        const firstList=[...first.value.commands];
        if(validLinkedCommand(first.value.pending_command)&&!firstList.some(x=>x.command_id===first.value.pending_command))
          firstList.unshift({command_id:first.value.pending_command,status:'UC023_OUTCOME_UNCERTAIN'});
        for(const entry of firstList.filter(c=>recoveryNeeded(c,first.value.pending_command))){
          if(!validLinkedCommand(entry?.command_id))continue;
          const item=node('div',null,'manual-enrollment-member');showUc023Result(item,entry);linkedHistory.append(item);
        }
      }else diagnostics.push('UC023: '+(first.reason?.message||'Resposta no confirmada.'));
      if(before.status==='fulfilled'&&Array.isArray(before.value.commands)){
        const beforeList=[...before.value.commands];
        if(validLinkedCommand(before.value.pending_command)&&!beforeList.some(x=>x.command_id===before.value.pending_command))
          beforeList.unshift({command_id:before.value.pending_command,status:'UC004_OUTCOME_UNCERTAIN'});
        for(const entry of beforeList.filter(c=>recoveryNeeded(c,before.value.pending_command))){
          if(!validLinkedCommand(entry?.command_id))continue;
          const item=node('div',null,'manual-enrollment-member');showUc004Result(item,entry);linkedHistory.append(item);
        }
      }else diagnostics.push('UC004: '+(before.reason?.message||'Resposta no confirmada.'));
      if(sharedFiscal.status==='fulfilled'&&Array.isArray(sharedFiscal.value.commands)){
        const sharedList=[...sharedFiscal.value.commands];
        if(validLinkedCommand(sharedFiscal.value.pending_command)&&!sharedList.some(x=>x.command_id===sharedFiscal.value.pending_command))
          sharedList.unshift({command_id:sharedFiscal.value.pending_command,status:'SHARED_FISCAL_OUTCOME_UNCERTAIN'});
        for(const entry of sharedList.filter(c=>recoveryNeeded(c,sharedFiscal.value.pending_command))){
          if(!validLinkedCommand(entry?.command_id))continue;
          const item=node('div',null,'manual-enrollment-member');showSharedFiscalResult(item,entry);linkedHistory.append(item);
        }
      }else diagnostics.push('PACK/GRUP: '+(sharedFiscal.reason?.message||'Resposta no confirmada.'));
      if(historical.status==='fulfilled'&&Array.isArray(historical.value.commands)){
        const list=[...historical.value.commands];
        if(validLinkedCommand(historical.value.pending_command)&&!list.some(x=>x.command_id===historical.value.pending_command))
          list.unshift({command_id:historical.value.pending_command,status:'HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN'});
        for(const entry of list.filter(c=>recoveryNeeded(c,historical.value.pending_command))){
          if(!validLinkedCommand(entry?.command_id))continue;
          const item=node('div',null,'manual-enrollment-member');showHistoricalReceiptResult(item,entry);linkedHistory.append(item);
        }
      }else diagnostics.push('Conciliacions: '+(historical.reason?.message||'Resposta no confirmada.'));
      if(historicalFiscal.status==='fulfilled'&&Array.isArray(historicalFiscal.value.commands)){
        const list=[...historicalFiscal.value.commands];
        if(validLinkedCommand(historicalFiscal.value.pending_command)&&!list.some(x=>x.command_id===historicalFiscal.value.pending_command))
          list.unshift({command_id:historicalFiscal.value.pending_command,status:'HISTORICAL_FISCAL_OUTCOME_UNCERTAIN'});
        for(const entry of list.filter(c=>recoveryNeeded(c,historicalFiscal.value.pending_command))){
          if(!validLinkedCommand(entry?.command_id))continue;
          const item=node('div',null,'manual-enrollment-member');showHistoricalFiscalResult(item,entry);linkedHistory.append(item);
        }
      }else diagnostics.push('Factures històriques: '+(historicalFiscal.reason?.message||'Resposta no confirmada.'));
      if(specialist.status==='fulfilled'&&Array.isArray(specialist.value.commands)){
        const list=[...specialist.value.commands];
        if(validFiscalUuid(specialist.value.pending_command)&&!list.some(x=>x.command_id===specialist.value.pending_command))list.unshift({command_id:specialist.value.pending_command,status:'SPECIALIST_OUTCOME_UNCERTAIN'});
        for(const entry of list.filter(c=>recoveryNeeded(c,specialist.value.pending_command))){const item=node('div',null,'manual-enrollment-member');showSpecialistResult(item,entry);linkedHistory.append(item);}
      }else diagnostics.push('REGAL/USOC: '+(specialist.reason?.message||'Resposta no confirmada.'));
      const responses=[ordinary,first,before,sharedFiscal,historical,historicalFiscal,specialist];
      let externalPending=false;
      if(root.dataset.environment==='development'){
        try{const x=await callApi('EXTERNAL_TPV_WORKSPACE_CURRENT',{});if(gen!==linkedHistoryGeneration)return;if(x.pending){externalPending=true;externalTpvPending(linkedHistory,x.pending,()=>gen===linkedHistoryGeneration);}}catch(e){if(gen!==linkedHistoryGeneration)return;externalPending=true;diagnostics.push('TPV extern: '+(e.message||'Resposta no confirmada.'));}
      }
      const hasPending=externalPending||responses.some(r=>r.status==='fulfilled'&&(validLinkedCommand(r.value.pending_command)||(r.value.commands||[]).some(c=>recoveryNeeded(c,r.value.pending_command))));
      recoveryPanel.hidden=!hasPending&&!diagnostics.length&&validOrdinary&&responses.every(r=>r.status==='fulfilled'&&Array.isArray(r.value.commands));
      recoveryPanel.querySelector('strong').textContent=diagnostics.length?'Recuperació incompleta · cal comprovar els resultats abans de repetir una operació':'Operacions pendents de confirmar';
      if(diagnostics.length){
        const detail=node('details',null,'manual-recovery-diagnostics');
        detail.append(node('summary','Veure incidències de recuperació ('+diagnostics.length+')'));
        const list=node('ul');
        for(const message of diagnostics)list.append(node('li',message));
        detail.append(list);linkedHistory.append(detail);
      }
      if(!linkedHistory.childNodes.length)linkedHistory.append(node('p','No hi ha operacions enviades per recuperar.'));
    }catch(error){if(gen===linkedHistoryGeneration){recoveryPanel.hidden=false;recoveryPanel.querySelector('strong').textContent='No s’ha pogut comprovar la recuperació';linkedHistory.replaceChildren(node('p',error.message,'manual-alert'));}}
    finally{if(gen===linkedHistoryGeneration)linkedRecover.disabled=false;}
  }
  linkedRecover.addEventListener('click',loadLinkedHistory);
  function appendExistingInvoiceAction(target,invoice,allowCorrection,current){
    if(!invoice||!validFiscalUuid(invoice.uuid_factura)||typeof invoice.num_visible!=='string')return;
    const item=node('div',null,'manual-enrollment-member');
    const link=node('a','Consultar factura '+invoice.num_visible);
    link.href=invoiceViewUrl(invoice.uuid_factura);
    link.target='_blank';link.rel='noopener noreferrer';item.append(link);
    if(typeof invoice.amount==='string')item.append(node('p','Import assignat: '+invoice.amount+' €'));
    if(allowCorrection&&!invoice.rectificative){
      const fix=node('button','Preparar rectificativa o canvi de dades fiscals','manual-button manual-outline');fix.type='button';
      fix.addEventListener('click',()=>{
        if(!current()||linkedDispatching||issueDispatched||issueRecoveryPending||busy)return;
        invoiceType.value='RECTIFICATION';syncOrigin();
        originalCriterion.value='factNum';originalCriterion.dispatchEvent(new Event('change'));
        originalTerm.value=invoice.num_visible;
        document.getElementById('manual-original-invoice-search').requestSubmit();
      });item.append(fix);
    }
    target.append(item);
  }
  function validFiscalUuid(v){return typeof v==='string'&&/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(v);}
  function appendLinkedCollection(scope){
    const panel=node('section',null,'manual-subsection manual-linked-collection');
    const controls=node('form',null,'manual-grid');
    const select=node('select');
    const prior=(scope.related_invoices?.items||[]).filter(inv=>inv.before_payment&&!inv.rectificative&&inv.invoice_status==='ISSUED'&&['PENDING','UNPAID','PARTIAL'].includes(inv.payment_status));
    if(prior.length)panel.append(node('p','Factura anterior al cobrament: '+prior.map(inv=>inv.num_visible).join(', ')+' · el cobrament es concilia sobre la factura original, sense emetre una segona factura.','manual-route-card'));
    for(const [key,label] of [['NONE','Encara no s’ha cobrat'],['TRANSFER','Registrar una transferència'],['TPV','Registrar un TPV'],['TPV_NEW','Cobrar ara amb targeta'],['EXISTING','Consultar un cobrament ja registrat']]){
      if(scope.invoice_lookup_uuid&&!['TRANSFER','TPV_NEW',...(['PACK','GRUP'].includes(scope.kind)?['TPV']:[])].includes(key))continue;
      if(key==='NONE'&&(prior.length||scope.has_legacy_invoice_reference||!(projectedMoney(scope.pending)>0)||projectedMoney(scope.paid)!==0))continue;
      
      if(key==='TPV_NEW'&&(!(projectedMoney(scope.pending)>0)&&!prior.length))continue;
      // Do not advertise a new checkout for a shared purchase without its own supported invitation.
      if(key==='TPV_NEW'&&!prior.length&&scope.kind!=='CURS')continue;
      if(scope.historical_search===true&&key!=='EXISTING'&&key!=='TPV')continue;
      const option=node('option',label);option.value=key;select.append(option);
    }
    function labelled(label,input){const box=node('label',label);box.append(input);return box;}
    select.hidden=true;controls.append(select);
    select.value=defaultLinkedCollectionMode(Array.from(select.options,o=>o.value),scope,prior);
    const choices=receiptChoices(select,()=>sync());controls.append(choices.box);
    const details=node('div',null,'manual-grid');details.hidden=true;
    const reference=node('input');reference.type='text';reference.maxLength=120;
    const referenceLabel=node('label'),referenceCaption=node('span','Referència del cobrament');
    referenceLabel.append(referenceCaption,reference);
    const bank=node('select');
    for(const name of ['BBVA','CAIXA']){const o=node('option',name==='CAIXA'?'CaixaBank':name);o.value=name;bank.append(o);}
    const date=node('input');date.type='date';
    const amount=node('input');amount.type='text';amount.inputMode='decimal';amount.placeholder='Import real rebut';
    const fields=[labelled('Banc',bank),labelled('Data del cobrament',date),labelled('Import del cobrament (€)',amount)];
    const payer=node('input');payer.maxLength=40;payer.type='text';
    const payerBox=labelled('NIF/DNI del pagador que consta a la transferència',payer);payerBox.hidden=true;
    const shared=['PACK','GRUP'].includes(scope.kind);
    const referenceKind=node('select');
    for(const [value,title] of [['TPV','TPV / targeta'],['EXISTING','Altre cobrament ja registrat']]){
      const option=node('option',title);option.value=value;referenceKind.append(option);
    }
    const referenceKindBox=labelled('Tipus de cobrament',referenceKind);
    const hasBoth=Array.from(select.options).some(o=>o.value==='TPV')&&Array.from(select.options).some(o=>o.value==='EXISTING');
    referenceKind.addEventListener('change',()=>{select.value=referenceKind.value;sync();});
    details.append(referenceKindBox,referenceLabel,...fields,payerBox);controls.append(details);
    const before=node('div',null,'manual-route-card manual-before-payment-card');before.append(node('strong','Factura abans de pagar'),node('p','Pots preparar la factura pendent aquí amb les dades d’aquesta compra. També pots obrir el circuit de factura abans de pagar per seleccionar altres inscripcions.'));const route=node('a','Generar factura abans de pagar →','manual-button');route.href='/alumnes/genera-factura-abans-pagar/';before.append(route);controls.append(before);
    const tpvHelp=node('p','Indica la comanda del pagament que ja s’ha fet. Comprovarem si consta el cobrament i si té factura; no es farà cap càrrec nou. Si falta el registre, només es podrà completar amb una confirmació bancària acreditada.','manual-note');
    controls.append(tpvHelp);
    const externalSearchId=enrollmentSearchId;
    const externalTpv=externalRecoveryControl({search_id:externalSearchId,scope_key:scope.key},reference,()=>enrollmentSearchId===externalSearchId&&selectedScopeKey===scope.key&&!linked.hidden&&panel.isConnected&&select.value==='TPV'&&!linkedDispatching&&!issueDispatched&&!issueRecoveryPending,scope,{amount,date});
    controls.append(externalTpv);
    const newTpv=node('div',null,'manual-route-card');
    newTpv.append(node('strong','Nou cobrament per targeta'));
    const payable=prior.filter(inv=>validFiscalUuid(inv.uuid_factura));
    if(payable.length){
      newTpv.append(node('p','Obre la factura existent i utilitza el seu circuit de pagament quan estigui disponible. No creïs una altra factura ni reutilitzis una comanda antiga.'));
      for(const inv of payable){
        const link=node('a','Obrir factura '+inv.num_visible,'manual-button manual-outline');
        link.href=invoiceViewUrl(inv.uuid_factura);link.target='_blank';link.rel='noopener noreferrer';newTpv.append(link);
      }
    }else if(scope.has_legacy_invoice_reference||scope.invoice_lookup_uuid){
      newTpv.append(node('p','Ja consta una referència de factura. Consulta la factura original i el seu saldo abans de preparar un nou cobrament.'));
      const link=node('a','Consultar factures','manual-button manual-outline');link.href=invoiceListUrl();newTpv.append(link);
    }else{
      if(scope.kind==='CURS'&&scope.members.length===1&&Number.isSafeInteger(scope.members[0].enrollment_id)&&scope.members[0].enrollment_id>0){
        newTpv.append(node('p','Facilita l’enllaç de pagament a l’alumne. El seu accés es verifica amb el circuit de confirmació del correu de la inscripció; serà l’alumne qui autoritzi el pagament. No es registra res fins a la confirmació de Redsys.'));
        const checkout=node('button','Obtenir enllaç segur amb verificació del correu','manual-button');
        checkout.type='button';
        const outcome=node('div',null,'manual-receipt-result');outcome.setAttribute('aria-live','polite');
        checkout.addEventListener('click',async()=>{
          if(selectedScopeKey!==scope.key||!enrollmentSearchId||select.value!=='TPV_NEW'||linkedDispatching)return;
          const originalSearch=enrollmentSearchId,originalRevision=revision;
          checkout.disabled=true;outcome.replaceChildren(node('p','Comprovant l’enllaç segur…'));
          try{
            const data=await callApi('COURSE_PAYMENT_INVITATION',{search_id:originalSearch,scope_key:scope.key});
            if(selectedScopeKey!==scope.key||enrollmentSearchId!==originalSearch||revision!==originalRevision||select.value!=='TPV_NEW')return;
            if(data.status!=='COURSE_PAYMENT_INVITATION'||data.otp_required!==true||typeof data.url!=='string'
              ||!/^https:\/\/pay-dev[.]prisma[.]cat\/pagament\/#ci2[.][1-9][0-9]*[.][a-f0-9]{64}$/.test(data.url))throw new Error('Enllaç segur no confirmat.');
            const link=node('a','Obrir la pàgina segura de pagament','manual-button manual-outline');
            link.href=data.url;link.target='_blank';link.rel='noopener noreferrer';
            const copy=node('button','Copiar l’enllaç per a l’alumne','manual-button manual-outline');copy.type='button';
            const manualCopy=node('div',null,'manual-subsection');manualCopy.hidden=true;
            const originalLink=node('input');originalLink.type='text';originalLink.readOnly=true;
            originalLink.value=data.url;originalLink.setAttribute('aria-label','Enllaç de pagament original complet');
            originalLink.setAttribute('autocomplete','off');originalLink.setAttribute('spellcheck','false');
            manualCopy.append(node('p','Copia l’enllaç complet seleccionat. No copiïs l’adreça que apareix després d’obrir-lo.','manual-note'),originalLink);
            copy.addEventListener('click',async()=>{
              try{await navigator.clipboard.writeText(data.url);copy.textContent='Enllaç copiat';manualCopy.hidden=true;}
              catch(_){manualCopy.hidden=false;originalLink.focus();originalLink.select();copy.textContent='Seleccionar l’enllaç original';}
            });
            outcome.replaceChildren(link,copy,manualCopy,node('p','El codi de verificació s’enviarà al correu autoritzat, no a Secretaria.','manual-note'));
          }catch(error){if(selectedScopeKey===scope.key&&enrollmentSearchId===originalSearch&&revision===originalRevision&&select.value==='TPV_NEW')outcome.replaceChildren(node('p',error.message,'manual-alert'));}
          finally{checkout.disabled=false;}
        });
        newTpv.append(checkout,outcome);
      }else{
        newTpv.append(node('p','Utilitza el circuit de pagament propi del pack o grup. No es pot obrir una comanda individual per a una compra compartida.'));
      }
    }
    controls.append(newTpv);
    const confirm=node('button','Comprovar cobrament','manual-button');confirm.type='submit';
    const result=node('div',null,'manual-subsection');result.setAttribute('aria-live','polite');
    const fromReport=node('button','Registrar TPV des del CSV de Redsys','manual-button manual-outline');fromReport.type='button';
    controls.append(confirm,fromReport);panel.append(controls,result);
    fromReport.addEventListener('click',()=>{
      if(linkedDispatching||issueDispatched||select.value!=='TPV')return;
      const gen=++revision;result.replaceChildren();
      const c={reference:reference.value.trim(),date:date.value,amount:amount.value};
      if(!validReportReceipt(c)||!matchesReportHandoff(c)){
        result.append(node('p','Indica el DS_ORDER, la data i l’import exactes del rebut del CSV de Redsys.','manual-alert'));return;
      }
      appendReportTpvRegistration(result,{search_id:externalSearchId,scope_key:scope.key},scope,c,
        ()=>gen===revision&&panel.isConnected&&selectedScopeKey===scope.key&&enrollmentSearchId===externalSearchId&&select.value==='TPV',
        {...(shared?{first:!scope.invoice_lookup_uuid&&!prior.length&&!scope.has_legacy_invoice_reference,invoices:prior}:{mode:'REPORT_LINKED'}),lock:locked=>{for(const f of controls.querySelectorAll('input,select,button'))f.disabled=locked;}});
    });
    let revision=0;
    function reset(){revision++;result.replaceChildren();confirm.disabled=false;externalTpv.hidden=true;markLinkedStage(panel,2);}
    function sync(){
      reset();const m=select.value;choices.sync();
      const needsReference=!['NONE','TPV_NEW'].includes(m);
      details.hidden=!needsReference;before.hidden=m!=='NONE';newTpv.hidden=m!=='TPV_NEW';tpvHelp.hidden=m!=='TPV';externalTpv.hidden=true;confirm.hidden=m==='TPV_NEW';fromReport.hidden=m!=='TPV'||root.dataset.environment!=='development';
      confirm.textContent=m==='NONE'?'Preparar factura pendent':'Comprovar cobrament';
      referenceKindBox.hidden=!hasBoth||!['TPV','EXISTING'].includes(m);referenceKind.value=m;
      newTpv.querySelector('.manual-receipt-result')?.replaceChildren();
      reference.required=needsReference;reference.disabled=!needsReference;reference.value='';
      reference.maxLength=m==='TPV'?12:120;
      referenceCaption.textContent=m==='TPV'?'Número de comanda Redsys (DS_ORDER)':m==='TRANSFER'?'Referència bancària':'Referència del cobrament';
      reference.placeholder=m==='TPV'?'DS_ORDER':m==='EXISTING'?'Referència, DS_ORDER o UUID':'Referència bancària';
      fields[0].hidden=m!=='TRANSFER';fields[1].hidden=fields[2].hidden=!['TRANSFER','TPV'].includes(m);
      payerBox.hidden=!(shared&&m==='TRANSFER');payer.value='';
      date.required=amount.required=['TRANSFER','TPV'].includes(m);date.disabled=amount.disabled=!date.required;date.value='';amount.value=m==='TRANSFER'&&projectedMoney(scope.pending)>0?scope.pending:'';
    }
    select.addEventListener('change',sync);controls.addEventListener('input',e=>{if(!externalTpv.contains(e.target))reset();});sync();
    if(recentExternalReceipt?.scopeKey===scope.key&&Array.from(select.options).some(option=>option.value==='TPV')){
      select.value='TPV';sync();reference.value=recentExternalReceipt.order;date.value=recentExternalReceipt.date;amount.value=recentExternalReceipt.amount;
    } else if(tpvHandoff&&Array.from(select.options).some(option=>option.value==='TPV')){
      select.value='TPV';sync();reference.value=tpvHandoff.order;
      if(/^\d{4}-\d{2}-\d{2}$/.test(tpvHandoff.date))date.value=tpvHandoff.date;amount.value=tpvHandoff.amount;
      const imported=node('p','CSV Redsys: '+tpvHandoff.date+' · '+tpvHandoff.amount+' €'+(tpvHandoff.report_available?' · Dades del rebut disponibles.':' · Cal revisar les dades del rebut.'),'manual-note');
      controls.insertBefore(imported,confirm);
    } else if (suggestedTpvOrder&&!scope.invoice_lookup_uuid) {
      const useOrder = node('button','Utilitzar DS_ORDER suggerit: '+suggestedTpvOrder,'manual-button manual-outline');
      useOrder.type='button';
      useOrder.addEventListener('click',()=>{
        if(selectedScopeKey!==scope.key||!enrollmentSearchId||linked.hidden||issueRecoveryPending||issueDispatched||linkedDispatching||busy)return;
        select.value='TPV';sync();reference.value=suggestedTpvOrder;reference.focus();
      });
      controls.insertBefore(useOrder,confirm);
    }

    controls.addEventListener('submit',async e=>{
      e.preventDefault();
      if(selectedScopeKey!==scope.key||!enrollmentSearchId||linked.hidden||issueRecoveryPending||issueDispatched||linkedDispatching)return;
      const conversation=++revision,gen=enrollmentGeneration,detailGen=enrollmentDetailGeneration;
      const current=()=>conversation===revision&&gen===enrollmentGeneration&&detailGen===enrollmentDetailGeneration
        &&selectedScopeKey===scope.key&&!linked.hidden&&panel.isConnected;
      const m=select.value;if(!['NONE','TRANSFER','EXISTING','TPV'].includes(m))return;const collection={mode:m};
      if(m!=='NONE')collection.reference=reference.value.trim();
      if(m==='TRANSFER'||m==='TPV'){
        if(exactHundredths(amount.value,9,true)===null){result.replaceChildren(node('p','Indica l’import real rebut (superior a 0 €).','manual-alert'));amount.focus();return;}
        Object.assign(collection,{date:date.value,amount:amount.value.trim().replace(',','.')});if(m==='TRANSFER')collection.bank=bank.value;
      }
      confirm.disabled=true;result.replaceChildren(node('p','Comprovant els rebuts i les factures al SIF…'));
      try{
        const request={search_id:enrollmentSearchId,scope_key:scope.key,collection};
        if(shared&&m==='TRANSFER'&&payer.value.trim())request.payer_document=payer.value.trim();
        const data=await callApi('PREVIEW_LINKED_SETTLEMENT',request);
        if(!current())return;
        const p=data.plan;
        if(data.status!=='LINKED_SETTLEMENT_SIMULATION'||p?.simulation!==true||p.can_issue_invoice!==false
          ||p.can_register_payment!==false||p.mode!==m)throw new Error('No s’ha pogut verificar la proposta.');
        const labels={
          REVIEW:'Cal revisar la conciliació abans de continuar.',
          PREINVOICE_CANDIDATE:'Proposta de factura pendent de cobrament',
          EXISTING_FISCAL_COVERAGE:'Ja hi ha facturació vinculada: revisa les factures existents.',
          REGISTER_COLLECTION_ON_ISSUED_INVOICES:'Assignar el cobrament a la factura existent',
          ISSUE_INVOICE_FOR_UNBILLED_RECEIPT:'Registrar el cobrament i facturar l’import que encara no està facturat',
          ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER:'Assignar una part a factures existents i facturar només la resta',
          ALREADY_INVOICED:'Aquest cobrament ja està facturat. No es pot duplicar.',
          EXISTING_UNALLOCATED_REVIEW:'Cobrament existent sense imputació fiscal: cal conciliar-lo.',
          EXISTING_PARTIAL_REVIEW:'Cobrament parcialment assignat: cal revisar-ne l’import no conciliat.',
          TPV_RECONCILIATION_REQUIRED:'Comprovarem el rebut original del TPV abans de registrar-lo.',
          RECEIPT_NOT_VERIFIED:'No s’ha pogut acreditar un cobrament per a aquesta compra.',
          EXCEEDS_PENDING:'L’import supera el pendent de pagar.'
        };
        const readyActions=['PREINVOICE_CANDIDATE','REGISTER_COLLECTION_ON_ISSUED_INVOICES','ISSUE_INVOICE_FOR_UNBILLED_RECEIPT','ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER','ALREADY_INVOICED','EXISTING_FISCAL_COVERAGE'];
        const commercialReview=p.commercial_review;
        const blocked=!!commercialReview;
        const ready=readyActions.includes(p.action)&&!blocked;
        const reviewMessages={
          COMPETING_OPERATIONS:'Hi ha operacions amb dades o cobraments incompatibles. Revisa-les abans de continuar.',
          PRIOR_INVOICE:'Ja consta una identitat fiscal anterior. Consulta la factura original; no n’emetis una altra.',
          PRIOR_PAYMENT:'Ja consta un pagament anterior. Recupera el cobrament original i comprova les assignacions.',
          PRIOR_TPV_INTENT:'La comanda TPV anterior conté evidència de cobrament o dades incompatibles. Si s’ha cobrat, recupera el pagament original. Si no, revisa les dades de la compra.'
        };
        const summary=settlementSummary(ready?'Comprovació completada':commercialReview?.reason==='PRIOR_TPV_INTENT'?'TPV anterior pendent de resoldre':'Cal revisar l’operació',blocked?(reviewMessages[commercialReview.reason]||labels.REVIEW):labels[p.action]||labels.REVIEW,ready);
        const totals=node('div',null,'manual-settlement-tiles');
        settlementTile(totals,p.receipt?'Cobrament existent':'Cobrament proposat',p.receipt?.total??p.collection_amount,'receipt');
        if(Array.isArray(p.invoice_allocations)&&p.invoice_allocations.length){
          for(const [i,a] of p.invoice_allocations.entries())settlementTile(totals,p.invoice_allocations.length===1?'A factura existent':'A factura existent '+(i+1),a.amount);
        }
        if(!blocked)settlementTile(totals,'Nova factura proposada',p.new_invoice_amount);
        if(data.coverage_state==='RECONCILED_OBSERVATION'&&ready&&m==='TRANSFER'&&!p.receipt&&projectedMoney(scope.pending)!==null&&projectedMoney(p.collection_amount)!==null){
          const remainder=Math.round(projectedMoney(scope.pending)*100)-Math.round(projectedMoney(p.collection_amount)*100);
          if(Number.isSafeInteger(remainder)&&remainder>=0)settlementTile(totals,'Pendent resultant (previsió)',(remainder/100).toFixed(2),remainder===0?'settled':'pending');
        }
        const facts=node('dl',null,'manual-settlement-facts');
        if(m==='TRANSFER'){
          appendDefinition(facts,'Forma de pagament','Transferència · '+collection.bank);
          appendDefinition(facts,'Data del cobrament',String(collection.date||'').split('-').reverse().join('/'));
          appendDefinition(facts,'Referència',collection.reference);
        }else if(p.receipt){
          appendDefinition(facts,'Cobrament original',[p.receipt.method,String(p.receipt.date||'').split('-').reverse().join('/')].filter(Boolean).join(' · '));
        }
        if(blocked&&typeof commercialReview.order==='string')appendDefinition(facts,'Comanda Redsys',commercialReview.order);
        if(blocked&&commercialReview.reason==='PRIOR_TPV_INTENT'){
          const statusLabels={PENDING:'Pendent de confirmació bancària',PROCESSING:'En procés',CONFIRMED:'Confirmat: cal recuperar-lo',PAID:'Cobrat: cal recuperar-lo',FAILED:'Incidència: cal contrastar-la',CANCELLED:'Cancel·lat: cal verificar la prova de retirada',EXPIRED:'Caducat: cal verificar que no es va cobrar',REVIEW:'Pendent de conciliació'};
          if(statusLabels[commercialReview.status])appendDefinition(facts,'Estat del TPV',statusLabels[commercialReview.status]);
        }
        summary.append(totals,facts,node('p','Encara no s’ha registrat cap cobrament nou ni emès cap factura.','manual-note'));
        result.replaceChildren(summary);
        if(blocked){
          if(commercialReview.reason==='PRIOR_TPV_INTENT'){
            const actions=node('div',null,'manual-prior-tpv-actions');
            const analyzer=node('a','Buscar la comanda a l’Analitzador TPV','manual-button manual-outline');
            const order=/^[0-9]{4}[A-Za-z0-9]{0,8}$/.test(commercialReview.order||'')?commercialReview.order:null;
            analyzer.href='/facturacio/analitzador-tpv/'+(order?'#order='+encodeURIComponent(order):'');
            analyzer.target='_blank';analyzer.rel='noopener noreferrer';actions.append(analyzer);
            const retry=node('button','Tornar a comprovar','manual-button');retry.type='button';
            retry.addEventListener('click',()=>{if(current()&&!linkedDispatching&&!confirm.disabled)controls.requestSubmit(confirm);});
            actions.append(retry);result.append(node('p','La consulta del CSV i l’absència d’un moviment no tanquen una comanda bancària. Un cop conciliada o retirada amb evidència bancària, torna a comprovar sense tornar a introduir les dades.','manual-note'),actions);
          }
          if(commercialReview.reason==='PRIOR_TPV_INTENT'&&/^[0-9]{4}[A-Za-z0-9]{0,8}$/.test(commercialReview.order||'')&&Array.from(select.options).some(o=>o.value==='TPV')){
            const checkOriginal=node('button','Consultar el TPV anterior →','manual-button manual-outline');checkOriginal.type='button';
            checkOriginal.addEventListener('click',()=>{if(!current()||linkedDispatching)return;select.value='TPV';sync();reference.value=commercialReview.order;reference.focus();});
            const actions=result.querySelector('.manual-prior-tpv-actions');
            if(actions)actions.insertBefore(checkOriginal,actions.lastElementChild);else result.append(checkOriginal);
          }
          return;
        }
        if(p.receipt){
          result.append(node('p','Cobrament '+p.receipt.method+' · '+p.receipt.date),
            node('p','Import: '+p.receipt.total+' € · Ja assignat: '+p.receipt.assigned+' €'),
            node('p','No conciliat: '+p.receipt.unreconciled+' € · Disponible autoritzat: 0,00 €','manual-note'));
          const attributionMessages={
            UNLINKED_ORIGINAL_LOTS:'El cobrament i les matrícules ja estan registrats, però falta el vincle fiscal original. No registris el cobrament de nou.',
            HISTORICAL_FISCAL_ONLY:'Imputació fiscal històrica acreditada; manca l’atribució econòmica original de les matrícules.',
            HISTORICAL_PARTIAL_EVIDENCE:'L’atribució històrica és incompleta. No tornis a registrar el cobrament.',
            LOT_ASSIGNMENT_REVIEW:'Els lots originals i les assignacions fiscals no coincideixen. Cal conciliar-los.'
          };
          if(p.receipt.unlinked_lots_amount&&p.receipt.unlinked_lots_amount!=='0.00')
            result.append(node('p','Import amb atribució econòmica sense vincle fiscal: '+p.receipt.unlinked_lots_amount+' €','manual-note'));
          if(attributionMessages[p.receipt.attribution_state])
            result.append(node('p',attributionMessages[p.receipt.attribution_state],'manual-note'));
          if(Array.isArray(data.historical?.assignments)&&data.historical.assignments.length){
            result.append(node('h5','Assignacions fiscals originals verificades'),
              node('p','Es conservaria el mateix cobrament i les factures existents. No es registraria cap moviment nou.','manual-note'));
            if(data.historical.tpv_handoff===true)result.append(node('p','Es conservarà el DS_ORDER original i es completarà el resultat fiscal de Redsys.','manual-note'));
            const mixed=Number.isInteger(data.historical.mixed_purchase_count)&&data.historical.mixed_purchase_count>1;
            if(mixed)result.append(node('p','Rebut compartit per '+data.historical.mixed_purchase_count+' compres. La confirmació conciliaria el rebut sencer, no només aquesta inscripció.','manual-note'));
            for(const invoice of data.historical.assignments){
              result.append(node('p',mixed?'Import del rebut en aquesta factura: '+invoice.amount+' € · pendent d’assignar: '+invoice.pending_amount+' €':'Import pendent d’assignar: '+invoice.amount+' €'));
              appendExistingInvoiceAction(result,invoice,false,current);
            }
            const previous=data.historical.pending_command;
            if(validLinkedCommand(previous)){
              const item=node('div');result.append(item);showHistoricalReceiptResult(item,{command_id:previous,status:'HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN'});
            }else if(data.historical.execution_available===true&&validLinkedCommand(data.historical.execution_command)){
              const id=data.historical.execution_command,b=node('button','Confirmar assignació del cobrament original','manual-button');
              b.type='button';result.append(b);
              b.addEventListener('click',async()=>{
                if(!current()||linkedDispatching||!b.isConnected)return;
                linkedDispatching=true;b.disabled=true;
                const item=node('div');result.replaceChildren(node('p','Enviant la conciliació original…'),item);
                for(const input of controls.querySelectorAll('input,select,button'))input.disabled=true;
                try{showHistoricalReceiptResult(item,await callApi('EXECUTE_HISTORICAL_RECEIPT_ASSIGNMENT',{command_id:id}));}
                catch(error){showHistoricalReceiptResult(item,{command_id:id,status:'HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN'});}
                finally{linkedDispatching=false;loadLinkedHistory();}
              });
            }else result.append(node('p','Mode transitori: assignació encara desactivada.','manual-note'));
          }
          const review=data.historical?.routing_review;
          if(review){
            const dl=node('dl');
            appendDefinition(dl,'Import a assignar a factures existents',review.existing_amount+' €');
            appendDefinition(dl,'Import sense cobertura fiscal',review.uncovered_amount+' €');
            result.append(dl);
            const reasons={FISCAL_SLICE_REQUIRED:'Cal distribuir un mateix lot original entre línies fiscals; aquesta operació encara requereix revisió.',
              ALLOCATION_EXTENSION_REQUIRED:'Cal ampliar una assignació original sense modificar-ne el registre. Encara requereix revisió.',
              PRIOR_FISCAL_PENDING:'La factura anterior continua amb import pendent. Revisa l’atribució abans d’emetre.'};
            if(reasons[review.reason])result.append(node('p',reasons[review.reason],'manual-alert'));
          }
          if(p.receipt.mixed_purchase_receipt===true&&p.receipt.attribution_state!=='RECONCILED_ORIGINAL_LOTS'&&!data.historical?.assignments?.length)
            result.append(node('p','El rebut correspon a diverses compres. Cal acreditar-les totes abans de conciliar-lo; no tornis a facturar-lo ni a cobrar-lo.','manual-note'));
          const historicalCollection=m==='EXISTING'?collection:
            (m==='TPV'&&data.historical_collection?.mode==='EXISTING'&&data.historical_collection.reference===collection.reference
              ?data.historical_collection:null);
          if(historicalCollection&&p.receipt.mixed_purchase_receipt!==true&&['UNLINKED_ORIGINAL_LOTS','LOT_ASSIGNMENT_REVIEW'].includes(p.receipt.attribution_state)&&!data.historical?.assignments?.length&&(!review||review.reason==='UNCOVERED_FISCAL_AMOUNT')){
            result.append(node('p','Prepara la factura del cobrament original. No es tornarà a cobrar.','manual-note'));
            appendUc023Fiscal(result,scope,historicalCollection,current,null,p.new_invoice_amount);
          }
          for(const invoice of p.receipt.invoices||[])
            appendExistingInvoiceAction(result,invoice,p.action==='ALREADY_INVOICED',current);
          if(p.receipt.invoice_visibility_complete===false)
            result.append(node('p','Hi ha assignacions que no s’han pogut consultar. Obre Consulta factura per revisar la família completa.','manual-note'));
        }
        if(m==='TPV'&&data.tpv?.status!=='TPV_WORKSPACE_STATUS'){
          result.append(node('p','No s’ha pogut comprovar la confirmació bancària del TPV. Això no vol dir que el cobrament no existeixi. Torna a provar la consulta abans de registrar-lo.','manual-alert'));
        }
        if(m==='TPV'&&data.tpv?.status==='TPV_WORKSPACE_STATUS'){
          const t=data.tpv;
          const states={NOT_VERIFIED:'No consta una confirmació bancària original. Si els diners es van cobrar, cal comprovar el rebut abans de registrar-lo.',
            REVIEW_REQUIRED:'La notificació requereix revisió.',SIGNED_WITHOUT_JOB:'Notificació signada sense tasca de processament.',
            QUEUED:'Cobrament a la cua Redsys.',PROCESSING:'Redsys està processant el cobrament.',
            RETRY:'La cua Redsys té un reintent programat.',PROCESSED:'Redsys ha processat el cobrament. Consulta les factures relacionades.',
            INCIDENT:'Incidència de Redsys: cal revisar-la al seu circuit original.',
            RECEIPT_WITH_FISCAL_RESULT:'El cobrament ja està íntegrament facturat. No es generarà cap factura ni es registrarà cap cobrament nou.',
            RECEIPT_WITHOUT_FISCAL_RESULT:'Cobrament confirmat sense factura. Recupera el pagament existent per completar la facturació; no el tornis a cobrar.',
            RECEIPT_PARTIALLY_INVOICED:'Cobrament confirmat i facturat parcialment. Recupera el pagament existent per revisar les assignacions i l’import descobert.' };
          result.append(node('p',states[t.state]||'Estat TPV no verificat.','manual-note'));
          if(t.state==='NOT_VERIFIED'&&!p.receipt&&root.dataset.environment==='development'){
            if(scope.kind==='CURS'&&p.action==='TPV_RECONCILIATION_REQUIRED')
              appendReportTpvRegistration(result,{search_id:externalSearchId,scope_key:scope.key},scope,collection,current);
            else if(shared)
              appendReportTpvRegistration(result,{search_id:externalSearchId,scope_key:scope.key},scope,collection,current,
                {first:!scope.invoice_lookup_uuid&&!prior.length&&!scope.has_legacy_invoice_reference,invoices:prior});
            externalTpv.hidden=false;
          }else if(['REVIEW_REQUIRED','RECEIPT_PARTIALLY_INVOICED','RECEIPT_WITHOUT_FISCAL_RESULT'].includes(t.state)&&root.dataset.environment==='development')externalTpv.hidden=false;

          if(t.acknowledgement_recovered===true)result.append(node('p','Confirmació de Redsys recuperada. Es mantenen el cobrament i les factures originals.','manual-note'));
          if(t.recovery_action==='ACK_EXISTING_FISCAL_RESULT')
            result.append(node('p','Falta només la confirmació de processament de Redsys. Es pot recuperar sense repetir l’operació.','manual-note'));
          if(t.acknowledgement_review_required===true)
            result.append(node('p','La confirmació de Redsys requereix revisió de les evidències originals. No tornis a cobrar ni a facturar.','manual-alert'));
          if((!data.historical_collection||(p.receipt?.mixed_purchase_receipt===true&&!data.historical?.assignments?.length))&&['RECEIPT_WITHOUT_FISCAL_RESULT','RECEIPT_PARTIALLY_INVOICED'].includes(t.state)){
            const existing=node('button','Recuperar el cobrament existent','manual-button manual-outline');existing.type='button';
            existing.addEventListener('click',()=>{
              if(!current()||linkedDispatching)return;
              if(!Array.from(select.options).some(o=>o.value==='EXISTING')){result.append(node('p','Torna a cercar la inscripció amb el cobrament confirmat abans de continuar.','manual-note'));return;}
              select.value='EXISTING';sync();reference.value=collection.reference;controls.requestSubmit();
            });result.append(existing);
          }
          if(t.amount)result.append(node('p','Import de la notificació: '+t.amount+' €'));
          if(t.execution_available===true&&typeof t.fingerprint==='string'&&/^[a-f0-9]{64}$/.test(t.fingerprint)){
            const ackOnly=t.recovery_action==='ACK_EXISTING_FISCAL_RESULT';
            const recover=node('button',ackOnly?'Recuperar confirmació de Redsys':t.recovery_action==='RETRY_ORIGINAL_INCIDENT'?'Reintentar la incidència original de Redsys':'Registrar el cobrament TPV verificat','manual-button');recover.type='button';
            recover.addEventListener('click',async()=>{
              if(!current()||linkedDispatching)return;
              linkedDispatching=true;recover.disabled=true;
              try{
                const recovered=await callApi('TPV_WORKSPACE_ENQUEUE',{search_id:enrollmentSearchId,scope_key:scope.key,collection,fingerprint:t.fingerprint});
                if(current()){
                  if(ackOnly){
                    if(recovered?.state==='PROCESSED'&&recovered?.acknowledgement_recovered===true)
                      result.append(node('p','Confirmació recuperada. No s’ha creat cap factura ni cap moviment nou.','manual-note'));
                    else result.append(node('p','Resultat incert. Consulta de nou el mateix DS_ORDER.','manual-alert'));
                  }else result.append(node('p','Comanda remesa a la cua original. Torna a comprovar aquest DS_ORDER.'));
                }
              }catch(error){if(current())result.append(node('p','Resultat incert. Consulta el mateix DS_ORDER, no registris un altre cobrament.','manual-alert'));}
              finally{linkedDispatching=false;}
            });result.append(recover);
          }
        }
        if(p.owner==='UC023'&&p.action==='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'&&scope.kind==='CURS'&&m==='TRANSFER'
          ||p.owner==='UC004'&&p.action==='PREINVOICE_CANDIDATE'&&scope.kind==='CURS'&&scope.paid==='0.00'&&m==='NONE')
          appendUc023Fiscal(result,scope,collection,current,null,p.new_invoice_amount);
        if(shared&&p.new_invoice_amount!==null&&
          (m==='NONE'&&p.action==='PREINVOICE_CANDIDATE'||m==='TRANSFER'&&['ISSUE_INVOICE_FOR_UNBILLED_RECEIPT','ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER'].includes(p.action)))
          appendUc023Fiscal(result,scope,collection,current,m==='TRANSFER'&&payer.value.trim()?payer.value.trim():null,p.new_invoice_amount);
        if(shared&&m==='TRANSFER'){
          payerBox.hidden=false;
          if(!payer.value.trim())result.append(node('p','Indica el document del pagador que figura al rebut per preparar el cobrament del pack/grup. No ha de coincidir necessàriament amb el destinatari fiscal.','manual-note'));
        }else{payerBox.hidden=true;payer.value='';}
        if(validLinkedCommand(data.pending_command)){
          const previous=node('div');result.append(previous);showLinkedResult(previous,{command_id:data.pending_command,status:'OUTCOME_UNCERTAIN'});
        }else if(validLinkedCommand(data.execution_command)){
          const command=data.execution_command;
          const execute=node('button','Confirmar la transferència i registrar cobrament','manual-button');execute.type='button';
          result.append(node('p','Aquesta confirmació declara que la transferència indicada s’ha rebut. S’assignarà a la factura existent sense emetre cap F1 nova.','manual-note'),execute);
          execute.addEventListener('click',async()=>{
            if(!current()||linkedDispatching||!execute.isConnected)return;
            linkedDispatching=true;execute.disabled=true;
            const target=node('div');result.replaceChildren(node('p','Enviant la comanda original…'),target);
            for(const input of controls.querySelectorAll('input,select,button'))input.disabled=true;
            try{
              const response=await callApi('EXECUTE_LINKED_COLLECTION',{command_id:command});
              showLinkedResult(target,response);
            }catch(error){showLinkedResult(target,{command_id:command,status:'OUTCOME_UNCERTAIN'});}
            finally{linkedDispatching=false;loadLinkedHistory();}
          });
        }
      }catch(error){if(current())result.replaceChildren(node('p',error.message,'manual-alert'));}
      finally{if(current())confirm.disabled=false;}
    });
    enrollmentDetail.append(panel);
  }
  function existingInvoiceCard(inv){
    const row=node('div',null,'manual-enrollment-member');
    if(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(inv.uuid_factura))return row;
    const link=node('a',inv.number+' · '+invoiceTypeLabel(inv.type));link.href=invoiceViewUrl(inv.uuid_factura);
    link.target='_blank';link.rel='noopener noreferrer';
    const states=node('div',null,'manual-invoice-state-row');
    states.append(invoiceStateBadge(inv.invoice_status),paymentStateBadge(inv.payment_status));
    row.classList.add('manual-related-invoice');
    row.append(link,states,
      node('p',inv.total==null?'Import per confirmar':euroText(inv.total)),
      node('p','Factura existent: no emetre una segona factura positiva.','manual-note'));
    return row;
  }
  function showSpecialistResult(target,data){
    target.replaceChildren();
    if(data.status==='SPECIALIST_COMMITTED'&&data.can_repeat===false&&validFiscalUuid(data.uuid_factura)){
      setWorkflowStage(6);
      appendFiscalResultSummary(target,data,data.operation==='ISSUE'?'Factura '+data.kind+' emesa':'Cobrament '+data.kind+' registrat');
      const link=node('a','Consultar factura original');link.href=invoiceViewUrl(data.uuid_factura);
      link.target='_blank';link.rel='noopener noreferrer';target.append(link);
      if(data.reconciliation_pending)target.append(node('p','Conciliació de l’expedient USOC pendent. No tornis a registrar el cobrament.','manual-alert'));
      if(data.student_balance){
        const b=data.student_balance;
        target.append(node('p','Quota de l’alumne USOC · Cobrat: '+b.paid+' € · Pendent: '+b.pending+' €','manual-note'));
      }
      if(data.kind==='REGAL'||data.student_balance){
        if(data.gift_balance){
          const b=data.gift_balance;
          target.append(node('p','Cobrat: '+b.paid+' € · Pendent: '+b.pending+' €','manual-note'),
            node('p',b.pending==='0.00'?'Dret del regal activat en completar el pagament.':'El regal encara no està disponible: la caducitat començarà quan es completi el pagament.','manual-note'));
        }
        target.append(node('p',data.web_projection_status==='PROJECTED'?'Resum WEB verificat.':'Resum WEB pendent de sincronitzar. La factura i el cobrament ja consten al SIF.','manual-note'));
        if(data.web_projection_status!=='PROJECTED'&&data.postcommit_recovery_available===true){
          const recover=node('button','Recuperar sincronització WEB','manual-button manual-outline');recover.type='button';
          recover.addEventListener('click',async()=>{if(recover.disabled)return;recover.disabled=true;
            try{const r=await callApi('SPECIALIST_WORKSPACE_RECOVER_PROJECTION',{command_id:data.command_id});if(target.isConnected)showSpecialistResult(target,r);}
            catch(e){if(target.isConnected)target.append(node('p','No s’ha pogut verificar la sincronització. No tornis a registrar el cobrament.','manual-alert'));}
            finally{recover.disabled=false;}
          });target.append(recover);
        }
      }
      if(data.operation==='ISSUE'){
        appendLinkedDocument(target,{...data,payment_registered:false});
        appendLinkedInvoiceMail(target,'SPECIALIST',data.command_id,data);
      }
    }else{
      target.append(node('p','Comanda especialista pendent de verificar; no la tornis a enviar.','manual-alert'));
      if(validFiscalUuid(data.command_id)){
        const recover=node('button','Recuperar comanda original','manual-button manual-outline');recover.type='button';
        recover.addEventListener('click',async()=>{recover.disabled=true;try{const r=await callApi('SPECIALIST_WORKSPACE_STATUS',{command_id:data.command_id});if(target.isConnected)showSpecialistResult(target,r);}
          catch(e){if(target.isConnected)target.append(node('p',e.message,'manual-alert'));}finally{recover.disabled=false;}});
        target.append(recover);
      }
    }
  }
  function specialistCard(item){
    const card=node('article',null,'manual-enrollment-card');
    if(!['REGAL','USOC'].includes(item.kind)||item.can_issue_invoice!==false||item.can_register_payment!==false)return card;
    card.append(node('h4',item.subject),purchaseMeta(item.kind,item.title),projectedTotals(item));
    const details=node('details');details.append(node('summary','Consultar operació i factures relacionades'));
    const labels={FISCAL_BALANCE:'Saldo de la factura fiscal confirmada',AWAITING_PAYMENT_EVIDENCE:'Compra pendent de verificar el cobrament',STUDENT_INSTALLMENT:'Quota de l’alumne USOC · cobrament parcial',PENDING_ENTITY_INVOICE:'Obligació USOC pendent de factura d’entitat',REVIEW:'Cal revisar les evidències del propietari especialista'};
    details.append(node('p',labels[item.state]||labels.REVIEW),node('p','El circuit especialista conserva l’autoritat sobre l’emissió i el cobrament. No utilitzar la factura de CURS per a aquesta operació.','manual-note'));
    for(const inv of item.invoices||[])details.append(existingInvoiceCard(inv));
    if(issueParked){card.append(details);return card;}
    const search=enrollmentSearchId,gen=enrollmentGeneration;
    const current=()=>card.isConnected&&gen===enrollmentGeneration&&search===enrollmentSearchId&&!linked.hidden;
    const context={search_id:search,kind:item.kind,id:item.id};
    function input(parent,label,type='text',value=''){
      const l=node('label',label),f=node('input');f.type=type;f.value=value;l.append(f);parent.append(l);return f;
    }
    const orderBox=node('div',null,'manual-subsection'),order=input(orderBox,'Número de comanda TPV','text',tpvHandoff?.order||'');
    const orderButton=node('button','Consultar comanda original','manual-button manual-outline'),orderResult=node('div');
    orderButton.type='button';orderBox.append(orderButton,orderResult);details.append(orderBox);
    if(root.dataset.environment==='development')orderBox.append(externalRecoveryControl(context,order,()=>current()&&!linkedDispatching&&!issueDispatched&&!issueRecoveryPending,item));
    orderButton.addEventListener('click',async()=>{
      if(!current())return;orderButton.disabled=true;orderResult.replaceChildren();
      try{
        const r=await callApi('SPECIALIST_WORKSPACE_ORDER',{...context,order:order.value.trim()});
        if(current())orderResult.append(node('p','Intent: '+r.intent_status+' · Cua: '+(r.queue_status||'Sense tasca localitzada')+' · Import esperat: '+r.expected_amount+' €'),
          node('p','Consulta de la comanda original; no acredita el cobrament ni reenviament automàtic.','manual-note'));
        if(current()&&r.execution_available===true&&typeof r.fingerprint==='string'){
          const button=node('button','Recuperar tasca TPV original','manual-button');button.type='button';orderResult.append(button);
          button.addEventListener('click',async()=>{if(!current()||button.disabled)return;button.disabled=true;
            try{const x=await callApi('SPECIALIST_WORKSPACE_ORDER_ENQUEUE',{...context,order:r.order,fingerprint:r.fingerprint});if(current())orderResult.replaceChildren(node('p','Cua original: '+(x.queue_status||'Pendent de verificar')));}
            catch(e){if(current())orderResult.append(node('p','Resultat incert. Torna a consultar la comanda original.','manual-alert'));}
          });
        }
      }catch(e){if(current())orderResult.append(node('p',e.message,'manual-alert'));}
      finally{orderButton.disabled=false;}
    });
    card.append(details);
    const operation=['AWAITING_PAYMENT_EVIDENCE','PENDING_ENTITY_INVOICE','STUDENT_INSTALLMENT'].includes(item.state)?'ISSUE':
      item.state==='FISCAL_BALANCE'&&Number(item.pending)>0?'COLLECT':null;
    if(operation&&root.dataset.environment==='development'){
      const report=node('div',null,'manual-subsection');
      const openReport=node('button','Registrar un TPV efectuat','manual-button');openReport.type='button';card.append(openReport,report);report.hidden=true;
      openReport.addEventListener('click',()=>{
        if(!current()||linkedDispatching)return;report.hidden=!report.hidden;
      });
      appendReportReceiptFields(report,()=>current()&&!issueDispatched,(target,receipt,valid,lock)=>{
        appendReportTpvRegistration(target,context,item,receipt,valid,
          {first:operation==='ISSUE',invoices:item.invoices||[],family:item.state==='STUDENT_INSTALLMENT'?'USOC_STUDENT':'USOC_ENTITY',lock});
      });
    }
    if(!operation)return card;
    const open=node('button',item.state==='STUDENT_INSTALLMENT'?'Registrar cobrament de la quota de l’alumne':operation==='ISSUE'?'Preparar factura especialista':'Preparar cobrament especialista','manual-button manual-outline');
    open.type='button';card.append(open);
    const section=node('section',null,'manual-subsection');section.hidden=true;card.append(section);
    open.addEventListener('click',()=>{section.hidden=!section.hidden;setWorkflowStage(section.hidden?1:operation==='ISSUE'?3:2);});
    const fields=node('div',null,'manual-enrollment-member'),previewBox=node('div');section.append(fields);
    const billing={};
    if(operation==='ISSUE'){
      fields.append(node('h5',item.state==='STUDENT_INSTALLMENT'?'Dades fiscals de l’alumne (no de l’entitat USOC)':item.kind==='USOC'?'Dades fiscals de l’entitat USOC (no de l’alumne)':'Destinatari fiscal confirmat del regal'));
      for(const [key,label] of Object.entries({name:'Nom o raó social',nif:'NIF',address:'Adreça',cp:'Codi postal',city:'Població',province:'Província',country:'País (codi ISO)',email:'Correu fiscal'}))
        billing[key]=input(fields,label,key==='email'?'email':'text',key==='country'?'ES':'');
      bindFiscalProvince(billing);
    }
    const transfer=operation==='COLLECT'||item.kind==='REGAL'||item.state==='STUDENT_INSTALLMENT';
    let amount,date,bank,reference;
    if(transfer){
      fields.append(node('h5','Transferència bancària'));
      amount=input(fields,'Import (€)','text',operation==='COLLECT'||item.state==='STUDENT_INSTALLMENT'?item.pending:item.net);
      date=input(fields,'Data del cobrament','date');reference=input(fields,'Referència bancària exacta');
      const l=node('label','Banc');bank=node('select');
      for(const value of ['BBVA','CAIXA']){const o=node('option',value);o.value=value;bank.append(o);}l.append(bank);fields.append(l);
    }
    const prepare=node('button','Previsualitzar','manual-button');prepare.type='button';section.append(prepare,previewBox);
    let revision=0;
    function invalidateSpecialist(){revision++;previewBox.replaceChildren();setWorkflowStage(operation==='ISSUE'?3:2);}
    fields.addEventListener('input',invalidateSpecialist);
    fields.addEventListener('change',invalidateSpecialist);
    prepare.addEventListener('click',async()=>{
      if(!current()||prepare.disabled)return;
      const version=++revision;prepare.disabled=true;previewBox.replaceChildren();
      const fiscal=operation==='ISSUE'?Object.fromEntries(Object.entries(billing).map(([k,f])=>[k,f.value.trim()])):[];
      const collection=transfer?{mode:'TRANSFER',reference:reference.value.trim(),bank:bank.value,date:date.value,amount:amount.value.trim().replace(',','.') }:{mode:'NONE'};
      try{
        const r=await callApi('SPECIALIST_WORKSPACE_PREVIEW',{...context,operation,billing:fiscal,collection});
        if(!current()||version!==revision)return;
        if(r.status!=='SPECIALIST_FISCAL_PREVIEW'||r.kind!==item.kind||r.id!==item.id||r.operation!==operation)throw new Error('Previsualització no verificada.');
        if(operation==='ISSUE')previewBox.append(fiscalPaper(r,'Factura especialista · '+item.kind,r.total));
        else previewBox.append(node('h5','Cobrament sobre factura existent'),node('p','Import a assignar: '+r.collection_amount+' €'),node('p','Destinatari: '+r.billing.name+' · '+r.billing.nif));
        if(item.state==='STUDENT_INSTALLMENT')
          previewBox.append(node('p','Factura de la fracció: '+r.collection_amount+' €. Romanent de la quota de l’alumne: '+(Number(item.pending)-Number(r.collection_amount)).toFixed(2)+' €. La quota de l’entitat és independent.','manual-note'));
        if(item.kind==='REGAL'&&operation==='ISSUE'&&Number(r.collection_amount)<Number(r.total))
          previewBox.append(node('p','Primer cobrament: '+r.collection_amount+' €. Es mantindrà el romanent a la factura original; el dret REGAL no s’activarà fins al pagament íntegre.','manual-note'));
        setWorkflowStage(4);
        let choice=null,mailStage=null;
        if(operation==='ISSUE'&&r.mail_previews?.GESTIO&&r.mail_previews.copy==='resguard.gestio@formacio.prisma.cat'){
          const l=node('label','Destinatari del correu fiscal'),select=node('select'),sample=node('div',null,'manual-email-preview');
          const blank=node('option','Selecciona el destinatari');blank.value='';select.append(blank);
          for(const d of ['CONTACT','GESTIO'])if(r.mail_previews[d]){const o=node('option',d==='CONTACT'?'Destinatari fiscal':'Gestió');o.value=d;select.append(o);}
          select.addEventListener('change',()=>{const draft=r.mail_previews[select.value];choice=draft?.html?select.value:null;sample.replaceChildren();if(choice)sample.append(mailPreviewHeader(draft,r.mail_previews.copy),canonicalMailBody(draft),mailAttachmentNote());});
          l.append(select);const mail=node('section',null,'manual-subsection manual-review-mail-panel');mail.append(node('h5','Previsualització del correu'),l,sample);
          mailStage=separateFiscalReview(previewBox,mail,()=>current()&&version===revision&&!linkedDispatching,n=>setWorkflowStage(n+1));
        }else if(operation==='ISSUE')previewBox.append(node('p','No s’ha pogut recuperar la plantilla del correu del SIF. Torna a previsualitzar la factura.','manual-alert'));
        if(r.execution_available!==true||!validFiscalUuid(r.command_id)){
          previewBox.append(node('p',item.kind==='REGAL'?(operation==='ISSUE'?'Mode transitori: emissió REGAL no autoritzada en aquest entorn.':'Mode transitori: cobrament parcial REGAL pendent de conciliació.'):'Mode transitori: terminal USOC desactivat.','manual-note'));return;
        }
        const check=node('input');check.type='checkbox';const label=node('label',transfer?'He comprovat el cobrament bancari original, la referència, la titularitat i l’import.':'Confirmo les dades fiscals i l’obligació de l’entitat.');
        label.prepend(check);const send=node('button',operation==='ISSUE'?'Confirmar emissió':'Confirmar cobrament','manual-button');send.type='button';
        (mailStage||previewBox).append(label,send);
        if(operation==='ISSUE'&&!mailStage)send.disabled=true;
        send.addEventListener('click',async()=>{
          if(!current()||version!==revision||send.disabled||linkedDispatching||mailStage?.hidden)return;
          if(!check.checked||(operation==='ISSUE'&&!choice)){alertMessage('Confirma les evidències i el destinatari abans de continuar.');return;}
          send.disabled=true;prepare.disabled=true;linkedDispatching=true;
          try{const result=await callApi('EXECUTE_SPECIALIST_WORKSPACE',{command_id:r.command_id,delivery:choice});if(current())showSpecialistResult(previewBox,result);}
          catch(e){if(current())showSpecialistResult(previewBox,{status:'SPECIALIST_OUTCOME_UNCERTAIN',command_id:r.command_id});}
          finally{linkedDispatching=false;prepare.disabled=false;}
        });
      }catch(e){if(current()&&version===revision)previewBox.replaceChildren(node('p',e.message,'manual-alert'));}
      finally{prepare.disabled=false;}
    });
    return card;
  }
  function showScopeDetail(scope,chosen,target=enrollmentDetail){
    target.replaceChildren();target.hidden=false;target.classList.remove('manual-invoice-editing');
    if(chosen){
      setWorkflowStage(2);
      document.getElementById('manual-invoice-type-panel').hidden=true;
      linked.classList.add('manual-linked-active');
    }
    const header=node('div',null,'manual-selected-purchase');
    const identity=node('div',null,'manual-purchase-identity');
    identity.append(node('h4',chosen?'Inscripció seleccionada':'Compra'));
    if(scope.members.length===1){identity.append(node('h5',scope.members[0].title),node('p',scope.subject,'manual-member-student'));}
    else identity.append(node('h5',scope.subject));
    identity.append(purchaseMeta(scope.kind,'IDPAG '+scope.idpag));
    header.append(identity);
    const headerActions=node('div',null,'manual-purchase-actions');
    function studentLink(item){
      if(typeof item.dni!=='string'||!/^[a-z0-9. /-]{1,32}$/i.test(item.dni))return null;
      const link=node('a','Fitxa de l’alumne',scope.members.length===1?'manual-button manual-student-primary':'manual-button manual-outline');
      link.href='/alumnes/mostrar-alumne/#/'+encodeURIComponent(item.dni);link.target='_blank';link.rel='noopener noreferrer';return link;
    }
    if(chosen){
      const backSearch=node('button','← Tornar a la cerca','manual-button manual-outline');backSearch.type='button';
      backSearch.addEventListener('click',()=>{if(linkedDispatching||issueDispatched||issueRecoveryPending)return;clearEnrollmentSearch();enrollmentTerm.focus();});
      headerActions.append(backSearch);
    }
    if(scope.members.length===1){const link=studentLink(scope.members[0]);if(link)headerActions.append(link);}
    if(scope.members.length!==1&&headerActions.childNodes.length)header.append(headerActions);
    const purchase=node('section',null,'manual-purchase-overview'+(scope.members.length===1?' manual-purchase-single':''));
    const purchaseInfo=node('div',null,'manual-purchase-overview-info');
    purchaseInfo.append(header);
    const amounts=projectedTotals(scope);amounts.classList.add('manual-purchase-side-totals');
    purchase.append(purchaseInfo,amounts);target.append(purchase);
    if(scope.has_legacy_invoice_reference){
      target.append(node('p','Hi ha una referència de factura al WEB. Cal consultar la cobertura fiscal i evitar una segona factura positiva.','manual-alert'));
    }
    const members=node('section',null,'manual-purchase-detail');
    if(scope.members.length>1)members.append(node('h4','Inscripcions incloses ('+scope.members.length+')'));
    const displayDate=raw=>typeof raw==='string'&&/^\d{4}-\d{2}-\d{2}$/.test(raw)?raw.split('-').reverse().join('/'):raw||'—';
    scope.members.forEach(item=>{
      const card=node('article',null,'manual-purchase-member');
      const head=node('div',null,'manual-member-header');
      const name=node('div');
      if(scope.members.length>1){name.append(node('h5',item.title),node('p',item.student,'manual-member-student'));}
      if(scope.members.length>1){head.append(name);const link=studentLink(item);if(link)head.append(link);}
      const meta=node('dl',null,'manual-member-meta');
      appendDefinition(meta,'Edició',item.edition||'—');
      appendDefinition(meta,'Dates',displayDate(item.start)+' – '+displayDate(item.end));
      if(head.childNodes.length)card.append(head);card.append(meta);
      if(scope.members.length>1){
        const finance=node('dl',null,'manual-member-finance');
        for(const [caption,key] of [['Preu net','net'],['Cobrat','paid'],['Pendent','pending']])appendDefinition(finance,caption,euroText(item[key]));
        card.append(finance);
      }
      if(typeof item.original_price==='string'&&typeof item.discount==='string'){
        const original=node('dl',null,'manual-member-finance');
        appendDefinition(original,'Preu original',euroText(item.original_price));
        appendDefinition(original,'Descompte',euroText(item.discount));
        card.append(original);
        for(const part of item.discount_components||[])card.append(node('p',part.label+' · '+euroText(part.amount),'manual-note'));
      }
      members.append(card);
    });
    purchaseInfo.append(members);
    if(scope.members.length===1&&headerActions.childNodes.length)purchaseInfo.append(headerActions);
    if(chosen)appendLinkedCollection(scope);
    const fiscal=scope.related_invoices;
    const invoiceBox=node('section',null,'manual-subsection');
    invoiceBox.append(node('h4','Factures relacionades'));
    if(!fiscal||fiscal.state==='UNAVAILABLE'||fiscal.coverage_confirmed!==false||!Array.isArray(fiscal.items)){
      invoiceBox.append(node('p','No s’ha pogut consultar la informació fiscal. Cal revisar-la abans de generar cap factura.','manual-alert'));
    }else{
      for(const inv of fiscal.items){
        if(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(inv.uuid_factura))continue;
        const item=node('div',null,'manual-enrollment-member');
        const link=node('a',inv.num_visible+' · '+invoiceTypeLabel(inv.type));
        link.href=invoiceViewUrl(inv.uuid_factura);
        link.target='_blank';link.rel='noopener noreferrer';
        item.classList.add('manual-related-invoice');
        const states=node('div',null,'manual-invoice-state-row');
        states.append(invoiceStateBadge(inv.invoice_status),paymentStateBadge(inv.payment_status));
        item.append(link,states);
        if(inv.rectificative)item.append(node('p','Factura rectificativa.'));
        else if(inv.before_payment)item.append(node('p','Factura emesa abans de cobrar. Si hi ha import pendent, cal assignar-hi el cobrament, no emetre una nova factura.','manual-note'));
        else item.append(node('p','Si aquest cobrament ja està facturat, corregeix la factura pel circuit de rectificació o canvi de receptor.','manual-note'));
        invoiceBox.append(item);
      }
      if(!fiscal.items.length)invoiceBox.append(node('p','No s’han trobat factures visibles per les relacions consultades.'));
      if(fiscal.state==='PARTIAL')invoiceBox.append(node('p','Resultat parcial. Cal consultar la cobertura fiscal completa abans de continuar.','manual-note'));
    }
    target.append(invoiceBox);
    const price=scope.original_pricing;
    if(price?.state==='VERIFIED_ORIGINAL_PRICE'&&Array.isArray(price.lines)){
      const concepts=node('section',null,'manual-subsection');
      concepts.append(node('h4','Conceptes de la compra original'));
      const table=node('div',null,'manual-enrollment-original-lines');
      table.setAttribute('role','list');
      price.lines.forEach((line,i)=>{
        const row=node('div',null,'manual-original-line');row.setAttribute('role','listitem');
        row.append(node('div','Línia '+(i+1)+' · '+line.concept),node('strong',line.amount+' €'));
        table.append(row);
      });
      const total=node('div',null,'manual-original-line manual-original-total');
      total.append(node('strong','Total net de la compra'),node('strong',price.net+' €'));
      concepts.append(table,total,node('p','Composició comercial original, no import d’emissió. Si existeix un cobrament o factura anterior, cal determinar la cobertura abans de facturar una nova fracció.','manual-note'));
      target.append(concepts);
    }

  }
  function purchaseKindBadge(kind){
    // Mateixa família visual que les etiquetes de matrícula de Consulta alumne.
    const types={
      CURS:['Curs','lightBlue','material-icons','person'],PACK:['Pack','lightPurple','material-icons','widgets'],
      GRUP:['Grup','lightOrange','material-icons','group'],REGAL:['Regal','lightGreen','material-icons','card_giftcard'],
      USOC:['USOC','lightRose','material-icons','account_balance']
    };
    const [label,color,iconClass,glyph]=types[kind]||['Compra','manual-kind-neutral','material-icons','receipt'];
    const badge=node('span',null,'manual-kind-badge '+color);
    const pictogram=node('i',glyph,iconClass);pictogram.setAttribute('aria-hidden','true');
    badge.append(pictogram,node('span',label));return badge;
  }
  function purchaseMeta(kind,description){
    const meta=node('p',null,'manual-purchase-meta');meta.append(purchaseKindBadge(kind),node('span',description));return meta;
  }
  function confirmedScope(data,key){
    if(data.status!=='ENROLLMENT_SCOPE_READ_ONLY'||data.scope?.key!==key
        ||data.scope.can_issue_invoice!==false||data.scope.can_register_payment!==false
        ||!Array.isArray(data.scope.members)||!data.scope.members.length)throw new Error('Àmbit no confirmat.');
    return data.scope;
  }
  async function inspectEnrollment(key){
    if(linked.hidden||issueRecoveryPending||(issueDispatched&&!issueParked)||!enrollmentSearchId)return;
    const generation=enrollmentGeneration,infoGeneration=++enrollmentInfoGeneration,searchId=enrollmentSearchId;
    enrollmentInfoBody.replaceChildren(node('p','Consultant el detall de la compra…'));
    if(!enrollmentInfoDialog.open)enrollmentInfoDialog.showModal();
    const current=()=>enrollmentInfoDialog.open&&generation===enrollmentGeneration&&infoGeneration===enrollmentInfoGeneration&&searchId===enrollmentSearchId&&!linked.hidden;
    try{
      const data=await callApi('SELECT_ENROLLMENT_SCOPE',{search_id:searchId,scope_key:key});
      if(current())showScopeDetail(confirmedScope(data,key),false,enrollmentInfoBody);
    }catch(error){if(current())enrollmentInfoBody.replaceChildren(node('p',error.message,'manual-alert'));}
  }
  async function selectEnrollment(key,chosen,suggested=false){
    if(linked.hidden||issueRecoveryPending||issueDispatched||!enrollmentSearchId)return;
    const generation=enrollmentGeneration,detailGeneration=++enrollmentDetailGeneration,searchId=enrollmentSearchId;
    selectedScopeKey=null;refreshScopeHighlight();enrollmentDetail.hidden=true;
    enrollmentStatus.textContent='Comprovant la compra completa…';
    try{
      const data=await callApi('SELECT_ENROLLMENT_SCOPE',{search_id:searchId,scope_key:key});
      if(generation!==enrollmentGeneration||detailGeneration!==enrollmentDetailGeneration||linked.hidden)return;
      const scope=confirmedScope(data,key);
      selectedScopeKey=chosen?key:null;refreshScopeHighlight();showScopeDetail(scope,chosen);
      enrollmentStatus.textContent=suggested?'Candidat seleccionat per titular i curs. Comprova l’edició i la comanda original.':chosen?'':'Detall de la compra consultat.';
      if(chosen){
        // Search and detail are alternate steps, not a document to scroll down.
        const heading=enrollmentDetail.querySelector('h4');
        if(heading){heading.tabIndex=-1;heading.focus({preventScroll:true});}
        if(root.getBoundingClientRect().top<0)root.scrollIntoView?.({block:'start',behavior:'instant'});
      }
    }catch(error){
      if(generation===enrollmentGeneration&&detailGeneration===enrollmentDetailGeneration&&!linked.hidden){
        enrollmentStatus.textContent=error.message;enrollmentDetail.hidden=true;
      }
    }
  }
  async function searchEnrollments(filter=enrollmentFilter.value,handoffToken=null){
    if(linked.hidden||issueRecoveryPending||(issueDispatched&&!issueParked)||linkedDispatching||(issueParked&&handoffToken))return;
    const criterion=enrollmentCriterion.value,term=enrollmentTerm.value.trim();
    if(handoffToken||['INVOICE','REGALA'].includes(criterion))filter='ALL';
    if(!['ALL','PENDING','EXISTING'].includes(filter))return;
    enrollmentFilter.value=filter;
    const historicalSearch=filter==='EXISTING',pendingSearch=filter==='PENDING';
    clearEnrollmentSearch();
    if(!term&&!handoffToken){enrollmentStatus.textContent='Introdueix el criteri de cerca.';return;}
    const generation=enrollmentGeneration;
    enrollmentSearchButton.disabled=true;
    enrollmentStatus.textContent=handoffToken?'Cercant la inscripció del cobrament TPV…':historicalSearch?'Cercant cobraments existents…':pendingSearch?'Cercant pagaments pendents…':'Cercant inscripcions…';
    try{
      const data=handoffToken?await callApi('SEARCH_TPV_HANDOFF',{handoff:handoffToken}):await callApi('SEARCH_ENROLLMENTS',{criterion,term,filter});
      if(generation!==enrollmentGeneration||linked.hidden)return;
      if(data.status!=='ENROLLMENT_CANDIDATES_READ_ONLY'||!Array.isArray(data.scopes)
          ||typeof data.search_id!=='string')throw new Error('No es pot confirmar el resultat.');
      if(handoffToken){
        const h=data.tpv_handoff;
        if(!h||typeof h.holder!=='string'||typeof h.concept!=='string'||typeof h.order!=='string'
          ||! /^[A-Za-z0-9]{1,32}$/.test(h.order)||! /^\d+\.\d{2}$/.test(h.amount)||! /^\d{4}-\d{2}-\d{2}$/.test(h.date)||h.method!=='TPV')
          throw new Error('No s’ha pogut recuperar el context TPV.');
        tpvHandoff=h;suggestedTpvOrder=h.order;
        enrollmentCriterion.value='DNI';enrollmentTerm.value=h.holder;
        enrollmentFilterField.hidden=false;enrollmentFilter.disabled=false;enrollmentFilter.value='ALL';
        document.getElementById('manual-enrollment-term-label').textContent='DNI / NIE';
        enrollmentTerm.placeholder='Document identificatiu';enrollmentTerm.inputMode='text';
        tpvHandoffHint?.remove();tpvHandoffHint=node('div',null,'manual-tpv-handoff');
        tpvHandoffHint.append(node('strong','Cobrament del fitxer Redsys · TPV'),
          node('p',h.order+' · '+h.date+(h.time?' '+h.time:'')+' · '+h.amount+' €'+(h.terminal?' · Terminal '+h.terminal:'')),
          node('p',h.holder+' · '+h.concept),
          node('p','Dades del CSV, pendents de verificar al SIF. No acrediten un cobrament ni autoritzen a facturar.','manual-note'));
        const clear=node('button','Desvincular el rebut del CSV','manual-button manual-outline');clear.type='button';
        clear.addEventListener('click',()=>{
          if(busy||linkedDispatching||issueDispatched||issueRecoveryPending)return;
          tpvHandoff=null;suggestedTpvOrder=null;recentExternalReceipt=null;tpvHandoffHint?.remove();tpvHandoffHint=null;
          clearEnrollmentSearch();enrollmentStatus.textContent='Rebut desvinculat. Torna a cercar la compra.';
        });
        tpvHandoffHint.append(clear);linked.prepend(tpvHandoffHint);
      }
      enrollmentSearchId=data.search_id;
      const heading=document.getElementById('manual-enrollment-results-heading');
      heading.textContent=handoffToken?'Inscripcions candidates del cobrament TPV':criterion==='INVOICE'?'Factura localitzada i operacions vinculades':criterion==='REGALA'?'Operació REGALA':historicalSearch?'Operacions amb cobraments existents':pendingSearch?'Operacions amb pagaments pendents':'Inscripcions trobades';
      heading.hidden=false;
      enrollmentStatus.textContent=data.scopes.length+(handoffToken?' compres candidates. Selecciona la que correspon al cobrament.':historicalSearch?' compres amb cobraments registrats.':pendingSearch?' compres amb pagaments pendents.':' compres trobades.')
        +(data.requires_review?' '+data.requires_review+' àmbits requereixen conciliació abans de mostrar-ne el detall.':'');
      if(data.specialists?.length)enrollmentStatus.textContent+=' '+data.specialists.length+' operacions de propietari especialista.';
      if(data.specialist_unavailable)enrollmentStatus.textContent+=' No s’ha pogut verificar la cerca REGAL/USOC.';
      for(const inv of data.invoices||[])enrollmentList.append(existingInvoiceCard(inv));
      for(const item of data.specialists||[])enrollmentList.append(specialistCard(item));
      if(data.historical_search_limited===true)enrollmentStatus.textContent+=' Cerca històrica parcial: acota el criteri per consultar la resta.';
      for(const scope of data.scopes){
        if(scope.can_issue_invoice!==false||scope.can_register_payment!==false||!Array.isArray(scope.courses))continue;
        const card=node('article',null,'manual-enrollment-card');card.dataset.scopeKey=scope.key;
        const head=node('div',null,'manual-enrollment-head'),text=node('div');
        text.append(node('strong',scope.subject),purchaseMeta(scope.kind,scope.courses.join(' / ')+' · IDPAG '+scope.idpag));
        const actions=node('div',null,'manual-enrollment-actions');
        const choose=node('button','Seleccionar','manual-button manual-outline manual-select-scope');
        choose.type='button';choose.hidden=issueParked;choose.disabled=issueParked;choose.setAttribute('aria-pressed','false');
        choose.addEventListener('click',()=>selectEnrollment(scope.key,true));
        const info=node('button','ⓘ','manual-enrollment-info');info.type='button';
        info.title='Consultar informació de les inscripcions';info.setAttribute('aria-label',info.title);
        info.setAttribute('aria-haspopup','dialog');
        info.addEventListener('click',()=>inspectEnrollment(scope.key));
        actions.append(choose,info);head.append(text,actions);
        card.append(head,projectedTotals(scope));enrollmentList.append(card);
      }
      if(handoffToken&&typeof data.suggested_scope_key==='string'&&data.scopes.some(scope=>scope.key===data.suggested_scope_key))await selectEnrollment(data.suggested_scope_key,true,true);
    }catch(error){
      if(generation===enrollmentGeneration&&!linked.hidden)enrollmentStatus.textContent=error.message;
    }finally{
      if(generation===enrollmentGeneration)enrollmentSearchButton.disabled=false;
    }
  }
  document.getElementById('manual-enrollment-search-form').addEventListener('submit',e=>{
    e.preventDefault();searchEnrollments(enrollmentFilter.value);
  });
  function showManualRectificationResult(target,data,original,active){
    if(!active())return;
    target.replaceChildren();
    function action(label,fn){
      const b=node('button',label,'manual-button');b.type='button';
      b.addEventListener('click',async()=>{if(!active()||b.disabled)return;b.disabled=true;
        try{await fn();}catch(error){if(active())target.append(node('p',error.message,'manual-alert'));}
        finally{b.disabled=false;}});target.append(b);return b;
    }
    if(data.status==='RECTIFICATION_COMMITTED'){
      markLinkedStage(target,5);
      appendFiscalResultSummary(target,data,'Factura rectificativa emesa','No s’ha registrat cap cobrament ni devolució.');
      if(/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(data.uuid_factura)){
        const link=node('a','Veure factura rectificativa');link.href=invoiceViewUrl(data.uuid_factura);
        link.target='_blank';link.rel='noopener noreferrer';target.append(link);appendLinkedDocument(target,{...data,payment_registered:false});appendLinkedInvoiceMail(target,'RECTIFICATION',data.command_id,data);
      }
      if(validLinkedCommand(data.command_id)&&validFiscalUuid(data.uuid_factura)&&data.can_repeat===false){
        const apply=(box,fresh)=>{
          if(!active()||!box.isConnected)return;
          if(fresh.status!=='RECTIFICATION_COMMITTED'||fresh.command_id!==data.command_id
              ||fresh.uuid_factura!==data.uuid_factura||fresh.can_repeat!==false)
            throw new Error('El resultat no correspon a la rectificativa original.');
          showManualRectificationResult(box,fresh,original,active);
        };
        const refresh=action('Actualitzar ara',async()=>{
          const fresh=await callApi('RECTIFICATION_WORKSPACE_STATUS',{command_id:data.command_id});
          if(target.contains(refresh))apply(target,fresh);
        });
        refresh.className='manual-button manual-outline manual-linked-refresh-button';
        target.classList.add('manual-linked-result');
        scheduleLinkedResultRefresh(target,data,'RECTIFICATION_WORKSPACE_STATUS',apply);
      }
      return;
    }
    if(data.status==='RECTIFICATION_OUTCOME_UNCERTAIN'){
      markLinkedStage(target,5);
      target.append(node('p','Resultat pendent de verificar. No tornis a emetre la rectificativa.','manual-alert'));
      action('Recuperar resultat',async()=>showManualRectificationResult(target,
        await callApi('RECTIFICATION_WORKSPACE_RECOVER',{}),original,active));return;
    }
    if(data.status==='RECTIFICATION_FISCAL_PREVIEW'||data.status==='RECTIFICATION_RECIPIENT_PREVIEW'){
      const preview=data;
      markLinkedStage(target,3);
      target.append(fiscalPaper(preview,'Factura rectificativa',preview.totals?.total),
        node('p','La rectificació fiscal no implica una devolució ni un nou cobrament.','manual-note'));
      if(preview.fiscal_effect?.amount!==null&&preview.fiscal_effect?.amount!==undefined)
        target.append(node('p','Diferència fiscal: '+preview.fiscal_effect.amount+' €'));
      if(preview.member_effect){
        const changes=node('div',null,'manual-subsection');changes.append(node('h5','Imports modificats per matrícula'));
        for(const [id,value] of Object.entries(preview.member_effect.after||{}))if(value!==preview.member_effect.before?.[id])
          changes.append(node('p','Matrícula '+id+': '+preview.member_effect.before[id]+' € → '+value+' €'));
        target.append(changes);
      }
      if(preview.specialist_line_effect){
        const changes=node('div',null,'manual-subsection');changes.append(node('h5','Imports modificats per línia fiscal'));
        for(const [index,value] of Object.entries(preview.specialist_line_effect.after||{}))
          if(value!==preview.specialist_line_effect.before?.[index])
            changes.append(node('p','Línia '+(Number(index)+1)+': '+preview.specialist_line_effect.before[index]+' € → '+value+' €'));
        target.append(changes);
      }
      if(preview.recovered_proposal)target.append(node('p','S’ha recuperat la proposta fiscal anterior. Revisa les dades abans de confirmar.','manual-note'));
      let delivery=null,emit=null,mailStage=null;
      if(preview.mail_previews?.GESTIO&&preview.mail_previews.copy==='resguard.gestio@formacio.prisma.cat'){
        const section=node('section',null,'manual-subsection manual-review-mail-panel'),choice=node('select'),sample=node('div',null,'manual-email-preview');
        section.append(node('h5','Previsualització del correu de la factura rectificativa'));
        const empty=node('option','Selecciona el destinatari');empty.value='';empty.disabled=true;choice.append(empty);
        for(const [key,label] of [['GESTIO','Gestió'],['CONTACT','Destinatari o responsable']]){
          const draft=preview.mail_previews[key];if(!draft)continue;
          const option=node('option',label+' · '+draft.to);option.value=key;choice.append(option);
        }
        function showMail(){
          delivery=choice.value||null;const draft=preview.mail_previews[delivery];
          if(!section.hidden)markLinkedStage(target,mailStage||draft?4:3);
          if(emit)emit.disabled=!draft?.html;
          if(!draft?.html){delivery=null;sample.replaceChildren(node('p','Selecciona a qui enviem la rectificativa.','manual-note'));return;}
          sample.replaceChildren(mailPreviewHeader(draft,preview.mail_previews.copy),canonicalMailBody(draft),mailAttachmentNote());
        }
        choice.addEventListener('change',showMail);const label=node('label','Enviar factura a');label.append(choice);
        section.append(label,sample);choice.value='';
        if(preview.execution_command&&!preview.proposal_uuid)mailStage=separateFiscalReview(target,section,active,n=>markLinkedStage(target,n));
        else target.append(section);
        showMail();
      }else if(preview.execution_command)target.append(node('p','No s’ha pogut recuperar la plantilla del correu del SIF. Torna a preparar la proposta abans d’emetre.','manual-alert'));
      if(preview.proposal_uuid)
        action((preview.member_effect||preview.specialist_line_effect)?'Confirmar la classificació i els imports':'Confirmar les dades fiscals correctes',async()=>showManualRectificationResult(target,
          await callApi('RECTIFICATION_WORKSPACE_APPROVE',{uuid_factura:original,proposal_uuid:preview.proposal_uuid}),original,active));
      else if(preview.execution_command){
        emit=action('Emetre rectificativa',async()=>{
          if(!delivery||mailStage?.hidden)return;
          try{showManualRectificationResult(target,await callApi('RECTIFICATION_WORKSPACE_CONFIRM',{command_id:preview.execution_command,delivery}),original,active);}
          catch(error){showManualRectificationResult(target,{status:'RECTIFICATION_OUTCOME_UNCERTAIN'},original,active);}
        });
        emit.disabled=!delivery;
        if(mailStage)mailStage.append(emit);
      }
      else target.append(node('p','Previsualització en mode transitori. No s’ha emès cap factura.','manual-note'));
      return;
    }
    if(data.status==='RECTIFICATION_NEEDS_CLASSIFICATION'){
      if(data.proposal_state)target.append(node('p','La proposta anterior ha caducat o les dades han canviat. Prepara una proposta nova.','manual-note'));
      target.append(node('p','No hi ha una rectificació fiscal aprovada per a aquesta factura. Si es tracta d’un error de destinatari, prepara les dades correctes. Per a imports o altres motius, consulta la classificació fiscal de la factura original.','manual-note'));
    }else if(data.status==='NONE')target.append(node('p','No hi ha cap rectificativa enviada pendent de recuperar.'));
  }
  function appendManualRectification(card,inv,generation){
    const target=node('div',null,'manual-subsection');card.append(target);
    const active=()=>generation===originalGeneration&&!originalEntry.hidden&&card.isConnected;
    const open=node('button',inv.rectified?'Consultar rectificació':'Preparar rectificativa','manual-button');
    open.type='button';target.append(open);
    const content=node('div',null,'manual-grid');target.append(content);
    open.addEventListener('click',async()=>{
      if(!active())return;open.disabled=true;markLinkedStage(target,2);content.replaceChildren(node('p','Comprovant la factura original…'));
      try{
        const data=await callApi('RECTIFICATION_WORKSPACE_OPEN',{uuid_factura:inv.uuid_factura});
        showManualRectificationResult(content,data,inv.uuid_factura,active);
      }catch(error){if(active())content.replaceChildren(node('p',error.message,'manual-alert'));}
      finally{open.disabled=false;}
    });
    if(inv.rectificative)return;
    {
      const grouped=node('button',inv.rectified?'Consultar imports vigents / nova rectificativa':inv.before_payment?'Rectificar imports per matrícula':'Rectificar imports','manual-button manual-outline');grouped.type='button';target.append(grouped);
      grouped.addEventListener('click',async()=>{
        if(!active())return;grouped.disabled=true;content.replaceChildren(node('p','Comprovant els imports fiscals…'));
        try{
          const data=await callApi('RECTIFICATION_WORKSPACE_GROUP_MEMBERS',{uuid_factura:inv.uuid_factura});
          if(!active())return;content.replaceChildren();
          if(!data.members?.length||!data.modes?.length){content.append(node('p','No hi ha una rectificació d’imports disponible per a aquesta factura.','manual-note'));return;}
          const form=node('form',null,'manual-grid'),items=[],fiscalLines=data.scope_kind==='FISCAL_LINES',invoiceTotal=data.scope_kind==='INVOICE_TOTAL';
          if(invoiceTotal&&(data.members.length!==1||data.modes.length!==1||data.modes[0]!=='DIFERENCIES'))throw new Error('Àmbit fiscal de la factura no verificable.');
          form.append(node('h5',invoiceTotal?'Import fiscal final de la factura':fiscalLines?'Selecciona les línies i indica l’import fiscal final':'Selecciona les matrícules i indica l’import fiscal final'));
          if(fiscalLines||invoiceTotal)form.append(node('p','Aquesta correcció és fiscal. No modifica cobraments, devolucions ni drets sobre els diners.','manual-note'));
          for(const member of data.members){
            if(member.current_amount==='0.00')continue;
            const row=node('div',null,'manual-subsection');
            const check=node('input');check.type='checkbox';
            const label=node('label',invoiceTotal?('Factura '+inv.number+' · Vigent: '+member.current_amount+' €'):fiscalLines?('Línia '+member.line_index+' · '+member.concept+(member.detail?' · '+member.detail:'')+' · Vigent: '+member.current_amount+' €'):('Matrícula '+member.id_insc+' · IDPAG '+member.idpag+' · Vigent: '+member.current_amount+' € · Cobrat: '+member.paid+' €'));
            label.prepend(check);const amount=node('input');amount.type='text';amount.inputMode='decimal';amount.value=member.current_amount;amount.disabled=true;
            const amountLabel=node('label','Import final (€)');amountLabel.append(amount);row.append(label,amountLabel);form.append(row);
            check.addEventListener('change',()=>{amount.disabled=!check.checked;if(check.checked){amount.value='0.00';amount.focus();}else amount.value=member.current_amount;});
            items.push({member,check,amount});
          }
          function selectField(label,values){const l=node('label',label),sel=node('select');sel.required=true;const blank=node('option','Selecciona');blank.value='';sel.append(blank);
            for(const [value,name] of values){const o=node('option',name);o.value=value;sel.append(o);}l.append(sel);form.append(l);return sel;}
          const mode=selectField('Modalitat',data.modes.map(v=>[v,v==='DIFERENCIES'?'Per diferències':'Per substitució']));
          const type=selectField('Classificació fiscal',[['R1','R1'],['R3','R3'],['R4','R4']]);
          const facts=node('textarea');facts.required=true;facts.minLength=12;facts.maxLength=4000;const why=node('label','Motiu documentat');why.append(facts);form.append(why);
          const submit=node('button','Previsualitzar rectificativa','manual-button');submit.type='submit';form.append(submit);const result=node('div');content.append(form,result);
          form.addEventListener('submit',async e=>{e.preventDefault();if(!active()||!form.isConnected)return;submit.disabled=true;
            try{
              const members=items.filter(x=>x.check.checked).map(x=>{const amount=x.amount.value.trim().replace(',','.');
                if(!/^(0|[1-9][0-9]{0,9})(\\.[0-9]{1,2})?$/.test(amount))throw new Error('Indica un import final vàlid.');
                const parts=amount.split('.');return {...(invoiceTotal?{invoice_total:true}:fiscalLines?{line_index:x.member.line_index}:{id_insc:x.member.id_insc}),final_amount:parts[0]+'.'+(parts[1]||'').padEnd(2,'0')};});
              if(!members.length)throw new Error(invoiceTotal?'Selecciona la factura i indica l’import final.':fiscalLines?'Selecciona com a mínim una línia.':'Selecciona com a mínim una matrícula.');
              const response=await callApi('RECTIFICATION_WORKSPACE_GROUPED',{uuid_factura:inv.uuid_factura,members,mode:mode.value,type:type.value,facts:facts.value.trim()});
              if(form.isConnected)showManualRectificationResult(result,response,inv.uuid_factura,active);
            }catch(error){if(form.isConnected)result.replaceChildren(node('p',error.message,'manual-alert'));}finally{submit.disabled=false;}
          });
        }catch(error){if(active())content.replaceChildren(node('p',error.message,'manual-alert'));}finally{grouped.disabled=false;}
      });
    }
    if(inv.rectified)return;
    const change=node('button','Corregir dades fiscals del destinatari','manual-button manual-outline');change.type='button';target.append(change);
    change.addEventListener('click',()=>{
      if(!active())return;content.replaceChildren();
      const f=node('form',null,'manual-grid');
      const fields={};
      for(const [key,label,max] of [['name','Nom fiscal o raó social',120],['nif','NIF/DNI',9],['address','Adreça',180],
        ['cp','Codi postal',10],['city','Població',120],['province','Província',120],['country','País (codi)',2],['email','Correu',180]]){
        const input=node('input');input.type=key==='email'?'email':'text';input.maxLength=max;input.required=key!=='email';
        if(key==='country')input.value='ES';const box=node('label',label);box.append(input);f.append(box);fields[key]=input;
      }
      bindFiscalProvince(fields);
      const facts=node('textarea');facts.required=true;facts.minLength=12;facts.maxLength=4000;
      const why=node('label','Motiu de la correcció de dades');why.append(facts);f.append(why);
      const b=node('button','Previsualitzar rectificativa','manual-button');b.type='submit';f.append(b);content.append(f);
      const output=node('div');content.append(output);
      f.addEventListener('submit',async e=>{e.preventDefault();if(!active()||!f.isConnected)return;
        b.disabled=true;output.replaceChildren(node('p','Comprovant les dades fiscals…'));
        const billing=Object.fromEntries(Object.entries(fields).map(([k,v])=>[k,v.value.trim()]));
        try{const data=await callApi('RECTIFICATION_WORKSPACE_RECIPIENT',{uuid_factura:inv.uuid_factura,billing,facts:facts.value.trim()});
          if(f.isConnected)showManualRectificationResult(output,data,inv.uuid_factura,active);}
        catch(error){if(active()&&f.isConnected)output.replaceChildren(node('p',error.message,'manual-alert'));}
        finally{b.disabled=false;}
      });
    });
  }
  const rectRecovery=node('div',null,'manual-subsection');
  const rectRecoverButton=node('button','Recuperar rectificativa enviada','manual-button manual-outline');rectRecoverButton.type='button';
  const rectRecoverResult=node('div');rectRecovery.append(rectRecoverButton,rectRecoverResult);originalEntry.append(rectRecovery);
  rectRecovery.hidden=true;
  const rectRecoveryReady=callApi('RECTIFICATION_WORKSPACE_RECOVER',{}).then(data=>{
    rectRecovery.hidden=data.status==='NONE';if(!rectRecovery.hidden)showManualRectificationResult(rectRecoverResult,data,null,()=>!originalEntry.hidden);
    return rectRecovery.hidden;
  }).catch(()=>{rectRecovery.hidden=false;rectRecoverButton.textContent='Comprovar operació rectificativa pendent';return false;});
  rectRecoverButton.addEventListener('click',async()=>{
    rectRecoverButton.disabled=true;
    try{showManualRectificationResult(rectRecoverResult,await callApi('RECTIFICATION_WORKSPACE_RECOVER',{}),null,()=>!originalEntry.hidden);}
    catch(error){rectRecoverResult.replaceChildren(node('p',error.message,'manual-alert'));}
    finally{rectRecoverButton.disabled=false;}
  });
  originalCriterion.addEventListener('change',()=>{
    const fieldLabel=document.getElementById('manual-original-search-label');
    fieldLabel.firstChild.textContent=originalCriterion.selectedOptions[0].textContent+' ';
    originalTerm.value='';clearOriginalSearch();originalTerm.focus();
  });
  originalTerm.addEventListener('input',clearOriginalSearch);
  document.getElementById('manual-original-invoice-search').addEventListener('submit',async e=>{
    e.preventDefault();
    if(originalEntry.hidden||issueDispatched||issueRecoveryPending||!['factNum','dni','factRel'].includes(originalCriterion.value))return;
    const term=originalTerm.value.trim();clearOriginalSearch();
    if(!term||term.length>80){originalStatus.textContent='Indica el criteri de cerca.';return;}
    const generation=originalGeneration;
    originalSearchButton.disabled=true;originalStatus.textContent='Cercant factures…';
    try{
      const data=await callApi('SEARCH_RECTIFICATION_ORIGINALS',{criterion:originalCriterion.value,term});
      if(generation!==originalGeneration||originalEntry.hidden)return;
      if(data.status!=='RECTIFICATION_ORIGINALS_READ_ONLY'||data.execution_owner!=='UC005'||!Array.isArray(data.items))
        throw new Error('No s’ha pogut comprovar la cerca.');
      originalStatus.textContent=data.items.length+' factures visibles.'+(data.has_more?' Acota la cerca per veure la resta.':'');
      for(const inv of data.items){
        if(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(inv.uuid_factura)||inv.can_rectify!==false)continue;
        const card=node('article',null,'manual-enrollment-card');
        const head=node('div',null,'manual-enrollment-head');
        const info=node('div');
        info.append(node('strong',inv.number+(inv.type?' · '+inv.type:'')),
          node('p',[inv.date,inv.total===null?null:inv.total+' €',inv.invoice_status,inv.payment_status].filter(Boolean).join(' · ')));
        const link=node('a','Obrir factura','manual-button manual-outline');
        link.href=invoiceViewUrl(inv.uuid_factura);
        link.target='_blank';link.rel='noopener noreferrer';
        head.append(info,link);card.append(head);
        if(inv.rectified)card.append(node('p','Factura ja rectificada. Consulta la família fiscal abans de continuar.','manual-note'));
        else if(inv.rectificative)card.append(node('p','Factura rectificativa. Consulta la relació amb l’original.','manual-note'));
        else if(inv.before_payment)card.append(node('p','Emesa abans de cobrament.','manual-note'));
        if((inv.invoice_status==='ISSUED'||inv.rectified)&&!inv.rectificative)appendManualRectification(card,inv,generation);
        originalResults.append(card);
      }
    }catch(error){if(generation===originalGeneration&&!originalEntry.hidden)originalStatus.textContent=error.message;}
    finally{if(generation===originalGeneration)originalSearchButton.disabled=false;}
  });
  recoverCurrent.addEventListener('click',()=>issueParked?resumeIndependentIssue():restoreCurrentManualInvoice());
  async function restoreCurrentManualInvoice() {
    if(restoringCommand)return;
    restoringCommand=true;
    for(const tab of root.querySelectorAll('[data-invoice-type]'))tab.disabled=true;
    issueRecoveryPending=true;invoiceType.disabled=true;origin.disabled=true;
    recoverCurrent.disabled=true;
    try {
      const current=await callApi('CURRENT_ISSUE',{});
      if(current.status==='NONE') {
        issueRecoveryPending=false;recoverCurrent.hidden=true;
        invoiceType.disabled=issueDispatched;syncOrigin();
        return true;
      }
      if(current.status!=='CURRENT_ISSUE')throw new Error('Estat de recuperació desconegut.');
      if(typeof current.command_id!=='string'
          || !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(current.command_id))throw new Error('Comanda de recuperació invàlida.');
      issueRecoveryPending=false;recoverCurrent.hidden=true;
      issueCommand=current.command_id;
      issueDispatched=true;
      reconcileButton.hidden=false;
      legacyOfferOptional=current.offer_optional_mail===true;
      invoiceType.value='POSITIVE';origin.value='INDEPENDENT';syncOrigin();
      showStep(6);showUnknownIssue(null);
      const r=await callApi('ISSUE_STATUS',{command_id:issueCommand});
      resolveIssueStatus(r);
    } catch(error) {
      if(!issueDispatched){issueRecoveryPending=true;recoverCurrent.hidden=false;document.getElementById('manual-recovery-notice').hidden=false;}
      alertMessage('No s’ha pogut comprovar l’operació anterior: '+error.message);
    } finally { restoringCommand=false;recoverCurrent.disabled=false; }
  }
  document.getElementById('manual-search-btn').addEventListener('click', searchEntity);
  document.getElementById('manual-search-term').addEventListener('keydown',e=>{
    if(e.key==='Enter') {e.preventDefault();searchEntity();}
  });
  document.getElementById('manual-new-entity').addEventListener('click',newEntity);
  document.getElementById('manual-save-entity').addEventListener('click',saveEntity);
  document.getElementById('manual-responsible').addEventListener('change',e=>selectResponsible(Number(e.target.value)));
  document.getElementById('manual-add-contact').addEventListener('click',startAdditionalContact);
  document.getElementById('manual-save-contact').addEventListener('click',saveEntity);
  document.getElementById('manual-cancel-contact').addEventListener('click',cancelAdditionalContact);
  syncContactControls();
  document.getElementById('manual-check-entity').addEventListener('click',recoverEntityFromAudit);
  for (const name of ['name','nif','address','cp','city','province','country',
      'id_type','id_country','contact_name','contact_surname','contact_email']) {
    field(name).addEventListener('input',()=>{
      if (entityPendingRequest) {
        document.getElementById('manual-save-entity-status').textContent=
          'Comanda anterior pendent de conciliació. Les modificacions noves no s’enviaran fins que es recuperi la fitxa.';
      } else {
        entityCommand=null;
      }
    });
  }
  for(const name of ['cp','country','id_type'])field(name).addEventListener('input',()=>syncFiscalDefaults());
  syncFiscalDefaults();
  document.getElementById('manual-add-line').addEventListener('click',()=>addLine());
  document.getElementById('manual-add-discount').addEventListener('click',()=>addLine('DISCOUNT'));
  const receiptMode=field('receipt_mode');
  independentChoices=receiptChoices(receiptMode,()=>{
    syncReceiptFields(true);preview=null;sifPreview=null;issueCommand=null;
  },true);
  const receiptLabel=document.getElementById('manual-receipt-mode-label');
  receiptLabel.hidden=true;receiptLabel.after(independentChoices.box);
  receiptMode.addEventListener('change',()=>syncReceiptFields(true));
  field('receipt_reference').addEventListener('input',clearReceiptLookup);
  document.getElementById('manual-find-receipt').addEventListener('click',lookupReceipt);

  field('service_completed').addEventListener('change',syncServiceDate);
  form.addEventListener('submit',e=>e.preventDefault());
  function invalidateIndependentDraft(e){
    if(step>=5||issueDispatched||e.target.id==='manual-confirm-draft')return;
    preview=null;sifPreview=null;issueCommand=null;updateEditorTotals();
  }
  form.addEventListener('input',invalidateIndependentDraft);
  form.addEventListener('change',invalidateIndependentDraft);
  addLine();
  syncReceiptFields(false);
  syncServiceDate();
  showStep(1);
  syncOrigin();
  if(startupStatus)startupStatus.hidden=true;
  restoreCurrentManualInvoice().then(async emptyWorkspace=>{
    if(suggestedOriginal) {
      const noRectificationPending=await rectRecoveryReady;
      const hint=document.createElement('p');hint.className='manual-note';
      if(emptyWorkspace!==true||issueRecoveryPending||issueDispatched||busy||linkedDispatching) {
        hint.textContent='Recupera primer l’operació anterior. Després torna a obrir l’enllaç de la baixa per cercar '+suggestedOriginal+'.';
      } else if(!noRectificationPending) {
        invoiceType.value='RECTIFICATION';syncOrigin();
        hint.textContent='Recupera primer la rectificativa pendent. Després torna a obrir l’enllaç de la baixa per cercar '+suggestedOriginal+'.';
      } else {
        invoiceType.value='RECTIFICATION';syncOrigin();
        originalCriterion.value='factNum';originalCriterion.dispatchEvent(new Event('change'));
        originalTerm.value=suggestedOriginal;
        history.replaceState(history.state,'',location.pathname+location.search);
        hint.textContent='Factura original de la baixa: '+suggestedOriginal+'. Prem Cerca i selecciona el document abans de preparar la rectificativa.';
      }
      root.querySelector('.manual-invoice-heading').append(hint);
      return;
    }
    if(!tpvHandoffToken)return;
    if(issueRecoveryPending||issueDispatched){alertMessage('Recupera primer l’operació anterior. Després torna a obrir l’enllaç del TPV.');return;}
    invoiceType.value='POSITIVE';switchOrigin('LINKED');searchEnrollments('ALL',tpvHandoffToken);
  });
  recoverEntityFromAudit();
  if(root.dataset.environment==='development')loadLinkedHistory();
  else document.getElementById('manual-linked-recovery-panel').hidden=false;
  }catch(error){
    // If initialization fails, do not leave a blank page or a partially
    // wired economic action. This does not alter any server-side gate.
    for(const control of root.querySelectorAll('button,input,select,textarea'))control.disabled=true;
    const message=startupStatus||document.getElementById('manual-status');
    if(message){
      message.hidden=false;message.setAttribute('role','alert');
      message.textContent='No s’ha pogut inicialitzar l’assistent de factura manual. Recarrega la pàgina. Si el problema persisteix, comunica la incidència a informàtica.';
    }
    console.error('Manual invoice startup failed',error);
  }
})();


