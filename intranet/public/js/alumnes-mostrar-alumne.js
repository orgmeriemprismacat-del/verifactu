/* Consulta / Modifica alumne, adaptació segura de les interaccions originals.
 * La pàgina, el cercador i les taules procedeixen d'Intranet.php original.
 * Mai s'invoquen els controladors GET de canvi, baixa, cobrament o facturació. */
(function ($) {
    'use strict';
    var api = '/ajax/alumnes/consulta.php';
    var csrf = $('meta[name="csrf-token-alumne-consulta"]').attr('content') || '';
    var permission = $('meta[name="prisma-student-edit"]').attr('content');
    var technicalNotices = $('meta[name="prisma-student-technical"]').attr('content') === '1';
    var canEdit = permission === '1';
    function editorDisabled(scope) {
        return $('meta[name="prisma-editor-disabled"][content="' + scope + '"]').length > 0;
    }
    function hideUnavailableEditors() {
        ['general','enrollment','payment'].forEach(function (scope) {
            if (editorDisabled(scope)) $('.prisma-edit-' + scope).hide();
        });
        if (editorDisabled('payment')) $('.info-payment-price').hide();
    }
    var currentDni = '';
    var searchLabel = 'RESULTATS DE LA CERCA';
    var currentIds = [];
    var listOrder = 'cog', listAscending = 1;
    var editPermissionResolved = permission === '1' || permission === '0';
    var pendingCourseChange = null;

    function parsePendingCourseChange(hash) {
        var m = /^#\/canvi-devolucio\/([a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})\/([1-9][0-9]{0,9})\/([^/]+)$/.exec(hash);
        if (!m || Number(m[2]) > 2147483647) return null;
        try {
            var dni = decodeURIComponent(m[3]);
            if (!/^[a-z0-9./ -]{1,32}$/i.test(dni)) return null;
            return {caseId:m[1], id:m[2], dni:dni};
        } catch (_) { return null; }
    }

    function maybeOpenPendingCourseChange() {
        var link = pendingCourseChange;
        if (!link || !link.loaded || !editPermissionResolved) return;
        pendingCourseChange = null;
        if (link.version !== navigationVersion || link.dni !== currentDni) return;
        if (!canEdit) {
            notice('No tens permís per tramitar el canvi de curs.', true);
            return;
        }
        openCourseChangeContext(link.id, link.caseId);
    }

    var basicFields = {
        dni: '#mostrar-alumne #dni',
        email: '#mostrar-alumne #email',
        cog: '#mostrar-alumne #cog',
        tel: '#mostrar-alumne #tel'
    };
    var advancedFields = {
        nom: '#mostrar-alumne #nom',
        cert: '#mostrar-alumne #cert',
        poblacio: '#mostrar-alumne #poblacio',
        perfil: '#mostrar-alumne #perfil',
        titol: '#mostrar-alumne #titol',
        reclamat: '#mostrar-alumne #reclamat',
        'obs-pag': '#mostrar-alumne #obs-pag',
        obs: '#mostrar-alumne #obs',
        comentaris: '#mostrar-alumne #comentaris',
        'data-baixa': '#mostrar-alumne #data-baixa'
    };
    var advancedSelects = {
        any: '#mostrar-alumne #anys-dispo',
        mes: '#mostrar-alumne #mesos-dispo',
        curs: '#mostrar-alumne #cursos-dispo',
        inscrit: '#mostrar-alumne #inscrit',
        'com-ha-pagat': '#mostrar-alumne #com-ha-pagat',
        perenne: '#mostrar-alumne #perenne'
    };
    function notice(message, isError) {
        var $status = $('#consulta-alumne-status');
        if (!$status.length) {
            $status = $('<p id="consulta-alumne-status" role="status" aria-live="polite" class="small mt-3"></p>');
            $('.mainpanel').prepend($status);
        }
        $status.text(message).toggleClass('text-danger', !!isError)
            .toggleClass('text-success', !isError && !!message && !/^(Carregant|Cercant|Consultant|Resultats)/i.test(message));
    }
    // The global economic panel has no place in V12. Retain the former
    // defensive capture against legacy economic edits, independent of the panel.
    if (typeof document.addEventListener === 'function') document.addEventListener('click', function(event){
        var edit=event.target && event.target.closest ?
            event.target.closest('#dades-pagament .editar-apartat, #dades-pagament .save-result, #dades-pagament .send-result') : null;
        if (!edit) return;
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        notice('Els camps econòmics llegats no es poden modificar directament. Utilitza el flux SIF corresponent.',true);
    },true);
    function errorMessage(xhr, fallback) {
        if (!xhr) return fallback;
        var body = xhr.responseJSON;
        // HTML preview endpoints still return typed JSON errors. jQuery does
        // not populate responseJSON when dataType was explicitly HTML.
        if (!body && typeof xhr.responseText === 'string' && xhr.responseText.length <= 8192 &&
            typeof xhr.getResponseHeader === 'function' &&
            /^application\/json(?:\s*;|$)/i.test(xhr.getResponseHeader('Content-Type') || '')) {
            try { body = JSON.parse(xhr.responseText); } catch (_) { /* use safe fallback */ }
        }
        return body && typeof body.message === 'string' ? body.message : fallback;
    }
    function request(action, data) {
        return $.ajax({
            url: api,
            method: 'GET',
            data: $.extend({ action: action }, data || {}),
            dataType: action === 'search' ? 'json' : 'html',
            cache: false,
            timeout: action === 'page' ? 25000 : 0
        });
    }
    function read(action, data, background) {
        // Read-only POST keeps student identifiers and search terms out of
        // access-log URLs. The backend checks READ, session and scoped CSRF.
        return $.ajax({
            url: api + '?action=' + encodeURIComponent(action),
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            contentType: 'application/json; charset=utf-8',
            dataType: ['usoc_entity_transfer_preview','usoc_entity_transfer_history','wallet_case_preview','wallet_retention_preview','usoc_entity_invoice_preview','usoc_student_invoice_preview','wallet_multi_origin_draft','wallet_multi_origin_preview','gift_course_draft','gift_course_preview','gift_right_draft','gift_right_preview','search', 'personal_fields', 'identity_fields', 'identity_preview', 'identity_projection_fields', 'identity_projection_preview', 'refund_summary', 'payment_balances', 'wallet_summary', 'wallet_intake_list', 'wallet_intake_preview', 'wallet_transfer_preview', 'wallet_transfer_draft', 'withdrawal_transfer_options', 'withdrawal_transfer_preview', 'economic_history', 'enrollment_invoices', 'enrollment_invoice_query', 'legacy_enrollment_invoices', 'course_change_context', 'course_change_target', 'course_change_preview'].indexOf(action) !== -1 ? 'json' : 'html',
            timeout: background ? 18000 : ((['personal_fields','identity_fields','identity_preview','identity_projection_fields','identity_projection_preview'].includes(action) && data && ['general','enrollment','payment'].includes(data.scope)) || ['withdrawal_transfer_options','withdrawal_transfer_preview','wallet_case_preview','wallet_retention_preview','wallet_intake_list','wallet_intake_preview',
                'wallet_transfer_draft','wallet_transfer_preview','wallet_multi_origin_draft','wallet_multi_origin_preview',
                'gift_course_draft','gift_course_preview','gift_right_draft','gift_right_preview','usoc_student_invoice_preview','usoc_entity_invoice_preview',
                'usoc_entity_transfer_preview','usoc_entity_transfer_history','search','list','student','notes','enrollment_invoice_query','enrollment_invoices','wallet_summary','enrollment_kind','cancellation_context','enrollment_academic'].includes(action) ? 25000 : 0),
            global: !background,
            data: JSON.stringify(data)
        });
    }
    function readList(ids, order, asc) {
        return read('list', {
            ids: ids, orderBy: order || 'cog', asc: asc === 0 ? 0 : 1
        });
    }
    function write(action, data) {
        return $.ajax({
            url: api + '?action=' + encodeURIComponent(action),
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            // A personal editor save must not hold the navigation indefinitely. A timeout
            // is an uncertain write, never an invitation to send it again.
            timeout: action === 'payer_v2' && data && data.op ? (data.op === 'confirm' ? 45000 : 25000) :
                action === 'terms_preview' ? 25000 : (action === 'terms_confirm' || ['withdrawal_transfer_confirm','wallet_case_confirm','wallet_retention_confirm','wallet_intake_confirm',
                'wallet_transfer_confirm','wallet_transfer_recover',
                'wallet_multi_origin_confirm','wallet_multi_origin_recover','gift_right_confirm','gift_right_recover',
                'gift_course_confirm','gift_course_recover','usoc_student_invoice_confirm','usoc_student_invoice_recover',
                'usoc_entity_invoice_confirm','usoc_entity_invoice_recover','usoc_entity_transfer_confirm','usoc_entity_transfer_recover'].includes(action) ||
                (['personal_save','identity_save','identity_projection_save'].includes(action) && data && ['general','enrollment','payment'].includes(data.scope)) ? 45000 : 0),
            data: JSON.stringify(data)
        });
    }
    function val(selector) {
        return String($(selector).val() || '').trim();
    }
    function selected(selector) {
        var control = $(selector);
        if (control.is('select')) return String(control.val() || '').trim();
        var value = $(selector + ' .element-selected').text().trim();
        return /qualsevol/i.test(value) ? '' : value;
    }
    // Use real, keyboard-accessible controls without fabricating any options.
    // The existing authorized page supplies the option texts and exact identifiers.
    function decorateSearch(root) {
        if (!root || typeof root.querySelector !== 'function') return;
        var card = root.querySelector('#mostrar-alumne');
        if (!card || card.dataset.v12Search === '1') return;
        card.dataset.v12Search = '1';
        var title = document.createElement('h3');
        title.className = 'v12-search-title';
        title.textContent = 'Cerca d’alumnes';
        var content = card.querySelector('.card-body');
        if (content && !card.querySelector(".v12-search-title")) content.prepend(title);
        card.querySelectorAll('.field-wrap').forEach(function (field) {
            var label = field.querySelector('label');
            var custom = field.querySelector('.select[id]');
            if (custom) {
                var control = document.createElement('select');
                control.id = custom.id;
                control.className = 'form-select v12-native-filter';
                var selection = (custom.querySelector('.element-selected') || {}).textContent || '';
                var seen = new Set();
                var any = document.createElement('option');
                any.value = ''; any.textContent = 'Qualsevol';
                control.append(any);
                custom.querySelectorAll('.select-list li').forEach(function (li) {
                    var value = li.textContent.trim();
                    if (!value || /qualsevol/i.test(value) || seen.has(value)) return;
                    seen.add(value);
                    var option = document.createElement('option');
                    option.value = value; option.textContent = value;
                    control.append(option);
                });
                control.value = seen.has(selection.trim()) ? selection.trim() : '';
                custom.replaceWith(control);
            }
            var input = field.querySelector('input[id],select[id]');
            if (input && label) label.htmlFor = input.id;
        });
        var date = card.querySelector('#data-baixa');
        if (date) date.type = 'date';
        var email = card.querySelector('#email');
        if (email) email.inputMode = 'email';
        card.querySelectorAll('.card-footer button').forEach(function (button) { button.type = 'button'; });
        var clear = card.querySelector('#eliminar-filtres');
        if (clear) { clear.classList.remove('cerca-av'); clear.style.removeProperty('display'); }
        var footer = card.querySelector('.card-footer');
        var search = card.querySelector('#cercar-alumne');
        if (footer && search) footer.prepend(search);
        if (footer && clear) footer.append(clear);
        var advanced = card.querySelector('#mostra-cerca-avancada');
        if (advanced) { advanced.textContent = 'Cerca avançada'; advanced.setAttribute('aria-expanded', 'false'); }
        if (clear) clear.textContent = 'Elimina filtres';
        var collapse = card.querySelector('#amaga-cerca-avancada');
        if (collapse) collapse.textContent = 'Amaga la cerca avançada';
        if (search) search.textContent = 'Cercar';
    }
    function collectFilters() {
        var filters = {};
        var advanced = $('#amaga-cerca-avancada').is(':visible');
        $.each(basicFields, function (field, selector) {
            if ((!advanced || field !== 'tel') && val(selector)) filters[field] = val(selector);
        });
        if (advanced) {
            $.each(advancedFields, function (field, selector) {
                if (val(selector)) filters[field] = val(selector);
            });
            $.each(advancedSelects, function (field, selector) {
                if (selected(selector)) filters[field] = selected(selector);
            });
        }
        return filters;
    }
    function searchedText(filters) {
        var labels = {
            dni: 'DNI', email: 'E-MAIL', nom: 'NOM', cog: 'COGNOMS',
            tel: 'TELÈFON', cert: 'CERTIFICAT', poblacio: 'POBLACIÓ',
            perfil: 'PERFIL', titol: 'TITULACIÓ', reclamat: 'RECLAMAT',
            'obs-pag': 'OBSERVACIONS PAGAMENT', obs: 'OBSERVACIONS',
            comentaris: 'COMENTARIS', 'data-baixa': 'DATA BAIXA',
            any: 'ANY', mes: 'MES', curs: 'CURS', inscrit: 'INSCRIT',
            'com-ha-pagat': 'COM HA PAGAT', perenne: 'PERENNE'
        };
        var parts = [];
        $.each(filters, function (field, value) {
            parts.push((labels[field] || field) + ' «' + value + '»');
        });
        // The display-only label has a 400-code-point server limit.
        // Keep all actual filters intact in the search request.
        var label = 'RESULTATS DE LA CERCA PER ' + parts.join(' i ');
        var chars = Array.from(label);
        return chars.length > 400 ? chars.slice(0, 399).join('') + '…' : label;
    }
    // Presentation only. Keep the original table nodes, IDs, permissions and event targets.
    function payerRequest(data,enrollmentId,student) {
        var req = write('payer_v2',$.extend({},data,{id:String(enrollmentId),dni:student}));
        return data.op === 'confirm' ? trackModalMutation(req) : req;
    }

    // The title retains its existing edit/add controls. Only the original
    // content is folded, never the navigation or a draft editor.
    function decorateProfileSections() {
        [['dades-personals', 'Dades personals', '.apartat'],
            ['observacions-generals', 'Observacions generals', 'div']].forEach(function (spec) {
            var section = $('#resultats-cerca').find('#' + spec[0]);
            var title = section.find('.titol-apartat').first();
            var content = section.children(spec[2]).first();
            if (section.length !== 1 || title.length !== 1 || content.length !== 1 ||
                title.find('.v3-profile-fold').length || (spec[0] === 'dades-personals' && !content.hasClass('apartat'))) return;
            var target = 'v3-profile-' + spec[0];
            content.attr('id', target).addClass('v3-profile-content');
            if (spec[0] === 'dades-personals' && !content.hasClass('v12-native-profile')) {
                var name = [content.find('#nom-cercat').text().trim(), content.find('#cognoms-cercat').text().trim()].filter(Boolean).join(' ');
                if (name) content.prepend($('<h3 class="v12-profile-name"></h3>').text(name));
                // Preserve original nodes/IDs for the bounded edit adapter.
                ['nom-cercat','cognoms-cercat','TIPUS_DOCUMENT','dni-cercat','PAIS_EMISSOR_DOCUMENT','email-cercat','telefon-cercat','adreca-cercat','codipostal-cercat','poblacio-cercat','provincia-cercat','PAIS_DOMICILI','perfil-cercat','titulacio-cercat'].forEach(function(key,i){
                    var field=content.find('[data-profile-field="'+key+'"], #'+key).closest('.field-wrap');
                    if(field.length===1)field.css('order',i+1);
                });
            }
            var button = $('<button type="button" class="v3-fold v3-profile-fold" aria-expanded="true"></button>')
                .attr('aria-controls', target).text(spec[1]);
            title.contents().filter(function () { return this.nodeType === 3; }).remove();
            title.prepend(button);
            if (spec[0] === 'dades-personals') {
                button.append($('<span class="v12-profile-subtitle"></span>').text('Última matrícula'));
                var edit = section.find('.v12-profile-actions .prisma-edit-general');
                if (edit.length===1 && edit.find('i.material-icons').length===1) {
                    edit.find('i.material-icons').replaceWith(infoOutlineIcon('Pencil'));
                }
            }
            button.on('click', function () {
                var expanded = button.attr('aria-expanded') === 'true';
                if (expanded && ((spec[0] === 'dades-personals' && personalEditor && personalEditor.scope === 'general') ||
                    (spec[0] === 'observacions-generals' && (String($('#consulta-alumne-note-text').val() || '').trim() || noteMutationInFlight || noteUncertain)))) {
                    notice('Desa o cancel·la l’edició abans de plegar aquest apartat.', true);
                    return;
                }
                button.attr('aria-expanded', String(!expanded));
                content.prop('hidden', expanded);
            });
        });
    }
    function expandProfileSection(id) {
        var button = $('#resultats-cerca #' + id + ' .v3-profile-fold[aria-expanded="false"]');
        if (button.length) button.trigger('click');
    }

    // The server selects WEB candidates and FAC044 calculates the actual
    // disposition. Never derive an amount from the student table or retry a
    // monetary command after an uncertain response.
    function withdrawalInputCents(value,cap) {
        var match=/^(0|[1-9][0-9]{0,9})(?:[,.]([0-9]{1,2}))?$/.exec(String(value).trim());
        if(!match) return null;
        var n=Number(match[1])*100+Number((match[2]||'').padEnd(2,'0'));
        return Number.isSafeInteger(n)&&n>=0&&n<=cap?n:null;
    }
    function withdrawalSourceEligible(item) {
        return !!item && Number.isSafeInteger(item.id) && item.id>0 && item.id<=2147483647 &&
            typeof item.case_id==='string' && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(item.case_id) &&
            Number.isSafeInteger(item.withdrawal_transfer_version) && item.withdrawal_transfer_version>0 &&
            Number.isSafeInteger(item.reserved) && item.reserved>0;
    }
    function renderWithdrawalTransfer(card,item,fixedDestination,courseChange) {
        if (!canEdit || !withdrawalSourceEligible(item)) return;
        var id=String(item.id), student=currentDni, version=academicDetailVersion, navVersion=navigationVersion;
        var viewId=courseChange?id:String(academicEnrollmentId);
        if (fixedDestination ? fixedDestination!==viewId || fixedDestination===id : viewId!==id) return;
        var box=$('<section class="v12-withdrawal-transfer mt-2"></section>').appendTo(card);
        var open=$('<button type="button" class="btn btn-outline-primary btn-sm"></button>')
            .text(fixedDestination?'Prepara traspàs a aquesta matrícula':'Prepara traspàs de diners').appendTo(box);
        var status=$('<p class="small mt-2 mb-1" role="status" aria-live="polite"></p>').appendTo(box);
        var inputs=$('<div class="v12-transfer-controls"></div>').appendTo(box);
        var inFlight=false, review=null;
        function current() {
            return academicDetailActive && currentDni===student && (courseChange?courseChange.current():String(academicEnrollmentId)===viewId) &&
                academicDetailVersion===version && navigationVersion===navVersion && box[0].isConnected;
        }
        function payload() {return {dni:student,id:id,case_id:item.case_id,version:item.withdrawal_transfer_version};}
        function money(cents) {return (cents/100).toLocaleString('ca-ES',{style:'currency',currency:'EUR'});}
        open.on('click',function(){
            if (!current() || mutationBusy() || inFlight) return;
            inFlight=true;open.prop('disabled',true);inputs.empty();review=null;
            status.text('Consultant matrícules de destinació…');
            read('withdrawal_transfer_options',payload()).done(function(reply){
                if (!current()) return;
                if (!reply || reply.ok!==true || !Array.isArray(reply.destinations) || typeof reply.lot_fingerprint!=='string' || !/^[a-f0-9]{64}$/.test(reply.lot_fingerprint) || !Array.isArray(reply.lots) || reply.lots.length<1 || reply.lots.length>100 ||
                    !reply.lots.every(function(l){return l&&typeof l.reference==='string'&&/^[a-f0-9]{8}$/.test(l.reference)&&Number.isSafeInteger(l.cents)&&l.cents>0;}) ||
                    reply.lots.reduce(function(n,l){return n+l.cents;},0)!==item.reserved ||
                    !reply.destinations.every(function(d){return d&&typeof d.id==='string'&&/^[1-9][0-9]{0,9}$/.test(d.id)&&
                        Number(d.id)<=2147483647&&d.id!==id&&typeof d.label==='string';})) {
                    status.text('No s’ha pogut verificar la llista de destinacions.');return;
                }
                var destinations=fixedDestination?reply.destinations.filter(function(d){return d.id===fixedDestination;}):reply.destinations;
                if (!destinations.length) {
                    status.text(fixedDestination?'Aquesta matrícula no és una destinació compatible amb la reserva.':'No hi ha cap matrícula pendent compatible amb aquest traspàs.');return;
                }
                status.text('La titularitat i l’import es verificaran al SIF.');
                var select=$('<select class="form-select form-select-sm" aria-label="Matrícula de destinació"></select>')
                    .append($('<option value="">Selecciona la matrícula de destinació</option>'));
                destinations.forEach(function(d){select.append($('<option></option>').val(d.id).text(d.label));});
                if(fixedDestination) select.val(fixedDestination).prop('disabled',true);
                function destination(){var chosen=String(select.val()||'');return fixedDestination&&chosen!==fixedDestination?'':chosen;}
                var label=$('<label class="d-block mb-2"></label>').text('Matrícula de destinació').append(select);
                var check=$('<button type="button" class="btn btn-outline-primary btn-sm me-2" disabled>Revisa el traspàs</button>');
                var confirm=$('<button type="button" class="btn btn-primary btn-sm" disabled>Confirma el traspàs</button>');
                var lots=$('<fieldset class="mb-2"></fieldset>').append($('<legend class="small fw-bold"></legend>').text('Imports a traspassar per cobrament'));
                var fields=[];
                reply.lots.forEach(function(l,i){
                    var entry=$('<label class="d-block mb-2"></label>').text('Cobrament '+l.reference+' · Reservat '+money(l.cents));
                    var field=$('<input type="text" inputmode="decimal" class="form-control form-control-sm" autocomplete="off">')
                        .attr('aria-label','Import a traspassar del cobrament '+l.reference).val((l.cents/100).toFixed(2).replace('.',','));
                    fields.push(field);lots.append(entry.append(field));
                });
                function selection(){
                    var values=fields.map(function(f,i){return withdrawalInputCents(f.val(),reply.lots[i].cents);});
                    return values.some(function(n){return n===null;})||!values.some(function(n){return n>0;})?null:values;
                }
                function lockFields(disabled){fields.forEach(function(f){f.prop('disabled',disabled);});}
                function invalidate(){
                    review=null;confirm.prop('disabled',true);var selected=selection();
                    check.prop('disabled',!destination()||!selected);
                    if(!selected)status.text('Indica imports vàlids, sense superar cada reserva.');
                    else {var amount=selected.reduce(function(n,v){return n+v;},0);
                        status.text('A traspassar: '+money(amount)+' · Romanent reservat: '+money(item.reserved-amount)+'. Cal revisar.');}
                }
                inputs.append(label,lots,check,confirm);
                if(fixedDestination) invalidate();
                select.on('change',invalidate);fields.forEach(function(f){f.on('input',invalidate);});
                check.on('click',function(){
                    var chosen=selection();
                    if (!current()||inFlight||mutationBusy()||!destination()||!chosen) return;
                    review=null;inFlight=true;select.prop('disabled',true);lockFields(true);check.prop('disabled',true);confirm.prop('disabled',true);
                    var command=payload();command.destination=destination();command.selection=chosen;command.lot_fingerprint=reply.lot_fingerprint;
                    var requested=chosen.reduce(function(n,v){return n+v;},0);
                    status.text('Verificant reserva, titularitat i consentiment…');
                    read('withdrawal_transfer_preview',command).done(function(r){
                        if (!current()) return;
                        if (!r||r.ok!==true||r.status!=='REVIEW'||r.case_id!==item.case_id||r.version!==item.withdrawal_transfer_version||
                            r.origin!==Number(id)||r.destination!==Number(command.destination)||!Number.isSafeInteger(r.amount_cents)||
                            r.amount_cents<=0||r.amount_cents!==requested||r.remaining_cents!==item.reserved-requested||!Number.isSafeInteger(r.receipt_count)||r.receipt_count<1||r.receipt_count>chosen.length||
                            !Number.isSafeInteger(r.source_invoice_count)||r.source_invoice_count<1||r.source_invoice_count>chosen.length||typeof r.approval_ready!=='boolean'||
                            (r.invoice_scope_count!==undefined&&(!Number.isSafeInteger(r.invoice_scope_count)||r.invoice_scope_count<0||r.invoice_scope_count>chosen.length))||
                            typeof r.scope_sha256!=='string'||!/^[a-f0-9]{64}$/.test(r.scope_sha256)) {
                            status.text('La revisió no és verificable. Torna a consultar l’expedient.');return;
                        }
                        if (r.approval_ready) {
                            review={destination:command.destination,digest:r.scope_sha256,amount:r.amount_cents,selection:chosen.slice()};
                            status.text('Traspàs '+(r.remaining_cents>0?'parcial':'íntegre')+' verificat: '+money(r.amount_cents)+'. Romanent reservat: '+money(r.remaining_cents)+'. Cobraments d’origen: '+r.receipt_count+' · Factures d’origen: '+r.source_invoice_count+(r.invoice_scope_count>0?' · Reassignacions fiscals: '+r.invoice_scope_count:'')+'.');
                            confirm.prop('disabled',false);
                        } else status.text('Import revisat: '+money(r.amount_cents)+' · Factures d’origen: '+r.source_invoice_count+'. Falta l’aprovació independent; encara no es pot confirmar.');
                    }).fail(function(){if(current())status.text('No s’ha pogut acreditar el traspàs. No s’ha modificat cap import.');})
                    .always(function(){inFlight=false;if(current()){select.prop('disabled',!!fixedDestination);lockFields(false);check.prop('disabled',false);}});
                });
                confirm.on('click',function(){
                    if (!current()||inFlight||mutationBusy()||!review||destination()!==review.destination||JSON.stringify(selection())!==JSON.stringify(review.selection)) return;
                    if (!window.confirm('Confirma el traspàs de '+money(review.amount)+' a la matrícula seleccionada?')) return;
                    var command=payload();command.destination=review.destination;command.scope_sha256=review.digest;command.selection=review.selection;command.lot_fingerprint=reply.lot_fingerprint;review=null;
                    inFlight=true;select.prop('disabled',true);lockFields(true);check.prop('disabled',true);confirm.prop('disabled',true);open.prop('disabled',true);
                    status.text('Registrant el traspàs…');
                    trackModalMutation(write('withdrawal_transfer_confirm',command)).done(function(r){
                        if (!current()) return;
                        if (r&&r.ok===true&&r.status==='PROJECTION_PENDING'&&r.case_id===item.case_id&&r.version===item.withdrawal_transfer_version+1) {
                            if (courseChange) {
                                courseChange.finish();
                                reloadRefunds();
                                return;
                            }
                            var view=box.closest('.v3-money');
                            $('<p role="status" class="alert alert-info"></p>').text('Traspàs registrat al SIF. Projecció WEB pendent; recupera l’expedient original a Gestió de devolucions.').prependTo(view);
                            refreshWalletAfterEffect(view);
                        } else status.text('Resultat no confirmat. Consulta l’expedient original abans de cap altra operació.');
                    }).fail(function(){if(current())status.text('Resultat no confirmat. Actualitza l’expedient original; no repeteixis el traspàs.');})
                    .always(function(){inFlight=false;}); // no automatic retry
                });
            }).fail(function(){if(current())status.text('Traspàs no disponible. Revisa els permisos o la connexió amb SIF.');})
            .always(function(){inFlight=false;if(current())open.prop('disabled',false);});
        });
    }

    // Exact outline vectors from the approved V12 HTML, not the legacy icon font.
    function setV12OutlineIcon(control, name) {
        var icons = {
            User: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2\"/><circle cx=\"12\" cy=\"7\" r=\"4\"/></svg>",
            Users: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2\"/><path d=\"M16 3.128a4 4 0 0 1 0 7.744\"/><path d=\"M22 21v-2a4 4 0 0 0-3-3.87\"/><circle cx=\"9\" cy=\"7\" r=\"4\"/></svg>",
            Gift: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M12 7v14\"/><path d=\"M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8\"/><path d=\"M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5\"/><rect x=\"3\" y=\"7\" width=\"18\" height=\"4\" rx=\"1\"/></svg>",
            Boxes: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M2.97 12.92A2 2 0 0 0 2 14.63v3.24a2 2 0 0 0 .97 1.71l3 1.8a2 2 0 0 0 2.06 0L12 19v-5.5l-5-3-4.03 2.42Z\"/><path d=\"m7 16.5-4.74-2.85\"/><path d=\"m7 16.5 5-3\"/><path d=\"M7 16.5v5.17\"/><path d=\"M12 13.5V19l3.97 2.38a2 2 0 0 0 2.06 0l3-1.8a2 2 0 0 0 .97-1.71v-3.24a2 2 0 0 0-.97-1.71L17 10.5l-5 3Z\"/><path d=\"m17 16.5-5-3\"/><path d=\"m17 16.5 4.74-2.85\"/><path d=\"M17 16.5v5.17\"/><path d=\"M7.97 4.42A2 2 0 0 0 7 6.13v4.37l5 3 5-3V6.13a2 2 0 0 0-.97-1.71l-3-1.8a2 2 0 0 0-2.06 0l-3 1.8Z\"/><path d=\"M12 8 7.26 5.15\"/><path d=\"m12 8 4.74-2.85\"/><path d=\"M12 13.5V8\"/></svg>",
            Info: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><path d=\"M12 16v-4\"/><path d=\"M12 8h.01\"/></svg>",
            ArrowLeftRight: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M8 3 4 7l4 4\"/><path d=\"M4 7h16\"/><path d=\"m16 21 4-4-4-4\"/><path d=\"M20 17H4\"/></svg>",
            CircleX: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><path d=\"m15 9-6 6\"/><path d=\"m9 9 6 6\"/></svg>",
            ReceiptText: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M13 16H8\"/><path d=\"M14 8H8\"/><path d=\"M16 12H8\"/><path d=\"M4 3a1 1 0 0 1 1-1 1.3 1.3 0 0 1 .7.2l.933.6a1.3 1.3 0 0 0 1.4 0l.934-.6a1.3 1.3 0 0 1 1.4 0l.933.6a1.3 1.3 0 0 0 1.4 0l.933-.6a1.3 1.3 0 0 1 1.4 0l.934.6a1.3 1.3 0 0 0 1.4 0l.933-.6A1.3 1.3 0 0 1 19 2a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1 1.3 1.3 0 0 1-.7-.2l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.934.6a1.3 1.3 0 0 1-1.4 0l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-1.4 0l-.934-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-.7.2 1 1 0 0 1-1-1z\"/></svg>",
            Award: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526\"/><circle cx=\"12\" cy=\"8\" r=\"6\"/></svg>",
            Wallet: "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1\"/><path d=\"M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4\"/></svg>"
        };
        if (!control.length || !Object.prototype.hasOwnProperty.call(icons,name)) return;
        // Only trusted static vectors; IDs, permissions, accessible names and handlers stay on the control.
        control.attr('data-v12-icon',name).removeClass('material-icons').empty().append($(icons[name]).attr('class','v12-outline-icon').attr('focusable','false'));
    }
    // Inline, decorative vectors for labelled controls. Never replace the
    // action itself, its accessible name, event handlers or permission checks.
    function infoOutlineIcon(name) {
        var paths = {
            Book:'<path d="M12 7c-3-3-7-3-10-2v15c3-1 7-1 10 2 3-3 7-3 10-2V5c-3-1-7-1-10 2v15"/>',
            Contact:'<rect x="3" y="4" width="18" height="17" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M7 18v-1a5 5 0 0 1 10 0v1M8 4V2m8 2V2"/>',
            Clipboard:'<rect x="5" y="4" width="14" height="18" rx="2"/><rect x="9" y="2" width="6" height="4" rx="1"/><path d="M9 10h6m-6 4h6m-6 4h4"/>',
            Card:'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 9h20"/>',
            Pencil:'<path d="m15 5 4 4M4 20l5-1L21 7a2 2 0 0 0-4-4L5 15z"/>',
            Link:'<path d="M10 13a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-2 2M14 11a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l2-2"/>'
        };
        if (Object.prototype.hasOwnProperty.call(paths,name)) return $('<svg class="info-outline-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'+paths[name]+'</svg>');
        var holder = $('<span></span>');
        setV12OutlineIcon(holder,name);
        return holder.children('svg').addClass('info-outline-icon');
    }
    function decorateStudent() {
        decorateProfileSections();
        var root = $('#resultats-cerca').removeClass('card-blau');
        var allGroup = root.find('#tots-cursos');
        var allRows = allGroup.find('table').children('tbody').children('tr');
        var all = allRows.length;
        var grouped = root.find('.regCursos').not(allGroup);
        // The original groups cover only selected temporal states. Restore the
        // V12 'Altres inscripcions' group from the authoritative all-records
        // list, but never misclassify rows when a grouped query failed.
        if (all && grouped.length === 4 && !grouped.find('.alert-warning').length &&
            !allGroup.find('.alert-warning').length && !root.find('#cursos-altres').length) {
            var known = new Set();
            grouped.find('.cns-academic-enrollment, .v12-scoped-info').each(function () { known.add(this.id.replace(/^(info-academic-|scope-info-)/,'')); });
            var other = allRows.filter(function () {
                var info = $(this).find('.cns-academic-enrollment, .v12-scoped-info').first();
                var id = String(info.attr('id') || '').replace(/^(info-academic-|scope-info-)/,'');
                return info.length && !known.has(id);
            });
            if (other.length) {
                var section = $('<div id="cursos-altres" class="regCursos"></div>');
                var tableCopy = allGroup.find('table').first().clone();
                tableCopy.children('tbody').empty().append(other.clone());
                section.append($('<p class="titol-apartat"></p>').text('Altres inscripcions'), tableCopy);
                section.insertAfter(grouped.last());
            }
        }
        // Bootstrap's .d-flex is !important: inline .toggle() cannot hide it.
        // Keep the all-records DOM available to scoped monetary readers even
        // while grouped mode is visible. Never reveal empty sections.
        allGroup.removeClass('d-flex').css('display','').prop('hidden',true);
        var allToggle = root.find('#mostra-tots-registres');
        if (all) allToggle.attr({'data-v3-count':all,'aria-controls':'tots-cursos','aria-expanded':'false'}).text('Mostra tots els registres (' + all + ')');
        else if (allGroup.attr('data-v12-verified-count') === '0') allToggle.prop('disabled',true)
            .text('Tots els registres (0)').attr('title','No hi ha inscripcions consultables');
        else allToggle.prop('disabled',true).attr('title','No s’ha pogut obtenir el llistat complet');
        // If a temporal query failed, a visible reminder directs the user to
        // the independently verified total rather than hiding unmatched rows.
        if (all && allGroup.attr('data-v12-verified-count') !== undefined &&
            (grouped.find('.alert-warning').length || allGroup.find('.alert-warning').length)) {
            allGroup.before($('<p class="v12-scope-notice" role="status"></p>')
                .text('Algunes matrícules no s’han pogut classificar completament. Consulta Tots els registres.'));
        }
        // If the all-records query failed, preserve its real warning instead
        // of silently hiding it behind a disabled switch.
        if (!all && allGroup.find('.alert-warning').length) allGroup.prop('hidden',false);
        root.find('.regCursos').each(function () {
            var group = $(this), title = group.children('.titol-apartat').first();
            var table = group.find('table');
            if (group.hasClass('v3-group')) return;
            var rows = table.children('tbody').children('tr');
            if (!title.length || !rows.length) {
                if (!group.find('.alert-warning').length) group.addClass('v12-empty-group').prop('hidden',true);
                else group.addClass('v3-group');
                return;
            }
            var block = title.nextAll().filter(function () { return $(this).is('table') || $(this).find('table').length > 0; });
            if (!block.length) return;
            var panelId = 'v3-group-' + group.attr('id');
            block.wrapAll($('<div class="v3-rows"></div>').attr('id', panelId));
            group.addClass('v3-group');
            var button = $('<button type="button" class="v3-fold" aria-expanded="true"></button>')
                .attr('aria-controls', panelId).text(title.text().trim())
                .append($('<span></span>').text(rows.length));
            title.empty().append(button);
            button.on('click', function () {
                var expanded = button.attr('aria-expanded') === 'true';
                button.attr('aria-expanded', String(!expanded));
                group.children('.v3-rows').prop('hidden', expanded);
            });
            // Hidden eighth WEB type column stays available to existing code,
            // but must not consume table width or contribute a bogus header.
            table.addClass('v12-enrollment-table');
            table.find('thead th').attr('scope','col');
            rows.each(function () {
                var cells = $(this).children('td');
                // The original row also contains a hidden eighth cell with the WEB type.
                // Identify the action cell by the canonical scoped info control.
                var info = cells.find('.cns-academic-enrollment, .v12-scoped-info').first();
                if (cells.length < 7 || !info.length) return;
                var actions = info.closest('td');
                var month = cells.eq(2), rawMonth = month.text().trim();
                var months = ['Gener','Febrer','Març','Abril','Maig','Juny','Juliol','Agost','Setembre','Octubre','Novembre','Desembre'];
                if (/^(?:0?[1-9]|1[0-2])$/.test(rawMonth) && !month.children().length)
                    month.attr('data-v12-month-number',rawMonth).text(months[Number(rawMonth)-1]);
                var state = cells.eq(4).children('span').first();
                var colors = {'INSCRIT':'green','NO INSCRIT':'amber','BAIXA':'red','CANVI':'purple','DUPLICAT':'grey','MORÒS':'red'};
                var key = state.text().trim().toUpperCase();
                if (Object.prototype.hasOwnProperty.call(colors, key)) state.addClass('v3-state v3-' + colors[key]);
                // Preserve WEB's actual type, not a guess from the course title.
                var kind = cells.eq(0).find('.prisma-enrollment-kind');
                var kinds = {lightBlue:'Individual',lightPurple:'PACK',lightOrange:'GRUP',lightGreen:'REGAL'};
                Object.keys(kinds).forEach(function (style) {
                    if (kind.hasClass(style)) {
                        kind.attr('data-v12-kind',kinds[style]);
                        setV12OutlineIcon(kind,{lightBlue:'User',lightPurple:'Boxes',lightOrange:'Users',lightGreen:'Gift'}[style]);
                    }
                });
                // Keep row-level economic/certificate signals independent of
                // the inscription status. The native source defines these tones.
                ['danger','warning','info','success'].forEach(function (tone) {
                    if (state.closest('tr').hasClass('text-' + tone)) {
                        cells.eq(1).add(cells.eq(2)).add(cells.eq(3)).add(cells.eq(5)).addClass('v12-row-' + tone);
                    }
                });
                var enrollmentId = String(info.attr('id') || '').replace(/^info-academic-/, '');
                if ($(this).attr('data-v12-incomplete') !== '1' && info.length && /^info-academic-[1-9][0-9]{0,9}$/.test(info.attr('id'))) {
                    $('<button type="button" class="btn material-icons v3-wallet p-0 ms-2" title="Gestió de diners · Consulta" aria-label="Gestió de diners">account_balance_wallet</button>')
                        .insertAfter(info).on('click', function () {
                            if (Number(enrollmentId) <= 2147483647 && navigationAllowed()) openAcademicDetail(enrollmentId, false, 'money');
                        });
                }
                // Preserve WEB's original per-enrollment reference. A SIF-only
                // invoice may enable the action only after positive scoped evidence.
                var invoice = actions.find('.cns-factura, .cns-factura-hide').first();
                var scopedId = /^scope-info-([1-9][0-9]{0,9})$/.exec(info.attr('id') || '');
                var invoiceId = invoice.attr('id') || '';
                if (!invoice.length && scopedId && info.attr('data-enrollment-id') === scopedId[1] &&
                    Number(scopedId[1]) <= 2147483647) invoiceId = 'factura-' + scopedId[1];
                if (/^factura-[1-9][0-9]{0,9}$/.test(invoiceId) && Number(invoiceId.slice(8)) <= 2147483647) {
                    var invoiceEnabled = $('meta[name="prisma-uc007-query"], meta[name="prisma-uc007-invoice-entry"], meta[name="prisma-enrollment-invoices"], meta[name="prisma-legacy-enrollment-invoices"]').length > 0;
                    var rowLinked = $(this).attr('data-v12-invoice-linked');
                    var linked = rowLinked === '1' || (rowLinked === undefined && invoice.length && invoice.hasClass('cns-factura') && !invoice.hasClass('no-disponible'));
                    var invoiceLabel=!invoiceEnabled?'Consulta de factures no habilitada':linked?'Consulta factures de la matrícula':'La factura de la inscripció no està disponible';
                    var invoiceButton = $('<button type="button" class="btn p-0 cns-factura material-icons">receipt_long</button>')
                        .attr({id:invoiceId, 'data-v12-invoice-linked':linked?'1':'0',
                            title:invoiceLabel,'aria-label':invoiceLabel}).prop('disabled', !invoiceEnabled || !linked);
                    if (invoice.length) invoice.replaceWith(invoiceButton); else actions.append(invoiceButton);
                }
                // The certificate used an <i> as a mouse-only control.
                // Preserve its exact enrollment ID and availability as a real button.
                actions.find('i.cns-certificat, i.cns-certificat-inscrit, i.cns-certificat-hide, i.cns-certificat-inscrit-hide').each(function () {
                    var icon = $(this);
                    if (!/^certificat-[1-9][0-9]{0,9}$/.test(icon.attr('id') || '')) return;
                    var unavailable = icon.hasClass('no-disponible') || icon.hasClass('cns-certificat-hide') ||
                        icon.hasClass('cns-certificat-inscrit-hide');
                    var mode = icon.hasClass('cns-certificat-inscrit') ? 'cns-certificat-inscrit' : 'cns-certificat';
                    var label = icon.attr('title') || 'Consulta certificat';
                    if (mode === 'cns-certificat-inscrit' && !canEdit) {
                        unavailable = true;
                        label = 'Cal permís d’edició per consultar el certificat d’inscripció';
                    }
                    icon.replaceWith($('<button type="button" class="btn p-0 material-icons">workspace_premium</button>')
                        .addClass(mode).attr({id:icon.attr('id'),title:label,'aria-label':label}).prop('disabled',unavailable));
                });
                actions.find('i.canvi-curs-hide, i.donar-baixa-hide').each(function () {
                    var icon = $(this);
                    var change = icon.hasClass('canvi-curs-hide');
                    var label = icon.attr('title') || (change ? 'Canvi de curs no disponible' : 'Baixa no disponible');
                    icon.replaceWith($('<button type="button" class="btn material-icons no-disponible"></button>')
                        .addClass(change ? 'canvi-curs-hide' : 'donar-baixa-hide')
                        .attr({id:icon.attr('id'),title:label,'aria-label':label})
                        .text(change ? 'swap_horizontal_circle' : 'cancel').prop('disabled',true));
                });
                // The prototype places six actions in one ordered strip.
                // Move existing controls, keeping IDs, handlers and disabled policy.
                var strip = $('<div class="v12-action-strip"></div>');
                [['.cns-academic-enrollment, .v12-scoped-info','Info'],
                    ['.prisma-course-change-context, .canvi-curs-hide','ArrowLeftRight'],
                    ['.prisma-cancellation-context, .donar-baixa-hide','CircleX'],['.cns-factura','ReceiptText'],
                    ['.cns-certificat, .cns-certificat-inscrit, .cns-certificat-hide, .cns-certificat-inscrit-hide','Award'],
                    ['.v3-wallet','Wallet']].forEach(function (entry) {
                    var control=actions.find(entry[0]).first();
                    // A missing action occupies its original slot as a genuinely
                    // disabled icon, never a new endpoint or an active control.
                    if (!control.length) {
                        var unavailable={Info:'Consulta informació',ArrowLeftRight:'Canvi de curs',
                            CircleX:'Donar de baixa',ReceiptText:'Consulta factures',Award:'Consulta certificat',Wallet:'Gestió de diners'}[entry[1]]+' · no disponible';
                        control=$('<button type="button" class="v12-action-unavailable" disabled></button>')
                            .attr({title:unavailable,'aria-label':unavailable});
                    }
                    setV12OutlineIcon(control,entry[1]);
                    control.appendTo(strip);
                });
                actions.find('.text-accio').each(function () {
                    // WEB creates empty certificate/action placeholders in
                    // many rows. Do not turn them into tiny empty badges.
                    var note = $(this);
                    if (!note.text().trim() && !note.children().length) {
                        note.remove();
                        return;
                    }
                    note.addClass('v12-enrollment-note').appendTo(cells.eq(5));
                });
                actions.children('div').filter(function () {
                    return !$(this).find('button, i, a, input').length && !$(this).text().trim();
                }).remove();
                actions.append(strip);
                actions.addClass('v3-actions').find('[title]').each(function () {
                    if (!this.hasAttribute('aria-label')) $(this).attr('aria-label', this.title);
                });
            });
        });
        // Recovery profile has its own table, outside .regCursos.
        root.find('.v12-recovery-enrollment-table .v12-scoped-info').each(function(){
            var info=$(this), id=String(info.attr('data-enrollment-id')||'');
            if (!/^[1-9][0-9]{0,9}$/.test(id)||Number(id)>2147483647) return;
            var linked=info.closest('tr').attr('data-v12-invoice-linked')==='1';
            var enabled=$('meta[name="prisma-uc007-query"], meta[name="prisma-uc007-invoice-entry"], meta[name="prisma-enrollment-invoices"], meta[name="prisma-legacy-enrollment-invoices"]').length>0;
            var label=linked?'Consulta factures de la matrícula':'La factura de la inscripció no està disponible';
            var btn=$('<button type="button" class="btn p-0 cns-factura material-icons">receipt_long</button>')
                .attr({id:'factura-'+id,'data-v12-invoice-linked':linked?'1':'0',title:label,'aria-label':label}).prop('disabled',!enabled||!linked);
            setV12OutlineIcon(btn,'ReceiptText');btn.insertAfter(info);
        });
        verifyVisibleInvoiceLinks();
    }

    var invoiceLinkObserver = null;
    // Only on-screen rows without a WEB reference; no whole-profile N+1 burst.
    // Reuse existing authenticated contextual read; no new query, rights or flag.
    function verifyVisibleInvoiceLinks() {
        if (invoiceLinkObserver) invoiceLinkObserver.disconnect();
        var query = $('meta[name="prisma-uc007-query"]').attr('content') === '1';
        if (!query && $('meta[name="prisma-enrollment-invoices"]').attr('content') !== '1') return;
        var student=currentDni, version=navigationVersion, seen=new Set(), queue=[], active=0;
        var controls=$('#resultats-cerca .cns-factura[data-v12-invoice-linked="0"]');
        function current(){return student===currentDni && version===navigationVersion;}
        function setResult(id,linked,title){
            if (!current()) return;
            controls.filter(function(){return this.id==='factura-'+id;}).attr('title',title).attr('aria-label',title)
                .attr('data-v12-invoice-linked',linked?'1':'0').prop('disabled',!linked);
        }
        function pump(){
            while(current() && active<2 && queue.length){
                (function(id){
                    active++;
                    var input={id:id,dni:student};if(query) input.offset=0;
                    read(query?'enrollment_invoice_query':'enrollment_invoices',input,true).done(function(result){
                        if (!current()) return;
                        var valid=result && result.ok===true && result.id===Number(id) &&
                            result.coverage==='SELECTED_DOCUMENTS' && Array.isArray(result.documents) &&
                            result.documents.every(function(row){return row && typeof row.reference==='string';});
                        // A document without a visible number must not mask another
                        // positively linked invoice in the same authorized selection.
                        var linked=!!(valid && result.documents.some(function(row){return row.reference.trim().length>0;}));
                        setResult(id,linked,linked?'Consulta factures de la matrícula':valid?'La factura de la inscripció no està disponible':'Vinculació SIF no verificada');
                    }).fail(function(){setResult(id,false,'Vinculació SIF no verificada');}).always(function(){active--;pump();});
                })(queue.shift());
            }
        }
        function enqueue(control){
            var match=/^factura-([1-9][0-9]{0,9})$/.exec(control.id);
            if (!current() || !match || Number(match[1])>2147483647 || seen.has(match[1])) return;
            seen.add(match[1]);queue.push(match[1]);pump();
        }
        if (typeof window.IntersectionObserver==='function') {
            invoiceLinkObserver=new window.IntersectionObserver(function(entries,observer){
                if (!current()){observer.disconnect();return;}
                entries.forEach(function(entry){if(entry.isIntersecting){observer.unobserve(entry.target);enqueue(entry.target);}});
            });
            controls.each(function(){invoiceLinkObserver.observe(this);});
        } else controls.filter(':visible').each(function(){enqueue(this);});
    }

    function toggleEnrollmentGroups() {
        var $all = $('#tots-cursos');
        if (!$all.length || $(this).prop('disabled')) return;
        var showingAll = $all.prop('hidden');
        $all.prop('hidden',!showingAll);
        $('#resultats-cerca .regCursos').not($all).each(function () {
            $(this).prop('hidden', showingAll || $(this).hasClass('v12-empty-group'));
        });
        var count = $(this).attr('data-v3-count');
        $(this).attr('aria-expanded', String(showingAll)).text((showingAll ? 'Separa per estat' : 'Mostra tots els registres') +
            (count ? ' (' + count + ')' : ''));
    }

    // Scoped, read-only SIF limit for each distinct enrollment (the grouped and
    // ungrouped tables share it). Never infer transferable money from WEB or a case sum.
    var rowWalletRequests=[], rowWalletGeneration=0, rowWalletSnapshot=null;
    function rowWalletAvailability(reply,id) {
        if (!reply || reply.ok!==true || reply.id!==Number(id) || reply.read_only!==true ||
            reply.coverage!=='SELECTED_ENROLLMENT_WALLET' || !reply.metrics) return null;
        var keys=['original','returned','retained','available','committed','undecided'];
        var metrics=reply.metrics;
        if (Object.keys(metrics).length!==keys.length || !keys.every(function(k){
            return Object.prototype.hasOwnProperty.call(metrics,k) &&
                (metrics[k]===null || (Number.isSafeInteger(metrics[k]) && metrics[k]>=0 && metrics[k]<=999999999999));
        })) return null;
        if (reply.status==='GIFT_ENTITLEMENT' && keys.every(function(k){return metrics[k]===null;})) return 'GIFT';
        if (reply.status!=='CALCULATED' || !keys.filter(function(k){return k!=='returned';}).every(function(k){
            return Number.isSafeInteger(metrics[k]);
        }) || metrics.available>metrics.retained) return null;
        if (Object.prototype.hasOwnProperty.call(reply,'transfer_available_cents') ||
            Object.prototype.hasOwnProperty.call(reply,'transfer_restriction')) {
            if (reply.transfer_available_cents!==0 || reply.transfer_restriction!=='HISTORICAL_PROVENANCE_ONLY') return null;
            return 0;
        }
        return metrics.available;
    }
    function rowWalletReviewReason(reply,id) {
        if (!reply || reply.ok!==true || reply.id!==Number(id) || reply.read_only!==true ||
            reply.coverage!=='SELECTED_ENROLLMENT_WALLET' || reply.status!=='REVIEW' || !reply.metrics ||
            Object.keys(reply.metrics).length!==6 ||
            !['original','returned','retained','available','committed','undecided'].every(function(key){
                return reply.metrics[key]===null;
            })) return null;
        return ['OWNER_DISABLED','FENCE_DISABLED','EVIDENCE_UNRECONCILED','OWNER_NOT_PROVISIONED','OWNER_PERMISSIONS_UNSAFE','OWNER_CONTRACT_INVALID'].indexOf(reply.reason)!==-1 ? reply.reason : null;
    }
    function rowWalletReviewText(reason) {
        switch(reason) {
            case 'OWNER_DISABLED': return 'Disponibilitat no acreditada · propietari econòmic no habilitat';
            case 'FENCE_DISABLED': return 'Disponibilitat no acreditada · conciliació compartida no habilitada';
            case 'EVIDENCE_UNRECONCILED': return 'Disponibilitat no acreditada · revisió de procedència pendent';
            case 'OWNER_NOT_PROVISIONED': return 'Disponibilitat no acreditada · falta configurar el servei econòmic';
            case 'OWNER_PERMISSIONS_UNSAFE': return 'Disponibilitat no acreditada · cal revisar els permisos del servei econòmic';
            case 'OWNER_CONTRACT_INVALID': return 'Disponibilitat no acreditada · configuració del servei econòmic incompleta';
            case 'ACCESS_DENIED': return 'Disponibilitat no acreditada · sense permís de consulta';
            default: return 'Disponibilitat no acreditada';
        }
    }
    function rowPaymentBalance(row,id,native) {
        if (!row || row.id!==Number(id) ||
            (native?row.status!=='SIF_VERIFIED':['WEB_ONLY','RECEIPTS_MATCHED','REVIEW','NOT_APPLICABLE'].indexOf(row.status)===-1)) return null;
        if (Object.prototype.hasOwnProperty.call(row,'payment_scope_id') &&
            row.payment_scope_id!==null && (!Number.isSafeInteger(row.payment_scope_id)||row.payment_scope_id<0||row.payment_scope_id>2147483647)) return null;
        var unknown=row.status==='REVIEW'||row.status==='NOT_APPLICABLE';
        if (!['total_cents','paid_cents','pending_cents'].every(function(key){
            return unknown?row[key]===null:Number.isSafeInteger(row[key])&&row[key]>=0&&row[key]<=999999999999;
        }) || (!unknown&&row.pending_cents!==Math.max(0,row.total_cents-row.paid_cents))) return null;
        return row;
    }
    function rowBalanceBatch(reply,ids) {
        if (!reply||reply.ok!==true||reply.read_only!==true||reply.coverage!=='SELECTED_ENROLLMENT_BALANCES'||
            !Array.isArray(reply.rows)||reply.rows.length!==ids.length) return null;
        var result=Object.create(null);
        for (var i=0;i<reply.rows.length;i++) {
            var row=reply.rows[i],id=row&&String(row.id);
            if (ids.indexOf(id)===-1||result[id]||!rowPaymentBalance(row,id,false)) return null;
            result[id]=row;
        }
        return result;
    }
    function balanceSource(row) {
        return row.status==='SIF_VERIFIED'?'SIF · obligació acreditada':
            row.status==='RECEIPTS_MATCHED'?'WEB · rebuts SIF contrastats':
            row.status==='WEB_ONLY'?'WEB · pendent de conciliació':
            row.status==='NOT_APPLICABLE'?'No aplicable al dret de regal':
            row.status==='CONFLICT'?'Discrepància entre WEB i SIF · actualitza la consulta':'Import no acreditat';
    }
    function balanceCurrency(n) {return new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'}).format(n/100);}
    function combineBalance(previous,next) {
        if (!previous) return next;
        if (!next) return previous;
        // A disagreement between independent reads must never create a new
        // apparently verified debt. A refresh obtains both snapshots again.
        if (previous.status==='CONFLICT') return previous;
        // A scope change is a conflict even when the visible amounts agree.
        if (Number.isSafeInteger(previous.payment_scope_id) && Number.isSafeInteger(next.payment_scope_id) &&
            previous.payment_scope_id!==next.payment_scope_id)
            return {status:'CONFLICT',pending_cents:null};
        if ((previous.status==='NOT_APPLICABLE'&&next.pending_cents!==null)||
            (next.status==='NOT_APPLICABLE'&&previous.pending_cents!==null))
            return {status:'CONFLICT',pending_cents:null};
        if (previous.pending_cents!==null && next.pending_cents!==null &&
            (previous.total_cents!==next.total_cents||previous.paid_cents!==next.paid_cents))
            return {status:'CONFLICT',pending_cents:null};
        var selected=next.status==='SIF_VERIFIED'?next:previous.status==='SIF_VERIFIED'?previous:next;
        // The native wallet projection owns amounts, not the WEB IDPAG
        // anchor. Preserve the newest explicit anchor beside verified amounts.
        var scoped=Object.prototype.hasOwnProperty.call(next,'payment_scope_id')?next:
            Object.prototype.hasOwnProperty.call(previous,'payment_scope_id')?previous:null;
        return scoped?Object.assign({},selected,{payment_scope_id:scoped.payment_scope_id}):selected;
    }
    // Count only individually verified, different payment scopes. A shared
    // IDPAG cannot be offered as a direct source for its own sibling even
    // when the sibling has a positive member wallet. Unknown is not zero.
    function otherWalletSourceAmount(id,source,available,scopes) {
        if (source===id) return 0;
        var value=available[source], origin=scopes[source], destination=scopes[id];
        if (value===0||value==='GIFT') return 0;
        if (Number.isSafeInteger(destination)&&destination>0&&origin===destination) return 0;
        // A destination IDPAG of 0 is an explicitly verified absence of
        // order; a source must have a positive, independent payment scope.
        if (!Number.isSafeInteger(value)||value<0||!Number.isSafeInteger(destination)||destination<0||
            !Number.isSafeInteger(origin)||origin<=0) return null;
        return value;
    }
    function otherWalletSources(id,ids,available,scopes) {
        var count=0,unknown=0;
        ids.forEach(function(source){
            var value=otherWalletSourceAmount(id,source,available,scopes);
            if(value===null) unknown++;
            else if(value>0) count++;
        });
        return {count:count,unknown:unknown};
    }
    function currentRowWalletSnapshot() {
        var snapshot=rowWalletSnapshot;
        return snapshot&&snapshot.generation===rowWalletGeneration&&snapshot.navigation===navigationVersion&&
            snapshot.student&&snapshot.student===currentDni?snapshot:null;
    }
    // Both the list and the modal must consume the same scoped response,
    // never parse formatted badges or assume that a shared IDPAG is credit.
    function compatibleOtherWalletSnapshot(id,body) {
        var snapshot=currentRowWalletSnapshot(),proof=body&&body.data('v12-payment-proof');
        // A more recent modal observation supersedes the older row list.
        // Never suggest a monetary source when the destination's payment
        // identity is no longer accredited by that same snapshot.
        return snapshot&&!(body&&body.data('v12-payment-error'))&&!(proof&&(
            proof.status==='CONFLICT'||(Object.prototype.hasOwnProperty.call(proof,'payment_scope_id')&&
                (!Number.isSafeInteger(proof.payment_scope_id)||proof.payment_scope_id!==snapshot.scopes[String(id)]))))?snapshot:null;
    }
    function snapshotOtherWalletAmount(id,source,body) {
        var snapshot=compatibleOtherWalletSnapshot(id,body);
        return snapshot?otherWalletSourceAmount(String(id),String(source),snapshot.available,snapshot.scopes):null;
    }
    function syncPaymentOtherWalletPill(body) {
        var pills=body.find('.info-payment-pills'), proof=body.data('v12-payment-proof');
        if(!pills.length)return;
        var snapshot=currentRowWalletSnapshot(), id=String(pills.attr('data-info-enrollment'));
        var localScope=proof&&proof.payment_scope_id;
        var compatible=snapshot&&proof&&(!Object.prototype.hasOwnProperty.call(proof,'payment_scope_id')||
            (Number.isSafeInteger(localScope)&&localScope===snapshot.scopes[id]));
        var hasSource=compatible&&proof&&Number.isSafeInteger(proof.pending_cents)&&proof.pending_cents>0&&
            otherWalletSources(id,snapshot.ids,snapshot.available,snapshot.scopes).count>0;
        pills.find('.info-payment-other-pill').text(hasSource?'Diners en altres inscripcions':'');
    }
    // One compact group below the course name, as in the approved prototype.
    // The independently refreshed readers own their own children.
    function rowEconomics(cell) {
        var group=cell.children('.v12-row-economic-badges').first();
        return group.length?group:$('<div class="v12-row-economic-badges"></div>').appendTo(cell);
    }
    function rowReadHint(cell,selector,detail) {
        cell.closest('tr').find(selector).each(function(){
            var control=$(this);
            var base=control.attr('data-v12-read-title');
            var label=control.attr('data-v12-read-label');
            if (base===undefined) {
                base=control.attr('title')||control.attr('aria-label')||'Consulta';
                label=control.attr('aria-label')||base;
                control.attr('data-v12-read-title',base).attr('data-v12-read-label',label);
            }
            // Keep the action and its accessible name; the detail is also read
            // independently inside the authorized modal, not only on hover.
            control.attr('title',detail?base+' · '+detail:base)
                .attr('aria-label',detail?label+' · '+detail:label);
        });
    }
    // Show positive, individually accredited balances first. Other student
    // records stay reachable in their own disclosure, never implied to be
    // compatible transfer sources. Moving a node preserves its click handler.
    function arrangeOtherWalletLinks(section) {
        if (!section || !section.querySelector) return;
        var confirmed=section.querySelector('.v12-other-list[data-other-positive]');
        var remaining=section.querySelector('.v12-other-list[data-other-review]');
        var empty=section.querySelector('.v12-other-empty');
        var disclosure=section.querySelector('.v12-other-review');
        if (!confirmed || !remaining || !empty || !disclosure) return;
        Array.from(section.querySelectorAll('button[data-other-enrollment]')).forEach(function(button){
            var evidence=button.querySelector('[data-other-wallet]');
            var target=evidence&&evidence.textContent.trim()?confirmed:remaining;
            if(button.parentNode!==target) {
                // Do not lose keyboard focus when a background read reorders a link.
                var focused=button.ownerDocument.activeElement===button;
                target.appendChild(button);
                if(focused) {
                    if(target===remaining) { disclosure.hidden=false; disclosure.open=true; }
                    button.focus({preventScroll:true});
                }
            }
        });
        empty.hidden=confirmed.children.length>0;
        var scopeNote=section.querySelector('.v12-other-scope');
        if(scopeNote)scopeNote.hidden=!confirmed.children.length;
        // A summary that disappears when the remaining list becomes empty
        // must not lose keyboard focus.
        if(!remaining.children.length&&disclosure.ownerDocument&&
            disclosure.contains(disclosure.ownerDocument.activeElement)&&confirmed.firstElementChild)
            confirmed.firstElementChild.focus({preventScroll:true});
        disclosure.hidden=remaining.children.length===0;
    }
    function syncOtherWalletLinks(section) {
        if (!section || !section.querySelectorAll) return;
        var destination=section.getAttribute('data-other-destination');
        var modalBody=section.closest('.modal-body'), body=modalBody?$(modalBody):null;
        section.querySelectorAll('[data-other-wallet]').forEach(function(label){
            var value=snapshotOtherWalletAmount(destination,label.getAttribute('data-other-wallet'),body);
            var text=Number.isSafeInteger(value)&&value>0?balanceCurrency(value)+' disponibles':'';
            label.textContent=text;
            var button=label.closest('button[data-other-enrollment]');
            if(button) {
                var base=button.getAttribute('data-other-label');
                if(base)button.setAttribute('aria-label',text?base+' · '+text:base);
            }
        });
        arrangeOtherWalletLinks(section);
    }
    function syncModalOtherWallets(body) {
        syncPaymentOtherWalletPill(body);
        syncWalletChoices(body.find('.v3-money'));
        if(body[0]&&typeof body[0].querySelectorAll==='function')
            body[0].querySelectorAll('.v3-money .v12-free-transfer').forEach(function(box){$(box).trigger('wallet:source-update');});
        if(body[0]&&typeof body[0].querySelectorAll==='function')
            body[0].querySelectorAll('.v3-money [data-other-destination]').forEach(syncOtherWalletLinks);
    }
    function invalidateRowWallets() {
        rowWalletGeneration += 1;
        rowWalletSnapshot=null;
        var requests=rowWalletRequests;
        rowWalletRequests=[];
        requests.forEach(cancelPending);
    }
    function loadRowWallets() {
        invalidateRowWallets();
        var generation=rowWalletGeneration, student=currentDni, version=navigationVersion;
        var rows=Object.create(null), balanceRows=Object.create(null), balances=Object.create(null), available=Object.create(null),
            scopes=Object.create(null), balanceErrors=Object.create(null), root=$('#resultats-cerca');
        root.find('.v12-wallet-availability,.v12-payment-balance,.v12-other-money').remove();
        var ownerDocument=root[0]&&root[0].ownerDocument;
        if(ownerDocument) {
            var openModalBody=ownerDocument.querySelector('#prisma-modal-academic-enrollment .modal-body');
            if(openModalBody)syncModalOtherWallets($(openModalBody));
        }
        root.find('.v12-enrollment-table .cns-academic-enrollment').each(function(){
            var match=/^info-academic-([1-9][0-9]{0,9})$/.exec(this.id || '');
            var tr=$(this).closest('tr');
            if (!match || Number(match[1])>2147483647 || tr.attr('data-v12-incomplete')==='1') return;
            var id=match[1], cell=tr.children('td').eq(5);
            if (!balanceRows[id]) balanceRows[id]=[];
            balanceRows[id].push(cell);
            rowReadHint(cell,'.cns-academic-enrollment','');
            if (!tr.find('.v3-wallet').length) return;
            if (!rows[id]) rows[id]=[];
            rows[id].push(cell);
        });
        var ids=Object.keys(rows), cursor=0, inflight=0;
        rowWalletSnapshot={generation:generation,student:student,navigation:version,ids:ids,available:available,scopes:scopes,balances:balances};
        function current(){return generation===rowWalletGeneration && version===navigationVersion && student && currentDni===student;}
        function render(id,value,pending,reason,accredited){
            if (!current()) return;
            rows[id].forEach(function(cell){
                if (!cell[0] || !cell[0].isConnected) return;
                cell.find('.v12-wallet-availability').remove();
                // Loading/unknown/zero are not economic badges. Never turn a
                // failed read into zero; the wallet action and detail retain it.
                var detail=pending?'Consultant disponibilitat…':value===null?rowWalletReviewText(reason):
                    value==='GIFT'?'Dret de regal, no és saldo dinerari':accredited>0?
                    balanceCurrency(accredited)+' acreditats · traspàs pendent de conciliació':
                    balanceCurrency(value)+' disponibles segons SIF · traspàs a validar';
                rowReadHint(cell,'.v3-wallet',detail);
                if (pending || value===null || value==='GIFT' || (value===0 && !(accredited>0))) return;
                var text=accredited>0?balanceCurrency(accredited)+' pendents de conciliació':
                    balanceCurrency(value)+' disponibles';
                $('<span class="v12-wallet-availability"></span>')
                    .toggleClass('v12-wallet-available',typeof value==='number' && value>0)
                    .toggleClass('v12-wallet-unknown',accredited>0)
                    .attr('title',accredited>0?'Procedència comptable acreditada; el traspàs encara no està autoritzat.':
                        'Import disponible segons el SIF. El traspàs requereix validar titularitat i destí a Gestió de diners.')
                    .text(text).appendTo(rowEconomics(cell));
            });
        }
        function renderBalances() {
            if (!current()) return;
            Object.keys(balanceRows).forEach(function(id){
                var row=balances[id], error=balanceErrors[id], sources=otherWalletSources(id,ids,available,scopes);
                balanceRows[id].forEach(function(cell){
                    if (!cell[0]||!cell[0].isConnected) return;
                    cell.find('.v12-payment-balance,.v12-other-money').remove();
                    if (error && (error!=='READ_UNAVAILABLE'||!row||row.status!=='SIF_VERIFIED')) {
                        rowReadHint(cell,'.cns-academic-enrollment',error==='ACCESS_DENIED'?'Pendent no acreditat · sense permís de consulta':
                            error==='SESSION_REQUIRED'?'Pendent no acreditat · sessió no disponible':
                            error==='SCOPE_CHANGED'?'Pendent no acreditat · matrícula modificada; torna a consultar':
                            'Pendent no acreditat · consulta no disponible');
                        return;
                    }
                    if (row && row.status==='CONFLICT') {
                        rowReadHint(cell,'.cns-academic-enrollment','Pendent de pagament no acreditat · '+balanceSource(row));
                        return;
                    }
                    rowReadHint(cell,'.cns-academic-enrollment',row?balanceSource(row):'');
                    if (!row||!Number.isSafeInteger(row.pending_cents)||row.pending_cents<=0) return;
                    $('<span class="v12-payment-balance"></span>').attr('title',balanceSource(row))
                        .toggleClass('v12-balance-unreconciled',row.status==='WEB_ONLY')
                        .text(balanceCurrency(row.pending_cents)+' pendents de pagar').appendTo(rowEconomics(cell));
                    // Use the prototype's short label only for a proven positive
                    // independent source. Unknown sources remain unknown in the detail.
                    if (sources.count>0) $('<span class="v12-other-money"></span>')
                        .attr('title','Consulta Gestió de diners. Cal acreditar titularitat i compatibilitat de cada origen i destí.'+
                            (sources.unknown>0?' Altres orígens no acreditats.':''))
                        .text('Diners en altres inscripcions').appendTo(rowEconomics(cell));
                });
            });
            if(ownerDocument) {
                var modalBody=ownerDocument.querySelector('#prisma-modal-academic-enrollment .modal-body');
                if(modalBody)syncModalOtherWallets($(modalBody));
            }
        }
        var balanceIds=Object.keys(balanceRows), batches=[];
        for (var startAt=0;startAt<balanceIds.length;startAt+=10) batches.push(balanceIds.slice(startAt,startAt+10));
        function balanceFailure(batch,reason) {
            batch.forEach(function(id){balanceErrors[id]=reason;delete scopes[id];});
            renderBalances();
        }
        function readNextBalances() {
            if (!current()||!batches.length) return;
            var batch=batches.shift();
            var req=read('payment_balances',{ids:batch.map(Number),dni:student},true);
            rowWalletRequests.push(req);
            req.done(function(reply){
                if (!current()) return;
                var result=rowBalanceBatch(reply,batch);
                if (!result) {balanceFailure(batch,'READ_UNAVAILABLE');return;}
                batch.forEach(function(id){
                    delete balanceErrors[id];
                    balances[id]=combineBalance(balances[id],result[id]);
                    if(balances[id].status==='CONFLICT') delete scopes[id];
                    else scopes[id]=result[id].payment_scope_id;
                });
                renderBalances();
            }).fail(function(xhr,reason){
                if (reason==='abort'||!current()) return;
                var status=xhr&&xhr.status;
                if (status===409 && batch.length>1) {
                    // Re-read smaller exact scopes; never reuse an old
                    // amount from the rejected batch or bypass a denial.
                    var middle=Math.ceil(batch.length/2);
                    batches.unshift(batch.slice(0,middle),batch.slice(middle));
                    return;
                }
                if (status===401||status===403) {
                    balanceFailure(batch.concat.apply(batch,batches),status===401?'SESSION_REQUIRED':'ACCESS_DENIED');
                    batches=[];
                } else balanceFailure(batch,status===409?'SCOPE_CHANGED':'READ_UNAVAILABLE');
            }).always(function(){
                rowWalletRequests=rowWalletRequests.filter(function(item){return item!==req;});
                readNextBalances();
            });
        }
        if ($('meta[name="prisma-economic-history"]').length) readNextBalances();
        // No new gates or role flags; use the existing read capability and the
        // server's own FAC044 VIEW ACL. No writer is called from this screen.
        if (!$('meta[name="prisma-economic-history"]').length || !$('meta[name="prisma-refund-summary"]').length) {
            ids.forEach(function(id){render(id,null,false);});
            return;
        }
        ids.forEach(function(id){render(id,null,true);});
        function pump(){
            while(current() && inflight<2 && cursor<ids.length) start(ids[cursor++]);
        }
        function start(id){
            inflight++;
            var req=read('wallet_summary',{id:id,dni:student},true);
            rowWalletRequests.push(req);
            req.done(function(reply){
                    if (!current()) return;
                    var reason=rowWalletReviewReason(reply,id);
                    var amount=rowWalletAvailability(reply,id);
                    var accredited=amount===0&&reply.transfer_restriction==='HISTORICAL_PROVENANCE_ONLY'?
                        reply.metrics.available:0;
                    render(id,amount,false,reason,accredited);
                    available[id]=amount;
                    var proof=typeof amount==='number'&&rowPaymentBalance(reply.payment_balance,id,true);
                    if (proof) {
                        balances[id]=combineBalance(balances[id],proof);
                        if(balances[id].status==='CONFLICT') delete scopes[id];
                    }
                    renderBalances();
                    // Only a verified deployment-wide owner/fence result can
                    // stop the queue. An individual reconciliation problem cannot.
                    if (['OWNER_DISABLED','FENCE_DISABLED','OWNER_NOT_PROVISIONED','OWNER_PERMISSIONS_UNSAFE','OWNER_CONTRACT_INVALID'].indexOf(reason)!==-1) {
                        while(cursor<ids.length) render(ids[cursor++],null,false,reason);
                    }
                })
                .fail(function(xhr,reason){
                    if(reason==='abort' || !current()) return;
                    var denied=xhr && xhr.status===403;
                    render(id,null,false,denied?'ACCESS_DENIED':null);
                    delete available[id];
                    renderBalances();
                    // A denial for one enrollment is not proof of denial for every other enrollment.
                })
                .always(function(){
                    rowWalletRequests=rowWalletRequests.filter(function(item){return item!==req;});
                    inflight--;
                    pump();
                });
        }
        pump();
    }

    // One scoped summary per student. Full history and decisions remain in the canonical FAC044 case.
    var refundSummary = null, refundRequest = null;
    // V12: incoming transfer is the same FAC044 operation with an explicit
    // source case and this enrollment as a fixed destination; not a new balance.
    function incomingWithdrawalSources(items,destination) {
        if (!Array.isArray(items) || !/^[1-9][0-9]{0,9}$/.test(destination) || Number(destination)>2147483647) return [];
        return items.filter(function(item){return withdrawalSourceEligible(item) && String(item.id)!==destination;});
    }
    function renderIncomingWithdrawal(panel,items) {
        if (!canEdit || !panel.closest('.v3-money').length) return;
        var destination=String(academicEnrollmentId);
        var sources=incomingWithdrawalSources(items,destination);
        if (!sources.length) return;
        var section=$('<section class="v12-other-enrollments v12-incoming-transfer mt-3"></section>').appendTo(panel);
        section.append($('<h3 class="v12-money-heading"></h3>').text('Utilitzar diners d’una altra inscripció'),
            $('<p class="small"></p>').text('Selecciona un expedient d’origen. Només es poden revisar reserves d’expedients pendents de decidir; no són saldo disponible.'));
        sources.forEach(function(item){
            var card=$('<article class="v12-refund-case"></article>').appendTo(section);
            card.append($('<p class="mb-1"></p>').text('Matrícula '+item.id+' · '+item.reference+' · '+item.label));
            renderWithdrawalTransfer(card,item,destination);
        });
    }
    function withdrawalCaseReference(reply) {
        if (reply?.ok !== true || reply.expects_case !== true || typeof reply.withdrawal_reference !== 'string'
            || !/^CANCEL-[a-f0-9]{32}$/.test(reply.withdrawal_reference)) return null;
        return reply.withdrawal_reference;
    }
    // The enrollment can also have earlier refunds. Only a unique reference
    // in the already scoped read model identifies this withdrawal.
    function withdrawalCaseGroup(related,reference,phase) {
        if (!Array.isArray(related) || typeof reference!=='string' || !/^CANCEL-[a-f0-9]{32}$/.test(reference)) return null;
        const matches=related.filter(item=>item.reference===reference);
        if (matches.length===1) return {current:matches[0],others:related.filter(item=>item!==matches[0]),notice:''};
        const notice=matches.length>1
            ? 'Hi ha més d’un expedient amb aquesta referència. Revisa la coincidència a Gestió de devolucions abans de continuar.'
            : phase==='REVIEW'
                ? 'La baixa està en revisió. La preparació no reserva diners ni confirma cap devolució.'
                : 'No es veu l’expedient d’aquesta baixa. Prem «Actualitza» per tornar-lo a consultar. Si continua sense aparèixer, revisa la referència a Gestió de devolucions abans de repetir cap tràmit.';
        return {current:null,others:related,notice};
    }
    // Only the canonical individually attributed case fields may be formatted
    // as money. Shared cases, closed cases and malformed amounts never yield totals.
    function rowRefundBadges(item) {
        if (!item || item.open!==true || typeof item.label!=='string') return [];
        var badges=[], label=item.label;
        var valid=function(n){return Number.isSafeInteger(n) && n>0 && n<=999999999999;};
        var format=new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'});
        var incident=label==='Incidència';
        var title=(incident?'Expedient en revisió':label)+' · Consulta l’expedient a Gestió de diners';
        var amount=function(value,text,tone){badges.push({text:format.format(value/100)+' '+text,tone:incident?tone+' v12-case-review':tone,title:title});};
        var hasAmount=valid(item.pending_return)||valid(item.pending_decision);
        if (!hasAmount) {
            badges.push({text:incident?'Revisa l’expedient':label,tone:incident?'v12-case-review':'',title:title});
        }
        if (valid(item.pending_return)) amount(item.pending_return,'pendents de retornar','v12-case-return');
        if (valid(item.pending_decision)) amount(item.pending_decision,
            label==='Pendent d’autorització'?'pendents d’autoritzar':'pendents de decidir','v12-case-decision');
        return badges;
    }
    function renderRefunds() {
        var root = $('#resultats-cerca');
        root.find('.v3-refund-badge').remove();
        var panels = $('.v3-refund-panel').empty();
        panels.filter('.info-payment-refund').removeClass('info-refund-empty');
        if (!refundSummary) {
            $('.v3-money').each(function(){syncWalletChoices($(this));});
            panels.text($('meta[name="prisma-refund-summary"]').length ? 'Consultant els expedients de devolució…' : 'Consulta d’expedients de devolució no habilitada en aquest entorn.');
            return;
        }
        if (refundSummary.enabled !== true) {
            $('.v3-money').each(function(){syncWalletChoices($(this));});
            panels.text('Consulta d’expedients de devolució no habilitada en aquest entorn.');
            return;
        }
        var items = refundSummary.items;
        if (Array.isArray(items)) {
            root.find('.cns-academic-enrollment').each(function () {
                var id = this.id;
                var open = items.filter(function (item) { return item && item.open===true && id === 'info-academic-' + item.id; });
                if (!open.length) return;
                var wallet = $(this).siblings('.v3-wallet');
                var titleCell=$(this).closest('tr').children('td').eq(5);
                var badges=$('<div class="v3-refund-badge v12-row-case-badges"></div>').appendTo(rowEconomics(titleCell));
                var format=new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'});
                open.forEach(function(item){
                    var reservedSource=withdrawalSourceEligible(item);
                    rowRefundBadges(item).forEach(function(badge){
                        var help=badge.title+(reservedSource && item.reserved===item.pending_decision?' · Reserva individual: traspàs a revisar':'');
                        $('<button type="button" class="btn v12-row-case"></button>')
                            .addClass(badge.tone).text(badge.text).attr('title',help).attr('aria-label',badge.text+' · '+help)
                            .on('click',function(){wallet.trigger('click');}).appendTo(badges);
                    });
                    // Case reservation amounts are separate from the free monetary
                    // limit: never add these together or infer availability.
                    if (reservedSource && item.reserved!==item.pending_decision) {
                        $('<button type="button" class="btn v12-row-case v12-case-transfer"></button>')
                            .text(format.format(item.reserved/100)+' reservats')
                            .attr('title','Consulta la reserva individual i les opcions de traspàs a Gestió de diners')
                            .on('click',function(){wallet.trigger('click');}).appendTo(badges);
                    }
                });
            });
        }
        panels.each(function () {
            var panel = $(this);
            const enrollment = panel.attr('data-baixa-id') || academicEnrollmentId;
            var related = Array.isArray(items) ? items.filter(function (item) {
                return item && String(item.id) === enrollment;
            }) : null;
            var paymentPanel=panel.hasClass('info-payment-refund');
            if (panel.attr('data-baixa-id') && related) {
                // A failed refresh must not erase a known reservation.
                const cases = panel.closest('.pr-baixa-cases')[0];
                if (cases) {
                    cases.dataset.reserved = related.some(item => item.open === true &&
                        Number.isSafeInteger(item.reserved) && item.reserved > 0) ? '1' : '0';
                    cases.dispatchEvent(new Event('baixa-reservations'));
                }
            }
            var collapsed=paymentPanel && Array.isArray(related) && related.length===0;
            if (paymentPanel) {
                panel.toggleClass('info-refund-empty',collapsed);
                var payment=panel.closest('#prisma-academic-payment, #prisma-academic-payment-pending'), anchor=payment.children('.info-payment-pills');
                if (!collapsed && anchor.length) panel.insertAfter(anchor);
                else if (collapsed) panel.appendTo(payment);
            }
            if (collapsed) {
                var details=$('<details class="info-proof-details"><summary>Expedients de devolució</summary></details>').appendTo(panel);
                details.append('<p>Cap expedient visible per a aquesta matrícula. Això no acredita disponibilitat de diners.</p>',
                    '<a href="/gestio/devolucions/" target="_blank" rel="noopener noreferrer">Obre Gestió de devolucions</a> ',
                    $('<button type="button" class="btn btn-link btn-sm">Actualitza</button>').on('click',function(){if (!mutationBusy()) loadRefunds();}));
                return;
            }
            panel.append('<strong>Expedients de Gestió de devolucions</strong>');
            const group=panel.attr('data-baixa-id') && withdrawalCaseGroup(related,
                panel.attr('data-baixa-reference'),panel.attr('data-baixa-phase'));
            let history=panel;
            if (group) {
                if (group.notice) $('<p role="status" class="my-2"></p>').text(group.notice).appendTo(panel);
                if (group.others.length) {
                    history=$('<details class="mt-2"></details>').appendTo(panel);
                    $('<summary></summary>').text((group.current?'Altres expedients de la matrícula':'Expedients visibles de la matrícula')
                        +' ('+group.others.length+')').appendTo(history);
                }
            }
            if (!group && related && !related.length) panel.append('<p>Cap expedient visible per a aquesta matrícula. Això no acredita disponibilitat de diners.</p>');
            if (!related) panel.append('<p>No s’han pogut consultar els expedients.</p>');
            else related.forEach(function (item) {
                var card = $('<article class="v12-refund-case v12-related-case"></article>').appendTo(group && item!==group.current ? history : panel);
                card.attr('data-case-open', item.open === true ? '1' : '0');
                if (group && item===group.current) {
                    panel.children('strong').first().after(card);
                    $('<strong class="d-block"></strong>').text('Expedient d’aquesta baixa').appendTo(card);
                }
                var heading = $('<p class="mb-1"></p>').appendTo(card);
                heading.append($('<strong></strong>').text(item.reference), document.createTextNode(' · ' + item.label));
                if (item.reserved === null) {
                    card.append($('<p class="small"></p>').text('Expedient compartit · Imports no atribuïbles individualment.'));
                } else {
                    var metrics = $('<div class="v12-refund-grid"></div>').appendTo(card);
                    [['Import de l’expedient', item.requested], ['Import reservat', item.reserved],
                        ['Pendent de decidir', item.pending_decision], ['Autoritzat', item.authorized],
                        ['Pendent de retornar', item.pending_return], ['Retorn confirmat', item.confirmed],
                        ['Traspassat', item.transferred], ['Conservat per acord', item.retained]].forEach(function (pair) {
                        if (Number.isSafeInteger(pair[1]) && pair[1] >= 0) {
                            metrics.append($('<div></div>').append($('<small></small>').text(pair[0]),
                                $('<strong></strong>').text((pair[1] / 100).toFixed(2).replace('.', ',') + ' €')));
                        }
                    });
                }
                if (typeof item.case_id === 'string' && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(item.case_id)) {
                    if (Number.isSafeInteger(item.withdrawal_transfer_version) && panel.closest('.v3-money').length) renderWithdrawalTransfer(card,item);
                    $('<a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener noreferrer"></a>')
                        .attr('href', '/gestio/devolucions/#cas/' + item.case_id)
                        .attr('title', 'Obre l’expedient en una altra pestanya')
                        .text(item.open ? 'Gestiona l’expedient' : 'Consulta l’expedient').appendTo(card);
                }
            });
            renderIncomingWithdrawal(panel,items);
            if (related && related.length) panel.append('<p class="mb-1">Conservar diners, decidir un retorn o un traspàs sobre una reserva: obre l’expedient per consultar les opcions autoritzades. Una autorització no és un retorn efectuat.</p>');
            panel.append('<a href="/gestio/devolucions/" target="_blank" rel="noopener noreferrer">Obre Gestió de devolucions en una altra pestanya</a> ',
                $('<button type="button" class="btn btn-link btn-sm">Actualitza</button>').on('click', function(){if (!mutationBusy()) loadRefunds();}));
        });
        $('.v3-money').each(function(){syncWalletChoices($(this));});
    }

    function loadRefunds() {
        var dni = currentDni, version = navigationVersion;
        if (!dni || refundRequest || !$('meta[name="prisma-refund-summary"]').length) return;
        refundSummary = null;
        renderRefunds();
        var request = read('refund_summary', {dni: dni});
        refundRequest = request;
        request.done(function (result) {
            if (version !== navigationVersion || currentDni !== dni) return;
            refundSummary = result;
            renderRefunds();
        }).fail(function (_, reason) {
            if (reason === 'abort' || version !== navigationVersion || currentDni !== dni) return;
            refundSummary = {enabled: true, items: null};
            renderRefunds();
        }).always(function () { if (refundRequest === request) refundRequest = null; });
    }

    function reloadRefunds() {
        cancelPending(refundRequest);
        refundRequest = null;
        refundSummary = null;
        loadRefunds();
        loadRowWallets();
    }

    // Presentation only; retain the raw server decimal for all owner inputs.
    function webAmountLabel(value) {
        var raw=String(value == null ? '' : value).trim();
        var match=/^(-?)([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/.exec(raw);
        if (!match) return raw || 'No consta';
        var cents=Number(match[2])*100+Number(((match[3]||'')+'00').slice(0,2));
        return balanceCurrency(match[1]==='-' && cents>0 ? -cents : cents);
    }
    function paymentSummary(body) {
        var payment=body.find('#prisma-academic-payment, #prisma-academic-payment-pending');
        if (payment.length!==1) return;
        var summary = $('<div class="v3-summary"></div>');
        var fields=[['A pagar','a_pagar'],['Pagament WEB','pagament']];
        var hasAmounts=fields.every(function(item){return payment.find('#prisma-payment-field-'+item[1]).length===1;});
        if (!hasAmounts && !$('meta[name="prisma-economic-history"]').length) return;
        summary.attr('data-partial-balance',hasAmounts?'0':'1');
        fields.forEach(function (item) {
            var value=payment.find('#prisma-payment-field-'+item[1]);
            summary.append($('<div></div>').text(item[0]).append(
                $('<strong></strong>').addClass('v3-' + item[1] + '-value')
                    .text(hasAmounts?webAmountLabel(value.text()):'—')));
        });
        summary.append($('<div class="v3-pending"></div>')
            .append($('<span class="v3-pending-label"></span>').text('Pendent'),
                $('<strong class="v3-pending-value"></strong>').text('—'),
                $('<small class="v3-pending-source"></small>')));
        var heading=payment.children('.titol-apartat');
        if (heading.length) heading.after(summary); else payment.prepend(summary);
        $('<div class="info-payment-pills"><span class="info-payment-pending-pill"></span><span class="info-payment-other-pill" title="Consulta Gestió de diners. Cal validar la compatibilitat de cada origen i destí."></span></div>')
            .attr('data-info-enrollment',String(academicEnrollmentId)).insertAfter(summary);
    }
    // Only the independently authorized selected-enrollment balance may fill
    // missing WEB summary cards. Native SIF values are not labelled as WEB.
    function partialWebAmounts(balance) {
        if (!balance || ['WEB_ONLY','RECEIPTS_MATCHED'].indexOf(balance.status)===-1 ||
            !Number.isSafeInteger(balance.total_cents)||!Number.isSafeInteger(balance.paid_cents)||
            balance.total_cents<0||balance.paid_cents<0||
            balance.total_cents>999999999999||balance.paid_cents>999999999999||
            balance.pending_cents!==Math.max(0,balance.total_cents-balance.paid_cents)) return ['—','—'];
        return [balanceCurrency(balance.total_cents),balanceCurrency(balance.paid_cents)];
    }
    function paintPartialWebAmounts(body,balance) {
        var summary=body.find('.v3-summary[data-partial-balance="1"]');
        var amounts=partialWebAmounts(balance);
        summary.find('.v3-a_pagar-value').text(amounts[0]);
        summary.find('.v3-pagament-value').text(amounts[1]);
    }
    // Each refresh compares the two independent reads from this cycle only.
    // A previous conflict or a legitimate change after a conciliat movement
    // must not permanently invalidate new evidence. Old callbacks cannot win.
    function cancelPaymentBalanceReads(body) {
        var reads=body.data('v12-payment-reads')||[];
        body.removeData('v12-payment-reads');
        reads.slice().forEach(cancelPending);
    }
    function refreshPaymentBalance(body, includeNative) {
        var generation={};
        body.data('v12-payment-generation',generation).removeData('v12-payment-proof').removeData('v12-payment-error');
        cancelPaymentBalanceReads(body);
        var reads=[];
        body.data('v12-payment-reads',reads);
        function track(req) {
            reads.push(req);
            req.always(function(){
                var index=reads.indexOf(req);
                if(index!==-1)reads.splice(index,1);
            });
            return req;
        }
        body.find('.info-payment-pending-pill, .info-payment-other-pill').text('');
        paintPartialWebAmounts(body,null);
        body.find('.v3-pending').removeClass('v3-overpaid v3-current-debt');
        body.find('.v3-pending-label').text('Pendent');
        body.find('.v3-pending-value').text('—');
        body.find('.v3-pending-source').text('');
        // Remove stale financial suggestions immediately, not when the next
        // response eventually arrives. The list and the modal retain their
        // own scopes and the owner revalidates every proposed operation.
        syncModalOtherWallets(body);
        var id=String(academicEnrollmentId), student=currentDni, version=academicDetailVersion;
        if (!$('meta[name="prisma-economic-history"]').length||!student||!/^([1-9][0-9]{0,9})$/.test(id)) return generation;
        function current(){
            return academicDetailActive&&version===academicDetailVersion&&String(academicEnrollmentId)===id&&
                currentDni===student&&body[0].isConnected&&body.data('v12-payment-generation')===generation;
        }
        function failure(status) {
            if (!current()) return;
            var blocked=[401,403,409].indexOf(status)!==-1;
            var proof=body.data('v12-payment-proof');
            if (!blocked&&proof&&proof.status==='SIF_VERIFIED') return;
            body.removeData('v12-payment-proof');
            if (blocked) body.data('v12-payment-error',true);
            body.find('.info-payment-pending-pill, .info-payment-other-pill').text('');
            paintPartialWebAmounts(body,null);
            body.find('.v3-pending').removeClass('v3-overpaid v3-current-debt');
            body.find('.v3-pending-label').text('Pendent');
            body.find('.v3-pending-value').text('—');
            body.find('.v3-pending-source').text(status===401?'Sessió no disponible':status===403?'Sense permís de consulta':
                status===409?'Matrícula modificada · torna a consultar':'Consulta del pendent no disponible');
            syncModalOtherWallets(body);
        }
        track(read('payment_balances',{ids:[Number(id)],dni:student},true)).done(function(reply){
            if (!current()) return;
            var batch=rowBalanceBatch(reply,[id]);
            if (batch) updatePaymentSummary(body,batch[id],generation);
            else failure(0);
        }).fail(function(xhr,reason){if(reason!=='abort')failure(xhr&&xhr.status);});
        // Payment itself needs the exact independently authorized obligation
        // to show excess/current debt as in the mockup. Do not fetch it for
        // unrelated tabs or when the money view already owns this read.
        // FAC044 VIEW is independently enforced by the existing endpoint:
        // its absence/denial cannot erase an otherwise allowed WEB read.
        if (includeNative && $('meta[name="prisma-refund-summary"]').length) {
            track(read('wallet_summary',{id:id,dni:student},true)).done(function(reply){
                if (!current() || body.data('v12-payment-error')) return;
                var available=rowWalletAvailability(reply,id);
                var proof=typeof available==='number' && rowPaymentBalance(reply.payment_balance,id,true);
                if(proof)updatePaymentSummary(body,proof,generation);
            });
        }
        return generation;
    }
    function updatePaymentSummary(body,row,generation) {
        if (!row || body.data('v12-payment-generation')!==generation || body.data('v12-payment-error')) return;
        var previous=body.data('v12-payment-proof'), best=combineBalance(previous,row);
        body.data('v12-payment-proof',best);
        if (body[0]) body.find('.v3-reminder-open, .v3-proposal').trigger('info:balance');
        // If a canonical projection supersedes the WEB read, preserve the
        // existing exact WEB tuple only when both agree; never relabel SIF as WEB.
        var web=best.status==='SIF_VERIFIED' && row.status==='SIF_VERIFIED' ? previous : best;
        if(best.status==='SIF_VERIFIED' && row.status!=='SIF_VERIFIED') web=row;
        paintPartialWebAmounts(body,web);
        var state=body.find('#prisma-academic-field-inscrit').text().trim();
        var withdrawn=state==='Baixa [X]' || body.find('.info-enrollment-state').text().trim()==='Baixa';
        // An excess in an independently verified obligation is not a wallet.
        // Never derive an available balance from a WEB overpayment.
        var excess=!withdrawn && best.status==='SIF_VERIFIED' && best.paid_cents>best.total_cents
            ? best.paid_cents-best.total_cents : null;
        var debt=withdrawn && best.status==='SIF_VERIFIED';
        body.find('.v3-pending').toggleClass('v3-overpaid',excess!==null).toggleClass('v3-current-debt',debt);
        body.find('.v3-pending-label').text(excess!==null?'Excés de pagament':debt?'Deute vigent':'Pendent');
        body.find('.v3-pending-value').text(excess!==null?balanceCurrency(excess):
            Number.isSafeInteger(best.pending_cents)?balanceCurrency(best.pending_cents):
            best.status==='NOT_APPLICABLE'?'No aplicable':'No acreditat');
        body.find('.v3-pending-source').text(excess!==null?'Excés acreditat; consulta la disponibilitat a Gestió de diners':
            best.status==='CONFLICT'?'Imports en revisió':best.status==='WEB_ONLY'?'Pendent de conciliació':'').attr('title',technicalNotices?balanceSource(best):'');
        body.find('.info-payment-pending-pill').text(Number.isSafeInteger(best.pending_cents)&&best.pending_cents>0?
            balanceCurrency(best.pending_cents)+' pendents de pagar':'');
        syncModalOtherWallets(body);
    }

    // Server-projected history. Never associate by IDPAG, sum payments or
    // use an invoice remainder as enrollment debt in the browser.
    function setEnrollmentModalContext(id) {
        id=String(id);
        if (!/^[1-9][0-9]{0,9}$/.test(id)) return;
        var source=$('#resultats-cerca #tots-cursos [id="info-academic-'+id+'"], #resultats-cerca [id="scope-info-'+id+'"]').first();
        var cells=source[0] && typeof source.closest==='function'?source.closest('tr').children('td'):[];
        var name=[$('#resultats-cerca #nom-cercat').text().trim(),$('#resultats-cerca #cognoms-cercat').text().trim()].filter(Boolean).join(' ');
        var code=cells.length>=7?cells.eq(3).text().trim():'';
        var state=cells.length>=7?cells.eq(4).text().trim():'';
        var context=[name,code?[code,state].filter(Boolean).join(' · '):'Matrícula '+id].filter(Boolean).join(' / ');
        $('#prisma-academic-context').text(context||'Matrícula '+id).attr('title','Matrícula '+id);
    }

    function openEnrollmentInvoices(id) {
        id=String(id);
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id)>2147483647 || !currentDni) return;
        var fullPage = $('meta[name="prisma-uc007-invoice-entry"]').length;
        var queryReady = $('meta[name="prisma-uc007-query"]').attr('content') === '1';
        var legacyReady = $('meta[name="prisma-legacy-enrollment-invoices"]').attr('content') === '1';
        var sifReady = queryReady || $('meta[name="prisma-enrollment-invoices"]').attr('content') === '1';
        if (!sifReady && !legacyReady) {
            notice('No hi ha cap canal de consulta de factures autoritzat en aquest entorn.', true);
            return;
        }
        // The complete invoice page is gated independently. Reuse the
        // existing scoped SIF reader rather than opening a 503 JSON page.
        var modal = academicModal();
        if (!currentDni || !modal.length || !window.bootstrap || !window.bootstrap.Modal) {
            notice('La consulta de factures no està disponible.', true);
            return;
        }
        invalidateAcademicDetail();
        academicEnrollmentId = id;
        academicDetailActive = true;
        // The invoice's fiscal recipient and the student's latest profile are not
        // evidence of the selected enrollment's historical identity.
        $('#prisma-academic-context').text('Matrícula '+id).attr('title','Matrícula '+id);
        $('#prisma-academic-title').text('Consulta factures');
        var body = modal.find('.modal-body').empty();
        if (fullPage) {
            var student = currentDni, version = academicDetailVersion;
            body.append($('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Cerca i detall complet de factures</button>')
                .on('click', function () {
                    if (academicDetailActive && academicEnrollmentId === id && currentDni === student &&
                        academicDetailVersion === version && navigationAllowed())
                        window.location.assign('/alumnes/factura/#/enrollment/' + id);
                }));
        }
        window.bootstrap.Modal.getOrCreateInstance(modal[0]).show();
        if (sifReady) economicHistoryPanel(body, true, queryReady).load();
        if (legacyReady) legacyInvoicePanel(body);
    }
    function mountInvoiceEntry(payment) {
        var entry=payment.find('.v12-payment-invoice-entry').first();
        if (!entry.length) return;
        if ($('meta[name="prisma-uc007-query"]').attr('content') !== '1' && !$('meta[name="prisma-uc007-invoice-entry"]').length && $('meta[name="prisma-enrollment-invoices"]').attr('content') !== '1' && $('meta[name="prisma-legacy-enrollment-invoices"]').attr('content') !== '1') return;
        var id=String(academicEnrollmentId), student=currentDni, version=academicDetailVersion;
        var linked=$('#resultats-cerca .cns-factura').filter(function(){return this.id==='factura-'+id && $(this).attr('data-v12-invoice-linked')==='1';}).length>0;
        entry.empty();
        if (!linked) return;
        entry.append($('<button type="button" class="btn btn-outline-primary">Consulta factures de la matrícula</button>').on('click',function(){
            if (academicDetailActive && version===academicDetailVersion && currentDni===student &&
                String(academicEnrollmentId)===id && navigationAllowed()) openEnrollmentInvoices(id);
        }));
    }

    // WEB historic copies have their own ACL and exact enrollment scope.
    // This is a separate source, never a fallback for an unsuccessful SIF read.
    function legacyInvoicePanel(body) {
        var id=String(academicEnrollmentId), student=currentDni, version=academicDetailVersion;
        var panel=$('<section class="v3-economic-history v12-invoice-panel w-100 text-start my-3"></section>').appendTo(body);
        panel.append($('<h3 class="h6 mb-2"></h3>').text('Factures històriques WEB'));
        var refresh=$('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Actualitza l’històric WEB</button>').appendTo(panel);
        var status=$('<p class="small mb-2" role="status"></p>').appendTo(panel);
        var content=$('<div class="v3-history-content"></div>').appendTo(panel);
        function current(){return academicDetailActive && String(academicEnrollmentId)===id &&
            currentDni===student && academicDetailVersion===version && panel[0].isConnected;}
        function date(value){var m=/^(\d{4})-(\d{2})-(\d{2})/.exec(value);return m?m[3]+'/'+m[2]+'/'+m[1]:value;}
        function openCopy(row, preview, button, download, pdfReady) {
            if (!current() || (!preview&&(!row.copy_available||!pdfReady||!download)) || (preview?button:download).prop('disabled')) return;
            releaseEnrollmentInvoicePreview();
            var controller=new window.AbortController(), timedOut=false;
            enrollmentInvoicePdfRequest=controller;
            controller.signal.addEventListener('abort',function(){
                if (!timedOut && current()) status.text('Consulta de la còpia WEB cancel·lada.');
            },{once:true});
            button.prop('disabled',true);if (download) download.prop('disabled',true);
            status.text(preview?'Carregant la còpia històrica WEB…':'Preparant el PDF històric WEB…');
            var timeout=window.setTimeout(function(){timedOut=true;controller.abort();},40000);
            var failure='No s’ha pogut obrir la còpia WEB. Torna-ho a provar.';
            var action=preview?'legacy_enrollment_invoice_preview':'legacy_enrollment_invoice_pdf';
            window.fetch(api+'?action='+action,{
                method:'POST',credentials:'same-origin',signal:controller.signal,
                headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                body:JSON.stringify({id:id,dni:student,document_id:String(row.id)})
            }).then(function(response){
                var expected=preview?/^text\/html(?:;|$)/i:/^application\/pdf(?:;|$)/i;
                if (!response.ok || !expected.test(response.headers.get('Content-Type')||'')) {
                    var reasons={401:'La sessió ha caducat. Torna a entrar a la intranet.',
                        403:'Accés a la còpia WEB denegat. Comprova els permisos de lectura.',
                        404:'La còpia WEB no està disponible per a aquesta matrícula.',
                        409:'El document WEB ha canviat. Actualitza l’històric.',
                        503:preview?'Consulta WEB temporalment no disponible.':'Motor PDF o consulta WEB temporalment no disponible.'};
                    failure=reasons[response.status]||'El servei no ha retornat el document esperat.';
                    var reference=response.headers.get('X-Intra-Invoice-Reference');
                    if (typeof reference==='string' && /^[a-f0-9]{16}$/.test(reference)) failure+=' Referència: '+reference;
                    throw new Error('Document unavailable');
                }
                if (preview) return response.text().then(function(html){
                    if (typeof html!=='string' || !html.startsWith('<!DOCTYPE html>') || !html.includes('Content-Security-Policy'))
                        throw new Error('Invalid HTML');
                    return html;
                });
                return response.blob().then(function(blob){
                    if (blob.size>20971520) { failure='El PDF històric supera el límit de mida.'; throw new Error('PDF too large'); }
                    return Promise.all([blob.slice(0,5).text(),blob.slice(-128).text()]).then(function(parts){
                        if (parts[0]!=='%PDF-' || !/%%EOF[ \t\r\n]*$/.test(parts[1])) {
                            failure='El servei WEB no ha retornat un PDF complet i vàlid.'; throw new Error('Invalid PDF');
                        }
                        return blob;
                    });
                });
            }).then(function(documentData){
                if (!current() || controller.signal.aborted || enrollmentInvoicePdfRequest!==controller) return;
                if (preview) {
                    enrollmentInvoicePreview=$('<section class="v12-invoice-preview"></section>').appendTo(content);
                    var head=$('<div class="v12-invoice-preview-head"></div>').appendTo(enrollmentInvoicePreview);
                    head.append($('<h4 class="h6"></h4>').text((row.copy_available?'Còpia WEB · ':'Dades històriques WEB · ')+row.reference));
                    var close=$('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Tanca el visor</button>')
                        .on('click',function(){releaseEnrollmentInvoicePreview();button[0].focus();});
                    head.append(close);
                    // Sandboxed HTML cannot access the parent, run script, submit or navigate.
                    enrollmentInvoicePreview.append($(row.copy_available?'<iframe title="Visor de còpia de factura històrica" class="v12-invoice-frame" sandbox="" referrerpolicy="no-referrer"></iframe>':'<iframe title="Visor de dades històriques" class="v12-invoice-frame" sandbox="" referrerpolicy="no-referrer"></iframe>').attr('srcdoc',documentData));
                } else {
                    var url=window.URL.createObjectURL(documentData);
                    var link=document.createElement('a');link.href=url;link.download='factura-historica-'+row.id+'.pdf';
                    document.body.appendChild(link);link.click();link.remove();
                    window.setTimeout(function(){window.URL.revokeObjectURL(url);},15000);
                }
                status.text(row.copy_available?'Còpia de la factura original WEB, sense nova emissió.':'Vista informativa de les dades WEB. No consta una factura emesa; no es pot descarregar com a factura.');
            }).catch(function(){
                if (current() && enrollmentInvoicePdfRequest===controller) status.text(timedOut?'El servei WEB no ha respost dins del termini.':failure);
            }).finally(function(){
                window.clearTimeout(timeout);
                if (enrollmentInvoicePdfRequest===controller) enrollmentInvoicePdfRequest=null;
                if (current()) {button.prop('disabled',false);if (download) download.prop('disabled',!pdfReady);}
            });
        }
        function load(){
            if (!current() || refresh.prop('disabled')) return;
            refresh.prop('disabled',true);releaseEnrollmentInvoicePreview();content.empty();
            status.text('Consultant la referència original WEB…');
            read('legacy_enrollment_invoices',{id:id,dni:student},true).done(function(result){
                if (!current()) return;
                if (!result || result.ok!==true || result.id!==Number(id) || result.coverage!=='LEGACY_WEB_GROUP' ||
                    !['NO_REFERENCE','MISSING_ROWS','LINKED'].includes(result.status) ||
                    !['READY','VENDOR_MISSING','LOGO_MISSING','PHP_EXTENSIONS_MISSING'].includes(result.pdf_readiness) || !Array.isArray(result.documents) || !result.documents.every(function(row){return row &&
                        Number.isInteger(row.id) && row.id>0 && row.id<=2147483647 && typeof row.reference==='string' &&
                        typeof row.date==='string' && typeof row.total==='string' && typeof row.rectificative==='boolean' && typeof row.copy_available==='boolean' && (row.preview_available===undefined || typeof row.preview_available==='boolean') && (!row.copy_available || row.preview_available!==false);})) {
                    status.text('Resposta WEB no acreditada.');return;
                }
                if (!result.documents.length) {
                    status.text(result.status==='NO_REFERENCE'?'No hi ha factures històriques vinculades a aquesta matrícula.':
                        result.status==='MISSING_ROWS'?'Hi ha una referència de facturació WEB, però no hi ha documents a factures.':'No consten documents al grup original WEB.');
                    return;
                }
                status.text(result.documents.length+' document'+(result.documents.length===1?'':'s')+' al grup original WEB. No acredita una vinculació fiscal SIF.');
                var pdfReady=result.pdf_readiness==='READY';
                if (!pdfReady && result.documents.some(function(row){return row.copy_available;})) {
                    var diagnostics={VENDOR_MISSING:'Falta el motor PDF a la intranet.',LOGO_MISSING:'Falta el logotip original del document.',PHP_EXTENSIONS_MISSING:'Falten extensions PHP del motor PDF.'};
                    content.append($('<p class="v12-invoice-diagnostic" role="status"></p>').text(diagnostics[result.pdf_readiness]+' Pots veure la còpia WEB, però no descarregar-la en PDF.'));
                }
                var list=$('<ul class="v12-invoice-list"></ul>').appendTo(content);
                result.documents.forEach(function(row){
                    var item=$('<li></li>').appendTo(list), detail=$('<div class="v12-invoice-detail"></div>').appendTo(item);
                    detail.append($('<strong class="v12-invoice-reference"></strong>').text((row.reference||'Sense número de factura')+(row.rectificative?' · Rectificativa':'')));
                    detail.append($('<div class="v12-invoice-meta"></div>').text(date(row.date)+' · '+(row.copy_available?'Històrica WEB · Còpia':row.preview_available===true?'Històrica WEB · Generació no acreditada':'No consta emesa o completa')));
                    if (/^-?\d+(?:[.,]\d+)?$/.test(row.total)) detail.append($('<div class="v12-invoice-total"></div>').text('Total factura: '+row.total.replace('.',',')+' €'));
                    if (row.copy_available || row.preview_available===true) {
                        var view=row.copy_available?$('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Veure factura</button>'):$('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Veure dades</button>');
                        var download=row.copy_available?$('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Descarregar PDF</button>'):null;
                        view.on('click',function(){openCopy(row,true,view,download,pdfReady);});
                        if (download) download.prop('disabled',!pdfReady).on('click',function(){openCopy(row,false,view,download,pdfReady);});
                        var actions=$('<div class="v12-invoice-actions"></div>').append(view);
                        if (download) actions.append(download);
                        item.append(actions);
                    }
                });
            }).fail(function(xhr,reason){if (current() && reason!=='abort') status.text(errorMessage(xhr,'No s’ha pogut consultar l’històric WEB.'));})
                .always(function(){if(current())refresh.prop('disabled',false);});
        }
        refresh.on('click',load);load();
    }

    function economicHistoryPanel(payment, invoicesOnly, queryOnly) {
        var id = academicEnrollmentId, student = currentDni, version = academicDetailVersion;
        var panel = $('<section class="v3-economic-history w-100 text-start my-3"></section>').appendTo(payment);
        var title = $('<h3 class="h6 mb-1"></h3>').text('Pagaments i historial de gestions SIF');
        if (invoicesOnly) title.text('Factures SIF');
        title.appendTo(panel);
        var status = $('<p class="small mb-2" role="status"></p>').appendTo(panel);
        var content = $('<div class="v3-history-content"></div>').appendTo(panel);
        var button = $(invoicesOnly ? '<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Consulta factures</button>' :
            '<button type="button" class="btn btn-outline-primary btn-sm">Consulta les gestions SIF</button>');
        if (invoicesOnly) button.insertBefore(status); else button.insertAfter(title);
        if (invoicesOnly) panel.addClass('v12-invoice-panel');
        var loaded = false, busy = false, refreshQueued = false, pdfEpoch = 0, offset = 0, previousOffsets = [];
        function current() {
            return academicDetailActive && version === academicDetailVersion && academicEnrollmentId === id &&
                currentDni === student && panel[0].isConnected;
        }
        function text(value) { return typeof value === 'string' ? value : ''; }
        function amount(value, currency) {
            return typeof value === 'string' && /^-?[0-9]{1,12}(?:,[0-9]{1,2})?$/.test(value) ?
                value + (currency === 'EUR' ? ' €' : currency ? ' ' + currency : '') : 'Import no acreditat';
        }
        function invoiceDate(value) {
            var match = /^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/.exec(text(value));
            return match ? match[3]+'/'+match[2]+'/'+match[1] : text(value);
        }
        function invoiceTotal(value) {
            if (typeof value !== 'string' || !/^-?\d{1,12}(?:\.\d{1,2})?$/.test(value)) return '';
            var parts=value.split('.');
            return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g,'.')+','+(parts[1]||'').padEnd(2,'0')+' €';
        }
        function invoiceState(value, paymentState) {
            var labels = paymentState ? {PAID:'Pagada',UNPAID:'Pendent de pagament',PARTIAL:'Pagament parcial',PARTIALLY_PAID:'Pagament parcial',REFUNDED:'Retornada',PARTIALLY_REFUNDED:'Retorn parcial',PENDING:'Pendent',NOT_APPLICABLE:'No aplicable'} :
                {ISSUED:'Emesa',HISTORICAL:'Històrica',RECTIFIED:'Rectificada',CANCELLED:'Anul·lada',VOID:'Anul·lada',DRAFT:'Esborrany'};
            return Object.prototype.hasOwnProperty.call(labels,value) ? labels[value] : (value?'Estat per consultar':'');
        }
        function pdfReason(row, channelReady) {
            var labels = {DISABLED:'Canal PDF UC080 desactivat.',FILES_MISSING:'Falten fitxers del canal PDF a INTRANET.',READ_GATE:'Prevalidació de sessió/lectura UC080 no superada.',TARGET_CONFIG:'Configuració de transport UC080 no disponible.',
                READ_GATE_ENVIRONMENT:'Entorn de lectura UC080 no autoritzat.',
                READ_GATE_BOOTSTRAP_PIN:'Manca l’aprovació de la versió de sessió UC080.',
                READ_GATE_BOOTSTRAP_FILE:'Fitxer de sessió UC080 no disponible.',
                READ_GATE_BOOTSTRAP_MISMATCH:'La versió desplegada de la sessió no coincideix amb l’aprovada per UC080.',
                READ_GATE_CONTEXT_PIN:'Manca l’aprovació del context de lectura SIF.',
                READ_GATE_CONTEXT_FILE:'Fitxer de context de lectura SIF no disponible.',
                READ_GATE_CONTEXT_MISMATCH:'El context de lectura SIF desplegat no coincideix amb l’aprovat per UC080.'};
            var channel = $('meta[name="prisma-uc080-fiscal-pdf-status"]').attr('content');
            var why = !channelReady ? (labels[channel] || 'Canal PDF UC080 no disponible.') : '';
            var docs = {LIMITED:'Permís de lectura limitat; PDF no autoritzat.',NOT_READY:'El SIF retorna un PDF que encara no és apte per a la consulta.',NO_RECORD:'El SIF no retorna cap registre PDF accessible per a aquesta factura.'};
            if (row.pdf_diagnostic && Object.prototype.hasOwnProperty.call(docs,row.pdf_diagnostic))
                why += (why?' ':'') + docs[row.pdf_diagnostic];
            return why || 'No s’ha acreditat un PDF disponible en aquesta consulta.';
        }
        function showUnavailablePdfChannel() {
            if (invoicesOnly && !$('meta[name="prisma-uc080-fiscal-pdf"]').length) {
                content.append($('<small class="v12-invoice-diagnostic d-block" role="status"></small>').text(pdfReason({},false)));
            }
        }
        function section(label) {
            var box = $('<div class="v3-history-section"></div>').appendTo(content);
            box.append($('<h4 class="h6"></h4>').text(label));
            return $('<ul class="mb-1"></ul>').appendTo(box);
        }
        function render(result) {
            // Validate envelope and row shape; missing/incompatible data is not zero.
            if (!result || result.ok !== true || result.id !== Number(id) ||
                result.coverage !== (invoicesOnly?'SELECTED_DOCUMENTS':'SELECTED_DOCUMENTS_AND_MOVEMENTS') ||
                !['documents','movements','payments','actions'].every(function (key) {
                    return Array.isArray(result[key]) && result[key].every(function (row) {
                        return row && typeof row === 'object' && !Array.isArray(row);
                    });
                }) || !result.payments.every(function (row) {
                    return Array.isArray(row.allocations) && row.allocations.every(function (a) {
                        return a && typeof a === 'object' && !Array.isArray(a);
                    });
                })) return false;
            if (queryOnly && (result.offset !== offset || typeof result.has_more !== 'boolean' ||
                !Number.isSafeInteger(result.next_offset) || result.next_offset !== offset + result.documents.length ||
                (result.has_more && result.next_offset <= offset))) return false;
            content.empty();
            var docs = invoicesOnly ? $('<ul class="v12-invoice-list"></ul>').appendTo(content) : section('Factures vinculades');
            result.documents.forEach(function (row) {
                var state = invoicesOnly ? 'Import atribuïble no consultat en aquesta vista' : row.scope === 'document' ?
                    'Pendent documental SIF: ' + amount(row.pending,'EUR') + ' (no és el deute de la matrícula)' :
                    row.scope === 'review' ? 'Import en revisió; no acreditat' : 'Import no atribuïble individualment';
                var kind = [row.historical === true ? 'Històrica' : '',
                    row.rectificative === true ? 'Rectificativa' : '',
                    row.rectified_original === true ? 'Original rectificada' : ''].filter(Boolean).join(' · ');
                var item = $('<li></li>');
                if (invoicesOnly) {
                    var detail = $('<div class="v12-invoice-detail"></div>').appendTo(item);
                    detail.append($('<strong class="v12-invoice-reference"></strong>').text([text(row.reference).trim()||'Factura SIF sense número visible',kind].filter(Boolean).join(' · ')));
                    detail.append($('<div class="v12-invoice-meta"></div>').text([invoiceDate(row.date),invoiceState(row.state,false)].filter(Boolean).join(' · ')));
                    var total = invoiceTotal(row.invoice_total);
                    if (total) detail.append($('<div class="v12-invoice-total"></div>').text('Total factura: '+total));
                    if (row.payment_state) detail.append($('<span class="v12-invoice-badge"></span>').addClass(row.payment_state==='PAID'?'v12-invoice-paid':'').text(invoiceState(row.payment_state,true)));
                } else item.text([text(row.date),text(row.reference),kind,text(row.state),
                    text(row.payment_state),state].filter(Boolean).join(' · '));
                var channelReady = invoicesOnly && $('meta[name="prisma-uc080-fiscal-pdf"]').length > 0;
                if (channelReady && Array.isArray(row.pdf_ids)) {
                    row.pdf_ids.filter(function (pdf) {
                        return Number.isInteger(pdf) && pdf > 0 && pdf <= 2147483647;
                    }).forEach(function (pdf) {
                        var pdfButton = $('<button type="button" class="btn btn-outline-primary btn-sm ms-2 v12-invoice-secondary">Veure factura</button>');
                        var downloadButton = $('<button type="button" class="btn btn-outline-primary btn-sm ms-2 v12-invoice-secondary">Descarregar PDF</button>');
                        function fetchPdf(preview) {
                            if (!current() || pdfButton.prop('disabled')) return;
                            var epoch = ++pdfEpoch;
                            releaseEnrollmentInvoicePreview();
                            pdfButton.prop('disabled', true);
                            downloadButton.prop('disabled', true);
                            status.text('Carregant el PDF autoritzat…');
                            var controller = new window.AbortController();
                            enrollmentInvoicePdfRequest = controller;
                            // Allow both signed scope reads (10s each) and UC080 transfer (20s).
                            var failure = 'No s’ha pogut obtenir el PDF autoritzat.', timedOut = false;
                            controller.signal.addEventListener('abort',function(){
                                if (!timedOut && current()) status.text('Consulta del PDF SIF cancel·lada.');
                            },{once:true});
                            var timer = window.setTimeout(function () { timedOut=true; failure='El servei PDF no ha respost dins del termini.'; controller.abort(); }, 60000);
                            window.fetch('/ajax/alumnes/sifDocument.php', {
                                signal: controller.signal,
                                method: 'POST', credentials: 'same-origin',
                                headers: {'Content-Type': 'application/json; charset=utf-8',
                                    'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                                body: JSON.stringify({document_id:pdf,enrollment_context:{
                                    id:String(id),dni:student,channel:queryOnly?'UC007':'UC042',offset:queryOnly?offset:0
                                }})
                            }).then(function (response) {
                                if (!response.ok || !/^application\/pdf(?:;|$)/i.test(response.headers.get('Content-Type') || '')) {
                                    var reasons={401:'Sessió no vàlida. Torna a entrar a la intranet.',403:'Accés al PDF denegat. Revisa els permisos o la vinculació documental.',404:'Document no localitzat al SIF.',409:'Document o context en conflicte. Actualitza les factures o revisa la integritat.',503:'Servei PDF UC080 no disponible.'};
                                    if (Object.prototype.hasOwnProperty.call(reasons,response.status)) failure=reasons[response.status];
                                    else if (response.ok) failure='El servei no ha retornat un PDF vàlid.';
                                    var reference=response.headers.get('X-Intra-Invoice-Reference');
                                    if (typeof reference==='string' && /^[a-f0-9]{16}$/.test(reference)) failure+=' Referència: '+reference;
                                    throw new Error('PDF unavailable');
                                }
                                return response.blob().then(function(blob){
                                    if (blob.size>20971520) { failure='El PDF autoritzat supera el límit de mida.'; throw new Error('PDF too large'); }
                                    return Promise.all([blob.slice(0,5).text(),blob.slice(-128).text()]).then(function(parts){
                                        if (parts[0]!=='%PDF-' || !/%%EOF[ \t\r\n]*$/.test(parts[1])) {
                                            failure='El servei no ha retornat un PDF complet i vàlid.';throw new Error('Invalid PDF');
                                        }
                                        return blob;
                                    });
                                });
                            }).then(function (blob) {
                                if (!current() || epoch !== pdfEpoch || controller.signal.aborted || enrollmentInvoicePdfRequest!==controller) return;
                                var url = window.URL.createObjectURL(blob);
                                if (preview) {
                                    enrollmentInvoicePreviewUrl = url;
                                    enrollmentInvoicePreview = $('<section class="v12-invoice-preview"></section>').appendTo(content);
                                    var head=$('<div class="v12-invoice-preview-head"></div>').appendTo(enrollmentInvoicePreview);
                                    head.append($('<h4 class="h6"></h4>').text(text(row.reference)));
                                    head.append($('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Tanca el visor</button>')
                                        .on('click', function () { releaseEnrollmentInvoicePreview(); if (pdfButton[0] && typeof pdfButton[0].focus==='function') pdfButton[0].focus(); }));
                                    enrollmentInvoicePreview.append($('<iframe title="Visor de factura PDF" class="v12-invoice-frame"></iframe>').attr('src',url));
                                    status.text('PDF autoritzat de la factura seleccionada.');
                                } else {
                                    var link = document.createElement('a');
                                    link.href = url; link.download = 'factura-' + pdf + '.pdf';
                                    document.body.appendChild(link); link.click(); link.remove();
                                    window.setTimeout(function () { window.URL.revokeObjectURL(url); }, 15000);
                                    status.text('PDF autoritzat disponible per descarregar.');
                                }
                            }).catch(function () {
                                if (current() && epoch === pdfEpoch && enrollmentInvoicePdfRequest===controller) status.text(failure);
                            }).finally(function () {
                                window.clearTimeout(timer);
                                if (enrollmentInvoicePdfRequest === controller) enrollmentInvoicePdfRequest = null;
                                if (current()) {
                                    pdfButton.prop('disabled', false);
                                    downloadButton.prop('disabled', false);
                                }
                            });
                        }
                        pdfButton.on('click', function () { fetchPdf(true); });
                        downloadButton.on('click', function () { fetchPdf(false); });
                        item.append($('<div class="v12-invoice-actions"></div>').append(pdfButton, downloadButton));
                    });
                }
                if (invoicesOnly && (!Array.isArray(row.pdf_ids) || !row.pdf_ids.some(function (pdf) { return Number.isInteger(pdf) && pdf > 0 && pdf <= 2147483647; }) ||
                    !channelReady)) {
                    item.append($('<small class="v12-invoice-diagnostic d-block" role="status"></small>').text(pdfReason(row,channelReady)));
                }
                docs.append(item);
            });
            if (!result.documents.length) {
                docs.append('<li>No consten factures vinculades accessibles al SIF en aquesta consulta.</li>');
                showUnavailablePdfChannel();
            }
            if (invoicesOnly) {
                status.text(result.documents.length ? (queryOnly ? 'Factures ' + (offset+1) + '–' + result.next_offset : result.documents.length + (result.documents.length===1 ? ' factura vinculada' : ' factures vinculades')) : 'Cap factura accessible al SIF.');
                if (queryOnly && (previousOffsets.length || result.has_more)) {
                    var nav = $('<div class="d-flex flex-wrap gap-2 mt-2"></div>').appendTo(content);
                    if (previousOffsets.length) nav.append($('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Anteriors</button>').on('click',function () {
                        if (busy || !current()) return;
                        offset=previousOffsets.pop(); load();
                    }));
                    if (result.has_more) nav.append($('<button type="button" class="btn btn-outline-primary btn-sm v12-invoice-secondary">Següents</button>').on('click',function () {
                        if (busy || !current()) return;
                        previousOffsets.push(offset); offset=result.next_offset; load();
                    }));
                }
                return true;
            }
            var payments = section('Pagaments i devolucions relacionats');
            result.payments.forEach(function (row) {
                var item = $('<li></li>').text([text(row.date),text(row.type),text(row.method),
                    Number.isSafeInteger(row.idpag) ? 'IDPAG ' + row.idpag : '',text(row.state),
                    'Import de la transacció completa: ' + amount(row.transaction_amount,'EUR')].filter(Boolean).join(' · '));
                if (row.allocations.length) {
                    var allocations = $('<ul></ul>').appendTo(item);
                    row.allocations.forEach(function (a) {
                        allocations.append($('<li></li>').text(['Assignació a factura ' + text(a.invoice),
                            text(a.type),amount(a.amount,'EUR')].filter(Boolean).join(' · ')));
                    });
                }
                payments.append(item);
            });
            if (!result.payments.length) payments.append('<li>No consten transaccions vinculades a la resposta.</li>');
            var moves = section('Moviments entre inscripcions');
            result.movements.forEach(function (row) {
                var route = [row.origin,row.destination].map(function (v) {
                    return Number.isSafeInteger(v) ? String(v) : '—';
                }).join(' → ');
                moves.append($('<li></li>').text([text(row.date),text(row.type),route,
                    amount(row.amount,text(row.currency)),row.linked_reversal === true ? 'Reversió vinculada' : ''].filter(Boolean).join(' · ')));
            });
            if (!result.movements.length) moves.append('<li>No consten moviments vinculats a la resposta.</li>');
            var actions = section('Accions i registres de revisió retornats');
            result.actions.forEach(function (row) {
                actions.append($('<li></li>').text([text(row.date),text(row.kind),text(row.action),
                    text(row.state)].filter(Boolean).join(' · ')));
            });
            if (!result.actions.length) actions.append('<li>No consten registres vinculats a la resposta.</li>');
            status.text('Imports de documents, transaccions i moviments, no d’un saldo ni d’un deute global. L’absència de registres no acredita absència de cobraments o incidències.');
            return true;
        }
        function load() {
            if (busy || !current() || !button.length) return;
            loaded = false;
            busy = true;
            button.prop('disabled', true);
            if (invoicesOnly) { pdfEpoch++; releaseEnrollmentInvoicePreview(); }
            content.empty();
            status.text(invoicesOnly?'Consultant les factures vinculades…':'Consultant els pagaments i gestions de la matrícula…');
            var req = queryOnly ? read('enrollment_invoice_query',{id:id,dni:student,offset:offset}) :
                read(invoicesOnly?'enrollment_invoices':'economic_history',{id:id,dni:student});
            economicRequest = req;
            function unavailable(xhr) {
                if (!current() || economicRequest !== req || refreshQueued) return;
                if (!invoicesOnly) {
                    status.text('No s’ha pogut acreditar l’historial SIF. Torna-ho a provar.');
                    return;
                }
                var failures = {401:'Sessió no disponible. Torna a iniciar sessió.',
                    403:'Accés a la consulta de factures SIF denegat.',
                    503:'Consulta de factures SIF temporalment no disponible.'};
                var message = (xhr && failures[xhr.status]) || 'No s’han pogut acreditar les factures SIF. Torna-ho a provar.';
                var reference = xhr && typeof xhr.getResponseHeader === 'function' && xhr.getResponseHeader('X-Intra-Invoice-Reference');
                if (typeof reference === 'string' && /^[a-f0-9]{16}$/.test(reference)) message += ' Referència: '+reference;
                status.text(message);
                showUnavailablePdfChannel();
            }
            req.done(function (result) {
                if (!current() || economicRequest !== req || refreshQueued) return;
                loaded = render(result);
                if (!loaded) unavailable();
            }).fail(function (xhr, reason) {
                if (reason !== 'abort') unavailable(xhr);
            }).always(function () {
                if (economicRequest === req) economicRequest = null;
                busy = false;
                if (current()) {
                    button.prop('disabled',false).text(invoicesOnly ? 'Actualitza les factures' : 'Actualitza les gestions SIF');
                    if (refreshQueued) { refreshQueued=false; load(); }
                }
            });
        }
        if (!queryOnly && !(invoicesOnly ? $('meta[name="prisma-enrollment-invoices"]').length : $('meta[name="prisma-economic-history"]').length)) {
            button.remove();
            button = $();
            status.text('Consulta de moviments SIF no habilitada en aquest entorn.');
        } else button.on('click',function () { if (!busy) { offset=0; previousOffsets=[]; load(); } });
        return {panel:panel, load:function () { if (!loaded) load(); }, refresh:function () {
            if (!current() || !button.length) return;
            loaded=false; content.empty();
            if (busy) { refreshQueued=true; status.text('Actualitzant l’històric després de l’operació…'); }
            else load();
        }};
    }

    // A confirmed effect may have changed SIF before WEB catches up. Refresh
    // both scoped readers and the list; keep the existing recovery reference.
    function refreshWalletAfterEffect(view) {
        reloadRefunds();
        cancelPending(walletRequest);walletRequest=null;
        view.find('.v12-wallet-refresh').trigger('click');
        view.trigger('wallet:history-refresh');
    }

    function syncWalletChoices(view) {
        if (!view.length) return;
        var body=view.closest('.modal-body'), id=String(academicEnrollmentId);
        var kind=view.attr('data-wallet-kind'), gift=kind==='GIFT_ENTITLEMENT';
        var limit=kind==='CALCULATED'?Number(view.attr('data-wallet-free-cents')):null;
        var proof=body.data('v12-payment-proof'), snapshot=compatibleOtherWalletSnapshot(id,body);
        var inbound=snapshot && proof && ['SIF_VERIFIED','RECEIPTS_MATCHED'].includes(proof.status) && Number.isSafeInteger(proof.pending_cents) && proof.pending_cents>0 &&
            otherWalletSources(id,Object.keys(snapshot.available),snapshot.available,snapshot.scopes).count>0;
        var transfer=canEdit && $('meta[name="prisma-wallet-transfer"]').length;
        var related=view.find('.v12-related-case .v12-withdrawal-transfer').length>0;
        var incoming=view.find('.v12-incoming-transfer').length>0;
        [['OUT',!gift && (related || (transfer && Number.isSafeInteger(limit) && limit>0)), 'Traspassar diners a una altra inscripció', 'Consulta o recupera un traspàs'],
         ['IN',!gift && (incoming || (transfer && inbound)), 'Utilitzar diners d’una altra inscripció', 'Consulta o recupera diners d’una altra inscripció']].forEach(function(spec){
            var control=view.find('[data-wallet-action="'+spec[0]+'"]');
            control.text(spec[1]?spec[2]:spec[3])
                .toggleClass('v12-wallet-consult-only',!spec[1])
                .prop('disabled',gift || (!transfer && !(spec[0]==='OUT'?related:incoming)))
                .attr('title',spec[1]?'Requereix la validació del servei propietari':'Nova disponibilitat no acreditada; només consulta, verificació o recuperació de referència');
        });
        var openCase=view.find('.v12-related-case[data-case-open="1"]').length>0;
        var retain=canEdit && $('meta[name="prisma-wallet-retention"]').length && refundSummary &&
            Array.isArray(refundSummary.items) && refundSummary.items.some(function(item){
                return item && item.open===true && String(item.id)===id && item.case_id &&
                    item.pending_decision>0 && item.reserved===item.pending_decision;
            });
        var decision=canEdit && ($('meta[name="prisma-wallet-case"]').length || $('meta[name="prisma-wallet-intake"]').length);
        view.find('[data-wallet-action="KEEP"]').text(retain?'Conservar els diners':'Consulta les opcions de conservació')
            .toggleClass('v12-wallet-consult-only',!retain).prop('disabled',!retain&&!openCase);
        [['REFUND','Sol·licitar una devolució','Consulta una devolució'],
         ['REVIEW','Decidir-ho més endavant','Consulta els expedients pendents']].forEach(function(spec){
            view.find('[data-wallet-action="'+spec[0]+'"]').text(decision?spec[1]:spec[2])
                .toggleClass('v12-wallet-consult-only',!decision).prop('disabled',!decision&&!openCase);
        });
    }
    function mountWalletSummary(view) {
        var id=academicEnrollmentId, student=currentDni, version=academicDetailVersion;
        var status=view.find('.v12-wallet-source'), usocPaid=null;
        var metrics=view.find('[data-wallet-metric]');
        var button=$('<button type="button" class="btn btn-outline-primary btn-sm v12-wallet-refresh">Actualitza la disponibilitat</button>').insertAfter(status);
        function current() {
            return academicDetailActive && version===academicDetailVersion && academicEnrollmentId===id &&
                currentDni===student && view[0].isConnected;
        }
        function load() {
            if (!current() || walletRequest) return;
            if(usocPaid){usocPaid.remove();usocPaid=null;}
            metrics.text('—');
            view.find('.v12-transfer-amount').text('—');
            view.find('.v12-reservation-note,.v12-wallet-remainder').text('');
            view.attr('data-wallet-free-cents','');
            if(view.attr('data-wallet-kind')!=='GIFT_ENTITLEMENT')view.attr('data-wallet-kind','PENDING');
            syncWalletChoices(view);
            view.find('.v12-free-transfer').trigger('wallet:source-update');
            var body=view.closest('.modal-body'), generation=refreshPaymentBalance(body);
            status.text('Comprovant els rebuts, les reserves i la conciliació SIF…');
            button.prop('disabled',true);
            var req=read('wallet_summary',{id:id,dni:student});
            walletRequest=req;
            function unavailable() {
                if (current() && walletRequest===req)
                    status.text('Disponibilitat no acreditada. Revisa la conciliació SIF i els expedients.');
            }
            req.done(function(result) {
                if (!current() || walletRequest!==req) return;
                var reason=rowWalletReviewReason(result,id);
                if (reason) {
                    status.text(rowWalletReviewText(reason)+'. El guió indica un import sense verificar. El pagament WEB, per si sol, no permet traspassar diners.');
                    return;
                }
                var amount=rowWalletAvailability(result,id);
                if (amount===null || !result.metrics ||
                    Object.keys(result.metrics).length!==metrics.length) { unavailable(); return; }
                var values=[];
                metrics.each(function() {
                    values.push(result.metrics[this.getAttribute('data-wallet-metric')]);
                });
                if (!values.every(function(n){return n===null || (Number.isSafeInteger(n)&&n>=0&&n<=999999999999);})) {
                    unavailable(); return;
                }
                if (result.status==='GIFT_ENTITLEMENT') {
                    if (!values.every(function(n){return n===null;})) { unavailable(); return; }
                    view.attr('data-wallet-kind','GIFT_ENTITLEMENT');
                    view.find('.v12-gift-right-choice').prop('hidden',false);
                    view.find('[data-wallet-action="OUT"],[data-wallet-action="IN"]').prop('disabled',true);
                    view.find('[data-wallet-action="MULTI"],[data-wallet-action="USOC"],[data-wallet-action="USOC_TRANSFER"]').prop('disabled',true);
                    view.find('.v12-free-transfer').remove();
                    view.find('.v12-specialist-money').remove();
                    status.text('Dret de regal acreditat. Els diners del comprador no són saldo disponible del beneficiari. Per canviar el curs, utilitza Canvi de curs de la matrícula.');
                    return;
                }
                var transferAvailable=amount;
                if (typeof transferAvailable!=='number') { unavailable(); return; }
                if(Object.prototype.hasOwnProperty.call(result,'usoc_paid')){
                    var paid=result.usoc_paid;
                    usocPaid=$('<p class="v12-usoc-paid small mb-2" role="status"></p>').text(paid?
                        'Total pagat per l’alumne · '+balanceCurrency(paid.total_cents)+' (pagament directe '+
                        balanceCurrency(paid.student_cents)+' + USOC '+balanceCurrency(paid.entity_cents)+
                        '). Per traspassar les dues parts, obre la matrícula de destí i selecciona «Utilitza diners d’una altra inscripció».':
                        'Total amb USOC pendent de verificar. Els imports del resum corresponen al pagament directe.').insertBefore(status);
                }
                var historicalRestriction=result.transfer_restriction==='HISTORICAL_PROVENANCE_ONLY';
                var proof=result.payment_balance&&rowPaymentBalance(result.payment_balance,id,true);
                if (proof) updatePaymentSummary(body,proof,generation);
                view.attr('data-wallet-free-cents',String(transferAvailable));
                view.attr('data-wallet-kind','CALCULATED').attr('data-wallet-transfer-restricted',historicalRestriction?'1':'0');
                syncWalletChoices(view);
                // The restriction belongs to this enrollment as a source.
                // Multi-origin uses it as destination, and USOC has its own
                // fiscal obligation/preview. Neither is authorized by this read.
                view.find('[data-wallet-action="MULTI"],[data-wallet-action="USOC"],[data-wallet-action="USOC_TRANSFER"]').prop('disabled',false);
                var format=new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'});
                metrics.each(function(i){var metric=this.getAttribute('data-wallet-metric');
                    // retained also covers tuition. Show only the unreserved excess here.
                    var n=metric==='available'?transferAvailable:metric==='retained'?result.metrics.available:values[i];$(this).text(n===null?'No acreditat':format.format(n/100));});
                var flows=result.transfers;
                if(flows && ['incoming_cents','outgoing_cents'].every(function(key){
                    return Number.isSafeInteger(flows[key])&&flows[key]>=0&&flows[key]<=999999999999;
                })){
                    view.find('.v12-transfer-in').text(format.format(flows.incoming_cents/100));
                    view.find('.v12-transfer-out').text(format.format(flows.outgoing_cents/100));
                }
                var reserved=result.metrics.committed+result.metrics.undecided;
                if(reserved>0)view.find('.v12-reservation-note').text(format.format(reserved/100)+' bloquejats. La sol·licitud no redueix el pagament WEB. Només se’n descompta el retorn efectiu.');
                var causes={SHARED_RECEIPT:'Cal acreditar el repartiment de la factura de pack o grup.',
                    MIXED_ROOTS:'El lot barreja cobraments. Cal acreditar l’import de cada origen.',
                    COMPENSATION:'Cal conciliar la compensació amb el cobrament original.',
                    LEGACY_SCOPE:'Cal conciliar les factures d’origen i destí del traspàs antic.'};
                var explanation=(result.restriction_reasons||[]).map(function(k){return causes[k];}).join(' ');
                status.text('SIF · L’import lliure exclou la part protegida i les reserves. Els dos indicadors no se sumen.'+
                    (values[1]===null?' Retorn efectiu pendent d’acreditació.':'')+
                    (historicalRestriction?' Procedència acreditada: '+format.format(result.metrics.available/100)+' de disponibilitat comptable; no traspassables fins a la conciliació operativa. '+explanation:''));
            }).fail(function(xhr,reason){
                if (reason==='abort'||!current()||walletRequest!==req) return;
                if (xhr && xhr.status===403) status.text(rowWalletReviewText('ACCESS_DENIED'));
                else if (xhr && xhr.status===401) status.text('Disponibilitat no acreditada · sessió no disponible');
                else if (xhr && xhr.status===409) status.text('Disponibilitat no acreditada · matrícula modificada; torna a consultar');
                else if (xhr && xhr.status===503) status.text('Disponibilitat no acreditada. '+errorMessage(xhr,'Consulta SIF no disponible temporalment.'));
                else unavailable();
            }).always(function(){
                if(walletRequest===req) walletRequest=null;
                if(current()) {
                    view.find('.v12-free-transfer').trigger('wallet:source-update');
                    button.prop('disabled',false);
                }
            });
        }
        if (!$('meta[name="prisma-economic-history"]').length || !$('meta[name="prisma-refund-summary"]').length) {
            button.remove();
            status.text('Consulta de disponibilitat no habilitada. Els imports acreditats per expedient es mostren a continuació.');
        } else {button.on('click',load);load();}
    }

    // REGAL is an academic entitlement, never a cash balance. This is a
    // separate owner action, restricted to an already completed course change.
    function mountGiftRightTransfer(view,detail) {
        if(!canEdit||!$('meta[name="prisma-wallet-transfer"]').length)return;
        var id=String(academicEnrollmentId),student=currentDni,version=academicDetailVersion;
        var box=$('<section class="v12-money-intake v12-gift-right mt-3"></section>').prependTo(detail);
        var select=$('<select class="form-control form-control-sm" aria-label="Matrícula de destí"></select>')
            .append($('<option value="">Selecciona la inscripció de destí</option>'));
        var seen=new Set([id]),ref=$('<input class="form-control form-control-sm" maxlength="36" autocomplete="off" aria-label="Referència del dret REGAL">');
        $('#resultats-cerca #tots-cursos .cns-academic-enrollment').each(function(){
            var m=/^info-academic-([1-9][0-9]{0,9})$/.exec(this.id||'');
            if(!m||Number(m[1])>2147483647||seen.has(m[1]))return;
            seen.add(m[1]);var title=$(this).closest('tr').children('td').eq(5).clone();
            title.find('.v12-enrollment-note,.badge,.v12-row-economic-badges,.v3-refund-badge').remove();
            select.append($('<option></option>').val(m[1]).text(title.text().trim()+' · '+m[1]));
        });
        var status=$('<p class="small mt-2" role="status" aria-live="polite"></p>').text('Cal que la matrícula d’origen estigui tancada per canvi de curs i que el destí ja existeixi. No es mouen diners ni s’emeten factures.');
        var preview=$('<div class="mt-2"></div>');
        var draft=$('<button type="button" class="btn btn-outline-primary btn-sm">Prepara la sol·licitud</button>');
        var review=$('<button type="button" class="btn btn-outline-primary btn-sm">Revisa l’autorització</button>');
        var recover=$('<button type="button" class="btn btn-outline-primary btn-sm">Recupera la referència original</button>');
        box.append($('<h3 class="v12-money-heading"></h3>').text('Traspassa el dret de REGAL'),
            $('<label class="d-block mb-2"></label>').append($('<span class="small"></span>').text('Inscripció de destí'),select),
            $('<label class="d-block mb-2"></label>').append($('<span class="small"></span>').text('Referència de l’autorització'),ref),
            $('<div class="v12-money-choice-grid"></div>').append(draft,review,recover),status,preview);
        var busy=false,lockedFlow=null,completed=false,expectedScope=null,expectedDestination=null,uuid=/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/;
        function current(){return academicDetailActive&&version===academicDetailVersion&&String(academicEnrollmentId)===id&&currentDni===student&&box[0].isConnected;}
        function lockGiftControls(){
            box.find('button,input,select,textarea').prop('disabled',busy||lockedFlow!==null);
            if(!busy&&!completed&&lockedFlow!==null){
                (lockedFlow==='right'?recover:recoverStage).prop('disabled',false);
            }
        }
        function canRunGift(flow,action){
            return current()&&!busy&&!completed&&!mutationBusy()&&
                (lockedFlow===null||(lockedFlow===flow&&action.endsWith('_recover')));
        }
        function pinGift(flow,scope){
            lockedFlow=flow;
            if(scope)expectedScope=scope;
            // Invalidate any other preview of the same original right.
            preview.empty();stagePreview.empty();
            var otherStatus=flow==='right'?stageStatus:status;
            otherStatus.text('Hi ha una operació REGAL oberta. Recupera la referència original abans de continuar.');
        }
        function validGiftResponse(r,data){
            return r&&r.ok===true&&r.id===Number(id)&&r.request_id===data.request_id&&
                /^[a-f0-9]{64}$/.test(r.scope_hash||'')&&
                (expectedScope===null||r.scope_hash===expectedScope);
        }
        function command(create){
            var other=select.val(),request=ref.val().trim().toLowerCase();
            if(create&&!request&&window.crypto&&typeof window.crypto.randomUUID==='function'){request=window.crypto.randomUUID();ref.val(request);}
            if(!seen.has(other)||other===id||!uuid.test(request)){status.text('Selecciona el destí i una referència UUID vàlida.');return null;}
            return {id:id,dni:student,counterpart:other,request_id:request};
        }
        function call(action,data,mutate,scope){
            if(!data||!canRunGift('right',action))return;
            if(mutate)pinGift('right',scope);
            busy=true;preview.empty();lockGiftControls();
            var req=mutate?trackModalMutation(write(action,data)):read(action,data);
            req.done(function(r){
                if(!current())return;
                if(!validGiftResponse(r,data)){
                    status.text('Resposta no acreditada. Recupera la referència original.');return;
                }
                if(r.status==='ACKNOWLEDGED'){
                    pinGift('right',r.scope_hash);completed=true;
                    stageStatus.text('El dret de REGAL ja s’ha traslladat. Consulta novament les inscripcions.');
                    status.text('Dret de REGAL traslladat i conciliat. Bescanvi, pagament i factura originals preservats.');
                    view.find('.v12-wallet-refresh').trigger('click');view.trigger('wallet:history-refresh');return;
                }
                if(r.status==='DRAFT'&&action==='gift_right_draft'&&r.draft&&r.draft.scope_hash===r.scope_hash){
                    status.text('Sol·licitud preparada. Pendent de validació i signatura independent; no s’ha traslladat cap dret.');
                    preview.append($('<textarea class="form-control" rows="6" readonly aria-label="Sol·licitud del dret REGAL"></textarea>').val(JSON.stringify(r.draft,null,2)));return;
                }
                if(r.status==='READY'&&action==='gift_right_preview'&&/^[a-f0-9]{64}$/.test(r.review_token||'')){
                    status.text('Autorització acreditada. Es traslladarà només el dret acadèmic, sense efectes econòmics ni fiscals.');
                    preview.append($('<button type="button" class="btn btn-primary btn-sm">Confirma el traspàs del dret</button>').on('click',function(){
                        if(canRunGift('right','gift_right_confirm')&&window.confirm('Confirma el traspàs del dret de REGAL?'))
                            call('gift_right_confirm',Object.assign({},data,{review_token:r.review_token}),true,r.scope_hash);
                    }));return;
                }
                status.text('Resposta no acreditada. Revisa la referència original.');
            }).fail(function(){
                if(current())status.text(mutate?'Resultat incert. Recupera la mateixa referència; no iniciïs un altre traspàs.':'No hi ha una associació acadèmica acreditada o una autorització compatible per a aquesta selecció.');
            }).always(function(){busy=false;if(current())lockGiftControls();});
        }
        select.add(ref).on('change input',function(){preview.empty();status.text('Cal revisar aquesta selecció.');});
        draft.on('click',function(){call('gift_right_draft',command(true),false);});
        review.on('click',function(){call('gift_right_preview',command(false),false);});
        recover.on('click',function(){call('gift_right_recover',command(false),true);});
        // The native producer is separate from association of an existing
        // destination. Never accept a browser-generated IDPAG or amount.
        var native=$('<details class="v12-money-intake mt-3"></details>').append($('<summary></summary>').text('Canvia de curs i crea la matrícula REGAL'));
        var year=$('<input class="form-control form-control-sm" inputmode="numeric" maxlength="4" aria-label="Any de destí">'),
            month=$('<input class="form-control form-control-sm" inputmode="numeric" maxlength="2" aria-label="Mes de destí">'),
            course=$('<input class="form-control form-control-sm" maxlength="24" aria-label="Codi del curs de destí">'),
            stageRef=$('<input class="form-control form-control-sm" maxlength="36" autocomplete="off" aria-label="Referència del canvi REGAL">'),
            stageStatus=$('<p class="small mt-2" role="status" aria-live="polite"></p>').text('Manté el dret del regal i tanca els accessos originals de Moodle si escau. No modifica la factura ni el pagament del comprador.'),
            stagePreview=$('<div class="mt-2"></div>');
        var recoverStage=$('<button type="button" class="btn btn-outline-primary btn-sm">Recupera el canvi</button>')
            .on('click',function(){stageCall('gift_course_recover',stageCommand(false),true);});
        native.append($('<div class="v12-money-choice-grid"></div>').append(
            $('<label></label>').text('Any').append(year),$('<label></label>').text('Mes').append(month),$('<label></label>').text('Curs').append(course)),
            $('<label class="d-block mb-2"></label>').text('Referència de l’autorització').append(stageRef),stageStatus,stagePreview);
        function stageCommand(create){
            var req=stageRef.val().trim().toLowerCase(),y=year.val().trim(),m=month.val().trim().padStart(2,'0'),c=course.val().trim().toUpperCase();
            if(create&&!req&&window.crypto&&typeof window.crypto.randomUUID==='function'){req=window.crypto.randomUUID();stageRef.val(req);}
            if(!uuid.test(req)||!/^20[0-9]{2}$/.test(y)||!/^(0[1-9]|1[0-2])$/.test(m)||!/^[A-Z0-9]{1,24}$/.test(c)){
                stageStatus.text('Introdueix l’edició i una referència UUID vàlides.');return null;
            }
            return {id:id,dni:student,year:y,month:m,course:c,request_id:req};
        }
        function validStageDestination(r){
            return Number.isSafeInteger(r.destination)&&r.destination>0&&r.destination!==Number(id)&&
                (expectedDestination===null||r.destination===expectedDestination);
        }
        function stageCall(action,data,mutate,scope){
            if(!data||!canRunGift('stage',action))return;
            if(mutate)pinGift('stage',scope);
            busy=true;stagePreview.empty();lockGiftControls();
            (mutate?trackModalMutation(write(action,data)):read(action,data)).done(function(r){
                if(!current())return;
                if(!validGiftResponse(r,data)){
                    stageStatus.text('Resposta no acreditada. Recupera la referència original.');return;
                }
                if(r.status==='ACKNOWLEDGED'){
                    if(!validStageDestination(r)){
                        stageStatus.text('Destí no acreditat. Recupera la referència original.');return;
                    }
                    pinGift('stage',r.scope_hash);completed=true;
                    status.text('El dret de REGAL ja s’ha traslladat. Consulta novament les inscripcions.');
                    stageStatus.text('Canvi REGAL conciliat. Nova matrícula: '+r.destination+'. Cal tornar a executar la cerca per actualitzar les inscripcions.');return;
                }
                if(r.status==='MOODLE_PENDING'&&mutate&&validStageDestination(r)){
                    pinGift('stage',r.scope_hash);expectedDestination=r.destination;
                    stageStatus.text('Canvi REGAL pendent de conciliació de Moodle i SIF. Matrícula de destí: '+r.destination+'. Recupera aquesta mateixa referència.');
                    return;
                }
                if(r.status==='DRAFT'&&action==='gift_course_draft'&&r.draft&&r.draft.scope_hash===r.scope_hash){
                    stageStatus.text('Sol·licitud preparada. Pendent de signatura independent.');
                    stagePreview.append($('<textarea class="form-control" rows="6" readonly aria-label="Sol·licitud canvi REGAL"></textarea>').val(JSON.stringify(r.draft,null,2)));return;
                }
                if(r.status==='READY'&&action==='gift_course_preview'&&/^[a-f0-9]{64}$/.test(r.review_token||'')){
                    stageStatus.text('Autorització acreditada. Es crearà la matrícula de destí i es traslladarà només el dret acadèmic.');
                    stagePreview.append($('<button type="button" class="btn btn-primary btn-sm">Confirma el canvi de curs REGAL</button>').on('click',function(){
                        if(canRunGift('stage','gift_course_confirm')&&window.confirm('Confirma el canvi de curs REGAL?'))stageCall('gift_course_confirm',Object.assign({},data,{review_token:r.review_token}),true,r.scope_hash);
                    }));return;
                }
                stageStatus.text('Resposta no acreditada.');
            }).fail(function(){if(current())stageStatus.text(mutate?'Resultat incert. Recupera la mateixa referència.':'No hi ha una edició o autorització acreditada per a aquesta matrícula.');})
                .always(function(){busy=false;if(current())lockGiftControls();});
        }
        year.add(month).add(course).add(stageRef).on('change input',function(){stagePreview.empty();stageStatus.text('Cal revisar aquesta selecció.');});
        native.append($('<div class="v12-money-choice-grid"></div>').append(
            $('<button type="button" class="btn btn-outline-primary btn-sm">Prepara la sol·licitud</button>').on('click',function(){stageCall('gift_course_draft',stageCommand(true),false);}),
            $('<button type="button" class="btn btn-outline-primary btn-sm">Revisa l’autorització</button>').on('click',function(){stageCall('gift_course_preview',stageCommand(false),false);}),
            recoverStage));
        box.append(native);
        return box;
    }

    function firstUsocTransferMessage(d,cents) {
        var quota=d.first_usoc_student;
        var before=quota&&quota.before_cents!==undefined?quota.before_cents:0;
        if(!quota||!['FAC044_FREE_FISCAL_REQUEST_V2','FAC044_MULTI_ORIGIN_REQUEST_V1'].includes(d.schema)||
            !Number.isSafeInteger(before)||before<0||!Number.isSafeInteger(quota.student_cents)||quota.student_cents>999999999999||
            !Number.isSafeInteger(cents)||cents<=0||cents>quota.student_cents-before||
            !Number.isSafeInteger(quota.entity_cents)||quota.entity_cents<=0||quota.entity_cents>999999999999||
            quota.requires_native_fiscal_issue!==true)return null;
        return 'Quota USOC de l’alumne de '+balanceCurrency(quota.student_cents)+
            '. Import del traspàs de '+balanceCurrency(cents)+'. Quedaran pendents '+balanceCurrency(quota.student_cents-before-cents)+
            '. La quota de l’entitat ('+balanceCurrency(quota.entity_cents)+') es gestiona per separat. No es registra cap ingrés bancari.';
    }

    // The destination can cap a proposal, never establish source funds.
    // Recheck both amounts against the current snapshot before every draft.
    function walletTransferLimit(direction,id,other,snapshot,localProof,localFree) {
        if(!snapshot||!other||other===id)return null;
        var inbound=direction==='IN',origin=inbound?other:id,target=inbound?id:other;
        var available=inbound?snapshot.available[origin]:localFree;
        var free=otherWalletSourceAmount(target,origin,{[origin]:available},snapshot.scopes);
        if(snapshot.available[target]==='GIFT'||free===0)return 0;
        var due=walletDestinationDue(target,snapshot,inbound?localProof:null);
        return Number.isSafeInteger(free)&&due!==null?Math.min(free,due):null;
    }
    function walletDestinationDue(target,snapshot,localProof) {
        if(!snapshot)return null;
        var debt=snapshot.balances&&snapshot.balances[target];
        if(localProof)debt=combineBalance(debt,localProof);
        if(!debt||!['SIF_VERIFIED','RECEIPTS_MATCHED','WEB_ONLY'].includes(debt.status)||
            !Number.isSafeInteger(debt.pending_cents)||debt.pending_cents<0)return null;
        return debt.pending_cents;
    }
    function combinedFundingSelection(choices,values){
        var selected={},total=0;
        for(var uuid of Object.keys(values)){
            var cents=entityTransferCents(values[uuid]);
            if(cents===null)continue;
            if(!Number.isSafeInteger(choices.available[uuid])||cents===false||cents>choices.available[uuid])return null;
            selected[uuid]=cents;total+=cents;
        }
        return total>0&&total<=choices.limit?{parts:selected,total:total}:null;
    }
    function combinedFundingForm(container,choices,plan,changed,review){
        var details=$('<details class="v12-usoc-split mb-2"></details>').appendTo(container);
        details.prop('open',!plan).append($('<summary class="small fw-bold"></summary>').text(
            plan?'Ajusta l’import o el repartiment USOC':'Tria els cobraments per incloure USOC'));
        details.append($('<p class="small mt-2 mb-2"></p>').text('Pots aplicar fins a '+balanceCurrency(choices.limit)+
            '. Deixa en blanc els cobraments que no vulguis utilitzar.'));
        var list=$('<div class="v12-usoc-billing"></div>').appendTo(details);
        Object.entries(choices.available).forEach(function(pair,index){
            var field=$('<input class="form-control form-control-sm" type="text" inputmode="decimal" autocomplete="off" maxlength="13">')
                .attr('data-charge',pair[0]);
            var n=plan&&plan.funding&&plan.funding[pair[0]];
            if(n)field.val((n/100).toFixed(2).replace('.',','));
            $('<label class="small text-break"></label>').text('Cobrament '+(index+1)+' · màxim '+balanceCurrency(pair[1]))
                .append($('<span class="d-block text-muted"></span>').text(pair[0]),field).appendTo(list);
        });
        var feedback=$('<p class="small my-2" role="status"></p>').appendTo(details);
        function selection(){
            var values={};
            list.find('input').each(function(){values[this.dataset.charge]=this.value;});
            var result=combinedFundingSelection(choices,values);
            feedback.text(result?'Total USOC · '+balanceCurrency(result.total)+' · Màxim pendent d’aplicar · '+
                balanceCurrency(choices.limit-result.total):'Indica imports positius sense superar els màxims de cada cobrament ni el total.');
            return result;
        }
        list.on('input change','input',function(){changed();selection();});
        $('<button type="button" class="btn btn-outline-primary btn-sm">Revisa el repartiment USOC</button>').appendTo(details)
            .on('click',function(){var result=selection();if(result)review(result.parts);});
        if(plan&&plan.funding)selection();
        return details;
    }
    function mountFreeWalletTransfer(view,detail,direction) {
        if (!canEdit || view.attr('data-wallet-kind')==='GIFT_ENTITLEMENT' || !$('meta[name="prisma-wallet-transfer"]').length) return null;
        var id=String(academicEnrollmentId),student=currentDni,version=academicDetailVersion;
        var box=$('<section class="v12-money-intake mt-3 v12-free-transfer"></section>').attr("data-transfer-direction",direction).prependTo(detail);
        box.append($('<h3 class="v12-money-heading"></h3>').text(direction==='OUT'?'Traspassa diners acreditats':'Utilitza diners d’una altra inscripció'));
        var counterpart=$('<select class="form-control form-control-sm" aria-label="Altra matrícula"></select>')
            .append($('<option value="">Selecciona l’altra inscripció</option>'));
        var seen=new Set([id]);
        $('#resultats-cerca #tots-cursos .cns-academic-enrollment').each(function(){
            var m=/^info-academic-([1-9][0-9]{0,9})$/.exec(this.id||'');
            if(!m||Number(m[1])>2147483647||seen.has(m[1]))return;
            seen.add(m[1]);
            var title=$(this).closest('tr').children('td').eq(5).clone();
            title.find('.v12-enrollment-note,.badge,.v12-row-economic-badges,.v3-refund-badge').remove();
            counterpart.append($('<option></option>').val(m[1]).text(title.text().trim()+' · '+m[1]));
        });
        var request=$('<input type="text" class="form-control form-control-sm" maxlength="36" autocomplete="off" aria-label="Referència de l’autorització acreditada">');
        var status=$('<p class="small mt-2" role="status" aria-live="polite"></p>').text('Selecciona l’altra inscripció i l’import. Els casos de saldo lliure conciliat es poden revisar i confirmar directament.');
        var preview=$('<div class="mt-2"></div>');
        var review=$('<button type="button" class="btn btn-outline-primary btn-sm">Revisa l’autorització</button>');
        var amount=$('<input type="text" inputmode="decimal" maxlength="13" class="form-control form-control-sm" aria-label="Import a traspassar en euros">');
        var draft=$('<button type="button" class="btn btn-outline-primary btn-sm">Prepara el traspàs</button>');
        var reason=$('<input type="text" class="form-control form-control-sm" maxlength="130" autocomplete="off" required>');
        var cancel=$('<button type="button" class="btn btn-outline-primary btn-sm">Cancel·la</button>');
        cancel.on('click',function(){
            if(busy||mutationBusy()||fixed)return;
            box.remove();
            view.find('[data-wallet-action="'+direction+'"]').attr('aria-pressed','false').trigger('focus');
        });
        box.append($('<label class="d-block mb-2"></label>').append($('<span class="small"></span>').text(direction==='OUT'?'Inscripció de destinació':'Inscripció d’origen'),counterpart),
            $('<label class="d-block mb-2"></label>').append($('<span class="small"></span>').text('Referència de l’autorització acreditada'),request),
            $('<label class="d-block mb-2"></label>').append($('<span class="small"></span>').text('Import parcial o total (€)'),amount),
            $('<label class="d-block mb-2 small">Motiu o acord</label>').append(reason),
            $('<div class="v12-money-choice-grid"></div>').append(cancel,draft,review),status,preview);
        var busy=false, fixed=false, completed=false, projectionPending=false, correctAmount=false;
        var nativeReview=null, originalRecovery=null;
        var feedback=$('<p class="small v12-wallet-remainder" role="status"></p>');
        var full=$('<button type="button" class="btn btn-outline-primary btn-sm">Utilitza tot l’import disponible</button>');
        amount.closest('label').after(full,feedback);
        function sourceLimit(){
            if(direction==='IN')return counterpart.val()?snapshotOtherWalletAmount(id,counterpart.val(),view.closest('.modal-body')):null;
            return view.attr('data-wallet-kind')==='CALCULATED'?Number(view.attr('data-wallet-free-cents')):null;
        }
        function transferLimit(other){
            var body=view.closest('.modal-body');
            return walletTransferLimit(direction,id,other,compatibleOtherWalletSnapshot(id,body),
                body.data('v12-payment-proof'),direction==='OUT'?sourceLimit():null);
        }
        function updateOptions(){
            if(busy||fixed)return;
            // Keep the original enrollment selectable for replay even after
            // payment, when it no longer qualifies for a new proposal.
            var replay=uuid.test(request.val().trim().toLowerCase());
            counterpart.find('option[value!=""]').each(function(){
                var limit=transferLimit(this.value);
                var eligible=Number.isSafeInteger(limit)&&limit>0;
                this.hidden=this.disabled=!eligible&&!replay&&!this.selected;
                if(!this.dataset.title)this.dataset.title=this.textContent;
                this.textContent=this.dataset.title+(eligible?' · màxim '+balanceCurrency(limit):
                    replay?' · consulta per referència':limit===0?' · sense import aplicable':' · pendent de verificar');
            });
            remainder();
        }
        function enteredCents(){
            var m=/^([0-9]{1,10})(?:[,.]([0-9]{1,2}))?$/.exec(amount.val().trim());
            return m?Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')):0;
        }
        function remainder(){
            var limit=transferLimit(counterpart.val()), n=enteredCents();
            full.prop('disabled',busy||fixed||!(limit>0));
            if(!counterpart.val()){
                feedback.text('Selecciona una matrícula compatible. Per recuperar un traspàs anterior, introdueix primer la referència.');
                return;
            }
            if(!Number.isSafeInteger(limit)){feedback.text('Import d’origen o de destí pendent de verificar.');return;}
            if(!limit){feedback.text('No hi ha cap import aplicable entre aquestes matrícules.');return;}
            feedback.text(!n?'Disponible a l’origen: '+balanceCurrency(sourceLimit())+' · Màxim aplicable: '+balanceCurrency(limit):
                n>limit?'L’import supera el màxim aplicable de '+balanceCurrency(limit)+'.':
                'Romanent lliure previst: '+balanceCurrency(sourceLimit()-n));
        }
        full.on('click',function(){
            var limit=transferLimit(counterpart.val());
            if(!Number.isSafeInteger(limit)||limit<=0){remainder();return;}
            amount.val((limit/100).toFixed(2).replace('.',',')).trigger('input');
        });
        amount.on('input',remainder);
        var previousOther='';
        counterpart.on('change',function(){
            if(!fixed){
                if(previousOther && previousOther!==counterpart.val()){amount.val('');request.val('');}
                previousOther=counterpart.val();updateOptions();
            }
        });
        box.on('wallet:source-update',updateOptions);
        request.on('input',updateOptions);
        var uuid=/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/;
        function current(){return academicDetailActive&&version===academicDetailVersion&&String(academicEnrollmentId)===id&&currentDni===student&&box[0].isConnected&&view[0].isConnected;}
        function recoveryIdentity(data){
            return {id:data.id,dni:data.dni,counterpart:data.counterpart,direction:data.direction,request_id:data.request_id};
        }
        function call(action,data,done,mutate){
            if(!current()||busy||completed||mutationBusy())return;
            busy=true;if(mutate){
                correctAmount=false;fixed=true;box.attr('data-preserve-request','1');
                if(!originalRecovery){
                    originalRecovery=recoveryIdentity(data);
                }
            }box.find('button,input,select').prop('disabled',true);
            var req=mutate?trackModalMutation(write(action,data)):read(action,data);
            req.done(function(r){
                if(!current())return;
                if(!r||r.ok!==true||r.id!==Number(id)||r.request_id!==data.request_id||!done(r)){
                    status.text('Resposta no acreditada. Revisa la mateixa referència abans de repetir.');
                    if(mutate||originalRecovery)recoveryButton(originalRecovery||data);
                }
            }).fail(function(){
                if(!current())return;
                status.text(mutate?'Resultat incert. Recupera o revisa la mateixa referència; no iniciïs un altre traspàs.':'No hi ha una proposta acreditada disponible per a aquesta selecció.');
                if(mutate||originalRecovery) recoveryButton(originalRecovery||data);
            }).always(function(){busy=false;if(current()){box.find('button,input,select').prop('disabled',false);if(fixed){
                    counterpart.add(request).add(amount).add(draft).add(full).prop('disabled',true);
                    cancel.prop('hidden',true);reason.prop('disabled',completed||projectionPending||!!reason.val().trim());
                }
                if(completed||projectionPending)review.prop('disabled',true);
                else if(fixed&&correctAmount)amount.prop('disabled',false);
                updateOptions();}});
        }
        function recoveryButton(data){
            box.attr('data-preserve-request','1');
            if(!originalRecovery){
                originalRecovery=recoveryIdentity(data);
            }
            data=originalRecovery;
            preview.empty().append($('<p class="small text-break"></p>').text('Referència · '+data.request_id));
            preview.append($('<button type="button" class="btn btn-outline-primary btn-sm">Recupera el traspàs original</button>').on('click',function(){
                var cmd=recoveryIdentity(data);
                call('wallet_transfer_recover',cmd,function(r){return showResult(r,cmd);},true);
            }));
        }
        function showResult(r,data){
            if(r.status==='FISCAL_READY'||r.status==='FISCAL_PENDING'){
                fixed=true;box.attr('data-preserve-request','1');preview.empty();
                status.text(r.status==='FISCAL_READY'?'Documents fiscals emesos i acreditats. Revisa aquesta mateixa referència i confirma el moviment de diners.':'Preparació fiscal pendent de conciliació. Revisa aquesta mateixa referència per reprendre-la; no iniciïs un altre traspàs.');
                return true;
            }
            if(r.status==='PROJECTION_PENDING'){
                fixed=true;projectionPending=true;refreshWalletAfterEffect(view);
                status.text('Moviment registrat al SIF. Projecció WEB pendent de completar.');
                recoveryButton(data);return true;
            }
            if(r.status==='ACKNOWLEDGED'){
                box.removeAttr('data-preserve-request data-transfer-direction');
                originalRecovery=null;nativeReview=null;
                fixed=true;completed=true;preview.empty();
                status.addClass('text-break').text('Traspàs conciliat i projecció WEB confirmada. Referència · '+data.request_id);
                if(r.combined_review){
                    status.text('Tram directe conciliat. Revisa els permisos i l’expedient abans de continuar amb USOC. Referència · '+data.request_id);
                }
                if(direction==='IN'&&r.combined_usoc){
                    var plan=Object.assign({},r.combined_usoc,{origin:Number(data.counterpart),destination:Number(id),request_id:data.request_id});
                    if(plan.phase==='APPLIED'){
                        status.text('Traspàs conjunt completat · '+balanceCurrency(plan.student_cents+plan.entity_cents)+
                            ' · Referència '+plan.request_id+' · Justificant USOC '+plan.payment);
                        refreshWalletAfterEffect(view);return true;
                    }
                    var billed=plan.phase==='TRANSFER_PENDING';
                    status.text('Pagament directe conciliat · '+balanceCurrency(plan.student_cents)+
                        '. Part USOC per comprovar · '+balanceCurrency(plan.entity_cents)+'. Referència · '+plan.request_id);
                    var linkedInvoice;
                    preview.append($('<button type="button" class="btn btn-outline-primary btn-sm"></button>').text(
                        billed?'Continua amb la factura existent':'Continua amb la factura i el traspàs USOC').on('click',function(){
                        if(!current()||busy||mutationBusy())return;
                        if(!linkedInvoice||!linkedInvoice[0].isConnected)linkedInvoice=openUsocContinuation(view,detail,plan);
                        if(linkedInvoice)linkedInvoice[0].scrollIntoView({block:'start'});
                    }));
                }
                refreshWalletAfterEffect(view);return true;
            }
            return false;
        }
        function selectionStillValid(data,cents){
            if(data.counterpart!==counterpart.val()||data.request_id!==request.val().trim().toLowerCase()||
                data.direction!==direction||enteredCents()!==cents)return false;
            // A signed fiscal plan and a pinned retry are reconciled by the owner.
            // A new native transfer must still fit the latest enrollment balances.
            if(fixed||data.amount_cents===undefined)return true;
            if(direction==='OUT'&&(view.attr('data-wallet-kind')!=='CALCULATED'||
                view.attr('data-wallet-transfer-restricted')==='1'))return false;
            var limit=transferLimit(data.counterpart);
            return Number.isSafeInteger(limit)&&cents>0&&cents<=limit;
        }
        function renderTransferPreview(r,data){
                var p=r.preview;
                var fiscal=r.status==='FISCAL_REVIEW';
                if((r.status!=='READY_FOR_REVIEW'&&!fiscal)||!p||!/^[a-f0-9]{64}$/.test(r.review_token||'')||
                    !['cents','retained_cents','target_after_cents','invoice_count','lot_count'].every(function(k){return Number.isSafeInteger(p[k])&&p[k]>=0&&p[k]<=999999999999;})||
                    (data.amount_cents!==undefined&&p.cents!==data.amount_cents)||p.cents<=0||p.lot_count<=0||p.invoice_count<=0||p.target_after_cents<p.cents)return false;
                correctAmount=false;
                if(amount.val().trim()!=='' && enteredCents()!==p.cents){
                    correctAmount=fixed;
                    status.text('L’import autoritzat és '+balanceCurrency(p.cents)+'. Revisa l’import introduït abans de continuar.');
                    return true;
                }
                if(!amount.val().trim())amount.val((p.cents/100).toFixed(2).replace('.',','));
                function recheck(){
                    if(selectionStillValid(data,p.cents))return true;
                    preview.empty();
                    status.text('La selecció o la disponibilitat ha canviat. Actualitza les dades i torna a revisar el traspàs.');
                    return false;
                }
                if(!recheck())return true;
                var euro=new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'});
                status.text((fiscal?'Emissió fiscal autoritzada · ':data.amount_cents?'Saldo lliure disponible · ':'Proposta acreditada · ')+p.lot_count+' lots · '+p.invoice_count+' factures de destí');
                var both=null,plan=!fiscal&&direction==='IN'&&r.combined_usoc;
                var edited=false;
                if(!fiscal&&direction==='IN'&&r.usoc_choices){
                    combinedFundingForm(preview,r.usoc_choices,plan,function(){
                        edited=true;
                        preview.find('.v12-confirm-transfer').prop('disabled',true);
                        status.text('Revisa el repartiment abans de confirmar o torna a revisar l’autorització per descartar-lo.');
                    },function(parts){
                        if(!current()||busy||mutationBusy()||!recheck())return;
                        var query=Object.assign({},data,{usoc_funding:parts});
                        preview.empty();status.text('Verificant cada cobrament USOC…');
                        call('wallet_transfer_preview',query,function(reply){
                            if(showResult(reply,data))return true;
                            if(!reply.combined_usoc||!reply.combined_usoc.funding||reply.preview.cents!==p.cents)return false;
                            return renderTransferPreview(reply,data);
                        });
                    });
                }
                if(plan){
                    if(!/^[a-f0-9]{64}$/.test(plan.token)||p.cents!==plan.student_cents||!Number.isSafeInteger(plan.entity_cents)||plan.entity_cents<=0)return false;
                    both=$('<input type="checkbox" class="me-2">').prop('checked',!!plan.funding);
                    if(plan.funding){
                        Object.entries(plan.funding).forEach(function(pair){
                            preview.append($('<p class="small text-break mb-1"></p>').text('Cobrament '+pair[0]+' · '+balanceCurrency(pair[1])));
                        });
                    }
                    preview.append($('<label class="d-block mb-2 small"></label>').append(both,
                        $('<strong></strong>').text('Inclou '+balanceCurrency(plan.entity_cents)+' d’USOC · Total a traspassar '+
                            balanceCurrency(p.cents+plan.entity_cents))),
                        $('<p class="small text-break"></p>').text('Romanent USOC a l’origen · '+balanceCurrency(plan.remaining_cents)+
                        '. Pendent USOC al destí · '+balanceCurrency(plan.invoice_cents-plan.entity_cents)+
                        '. Primer es registra el pagament directe. Quan confirmis l’emissió fiscal, s’aplicarà la part USOC si les dades coincideixen. Si falla, el primer tram es conserva.'));
                }
                preview.append($('<p class="small"></p>').text('Import: '+euro.format(p.cents/100)+' · Romanent a origen: '+euro.format(p.retained_cents/100)+' · Destí: '+euro.format(p.target_after_cents/100)),
                    $('<button type="button" class="btn btn-primary btn-sm v12-confirm-transfer">Confirma el traspàs acreditat</button>').text(fiscal?'Confirma l’emissió fiscal':'Confirma el traspàs acreditat').on('click',function(){
                        var note=reason.val().trim();
                        if(edited||!current()||busy||mutationBusy()||!recheck())return;
                        if(!note||note.length>130){reason.trigger('focus');status.text('Indica el motiu o l’acord abans de confirmar.');return;}
                        var joint=both&&both.prop('checked');
                        if(!window.confirm(joint?'Confirma el traspàs de '+balanceCurrency(p.cents+plan.entity_cents)+
                            ' en dos trams a la matrícula '+id+'? El segon queda pendent de l’emissió fiscal.':
                            fiscal?'Confirma l’emissió fiscal per '+euro.format(p.cents/100)+'? Els diners encara no es mouran.':'Confirma el traspàs de '+euro.format(p.cents/100)+'?'))return;
                        // Pin the original typed amount only for a native
                        // read-only plan, not for a signed fiscal workflow.
                        if(!fiscal&&data.amount_cents!==undefined)nativeReview=Object.assign({},data);
                        preview.empty();
                        var command=Object.assign({},data,{review_token:joint?plan.token:r.review_token,reason:note});
                        if(joint&&plan.funding)command.usoc_funding=plan.funding;
                        call('wallet_transfer_confirm',command,function(result){return showResult(result,data);},true);
                    }));
                return true;
        }
        counterpart.add(request).add(amount).on('change input',function(){preview.empty();status.text('Cal revisar aquesta selecció.');});
        draft.on('click',function(){
            if(direction==='OUT'&&view.attr('data-wallet-kind')!=='CALCULATED'){
                status.text('Actualitza la disponibilitat abans de preparar el traspàs.');return;
            }
            if(direction==='OUT'&&view.attr('data-wallet-transfer-restricted')==='1'){
                status.text('Procedència acreditada, però el traspàs d’aquesta matrícula encara no està conciliat.');return;
            }
            var other=counterpart.val(),ref=request.val().trim().toLowerCase();
            var cents=enteredCents();
            if(!seen.has(other)||other===id||!Number.isSafeInteger(cents)||cents<=0||cents>999999999999){
                status.text('Selecciona l’altra matrícula i un import vàlid.');return;
            }
            var limit=transferLimit(other);
            if(!Number.isSafeInteger(limit)||limit<=0){
                status.text('No consta un import disponible acreditat. Actualitza la consulta o recupera una referència existent.');return;
            }
            if(cents>limit){
                status.text('L’import supera el màxim aplicable de '+balanceCurrency(limit)+'. Actualitza la consulta o redueix l’import.');return;
            }
            if(ref===''&&window.crypto&&typeof window.crypto.randomUUID==='function'){ref=window.crypto.randomUUID();request.val(ref);}
            if(!uuid.test(ref)){status.text('Cal una referència UUID vàlida.');return;}
            var data={id:id,dni:student,counterpart:other,direction:direction,request_id:ref,amount_cents:cents};
            preview.empty();status.text('Consultant la disponibilitat i les factures aptes…');
            call('wallet_transfer_draft',data,function(r){
                if(showResult(r,data))return true;
                if(r.status==='READY_FOR_REVIEW')return renderTransferPreview(r,data);
                var d=r.draft;
                if(r.status!=='UNSIGNED_REQUEST'||!d||!['FAC044_FREE_SCOPED_REQUEST_V1','FAC044_FREE_FISCAL_REQUEST_V2'].includes(d.schema)||d.executable!==false||
                    d.request_id!==ref||d.amount_cents!==cents||!/^[a-f0-9]{64}$/.test(d.scope_sha256||''))return false;
                status.text('Sol·licitud preparada, sense autorització. No s’ha mogut cap import.');
                if(Object.prototype.hasOwnProperty.call(d,'first_usoc_student')){
                    var message=firstUsocTransferMessage(d,cents);
                    if(!message)return false;
                    preview.append($('<p class="small mb-2"></p>').text(message));
                }
                var text=$('<textarea class="form-control form-control-sm" readonly rows="6" aria-label="Sol·licitud per al propietari fiscal"></textarea>').val(JSON.stringify(d,null,2));
                preview.append($('<p class="small"></p>').text((d.schema==='FAC044_FREE_FISCAL_REQUEST_V2'?'Cal autorització fiscal per als documents. Amb el pla signat, revisa aquesta mateixa referència i confirma l’emissió fiscal abans del moviment de diners.':'El propietari fiscal ha de validar els lots i signar l’assignació a factures. Després, torna a revisar aquesta mateixa referència.')),text,
                    $('<button type="button" class="btn btn-outline-primary btn-sm mt-2">Copia la sol·licitud</button>').on('click',function(){
                        text[0].focus();text[0].select();
                        if(window.navigator.clipboard)window.navigator.clipboard.writeText(text.val()).then(function(){
                            if(current())status.text('Sol·licitud copiada, pendent de signatura.');
                        },function(){if(current())status.text('Text seleccionat: copia’l manualment.');});
                    }));
                return true;
            });
        });
        review.on('click',function(){
            var other=counterpart.val(),ref=request.val().trim().toLowerCase();
            if(!seen.has(other)||other===id||!uuid.test(ref)){status.text('Selecciona una matrícula i una referència d’autorització vàlida.');return;}
            var data={id:id,dni:student,counterpart:other,direction:direction,request_id:ref};
            var nativeRetry=fixed&&nativeReview!==null;
            if(nativeRetry){
                if(nativeReview.counterpart!==other||nativeReview.request_id!==ref||
                    nativeReview.direction!==direction||nativeReview.amount_cents!==enteredCents())return;
                data=Object.assign({},nativeReview);
            }
            preview.empty();status.text('Verificant titularitat, saldo, lots i cobertura fiscal…');
            // Draft is the native read-only comparison. The owner checks
            // the request journal before building a new plan under FLOW.
            // If the original scope no longer qualifies, keep the same
            // recovery action; never switch to a different fiscal path.
            call(nativeRetry?'wallet_transfer_draft':'wallet_transfer_preview',data,function(r){
                if(nativeRetry&&!['READY_FOR_REVIEW','PROJECTION_PENDING','ACKNOWLEDGED'].includes(r.status)){
                    status.text('El circuit original necessita revisió. Recupera la mateixa referència; no iniciïs un altre traspàs.');
                    recoveryButton(originalRecovery||data);return true;
                }
                if(showResult(r,data))return true;
                return renderTransferPreview(r,data);
            });
        });
        updateOptions();
        return box;
    }

    function matchesEntityReview(r,original){
        if(!r||!Number.isSafeInteger(r.amount_cents)||r.amount_cents<=0||r.amount_cents>999999999999)return false;
        var token=r.status==='APPLIED'?r.scope_sha256:r.review_token;
        if(typeof token!=='string'||!/^[a-f0-9]{64}$/.test(token))return false;
        if(r.status==='APPLIED'){
            if(typeof r.payment!=='string'||!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(r.payment))return false;
        }else if(r.status!=='REVIEW')return false;
        return !original||(token===original.review_token&&r.amount_cents===original.amount_cents&&
            r.request_id===original.request_id&&r.origin===original.origin&&r.destination===original.destination);
    }
    function entityTransferCents(value){
        var input=value.trim();
        if(!input)return null;
        var match=/^([0-9]{1,10})(?:[,.]([0-9]{1,2}))?$/.exec(input);
        if(!match)return false;
        return Number(match[1])*100+Number(((match[2]||'')+'00').slice(0,2))||false;
    }
    function entityFundingSelection(available,values,total){
        var selected={},sum=0;
        for(var uuid of Object.keys(values)){
            var cents=entityTransferCents(values[uuid]);
            if(cents===null)continue;
            if(!Number.isSafeInteger(available[uuid])||cents===false||cents>available[uuid])return null;
            selected[uuid]=cents;sum+=cents;
        }
        return sum===total&&sum>0?selected:null;
    }
    function matchesCombinedUsoc(plan,invoice,r){
        if(plan&&plan.funding&&(!r||!r.funding||Object.keys(plan.funding).length!==Object.keys(r.funding).length||
            !Object.keys(plan.funding).every(function(k){return r.funding[k]===plan.funding[k];})))return false;
        return !!plan&&!!invoice&&!!r&&r.ok===true&&r.status==='REVIEW'&&r.policy==='FAC044_USOC_STUDENT_FUNDS_V1'&&
            /^[a-f0-9]{64}$/.test(plan.key)&&plan.key===r.combined_key&&r.target_invoice===invoice.uuid_factura&&
            entityTransferCents(invoice.total)===plan.invoice_cents&&r.id===plan.destination&&r.destination===plan.destination&&
            r.origin===plan.origin&&r.request_id===plan.request_id&&r.amount_cents===plan.entity_cents&&
            r.remaining_cents===plan.remaining_cents&&r.pending_cents===plan.invoice_cents-plan.entity_cents&&matchesEntityReview(r,null);
    }
    function openUsocContinuation(view,detail,plan){
        if(plan.phase==='TRANSFER_PENDING')return mountEntityReassignment(view,detail,{plan:plan,automatic:false});
        if(plan.phase==='INVOICE_PENDING')return mountUsocEntityInvoice(view,detail,false,plan);
        return null;
    }
    function usocResumeAction(item,reply){
        if(!reply||reply.ok!==true||reply.id!==item.destination||reply.request_id!==item.request_id)return null;
        if(reply.status==='PROJECTION_PENDING')return 'PROJECTION_PENDING';
        var plan=reply.combined_usoc;
        if(reply.status!=='ACKNOWLEDGED'||!plan||plan.student_cents!==item.student_cents||
            plan.entity_cents!==item.entity_cents||!['TRANSFER_PENDING','INVOICE_PENDING','APPLIED'].includes(plan.phase))return null;
        return plan.phase;
    }
    function mountEntityReassignment(view,detail,combined){
        var id=String(academicEnrollmentId),dni=currentDni,version=academicDetailVersion;
        var box=$('<section class="v12-money-intake mt-3 v12-specialist-money"></section>').prependTo(detail);
        box.append($('<h3 class="v12-money-heading">Traspassa la part pagada per USOC</h3>'),
            $('<p class="small"></p>').text('Destí · matrícula '+id+'. Cal una quota retinguda i rectificada del mateix alumne i entitat, i una factura amb import pendent. L’aportació d’USOC compta com a pagament de l’alumne.'));
        var historyButton=$('<button type="button" class="btn btn-outline-primary w-100 mb-2" aria-expanded="false">Consulta els meus traspassos USOC i reprèn els pendents</button>').appendTo(box);
        var historyPanel=$('<section class="text-break small mb-3" aria-live="polite" hidden></section>').appendTo(box);
        var historyVersion=0;
        function current(){return box[0].isConnected&&currentDni===dni&&version===academicDetailVersion&&String(academicEnrollmentId)===id;}
        function pendingRow(item,sequence){
            var labels={PROJECTION_PENDING:'Falta actualitzar WEB',INVOICE_PENDING:'Falta emetre la factura USOC',
                TRANSFER_PENDING:'Factura emesa · falta aplicar la part USOC'};
            var row=$('<article class="border rounded p-2 mb-2"></article>').appendTo(historyPanel);
            row.append($('<strong class="d-block"></strong>').text(labels[item.phase]),
                $('<div></div>').text('Matrícula '+item.origin+' → '+item.destination+' · Tram directe '+
                    balanceCurrency(item.student_cents)+' · USOC '+balanceCurrency(item.entity_cents)),
                $('<div></div>').text('Referència · '+item.request_id));
            var btn=$('<button type="button" class="btn btn-outline-primary btn-sm mt-2"></button>').text(
                item.phase==='PROJECTION_PENDING'?'Reprèn l’actualització WEB':'Reprèn el traspàs').appendTo(row);
            var msg=$('<p class="mb-0 mt-1" role="status"></p>').appendTo(row);
            var stage=null,waiting=false;
            btn.on('click',function(){
                if(!current()||sequence!==historyVersion||waiting||busy||mutationBusy())return;
                if(stage&&stage[0].isConnected){stage[0].scrollIntoView({block:'start'});return;}
                var query={id:id,dni:dni,counterpart:String(item.origin),direction:'IN',request_id:item.request_id};
                var recoverWeb=item.phase==='PROJECTION_PENDING';
                waiting=true;btn.prop('disabled',true);msg.text('Comprovant la referència original…');
                function active(){return current()&&sequence===historyVersion&&row[0].isConnected;}
                function failed(){if(active())msg.text('No s’ha pogut verificar la referència. Actualitza l’historial abans de continuar.');}
                var req=recoverWeb?trackModalMutation(write('wallet_transfer_recover',query)):read('wallet_transfer_preview',query);
                req.done(function(reply){
                    if(!active())return;
                    var phase=usocResumeAction(item,reply);
                    if(!phase)return failed();
                    if(phase==='PROJECTION_PENDING'){msg.text('WEB encara no ha confirmat el primer tram.');return;}
                    if(phase==='APPLIED'){loadHistory();return;}
                    msg.text(labels[phase]);
                    stage=openUsocContinuation(view,detail,Object.assign({},reply.combined_usoc,{
                        origin:item.origin,destination:item.destination,request_id:item.request_id}));
                    if(stage)stage[0].scrollIntoView({block:'start'});
                    if(recoverWeb)refreshWalletAfterEffect(view);
                }).fail(failed).always(function(){waiting=false;if(active())btn.prop('disabled',false);});
            });
        }
        function loadHistory(){
            var sequence=++historyVersion;
            historyButton.attr('aria-expanded','true');
            historyPanel.prop('hidden',false).text('Consultant les reassignacions al SIF…');
            function failure(){
                if(current()&&sequence===historyVersion)historyPanel.text('No s’ha pogut verificar l’historial. Torna a consultar-lo.');
            }
            read('usoc_entity_transfer_history',{id:id,dni:dni},true).done(function(r){
                if(!current()||sequence!==historyVersion)return;
                if(!r||r.ok!==true||r.id!==Number(id)||!Array.isArray(r.receipts))return failure();
                historyPanel.empty();
                if(!Array.isArray(r.pending))return failure();
                if(!r.receipts.length&&!r.pending.length){
                    historyPanel.text('No tens traspassos USOC acreditats ni pendents per a aquesta matrícula.');return;
                }
                r.pending.forEach(function(item){pendingRow(item,sequence);});
                r.receipts.forEach(function(item){
                    var incoming=item.destination===Number(id);
                    var row=$('<article class="border rounded p-2 mb-2"></article>').appendTo(historyPanel);
                    row.append($('<strong class="d-block"></strong>').text((incoming?'Rebut de la matrícula '+item.origin:
                        'Traspassat a la matrícula '+item.destination)+' · '+balanceCurrency(item.amount_cents)),
                        $('<div></div>').text('Referència · '+item.request_id),
                        $('<div></div>').text('Justificant · '+item.payment));
                });
            }).fail(failure);
        }
        historyButton.on('click',function(){
            if(busy||!current())return;
            if(historyPanel.prop('hidden'))return loadHistory();
            historyVersion++;historyPanel.empty().prop('hidden',true);
            historyButton.attr('aria-expanded','false');
        });
        var origin=$('<input class="form-control form-control-sm" inputmode="numeric" maxlength="10" autocomplete="off">');
        var amount=$('<input class="form-control form-control-sm" inputmode="decimal" maxlength="13" autocomplete="off" placeholder="Màxim aplicable">');
        var ref=$('<input class="form-control form-control-sm" maxlength="36" autocomplete="off">');
        var split=$('<fieldset class="mb-2" hidden></fieldset>');
        var selection=null;
        var actions=$('<div class="v12-money-choice-grid"></div>');
        var preview=$('<button type="button" class="btn btn-outline-primary">Revisa la reassignació</button>').appendTo(actions);
        var recover=$('<button type="button" class="btn btn-outline-primary">Consulta el justificant</button>').appendTo(actions);
        var confirmButton=$('<button type="button" class="btn btn-primary" hidden>Confirma la reassignació</button>').appendTo(actions);
        var another=$('<button type="button" class="btn btn-outline-primary" hidden>Nova reassignació</button>').appendTo(actions);
        var status=$('<p role="status" class="small mt-2"></p>');
        box.append($('<label class="d-block small mb-2">Matrícula d’origen</label>').append(origin),
            $('<label class="d-block small mb-2">Import a reassignar en € (opcional)</label>').append(amount),
            $('<label class="d-block small mb-2">Referència de l’operació</label>').append(ref),split,actions,status);
        var reviewed=null,submitted=null,busy=false,locked=false,done=false;
        function reset(){
            preview.text('Revisa la reassignació');
            reviewed=null;confirmButton.prop('hidden',true);status.empty();
        }
        function clearSplit(){
            selection=null;split.empty().prop('hidden',true);reset();
        }
        origin.add(ref).add(amount).on('input',clearSplit);
        function chooseFunding(r){
            selection=r;
            split.empty().prop('hidden',false).append($('<legend class="small fw-bold"></legend>').text(
                'Reparteix '+balanceCurrency(r.amount_cents)+' entre els cobraments d’origen. Deixa en blanc els que no vulguis utilitzar.'));
            Object.entries(r.available).forEach(function(pair){
                var field=$('<input class="form-control form-control-sm" inputmode="decimal" maxlength="13" autocomplete="off">')
                    .attr('data-charge',pair[0]).on('input',reset);
                split.append($('<label class="d-block text-break small mb-2"></label>').text(
                    'Cobrament '+pair[0]+' · màxim '+balanceCurrency(pair[1])).append(field));
            });
            split.find('input').first().trigger('focus');
        }
        function send(kind,automatic){
            var continueNow=false;
            if((locked&&kind!=='recover')||busy||done||mutationBusy()||!box[0].isConnected||version!==academicDetailVersion||currentDni!==dni||String(academicEnrollmentId)!==id)return;
            var from=origin.val().trim(),request=ref.val().trim().toLowerCase();
            if(kind==='preview'&&!request&&window.crypto&&window.crypto.randomUUID)ref.val(request=window.crypto.randomUUID());
            if(!/^[1-9][0-9]{0,9}$/.test(from)||Number(from)>2147483647||from===id||!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(request)){
                status.text('Indica una matrícula d’origen diferent i una referència vàlida.');return;
            }
            var data={id:id,dni:dni,origin:from,request_id:request};
            var cents=kind==='recover'?null:entityTransferCents(amount.val());
            if(cents===false){status.text('Indica un import positiu amb un màxim de dos decimals.');return;}
            if(cents!==null)data.amount_cents=cents;
            if(selection&&kind!=='recover'){
                var chosen={};
                split.find('input').each(function(){chosen[this.dataset.charge]=this.value;});
                data.funding=entityFundingSelection(selection.available,chosen,selection.amount_cents);
                if(!data.funding){
                    status.text('Revisa els màxims i la suma dels imports. El total ha de ser '+balanceCurrency(selection.amount_cents)+'.');return;
                }
                data.amount_cents=selection.amount_cents;
            }
            if(kind==='confirm'){
                if(!reviewed||reviewed.policy!=='FAC044_USOC_STUDENT_FUNDS_V1'||reviewed.origin!==Number(from)||reviewed.request_id!==request||
                    !automatic&&!window.confirm('Reassignar '+balanceCurrency(reviewed.amount_cents)+' de la matrícula '+from+' a la '+id+' per a la mateixa entitat USOC?'))return;
                data.review_token=reviewed.review_token;submitted=reviewed;locked=true;
            }
            reset();busy=true;box.find('button,input').prop('disabled',true);
            status.text('Comprovant els documents i el cobrament de l’entitat…');
            var action='usoc_entity_transfer_'+kind;
            var req=kind==='preview'?read(action,data):trackModalMutation(write(action,data));
            function failure(){
                if(current())status.text(locked?'Resultat sense acreditar. Consulta el justificant amb la mateixa referència.':
                    'No s’ha pogut acreditar l’operació. Revisa les matrícules, l’expedient i els permisos.');
            }
            req.done(function(r){
                if(!current())return;
                if(!r||r.ok!==true||r.id!==Number(id)||r.origin!==Number(from)||r.destination!==Number(id)||r.request_id!==request||
                    (cents!==null&&r.amount_cents!==cents))return failure();
                if(kind==='recover'&&r.status==='NOT_FOUND'){
                    submitted=null;locked=false;reset();
                    status.text('No consta cap reassignació amb aquesta referència. Torna a revisar la proposta amb la mateixa referència abans de confirmar.');
                    return;
                }
                if(r.status==='SELECT_FUNDING'&&kind==='preview'&&!submitted&&!selection){
                    chooseFunding(r);status.text('Revisa el repartiment abans de confirmar.');return;
                }
                if(!matchesEntityReview(r,submitted))return failure();
                var label=balanceCurrency(r.amount_cents)+' · '+from+' → '+id;
                if(r.status==='APPLIED'&&r.payment){
                    done=locked=true;
                    var matched=combined&&combined.plan.request_id===request&&combined.plan.origin===Number(from)&&
                        combined.plan.destination===Number(id)&&combined.plan.entity_cents===r.amount_cents;
                    status.addClass('text-break').text((matched?'Traspàs conjunt completat · '+
                        balanceCurrency(combined.plan.student_cents+r.amount_cents)+' · Part USOC · ':'Reassignació registrada · ')+
                        label+' · Referència '+request+' · Justificant '+r.payment);
                    if(!historyPanel.prop('hidden'))loadHistory();
                    refreshWalletAfterEffect(view);
                    return;
                }
                if(kind!=='preview'||r.status!=='REVIEW')return failure();
                if(!r.source_number||!r.target_number)return failure();
                if(!Number.isSafeInteger(r.remaining_cents)||!Number.isSafeInteger(r.pending_cents)||
                    r.remaining_cents<0||r.pending_cents<0)return failure();
                reviewed=r;
                label+=' · Factures '+r.source_number+' → '+r.target_number;
                label+='. Romanent a l’origen '+balanceCurrency(r.remaining_cents)+'. Pendent al destí '+balanceCurrency(r.pending_cents);
                label+='. Cobraments · '+Object.entries(r.funding).map(function(pair){
                    return pair[0]+' ('+balanceCurrency(pair[1])+')';
                }).join(', ');
                if(r.policy!=='FAC044_USOC_STUDENT_FUNDS_V1'||!r.target_paid)return failure();
                var paid=r.target_paid;
                status.addClass('text-break').text(label+'. Total pagat al destí si confirmes el traspàs · '+
                    balanceCurrency(paid.total_cents)+' (alumne '+balanceCurrency(paid.student_cents)+
                    ' + USOC '+balanceCurrency(paid.entity_cents)+'). Encara no s’ha mogut cap import.');
                preview.text('Torna a revisar la proposta');
                if(automatic){
                    if(!matchesCombinedUsoc(combined.plan,combined.invoice,r)){
                        reviewed=null;
                        status.text('Les dades del traspàs conjunt han canviat. No s’ha aplicat la part USOC. Revisa la factura i els cobraments abans de continuar.');
                        return;
                    }
                    continueNow=true;
                }
                confirmButton.prop('hidden',false);
            }).fail(failure).always(function(){
                busy=false;if(!current())return;
                box.find('button').prop('disabled',done);historyButton.prop('disabled',false);
                another.prop('hidden',!done).prop('disabled',!done);
                preview.prop('disabled',locked);
                origin.add(ref).add(amount).prop('disabled',locked);
                split.find('input').prop('disabled',locked);
                if(continueNow)send('confirm',true);
            });
        }
        another.on('click',function(){
            if(!done||busy)return;
            origin.add(ref).add(amount).prop('readonly',false);
            combined=null;submitted=null;done=locked=false;clearSplit();
            origin.add(ref).add(amount).val('').prop('disabled',false);
            another.prop('hidden',true).prop('disabled',true);
            preview.add(recover).add(confirmButton).prop('disabled',false);
            origin.trigger('focus');
        });
        preview.on('click',function(){send('preview');});
        recover.on('click',function(){send('recover');});
        confirmButton.on('click',function(){send('confirm');});
        if(combined){
            origin.add(ref).add(amount).prop('readonly',true);
            origin.val(String(combined.plan.origin));ref.val(combined.plan.request_id);
            amount.val((combined.plan.entity_cents/100).toFixed(2));
            if(combined.automatic)send('preview',true);
            else send('recover');
        }
        return box;
    }

    function mountUsocEntityInvoice(view,detail,studentMode,plan) {
        if(!canEdit||view.attr('data-wallet-kind')==='GIFT_ENTITLEMENT'||!$('meta[name="prisma-wallet-transfer"]').length)return null;
        var prefix=studentMode?'usoc_student_invoice_':'usoc_entity_invoice_';
        var id=String(academicEnrollmentId),student=currentDni,version=academicDetailVersion,busy=false,fixed=false,receipt=null,expectedTotal=null,mailComplete=false,reviewAgain=false;
        var box=$('<section class="v12-money-intake mt-3 v12-specialist-money v12-usoc-invoice"></section>').toggleClass('v12-usoc-student-invoice',!!studentMode).prependTo(detail);
        box.append($('<h3 class="v12-money-heading"></h3>').text(studentMode?'Factura de l’alumne USOC':'Nova factura de l’entitat USOC'),
            $('<p class="small"></p>').text(studentMode?'Només per a un ingrés bancari real de l’alumne, encara no registrat al SIF. No és un traspàs entre inscripcions.':'Només per a finançament USOC amb el pagament de l’alumne acreditat i la quota de l’entitat pendent de facturar. No registra cap cobrament.'));
        var fields=$('<div class="v12-usoc-billing"></div>').appendTo(box);
        [['name','Nom fiscal'],['nif',studentMode?'NIF de l’alumne':'NIF de l’entitat'],['address','Adreça'],['cp','Codi postal'],['city','Població'],['province','Província'],['email','Correu de facturació']].forEach(function(f){
            $('<label class="small"></label>').text(f[1]).append($('<input class="form-control form-control-sm" autocomplete="off" maxlength="190">').attr('data-billing-field',f[0])).appendTo(fields);
        });
        var collection=$('<div class="v12-usoc-billing"></div>');
        if(studentMode){
            box.append(collection);
            [['amount','Import ingressat (€)','text'],['date','Data de l’ingrés','date'],['reference','Referència bancària','text']].forEach(function(f){
                $('<label class="small"></label>').text(f[1]).append($('<input class="form-control form-control-sm" autocomplete="off">').attr({type:f[2],'data-collection-field':f[0],maxlength:'120'})).appendTo(collection);
            });
            $('<label class="small">Banc</label>').append($('<select class="form-control form-control-sm" data-collection-field="bank"><option value="">Selecciona banc</option><option value="BBVA">BBVA</option><option value="CAIXA">CaixaBank</option></select>')).appendTo(collection);
        }else{
            box.append($('<button type="button" class="btn btn-outline-primary btn-sm mb-2">Factura de l’alumne USOC (ingrés bancari)</button>').on('click',function(){
                if(busy||mutationBusy())return;
                var panel=detail.find('.v12-usoc-student-invoice').first();
                if(!panel.length)panel=mountUsocEntityInvoice(view,detail,true);
                if(panel&&panel.length){panel[0].scrollIntoView({block:'start'});panel.find('input:enabled,button:enabled').first().trigger('focus');}
            }));
        }
        var ref=$('<input class="form-control form-control-sm" maxlength="36" autocomplete="off" aria-label="Referència de facturació USOC">');
        var preview=$('<button type="button" class="btn btn-outline-primary btn-sm">Previsualitza la factura</button>');
        var recover=$('<button type="button" class="btn btn-outline-primary btn-sm">Recupera la factura original</button>');
        var status=$('<p class="small mt-2" role="status" aria-live="polite"></p>'),out=$('<div></div>');
        box.append($('<label class="d-block mt-2 small">Referència</label>').append(ref),
            $('<div class="v12-money-choice-grid"></div>').append(preview,recover),status,out);
        if(plan){
            ref.val(plan.request_id).prop('readonly',true);
            fields.find('[data-billing-field="nif"]').val(plan.nif).prop('readonly',true);
            box.find('.v12-money-heading').text('Traspàs conjunt · Factura USOC');
            box.find('p').first().text('Pagament directe conciliat. Revisa la factura de '+balanceCurrency(plan.invoice_cents)+
                ' abans d’aplicar '+balanceCurrency(plan.entity_cents)+' d’USOC. Si ja s’ha emès, recupera-la amb la mateixa referència.');
        }
        function current(){return academicDetailActive&&version===academicDetailVersion&&String(academicEnrollmentId)===id&&currentDni===student&&box[0].isConnected;}
        function command(withBilling){
            var r=ref.val().trim().toLowerCase();
            if(withBilling&&r===''&&window.crypto&&typeof window.crypto.randomUUID==='function'){r=window.crypto.randomUUID();ref.val(r);}
            if(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(r)){status.text('Cal una referència UUID vàlida.');return null;}
            var c={id:id,dni:student,request_id:r};
            if(withBilling){
                var b={country:'ES'},ok=true;
                fields.find('input').each(function(){var v=$(this).val().trim();if(!v)ok=false;b[$(this).attr('data-billing-field')]=v;});
                if(!ok){status.text(studentMode?'Completa les dades fiscals de l’alumne.':'Completa les dades fiscals de l’entitat.');return null;}c.billing=b;
                if(studentMode){
                    var payment={mode:'TRANSFER'};
                    collection.find('[data-collection-field]').each(function(){payment[$(this).attr('data-collection-field')]=$(this).val().trim();});
                    payment.amount=payment.amount.replace(',','.');
                    if(!/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,2})?$/.test(payment.amount)||Number(payment.amount)<=0||!payment.date||!payment.reference||!payment.bank){
                        status.text('Completa el justificant bancari real: import, data, referència i banc.');return null;
                    }
                    c.collection=payment;
                }
            }
            return c;
        }
        function disable(){
            box.find('input,button,select').prop('disabled',busy);
            if(fixed){
                ref.prop('disabled',true);
                if(!reviewAgain||expectedTotal!==null)fields.add(collection).find('input,select').prop('disabled',true);
                if(!reviewAgain)preview.prop('disabled',true);
            }
            if(mailComplete)recover.prop('disabled',true);
        }
        var mailText={
            NOT_CHECKED:'Reserva del correu no comprovada. Pots recuperar la mateixa referència.',
            RESERVED:'Correu i còpia de resguard reservats a la cua fiscal. No acredita l’enviament.',
            PENDING_DISABLED:'Reserva del correu pendent: enviament no habilitat.',
            PENDING_RECOVERY:'Reserva del correu pendent. Recupera la mateixa referència.',
            NOT_REQUESTED:'No consta una petició de correu en l’ordre original.'
        };
        function issuedStatus(message){
            var money=studentMode?'cobrament registrat · quota pagada '+receipt.balance.paid+' € · pendent '+receipt.balance.pending+' € · '+(receipt.projection==='PROJECTED'?'WEB actualitzat.':'Actualització WEB pendent. '):plan?'Consulta el resultat del traspàs conjunt al justificant. ':'cap cobrament registrat. ';
            status.text('Factura '+receipt.num_visible+' emesa · '+receipt.total+' € · '+money+' '+message);
        }
        function result(r,issuedNow){
            if(r.status==='ISSUED'){
                var mail=r.mail_reservation||'NOT_CHECKED';
                if(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(r.uuid_factura||'')||
                    typeof r.num_visible!=='string'||!r.num_visible.trim()||r.num_visible.length>80||
                    typeof r.total!=='string'||!/^[0-9]{1,10}\.[0-9]{2}$/.test(r.total)||Number(r.total)<=0||
                    !Object.prototype.hasOwnProperty.call(mailText,mail)||
                    (expectedTotal!==null&&Number(expectedTotal)!==Number(r.total))||
                    (receipt&&(receipt.uuid_factura!==r.uuid_factura||receipt.num_visible!==r.num_visible||receipt.total!==r.total)))return false;
                if(studentMode&&(!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(r.uuid_payment||'')||
                    !r.student_balance||!['paid','pending'].every(function(k){return typeof r.student_balance[k]==='string'&&/^[0-9]{1,10}\.[0-9]{2}$/.test(r.student_balance[k]);})||
                    Number(r.student_balance.paid)<Number(r.total)||['PROJECTED','PENDING'].indexOf(r.web_projection_status)===-1||
                    (receipt&&(receipt.payment!==r.uuid_payment||(receipt.projection==='PROJECTED'&&r.web_projection_status!=='PROJECTED')))))return false;
                var first=!receipt, projected=studentMode&&r.web_projection_status==='PROJECTED'&&(!receipt||receipt.projection!=='PROJECTED');
                receipt={uuid_factura:r.uuid_factura,num_visible:r.num_visible,total:r.total};
                if(studentMode)Object.assign(receipt,{payment:r.uuid_payment,balance:r.student_balance,projection:r.web_projection_status});
                fixed=true;reviewAgain=false;mailComplete=(mail==='RESERVED'||mail==='NOT_REQUESTED')&&(!studentMode||receipt.projection==='PROJECTED');out.empty();issuedStatus(mailText[mail]);
                if(studentMode&&(first||projected))refreshWalletAfterEffect(view);
                else if(first)view.trigger('wallet:history-refresh');
                recover.text(studentMode?'Recupera la factura i l’actualització WEB':'Recupera el correu de la factura original');
                if(plan&&first){
                    var panel=mountEntityReassignment(view,detail,{plan:plan,invoice:receipt,automatic:issuedNow===true});
                    panel[0].scrollIntoView({block:'start'});
                }
                out.append($('<a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">Consulta les factures de la matrícula</a>').attr('href','/alumnes/factura/#/enrollment/'+encodeURIComponent(id)));return true;
            }
            if(r.status==='REVIEW_REQUIRED'&&!receipt){
                fixed=true;reviewAgain=true;out.empty();
                status.text('El propietari UC086 acredita que no s’ha iniciat l’emissió. Torna a previsualitzar la mateixa referència abans de confirmar.');
                return true;
            }
            if(r.status==='OUTCOME_UNCERTAIN'){
                fixed=true;reviewAgain=false;
                if(receipt){issuedStatus('La reserva del correu no s’ha pogut verificar. Recupera la mateixa referència.');return true;}
                out.empty();status.text('Resultat pendent de verificar. Recupera la mateixa referència; no emetis una segona factura.');return true;
            }
            return false;
        }
        function call(action,data,done,mutate){
            if(!current()||busy||mutationBusy()||mailComplete)return;
            busy=true;if(mutate){fixed=true;reviewAgain=false;}disable();
            (mutate?trackModalMutation(write(action,data)):read(action,data)).done(function(r){
                if(current()&&(!r||r.ok!==true||r.id!==Number(id)||r.request_id!==data.request_id||!done(r))){
                    if(receipt)issuedStatus('Resposta de correu no acreditada. Recupera la mateixa referència.');
                    else status.text('Resposta no acreditada. Recupera la mateixa referència si ja has confirmat l’emissió.');
                }
            }).fail(function(){if(current()){
                if(receipt)issuedStatus('Reserva del correu no comprovada. Recupera la mateixa referència.');
                else status.text(mutate?'Resultat incert. Recupera la mateixa referència.':'No hi ha una obligació USOC apta o les dades fiscals no són vàlides.');
            }})
                .always(function(){busy=false;if(current())disable();});
        }
        box.on('input change','input,select[data-collection-field]',function(){out.empty();status.text('Revisa la factura.');});
        preview.on('click',function(){
            var c=command(true);if(!c)return;out.empty();
            call(prefix+'preview',c,function(r){
                if(result(r))return true;
                if(r.status!=='READY_FOR_REVIEW'||!r.billing||!r.delivery||!/^[a-f0-9]{64}$/.test(r.review_token||'')||
                    typeof r.total!=='string'||!/^[0-9]{1,10}\.[0-9]{2}$/.test(r.total)||Number(r.total)<=0||
                    (expectedTotal!==null&&r.total!==expectedTotal)||(studentMode&&Number(r.total)!==Number(c.collection.amount)))return false;
                if(plan&&(c.request_id!==plan.request_id||entityTransferCents(r.total)!==plan.invoice_cents||
                    String(r.billing.nif).trim().toUpperCase()!==plan.nif)){
                    status.text('La factura no coincideix amb el traspàs confirmat. Revisa l’import i el NIF de l’entitat.');return true;
                }
                status.text((studentMode?'Import de l’ingrés i de la nova factura: ':'Quota pendent de facturar: ')+r.total+' € · '+r.billing.name+' · '+r.billing.nif);
                out.append($('<p class="small"></p>').text([r.billing.address,r.billing.cp,r.billing.city,r.billing.province].join(' · ')));
                if(!r.execution_available){out.append($('<p class="small">Emissió no autoritzada en el mode transitori actual.</p>'));return true;}
                var choices=$('<select class="form-control form-control-sm" aria-label="Destinatari de la factura"><option value="">Selecciona destinatari</option></select>').appendTo(out);
                ['GESTIO','CONTACT'].forEach(function(k){if(r.delivery[k])choices.append($('<option></option>').val(k).text((k==='GESTIO'?'Gestió':'Contacte')+' · '+r.delivery[k].to));});
                out.append($('<button type="button" class="btn btn-primary btn-sm mt-2">Confirma l’emissió fiscal</button>').on('click',function(){
                    var k=choices.val();if(!current()||busy||mutationBusy()||!r.delivery[k]||!window.confirm(plan?'Confirma l’emissió de la factura de '+r.total+' € i continua el traspàs ja autoritzat de '+balanceCurrency(plan.entity_cents)+'?':(studentMode?'Confirma que has verificat l’ingrés bancari real i autoritzes l’emissió de la factura USOC de ':'Confirma l’emissió de la factura USOC de ')+r.total+' €?'))return;
                    expectedTotal=r.total;out.empty();call(prefix+'confirm',Object.assign({},c,{review_token:r.review_token,delivery:{destination:k,fingerprint:r.delivery[k].fingerprint}}),function(reply){return result(reply,true);},true);
                }));return true;
            });
        });
        recover.on('click',function(){var c=command(false);if(c)call(prefix+'recover',c,result,true);});
        return box;
    }

    function mountMultiOriginWallet(view,detail) {
        if(!canEdit||view.attr('data-wallet-kind')==='GIFT_ENTITLEMENT'||!$('meta[name="prisma-wallet-transfer"]').length)return null;
        var id=String(academicEnrollmentId),student=currentDni,version=academicDetailVersion,busy=false;
        var box=$('<section class="v12-money-intake mt-3 v12-specialist-money"></section>').prependTo(detail);
        box.append($('<h3 class="v12-money-heading">Traspàs conjunt des de diverses matrícules</h3>'),
            $('<p class="small"></p>').text('Destí: matrícula '+id+'. Cada origen requereix la seva pròpia titularitat i autorització fiscal.'));
        var rows=$('<div></div>').appendTo(box);
        var ref=$('<input class="form-control form-control-sm" maxlength="36" autocomplete="off" aria-label="Referència de l’autorització conjunta">');
        var add=$('<button type="button" class="btn btn-outline-primary btn-sm">Afegeix origen</button>');
        var draft=$('<button type="button" class="btn btn-outline-primary btn-sm">Prepara la sol·licitud</button>');
        var review=$('<button type="button" class="btn btn-outline-primary btn-sm">Revisa l’autorització</button>');
        var recover=$('<button type="button" class="btn btn-outline-primary btn-sm">Recupera el traspàs original</button>');
        var status=$('<p class="small mt-2" role="status" aria-live="polite"></p>');
        var output=$('<div class="mt-2"></div>');
        var fixed=false,completed=false,correctAmounts=false,projectionPending=false,confirmedAmounts=null,confirmedFiscal=null,confirmedSharedOriginals=null;
        function current(){return academicDetailActive&&version===academicDetailVersion&&String(academicEnrollmentId)===id&&currentDni===student&&box[0].isConnected&&view[0].isConnected;}
        var sumLabel=$('<p role="status" class="small fw-bold"></p>').appendTo(box);
        function originCents(raw){
            var m=/^([0-9]{1,10})(?:[,.]([0-9]{1,2}))?$/.exec(raw.trim());
            return m?Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')):0;
        }
        function updateOrigins(){
            var count=rows.children().length,total=0;
            rows.find('[data-origin-field="amount"]').each(function(){
                var cents=originCents(this.value);
                total=cents>0?total+cents:NaN;
            });
            sumLabel.text(Number.isSafeInteger(total)&&total<=999999999999?'Total introduït: '+balanceCurrency(total):'');
            rows.find('button').prop('disabled',busy||fixed||count<=2);
            add.prop('disabled',busy||fixed||count>=10);
        }
        function row(){
            if(rows.children().length>=10||fixed)return;
            var r=$('<div class="v12-wallet-origin mb-2"></div>').appendTo(rows);
            [['Matrícula origen','id',10],['NIF/NIE origen','dni',32],['Import (€)','amount',13]].forEach(function(f){
                var inp=$('<input type="text" class="form-control form-control-sm" autocomplete="off">').attr({'data-origin-field':f[1],maxlength:f[2]});
                if(f[1]==='amount')inp.attr('inputmode','decimal');
                $('<label class="col mb-0 small"></label>').text(f[0]).append(inp).appendTo(r);
            });
            $('<div class="col-auto align-self-end"></div>').append($('<button type="button" class="btn btn-outline-secondary btn-sm" aria-label="Elimina origen">×</button>').on('click',function(){
                if(!fixed&&rows.children().length>2){r.remove();output.empty();updateOrigins();status.text('Revisa la selecció.');}
            })).appendTo(r);
            updateOrigins();
        }
        row();row();
        box.append(add,$('<label class="d-block mt-2 small">Referència conjunta</label>').append(ref),
            $('<div class="v12-money-choice-grid"></div>').append(draft,review,recover),status,output);
        add.on('click',function(){row();output.empty();status.text('Revisa la selecció.');});
        box.on('input','input',function(){updateOrigins();output.empty();status.text('Revisa la selecció.');});
        var uuid=/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/;
        function command(withAmount){
            var request=ref.val().trim().toLowerCase(),origins=[],seen=new Set([id]),total=0,valid=true;
            if(withAmount&&request===''&&window.crypto&&typeof window.crypto.randomUUID==='function'){request=window.crypto.randomUUID();ref.val(request);}
            if(!uuid.test(request)){status.text('Cal una referència UUID vàlida.');return null;}
            rows.children().each(function(){
                var r=$(this),o=r.find('[data-origin-field="id"]').val().trim(),dni=r.find('[data-origin-field="dni"]').val().trim();
                var a={id:o,dni:dni};
                if(!/^[1-9][0-9]{0,9}$/.test(o)||Number(o)>2147483647||seen.has(o)||!/^[a-z0-9.\/ -]{1,32}$/i.test(dni)){valid=false;return;}
                seen.add(o);
                if(withAmount){
                    var n=originCents(r.find('[data-origin-field="amount"]').val());
                    if(!Number.isSafeInteger(n)||n<=0||n>999999999999-total){valid=false;return;}
                    total+=n;a.amount_cents=n;
                }
                origins.push(a);
            });
            if(!valid||origins.length<2||origins.length>10){status.text('Indica entre 2 i 10 matrícules diferents amb el seu document identificatiu i, per preparar, un import positiu.');return null;}
            // External origins are checked by PAY. Bound only a new draft,
            // never a retry of an already committed or signed operation.
            if(withAmount&&!fixed){
                var body=view.closest('.modal-body');
                var due=walletDestinationDue(id,compatibleOtherWalletSnapshot(id,body),body.data('v12-payment-proof'));
                if(due!==null&&total>due){
                    status.text('El total dels orígens supera el pendent del destí de '+balanceCurrency(due)+'.');
                    return null;
                }
            }
            return {id:id,dni:student,request_id:request,origins:origins};
        }
        function disable(){
            box.find('button,input').prop('disabled',busy);updateOrigins();
            if(projectionPending)review.prop('disabled',true);
            if(completed)review.add(recover).prop('disabled',true);
            if(fixed)rows.find('button,input').add(ref).add(add).add(draft).prop('disabled',true);
            if(fixed&&correctAmounts&&!busy&&!completed)rows.find('[data-origin-field="amount"]').prop('disabled',false);
        }
        function call(action,data,done,mutate){
            if(!current()||busy||completed||mutationBusy())return;
            busy=true;
            if(mutate){correctAmounts=false;fixed=true;output.empty();}
            disable();
            (mutate?trackModalMutation(write(action,data)):read(action,data)).done(function(r){
                if(!current())return;
                if(!r||r.ok!==true||r.id!==Number(id)||r.request_id!==data.request_id||!done(r))
                    status.text('Resposta no acreditada. Revisa la mateixa referència.');
            }).fail(function(){
                if(current())status.text(mutate?'Resultat incert. Recupera la mateixa referència; no iniciïs cap altre traspàs.':'No hi ha una proposta conjunta acreditada disponible.');
            }).always(function(){busy=false;if(current())disable();});
        }
        function result(r){
            if(r.status==='FISCAL_READY'||r.status==='FISCAL_PENDING'){
                fixed=true;output.empty();
                status.text(r.status==='FISCAL_READY'?'Documents acreditats. Revisa la mateixa referència per confirmar el traspàs conjunt.':'Emissió pendent. Revisa la mateixa referència per reprendre-la. Encara no s’han mogut diners.');
                return true;
            }
            if(r.status==='PROJECTION_PENDING'){
                fixed=true;projectionPending=true;output.empty();status.text('Tots els moviments registrats al SIF. Recupera la projecció WEB conjunta.');refreshWalletAfterEffect(view);return true;
            }
            if(r.status==='ACKNOWLEDGED'){
                fixed=true;completed=true;output.empty();
                status.addClass('text-break').text('Traspàs conjunt conciliat. Referència · '+r.request_id);
                $('<button type="button" class="btn btn-outline-primary btn-sm">Nou traspàs conjunt</button>').appendTo(output).on('click',function(){
                    if(!current()||busy||mutationBusy()||!completed)return;
                    completed=false;fixed=false;projectionPending=false;confirmedAmounts=null;confirmedFiscal=null;confirmedSharedOriginals=null;rows.empty();ref.val('');output.empty();status.empty();
                    row();row();disable();rows.find('input').first().trigger('focus');
                });
                refreshWalletAfterEffect(view);return true;
            }
            return false;
        }
        draft.on('click',function(){
            var c=command(true);if(!c)return;
            output.empty();
            call('wallet_multi_origin_draft',c,function(r){
                if(result(r))return true;
                var d=r.draft;
                if(r.status!=='UNSIGNED_REQUEST'||!d||d.schema!=='FAC044_MULTI_ORIGIN_REQUEST_V1'||d.executable!==false||d.request_id!==c.request_id)return false;
                if(Object.prototype.hasOwnProperty.call(d,'first_usoc_student')){
                    var message=firstUsocTransferMessage(d,d.amount_cents);
                    if(!message)return false;
                    output.append($('<p class="small mb-2"></p>').text(message));
                }
                status.text('Sol·licitud preparada. Cal l’autorització conjunta del propietari fiscal; no s’han mogut diners.');
                output.append($('<textarea class="form-control form-control-sm" readonly rows="8" aria-label="Sol·licitud conjunta"></textarea>').val(JSON.stringify(d,null,2)));return true;
            });
        });
        review.on('click',function(){
            var c=command(false);if(!c)return;
            output.empty();
            call('wallet_multi_origin_preview',c,function(r){
                if(result(r))return true;
                var p=r.preview,fiscal=r.status==='FISCAL_REVIEW';
                if((!fiscal&&r.status!=='READY_FOR_REVIEW')||!p||!/^[a-f0-9]{64}$/.test(r.review_token||'')||p.origin_count!==c.origins.length)return false;
                var euro=new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'});
                var sharedOriginals=0,jointOriginals=0;
                if(Object.prototype.hasOwnProperty.call(p,'shared_fiscal_original_count')){
                    sharedOriginals=p.shared_fiscal_original_count;
                    if(fiscal||!Number.isSafeInteger(sharedOriginals)||sharedOriginals<1||
                        !Number.isSafeInteger(p.lot_count)||sharedOriginals>Math.floor(p.lot_count/2)||
                        !Number.isSafeInteger(p.invoice_count)||p.invoice_count<c.origins.length)return false;
                }
                if(Object.prototype.hasOwnProperty.call(p,'joint_fiscal_original_count')){
                    jointOriginals=p.joint_fiscal_original_count;
                    if(!Number.isSafeInteger(jointOriginals)||jointOriginals<1||jointOriginals>sharedOriginals)return false;
                }
                if(!fiscal&&confirmedSharedOriginals!==null&&
                    (sharedOriginals!==confirmedSharedOriginals.shared||jointOriginals!==confirmedSharedOriginals.joint)){
                    status.text('La cobertura fiscal de la referència original ha canviat. Recupera el traspàs original.');return true;
                }
                status.text((fiscal?'Revisió fiscal · Sense moviment de diners · ':'')+p.origin_count+' orígens · '+p.lot_count+' lots · '+p.invoice_count+' factures de destí');
                output.append($('<p></p>').text('Import conjunt: '+euro.format(p.cents/100)+' · Destí: '+euro.format(p.target_after_cents/100)));
                var matches=true,approvedAmounts={},sum=0,fiscalAmounts=null,fiscalTotal=0,fiscalJoint=0;
                if(Object.prototype.hasOwnProperty.call(p,'fiscal_joint_original_count')){
                    if(!fiscal||p.fiscal_joint_original_count!==1){output.empty();return false;}
                    fiscalJoint=1;
                }
                // Older PAY versions do not give a split. Keep the fiscal
                // confirmation generic rather than mislabeling the total.
                var hasFiscalSplit=fiscal&&(Object.prototype.hasOwnProperty.call(p,'fiscal_by_origin')||
                    Object.prototype.hasOwnProperty.call(p,'fiscal_invoice_count')||fiscalJoint===1);
                if(hasFiscalSplit){
                    if(!p.fiscal_by_origin||Object.keys(p.fiscal_by_origin).length!==c.origins.length||
                        !Number.isSafeInteger(p.fiscal_invoice_count)||p.fiscal_invoice_count<1||
                        !Number.isSafeInteger(p.invoice_count)||p.fiscal_invoice_count>p.invoice_count){output.empty();return false;}
                    fiscalAmounts={};
                }
                c.origins.forEach(function(o,i){
                    var entered=rows.children().eq(i).find('[data-origin-field="amount"]').val().trim();
                    var approved=p.amount_by_origin && p.amount_by_origin[o.id];
                    var retained=p.retained_by_origin && p.retained_by_origin[o.id];
                    if(!Number.isSafeInteger(approved)||approved<=0||approved>999999999999-sum||!Number.isSafeInteger(retained)||retained<0||retained>999999999999){
                        matches=false;return;
                    }
                    approvedAmounts[o.id]=approved;sum+=approved;
                    if(fiscalAmounts!==null){
                        var fiscalCents=p.fiscal_by_origin[o.id];
                        if(fiscalCents!==0&&fiscalCents!==approved){delete approvedAmounts[o.id];return;}
                        fiscalAmounts[o.id]=fiscalCents;fiscalTotal+=fiscalCents;
                    }
                    var different=(entered!=='' && originCents(entered)!==approved)||
                        (confirmedAmounts!==null&&confirmedAmounts[o.id]!==approved);
                    if(different)matches=false;
                    $('<p class="small mb-1"></p>').toggleClass('text-danger',different)
                        .text('Matrícula '+o.id+' · Import autoritzat '+balanceCurrency(approved)+' · Romanent '+balanceCurrency(retained)+
                            (fiscalAmounts===null?'':fiscalAmounts[o.id]>0?' · Preparació fiscal':' · Cobertura fiscal existent'))
                        .appendTo(output);
                });
                var exact=p.amount_by_origin&&p.retained_by_origin&&
                    Object.keys(p.amount_by_origin).length===c.origins.length&&Object.keys(p.retained_by_origin).length===c.origins.length&&
                    Object.keys(approvedAmounts).length===c.origins.length&&Number.isSafeInteger(p.cents)&&p.cents>0&&sum===p.cents&&
                    Number.isSafeInteger(p.target_after_cents)&&p.target_after_cents>=sum&&p.target_after_cents<=999999999999;
                if(fiscalAmounts!==null){
                    var fiscalOrigins=Object.values(fiscalAmounts).filter(function(n){return n>0;}).length;
                    exact=exact&&fiscalTotal>0&&fiscalTotal<=sum&&fiscalOrigins>0&&p.fiscal_invoice_count>=fiscalOrigins&&
                        p.invoice_count-p.fiscal_invoice_count>=c.origins.length-fiscalOrigins&&
                        (fiscalOrigins<c.origins.length||p.invoice_count===p.fiscal_invoice_count)&&
                        (!fiscalJoint||(fiscalOrigins>=2&&fiscalOrigins===c.origins.length));
                }
                if(!exact){output.empty();correctAmounts=false;return false;}
                if(fiscal&&confirmedFiscal!==null&&(fiscalAmounts===null||
                    c.origins.some(function(o){return confirmedFiscal.amounts[o.id]!==fiscalAmounts[o.id];})||
                    confirmedFiscal.count!==p.fiscal_invoice_count||confirmedFiscal.joint!==fiscalJoint)){
                    output.empty();correctAmounts=false;
                    status.text('L’abast fiscal de la referència original ha canviat. Recupera el traspàs original; no confirmis una nova emissió.');
                    return true;
                }
                if(fiscalAmounts!==null){
                    output.append($('<p class="small mb-1"></p>').text('Preparació fiscal: '+balanceCurrency(fiscalTotal)+' · '+p.fiscal_invoice_count+
                        ' factures del pla · Cobertura fiscal existent: '+balanceCurrency(sum-fiscalTotal)));
                }
                if(fiscalJoint===1)output.append($('<p class="small mb-1"></p>').text(
                    'Una rectificativa conjunta per a la factura d’origen compartida i '+p.fiscal_invoice_count+' factures de destí. Sense moviment de diners.'));
                if(!fiscal&&confirmedFiscal!==null&&confirmedFiscal.joint===1&&jointOriginals!==1){
                    output.empty();correctAmounts=false;
                    status.text('La cobertura fiscal de la referència original ha canviat. Recupera el traspàs original.');return true;
                }
                if(sharedOriginals>0)output.append($('<p class="small mb-1"></p>').text(
                    'Cobertura acreditada: '+sharedOriginals+(sharedOriginals===1?' factura d’origen compartida':' factures d’origen compartides')+
                    (jointOriginals===0?' amb rectificatives diferenciades ja emeses.':
                        ' · '+jointOriginals+' amb una rectificativa conjunta ja emesa per factura.')+
                    ' Aquesta confirmació només traspassa diners.'));
                correctAmounts=fixed&&!confirmedAmounts&&!matches;
                if(!matches){
                    if(confirmedAmounts!==null){
                        status.text('El repartiment de la referència original ha canviat. Recupera el traspàs original; no confirmis imports diferents.');
                        return true;
                    }
                    status.text('El repartiment no coincideix amb els imports autoritzats. Revisa cada origen abans de continuar.');
                    return true;
                }
                output.append($('<button type="button" class="btn btn-primary btn-sm"></button>').text(fiscal?'Confirma la preparació fiscal':'Confirma el traspàs conjunt').on('click',function(){
                    var prompt=fiscal?(fiscalAmounts===null?'Confirma la preparació fiscal dels orígens autoritzats, sense moure diners?':
                        'Confirma la preparació fiscal de '+euro.format(fiscalTotal/100)+' del lot conjunt, sense moure diners?'):
                        'Confirma el traspàs conjunt de '+euro.format(p.cents/100)+'?';
                    if(!current()||busy||mutationBusy()||!window.confirm(prompt))return;
                    if(fiscalAmounts!==null&&confirmedFiscal===null)confirmedFiscal={amounts:Object.assign({},fiscalAmounts),count:p.fiscal_invoice_count,joint:fiscalJoint};
                    if(!fiscal&&confirmedSharedOriginals===null)confirmedSharedOriginals={shared:sharedOriginals,joint:jointOriginals};
                    // Pin the exact signed allocation, including when the
                    // operator opened a previously signed request with blank
                    // amount fields. A lost response must not change it.
                    if(!confirmedAmounts){
                        confirmedAmounts=Object.assign({},approvedAmounts);
                        c.origins.forEach(function(o,i){
                            rows.children().eq(i).find('[data-origin-field="amount"]').val((approvedAmounts[o.id]/100).toFixed(2));
                        });
                        updateOrigins();
                    }
                    output.empty();call('wallet_multi_origin_confirm',Object.assign({},c,{review_token:r.review_token}),result,true);
                }));return true;
            });
        });
        recover.on('click',function(){var c=command(false);if(c)call('wallet_multi_origin_recover',c,result,true);});
        return box;
    }

    // Incorporate ONLY an independently accredited, currently authorized
    // request for this particular enrollment. No typed amount or bank action.
    function mountWalletRetention(view,detail) {
        var id=academicEnrollmentId, student=currentDni, version=academicDetailVersion;
        var items=refundSummary && Array.isArray(refundSummary.items) ? refundSummary.items.filter(function(item){
            return item && item.open===true && String(item.id)===String(id) && item.case_id &&
                item.pending_decision>0 && item.reserved===item.pending_decision;
        }):[];
        if(!items.length)return;
        var box=$('<section class="v12-money-intake v12-wallet-retention mt-3"><h3>Conservar els diners</h3></section>').prependTo(detail);
        var picker=$('<label>Expedient<select class="form-control"></select></label>').appendTo(box).find('select');
        items.forEach(function(item,i){
            $('<option>').val(i).text(item.reference+' · '+balanceCurrency(item.reserved)).appendTo(picker);
        });
        var status=$('<p role="status"></p>').appendTo(box);
        var fields=$('<div>').appendTo(box), serial=0;
        $('<button type="button" class="btn btn-outline-primary">Cancel·la</button>').appendTo(box).on('click',function(){
            if(!mutationBusy())box.remove();
        });
        function current(){
            return academicDetailActive && version===academicDetailVersion && id===academicEnrollmentId &&
                student===currentDni && view[0].isConnected && box[0].isConnected;
        }
        picker.on('change',function(){
            var item=items[picker.val()], request=++serial;
            var data={id:String(id),dni:student,case_id:item.case_id};
            fields.off('.retention').empty();status.text('Comprovant la reserva…');
            function unavailable(){
                if(current() && request===serial)status.text('No es pot confirmar la conservació. Revisa l’expedient a Gestió de devolucions.');
            }
            read('wallet_retention_preview',data).fail(unavailable).done(function(r){
                if(!current() || request!==serial)return;
                if(!r || r.ok!==true || String(r.id)!==String(id) || r.case_id!==item.case_id ||
                    r.reserved_cents!==item.reserved || !Number.isSafeInteger(r.version) || !Array.isArray(r.lots) || !r.review_token)return unavailable();
                status.text('L’import conservat quedarà protegit a l’expedient. No es farà cap moviment bancari.');
                var agreement=$('<label>Acord acreditat<input class="form-control" maxlength="160" required></label>').appendTo(fields).find('input');
                var reason=$('<label>Justificació<input class="form-control" maxlength="600" required></label>').appendTo(fields).find('input');
                var partial=$('<label><input type="checkbox"> Autoritzar un retorn parcial i conservar la resta</label>');
                if(r.lots.length)partial.appendTo(fields);
                var amounts=$('<div>').appendTo(fields);
                var inputs=r.lots.map(function(lot){
                    var label=$('<label>').text('Retorn en euros · lot '+lot.short+' · màxim '+balanceCurrency(lot.cents)).appendTo(amounts);
                    return $('<input class="form-control" inputmode="decimal" value="0" maxlength="13">').appendTo(label);
                });
                var totals=$('<p role="status">').appendTo(fields);
                var save=$('<button type="button" class="btn btn-primary mb-2">').appendTo(fields);
                function calculate(){
                    var split=partial.find('input').prop('checked');
                    amounts.toggle(split);
                    var selected=split?inputs.map(function(input,i){
                        var m=/^([0-9]{1,10})(?:[,.]([0-9]{1,2}))?$/.exec(input.val().trim());
                        var n=m?Number(m[1])*100+Number(((m[2]||'')+'00').slice(0,2)):NaN;
                        return n<=r.lots[i].cents?n:NaN;
                    }):[];
                    var sum=selected.reduce(function(a,b){return a+b;},0);
                    var valid=!split || (sum>0 && sum<item.reserved);
                    totals.text(valid?'Conservar '+balanceCurrency(item.reserved-sum)+(split?' · Autoritzar el retorn de '+balanceCurrency(sum):''):
                        'Revisa els imports de cada lot. Cal conservar una part de la reserva.');
                    save.text(split?'Autoritza el retorn parcial i conserva la resta':'Confirma la conservació')
                        .prop('disabled',!valid || !agreement.val().trim() || !reason.val().trim());
                    return selected;
                }
                fields.on('input.retention change.retention',calculate);calculate();
                save.on('click',function(){
                    if(!current() || request!==serial || mutationBusy())return;
                    var selected=calculate();
                    if(save.prop('disabled') || !window.confirm(item.reference+' · '+totals.text()+'? No es farà cap moviment bancari.'))return;
                    box.find(':input').prop('disabled',true);
                    status.text('Registrant la decisió…');
                    function finish(ok){
                        if(!current())return;
                        box.empty().append(status.text(ok?'Decisió registrada. '+totals.text():
                            'No s’ha pogut verificar el resultat. Consulta l’expedient abans de repetir l’operació.'));
                        refreshWalletAfterEffect(view);
                    }
                    trackModalMutation(write('wallet_retention_confirm',Object.assign({},data,{version:r.version,
                        review_token:r.review_token,agreement:agreement.val().trim(),reason:reason.val().trim(),selected:selected})))
                        .done(function(result){finish(result && result.ok===true && result.case_id===item.case_id &&
                            String(result.id)===String(id) && [selected.length?'SPLIT':'RETAINED','REUSED'].includes(result.status));})
                        .fail(function(){finish(false);});
                });
            });
        }).trigger('change');
        return box;
    }

    function mountWalletDecision(view,detail,action) {
        var id=String(academicEnrollmentId),student=currentDni,version=academicDetailVersion;
        var box=$('<section class="v12-money-intake v12-wallet-decision mt-3"></section>').prependTo(detail);
        var refund=action==='REFUND';
        $('<h3 class="v12-money-heading"></h3>').text(refund?'Sol·licitar una devolució':'Decidir-ho més endavant').appendTo(box);
        $('<p class="small"></p>').text(refund?'Gestió revisarà la sol·licitud. Obrir l’expedient reserva l’import sense executar cap retorn.':
            'L’import quedarà reservat fins que Gestió resolgui l’expedient.').appendTo(box);
        function field(title,node){
            $('<label class="d-block mb-2 small"></label>').text(title).append(node).appendTo(box);
            return node;
        }
        var kind=field('Motiu',$('<select class="form-control"><option value="EXCESS">Excés de cobrament</option><option value="DUPLICATE">Cobrament duplicat</option><option value="PRICE_REDUCTION">Reducció de preu registrada</option></select>'));
        var payment=field('Referència del cobrament',$('<input class="form-control" autocomplete="off" maxlength="128">'));
        payment.after('<small>Comanda TPV, UUID o referència bancària</small>');
        var other=field('Referència del cobrament original',$('<input class="form-control" autocomplete="off" maxlength="128">'));
        var amount=field('Import total o parcial (€)',$('<input class="form-control" inputmode="decimal" maxlength="11">'));
        var reason=field('Motiu o acord',$('<textarea class="form-control" rows="2" maxlength="450"></textarea>'));
        var status=$('<p role="status" class="small"></p>').appendTo(box);
        var review=$('<button type="button" class="btn btn-outline-primary">Comprova el cobrament</button>').appendTo(box);
        var confirm=$('<button type="button" class="btn btn-primary">Confirma la reserva</button>').appendTo(box);
        var busy=false,approved=null;
        function current(){return academicDetailActive&&version===academicDetailVersion&&String(academicEnrollmentId)===id&&currentDni===student&&box[0].isConnected;}
        function reset(){
            approved=null;confirm.hide();status.empty();
            other.closest('label').toggleClass('d-none',kind.val()!=='DUPLICATE').toggleClass('d-block',kind.val()==='DUPLICATE');
        }
        box.on('input change','input,select,textarea',reset);reset();
        function send(create){
            if(!current()||busy||mutationBusy())return;
            var m=/^([0-9]{1,8})(?:[,.]([0-9]{1,2}))?$/.exec(amount.val().trim());
            var cents=m?Number(m[1])*100+Number((m[2]||'').padEnd(2,'0')):0;
            var data={id:id,dni:student,intent:action,kind:kind.val(),payment:payment.val().trim(),reason:reason.val().trim(),cents:cents,
                duplicate_of:kind.val()==='DUPLICATE'?other.val().trim():null};
            if(!data.payment||!data.reason||!cents||cents>2147483647||data.duplicate_of===''||data.duplicate_of===data.payment){
                reset();status.text('Revisa les referències, l’import i el motiu.');return;
            }
            if(create){
                if(!approved||approved.fields!==JSON.stringify(data)){reset();return;}
                if(!window.confirm('Reserva '+balanceCurrency(cents)+' a la matrícula '+id+' sense executar cap retorn?'))return;
                data.review_token=approved.token;
            }
            reset();busy=true;box.find(':input').prop('disabled',true);
            status.text(create?'Obrint l’expedient…':'Comprovant el cobrament i les reserves…');
            function failed(xhr){
                if(!current())return;
                var code=xhr&&xhr.status===409&&xhr.responseJSON&&xhr.responseJSON.error_code;
                var messages={
                    FAC044_OPERATOR_RECEIPT_NOT_FOUND:'No s’ha identificat un únic cobrament confirmat amb aquesta referència.',
                    FAC044_OPERATOR_RECEIPT_SCOPE:'No s’ha pogut vincular el cobrament a aquesta matrícula i factura.',
                    FAC044_OPERATOR_BALANCE_REVIEW:'Cal conciliar el pagament i les reserves abans de continuar.',
                    FAC044_OPERATOR_AMOUNT_UNAVAILABLE:'L’import supera el que es pot reservar. Si correspon al preu ordinari del curs, tramita la baixa.',
                    FAC044_OPERATOR_PREVIEW_CHANGED:'El cobrament ha canviat. Torna a comprovar-lo.',
                    FAC044_OPERATOR_FENCE_UNAVAILABLE:'La protecció del pagament no està disponible. Torna a comprovar el cobrament.'
                };
                if(Object.prototype.hasOwnProperty.call(messages,code)){status.text(messages[code]);return;}
                status.text(create?'Resultat incert. Torna a comprovar el mateix cobrament abans de repetir.':
                    'No s’ha pogut acreditar l’import. Revisa la referència, el motiu i les reserves a Gestió de devolucions.');
            }
            (create?trackModalMutation(write('wallet_case_confirm',data)):read('wallet_case_preview',data)).done(function(r){
                if(!current())return;
                if(!r||r.ok!==true||r.id!==Number(id))return failed();
                if(!create&&r.status==='READY_FOR_REVIEW'&&r.cents===cents&&/^[a-f0-9]{64}$/.test(r.review_token||'')){
                    approved={fields:JSON.stringify(data),token:r.review_token};
                    status.text('Import verificat per reservar · '+balanceCurrency(cents));confirm.show();return;
                }
                if((r.status==='REVIEW_EXISTING'||(create&&r.status==='INCORPORATED'))&&/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(r.case_id||'')){
                    box.empty().append(status.text(r.status==='REVIEW_EXISTING'?'Aquest cobrament ja té expedient.':'Import reservat. Pendent de decisió.'),
                        $('<a class="btn btn-outline-primary" target="_blank" rel="noopener noreferrer">Obre l’expedient</a>').attr('href','/gestio/devolucions/#cas/'+r.case_id));
                    refreshWalletAfterEffect(view);return;
                }
                failed();
            }).fail(failed).always(function(){busy=false;if(current())box.find(':input').prop('disabled',false);});
        }
        review.on('click',function(){send(false);});confirm.on('click',function(){send(true);});
        return box;
    }

    function mountWalletIntake(view, detail) {
        if (!canEdit || !$('meta[name="prisma-wallet-intake"]').length) return;
        var id=academicEnrollmentId, student=currentDni, version=academicDetailVersion;
        var box=$('<section class="v12-money-intake mt-3"></section>').prependTo(detail);
        var status=$('<p class="small" role="status"></p>').appendTo(box);
        var list=$('<div class="v12-money-choice-grid"></div>').appendTo(box);
        var preview=$('<div class="mt-2"></div>').appendTo(box);
        var next='', busy=false;
        var uuid=/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/;
        function current(){return academicDetailActive&&version===academicDetailVersion&&academicEnrollmentId===id&&currentDni===student&&view[0].isConnected;}
        function call(action,data,done,confirm){
            if(!current()||busy||mutationBusy())return;
            busy=true;box.find('button').prop('disabled',true);
            var req=confirm?trackModalMutation(write(action,Object.assign({id:id,dni:student},data))):
                read(action,Object.assign({id:id,dni:student},data));
            req.done(function(r){
                if(!current())return;
                if(!r||r.ok!==true||r.id!==Number(id)||!done(r))
                    status.text('Resposta no acreditada. Torna a consultar la mateixa petició.');
            }).fail(function(){
                if(current())status.text(confirm?'Incorporació sense confirmar. Torna a revisar la mateixa petició abans de repetir.':'No s’han pogut consultar les peticions acreditades amb els permisos actuals.');
            }).always(function(){busy=false;if(current())box.find('button').prop('disabled',false);});
        }
        function caseLink(caseId){
            if(!uuid.test(caseId||''))return false;
            preview.empty().append($('<a target="_blank" rel="noopener noreferrer"></a>').attr('href','/gestio/devolucions/#cas/'+caseId).text('Obre l’expedient original'));
            return true;
        }
        function review(requestId){
            preview.empty();status.text('Revisant la petició acreditada…');
            call('wallet_intake_preview',{request_id:requestId},function(r){
                if(r.status==='REVIEW_EXISTING'){
                    status.text('Aquesta petició ja té un expedient.');return caseLink(r.case_id);
                }
                var p=r.preview;
                if(r.status!=='READY_FOR_REVIEW'||!p||!['EXCESS','DUPLICATE','PRICE_REDUCTION'].includes(p.kind)||
                    !Number.isSafeInteger(p.cents)||p.cents<=0||p.cents>999999999999||
                    !/^[a-f0-9]{64}$/.test(r.review_token||'')) return false;
                var kind={EXCESS:'Excés',DUPLICATE:'Pagament duplicat',PRICE_REDUCTION:'Reducció de preu'}[p.kind];
                var amount=new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'}).format(p.cents/100);
                status.text('Petició acreditada · '+kind+' · '+amount);
                preview.append($('<p class="small"></p>').text('Incorporar crea una reserva pendent de decidir, no registra cap devolució ni emet cap factura.'));
                preview.append($('<button type="button" class="btn btn-primary btn-sm">Incorpora la petició acreditada</button>').on('click',function(){
                    if(!current()||busy||mutationBusy()||!window.confirm('Incorporar aquesta petició acreditada a Gestió de devolucions?'))return;
                    // A retry requires a fresh preview even after an uncertain response.
                    preview.empty();
                    call('wallet_intake_confirm',{request_id:requestId,review_token:r.review_token},function(result){
                        if(!['INCORPORATED','REVIEW_EXISTING'].includes(result.status)||!caseLink(result.case_id))return false;
                        status.text('Expedient disponible. No s’ha registrat cap retorn.');
                        refreshWalletAfterEffect(view);
                        return true;
                    },true);
                }));
                return true;
            });
        }
        function load(reset){
            if(busy||mutationBusy())return;
            if(reset){next='';list.empty();preview.empty();}
            status.text('Consultant les peticions vigents d’aquesta matrícula…');
            call('wallet_intake_list',{after:next},function(r){
                if(!Array.isArray(r.requests)||r.requests.length>20)return false;
                var cursor=next, rows=[];
                for(var i=0;i<r.requests.length;i++){
                    var row=r.requests[i];
                    if(!row||!uuid.test(row.request_id||'')||row.request_id<=cursor||
                        !['READY_FOR_REVIEW','REVIEW_EXISTING'].includes(row.status))return false;
                    cursor=row.request_id;
                    rows.push(row);
                }
                if(r.next_cursor!==undefined&&(!uuid.test(r.next_cursor)||r.next_cursor!==cursor||rows.length!==20))return false;
                rows.forEach(function(row){
                    var label=row.status==='REVIEW_EXISTING'?'Revisa expedient existent':
                        ({EXCESS:'Excés',DUPLICATE:'Pagament duplicat',PRICE_REDUCTION:'Reducció de preu'}[(row.preview||{}).kind]||'Petició acreditada');
                    if(row.preview && Number.isSafeInteger(row.preview.cents))label+=' · '+balanceCurrency(row.preview.cents);
                    label+=' · '+row.request_id.slice(-8);
                    list.append($('<button type="button" class="btn btn-outline-primary btn-sm"></button>').text(label).on('click',function(){review(row.request_id);}));
                });
                next=r.next_cursor||'';more.toggle(!!next);
                status.text(list.children().length?'Selecciona la petició acreditada.':'No hi ha peticions acreditades vigents per a aquesta matrícula amb els teus permisos.');
                return true;
            });
        }
        box.prepend($('<h3 class="v12-money-heading"></h3>').text('Peticions acreditades'),
            $('<button type="button" class="btn btn-outline-primary btn-sm">Consulta les peticions de la matrícula</button>').on('click',function(){load(true);}));
        var more=$('<button type="button" class="btn btn-outline-primary btn-sm">Més peticions</button>').hide().appendTo(box).on('click',function(){load(false);});
        return box;
    }

    // One Bootstrap shell, two views. Independent scoped SIF/FAC044 readers
    // remain usable even when the WEB payment projection is unavailable.
    function payerWithdrawalActive(payment) {
        var guard = payment.find('.payer-v2-withdrawal .payer-v2');
        if (!guard.length) return false;
        var box = guard.closest('.payer-v2-withdrawal');
        var message = box.find('.info-withdrawal-notice');
        if (!message.length) message = $('<p class="info-withdrawal-notice small text-danger" role="alert" tabindex="-1"></p>').prependTo(box);
        message.text('Acaba la revisió de la retirada de l’accés OTP abans de continuar.').trigger('focus');
        return true;
    }
    function moneyView(body, nav, payment, direct) {
        var paymentAvailable = payment.find('#prisma-payment-field-pagament').length === 1;
        var id = academicEnrollmentId;
        var history = economicHistoryPanel(payment);
        var opener = $('<button type="button" class="btn btn-outline-success v3-wallet">Gestió de diners</button>');
        payment.children('.titol-apartat').after(opener);
        var refundPanel=$('<div class="v3-refund-panel info-payment-refund w-100 text-start small" role="status"></div>');
        var summaryAnchor=payment.children('.info-payment-pills');
        if (summaryAnchor.length) refundPanel.insertAfter(summaryAnchor); else refundPanel.appendTo(payment);
        renderRefunds();
        opener.on('click', function () {
            if (payerWithdrawalActive(payment)) return;
            var editing = personalEditor && personalEditor.scope === 'payment' && !personalEditor.reminderOnly && !personalEditor.termsUncertain && !personalEditor.saveNeedsReview && personalContextCurrent(personalEditor);
            if (mutationBusy() || (personalEditor && !editing) || personalSaveInFlight || body.find('.v3-money').length) {
                personalStatus(personalEditor && personalEditor.saveNeedsReview ? personalEditor.saveNeedsReview : 'Desa o cancel·la l’edició abans de continuar.', true);
                return;
            }
            payment.trigger('info:leave-payment');
            var top = body.scrollTop();
            var focus = payment.find(':focus').first();
            var view = $('<section class="v3-money"></section>');
            var overview=payment.children('.v3-summary').clone().addClass('v12-wallet-overview');
            if(!overview.length)overview=$('<div class="v12-wallet-overview"></div>');
            overview.append('<div>Rebut per traspàs<strong class="v12-transfer-amount v12-transfer-in">—</strong></div>',
                '<div>Traspassat<strong class="v12-transfer-amount v12-transfer-out">—</strong></div>');
            view.on('wallet:history-refresh',function(){history.refresh();});
            var back = $('<button type="button" class="btn btn-outline-primary"></button>')
                .text(direct ? 'Tornar a Consulta alumne' : 'Tornar a Pagament');
            nav.add(payment).addClass('v3-off');
            $('#prisma-academic-title').text('Gestió de diners');
            var coursePanel=body.find('#prisma-academic-course');
            var courseName=coursePanel.find('.titol-apartat').first().text().trim().replace(/^Dades del curs «(.+)»$/,'$1');
            var dates=coursePanel.find('.v12-field-label').filter(function(){return $(this).text().trim()==='DATES';})
                .first().next('.v12-field-value').text().trim();
            var heading=$('<h3></h3>').text(courseName||'Matrícula '+id);
            if(dates&&dates!=='-')heading.append($('<small class="v12-wallet-dates"></small>').text(dates));
            view.append($('<div class="v12-money-top"></div>').append(heading,back),
                $('<div class="v12-wallet-metrics" aria-label="Situació dels fons"></div>').append(
                    [['Cobrat original','original'],['Retornat efectiu','returned'],[body.find('#prisma-academic-field-inscrit').text().trim()==='Baixa [X]' ||
                        body.find('.info-enrollment-state').text().trim()==='Baixa'?'Conservat sense reserves':'Excés lliure','retained'],
                     ['Disponible per traspassar','available'],['Compromès en devolucions','committed'],['Pendent de decidir','undecided']].map(function(spec){
                        return $('<div></div>').attr('data-wallet-card',spec[1]).append($('<small></small>').text(spec[0]),$('<strong></strong>').attr('data-wallet-metric',spec[1]).text('—'));
                     })),
                overview,
                $('<p class="v12-wallet-source small" role="status"></p>'),
                $('<aside class="v12-reservation-note" role="status"></aside>'),
                paymentAvailable ? '' : $('<p class="alert alert-warning">La situació WEB de pagament no està disponible. Les consultes SIF i dels expedients són independents.</p>'),
                $('<details class="v12-wallet-proof"><summary>Origen dels imports</summary></details>').append(
                    $('<p class="small"></p>').text('El pagament WEB no acredita disponibilitat per traspassar. Els fons disponibles requereixen la lectura acreditada del SIF.')),
                editing ? $('<p class="small">Edició pendent a Pagament. Els imports mostrats són els desats.</p>') : '',
                payment.find('.alert-warning, a[href^="/alumnes/factura/"]').not('.v3-proposal *, .v12-payment-invoice-entry *').clone(),
                payment.find('.v12-payment-invoice-entry').filter(function(){return $(this).text().trim()||$(this).find('button,a').length;}).clone(true),
                history.panel);
            // V12 action cards are navigation to real scoped panels, not new operations.
            var layout=$('<div class="v12-wallet-layout"></div>').insertBefore(history.panel);
            var choices=$('<section class="v12-money-choices"></section>').appendTo(layout);
            var detail=$('<section class="v12-wallet-detail"></section>').appendTo(layout);
            var intake=null, freeTransfer=null, giftTransfer=null, multiOrigin=null, usocInvoice=null;
            detail.append($('<h3 class="v12-money-heading"></h3>').text('Devolucions i expedients'),
                $('<div class="v3-refund-panel text-start small" role="status"></div>'));
            var linksToPanels=$('<div class="v12-money-choice-grid"></div>').appendTo(choices);
            choices.prepend($('<h3 class="v12-money-heading"></h3>').text('Què vols fer?'));
            var choiceStatus=$('<p class="small mb-1" role="status" aria-live="polite"></p>').appendTo(choices);
            function showWalletForm(form){
                if(!form)return;
                form[0].scrollIntoView({block:'start'});
                var control=form.find('input:enabled,select:enabled,button:enabled').first();
                if(control.length)control[0].focus({preventScroll:true});
            }
            if(canEdit&&$('meta[name="prisma-wallet-transfer"]').length){
                $('<button type="button" class="btn btn-outline-primary">Utilitza diners de diverses inscripcions</button>')
                    .attr('data-wallet-action','MULTI').appendTo(linksToPanels).on('click',function(){
                        if(mutationBusy()||!view[0].isConnected)return;
                        if(!multiOrigin||!multiOrigin[0].isConnected)multiOrigin=mountMultiOriginWallet(view,detail);
                        showWalletForm(multiOrigin);
                    });
                var usocCandidate=body.find('[data-wallet-usoc="1"]').length>0;
                $('<button type="button" class="btn btn-outline-primary">Factures USOC</button>').prop('hidden',!usocCandidate)
                    .attr('data-wallet-action','USOC').appendTo(linksToPanels).on('click',function(){
                        if(mutationBusy()||!view[0].isConnected)return;
                        if(!usocInvoice||!usocInvoice[0].isConnected)usocInvoice=mountUsocEntityInvoice(view,detail);
                        showWalletForm(usocInvoice);
                    });
                var entityTransfer=null;
                $('<button type="button" class="btn btn-outline-primary">Traspassa la part pagada per USOC</button>')
                    .prop('hidden',!usocCandidate).attr('data-wallet-action','USOC_TRANSFER').appendTo(linksToPanels).on('click',function(){
                        if(mutationBusy()||!view[0].isConnected||view.attr('data-wallet-kind')==='GIFT_ENTITLEMENT')return;
                        if(!entityTransfer||!entityTransfer[0].isConnected)entityTransfer=mountEntityReassignment(view,detail);
                        showWalletForm(entityTransfer);
                    });
                var giftButton=$('<button type="button" class="btn btn-outline-primary v12-gift-right-choice">Traspassa el dret de REGAL</button>')
                    .prop('hidden',!body.find('[data-gift-right-candidate="1"]').length)
                    .appendTo(linksToPanels).on('click',function(){
                        if(mutationBusy()||!view[0].isConnected)return;
                        if(!giftTransfer||!giftTransfer[0].isConnected)giftTransfer=mountGiftRightTransfer(view,detail);
                        showWalletForm(giftTransfer);
                    });
            }

            [['Conservar els diners','KEEP'],['Traspassar diners a una altra inscripció','OUT'],
             ['Utilitzar diners d’una altra inscripció','IN'],['Sol·licitar una devolució','REFUND'],
             ['Decidir-ho més endavant','REVIEW'],['Consulta l’històric de moviments','HISTORY']].forEach(function(spec){
                linksToPanels.append($('<button type="button" class="btn btn-outline-primary"></button>').text(spec[0]).attr({'data-wallet-action':spec[1],'aria-pressed':'false'}).on('click',function(){
                    if (mutationBusy() || !view[0].isConnected) return;
                    var panel=view.find('.v3-refund-panel').first(), target=panel;
                    choiceStatus.empty();
                    linksToPanels.find('button').attr('aria-pressed','false');
                    $(this).attr('aria-pressed','true');
                    detail.find('.v12-wallet-retention,.v12-wallet-decision').remove();
                    if(intake){intake.remove();intake=null;}
                    var retention=spec[1]==='KEEP' && canEdit && $('meta[name="prisma-wallet-retention"]').length && mountWalletRetention(view,detail);
                    if(retention) target=retention;
                    else if(spec[1]==='HISTORY') target=history.panel;
                    else if(spec[1]==='OUT' || spec[1]==='IN') {
                        var transfer=panel.find(spec[1]==='OUT'?'.v12-related-case .v12-withdrawal-transfer':'.v12-incoming-transfer').first();
                        if(transfer.length) target=transfer;
                        else {
                            if(freeTransfer && freeTransfer[0].isConnected && freeTransfer.attr('data-transfer-direction')===spec[1]){
                                showWalletForm(freeTransfer);
                                return;
                            }
                            if(freeTransfer && freeTransfer.attr('data-preserve-request')==='1'){
                                $(this).attr('aria-pressed','false');
                                linksToPanels.find('[data-wallet-action="'+freeTransfer.attr('data-transfer-direction')+'"]').attr('aria-pressed','true');
                                choiceStatus.text('Acaba la recuperació de la referència oberta abans de canviar de traspàs.');
                                showWalletForm(freeTransfer);return false;
                            }
                            if(freeTransfer) freeTransfer.remove();
                            freeTransfer=mountFreeWalletTransfer(view,detail,spec[1]);
                            if(freeTransfer){target=freeTransfer;choiceStatus.text('Imports sense reserva: revisa una autorització de traspàs independent.');}
                            else choiceStatus.text('No hi ha cap expedient compatible verificat. El traspàs d’imports acreditats no està habilitat per als permisos actuals.');
                        }
                    } else {
                        var ask=spec[1]==='REFUND'||spec[1]==='REVIEW';
                        if(ask && canEdit)intake=mountWalletIntake(view,detail);
                        var decision=ask && canEdit && $('meta[name="prisma-wallet-case"]').length && mountWalletDecision(view,detail,spec[1]);
                        var cases=panel.find('.v12-related-case[data-case-open="1"]');
                        var caseCard=cases.length===1 ? cases : panel;
                        if(decision) {
                            target=decision;
                            choiceStatus.text(cases.length?'Hi ha expedients oberts. Comprova si el cobrament ja hi consta abans de reservar-lo.':'Per a baixes pagades, utilitza el circuit de baixa.');
                        } else if(cases.length) {
                            target=caseCard;
                            choiceStatus.text('Continua amb les opcions autoritzades de l’expedient obert. Aquesta acció no crea ni modifica cap reserva, devolució o acord.');
                        } else if (intake && ask) {
                            target=intake;
                            choiceStatus.text('Revisa les peticions acreditades per incorporar un nou expedient.');
                        } else choiceStatus.text('No hi ha cap expedient obert verificat. Consulta Gestió de devolucions per revisar el cas.');
                    }
                    if(target.length && target[0].isConnected) {
                        target.attr('tabindex','-1').trigger('focus');
                        target[0].scrollIntoView({block:'start'});
                    }
                }));
            });
            // Keep the five V3 decisions first, then the additional native routes.
            linksToPanels.children('[data-wallet-action="MULTI"],[data-wallet-action="USOC"],[data-wallet-action="USOC_TRANSFER"],.v12-gift-right-choice').appendTo(linksToPanels);
            linksToPanels.on('click','button',function(){
                linksToPanels.children('button').attr('aria-pressed','false');
                $(this).attr('aria-pressed','true');
            });
            // Other rows are authorized student consultations, not evidence
            // of a common fund owner, available credit or transfer eligibility.
            var other = $('<section class="v12-other-enrollments"></section>').attr('data-other-destination',String(id));
            var links = $('<div class="v12-other-list" data-other-positive></div>');
            var seen = new Set([String(id)]);
            $('#resultats-cerca #tots-cursos .cns-academic-enrollment').each(function () {
                var match = /^info-academic-([1-9][0-9]{0,9})$/.exec(this.id || '');
                if (!match || Number(match[1]) > 2147483647 || seen.has(match[1])) return;
                seen.add(match[1]);
                var courseCell = $(this).closest('tr').children('td').eq(5).clone();
                courseCell.find('.v12-enrollment-note,.badge,.v12-row-economic-badges,.v3-refund-badge').remove();
                var course = courseCell.text().trim();
                var otherId = match[1];
                var button = $('<button type="button" class="btn btn-outline-primary btn-sm"></button>')
                    .text(course || 'Matrícula ' + otherId).attr({'aria-label':'Consulta matrícula ' + otherId + ' · ' + course,
                        'data-other-label':'Consulta matrícula ' + otherId + ' · ' + course,'data-other-enrollment':otherId})
                    .on('click',function () {
                        if (academicDetailActive && String(academicEnrollmentId) === String(id) && navigationAllowed())
                            openAcademicDetail(otherId,false,'money');
                    });
                button.append($('<small class="d-block"></small>').attr('data-other-wallet',otherId));
                links.append(button);
            });
            if (links.children().length) {
                other.append($('<h3 class="v12-money-heading"></h3>').text('Diners en altres inscripcions'),
                    links,$('<p class="v12-other-empty small"></p>').text('No consta cap import disponible acreditat en aquesta consulta.'),
                    $('<details class="v12-other-review"><summary>Consulta les altres inscripcions</summary><div class="v12-other-list" data-other-review></div></details>'),
                    $('<p class="small text-muted v12-other-scope"></p>').text('Cal validar la titularitat i el destí abans de traspassar els diners.'));
                detail.prepend(other);
            }
            body.append(view).scrollTop(0);
            if(other[0].isConnected)syncOtherWalletLinks(other[0]);
            mountWalletSummary(view);
            renderRefunds();
            syncWalletChoices(view);
            back.trigger('focus');
            back.on('click', function () {
                if (modalMutationInFlight) return;
                if (direct) { closeAcademicDetail(); return; }
                cancelPending(walletRequest);
                walletRequest=null;
                payment.append(history.panel);
                view.remove();
                nav.add(payment).removeClass('v3-off');
                refreshPaymentBalance(body,true);
                $('#prisma-academic-title').text('Consulta informació');
                (focus.length ? focus : opener).trigger('focus');
                body.scrollTop(top);
            });
            history.load();
        });
        if (direct) opener.trigger('click');
    }

    function decoratePaymentFields(payment) {
        var target = payment.children('.apartat').first();
        if (!target.length || target.hasClass('v12-grouped-payment')) return;
        var fields = target.find('.field-wrap');
        if (!fields.length) return;
        var specs = [
            ['Imports registrats a WEB',['A PAGAR','PAGAMENT']],
            ['Dades del pagament',['DATA PAGAMENT','IDPAG','REFERÈNCIA FACTURA WEB']],
            ['Fraccionament',['FRACCIONAT','COM HA FRACCIONAT (HISTÒRIC)']],
            ['Observacions i reclamació',['OBS. PAGAMENT','RECLAMAT','DATA RECLAMACIÓ']]
        ];
        var assigned = new Set();
        specs.forEach(function (spec) {
            var members = fields.filter(function () {
                return spec[1].indexOf($(this).children('p').first().text().trim()) !== -1;
            });
            if (!members.length) return;
            var grid = $('<div class="v12-field-grid"></div>');
            var group = $('<div class="v12-field-group"></div>').append($('<h3></h3>').text(spec[0]),grid);
            members.each(function () { assigned.add(this); grid.append(this); });
            target.append(group);
        });
        fields.each(function () {
            if (!assigned.has(this)) target.append($('<div class="v12-field-group"></div>').append(this));
        });
        target.addClass('v12-grouped-fields v12-grouped-payment');
    }
    // Presentation only. Keep the original field IDs and independently authorized actions.
    function enrollmentStateLabel(raw) {
        // Unknown codes retain the original value; this is only presentation.
        var text=String(raw||'').trim();
        var known={'No inscrit [0]':'No inscrit','Inscrit [1]':'Inscrit','Baixa [X]':'Baixa',
            'Canvi [C]':'Canvi','Duplicat [D]':'Duplicat','Morós [M]':'Morós'};
        return Object.prototype.hasOwnProperty.call(known,text)?known[text]:text;
    }
    function decorateInfoContext(course, enrollment, payment) {
        var title = course.children('.titol-apartat').first().text().trim();
        var name = [enrollment.find('#prisma-academic-field-nom').text().trim(),
            enrollment.find('#prisma-academic-field-cognoms').text().trim()].filter(function (value) { return value && value !== '—'; }).join(' ');
        var code = course.find('#prisma-academic-field-codi_curs').text().trim();
        var rawState = enrollment.find('#prisma-academic-field-inscrit').text().trim();
        var state = enrollmentStateLabel(rawState);
        if (name || code || state) {
            var context = [name, [code,state].filter(Boolean).join(' · ')].filter(Boolean).join(' / ');
            $('#prisma-academic-context').text(context).attr('title','Matrícula '+academicEnrollmentId);
        }
        if (state) $('<span class="info-enrollment-state"></span>').text(state).attr('title',rawState)
            .addClass(({INSCRIT:'v3-green',ACTIVA:'v3-green','NO INSCRIT':'v3-amber',BAIXA:'v3-red',CANVI:'v3-purple',MORÓS:'v3-red',DUPLICAT:'v3-red'})[state.toUpperCase()]||'')
            .insertAfter(course.children('.titol-apartat').first());
        if (title || code) $('<p class="info-enrollment-caption"></p>')
            .text([title, code, 'Matrícula seleccionada'].filter(Boolean).join(' · '))
            .insertBefore(enrollment.children('.apartat').first());
        if (title && payment.is('#prisma-academic-payment')) payment.children('.titol-apartat').first().text(title);
    }
    function arrangeInfoPayment(payment) {
        // The summary already contains the two values. Keep their source nodes
        // for independent owner reads and prevent a duplicate visual row.
        var amountGroup = payment.find('#prisma-payment-field-a_pagar').closest('.v12-field-group');
        if (payment.find('.v3-summary strong').length === 3 && amountGroup.length === 1 &&
            amountGroup.find('#prisma-payment-field-pagament').length === 1 &&
            amountGroup.find('.field-wrap').length === 2) amountGroup.addClass('info-payment-amount-source');
        // Keep the wallet and editor buttons as direct children: the PAY
        // terms owner opens Gestió de diners with section.children('.v3-wallet').
        var edit = payment.children('.prisma-edit-payment');
        var termsAvailable = canEdit && edit.length === 1 &&
            payment.find('.v3-preview-source[data-terms="1"]').length === 1 && window.PrismaPaymentPreview;
        if (termsAvailable) edit.text('Editar pagament');
        if (edit.length) edit.prepend(infoOutlineIcon('Pencil'),' ');
        payment.children('.v3-wallet').prepend(infoOutlineIcon('Wallet'),' ');
        payment.children('details.info-proof-details').appendTo(payment);
        var dataGroup = payment.find('#prisma-payment-field-data_pag').closest('.v12-field-group');
        if (dataGroup.length !== 1) return;
        var entries = payment.find('.v12-payment-invoice-entry').filter(function () { return $(this).find('button,a').length; });
        var links = payment.find('a[href^="/alumnes/factura/#/enrollment/"], a[href^="/alumnes-autoritzar-pagador.php?id_insc="]').closest('p');
        if (termsAvailable || entries.length || links.length) {
            var shortcuts = $('<nav class="info-payment-shortcuts" aria-label="Accessos de pagament"></nav>').insertAfter(dataGroup);
            if (termsAvailable) $('<button type="button" class="btn btn-outline-primary info-payment-price"></button>')
                .text('Modificar preu').prepend(infoOutlineIcon('Pencil'),' ').on('click', function () { startPersonalEdit('payment', true); }).appendTo(shortcuts);
            shortcuts.append(entries,links);
            shortcuts.find('.v12-payment-invoice-entry button, a[href^="/alumnes/factura/#/enrollment/"]').each(function(){
                $(this).attr('aria-label','Consulta factures de la matrícula').text('Factures').prepend(infoOutlineIcon('ReceiptText'),' ');
            });
            shortcuts.find('a[href^="/alumnes-autoritzar-pagador.php?id_insc="]').prepend(infoOutlineIcon('Link'),' ');
        }
    }

    // A matrícula has separate edit screens. PAY and the general profile keep their existing editors.
    function infoEditorAllowsTab(context, index) {
        if (!context || context.scope === 'general') return true;
        if (context.scope === 'payment') return index === 3;
        if (context.scope === 'enrollment') {
            return String(index) === (context.identityPreview ? '1' : context.infoTab);
        }
        return false;
    }
    function infoEnrollmentFieldOnTab(tab, groupTab) {
        return (tab === '1' || tab === '2') && tab === groupTab;
    }

    function academicTabs(body, initial) {
        var course = body.find('#prisma-academic-course');
        var enrollment = body.find('#prisma-academic-enrollment');
        var payment = body.find('#prisma-academic-payment, #prisma-academic-payment-pending');
        var fields = enrollment.find('.field-wrap');
        var nativeGroups = enrollment.find('.v12-native-academic > .v12-field-group');
        var boundary = fields.filter(function () {
            return $(this).children('p').first().text().trim() === 'DATA INSC';
        });
        if (course.length !== 1 || enrollment.length !== 1 || payment.length !== 1 || (!nativeGroups.length && boundary.length !== 1)) return false;
        if (nativeGroups.length && (!nativeGroups.filter('[data-tab="1"]').length ||
            !nativeGroups.filter('[data-tab="2"]').length ||
            nativeGroups.filter('[data-tab="1"],[data-tab="2"]').length !== nativeGroups.length)) return false;
        var split = fields.index(boundary[0]);
        if (!nativeGroups.length && split < 1) return false;
        // Keep the original field nodes and IDs for the bounded editors.
        // Add the grouped structure from Info alumne V3 without changing values.
        var groups = [];
        var specs = [
            [1,'Identificació',['NOM','COGNOMS','TIPUS DE DOCUMENT','DNI','PAÍS EMISSOR DEL DOCUMENT']],
            [1,'Contacte',['E-MAIL','TELÈFON']],
            [1,'Adreça',['ADREÇA','CODI POSTAL','POBLACIÓ','PROVÍNCIA','PAÍS DEL DOMICILI']],
            [1,'Perfil professional',['TREBALLA A','TITULACIÓ']],
            [2,'Inscripció',['DATA INSC','INSCRIPCIÓ','AULA','AULA OBERTA','INSC MAILING']],
            [2,'Certificat',['CERTIFICAT','GENERAT','OBS. CERTIFICAT']],
            [2,'Seguiment',['OBSERVACIONS','COMENTARIS','SEGUIMENT ACADÈMIC (CURS I USUARI)','OBSERVACIONS HUMANES']],
            [2,'Baixa',['BAIXA [DATA]','BAIXA [MOTIU]','BAIXA [QUI]']]
        ];
        var target = enrollment.children('.apartat').first();
        if (nativeGroups.length) {
            nativeGroups.each(function () { groups.push($(this)); });
        } else if (target.length && fields.length) {
            var assigned = new Set();
            specs.forEach(function (spec) {
                var members = fields.filter(function () {
                    return spec[2].indexOf($(this).children('p').first().text().trim()) !== -1;
                });
                if (!members.length) return;
                var group = $('<div class="v12-field-group"></div>').attr('data-tab',spec[0]);
                var grid = $('<div class="v12-field-grid"></div>');
                group.append($('<h3></h3>').text(spec[1]),grid);
                members.each(function () { assigned.add(this); grid.append(this); });
                target.append(group);
                groups.push(group);
            });
            fields.each(function (i) {
                if (assigned.has(this)) return;
                var tab = i < split ? 1 : 2;
                var group = $('<div class="v12-field-group"></div>').attr('data-tab',tab);
                group.append($('<div class="v12-field-grid"></div>').append(this));
                target.append(group); groups.push(group);
            });
            target.addClass('v12-grouped-fields');
        }
        groups.forEach(function(group){
            var heading=group.children('h3').first().text().trim();
            var columns={'Contacte':2,'Perfil professional':2,'Inscripció':5,'Certificat':3,'Seguiment':2,'Baixa':3}[heading];
            if (columns) group.attr('data-info-columns',columns);
        });
        var nav = $('<nav class="v3-tabs" aria-label="Informació de la matrícula"></nav>');
        nav.addClass('info-enrollment-tabs');
        // Keep the existing navigation buttons and pressed state for the shell.
        nav.on('keydown', 'button', function (event) {
            var index = buttons.findIndex(function (button) { return button[0] === event.currentTarget; });
            if (index < 0 || event.altKey || event.ctrlKey || event.metaKey) return;
            var next = {ArrowRight: (index + 1) % buttons.length, ArrowLeft: (index + buttons.length - 1) % buttons.length,
                Home: 0, End: buttons.length - 1}[event.key];
            if (!Number.isInteger(next)) return;
            event.preventDefault();
            select(next);
            if (buttons[next].attr('aria-pressed') === 'true') buttons[next].trigger('focus');
        });
        var buttons = [];
        var discount = $('<div class="info-discount"></div>');
        var registration = enrollment.find('.v12-field-group[data-tab="2"]').first();
        if (registration.length) registration.append(discount);
        else enrollment.append(discount);
        var editButton = enrollment.find('.prisma-edit-enrollment').insertAfter(enrollment.children('.titol-apartat').first());
        editButton.contents().filter(function () { return this.nodeType === 3; }).remove();
        editButton.children('i').remove();
        editButton.prepend(infoOutlineIcon('Pencil'));
        var editLabel = $('<span class="ms-1">Editar</span>').appendTo(editButton);
        payment.addClass('info-payment');
        course.addClass('info-course');
        decorateInfoContext(course, enrollment, payment);
        function select(index) {
            // The selected edit screen owns its controls until save or cancel.
            if (!infoEditorAllowsTab(personalEditor, index)) {
                personalStatus(personalEditor && personalEditor.saveNeedsReview ? personalEditor.saveNeedsReview : 'Desa o cancel·la l’edició abans de canviar d’apartat.', true);
                return;
            }
            if (index !== 3 && enrollment.attr('data-info-tab') === '3') {
                if (payerWithdrawalActive(payment)) return;
                payment.trigger('info:leave-payment');
            }
            if (enrollment.attr('data-info-tab') !== String(index)) {
                enrollment.add(payment).children('.info-edit-failure').remove();
            }
            discount.toggleClass('v3-off', index !== 2);
            enrollment.attr('data-info-tab', String(index));
            course.toggleClass('v3-off', index !== 0);
            enrollment.toggleClass('v3-off', index !== 1 && index !== 2);
            payment.toggleClass('v3-off', index !== 3);
            enrollment.children('.titol-apartat').text(index === 2 ? 'Dades de la inscripció' : 'Dades personals');
            editButton.attr('aria-label',index === 2 ? 'Edita les dades d’inscripció' : 'Edita les dades personals');
            if (!nativeGroups.length) fields.each(function (i) { $(this).toggleClass('v3-off', index === 1 ? i >= split : i < split); });
            groups.forEach(function (group) { group.toggleClass('v3-off', String(index) !== group.attr('data-tab')); });
            buttons.forEach(function (button, i) { button.attr('aria-pressed', String(i === index)); });
            if (index===3 && initial!=='money' && !body.data('v12-payment-generation')) refreshPaymentBalance(body,true);
            body.scrollTop(0);
        }
        ['Curs', 'Dades personals', 'Inscripció', 'Pagament'].forEach(function (label, i) {
            var button = $('<button type="button"></button>').text(label)
                .prepend(infoOutlineIcon(['Book','Contact','Clipboard','Card'][i])).on('click', function () { select(i); });
            buttons.push(button);
            nav.append(button);
        });
        enrollment.addClass('v3-enrollment');
        enrollment.find('.field-wrap').each(function () {
            var label = $(this).children('p').first().text().trim();
            if (label === 'GENERAT') {
                $(this).attr('title','Els valors 1 i 2 restringeixen canvis i baixes a la intranet original.');
            }
        });
        body.prepend(nav);
        paymentSummary(body);
        decoratePaymentFields(payment);
        mountInvoiceEntry(payment);
        select(initial === 'identity' ? 1 : initial === 'enrollment' ? 2 : initial ? 3 : 0);
        moneyView(body, nav, payment, initial === 'money');
        mountPayer(body, payment);
        mountReminder(payment);
        arrangeInfoPayment(payment);
        return true;
    }

    function storedReminder(section) {
        return window.PrismaPaymentPreview.reminderCommand(
            section.find('#prisma-payment-field-a_pagar').text(),
            section.find('#prisma-payment-field-pagament').text(),
            section.find('#prisma-payment-field-fraccionat').text());
    }
    function mountReminder(payment) {
        if (!window.PrismaPaymentPreview || !window.PrismaPaymentPreview.settled ||
            payment.find('.v3-reminder-open').length || payment.find('.v3-preview-source[data-terms="1"]').length !== 1 ||
            !storedReminder(payment)) return;
        $('<button type="button" class="btn btn-outline-primary v3-reminder-open mb-2" style="display:none"></button>')
            .text('Recorda les dates de pagament').on('click', startReminder)
            .insertAfter(payment.find('.prisma-edit-payment'));
        payment.find('.v3-reminder-open').on('info:balance',function () {
            $(this).toggleClass('d-none',window.PrismaPaymentPreview.settled(payment));
        }).trigger('info:balance').toggle(canEdit && !personalEditor && !mutationBusy());
    }
    function startReminder() {
        var section = academicModal().find('#prisma-academic-payment');
        if (!canEdit || !currentDni || !academicDetailActive || personalEditor || mutationBusy() ||
            academicModal().find('.payer-v2,.v3-money').length || !window.PrismaPaymentPreview ||
            section.find('.v3-preview-source[data-terms="1"]').length !== 1) return;
        if (window.PrismaPaymentPreview.settled(section)) return;
        var command = storedReminder(section);
        if (!command) return notice('No es poden verificar les condicions registrades. Revisa la matrícula.', true);
        var context = {scope:'payment', id:academicEnrollmentId, dni:currentDni, navigation:navigationVersion,
            academicVersion:academicDetailVersion, section:section, fields:[], reminderOnly:true};
        personalEditor = context;
        syncEnrollmentMutationActions();
        syncNoteControls();
        section.append('<div id="prisma-personal-editor-actions" class="w-100 p-2 text-start">' +
            '<p id="prisma-personal-editor-status" role="status" class="small"></p>' +
            '<button id="prisma-personal-cancel" type="button" class="btn btn-secondary">Cancel·la</button></div>');
        var block = $('<div class="v3-proposal w-100 border rounded p-3 my-2 text-start"></div>')
            .insertBefore(section.find('#prisma-personal-editor-actions'));
        block.append('<h3 class="h6">Recordatori de pagament</h3>' +
            '<p class="small">Es revisarà l’acord de fraccionament desat i el destinatari amb PAY. Aquesta acció no modifica el preu ni el fraccionament.</p>');
        mountTerms(context,{block:block, mode:'Sí', euro:window.PrismaPaymentPreview.euro,
            cents:window.PrismaPaymentPreview.cents, command:function () { return $.extend({}, command); }});
        enableVisibleEditors();
        block.find('.v3-terms button').first().trigger('focus');
    }

    function mountPayer(body, payment) {
        if (canEdit && academicDetailActive && window.PrismaPayerV2 &&
            payment.find('.payer-v2-open').length === 1 && !payment.hasClass('v3-payer-mounted')) {
            payment.addClass('v3-payer-mounted');
            var enrollmentId=academicEnrollmentId, student=currentDni, version=academicDetailVersion;
            window.PrismaPayerV2.mount($,body,payment,{
                reloadPayment:function () { openAcademicDetail(enrollmentId,false,'payment'); },
                matchesPayment:function (data) {
                    var order=payment.find('[id="prisma-payment-field-idpag"]');
                    return order.length===1 && String(data.enrollment_id)===String(enrollmentId) &&
                        String(data.idpag)===order.text().trim();
                },
                current:function () { return academicDetailActive && version===academicDetailVersion &&
                    academicEnrollmentId===enrollmentId && student===currentDni && canEdit; },
                canOpen:function () { return !payment.hasClass('v3-off') && !personalEditor && !mutationBusy() && !body.find('.payer-v2,.v3-money').length; },
                post:function (data) { return payerRequest(data,enrollmentId,student); },
                refresh:function (queued, review) {
                    refreshOnClose = true;
                    reloadRefunds();
                    openAcademicDetail(enrollmentId,false,'payment',review ?
                        {text:'Resultat del pagador sense confirmar. Revisa el pagador i l’estat del correu abans de repetir cap acció.',review:true}:
                        {text:queued?'Pagador actualitzat. Correu en cua.':'Pagador actualitzat.',review:false});
                }
            });
        }
    }

    function syncEnrollmentMutationActions() {
        var allowed=canEdit&&!personalEditor&&!personalSaveInFlight;
        $('#resultats-cerca .v12-action-strip button.prisma-course-change-context, #resultats-cerca .v12-action-strip button.prisma-cancellation-context').each(function(){
            // The six slots are always rendered, even when a previous CSS
            // rule overrides display:none. Use native disabled semantics.
            var control=$(this), base=control.attr('data-v12-native-disabled');
            if(base===undefined) {
                base=control.prop('disabled')?'1':'0';
                control.attr('data-v12-native-disabled',base);
            }
            control.prop('disabled',base==='1'||!allowed).css('display','');
        });
    }
    function enableVisibleEditors() {
        if ($('meta[name="prisma-identity-projection-read"]').length) {
            $('#dades-personals .apartat').first().append($('#resultats-cerca').children('.prisma-academic-identity-summary'));
            if (academicDetailActive) {
                var academicSection=academicModal().find('#prisma-academic-enrollment');
                academicSection.append(academicModal().find('.prisma-academic-identity-summary'));
            }
        }
        // New bounded editor only; legacy write buttons stay stripped.
        if (academicDetailActive && academicEnrollmentId) {
            var body = academicModal().find('.modal-body');
            mountPayer(body, body.find('#prisma-academic-payment'));
            mountReminder(body.find('#prisma-academic-payment'));
        }
        $('#dades-personals .editar-apartat').remove();
        // Identity correction belongs to Editar, not to the read-only profile header.
        $('.prisma-identity-preview-open, .prisma-identity-projection-open').remove();
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment, .v3-reminder-open').toggle(canEdit && !personalEditor && !personalSaveInFlight);
        hideUnavailableEditors();
        syncEnrollmentMutationActions();
        $('#observacions-generals .afegir-observacio, #observacions-generals .amagar-observacio').toggle(canEdit && !noteReadOnly && !noteReadFailed);
        // A legacy enrollment editor could modify DATA_BAIXA and payment
        // fields, even if its button looked like an innocuous profile editor.
        $('#modalConsultaInformacio #dades-inscripcio .editar-apartat, '
            + '#modalConsultaInformacio #dades-pagament .editar-apartat').remove();
    }
    // Discard obsolete responses when a user changes search, student or order.
    // Student information and notes must never be rendered under another DNI.
    var navigationVersion = 0;
    var searchRequest = null;
    var viewRequest = null;
    var notesRequest = null;
    var noteMutationInFlight = false;
    var noteReadPending = false;
    var noteReadFailed = false;
    var noteReadOnly = false;
    var noteUncertain = false;
    var academicDetailVersion = 0;
    var academicDetailRequest = null;
    var campusRequest = null;
    var academicDetailActive = false;
    var academicEnrollmentId = '';
    var personalEditor = null;
    var personalReadRequest = null;
    var personalSaveInFlight = false;
    var modalMutationInFlight = false;
    var refreshOnClose = false;
    var economicRequest = null;
    var enrollmentInvoicePreview = null, enrollmentInvoicePreviewUrl = null, enrollmentInvoicePdfRequest = null;
    function releaseEnrollmentInvoicePreview() {
        if (enrollmentInvoicePdfRequest) enrollmentInvoicePdfRequest.abort();
        enrollmentInvoicePdfRequest = null;
        if (enrollmentInvoicePreview) enrollmentInvoicePreview.remove();
        if (enrollmentInvoicePreviewUrl) window.URL.revokeObjectURL(enrollmentInvoicePreviewUrl);
        enrollmentInvoicePreview = enrollmentInvoicePreviewUrl = null;
    }
    var walletRequest = null;
    function mutationBusy() {
        return personalSaveInFlight || noteMutationInFlight || modalMutationInFlight || certificateDownloadInFlight === true;
    }
    function navigationAllowed() {
        if (personalEditor && personalEditor.saveNeedsReview) {
            personalStatus(personalEditor.saveNeedsReview, true);
            return false;
        }
        if (personalEditor && personalEditor.termsUncertain) {
            personalStatus('Resultat sense confirmar. Recupera la mateixa operació o cancel·la per tornar a consultar.', true);
            return false;
        }
        if (mutationBusy()) {
            notice('Hi ha una operació en curs. Espera la resposta abans de canviar de fitxa.', true);
            return false;
        }
        var payer = academicModal().find('.payer-v2');
        if (payer.length) {
            var closing = $.Event('payer:closing');
            payer.trigger(closing);
            if (closing.isDefaultPrevented()) return false;
        }
        if (noteUncertain && !window.confirm('Hi ha una observació amb resultat no confirmat. Vols sortir sense verificar-la?')) return false;
        if (personalEditor || String($('#consulta-alumne-note-text').val() || '').trim()) {
            if (!window.confirm('Descartar els canvis sense desar?')) return false;
            clearPersonalEditor();
            $('#consulta-alumne-note-text').val('');
            syncNoteControls();
        }
        return true;
    }
    function trackModalMutation(request) {
        modalMutationInFlight = true;
        request.always(function () { modalMutationInFlight = false; });
        return request;
    }
    var personalGeneralFields = {
        nom: 'nom-cercat', cognoms: 'cognoms-cercat', telefon: 'telefon-cercat',
        adreca: 'adreca-cercat', cp: 'codipostal-cercat', poblacio: 'poblacio-cercat',
        perfil: 'perfil-cercat', titulacio: 'titulacio-cercat'
    };
    function clearPersonalEditor() {
        var previous = personalEditor;
        personalEditor = null;
        syncEnrollmentMutationActions();
        syncNoteControls();
        cancelPending(personalReadRequest);
        personalReadRequest = null;
        if (previous) {
            previous.section.find('.prisma-personal-original').removeClass('prisma-personal-original').show();
            previous.section.find('.prisma-personal-control, .v3-proposal, #prisma-personal-editor-actions, .prisma-identity-preview-editor').remove();
        }
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment, .v3-reminder-open, .prisma-identity-preview-open, .prisma-identity-projection-open').toggle(canEdit && !personalSaveInFlight);
        hideUnavailableEditors();
    }
    function mountTerms(context, fields) {
        var section = context.section;
        if (section.find('.v3-preview-source').attr('data-terms') !== '1' ||
            ['Sí', 'No'].indexOf(fields.mode) < 0) return;
        if (!context.reminderOnly && (!fields.syncMail || !fields.mailAllowed)) {
            fields.block.empty().text('Actualitza la pàgina per revisar les condicions de pagament.');
            return;
        }
        var panel = $('<div class="v3-terms mt-3 border-top pt-2"></div>').appendTo(fields.block);
        section.find('#prisma-personal-save').text('Desa les dades administratives');
        var above = $('<input type="checkbox">');
        var send = $('<input type="checkbox">');
        var check = $('<button type="button" class="btn btn-outline-primary">Revisa amb PAY</button>');
        var confirm = $('<button type="button" class="btn btn-primary ms-2"></button>').hide();
        var status = $('<p role="status" style="white-space:pre-wrap"></p>');
        if (context.reminderOnly) {
            send.prop('checked', true);
            check.text('Previsualitza amb PAY');
        } else panel.append($('<label class="d-block"></label>').append(send,' Envia l’acord desat a l’alumne'));
        var aboveText=$('<span></span>');
        var aboveLabel=$('<label class="v3-price-warning" hidden></label>').append(above,aboveText).prependTo(panel);
        if(context.reminderOnly) aboveLabel.remove();
        check.text(context.reminderOnly?'Previsualitza amb PAY':'Previsualitza');
        panel.append(status,check,confirm);
        var proposal = null, uncertain = false, frozen = null;
        function syncProposalControls() {
            if(context.reminderOnly) return;
            var allowed=fields.syncMail();
            send.parent().toggleClass('d-block',allowed).prop('hidden',!allowed);
            send.prop('disabled',!allowed);
            if (!allowed) send.prop('checked',false);
            var command=fields.command(), amount=fields.cents(command.price), tariff=fields.tariff;
            var exceeds=Number.isSafeInteger(amount)&&Number.isSafeInteger(tariff)&&amount>tariff;
            aboveLabel.prop('hidden',!exceeds);
            if(exceeds) aboveText.text(' El nou import supera el preu del curs en '+fields.euro(amount-tariff)+'. Confirmo que he revisat la diferència.');
            if(!exceeds)above.prop('checked',false);
        }
        if(!context.reminderOnly) context.termsDirty=function(){
            return fields.dirty() || send.prop('checked') || above.prop('checked') || !!proposal;
        };
        syncProposalControls();
        if(!context.reminderOnly) {
            $('<button type="button" class="btn btn-outline-secondary ms-2">Descarta la proposta</button>').appendTo(panel).on('click',function(){
                if(uncertain || personalSaveInFlight || context.conflict) return;
                fields.resetDraft();
                send.prop('checked',false);
                reset();
            });
        }
        function reset() {
            if (uncertain) return;
            proposal = null;
            confirm.hide();
            status.empty();
            above.prop('checked', false);
            syncProposalControls();
        }
        fields.block.find('input,textarea').not(above).add(section.find('.prisma-personal-control')).on('input change', reset);
        fields.block.on('info:balance',function () {
            if (uncertain || personalSaveInFlight || context.conflict) return;
            if (context.reminderOnly) {
                if (window.PrismaPaymentPreview.settled(section)) {
                    proposal=null;
                    check.add(confirm).hide();
                    status.text('No queda cap import pendent. Cancel·la el recordatori.');
                }
            } else if (!fields.mailAllowed() && send.prop('checked')) reset();
            else syncProposalControls();
        });
        above.on('change', function () { proposal = null; confirm.hide(); status.empty(); });
        function request(commit) {
            if (!personalContextCurrent(context) || !canEdit || personalSaveInFlight || context.conflict) return;
            if (send.prop('checked') && (context.reminderOnly ?
                window.PrismaPaymentPreview.settled(section) : !fields.mailAllowed()))
                return status.text('Revisa el fraccionament i l’import pendent abans d’enviar.');
            if (context.fields.some(function (f) {
                var value = personalDraftValue(f, $('#prisma-personal-' + f.key));
                return value === null || value !== String(f.old || '').replace(/\r\n?/g, '\n');
            })) return status.text('Desa o cancel·la primer els canvis administratius.');
            var payload;
            if (commit) {
                if (!proposal) return;
                payload = proposal;
            } else {
                if (uncertain) return;
                proposal = null;
                confirm.hide();
                var command = fields.command();
                command.above_accepted = above.prop('checked');
                command.send = send.prop('checked');
                if (context.reminderOnly) command.reminder = true;
                var amount = fields.cents(command.price);
                if (amount === null) return status.text('Revisa el format del preu.');
                if (amount!==command.old_price && !command.reason) return status.text('Indica el motiu del canvi de preu.');
                if (!context.reminderOnly && Number.isSafeInteger(fields.tariff) && amount>fields.tariff && !command.above_accepted)
                    return status.text('Confirma que has revisat la diferència amb la tarifa vigent.');
                if (command.reminder && !command.send) return status.text('Selecciona l’enviament de l’acord per incloure el recordatori.');
                if (command.send && !command.partial) return status.text('Cal seleccionar fraccionament per enviar l’acord.');
                payload = {id:String(context.id),dni:context.dni,command:command};
            }
            personalSaveInFlight = true;
            var controls = section.find('input,textarea,button').filter(':enabled').prop('disabled', true);
            status.text(commit ? 'Confirmant…' : 'Comprovant les dades…');
            function failure(xhr, reason) {
                if (!personalContextCurrent(context)) return;
                if (!uncertain && xhr && [401,403,409,422].indexOf(xhr.status) !== -1) {
                    proposal = null;
                    confirm.hide();
                    status.text(xhr.status === 409 ? 'Proposta caducada, duplicada o en conflicte. Torna a revisar la matrícula.' :
                        xhr.status === 422 ? 'Revisa les condicions i el motiu del canvi.' : 'No tens autorització per continuar.');
                    return;
                }
                uncertain = commit;
                context.termsUncertain = uncertain;
                if (uncertain && !frozen) frozen = controls;
                if (commit) {
                    confirm.text('Recupera amb la mateixa clau');
                    section.find('#prisma-personal-cancel').text('Torna a consultar');
                }
                status.text(commit ? 'Resultat sense confirmar. Recupera la mateixa operació o torna a consultar la matrícula.' :
                    reason === 'timeout' ? 'PAY no ha respost a temps. Torna a previsualitzar la proposta.' :
                    'No s’ha pogut validar la proposta. Revisa imports, motiu, tarifa i disponibilitat.');
            }
            write(commit ? 'terms_confirm' : 'terms_preview', payload).done(function (reply) {
                if (!personalContextCurrent(context)) return;
                var r = reply && reply.ok === true && reply.result;
                if (!r) return failure();
                if (commit) {
                    var states = {NONE:'',PENDING:' Correu en cua.',SENT:' Correu acceptat pel transport.',
                        REVIEW:' Correu en revisió. No el tornis a enviar.'};
                    if (r.request !== payload.ticket.split('.')[0] || r.queued !== payload.command.send ||
                        r.price !== fields.cents(payload.command.price) || r.partial !== payload.command.partial ||
                        !Object.prototype.hasOwnProperty.call(states, r.mail_state) ||
                        (r.mail_state !== 'NONE') !== r.queued) return failure();
                    clearPersonalEditor();
                    refreshOnClose = true;
                    reloadRefunds();
                    var receipt = {text:(context.reminderOnly ? 'Recordatori registrat.' : 'Condicions desades.') + states[r.mail_state], review:r.mail_state === 'REVIEW'};
                    notice(receipt.text, receipt.review);
                    openAcademicDetail(context.id, false, 'payment', receipt);
                    return;
                }
                if (typeof r.ticket !== 'string' || !r.ticket || !Number.isSafeInteger(r.price) ||
                    r.price !== fields.cents(payload.command.price) || !Number.isSafeInteger(r.pending) ||
                    r.pending < 0 || (payload.command.send && r.pending === 0) || r.partial !== payload.command.partial || !Number.isSafeInteger(r.tariff) ||
                    (payload.command.send && (typeof r.message !== 'string' || !r.message.trim() ||
                        typeof r.recipient !== 'string' || !r.recipient.trim()))) return failure();
                proposal = $.extend({}, payload, {ticket:r.ticket});
                status.text('Tarifa ' + fields.euro(r.tariff) + ' · Nou preu ' + fields.euro(r.price) +
                    ' · Pendent ' + fields.euro(r.pending) + (r.partial ? ' · Fraccionat' : ' · Pagament únic') +
                    (payload.command.send ? '\n' + r.recipient + '\n' + r.message : ''));
                confirm.text(context.reminderOnly ? 'Confirma l’enviament' : payload.command.send ? 'Desa i envia' : 'Desa les condicions').show();
            }).fail(failure).always(function () {
                personalSaveInFlight = false;
                if (personalContextCurrent(context)) {
                    controls.prop('disabled', false);
                    if (!uncertain && !context.conflict) fields.block.triggerHandler('info:balance');
                    if (uncertain) frozen.not(confirm).not('#prisma-personal-cancel').prop('disabled', true);
                }
                enableVisibleEditors();
            });
        }
        check.on('click',function () { request(false); });
        confirm.on('click',function () { request(true); });
    }
    function personalContextCurrent(context) {
        return personalEditor === context && currentDni === context.dni &&
            navigationVersion === context.navigation &&
            (context.scope === 'general' || (academicDetailActive &&
                academicEnrollmentId === context.id && academicDetailVersion === context.academicVersion &&
                (context.scope !== 'enrollment' || context.section.attr('data-info-tab') === context.infoTab)));
    }
    function personalStatus(message, error) {
        if(personalEditor && personalEditor.identityPreview) {
            personalEditor.section.find('.prisma-identity-preview-editor [role="status"]').text(message).toggleClass('text-danger',!!error);
            return;
        }
        var status = $('#prisma-personal-editor-status').text(message).toggleClass('text-danger', !!error);
        // When the action bar scrolls with the fields, a rejected tab change
        // must still explain how to leave the editor.
        if (error && status.is(':visible') && status.closest('#prisma-modal-academic-enrollment').length &&
            status.closest('#prisma-personal-editor-actions').css('position') === 'static') {
            status[0].scrollIntoView({block:'nearest'});
        }
    }
    function startIdentityPreview(scope, projection) {
        var actionPrefix=projection?'identity_projection_':'identity_';
        if (!canEdit || !currentDni || personalEditor || mutationBusy() ||
            !$(projection?'meta[name="prisma-identity-projection"]':'meta[name="prisma-identity-preview"]').length ||
            ['general','enrollment'].indexOf(scope) === -1) return;
        if (String($('#consulta-alumne-note-text').val() || '').trim()) {
            notice('Acaba l’observació general abans de continuar.',true); return;
        }
        if (scope === 'general') expandProfileSection('dades-personals');
        var id = scope === 'general' ? String($('#dades-personals #id-cercat').text() || '').trim() : academicEnrollmentId;
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id)>2147483647 ||
            (scope === 'enrollment' && !academicDetailActive)) return;
        var section=$(scope==='general'?'#dades-personals':'#prisma-academic-enrollment');
        if (scope === 'enrollment' && section.attr('data-info-tab') !== '1') return;
        var context={scope:scope,id:id,dni:currentDni,navigation:navigationVersion,
            academicVersion:academicDetailVersion,section:section,identityPreview:true,fields:[]};
        if (scope === 'enrollment') context.infoTab = '1';
        personalEditor=context;
        syncEnrollmentMutationActions();
        syncNoteControls();
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment, .v3-reminder-open, .prisma-identity-preview-open, .prisma-identity-projection-open').hide();
        var panel=$('<section class="prisma-identity-preview-editor border rounded w-100 p-3 text-start"></section>');
        var status=$('<p role="status" aria-live="polite"></p>').text('Carregant la identitat acadèmica…');
        var form=$('<div></div>');
        var cancel=$('<button type="button" class="btn btn-secondary btn-sm"></button>').text('Tanca la revisió');
        panel.append($('<h3 class="h6"></h3>').text('Revisió de la identitat acadèmica'),
            $('<p class="small"></p>').text(projection?'Correcció acadèmica només per a aquesta matrícula. Es conserven el DNI fiscal, el correu històric, el pagador i l’IDPAG. Per defecte no s’actualitza Moodle ni PAY/SIF. Si està disponible, pots revisar la correcció vinculada per separat.':'El servidor revisa si es pot corregir aquesta matrícula. No modifica el pagador PAY, les factures o les altres matrícules.'),
            status,form,cancel);
        section.append(panel);
        if (scope === 'enrollment') panel.attr('tabindex','-1').trigger('focus');
        cancel.on('click',function(){ if(personalContextCurrent(context)&&!personalSaveInFlight) clearPersonalEditor(); });
        function current(){return personalContextCurrent(context);}
        function report(message){if(current())status.text(message);}
        personalReadRequest=read(actionPrefix+'fields',{scope:scope,id:id,dni:context.dni})
            .done(function(result){
                if (!current()) return;
                if (!result || result.ok!==true || result.id!==id || result.scope!==scope ||
                    (projection&&(result.mode!=='ACADEMIC_PROJECTION'||result.historical_dni!==context.dni)) || result.can_save!==false || !result.current || !result.limits ||
                    typeof result.current.dni!=='string' || (result.current.correu!==null && typeof result.current.correu!=='string')) {
                    report('No es pot acreditar la identitat de la matrícula.'); return;
                }
                var expected=result.current;
                function field(label,value,max,disabled){
                    var wrap=$('<label class="d-block mb-2"></label>').text(label);
                    var control=$('<input type="text" class="form-control" autocomplete="off">')
                        .val(value===null?'':value).attr('maxlength',max).prop('disabled',disabled);
                    wrap.append(control);form.append(wrap);return control;
                }
                var dniInput=field('DNI / document acadèmic',expected.dni,result.limits.dni,result.document_editable!==true);
                var emailInput=field('Correu acadèmic',expected.correu,result.limits.correu,false);
                var typeInput, countryInput;
                if(projection){
                    typeInput=field('Tipus (DNI, NIE, PASSAPORT, DOC_ID_ESTRANGER, ALTRE_ACREDITATIU)',expected.document_type,32,false);
                    countryInput=field('País emissor (codi de dues lletres)',expected.issuer_country,2,false);
                }
                var linked=$('<input type="checkbox" class="form-check-input me-2">');
                if(projection&&result.linked_available===true){
                    form.append($('<label class="form-check-label d-block mb-3"></label>').append(linked,
                        document.createTextNode('Vincula la correcció amb PAY i SIF (el correu de Moodle és independent)')));
                }
                var reason=field('Motiu de la correcció', '',255,false);
                var check=$('<button type="button" class="btn btn-outline-primary btn-sm mb-3"></button>').text('Comprova la proposta');
                var save=$('<button type="button" class="btn btn-primary btn-sm mb-3 ms-2"></button>').text('Desa la correcció').hide();
                var reviewed=$('<p class="small"></p>').hide();
                var approved=null;
                form.append(check,save,reviewed);
                function invalidateReview(){
                    approved=null;save.hide();reviewed.hide().empty();
                }
                form.find('input').on('input change',invalidateReview);
                report('Comprova la proposta per saber si aquesta matrícula admet el desament.');
                check.on('click',function(){
                    if(!current()||check.prop('disabled')||personalSaveInFlight||context.conflict)return;
                    invalidateReview();
                    var email=String(emailInput.val()||'');
                    var proposal={dni:String(dniInput.val()||''),correu:email===''&&expected.correu===null?null:email};
                    if(projection){
                        proposal.document_type=String(typeInput.val()||'') || (expected.document_type===''?'':null);
                        proposal.issuer_country=String(countryInput.val()||'') || (expected.issuer_country===''?'':null);
                    }
                    var command={scope:scope,id:id,dni:context.dni,expected:expected,proposed:proposal,reason:String(reason.val()||'')};
                    if(projection&&linked.is(':checked'))command.linked=true;
                    check.prop('disabled',true);linked.prop('disabled',true);form.find('input').prop('readonly',true);
                    report('Comprovant la proposta al servidor…');
                    personalReadRequest=read(actionPrefix+'preview',command)
                        .done(function(reply){
                            if(!current())return;
                            if(!reply||reply.ok!==true||reply.id!==id||reply.scope!==scope||(projection&&(reply.mode!=='ACADEMIC_PROJECTION'||reply.historical_dni!==context.dni))||typeof reply.can_save!=='boolean'||!Array.isArray(reply.blockers)){
                                report('No s’ha pogut verificar la proposta.');return;
                            }
                            if(reply.can_save===true){
                                if(reply.blockers.length||typeof reply.ticket!=='string'||!reply.ticket.trim()||!reply.proposed||
                                    typeof reply.proposed.dni!=='string'||
                                    (reply.proposed.correu!==null&&typeof reply.proposed.correu!=='string')){
                                    report('La confirmació del servidor és incompleta.');return;
                                }
                                if(command.linked&&(!reply.linked_effects||typeof reply.linked_effects.pay_recipient_changes!=='boolean')){
                                    report('No es pot acreditar l’abast vinculat.');return;
                                }
                                approved={command:$.extend({},command,{ticket:reply.ticket}),current:reply.proposed,effects:reply.linked_effects};
                                reviewed.text('Document: '+reply.proposed.dni+' · Correu: '+(reply.proposed.correu||'—')).show();
                                save.show();
                                var payContactText={
                                    AUTHORIZED:reply.linked_effects?' El contacte pagador autoritzat i les seves verificacions no canvien.':' El contacte pagador autoritzat no canvia; es manté la verificació del circuit anterior.',
                                    ACADEMIC:(!reply.linked_effects&&reply.requires_pay_otp===true)||(reply.linked_effects&&reply.linked_effects.pay_recipient_changes)?' Caldrà tornar a verificar l’accés PAY amb el nou correu.':' El contacte PAY i les verificacions no canvien.',
                                    REVOKED:' L’accés PAY continua revocat; la correcció no el reactiva.',
                                    SHARED:' El pagador compartit i les seves verificacions no canvien.',
                                    NONE:''
                                };
                                if(command.linked)reviewed.append(document.createTextNode(' · SIF: auditoria acadèmica, sense reescriure factures.'));
                                report('Proposta validada pel servidor. Confirma la correcció; caduca en cinc minuts.'
                                    +(Object.prototype.hasOwnProperty.call(payContactText,reply.pay_contact)
                                        ?payContactText[reply.pay_contact]:(reply.requires_pay_otp===true?payContactText.ACADEMIC:'')));
                                return;
                            }
                            var labels={DOCUMENT_DESTI_EXISTENT:'El document ja consta en una altra matrícula.',
                                HISTORIC_IDENTITAT_COMPARTIT:'Hi ha altres matrícules amb el document actual.',
                                TIPUS_REQUEREIX_CONCILIACIO:'El tipus de matrícula requereix conciliació.',
                                IDPAG_COMPARTIT_O_INCONSISTENT:'IDPAG compartit o inconsistent.',
                                PAY_I_AUDITORIA_PENDENTS:'Coordinació PAY i auditoria durable pendents.'};
                            report('Proposta revisada. No s’ha desat cap canvi. '+reply.blockers.map(function(b){return labels[b]||'Revisió addicional necessària.';}).join(' '));
                        }).fail(function(xhr,state){if(state!=='abort')report(errorMessage(xhr,'No s’ha pogut revisar la identitat.'));})
                        .always(function(){if(current()&&!personalSaveInFlight){check.prop('disabled',false);linked.prop('disabled',false);form.find('input').prop('readonly',false);}});
                });
                save.on('click',function(){
                    if(!current()||!approved||personalSaveInFlight||context.conflict)return;
                    if(!window.confirm(approved.command.linked
                        ?'Confirma la correcció vinculada. Només es revocaran les verificacions PAY si canvia el seu correu autenticador. No es modifica Moodle, el pagador autoritzat ni les factures.'
                        :'Confirma que vols corregir només aquesta matrícula amb els valors revisats.'))return;
                    var operation=approved;
                    // Do not resend a mutation if the transport result is uncertain.
                    invalidateReview();personalSaveInFlight=true;
                    form.find('input').prop('readonly',true);linked.prop('disabled',true);check.add(save).add(cancel).prop('disabled',true);
                    report('Desant i verificant la correcció…');
                    write(actionPrefix+'save',operation.command).done(function(reply){
                        if(!current())return;
                        if(!reply||reply.ok!==true||reply.saved!==true||reply.id!==id||reply.scope!==scope||(operation.command.linked&&reply.linked_committed!==true)||
                            (projection&&(reply.mode!=='ACADEMIC_PROJECTION'||reply.historical_dni!==context.dni||!reply.current||reply.current.document_type!==operation.current.document_type||reply.current.issuer_country!==operation.current.issuer_country))||!reply.current||reply.current.dni!==operation.current.dni||reply.current.correu!==operation.current.correu){
                            context.conflict=true;
                            report('Resultat no confirmat. Tanca la revisió i torna a cercar els documents antic i corregit.');
                            return;
                        }
                        clearPersonalEditor();
                        // Reload from the authoritative server under the new DNI.
                        // Never patch the previous student, list or PAY HTML locally.
                        showStudent(projection?context.dni:reply.current.dni,undefined,projection?(operation.command.linked?'Correcció vinculada registrada. Referències històriques i fiscals preservades; Moodle independent.':'Identitat acadèmica corregida. Referències històriques preservades; Moodle, PAY i SIF no modificats.'):'Identitat acadèmica corregida.',
                            scope==='enrollment'?{id:id,tab:'identity'}:null);
                    }).fail(function(xhr){
                        if(!current())return;
                        context.conflict=true;
                        report(errorMessage(xhr,'Resultat no confirmat.')+' Tanca la revisió i torna a cercar abans de repetir el canvi.');
                    }).always(function(){
                        personalSaveInFlight=false;
                        if(current()){cancel.prop('disabled',false);check.prop('disabled',!!context.conflict);}
                        enableVisibleEditors();
                    });
                });
            }).fail(function(xhr,state){if(state!=='abort')report(errorMessage(xhr,'No es pot consultar la identitat.'));});
    }
    function startPersonalEdit(scope, focusTerms) {
        if (editorDisabled(scope)) return;
        if (mutationBusy()) return;
        if (scope === 'payment' && payerWithdrawalActive(academicModal().find('#prisma-academic-payment'))) return;
        if (scope !== 'payment' && (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim())) {
            notice('Acaba l’observació general abans de modificar la fitxa.', true);
            return;
        }
        if (!canEdit || !currentDni || personalEditor || personalSaveInFlight) return;
        if (scope === 'general') expandProfileSection('dades-personals');
        var id = scope === 'general' ? String($('#dades-personals #id-cercat').text() || '').trim() : academicEnrollmentId;
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647 ||
            (scope !== 'general' && !academicDetailActive)) {
            notice('Identificador de matrícula invàlid.', true);
            return;
        }
        var section = $(scope === 'general' ? '#dades-personals' : (scope === 'payment' ? '#prisma-academic-payment' : '#prisma-academic-enrollment'));
        if (!section.length) return;
        var context = {scope: scope, id: id, dni: currentDni, navigation: navigationVersion,
            academicVersion: academicDetailVersion, section: section, fields: [], focusTerms:!!focusTerms};
        section.find('.info-edit-failure').remove();
        if (scope !== 'general') section.closest('.modal-body').children('.info-operation-receipt.alert-success').remove();
        if (scope === 'enrollment') {
            context.infoTab = section.attr('data-info-tab');
            if (context.infoTab !== '1' && context.infoTab !== '2') {
                notice('Torna a obrir la informació de la matrícula abans d’editar-la.', true);
                return;
            }
        }
        personalEditor = context;
        syncEnrollmentMutationActions();
        syncNoteControls();
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment, .v3-reminder-open').hide();
        var saveAction = '<button id="prisma-personal-save" type="button" class="btn btn-primary me-2" disabled>Desa</button>';
        var cancelAction = '<button id="prisma-personal-cancel" type="button" class="btn btn-secondary">Cancel·la</button>';
        section.append('<div id="prisma-personal-editor-actions" class="w-100 p-2 text-start">'
            + (scope === 'payment' ? '<p class="small text-muted mb-2">Edita les observacions i les dades de reclamació de la matrícula seleccionada.</p>'
                : (scope === 'general' || technicalNotices
                    ? '<p class="small mb-2'+(technicalNotices?' info-technical-notice':' text-muted')+'">Només es modifica aquesta matrícula. DNI i correu es mantenen en consulta; no es modifiquen factures ni pagaments.</p>' : ''))
            + '<p id="prisma-personal-editor-status" role="status" aria-live="polite" class="small mb-2"></p>'
            + (scope === 'general' ? saveAction + cancelAction : cancelAction + saveAction) + '</div>');
        personalStatus('Carregant les dades per editar…', false);
        function editorReadFailed(xhr, status) {
            if (status === 'abort' || !personalContextCurrent(context)) return;
            var message = status === 'timeout'
                ? 'S’ha esgotat el temps d’espera. Torna a prémer «Editar».'
                : status === 'invalid' ? 'No s’han pogut verificar les dades de la matrícula. Torna a prémer «Editar».'
                    : errorMessage(xhr, 'No s’han pogut carregar les dades per editar.');
            // Failed read: no draft exists. Restore navigation and the original Edit button.
            clearPersonalEditor();
            var edit = section.find(scope === 'general' ? '.prisma-edit-general' : scope === 'payment' ? '.prisma-edit-payment' : '.prisma-edit-enrollment');
            var failure = $('<p class="info-edit-failure text-danger small" role="alert" tabindex="-1"></p>');
            if (xhr && [502,503,504].indexOf(xhr.status) !== -1 && !/AUDIT_JOURNAL_CONFIG_(MISSING|NOT_INDEPENDENT)/.test(message)) {
                message += ' Pots tornar-ho a provar amb «Editar».';
            }
            failure.text(message);
            if(edit.length)failure.insertAfter(edit);else section.prepend(failure);
            failure.trigger('focus');
        }
        personalReadRequest = read('personal_fields', {scope: scope, id: id, dni: context.dni})
            .done(function (response) {
                if (!personalContextCurrent(context)) return;
                if (!response || !response.ok || response.id !== id || response.scope !== scope || !Array.isArray(response.fields)) {
                    editorReadFailed(null, 'invalid');
                    return;
                }
                var seenFieldKeys = new Set();
                if (response.ok !== true || response.fields.some(function (field) {
                    if (!field || typeof field.key !== 'string' || !/^[a-z][a-z0-9_]*$/.test(field.key)
                        || seenFieldKeys.has(field.key)) return true;
                    seenFieldKeys.add(field.key);
                    return false;
                })) {
                    editorReadFailed(null, 'invalid');
                    return;
                }
                if (scope === 'enrollment' && Object.prototype.hasOwnProperty.call(response, 'edit_token')) {
                    if (typeof response.edit_token !== 'string' || !/^[a-f0-9]{64}$/.test(response.edit_token)) {
                        editorReadFailed(null, 'invalid');
                        return;
                    }
                    context.editToken = response.edit_token;
                }
                var unavailable = 0;
                response.fields.forEach(function (field) {
                    var key = field.key;
                    var generalId = Object.prototype.hasOwnProperty.call(personalGeneralFields, key) ? personalGeneralFields[key] : '';
                    if (scope === 'payment') {
                        if (key !== 'pag_observacions' && key !== 'reclamat' && key !== 'data_reclamacio') return;
                    } else if (!generalId && !(scope === 'enrollment' && (key === 'observacions' || key === 'comentaris' || key === 'obs_cert'
                        || (context.editToken && (key === 'observacions_humanes' || key === 'certificat_resultat' || key === 'pais_domicili'))))) return;
                    var target = context.section.find('#' + (scope === 'general' ? generalId : (scope === 'payment' ? 'prisma-payment-field-' : 'prisma-academic-field-') + key));
                    if (target.length !== 1) { unavailable += 1; return; }
                    if (scope === 'enrollment') {
                        var groupTab = target.closest('.v12-field-group').attr('data-tab');
                        if (!infoEnrollmentFieldOnTab(context.infoTab, groupTab)) return;
                    }
                    if (!field.editable || (field.value !== null && typeof field.value !== 'string')) { unavailable += 1; return; }
                    var certificateAction = scope === 'enrollment' && key === 'certificat_resultat' && !!context.editToken;
                    var appendOnly = scope === 'enrollment' && key === 'obs_cert';
                    if ((appendOnly && field.append_only !== true)
                        || (certificateAction && ['Marca com a superat','Marca com a no aprovat'].indexOf(field.action_label) < 0)) { unavailable += 1; return; }
                    var countryAction = scope === 'enrollment' && key === 'pais_domicili' && !!context.editToken;
                    if (countryAction && (!Array.isArray(field.country_options) || !field.country_options.every(function (code) { return /^[A-Z]{2}$/.test(code); }))) { unavailable += 1; return; }
                    var control = certificateAction
                        ? $('<select class="form-control prisma-personal-control"></select>').append(
                            $('<option value=""></option>').text('No modifica el resultat'),
                            $('<option value="correct"></option>').text(field.action_label))
                        : (field.multiline ? $('<textarea rows="4" class="form-control prisma-personal-control"></textarea>')
                            : $('<input type="text" class="form-control prisma-personal-control" autocomplete="off">'));
                    if (countryAction) {
                        control = $('<select class="form-control prisma-personal-control"></select>')
                            .append($('<option value=""></option>').text('No consta / selecciona el país'));
                        field.country_options.forEach(function (code) {
                            control.append($('<option></option>').val(code).text(code));
                        });
                    }
                    control.attr('id', 'prisma-personal-' + key).attr('aria-label', field.label)
                        .attr('maxlength', String(field.max)).prop('required', !!field.required)
                        .val(certificateAction || appendOnly || field.value === null ? '' : field.value);
                    // HTML maxlength counts UTF-16 units. PHP counts Unicode code points.
                    if (key === 'observacions_humanes') control.removeAttr('maxlength');
                    if (appendOnly) control.attr('placeholder','Afegeix una nota sense alterar l’històric')
                        .attr('title','L’observació s’afegeix al registre. Es conserva espai per a una emissió posterior.');
                    if (key === 'telefon') control.attr('inputmode', 'numeric');
                    if (scope === 'payment' && key === 'data_reclamacio') {
                        // The WEB DATETIME has no timezone. Preserve its wall-clock
                        // value and seconds without passing through Date/UTC.
                        control.attr({type:'datetime-local',step:'1'})
                            .attr('title', 'Data i hora de reclamació. Buida per eliminar-la.')
                            .val(field.value === null ? '' : field.value.replace(' ', 'T'));
                    }
                    if (scope === 'enrollment') control.attr('aria-label', field.label || target.prev().text());
                    if (appendOnly) target.after(control);
                    else if (certificateAction) target.after(control);
                    else target.addClass('prisma-personal-original').hide().after(control);
                    context.fields.push({key: key, old: field.value, multiline: !!field.multiline, appendOnly: appendOnly || certificateAction});
                });
                // An eligible PAY proposal is independent of whether any of the
                // administrative values can be edited. The verified snapshot and
                // PAY's existing preview/confirm still authorize both operations.
                if (scope === 'payment' && window.PrismaPaymentPreview) {
                    window.PrismaPaymentPreview.mount($, context.section, function (fields) { mountTerms(context, fields); }, !!focusTerms);
                    if (focusTerms) context.section.find('.v3-price-edit input').first().trigger('focus');
                }
                // Keep the separately authorized identity operation inside the ordinary editor.
                // Never discard pending form changes to enter this independent audited operation.
                var projectionRead=$('meta[name="prisma-identity-projection-read"]').length;
                var identityEnabled=projectionRead?$('meta[name="prisma-identity-projection"]').length:$('meta[name="prisma-identity-preview"]').length;
                if (identityEnabled && (scope==='general' || (scope==='enrollment' && context.infoTab==='1'))) {
                    $('<button type="button" class="btn btn-outline-secondary btn-sm ms-2"></button>')
                        .text('Corregir DNI / correu')
                        .attr('title','Correcció de la matrícula seleccionada sense alterar la facturació històrica')
                        .on('click',function(){
                            if (!personalContextCurrent(context) || mutationBusy() || personalSaveInFlight || context.conflict) return;
                            var dirty=context.fields.some(function(field){
                                var control=$('#prisma-personal-'+field.key);
                                var previous=field.appendOnly || field.old===null ? '' : field.old;
                                if (field.multiline) previous=previous.replace(/\r\n?/g,'\n');
                                return control.length && String(control.val()||'')!==previous;
                            });
                            if (dirty) { personalStatus('Desa o cancel·la els canvis abans de corregir el DNI o el correu.',true); return; }
                            clearPersonalEditor();
                            startIdentityPreview(scope,!!projectionRead);
                        }).appendTo(section.find('#prisma-personal-editor-actions'));
                }
                $('#prisma-personal-save').prop('disabled', !context.fields.length);
                if (scope === 'enrollment' && !context.fields.length) {
                    personalStatus('En aquesta pestanya no hi ha camps editables amb les dades i permisos actuals.', false);
                    return;
                }
                personalStatus(unavailable ? 'Alguns valors històrics necessiten una revisió específica i es mantenen en consulta.' : '', false);
                if (scope === 'enrollment') context.section.find('.prisma-personal-control').first().trigger('focus');
            }).fail(editorReadFailed);
    }
    function markModalPersonalSaveReview(context, xhr, uncertain) {
        // Both metadata writers can commit before the HTTP response is lost.
        // A conflict also invalidates the displayed snapshot. Require a fresh
        // read of this exact enrollment; never replay the previous POST.
        context.conflict = true;
        var diagnostic = errorMessage(xhr, '');
        context.saveNeedsReview = (uncertain ? 'Resultat de l’edició no confirmat.' : 'Les dades han canviat.') +
            (diagnostic ? ' ' + diagnostic : '') +
            (uncertain ? ' Torna a consultar la matrícula i verifica el resultat abans de repetir l’edició.'
                : ' Torna a consultar la matrícula abans d’editar-la.') +
            (uncertain && context.editToken ? ' Cal no reintentar sense revisar l’auditoria.' : '');
        context.saveReviewUncertain = uncertain;
        $('#prisma-personal-cancel').text('Torna a consultar');
        personalStatus(context.saveNeedsReview, true);
    }
    function personalDraftValue(field, control) {
        var value = String(control.val() || '');
        if (field.key !== 'data_reclamacio') return value;
        // A partially typed native date may report an empty string. Do not
        // mistake it for an explicit deletion or submit other edits with it.
        if (control[0] && control[0].validity && !control[0].validity.valid) return null;
        if (value === '') return '';
        var match = /^([0-9]{4}-[0-9]{2}-[0-9]{2})T([0-9]{2}:[0-9]{2})(?::([0-9]{2}))?$/.exec(value);
        return match ? match[1] + ' ' + match[2] + ':' + (match[3] || '00') : null;
    }
    function savePersonalEdit() {
        var context = personalEditor;
        if (!canEdit || !context || !personalContextCurrent(context) || personalSaveInFlight || context.conflict) return;
        if (context.termsDirty && context.termsDirty()) {
            personalStatus('Hi ha una proposta de pagament pendent. Revisa-la o descarta-la abans de desar les dades administratives.', true);
            return;
        }
        var changes = {}, invalidDate = false, longNote = false;
        context.fields.forEach(function (field) {
            var control = $('#prisma-personal-' + field.key);
            if (!control.length) return;
            var value = personalDraftValue(field, control);
            if (value === null) { invalidDate = true; return; }
            if (field.key === 'observacions_humanes' && Array.from(value).length > 4000) longNote = true;
            var previous = field.appendOnly || field.old === null ? '' : field.old;
            // Textarea normalizes line endings on display; do not overwrite
            // an unchanged historical value merely because of CRLF.
            if (field.multiline) previous = previous.replace(/\r\n?/g, '\n');
            if (value !== previous) changes[field.key] = {old: field.old, value: value};
        });
        if (longNote) {
            personalStatus('Les observacions humanes admeten com a màxim 4.000 caràcters.', true);
            $('#prisma-personal-observacions_humanes').trigger('focus');
            return;
        }
        if (invalidDate) {
            personalStatus('Revisa la data i hora de reclamació abans de desar.', true);
            return;
        }
        if (context.scope !== 'payment' && (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim())) {
            personalStatus('Desa o cancel·la l’observació general abans d’actualitzar la fitxa.', true);
            return;
        }
        if (!Object.keys(changes).length) {
            personalStatus('No hi ha canvis per desar.', false);
            return;
        }
        if (context.scope === 'enrollment' && context.editToken &&
            Object.prototype.hasOwnProperty.call(changes, 'certificat_resultat') && Object.keys(changes).length !== 1) {
            personalStatus('Desa la correcció del resultat acadèmic separadament de les altres dades.', true);
            return;
        }
        personalSaveInFlight = true;
        // An acknowledged administrative save replaces this entire tab.
        // Freeze only previously enabled proposal controls until the reply.
        var proposalControls = context.scope === 'payment' &&
            context.section.find('.v3-proposal :input:enabled').prop('disabled', true);
        $('#prisma-personal-save, #prisma-personal-cancel, .prisma-personal-control').prop('disabled', true);
        personalStatus('Desant les dades…', false);
        var payload = {scope: context.scope, id: context.id, dni: context.dni, changes: changes};
        if (context.scope === 'enrollment' && context.editToken) payload.edit_token = context.editToken;
        write('personal_save', payload)
            .done(function (response) {
                if (!personalContextCurrent(context)) return;
                if (!response || response.ok !== true) {
                    markModalPersonalSaveReview(context, null, true);
                    return;
                }
                if (context.scope === 'enrollment' || context.scope === 'payment') {
                    // Acknowledged POST: release only this completed mutation, then
                    // read the exact same enrollment and tab. Do not depend on the
                    // general profile's normal/recovery row DOM to reopen it.
                    personalSaveInFlight = false;
                    var tab = context.scope === 'payment' ? 'payment' : (context.infoTab === '2' ? 'enrollment' : 'identity');
                    var receipt = {text:context.scope === 'payment' ? 'Dades administratives de pagament desades correctament.'
                        : 'Dades de la matrícula desades correctament.',review:false};
                    clearPersonalEditor();
                    refreshOnClose = true;
                    openAcademicDetail(context.id, false, tab, receipt);
                } else {
                    clearPersonalEditor();
                    showStudent(context.dni, undefined, 'Dades personals desades correctament.', null);
                }
            }).fail(function (xhr) {
                if (!personalContextCurrent(context)) return;
                if (xhr && xhr.status === 409) return markModalPersonalSaveReview(context, xhr, false);
                // A proxy failure, timeout or malformed JSON is not proof of rejection.
                if (!xhr || [400,401,403,404,422].indexOf(xhr.status) === -1) {
                    return markModalPersonalSaveReview(context, xhr, true);
                }
                personalStatus(errorMessage(xhr, 'No s’han pogut desar les dades.'), true);
                if (xhr && xhr.status === 409) context.conflict = true;
            }).always(function () {
                personalSaveInFlight = false;
                if (personalContextCurrent(context)) {
                    $('#prisma-personal-save').prop('disabled', !!context.conflict);
                    $('#prisma-personal-cancel').prop('disabled', false);
                    $('.prisma-personal-control').prop('disabled', !!context.saveNeedsReview);
                    if (proposalControls && !context.saveNeedsReview) proposalControls.prop('disabled', false);
                    if (context.saveNeedsReview) context.section.find('.v3-proposal input, .v3-proposal textarea, .v3-proposal button').prop('disabled', true);
                }
                enableVisibleEditors();
            });
    }
    function academicModal() {
        return $('#prisma-modal-academic-enrollment');
    }
    function invalidateAcademicDetail() {
        if (personalEditor && personalEditor.scope !== 'general') clearPersonalEditor();
        academicEnrollmentId = '';
        academicDetailVersion += 1;
        cancelPending(academicDetailRequest);
        academicDetailRequest = null;
        cancelPending(campusRequest);
        campusRequest = null;
        cancelPending(economicRequest);
        economicRequest = null;
        releaseEnrollmentInvoicePreview();
        cancelPending(walletRequest);
        walletRequest = null;
        cancelPaymentBalanceReads(academicModal().find('.modal-body'));
        academicModal().removeClass('cc9-modal').find('.modal-body').removeClass('v12-kind-view')
            .removeData('v12-payment-generation').removeData('v12-payment-proof').removeData('v12-payment-error').empty();
        $('#prisma-academic-context').text('').removeAttr('title');
    }
    function closeAcademicDetail() {
        invalidateAcademicDetail();
        if (!academicDetailActive) return;
        academicDetailActive = false;
        var $modal = academicModal();
        if ($modal.length && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
        }
    }
    function openAcademicDetail(id, kindOnly, initial, receipt, cancellationOnly) {
        function showKindNavigation(body) {
            if (!kindOnly) return;
            body.append($('<button type="button" class="btn btn-outline-primary mt-2"></button>')
                .text('Consulta la matrícula seleccionada').on('click',function(){
                    if(academicDetailActive && version===academicDetailVersion && navigation===navigationVersion && currentDni===dni)
                        openAcademicDetail(id,false,'payment');
                }));
        }
        function showReceipt(body) {
            if (!receipt) return;
            $('<p role="status" class="alert info-operation-receipt"></p>').addClass(receipt.review ? 'alert-warning' : 'alert-success')
                .text(receipt.text).prependTo(body);
        }
        function showReadFailure(message) {
            $body.empty().append($('<p class="alert alert-danger" role="alert"></p>').text(message));
            $body.append($('<button type="button" class="btn btn-outline-primary mt-3"></button>')
                .text('Torna-ho a provar').on('click',function(){
                    if(academicDetailActive && version===academicDetailVersion && navigation===navigationVersion && currentDni===dni)
                        openAcademicDetail(id,kindOnly,initial,receipt,cancellationOnly);
                }));
            showKindNavigation($body);
            showReceipt($body);
        }
        // A successful HTTP status alone does not establish a complete enrollment response.
        function validEnrollmentResponse(html, enrollmentId) {
            return typeof html === 'string' &&
                html.trim().endsWith('<!--info-enrollment-' + String(enrollmentId) + '-end-->');
        }
        if (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim()) {
            notice('Desa o cancel·la l’observació general abans d’obrir la matrícula.', true);
            return;
        }
        if (personalEditor || (personalSaveInFlight && initial !== 'payment')) {
            personalStatus('Desa o cancel·la l’edició abans de continuar.', true);
            return;
        }
        if (modalMutationInFlight) return;
        if (!currentDni || (cancellationOnly && (!canEdit || personalSaveInFlight))) return;
        var $modal = academicModal();
        if (!$modal.length || !window.bootstrap || !window.bootstrap.Modal) {
            notice('La finestra d’informació no està disponible.', true);
            return;
        }
        clearPersonalEditor();
        invalidateAcademicDetail();
        // A type summary is read-only and cannot open the personal editor.
        academicEnrollmentId = (kindOnly || cancellationOnly) ? '' : id;
        // The general profile is the latest enrollment's identity and can differ
        // from the exact selected historical enrollment. Never label this modal
        // with that name while waiting for the authenticated enrollment fragment.
        $('#prisma-academic-context').text('Matrícula '+id).attr('title','Matrícula '+id);
        $('#prisma-academic-title').text(cancellationOnly ? 'Donar de baixa la inscripció' :
            (kindOnly ? 'Informació del tipus d’inscripció' : 'Consulta informació'));
        var version = academicDetailVersion;
        var navigation = navigationVersion;
        var dni = currentDni;
        var $body = $modal.find('.modal-body');
        // Restore the original WEB classification before any fresh evidence
        // request; a failure or changed relation must not leave a verified badge.
        if (kindOnly) {
            var $priorKind = $('#resultats-cerca .prisma-enrollment-kind[id="enrollment-kind-' + id + '"]');
            var priorTitle = $priorKind.attr('data-gift-original-title');
            if (priorTitle) {
                var wasIndividual = $priorKind.attr('data-gift-original-individual') === '1';
                $priorKind.attr('title', priorTitle).attr('aria-label', priorTitle + ': consulta la informació');
                if (wasIndividual) {
                    $priorKind.removeClass('lightGreen').addClass('lightBlue');
                    $priorKind.attr('data-v12-kind','Individual');
                    setV12OutlineIcon($priorKind,'User');
                }
                $priorKind.removeAttr('data-gift-original-title').removeAttr('data-gift-original-individual');
            }
        }
        $body.text('Carregant la informació de la matrícula…');
        academicDetailActive = true;
        window.bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        academicDetailRequest = read(cancellationOnly ? 'cancellation_context' :
            (kindOnly ? 'enrollment_kind' : 'enrollment_academic'), { id: id, dni: dni })
            .done(function (html) {
                if (!academicDetailActive || version !== academicDetailVersion ||
                    navigation !== navigationVersion || currentDni !== dni) return;
                if (!kindOnly && !cancellationOnly && !validEnrollmentResponse(html,id)) {
                    showReadFailure('No s’ha rebut la informació completa de la matrícula. Torna a provar-ho.');
                    return;
                }
                $body.html(html);
                if(cancellationOnly) {
                    const heading=$body.find('.pr-baixa[data-baixa-heading]');
                    // The authenticated enrollment fragment supplies the name;
                    // a stale search header is not the selected enrollment.
                    if(heading.length===1) $('#prisma-academic-context').text(heading.attr('data-baixa-heading')||'Matrícula '+id);
                }
                $body.toggleClass('v12-kind-view',!!kindOnly);
                showKindNavigation($body);
                if (!kindOnly && !cancellationOnly) {
                    if (!academicTabs($body, initial)) {
                        showReadFailure('No s’han pogut preparar les quatre pestanyes de la matrícula. Torna a provar-ho.');
                        return;
                    }
                    var current = function () {
                        return academicDetailActive && version === academicDetailVersion &&
                            navigation === navigationVersion && currentDni === dni && String(academicEnrollmentId) === String(id);
                    };
                    function offerReload(region, tab, label) {
                        $('<button type="button" class="btn btn-outline-primary mt-2"></button>').text(label)
                            .on('click', function () {
                                if (!current() || !region[0].isConnected || mutationBusy()) return;
                                if (payerWithdrawalActive($body)) return;
                                if (personalEditor) {
                                    personalStatus('Desa o cancel·la l’edició abans de tornar a carregar la matrícula.', true);
                                    return;
                                }
                                openAcademicDetail(id, false, tab);
                            }).appendTo(region);
                    }
                    var campus=$body.find('[data-campus-fingerprint]');
                    if (campus.length===1) {
                        // Retain only the four disabled controls supplied by the pending WEB fragment.
                        // A failed refresh must neither hide the mock-up's access slots nor retain old links.
                        var pendingCampusLinks=campus.children('[data-info-campus-links="1"]');
                        var disabledCampusLinks=pendingCampusLinks.length===1 &&
                            pendingCampusLinks.children().length===4 &&
                            pendingCampusLinks.children('button:disabled').length===4 &&
                            !pendingCampusLinks.find('a').length ? pendingCampusLinks.clone() : $();
                        function resetCampusLinks(message) {
                            campus.empty().append(disabledCampusLinks.clone(),
                                $('<p role="status" class="small text-muted mb-0"></p>').text(message));
                        }
                        function loadCampus() {
                            if (!current()) return;
                            resetCampusLinks('Carregant els accessos de Moodle…');
                            campus.attr('aria-busy','true');
                            var req=read('enrollment_campus',{id:id,dni:dni,fingerprint:campus.attr('data-campus-fingerprint')},true);
                            campusRequest=req;
                            function retry() {
                                if (!current() || campusRequest!==req) return;
                                $('<button type="button" class="btn btn-outline-primary btn-sm v12-retry-campus mt-2">Torna a consultar Moodle</button>')
                                    .one('click',loadCampus).appendTo(campus);
                            }
                            function campusFailure() {
                                resetCampusLinks('No s’han pogut verificar els accessos de Moodle. Les dades de la matrícula continuen disponibles.');
                                retry();
                            }
                            function validCampusResponse(html) {
                                if (typeof html !== 'string' || !html.trim().startsWith('<div data-info-campus-links="1"') ||
                                    !html.trim().endsWith('<!--info-campus-end-->')) return false;
                                // The boundary markers alone also accept an empty or truncated group.
                                // Inspect the detached fragment before replacing the four safe slots.
                                var template = document.createElement('template');
                                template.innerHTML = html.trim();
                                var root = template.content;
                                var wrappers = root.querySelectorAll('[data-info-campus-links]');
                                if (wrappers.length !== 1 || root.firstElementChild !== wrappers[0] ||
                                    wrappers[0].tagName !== 'DIV' || wrappers[0].getAttribute('data-info-campus-links') !== '1' ||
                                    root.children.length > 2 || (root.children.length === 2 && root.children[1].tagName !== 'P')) return false;
                                var slots = Array.from(wrappers[0].children);
                                // These are the existing labels and routes of IntranetEnrollmentCourseNavigation.
                                // No URL or user/course identifier is constructed by this client.
                                var labels = ['Usuaris inscrits al Moodle', 'Qualificacions de l’alumne',
                                    'Participacions de l’alumne', 'Accés al curs del Moodle'];
                                var paths = ['/user/index.php', '/course/user.php', '/report/outline/user.php', '/course/view.php'];
                                if (slots.length !== labels.length || root.querySelectorAll('a,button').length !== slots.length) return false;
                                if (!slots.every(function (slot, index) {
                                    if (slot.getAttribute('aria-label') !== labels[index]) return false;
                                    if (slot.tagName === 'BUTTON') return slot.disabled && slot.getAttribute('type') === 'button' && slot.getAttribute('aria-disabled') === 'true';
                                    return slot.tagName === 'A' && (slot.getAttribute('href') || '').startsWith('https://campus.prisma.cat' + paths[index] + '?') &&
                                        slot.getAttribute('target') === '_blank' && (slot.getAttribute('rel') || '').split(/\s+/).includes('noopener');
                                })) return false;
                                // Course-wide and personal accesses are returned in pairs; personal links
                                // cannot be credited if the course-wide pair is not available.
                                var enabled = slots.map(function (slot) { return slot.tagName === 'A'; });
                                return enabled[0] === enabled[3] && enabled[1] === enabled[2] && (!enabled[1] || enabled[0]);
                            }
                            req.done(function (links) {
                                if (!current() || campusRequest!==req) return;
                                if (!validCampusResponse(links)) {
                                    campusFailure();
                                    return;
                                }
                                campus.html(links);
                                if (campus.find('[data-campus-retry]').length) retry();
                            }).fail(function (_, reason) {
                                if (!current() || campusRequest!==req || reason==='abort') return;
                                if (_ && _.status === 409) {
                                    resetCampusLinks('La matrícula ha canviat. Actualitza les dades abans de consultar Moodle.');
                                    offerReload(campus, undefined, 'Actualitza la matrícula');
                                    return;
                                }
                                campusFailure();
                            }).always(function () {
                                if (campusRequest===req) { campus.removeAttr('aria-busy'); campusRequest=null; }
                            });
                        }
                        loadCampus();
                    }
                    var paymentContext = $body.find('#prisma-academic-payment, #prisma-academic-payment-pending');
                    if (paymentContext.length === 1 && (paymentContext.is('#prisma-academic-payment-pending') ||
                        paymentContext.attr('data-info-payment-unavailable') === '1')) {
                        offerReload(paymentContext, 'payment', 'Torna a consultar el pagament');
                    }
                    var enrollmentContext = $body.find('#prisma-academic-enrollment .info-discount');
                    if (paymentContext.length === 1 && window.Uc002LegacyModalReadOnly &&
                        typeof window.Uc002LegacyModalReadOnly.mountContext === 'function') {
                        window.Uc002LegacyModalReadOnly.mountContext(paymentContext[0], id, current);
                    }
                    if (enrollmentContext.length === 1 && window.PrismaDiscountSummary &&
                        typeof window.PrismaDiscountSummary.mountContext === 'function') {
                        window.PrismaDiscountSummary.mountContext(enrollmentContext[0], id, current);
                    } else if (enrollmentContext.length === 1 && $('meta[name="csrf-token-uc116-discount-summary"]').length) {
                        enrollmentContext.attr('role','status').text('El servei de consulta del descompte no s’ha carregat. Torna a carregar la pàgina.');
                    }
                }
                showReceipt($body);
                // #2007: the original row can hide the change icon after withdrawal.
                // Reuse the same authenticated context reader from Información.
                if (!kindOnly && !cancellationOnly && canEdit) {
                    const $change=$('<button>', {type:'button', 'class':'btn btn-outline-secondary btn-sm mb-3'});
                    $change.text('Consultar canvi de curs o edició').on('click',function () {
                        if (academicDetailActive && version===academicDetailVersion &&
                            navigation===navigationVersion && currentDni===dni) openCourseChangeContext(id);
                    });
                    $body.find('#prisma-academic-course').append($change);
                }
                if (!canEdit) $body.find('[data-resume-baixa]').remove();
                if (!kindOnly && !cancellationOnly && canEdit) {
                    // A blocked attempt must not consume the recovery action. A
                    // successful navigation replaces this fragment immediately.
                    $body.find('[data-resume-baixa]').on('click',function () {
                        if (!current() || !canEdit || payerWithdrawalActive($body) ||
                            $body.find('.payer-v2,.v3-money').length) return;
                        if (personalEditor) {
                            personalStatus(personalEditor.saveNeedsReview ||
                                'Desa o cancel·la l’edició abans de recuperar la baixa.', true);
                            return;
                        }
                        if (mutationBusy()) return;
                        openAcademicDetail(id,false,undefined,undefined,true);
                    });
                }
                if (cancellationOnly && $body.find('.pr-baixa').length && $('meta[name="prisma-refund-summary"]').length) {
                    // Keep the cancellation scope separate from the editable academic tabs.
                    const cases = $('<details class="pr-baixa-cases my-3"><summary>Gestió de devolucions</summary></details>');
                    $('<div class="v3-refund-panel"></div>').attr('data-baixa-id', String(id)).appendTo(cases);
                    $body.find('.pr-baixa').after(cases);
                    renderRefunds();
                    if (!refundRequest) loadRefunds();
                }
                if (cancellationOnly) {
                    $body.find('.pr-baixa').on('click', '[data-baixa-review]', function () {
                        if (!academicDetailActive || version !== academicDetailVersion || navigation !== navigationVersion
                            || currentDni !== dni || !canEdit || !navigationAllowed()) return;
                        if (this.dataset.baixaReview === 'money') openAcademicDetail(id,false,'money');
                        if (this.dataset.baixaReview === 'invoice') openEnrollmentInvoices(id);
                    });
                }
                if (cancellationOnly && window.PrismaBaixa) window.PrismaBaixa.init($body[0], function (action, payload) {
                    if (!academicDetailActive || version !== academicDetailVersion || navigation !== navigationVersion ||
                        currentDni !== dni || !canEdit || personalSaveInFlight) return null;
                    if (modalMutationInFlight) return null;
                    var cmd = trackModalMutation(write('cancellation_command', {id:String(id), dni:dni, action:action, payload:payload}));
                    cmd.done(function (reply) {
                        if (academicDetailActive && version === academicDetailVersion && navigation === navigationVersion &&
                            currentDni === dni && reply && reply.ok === true &&
                            ['COMPLETE','MOODLE_REVIEW','APPROVED','REVIEW','READY','BLOCKING_PAY','APPLYING','ACADEMIC','FINALIZING'].includes(reply.phase)) {
                            const panel = $body.find('.pr-baixa-cases [data-baixa-id]');
                            panel.removeAttr('data-baixa-reference data-baixa-phase');
                            const reference = withdrawalCaseReference(reply);
                            if (reference) {
                                panel.attr('data-baixa-reference', reference).attr('data-baixa-phase', reply.phase);
                                if (reply.phase !== 'REVIEW') panel.closest('details').prop('open',true);
                            }
                            refreshOnClose = true;
                            reloadRefunds();
                        }
                    });
                    return cmd;
                });
                // An authenticated, scoped result can upgrade a legacy
                // individual icon. WEB-only is not equivalent to SIF consumption.
                if (kindOnly) {
                    var verifiedGift = $body.find('.prisma-gift-consumed-verified').length === 1;
                    var webOnlyGift = $body.find('.prisma-gift-web-only').length === 1;
                    if (verifiedGift !== webOnlyGift) {
                        var $kind = $('#resultats-cerca .prisma-enrollment-kind[id="enrollment-kind-' + id + '"]');
                        $kind.attr('data-gift-original-title', $kind.attr('title') || 'Tipus WEB pendent de contrast');
                        $kind.attr('data-gift-original-individual', $kind.hasClass('lightBlue') ? '1' : '0');
                        var giftTitle = verifiedGift ? 'Inscripció REGAL verificada al SIF'
                            : 'Inscripció REGAL amb vincle WEB verificat (sense dret SIF localitzat)';
                        if (verifiedGift) $kind.removeClass('lightBlue').addClass('lightGreen');
                        $kind.attr('title', giftTitle)
                            .attr('aria-label', giftTitle + ': consulta la informació');
                        $kind.attr('data-v12-kind','REGAL');
                        setV12OutlineIcon($kind,'Gift');
                    }
                }
                enableVisibleEditors();
            }).fail(function (xhr, status) {
                if (status === 'abort' || !academicDetailActive || version !== academicDetailVersion ||
                    navigation !== navigationVersion || currentDni !== dni) return;
                showReadFailure(errorMessage(xhr, 'No s’ha pogut carregar la informació de la matrícula.'));
            });
    }
    // #2007: reuse the shared academic modal and its navigation/abort lifecycle.
    // Only server evidence is displayed. The old mutation handlers are absent.
    function openCourseChangeContext(id, refundCaseId) {
        if (!canEdit || !currentDni || mutationBusy() || personalEditor) return;
        if (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim()) {
            notice('Desa o cancel·la l’observació general abans de continuar.', true);
            return;
        }
        var $modal = academicModal();
        if ($modal.find('.payer-v2, .v3-money').length) {
            personalStatus('Tanca la gestió del pagador o la consulta de moviments abans de canviar de curs.', true);
            return;
        }
        if (!$modal.length || !window.bootstrap || !window.bootstrap.Modal) {
            notice('La finestra de canvi no està disponible.', true);
            return;
        }
        clearPersonalEditor();
        invalidateAcademicDetail();
        var version = academicDetailVersion;
        var navigation = navigationVersion;
        var dni = currentDni;
        var $body = $modal.find('.modal-body');
        function current() {
            return academicDetailActive && version === academicDetailVersion &&
                navigation === navigationVersion && dni === currentDni && canEdit;
        }
        function retryContext() {
            if (current()) openCourseChangeContext(id, refundCaseId);
        }
        function contextFailure(message) {
            var panel=$('<section class="cc9 cc-context-retry"></section>');
            panel.append($('<p class="alert alert-warning" role="status"></p>').text(message));
            panel.append($('<button type="button" class="btn btn-outline-primary">Torna a consultar les dades</button>')
                .on('click', retryContext));
            $body.empty().append(panel);
        }
        function downloadCourseChangePdf(pdf, control, status) {
            // Reuse the current Consulta alumne scope and the existing UC080
            // contextual authorizer. Nothing is downloaded by document ID alone.
            var live=function(){return current() && $body[0].contains(control);};
            if (!live() || control.disabled || !Number.isSafeInteger(pdf) || pdf<1 || pdf>2147483647 ||
                !$('meta[name="prisma-uc080-fiscal-pdf"]').length || !csrf) return;
            if(enrollmentInvoicePdfRequest) {
                status.textContent='Ja hi ha una descàrrega en curs. Torna-ho a provar quan acabi.';
                return;
            }
            releaseEnrollmentInvoicePreview();
            control.disabled=true;
            status.textContent='Carregant el PDF autoritzat…';
            var controller=new window.AbortController();
            enrollmentInvoicePdfRequest=controller;
            var timer=window.setTimeout(function(){controller.abort();},40000);
            window.fetch('/ajax/alumnes/sifDocument.php',{
                signal:controller.signal,method:'POST',credentials:'same-origin',
                headers:{'Content-Type':'application/json; charset=utf-8','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                body:JSON.stringify({document_id:pdf,enrollment_context:{id:String(id),dni:dni,channel:'UC042',offset:0}})
            }).then(function(response){
                if (!response.ok || !/^application\/pdf(?:;|$)/i.test(response.headers.get('Content-Type')||''))
                    throw new Error('PDF no disponible');
                return response.blob();
            }).then(function(blob){
                if (!live() || controller.signal.aborted || enrollmentInvoicePdfRequest!==controller) return;
                var url=window.URL.createObjectURL(blob);
                try {
                    var link=document.createElement('a');
                    link.href=url;link.download='factura-'+pdf+'.pdf';
                    document.body.appendChild(link);
                    try {link.click();} finally {link.remove();}
                    status.textContent='PDF autoritzat disponible per descarregar.';
                } finally {window.setTimeout(function(){window.URL.revokeObjectURL(url);},15000);}
            }).catch(function(){
                if(live()&&enrollmentInvoicePdfRequest===controller) status.textContent='No s’ha pogut obtenir el PDF autoritzat.';
            }).finally(function(){
                window.clearTimeout(timer);
                if(enrollmentInvoicePdfRequest===controller) enrollmentInvoicePdfRequest=null;
                if(live()) control.disabled=false;
            });
        }
        function line($parent, label, value) {
            var $p = $('<p>', {'class': 'mb-1'});
            $p.append($('<strong>').text(label + ': '));
            $p.append(document.createTextNode(value == null || value === '' ? '—' : String(value)));
            $parent.append($p);
        }
        function editionText(edition) {
            return [edition.year, edition.month, edition.course].join(' · ');
        }
        function showEconomicEvidence($parent, evidence) {
            $parent.append($('<h4>', {'class':'h6 mt-3'}).text('Factures i assignacions del SIF'));
            if (!evidence || evidence.status !== 'DOCUMENTS_ONLY' || !Array.isArray(evidence.rows)) {
                line($parent, 'Revisió necessària', 'No s’ha pogut acreditar la informació econòmica. No es pot assumir que no hi hagi factures o cobraments.');
                return;
            }
            var $table = $('<table>', {'class':'table table-sm table-striped align-middle'});
            var $head = $('<tr>');
            ['Factura', 'Relació', 'Total document', 'Assignacions confirmades'].forEach(function (name) {
                $head.append($('<th>', {scope:'col'}).text(name));
            });
            var $rows = $('<tbody>');
            $table.append($('<thead>').append($head), $rows);
            function money(value) { return value == null ? 'Per revisar' : value.replace('.', ',') + ' €'; }
            evidence.rows.forEach(function (doc) {
                var labels = [doc.number || 'Sense número', doc.type];
                if (doc.historical) labels.push('Històrica');
                if (doc.before_payment) labels.push('Emesa abans del cobrament');
                var relation = doc.direct ? 'Matrícula' : 'Relacionada';
                if (doc.corrects.length) relation += ' · Rectifica ' + doc.corrects.join(', ');
                var $movements = $('<td>');
                var names = {CHARGE:'Cobrament', REFUND:'Devolució', COMPENSATION:'Compensació'};
                doc.allocations.forEach(function (entry) {
                    $movements.append($('<div>').text(names[entry.type] + ' · ' + money(entry.amount)));
                });
                if (!doc.allocations.length) $movements.text('Sense assignacions confirmades visibles');
                $rows.append($('<tr>').append($('<td>').text(labels.filter(Boolean).join(' · ')),
                    $('<td>').text(relation), $('<td>').text(money(doc.total)), $movements));
            });
            $parent.append($('<div>', {'class':'table-responsive'}).append($table));
            $parent.append($('<p>', {'class':'small text-muted'}).text('Imports de la factura sencera. Pot incloure altres matrícules. Cal verificar la cobertura fiscal, el titular i la procedència dels diners abans del canvi.'));
            if (evidence.incomplete) line($parent, 'Revisió necessària', 'Hi ha relacions o imports incomplets o moviments sense confirmar.');
        }
        function showSource($parent, source) {
            $parent.empty();
            line($parent, 'Matrícula', source.id);
            line($parent, 'Edició origen', editionText(source));
            line($parent, 'Grup', source.group);
            line($parent, 'Estat WEB', source.state);
            line($parent, 'Tipus WEB', source.kind);
            line($parent, 'A pagar (projecció WEB)', source.legacy_projection.a_pagar);
            line($parent, 'Pagat (projecció WEB)', source.legacy_projection.pagament);
            var projection = source.legacy_projection;
            line($parent, 'Fraccionament WEB', projection.split == null ? 'Per revisar' :
                (projection.split ? 'Sí · FRACCIO ' + (projection.fraction || 'per revisar') : 'No'));
            line($parent, 'IDPAG', source.shared_idpag ? 'Compartit · cal revisar el conjunt' :
                (source.idpag_present ? 'Present · cal revisar els enllaços' : 'Sense identificador positiu'));
            var academic = source.academic_review || {};
            line($parent, 'Moodle d’origen', academic.course_access === 'CHECK_MOODLE'
                ? 'Cal comprovar la baixa de l’aula del curs' : academic.course_access === 'NO_COURSE_WITHDRAWAL'
                ? 'L’estat original no preveu baixa de l’aula del curs' : 'Estat per revisar');
            line($parent, 'Aula oberta (WEB)', academic.open_classroom == null ? 'Per revisar' :
                (academic.open_classroom ? 'Cal comprovar l’accés a Moodle' : 'Sense marca d’accés'));
            showEconomicEvidence($parent, source.economic_evidence);
            var ctx = source.original_context;
            if (ctx) {
                line($parent, 'Data d’inscripció', ctx.enrolled_at);
                line($parent, 'Dies des de l’inici (o fins a la baixa)', ctx.days_elapsed);
                line($parent, 'Observacions originals', ctx.observations);
                if (ctx.cancellation_reason) line($parent, 'Motiu de baixa', ctx.cancellation_reason);
                if (ctx.legacy_debtor_alert) $parent.append($('<p>', {'class':'alert alert-danger mt-2'}).text('DEUTOR! El circuit original exigeix pagar abans del canvi. Cal contrastar el deute amb el SIF.'));
                if (ctx.certificate_present) $parent.append($('<p>', {'class':'alert alert-warning mt-2'}).text('Hi ha un certificat registrat. Revisa’l abans de canviar el curs.'));
                $parent.append($('<h4>', {'class':'h6 mt-3'}).text('Històric de canvis i baixes'));
                if (ctx.history_status !== 'LEGACY_MATCH_ONLY') $parent.append($('<p>', {'class':'small text-muted'}).text('Relació històrica incompleta o no verificada; no es dedueix el número de canvis autoritzats.'));
                if (Array.isArray(ctx.history) && ctx.history.length) {
                    var $table = $('<table>', {'class':'table table-striped table-sm align-middle'});
                    var $header = $('<tr>');
                    ['Any','Mes','Data insc.','Dies','Pagat WEB','Data pagament','Observacions','Motiu'].forEach(function (name) { $header.append($('<th>', {scope:'col'}).text(name)); });
                    $table.append($('<thead>').append($header));
                    var $rows = $('<tbody>');
                    ctx.history.forEach(function (entry) {
                        var $row = $('<tr>');
                        ['year','month','enrolled_at','days','paid_projection','payment_date','observations','reason'].forEach(function (key) {
                            $row.append($('<td>').text(entry[key] == null || entry[key] === '' ? '—' : String(entry[key])));
                        });
                        $rows.append($row);
                    });
                    $table.append($rows);
                    $parent.append($('<div>', {'class':'table-responsive'}).append($table));
                } else if (ctx.history_status === 'LEGACY_MATCH_ONLY') $parent.append($('<p>', {'class':'small text-muted'}).text('No consten coincidències a l’històric original.'));
                $parent.append($('<p>', {'class':'small text-muted'}).text('Històric WEB, no equival a les relacions ni a la cobertura fiscal actual del SIF.'));
            }
            if (source.shared_idpag || source.gift_relation || source.kind !== 'I') {
                $parent.append($('<p>', {'class':'alert alert-warning mt-2'}).text(
                    'Compra vinculada o no individual: cal revisar tota la família i els drets associats. No es calcula un canvi individual.'));
            }
        }
        $modal.addClass('cc9-modal');
        setEnrollmentModalContext(id);
        $('#prisma-academic-title').text('Canvi de curs');
        $body.text('Carregant les dades del canvi…');
        academicDetailActive = true;
        window.bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        var contextPayload = {id:id, dni:dni};
        if (refundCaseId) contextPayload.refund_case_id = refundCaseId;
        academicDetailRequest = read('course_change_context', contextPayload)
            .done(function (data) {
                if (!current()) return;
                if (!data || data.status !== 'NOT_AUTHORIZED' || !data.source ||
                    String(data.source.id) !== id || !Array.isArray(data.catalog) ||
                    (refundCaseId && data.source.pending_refund_case?.case_id !== refundCaseId)) {
                    contextFailure('No s’ha pogut verificar el context del canvi.');
                    return;
                }
                $body.empty();
                if (window.PrismaCourseChange) {
                    $modal.addClass('cc9-modal');
                    $('#prisma-academic-title').text('Canvi de curs');
                    window.PrismaCourseChange.mount($body[0], data, current, function (target, draft) {
                        cancelPending(academicDetailRequest);
                        var payload = {id:id, dni:dni, target:target};
                        if (refundCaseId) payload.refund_case_id = refundCaseId;
                        if (draft) payload.draft = draft;
                        academicDetailRequest = read(draft ? 'course_change_preview' : 'course_change_target', payload);
                        return academicDetailRequest;
                    }, function (node, source) { showSource($(node), source); }, function(action,payload) {
                        return write('course_change_command',{id:id,dni:dni,action:action,payload:payload});
                    }, function() {
                        window.bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
                        showStudent(dni,undefined,'Canvi de curs completat.');
                    }, {retry:retryContext,pdf:$('meta[name="prisma-uc080-fiscal-pdf"]').length&&csrf
                        ?downloadCourseChangePdf:null});
                    var item=data.withdrawal_source;
                    if (data.source.state==='X'&&withdrawalSourceEligible(item)&&String(item.id)===id&&
                        (!refundCaseId||refundCaseId===item.case_id)&&!data.source.context_unavailable&&
                        (!data.confirmation||['NONE','UNAVAILABLE'].includes(data.confirmation.status))) {
                        var transfer=$('<section class="cc9 cc-withdrawal"></section>').prependTo($body);
                        $('<h3></h3>').text('Traspàs de la reserva a una matrícula existent').appendTo(transfer);
                        $('<p></p>').text('Tria una matrícula pendent i revisa els imports. Aquesta operació no crea una inscripció ni modifica el preu del destí.').appendTo(transfer);
                        renderWithdrawalTransfer(transfer,item,null,{current:current,finish:function(){
                            if(!current())return;
                            cancelPending(academicDetailRequest);
                            $body.empty().append($('<p class="alert alert-info" role="status"></p>').text(
                                'Traspàs registrat al SIF. Actualització WEB pendent. Consulta l’expedient original abans de fer cap altre traspàs.'));
                        }});
                    }
                    return;
                }
                // Do not fall back to the old client-side financial estimate.
                // The current modal must be present; server evidence stays readable.
                showSource($body, data.source);
                $body.prepend($('<p class="alert alert-warning" role="status"></p>')
                    .text('El modal de canvi no està disponible. Torna a carregar la pàgina. No es pot preparar ni confirmar cap canvi.'));
            }).fail(function (xhr, status) {
                if (status === 'abort' || !current()) return;
                contextFailure(errorMessage(xhr, 'No s’ha pogut recuperar el context del canvi.'));
            });
    }
    function cancelPending(pending) {
        if (pending && pending.readyState !== 4) pending.abort();
    }
    function nextNavigation() {
        navigationVersion += 1;
        invalidateRowWallets();
        pendingCourseChange = null;
        refreshOnClose = false;
        $(document).trigger('prisma:alumne:invalidated');
        clearPersonalEditor();
        cancelPending(searchRequest);
        cancelPending(viewRequest);
        cancelPending(notesRequest);
        notesRequest = null;
        noteReadPending = noteReadFailed = noteUncertain = noteReadOnly = false;
        return navigationVersion;
    }
    function clearSelectedHash() {
        // Prevent a stale /#/DNI deep-link from restoring another student after refresh.
        if (window.location.hash) {
            history.replaceState(null, '', window.location.pathname + window.location.search);
        }
    }
    function clearStudentView() {
        if (invoiceLinkObserver) { invoiceLinkObserver.disconnect(); invoiceLinkObserver=null; }
        cancelPending(refundRequest);
        refundRequest = null;
        refundSummary = null;
        // Never leave the previous student's actionable DOM or certificate
        // preview active after switching to another student.
        closeAcademicDetail();
        certificateInstanceVersion += 1;
        certificatePreviewVersion += 1;
        cancelPending(certificatePreviewRequest);
        if (certificate && certificate.previewObserver) certificate.previewObserver.disconnect();
        discardCertificatePdf(certificate);
        certificate = null;
        var certModal=certificateModal();
        if(certModal.length && window.bootstrap && window.bootstrap.Modal) window.bootstrap.Modal.getOrCreateInstance(certModal[0]).hide();
        $('#resultats-cerca').empty().hide();
    }
    function backToResults(root) {
        if (currentIds.length > 1) {
            root.prepend($('<button type="button" class="btn v12-back-to-results"></button>')
                .text('← Torna als ' + currentIds.length + ' resultats de la cerca'));
        }
    }
    // Keep recovery on the principal screen. Only a fresh authorized read
    // can restore actions; never render the previous student's HTML again.
    function viewReadFailed(kind, message) {
        var root = $('#resultats-cerca').empty().show();
        var panel = $('<section class="v12-view-recovery"></section>').appendTo(root);
        panel.append($('<h3></h3>').text(kind === 'student' ? 'Fitxa no disponible' : 'Llistat no disponible'));
        panel.append($('<button type="button" class="btn btn-outline-primary"></button>')
            .addClass(kind === 'student' ? 'v12-retry-profile' : 'v12-retry-results')
            .text(kind === 'student' ? 'Torna a consultar la fitxa' : 'Torna a consultar els resultats'));
        if (kind === 'student') backToResults(root);
        notice(message, true);
    }
    function selectableIdentity(value) {
        return typeof value === 'string' && value === value.trim() && /^[a-z0-9./ -]{1,32}$/i.test(value);
    }
    function verifiedListIds(requested, actual, reported) {
        if (typeof reported !== 'string' || !/^\d+$/.test(reported) ||
            Number(reported) !== actual.length || new Set(actual).size !== actual.length) return false;
        var allowed = new Set(requested);
        return actual.every(function (id) { return selectableIdentity(id) && allowed.has(id); });
    }
    // Inspect an inert fragment before making any student data or controls live.
    function parseReadHtml(html) {
        if (typeof html !== 'string' || !html.trim()) return null;
        var template = document.createElement('template');
        template.innerHTML = html;
        var fragment = template.content;
        return fragment && !fragment.querySelector('script,iframe,object,embed,form') ? fragment : null;
    }
    function noteState(scope) {
        if (!scope) return null;
        var lists = scope.querySelectorAll('.v12-note-list');
        if (lists.length !== 1) return null;
        var state = lists[0].getAttribute('data-v12-notes-state');
        return ['ready','limit','unavailable'].includes(state) ? state : null;
    }
    function profilePayload(html, dni) {
        var fragment = parseReadHtml(html);
        if (!fragment) return null;
        var primary = fragment.querySelectorAll('#dades-personals');
        var recovery = fragment.querySelectorAll('#prisma-recovered-profile');
        if (primary.length + recovery.length !== 1) return null;
        var readOnly = recovery.length === 1;
        var panel = readOnly ? recovery[0] : primary[0];
        var identity = panel.querySelectorAll(readOnly ? '#v12-recovered-dni' : '#dni-cercat');
        var anchors = panel.querySelectorAll('#id-cercat');
        var anchor = readOnly ? panel.getAttribute('data-v12-anchor-id') : (anchors.length === 1 ? anchors[0].textContent : '');
        if (identity.length !== 1 || identity[0].textContent !== dni ||
            !/^[1-9][0-9]{0,9}$/.test(anchor || '') || Number(anchor) > 2147483647) return null;
        var notes = fragment.querySelectorAll('#observacions-generals');
        return {readOnly:readOnly, notesState:notes.length === 1 ? noteState(notes[0]) : null};
    }
    function initializeProfileNotes(context) {
        noteReadOnly = context.readOnly;
        noteReadFailed = context.notesState !== 'ready';
        var section = $('#resultats-cerca #observacions-generals');
        if (context.notesState === null) {
            // Do not display a less restrictive legacy read as a verified journal.
            if (section.length !== 1) {
                section.remove();
                section = $('<section id="observacions-generals"></section>').appendTo($('#resultats-cerca'));
            }
            section.html('<p class="titol-apartat d-flex">Observacions generals</p>' +
                '<div class="v12-note-list w-100" data-v12-notes-state="unavailable">' +
                '<p class="v12-notes-status" role="status">No s’han pogut consultar les observacions.</p>' +
                '<button type="button" class="btn btn-outline-primary btn-sm v12-retry-notes">Torna a consultar</button></div>');
        }
        if (noteReadOnly || noteReadFailed) section.find('.afegir-observacio,.amagar-observacio').remove();
    }
    function matchesInfoResume(row, enrollmentId) {
        var id = String(enrollmentId);
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647 || row.disabled) return false;
        if (row.classList.contains('v12-scoped-info')) {
            return row.id === 'scope-info-' + id && row.getAttribute('data-enrollment-id') === id;
        }
        return row.classList.contains('cns-academic-enrollment') && row.id === 'info-academic-' + id;
    }
    function showStudent(dni, expectedVersion, successMessage, resume) {
        var selectedDni = String(dni || '').trim();
        if (!selectedDni) return;
        var sameStudent = !!successMessage && selectedDni === currentDni;
        var folded = [];
        var previousTop = 0, allVisible = false;
        if (sameStudent) {
            previousTop = window.scrollY;
            allVisible = $('#tots-cursos').is(':visible');
            $('#resultats-cerca .v3-fold[aria-expanded="false"]').each(function () {
                folded.push($(this).attr('aria-controls'));
            });
        }
        var version = expectedVersion === undefined ? nextNavigation() : expectedVersion;
        if (version !== navigationVersion) return;
        currentDni = selectedDni;
        if (resume && resume.courseChange) {
            pendingCourseChange = $.extend({}, resume.courseChange, {version:version, loaded:false});
        }
        cancelPending(notesRequest);
        clearStudentView();
        clearSelectedHash();
        notice('Carregant la informació de l’alumne…', false);
        viewRequest = read('student', { dni: selectedDni, cercaPer: searchLabel })
            .done(function (html) {
                if (version !== navigationVersion || currentDni !== selectedDni) return;
                var context = profilePayload(html, selectedDni);
                if (!context) {
                    pendingCourseChange = null;
                    viewReadFailed('student', 'No s’ha pogut verificar que la fitxa correspongui a l’alumne seleccionat. Torna a consultar-la.');
                    return;
                }
                $('#resultats-cerca').html(html).show();
                initializeProfileNotes(context);
                decorateStudent();
                backToResults($('#resultats-cerca'));
                loadRefunds();
                loadRowWallets();
                if (sameStudent) {
                    if (allVisible && !$('#tots-cursos').is(':visible')) $('#mostra-tots-registres').trigger('click');
                    $('#resultats-cerca .v3-fold').each(function () {
                        if (folded.indexOf($(this).attr('aria-controls')) !== -1) $(this).trigger('click');
                    });
                    window.scrollTo(0, previousTop);
                }
                // The native profile already renders its own search heading.
                // Avoid repeating it as a second status line above the card.
                notice(successMessage || '', !!(resume && resume.review));
                enableVisibleEditors();
                createNoteEditor(false);
                syncNoteControls();
                $(document).trigger('prisma:alumne:loaded', [selectedDni]);
                if (successMessage && resume && resume.id && $('#resultats-cerca').find('.cns-academic-enrollment, .v12-scoped-info').filter(function () {
                    return matchesInfoResume(this, resume.id);
                }).length) openAcademicDetail(resume.id, false, resume.tab, {text:successMessage,review:!!resume.review});
                if (pendingCourseChange && pendingCourseChange.version === version) {
                    pendingCourseChange.loaded = true;
                    maybeOpenPendingCourseChange();
                }
                if (window.location.hash !== '#/' + encodeURIComponent(selectedDni)) {
                    history.replaceState(null, '', '#/' + encodeURIComponent(selectedDni));
                }
            }).fail(function (xhr, status) {
                if (status === 'abort' || version !== navigationVersion) return;
                pendingCourseChange = null;
                viewReadFailed('student', errorMessage(xhr, 'No es pot carregar la fitxa de l’alumne.'));
            });
    }
    function showList(ids, order, asc, expectedVersion) {
        var version = expectedVersion === undefined ? nextNavigation() : expectedVersion;
        if (version !== navigationVersion) return;
        currentDni = '';
        currentIds = ids.slice();
        listOrder = order;
        listAscending = asc;
        clearStudentView();
        clearSelectedHash();
        notice('Carregant els resultats de la cerca…', false);
        viewRequest = readList(ids, order, asc).done(function (html) {
            if (version !== navigationVersion) return;
            $('#resultats-cerca').html(html).show();
            var table = $('#resultats-cerca .table-order');
            var actualIds = [];
            table.find('.seleccionar').each(function () { actualIds.push(this.id); });
            if (table.length !== 1 || !verifiedListIds(ids, actualIds, table.attr('data-v12-result-count'))) {
                viewReadFailed('list', 'No s’ha pogut verificar el llistat. Torna a consultar els resultats.');
                return;
            }
            currentIds = actualIds;
            if (!actualIds.length) {
                $('#resultats-cerca').empty().hide();
                notice('No hi ha resultats vigents. Torna a cercar.', false);
                return;
            }
            notice((actualIds.length === 1 ? '1 alumne trobat.' : actualIds.length + ' alumnes trobats.') +
                (actualIds.length < ids.length ? ' Alguns resultats han canviat des de la cerca.' : ''), false);
        }).fail(function (xhr, status) {
            if (status === 'abort' || version !== navigationVersion) return;
            viewReadFailed('list', errorMessage(xhr, 'No s’ha pogut carregar la llista.'));
        });
    }
    function search() {
        if (!navigationAllowed()) return;
        $('#consulta-alumne-search-warning').prop('hidden', true).text('');
        var filters = collectFilters();
        if (!Object.keys(filters).length) {
            nextNavigation();
            currentDni = '';
            currentIds = [];
            clearStudentView();
            clearSelectedHash();
            notice('Omple almenys un camp per fer la cerca.', true);
            return;
        }
        var version = nextNavigation();
        currentDni = '';
        currentIds = [];
        clearStudentView();
        clearSelectedHash();
        searchLabel = searchedText(filters);
        notice('Cercant alumnes…', false);
        searchRequest = read('search', { filters: filters })
            .done(function (response) {
                if (version !== navigationVersion) return;
                if (!response || !Array.isArray(response.ids) || response.ids.length > 2000 ||
                    new Set(response.ids).size !== response.ids.length || !response.ids.every(selectableIdentity) ||
                    (response.unselectable_identity_count !== undefined &&
                        (!Number.isSafeInteger(response.unselectable_identity_count) || response.unselectable_identity_count < 0))) {
                    notice('Resposta de cerca no vàlida. Torna-ho a provar.', true);
                    return;
                }
                var ids = response.ids;
                var warnings = [];
                if (response.identity_aliases_unavailable === true)
                    warnings.push('Algunes correccions acadèmiques de DNI o correu no s’han pogut verificar. Es mostren les coincidències històriques i les correccions verificades.');
                if (response.unselectable_identity_count > 0)
                    warnings.push((response.unselectable_identity_count === 1
                        ? 'Una referència històrica té un document identificatiu no admès. Cal revisar-la al WEB'
                        : response.unselectable_identity_count + ' referències històriques tenen un document identificatiu no admès. Cal revisar-les al WEB') + ' abans de consultar la fitxa.');
                if (warnings.length)
                    $('#consulta-alumne-search-warning').text('Resultat parcial: ' + warnings.join(' ')).prop('hidden', false);
                if (!ids.length) {
                    notice(warnings.length ? 'No hi ha coincidències consultables amb les dades verificades.' : 'No s’han trobat resultats.', warnings.length > 0);
                } else if (ids.length === 1) {
                    showStudent(ids[0], version);
                } else {
                    showList(ids, 'cog', 1, version);
                }
            }).fail(function (xhr, status) {
                if (status === 'abort' || version !== navigationVersion) return;
                notice(errorMessage(xhr, 'No s’ha pogut completar la cerca.'), true);
            });
    }
    function noteActionsBlocked() {
        return noteReadOnly || noteMutationInFlight || noteReadPending || noteReadFailed || noteUncertain;
    }
    function syncNoteControls() {
        var blocked=noteActionsBlocked() || !!personalEditor;
        var draft=String($('#consulta-alumne-note-text').val() || '').trim();
        $('#observacions-generals .afegir-observacio, #consulta-alumne-note-save').prop('disabled',blocked);
        $('#observacions-generals .amagar-observacio').prop('disabled',blocked || !!draft);
        $('#consulta-alumne-note-text').prop('readonly',noteMutationInFlight || noteUncertain || !!personalEditor);
        $('#consulta-alumne-note-cancel').prop('disabled',noteMutationInFlight || noteUncertain || !!personalEditor).toggle(!!draft);
        $('#observacions-generals .v12-retry-notes').prop('disabled',noteMutationInFlight || noteReadPending);
    }
    function uncertainNote(xhr, fallback) {
        noteUncertain=true;
        var section=$('#observacions-generals');
        section.find('.v12-note-recovery').remove();
        section.append($('<div class="v12-note-recovery alert alert-warning w-100" role="status"></div>')
            .text(errorMessage(xhr,fallback)+' Revisa l’històric abans de repetir l’acció; podria haver-se registrat.')
            .append(' ', $('<button type="button" class="btn btn-outline-primary btn-sm v12-retry-notes"></button>').text('Torna a consultar sense reenviar')));
        notice('Resultat de l’observació no confirmat. Revisa l’històric.',true);
        syncNoteControls();
    }
    function loadNotes() {
        var dni = currentDni;
        if (!dni || noteReadPending) return;
        var version = navigationVersion;
        noteReadPending=true;
        $('#observacions-generals').attr('aria-busy','true');
        syncNoteControls();
        var request=read('notes', { dni: dni });
        notesRequest=request;
        function readFailed(message) {
            noteReadFailed=true;
            // Keep the draft and previous journal visible; neither is new proof.
            var section=$('#observacions-generals');
            section.find('.v12-note-recovery,.v12-retry-notes').remove();
            section.append($('<div class="v12-note-recovery alert alert-warning w-100" role="status"></div>')
                .text(message).append(' ', $('<button type="button" class="btn btn-outline-primary btn-sm v12-retry-notes"></button>').text('Torna-ho a provar')));
        }
        request.done(function (html) {
            if (version !== navigationVersion || currentDni !== dni || notesRequest!==request) return;
            var state = noteState(parseReadHtml(html));
            if ((state !== 'ready' && state !== 'limit') || (noteUncertain && state !== 'ready')) {
                readFailed('No s’ha pogut verificar l’històric complet de les observacions.');
                return;
            }
            noteReadFailed = state !== 'ready';
            noteUncertain = false;
            var section = $('#observacions-generals').html(html);
            if (noteReadOnly || noteReadFailed) section.find('.afegir-observacio,.amagar-observacio').remove();
            decorateProfileSections();
            enableVisibleEditors();
        }).fail(function (xhr, status) {
            if (status === 'abort' || version !== navigationVersion || currentDni!==dni || notesRequest!==request) return;
            readFailed(errorMessage(xhr, 'No s’han pogut actualitzar les observacions.'));
        }).always(function () {
            if(notesRequest!==request || version!==navigationVersion || currentDni!==dni)return;
            notesRequest=null;
            noteReadPending=false;
            $('#observacions-generals').removeAttr('aria-busy');
            createNoteEditor(false);
            syncNoteControls();
        });
    }
    function createNoteEditor(focus) {
        if (!canEdit || noteActionsBlocked() || personalEditor) return;
        var notes=$('#observacions-generals .v12-note-list[data-v12-notes-state="ready"]');
        if (notes.length!==1) return;
        if (focus!==false) expandProfileSection('observacions-generals');
        if (!$('#consulta-alumne-note-editor').length) {
            var $editor = $('<div id="consulta-alumne-note-editor" class="v12-note-composer"></div>');
            $editor.append('<textarea class="form-control mb-2" id="consulta-alumne-note-text" aria-label="Nova observació general" maxlength="1500" rows="3"></textarea>');
            $editor.append('<button type="button" class="btn btn-outline-primary me-2" id="consulta-alumne-note-save">Afegir observació</button>');
            $editor.append('<button type="button" class="btn btn-outline-secondary" id="consulta-alumne-note-cancel">Cancel·la</button>');
            notes.append($editor);
        }
        syncNoteControls();
        if (focus!==false) $('#consulta-alumne-note-text').trigger('focus');
    }
    // Original certificate modal and formats, with protected same-origin
    // previews and an audited POST for downloadable academic PDFs.
    var certificate = null;
    var certificatePreviewVersion = 0;
    var certificatePreviewRequest = null;
    var certificateInstanceVersion = 0;
    var certificateDownloadInFlight = false;
    function certificateModal() {
        return $('#modalConsultaCertificat');
    }
    function discardCertificatePdf(context) {
        if (!context || !context.pdfUrl) return;
        var url = context.pdfUrl;
        delete context.pdfUrl;
        window.URL.revokeObjectURL(url);
        certificateModal().find('.prisma-certificate-pdf-ready').removeAttr('href download').prop('hidden',true);
    }
    function certificateStatus(message, error) {
        certificateModal().find('#prisma-certificate-status')
            .text(message || '').toggleClass('text-danger', !!error);
    }
    // Fit only the onscreen letterhead. The server's original print HTML and
    // PDF bytes never depend on viewport, zoom or browser state.
    function fitCertificatePreview() {
        var preview = certificateModal().find('#prisma-certificate-preview')[0];
        if (!certificate || !preview || typeof preview.querySelector !== 'function') return;
        var sheet = preview.querySelector(':scope > div');
        var size = certificateModal().find('.prisma-certificate-size');
        if (!sheet) { size.prop('hidden',true); return; }
        var naturalWidth = certificate.type === 'SOBRE' ? 638 : 709;
        var style = window.getComputedStyle(preview);
        var available = preview.clientWidth - (parseFloat(style.paddingLeft)||0) - (parseFloat(style.paddingRight)||0);
        if (!Number.isFinite(available) || available <= 0) return;
        var actualSize = certificate.viewMode === 'actual';
        var zoom = actualSize ? 1 : Math.min(1, available / naturalWidth);
        if (certificate.viewMode === 'page') {
            var height = preview.clientHeight - (parseFloat(style.paddingTop)||0) - (parseFloat(style.paddingBottom)||0);
            // offsetHeight is the unzoomed layout height of the actual original
            // sheet, not a hard-coded portrait height (Sobre is landscape).
            if (height > 0 && sheet.offsetHeight > 0) zoom = Math.min(zoom, height / sheet.offsetHeight);
        }
        sheet.style.setProperty('--certificate-preview-zoom',String(zoom));
        // Fit against the actual box as well: inherited browser/layout zoom
        // and a late vertical scrollbar can change the visible width.
        var displayed = sheet.getBoundingClientRect().width;
        if (!actualSize && displayed > available && displayed > 0) {
            sheet.style.setProperty('--certificate-preview-zoom',String(Math.min(zoom,zoom * available / displayed)));
        }
        size.prop('hidden',false).val(certificate.viewMode);
    }
    function certificateFormat(type, successMessage) {
        if (!certificate || certificateDownloadInFlight) return;
        if (!['DIGITAL', 'PAPER', 'SOBRE', 'INSCRIT'].includes(type)) return;
        if (certificate.kind === 'INSCRIT' && type !== 'INSCRIT') return;
        if (certificate.kind !== 'INSCRIT' && type === 'INSCRIT') return;
        if (!successMessage) discardCertificatePdf(certificate);
        certificate.type = type;
        certificate.ready = false;
        delete certificate.projectionRevision;
        delete certificate.projectionContext;
        syncCertificateDownload();
        certificateModal().find('.boto-certificat')
            .removeClass('marcat').attr('aria-pressed','false')
            .filter('[data-tipus="' + type + '"]').addClass('marcat').attr('aria-pressed','true');
        certificatePreviewVersion += 1;
        var current = certificatePreviewVersion;
        if (certificatePreviewRequest && certificatePreviewRequest.readyState !== 4) {
            certificatePreviewRequest.abort();
        }
        var $preview = certificateModal().find('#prisma-certificate-preview');
        $preview.attr({'data-certificate-format':type,'aria-busy':'true'}).empty();
        if ($preview[0]) { $preview[0].scrollTop=0; $preview[0].scrollLeft=0; }
        certificateModal().find('.prisma-certificate-size').prop('hidden',true);
        certificateStatus('Preparant la previsualització del certificat…', false);
        certificatePreviewRequest = $.ajax({
            url: '/ajax/alumnes/certificat.php?action=preview',
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            contentType: 'application/json; charset=utf-8',
            data: JSON.stringify({id_insc: String(certificate.id), tipus: type, dni: certificate.dni}),
            dataType: 'html',
            cache: false
        }).done(function (html) {
            if (current !== certificatePreviewVersion || !certificate ||
                certificate.type !== type || certificate.dni !== currentDni || certificate.navigation !== navigationVersion) return;
            certificateModal().find('#prisma-certificate-preview').attr('aria-busy','false');
            if (typeof html !== 'string' || !html.trim()) {
                certificateStatus('No s’ha rebut una previsualització vàlida.',true); return;
            }
            $preview.html(html);
            var journal=certificateModal().find('.prisma-certificate-journal');
            var revision=journal.attr('data-academic-revision');
            var projectionContext=journal.attr('data-academic-context');
            if (!/^(0|[1-9][0-9]{0,9})$/.test(String(revision)) || Number(revision)>2147483647 || !/^[a-f0-9]{64}$/.test(String(projectionContext)) || journal.length!==1) {
                certificateModal().find('#prisma-certificate-preview').empty();
                certificateStatus('No es pot verificar la previsualització del certificat. Torna a seleccionar el format.',true);return;
            }
            certificate.projectionRevision=Number(revision);
            certificate.projectionContext=projectionContext;
            certificate.ready = true;
            certificateStatus(successMessage || '', false);
            fitCertificatePreview();
            if ($preview[0]) { $preview[0].scrollTop=0; $preview[0].scrollLeft=0; }
            syncCertificateDownload();
        }).fail(function (xhr, state) {
            if (current !== certificatePreviewVersion || state === 'abort') return;
            certificateModal().find('#prisma-certificate-preview').attr('aria-busy','false');
            certificateStatus((successMessage ? 'El PDF ja s’ha rebut. No s’han pogut actualitzar les observacions. ' : '') + errorMessage(xhr, 'No s’ha pogut previsualitzar aquest certificat.'), true);
        });
    }
    function syncCertificateDownload() {
        var enabled=!!certificate && certificate.ready && canEdit && !certificateDownloadInFlight;
        certificateModal().find('.download-certificat').toggle(canEdit)
            .toggleClass('disabled',!enabled).prop('disabled',!enabled).attr('aria-disabled',enabled?'false':'true');
        certificateModal().find('.download-certificat').attr('aria-busy',certificateDownloadInFlight?'true':'false')
            .find('.prisma-certificate-download-label').text(certificateDownloadInFlight?'Generant PDF…':'Descarrega PDF');
        certificateModal().find('.boto-certificat').prop('disabled',certificateDownloadInFlight);
        certificateModal().find('.prisma-certificate-close, .close').prop('disabled',certificateDownloadInFlight);
    }
    function openCertificate(id, kind) {
        if (!currentDni || mutationBusy()) return;
        if (kind === 'INSCRIT' && !canEdit) {
            notice('No tens permisos per consultar el certificat d’inscripció.', true);
            return;
        }
        var $modal = certificateModal();
        if (!$modal.length || !window.bootstrap || !window.bootstrap.Modal) {
            notice('La finestra del certificat no està disponible.', true);
            return;
        }
        certificateInstanceVersion += 1;
        if (certificate && certificate.previewObserver) certificate.previewObserver.disconnect();
        discardCertificatePdf(certificate);
        certificate = {id: id, type: '', kind: kind, dni:currentDni, navigation:navigationVersion, ready:false, viewMode:'width'};
        $modal.find('.modal-title').attr('id','modalConsultaCertificatTitle').text(kind === 'INSCRIT' ? 'Certificat d’inscripció' : 'Certificat de finalització');
        $modal.find('.close').attr('aria-label','Tanca');
        // The legacy footer is an anchor; a native button supports keyboard and disabled state.
        $modal.find('.modal-footer').empty()
            .append($('<a class="btn prisma-certificate-pdf-ready" hidden>Desa el PDF rebut</a>'))
            .append($('<button type="button" class="btn prisma-certificate-close" data-bs-dismiss="modal">Tanca</button>'))
            .append($('<button type="button" class="btn download-certificat"><svg class="prisma-certificate-download-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg><span class="prisma-certificate-download-label">Descarrega PDF</span></button>'));
        var options = kind === 'INSCRIT'
            ? [['INSCRIT', 'Inscripció']]
            : [['DIGITAL', 'Digital'], ['PAPER', 'Paper'], ['SOBRE', 'Sobre']];
        var $content = $('<div id="prisma-certificate-workspace" class="w-100"></div>');
        var $header = $('<div class="prisma-certificate-formats"></div>');
        var $formats = $('<div class="prisma-certificate-format-options" role="group" aria-label="Format del certificat"></div>');
        $formats.append($('<span class="prisma-certificate-format-label">Format:</span>'));
        $.each(options, function (_, entry) {
            var $btn = $('<button type="button" class="boto-certificat"></button>');
            $btn.attr({'data-tipus':entry[0],'aria-pressed':'false'}).text(entry[1]);
            $formats.append($btn);
        });
        $header.append($formats);
        $header.append($('<select class="prisma-certificate-size" aria-label="Mida de la previsualització" hidden><option value="width">Ajusta a l’amplada</option><option value="page">Ajusta a la finestra</option><option value="actual">Mida real</option></select>'));
        $content.append($header);
        $content.append('<p id="prisma-certificate-status" class="small text-center" role="status" aria-live="polite"></p>');
        $content.append('<div id="prisma-certificate-preview" role="region" tabindex="0" aria-label="Previsualització del certificat acadèmic" aria-busy="false"></div>');
        $modal.find('.modal-body').empty().append($content);
        syncCertificateDownload();
        window.bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        var preview = $modal.find('#prisma-certificate-preview')[0];
        if (window.ResizeObserver && preview && typeof preview.querySelector === 'function') {
            certificate.previewObserver = new window.ResizeObserver(fitCertificatePreview);
            certificate.previewObserver.observe(preview);
        }
        certificateFormat(options[0][0]);
    }
    function downloadCertificate() {
        // The browser can re-open the modal while an earlier PDF request is
        // unresolved. Never issue overlapping POSTs from this client.
        if (certificateDownloadInFlight) return;
        if (!certificate || !canEdit || !certificate.ready || certificate.dni!==currentDni || certificate.navigation!==navigationVersion) {
            certificateStatus('No tens permisos per descarregar el certificat.', true);
            return;
        }
        var context = certificate;
        var version = certificateInstanceVersion;
        var formatVersion = certificatePreviewVersion;
        var id = context.id;
        var type = context.type;
        if (!type) return;
        discardCertificatePdf(context);
        certificateDownloadInFlight = true;
        syncCertificateDownload();
        function updateCurrentCertificateStatus(message, error) {
            // Never show A's download status in B's certificate modal.
            if (version === certificateInstanceVersion && certificate === context
                && formatVersion === certificatePreviewVersion
                && certificate.type === type) certificateStatus(message, error);
        }
        updateCurrentCertificateStatus('Generant el PDF i registrant la descàrrega…', false);
        Promise.resolve().then(function () {
            return window.fetch('/ajax/alumnes/certificat.php?action=download', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf,
                    'Content-Type': 'application/json; charset=utf-8'
                },
                body: JSON.stringify({id_insc: String(id), tipus: type, dni:context.dni,
                    projection_revision:context.projectionRevision,projection_context:context.projectionContext})
            });
        }).then(function (response) {
            if (!response.ok || !String(response.headers.get('Content-Type') || '')
                .toLowerCase().startsWith('application/pdf')) {
                // The server can distinguish a full journal from stale academic data.
                // Show its bounded message as text; never inject response HTML.
                return response.json().catch(function () { return null; }).then(function (body) {
                    var fallback = response.status === 403
                        ? 'No tens permisos o el certificat no està disponible.'
                        : response.status === 409 ? 'Les dades del certificat han canviat.'
                        : 'No s’ha pogut generar o registrar la descàrrega del certificat.';
                    throw new Error(body && typeof body.message === 'string' && body.message.length <= 250
                        ? body.message : fallback);
                });
            }
            // Read the binary response once. A proxy may append MIME
            // parameters; validate the real bytes and use canonical PDF MIME.
            return response.arrayBuffer();
        }).then(function (bytes) {
            if (!bytes || bytes.byteLength < 5 || bytes.byteLength > 5 * 1024 * 1024) {
                throw new Error('La resposta no és un document PDF.');
            }
            var magic = new Uint8Array(bytes,0,5);
            if (magic[0]!==37 || magic[1]!==80 || magic[2]!==68 || magic[3]!==70 || magic[4]!==45) {
                throw new Error('El PDF rebut és invàlid.');
            }
            return new Blob([bytes],{type:'application/pdf'});
        }).then(function (blob) {
            if (version !== certificateInstanceVersion || certificate !== context ||
                formatVersion !== certificatePreviewVersion || context.dni !== currentDni || context.navigation !== navigationVersion) return;
            var url = window.URL.createObjectURL(blob);
            context.pdfUrl = url;
            var filename = 'certificat-' + id + '-' + type.toLowerCase() + '.pdf';
            // Keep a user-activated download available if the browser blocks
            // an asynchronous automatic download. No second POST/journal entry.
            var link = certificateModal().find('.prisma-certificate-pdf-ready');
            link.attr({href:url,download:filename}).prop('hidden',false);
            var a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            try { a.click(); } catch (_) { /* user can activate the visible link */ }
            finally { a.remove(); }
            updateCurrentCertificateStatus('PDF rebut. Si no es desa automàticament, prem «Desa el PDF rebut».', false);
            context.refreshJournal = true;
        }).catch(function (error) {
            // A transport failure may happen after OBS CERT has been written.
            // Re-read the selected format/journal before permitting another PDF.
            context.ready=false;
            updateCurrentCertificateStatus((error && error.message
                ? error.message : 'No s’ha pogut descarregar el certificat.') +
                ' Torna a seleccionar el format per consultar les observacions abans de repetir la descàrrega.', true);
        }).finally(function () {
            certificateDownloadInFlight = false;
            // Re-enable the currently shown modal, which may not be the one
            // that started this request. Never re-enable a removed element.
            syncCertificateDownload();
            if (certificate===context && context.refreshJournal && context.dni===currentDni && context.navigation===navigationVersion) {
                context.refreshJournal=false;
                certificateFormat(type, 'PDF rebut. Si no es desa automàticament, prem «Desa el PDF rebut».');
            }
        });
    }

    function installHandlers() {
        $('.mainpanel').on('click', '#mostra-cerca-avancada', function () {
            var form = $('#mostrar-alumne');
            var phone = form.find('#tel').closest('.field-wrap');
            var name = form.find('#nom').closest('.field-wrap');
            // Normal search has phone; advanced has name in the same slot.
            // A placeholder preserves the original advanced layout on collapse.
            if (phone.length && name.length && !form.find('.v12-name-origin').length) {
                name.closest('.v12-filter-row').addClass('v12-advanced-profile');
                name.before($('<span class="v12-name-origin" hidden></span>'));
                phone.after(name);
                phone.prop('hidden',true);
            }
            form.find('.cerca-av').stop(true, true).show();
            form.find('.v12-filter-row.cerca-av').css('display','grid');
            $('#mostra-cerca-avancada').attr('aria-expanded','true').hide();
        });
        $('.mainpanel').on('click', '#amaga-cerca-avancada', function () {
            var form = $('#mostrar-alumne');
            var origin = form.find('.v12-name-origin');
            if (origin.length) {
                origin.closest('.v12-filter-row').removeClass('v12-advanced-profile');
                origin.replaceWith(form.find('#nom').closest('.field-wrap'));
                form.find('#tel').closest('.field-wrap').prop('hidden',false);
            }
            form.find('.cerca-av').stop(true, true).hide();
            $('#mostra-cerca-avancada').attr('aria-expanded','false').show();
        });
        $('.mainpanel').on('click', '#eliminar-filtres', function () {
            // Clearing a search also invalidates its in-flight responses and
            // any selected student; never repopulate the cleared screen.
            if (!navigationAllowed()) return;
            nextNavigation();
            currentDni = '';
            currentIds = [];
            $('#mostrar-alumne input').val('');
            $('#mostrar-alumne select').val('');
            $('#mostrar-alumne .select .element-selected').text('');
            $('#consulta-alumne-search-warning').prop('hidden', true).text('');
            $('#mostrar-alumne .element-cercat-marcat').removeClass('element-cercat-marcat');
            clearStudentView();
            notice('', false);
            clearSelectedHash();
        });
        $('.mainpanel').on('click', '#mostrar-alumne .select', function (event) {
            event.stopPropagation();
            $(this).find('.select-list').first().toggle();
        });
        $('.mainpanel').on('click', '#mostrar-alumne .select li', function (event) {
            event.preventDefault();
            event.stopPropagation();
            var $li = $(this);
            $li.closest('ul').prev().text($li.text().trim());
            $li.closest('ul').hide();
        });
        $(document).on('click', function () {
            $('#mostrar-alumne .select-list').hide();
        });
        $('.mainpanel').on('keyup', '#mostrar-alumne', function (event) {
            if (event.key === 'Enter' && !event.isComposing && event.target && /^(INPUT|SELECT)$/.test(event.target.tagName)) search();
        });
        $('.mainpanel').on('click', '#cercar-alumne', search);
        $('.mainpanel').on('click', '#resultats-cerca .seleccionar', function () {
            if (navigationAllowed()) showStudent($(this).attr('id'));
        });
        $('.mainpanel').on('click', '#resultats-cerca .v12-retry-profile', function () {
            if (currentDni && navigationAllowed()) showStudent(currentDni);
        });
        $('.mainpanel').on('click', '#resultats-cerca .v12-retry-results', function () {
            if (currentIds.length && navigationAllowed()) showList(currentIds, listOrder, listAscending);
        });
        $('.mainpanel').on('click', '#resultats-cerca .v12-back-to-results', function () {
            if (navigationAllowed() && currentIds.length > 1) showList(currentIds, listOrder, listAscending);
        });
        $('.mainpanel').on('click', '#resultats-cerca .table-order .sorting', function () {
            if (!navigationAllowed()) return;
            var id = String($(this).attr('id') || '').replace(/^th-/, '');
            showList(currentIds, id, $(this).hasClass('asc') ? 0 : 1);
        });
        $('.mainpanel').on('click', '#mostra-tots-registres', toggleEnrollmentGroups);
        $('.mainpanel').on('click', '#observacions-generals .afegir-observacio', createNoteEditor);
        $('.mainpanel').on('click', '#observacions-generals .v12-retry-notes', function () {
            if (noteMutationInFlight || noteReadPending) return;
            if (noteUncertain && String($('#consulta-alumne-note-text').val()||'').trim() &&
                !window.confirm('La reconsulta no torna a enviar l’observació. Si vols conservar el text, copia’l abans de continuar. Vols consultar l’històric?')) return;
            loadNotes();
        });
        $('.mainpanel').on('input', '#consulta-alumne-note-text', syncNoteControls);
        $('.mainpanel').on('click', '#consulta-alumne-note-cancel', function () {
            if (!noteMutationInFlight && !noteUncertain && !personalEditor) {
                $('#consulta-alumne-note-text').val('').trigger('focus');
                syncNoteControls();
            }
        });
        $('.mainpanel').on('click', '#consulta-alumne-note-save', function () {
            if (noteActionsBlocked() || !canEdit || personalEditor) return;
            var note = $('#consulta-alumne-note-text').val().trim();
            if (!note) {
                notice('Escriu el text de l’observació.', true);
                return;
            }
            var dni = currentDni;
            if (!dni) return;
            noteMutationInFlight = true;
            syncNoteControls();
            write('add_note', { dni: dni, observacio: note }).done(function (reply) {
                if (currentDni !== dni) return;
                if (!reply || reply.ok !== true) { uncertainNote(null,'No s’ha confirmat l’observació.'); return; }
                $('#consulta-alumne-note-editor').remove();
                loadNotes();
                notice('Observació afegida.', false);
            }).fail(function (xhr) {
                if (currentDni !== dni) return;
                uncertainNote(xhr,'No s’ha pogut confirmar l’observació.');
            }).always(function () {
                noteMutationInFlight = false;
                createNoteEditor(false);
                syncNoteControls();
            });
        });
        $('.mainpanel').on('click', '#observacions-generals .amagar-observacio', function () {
            if (!canEdit || noteActionsBlocked() || personalEditor || String($('#consulta-alumne-note-text').val() || '').trim()) return;
            var id = String($(this).attr('id') || '').replace(/^amagar-/, '');
            if (!/^[1-9][0-9]{0,9}$/.test(id) || !window.confirm('Vols ocultar aquesta observació?')) return;
            var dni = currentDni;
            if (!dni) return;
            noteMutationInFlight = true;
            syncNoteControls();
            write('hide_note', { id: id, dni: dni }).done(function (reply) {
                if (currentDni !== dni) return;
                if (!reply || reply.ok !== true) { uncertainNote(null,'No s’ha confirmat que s’hagi ocultat l’observació.'); return; }
                loadNotes();
                notice('Observació ocultada.', false);
            }).fail(function (xhr) {
                if (currentDni !== dni) return;
                uncertainNote(xhr,'No s’ha pogut confirmar l’ocultació.');
            }).always(function () {
                noteMutationInFlight = false;
                syncNoteControls();
            });
        });
        $('.mainpanel').on('click', '.prisma-edit-general', function () {
            startPersonalEdit('general');
        });
        $(document).on('click', '.prisma-edit-enrollment', function () {
            startPersonalEdit('enrollment');
        });
        $(document).on('click', '.prisma-edit-payment', function () {
            startPersonalEdit('payment');
        });
        $(document).on('click', '#prisma-personal-save', savePersonalEdit);
        $(document).on('click', '#prisma-personal-cancel', function () {
            if (personalSaveInFlight) return;
            if (personalEditor && personalEditor.saveNeedsReview) {
                var context = personalEditor;
                if (!personalContextCurrent(context)) return;
                var tab = context.scope === 'payment' ? 'payment' : (context.infoTab === '2' ? 'enrollment' : 'identity');
                clearPersonalEditor();
                if (context.scope === 'general') {
                    showStudent(context.dni, undefined, context.saveReviewUncertain
                        ? 'Resultat de l’edició no confirmat. Contrasta les dades actuals abans de repetir-la.'
                        : 'Les dades han canviat. Revisa-les abans d’editar.', {review:true});
                    return;
                }
                refreshOnClose = true;
                openAcademicDetail(context.id, false, tab, {text:context.saveReviewUncertain
                    ? 'Resultat de l’edició no confirmat. Contrasta les dades actuals abans de repetir-la.'
                    : 'La matrícula ha canviat. Revisa les dades actuals abans d’editar-la.', review:true});
                return;
            }
            if (personalEditor && personalEditor.termsUncertain) {
                if (!window.confirm('Torna a consultar sense reenviar? El resultat encara no s’ha confirmat.')) return;
                var id = personalEditor.id;
                clearPersonalEditor();
                refreshOnClose = true;
                reloadRefunds();
                openAcademicDetail(id,false,'payment',{text:'Resultat sense confirmar. Revisa les gestions i el correu abans de repetir l’operació.',review:true});
                return;
            }
            clearPersonalEditor();
        });
        $('.mainpanel').on('click', '#resultats-cerca .v12-scoped-info', function () {
            if (!navigationAllowed()) return;
            var id = String($(this).attr('data-enrollment-id') || '');
            if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647) return;
            openAcademicDetail(id);
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-academic-enrollment', function () {
            if (!navigationAllowed()) return;
            var match = /^info-academic-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openAcademicDetail(match[1]);
        });
        $(document).on('hide.bs.modal', '#prisma-modal-academic-enrollment', function (event) {
            // An internal post-success refresh already invalidated the modal.
            // User dismissal while an active operation is unresolved must wait.
            if (academicDetailActive && (mutationBusy() || (personalEditor && (personalEditor.termsUncertain || personalEditor.saveNeedsReview)))) {
                event.preventDefault();
                if (personalEditor && personalEditor.saveNeedsReview) personalStatus(personalEditor.saveNeedsReview, true);
                return;
            }
            var closing=$.Event('payer:closing');
            $(this).find('.payer-v2').trigger(closing);
            if (closing.isDefaultPrevented()) { event.preventDefault(); return; }
            if (personalEditor && personalEditor.scope !== 'general' &&
                (personalSaveInFlight || !window.confirm('Descartar l’edició de la matrícula?'))) {
                event.preventDefault();
                return;
            }
            academicDetailActive = false;
            invalidateAcademicDetail();
        });
        $(document).on('hidden.bs.modal', '#prisma-modal-academic-enrollment', function () {
            if (refreshOnClose && currentDni) {
                refreshOnClose = false;
                showStudent(currentDni, undefined, 'Fitxa actualitzada després de la gestió.');
            }
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-factura', function () {
            if (!navigationAllowed()) return;
            if ($(this).prop('disabled') || $(this).attr('data-v12-invoice-linked')!=='1' || $(this).hasClass('no-disponible') || $(this).hasClass('cns-factura-hide')) return;
            // The legacy row id contains the enrollment ID, not a fiscal number.
            // UC007 already supports this fragment and enforces its own ACL/POST.
            var match = /^factura-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openEnrollmentInvoices(match[1]);
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-certificat, #resultats-cerca .cns-certificat-inscrit', function () {
            if (!navigationAllowed()) return;
            // Disabled academic actions remain visibly disabled; direct URL
            // calls must also pass the server's eligibility checks.
            if ($(this).hasClass('no-disponible') || $(this).hasClass('cns-certificat-hide')
                || $(this).hasClass('cns-certificat-inscrit-hide')) {
                return;
            }
            var value = String($(this).attr('id') || '').replace(/^certificat-/, '');
            if (!/^[1-9][0-9]{0,9}$/.test(value) || Number(value) > 2147483647) return;
            openCertificate(Number(value),
                $(this).hasClass('cns-certificat-inscrit') ? 'INSCRIT' : 'FINAL');
        });
        $('.mainpanel').on('click', '#modalConsultaCertificat .boto-certificat', function () {
            certificateFormat(String($(this).attr('data-tipus') || ''));
        });
        $('.mainpanel').on('change', '#modalConsultaCertificat .prisma-certificate-size', function () {
            if (!certificate || !certificate.ready || !['width','page','actual'].includes(this.value)) return;
            certificate.viewMode = this.value;
            fitCertificatePreview();
        });
        $('.mainpanel').on('click', '#modalConsultaCertificat .download-certificat', function (event) {
            event.preventDefault();
            if ($(this).hasClass('disabled')) return;
            downloadCertificate();
        });
        $('.mainpanel').on('hide.bs.modal', '#modalConsultaCertificat', function (event) {
            if(certificateDownloadInFlight){event.preventDefault();certificateStatus('Espera que acabi la generació del PDF.',false);}
        });
        $('.mainpanel').on('hidden.bs.modal', '#modalConsultaCertificat', function () {
            certificateInstanceVersion += 1;
            certificatePreviewVersion += 1;
            if (certificatePreviewRequest && certificatePreviewRequest.readyState !== 4) {
                certificatePreviewRequest.abort();
            }
            if (certificate && certificate.previewObserver) certificate.previewObserver.disconnect();
            discardCertificatePdf(certificate);
            certificate = null;
            $(this).find('.modal-body').empty();
        });
        $('.mainpanel').on('click', '#resultats-cerca .prisma-enrollment-kind', function () {
            if (!navigationAllowed()) return;
            var match = /^enrollment-kind-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openAcademicDetail(match[1], true);
        });
        $('.mainpanel').on('click', '#resultats-cerca .prisma-course-change-context', function () {
            if (!canEdit || this.disabled || personalEditor || personalSaveInFlight || !currentDni) return;
            if (!navigationAllowed()) return;
            var match = /^course-change-context-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openCourseChangeContext(match[1]);
        });
        $('.mainpanel').on('click', '#resultats-cerca .prisma-cancellation-context', function () {
            if (!canEdit || this.disabled || personalEditor || personalSaveInFlight || !currentDni) return;
            if (!navigationAllowed()) return;
            var match = /^cancellation-context-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openAcademicDetail(match[1], false, undefined, undefined, true);
        });
        // Legacy .canvi-curs and .donar-baixa remain stripped, with no handlers.
    }

    $(function () {
        installHandlers();
        request('page').done(function (html) {
            var host = $('#consulta-alumne-content');
            if (host.length !== 1) return;
            host.html(html);
            decorateSearch(host[0]);
            // Search feedback belongs below the form, before any results.
            // Move existing live regions rather than duplicating announcements.
            var card = host.find('#mostrar-alumne');
            if (card.length) {
                $('#consulta-alumne-status, #consulta-alumne-search-warning').insertAfter(card);
            }
            var hash = window.location.hash;
            if (hash.indexOf('#/canvi-devolucio/') === 0) {
                var link = parsePendingCourseChange(hash);
                if (!link) {
                    clearSelectedHash();
                    notice('L’enllaç del canvi pendent no és vàlid.', true);
                    return;
                }
                $('#mostrar-alumne #dni').val(link.dni);
                showStudent(link.dni, undefined, undefined, {courseChange:link});
                return;
            }
            var match = /^#\/([^/]+)$/.exec(hash);
            if (match) {
                try {
                    var doc = decodeURIComponent(match[1]);
                    $('#mostrar-alumne #dni').val(doc);
                    search();
                } catch (_) {
                    clearSelectedHash();
                    notice('L’enllaç de consulta no és vàlid.', true);
                }
            }
        }).fail(function (xhr) {
            $('#consulta-alumne-content').empty().append($('<p class="alert alert-danger" role="alert"></p>').text(errorMessage(xhr, 'No s’ha pogut carregar el cercador d’alumnes.'))).append($('<button type="button" class="btn btn-outline-primary">Torna-ho a provar</button>').on('click', function () { window.location.reload(); }));
        });
        if (editPermissionResolved) {
            enableVisibleEditors();
            maybeOpenPendingCourseChange();
            return;
        }
        $.ajax({
            url: '/ajax/menu.php', method: 'GET',
            data: { action: 'roles_edit', url: '/alumnes/mostrar-alumne/' },
            dataType: 'text'
        }).done(function (roles) {
            canEdit = !!String(roles || '').trim();
            editPermissionResolved = true;
            enableVisibleEditors();
            maybeOpenPendingCourseChange();
        }).fail(function () {
            canEdit = false;
            editPermissionResolved = true;
            enableVisibleEditors();
            maybeOpenPendingCourseChange();
        });
    });
}(jQuery));



