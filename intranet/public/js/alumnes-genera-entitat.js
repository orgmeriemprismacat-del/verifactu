$(function () {
  const endpoint = '/ajax/alumnes/entitatIndependent.php';
  const csrf = $('meta[name="entitats-csrf"]').attr('content');
  const canEdit = $('meta[name="entitats-edit"]').attr('content') === '1';
  const modal = $('#modalEditaEntitat');
  const billingFields = {name:'Raó social',nif:'CIF/NIF',address:'Adreça',cp:'CP',city:'Població',province:'Província'};
  const contactFields = {name:'Nom del responsable',surname:'Cognoms',email:'Correu'};
  const ids = {name:'rao',nif:'cif',address:'adreca',cp:'cp',city:'poblacio',province:'provincia'};
  const contactIds = {name:'nom-resp',surname:'cog-resp',email:'correu-resp'};
  const create = $('#genera-entitat');
  const createButton = $('#afegeix-entitat');
  const createStatus = $('<p>').attr('role','status').addClass('mt-2').appendTo(create.find('.card-footer'));
  create.find('.apartat').first().append($('<label>').addClass('w-100').text('Província').append($('<input>').attr({id:'provincia-insert',type:'text'}).addClass('form-control')));
  create.find(':input').prop('disabled', !canEdit);
  createButton.text($('meta[name="entitats-save"]').attr('content') === '1' ? 'Desa l’alta' : 'Valida l’alta');
  modal.find('[data-dismiss="modal"]').attr('data-bs-dismiss','modal').removeAttr('data-dismiss');
  const editButton = modal.find('.save-edicio').replaceWith($('<button>').attr({type:'button'}).addClass('btn btn-info save-edicio').text($('meta[name="entitats-save"]').attr('content') === '1' ? 'Desa els canvis' : 'Valida els canvis')).end().find('.save-edicio');
  let detail = null, generation = 0;
  const saveEnabled = $('meta[name="entitats-save"]').attr('content') === '1';
  const pending = new Map();
  function request(data) { return $.ajax({url:endpoint,method:'POST',contentType:'application/json',dataType:'json',headers:{'X-CSRF-Token':csrf},data:JSON.stringify(data)}); }
  function command(action, id, revision, billing, contact) { return {action,command_id:crypto.randomUUID(),entity_id:id,expected_revision:revision,billing:{...billing,country:'ES',id_type:'NIF',id_country:''},contact}; }
  function validate(button,status,build) {
    if (!canEdit || button.prop('disabled')) return;
    let payload;
    try { payload=build(); } catch(e) { status.text('No es pot preparar la validació.'); return; }
    const key = JSON.stringify({...payload,command_id:null});
    if (pending.has(key)) payload.command_id = pending.get(key);
    else pending.set(key,payload.command_id);
    button.prop('disabled',true); status.text(saveEnabled?'Desant…':'Validant…');
    const submit = () => request({action:saveEnabled?'SAVE':'VALIDATE',command:payload}).done(function(r){
      if (r.ok && ['ENTITY_CREATED','ENTITY_UPDATED','ENTITY_REUSED'].includes(r.result.status) && saveEnabled) {
        status.text('Entitat desada. Actualitzant el llistat…');
        window.location.reload(); return;
      }
      status.text(r.ok && r.result.status==='VALIDATED_NOT_SAVED'?'Dades validades. No s’ha desat res.':'Resposta no confirmada.');
    }).fail(function(xhr){status.text(xhr.responseJSON?.error || 'No s’ha pogut validar.');}).always(function(){button.prop('disabled',false);});
    if (payload.action !== 'CREATE_ENTITY') { submit(); return; }
    request({action:'CHECK_NIF',nif:payload.billing.nif.toUpperCase()}).done(function(r){
      if (!r.ok || !Array.isArray(r.result)) { status.text('No s’ha pogut comprovar el CIF.'); button.prop('disabled',false); return; }
      if (r.result.length && !window.confirm('Ja existeixen entitats amb aquest CIF:\n'+r.result.map(e=>[e.name,e.address,e.city,e.responsible_name ? 'Responsable: '+e.responsible_name : 'Responsable no disponible','ID '+e.id].filter(Boolean).join(' · ')).join('\n')+'\n\nVols continuar amb un centre diferent?')) { status.text('Alta cancel·lada.'); button.prop('disabled',false); return; }
      submit();
    }).fail(function(xhr){status.text(xhr.responseJSON?.error || 'No s’ha pogut comprovar el CIF.');button.prop('disabled',false);});
  }
  function values(mapping,read) { return Object.fromEntries(Object.entries(mapping).map(([k,v])=>[k,String(read(v)??'').trim()])); }
  createButton.on('click.entitats',function(){validate(createButton,createStatus,()=>command('CREATE_ENTITY',null,null,values(ids,v=>$('#'+v+'-insert').val()),values(contactIds,v=>$('#'+v+'-insert').val())));});
  $('#resultats-cerca .edita-entitat').removeClass('d-none').show().attr({role:'button',tabindex:0,title:'Consulta les dades de l’entitat'});
  function openDetail(el) {
    const match = /^edita-(\d+)-\d+$/.exec(el.id); if (!match) return;
    const current=++generation; detail=null; editButton.hide();
    const body=modal.find('.modal-body').empty().text('Carregant…');
    bootstrap.Modal.getOrCreateInstance(modal[0]).show();
    request({action:'DETAIL',entity_id:Number(match[1])}).done(function(r){
      if(current!==generation)return;
      body.empty(); detail=r.result;
      function field(group,key,label,value) { body.append($('<label>').addClass('d-block text-start mb-2').text(label).append($('<input>').attr({'data-entity-field':group+'-'+key,type:key==='email'?'email':'text'}).addClass('form-control').prop('readOnly',!canEdit).val(value??''))); }
      Object.entries(billingFields).forEach(([k,label])=>field('billing',k,label,detail.billing[k]));
      Object.entries(contactFields).forEach(([k,label])=>field('contact',k,label,detail.contact?.[k]));
      body.append($('<p>').text('País: '+detail.billing.country));
      body.append($('<p>').attr({id:'entity-edit-status',role:'status'}).text('Desament temporalment desactivat.'));
      editButton.toggle(canEdit && detail.billing.country==='ES' && detail.billing.id_type==='NIF' && !detail.billing.id_country);
    }).fail(function(){if(current===generation)body.text('No s’han pogut consultar les dades fiscals de l’entitat.');});
  }
  editButton.on('click.entitats',function(){if(!detail)return; validate(editButton,modal.find('#entity-edit-status'),()=>command('UPDATE_ENTITY',Number(detail.entity_id),detail.revision,values(Object.fromEntries(Object.keys(billingFields).map(k=>[k,'billing-'+k])),v=>modal.find('[data-entity-field="'+v+'"]').val()),values(Object.fromEntries(Object.keys(contactFields).map(k=>[k,'contact-'+k])),v=>modal.find('[data-entity-field="'+v+'"]').val())));});
  $('#resultats-cerca').on('click.entitats','.edita-entitat',function(){openDetail(this);}).on('keydown.entitats','.edita-entitat',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();openDetail(this);}});
});
