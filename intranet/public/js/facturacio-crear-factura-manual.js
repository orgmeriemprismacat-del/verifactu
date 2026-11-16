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
  let preview = null;
  let busy = false;

  function field(name) { return form.elements.namedItem(name); }
  function value(name) { return String(field(name)?.value || '').trim(); }
  function alertMessage(text) {
    status.hidden = !text;
    status.textContent = text || '';
  }
  function node(tag, text, className) {
    const el = document.createElement(tag);
    if (text !== null && text !== undefined) el.textContent = String(text);
    if (className) el.className = className;
    return el;
  }
  function showStep(newStep) {
    if (newStep < 1 || newStep > 4) return;
    step = newStep;
    for (const panel of root.querySelectorAll('[data-step]')) {
      panel.hidden = Number(panel.dataset.step) !== newStep;
    }
    for (const label of root.querySelectorAll('[data-step-label]')) {
      if (Number(label.dataset.stepLabel) === newStep) label.setAttribute('aria-current', 'step');
      else label.removeAttribute('aria-current');
    }
    back.hidden = newStep === 1;
    next.hidden = newStep === 4;
    next.textContent = newStep === 2 ? 'Previsualitzar' : 'Continuar';
    alertMessage('');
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
      if (value('operation_kind') !== 'INDEPENDENT' && !value('operation_reference')) {
        alertMessage('Cal identificar el curs, pack o grup al qual correspon l’operació.');
        field('operation_reference').focus();
        return false;
      }
      const mode = value('receipt_mode');
      if ((mode === 'BANK_DECLARED' || mode === 'SIF_EXISTING')
          && !value('receipt_reference')) {
        alertMessage('Cal indicar la referència del moviment o del cobrament SIF.');
        field('receipt_reference').focus();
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
  async function loadEntity(id) {
    if (busy) return;
    busy = true;
    try {
      const res = await callApi('DETAIL_ENTITY', {entity_id:id});
      const p = res.proposal;
      selectedEntity = p.entity_id;
      selectedRevision = p.revision;
      entityCommand = null;
      for (const key of ['name','nif','address','cp','city','province','country','id_type','id_country']) {
        setForm(key, p.billing[key]);
      }
      // The read model returns the saved fiscal identification type if present.
      setForm('contact_name',p.contact?.name || '');
      setForm('contact_surname',p.contact?.surname || '');
      setForm('contact_email',p.contact?.email || '');
      document.getElementById('manual-entity-state').textContent =
        'Entitat #' + selectedEntity + ' seleccionada. Revisa i confirma la província, el país i el NIF.';
      resultBox.replaceChildren();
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
    busy=true;
    const button=document.getElementById('manual-save-entity');
    button.disabled=true;
    try {
      const response=await callApi(action, {
        command_id:entityCommand,
        entity_id:selectedEntity,
        expected_revision:selectedRevision,
        billing:data.billing,
        contact:data.contact
      });
      selectedEntity=response.entity_id;
      selectedRevision=response.revision;
      document.getElementById('manual-entity-state').textContent=
        'Fitxa d’entitat #'+selectedEntity+' desada al registre de la Intranet.';
      document.getElementById('manual-save-entity-status').textContent=
        response.idempotency_reused?'Operació recuperada sense duplicar dades.':'Alta/edició confirmada al registre de la Intranet.';
      entityCommand=null;
      alertMessage('');
    } catch(error) {
      alertMessage(error.message+' Conserva les dades i no generis una nova comanda si l’estat és incert.');
    } finally {
      busy=false;button.disabled=false;
    }
  }

  function addLine() {
    if (lineBox.children.length >= 30) return alertMessage('Com a màxim, 30 línies per factura.');
    const wrap = node('div',null,'manual-line');
    const defs = [
      ['Concepte','concept','text','Concepte',''],
      ['Detall','detail','text','Informació opcional',''],
      ['Quantitat','quantity','text','1.00','1.00'],
      ['Preu unitari (€)','unit_price','text','0.00',''],
    ];
    for (const [title,name,type,placeholder,initial] of defs) {
      const label = node('label', title);
      const input = document.createElement('input');
      input.type=type;
      input.dataset.lineField=name;
      input.placeholder=placeholder;
      input.maxLength=name==='concept'?200:name==='detail'?500:20;
      input.value=initial;
      input.autocomplete='off';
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
    taxLabel.appendChild(taxSelect);
    wrap.appendChild(taxLabel);
    const del=node('button','Eliminar','manual-button manual-outline manual-remove-line');
    del.type='button';
    del.addEventListener('click',()=>{if(lineBox.children.length > 1) wrap.remove();});
    wrap.appendChild(del);
    lineBox.appendChild(wrap);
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
      return obj;
    });
    return {
      billing,contact,entity_id:selectedEntity,
      operation:{kind:value('operation_kind'),reference:value('operation_reference')},
      lines,
      receipt:{
        mode:value('receipt_mode'), bank:value('bank'),
        reference:value('receipt_reference'),date:value('receipt_date'),
        amount:value('receipt_amount')
      },
      send_preference: field('ask_mail').checked ? 'ASK_AFTER_READY' : 'NO_OPTIONAL_SEND'
    };
  }
  function appendDefinition(dl,label,text) {
    dl.appendChild(node('dt',label));
    dl.appendChild(node('dd',text || '—'));
  }
  function renderPreview(p) {
    const paper=document.getElementById('manual-preview');
    paper.replaceChildren();
    const top=node('div',null,'manual-paper-head');
    top.appendChild(node('strong','PrisMa','manual-paper-brand'));
    top.appendChild(node('p','PROPOSTA · SENSE NÚMERO FISCAL','manual-paper-watermark'));
    paper.appendChild(top);
    const grid=node('div',null,'manual-grid');
    const issuer=node('div');
    issuer.appendChild(node('h4','Emissor'));
    issuer.appendChild(node('p',p.issuer));
    const receptor=node('div');
    receptor.appendChild(node('h4','Destinatari fiscal'));
    receptor.appendChild(node('p',p.billing.name));
    receptor.appendChild(node('p',p.billing.nif));
    receptor.appendChild(node('p',[p.billing.address,p.billing.cp,p.billing.city,p.billing.province,p.billing.country].join(' · ')));
    grid.appendChild(issuer);grid.appendChild(receptor);
    paper.appendChild(grid);
    const operation=node('p','Origen: ' + p.operation.kind + (p.operation.reference?' · '+p.operation.reference:''),'manual-paper-meta');
    paper.appendChild(operation);
    const table=node('table',null,'manual-preview-table');
    const thead=document.createElement('thead');
    const header=document.createElement('tr');
    for(const t of ['Concepte','Quantitat','Preu unitari','IVA','Total']){
      header.appendChild(node('th',t));
    }
    thead.appendChild(header);table.appendChild(thead);
    const tbody=document.createElement('tbody');
    for(const line of p.lines) {
      const row=document.createElement('tr');
      for(const item of [line.concept,line.quantity,line.unit_price+' €',
                          line.tax==='EXEMPT_E1'?'Exempt E1':line.tax.replace('IVA_','')+'%',
                          line.total+' €']) {
        row.appendChild(node('td',item));
      }
      tbody.appendChild(row);
    }
    table.appendChild(tbody);paper.appendChild(table);
    const totals=node('dl',null,'manual-totals');
    appendDefinition(totals,'Base',p.totals.taxable_base+' €');
    appendDefinition(totals,'IVA',p.totals.iva_amount+' €');
    appendDefinition(totals,'Total',p.totals.total+' €');
    paper.appendChild(totals);
    const warnings=node('ul',null,'manual-preview-warnings');
    for(const w of p.warnings) warnings.appendChild(node('li',w));
    paper.appendChild(warnings);
    document.getElementById('manual-preview-status').textContent =
      'Previsualització calculada pel servidor. Cap factura ni pagament no s’ha generat.';
  }

  next.addEventListener('click', async () => {
    if(busy || !validateCurrentStep()) return;
    if(step === 1) return showStep(2);
    if(step === 2) {
      busy=true;next.disabled=true;
      try {
        const result=await callApi('PREVIEW',{draft:collectDraft()});
        preview=result.preview;
        document.getElementById('manual-confirm-draft').checked=false;
        renderPreview(preview);
        showStep(3);
      } catch(error) {alertMessage(error.message);}
      finally {busy=false;next.disabled=false;}
      return;
    }
    if(step === 3 && preview) showStep(4);
  });
  back.addEventListener('click',()=>{if(!busy) showStep(step-1);});
  document.getElementById('manual-search-btn').addEventListener('click', searchEntity);
  document.getElementById('manual-search-term').addEventListener('keydown',e=>{
    if(e.key==='Enter') {e.preventDefault();searchEntity();}
  });
  document.getElementById('manual-new-entity').addEventListener('click',newEntity);
  document.getElementById('manual-save-entity').addEventListener('click',saveEntity);
  for (const name of ['name','nif','address','cp','city','province','country',
      'id_type','id_country','contact_name','contact_surname','contact_email']) {
    field(name).addEventListener('input',()=>{entityCommand=null;});
  }
  document.getElementById('manual-add-line').addEventListener('click',addLine);
  form.addEventListener('submit',e=>e.preventDefault());
  addLine();
  showStep(1);
})();
