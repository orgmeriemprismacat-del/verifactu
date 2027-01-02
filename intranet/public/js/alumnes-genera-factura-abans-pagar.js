let urlPagina = '/alumnes/genera-factura-abans-pagar/';
let path = "/ajax/";
let idsInsc = [];
let uc004EntityId = 0;
let uc004Step = 1;
let uc004ProfileReady = false;
let uc004ProfileGeneration = 0;
let uc004ConfirmPending = false;
let uc004ConfirmUncertain = false;
let uc004CsrfToken = '';
let uc004Fingerprint = '';
let uc004PreviewGeneration = 0;
let uc004PreviewObservations = '';
let uc004PreviewAdditionalDetail = '';
let uc004PreviewProvince = '';
let uc004ProvinceBinding = null;
const uc004ProvincePostal = {value:''};
let uc004PreviewRecipient = '';
let uc004Preview = null;
let uc004GroupPricingCache = null;
let uc004CourseTextKey = null;
let uc004CourseUnitsEdited = false;
let uc004GroupDiscountEdited = false;
function uc004Developer() { return typeof document!=='undefined' && document.getElementById?.('uc004-workspace')?.dataset?.uc004Developer==='1'; }
function uc004LineState(message,kind='debug') { const field=$('#uc004-line-state'); field.text(message).prop('hidden',kind!=='error'&&!uc004Developer()).toggleClass('uc004-developer-alert',kind==='pending'&&uc004Developer()).toggleClass('uc004-developer-detail',kind==='debug'&&uc004Developer()).toggleClass('uc004-line-error',kind==='error'); }
let uc004DraftPdfUrl = null;
let uc004FreeLineSequence = 0;
let uc004MailChoice = null;
let uc004PreviewElectronicFlag = null;
let uc004IssuedUuid = '';
let uc004IssuedNumber = '';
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
const UC004_DOCUMENT_POLL_MAX_ATTEMPTS = 30;
const UC004_DOCUMENT_POLL_DELAY_MS = 10000;

let tePermisEdicio = false;
let uc004Requests = 0;
let uc004SearchPending = false;
let uc004LookupPending = false;
function mostrarModalLoading() { $('#modalLoading').prop('hidden', false); }
function amagarLoadingModal() { $('#modalLoading').prop('hidden', true); }
function uc004Dialog(id) {
    const dialog = document.getElementById(id);
    if (!dialog || dialog.open) return;
    document.querySelectorAll('#uc004-workspace dialog[open]').forEach(other => other.close());
    dialog.showModal();
}
function afegirHeaderModalError(message) { $('#modalErrors .modal-title').text(message); }
function afegirTextModalError(message) { $('#modalErrors .modal-body').text(message); }
function mostrarModalError() { uc004Dialog('modalErrors'); }
function afegirHeaderModalSuccess(message) { $('#modalSuccess .modal-title').text(message); }
function afegirTextModalSuccess(message) { $('#modalSuccess .modal-body').text(message); }
function mostrarModalSuccess() { uc004Dialog('modalSuccess'); }
function mostrarModalNoTensPermisos() { showUc004Error('No tens permisos d’edició per aquesta operació.'); }
function errorFunction(xhr, textStatus, errorThrown, prefix) {
    showUc004Error(prefix + uc004RequestFailure(xhr, textStatus));
}
function uc004RequestFailure(xhr, textStatus) {
    const status = Number(xhr && xhr.status) || 0;
    return status === 401 ? 'La sessió ha caducat. Torna a iniciar sessió.'
        : status === 403 ? 'No tens autorització per aquesta operació.'
        : textStatus === 'timeout' ? 'El servidor no ha respost dins del temps previst.'
        : 'No s’ha pogut completar la consulta' + (status ? ' (HTTP ' + status + ').' : '.');
}
function uc004Feedback(message) { $('#uc004-preview-status, #uc004-review-status').text(message); }

$(function() {
    const workspace = $('#uc004-workspace');
    if (workspace.length !== 1) return;
    const required = ['genera-factura-pas-1','genera-factura-pas-2','genera-factura-pas-3','genera-factura-pas-4','genera-factura-pas-5',
        'dni','cercar-alumne','entitat-dispo','modalLoading','modalErrors','modalSuccess'];
    if (!required.every(id => workspace.find('#' + id).length === 1)) {
        disableUc004Mutation('No s’ha pogut carregar el formulari. Recarrega la pàgina.');
        return;
    }
    const ownRequest = settings => /^\/ajax\/alumnes\/sifFacturaAbansPagar(?:Token|Entitats|Document)?\.php(?:\?|$)/.test(settings.url);
    $(document).on('ajaxSend.uc004', function(event, xhr, settings) {
        if (ownRequest(settings)) { uc004Requests++; mostrarModalLoading(); }
    }).on('ajaxComplete.uc004', function(event, xhr, settings) {
        if (ownRequest(settings) && --uc004Requests <= 0) { uc004Requests = 0; amagarLoadingModal(); }
    });
    try {
        setupUc004Workspace();
        initializeSecureUc004();
    } catch (error) {
        disableUc004Mutation('No s’ha pogut preparar el formulari. Recarrega la pàgina.');
        return;
    }

    $('#entitat-dispo').on('change', function() {
        if (uc004ContactPending || uc004ContactBusy || uc004ContactDirty) {
            $(this).val(uc004EntityId ? String(uc004EntityId) : '');
            showUc004Error('Desa o descarta els canvis del responsable abans de canviar d’entitat.');
            return;
        }
        $('#uc069-billing-province').val('');
        $('#uc069-billing-country').val('');
        $('#uc069-billing-id-type').val('');
        $('#uc069-billing-id-country').val('');
        $('#uc069-billing-document').val('');
        uc004EntityId = parseInt($(this).val(), 10) || 0;
        invalidateUc004Preview();
        resetUc004Contact();
        loadUc004FiscalProfile();
    });

    $('#uc004-result-lookup').on('submit',lookupUc004Result);
    $('#dni').on('keydown', function(event) { if (event.key === 'Enter') { event.preventDefault(); $('#cercar-alumne').trigger('click'); } });

    $('#cercar-alumne').on('click', function() {
        if (!tePermisEdicio || uc004SearchPending || uc004LookupPending) return;
        var dni = $('#dni').val().trim().toUpperCase();

        if (dni === '') {
            showUc004Error('Introdueix com a mínim 3 caràcters del NIF/NIE per fer la cerca.');
            return;
        }

        if (!/^[A-Z0-9.\-]{3,32}$/.test(dni)) {
            showUc004Error('Introdueix com a mínim 3 caràcters vàlids del NIF/NIE.');
            return;
        }
        uc004SearchPending = true;
        $('#cercar-alumne').prop('disabled', true);
        $('#resultats-cerca').off().empty().attr('aria-busy', 'true').prop('inert', true);
        $('#uc004-search-status').text('Processant la consulta…');
        $.ajax({
            url: path + "alumnes/mostrarInformacioInscripcio_generaFactura.php",
            method: "GET",
            data: { dni: dni },
            dataType: "html",
            timeout: 30000
        }).done(function(res) {
            const result = $($.parseHTML(String(res), document, false)).filter(function() { return this.nodeType === 1; });
            if (result.length !== 1 || !(result.is('p.text-muted') || (result.is('div.uc004-results-inner') && result.find('table.uc004-inscription-table').length === 1))) {
                showUc004Error("Hi ha hagut un error a l'hora de mostrar la informació de la inscripció.");
                return;
            }

            $('#resultats-cerca').off().empty().append(result).show();
            $('#insc-rel-fact-rel').off();
            // Repeated or overlapping prefix searches must not offer a selected ID twice.
            selectedInscriptionIds().forEach(id => $('#resultats-cerca #add-insc-' + id)
                .addClass('no-disponible').removeClass('add-inscripcio').attr('aria-disabled', 'true'));

            $('#resultats-cerca').on('keydown', '.add-inscripcio', function(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); $(this).trigger('click'); } });
            $('#resultats-cerca').on('click', '.add-inscripcio', function() {
                addSelectedInscription($(this));
            });

            $('#insc-rel-fact-rel').on('keydown', '.remove-inscripcio', function(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); $(this).trigger('click'); } });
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
        }).always(function() {
            uc004SearchPending = false;
            $('#cercar-alumne').prop('disabled', !tePermisEdicio);
            $('#resultats-cerca').attr('aria-busy', 'false').prop('inert', false);
            $('#uc004-search-status').text('');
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

        uc004SetStep(2);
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
    $('#observacions, #concepte1, #uc004-participant-detail, #uc069-billing-province, #uc069-billing-country, #uc069-billing-id-type, #uc069-billing-id-country, #uc069-billing-document').on('input', function() {
        invalidateUc004Preview();
        clearUc004PreviewFields();
        if (uc004Step === 3 && !uc004ConfirmPending) $('#continue-pas-4').prop('disabled', false);
    });
    $('#observacions, #concepte1, #uc004-participant-detail, #uc069-billing-province, #uc069-billing-country, #uc069-billing-id-type, #uc069-billing-id-country, #uc069-billing-document').on('change', function() {
        invalidateUc004Preview();
        clearUc004PreviewFields();
        if (uc004Step === 3 && !uc004ConfirmPending) {
            $('#uc004-preview-status').text('Previsualitza per validar els canvis.');
            $('#continue-pas-4').prop('disabled', false);
        }
    });

    $('#uc004-group-discount').on('input change', function(){uc004GroupDiscountEdited=true;uc004LineChanged();});
    $('#uc004-line-quantity, #uc004-line-unit-price').on('input change', function(){uc004CourseUnitsEdited=true;uc004LineChanged();});
    $('#uc004-add-line').on('click', uc004AddFreeLine);
    $('#uc004-free-lines').on('input change', 'input, textarea, select', uc004LineChanged);
    $('#uc004-free-lines').on('click', '.uc004-remove-line', function() {
        if (uc004ConfirmPending || uc004ConfirmUncertain) return;
        $(this).closest('.uc004-free-line').remove();
        uc004RenumberLines();
        uc004LineChanged();
    });

    $('#genera-factura-pas-3').on('change', '#uc004-e-fact, #uc004-e-fact-no', function() {
        invalidateUc004Preview();
        clearUc004PreviewFields();
        if (uc004Step === 3 && !uc004ConfirmPending) {
            $('#uc004-preview-status').text('Previsualitza per validar els canvis.');
            $('#continue-pas-4').prop('disabled', false);
        }
    });

    $('#back-pas-1').on('click', function() {
        if (uc004ContactDirty || uc004ContactBusy || uc004ContactPending) {
            showUc004Error('Desa o descarta els canvis del responsable abans de tornar enrere.');
            return;
        }
        invalidateUc004Preview();
        uc004SetStep(1);
    });
    $('#back-pas-2').on('click', function() {
        if (uc004ConfirmPending || uc004IssuedUuid) return;
        invalidateUc004Preview();
        clearUc004PreviewFields();
        uc004SetStep(2);
    });
    $('#continue-pas-3').on('click', function() {
        if (!tePermisEdicio || uc004Step !== 2 || !uc004ProfileReady || uc004ContactBusy
            || uc004ContactPending || uc004EntityId <= 0) return;
        if (!uc004ValidateInvoiceContact()) return;
        const recipient = uc069RecipientFields();
        if (!/^[A-Z]{2}$/.test(recipient.billing_country) || !recipient.billing_id_type
            || (recipient.billing_country === 'ES' && uc069DeclaredProvince().length < 2)) {
            showUc004Error('Completa i revisa el país, la província (si és Espanya) i el tipus d’identificació fiscal.');
            return;
        }
        uc004SetStep(3);
        refreshUc004Preview(false);
    });

    $('#continue-pas-4').on('click', function() {
        if (uc004Step!==3 || uc004ConfirmPending || uc004ConfirmUncertain || !tePermisEdicio) return;
        try { uc004DraftTotals(uc004BuildDraftLine(uc004SelectedRows()),uc004MultilineFields()); }
        catch(error) { showUc004Error(error.message); return; }
        uc004SetStep(4);
        refreshUc004Preview(false);
    });
    $('#back-pas-3').on('click',function(){
        if(uc004Step!==4 || uc004ConfirmPending || uc004ConfirmUncertain) return;
        invalidateUc004Preview();
        uc004SetStep(3);
        refreshUc004Preview(false);
    });
    $('#genera-factura-pas-4').on('click', '#uc004-confirm-issue', function() {
        if (uc004ConfirmPending || uc004Step !== 4 || uc004IssuedUuid) return;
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

        if (uc004ContactPending || uc004ContactBusy) {
            showUc004Error('Acaba de conciliar el desament del responsable abans d’emetre.');
            return;
        }
        if (!uc004ValidateInvoiceContact()) return;
        const signedRecipient = uc004SignedRecipientFields();
        var observations = $('#observacions').val().trim();
        var additionalDetail = '';
        var province = uc069DeclaredProvince();
        var electronicFlag = uc004ElectronicFlag();

        if (
            uc004Fingerprint === ''
            || uc004Preview === null
            || observations !== uc004PreviewObservations
            || additionalDetail !== uc004PreviewAdditionalDetail
            || province !== uc004PreviewProvince
            || electronicFlag !== uc004PreviewElectronicFlag
            || JSON.stringify(signedRecipient) !== uc004PreviewRecipient
        ) {
            refreshUc004Preview(true);
            return;
        }

        if (!uc004PreviewCanIssue(uc004Preview) || (uc004Preview.context?.multiline?.presentation_version===2 && !uc004DraftPdfUrl)) {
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
            $('#uc004-tab-mail').trigger('click');
            showUc004Error('Tria el destinatari o confirma que no vols enviar correu.');
            return;
        }
        uc004ConfirmPending = true;
        $('#uc004-line-quantity, #uc004-line-unit-price, #uc004-group-discount, #uc004-add-line, #uc004-free-lines :input').prop('disabled',true);
        $('#uc004-confirm-issue, #back-pas-3, #back-pas-2, #observacions, #concepte1, #uc004-participant-detail, #uc004-e-fact, #uc004-e-fact-no, #uc004-mail-destination, #uc069-accept-fiscal-preview').prop('disabled', true);
        secureUc004Request(Object.assign({
            action: 'confirm',
            mail_review: true,
            delivery: uc004MailChoice,
            confirmed_fiscal_snapshot: true,
            inscription_ids: idsInsc,
            entity_id: uc004EntityId,
            expected_fingerprint: uc004Fingerprint,
            e_fact: electronicFlag,
            observations: observations,
            additional_detail: additionalDetail
        }, signedRecipient, province === '' ? {} : { billing_province: province })).done(function(response) {
            if (!response || response.ok !== true) {
                uc004ConfirmUncertain = true;
                showUc004Error(
                    response && response.error
                        ? response.error
                        : "No s'ha pogut verificar l’emissió. Comprova-la amb la mateixa confirmació."
                );
                return;
            }

            if (response.contract_version !== uc004ContractVersion(signedRecipient) || !uc004ContactMatches(response, signedRecipient) || response.e_fact !== electronicFlag || response.emesa_abans_cobrament !== 1
                || !uc004IssuedMatches(response, uc004Fingerprint, uc004EntityId, idsInsc)) {
                uc004ConfirmUncertain = true;
                showUc004Error('Resposta d’emissió no conciliada. Comprova l’emissió amb la mateixa confirmació.');
                return;
            }
            uc004ConfirmUncertain = false;
            renderUc004IssuedInvoice(response);
            if(uc004DraftPdfUrl!==null){URL.revokeObjectURL(uc004DraftPdfUrl);uc004DraftPdfUrl=null;}
            uc004SetStep(5);
            startUc004DocumentTracking(String(response.uuid_factura || ''), response.num_visible);
            // The final screen itself is the confirmation; no blocking success dialog.
            $('#uc004-result-heading').trigger('focus');
        }).fail(function(jqXHR) {
            if (jqXHR.status === 409) {
                // Never automatically rebuild or issue after a concurrency conflict.
                // Preserve the original replay when the previous outcome was uncertain.
                const error=jqXHR.responseJSON||{};
                const message=uc004ConflictMessage(error);
                if(!uc004ConfirmUncertain) invalidateUc004Preview();
                $('#uc004-review-status').text(message).addClass('uc004-conflict-status');
                if(uc004Developer() && /^[A-Z0-9_]{1,80}$/.test(String(error.code||'')))
                    $('#uc004-review-status').append($('<div>').addClass('uc004-developer-detail').text(error.code));
                showUc004Error(message);
                return;
            }

            if (jqXHR.status === 401 || jqXHR.status === 403) {
                showUc004Error("No tens autorització per emetre aquesta factura.");
                return;
            }

            if (!jqXHR.status || jqXHR.status >= 500) uc004ConfirmUncertain = true;
            var message = jqXHR.responseJSON && jqXHR.responseJSON.error
                ? jqXHR.responseJSON.error
                : "No s'ha pogut verificar el resultat de l’emissió.";
            showUc004Error(message);
        }).always(function() {
            uc004ConfirmPending = false;
            if (uc004Step === 4) {
                $('#uc004-confirm-issue').prop('disabled', false);
                $('#uc004-line-quantity, #uc004-line-unit-price, #uc004-group-discount, #uc004-add-line, #uc004-free-lines :input').prop('disabled',uc004ConfirmUncertain);
                $('#back-pas-3, #back-pas-2, #observacions, #concepte1, #uc004-participant-detail, #uc004-e-fact, #uc004-e-fact-no, #uc004-mail-destination, #uc069-accept-fiscal-preview').prop('disabled', uc004ConfirmUncertain);
                if (uc004ConfirmUncertain) {
                    $('#uc004-confirm-issue').text('Comprova l’emissió');
                    $('#uc004-review-status').text('Resultat pendent de verificar. Conserva la mateixa confirmació per recuperar la factura si ja s’ha emès.');
                }
            }
        });
    });
});

function uc004SetStep(step) {
    uc004Step = step;
    for (let i=1;i<=5;i++) $('#genera-factura-pas-'+i).prop('hidden', i !== step);
    $('#uc004-preview-status, #uc004-review-status').text('');
    $('#uc004-steps span').removeAttr('aria-current');
    $('#uc004-steps [data-step="'+step+'"]').attr('aria-current','step');
}

function setupUc004Workspace() {
    const content=$('#uc004-workspace');
    const nav=$('<nav>').attr({id:'uc004-steps','aria-label':'Passos de la factura'});
    ['Inscripcions','Dades fiscals','Dades de la factura','Previsualització','Resultat'].forEach((label,index)=>{
        nav.append($('<span>').attr('data-step',index+1).text((index+1)+' · '+label));
    });
    content.prepend(nav);
    uc004SetStep(1);
    const panel=$('<section>').attr('id','uc004-contact-panel').addClass('uc004-subsection');
    panel.append($('<h3>').text('Persona responsable de l’entitat'),
        $('<p>').addClass('uc004-note').text('Contacte per a les comunicacions. El destinatari fiscal continua sent l’entitat.'));
    const grid=$('<div>').addClass('uc004-grid uc004-contact-grid');
    [['name','Nom','text'],['surname','Cognoms','text'],['email','Correu electrònic','email']].forEach(([key,label,type])=>{
        grid.append($('<label>').text(label).append($('<input>').attr({id:'uc004-contact-'+key,type, maxlength:150, required:true}).prop('disabled',true)));
    });
    panel.append(grid);
    panel.append($('<div>').addClass('uc004-actions').append(
        $('<button>').attr({type:'button',id:'uc004-contact-save'}).addClass('uc004-button').text('Desa el responsable a l’entitat').prop('disabled',true),
        $('<button>').attr({type:'button',id:'uc004-contact-discard'}).addClass('uc004-button uc004-outline').text('Descarta els canvis').prop('disabled',true),
        $('<button>').attr({type:'button',id:'uc004-contact-recover'}).addClass('uc004-button uc004-outline').text('Comprova el desament').prop('disabled',true)));
    panel.append($('<p>').attr({id:'uc004-contact-status',role:'status','aria-live':'polite'}).addClass('uc004-note').text('Selecciona una entitat.'));
    $('#uc004-contact-section').append(panel);
    panel.on('input','input',function(){
        uc004ContactDirty=JSON.stringify(uc004ContactValues())!==JSON.stringify(uc004ContactOriginal);
        invalidateUc004Preview();
        updateUc004ContactControls();
        $('#uc004-contact-status').text(uc004ContactDirty
            ? 'Els canvis només s’aplicaran a aquesta factura, tret que els desis a l’entitat.'
            : (uc004ContactRevision ? 'Contacte de la fitxa. Pots modificar-lo només per aquesta factura.' : 'Contacte de la fitxa. Desament permanent no disponible.'));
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
function uc004ValidateInvoiceContact() {
    if (!uc004ContactDirty) return true;
    const values=uc004ContactValues();
    const email=document.getElementById('uc004-contact-email');
    if (!values.email || !email.checkValidity() || Object.values(values).some(value => new TextEncoder().encode(value).length > 150 || /[\x00-\x1f\x7f<>]/.test(value))) {
        showUc004Error('Indica un correu electrònic vàlid i revisa el nom del responsable.');
        return false;
    }
    return true;
}
function uc004SignedRecipientFields() {
    const fields=uc069RecipientFields();
    if (uc004ContactDirty) fields.responsible_contact=uc004ContactValues();
    const multiline=uc004MultilineFields();
    if (multiline) fields.multiline=multiline;
    return fields;
}
function uc004ContractVersion(fields) { return fields.multiline ? 'UC004-V7' : fields.responsible_contact ? 'UC004-V6' : 'UC004-V5'; }
function uc004ContactMatches(response, fields) {
    if (!fields.responsible_contact) return true;
    const contact=(response.billing||{}).responsible||{};
    return ['name','surname','email'].every(key => contact[key]===fields.responsible_contact[key])
        && (response.billing||{}).email===fields.responsible_contact.email;
}
function updateUc004ContactControls(){
    const available=uc004ContactOriginal!==null && uc004ContactEntity===uc004EntityId;
    $('#uc004-contact-panel input').prop('disabled',!available || uc004ContactBusy || !!uc004ContactPending);
    $('#uc004-contact-save').prop('disabled',!available || !uc004ContactRevision || uc004ContactBusy || (!uc004ContactDirty && !uc004ContactPending))
        .text(uc004ContactPending?'Reintenta la mateixa comanda':'Desa el responsable a l’entitat');
    $('#uc004-contact-recover').prop('disabled',!uc004ContactPending || uc004ContactBusy);
    $('#uc004-contact-discard').prop('disabled',!available || !uc004ContactDirty || uc004ContactBusy || !!uc004ContactPending);
    $('#continue-pas-3').prop('disabled',!tePermisEdicio || !uc004ProfileReady || !available || uc004ContactBusy || !!uc004ContactPending);
}
function applyUc004Contact(response){
    if(response.entity_id!==uc004EntityId || (response.revision!=='' && !/^[a-f0-9]{64}$/.test(String(response.revision||'')))) throw new Error('Revisió de l’entitat no vàlida');
    const contact=response.contact||{};
    uc004ContactEntity=response.entity_id;
    uc004ContactRevision=response.revision;
    uc004ContactOriginal={name:String(contact.name||'').trim(),surname:String(contact.surname||'').trim(),email:String(contact.email||'').trim()};
    for (const key of ['name','surname','email']) $('#uc004-contact-'+key).val(uc004ContactOriginal[key]);
    uc004ContactDirty=false;
    updateUc004ContactControls();
}
function renderUc004EntitySummary(billing) {
    for (const [field, key] of Object.entries({name:'name',nif:'nif',street:'address',postal:'cp',city:'city'})) {
        $('#uc004-entity-' + field).text(String(billing[key] || '—'));
    }
}

function loadUc004FiscalProfile() {
    const entity = uc004EntityId, generation = ++uc004ProfileGeneration;
    uc004ProfileReady = false;
    updateUc004ContactControls();
    $('#uc004-fiscal-fields input, #uc004-fiscal-fields select').prop('disabled', true);
    renderUc004EntitySummary({});
    $('#uc004-fiscal-source').text(entity ? 'Carregant les dades fiscals…' : '');
    if (!entity) return;
    $.ajax({
        url: path + 'alumnes/sifFacturaAbansPagarEntitats.php', method: 'GET',
        data: {entity_id: entity}, dataType: 'json', cache: false, timeout: 30000
    }).done(function(response) {
        if (generation !== uc004ProfileGeneration || entity !== uc004EntityId) return;
        if (!response || response.ok !== true || response.entity_id !== entity || !response.billing) {
            $('#uc004-fiscal-source').text('No s’ha pogut carregar la fitxa fiscal. Torna a seleccionar l’entitat.');
            return;
        }
        const b = response.billing;
        if (!uc004ContactRevision && response.contact) {
            applyUc004Contact({entity_id:entity,revision:'',contact:response.contact});
            $('#uc004-contact-status').text('Pots modificar el contacte només per aquesta factura. El desament permanent requereix permís de manteniment.');
        }
        renderUc004EntitySummary(b);
        $('#uc069-billing-province').val(b.province || '');
        $('#uc069-billing-country').val(b.country || '');
        uc004ProvincePostal.value=String(b.cp||'');
        const auto=b.source==='POSTCODE_PROPOSAL'?String(b.province||''):'';
        if(uc004ProvinceBinding)uc004ProvinceBinding.reset(auto);
        else if(typeof window!=='undefined'&&window.PrismaFiscalProvince){
            const country=document.getElementById('uc069-billing-country'),province=document.getElementById('uc069-billing-province');
            if(country&&province)uc004ProvinceBinding=window.PrismaFiscalProvince.bind(uc004ProvincePostal,country,province,()=>{},auto);
        }
        $('#uc069-billing-id-type').val(b.id_type || '');
        $('#uc069-billing-id-country').val(b.id_country || '');
        $('#uc004-fiscal-source').text(b.country && b.id_type && (b.country !== 'ES' || b.province)
            ? '' : 'Completa les dades fiscals del domicili i del document abans de continuar.');
        uc004ProfileReady = true;
        $('#uc004-fiscal-fields input, #uc004-fiscal-fields select').prop('disabled', false);
        updateUc004ContactControls();
        loadUc004Contact();
    }).fail(function() {
        if (generation === uc004ProfileGeneration) $('#uc004-fiscal-source').text('No s’ha pogut carregar la fitxa fiscal. Torna a seleccionar l’entitat.');
    });
}
function resetUc004Contact(){
    uc004ContactGeneration++;
    uc004ContactRevision=''; uc004ContactEntity=0; uc004ContactOriginal=null; uc004ContactDirty=false;
    for (const key of ['name','surname','email']) $('#uc004-contact-'+key).val('');
    updateUc004ContactControls();
    $('#uc004-contact-status').text(uc004EntityId?'Carregant la fitxa de l’entitat…':'Selecciona una entitat.');
}
function loadUc004Contact(){
    const entity=uc004EntityId, generation=++uc004ContactGeneration;
    if(!entity)return;
    // This optional maintenance ACL must not block reading the authoritative
    // fiscal profile or editing the contact solely for this invoice.
    secureUc004Request({action:'contact_detail',entity_id:entity},true).done(function(response){
        if(generation!==uc004ContactGeneration||entity!==uc004EntityId||uc004Step!==2||uc004ContactDirty)return;
        try{
            if(response.ok!==true||response.status!=='CONTACT_DETAIL')throw new Error('Resposta no vàlida');
            applyUc004Contact(response);
            $('#uc004-contact-status').text('Pots modificar el contacte només per aquesta factura o desar-lo a la fitxa per a futures factures.');
        }catch(error){$('#uc004-contact-status').text(error.message);}
    }).fail(function(jqXHR){
        if(generation!==uc004ContactGeneration||entity!==uc004EntityId||uc004Step!==2||uc004ContactDirty)return;
        $('#uc004-contact-status').text(uc004ContactOriginal!==null || jqXHR.status===403||jqXHR.status===503
            ? 'El desament permanent no està disponible. Pots editar el contacte només per aquesta factura.'
            : String(jqXHR.responseJSON?.error||'No s’ha pogut carregar la fitxa. Revisa el responsable abans d’emetre.'));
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
// Use the signed PAY draft, never reconstruct the email or a payment token in INTRANET.
function uc004MailDraftReviewable(draft, destination) {
    if (!draft || !/^[a-f0-9]{64}$/.test(draft.fingerprint || '')) return false;
    return destination === 'NONE' || (typeof draft.html === 'string' && !!draft.html.trim()
        && typeof draft.to === 'string' && !!draft.to.trim()
        && typeof draft.subject === 'string' && !!draft.subject.trim());
}
// Styles are a local allowlist of the actual shared formation template.
const uc004MailStyles = Object.freeze({
    "font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#293747": "uc004-mail-style-1",
    "max-width:640px;border:1px solid #e0e6ec;border-radius:10px": "uc004-mail-style-2",
    "padding:20px;text-align:center": "uc004-mail-style-3",
    "color:#496baa": "uc004-mail-style-4",
    "padding:20px;text-align:center;border-top:1px solid #e0e6ec": "uc004-mail-style-5",
    "background:#eff6fb;padding:14px;border-radius:6px": "uc004-mail-style-6",
    "background:#edf1f5;padding:16px 8px;font:14px/1.6 Arial,Helvetica,sans-serif;color:#293747": "uc004-mail-style-7",
    "max-width:640px;margin:auto;background:#fff;border:1px solid #e0e6ec;border-radius:8px": "uc004-mail-style-8",
    "padding:18px;color:#496baa;font-size:21px;font-weight:bold": "uc004-mail-style-9",
    "background:#496baa;color:#fff;text-align:center;padding:12px;font-weight:bold": "uc004-mail-style-10",
    "padding:16px": "uc004-mail-style-11",
    "background:#f1f6fa;border:1px solid #dce5eb;border-radius:7px;padding:15px": "uc004-mail-style-12",
    "margin:0 0 14px;padding-bottom:10px;border-bottom:1px solid #dce5eb;color:#496baa": "uc004-mail-style-13",
    "font-size:12px;color:#687584": "uc004-mail-style-14",
    "font-size:12px;color:#687584;margin-top:12px": "uc004-mail-style-15",
    "font-size:12px;color:#687584;margin-top:8px": "uc004-mail-style-16",
    "padding-left:22px;margin:4px 0": "uc004-mail-style-17",
    "border-top:1px solid #dce5eb;margin-top:14px;padding-top:12px": "uc004-mail-style-18",
    "font-size:20px;color:#496baa;font-weight:bold": "uc004-mail-style-19",
    "background:#f1f6fa;margin:12px 0;padding:12px;border-radius:6px;color:#496baa": "uc004-mail-style-20",
    "color:#496baa;margin:20px 0 8px": "uc004-mail-style-21",
    "border:1px solid #dce5eb;border-radius:7px;padding:14px;text-align:center": "uc004-mail-style-22",
    "font-size:20px;color:#496baa": "uc004-mail-style-23",
    "display:block;color:white;text-decoration:none;background:#25558e;padding:12px;border-radius:5px;font-weight:bold": "uc004-mail-style-24",
    "background:#25558e;color:#fff;padding:12px;border-radius:5px;font-weight:bold": "uc004-mail-style-25",
    "border-top:1px solid #dce5eb;padding-top:14px": "uc004-mail-style-26",
    "text-align:left;background:#f1f6fa;padding:12px;border-radius:5px": "uc004-mail-style-27",
    "margin:0;padding:0;text-align:left;": "uc004-mail-style-28",
    "color:#496baa;text-decoration:none;font-size:16px;": "uc004-mail-style-29",
    "padding-top:6px;padding-bottom:6px;border-bottom:1px solid #7a7a7b;max-width:352px;text-align:left;": "uc004-mail-style-30",
    "font-size:10px;line-height:1.5;text-align:justify;margin:8px 0 0 0;": "uc004-mail-style-31",
    "color:#496baa;": "uc004-mail-style-32",
    "width:100%;max-width:640px;border:1px solid #e0e6ec;border-radius:10px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#293747": "uc004-mail-style-33",
    "padding:22px 22px 18px;text-align:center": "uc004-mail-style-34",
    "margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b": "uc004-mail-style-35",
    "margin:0 0 16px;font-size:14px;line-height:1.6": "uc004-mail-style-36",
    "margin:12px 0 0;font-size:12px;line-height:1.5;color:#667585": "uc004-mail-style-37",
    "padding:22px;border-top:1px solid #e0e6ec;text-align:center": "uc004-mail-style-38",
    "background:#eff6fb;border-radius:6px": "uc004-mail-style-39",
    "padding:14px 16px;border-bottom:1px solid #d0e4ef;line-height:1.6;text-align:center": "uc004-mail-style-40",
    "padding:14px 16px;line-height:1.6;text-align:center": "uc004-mail-style-41",
    "margin:14px 0 0;font-size:12px;line-height:1.6;color:#667585": "uc004-mail-style-42",
    "line-height:1.6": "uc004-mail-style-43",
    "display:inline-block;background-color:#285691;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:13px 50px;border-radius:6px;text-align:center": "uc004-mail-style-44"
});
function uc004MailBody(draft) {
    // Parse in an inert template; rebuild only structural elements and known
    // CSS classes. No scripts, inline CSS, active links, network images or forms.
    const parsed=document.createElement('template');
    parsed.innerHTML=draft.html;
    const container=document.createElement('div');
    container.className='uc004-mail-frame uc004-mail-html';
    const tags=new Set(['DIV','TABLE','TBODY','THEAD','TFOOT','TR','TD','TH','P','SPAN','STRONG','B','EM','I','H1','H2','H3','H4','UL','OL','LI','BR','HR','A']);
    function copy(node,parent) {
        if(node.nodeType===3){parent.appendChild(document.createTextNode(node.textContent));return;}
        if(node.nodeType!==1)return;
        if(node.tagName==='IMG'){
            const alt=node.getAttribute('alt');
            if(alt)parent.appendChild(document.createTextNode(alt));
            return;
        }
        if(!tags.has(node.tagName))return;
        const el=document.createElement(node.tagName==='A'?'span':node.tagName.toLowerCase());
        const style=node.getAttribute('style');
        if(style && Object.hasOwn(uc004MailStyles,style))el.className=uc004MailStyles[style];
        for(const a of ['align','role','width','cellpadding','cellspacing','colspan','rowspan','lang']){
            const value=node.getAttribute(a);
            if(value!==null && /^(?:[a-zA-Z-]+|[0-9]{1,3}%?)$/.test(value))el.setAttribute(a,value);
        }
        for(const child of node.childNodes)copy(child,el);
        parent.appendChild(el);
    }
    for(const child of parsed.content.childNodes)copy(child,container);
    return $(container);
}
function renderUc004MailPreview(response, wrapper){
    uc004MailChoice=null;
    const panel=$('<section>').addClass('uc004-mail-preview');
    panel.append($('<h3>').text('Previsualització del correu'));
    const drafts=response.mail_previews||{};
    const select=$('<select>').attr('id','uc004-mail-destination').addClass('form-control');
    select.append($('<option>').val('').text('Tria el destinatari'));
    const labels={CONTACT:'Responsable de l’entitat',GESTIO:'Gestió',NONE:'Emetre sense enviar correu'};
    const available=response.mail_delivery_available===true;
    for(const key of ['CONTACT','GESTIO','NONE']){
        if(uc004MailDraftReviewable(drafts[key],key) && (key==='NONE'||available)){
            select.append($('<option>').val(key).text(labels[key]));
        }
    }
    const preview=$('<div>');
    select.on('change',function(){
        const key=String(select.val()||'');
        const mail=drafts[key];
        uc004MailChoice=null;
        preview.empty();
        if(!Object.hasOwn(labels,key)||!uc004MailDraftReviewable(mail,key)||(key!=='NONE'&&!available))return;
        if(key==='NONE'){
            uc004MailChoice={destination:key,fingerprint:mail.fingerprint};
            preview.append($('<p>').text('No es reservarà cap correu.'));
            return;
        }
        preview.append($('<div>').append($('<strong>').text('A: '),$('<span>').text(mail.to)),
            $('<div>').append($('<strong>').text('Còpia d’arxiu: '),$('<span>').text(String(mail.copy||''))),
            $('<div>').append($('<strong>').text('Assumpte: '),$('<span>').text(mail.subject)),
            uc004MailBody(mail),
            $('<p>').addClass('uc004-note').text('Adjunt: factura.pdf · En confirmar l’emissió es reserva el correu, pendent del PDF. El saldo i les opcions de pagament es comproven en el moment del lliurament.'));
        uc004MailChoice={destination:key,fingerprint:mail.fingerprint};
    });
    if(!available){
        panel.append($('<p>').addClass('uc004-note').text('Enviament no disponible; si vols emetre sense correu, selecciona explícitament aquesta opció.'));
        const sample=['CONTACT','GESTIO'].map(key=>({key,draft:drafts[key]})).find(x=>uc004MailDraftReviewable(x.draft,x.key))?.draft;
        if(sample)panel.append($('<div>').append($('<strong>').text('Mostra sense enviament: '),$('<span>').text(sample.to)),
            $('<div>').append($('<strong>').text('Assumpte: '),$('<span>').text(sample.subject)),
            uc004MailBody(sample));
    } else if(!['CONTACT','GESTIO'].some(key=>uc004MailDraftReviewable(drafts[key],key))){
        panel.append($('<p>').addClass('uc004-note').text('No s’ha pogut validar la plantilla del correu. Previsualitza de nou o selecciona explícitament l’emissió sense correu.'));
    }
    panel.append($('<label>').attr('for','uc004-mail-destination').text('Destinatari'),select,preview);
    if(available){
        const sample=['CONTACT','GESTIO'].map(key=>({key,draft:drafts[key]})).find(x=>uc004MailDraftReviewable(x.draft,x.key))?.draft;
        if(sample) preview.append(uc004MailBody(sample));
    }
    wrapper.append(panel);
}

function initializeSecureUc004() {
    setUc004AuthoritativeFields();
    const tokenRequest = $.ajax({
        url: path + 'alumnes/sifFacturaAbansPagarToken.php', method: 'GET',
        dataType: 'json', cache: false, timeout: 30000
    });
    const entitiesRequest = $.ajax({
        url: path + 'alumnes/sifFacturaAbansPagarEntitats.php', method: 'GET',
        dataType: 'json', cache: false, timeout: 30000
    });
    $.when(tokenRequest, entitiesRequest).done(function(tokenResult, entitiesResult) {
        const token = tokenResult[0], entities = entitiesResult[0];
        if (!token || token.ok !== true || !/^[a-f0-9]{64}$/.test(String(token.csrf_token || ''))) {
            disableUc004Mutation('No s’ha pogut iniciar la protecció CSRF.');
            return;
        }
        if (!entities || entities.ok !== true || !Array.isArray(entities.entities)) {
            disableUc004Mutation('No s’han pogut carregar les entitats autoritzades.');
            return;
        }
        populateUc004Entities(entities.entities);
        uc004CsrfToken = String(token.csrf_token);
        tePermisEdicio = true;
        $('#cercar-alumne, #continue-pas-2, #uc004-result-number-input, #uc004-result-lookup-button').prop('disabled', false);
        $('#uc004-init-status').prop('hidden', true);
    }).fail(function(xhr, textStatus) {
        const endpoint = xhr === tokenRequest ? 'Protecció CSRF' : 'Entitats autoritzades';
        disableUc004Mutation(endpoint + ': ' + uc004RequestFailure(xhr, textStatus));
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
    // Fiscal fields are rendered once in the static workspace; never infer or
    // fill fiscal identity from a student or another entity.
    $('#uc004-fiscal-fields input, #uc004-fiscal-fields select').prop('disabled', true);
    const fiscalIds = ['uc004-e-fact','uc069-billing-province','uc069-billing-country',
        'uc069-billing-id-type','uc069-billing-id-country','uc069-billing-document'];
    if (!fiscalIds.every(id => $('#uc004-workspace #' + id).length === 1)) {
        throw new Error('UC004 fiscal fields missing');
    }
    
    $('#preu').prop('readonly', true).attr('aria-readonly', 'true');
}

function uc004EntityOptions(entities) {
    const options = entities.map(entity => ({id:Number(entity.id),label:String(entity.label || entity.name || ('Entitat ' + entity.id))}))
        .filter(entity => Number.isSafeInteger(entity.id) && entity.id > 0);
    const counts = new Map();
    for (const entity of options) {
        const key=entity.label.trim().toLocaleLowerCase('ca-ES');
        counts.set(key,(counts.get(key)||0)+1);
    }
    return options.map(entity=>({id:entity.id,label:counts.get(entity.label.trim().toLocaleLowerCase('ca-ES'))>1
        ?entity.label+' · Ref. '+entity.id:entity.label}));
}
function populateUc004Entities(entities) {
    const select = $('#entitat-dispo').empty().append($('<option>').val('').text('Selecciona una entitat'));
    uc004EntityOptions(entities).forEach(function(entity) {
        select.append($('<option>').val(String(entity.id)).text(entity.label));
    });
    select.val('');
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

    if (selectedInscriptionIds().includes(Number(idInsc))) return;
    try {
        uc004BuildDraftLine([...uc004SelectedRows(), uc004ReadRow(button.closest('tr'), Number(idInsc))]);
    } catch (error) {
        showUc004Error(error.message);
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
            } else if (element.attr('id').split('-')[0] === 'apagar') {
                td += "class='uc004-money' ";
            }
            td += "id='" + element.attr('id') + "'>";
        }
        cells = td + element.html() + "</td>" + cells;
    }

    var row = "<tr>" + cells
        + "<td><i id='remove-insc-" + idInsc
        + "' class='material-icons remove-inscripcio' role='button' tabindex='0' aria-label='Treu la inscripció'>remove_circle</i></td></tr>";

    if ($('#insc-rel-fact-rel').html().includes("table")) {
        $('#insc-rel-fact-rel table tbody').append(row);
    } else {
        var thead = button.parent().parent().parent().prev().html();
        $('#insc-rel-fact-rel').html(
            "<table class='uc004-inscription-table'>"
            + "<thead>" + thead + "</thead><tbody>" + row + "</tbody></table>"
        );
    }

    button.addClass('no-disponible').removeClass('add-inscripcio').attr('aria-disabled', 'true');
    invalidateUc004Preview();

    $('#uc004-search-status').text('La inscripció s’ha afegit correctament.');
}

function removeSelectedInscription(button) {
    var parts = String(button.attr('id')).split('-');
    var idInsc = parts.length > 2 ? parts[2] : '';

    button.parent().parent().remove();

    if ($('#insc-rel-fact-rel table tbody tr').length === 0) {
        $('#insc-rel-fact-rel').html(
            "<p class=\'uc004-empty\'>Encara no has afegit cap inscripció.</p>"
        );
    }

    if (/^\d+$/.test(idInsc)) {
        $('#add-insc-' + idInsc)
            .addClass('add-inscripcio')
            .removeClass('no-disponible').removeAttr('aria-disabled');
    }

    idsInsc = selectedInscriptionIds();
    invalidateUc004Preview();
    $('#uc004-search-status').text('La inscripció s’ha tret de la selecció.');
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
    if (uc004Step !== 3 && uc004Step !== 4) { invalidateUc004Preview(); return; }
    idsInsc = selectedInscriptionIds();

    if (idsInsc.length === 0 || uc004EntityId <= 0 || uc004ContactPending || uc004ContactBusy) {
        invalidateUc004Preview();
        return;
    }

    var observations = $('#observacions').val().trim();
        var additionalDetail = '';
    var requestIds = idsInsc.slice();
    const requestRows = uc004SelectedRows();
    var requestEntityId = uc004EntityId;
    var requestProvince = uc069DeclaredProvince();
    if (!uc004ValidateInvoiceContact()) return;
    var requestRecipient;
    try { requestRecipient=uc004SignedRecipientFields(); if (requestRecipient.multiline) uc004DraftTotals(uc004BuildDraftLine(uc004SelectedRows()), requestRecipient.multiline); } catch (error) {
        invalidateUc004Preview(); showUc004Error(error.message); return;
    }
    var requestElectronicFlag = uc004ElectronicFlag();

    // A new preview invalidates any prior operator acceptance immediately.
    // Sequence fencing also prevents late responses from restoring stale data.
    invalidateUc004Preview();
    clearUc004PreviewFields();
    var requestGeneration = uc004PreviewGeneration;
    $('#uc004-preview-status, #uc004-review-status').removeClass('uc004-conflict-status').text('Preparant la previsualització…');
    $('#continue-pas-4, #uc004-confirm-issue').prop('disabled', true);

    secureUc004Request(Object.assign({
        action: 'preview',
        mail_review: true,
        inscription_ids: requestIds,
        entity_id: requestEntityId,
        e_fact: requestElectronicFlag,
        observations: observations,
            additional_detail: additionalDetail
    }, requestRecipient, requestProvince === '' ? {} : { billing_province: requestProvince })).done(function(response) {
        if (requestGeneration !== uc004PreviewGeneration
            || requestEntityId !== uc004EntityId
            || requestProvince !== uc069DeclaredProvince()
            || requestElectronicFlag !== uc004ElectronicFlag()
            || JSON.stringify(requestRecipient) !== JSON.stringify(uc004SignedRecipientFields())
            || observations !== $('#observacions').val().trim()
            || JSON.stringify(requestIds) !== JSON.stringify(selectedInscriptionIds())) {
            return;
        }
        if (!response || response.ok !== true) {
            invalidateUc004Preview();
            $('#continue-pas-4, #uc004-confirm-issue').prop('disabled', false);
            $('#uc004-preview-status, #uc004-review-status').text('No hi ha previsualització disponible. Prem Previsualitza per reintentar la consulta.');
            showUc004Error(
                response && response.error
                    ? response.error
                    : "No s'ha pogut preparar el preview SIF."
            );
            return;
        }

        // Compare the signed data, not the availability of the issuing owner.
        // A faithful read-only draft remains reviewable if PAY cannot yet issue.
        const mismatch=uc004PreviewMismatch(response,{
            ids:requestIds, entityId:requestEntityId, recipient:requestRecipient,
            province:requestProvince, electronic:requestElectronicFlag,
            additionalDetail, observations, rows:requestRows
        });
        if (mismatch) {
            invalidateUc004Preview();
            $('#continue-pas-4, #uc004-confirm-issue').prop('disabled', false);
            const message=uc004PreviewMismatchMessage(mismatch,response);
            $('#uc004-preview-status, #uc004-review-status').text(message);
            // The automatic step-3 read should not interrupt editing.
            if (uc004Step===4) showUc004Error(message);
            return;
        }

        if (uc004GroupDiscountEdited) {
            const original=response.context?.group_original_pricing;
            const cached=uc004GroupPricingCache;
            if(!Array.isArray(original)||!cached || uc004MoneyString(original.reduce((sum,row)=>sum+uc004MoneyCents(row.discount),0))!==cached.discount){
                uc004GroupDiscountEdited=false;
                uc004GroupPricingCache=null;
                invalidateUc004Preview();
                clearUc004PreviewFields();
                uc004SetStep(3);
                const message='Ha canviat el descompte de grup original. Torna a previsualitzar abans de modificar-lo.';
                uc004Feedback(message);showUc004Error(message);
                $('#continue-pas-4').prop('disabled',false);
                return;
            }
        }
        uc004Preview = response;
        uc004Fingerprint = String(response.fingerprint || '');
        uc004PreviewObservations = observations;
        uc004PreviewAdditionalDetail = additionalDetail;
        uc004PreviewProvince = requestProvince;
        uc004PreviewElectronicFlag = requestElectronicFlag;
        uc004PreviewRecipient = JSON.stringify(requestRecipient);

        if (!/^[a-f0-9]{64}$/.test(uc004Fingerprint)) {
            invalidateUc004Preview();
            $('#continue-pas-4, #uc004-confirm-issue').prop('disabled', false);
            $('#uc004-preview-status, #uc004-review-status').text('No hi ha previsualització disponible. Prem Previsualitza per reintentar la consulta.');
            showUc004Error("El SIF no ha retornat un fingerprint de preview vàlid.");
            return;
        }

        $('#uc004-preview-status, #uc004-review-status').text('');
        $('#continue-pas-4').text('Previsualitza').prop('disabled',false);
        $('#uc004-confirm-issue').text(uc004PreviewCanIssue(response) ? 'Genera factura' : 'Previsualitza de nou').prop('disabled',false);
        renderUc004Preview(response);

        if (requireReviewAgain && uc004PreviewCanIssue(response)) {
            uc004Feedback(
                "Les dades s'han reconstruït des del servidor. Revisa-les i torna a prémer «Genera factura»."
            );
        }
    }).fail(function(jqXHR) {
        if (requestGeneration !== uc004PreviewGeneration) {
            return; // Ignore a failure from an already superseded preview.
        }
        invalidateUc004Preview();
        $('#continue-pas-4, #uc004-confirm-issue').prop('disabled', false);

        const message = jqXHR.status === 401 || jqXHR.status === 403
            ? 'No tens autorització per preparar aquesta factura.'
            : (jqXHR.status===409?uc004ConflictMessage(jqXHR.responseJSON||{},true):(jqXHR.responseJSON?.error || 'No s’ha pogut preparar la previsualització. Torna-ho a provar.'));
        $('#uc004-preview-status, #uc004-review-status').text(message);
    }).always(function() {
        if ((uc004Step === 3 || uc004Step === 4) && !uc004ConfirmPending && (requestGeneration === uc004PreviewGeneration)) {
            $('#continue-pas-4, #uc004-confirm-issue').prop('disabled', false);
        }
    });
}

// Display summary only. The signed billing, lines, taxes and contact
// provenance remain in the original response and are not changed here.
function renderUc004PreviewIdentity(billing, response, context) {
    const identity = $('<div>').addClass('uc004-preview-identity');
    const contact = String(billing.email || 'No indicat');
    const row = (label, value) => $('<div>').append($('<strong>').text(label + ': '), $('<span>').text(value));
    const postcodeCity = [billing.cp, billing.city].filter(Boolean).join(' ');
    const address = [billing.address, postcodeCity].filter(Boolean).join(', ');
    const location = [billing.province, billing.country].filter(Boolean).join(' · ');
    return identity.append($('<section>').attr('aria-label','Receptor fiscal').append(
        $('<strong>').text(String(billing.name || '')),
        $('<div>').text(String(billing.nif || '')),
        $('<div>').text(address),
        $('<div>').text(location)
    ), $('<section>').attr('aria-label','Informació de la factura').append(
        row('Factura electrònica', response.e_fact === 1 ? 'Sí' : 'No'),
        row('Inscripcions', String((response.selection || {}).count ?? idsInsc.length)),
        row('Correu de contacte', contact + (context.responsible_contact_source === 'OPERATOR_DECLARED' ? ' · Només per aquesta factura' : ''))
    ));
}

function renderUc004Preview(response) {
    var context = response.context || {};
    var totals = response.totals || {};
    var billing = response.billing || {};
    var lines = response.lines || [];

    const original=Array.isArray(context.group_original_pricing)?context.group_original_pricing:null;
    const originalCourse=Array.isArray(context.original_course_pricing)?context.original_course_pricing:null;
    const isGroup=original!==null||uc004SelectedRows().every(row=>row.kind==='GRUP');
    const commercialDiscount=original?uc004MoneyString(original.reduce((sum,row)=>sum+uc004MoneyCents(row.discount),0)):null;
    uc004GroupPricingCache=(original||originalCourse)?{key:uc004GroupSelectionKey(uc004SelectedRows()),gross:lines[0].unit_price,discount:commercialDiscount,displayLine:response.display_lines?.[0]}:null;
    renderUc004Line(lines[0] || {}, context.participant_detail, totals.total, isGroup, commercialDiscount,totals,response.display_lines?.[0]);
    uc004LineState(isGroup&&!original?'No s’ha pogut acreditar el preu original del grup.':'Imports confirmats pel SIF.',isGroup&&!original?'error':'debug');
    if (uc004Step!==4) return;

    var wrapper = $('#uc004-sif-preview-info');
    if (wrapper.length === 0) {
        wrapper = $('<div>')
            .attr('id', 'uc004-sif-preview-info')
            .addClass('uc004-review');
        $('#genera-factura-pas-4 .uc004-body').append(wrapper);
    }

    wrapper.empty();
    const previewHead = $('<header>').addClass('uc004-preview-head').append(
        $('<div>').append($('<h3>').text('Revisa la factura i el correu'),
            $('<p>').addClass('uc004-note').text('Esborrany sense número fiscal.')),
        $('<span>').addClass('uc004-preview-state').text('Abans de cobrar')
    );
    wrapper.append(previewHead);
    const tabs=$('<div>').addClass('uc004-review-tabs').attr({'role':'tablist','aria-label':'Previsualització'});
    const invoiceTab=$('<button>').attr({type:'button',id:'uc004-tab-invoice',role:'tab','aria-controls':'uc004-panel-invoice'}).text('Factura');
    const mailTab=$('<button>').attr({type:'button',id:'uc004-tab-mail',role:'tab','aria-controls':'uc004-panel-mail'}).text('Correu electrònic');
    const invoicePanel=$('<section>').attr({id:'uc004-panel-invoice',role:'tabpanel','aria-labelledby':'uc004-tab-invoice'});
    const mailPanel=$('<section>').attr({id:'uc004-panel-mail',role:'tabpanel','aria-labelledby':'uc004-tab-mail'});
    const activate=(mail,focus=false)=>{
        invoiceTab.attr({'aria-selected':String(!mail),tabindex:mail?-1:0});
        mailTab.attr({'aria-selected':String(mail),tabindex:mail?0:-1});
        invoicePanel.prop('hidden',mail);mailPanel.prop('hidden',!mail);
        if(focus)(mail?mailTab:invoiceTab).trigger('focus');
    };
    invoiceTab.on('click',()=>activate(false));mailTab.on('click',()=>activate(true));
    tabs.on('keydown','[role=tab]',function(event){
        if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
        event.preventDefault();
        activate(event.key==='End'||(event.key!=='Home'&&this===invoiceTab[0]),true);
    });
    tabs.append(invoiceTab,mailTab);wrapper.append(tabs,invoicePanel,mailPanel);activate(false);
    const paper=$('<article>').addClass('uc004-review-summary');
    paper.append($('<h3>').text('Resum de la factura'));
    let sample=null;
    try {
        if(uc004DraftPdfAvailable(response)){
            const raw=atob(response.draft_pdf_base64);
            if(!raw.startsWith('%PDF-'))throw new Error('Invalid PDF');
            uc004DraftPdfUrl=URL.createObjectURL(new Blob([Uint8Array.from(raw,c=>c.charCodeAt(0))],{type:'application/pdf'}));
            sample=$('<article>').addClass('uc004-draft-pdf').append(
                $('<p>').addClass('uc004-note').text('Consulta la maquetació exacta del SIF. Esborrany sense número ni QR fiscal.'),
                $('<div>').addClass('uc004-pdf-actions').append(
                    $('<a>').addClass('uc004-button').attr({href:uc004DraftPdfUrl,target:'_blank',rel:'noopener noreferrer'}).text('Obre el PDF'),
                    $('<a>').addClass('uc004-button uc004-outline').attr({href:uc004DraftPdfUrl,download:'factura-mostra.pdf'}).text('Descarrega el PDF')));
        }
    } catch (_) { sample=null; }
    invoicePanel.append(paper);
    paper.append(renderUc004PreviewIdentity(billing, response, context));
    var fiscalLines = $('<table>').addClass('uc004-lines');
    fiscalLines.append($('<thead>').append($('<tr>').append(['Concepte','Q.','Preu','Import'].map(label => $('<th>').text(label)))));
    var lineBody=$('<tbody>');
    (response.display_lines||lines).forEach(function(line) {
        const description=$('<td>').append($('<div>').text(String(line.concept||'')));
        if(line.detail)description.append($('<div>').addClass('uc004-preview-detail').text(line.detail));
        lineBody.append($('<tr>').append(description,
            $('<td>').text(String(line.quantity||'').replace(/\.00$/,'')),
            $('<td>').text(uc004DisplayMoney(line.unit_price)),
            $('<td>').text(uc004DisplayMoney(line.total))));
    });
    fiscalLines.append(lineBody);
    paper.append($('<div>').addClass('uc004-table-wrap').append(fiscalLines));
    paper.append($('<dl>').addClass('uc004-paper-totals').append(...[
        ['Base imposable',totals.taxable_base],[totals.iva_regim==='EXEMPT'?'IVA (exempt '+totals.exemption_reason+')':'IVA',totals.iva_import],['TOTAL FACTURA',totals.total]
    ].map(([label,value])=>$('<div>').append($('<dt>').text(label),$('<dd>').text(uc004DisplayMoney(value))))));
    if (context.observations) paper.append($('<p>').addClass('uc004-note').text(context.observations));
    if (totals.iva_regim==='EXEMPT') paper.append($('<p>').addClass('uc004-note').text('Operació exempta d’IVA · '+String(totals.exemption_reason||'')));
    if(sample)invoicePanel.append(sample);
    else invoicePanel.append($('<p>').addClass('alert alert-danger').text('El PDF de mostra del SIF no està disponible. Torna a previsualitzar abans d’emetre.'));
    // An operator may review an incomplete preview, but must never
    // confirm a fiscal invoice whose ES recipient lacks province/postcode.
    // The signed-client transport remains a separate dependency (#852).
    // A displayed value is never an authorization to guess its provenance.
    const diagnostic=$('<div>').addClass('uc004-developer-detail');
    if(uc004Developer()) diagnostic.append($('<div>').text('Identificació fiscal: '
        + String(({NIF:'NIF espanyol','02':'NIF-IVA','03':'Passaport','04':'Document oficial d’identitat','05':'Certificat de residència','06':'Altre document probatori'})[billing.id_type] || (billing.country === 'ES' ? 'NIF espanyol' : 'No indicat'))
        + (billing.id_country ? ' · País del document: ' + String(billing.id_country) : '')));
    var fiscalPreviewIncomplete = response.fiscal_confirmation_ready !== true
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
    if(uc004Developer()) diagnostic.append($('<div>').text(
        'Versió de la previsualització: ' + uc004Fingerprint.substring(0, 16) + '…'
    ));
    if(uc004Developer()) wrapper.append(diagnostic);
    if (response.issuance_error) {
        wrapper.append($('<div>').addClass(uc004Developer()?'uc004-developer-alert':'alert alert-danger mt-2').attr('role','alert')
            .text(uc004IssueReadinessMessage(response.issuance_error)));
    } else if (!uc004PreviewCanIssue(response) && !fiscalPreviewIncomplete) {
        wrapper.append($('<div>').addClass('alert alert-warning mt-2').attr('role','alert')
            .text(uc004PreviewMismatchMessage('ISSUE_OWNER',response)));
    }
    var consent = $('<label>').addClass('uc004-check uc004-confirmation');
    consent.append(
        $('<input>').attr({
            type: 'checkbox',
            id: 'uc069-accept-fiscal-preview'
        }).addClass('mr-2').prop('disabled', fiscalPreviewIncomplete || !uc004PreviewCanIssue(response) || (response.context?.multiline?.presentation_version===2 && !sample))
    );
    consent.append($('<span>').text(
        'He revisat el receptor, el domicili fiscal, els conceptes i els imports. '
        + 'Confirmo aquestes dades per emetre la factura real abans de cobrar.'
    ));
    renderUc004MailPreview(response, mailPanel);
    wrapper.append(consent);
    if(!sample&&response.context?.multiline?.presentation_version===2) $('#uc004-confirm-issue').text('Previsualitza de nou');
}

function uc004ConflictMessage(error,preview=false) {
    const messages={
        UC004_CONFLICT_ISSUE_OWNER:'El servei de facturació no ha pogut acreditar el circuit d’emissió. Contacta amb l’administrador abans de tornar a confirmar.',
        UC004_CONFLICT_PREVIEW_CHANGED:'Les dades fiscals o comercials han canviat. Torna a previsualitzar i revisa-les abans de confirmar.',
        UC004_CONFLICT_EXISTING_COVERAGE:'Alguna inscripció ja té cobertura fiscal. Consulta la factura existent abans de continuar.',
        UC004_CONFLICT_PAYMENT_IN_PROGRESS:'Hi ha un pagament pendent de conciliació. Revisa’l abans de generar la factura.',
        UC004_CONFLICT_ADMISSION:'Hi ha una operació acadèmica o econòmica pendent sobre aquestes inscripcions. Revisa-la abans de tornar a previsualitzar.',
        UC004_CONFLICT_MAIL_REVIEW:'La revisió del correu ja no coincideix. Torna a previsualitzar i selecciona el destinatari.',
        UC004_CONFLICT_COMMERCIAL_EVIDENCE:'La procedència o els imports comercials requereixen revisió. No s’ha d’emetre una factura amb dades no acreditades.'
    };
    const message=messages[error.code]||(preview?'No s’ha pogut preparar la previsualització per un conflicte. Revisa les dades i la referència abans de continuar.':'No s’ha pogut completar l’emissió per un conflicte. Consulta si ja hi ha una factura abans de continuar.');
    return message+(/^[a-f0-9]{16}$/.test(String(error.reference||''))?' Referència: '+error.reference+'.':'');
}

function uc004IssueReadinessMessage(error) {
    const code = String(error.code || '');
    let message = 'No es pot verificar que el servei pugui emetre la factura. Reintenta la previsualització.';
    if (code === 'UC004_ISSUE_MULTILINE_SETTLEMENT_BLOCKED') message = 'Previsualització validada. L’emissió amb descompte addicional o línies lliures encara no està habilitada per a aquesta selecció: revisa la cobertura, el tipus de matrícula i el circuit de cobrament.';
    if (code === 'UC004_ISSUE_GROUP_QUOTE_BLOCKED') message = 'No consta una tarifa original UC091 acceptada i completa per al grup. Cal acreditar-la a WEB abans d’emetre.';
    if (code === 'UC004_ISSUE_GROUP_TRANSACTION_UNAVAILABLE') message = 'PAY no pot obrir o acreditar la transacció de lectura REPEATABLE READ a WEB. Revisa la connexió i les taules del circuit.';
    if (code === 'UC004_ISSUE_GROUP_EVIDENCE_BLOCKED') message = 'Les dades del grup no coincideixen amb la tarifa acceptada UC091. Revisa la procedència comercial abans d’emetre.';
    if (code === 'UC004_ISSUE_MULTILINE_SETTLEMENT_UNAVAILABLE') message = 'No s’ha pogut consultar la cobertura comercial i econòmica del circuit V7 a WEB/PAY. Revisa el registre de PAY.';
    if (code === 'UC004_ISSUE_DATABASE_PERMISSION_UNAVAILABLE') message = 'PAY no té els permisos necessaris per consultar les dades a la base de dades. Revisa el registre de PAY.';
    if (code === 'UC004_ISSUE_DATABASE_SQL_UNAVAILABLE') message = 'PAY ha detectat una consulta SQL incompatible amb la base de dades. Revisa el registre de PAY.';
    if (code === 'UC004_ISSUE_DATABASE_SCHEMA_UNAVAILABLE') message = 'Falten taules o columnes del circuit de facturació. Revisa l’esquema de DEV i el registre de PAY.';
    if (code === 'UC004_ISSUE_PAYLOAD_UNAVAILABLE') message = 'PAY no ha pogut completar la validació del payload fiscal. Revisa el registre de PAY.';
    if (code === 'UC004_ISSUE_DISCOUNT_REVIEW_UNAVAILABLE') message = 'No s’ha pogut verificar la revisió de descomptes a PAY.';
    if (code === 'UC004_ISSUE_EXISTING_INVOICE_UNAVAILABLE') message = 'No s’han pogut consultar les factures existents a PAY.';
    if (code === 'UC004_ISSUE_REDSYS_INTENT_UNAVAILABLE') message = 'No s’han pogut consultar les operacions Redsys a PAY.';
    if (code === 'UC004_ISSUE_PAYLOAD_BLOCKED') message = 'Les dades o els imports de la factura no compleixen la validació fiscal central. Revisa les dades i previsualitza de nou.';
    if (code.startsWith('UC004_ISSUE_ISSUER_IDENTITY_')) message = 'Falta configurar o revisar la identitat fiscal de l’emissor al servei de facturació.';
    if (code.startsWith('UC004_ISSUE_DOCUMENT_CONFIG_')) message = 'La configuració del generador de PDF no és vàlida.';
    if (code === 'UC004_ISSUE_EXISTING_INVOICE_BLOCKED') message = 'Alguna matrícula ja té una factura SIF. Consulta-la abans de generar-ne una altra.';
    if (code === 'UC004_ISSUE_REDSYS_INTENT_BLOCKED') message = 'Hi ha una operació Redsys pendent de conciliar per a alguna matrícula.';
    if (code === 'UC004_ISSUE_WEB_EDITION_ADMISSION_BLOCKED') message = 'Hi ha una anul·lació o admissió de l’edició pendent. Revisa-la abans d’emetre.';
    if (code === 'UC004_ISSUE_WEB_EDITION_ADMISSION_UNAVAILABLE') message = 'No es pot comprovar l’estat de l’edició. Torna a previsualitzar.';
    if (code === 'UC004_ISSUE_DISCOUNT_REVIEW_BLOCKED') message = 'Hi ha una revisió documental o de preu pendent per a alguna matrícula.';
    if (error.conflict_code && error.conflict_code!=='UC004_CONFLICT_UNCLASSIFIED') return uc004ConflictMessage({code:error.conflict_code,reference:error.reference});
    if (uc004Developer() && /^SIF_[A-Z_]+$/.test(String(error.setting || ''))) message += ' Configuració: ' + error.setting + '.';
    if (uc004Developer() && /^(?:WEB|SIF)_[A-Z_]{1,34}$/.test(String(error.phase || ''))) message += ' Fase: ' + error.phase + '.';
    if (uc004Developer() && Number.isSafeInteger(error.mysql_errno) && error.mysql_errno > 0 && error.mysql_errno < 100000) message += ' MySQL: ' + error.mysql_errno + '.';
    if (/^[a-f0-9]{16}$/.test(String(error.reference || ''))) message += ' Referència: ' + error.reference + '.';
    return message;
}

function uc004IssuedMatches(response, fingerprint, entityId, ids) {
    const selection = response.selection || {};
    const returnedIds = Array.isArray(selection.ids) ? selection.ids.map(Number).sort((a,b)=>a-b) : [];
    const expectedIds = ids.map(Number).sort((a,b)=>a-b);
    return response.fingerprint_verified === true && response.fingerprint === fingerprint
        && response.fiscal_confirmation_hash === fingerprint
        && response.payment_registered === false
        && /^(?:[a-f0-9]{8}-)(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(String(response.uuid_factura || ''))
        && typeof response.num_visible === 'string' && response.num_visible.trim() !== ''
        && Number((response.billing || {}).entity_id) === Number(entityId)
        && Number(selection.count) === expectedIds.length
        && JSON.stringify(returnedIds) === JSON.stringify(expectedIds);
}

function uc004IssuedMailStatus(mail) {
    if (mail?.status==='NOT_REQUESTED' && mail.destination==='NONE') return 'Sense enviament de correu (decisió confirmada).';
    if (mail?.status==='QUEUED') return 'Correu reservat al SIF; no implica que s’hagi enviat.';
    if (mail?.status==='REVIEW_REQUIRED') return 'Cal revisar l’estat del correu.';
    return 'Estat del correu no acreditat en aquesta resposta.';
}
function uc004IssuedLinkStatus(link) {
    // Automatic publication intentionally does not expose a bearer URL.
    switch(link?.state){
        case 'ACTIVE': return 'Enllaç publicat. Consulta’l a la gestió d’enllaços de pagament.';
        case 'PENDING': return 'Enllaç amb una operació de pagament pendent de conciliació.';
        case 'SETTLED': return 'Enllaç liquidat segons el SIF.';
        case 'REVOKED': return 'Enllaç revocat. No s’ha regenerat.';
        case 'REVIEW_REQUIRED': return 'Cal revisar la publicació de l’enllaç de pagament.';
        case 'NOT_CREATED': return 'No consta cap enllaç publicat.';
        case 'EXPIRED': return 'Enllaç caducat.';
        default: return 'Estat de l’enllaç no acreditat en aquesta resposta.';
    }
}

// Keep each status independent: a committed invoice is not proof of PDF,
// delivery, AEAT transmission, link availability or collection.
function uc004ResultState(kind, value) {
    const states = {
        payment:{PAID:['Pagada','success'],PARTIAL:['Cobrada parcialment','pending'],PENDING:['Pendent de cobrament','pending'],UNPAID:['Pendent de cobrament','pending']},
        invoice:{ISSUED:['Emesa','success'],RECTIFIED:['Rectificada','neutral'],CANCELLED:['Anul·lada','neutral']},
        pdf:{READY:['Preparat','success'],PENDING:['Pendent de generar','pending'],QUEUED:['A la cua','pending'],PROCESSING:['En preparació','pending'],RUNNING:['En preparació','pending'],RETRY:['Pendent de reintent','pending'],CREATED:['Pendent de preparar','pending'],FAILED:['Incidència de generació','error'],ERROR:['Incidència de generació','error'],CANCELLED:['Generació cancel·lada','error'],NOT_ENQUEUED:['No consta cap document','error'],REVIEW_REQUIRED:['Cal revisar l’accés al PDF','error'],COMPLETED:['PDF no acreditat','error']},
        mail:{PENDING:['A la cua del SIF','pending'],SENDING:['Enviament en curs o pendent de conciliació','pending'],SENT:['Acceptat pel servidor de correu','success'],FAILED:['Incidència · cal revisar','error'],CANCELLED:['Enviament cancel·lat','neutral'],NOT_REQUESTED:['No sol·licitat','neutral'],REVIEW_REQUIRED:['Cal revisar el correu','error'],QUEUED:['Reservat · enviament no acreditat','pending']},
        link:{ACTIVE:['Enllaç publicat','success'],PENDING:['Pendent de conciliació','pending'],SETTLED:['Liquidat','success'],REVOKED:['Revocat','neutral'],EXPIRED:['Caducat','neutral'],NOT_CREATED:['No consta publicat','neutral'],AWAITING_PUBLICATION:['Pendent de publicar','pending'],PUBLICATION_DISABLED:['Publicació desactivada','neutral'],REVIEW_REQUIRED:['Cal revisar la publicació','error']},
        projection:{ACKNOWLEDGED:['Actualització inicial confirmada','success'],REVIEW:['Pendent de conciliació','error']},
        aeat:{PAUSED:['Tramesa desactivada','neutral']}
    };
    return states[kind]?.[String(value || '').toUpperCase()] || ['Estat no acreditat','neutral'];
}
function uc004ResultMailState(mail, which) {
    if(mail?.status==='NOT_REQUESTED' && mail.destination==='NONE') return 'NOT_REQUESTED';
    if(mail?.status==='QUEUED') return mail[which+'_status'] || 'QUEUED';
    return mail?.status==='REVIEW_REQUIRED' ? 'REVIEW_REQUIRED' : '';
}
function uc004ResultLinkState(response) {
    const state=response.invoice_payment_link?.state;
    if(state==='NOT_CREATED' && ['PENDING','PARTIAL'].includes(response.payment_status)) {
        if(response.invoice_payment_link_publication_enabled===true)return 'AWAITING_PUBLICATION';
        if(response.invoice_payment_link_publication_enabled===false)return 'PUBLICATION_DISABLED';
    }
    return state;
}
function uc004StatusBadge(id, kind, value) {
    const [label,tone]=uc004ResultState(kind,value);
    $('#'+id).attr('class','uc004-status-badge uc004-status-'+tone).text(label);
}
// Older or partial status responses cannot attest a fresh mail/link state.
// Keep the bounded read-only refresh going and show the missing evidence.
function uc004ResultStatusIncomplete(response) {
    const mail=response?.mail_delivery;
    return typeof mail?.status !== 'string' || typeof response?.invoice_payment_link?.state !== 'string' ||
        (response.invoice_payment_link?.state==='NOT_CREATED' && ['PENDING','PARTIAL'].includes(response.payment_status) &&
            typeof response.invoice_payment_link_publication_enabled!=='boolean') ||
        (mail.status==='QUEUED' && (typeof mail.primary_status!=='string' || typeof mail.copy_status!=='string'));
}
function uc004ResultWaiting(response) {
    const waiting=value=>['PENDING','QUEUED','PROCESSING','RUNNING','RETRY','CREATED','SENDING'].includes(String(value||'').toUpperCase());
    return waiting(response.document_status) ||
        (response.invoice_payment_link?.state === 'NOT_CREATED' && response.invoice_payment_link_publication_enabled === true && ['PENDING','PARTIAL'].includes(response.payment_status)) ||
        waiting(uc004ResultMailState(response.mail_delivery,'primary')) ||
        waiting(uc004ResultMailState(response.mail_delivery,'copy')) ||
        waiting(response.invoice_payment_link?.state);
}
// The schedule is evidence from the original pending reservation, not
// evidence of delivery or the reason for a publication conflict.
function uc004ResultWaitNote(response) {
    const mail=response?.mail_delivery;
    const notes=[];
    if(uc004ResultMailState(mail,'copy')==='SENT' &&
        ['PENDING','QUEUED','SENDING'].includes(uc004ResultMailState(mail,'primary')))
        notes.push('La còpia d’arxiu consta acceptada; el correu al destinatari encara està pendent.');
    for(const [which,label] of [['primary','Correu al destinatari'],['copy','Còpia d’arxiu']]) {
        if(uc004ResultMailState(mail,which)!=='PENDING') continue;
        const state=mail[which+'_queue_state'];
        const value=mail[which+'_next_attempt_at'];
        if(state==='DEFERRED' && typeof value==='string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/.test(value)) {
            const next=new Date(value);
            if(!Number.isNaN(next.getTime())) {
                const time=new Intl.DateTimeFormat('ca-ES',{dateStyle:'short',timeStyle:'short',timeZone:'Europe/Madrid'}).format(next);
                notes.push(label+' · següent intent programat: '+time+'.');
            }
        } else if(state==='UNKNOWN') notes.push(label+' · programació no acreditada.');
    }
    if(response?.invoice_payment_link?.state==='REVIEW_REQUIRED')
        notes.push('Cal revisar l’enllaç de pagament; no tornis a emetre la factura.');
    return notes.join(' ');
}
function uc004RenderResultStatuses(response, initial=false) {
    if(initial || typeof response.payment_status==='string') uc004StatusBadge('uc004-result-payment','payment',response.payment_status);
    if(initial || typeof response.invoice_status==='string') {
        const status=response.invoice_status || (initial&&!response.recovered_result?'ISSUED':'');
        uc004StatusBadge('uc004-result-fiscal','invoice',status);
        const issued=status==='ISSUED';
        $('#uc004-result-check').toggleClass('uc004-result-check-neutral',!issued).text(issued?'✓':'i');
        if(!issued) $('#uc004-result-heading').text('Resultat de la factura');
    }
    if(initial || typeof response.document_status==='string') uc004StatusBadge('uc004-document-status','pdf',response.document_status);
    // A fresh response without mail evidence must not display the initial queued snapshot.
    uc004StatusBadge('uc004-result-mail','mail',uc004ResultMailState(response.mail_delivery,'primary'));
    uc004StatusBadge('uc004-result-archive','mail',uc004ResultMailState(response.mail_delivery,'copy'));
    uc004StatusBadge('uc004-result-link','link',uc004ResultLinkState(response));
    if(initial || typeof response.projection_status==='string') uc004StatusBadge('uc004-result-web','projection',response.projection_status);
    if(initial || response.aeat_transmission_enabled===false) uc004StatusBadge('uc004-result-aeat','aeat',response.aeat_transmission_enabled===false?'PAUSED':'');
    const total=response.total || (initial && !response.recovered_result ? uc004Preview?.totals?.total : null);
    if(typeof total==='string' && /^\d{1,12}\.\d{2}$/.test(total)) {
        $('#uc004-result-total').text(Number(total).toLocaleString('ca-ES',{style:'currency',currency:'EUR'})).prop('hidden',false);
    }
}
function renderUc004IssuedInvoice(response) {
    const body=$('#genera-factura-pas-5 .uc004-body').empty();
    const footer=$('#genera-factura-pas-5 .uc004-footer').empty().show();
    const hero=$('<div>').addClass('uc004-result-hero').append(
        $('<span>').addClass('uc004-result-check').attr({id:'uc004-result-check','aria-hidden':'true'}).text('✓'),
        $('<h3>').attr({id:'uc004-result-heading',tabindex:'-1'}).text(response.recovered_result || response.idempotency_reused?'Resultat de la factura emesa':'Factura emesa correctament'),
        $('<p>').addClass('uc004-result-number').text(response.num_visible),
        $('<strong>').attr('id','uc004-result-total').addClass('uc004-result-total').prop('hidden',true),
        $('<span>').attr('id','uc004-result-payment')
    );
    body.append(hero);
    const grid=$('<div>').addClass('uc004-result-status-grid').attr('aria-live','polite');
    for(const [label,id] of [
        ['Emissió fiscal','uc004-result-fiscal'],['PDF definitiu','uc004-document-status'],
        ['Registre AEAT','uc004-result-aeat'],['Correu al destinatari','uc004-result-mail'],
        ['Còpia d’arxiu','uc004-result-archive'],['Enllaç de pagament','uc004-result-link'],
        ['Situació WEB · emissió inicial','uc004-result-web']
    ]) grid.append($('<div>').addClass('uc004-result-status-card').append($('<strong>').text(label),$('<span>').attr('id',id)));
    body.append(grid);
    const list=$('<dl>').addClass('uc004-issued-grid');
    appendUc004Definition(list,'Receptor fiscal',response.billing?String(response.billing.name||'')+' · '+String(response.billing.nif||''):'');
    appendUc004Definition(list,'Inscripcions',response.selection?.ids?.join(', '));
    appendUc004Definition(list,'Factura electrònica',response.e_fact===1?'Sí':response.e_fact===0?'No':undefined);
    body.append(list);
    const actions=$('<div>').addClass('uc004-result-actions');
    const button=(label,id,fn)=>$('<button>').attr({type:'button',id}).addClass('uc004-button uc004-outline').text(label).on('click',fn);
    actions.append(
        button('Actualitza els estats','uc004-refresh-result',()=>startUc004DocumentTracking(uc004IssuedUuid,uc004IssuedNumber)),
        button('Descarrega el PDF','uc004-download-document',function(){
            const id=Number($(this).attr('data-document-id'));
            if(Number.isSafeInteger(id)&&id>0&&uc004IssuedUuid) downloadUc004Document(uc004IssuedUuid,id);
        }).prop('disabled',true),
        button('Veure factura','uc004-view-document',function(){
            const id=Number($(this).attr('data-document-id'));
            if(Number.isSafeInteger(id)&&id>0&&uc004IssuedUuid) downloadUc004Document(uc004IssuedUuid,id,true);
        }).prop('disabled',true)
    );
    body.append(actions,$('<p>').attr({id:'uc004-result-refresh-note',role:'status'}).addClass('uc004-result-refresh-note'));
    if(uc004Developer()) body.append($('<details>').addClass('uc004-developer-detail').append(
        $('<summary>').text('Referència tècnica'),
        $('<p>').text('UUID: '+response.uuid_factura+(response.recovered_result?' · Consulta sense emissió':' · Reutilitzada: '+(response.idempotency_reused?'Sí':'No')))
    ));
    footer.addClass('uc004-footer-actions').append(
        $('<a>').addClass('uc004-button uc004-outline').attr('href','/alumnes/factura/').text('Consultar factures'),
        $('<a>').addClass('uc004-button').attr('href',urlPagina).text('Preparar una altra factura')
    );
    uc004RenderResultStatuses(response,true);
}

// Recover the committed result by exact fiscal number, never by confirmation.
function lookupUc004Result(event) {
    event.preventDefault();
    if(!tePermisEdicio || uc004Step!==1 || uc004LookupPending || uc004SearchPending) return;
    if(selectedInscriptionIds().length) {
        $('#uc004-result-lookup-status').text('Treu les inscripcions seleccionades abans de consultar una factura emesa.');
        return;
    }
    const number=String($('#uc004-result-number-input').val()||'').trim().toUpperCase();
    if(!/^A[0-9]{4}\/[0-9]{1,12}$/.test(number)) {
        $('#uc004-result-lookup-status').text('Introdueix el número complet de la factura (per exemple, A2026/1234).');
        return;
    }
    uc004LookupPending=true;
    $('#uc004-result-number-input, #uc004-result-lookup-button, #cercar-alumne, #continue-pas-2').prop('disabled',true);
    $('#resultats-cerca').prop('inert',true);
    $('#uc004-result-lookup-status').text('Consultant el resultat…');
    $.ajax({
        url:path+'alumnes/sifFacturaAbansPagarDocument.php',method:'POST',
        contentType:'application/json; charset=utf-8',dataType:'json',timeout:30000,
        headers:{'X-CSRF-Token':uc004CsrfToken},
        data:JSON.stringify({action:'lookup',num_visible:number})
    }).done(function(response){
        if(!response || response.ok!==true || response.recovered_result!==true || response.num_visible!==number
            || !/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(String(response.uuid_factura||''))) {
            $('#uc004-result-lookup-status').text('No s’ha pogut acreditar la resposta de la factura.');
            return;
        }
        if(uc004Step!==1 || selectedInscriptionIds().length) return;
        renderUc004IssuedInvoice(response);
        uc004SetStep(5);
        startUc004DocumentTracking(response.uuid_factura,response.num_visible);
        $('#uc004-result-heading').trigger('focus');
    }).fail(function(xhr,status){
        $('#uc004-result-lookup-status').text(xhr.status===404
            ? 'No s’ha trobat una factura emesa amb aquest circuit i aquest número.'
            : uc004RequestFailure(xhr,status));
    }).always(function(){
        uc004LookupPending=false;
        $('#resultats-cerca').prop('inert',false);
        if(uc004Step===1 && tePermisEdicio)
            $('#uc004-result-number-input, #uc004-result-lookup-button, #cercar-alumne, #continue-pas-2').prop('disabled',false);
    });
}

function startUc004DocumentTracking(uuidFactura, number) {
    stopUc004DocumentTracking();
    if (uc004DocumentDownloadController !== null) {
        uc004DocumentDownloadController.abort();
        uc004DocumentDownloadController = null;
    }
    uc004IssuedUuid = '';
    uc004IssuedNumber = '';
    const uuid = String(uuidFactura || '').toLowerCase().trim();
    if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(uuid) || !number) {
        $('#uc004-result-refresh-note').text('No es pot identificar la factura per consultar-ne l’estat.');
        return;
    }
    uc004IssuedUuid = uuid;
    uc004IssuedNumber = String(number);
    uc004DocumentPollAttempts = 0;
    $('#uc004-download-document, #uc004-view-document').prop('disabled',true).removeAttr('data-document-id');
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
        $('#uc004-result-refresh-note').text('Actualització automàtica finalitzada. Pots consultar els estats de nou.');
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
    $('#uc004-refresh-result').prop('disabled',true);
    $('#uc004-result-refresh-note').text('Comprovant els estats de la factura…');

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
            || String(response.uuid_factura || '').toLowerCase() !== uuid || response.num_visible !== uc004IssuedNumber) {
            $('#uc004-result-refresh-note').text('La resposta no correspon a la factura. Actualitza els estats de nou.');
            $('#uc004-download-document, #uc004-view-document').prop('disabled',true).removeAttr('data-document-id');
            $('#uc004-refresh-result').prop('disabled',false);
            stopUc004DocumentTracking();
            return;
        }

        uc004RenderResultStatuses(response);
        const documentId=Number(response.document_id);
        const ready=response.document_status==='READY' && response.download_available===true &&
            Number.isSafeInteger(documentId) && documentId>0;
        $('#uc004-download-document, #uc004-view-document').prop('disabled',!ready).removeAttr('data-document-id');
        if(ready) $('#uc004-download-document, #uc004-view-document').attr('data-document-id',documentId);
        const incomplete=uc004ResultStatusIncomplete(response);
        const waiting=incomplete || uc004ResultWaiting(response);
        const waitNote=uc004ResultWaitNote(response);
        const lastCheck=(waitNote?waitNote+' ':'')+'Darrera consulta: '+new Date().toLocaleTimeString('ca-ES');
        $('#uc004-result-refresh-note').text(incomplete
            ? 'No s’han pogut acreditar tots els estats de correu o enllaç. '+lastCheck+' · Es tornarà a consultar.'
            : waiting ? lastCheck+' · Els estats pendents s’actualitzen automàticament cada 10 segons.' : lastCheck);
        if(waiting) scheduleUc004DocumentStatusRefresh(uuid,generation);
    }).catch(function(error) {
        if (error && error.name === 'AbortError') {
            return;
        }
        if (!uc004DocumentTrackingIsCurrent(uuid, generation)) {
            return;
        }
        $('#uc004-download-document, #uc004-view-document').prop('disabled',true).removeAttr('data-document-id');
        if (error && /^UC004_HTTP_(401|403|404|409)$/.test(String(error.message || ''))) {
            $('#uc004-result-refresh-note').text('Consulta no autoritzada o no disponible. Es conserva el darrer resultat; no tornis a emetre la factura.');
            $('#uc004-refresh-result').prop('disabled',false);
            stopUc004DocumentTracking();
            return;
        }
        $('#uc004-result-refresh-note').text('No s’han pogut actualitzar els estats. Es conserva el darrer resultat verificat.');
        scheduleUc004DocumentStatusRefresh(uuid, generation);
    }).finally(function() {
        if (uc004DocumentPollController === controller) {
            uc004DocumentPollController = null;
            $('#uc004-refresh-result').prop('disabled',false);
        }
    });
}

function downloadUc004Document(uuidFactura, documentId, openPdf = false) {
    var uuid = String(uuidFactura || '').toLowerCase().trim();
    if (uuid === '' || uuid !== uc004IssuedUuid
        || !Number.isSafeInteger(documentId) || documentId <= 0) {
        return;
    }
    if (uc004DocumentDownloadController !== null) {
        uc004DocumentDownloadController.abort();
    }
    // A user-initiated top-level tab avoids the embedded PDF CSP restriction
    // and the independent UC001 cutover. Never expose a fiscal URL or token.
    var popup = openPdf ? window.open('about:blank', '_blank') : null;
    if (popup) popup.opener = null;
    var opened = false;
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
        if (popup && !popup.closed) {
            popup.location.replace(url);
            opened = true;
            window.setTimeout(function() { window.URL.revokeObjectURL(url); }, 60000);
            return;
        }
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
            showUc004Error(openPdf ? 'No s’ha pogut obrir el PDF fiscal.' : 'No s’ha pogut descarregar el document fiscal.');
        }
    }).finally(function() {
        if (popup && !opened && !popup.closed) popup.close();
        if (uc004DocumentDownloadController === controller) {
            uc004DocumentDownloadController = null;
        }
    });
}

// Returning from the mail client or another tab rechecks the same fiscal UUID,
// even after the bounded timer stopped. Never issue or publish from this view.
function uc004RefreshVisibleResult() {
    if (document.visibilityState === 'hidden' || uc004Step !== 5 || !uc004IssuedUuid || uc004DocumentPollController !== null || !document.getElementById('uc004-document-status')) return;
    if (uc004DocumentPollTimer !== null) {
        window.clearTimeout(uc004DocumentPollTimer);
        uc004DocumentPollTimer = null;
    }
    uc004DocumentPollAttempts = 0;
    refreshUc004DocumentStatus();
}
window.addEventListener('focus',uc004RefreshVisibleResult);
if (typeof document.addEventListener === 'function') document.addEventListener('visibilitychange',uc004RefreshVisibleResult);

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

    list.append($('<div>').append($('<dt>').text(label), $('<dd>').text(String(value))));
}

function secureUc004Request(payload, backgroundRead = false) {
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
        data: JSON.stringify(payload),
        ...(backgroundRead ? {global:false,timeout:10000} : {})
    });
}

function invalidateUc004Preview() {
    if(uc004DraftPdfUrl!==null){URL.revokeObjectURL(uc004DraftPdfUrl);uc004DraftPdfUrl=null;}
    uc004MailChoice=null;
    uc004PreviewGeneration++;
    uc004Fingerprint = '';
    uc004PreviewObservations = '';
    uc004PreviewAdditionalDetail = '';
    uc004PreviewProvince = '';
    uc004PreviewRecipient = '';
    uc004PreviewElectronicFlag = null;
    uc004Preview = null;
    $('#uc004-sif-preview-info').remove();
    $('#continue-pas-4').text('Previsualitza');
    $('#uc004-confirm-issue').text('Previsualitza de nou');
}

// Informational draft from the authenticated search, never an issuance payload.
function uc004ReadRow(row, id) {
    const data = {id};
    for (const field of ['any','mes','curs','titol','nom','cognoms','apagar','kind']) {
        data[field] = row.find('[id="' + field + '-' + id + '"]').text().trim();
    }
    return data;
}
function uc004SelectedRows() {
    const selected = [];
    $('#insc-rel-fact-rel .remove-inscripcio').each(function() {
        const button = $(this);
        const id = Number(String(button.attr('id') || '').split('-')[2]);
        selected.push(uc004ReadRow(button.closest('tr'), id));
    });
    return selected;
}
// Euro inputs are parsed to integer cents; never use floating point for totals.
function uc004MoneyCents(raw) {
    const m=/^(0|[1-9][0-9]{0,9})(?:[.,]([0-9]{1,2}))?$/.exec(String(raw).trim());
    if (!m) throw new Error('Indica imports vàlids amb un màxim de dos decimals.');
    return Number(m[1])*100+Number((m[2]||'').padEnd(2,'0'));
}
function uc004MoneyString(cents) {
    if (!Number.isSafeInteger(cents)||cents<0||cents>999999999999) throw new Error('L’import de la factura no és vàlid.');
    return Math.floor(cents/100)+'.'+String(cents%100).padStart(2,'0');
}
function uc004WireMoney(value) {
    try { return uc004MoneyString(uc004MoneyCents(value)); } catch (_) { return String(value).trim(); }
}
function uc004MultilineFields() {
    let discount='0.00';
    const rows=[];
    if (typeof document !== 'undefined' && document.querySelectorAll) {
        for (const row of document.querySelectorAll('#uc004-free-lines .uc004-free-line')) {
            const read=name=>row.querySelector('[data-line-field="'+name+'"]').value.trim();
            rows.push({concept:read('concept'),detail:read('detail'),amount:uc004WireMoney(read('amount')),discount:uc004WireMoney(read('discount')),tax:read('tax')});
        }
    }
    const selected=uc004SelectedRows();
    if(selected.length && typeof document!=='undefined' && document.getElementById?.('concepte1')){
        uc004EnsureCourseText(selected);
        if(uc004GroupDiscountEdited){
            const cached=uc004GroupPricingCache?.key===uc004GroupSelectionKey(selected)?uc004GroupPricingCache:null;
            if(!cached)throw new Error('Previsualitza per acreditar el descompte de grup original.');
            discount=uc004GroupDiscountReduction($('#uc004-group-discount').val(),cached.discount);
        }
        const draft={course_discount:discount,free_lines:rows,course_text:{
            concept:$('#concepte1').val().trim(),detail:$('#uc004-participant-detail').val().trim()
        },presentation_version:2};
        if(uc004CourseUnitsEdited){
            const q=String($('#uc004-line-quantity').val()).trim();
            const price=uc004WireMoney($('#uc004-line-unit-price').val());
            if(!/^[1-9][0-9]{0,3}$/.test(q)||Number(q)>2000||uc004MoneyCents(price)<1)
                throw new Error('Indica una quantitat positiva i un import unitari vàlid.');
            draft.course_units={quantity:Number(q),unit_price:price};
        }
        return draft;
    }
    return discount==='0.00' && rows.length===0 && !uc004RequiresSpecialist(selected) ? null : {course_discount:discount,free_lines:rows};
}
// A zero additional discount still needs the specialist's immutable owner.
function uc004GroupDiscountReduction(value,original) {
    const total=uc004MoneyCents(uc004WireMoney(value)), minimum=uc004MoneyCents(original);
    if(total<minimum)throw new Error('El descompte no pot ser inferior al descompte de grup acceptat.');
    return uc004MoneyString(total-minimum);
}
function uc004RequiresSpecialist(rows) {
    return rows.some(row => ['PACK','GRUP','USOC'].includes(row.kind));
}
function uc004DraftTotals(draft, multiline, verifiedGross=null) {
    if (!multiline) return {line:draft,total:draft.total};
    const gross=uc004MoneyCents(draft.unit_price);
    const reduction=uc004MoneyCents(multiline.course_discount);
    if (reduction>=gross) throw new Error('El descompte no pot deixar les inscripcions sense un import pendent positiu.');
    if(multiline.course_units){
        let original=verifiedGross;
        if(original===null){
            const selected=uc004SelectedRows();
            const cached=uc004GroupPricingCache?.key===uc004GroupSelectionKey(selected)?uc004GroupPricingCache:null;
            original=cached?uc004MoneyCents(cached.gross):gross;
        }
        if(multiline.course_units.quantity*uc004MoneyCents(multiline.course_units.unit_price)!==original)
            throw new Error('La quantitat × l’import unitari ha de coincidir amb l’import original de les inscripcions. Revisa els dos camps.');
    }
    const net=gross-reduction;
    let total=net;
    const rates={EXEMPT_E1:0,IVA_4:4,IVA_10:10,IVA_21:21};
    for (const free of multiline.free_lines) {
        if (!free.concept.trim()) throw new Error('Indica el concepte de totes les línies.');
        if (!Object.prototype.hasOwnProperty.call(rates,free.tax)) throw new Error('Selecciona el tipus d’IVA de totes les línies addicionals.');
        const amount=uc004MoneyCents(free.amount), discount=uc004MoneyCents(free.discount);
        if (amount<=0||discount>=amount) throw new Error('Cada línia ha de tenir un import net positiu.');
        const base=amount-discount;
        total+=base+Math.floor((base*rates[free.tax]+50)/100);
    }
    let base=net, vat=0;
    for(const free of multiline.free_lines){
        const taxable=uc004MoneyCents(free.amount)-uc004MoneyCents(free.discount);
        base+=taxable;vat+=Math.floor((taxable*rates[free.tax]+50)/100);
    }
    return {line:{...draft,total:uc004MoneyString(net)},total:uc004MoneyString(total),
        taxable_base:uc004MoneyString(base),iva_import:uc004MoneyString(vat)};
}
function uc004MultilinePreviewMatches(response, declared) {
    const ctx=response.context||{}, lines=response.lines||[];
    const normalized=ctx.multiline;
    if (!Array.isArray(lines)||!normalized || normalized.course_discount!==declared.course_discount
        || !Array.isArray(normalized.free_lines)||normalized.free_lines.length!==declared.free_lines.length
        || lines.length!==declared.free_lines.length+1
        || !ctx.multiline_ownership || !Array.isArray(ctx.multiline_ownership.members)
        || !Array.isArray(ctx.multiline_ownership.entity_lines)
        || ctx.multiline_ownership.entity_lines.length!==declared.free_lines.length
         ) return false;
    try {
        const original=ctx.original_course_pricing??ctx.group_original_pricing;
        const extra=uc004MoneyCents(declared.course_discount);
        let commercial=0;
        if(original!==undefined){
            if(!Array.isArray(original)||original.length!==ctx.multiline_ownership.members.length) return false;
            const members=new Map(ctx.multiline_ownership.members.map(m=>[m.id_insc,m]));
            for(const p of original){
                const m=members.get(p.id_insc), base=uc004MoneyCents(p.base), discount=uc004MoneyCents(p.discount), net=uc004MoneyCents(p.net);
                if(!m || base-discount!==net || uc004MoneyCents(m.gross)!==net) return false;
                members.delete(p.id_insc);commercial+=discount;
            }
            if(members.size!==0) return false;
        }
        if(uc004MoneyCents(lines[0].discount_amount)!==extra+commercial) return false;
        if(original!==undefined && uc004MoneyCents(lines[0].unit_price)!==ctx.multiline_ownership.members.reduce((n,m)=>n+uc004MoneyCents(m.gross),0)+commercial) return false;
    } catch (_) { return false; }
    if((normalized.presentation_version??null)!==(declared.presentation_version??null))return false;
    if(declared.course_units && (normalized.course_units?.quantity!==declared.course_units.quantity || normalized.course_units?.unit_price!==declared.course_units.unit_price))return false;
    if(!declared.course_units && normalized.course_units!==undefined)return false;
    if(declared.course_text && (normalized.course_text?.concept!==declared.course_text.concept || normalized.course_text?.detail!==declared.course_text.detail)) return false;
    return declared.free_lines.every((free,i)=>{
        const returned=normalized.free_lines[i], line=lines[i+1];
        return !!line&&!!returned&&['concept','detail','amount','discount','tax'].every(k=>returned?.[k]===free[k])
            && line.concept===free.concept && (line.detail||'')===free.detail
            && line.unit_price===free.amount && line.discount_amount===free.discount
            && (free.tax==='EXEMPT_E1' ? line.iva_regim==='EXEMPT' && line.exemption_reason==='E1'
                : line.iva_regim==='TAXABLE' && Number(line.iva_pct)===Number(free.tax.slice(4)));
    });
}
// The selected IDs must be exactly the same set, irrespective of sequence.
function uc004CanonicalIds(ids) {
    if (!Array.isArray(ids)||ids.length===0||ids.length>200) return null;
    const numbers=ids.map(value=>typeof value==='number'?value:
        (typeof value==='string'&&/^[1-9][0-9]*$/.test(value)?Number(value):NaN));
    if (numbers.some(id=>!Number.isSafeInteger(id)||id<=0)||new Set(numbers).size!==numbers.length) return null;
    return numbers.sort((a,b)=>a-b);
}
function uc004SameIds(left,right) {
    const a=uc004CanonicalIds(left), b=uc004CanonicalIds(right);
    return a!==null&&b!==null&&a.length===b.length&&a.every((id,i)=>id===b[i]);
}
function uc004DraftPdfAvailable(response) {
    return response.draft_pdf_available===true&&typeof response.draft_pdf_base64==='string'&&
        response.draft_pdf_base64.length<=6000000&&response.draft_pdf_base64.startsWith('JVBERi0');
}
function uc004PreviewCanIssue(response) {
    if (!response||response.fiscal_confirmation_ready!==true||response.issuance_ready!==true||response.issuance_error) return false;
    if(response.context?.multiline?.presentation_version===2&&!uc004DraftPdfAvailable(response))return false;
    const schema=(response.context||{}).line_schema;
    return schema==='UC004_GROUPED_COURSE_V1' ||
        (schema==='UC004_MULTILINE_V1'&&response.initial_issue_owner==='QUALIFIED_V7');
}
function uc004PreviewMismatch(response, expected) {
    const {ids,entityId,recipient,province,electronic,additionalDetail,observations,rows}=expected;
    const ctx=response.context||{}, billing=response.billing||{}, selection=response.selection||{};
    const lines=response.lines;
    if (!uc004SameIds(selection.ids,ids)||selection.count!==ids.length||
        !uc004SameIds(ctx.inscription_ids,ids)) return 'SELECTION';
    if (Number(billing.entity_id)!==entityId||Number(ctx.billing_entity_id)!==entityId) return 'ENTITY';
    if (response.contract_version!==uc004ContractVersion(recipient)) return 'CONTRACT';
    if (!uc004ContactMatches(response,recipient)||
        (recipient.responsible_contact&&ctx.responsible_contact_source!=='OPERATOR_DECLARED')) return 'CONTACT';
    if (response.emesa_abans_cobrament!==1||response.e_fact!==electronic) return 'FLAGS';
    if (billing.country!==recipient.billing_country||ctx.billing_country_source!=='OPERATOR_DECLARED') return 'COUNTRY';
    if (ctx.line_schema!==(recipient.multiline?'UC004_MULTILINE_V1':'UC004_GROUPED_COURSE_V1')) return 'LINE_SCHEMA';
    if (ctx.additional_detail!==additionalDetail||
        (ctx.observations??'')!==observations) return 'DETAIL';
    if (!Array.isArray(lines)||!lines.length||!lines[0]||
        (!recipient.multiline&&lines.length!==1)) return 'LINES';
    if (recipient.multiline&&!uc004MultilinePreviewMatches(response,recipient.multiline)) return 'MULTILINE';
    if (typeof ctx.course_title!=='string'||typeof ctx.participant_detail!=='string'||
        lines[0].concept!==(recipient.multiline?.course_text?.concept??ctx.course_concept??ctx.course_title)||
        lines[0].detail!==(recipient.multiline?.course_text?.detail??(ctx.participant_detail+(additionalDetail?'\n'+additionalDetail:'')))) return 'CONCEPT';
    if((recipient.multiline?.course_text||Array.isArray(ctx.original_course_pricing)) && !uc004PresentationMatches(response,recipient.multiline||{course_discount:'0.00',free_lines:[]},rows))return 'MULTILINE';
    if (recipient.billing_id_type!==undefined&&billing.id_type!==recipient.billing_id_type) return 'DOCUMENT_TYPE';
    if (recipient.billing_id_country!==undefined&&billing.id_country!==recipient.billing_id_country) return 'DOCUMENT_COUNTRY';
    if (recipient.billing_document!==undefined&&
        (billing.nif!==recipient.billing_document||ctx.billing_document_source!=='OPERATOR_DECLARED')) return 'DOCUMENT';
    if (province!==''&&(String(billing.province||'').trim()!==province||
        ctx.billing_province_source!=='OPERATOR_DECLARED')) return 'PROVINCE';
    if (!/^[a-f0-9]{64}$/.test(String(response.fingerprint||''))) return 'FINGERPRINT';
    try {
        const draft=uc004BuildDraftLine(rows);
        const cents=uc004MoneyCents;
        // The wire check uses the verified signed commercial gross, not the editor cache.
        const originalRows=ctx.original_course_pricing??ctx.group_original_pricing;
        const original=Array.isArray(originalRows)?originalRows.reduce((sum,row)=>sum+cents(row.base),0):cents(draft.unit_price);
        const estimate=uc004DraftTotals(draft,recipient.multiline||null,original);
        // A_PAGAR already contains the commercial tariff. Validate it once,
        // never infer a tariff from an arbitrary difference.
        if (cents(lines[0].total)!==cents(estimate.line.total)||
            cents(response.totals?.total)!==cents(estimate.total)) return 'AMOUNTS';
        if (recipient.multiline) {
            const members=ctx.multiline_ownership.members;
            if (!uc004SameIds(members.map(m=>m.id_insc),ids)) return 'MEMBERS';
            const selected=new Map(rows.map(r=>[r.id,cents(r.apagar)]));
            let net=0, gross=0, discount=0;
            for (const m of members) {
                const g=cents(m.gross), d=cents(m.discount), n=cents(m.net);
                if (selected.get(Number(m.id_insc))!==g||n<=0||g-d!==n) return 'AMOUNTS';
                gross+=g;discount+=d;net+=n;
            }
            if (gross!==cents(draft.unit_price)||discount!==cents(recipient.multiline.course_discount)||
                net!==cents(lines[0].total)) return 'AMOUNTS';
        } else if (cents(lines[0].unit_price)!==original||cents(lines[0].discount_amount)!==original-cents(draft.unit_price)) return 'AMOUNTS';
    } catch (_) { return 'AMOUNTS'; }
    return null;
}
// The displayed negative rows must reconcile exactly with the signed fiscal
// line. Never ask an operator to authorize a different visual amount.
function uc004PresentationMatches(response,declared,rows){
    try{
        const ctx=response.context, line=response.lines[0], display=response.display_lines;
        if(!Array.isArray(display)||!display.length)return false;
        const names=[...rows].sort((a,b)=>a.id-b.id).map(r=>[r.nom,r.cognoms].filter(Boolean).join(' '));
        if((declared.course_text||ctx.participant_names!==undefined)&&JSON.stringify(ctx.participant_names)!==JSON.stringify(names))return false;
        const cents=uc004MoneyCents,gross=cents(line.import_base),discount=cents(line.discount_amount);
        if(Array.isArray(ctx.original_course_pricing)){
            const prices=ctx.original_course_pricing, selected=new Map(rows.map(r=>[r.id,cents(r.apagar)]));
            let originalGross=0, commercialDiscount=0;
            const parts=new Map(), labels={PROMOCIO_TEMPORAL:'Descompte promocional temporal',CODI_PROMO:'Descompte promocional',
                TROBADES:'Descompte trobades',AFILIACIO_USOC:'Descompte afiliació USOC',ALUMNE_PRISMA:'Descompte Alumne PrisMa',
                DESCOMPTE:'Descompte aplicat',HISTORICAL:'Descompte',PACK:'Descompte del pack',GRUP:'Descompte del grup'};
            for(const p of prices){
                const b=cents(p.base),d=cents(p.discount),n=cents(p.net);
                if(selected.get(p.id_insc)!==n||b-d!==n||!Array.isArray(p.components))return false;
                selected.delete(p.id_insc);originalGross+=b;commercialDiscount+=d;
                let sum=0;
                for(const c of p.components){
                    const key=p.source==='CURS_HISTORICAL_TARIFF'&&c.origin==='DESCOMPTE'?'HISTORICAL':c.origin;
                    if(!Object.hasOwn(labels,key))return false;
                    const amount=cents(c.amount);if(!amount)return false;
                    sum+=amount;parts.set(key,(parts.get(key)||0)+amount);
                }
                if(sum!==d)return false;
            }
            if(selected.size||gross!==originalGross||discount!==commercialDiscount+cents(declared.course_discount))return false;
            let q=1,u=gross;
            if(prices.every(p=>p.base===prices[0].base)&&cents(prices[0].base)*prices.length===gross){q=prices.length;u=cents(prices[0].base);}
            if(declared.course_units){q=declared.course_units.quantity;u=cents(declared.course_units.unit_price);}
            const first=display[0];
            if(first.concept!==line.concept||first.detail!==line.detail||Number(first.quantity)!==q||
                cents(first.unit_price)!==u||cents(first.total)!==gross||cents(first.discount_amount)!==0)return false;
            const expected=[...parts.keys()].sort().map(k=>[labels[k],parts.get(k)]);
            if(discount>commercialDiscount)expected.push(['Descompte addicional',discount-commercialDiscount]);
            let i=1;
            for(const [label,amount] of expected){
                const r=display[i++];if(!r||r.concept!==label||r.total!=='-'+uc004MoneyString(amount)||r.unit_price!==r.total||Number(r.quantity)!==1)return false;
            }
            return display.length===i+declared.free_lines.length&&response.lines.slice(1).every((r,j)=>
                ['concept','detail','quantity','unit_price','total','discount_amount'].every(k=>r[k]===display[i+j][k]));
        }

        let commercial=0;
        for(const row of ctx.group_original_pricing||[])commercial+=cents(row.discount);
        const amounts=ctx.group_original_pricing?ctx.group_original_pricing.map(r=>r.base):ctx.multiline_ownership.members.map(r=>r.gross);
        let quantity=1,price=gross;
        if(amounts.length && amounts.every(x=>x===amounts[0])&&cents(amounts[0])*amounts.length===gross){quantity=amounts.length;price=cents(amounts[0]);}
        if(declared.course_units){quantity=declared.course_units.quantity;price=cents(declared.course_units.unit_price);if(quantity*price!==gross)return false;}
        const first=display[0];
        if(first.concept!==line.concept||first.detail!==line.detail||Number(first.quantity)!==quantity||
            cents(first.unit_price)!==price||cents(first.total)!==gross||cents(first.discount_amount)!==0)return false;
        let i=1;
        for(const [label,amount] of (declared.presentation_version===2&&ctx.group_original_pricing?[['Descompte de grup aplicat',discount]]:[['Descompte de grup aplicat',commercial],['Descompte addicional',discount-commercial]])){
            if(amount<0)return false;
            if(amount===0)continue;
            const r=display[i++];
            if(!r||r.concept!==label||r.total!=='-'+uc004MoneyString(amount)||r.unit_price!==r.total||Number(r.quantity)!==1)return false;
        }
        if(display.length!==i+declared.free_lines.length)return false;
        return response.lines.slice(1).every((r,j)=>['concept','detail','quantity','unit_price','total','discount_amount'].every(k=>r[k]===display[i+j][k]));
    }catch(_){return false;}
}
function uc004PreviewMismatchMessage(code,response) {
    const messages={
        SELECTION:'Les inscripcions retornades no coincideixen amb la selecció. Torna a cercar-les.',
        ENTITY:'L’entitat retornada no coincideix amb el receptor seleccionat.',
        CONTRACT:'PAY i INTRANET no utilitzen el mateix contracte de previsualització. Revisa el desplegament conjunt.',
        CONTACT:'El responsable retornat no coincideix amb el declarat per a la factura.',
        FLAGS:'La modalitat de factura retornada no coincideix amb la seleccionada.',
        COUNTRY:'El país fiscal retornat no coincideix amb el declarat.',
        LINE_SCHEMA:'PAY ha retornat un format de línies diferent del sol·licitat. Revisa el desplegament conjunt.',
        DETAIL:'Els detalls o observacions retornats no coincideixen amb els introduïts.',
        LINES:'El servei no ha retornat totes les línies de factura.',
        MULTILINE:'Les línies addicionals, els descomptes o la prova comercial retornats no coincideixen. Revisa els imports i el desplegament.',
        CONCEPT:'El concepte o els participants retornats no coincideixen amb les dades fiscals.',
        DOCUMENT_TYPE:'El tipus d’identificació fiscal no coincideix.',
        DOCUMENT_COUNTRY:'El país del document fiscal no coincideix.',
        DOCUMENT:'El document fiscal retornat no coincideix amb el declarat.',
        PROVINCE:'La província retornada no coincideix amb la declarada.',
        FINGERPRINT:'PAY no ha retornat una empremta fiscal vàlida.',
        AMOUNTS:'Els imports a WEB o PAY han canviat o no són coherents. Revisa les inscripcions i torna a cercar-les.',
        MEMBERS:'La cobertura econòmica no correspon a les inscripcions seleccionades.',
        ISSUE_OWNER:'Pots revisar la factura, però PAY no acredita que pugui emetre-la. Revisa la versió desplegada i torna a previsualitzar.'
    };
    const reason=Object.prototype.hasOwnProperty.call(messages,code)?code:'UNKNOWN';
    const reference=String(response?.preview_reference||response?.issuance_error?.reference||'');
    return (messages[reason]||'No s’ha pogut verificar la previsualització.')+' (UC004_PREVIEW_'+reason+')'
        + (/^[a-f0-9]{16}$/.test(reference)?' Referència: '+reference+'.':'');
}
function uc004LineChanged() {
    invalidateUc004Preview();
    clearUc004PreviewFields();
    if (uc004Step===3&&!uc004ConfirmPending&&!uc004ConfirmUncertain) {
        $('#uc004-preview-status').text('Previsualitza per validar els canvis.');
        $('#continue-pas-4').prop('disabled',false);
    }
}
function uc004RenumberLines() {
    $('#uc004-free-lines .uc004-free-line').each(function(i){
        $(this).find('h4').text('Línia '+(i+2+($('#uc004-group-discount-row').prop('hidden')?0:1)));
    });
    $('#uc004-add-line').prop('disabled',$('#uc004-free-lines .uc004-free-line').length>=29);
}
function uc004AddFreeLine() {
    if (uc004ConfirmPending||uc004ConfirmUncertain||$('#uc004-free-lines .uc004-free-line').length>=29) return;
    const prefix='uc004-free-'+(++uc004FreeLineSequence)+'-';
    const field=(name,label,control)=>$('<div>').addClass('uc004-field').append(
        $('<label>').attr('for',prefix+name).text(label),
        control.attr({id:prefix+name,'data-line-field':name}).addClass(name==='total'?'uc004-computed':'form-control'));
    const money=(value)=>$('<input>').attr({type:'text',inputmode:'decimal',maxlength:'14'}).val(value);
    const tax=$('<select>');
    [['','Selecciona IVA'],['EXEMPT_E1','Exempt E1'],['IVA_4','4 %'],['IVA_10','10 %'],['IVA_21','21 %']].forEach(([v,label])=>tax.append($('<option>').val(v).text(label)));
    const item=$('<section>').addClass('uc004-concept-card uc004-free-line').append(
        $('<header>').addClass('uc004-concept-heading').append($('<h4>'),$('<button>').attr({type:'button','aria-label':'Elimina aquesta línia'}).addClass('uc004-button uc004-outline uc004-remove-line').text('Elimina')),
        $('<div>').addClass('uc004-concept-body').append(
            field('concept','Concepte',$('<input>').attr({type:'text',maxlength:'180'})),
            field('detail','Detalls',$('<textarea>').attr({rows:'2',maxlength:'500'})),
            $('<div>').addClass('uc004-concept-amounts').append(
                field('amount','Import inicial (€)',money('')).addClass('uc004-amount'),
                field('discount','Descompte (€)',money('0,00')).addClass('uc004-amount'),
                field('tax','IVA',tax),
                field('total','Total amb IVA',$('<output>').text('—')).addClass('uc004-amount'))));
    $('#uc004-free-lines').append(item);
    uc004RenumberLines();
    uc004LineChanged();
    item.find('input').first().trigger('focus');
}
function uc004BuildDraftLine(rows) {
    if (!rows.length || rows.length > 200) throw new Error('Selecciona entre 1 i 200 inscripcions.');
    const ordered = [...rows].sort((a,b) => a.id - b.id);
    const ids = new Set(), people = [];
    let context = '', total = 0;
    for (const row of ordered) {
        if (row.kind === 'REVIEW') throw new Error('Aquesta inscripció necessita una revisió del tipus de compra.');
        if (!Number.isSafeInteger(row.id) || row.id <= 0 || ids.has(row.id)) throw new Error('La selecció conté inscripcions no vàlides.');
        ids.add(row.id);
        const year = String(row.any).trim(), month = String(row.mes).trim(), course = String(row.curs).trim().toUpperCase();
        if (!/^\d+$/.test(year) || Number(year) <= 0 || !month || !course || !row.titol || !row.nom) throw new Error('Manquen dades del curs o del participant a la selecció.');
        const key = JSON.stringify([Number(year), /^\d+$/.test(month) ? String(Number(month)).padStart(2,'0') : month, course]);
        if (context && context !== key) throw new Error('Les inscripcions han de correspondre al mateix curs i edició.');
        context = key;
        const amount = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(String(row.apagar).trim());
        if (!amount) throw new Error('L’import d’una inscripció no és vàlid.');
        const cents = Number(amount[1]) * 100 + Number((amount[2] || '').padEnd(2,'0'));
        if (cents <= 0 || total + cents > 999999999999) throw new Error('La selecció no té un import facturable vàlid.');
        total += cents;
        people.push([row.nom,row.cognoms].filter(Boolean).join(' '));
    }
    const names = people.length === 1 ? people[0] : people.slice(0,-1).join(', ') + ' i ' + people.at(-1);
    const money = Math.floor(total/100) + '.' + String(total%100).padStart(2,'0');
    return {concept:ordered[0].titol, participantDetail:'Realitzat per: ' + names + '.', quantity:'1.00', unit_price:money, total:money};
}
function uc004EnsureCourseText(rows) {
    const key=uc004GroupSelectionKey(rows);
    if(key===uc004CourseTextKey)return;
    const draft=uc004BuildDraftLine(rows);
    uc004CourseTextKey=key;
    uc004CourseUnitsEdited=false;
    uc004GroupDiscountEdited=false;
    const prefix=rows.every(r=>r.kind==='PACK')?'Pack ': 'Curs ';
    $('#concepte1').val(Array.from(prefix+draft.concept).length<=180?prefix+draft.concept:draft.concept);
    $('#uc004-participant-detail').val(draft.participantDetail);
}
function uc004DisplayMoney(value) {
    if(value===null||value===undefined||value==='')return '—';
    return String(value).replace('.',',')+' €';
}
function renderUc004Line(line, participantDetail, total, isGroup=false, commercialDiscount=null, tax=null, displayLine=null) {
    const rows=uc004SelectedRows();
    if(rows.length)uc004EnsureCourseText(rows);
    $('#uc004-linked-line-title').text('Línia 1');
    const original=displayLine||line;
    let amount=original.unit_price, quantity=original.quantity||'1.00', gross=original.total;
    if(!displayLine){
        gross=original.unit_price;
        if(!isGroup&&rows.length&&rows.every(r=>r.apagar===rows[0].apagar)){
            quantity=String(rows.length);amount=rows[0].apagar;
        }
    }
    if(!uc004CourseUnitsEdited) setUc004FieldValue('#uc004-line-quantity', isGroup&&!displayLine&&commercialDiscount===null?'':String(quantity).replace(/\.00$/, ''));
    $('#uc004-group-discount-row').prop('hidden',!isGroup);
    $('#uc004-group-discount').prop('disabled',commercialDiscount===null||uc004ConfirmPending||uc004ConfirmUncertain);
    if(!uc004GroupDiscountEdited) setUc004FieldValue('#uc004-group-discount', commercialDiscount===null?'':commercialDiscount.replace('.',','));
    if(!uc004CourseUnitsEdited) setUc004FieldValue('#uc004-line-unit-price', isGroup&&!displayLine&&commercialDiscount===null?'':String(amount??'').replace('.',','));
    setUc004FieldValue('#uc004-line-total', isGroup&&!displayLine&&commercialDiscount===null?'—':uc004DisplayMoney(gross));
    setUc004FieldValue('#uc004-tax-base', uc004DisplayMoney(tax?.taxable_base??total));
    setUc004FieldValue('#uc004-tax-total', uc004DisplayMoney(tax?.iva_import??(total?'0.00':null)));
    $('#uc004-tax-label').text(tax?.iva_regim==='EXEMPT'||(!tax?.iva_regim&&(!tax?.iva_import||tax.iva_import==='0.00'))?'IVA (exempt E1)':'IVA');
    setUc004FieldValue('#preu', uc004DisplayMoney(total));
    uc004RenumberLines();
}
function uc004GroupSelectionKey(rows) {
    return JSON.stringify([...rows].sort((a,b)=>a.id-b.id).map(r=>[r.id,r.kind,r.apagar]));
}
function clearUc004PreviewFields() {
    let draft;
    try {
        draft = uc004BuildDraftLine(uc004SelectedRows());
        const multiline=uc004MultilineFields();
        const calculated=uc004DraftTotals(draft,multiline);
        const rows=uc004SelectedRows();
        const isGroup=rows.length>0&&rows.every(r=>r.kind==='GRUP');
        const cached=uc004GroupPricingCache?.key===uc004GroupSelectionKey(rows)?uc004GroupPricingCache:null;
        renderUc004Line(cached?{...calculated.line,unit_price:cached.gross}:calculated.line, draft.participantDetail, calculated.total, isGroup,cached?.discount??null,calculated,cached?.displayLine??null);
        uc004LineState('Import de les inscripcions seleccionades · Pendent de validació fiscal','pending');
    } catch (error) {
        if (draft) {
            // Keep the source course and participants visible while an
            // optional line is incomplete; do not display a false total.
            let net='';
            try {
                const gross=uc004MoneyCents(draft.unit_price);
                const discount=uc004MoneyCents(uc004MultilineFields()?.course_discount||'0');
                if (discount<gross) net=uc004MoneyString(gross-discount);
            } catch (_) {}
            const rows=uc004SelectedRows();
            const cached=uc004GroupPricingCache?.key===uc004GroupSelectionKey(rows)?uc004GroupPricingCache:null;
            renderUc004Line({...draft,total:net || null}, draft.participantDetail, '', rows.every(r=>r.kind==='GRUP'),cached?.discount??null,null,cached?.displayLine??null);
        } else renderUc004Line({}, '', '');
        uc004LineState(error.message,'error');
    }
    uc004RenderFreeLineTotals();
}

function uc004RenderFreeLineTotals() {
    if (typeof document==='undefined'||!document.querySelectorAll) return;
    const rates={EXEMPT_E1:0,IVA_4:4,IVA_10:10,IVA_21:21};
    for (const row of document.querySelectorAll('#uc004-free-lines .uc004-free-line')) {
        const read=name=>row.querySelector('[data-line-field="'+name+'"]').value.trim();
        const out=row.querySelector('output');
        out.textContent='—';
        try {
            const amount=uc004MoneyCents(read('amount')), discount=uc004MoneyCents(read('discount')), rate=rates[read('tax')];
            if (discount<amount && typeof rate==='number') out.textContent=uc004MoneyString(amount-discount+Math.floor(((amount-discount)*rate+50)/100))+' €';
        } catch (_) {}
    }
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
    tePermisEdicio = false;
    uc004CsrfToken = '';
    $('#cercar-alumne, #continue-pas-2, #continue-pas-3, #continue-pas-4, #uc004-confirm-issue, #uc004-result-number-input, #uc004-result-lookup-button').prop('disabled', true);
    $('#uc004-init-status').removeClass('alert-info').addClass('alert-danger').attr('role','alert').text(message).prop('hidden', false)
        .append(' ', $('<a>').attr('href', urlPagina).text('Recarrega'));
}

function showUc004Error(message) {
    afegirHeaderModalError("Alerta");
    afegirTextModalError(String(message));
    mostrarModalError();
}


