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
    var contactFields = {
        nom: 'nom-cercat',
        cognoms: 'cognoms-cercat',
        dni: 'dni-cercat',
        email: 'email-cercat',
        telefon: 'telefon-cercat',
        adreca: 'adreca-cercat',
        cp: 'codipostal-cercat',
        poblacio: 'poblacio-cercat',
        perfil: 'perfil-cercat',
        titulacio: 'titulacio-cercat'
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
        return 'RESULTATS DE LA CERCA PER ' + parts.join(' i ');
    }
    function enableVisibleEditors() {
        if (!canEdit) {
            $('#dades-personals .editar-apartat').hide();
            $('#observacions-generals .afegir-observacio, #observacions-generals .amagar-observacio').hide();
        }
        // A legacy enrollment editor could modify DATA_BAIXA and payment
        // fields, even if its button looked like an innocuous profile editor.
        $('#modalConsultaInformacio #dades-inscripcio .editar-apartat, '
            + '#modalConsultaInformacio #dades-pagament .editar-apartat').remove();
    }
    function showStudent(dni) {
        currentDni = String(dni || '').trim();
        if (!currentDni) return;
        notice('Carregant la informació de l’alumne…', false);
        request('student', { dni: currentDni, cercaPer: searchLabel }).done(function (html) {
            $('#resultats-cerca').html(html).show();
            notice('', false);
            enableVisibleEditors();
            $(document).trigger('prisma:alumne:loaded', [currentDni]);
            if (window.location.hash !== '#/' + encodeURIComponent(currentDni)) {
                history.replaceState(null, '', '#/' + encodeURIComponent(currentDni));
            }
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No es pot carregar la fitxa de l’alumne.'), true);
        });
    }
    function showList(ids, order, asc) {
        currentIds = ids;
        request('list', {
            ids: JSON.stringify(ids),
            orderBy: order || 'cog',
            asc: String(asc === 0 ? 0 : 1)
        }).done(function (html) {
            $('#resultats-cerca').html(html).show();
            notice(ids.length + ' alumnes trobats.', false);
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No s’ha pogut carregar la llista.'), true);
        });
    }
    function search() {
        var filters = collectFilters();
        if (!Object.keys(filters).length) {
            notice('Omple almenys un camp per fer la cerca.', true);
            return;
        }
        searchLabel = searchedText(filters);
        notice('Cercant alumnes…', false);
        request('search', { filters: JSON.stringify(filters) }).done(function (response) {
            var ids = Array.isArray(response.ids) ? response.ids : [];
            if (!ids.length) {
                $('#resultats-cerca').empty().hide();
                notice('No s’han trobat resultats.', false);
            } else if (ids.length === 1) {
                showStudent(ids[0]);
            } else {
                showList(ids, 'cog', 1);
            }
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No s’ha pogut completar la cerca.'), true);
        });
    }
    function showEnrollment(id) {
        notice('Carregant la matrícula…', false);
        request('enrollment', { idInsc: String(id) }).done(function (html) {
            var modal = document.getElementById('modalConsultaInformacio');
            if (!modal || !window.bootstrap || !window.bootstrap.Modal) {
                notice('No s’ha pogut obrir la finestra de la matrícula.', true);
                return;
            }
            $(modal).find('.modal-body').html(html);
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
            notice('', false);
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No es pot consultar aquesta matrícula.'), true);
        });
    }
    function loadNotes() {
        if (!currentDni) return;
        request('notes', { dni: currentDni }).done(function (html) {
            $('#observacions-generals').html(html);
            enableVisibleEditors();
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No s’han pogut actualitzar les observacions.'), true);
        });
    }
    function startContactEdit() {
        if (!canEdit || $('#dades-personals input[data-contact-edit]').length) return;
        $.each(contactFields, function (field, id) {
            if (field === 'dni') return; // Fiscal identity cannot change here.
            var $original = $('#dades-personals #' + id + '.no-edit');
            if (!$original.length) return;
            var value = $original.text().trim();
            var $input = $('<input type="text" class="form-control edit" data-contact-edit="1">');
            $input.attr('id', id).attr('name', id).val(value);
            $original.replaceWith($input);
        });
        $('#dades-personals .editar-apartat').removeClass('editar-apartat')
            .addClass('save-contact').text('save');
        $('#dades-personals .titol-apartat').append(
            '<i class="material-icons ml-2 cancel-contact" title="Descarta els canvis" role="button" tabindex="0">cancel</i>'
        );
    }
    function saveContact() {
        if (!canEdit || !currentDni) return;
        var id = $('#id-cercat').text().trim();
        var data = { id_insc: id };
        $.each(contactFields, function (field, fieldId) {
            data[field] = field === 'dni' ? $('#dni-cercat').text().trim()
                : $('#dades-personals #' + fieldId).val().trim();
        });
        if (!data.nom || !data.cognoms || !data.email) {
            notice('Revisa els camps obligatoris de les dades personals.', true);
            return;
        }
        notice('Desant dades personals…', false);
        write('contact', data).done(function () {
            showStudent(currentDni);
            notice('Dades personals desades a la matrícula WEB.', false);
        }).fail(function (xhr) {
            notice(errorMessage(xhr, 'No s’han pogut desar les dades personals.'), true);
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
            $('#mostrar-alumne input').val('');
            $('#mostrar-alumne .select .element-selected').text('');
            $('#mostrar-alumne .element-cercat-marcat').removeClass('element-cercat-marcat');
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
            $(this).text($all.is(':visible') ? 'Oculta tots els registres' : 'Mostra tots els registres');
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-informacio', function () {
            var id = String($(this).attr('id') || '').replace(/^info-/, '');
            if (/^[1-9][0-9]{0,9}$/.test(id)) showEnrollment(id);
        });
        $('.mainpanel').on('click', '#dades-personals .editar-apartat', startContactEdit);
        $('.mainpanel').on('click', '#dades-personals .save-contact', saveContact);
        $('.mainpanel').on('click', '#dades-personals .cancel-contact', function () {
            showStudent(currentDni);
        });
        $('.mainpanel').on('click', '#observacions-generals .afegir-observacio', createNoteEditor);
        $('.mainpanel').on('click', '#consulta-alumne-note-cancel', function () {
            $('#consulta-alumne-note-editor').remove();
        });
        $('.mainpanel').on('click', '#consulta-alumne-note-save', function () {
            var note = $('#consulta-alumne-note-text').val().trim();
            if (!note) {
                notice('Escriu el text de l’observació.', true);
                return;
            }
            write('add_note', { dni: currentDni, observacio: note }).done(function () {
                loadNotes();
                notice('Observació afegida.', false);
            }).fail(function (xhr) {
                notice(errorMessage(xhr, 'No s’ha pogut afegir l’observació.'), true);
            });
        });
        $('.mainpanel').on('click', '#observacions-generals .amagar-observacio', function () {
            if (!canEdit) return;
            var id = String($(this).attr('id') || '').replace(/^amagar-/, '');
            if (!/^[1-9][0-9]{0,9}$/.test(id) || !window.confirm('Vols ocultar aquesta observació?')) return;
            write('hide_note', { id: id, dni: currentDni }).done(function () {
                loadNotes();
                notice('Observació ocultada.', false);
            }).fail(function (xhr) {
                notice(errorMessage(xhr, 'No s’ha pogut ocultar l’observació.'), true);
            });
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-factura', function () {
            window.location.assign('/alumnes/factura/');
        });
        $('.mainpanel').on('click', '#resultats-cerca .cns-certificat, #resultats-cerca .cns-certificat-inscrit', function () {
            notice('La consulta del PDF de certificats requereix adaptar el generador original; no es generen documents des d’aquesta fitxa.', true);
        });
        $('.mainpanel').on('click', '#resultats-cerca .tipus', function () {
            notice('El detall de pagament d’aquest tipus d’inscripció es consulta al circuit SIF de pagaments.', false);
        });
        // Important: deliberately no listeners for .canvi-curs or
        // .donar-baixa. The corresponding controls are stripped on server.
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
