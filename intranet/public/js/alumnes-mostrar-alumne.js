/* Consulta / Modifica alumne, adaptació segura de les interaccions originals.
 * La pàgina, el cercador i les taules procedeixen d'Intranet.php original.
 * Mai s'invoquen els controladors GET de canvi, baixa, cobrament o facturació. */
(function ($) {
    'use strict';
    var api = '/ajax/alumnes/consulta.php';
    var csrf = $('meta[name="csrf-token-alumne-consulta"]').attr('content') || '';
    var canEdit = false;
    var currentDni = '';
    var searchLabel = 'RESULTATS DE LA CERCA';
    var currentIds = [];

    var basicFields = {
        dni: '#mostrar-alumne #dni',
        email: '#mostrar-alumne #email',
        nom: '#mostrar-alumne #nom',
        cog: '#mostrar-alumne #cog'
    };
    var advancedFields = {
        tel: '#mostrar-alumne #tel',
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
            .toggleClass('text-success', !isError);
    }
    function errorMessage(xhr, fallback) {
        return xhr && xhr.responseJSON && typeof xhr.responseJSON.message === 'string'
            ? xhr.responseJSON.message : fallback;
    }
    function request(action, data) {
        return $.ajax({
            url: api,
            method: 'GET',
            data: $.extend({ action: action }, data || {}),
            dataType: action === 'search' ? 'json' : 'html',
            cache: false
        });
    }
    function read(action, data) {
        // Read-only POST keeps student identifiers and search terms out of
        // access-log URLs. The backend checks READ, session and scoped CSRF.
        return $.ajax({
            url: api + '?action=' + encodeURIComponent(action),
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            contentType: 'application/json; charset=utf-8',
            dataType: ['search', 'personal_fields', 'refund_summary', 'course_change_context', 'course_change_target', 'course_change_preview'].indexOf(action) !== -1 ? 'json' : 'html',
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
            data: JSON.stringify(data)
        });
    }
    function val(selector) {
        return String($(selector).val() || '').trim();
    }
    function selected(selector) {
        var value = $(selector + ' .element-selected').text().trim();
        return /qualsevol/i.test(value) ? '' : value;
    }
    function collectFilters() {
        var filters = {};
        $.each(basicFields, function (field, selector) {
            if (val(selector)) filters[field] = val(selector);
        });
        if ($('#amaga-cerca-avancada').is(':visible')) {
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
        return write('payer_v2',$.extend({},data,{id:String(enrollmentId),dni:student}));
    }

    function decorateStudent() {
        var root = $('#resultats-cerca');
        var all = root.find('#tots-cursos table').first().children('tbody').children('tr').length;
        if (all) root.find('#mostra-tots-registres').attr('data-v3-count', all).text('Mostra tots els registres (' + all + ')');
        root.find('.regCursos').each(function () {
            var group = $(this), title = group.children('.titol-apartat').first();
            var table = group.find('table').first();
            if (!title.length || !table.length || group.hasClass('v3-group')) return;
            var rows = table.children('tbody').children('tr');
            if (!rows.length) return;
            var block = title.next();
            if (!block.length || !block.is(table) && !block.has(table).length) return;
            var panelId = 'v3-group-' + group.attr('id');
            block.wrap($('<div class="v3-rows"></div>').attr('id', panelId));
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
            rows.each(function () {
                var cells = $(this).children('td');
                if (cells.length !== 7) return;
                var state = cells.eq(4).children('span').first();
                var colors = {'INSCRIT':'green','NO INSCRIT':'grey','BAIXA':'red','CANVI':'purple','DUPLICAT':'grey','MORÒS':'red'};
                var key = state.text().trim().toUpperCase();
                if (Object.prototype.hasOwnProperty.call(colors, key)) state.addClass('v3-state v3-' + colors[key]);
                var info = cells.last().find('.cns-academic-enrollment').first();
                var enrollmentId = String(info.attr('id') || '').replace(/^info-academic-/, '');
                if (info.length && /^info-academic-[1-9][0-9]{0,9}$/.test(info.attr('id'))) {
                    $('<button type="button" class="btn material-icons v3-wallet p-0 ms-2" title="Gestió de diners · Consulta" aria-label="Gestió de diners">account_balance_wallet</button>')
                        .insertAfter(info).on('click', function () {
                            if (Number(enrollmentId) <= 2147483647) openAcademicDetail(enrollmentId, false, 'money');
                        });
                }
                cells.last().addClass('v3-actions').find('[title]').each(function () {
                    if (!this.hasAttribute('aria-label')) $(this).attr('aria-label', this.title);
                });
            });
        });
    }

    // One scoped summary per student. Full history and decisions remain in the canonical FAC044 case.
    var refundSummary = null, refundRequest = null;
    function renderRefunds() {
        var root = $('#resultats-cerca');
        root.find('.v3-refund-badge').remove();
        $('.v3-money').trigger('refundSummaryUpdated');
        var panels = $('.v3-refund-panel').empty();
        if (!refundSummary) {
            if ($('meta[name="prisma-refund-summary"]').length) panels.text('Consultant els expedients de devolució…');
            return;
        }
        if (refundSummary.enabled !== true) return;
        var items = refundSummary.items;
        if (Array.isArray(items)) {
            root.find('.cns-academic-enrollment').each(function () {
                var id = this.id;
                var open = items.filter(function (item) { return item.open && id === 'info-academic-' + item.id; });
                if (!open.length) return;
                var wallet = $(this).siblings('.v3-wallet');
                $('<button type="button" class="btn btn-sm btn-outline-dark d-block mt-1 v3-refund-badge"></button>')
                    .text(open.map(function (item) { return item.label; }).join(' · '))
                    .attr('title', 'Consulta els expedients a Gestió de diners')
                    .on('click', function () { wallet.trigger('click'); }).appendTo($(this).closest('tr').children('td').eq(4));
            });
        }
        panels.each(function () {
            var panel = $(this);
            var related = Array.isArray(items) ? items.filter(function (item) {
                return String(item.id) === academicEnrollmentId;
            }) : null;
            panel.append('<strong>Expedients de Gestió de devolucions</strong>');
            if (related && !related.length) panel.append('<p>Cap expedient visible per a aquesta matrícula. Això no acredita disponibilitat de diners.</p>');
            if (!related) panel.append('<p>No s’han pogut consultar els expedients.</p>');
            else related.forEach(function (item) {
                var detail = item.reserved === null ? ' · Expedient compartit' : '';
                if (item.reserved !== null) {
                    [['Import de l’expedient', item.requested], ['Import reservat', item.reserved],
                        ['Pendent de decidir', item.pending_decision], ['Autoritzat', item.authorized],
                        ['Pendent de retornar', item.pending_return], ['Retorn confirmat', item.confirmed]].forEach(function (pair) {
                        if (Number.isSafeInteger(pair[1]) && pair[1] >= 0) {
                            detail += ' · ' + pair[0] + ' ' + (pair[1] / 100).toFixed(2).replace('.', ',') + ' €';
                        }
                    });
                }
                var line = $('<p class="mb-1"></p>').appendTo(panel);
                if (typeof item.case_id === 'string' && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(item.case_id)) {
                    $('<a target="_blank" rel="noopener noreferrer"></a>')
                        .attr('href', '/gestio/devolucions/#cas/' + item.case_id)
                        .attr('title', 'Obre l’expedient en una altra pestanya')
                        .text(item.reference).appendTo(line);
                } else line.text(item.reference);
                line.append(document.createTextNode(' · ' + item.label + detail));
                if (item.reserved === null) line.append(document.createTextNode(' · Imports no atribuïbles individualment.'));
            });
            if (related && related.length) panel.append('<p class="mb-1">Obre la referència de l’expedient per consultar l’origen dels cobraments, les factures, la cobertura fiscal i l’historial, o resoldre’l segons els permisos de Gestió de devolucions. Una autorització no és un retorn efectuat.</p>');
            panel.append('<a href="/gestio/devolucions/" target="_blank" rel="noopener noreferrer">Obre Gestió de devolucions en una altra pestanya</a> ',
                $('<button type="button" class="btn btn-link btn-sm">Actualitza</button>').on('click', loadRefunds));
        });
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

    function paymentSummary(body) {
        var summary = $('<div class="v3-summary"></div>');
        [['A pagar', 'a_pagar'], ['Pagament WEB', 'pagament'], ['Fraccionat', 'fraccionat']].forEach(function (item) {
            var value = body.find('#prisma-payment-field-' + item[1]);
            if (value.length) summary.append($('<div></div>').text(item[0]).append($('<strong></strong>').text(value.text())));
        });
        if (summary.children().length === 3) body.find('#prisma-academic-payment > .titol-apartat').after(summary);
    }

    // One Bootstrap shell, two views. The existing scoped reader must succeed first.
    function reservedTransfer(view, id, back) {
        if (!$('meta[name="prisma-transfer-reserved"]').length) return;
        var version = navigationVersion, student = currentDni;
        var box = $('<section class="border rounded p-3 my-3"></section>').appendTo(view);
        var cases = $('<select class="form-select mb-2" aria-label="Expedient de devolució"></select>');
        var target = $('<select class="form-select mb-2" aria-label="Matrícula de destí"><option value="">Selecciona la matrícula de destí</option></select>');
        var seen = new Set(), busy = false, token = '', receipt = '', finished = false;
        $('#resultats-cerca .cns-academic-enrollment').each(function () {
            var match = /^info-academic-([1-9][0-9]{0,9})$/.exec(this.id);
            if (!match || match[1] === id || Number(match[1]) > 2147483647 || seen.has(match[1])) return;
            seen.add(match[1]);
            var caption = $(this).closest('tr').children('td').slice(0, 4).map(function () {
                return $(this).text().trim();
            }).get().filter(Boolean).join(' · ');
            target.append($('<option></option>').val(match[1]).text('Matrícula ' + match[1] + ' · ' + caption));
        });
        var review = $('<button type="button" class="btn btn-outline-primary" disabled>Revisa el traspàs</button>');
        var confirm = $('<button type="button" class="btn btn-primary" hidden>Confirma el traspàs</button>');
        var check = $('<button type="button" class="btn btn-outline-primary" hidden>Comprova la confirmació WEB</button>');
        var feedback = $('<p role="status" class="my-2"></p>');
        box.append('<h3 class="h6">Traspassa diners reservats</h3>', cases, target, feedback, review, confirm, check);
        function current() {
            return view[0].isConnected && academicEnrollmentId === id && navigationVersion === version && currentDni === student;
        }
        function reset() {
            token = '';
            feedback.empty();
            confirm.prop('hidden', true);
            review.prop('hidden', false).prop('disabled', !cases.val() || !target.val() || busy || finished);
        }
        function refresh() {
            if (!current() || busy || finished) return;
            cases.empty().append('<option value="">Selecciona l’expedient</option>');
            var items = refundSummary && refundSummary.items;
            if (Array.isArray(items)) items.forEach(function (item) {
                if (String(item.id) === id && item.open && item.pending_decision > 0 && item.reserved > 0 &&
                    !item.confirmed && !item.authorized && item.case_id) {
                    cases.append($('<option></option>').val(item.case_id).text(item.reference + ' · ' + euros(item.reserved) + ' reservats'));
                }
            });
            box.prop('hidden', cases.children().length < 2);
            reset();
            if (!seen.size) feedback.text('No hi ha altres matrícules visibles en aquesta fitxa.');
        }
        function euros(n) { return (n / 100).toFixed(2).replace('.', ',') + ' €'; }
        function request(command) {
            return $.ajax({url:'/ajax/alumnes/traspasDiners.php', method:'POST', dataType:'json',
                contentType:'application/json; charset=utf-8', data:JSON.stringify(command),
                headers:{'X-CSRF-Token':$('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || ''}
            });
        }
        function showResult(response) {
            var r = response && response.transfer;
            if (!r || response.ok !== true || !Number.isSafeInteger(r.amount) || r.amount < 1 ||
                !Number.isSafeInteger(r.remaining) || r.remaining < 0 ||
                (r.status !== 'PROJECTION_PENDING' && r.status !== 'ACKNOWLEDGED')) return false;
            finished = true;
            confirm.prop('hidden', true);
            check.prop('hidden', r.status === 'ACKNOWLEDGED');
            feedback.text('Traspàs registrat de ' + euros(r.amount) + '. ' +
                (r.status === 'ACKNOWLEDGED' ? 'Projecció WEB confirmada.' : 'Pendent de confirmació WEB. No repeteixis el traspàs.'));
            loadRefunds();
            return true;
        }
        check.on('click', function () {
            if (!current() || busy || !receipt) return;
            busy = true;
            check.prop('disabled', true);
            function unverified() {
                if (current()) feedback.text('Encara no s’ha pogut verificar el resultat. Pots tornar a comprovar-lo o consultar l’historial de l’expedient.');
            }
            request({action:'transfer_status', token:receipt}).done(function (response) {
                if (current() && !showResult(response)) unverified();
            }).fail(unverified).always(function () {
                busy = false;
                check.prop('disabled', false);
            });
        });
        function submit(commit) {
            if (!current() || busy || finished || !target.val() || !cases.val() || commit !== Boolean(token)) return;
            busy = true;
            var destination = Number(target.val());
            var command = commit ? {action:'transfer_confirm', token:token} :
                {action:'transfer_preview', origin:Number(id), destination:destination, case_id:cases.val()};
            if (commit) receipt = token;
            back.add(cases).add(target).add(review).add(confirm).prop('disabled', true);
            feedback.text(commit ? 'Confirmant el traspàs…' : 'Comprovant titularitat, reserva i destí…');
            function failed() {
                if (!current()) return;
                finished = commit;
                reset();
                if (commit) check.prop('hidden', false);
                feedback.text(commit ? 'Resultat pendent de verificar. Consulta l’historial de l’expedient abans de tornar a tramitar-lo.' :
                    'No s’ha pogut validar el traspàs. Revisa l’expedient, els permisos i la matrícula de destí.');
            }
            request(command).done(function (response) {
                if (!current()) return;
                if (commit) {
                    if (!showResult(response)) failed();
                    return;
                }
                var r = response && response.transfer;
                if (!r || response.ok !== true || !Number.isSafeInteger(r.amount) || r.amount < 1 ||
                    !Number.isSafeInteger(r.remaining) || r.remaining < 0) return failed();
                if (r.status !== 'PREVIEW' || r.origin !== Number(id) || r.destination !== destination ||
                    typeof r.token !== 'string' || !/^[a-f0-9]{64}$/.test(r.token)) return failed();
                token = r.token;
                feedback.text('Traspassar ' + euros(r.amount) + ' de la matrícula ' + id + ' a la ' + destination +
                    '. Quedaran ' + euros(r.remaining) + ' reservats a l’origen.');
                review.prop('hidden', true);
                confirm.prop('hidden', false);
            }).fail(failed).always(function () {
                busy = false;
                back.prop('disabled', false);
                cases.add(target).add(review).add(confirm).prop('disabled', finished);
            });
        }
        cases.add(target).on('change', reset);
        review.on('click', function () { submit(false); });
        confirm.on('click', function () { submit(true); });
        view.on('refundSummaryUpdated', refresh);
        refresh();
    }

    function moneyView(body, nav, payment, direct) {
        if (!payment.find('#prisma-payment-field-pagament').length) return;
        var id = academicEnrollmentId;
        var opener = $('<button type="button" class="btn btn-outline-success v3-wallet">Gestió de diners</button>');
        payment.children('.titol-apartat').after(opener);
        payment.children('.titol-apartat').after('<div class="v3-refund-panel w-100 text-start small" role="status"></div>');
        renderRefunds();
        opener.on('click', function () {
            var editing = personalEditor && personalEditor.scope === 'payment' && personalContextCurrent(personalEditor);
            if ((personalEditor && !editing) || personalSaveInFlight || body.find('.v3-money').length) {
                personalStatus('Desa o cancel·la l’edició abans de continuar.', true);
                return;
            }
            var top = body.scrollTop();
            var focus = payment.find(':focus').first();
            var view = $('<section class="v3-money"></section>');
            var status = $('<p role="status">Consultant els moviments…</p>');
            var back = $('<button type="button" class="btn btn-outline-primary"></button>')
                .text(direct ? 'Tornar a Consulta alumne' : 'Tornar a Pagament');
            nav.add(payment).addClass('v3-off');
            $('#prisma-academic-title').text('Gestió de diners');
            view.append(back, $('<h3 class="h6 mt-3"></h3>').text(body.find('#prisma-academic-course .titol-apartat').first().text()),
                payment.children('.v3-summary').clone(), payment.children('.v3-refund-panel').clone(true),
                $('<p class="small"></p>').text('Consulta de la matrícula ' + id + '. Els imports WEB no acrediten disponibilitat. L’absència d’avisos no descarta reserves.'),
                editing ? $('<p class="small">Edició pendent a Pagament. Els imports mostrats són els desats.</p>') : '',
                payment.find('.alert-warning, a[href^="/alumnes/factura/"]').not('.v3-proposal *').clone(),
                $('<h3 class="h6 mt-3">Moviments entre inscripcions · SIF</h3>'), status);
            body.append(view).scrollTop(0);
            if (!editing) reservedTransfer(view, id, back);
            back.trigger('focus');
            back.on('click', function () {
                if (direct) { closeAcademicDetail(); return; }
                view.remove();
                nav.add(payment).removeClass('v3-off');
                $('#prisma-academic-title').text('Informació de la matrícula');
                (focus.length ? focus : opener).trigger('focus');
                body.scrollTop(top);
            });
            var unavailable = 'No s’han pogut consultar els moviments d’aquesta matrícula.';
            $.ajax({
                url: '/ajax/alumnes/sifSituacioEconomica.php', method: 'POST',
                dataType: 'json', contentType: 'application/json; charset=utf-8',
                headers: {'X-CSRF-Token': $('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || ''},
                data: JSON.stringify({id_insc: Number(id)})
            }).done(function (result) {
                if (!view[0].isConnected || academicEnrollmentId !== id) return;
                if (!result || result.ok !== true || result.resolution === 'FEATURE_DISABLED' || !Array.isArray(result.fund_movements)) {
                    status.text(unavailable);
                    return;
                }
                var list = $('<ul></ul>');
                result.fund_movements.forEach(function (row) {
                    if (!row || (String(row.ID_INSC_ORIGEN) !== id && String(row.ID_INSC_DESTI) !== id)) return;
                    list.append($('<li></li>').text([row.CREATED_AT, row.MOVEMENT_TYPE, row.ID_INSC_ORIGEN + ' → ' + row.ID_INSC_DESTI, row.IMPORT].join(' · ')));
                });
                status.text(list.children().length ? '' : 'Cap moviment relacionat a la resposta del SIF.');
                view.append(list);
            }).fail(function () { status.text(unavailable); });
        });
        if (direct) opener.trigger('click');
    }

    function academicTabs(body, initial) {
        var course = body.find('#prisma-academic-course');
        var enrollment = body.find('#prisma-academic-enrollment');
        var payment = body.find('#prisma-academic-payment, #prisma-academic-payment-pending');
        var fields = enrollment.find('.field-wrap');
        var boundary = fields.filter(function () {
            return $(this).children('p').first().text().trim() === 'DATA INSC';
        });
        if (course.length !== 1 || enrollment.length !== 1 || payment.length !== 1 || boundary.length !== 1) return;
        var split = fields.index(boundary[0]);
        if (split < 1) return;
        var nav = $('<nav class="v3-tabs" aria-label="Informació de la matrícula"></nav>');
        var buttons = [];
        function select(index) {
            // Both personal tabs share one bounded editor. Keep the same inputs alive.
            if (personalEditor && ((personalEditor.scope === 'payment' && index !== 3) ||
                (personalEditor.scope === 'enrollment' && index !== 1 && index !== 2))) {
                personalStatus('Desa o cancel·la l’edició abans de canviar d’apartat.', true);
                return;
            }
            course.toggleClass('v3-off', index !== 0);
            enrollment.toggleClass('v3-off', index !== 1 && index !== 2);
            payment.toggleClass('v3-off', index !== 3);
            enrollment.children('.titol-apartat').text(index === 2 ? 'Inscripció' : 'Dades personals');
            enrollment.find('.prisma-edit-enrollment').text(index === 2 ? 'Edita observacions i comentaris' : 'Edita les dades personals');
            fields.each(function (i) { $(this).toggleClass('v3-off', index === 1 ? i >= split : i < split); });
            buttons.forEach(function (button, i) { button.attr('aria-pressed', String(i === index)); });
            body.scrollTop(0);
        }
        ['Curs', 'Dades personals', 'Inscripció', 'Pagament'].forEach(function (label, i) {
            var button = $('<button type="button"></button>').text(label).on('click', function () { select(i); });
            buttons.push(button);
            nav.append(button);
        });
        enrollment.addClass('v3-enrollment');
        enrollment.find('.field-wrap').each(function () {
            var label = $(this).children('p').first().text().trim();
            if (label === 'GENERAT') {
                $(this).append('<small class="text-muted">Els valors 1 i 2 restringeixen canvis i baixes a la intranet original.</small>');
            }
        });
        body.prepend(nav);
        paymentSummary(body);
        select(initial === 'identity' ? 1 : initial === 'enrollment' ? 2 : initial ? 3 : 0);
        moneyView(body, nav, payment, initial === 'money');
        if (canEdit && window.PrismaPayerV2 && payment.find('.payer-v2-open').length) {
            var enrollmentId=academicEnrollmentId, student=currentDni, version=academicDetailVersion;
            window.PrismaPayerV2.mount($,body,payment,{
                current:function () { return academicDetailActive && version===academicDetailVersion &&
                    academicEnrollmentId===enrollmentId && student===currentDni && canEdit; },
                canOpen:function () { return !personalEditor && !personalSaveInFlight && !body.find('.payer-v2,.v3-money').length; },
                post:function (data) { return payerRequest(data,enrollmentId,student); },
                refresh:function (queued) { openAcademicDetail(enrollmentId,false,'payment',
                    {text:queued?'Pagador actualitzat. Correu en cua.':'Pagador actualitzat.',review:false}); }
            });
        }
    }

    function enableVisibleEditors() {
        // New bounded editor only; legacy write buttons stay stripped.
        $('#dades-personals .editar-apartat').remove();
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment').toggle(canEdit && !personalEditor && !personalSaveInFlight);
        $('.prisma-course-change-context').toggle(canEdit && !personalEditor && !personalSaveInFlight);
        $('.prisma-cancellation-context').toggle(canEdit && !personalEditor && !personalSaveInFlight);
        $('#observacions-generals .afegir-observacio, #observacions-generals .amagar-observacio').toggle(canEdit);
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
    var academicDetailVersion = 0;
    var academicDetailRequest = null;
    var academicDetailActive = false;
    var academicEnrollmentId = '';
    var personalEditor = null;
    var personalReadRequest = null;
    var personalSaveInFlight = false;
    var personalGeneralFields = {
        nom: 'nom-cercat', cognoms: 'cognoms-cercat', telefon: 'telefon-cercat',
        adreca: 'adreca-cercat', cp: 'codipostal-cercat', poblacio: 'poblacio-cercat',
        perfil: 'perfil-cercat', titulacio: 'titulacio-cercat'
    };
    function clearPersonalEditor() {
        var previous = personalEditor;
        personalEditor = null;
        cancelPending(personalReadRequest);
        personalReadRequest = null;
        if (previous) {
            previous.section.find('.prisma-personal-original').removeClass('prisma-personal-original').show();
            previous.section.find('.prisma-personal-control, .v3-proposal, #prisma-personal-editor-actions').remove();
        }
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment').toggle(canEdit && !personalSaveInFlight);
    }
    function mountTerms(context, fields) {
        var section = context.section;
        if (section.find('.v3-preview-source').attr('data-terms') !== '1' ||
            ['Sí', 'No'].indexOf(fields.mode) < 0) return;
        var panel = $('<div class="v3-terms mt-3 border-top pt-2"></div>').appendTo(fields.block);
        section.find('#prisma-personal-save').text('Desa les dades administratives');
        var above = $('<input type="checkbox">');
        var send = $('<input type="checkbox">');
        var check = $('<button type="button" class="btn btn-outline-primary">Revisa amb PAY</button>');
        var confirm = $('<button type="button" class="btn btn-primary ms-2"></button>').hide();
        var status = $('<p role="status" style="white-space:pre-wrap"></p>');
        panel.append($('<label class="d-block"></label>').append(above,' Accepto superar la tarifa vigent'),
            $('<label class="d-block"></label>').append(send,' Envia l’acord desat a l’alumne'),status,check,confirm);
        var proposal = null, uncertain = false, frozen = null;
        function tariffWarning() {
            var cmd = fields.command(), amount = fields.cents(cmd.price);
            return fields.tariff !== null && amount !== cmd.old_price && amount > fields.tariff;
        }
        above.parent().toggle(tariffWarning());
        function reset() {
            if (uncertain) return;
            proposal = null;
            confirm.hide();
            status.empty();
            above.prop('checked', false).parent().toggle(tariffWarning());
        }
        fields.block.find('input,textarea').not(above).add(section.find('.prisma-personal-control')).on('input change', reset);
        above.on('change', function () { proposal = null; confirm.hide(); status.empty(); });
        function request(commit) {
            if (!personalContextCurrent(context) || !canEdit || personalSaveInFlight || context.conflict) return;
            if (context.fields.some(function (f) {
                return String($('#prisma-personal-' + f.key).val() || '') !== String(f.old || '').replace(/\r\n?/g, '\n');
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
                var amount = fields.cents(command.price);
                if (amount === null) return status.text('Revisa el format del preu.');
                if (amount < command.old_paid) return status.text('Hi ha un excés. Revisa’l a Gestió de diners.');
                if (fields.tariff === null) return status.text('Tarifa no verificada. Torna a consultar la matrícula.');
                if (tariffWarning() && !command.above_accepted) return status.text('Confirma que acceptes superar la tarifa.');
                var changed = amount !== command.old_price || command.partial !== command.old_partial;
                if (changed && !command.reason) return status.text('Indica el motiu del canvi.');
                if (!changed && !command.send) return status.text('No hi ha canvis per confirmar.');
                if (!command.send) command.reminder = false;
                if (command.send && !command.partial) return status.text('Cal seleccionar fraccionament per enviar l’acord.');
                payload = {id:String(context.id),dni:context.dni,command:command};
            }
            personalSaveInFlight = true;
            var controls = section.find('input,textarea,button').filter(':enabled').prop('disabled', true);
            status.text(commit ? 'Confirmant…' : 'Comprovant les dades…');
            function failure(xhr) {
                if (!personalContextCurrent(context)) return;
                if (!uncertain && xhr && [401,403,409,422].indexOf(xhr.status) !== -1) {
                    proposal = null;
                    confirm.hide();
                    status.text(xhr.status === 409 ? 'Proposta caducada, duplicada o en conflicte. Torna a revisar la matrícula.' :
                        xhr.status === 422 ? 'Revisa les condicions i el motiu del canvi.' : 'No tens autorització per continuar.');
                    return;
                }
                uncertain = commit;
                if (uncertain && !frozen) frozen = controls;
                if (commit) confirm.text('Recupera amb la mateixa clau');
                status.text(commit ? 'Resultat sense confirmar. Reintenta la mateixa operació o torna a consultar la matrícula.' :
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
                    var receipt = {text:'Condicions desades.' + states[r.mail_state], review:r.mail_state === 'REVIEW'};
                    notice(receipt.text, receipt.review);
                    openAcademicDetail(context.id, false, 'payment', receipt);
                    return;
                }
                if (typeof r.ticket !== 'string' || !r.ticket || !Number.isSafeInteger(r.price) ||
                    r.price !== fields.cents(payload.command.price) || r.pending !== r.price - payload.command.old_paid ||
                    r.pending < 0 || r.partial !== payload.command.partial || r.tariff !== fields.tariff ||
                    (payload.command.send && (typeof r.message !== 'string' || !r.message.trim() ||
                        typeof r.recipient !== 'string' || !r.recipient.trim()))) return failure();
                proposal = $.extend({}, payload, {ticket:r.ticket});
                status.text('Tarifa ' + fields.euro(r.tariff) + ' · Nou preu ' + fields.euro(r.price) +
                    ' · Pendent ' + fields.euro(r.pending) + (r.partial ? ' · Fraccionat' : ' · Pagament únic') +
                    (payload.command.send ? '\n' + r.recipient + '\n' + r.message : ''));
                confirm.text(payload.command.send ? 'Desa i envia' : 'Desa les condicions').show();
            }).fail(failure).always(function () {
                personalSaveInFlight = false;
                if (personalContextCurrent(context)) {
                    controls.prop('disabled', false);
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
                academicEnrollmentId === context.id && academicDetailVersion === context.academicVersion));
    }
    function personalStatus(message, error) {
        $('#prisma-personal-editor-status').text(message).toggleClass('text-danger', !!error);
    }
    function startPersonalEdit(scope) {
        if (scope !== 'payment' && (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim())) {
            notice('Acaba l’observació general abans de modificar la fitxa.', true);
            return;
        }
        if (!canEdit || !currentDni || personalEditor || personalSaveInFlight) return;
        var id = scope === 'general' ? String($('#dades-personals #id-cercat').text() || '').trim() : academicEnrollmentId;
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647 ||
            (scope !== 'general' && !academicDetailActive)) {
            notice('Identificador de matrícula invàlid.', true);
            return;
        }
        var section = $(scope === 'general' ? '#dades-personals' : (scope === 'payment' ? '#prisma-academic-payment' : '#prisma-academic-enrollment'));
        if (!section.length) return;
        var context = {scope: scope, id: id, dni: currentDni, navigation: navigationVersion,
            academicVersion: academicDetailVersion, section: section, fields: []};
        personalEditor = context;
        $('.prisma-edit-general, .prisma-edit-enrollment, .prisma-edit-payment').hide();
        section.append('<div id="prisma-personal-editor-actions" class="w-100 p-2 text-start">'
            + (scope === 'payment' ? '<p class="small text-muted mb-2">Edita les observacions i les dades de reclamació de la matrícula seleccionada. La modalitat de pagament i l’històric de fraccions estan protegits, igual que els imports, la data de pagament i les factures.</p>' : '<p class="small text-muted mb-2">Només es modifica aquesta matrícula. DNI i correu es mantenen en consulta; no es modifiquen factures ni pagaments.</p>')
            + '<p id="prisma-personal-editor-status" role="status" aria-live="polite" class="small mb-2"></p>'
            + '<button id="prisma-personal-save" type="button" class="btn btn-primary me-2" disabled>Desa</button>'
            + '<button id="prisma-personal-cancel" type="button" class="btn btn-secondary">Cancel·la</button></div>');
        personalStatus('Carregant les dades per editar…', false);
        personalReadRequest = read('personal_fields', {scope: scope, id: id, dni: context.dni})
            .done(function (response) {
                if (!personalContextCurrent(context)) return;
                if (!response || !response.ok || response.id !== id || response.scope !== scope || !Array.isArray(response.fields)) {
                    personalStatus('No s’han pogut verificar les dades de la matrícula.', true);
                    return;
                }
                var unavailable = 0;
                response.fields.forEach(function (field) {
                    var key = field.key;
                    var generalId = Object.prototype.hasOwnProperty.call(personalGeneralFields, key) ? personalGeneralFields[key] : '';
                    if (scope === 'payment') {
                        if (key !== 'pag_observacions' && key !== 'reclamat' && key !== 'data_reclamacio') return;
                    } else if (!generalId && !(scope === 'enrollment' && (key === 'observacions' || key === 'comentaris'))) return;
                    if (!field.editable || (field.value !== null && typeof field.value !== 'string')) { unavailable += 1; return; }
                    var target = context.section.find('#' + (scope === 'general' ? generalId : (scope === 'payment' ? 'prisma-payment-field-' : 'prisma-academic-field-') + key));
                    if (target.length !== 1) { unavailable += 1; return; }
                    var control = field.multiline ? $('<textarea rows="4" class="form-control prisma-personal-control"></textarea>')
                        : $('<input type="text" class="form-control prisma-personal-control" autocomplete="off">');
                    control.attr('id', 'prisma-personal-' + key).attr('aria-label', field.label)
                        .attr('maxlength', String(field.max)).prop('required', !!field.required)
                        .val(field.value === null ? '' : field.value);
                    if (key === 'telefon') control.attr('inputmode', 'numeric');
                    if (key === 'data_reclamacio') {
                        control.attr('placeholder', 'AAAA-MM-DD HH:MM:SS')
                            .attr('title', 'Data (AAAA-MM-DD) o data i hora (AAAA-MM-DD HH:MM:SS). Buida per eliminar-la.');
                    }
                    target.addClass('prisma-personal-original').hide().after(control);
                    context.fields.push({key: key, old: field.value, multiline: !!field.multiline});
                });
                if (scope === 'payment' && context.fields.length && window.PrismaPaymentPreview) {
                    window.PrismaPaymentPreview.mount($, context.section, function (fields) { mountTerms(context, fields); });
                }
                $('#prisma-personal-save').prop('disabled', !context.fields.length);
                personalStatus(unavailable ? 'Alguns valors històrics necessiten una revisió específica i es mantenen en consulta.' : '', false);
            }).fail(function (xhr, status) {
                if (status === 'abort' || !personalContextCurrent(context)) return;
                personalStatus(errorMessage(xhr, 'No s’han pogut carregar les dades per editar.'), true);
            });
    }
    function savePersonalEdit() {
        var context = personalEditor;
        if (!canEdit || !context || !personalContextCurrent(context) || personalSaveInFlight || context.conflict) return;
        var changes = {};
        context.fields.forEach(function (field) {
            var control = $('#prisma-personal-' + field.key);
            if (!control.length) return;
            var value = String(control.val() || '');
            var previous = field.old === null ? '' : field.old;
            // Textarea normalizes line endings on display; do not overwrite
            // an unchanged historical value merely because of CRLF.
            if (field.multiline) previous = previous.replace(/\r\n?/g, '\n');
            if (value !== previous) changes[field.key] = {old: field.old, value: value};
        });
        if (context.scope !== 'payment' && (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim())) {
            personalStatus('Desa o cancel·la l’observació general abans d’actualitzar la fitxa.', true);
            return;
        }
        if (!Object.keys(changes).length) {
            personalStatus('No hi ha canvis per desar.', false);
            return;
        }
        personalSaveInFlight = true;
        $('#prisma-personal-save, #prisma-personal-cancel, .prisma-personal-control').prop('disabled', true);
        personalStatus('Desant les dades…', false);
        write('personal_save', {scope: context.scope, id: context.id, dni: context.dni, changes: changes})
            .done(function (response) {
                if (!personalContextCurrent(context)) return;
                if (!response || response.ok !== true) { personalStatus('No s’ha pogut confirmar l’edició.', true); return; }
                var resume = context.scope === 'enrollment' ? {
                    id: context.id,
                    tab: academicModal().find('.v3-tabs button').eq(2).attr('aria-pressed') === 'true'
                        ? 'enrollment' : 'identity'
                } : null;
                clearPersonalEditor();
                // Re-read the same student's current information instead of
                // applying local edits to a potentially stale row.
                if (context.scope === 'payment') {
                    openAcademicDetail(context.id, false, 'payment');
                    notice('Dades administratives de pagament desades correctament.', false);
                } else {
                    showStudent(context.dni, undefined, 'Dades personals desades correctament.', resume);
                }
            }).fail(function (xhr) {
                if (!personalContextCurrent(context)) return;
                personalStatus(errorMessage(xhr, 'No s’han pogut desar les dades.'), true);
                if (xhr && xhr.status === 409) context.conflict = true;
            }).always(function () {
                personalSaveInFlight = false;
                if (personalContextCurrent(context)) {
                    $('#prisma-personal-save').prop('disabled', !!context.conflict);
                    $('#prisma-personal-cancel, .prisma-personal-control').prop('disabled', false);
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
        academicModal().removeClass('cc9-modal').find('.modal-body').empty();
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
        function showReceipt(body) {
            if (!receipt) return;
            $('<p role="status" class="alert"></p>').addClass(receipt.review ? 'alert-warning' : 'alert-success')
                .text(receipt.text).prependTo(body);
        }
        if (noteMutationInFlight || String($('#consulta-alumne-note-text').val() || '').trim()) {
            notice('Desa o cancel·la l’observació general abans d’obrir la matrícula.', true);
            return;
        }
        if (personalEditor || (personalSaveInFlight && initial !== 'payment')) {
            personalStatus('Desa o cancel·la l’edició abans de continuar.', true);
            return;
        }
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
        $('#prisma-academic-title').text(cancellationOnly ? 'Baixa de curs · consulta preparatòria' :
            (kindOnly ? 'Informació del tipus d’inscripció' : 'Informació de la matrícula'));
        var version = academicDetailVersion;
        var navigation = navigationVersion;
        var dni = currentDni;
        var $body = $modal.find('.modal-body');
        // Restore the original WEB classification before any fresh evidence
        // request; a failure or changed relation must not leave a verified badge.
        if (kindOnly) {
            var $priorKind = $('#enrollment-kind-' + id);
            var priorTitle = $priorKind.attr('data-gift-original-title');
            if (priorTitle) {
                var wasIndividual = $priorKind.attr('data-gift-original-individual') === '1';
                $priorKind.attr('title', priorTitle).attr('aria-label', priorTitle + ': consulta la informació');
                if (wasIndividual) {
                    $priorKind.removeClass('lightGreen').addClass('lightBlue');
                    $priorKind.find('i').removeClass('fas fa-gift').addClass('material-icons').text('person');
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
                $body.html(html);
                if (!kindOnly && !cancellationOnly) academicTabs($body, initial);
                showReceipt($body);
                // #2007: the original row can hide the change icon after withdrawal.
                // Reuse the same authenticated context reader from Información.
                if (!kindOnly && !cancellationOnly && canEdit) {
                    const $change=$('<button>', {type:'button', 'class':'btn btn-outline-secondary btn-sm mb-3'});
                    $change.text('Consultar canvi de curs o edició').on('click',function () {
                        if (academicDetailActive && version===academicDetailVersion &&
                            navigation===navigationVersion && currentDni===dni) openCourseChangeContext(id);
                    });
                    $body.prepend($change);
                }
                if (!kindOnly && !cancellationOnly && canEdit) {
                    $body.find('[data-resume-baixa]').one('click',function () {
                        openAcademicDetail(id,false,undefined,undefined,true);
                    });
                }
                if (cancellationOnly && window.PrismaBaixa) window.PrismaBaixa.init($body[0], function (action, payload) {
                    if (!academicDetailActive || version !== academicDetailVersion || navigation !== navigationVersion ||
                        currentDni !== dni || !canEdit || personalSaveInFlight) return null;
                    return write('cancellation_command', {id:String(id), dni:dni, action:action, payload:payload});
                });
                // An authenticated, scoped result can upgrade a legacy
                // individual icon. WEB-only is not equivalent to SIF consumption.
                if (kindOnly) {
                    var verifiedGift = $body.find('.prisma-gift-consumed-verified').length === 1;
                    var webOnlyGift = $body.find('.prisma-gift-web-only').length === 1;
                    if (verifiedGift !== webOnlyGift) {
                        var $kind = $('#enrollment-kind-' + id);
                        $kind.attr('data-gift-original-title', $kind.attr('title') || 'Tipus WEB pendent de contrast');
                        $kind.attr('data-gift-original-individual', $kind.hasClass('lightBlue') ? '1' : '0');
                        var giftTitle = verifiedGift ? 'Inscripció REGAL verificada al SIF'
                            : 'Inscripció REGAL amb vincle WEB verificat (sense dret SIF localitzat)';
                        $kind.removeClass('lightBlue').addClass('lightGreen')
                            .attr('title', giftTitle)
                            .attr('aria-label', giftTitle + ': consulta la informació');
                        $kind.find('i').removeClass('material-icons').addClass('fas fa-gift').text('');
                    }
                }
                enableVisibleEditors();
            }).fail(function (xhr, status) {
                if (status === 'abort' || !academicDetailActive || version !== academicDetailVersion ||
                    navigation !== navigationVersion || currentDni !== dni) return;
                $body.text(errorMessage(xhr, 'No s’ha pogut carregar la informació de la matrícula.'));
                showReceipt($body);
            });
    }
    // #2007: reuse the shared academic modal and its navigation/abort lifecycle.
    // Only server evidence is displayed. The old mutation handlers are absent.
    function openCourseChangeContext(id) {
        if (!canEdit || !currentDni || personalSaveInFlight || personalEditor) return;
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
        var revision = 0;
        function current() {
            return academicDetailActive && version === academicDetailVersion &&
                navigation === navigationVersion && dni === currentDni && canEdit;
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
            $parent.append($('<p>', {'class':'small text-muted'}).text('Imports de la factura sencera. Pot incloure altres matrícules. Cal verificar la cobertura fiscal, el titular i els diners disponibles abans del canvi.'));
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
        function options($select, values, placeholder) {
            $select.empty().append($('<option>', {value:''}).text(placeholder));
            values.forEach(function (item) {
                $select.append($('<option>', {value:item.value}).text(item.label));
            });
        }
        function unique(rows, key) {
            return Array.from(new Set(rows.map(function (row) { return String(row[key]); })))
                .map(function (value) { return {value:value, label:value}; });
        }
        function field($parent, label, $input) {
            var $label = $('<label>', {'class':'form-label d-block mb-2'});
            $label.append(document.createTextNode(label), $input);
            $parent.append($label);
        }
        $('#prisma-academic-title').text('Canvi de curs o edició · consulta preparatòria');
        $body.text('Carregant les dades del canvi…');
        academicDetailActive = true;
        window.bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        academicDetailRequest = read('course_change_context', {id:id, dni:dni})
            .done(function (data) {
                if (!current()) return;
                if (!data || data.status !== 'NOT_AUTHORIZED' || !data.source ||
                    String(data.source.id) !== id || !Array.isArray(data.catalog)) {
                    $body.text('No s’ha pogut verificar el context del canvi.');
                    return;
                }
                $body.empty();
                if (window.PrismaCourseChange) {
                    $modal.addClass('cc9-modal');
                    $('#prisma-academic-title').text('Canvi de curs');
                    window.PrismaCourseChange.mount($body[0], data, current, function (target, draft) {
                        ++revision;
                        cancelPending(academicDetailRequest);
                        var payload = {id:id, dni:dni, target:target};
                        if (draft) payload.draft = draft;
                        academicDetailRequest = read(draft ? 'course_change_preview' : 'course_change_target', payload);
                        return academicDetailRequest;
                    }, function (node, source) { showSource($(node), source); });
                    return;
                }
                if (data.source.state==='X') {
                    $body.text('Cal el modal de canvi actualitzat per consultar una inscripció donada de baixa.');
                    return;
                }
                var $source = $('<section>', {'class':'border rounded p-3 mb-3'});
                var $form = $('<section>', {'class':'border rounded p-3 mb-3'});
                var $result = $('<section>', {'class':'border rounded p-3 mb-3', role:'status', 'aria-live':'polite'});
                $body.append($('<h3>', {'class':'h6'}).text('Origen'), $source,
                    $('<h3>', {'class':'h6'}).text('Destinació'), $form, $result);
                showSource($source, data.source);
                var catalog = data.catalog;
                var $year = $('<select>', {'class':'form-select'});
                var $month = $('<select>', {'class':'form-select', disabled:true});
                var $course = $('<select>', {'class':'form-select', disabled:true});
                options($year, unique(catalog, 'year'), 'Tria un any');
                options($month, [], 'Tria un mes');
                options($course, [], 'Tria un curs');
                field($form, 'Any de destí', $year);
                field($form, 'Mes de destí', $month);
                field($form, 'Curs de destí', $course);
                var $reason = $('<textarea>', {'class':'form-control', maxlength:500, rows:2}).val('Canvi de curs');
                var $notes = $('<textarea>', {'class':'form-control', maxlength:1500, rows:2});
                var $kind = $('<select>', {'class':'form-select'});
                options($kind, [{value:'0',label:'No compta'}, {value:'1',label:'Primer canvi'},
                    {value:'2',label:'Darrer canvi'}, {value:'3',label:'Canvi extraordinari'}, {value:'4',label:'Despeses de gestió'}], 'Tria el tipus (esborrany)');
                field($form, 'Tipus de canvi (pendent de validar condicions)', $kind);
                $reason.prop('required', true);
                field($form, 'Motiu obligatori del canvi (esborrany no desat)', $reason);
                var $conditions = $('<p>', {'class':'small text-muted', role:'status'});
                $form.append($conditions);
                function showConditions() {
                    var messages = [];
                    if (!$kind.val()) messages.push('Tria el tipus de canvi.');
                    if (!$reason.val().trim()) messages.push('Indica el motiu del canvi.');
                    $conditions.text(messages.join(' '));
                }
                $reason.on('input', showConditions);
                $kind.on('change', showConditions);
                showConditions();
                field($form, 'Observacions per al nou curs (esborrany no desat)', $notes);
                var $noMail = $('<input>', {type:'checkbox', 'class':'form-check-input me-2'});
                $form.append($('<label>', {'class':'d-block mb-3'}).append($noMail,
                    document.createTextNode('No enviar correu a l’alumne/a (preferència no desada)')));
                var $check = $('<button>', {type:'button', 'class':'btn btn-outline-primary', disabled:true}).text('Consultar edició de destí');
                $form.append($check);
                $body.append($('<p>', {'class':'alert alert-info'}).text(
                    'Consulta preparatòria. Les tarifes són orientatives i el pagat és una projecció WEB. Disponibilitat, titularitat, condicions i conciliació SIF pendents; no es desa ni s’envia res.'),
                    $('<button>', {type:'button', 'class':'btn btn-secondary', disabled:true, 'aria-disabled':'true'}).text('Confirma el canvi (pendent de validació)'));
                var commercialPreview = null;
                var $estimate = $('<section>', {'class':'mt-2'});
                var $excess = $('<section>', {'class':'border rounded p-3 mt-2'}).hide();
                var $excessChoice = $('<select>', {'class':'form-select'});
                options($excessChoice, [{value:'KEEP',label:'Conservar els diners'}, {value:'REFUND_ALL',label:'Sol·licitar devolució total de l’excés'}, {value:'REFUND_PART',label:'Sol·licitar devolució parcial'}, {value:'DECIDE_LATER',label:'Decidir-ho més endavant'}], 'Tria una opció');
                $excessChoice.val('KEEP');
                var $partial = $('<input>', {type:'text', inputmode:'decimal', 'class':'form-control', maxlength:12, placeholder:'0,00'});
                var $partialField = $('<div>').hide();
                field($partialField, 'Import de retorn proposat (€)', $partial);
                var $excessMessage = $('<p>', {'class':'small text-muted mt-2', role:'status', 'aria-live':'polite'});
                var projectedExcess = 0;
                $excess.append($('<h4>', {'class':'h6'}).text('Què fem amb l’excés de pagament?'));
                field($excess, 'Decisió proposada (no desada)', $excessChoice);
                $excess.append($partialField, $excessMessage);
                function clearExcess() {
                    projectedExcess = 0;
                    $excessChoice.val('KEEP');
                    $partial.val('');
                    $excess.hide();
                }
                function updateExcess() {
                    var choice = $excessChoice.val();
                    $partialField.toggle(choice === 'REFUND_PART');
                    var message = 'Excés estimat: ' + euros(projectedExcess) + '. Pendent de conciliació SIF; no hi ha cap reserva ni expedient creat.';
                    if (choice === 'REFUND_PART') {
                        var match = /^([0-9]{1,8})(?:[,.]([0-9]{1,2}))?$/.exec(String($partial.val()).trim());
                        var cents = match ? Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0')) : 0;
                        if (cents <= 0 || cents >= projectedExcess) message += ' Introdueix un import positiu inferior a l’excés estimat; per l’import complet, tria devolució total.';
                        else message += ' Retorn proposat: ' + euros(cents) + '; resta estimada a conservar: ' + euros(projectedExcess - cents) + '.';
                    } else if (choice === 'DECIDE_LATER') message += ' En confirmar el circuit futur es requerirà reserva comuna dels diners fins a la decisió.';
                    $excessMessage.text(message);
                }
                $excessChoice.on('change', function () { $partial.val(''); updateExcess(); });
                $partial.on('input', updateExcess);
                function euros(cents) {
                    return Number.isSafeInteger(cents) ? (cents / 100).toLocaleString('ca-ES', {style:'currency', currency:'EUR'}) : 'Pendent de revisió';
                }
                var equalPriceReview = null;
                function showEstimate() {
                    clearExcess();
                    $excess.detach(); // preserve controls and handlers across recalculations
                    $estimate.empty();
                    if (!commercialPreview || commercialPreview.status !== 'ESTIMATE_ONLY') {
                        $estimate.text('Tarifa individual pendent de revisió. No es pressuposa cap import.');
                        return;
                    }
                    line($estimate, 'Tarifa de destí (orientativa)', euros(commercialPreview.target_price_cents));
                    line($estimate, 'Diferència de preu', euros(commercialPreview.price_difference_cents));
                    var kind = $kind.val();
                    if (!['0','1','2','3','4'].includes(kind)) {
                        line($estimate, 'Despeses de gestió', 'Tria el tipus de canvi');
                        return;
                    }
                    var withFee = kind === '4';
                    if (!withFee && commercialPreview.price_difference_cents === 0) {
                        line($estimate, 'Canvi sense diferència de preu', equalPriceReview === 'PAY_OPEN'
                            ? 'PAY no registra cap bloqueig de l’enllaç d’origen. El canvi haurà de bloquejar-lo i reservar un IDPAG nou. Encara cal autoritzar el canvi.'
                            : 'Cal revisar la matrícula, la facturació i l’accés a PAY abans del canvi.');
                    }
                    var fee = withFee ? commercialPreview.origin_management_fee_cents : 0;
                    var difference = withFee ? commercialPreview.projected_difference_with_fee_cents : commercialPreview.projected_difference_without_fee_cents;
                    line($estimate, 'Despeses de gestió (orientatives)', euros(fee));
                    if (Number.isSafeInteger(fee)) {
                        line($estimate, 'Total de destí amb despeses', euros(commercialPreview.target_price_cents + fee));
                        line($estimate, 'Variació total respecte a l’origen', euros(commercialPreview.price_difference_cents + fee));
                    }
                    var paid = commercialPreview.target_price_cents - commercialPreview.projected_difference_without_fee_cents;
                    if (paid > 0 || commercialPreview.origin_price_cents === 0) {
                        var wording = {
                            '1':'Aquest canvi es pot fer una vegada sense recàrrec.',
                            '2':'És el darrer canvi sense recàrrec.',
                            '3':'És el darrer canvi sense recàrrec.',
                            '4':'Aquest canvi té despeses de gestió de ' + euros(fee) + '.'
                        };
                        if (wording[kind] && Number.isSafeInteger(fee)) {
                            line($estimate, 'Avís original a l’alumne (esborrany segons WEB)', wording[kind]);
                        }
                    }
                    line($estimate, 'Diferència respecte al pagat WEB (no conciliada)', euros(difference));
                    if (Number.isSafeInteger(difference) && difference > 0) {
                        line($estimate, 'Pendent estimat', (paid > 0 ? 'Pagament parcial · revisar fraccions i factures' : 'Revisar el cobrament íntegre'));
                    }
                    if (Number.isSafeInteger(difference) && difference < 0) {
                        projectedExcess = -difference;
                        $estimate.append($('<p>', {'class':'small text-muted'}).text('Excés projectat; no és un saldo ni una devolució autoritzada.'));
                        $estimate.append($excess);
                        $excess.show();
                        updateExcess();
                    }
                }
                $kind.on('change', function () { if (commercialPreview) showEstimate(); });
                function invalidateTarget() {
                    commercialPreview = null;
                    clearExcess();
                    $excess.detach(); // preserve controls and handlers across recalculations
                    $estimate.empty();
                    ++revision;
                    cancelPending(academicDetailRequest);
                    academicDetailRequest = null;
                    $estimate.detach();
                    $result.empty().text('Cal consultar el destí seleccionat.');
                    $check.prop('disabled', !$year.val() || !$month.val() || !$course.val());
                }
                $year.on('change', function () {
                    var years = catalog.filter(function (row) { return String(row.year) === String($year.val()); });
                    options($month, unique(years, 'month'), 'Tria un mes');
                    $month.prop('disabled', !$year.val());
                    options($course, [], 'Tria un curs');
                    $course.prop('disabled', true);
                    invalidateTarget();
                });
                $month.on('change', function () {
                    var rows = catalog.filter(function (row) {
                        return String(row.year) === String($year.val()) && String(row.month) === String($month.val());
                    });
                    options($course, rows.map(function (row) {
                        return {value:row.course, label:row.course + ' · ' + row.title};
                    }), 'Tria un curs');
                    $course.prop('disabled', !$month.val());
                    invalidateTarget();
                });
                $course.on('change', invalidateTarget);
                $check.on('click', function () {
                    if (!current() || !$year.val() || !$month.val() || !$course.val()) return;
                    invalidateTarget();
                    var requestRevision = revision;
                    var target = {year:String($year.val()), month:String($month.val()), course:String($course.val())};
                    $check.prop('disabled', true);
                    $result.text('Contrastant l’edició seleccionada…');
                    academicDetailRequest = read('course_change_target', {id:id, dni:dni, target:target})
                        .done(function (response) {
                            if (!current() || revision !== requestRevision) return;
                            if (!response || response.status !== 'NOT_AUTHORIZED' || !response.target || !response.source ||
                                String(response.source.id) !== id ||
                                String(response.target.year) !== target.year || response.target.month !== target.month ||
                                response.target.course !== target.course) {
                                $result.text('No s’ha pogut verificar el destí.');
                                return;
                            }
                            showSource($source, response.source);
                            $result.empty();
                            line($result, 'D’on ve', editionText(response.source));
                            line($result, 'On va', editionText(response.target));
                            line($result, 'Curs de destí', response.target.title);
                            line($result, 'Dates de destí', [response.target.start, response.target.end].join(' – '));
                            line($result, 'Hores de destí', response.target.hours);
                            line($result, 'Comparació de codi', response.edition_relation === 'SAME_COURSE_CODE_OTHER_EDITION'
                                ? 'Mateix codi, altra edició' : 'Codi de curs diferent');
                            equalPriceReview = response.equal_price_review;
                            commercialPreview = response.commercial_preview || {status:'REVIEW'};
                            $result.append($estimate);
                            showEstimate();
                            $result.append($('<p>', {'class':'small text-muted'}).text(
                                'La coincidència de codi no acredita equivalència fiscal. Import final i confirmació no disponibles.'));
                        }).fail(function (xhr, status) {
                            if (status === 'abort' || !current() || revision !== requestRevision) return;
                            $result.text(errorMessage(xhr, 'No s’ha pogut consultar l’edició de destí.'));
                        }).always(function () {
                            if (current() && revision === requestRevision) $check.prop('disabled', false);
                        });
                });
            }).fail(function (xhr, status) {
                if (status === 'abort' || !current()) return;
                $body.text(errorMessage(xhr, 'No s’ha pogut recuperar el context del canvi.'));
            });
    }
    function cancelPending(pending) {
        if (pending && pending.readyState !== 4) pending.abort();
    }
    function nextNavigation() {
        navigationVersion += 1;
        clearPersonalEditor();
        cancelPending(searchRequest);
        cancelPending(viewRequest);
        cancelPending(notesRequest);
        return navigationVersion;
    }
    function clearSelectedHash() {
        // Prevent a stale /#/DNI deep-link from restoring another student after refresh.
        if (window.location.hash) {
            history.replaceState(null, '', window.location.pathname + window.location.search);
        }
    }
    function clearStudentView() {
        cancelPending(refundRequest);
        refundRequest = null;
        refundSummary = null;
        // Never leave the previous student's actionable DOM or certificate
        // preview active after switching to another student.
        closeAcademicDetail();
        certificateInstanceVersion += 1;
        certificatePreviewVersion += 1;
        cancelPending(certificatePreviewRequest);
        certificate = null;
        $('#resultats-cerca').empty().hide();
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
        cancelPending(notesRequest);
        clearStudentView();
        clearSelectedHash();
        notice('Carregant la informació de l’alumne…', false);
        viewRequest = read('student', { dni: selectedDni, cercaPer: searchLabel })
            .done(function (html) {
                if (version !== navigationVersion || currentDni !== selectedDni) return;
                $('#resultats-cerca').html(html).show();
                decorateStudent();
                loadRefunds();
                if (sameStudent) {
                    if (allVisible && !$('#tots-cursos').is(':visible')) $('#mostra-tots-registres').trigger('click');
                    $('#resultats-cerca .v3-fold').each(function () {
                        if (folded.indexOf($(this).attr('aria-controls')) !== -1) $(this).trigger('click');
                    });
                    window.scrollTo(0, previousTop);
                }
                notice(successMessage || '', false);
                enableVisibleEditors();
                $(document).trigger('prisma:alumne:loaded', [selectedDni]);
                if (sameStudent && resume && $('#resultats-cerca').find('.cns-academic-enrollment').filter(function () {
                    return this.id === 'info-academic-' + resume.id;
                }).length) openAcademicDetail(resume.id, false, resume.tab);
                if (window.location.hash !== '#/' + encodeURIComponent(selectedDni)) {
                    history.replaceState(null, '', '#/' + encodeURIComponent(selectedDni));
                }
            }).fail(function (xhr, status) {
                if (status === 'abort' || version !== navigationVersion) return;
                notice(errorMessage(xhr, 'No es pot carregar la fitxa de l’alumne.'), true);
            });
    }
    function showList(ids, order, asc, expectedVersion) {
        var version = expectedVersion === undefined ? nextNavigation() : expectedVersion;
        if (version !== navigationVersion) return;
        currentDni = '';
        currentIds = ids.slice();
        clearStudentView();
        clearSelectedHash();
        viewRequest = readList(ids, order, asc).done(function (html) {
            if (version !== navigationVersion) return;
            $('#resultats-cerca').html(html).show();
            notice(ids.length + ' alumnes trobats.', false);
        }).fail(function (xhr, status) {
            if (status === 'abort' || version !== navigationVersion) return;
            notice(errorMessage(xhr, 'No s’ha pogut carregar la llista.'), true);
        });
    }
    function search() {
        if (personalSaveInFlight || noteMutationInFlight) return;
        if ((personalEditor || String($('#consulta-alumne-note-text').val() || '').trim()) &&
            !window.confirm('Descartar els canvis sense desar i fer una altra cerca?')) return;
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
                var ids = Array.isArray(response.ids) ? response.ids : [];
                if (!ids.length) {
                    notice('No s’han trobat resultats.', false);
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
    function loadNotes() {
        var dni = currentDni;
        if (!dni) return;
        var version = navigationVersion;
        cancelPending(notesRequest);
        notesRequest = read('notes', { dni: dni }).done(function (html) {
            if (version !== navigationVersion || currentDni !== dni) return;
            $('#observacions-generals').html(html);
            enableVisibleEditors();
        }).fail(function (xhr, status) {
            if (status === 'abort' || version !== navigationVersion) return;
            notice(errorMessage(xhr, 'No s’han pogut actualitzar les observacions.'), true);
        });
    }
    function createNoteEditor() {
        if (!canEdit || $('#consulta-alumne-note-editor').length) return;
        var $editor = $('<div id="consulta-alumne-note-editor" class="w-100 my-2 p-2 border rounded"></div>');
        $editor.append($('<label class="d-block" for="consulta-alumne-note-text"></label>').text('Nova observació general'));
        $editor.append('<textarea class="form-control mb-2" id="consulta-alumne-note-text" maxlength="1500" rows="3"></textarea>');
        $editor.append('<button type="button" class="btn btn-primary me-2" id="consulta-alumne-note-save">Afegeix</button>');
        $editor.append('<button type="button" class="btn btn-secondary" id="consulta-alumne-note-cancel">Cancel·la</button>');
        $('#observacions-generals').append($editor);
        $('#consulta-alumne-note-text').trigger('focus');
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
    function certificateStatus(message, error) {
        certificateModal().find('#prisma-certificate-status')
            .text(message || '').toggleClass('text-danger', !!error);
    }
    function certificateFormat(type) {
        if (!certificate) return;
        if (!['DIGITAL', 'PAPER', 'SOBRE', 'INSCRIT'].includes(type)) return;
        if (certificate.kind === 'INSCRIT' && type !== 'INSCRIT') return;
        if (certificate.kind !== 'INSCRIT' && type === 'INSCRIT') return;
        certificate.type = type;
        certificateModal().find('.boto-certificat')
            .toggleClass('marcat', false)
            .filter('[data-tipus="' + type + '"]').addClass('marcat');
        certificatePreviewVersion += 1;
        var current = certificatePreviewVersion;
        if (certificatePreviewRequest && certificatePreviewRequest.readyState !== 4) {
            certificatePreviewRequest.abort();
        }
        certificateModal().find('#prisma-certificate-preview').empty();
        certificateStatus('Preparant la previsualització del certificat…', false);
        certificatePreviewRequest = $.ajax({
            url: '/ajax/alumnes/certificat.php?action=preview',
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            contentType: 'application/json; charset=utf-8',
            data: JSON.stringify({id_insc: String(certificate.id), tipus: type}),
            dataType: 'html',
            cache: false
        }).done(function (html) {
            if (current !== certificatePreviewVersion || !certificate ||
                certificate.type !== type) return;
            certificateModal().find('#prisma-certificate-preview').html(html);
            certificateStatus('', false);
        }).fail(function (xhr, state) {
            if (current !== certificatePreviewVersion || state === 'abort') return;
            certificateStatus(errorMessage(xhr, 'No s’ha pogut previsualitzar aquest certificat.'), true);
        });
    }
    function openCertificate(id, kind) {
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
        certificate = {id: id, type: '', kind: kind};
        var options = kind === 'INSCRIT'
            ? [['INSCRIT', 'Cursant el curs']]
            : [['DIGITAL', 'Digital'], ['PAPER', 'Paper'], ['SOBRE', 'Sobre']];
        var $content = $('<div id="prisma-certificate-workspace" class="w-100"></div>');
        var $header = $('<div class="d-flex flex-wrap justify-content-center gap-2 my-3"></div>');
        $.each(options, function (_, entry) {
            var $btn = $('<button type="button" class="boto-certificat"></button>');
            $btn.attr('data-tipus', entry[0]).text(entry[1]);
            $header.append($btn);
        });
        $content.append($header);
        $content.append('<p id="prisma-certificate-status" class="small text-center" role="status" aria-live="polite"></p>');
        $content.append('<div id="prisma-certificate-preview" aria-label="Previsualització del certificat acadèmic"></div>');
        $modal.find('.modal-body').empty().append($content);
        $modal.find('.download-certificat').toggle(canEdit)
            .toggleClass('disabled', certificateDownloadInFlight)
            .attr('aria-disabled', certificateDownloadInFlight ? 'true' : 'false');
        window.bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        certificateFormat(options[0][0]);
    }
    function downloadCertificate() {
        // The browser can re-open the modal while an earlier PDF request is
        // unresolved. Never issue overlapping POSTs from this client.
        if (certificateDownloadInFlight) return;
        if (!certificate || !canEdit) {
            certificateStatus('No tens permisos per descarregar el certificat.', true);
            return;
        }
        var context = certificate;
        var version = certificateInstanceVersion;
        var formatVersion = certificatePreviewVersion;
        var id = context.id;
        var type = context.type;
        if (!type) return;
        certificateDownloadInFlight = true;
        var $link = certificateModal().find('.download-certificat');
        $link.addClass('disabled').attr('aria-disabled', 'true');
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
                body: JSON.stringify({id_insc: String(id), tipus: type})
            });
        }).then(function (response) {
            if (!response.ok || !String(response.headers.get('Content-Type') || '')
                .toLowerCase().startsWith('application/pdf')) {
                throw new Error(response.status === 403
                    ? 'No tens permisos o el certificat no està disponible.'
                    : 'No s’ha pogut generar o registrar la descàrrega del certificat.');
            }
            return response.blob();
        }).then(function (blob) {
            if (!blob || blob.size < 5 || blob.type !== 'application/pdf') {
                throw new Error('La resposta no és un document PDF.');
            }
            var url = window.URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'certificat-' + id + '-' + type.toLowerCase() + '.pdf';
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.setTimeout(function () { window.URL.revokeObjectURL(url); }, 15000);
            updateCurrentCertificateStatus('S’ha iniciat la descàrrega del certificat.', false);
        }).catch(function (error) {
            updateCurrentCertificateStatus(error && error.message
                ? error.message : 'No s’ha pogut descarregar el certificat.', true);
        }).finally(function () {
            certificateDownloadInFlight = false;
            // Re-enable the currently shown modal, which may not be the one
            // that started this request. Never re-enable a removed element.
            certificateModal().find('.download-certificat')
                .removeClass('disabled').removeAttr('aria-disabled');
        });
    }

    function installHandlers() {
        $('.mainpanel').on('click', '#mostra-cerca-avancada', function () {
            $('#mostrar-alumne .cerca-av').stop(true, true).show();
            $('#mostra-cerca-avancada').hide();
        });
        $('.mainpanel').on('click', '#amaga-cerca-avancada', function () {
            $('#mostrar-alumne .cerca-av').stop(true, true).hide();
            $('#mostra-cerca-avancada').show();
        });
        $('.mainpanel').on('click', '#eliminar-filtres', function () {
            // Clearing a search also invalidates its in-flight responses and
            // any selected student; never repopulate the cleared screen.
            nextNavigation();
            currentDni = '';
            currentIds = [];
            $('#mostrar-alumne input').val('');
            $('#mostrar-alumne .select .element-selected').text('');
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
            if (event.key === 'Enter') search();
        });
        $('.mainpanel').on('click', '#cercar-alumne', search);
        $('.mainpanel').on('click', '#resultats-cerca .seleccionar', function () {
            showStudent($(this).attr('id'));
        });
        $('.mainpanel').on('click', '#resultats-cerca .table-order .sorting', function () {
            var id = String($(this).attr('id') || '').replace(/^th-/, '');
            showList(currentIds, id, $(this).hasClass('asc') ? 0 : 1);
        });
        $('.mainpanel').on('click', '#mostra-tots-registres', function () {
            var $all = $('#tots-cursos');
            $all.toggle();
            var count = $(this).attr('data-v3-count');
            $(this).text(($all.is(':visible') ? 'Oculta tots els registres' : 'Mostra tots els registres') +
                (count ? ' (' + count + ')' : ''));
        });
        $('.mainpanel').on('click', '#observacions-generals .afegir-observacio', createNoteEditor);
        $('.mainpanel').on('click', '#consulta-alumne-note-cancel', function () {
            $('#consulta-alumne-note-editor').remove();
        });
        $('.mainpanel').on('click', '#consulta-alumne-note-save', function () {
            if (noteMutationInFlight || !canEdit) return;
            var note = $('#consulta-alumne-note-text').val().trim();
            if (!note) {
                notice('Escriu el text de l’observació.', true);
                return;
            }
            var dni = currentDni;
            if (!dni) return;
            noteMutationInFlight = true;
            var $save = $(this).prop('disabled', true);
            write('add_note', { dni: dni, observacio: note }).done(function () {
                if (currentDni !== dni) return;
                loadNotes();
                notice('Observació afegida.', false);
            }).fail(function (xhr) {
                if (currentDni !== dni) return;
                notice(errorMessage(xhr, 'No s’ha pogut afegir l’observació.'), true);
            }).always(function () {
                noteMutationInFlight = false;
                $save.prop('disabled', false);
            });
        });
        $('.mainpanel').on('click', '#observacions-generals .amagar-observacio', function () {
            if (!canEdit || noteMutationInFlight) return;
            var id = String($(this).attr('id') || '').replace(/^amagar-/, '');
            if (!/^[1-9][0-9]{0,9}$/.test(id) || !window.confirm('Vols ocultar aquesta observació?')) return;
            var dni = currentDni;
            if (!dni) return;
            noteMutationInFlight = true;
            write('hide_note', { id: id, dni: dni }).done(function () {
                if (currentDni !== dni) return;
                loadNotes();
                notice('Observació ocultada.', false);
            }).fail(function (xhr) {
                if (currentDni !== dni) return;
                notice(errorMessage(xhr, 'No s’ha pogut ocultar l’observació.'), true);
            }).always(function () {
                noteMutationInFlight = false;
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
            if (!personalSaveInFlight) clearPersonalEditor();
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-academic-enrollment', function () {
            var match = /^info-academic-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openAcademicDetail(match[1]);
        });
        $(document).on('hide.bs.modal', '#prisma-modal-academic-enrollment', function (event) {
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
        $('.mainpanel').on('click', '#resultats-cerca .cns-factura', function () {
            if ($(this).hasClass('no-disponible') || $(this).hasClass('cns-factura-hide')) return;
            // The legacy row id contains the enrollment ID, not a fiscal number.
            // UC007 already supports this fragment and enforces its own ACL/POST.
            var match = /^factura-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            if (!$('#uc007-invoice-entry').length) {
                notice('La consulta directa de factures de la matrícula no està habilitada.', true);
                return;
            }
            window.location.assign('/alumnes/factura/#/enrollment/' + match[1]);
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-certificat, #resultats-cerca .cns-certificat-inscrit', function () {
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
        $('.mainpanel').on('click', '#modalConsultaCertificat .download-certificat', function (event) {
            event.preventDefault();
            if ($(this).hasClass('disabled')) return;
            downloadCertificate();
        });
        $('.mainpanel').on('hidden.bs.modal', '#modalConsultaCertificat', function () {
            certificateInstanceVersion += 1;
            certificatePreviewVersion += 1;
            if (certificatePreviewRequest && certificatePreviewRequest.readyState !== 4) {
                certificatePreviewRequest.abort();
            }
            certificate = null;
            $(this).find('.modal-body').empty();
        });
        $('.mainpanel').on('click', '#resultats-cerca .prisma-enrollment-kind', function () {
            var match = /^enrollment-kind-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openAcademicDetail(match[1], true);
        });
        $('.mainpanel').on('click', '#resultats-cerca .prisma-course-change-context', function () {
            if (!canEdit || personalSaveInFlight || !currentDni) return;
            var match = /^course-change-context-([1-9][0-9]{0,9})$/.exec(String($(this).attr('id') || ''));
            if (!match || Number(match[1]) > 2147483647) {
                notice('Identificador de matrícula invàlid.', true);
                return;
            }
            openCourseChangeContext(match[1]);
        });
        $('.mainpanel').on('click', '#resultats-cerca .prisma-cancellation-context', function () {
            if (!canEdit || personalSaveInFlight || !currentDni) return;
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
            $('.mainpanel').html(html);
            var hash = window.location.hash;
            var match = /^#\/([^/]+)$/.exec(hash);
            if (match) {
                var doc = decodeURIComponent(match[1]);
                $('#mostrar-alumne #dni').val(doc);
                search();
            }
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No s’ha pogut carregar el cercador d’alumnes.'), true);
        });
        $.ajax({
            url: '/ajax/menu.php', method: 'GET',
            data: { action: 'roles_edit', url: '/alumnes/mostrar-alumne/' },
            dataType: 'text'
        }).done(function (roles) {
            canEdit = !!String(roles || '').trim();
            enableVisibleEditors();
        }).fail(function () {
            canEdit = false;
            enableVisibleEditors();
        });
    });
}(jQuery));
