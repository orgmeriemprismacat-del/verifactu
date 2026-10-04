(function (window, $) {
    'use strict';

    var endpoint = 'https://intranet.prisma.cat/ajax/alumnes/sifFactures.php';
    var documentEndpoint = 'https://intranet.prisma.cat/ajax/alumnes/sifDocument.php';
    var fiscalCorrectionEndpoint = 'https://intranet.prisma.cat/ajax/sif/sifAeat.php';
    var fiscalCorrectionCsrf = String(window.sifFiscalCorrectionCsrf || '');

    window.uc007SifSearch = function (input) {
        var criteria = {};

        if (input.dni) criteria.participant_document = input.dni;
        if (input.email) criteria.participant_email = input.email;
        if (input.factRel) criteria.factura_relacionada = input.factRel;
        if (input.factNum) criteria.num_visible = input.factNum;

        $.ajax({
            url: endpoint,
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            data: JSON.stringify({
                action: 'search',
                criteria: criteria,
                limit: 50
            })
        }).done(function (response) {
            if (!response || response.ok !== true) {
                showSifError('No s\'ha pogut consultar el SIF.');
                return;
            }

            if ((response.count || 0) === 0) {
                legacySearch(input);
                return;
            }

            renderSifResults(response.results || [], input.cercaPer || '');
            amagarLoadingModal();
        }).fail(function (jqXHR) {
            var message = 'No s\'ha pogut consultar el SIF.';
            if (jqXHR.status === 401 || jqXHR.status === 403) {
                message = 'No tens autorització per consultar aquestes factures al SIF.';
            } else if (jqXHR.responseJSON && jqXHR.responseJSON.error) {
                message = jqXHR.responseJSON.error;
            }

            showSifError(message);
        });

        return true;
    };

    function legacySearch(input) {
        $.ajax({
            url: 'https://intranet.prisma.cat/ajax/alumnes/consultaUsuarisFacturaRelacionada.php',
            method: 'GET',
            data: {
                dni: input.dni || '',
                email: input.email || '',
                factRel: input.factRel || '',
                factNum: input.factNum || ''
            },
            dataType: 'html'
        }).done(function (dnies) {
            var lower = String(dnies).toLowerCase();

            if (lower.includes('error')) {
                showSifError('Hi ha hagut un error a l\'hora de fer la consulta llegada.');
                return;
            }

            if (String(dnies).includes('No') && String(dnies).includes('resultats')) {
                showSifError('No s\'han trobat resultats.');
                return;
            }

            var parts = String(dnies).split('#');
            var candidates = (parts[1] || '')
                .split('|')
                .map(function (value) { return value.trim(); })
                .filter(function (value) { return value !== ''; });

            if (candidates.length === 0) {
                showSifError('No s\'han trobat resultats.');
                return;
            }

            if (candidates.length > 2000) {
                showSifError('El volum de dades és massa gran. Afegeix algun filtre més.');
                return;
            }

            if (candidates.length === 1) {
                cercarUSuari(candidates[0]);
                return;
            }

            mostraLlistatUsuaris(candidates.join('|'), 'cog', 'asc');
        }).fail(function (jqXHR, textStatus, errorThrown) {
            amagarLoadingModal();
            if (typeof errorFunction === 'function') {
                errorFunction(
                    jqXHR,
                    textStatus,
                    errorThrown,
                    'Hi ha hagut un error a la consulta llegada: '
                );
                return;
            }

            showSifError('Hi ha hagut un error a la consulta llegada.');
        });
    }

    function renderSifResults(results, title) {
        var container = $('<div>').addClass('uc007-sif-results');
        var heading = $('<h5>').addClass('mb-3').text(title || 'FACTURES SIF');
        var badge = $('<span>')
            .addClass('badge badge-success ml-2')
            .text('SIF');
        heading.append(badge);
        container.append(heading);

        var responsive = $('<div>').addClass('table-responsive');
        var table = $('<table>').addClass('table table-sm table-hover');
        var thead = $('<thead>').append(
            $('<tr>')
                .append($('<th>').text('Factura'))
                .append($('<th>').text('Tipus'))
                .append($('<th>').text('Data'))
                .append($('<th>').text('Receptor'))
                .append($('<th>').text('Total'))
                .append($('<th>').text('Factura'))
                .append($('<th>').text('Cobrament'))
                .append($('<th>').text('AEAT'))
                .append($('<th>').text('Acció'))
        );
        var tbody = $('<tbody>');

        results.forEach(function (invoice) {
            var billing = invoice.billing || {};
            var totals = invoice.totals || {};
            var button = $('<button>')
                .attr('type', 'button')
                .addClass('btn btn-sm btn-outline-primary sif-cns-informacio')
                .attr('data-uuid', invoice.uuid_factura || '')
                .text('Informació');

            tbody.append(
                $('<tr>')
                    .append($('<td>').text(invoice.num_visible || ''))
                    .append($('<td>').text(invoice.tipus_factura || invoice.tipus_serie || ''))
                    .append($('<td>').text(invoice.data_emissio || ''))
                    .append($('<td>').text(billing.name || '—'))
                    .append($('<td>').text(totals.total || '—'))
                    .append($('<td>').text(invoice.estat_factura || '—'))
                    .append($('<td>').text(invoice.estat_cobrament || '—'))
                    .append($('<td>').text(invoice.estat_aeat || '—'))
                    .append($('<td>').append(button))
            );
        });

        table.append(thead).append(tbody);
        responsive.append(table);
        container.append(responsive);

        $('#resultats-cerca').off('.uc007sif');
        $('#resultats-cerca').empty().append(container).show();
        $('#resultats-cerca').on('click.uc007sif', '.sif-cns-informacio', function () {
            var uuid = String($(this).attr('data-uuid') || '');
            if (uuid !== '') {
                viewSifInvoice(uuid);
            }
        });
    }

    function viewSifInvoice(uuid) {
        mostrarModalLoading();

        $.ajax({
            url: endpoint,
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            data: JSON.stringify({
                action: 'view',
                uuid_factura: uuid
            })
        }).done(function (response) {
            if (!response || response.ok !== true) {
                showSifError('No s\'ha pogut obrir la factura SIF.');
                return;
            }

            renderSifInvoiceModal(response);
            amagarLoadingModal();
            $('#modalConsultaInformacio').modal('show');
        }).fail(function (jqXHR) {
            var message = 'No s\'ha pogut obrir la factura SIF.';
            if (jqXHR.status === 401 || jqXHR.status === 403) {
                message = 'No tens autorització per veure aquesta factura SIF.';
            } else if (jqXHR.responseJSON && jqXHR.responseJSON.error) {
                message = jqXHR.responseJSON.error;
            }

            showSifError(message);
        });
    }

    function renderSifInvoiceModal(view) {
        var invoice = view.invoice || {};
        var billing = invoice.billing || {};
        var totals = invoice.totals || {};
        var body = $('<div>').addClass('uc007-sif-view');

        body.append(
            $('<div>').addClass('alert alert-info').text(
                'Consulta SIF en mode només lectura. Les correccions, anul·lacions i documents es gestionen en fluxos separats.'
            )
        );

        body.append(section('Factura', [
            ['UUID', invoice.uuid_factura],
            ['Número visible', invoice.num_visible],
            ['Tipus', invoice.tipus_factura],
            ['Data emissió', invoice.data_emissio],
            ['Estat factura', invoice.estat_factura],
            ['Estat cobrament', invoice.estat_cobrament],
            ['Estat AEAT', invoice.estat_aeat],
            ['E_FACT', invoice.e_fact]
        ]));

        if (billing.name || billing.nif) {
            body.append(section('Receptor fiscal', [
                ['Nom / raó', billing.name],
                ['NIF / CIF', billing.nif],
                ['Adreça', billing.address],
                ['CP', billing.cp],
                ['Població', billing.city],
                ['Email', billing.email]
            ]));
        }

        if (totals.total !== undefined) {
            body.append(section('Imports', [
                ['Base', totals.import_base],
                ['Descompte', totals.discount],
                ['Base imposable', totals.taxable_base],
                ['Règim IVA', totals.iva_regim],
                ['IVA %', totals.iva_pct],
                ['IVA', totals.iva_import],
                ['Total', totals.total]
            ]));
        }

        appendRowsTable(body, 'Línies', view.lines || [], [
            ['CONCEPTE', 'Concepte'],
            ['DETALL', 'Detall'],
            ['QUANTITAT', 'Quantitat'],
            ['TOTAL', 'Total']
        ]);

        appendRowsTable(body, 'Moviments atribuïts', view.payments || [], [
            ['TIPUS_MOVIMENT', 'Moviment'],
            ['METODE', 'Mètode'],
            ['IMPORT_ASSIGNAT', 'Assignat'],
            ['ESTAT', 'Estat']
        ]);

        appendRowsTable(body, 'Rectificacions', view.rectifications || [], [
            ['RECTIFICATIVA_NUM_VISIBLE', 'Rectificativa'],
            ['RECTIFICADA_NUM_VISIBLE', 'Original'],
            ['MOTIU', 'Motiu'],
            ['MODE_RECTIFICACIO', 'Mode']
        ]);

        appendDocumentsTable(body, view.documents || []);
        appendFiscalActions(body, invoice);

        $('#modalConsultaInformacio .modal-body').empty().append(body);
        $('#modalConsultaInformacio .editar-apartat').remove();
    }

    function section(title, rows) {
        var wrapper = $('<div>').addClass('mb-4');
        wrapper.append($('<h6>').text(title));
        var dl = $('<dl>').addClass('row mb-0');

        rows.forEach(function (row) {
            var value = row[1];
            if (value === undefined || value === null || value === '') {
                return;
            }
            dl.append($('<dt>').addClass('col-sm-4').text(row[0]));
            dl.append($('<dd>').addClass('col-sm-8').text(String(value)));
        });

        wrapper.append(dl);
        return wrapper;
    }

    function appendRowsTable(parent, title, rows, columns) {
        if (!rows || rows.length === 0) {
            return;
        }

        var wrapper = $('<div>').addClass('mb-4');
        wrapper.append($('<h6>').text(title));
        var table = $('<table>').addClass('table table-sm');
        var head = $('<tr>');
        columns.forEach(function (column) {
            head.append($('<th>').text(column[1]));
        });
        table.append($('<thead>').append(head));

        var body = $('<tbody>');
        rows.forEach(function (row) {
            var tr = $('<tr>');
            columns.forEach(function (column) {
                var value = row[column[0]];
                tr.append($('<td>').text(value === null || value === undefined ? '' : String(value)));
            });
            body.append(tr);
        });

        table.append(body);
        wrapper.append($('<div>').addClass('table-responsive').append(table));
        parent.append(wrapper);
    }

    function appendDocumentsTable(parent, rows) {
        if (!rows || rows.length === 0) {
            return;
        }

        var wrapper = $('<div>').addClass('mb-4');
        wrapper.append($('<h6>').text('Documents registrats'));

        var table = $('<table>').addClass('table table-sm');
        table.append(
            $('<thead>').append(
                $('<tr>')
                    .append($('<th>').text('Tipus'))
                    .append($('<th>').text('Estat'))
                    .append($('<th>').text('Hash'))
                    .append($('<th>').text('Acció'))
            )
        );

        var tbody = $('<tbody>');
        rows.forEach(function (row) {
            var id = parseInt(row.ID, 10);
            var hash = String(row.HASH_FITXER || '');
            var button = $('<button>')
                .attr('type', 'button')
                .addClass('btn btn-sm btn-outline-primary')
                .text('Descarregar');

            if (!Number.isInteger(id) || id <= 0) {
                button.prop('disabled', true);
            } else {
                button.on('click', function () {
                    downloadSifDocument(id);
                });
            }

            tbody.append(
                $('<tr>')
                    .append($('<td>').text(row.TIPUS || ''))
                    .append($('<td>').text(row.ESTAT || ''))
                    .append($('<td>').text(hash.length > 20 ? hash.substring(0, 20) + '…' : hash))
                    .append($('<td>').append(button))
            );
        });

        table.append(tbody);
        wrapper.append($('<div>').addClass('table-responsive').append(table));
        parent.append(wrapper);
    }

    function downloadSifDocument(documentId) {
        mostrarModalLoading();

        fetch(documentEndpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json; charset=utf-8'
            },
            body: JSON.stringify({
                document_id: documentId
            })
        }).then(function (response) {
            if (!response.ok) {
                var message = 'No s\'ha pogut descarregar el document.';
                if (response.status === 403) message = 'No tens autorització per descarregar aquest document.';
                if (response.status === 409) message = 'El document no supera la comprovació d\'integritat.';
                if (response.status === 503) message = 'El document encara no està disponible.';
                throw new Error(message);
            }

            var disposition = response.headers.get('Content-Disposition') || '';
            var match = disposition.match(/filename="?([^";]+)"?/i);
            var filename = match ? match[1] : 'factura-document-' + documentId;

            return response.blob().then(function (blob) {
                return {
                    blob: blob,
                    filename: filename
                };
            });
        }).then(function (download) {
            var url = window.URL.createObjectURL(download.blob);
            var link = document.createElement('a');
            link.href = url;
            link.download = download.filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(url);
            amagarLoadingModal();
        }).catch(function (error) {
            showSifError(error.message || 'No s\'ha pogut descarregar el document.');
        });
    }

    function appendFiscalActions(parent, invoice) {
        var uuid = String(invoice.uuid_factura || '');
        if (uuid === '') {
            return;
        }

        var wrapper = $('<div>').addClass('card border-warning mb-4');
        var body = $('<div>').addClass('card-body');
        body.append($('<h6>').addClass('card-title').text('Correccions fiscals SIF'));
        body.append(
            $('<p>').addClass('small text-muted').text(
                'Una factura emesa no s’edita. Tria el circuit fiscal correcte: rectificativa, ' +
                'anul·lació del registre o subsanació del registre. F3 no forma part de l’abast de PrisMa.'
            )
        );

        var actions = $('<div>').addClass('d-flex flex-wrap gap-2 mb-3');
        [
            ['rectify', 'Crear rectificativa', 'btn-outline-warning'],
            ['cancel', 'Anul·lar registre', 'btn-outline-danger'],
            ['subsanate', 'Subsanar registre', 'btn-outline-secondary']
        ].forEach(function (item) {
            actions.append(
                $('<button>')
                    .attr('type', 'button')
                    .addClass('btn btn-sm ' + item[2] + ' mr-2 mb-2')
                    .text(item[1])
                    .on('click', function () {
                        renderFiscalCorrectionForm(body, invoice, item[0]);
                    })
            );
        });

        body.append(actions);
        body.append($('<div>').addClass('sif-fiscal-correction-form'));
        wrapper.append(body);
        parent.append(wrapper);
    }

    function renderFiscalCorrectionForm(container, invoice, action) {
        var target = container.find('.sif-fiscal-correction-form');
        target.empty();

        if (fiscalCorrectionCsrf === '') {
            target.append(
                $('<div>').addClass('alert alert-danger').text(
                    'No hi ha token de seguretat disponible per executar correccions fiscals.'
                )
            );
            return;
        }

        var form = $('<form>').attr('novalidate', 'novalidate');
        var title = {
            rectify: 'Nova factura rectificativa',
            cancel: 'Nou registre d’anul·lació',
            subsanate: 'Nou registre de subsanació'
        }[action] || 'Correcció fiscal';

        form.append($('<h6>').text(title));
        form.append(
            $('<div>').addClass('alert alert-warning small').text(
                'Aquesta acció genera un nou artefacte fiscal immutable. No modifica ni esborra el registre original.'
            )
        );

        form.append(textField('reason', 'Motiu fiscal', true));
        form.append(textField('detail', 'Detall / evidència', false));

        if (action === 'rectify') {
            form.append(textField('amount', 'Import rectificatiu signat', true, 'number', '0.01'));
            form.append(selectField('type', 'Tipus de rectificativa', [
                ['R1', 'R1 · Error fundat en dret / art. 80'],
                ['R2', 'R2'],
                ['R3', 'R3'],
                ['R4', 'R4'],
                ['R5', 'R5']
            ]));
            form.append(selectField('mode', 'Mètode de rectificació', [
                ['DIFERENCIES', 'Per diferències'],
                ['SUBSTITUCIO', 'Per substitució']
            ]));
        } else if (action === 'cancel') {
            form.append(selectField('cancellation_mode', 'Modalitat del registre', [
                ['NORMAL', 'Anul·lació normal'],
                ['RECHAZO_PREVIO', 'Alta prèvia rebutjada'],
                ['SIN_REGISTRO_PREVIO', 'Sense registre previ']
            ]));
        } else if (action === 'subsanate') {
            form.append(selectField('subsanation_kind', 'Tipus de subsanació', [
                ['SUBSANACION', 'Subsanació habitual'],
                ['RECHAZO_PREVIO', 'Rebuig previ'],
                ['SIN_REGISTRO_PREVIO', 'Sense registre previ'],
                ['SUBSANACION_RECHAZADA', 'Subsanació anterior rebutjada']
            ]));
            form.append(textField('correction_summary', 'Resum de la correcció', false));
        }

        var controls = $('<div>').addClass('d-flex gap-2');
        var submit = $('<button>')
            .attr('type', 'submit')
            .addClass('btn btn-sm btn-primary mr-2')
            .text('Confirmar i generar');
        var cancel = $('<button>')
            .attr('type', 'button')
            .addClass('btn btn-sm btn-outline-secondary')
            .text('Cancel·lar')
            .on('click', function () {
                target.empty();
            });
        controls.append(submit).append(cancel);
        form.append(controls);

        form.on('submit', function (event) {
            event.preventDefault();
            var request = {
                action: action,
                uuid_factura: String(invoice.uuid_factura || ''),
                csrf_token: fiscalCorrectionCsrf
            };
            form.serializeArray().forEach(function (field) {
                request[field.name] = field.value;
            });

            if (!request.reason || (action === 'rectify' && !request.amount)) {
                target.prepend(
                    $('<div>').addClass('alert alert-danger py-2').text(
                        'Completa els camps obligatoris abans de continuar.'
                    )
                );
                return;
            }

            submit.prop('disabled', true).text('Processant…');
            callFiscalCorrection(request).then(function (response) {
                target.empty().append(
                    $('<div>').addClass('alert alert-success').text(
                        action === 'rectify'
                            ? 'Factura rectificativa creada i encolada.'
                            : 'Nou registre fiscal creat i encolat per a l’AEAT.'
                    )
                );
                window.setTimeout(function () {
                    viewSifInvoice(String(invoice.uuid_factura || ''));
                }, 500);
            }).catch(function (error) {
                target.prepend(
                    $('<div>').addClass('alert alert-danger py-2').text(error.message)
                );
                submit.prop('disabled', false).text('Confirmar i generar');
            });
        });

        target.append(form);
    }

    function textField(name, label, required, type, step) {
        var group = $('<div>').addClass('form-group mb-3');
        var input = $('<input>')
            .attr('name', name)
            .attr('type', type || 'text')
            .addClass('form-control form-control-sm');
        if (required) input.attr('required', 'required');
        if (step) input.attr('step', step);
        group.append($('<label>').addClass('small font-weight-bold').text(label));
        group.append(input);
        return group;
    }

    function selectField(name, label, options) {
        var group = $('<div>').addClass('form-group mb-3');
        var select = $('<select>').attr('name', name).addClass('form-control form-control-sm');
        options.forEach(function (option) {
            select.append($('<option>').attr('value', option[0]).text(option[1]));
        });
        group.append($('<label>').addClass('small font-weight-bold').text(label));
        group.append(select);
        return group;
    }

    function callFiscalCorrection(payload) {
        return fetch(fiscalCorrectionEndpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json; charset=utf-8'},
            body: JSON.stringify(payload)
        }).then(function (response) {
            return response.json().catch(function () {
                return {ok: false, error: 'Resposta SIF no vàlida'};
            }).then(function (json) {
                if (!response.ok || json.ok === false) {
                    var message = json.error || 'No s’ha pogut completar la correcció fiscal.';
                    if (response.status === 403) {
                        message = 'No tens el rol necessari per executar correccions fiscals.';
                    } else if (response.status === 409) {
                        message = json.error || 'L’estat actual de la factura no permet aquesta correcció.';
                    }
                    throw new Error(message);
                }
                return json;
            });
        });
    }

    function showSifError(message) {
        amagarLoadingModal();
        afegirHeaderModalError('Alerta');
        afegirTextModalError(message);
        mostrarModalError();
    }
    var deepLinkUuid = new URLSearchParams(window.location.search).get('uuid_factura') || '';
    if (/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(deepLinkUuid)) {
        viewSifInvoice(deepLinkUuid);
    }
})(window, jQuery);
