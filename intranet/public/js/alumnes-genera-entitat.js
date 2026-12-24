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
  createButton.text('Valida l’alta');
  modal.find('[data-dismiss="modal"]').attr('data-bs-dismiss','modal').removeAttr('data-dismiss');
  const editButton = modal.find('.save-edicio').replaceWith($('<button>').attr({type:'button'}).addClass('btn btn-info save-edicio').text('Valida els canvis')).end().find('.save-edicio');
  let detail = null, generation = 0;
  function request(data) { return $.ajax({url:endpoint,method:'POST',contentType:'application/json',dataType:'json',headers:{'X-CSRF-Token':csrf},data:JSON.stringify(data)}); }
  function command(action, id, revision, billing, contact) { return {action,command_id:crypto.randomUUID(),entity_id:id,expected_revision:revision,billing:{...billing,country:'ES',id_type:'NIF',id_country:''},contact}; }
  function validate(button,status,build) {
    if (!canEdit || button.prop('disabled')) return;
    let payload;
    try { payload=build(); } catch(e) { status.text('No es pot preparar la validació.'); return; }
    button.prop('disabled',true); status.text('Validant…');
    request({action:'VALIDATE',command:payload}).done(function(r){status.text(r.ok && r.result.status==='VALIDATED_NOT_SAVED'?'Dades validades. No s’ha desat res.':'No s’ha pogut validar.');}).fail(function(xhr){status.text(xhr.responseJSON?.error || 'No s’ha pogut validar.');}).always(function(){button.prop('disabled',false);});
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
