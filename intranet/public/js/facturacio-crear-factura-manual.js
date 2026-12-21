'use strict';
(function () {
  const root = document.getElementById('manual-invoice-workspace');
  if (!root) return;
  const form = document.getElementById('manual-invoice-form');
  const apiUrl = root.dataset.api;
  const csrf = root.dataset.csrf;
  const status = document.getElementById('manual-status');
  const next = document.getElementById('manual-next');
  const back = document.getElementById('manual-back');
  const resultBox = document.getElementById('manual-search-results');
  const lineBox = document.getElementById('manual-invoice-lines');
  let step = 1;
  let selectedEntity = null;
  let selectedRevision = null;
  let entityCommand = null;
  // Retain the ORIGINAL save payload when an ACK or the confirming reread is lost.
  let entityPendingRequest = null;
  // After a reload only the opaque server-side command survives: no browser
  // tax data or mutable form fields can be used for an automatic replay.
  // No new entity/issue action may start before the initial audit check.
  let entityRecoveryPending = true;
  let recoveringEntity = false;
  let preview = null;
  let busy = false;
  let receiptLookupGeneration = 0;
  let issueCommand = null;
  let sifPreview = null;
  let issueDispatched = false;
  let issueRecoveryPending = true;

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
  function showStep(newStep) {
    if (newStep < 1 || newStep > 5) return;
    if (newStep !== step) clearReceiptLookup();
    step = newStep;
    for (const panel of root.querySelectorAll('[data-step]')) {
      panel.hidden = Number(panel.dataset.step) !== newStep;
    }
    for (const label of root.querySelectorAll('[data-step-label]')) {
      if (Number(label.dataset.stepLabel) === newStep) label.setAttribute('aria-current', 'step');
      else label.removeAttribute('aria-current');
    }
    back.hidden = newStep === 1 || issueDispatched;
    next.hidden = newStep === 5 || issueDispatched;
    next.textContent = newStep === 2 ? 'Previsualitzar' : 'Continuar';
    alertMessage('');
  }
  // Visual-only state: changing the receipt mode must never carry over
  // hidden bank data into a different fiscal request.
  function syncReceiptFields(clear=false) {
    const mode=value('receipt_mode');
    const bankMode=mode==='BANK_DECLARED';
    const existing=mode==='SIF_EXISTING';
    document.getElementById('manual-receipt-details').hidden=mode==='NONE';
    document.getElementById('manual-bank-field').hidden=!bankMode;
    document.getElementById('manual-date-field').hidden=!bankMode;
    document.getElementById('manual-amount-field').hidden=!bankMode;
    document.getElementById('manual-reference-field').hidden=mode==='NONE';
    document.getElementById('manual-reference-label').textContent=
      existing?'Referència bancària, DS_ORDER o UUID':'Referència de la transferència';
    const info=document.getElementById('manual-receipt-help');
    if(info) info.textContent=mode==='NONE'
      ? 'No s’introdueix cap cobrament. La factura quedarà pendent fins que es registri un pagament real.'
      : existing
        ? 'Aquest cobrament ja consta al SIF: cal conciliar-lo, sense registrar-lo de nou.'
        : 'Cal comprovar la transferència al banc abans d’emetre la factura.';
    field('receipt_reference').maxLength=120;
    document.getElementById('manual-receipt-lookup').hidden=!existing;
    clearReceiptLookup();
    field('receipt_reference').placeholder=existing?'Referència bancària, DS_ORDER, UUID…':'Referència bancària';
    if(clear || mode==='NONE') {
      field('receipt_reference').value='';
      field('receipt_date').value='';
      field('receipt_amount').value='0.00';
    }
  }
  function clearReceiptLookup() {
    receiptLookupGeneration++;
    document.getElementById('manual-receipt-result').replaceChildren();
  }
  async function lookupReceipt() {
    clearReceiptLookup();
    const generation=receiptLookupGeneration;
    const entity=selectedEntity;
    const term=value('receipt_reference');
    const box=document.getElementById('manual-receipt-result');
    if (!Number.isInteger(entity) || entity<1 || !term) {
      box.textContent='Selecciona una entitat guardada i introdueix una referència.';
      return;
    }
    const current=()=>generation===receiptLookupGeneration && step===2
      && value('receipt_mode')==='SIF_EXISTING' && selectedEntity===entity
      && value('receipt_reference')===term;
    box.textContent='Cercant…';
    try {
      const res=await callApi('LOOKUP_RECEIPT',{command_id:newCommandId(),entity_id:entity,term});
      if (!current()) return;
      const r=res.receipt;
      box.replaceChildren();
      if (!r || r.eligible!==false || r.available!=='0.00'
          || !['FULLY_ALLOCATED','REVIEW_REQUIRED'].includes(r.position)) {
        box.textContent='No s’ha localitzat cap cobrament consultable per a aquesta entitat. Cal revisar la conciliació.';
        return;
      }
      box.appendChild(node('strong',r.position==='FULLY_ALLOCATED'
        ? 'Cobrament ja assignat íntegrament' : 'Cobrament pendent de conciliació'));
      box.appendChild(node('p','Import: '+r.total+' € · Assignat: '+r.assigned+' € · Disponible: 0,00 €'));
      if (r.position==='REVIEW_REQUIRED') box.appendChild(node('p',
        'Import no conciliat: '+r.unreconciled+' €. No es pot assignar sense acreditar-ne la procedència.'));
      for (const invoice of r.invoices||[]) {
        if (typeof invoice.uuid_factura!=='string'
            || !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(invoice.uuid_factura)) continue;
        const link=node('a','Consultar factura '+invoice.number);
        link.href='/alumnes/factura/?uuid_factura='+encodeURIComponent(invoice.uuid_factura);
        box.appendChild(link);
      }
      box.appendChild(node('p','No es pot emetre una segona factura positiva amb aquest cobrament.'));
    } catch (error) {
      if (current()) box.textContent='No s’ha pogut consultar el cobrament. Torna-ho a provar.';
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
      if (!value('operation_reference')) {
        alertMessage('Cal indicar el motiu o la referència de l’operació abans de previsualitzar.');
        field('operation_reference').focus();
        return false;
      }
      const mode = value('receipt_mode');
      if (mode==='SIF_EXISTING') {
        alertMessage('Consulta el pagament existent. L’assignació requereix conciliació i acreditació del SIF; no es pot generar cap duplicat.');
        return false;
      }
      if ((mode === 'BANK_DECLARED' || mode === 'SIF_EXISTING')
          && !value('receipt_reference')) {
        alertMessage('Cal indicar la referència del moviment o del cobrament SIF.');
        field('receipt_reference').focus();
        return false;
      }
      if (mode === 'NONE' && value('operation_kind') === 'INDEPENDENT'
          && !field('service_completed').checked) {
        alertMessage('Per generar una factura pendent cal confirmar que el servei ja s’ha realitzat.');
        field('service_completed').focus();
        return false;
      }
      if (mode === 'NONE' && value('operation_kind') === 'INDEPENDENT'
          && !value('operation_date')) {
        alertMessage('Indica la data en què s’ha prestat el servei.');
        field('operation_date').focus();
        return false;
      }
      if (mode === 'BANK_DECLARED'
          && (!value('receipt_date') || !value('receipt_amount'))) {
        alertMessage('Cal indicar la data i l’import de la transferència.');
        return false;
      }
    }
    return true;
  }
  async function callApi(action, payload) {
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
      throw new Error(data.message || 'No s’ha pogut completar l’operació (' + response.status + ').');
    }
    return data;
  }
  function setForm(name, supplied) {
    const el = field(name);
    if (el) el.value = supplied === null || supplied === undefined ? '' : String(supplied);
  }
  function newEntity() {
    if (entityPendingRequest || entityRecoveryPending) {
      alertMessage('Hi ha una alta o edició d’entitat pendent de conciliació. Recupera la mateixa comanda abans de començar una fitxa nova.');
      return;
    }
    selectedEntity = null;
    selectedRevision = null;
    entityCommand = null;
    for (const key of ['name','nif','address','cp','city','province','contact_name',
                       'contact_surname','contact_email','id_country']) setForm(key, '');
    setForm('country','ES');
    setForm('id_type','NIF');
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
    // Always show the canonical NIF and contact as read from Intranet,
    // not the unnormalized values that were submitted before the COMMIT.
    setForm('contact_name',p.contact?.name || '');
    setForm('contact_surname',p.contact?.surname || '');
    setForm('contact_email',p.contact?.email || '');
    document.getElementById('manual-entity-state').textContent =
      'Entitat #' + selectedEntity + ' seleccionada. Revisa i confirma la província, el país i el NIF.';
    resultBox.replaceChildren();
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
        const button = node('button',e.name + (e.nif ? ' · ' + e.nif : ''),'manual-entity-item');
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
    if (entityRecoveryPending && !entityPendingRequest) {
      alertMessage('Després de la recàrrega només queda l’identificador opac al servidor: consulta l’auditoria, no generis una altra alta.');
      return;
    }
    if (!entityPendingRequest) {
      for (const required of ['name','nif','address','cp','city','province','country']) {
        const input=field(required);
        if(!input.checkValidity()){input.reportValidity();return;}
      }
      for (const required of ['contact_name','contact_surname','contact_email']) {
        if(!value(required)){alertMessage('Per desar l’entitat, completa el contacte responsable.');return;}
      }
      const data=collectDraft();
      const action=selectedEntity===null?'CREATE_ENTITY':'UPDATE_ENTITY';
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
        expected_revision:selectedRevision,billing:data.billing,contact:data.contact
      };
    }
    busy=true;
    const button=document.getElementById('manual-save-entity');
    button.disabled=true;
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
      applySavedEntity(refreshed.proposal);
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
      busy=false;button.disabled=false;
    }
  }

  function renumberLines() {
    Array.from(lineBox.children).forEach((el,i)=>{el.querySelector('.manual-line-title').textContent='Línia '+(i+1)+' · '+(el.dataset.kind==='DISCOUNT'?'Descompte manual':'Concepte');});
  }
  function addLine(kind='CONCEPT') {
    if (lineBox.children.length >= 30) return alertMessage('Com a màxim, 30 línies per factura.');
    const discount=kind==='DISCOUNT';
    if(discount && value('operation_kind')!=='INDEPENDENT') return alertMessage('Els descomptes de la inscripció es corregeixen abans de generar la factura.');
    const wrap = node('div',null,'manual-line');
    wrap.dataset.kind=kind;
    wrap.appendChild(node('strong','','manual-line-title'));
    const defs = [
      [discount?'Concepte del descompte':'Concepte','concept','text',discount?'Descompte aplicat':'Concepte',''],
      ['Detall','detail','text','Informació opcional',''],
      ['Quantitat','quantity','text','1.00','1.00'],
      [discount?'Import del descompte (€)':'Preu unitari (€)','unit_price','text','0.00',''],
    ];
    for (const [title,name,type,placeholder,initial] of defs) {
      const label = node(name==='detail'?'div':'label', title);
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
        const toggle=node('button','Afegir detall','manual-button manual-outline');
        toggle.type='button';toggle.setAttribute('aria-expanded','false');
        toggle.addEventListener('click',()=>{
          input.hidden=!input.hidden;
          toggle.setAttribute('aria-expanded',String(!input.hidden));
          toggle.textContent=input.hidden?'Afegir detall':'Treure detall';
          if(input.hidden) input.value=''; else input.focus();
        });
        label.appendChild(toggle);
      }
      // INTRANET: staff may use browser autocomplete (WEB-only ban does not apply).
      if (name!=='detail') input.required=true;
      label.appendChild(input);
      wrap.appendChild(label);
    }
    const taxLabel=node('label','IVA');
    const taxSelect=document.createElement('select');
    taxSelect.dataset.lineField='tax';
    for (const [v,text] of [
      ['EXEMPT_E1','Exempt E1 · art. 20.Uno.9'],
      ['IVA_21','IVA 21%'],
      ['IVA_10','IVA 10%'],
      ['IVA_4','IVA 4%']
    ]) {
      const option=new Option(text,v);
      taxSelect.add(option);
    }
    if(discount)taxSelect.disabled=true;
    taxLabel.appendChild(taxSelect);
    wrap.appendChild(taxLabel);
    const del=node('button','Eliminar','manual-button manual-outline manual-remove-line');
    del.type='button';
    del.addEventListener('click',()=>{if(lineBox.children.length > 1){ wrap.remove();renumberLines(); }});
    wrap.appendChild(del);
    lineBox.appendChild(wrap);renumberLines();
  }

  function collectDraft() {
    const billing = {};
    for (const name of ['name','nif','address','cp','city','province','country','id_type','id_country']) {
      billing[name] = value(name);
    }
    const contact={
      name:value('contact_name'),
      surname:value('contact_surname'),
      email:value('contact_email')
    };
    const lines=Array.from(lineBox.children).map(el=>{
      const obj={};
      for(const fld of el.querySelectorAll('[data-line-field]')) {
        obj[fld.dataset.lineField]=String(fld.value).trim();
      }
      obj.kind=el.dataset.kind||'CONCEPT';
      return obj;
    });
    return {
      billing,contact,entity_id:selectedEntity,
      operation:{
        kind:value('operation_kind'),reference:value('operation_reference'),
        date:value('operation_date'),completed:field('service_completed').checked
      },
      lines,
      receipt:{
        mode:value('receipt_mode'),
        bank:value('receipt_mode')==='BANK_DECLARED' ? value('bank') : '',
        reference:value('receipt_mode')==='NONE' ? '' : value('receipt_reference'),
        date:value('receipt_mode')==='BANK_DECLARED' ? value('receipt_date') : '',
        amount:value('receipt_mode')==='BANK_DECLARED' ? value('receipt_amount') : ''
      },
      send_preference:document.getElementById('manual-mail-destination').value||'ASK_AFTER_READY'
    };
  }
  function appendDefinition(dl,label,text) {
    dl.appendChild(node('dt',label));
    dl.appendChild(node('dd',text || '—'));
  }
  function renderPreview(p) {
    // Use the same visual hierarchy as the real PrismaBrandedTfpdfInvoiceLayout:
    // calm blue A4 header, QR position, issuer/recipient cards, detail, totals.
    // This is deliberately NOT a PDF, an invoice, or a working QR.
    const paper=document.getElementById('manual-preview');
    paper.replaceChildren();
    const head=node('div',null,'manual-pdf-header');
    const brand=node('div',null,'manual-pdf-brand');
    brand.appendChild(node('strong','PrisMa'));
    brand.appendChild(node('small','Logotip original al PDF'));
    const fiscal=node('div',null,'manual-pdf-fiscal');
    fiscal.appendChild(node('strong','FACTURA','manual-pdf-pill'));
    fiscal.appendChild(node('b','Número pendent','manual-pdf-number'));
    fiscal.appendChild(node('span','Data d’emissió pendent'));
    const qr=node('div',null,'manual-pdf-qr');
    qr.appendChild(node('strong','QR AEAT'));
    qr.appendChild(node('small','Es generarà en emetre'));
    head.append(brand,fiscal,qr);
    paper.appendChild(head);
    const cards=node('div',null,'manual-pdf-cards');
    const issuer=node('div',null,'manual-pdf-card');
    issuer.appendChild(node('h4','EMISSOR'));
    issuer.appendChild(node('p',p.issuer));
    issuer.appendChild(node('small','Dades fiscals completes en el PDF definitiu'));
    const receptor=node('div',null,'manual-pdf-card');
    receptor.appendChild(node('h4','DESTINATARI'));
    receptor.appendChild(node('p',p.billing.name));
    receptor.appendChild(node('p',p.billing.nif));
    receptor.appendChild(node('p',[p.billing.address,p.billing.cp,
      p.billing.city,p.billing.province,p.billing.country].filter(Boolean).join(' · ')));
    cards.append(issuer,receptor);
    paper.appendChild(cards);
    const section=node('div',null,'manual-pdf-section');
    section.appendChild(node('strong','DETALL DE LA FACTURA'));
    paper.appendChild(section);
    const table=node('table',null,'manual-preview-table');
    const thead=document.createElement('thead');
    const header=document.createElement('tr');
    for(const t of ['Concepte','Import'])
      header.appendChild(node('th',t));
    thead.appendChild(header);table.appendChild(thead);
    const tbody=document.createElement('tbody');
    for(const line of p.lines) {
      const row=document.createElement('tr');
      const concept=node('td',line.concept,'manual-pdf-concept');
      if (line.detail) concept.appendChild(node('div',line.detail,'manual-pdf-detail'));
      row.append(concept,node('td',line.total+' €','manual-pdf-amount'));
      tbody.appendChild(row);
    }
    table.appendChild(tbody);paper.appendChild(table);
    const totals=node('dl',null,'manual-totals manual-pdf-totals');
    if(p.totals.discount && p.totals.discount!=='0.00'){
      appendDefinition(totals,'Preu original',p.totals.gross+' €');
      appendDefinition(totals,'Descomptes','−'+p.totals.discount+' €');
    }
    appendDefinition(totals,'Base',p.totals.taxable_base+' €');
    appendDefinition(totals,'IVA',p.totals.iva_amount+' €');
    appendDefinition(totals,'Total factura',p.totals.total+' €');
    paper.appendChild(totals);
    if(p.lines.some(x=>x.tax==='EXEMPT_E1'))paper.appendChild(
      node('p','Classificació proposada: formació exempta E1, art. 20.Uno.9 LIVA. Pendent de validació fiscal.','manual-pdf-legal')
    );
    const foot=node('p','Mostra visual · No és una factura ni acredita cap registre AEAT','manual-pdf-footer');
    paper.appendChild(foot);
    const warnings=document.getElementById('manual-preview-warnings-outside');
    warnings.replaceChildren();
    const list=document.createElement('ul');
    for(const w of p.warnings)list.appendChild(node('li',w));
    warnings.appendChild(list);
    const issuePreview=document.getElementById('manual-issue-preview');
    issuePreview.replaceChildren(...Array.from(paper.childNodes).map(x=>x.cloneNode(true)));
    document.getElementById('manual-preview-status').textContent=
      'Previsualització calculada pel servidor. Cap factura ni pagament no s’ha generat.';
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
    if(busy || !validateCurrentStep()) return;
    if(step === 1) return showStep(2);
    if(step === 2) {
      busy=true;next.disabled=true;
      try {
        const result=await callApi('PREVIEW',{draft:collectDraft()});
        preview=result.preview;
        document.getElementById('manual-mail-destination').value='';
        sifPreview=null;issueCommand=null;
        document.getElementById('manual-confirm-draft').checked=false;
        renderPreview(preview);
        showStep(3);
      } catch(error) {alertMessage(error.message);}
      finally {busy=false;next.disabled=false;}
      return;
    }
    if(step === 3 && preview) {
      if (!document.getElementById('manual-confirm-draft').checked) {
        alertMessage('Cal revisar i confirmar la previsualització.');return;
      }
      showStep(4);
      renderPrimarySample();
      return;
    }
    if(step === 4 && preview) {
      if(!['CONTACT','GESTIO'].includes(document.getElementById('manual-mail-destination').value)){
        alertMessage('Selecciona el destinatari del correu.');return;
      }
      showStep(5);
      await loadSifPreview();
    }
  });
  back.addEventListener('click',()=>{if(!busy&&!issueDispatched) showStep(step-1);});

  const issueButton=document.getElementById('manual-issue');
  const reconcileButton=document.getElementById('manual-reconcile');
  const availability=document.getElementById('manual-sif-availability');
  const issuedResult=document.getElementById('manual-invoice-issued-result');
  const optionalSection=document.getElementById('manual-optional-mail');
  const optionalDestination=document.getElementById('manual-optional-destination');
  const optionalButton=document.getElementById('manual-send-optional');
  const optionalResult=document.getElementById('manual-optional-result');
  const primaryDestination=document.getElementById('manual-mail-destination');
  let legacyOfferOptional=false;
  primaryDestination.addEventListener('change',()=>{
    issueCommand=null;sifPreview=null;
    renderPrimarySample();
  });
  function renderPrimarySample() {
    const target=document.getElementById('manual-mail-preview');
    target.replaceChildren();
    const dest=primaryDestination.value;
    const contact=primaryDestination.querySelector('option[value="CONTACT"]');
    const email=preview?.contact?.email||'';
    contact.textContent='Responsable / destinatari habitual'+(email?' · '+email:'');
    contact.disabled=!email||email.toLowerCase()==='gestio@prisma.cat';
    target.hidden=!preview||!['CONTACT','GESTIO'].includes(dest);
    if(target.hidden)return;
    const pending=preview.receipt.mode==='NONE';
    const number='[número de factura]';
    target.appendChild(node('strong','Previsualització del correu'));
    target.appendChild(node('p','Per a: '+(dest==='CONTACT'?email:'gestio@prisma.cat')));
    target.appendChild(node('p','Assumpte: Factura · '+number+(pending?' · Pendent de cobrament':'')+' · PrisMa'));
    target.appendChild(node('p','T’adjuntem la factura corresponent.'));
    target.appendChild(node('p','Factura: '+number));
    target.appendChild(node('p','Motiu: '+preview.operation.reference));
    target.appendChild(node('p','Import: '+preview.totals.total+' €'));
    if(pending)target.appendChild(node('p','En emetre: pendent de cobrament'));
    target.appendChild(node('p','Adjunt: factura fiscal original.'));
  }
  let pdfReadyForMail=false;
  let lastIssuedResult=null;
  let restoringCommand=false;
  function issueReady(allowed) { issueButton.disabled=(!allowed || issueDispatched); }

  async function loadSifPreview() {
    issueReady(false);sifPreview=null;
    if (entityPendingRequest || entityRecoveryPending) {
      availability.textContent='La fitxa fiscal està pendent de conciliació i no es pot previsualitzar al SIF.';
      return;
    }
    if(!preview)return;
    const kind=preview.operation.kind;
    const mode=preview.receipt.mode;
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
      if(!issueCommand)issueCommand=newCommandId();
      const res=await callApi('PREVIEW_SIF',{command_id:issueCommand,draft:collectDraft()});
      if(res.total!==preview.totals.total)throw new Error('El total local no coincideix amb el SIF.');
      sifPreview=res;
      availability.textContent=res.eligible_for_issue
        ? (mode==='NONE'
          ? 'Proposta fiscal de factura pendent validada. Confirma les dades i emet sense registrar cap cobrament.'
          : 'El SIF ha validat aquesta proposta. Confirma la transferència bancària i les dades fiscals abans d’emetre.')
        : 'El SIF ha validat la proposta però aquesta modalitat d’emissió no està activada en l’entorn.';
      document.getElementById('manual-confirm-sif').checked=false;
      document.getElementById('manual-confirm-sif-text').textContent=mode==='BANK_DECLARED'
        ? 'Confirmo les dades i els imports, el destinatari del correu i que he comprovat que la transferència indicada està rebuda per l’import i data declarats.'
        : 'Confirmo les dades fiscals, els imports i el destinatari del correu.';
      document.getElementById('manual-mail-confirmation').textContent='Enviar factura a: '
        +(primaryDestination.value==='CONTACT'?preview.contact.email:'gestio@prisma.cat')
        +' · Còpia interna: resguard.gestio@formacio.prisma.cat';
      issueReady(res.eligible_for_issue && !res.already_issued);
      if(res.already_issued) {
        reconcileButton.hidden=false;
        availability.textContent='La comanda ja té factura emesa: consulta el seu resultat; no generis una altra.';
      }
    }catch(error){
      availability.textContent='Previsualització SIF indisponible: no s’ha emès cap factura.';
      alertMessage(error.message);
    }finally{busy=false;}
  }
  function showIssued(res) {
    lastIssuedResult=res;
    issuedResult.hidden=false;
    document.getElementById('manual-new-invoice').hidden=false;
    pdfReadyForMail=['READY','ARCHIVED'].includes(String(res.document_status||'').toUpperCase());
    optionalSection.hidden=!legacyOfferOptional || !!res.primary_mail || !pdfReadyForMail;
    document.getElementById('manual-optional-mail-pending').hidden=!legacyOfferOptional || !!res.primary_mail || pdfReadyForMail;
    const mail=document.getElementById('manual-primary-mail-status');
    mail.hidden=!res.primary_mail;
    if(res.primary_mail) {
      const delivery={PENDING:'Pendent d’enviament',SENDING:'En procés o pendent de conciliació',SENT:'Acceptat pel servidor de correu (recepció no confirmada)',FAILED:'Incidència; cal revisar',CANCELLED:'Cancel·lat'};
      mail.textContent='Enviament a '+(res.primary_mail.destination==='CONTACT'?'responsable / destinatari habitual':'Gestió')+': '+(delivery[res.primary_mail.status]||'Estat no acreditat.');
    }
    reconcileButton.hidden=false;
    reconcileButton.textContent='Actualitzar estat del PDF i de la factura';
    renderOptionalSample();
    optionalButton.disabled=!pdfReadyForMail || !['NONE','CONTACT','GESTIO'].includes(optionalDestination.value);
    document.getElementById('manual-issued-number').textContent=
      'Número de factura: '+String(res.num_visible||'—');
    document.getElementById('manual-issued-identity').textContent=
      'Identificador SIF: '+String(res.uuid_factura||'—');
    // UC007 view and UC080 PDF delivery retain their independent ACL and
    // environment gates. A READY row does not itself authorize bytes.
    const view=document.getElementById('manual-view-issued');
    view.hidden=true;view.removeAttribute('href');
    if(typeof res.uuid_factura==='string'
        && /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(res.uuid_factura)){
      view.href='/alumnes/factura/#/uuid/'+encodeURIComponent(res.uuid_factura);
      view.hidden=false;
    }
    const documentId=Number(res.pdf_document_id);
    document.getElementById('manual-download-pdf').disabled=
      !pdfReadyForMail || !Number.isSafeInteger(documentId) || documentId<=0 || documentId>2147483647;
    document.getElementById('manual-pdf-status').textContent=
      String(res.document_status||'Pendent del worker PDF');
    const economicStatus=String(res.payment_status||'').toUpperCase();
    const balance=res.economic_position;
    const outstanding=balance && balance.read_only===true
      ? String(balance.outstanding_amount||'') : '';
    document.getElementById('manual-economic-status').textContent=
      res.receipt_mode==='NONE'
        ? (economicStatus==='PAID'
          ? 'Factura emesa abans de cobrar. Ara consta pagada al SIF: no s’ha generat una segona F1.'
          : (economicStatus==='PARTIAL'
            ? 'Factura emesa abans de cobrar. El SIF indica un cobrament parcial; la resta s’ha d’assignar a aquesta mateixa F1.'
            : 'Factura independent pendent: el cobrament posterior s’haurà d’assignar a aquesta F1, sense tornar-la a emetre.'))
        : 'Factura emesa amb un cobrament bancari inicial registrat al SIF.';
    if(outstanding && /^\d{1,12}\.\d{2}$/.test(outstanding)) {
      document.getElementById('manual-economic-status').textContent+=
        ' Saldo pendent al SIF: '+outstanding+' € (consulta informativa).';
    }
    document.getElementById('manual-aeat-status').textContent=
      String(res.aeat_status||'Pendent de tramesa');
    const archiveState=String(res.resguard_status||'').toUpperCase();
    document.getElementById('manual-resguard-status').textContent={
      PENDING:'A la cua del SIF',
      SENDING:'Enviament en curs o pendent de conciliació',
      SENT:'Acceptat pel servidor de correu (recepció no confirmada)',
      FAILED:'Incidència: cal revisar el correu',
      CANCELLED:'Enviament cancel·lat',
    }[archiveState]||'Estat del resguard no acreditat';
    availability.textContent='Emissió registrada al SIF. No es tornarà a emetre.';
    issueReady(false);
  }
  document.getElementById('manual-download-pdf').addEventListener('click',async()=>{
    const button=document.getElementById('manual-download-pdf');
    const outcome=document.getElementById('manual-document-result');
    const id=Number(lastIssuedResult?.pdf_document_id);
    if(button.disabled || !pdfReadyForMail || !Number.isSafeInteger(id)||id<=0||id>2147483647)return;
    const uuid=lastIssuedResult.uuid_factura;
    button.disabled=true;outcome.textContent='Comprovant el PDF fiscal…';
    try {
      const response=await fetch('/ajax/alumnes/sifDocument.php',{
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest'},
        body:JSON.stringify({document_id:id})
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
    const number=String(lastIssuedResult?.num_visible||'[número de factura]');
    const pending=lastIssuedResult?.receipt_mode==='NONE';
    const subject='Factura · '+number+(pending?' · Pendent de cobrament':'')+' · PrisMa';
    const recipient=dest==='CONTACT'?'Responsable fiscal confirmat':'gestio@prisma.cat';
    const reason=preview?.operation?.reference||'[descripció de l’operació]';
    const amount=preview?.totals?.total?preview.totals.total+' €':'[import de la factura]';
    view.appendChild(node('strong','Mostra del correu (orientativa)'));
    view.appendChild(node('p','Per a: '+recipient));
    view.appendChild(node('p','Assumpte: '+subject));
    view.appendChild(node('p','T’adjuntem la factura corresponent.'));
    view.appendChild(node('p','Factura: '+number+' · Motiu: '+reason+' · Import: '+amount));
    if(pending)view.appendChild(node('p','En emetre: pendent de cobrament'));
    view.appendChild(node('p','Adjunt: PDF fiscal definitiu'));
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
  issueButton.addEventListener('click',async()=>{
    if(busy||issueDispatched||issueRecoveryPending||entityPendingRequest||entityRecoveryPending
        ||!sifPreview||sifPreview.eligible_for_issue!==true)return;
    if(!document.getElementById('manual-confirm-sif').checked){
      alertMessage('Confirma les dades i, si escau, el cobrament indicat abans d’emetre.');return;
    }
    issueDispatched=true;busy=true;issueReady(false);reconcileButton.hidden=false;back.hidden=true;next.hidden=true;
    document.getElementById('manual-invoice-type').disabled=true;
    try {
      const res=await callApi('ISSUE',{
        command_id:issueCommand,draft:collectDraft(),
        confirmed_fiscal_snapshot:true,
        bank_reviewed:preview?.receipt.mode==='BANK_DECLARED'
      });
      if(res.status!=='SIF_MANUAL_INVOICE_ISSUED')throw new Error('Confirmació fiscal diferent de l’esperada.');
      showIssued(res);alertMessage('');
    }catch(error){
      alertMessage('Resultat d’emissió incert. No repeteixis l’emissió: '
        +'utilitza «Comprovar resultat». '+error.message);
    }finally{busy=false;}
  });
  reconcileButton.addEventListener('click',async()=>{
    if(busy||!issueCommand)return;
    busy=true;
    try{
      const res=await callApi('ISSUE_STATUS',{command_id:issueCommand});
      if(res.status==='ISSUED'){showIssued(res);alertMessage('');}
      else alertMessage('No consta encara emissió confirmada. Mantén bloquejada la comanda fins a conciliar-la.');
    }catch(error){alertMessage('No es pot consultar el resultat del SIF: '+error.message);}
    finally{busy=false;}
  });

  document.getElementById('manual-new-invoice').addEventListener('click',()=>{
    if(busy || issuedResult.hidden || entityPendingRequest || entityRecoveryPending)return;
    form.reset();
    document.getElementById('manual-invoice-type').disabled=false;
    selectedEntity=null;selectedRevision=null;entityCommand=null;
    preview=null;sifPreview=null;issueCommand=null;issueDispatched=false;
    pdfReadyForMail=false;lastIssuedResult=null;legacyOfferOptional=false;optionalSection.hidden=true;issuedResult.hidden=true;
    document.getElementById('manual-download-pdf').disabled=true;
    document.getElementById('manual-document-result').textContent='';
    document.getElementById('manual-mail-preview').hidden=true;
    document.getElementById('manual-primary-mail-status').hidden=true;
    document.getElementById('manual-new-invoice').hidden=true;
    optionalResult.textContent='';
    document.getElementById('manual-entity-state').textContent='Cap entitat seleccionada.';
    resultBox.replaceChildren();
    lineBox.replaceChildren();
    addLine();
    syncReceiptFields(true);
    syncServiceDate();
    optionalDestination.value='';
    reconcileButton.textContent='Comprovar resultat de l’emissió';
    reconcileButton.hidden=true;issueReady(false);showStep(1);
  });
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
        if (!issueDispatched) showStep(1);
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
        showStep(1);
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
      recoveringEntity=false;
    }
  }
  const invoiceType=document.getElementById('manual-invoice-type');
  const recoverCurrent=document.getElementById('manual-recover-current');
  const originalCriterion=document.getElementById('manual-original-criterion');
  invoiceType.addEventListener('change',()=>{
    if(issueDispatched||issueRecoveryPending||busy){invoiceType.value='POSITIVE';return;}
    const rectifying=invoiceType.value==='RECTIFICATION';
    form.hidden=rectifying;
    document.getElementById('manual-positive-steps').hidden=rectifying;
    document.getElementById('manual-rectification-entry').hidden=!rectifying;
    alertMessage('');
  });
  originalCriterion.addEventListener('change',()=>{
    const fieldLabel=document.getElementById('manual-original-search-label');
    fieldLabel.firstChild.textContent=originalCriterion.selectedOptions[0].textContent+' ';
    document.getElementById('manual-original-term').value='';
  });
  document.getElementById('manual-original-invoice-search').addEventListener('submit',e=>{
    e.preventDefault();
    if(issueDispatched||issueRecoveryPending||!['factNum','dni','factRel'].includes(originalCriterion.value))return;
    const term=document.getElementById('manual-original-term').value.trim();
    if(!term||term.length>80)return;
    // Canonical UC007 hash route, not a legacy writer or fiscal issue.
    window.location.href='/alumnes/factura/#/'+originalCriterion.value+'/'+encodeURIComponent(term);
  });
  recoverCurrent.addEventListener('click',restoreCurrentManualInvoice);
  async function restoreCurrentManualInvoice() {
    if(restoringCommand)return;
    restoringCommand=true;
    issueRecoveryPending=true;invoiceType.disabled=true;
    recoverCurrent.disabled=true;
    try {
      const current=await callApi('CURRENT_ISSUE',{});
      if(current.status==='NONE') {
        issueRecoveryPending=false;recoverCurrent.hidden=true;
        invoiceType.disabled=issueDispatched;
        return;
      }
      if(current.status!=='CURRENT_ISSUE')throw new Error('Estat de recuperació desconegut.');
      if(typeof current.command_id!=='string'
          || !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(current.command_id))throw new Error('Comanda de recuperació invàlida.');
      issueRecoveryPending=false;recoverCurrent.hidden=true;
      issueCommand=current.command_id;
      issueDispatched=true;
      reconcileButton.hidden=false;
      legacyOfferOptional=current.offer_optional_mail===true;
      showStep(5);
      const r=await callApi('ISSUE_STATUS',{command_id:issueCommand});
      if(r.status==='ISSUED')showIssued(r);
      else alertMessage('Hi ha una emissió prèvia de resultat incert. Concilia-la abans de començar una altra.');
    } catch(error) {
      if(!issueDispatched){issueRecoveryPending=true;recoverCurrent.hidden=false;}
      alertMessage('No s’ha pogut comprovar l’operació anterior: '+error.message);
    } finally { restoringCommand=false;recoverCurrent.disabled=false; }
  }
  document.getElementById('manual-search-btn').addEventListener('click', searchEntity);
  document.getElementById('manual-search-term').addEventListener('keydown',e=>{
    if(e.key==='Enter') {e.preventDefault();searchEntity();}
  });
  document.getElementById('manual-new-entity').addEventListener('click',newEntity);
  document.getElementById('manual-save-entity').addEventListener('click',saveEntity);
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
  document.getElementById('manual-add-line').addEventListener('click',()=>addLine());
  document.getElementById('manual-add-discount').addEventListener('click',()=>addLine('DISCOUNT'));
  field('receipt_mode').addEventListener('change',()=>syncReceiptFields(true));
  field('receipt_reference').addEventListener('input',clearReceiptLookup);
  document.getElementById('manual-find-receipt').addEventListener('click',lookupReceipt);

  field('service_completed').addEventListener('change',syncServiceDate);
  form.addEventListener('submit',e=>e.preventDefault());
  form.addEventListener('input',e=>{
    if(step>=4||issueDispatched||e.target.id==='manual-confirm-draft')return;
    preview=null;sifPreview=null;issueCommand=null;
  });
  addLine();
  syncReceiptFields(false);
  syncServiceDate();
  showStep(1);
  restoreCurrentManualInvoice();
  recoverEntityFromAudit();
})();

