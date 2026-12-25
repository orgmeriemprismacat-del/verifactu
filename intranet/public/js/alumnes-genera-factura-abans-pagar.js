let urlPagina = '/alumnes/genera-factura-abans-pagar/';
let path = "/ajax/";
let idsInsc = [];
let uc004EntityId = 0;
let uc004CsrfToken = '';
let uc004Fingerprint = '';
let uc004PreviewGeneration = 0;
let uc004PreviewObservations = '';
let uc004PreviewProvince = '';
let uc004PreviewRecipient = '';
let uc004Preview = null;
let uc004MailChoice = null;
let uc004PreviewElectronicFlag = null;
let uc004IssuedUuid = '';
let uc004ContactRevision = '';
let uc004ContactEntity = 0;
let uc004ContactOriginal = null;
let uc004ContactPending = null;
let uc004ContactBusy = false;
let uc004ContactDirty = false;
let uc004ContactGeneration = 0;
let uc004DocumentPollTimer = null;
let uc004DocumentPollAttempts = 0;
let uc004DocumentPollGeneration = 0;
let uc004DocumentPollController = null;
let uc004DocumentDownloadController = null;
const UC004_DOCUMENT_POLL_MAX_ATTEMPTS = 24;
const UC004_DOCUMENT_POLL_DELAY_MS = 5000;

/* El loading global es conserva per coherència amb la resta de la intranet. */
$(document).bind("ajaxSend", function(){
    mostrarModalLoading();
}).bind("ajaxComplete", function(){
    amagarLoadingModal();
});

var requestMain = $.ajax({
    url: path + "mostrarMain.php",
    method: "GET",
    data: { url: urlPagina },
    dataType: "html",
    timeout: 30000
});

// The initial response is the only one that cannot depend on the modal
// infrastructure contained in the response itself. Never inject raw errors,
// login HTML or exception messages.
function showUc004InitialLoadError(xhr, textStatus) {
    const status = Number(xhr && xhr.status) || 0;
    const candidate = xhr && typeof xhr.getResponseHeader === 'function'
        ? xhr.getResponseHeader('X-UC004-Reference') : '';
    const reference = /^[a-f0-9]{16}$/.test(candidate || '') ? candidate : '';
    const message = status === 401 ? 'La sessió ha caducat. Torna a iniciar sessió.'
        : status === 403 ? 'No tens autorització per obrir aquest apartat.'
        : status === 503 ? 'El servei de factura abans de pagar no està disponible temporalment.'
        : textStatus === 'timeout' ? 'El servidor no ha respost dins del temps previst.'
        : 'No s’ha pogut carregar el formulari de factura abans de pagar.';
    const heading = $('<div>').addClass('breadcrump d-flex align-items-center pb-2 border-bottom');
    heading.append($('<button>').attr({type:'button','aria-label':'Obre/tanca el menú'})
        .addClass('btn-menu d-flex text-white border-0 background-prisma align-items-center justify-content-center mr-3 rounded-circle')
        .append($('<i>').addClass('material-icons').attr('aria-hidden','true').text('more_vert')),
        $('<h1>').text('Alumnes / Generar factura abans de pagar'));
    const alert = $('<div>').addClass('alert alert-danger mt-3').attr('role','alert')
        .append($('<h2>').addClass('h5').text('No es pot obrir l’apartat' + (status ? ' · HTTP ' + status : '')),
            $('<p>').text(message));
    if (reference) alert.append($('<p>').text('Referència: ' + reference));
    alert.append($('<a>').addClass('btn btn-outline-danger')
        .attr('href', status === 401 ? '/' : urlPagina)
        .text(status === 401 ? 'Inicia sessió' : 'Recarrega'));
    $('.mainpanel').empty().append($('<div>').addClass('p-3').append(heading, alert));
}

requestMain.done(function(message) {
    try {
        const fragment = $('<div>').append($.parseHTML(message, document, false));
        // A 200 containing a login or incomplete/old response is not a workspace.
        const required = ['content-page', 'genera-factura-pas-1', 'genera-factura-pas-2',
            'genera-factura-pas-3', 'dni', 'cercar-alumne', 'entitat-dispo',
            'modalLoading', 'modalErrors', 'modalSuccess'];
        if (!required.every(id => fragment.find('#' + id).length === 1)) {
            showUc004InitialLoadError(null, 'invalid_view');
            return;
        }
        $('.mainpanel').empty().append(fragment.contents());
        setupUc004Workspace();
        initializeSecureUc004();
    } catch (error) {
        showUc004InitialLoadError(null, 'invalid_view');
        return;
    }

    $(window).click(function() {
        $('.select .select-list').hide();
        $('.select').find("i").removeClass("fa-angle-up").addClass("fa-angle-down");
    });

    $('#content-page').on('focus', '.form-control', function() {
        $(this).parent().removeClass('element-cercat-marcat');
    });

    $('#content-page').on('blur', '.form-control', function() {
        if ($(this).val().trim() === '') {
            $(this).removeClass('element-cercat-marcat');
        } else {
            $(this).addClass('element-cercat-marcat');
        }
    });

    $("#content-page .select").click(function(e) {
        e.stopPropagation();
        var list = $(this).find("ul");
        var triangle = $(this).find("i");
        e.preventDefault();
        list.toggle();

        if (list.is(":hidden")) {
            triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
        } else {
            triangle.removeClass("fa-angle-down").addClass("fa-angle-up");
        }
    });

    $("#content-page .select").on("click", "li", function(e) {
        if ($(this).closest('#entitat-dispo').length && (uc004ContactPending || uc004ContactBusy || uc004ContactDirty)) {
            e.preventDefault(); e.stopPropagation();
            showUc004Error('Desa o descarta els canvis del responsable abans de canviar d’entitat.');
            return;
        }
        var text = $(this).text();
        var element = $(this).parent().prev();
        var list = $(this).closest("ul");
        var triangle = $(this).parent().next();

        e.preventDefault();
        e.stopPropagation();

        element.text(text);
        list.hide();
        triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
        $(this).parent().parent().prev().addClass('active');

        if ($(this).parent().parent().attr('id') === 'entitat-dispo') {
            $('#uc069-billing-province').val('');
            $('#uc069-billing-country').val('ES');
            $('#uc069-billing-id-type').val('NIF');
            $('#uc069-billing-id-country').val('');
            $('#uc069-billing-document').val('');
            uc004EntityId = parseInt($(this).attr('data-entity-id'), 10) || 0;
            invalidateUc004Preview();
            loadUc004Contact();

            if (uc004EntityId > 0 && selectedInscriptionIds().length > 0) {
                refreshUc004Preview(false);
            }
        }
    });

    $("#genera-factura-pas-1").keyup(function(evObject) {
        if (evObject.keyCode === 13) {
            $('#cercar-alumne').click();
        }
    });

    $('#cercar-alumne').on('click', function() {
        var dni = $('#dni').val().trim();

        if (dni === '') {
            showUc004Error("Omple el NIF/NIE per poder fer la cerca.");
            return;
        }

        $.ajax({
            url: path + "alumnes/mostrarInformacioInscripcio_generaFactura.php",
            method: "GET",
            data: { dni: dni },
            dataType: "html"
        }).done(function(res) {
            $('#resultats-cerca').off();
            $('#insc-rel-fact-rel').off();

            if (String(res).toLowerCase().includes("error")) {
                showUc004Error("Hi ha hagut un error a l'hora de mostrar la informació de la inscripció.");
                return;
            }

            $('#resultats-cerca').html(res).show();

            $('#resultats-cerca').on('click', '.add-inscripcio', function() {
                addSelectedInscription($(this));
            });

            $('#insc-rel-fact-rel').on('click', '.remove-inscripcio', function() {
                removeSelectedInscription($(this));
            });
        }).fail(function(jqXHR, textStatus, errorThrown) {
            errorFunction(
                jqXHR,
                textStatus,
                errorThrown,
                "Hi ha hagut algun error a l'hora de fer la consulta: "
            );
        });
    });

    $('#genera-factura-pas-1').on('click', '#continue-pas-2', function() {
        if (!tePermisEdicio) {
            mostrarModalNoTensPermisos();
            return;
        }

        idsInsc = selectedInscriptionIds();

        if (idsInsc.length === 0) {
            showUc004Error("No s'ha seleccionat cap inscripció.");
            return;
        }

        invalidateUc004Preview();
        clearUc004PreviewFields();

        $('#genera-factura-pas-1').fadeOut('fast', function() {
            $('#genera-factura-pas-2').fadeIn('fast');
            uc004SetStep(2);
        });
    });

    $('#uc069-billing-country').on('input change', function() {
        $('#uc069-billing-id-type').val(uc069RecipientFields().billing_country === 'ES' ? 'NIF' : '');
        $('#uc069-billing-id-country').val('');
        $('#uc069-billing-document').val('');
        invalidateUc004Preview();
    });
    $('#uc069-billing-id-type').on('change', function() {
        if ($(this).val() === 'NIF') $('#uc069-billing-id-country').val('');
        // Type changes require a new explicit document declaration.
        $('#uc069-billing-document').val('');
        invalidateUc004Preview();
    });
    $('#observacions, #uc069-billing-province, #uc069-billing-country, #uc069-billing-id-type, #uc069-billing-id-country, #uc069-billing-document').on('input', function() {
        invalidateUc004Preview();
        clearUc004PreviewFields();
    });
    $('#observacions, #uc069-billing-province, #uc069-billing-country, #uc069-billing-id-type, #uc069-billing-id-country, #uc069-billing-document').on('change blur', function() {
        if (uc004EntityId > 0 && selectedInscriptionIds().length > 0) {
            refreshUc004Preview(true);
        } else {
            invalidateUc004Preview();
        }
    });

    $('#genera-factura-pas-2').on('change', '#uc004-e-fact', function() {
        invalidateUc004Preview();
        clearUc004PreviewFields();
        if (uc004EntityId > 0 && selectedInscriptionIds().length > 0) {
            refreshUc004Preview(false);
        }
    });

    $('#genera-factura-pas-2').on('click', '#continue-pas-3', function() {
        if (!tePermisEdicio) {
            mostrarModalNoTensPermisos();
            return;
        }

        idsInsc = selectedInscriptionIds();

        if (idsInsc.length === 0) {
            showUc004Error("No hi ha inscripcions seleccionades.");
            return;
        }

        if (uc004EntityId <= 0) {
            showUc004Error("Selecciona una entitat amb identificador intern vàlid.");
            return;
        }

        if (uc004ContactDirty || uc004ContactPending || uc004ContactBusy) {
            showUc004Error('Completa o descarta l’edició del responsable abans d’emetre.');
            return;
        }
        var observations = $('#observacions').val().trim();
        var province = uc069DeclaredProvince();
        var electronicFlag = uc004ElectronicFlag();

        if (
            uc004Fingerprint === ''
            || uc004Preview === null
            || observations !== uc004PreviewObservations
            || province !== uc004PreviewProvince
            || electronicFlag !== uc004PreviewElectronicFlag
            || JSON.stringify(uc069RecipientFields()) !== uc004PreviewRecipient
        ) {
            refreshUc004Preview(true);
            return;
        }

        // UC-069: an operator must consciously accept the exact visible
        // server preview before requesting an irreversible fiscal issuance.
        if (!$('#uc069-accept-fiscal-preview').is(':checked')) {
            showUc004Error('Revisa i confirma les dades fiscals i les línies abans de generar la factura.');
            return;
        }

        if (!uc004MailChoice) {
            showUc004Error('Tria el destinatari o confirma que no vols enviar correu.');
            return;
        }
        secureUc004Request(Object.assign({
            action: 'confirm',
            mail_review: true,
            delivery: uc004MailChoice,
            confirmed_fiscal_snapshot: true,
            inscription_ids: idsInsc,
            entity_id: uc004EntityId,
            expected_fingerprint: uc004Fingerprint,
            e_fact: electronicFlag,
            observations: observations
        }, uc069RecipientFields(), province === '' ? {} : { billing_province: province })).done(function(response) {
            if (!response || response.ok !== true) {
                showUc004Error(
                    response && response.error
                        ? response.error
                        : "No s'ha pogut emetre la factura SIF."
                );
                return;
            }

            if (response.contract_version !== 'UC004-V4' || response.e_fact !== electronicFlag || response.emesa_abans_cobrament !== 1) {
                invalidateUc004Preview();
                showUc004Error('Resposta d’emissió no conciliada. Revisa la factura existent abans de reintentar.');
                return;
            }
            renderUc004IssuedInvoice(response);
            startUc004DocumentTracking(String(response.uuid_factura || ''));
            $('#genera-factura-pas-2').fadeOut('fast', function() {
                $('#genera-factura-pas-3').fadeIn('fast');
                uc004SetStep(3);
            });

            afegirHeaderModalSuccess("Factura SIF creada!");
            afegirTextModalSuccess(
                "S'ha emès la factura " + String(response.num_visible || '') +
                " i queda pendent de cobrament." + (response.mail_delivery?.status==='QUEUED' ? ' Correu reservat, pendent de lliurament.' : ' Sense enviament de correu.')
            );
            mostrarModalSuccess();
        }).fail(function(jqXHR) {
            if (jqXHR.status === 409) {
                invalidateUc004Preview();
                showUc004Error(
                    "Les dades han canviat o una altra operació ja cobreix alguna inscripció. " +
                    "Genera un nou preview abans de confirmar."
                );
                refreshUc004Preview(false);
                return;
            }

            if (jqXHR.status === 401 || jqXHR.status === 403) {
                showUc004Error("No tens autorització per emetre aquesta factura.");
                return;
            }

            var message = jqXHR.responseJSON && jqXHR.responseJSON.error
                ? jqXHR.responseJSON.error
                : "No s'ha pogut emetre la factura SIF.";
            showUc004Error(message);
        });
    });
});

requestMain.fail(function(jqXHR, textStatus) {
    showUc004InitialLoadError(jqXHR, textStatus);
});

function uc004SetStep(step) {
    $('#uc004-steps span').removeAttr('aria-current');
    $('#uc004-steps [data-step="'+step+'"]').attr('aria-current','step');
}

function setupUc004Workspace() {
    const content=$('#content-page').addClass('uc004-workspace');
    const nav=$('<nav>').attr({id:'uc004-steps','aria-label':'Passos de la factura'});
    ['Inscripcions','Dades i previsualització','Factura emesa'].forEach((label,index)=>{
        nav.append($('<span>').attr('data-step',index+1).text((index+1)+' · '+label));
    });
    content.prepend(nav);
    uc004SetStep(1);
    $('#genera-factura-pas-1,#genera-factura-pas-2,#genera-factura-pas-3').addClass('uc004-panel');
    const panel=$('<section>').attr('id','uc004-contact-panel').addClass('uc004-subsection');
    panel.append($('<h3>').text('Persona responsable de l’entitat'),
        $('<p>').addClass('uc004-note').text('Contacte per a les comunicacions. El destinatari fiscal continua sent l’entitat.'));
    const grid=$('<div>').addClass('uc004-grid');
    [['name','Nom','text'],['surname','Cognoms','text'],['email','Correu electrònic','email']].forEach(([key,label,type])=>{
        grid.append($('<label>').text(label).append($('<input>').attr({id:'uc004-contact-'+key,type, maxlength:150, required:true}).prop('disabled',true)));
    });
    panel.append(grid);
    panel.append($('<div>').addClass('uc004-actions').append(
        $('<button>').attr({type:'button',id:'uc004-contact-save'}).addClass('uc004-button').text('Desa el responsable a l’entitat').prop('disabled',true),
        $('<button>').attr({type:'button',id:'uc004-contact-discard'}).addClass('uc004-button uc004-outline').text('Descarta els canvis').prop('disabled',true),
        $('<button>').attr({type:'button',id:'uc004-contact-recover'}).addClass('uc004-button uc004-outline').text('Comprova el desament').prop('disabled',true)));
    panel.append($('<p>').attr({id:'uc004-contact-status',role:'status','aria-live':'polite'}).addClass('uc004-note').text('Selecciona una entitat.'));
    const entity=$('#entitat-dispo').closest('.apartat');
    if(entity.length) entity.after(panel); else $('#genera-factura-pas-2 .card-body').prepend(panel);
    panel.on('input','input',function(){
        uc004ContactDirty=JSON.stringify(uc004ContactValues())!==JSON.stringify(uc004ContactOriginal);
        invalidateUc004Preview();
        updateUc004ContactControls();
        if (!uc004ContactDirty) refreshUc004Preview(false);
    });
    panel.on('click','#uc004-contact-save',saveUc004Contact);
    panel.on('click','#uc004-contact-recover',recoverUc004Contact);
    panel.on('click','#uc004-contact-discard',function(){
        if(uc004ContactPending || uc004ContactBusy) return;
        applyUc004Contact({entity_id:uc004ContactEntity,revision:uc004ContactRevision,contact:uc004ContactOriginal});
        invalidateUc004Preview();
        refreshUc004Preview(false);
    });
}

function uc004ContactValues(){
    const out={};
    for (const key of ['name','surname','email']) out[key]=String($('#uc004-contact-'+key).val()||'').trim();
    return out;
}
function updateUc004ContactControls(){
    const available=uc004ContactRevision!=='' && uc004ContactEntity===uc004EntityId;
    $('#uc004-contact-panel input').prop('disabled',!available || uc004ContactBusy || !!uc004ContactPending);
    $('#uc004-contact-save').prop('disabled',!available || uc004ContactBusy || (!uc004ContactDirty && !uc004ContactPending))
        .text(uc004ContactPending?'Reintenta la mateixa comanda':'Desa el responsable a l’entitat');
    $('#uc004-contact-recover').prop('disabled',!uc004ContactPending || uc004ContactBusy);
    $('#uc004-contact-discard').prop('disabled',!available || !uc004ContactDirty || uc004ContactBusy || !!uc004ContactPending);
    $('#continue-pas-3').prop('disabled',uc004ContactBusy || uc004ContactDirty || !!uc004ContactPending);
}
function applyUc004Contact(response){
    if(response.entity_id!==uc004EntityId || !/^[a-f0-9]{64}$/.test(String(response.revision||''))) throw new Error('Revisió de l’entitat no vàlida');
    const contact=response.contact||{};
    uc004ContactEntity=response.entity_id;
    uc004ContactRevision=response.revision;
    uc004ContactOriginal={name:String(contact.name||''),surname:String(contact.surname||''),email:String(contact.email||'')};
    for (const key of ['name','surname','email']) $('#uc004-contact-'+key).val(uc004ContactOriginal[key]);
    uc004ContactDirty=false;
    updateUc004ContactControls();
}
function loadUc004Contact(){
    uc004ContactRevision=''; uc004ContactEntity=0; uc004ContactOriginal=null; uc004ContactDirty=false;
    const entity=uc004EntityId, generation=++uc004ContactGeneration;
    for (const key of ['name','surname','email']) $('#uc004-contact-'+key).val('');
    if(!entity){updateUc004ContactControls();return;}
    uc004ContactBusy=true; updateUc004ContactControls();
    $('#uc004-contact-status').text('Carregant la fitxa de l’entitat…');
    secureUc004Request({action:'contact_detail',entity_id:entity}).done(function(response){
        if(generation!==uc004ContactGeneration||entity!==uc004EntityId)return;
        try{
            if(response.ok!==true||response.status!=='CONTACT_DETAIL')throw new Error('Resposta no vàlida');
            applyUc004Contact(response);
            $('#uc004-contact-status').text('Els canvis desats s’aplicaran també a futures factures.');
        }catch(error){$('#uc004-contact-status').text(error.message);}
    }).fail(function(jqXHR){
        if(generation!==uc004ContactGeneration)return;
        $('#uc004-contact-status').text(jqXHR.status===403||jqXHR.status===503
            ? 'Edició no disponible. Cal el permís i la configuració de manteniment d’entitats de Factura manual.'
            : String(jqXHR.responseJSON?.error||'No s’ha pogut carregar la fitxa. Revisa el responsable abans d’emetre.'));
    }).always(function(){
        if(generation!==uc004ContactGeneration)return;
        uc004ContactBusy=false; updateUc004ContactControls();
        if(!uc004ContactRevision && uc004Preview) renderUc004Preview(uc004Preview);
    });
}
function recoverUc004Contact(){
    if(!uc004ContactPending||uc004ContactBusy)return;
    const entity=uc004ContactPending.entity_id;
    uc004ContactBusy=true; updateUc004ContactControls();
    secureUc004Request({action:'contact_detail',entity_id:entity}).done(function(response){
        try{
            if(response.ok!==true||response.status!=='CONTACT_DETAIL')throw new Error('Resultat no conciliat.');
            applyUc004Contact(response);
            uc004ContactPending=null;
            $('#uc004-contact-status').text('Fitxa actual recarregada. Comprova les dades desades.');
        }catch(error){$('#uc004-contact-status').text(error.message);}
    }).fail(function(jqXHR){
        $('#uc004-contact-status').text(String(jqXHR.responseJSON?.error||'No s’ha pogut conciliar el resultat.')+' Conserva la comanda original.');
    }).always(function(){
        uc004ContactBusy=false; updateUc004ContactControls();
        if(!uc004ContactPending)refreshUc004Preview(false);
    });
}
function saveUc004Contact(){
    if(uc004ContactBusy||uc004ContactEntity!==uc004EntityId||!uc004ContactRevision)return;
    if(!uc004ContactPending){
        for(const key of ['name','surname','email']){
            const input=document.getElementById('uc004-contact-'+key);
            if(!input.checkValidity()||!input.value.trim()){input.reportValidity();return;}
        }
        if(!globalThis.crypto?.randomUUID){showUc004Error('No es pot generar una comanda segura.');return;}
        uc004ContactPending={action:'contact_save',entity_id:uc004ContactEntity,
            command_id:globalThis.crypto.randomUUID(),expected_revision:uc004ContactRevision,contact:uc004ContactValues()};
    }
    uc004ContactBusy=true; invalidateUc004Preview(); updateUc004ContactControls();
    $('#uc004-contact-status').text('Desant el responsable…');
    secureUc004Request(uc004ContactPending).done(function(response){
        try{
            if(response.ok!==true||response.status!=='CONTACT_SAVED') throw new Error('Resposta no conciliada.');
            applyUc004Contact(response);
            uc004ContactPending=null;
            $('#uc004-contact-status').text('Responsable desat a la fitxa. Revisa la nova previsualització.');
        }catch(error){$('#uc004-contact-status').text(error.message+' Recupera la mateixa comanda.');}
    }).fail(function(jqXHR){
        $('#uc004-contact-status').text(String(jqXHR.responseJSON?.error||'Resultat no confirmat.')+' Reintenta la mateixa comanda; no en generis una altra.');
    }).always(function(){
        uc004ContactBusy=false; updateUc004ContactControls();
        if(!uc004ContactPending)refreshUc004Preview(false);
    });
}
function renderUc004MailPreview(response, wrapper){
    uc004MailChoice=null;
    const panel=$('<section>').addClass('uc004-mail-preview');
    panel.append($('<h3>').text('Previsualització del correu'));
    const drafts=response.mail_previews||{};
    const select=$('<select>').attr('id','uc004-mail-destination').addClass('form-control');
    select.append($('<option>').val('').text('Tria el destinatari'));
    const labels={CONTACT:'Responsable de l’entitat',GESTIO:'Gestió',NONE:'Emetre sense enviar correu'};
    for(const key of ['CONTACT','GESTIO','NONE']){
        if(drafts[key] && /^[a-f0-9]{64}$/.test(drafts[key].fingerprint||'')
            && (key==='NONE'||response.mail_delivery_available===true)){
            select.append($('<option>').val(key).text(labels[key]));
        }
    }
    const preview=$('<div>');
    select.on('change',function(){
        const key=String(select.val()||'');
        const mail=drafts[key];
        uc004MailChoice=null;
        preview.empty();
        if(!mail||!Object.hasOwn(labels,key))return;
        uc004MailChoice={destination:key,fingerprint:mail.fingerprint};
        if(key==='NONE'){preview.append($('<p>').text('No es reservarà cap correu.'));return;}
        preview.append($('<div>').append($('<strong>').text('A: '),$('<span>').text(String(mail.to||''))),
            $('<div>').append($('<strong>').text('Còpia d’arxiu: '),$('<span>').text(String(mail.copy||''))),
            $('<div>').append($('<strong>').text('Assumpte: '),$('<span>').text(String(mail.subject||''))),
            $('<div>').addClass('uc004-mail-body').text(String(mail.text||'')),
            $('<p>').addClass('uc004-note').text('Adjunt: factura.pdf · En confirmar l’emissió es reserva el correu, pendent del PDF.'));
    });
    if(response.mail_delivery_available!==true){
        panel.append($('<p>').addClass('uc004-note').text('Enviament no disponible; pots emetre sense correu.'));
        const sample=drafts.CONTACT||drafts.GESTIO;
        if(sample)panel.append($('<div>').append($('<strong>').text('Mostra sense enviament: '),$('<span>').text(String(sample.to||''))),
            $('<div>').append($('<strong>').text('Assumpte: '),$('<span>').text(String(sample.subject||''))),
            $('<div>').addClass('uc004-mail-body').text(String(sample.text||'')));
    }
    panel.append($('<label>').attr('for','uc004-mail-destination').text('Destinatari'),select,preview);
    if(response.mail_delivery_available!==true && drafts.NONE){select.val('NONE').trigger('change');}
    wrapper.append(panel);
}

function initializeSecureUc004() {
    setUc004AuthoritativeFields();

    var tokenRequest = $.ajax({
        url: path + "alumnes/sifFacturaAbansPagarToken.php",
        method: "GET",
        dataType: "json",
        cache: false
    });

    var entitiesRequest = $.ajax({
        url: path + "alumnes/sifFacturaAbansPagarEntitats.php",
        method: "GET",
        dataType: "json",
        cache: false
    });

    $.when(tokenRequest, entitiesRequest).done(function(tokenResult, entitiesResult) {
        var tokenResponse = tokenResult[0];
        var entitiesResponse = entitiesResult[0];

        if (!tokenResponse || tokenResponse.ok !== true || !tokenResponse.csrf_token) {
            disableUc004Mutation("No s'ha pogut iniciar la protecció CSRF.");
            return;
        }

        uc004CsrfToken = String(tokenResponse.csrf_token);
        // Server issues a token only after exact READ and EDIT checks.
        tePermisEdicio = true;

        if (!entitiesResponse || entitiesResponse.ok !== true) {
            disableUc004Mutation("No s'han pogut carregar les entitats autoritzades.");
            return;
        }

        populateUc004Entities(entitiesResponse.entities || []);
    }).fail(function(jqXHR) {
        if (jqXHR.status === 401 || jqXHR.status === 403) {
            disableUc004Mutation("No tens permisos d'edició per aquesta operació.");
            return;
        }

        disableUc004Mutation("No s'ha pogut inicialitzar el circuit segur de factura.");
    });
}

function uc069RecipientFields() {
    var recipient = { billing_country: String($('#uc069-billing-country').val() || '').trim().toUpperCase() };
    var type = String($('#uc069-billing-id-type').val() || '').trim().toUpperCase();
    var country = String($('#uc069-billing-id-country').val() || '').trim().toUpperCase();
    var document = String($('#uc069-billing-document').val() || '').trim();
    if (type !== '') recipient.billing_id_type = type;
    if (country !== '') recipient.billing_id_country = country;
    // Optional and explicitly operator-declared. Never copy a legacy ID
    // from the student's row or silently mutate the selected entity.
    if (document !== '') recipient.billing_document = document;
    return recipient;
}

function uc069DeclaredProvince() {
    return String($('#uc069-billing-province').val() || '').trim();
}

function uc004ElectronicFlag() {
    return $('#uc004-e-fact').is(':checked') ? 1 : 0;
}

function setUc004AuthoritativeFields() {
    if ($('#uc004-e-fact').length === 0) {
        var electronic = $('<label>').addClass('d-block mt-3').attr('for', 'uc004-e-fact');
        electronic.append($('<input>').attr({id: 'uc004-e-fact', type: 'checkbox'})
            .addClass('mr-2').prop('checked', false));
        electronic.append($('<span>').text('Es farà factura electrònica?'));
        $('#genera-factura-pas-2 .card-body').append(electronic);
    }
    // Keep the editable declaration outside the preview that is invalidated
    // on every input. Never fill it from another entity or a student's address.
    if ($('#uc069-billing-province').length === 0) {
        var declaration = $('<div>').addClass('form-group mt-3');
        declaration.append($('<label>').attr('for', 'uc069-billing-province')
            .text('Província fiscal de l’entitat (declarada per l’operador)'));
        declaration.append($('<input>').attr({
            id: 'uc069-billing-province', type: 'text',
            minlength: 2, maxlength: 100, autocomplete: 'off'
        }).addClass('form-control'));
        declaration.append($('<small>').text(
            'Indica la província fiscal i revisa una nova previsualització abans de confirmar.'
        ));
        $('#genera-factura-pas-2 .card-body').append(declaration);
    }
    if ($('#uc069-billing-country').length === 0) {
        var recipientFields = $('<div>').addClass('form-group mt-3');
        recipientFields.append($('<label>').attr('for', 'uc069-billing-country')
            .text('País fiscal de l’entitat (codi de dues lletres; ES per defecte)'));
        recipientFields.append($('<input>').attr({id: 'uc069-billing-country', type: 'text', maxlength: 2})
            .val('ES').addClass('form-control'));
        recipientFields.append($('<label>').attr('for', 'uc069-billing-id-type').text('Tipus d’identificació fiscal'));
        var documentType = $('<select>').attr('id', 'uc069-billing-id-type').addClass('form-control');
        documentType.append($('<option>').attr('value', '').text('Selecciona el tipus de document'));
        documentType.append($('<option>').attr('value', 'NIF').text('NIF espanyol'));
        ['02', '03', '04', '05', '06'].forEach(function(code) {
            documentType.append($('<option>').attr('value', code).text('Identificació AEAT ' + code + ' · pendent d’habilitació fiscal'));
        });
        recipientFields.append(documentType.val('NIF'));
        recipientFields.append($('<label>').attr('for', 'uc069-billing-id-country')
            .text('País del document estranger (no és el país del domicili)'));
        recipientFields.append($('<input>').attr({id: 'uc069-billing-id-country', type: 'text', maxlength: 2})
            .addClass('form-control'));
        recipientFields.append($('<label>').attr('for', 'uc069-billing-document')
            .text('Número de document fiscal (opcional, només si cal corregir-lo en aquesta factura)'));
        recipientFields.append($('<input>').attr({
            id: 'uc069-billing-document', type: 'text',
            maxlength: 20, autocomplete: 'off', spellcheck: false
        }).addClass('form-control'));
        recipientFields.append($('<small>').text(
            'La correcció és exclusiva d’aquesta factura; obliga a revisar una nova previsualització signada.'
        ));
        recipientFields.append($('<small>').text(
            'El país fiscal i el document de l’entitat són independents. Els identificadors estrangers resten pendents de validació fiscal.'
        ));
        $('#genera-factura-pas-2 .card-body').append(recipientFields);
    }
    $('#concepte1').prop('readonly', true).attr('aria-readonly', 'true');
    $('#preu').prop('readonly', true).attr('aria-readonly', 'true');
}

function populateUc004Entities(entities) {
    var list = $('#entitat-dispo .select-list');
    list.empty();

    entities.forEach(function(entity) {
        var id = parseInt(entity.id, 10);
        if (!Number.isInteger(id) || id <= 0) {
            return;
        }

        $('<li>')
            .addClass('border-bottom')
            .attr('data-entity-id', id)
            .append(
                $('<a>')
                    .attr('href', '#')
                    .text(entity.label || entity.name || ('Entitat ' + id))
            )
            .appendTo(list);
    });

    $('#entitat-dispo .element-selected').text('');
    uc004EntityId = 0;
    invalidateUc004Preview();
}

function addSelectedInscription(button) {
    var id = button.attr('id');
    var parts = String(id).split('-');
    var idInsc = parts.length > 2 ? parts[2] : '';

    if (!/^\d+$/.test(idInsc)) {
        showUc004Error("No s'ha pogut identificar la inscripció.");
        return;
    }

    var element = button.parent();
    var cells = "";

    while (element.prev().length > 0) {
        element = element.prev();
        var td = "<td>";
        if (element.attr('id')) {
            td = "<td ";
            if (
                element.attr('id').split('-')[0] === 'titol'
                || element.attr('id').split('-')[0] === 'hores'
            ) {
                td += "class='hide' ";
            }
            td += "id='" + element.attr('id') + "'>";
        }
        cells = td + element.html() + "</td>" + cells;
    }

    var row = "<tr>" + cells
        + "<td><i id='remove-insc-" + idInsc
        + "' class='material-icons remove-inscripcio'>remove_circle</i></td></tr>";

    if ($('#insc-rel-fact-rel').html().includes("table")) {
        $('#insc-rel-fact-rel table tbody').append(row);
    } else {
        var thead = button.parent().parent().parent().prev().html();
        $('#insc-rel-fact-rel').html(
            "<table class='table table-hover table-striped table-hover text-center'>"
            + "<thead>" + thead + "</thead><tbody>" + row + "</tbody></table>"
        );
    }

    button.addClass('no-disponible').removeClass('add-inscripcio');
    invalidateUc004Preview();

    afegirHeaderModalSuccess("Afegit!");
    afegirTextModalSuccess("La inscripció s'ha afegit correctament.");
    mostrarModalSuccess();
    setTimeout(function() {
        amagarModalSuccess();
    }, 1000);
}

function removeSelectedInscription(button) {
    var parts = String(button.attr('id')).split('-');
    var idInsc = parts.length > 2 ? parts[2] : '';

    button.parent().parent().remove();

    if ($('#insc-rel-fact-rel table tbody tr').length === 0) {
        $('#insc-rel-fact-rel').html(
            "<p>No hi ha inscripcions relacionades amb la factura a generar.</p>"
        );
    }

    if (/^\d+$/.test(idInsc)) {
        $('#add-insc-' + idInsc)
            .addClass('add-inscripcio')
            .removeClass('no-disponible');
    }

    idsInsc = selectedInscriptionIds();
    invalidateUc004Preview();
}

function selectedInscriptionIds() {
    var ids = [];
    var seen = {};

    $('#insc-rel-fact-rel .remove-inscripcio').each(function() {
        var parts = String($(this).attr('id') || '').split('-');
        var value = parts.length > 2 ? parts[2] : '';

        if (/^\d+$/.test(value)) {
            var id = parseInt(value, 10);
            if (id > 0 && !seen[id]) {
                seen[id] = true;
                ids.push(id);
            }
        }
    });

    ids.sort(function(a, b) { return a - b; });
    return ids;
}

function refreshUc004Preview(requireReviewAgain) {
    idsInsc = selectedInscriptionIds();

    if (idsInsc.length === 0 || uc004EntityId <= 0 || uc004ContactDirty || uc004ContactPending) {
        invalidateUc004Preview();
        return;
    }

    var observations = $('#observacions').val().trim();
    var requestIds = idsInsc.slice();
    var requestEntityId = uc004EntityId;
    var requestProvince = uc069DeclaredProvince();
    var requestRecipient = uc069RecipientFields();
    var requestElectronicFlag = uc004ElectronicFlag();

    // A new preview invalidates any prior operator acceptance immediately.
    // Sequence fencing also prevents late responses from restoring stale data.
    invalidateUc004Preview();
    clearUc004PreviewFields();
    var requestGeneration = uc004PreviewGeneration;

    secureUc004Request(Object.assign({
        action: 'preview',
        mail_review: true,
        inscription_ids: requestIds,
        entity_id: requestEntityId,
        e_fact: requestElectronicFlag,
        observations: observations
    }, requestRecipient, requestProvince === '' ? {} : { billing_province: requestProvince })).done(function(response) {
        if (requestGeneration !== uc004PreviewGeneration
            || requestEntityId !== uc004EntityId
            || requestProvince !== uc069DeclaredProvince()
            || requestElectronicFlag !== uc004ElectronicFlag()
            || JSON.stringify(requestRecipient) !== JSON.stringify(uc069RecipientFields())
            || observations !== $('#observacions').val().trim()
            || JSON.stringify(requestIds) !== JSON.stringify(selectedInscriptionIds())) {
            return;
        }
        if (!response || response.ok !== true) {
            invalidateUc004Preview();
            showUc004Error(
                response && response.error
                    ? response.error
                    : "No s'ha pogut preparar el preview SIF."
            );
            return;
        }

        // Never accept a mismatched server preview for another selection.
        var returnedIds = (response.selection || {}).ids || [];
        var returnedEntityId = Number((response.billing || {}).entity_id || 0);
        if (JSON.stringify(returnedIds) !== JSON.stringify(requestIds)
            || returnedEntityId !== requestEntityId
            || response.contract_version !== 'UC004-V4'
            || response.emesa_abans_cobrament !== 1
            || response.e_fact !== requestElectronicFlag
            || String((response.billing || {}).country || '') !== requestRecipient.billing_country
            || (response.context || {}).billing_country_source !== 'OPERATOR_DECLARED'
            || (requestRecipient.billing_id_type !== undefined
                && (response.billing || {}).id_type !== requestRecipient.billing_id_type)
            || (requestRecipient.billing_id_country !== undefined
                && (response.billing || {}).id_country !== requestRecipient.billing_id_country)
            || (requestRecipient.billing_document !== undefined
                && (String((response.billing || {}).nif || '') !== requestRecipient.billing_document
                    || (response.context || {}).billing_document_source !== 'OPERATOR_DECLARED'))
            || (requestProvince !== ''
                && (String((response.billing || {}).province || '').trim() !== requestProvince
                    || (response.context || {}).billing_province_source !== 'OPERATOR_DECLARED'))) {
            invalidateUc004Preview();
            showUc004Error('La previsualització no correspon a la selecció actual.');
            return;
        }

        uc004Preview = response;
        uc004Fingerprint = String(response.fingerprint || '');
        uc004PreviewObservations = observations;
        uc004PreviewProvince = requestProvince;
        uc004PreviewElectronicFlag = requestElectronicFlag;
        uc004PreviewRecipient = JSON.stringify(requestRecipient);

        if (!/^[a-f0-9]{64}$/.test(uc004Fingerprint)) {
            invalidateUc004Preview();
            showUc004Error("El SIF no ha retornat un fingerprint de preview vàlid.");
            return;
        }

        renderUc004Preview(response);

        if (requireReviewAgain) {
            afegirHeaderModalSuccess("Preview actualitzat");
            afegirTextModalSuccess(
                "Les dades s'han reconstruït des del servidor. Revisa-les i torna a prémer «Genera factura»."
            );
            mostrarModalSuccess();
        }
    }).fail(function(jqXHR) {
        if (requestGeneration !== uc004PreviewGeneration) {
            return; // Ignore a failure from an already superseded preview.
        }
        invalidateUc004Preview();

        if (jqXHR.status === 401 || jqXHR.status === 403) {
            showUc004Error("No tens autorització per preparar aquesta factura.");
            return;
        }

        var message = jqXHR.responseJSON && jqXHR.responseJSON.error
            ? jqXHR.responseJSON.error
            : "No s'ha pogut preparar el preview SIF.";
        showUc004Error(message);
    });
}

function renderUc004Preview(response) {
    var context = response.context || {};
    var totals = response.totals || {};
    var billing = response.billing || {};
    var lines = response.lines || [];

    setUc004FieldValue('#concepte1', context.legacy_concept1 || '');
    setUc004FieldValue('#preu', totals.total ? String(totals.total) + ' €' : '');

    if (!uc004ContactRevision && !uc004ContactBusy && !uc004ContactPending) {
        const responsible = billing.responsible || {};
        for (const key of ['name','surname','email']) $('#uc004-contact-'+key).val(responsible[key] || '');
    }
    var wrapper = $('#uc004-sif-preview-info');
    if (wrapper.length === 0) {
        wrapper = $('<div>')
            .attr('id', 'uc004-sif-preview-info')
            .addClass('uc004-paper');
        $('#genera-factura-pas-2 .card-body').append(wrapper);
    }

    wrapper.empty();
    wrapper.append($('<h3>').text('Previsualització de la factura'));
    wrapper.append($('<p>').addClass('uc004-note').text('Esborrany sense número fiscal.'));
    wrapper.append($('<div>').text('Factura abans de pagar · Factura electrònica: ' + (response.e_fact === 1 ? 'Sí' : 'No')));
    wrapper.append($('<div>').text(
        'Receptor fiscal: ' + String(billing.name || '') + ' · ' + String(billing.nif || '')
    ));
    wrapper.append($('<div>').text(
        'Domicili fiscal: ' + String(billing.address || '') + ', '
        + String(billing.cp || '') + ' ' + String(billing.city || '')
        + ' · ' + String(billing.province || '') + ' · ' + String(billing.country || '')
    ));
    wrapper.append($('<div>').text(
        'Contacte de lliurament (no és el receptor): ' + String(billing.email || 'No indicat')
    ));
    wrapper.append($('<div>').text(
        'Inscripcions: ' + String((response.selection || {}).count || idsInsc.length)
        + ' · Línies: ' + String(lines.length)
        + ' · Total: ' + String(totals.total || '') + ' €'
        + ' · Règim IVA: ' + String(totals.iva_regim || '')
        + (totals.exemption_reason ? ' · Exempció: ' + String(totals.exemption_reason) : '')
    ));
    var fiscalLines = $('<table>').addClass('uc004-lines');
    fiscalLines.append($('<thead>').append($('<tr>').append($('<th>').text('Concepte'),$('<th>').text('Import'))));
    var lineBody=$('<tbody>');
    lines.forEach(function(line) {
        lineBody.append($('<tr>').append($('<td>').text(String(line.concept || '') + ' · ' + String(line.detail || '')),
            $('<td>').text(String(line.total || '') + ' €')));
    });
    fiscalLines.append(lineBody);
    wrapper.append(fiscalLines);
    wrapper.append($('<p>').addClass('uc004-total').text('Total: '+String(totals.total || '')+' €'));
    // An operator may review an incomplete preview, but must never
    // confirm a fiscal invoice whose ES recipient lacks province/postcode.
    // The signed-client transport remains a separate dependency (#852).
    // A displayed value is never an authorization to guess its provenance.
    wrapper.append($('<div>').text('Identificació fiscal: '
        + String(billing.id_type || (billing.country === 'ES' ? 'NIF' : 'Pendent'))
        + (billing.id_country ? ' · País del document: ' + String(billing.id_country) : '')));
    var fiscalPreviewIncomplete = response.fiscal_confirmation_ready === false
        || context.billing_country_source !== 'OPERATOR_DECLARED'
        || (String(billing.country || '').toUpperCase() !== 'ES' && !billing.id_type)
        || !String(billing.name || '').trim()
        || !String(billing.nif || '').trim()
        || !String(billing.address || '').trim()
        || !String(billing.city || '').trim()
        || !String(billing.country || '').trim()
        || (String(billing.country || '').trim().toUpperCase() === 'ES'
            && (!String(billing.cp || '').trim()
                || !String(billing.province || '').trim()));
    if (response.fiscal_confirmation_error && response.fiscal_confirmation_error.message) {
        wrapper.append($('<div>').addClass('alert alert-warning mt-2')
            .text(response.fiscal_confirmation_error.code === 409
                ? 'La identificació fiscal requereix revisió abans de poder emetre.'
                : (response.fiscal_confirmation_error.code === 403
                    ? 'Cal un operador autoritzat per confirmar aquesta factura.'
                    : 'Completa i confirma les dades fiscals del receptor abans d’emetre.')));
    }
    if (fiscalPreviewIncomplete) {
        wrapper.append(
            $('<div>')
                .addClass('alert alert-danger mt-2')
                .text('Falten dades fiscals confirmades del receptor. '
                    + 'Per a ES són necessaris el codi postal i la província. '
                    + 'No es pot emetre fins a obtenir una nova previsualització completa.')
        );
    }
    wrapper.append($('<div>').text(
        'Versió de la previsualització: ' + uc004Fingerprint.substring(0, 16) + '…'
    ));
    var consent = $('<label>').addClass('d-block mt-3');
    consent.append(
        $('<input>').attr({
            type: 'checkbox',
            id: 'uc069-accept-fiscal-preview'
        }).addClass('mr-2').prop('disabled', fiscalPreviewIncomplete)
    );
    consent.append($('<span>').text(
        'He revisat el receptor, el domicili fiscal, els conceptes i els imports. '
        + 'Confirmo aquestes dades per emetre la factura real abans de cobrar.'
    ));
    renderUc004MailPreview(response, wrapper);
    wrapper.append(consent);
}

function renderUc004IssuedInvoice(response) {
    var body = $('#genera-factura-pas-3 .card-body');
    var footer = $('#genera-factura-pas-3 .card-footer');

    body.empty();
    footer.empty().hide();

    var wrapper = $('<div>').addClass('uc004-sif-issued');
    wrapper.append(
        $('<div>')
            .addClass('alert alert-success')
            .text(
                'Factura SIF emesa. El cobrament continua pendent i es registrarà sobre el mateix UUID.'
            )
    );

    var list = $('<dl>').addClass('row');
    appendUc004Definition(list, 'Número', response.num_visible || '');
    appendUc004Definition(list, 'UUID', response.uuid_factura || '');
    appendUc004Definition(list, 'Reutilitzada', response.idempotency_reused ? 'Sí' : 'No');
    appendUc004Definition(list, 'Cobrament', 'PENDING');
    appendUc004Definition(list, 'Factura electrònica', response.e_fact === 1 ? 'Sí' : 'No');
    appendUc004Definition(
        list,
        'Receptor',
        response.billing
            ? String(response.billing.name || '') + ' · ' + String(response.billing.nif || '')
            : ''
    );
    appendUc004Definition(
        list,
        'Inscripcions',
        response.selection && response.selection.ids
            ? response.selection.ids.join(', ')
            : idsInsc.join(', ')
    );

    wrapper.append(list);

    var documentControls = $('<div>')
        .attr('id', 'uc004-document-controls')
        .addClass('alert alert-secondary mt-3');

    documentControls.append(
        $('<span>')
            .attr('id', 'uc004-document-status')
            .text('Document: ' + String(response.document_status || 'PENDING'))
    );

    documentControls.append(
        $('<button>')
            .attr('type', 'button')
            .attr('id', 'uc004-download-document')
            .addClass('btn btn-sm btn-outline-primary ml-3')
            .text('Descarrega PDF fiscal')
            .hide()
            .on('click', function() {
                var documentId = parseInt($(this).attr('data-document-id'), 10) || 0;
                if (documentId > 0 && uc004IssuedUuid !== '') {
                    downloadUc004Document(uc004IssuedUuid, documentId);
                }
            })
    );

    wrapper.append(documentControls);
    wrapper.append(
        $('<p>')
            .addClass('text-muted')
            .text(
                'El PDF fiscal s\'ha encolat de manera idempotent i es servirà pel circuit de documents per UUID; '
                + 'aquesta pantalla consulta el seu estat sense reemetre la factura i només habilita la descàrrega quan el document és READY.'
            )
    );

    body.append(wrapper);
}

function startUc004DocumentTracking(uuidFactura) {
    stopUc004DocumentTracking();
    if (uc004DocumentDownloadController !== null) {
        uc004DocumentDownloadController.abort();
        uc004DocumentDownloadController = null;
    }
    uc004IssuedUuid = '';

    var uuid = String(uuidFactura || '').toLowerCase().trim();
    if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(uuid)) {
        $('#uc004-document-status').text('Document: estat no disponible');
        return;
    }

    uc004IssuedUuid = uuid;
    uc004DocumentPollAttempts = 0;
    $('#uc004-download-document').hide().removeAttr('data-document-id');
    refreshUc004DocumentStatus();
}

function stopUc004DocumentTracking() {
    uc004DocumentPollGeneration += 1;
    if (uc004DocumentPollTimer !== null) {
        window.clearTimeout(uc004DocumentPollTimer);
        uc004DocumentPollTimer = null;
    }
    if (uc004DocumentPollController !== null) {
        uc004DocumentPollController.abort();
        uc004DocumentPollController = null;
    }
}

function uc004DocumentTrackingIsCurrent(uuid, generation) {
    return uuid !== ''
        && uuid === uc004IssuedUuid
        && generation === uc004DocumentPollGeneration
        && document.getElementById('uc004-document-status') !== null;
}

function scheduleUc004DocumentStatusRefresh(uuid, generation) {
    if (!uc004DocumentTrackingIsCurrent(uuid, generation)) {
        return;
    }
    if (uc004DocumentPollTimer !== null) {
        window.clearTimeout(uc004DocumentPollTimer);
    }
    if (uc004DocumentPollAttempts >= UC004_DOCUMENT_POLL_MAX_ATTEMPTS) {
        $('#uc004-document-status').text(
            'Document: encara no disponible. Torna a consultar la factura més endavant.'
        );
        return;
    }
    uc004DocumentPollTimer = window.setTimeout(function() {
        if (uc004DocumentTrackingIsCurrent(uuid, generation)) {
            refreshUc004DocumentStatus();
        }
    }, UC004_DOCUMENT_POLL_DELAY_MS);
}

function refreshUc004DocumentStatus() {
    if (uc004IssuedUuid === '' || !/^[a-f0-9]{64}$/.test(uc004CsrfToken)
        || document.getElementById('uc004-document-status') === null) {
        return;
    }

    var uuid = uc004IssuedUuid;
    var generation = uc004DocumentPollGeneration;
    if (uc004DocumentPollController !== null) {
        uc004DocumentPollController.abort();
    }
    var controller = new AbortController();
    uc004DocumentPollController = controller;
    uc004DocumentPollAttempts += 1;

    fetch(path + "alumnes/sifFacturaAbansPagarDocument.php", {
        method: 'POST',
        credentials: 'same-origin',
        signal: controller.signal,
        headers: {
            'Content-Type': 'application/json; charset=utf-8',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': uc004CsrfToken
        },
        body: JSON.stringify({
            action: 'status',
            uuid_factura: uuid
        })
    }).then(function(response) {
        if (!response.ok) {
            throw new Error('UC004_HTTP_' + response.status);
        }
        return response.json();
    }).then(function(response) {
        if (!uc004DocumentTrackingIsCurrent(uuid, generation)) {
            return;
        }
        if (!response || response.ok !== true
            || String(response.uuid_factura || '').toLowerCase() !== uuid) {
            $('#uc004-document-status').text('Document: resposta no vàlida');
            $('#uc004-download-document').hide().removeAttr('data-document-id');
            stopUc004DocumentTracking();
            return;
        }

        var status = String(response.document_status || 'PENDING').toUpperCase();
        $('#uc004-document-status').text('Document: ' + status);
        var documentId = Number(response.document_id);
        if (status === 'READY' && response.download_available === true
            && Number.isSafeInteger(documentId) && documentId > 0) {
            $('#uc004-download-document')
                .attr('data-document-id', documentId)
                .show();
            stopUc004DocumentTracking();
            return;
        }

        $('#uc004-download-document').hide().removeAttr('data-document-id');
        if (status === 'ERROR' || status === 'FAILED' || status === 'CANCELLED') {
            stopUc004DocumentTracking();
            return;
        }
        scheduleUc004DocumentStatusRefresh(uuid, generation);
    }).catch(function(error) {
        if (error && error.name === 'AbortError') {
            return;
        }
        if (!uc004DocumentTrackingIsCurrent(uuid, generation)) {
            return;
        }
        $('#uc004-download-document').hide().removeAttr('data-document-id');
        if (error && /^UC004_HTTP_(401|403|404|409)$/.test(String(error.message || ''))) {
            $('#uc004-document-status').text('Document: consulta no autoritzada o no disponible');
            stopUc004DocumentTracking();
            return;
        }
        $('#uc004-document-status').text('Document: no s\'ha pogut consultar ara mateix');
        scheduleUc004DocumentStatusRefresh(uuid, generation);
    }).finally(function() {
        if (uc004DocumentPollController === controller) {
            uc004DocumentPollController = null;
        }
    });
}

function downloadUc004Document(uuidFactura, documentId) {
    var uuid = String(uuidFactura || '').toLowerCase().trim();
    if (uuid === '' || uuid !== uc004IssuedUuid
        || !Number.isSafeInteger(documentId) || documentId <= 0) {
        return;
    }
    if (uc004DocumentDownloadController !== null) {
        uc004DocumentDownloadController.abort();
    }
    var controller = new AbortController();
    uc004DocumentDownloadController = controller;
    fetch(path + "alumnes/sifFacturaAbansPagarDocument.php", {
        method: 'POST',
        credentials: 'same-origin',
        signal: controller.signal,
        headers: {
            'Content-Type': 'application/json; charset=utf-8',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': uc004CsrfToken
        },
        body: JSON.stringify({
            action: 'download',
            uuid_factura: uuid,
            document_id: documentId
        })
    }).then(function(response) {
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }
        var serverUuid = String(response.headers.get('X-SIF-Invoice-UUID') || '').toLowerCase();
        var contentType = String(response.headers.get('Content-Type') || '').toLowerCase();
        if (serverUuid !== uuid || !contentType.startsWith('application/pdf')) {
            throw new Error('El servidor no ha retornat el PDF de la factura sol·licitada');
        }

        var disposition = response.headers.get('Content-Disposition') || '';
        var filename = 'factura-' + documentId + '.pdf';
        var match = disposition.match(/filename="?([^";]+)"?/i);
        if (match && match[1]) {
            var safeName = String(match[1]).replace(/[^A-Za-z0-9._-]/g, '-').slice(0, 160);
            if (safeName.toLowerCase().endsWith('.pdf')) {
                filename = safeName;
            }
        }
        return response.blob().then(function(blob) {
            return { blob: blob, filename: filename };
        });
    }).then(function(download) {
        if (uc004IssuedUuid !== uuid || controller.signal.aborted) {
            return;
        }
        var url = window.URL.createObjectURL(download.blob);
        var link = document.createElement('a');
        link.href = url;
        link.download = download.filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(function() {
            window.URL.revokeObjectURL(url);
        }, 1000);
    }).catch(function(error) {
        if (!error || error.name !== 'AbortError') {
            showUc004Error('No s\'ha pogut descarregar el document fiscal.');
        }
    }).finally(function() {
        if (uc004DocumentDownloadController === controller) {
            uc004DocumentDownloadController = null;
        }
    });
}

window.addEventListener('pagehide', function() {
    stopUc004DocumentTracking();
    if (uc004DocumentDownloadController !== null) {
        uc004DocumentDownloadController.abort();
        uc004DocumentDownloadController = null;
    }
});

function appendUc004Definition(list, label, value) {
    if (value === undefined || value === null || String(value) === '') {
        return;
    }

    list.append($('<dt>').addClass('col-sm-4').text(label));
    list.append($('<dd>').addClass('col-sm-8').text(String(value)));
}

function secureUc004Request(payload) {
    if (!/^[a-f0-9]{64}$/.test(uc004CsrfToken)) {
        return $.Deferred()
            .reject({
                status: 403,
                responseJSON: { error: 'CSRF no inicialitzat' }
            })
            .promise();
    }

    return $.ajax({
        url: path + "alumnes/sifFacturaAbansPagar.php",
        method: "POST",
        contentType: "application/json; charset=utf-8",
        dataType: "json",
        headers: {
            'X-CSRF-Token': uc004CsrfToken
        },
        data: JSON.stringify(payload)
    });
}

function invalidateUc004Preview() {
    uc004MailChoice=null;
    uc004PreviewGeneration++;
    uc004Fingerprint = '';
    uc004PreviewObservations = '';
    uc004PreviewProvince = '';
    uc004PreviewRecipient = '';
    uc004PreviewElectronicFlag = null;
    uc004Preview = null;
    $('#uc004-sif-preview-info').remove();
}

function clearUc004PreviewFields() {
    setUc004FieldValue('#concepte1', '');
    setUc004FieldValue('#preu', '');
}

function setUc004FieldValue(selector, value) {
    var field = $(selector);
    if (field.is('input, textarea')) {
        field.val(value);
    } else {
        field.text(value);
    }

    if (String(value).trim() !== '') {
        field.prev().addClass('active');
    }
}

function disableUc004Mutation(message) {
    $('#continue-pas-2, #continue-pas-3').prop('disabled', true).addClass('no-disponible');
    showUc004Error(message);
}

function showUc004Error(message) {
    afegirHeaderModalError("Alerta");
    afegirTextModalError(String(message));
    mostrarModalError();
}

