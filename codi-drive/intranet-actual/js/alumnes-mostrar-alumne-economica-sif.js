(function (window, $) {
    'use strict';

    var endpoint = 'https://intranet.prisma.cat/ajax/alumnes/sifSituacioEconomica.php';
    var documentEndpoint = 'https://intranet.prisma.cat/ajax/alumnes/sifDocument.php';

    $(document).on('prisma:alumne:loaded', function (_event, dni) {
        var documentId = String(dni || '').trim();
        if (documentId === '') {
            return;
        }

        loadEconomicPosition(documentId);
    });

    document.addEventListener('click', function (event) {
        var edit = event.target && event.target.closest
            ? event.target.closest('#dades-pagament .editar-apartat, #dades-pagament .save-result')
            : null;

        if (!edit || !document.getElementById('uc042-sif-economic-panel')) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        showError(
            'Els camps A_PAGAR, PAGAMENT, IDPAG i FACTURA_RELACIONADA són resum llegat. '
            + 'Els canvis econòmics s’han de fer des del flux SIF corresponent.'
        );
    }, true);

    function loadEconomicPosition(documentId) {
        removePanel();

        $.ajax({
            url: endpoint,
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            data: JSON.stringify({
                student_document: documentId
            })
        }).done(function (response) {
            if (!response || response.ok !== true) {
                renderUnavailable('No s’ha pogut carregar la situació econòmica SIF.');
                return;
            }
            render(response);
        }).fail(function (jqXHR) {
            if (jqXHR.status === 401 || jqXHR.status === 403) {
                renderUnavailable('No tens autorització per consultar la situació econòmica SIF.');
                return;
            }

            renderUnavailable('La situació econòmica SIF no està disponible.');
        });
    }

    function render(response) {
        var summary = response.summary || {};
        var panel = $('<section>')
            .attr('id', 'uc042-sif-economic-panel')
            .addClass('card mt-4 mb-4 border-0 shadow-sm');

        var header = $('<div>').addClass('card-header d-flex justify-content-between align-items-center');
        header.append($('<strong>').text('Situació econòmica SIF'));
        header.append(
            $('<span>')
                .addClass('badge bg-success')
                .text('Només lectura · font canònica')
        );
        panel.append(header);

        var body = $('<div>').addClass('card-body');
        body.append(summaryCards(summary));

        var notice = $('<div>')
            .addClass('alert alert-secondary mt-3')
            .text(
                'A_PAGAR, PAGAMENT, IDPAG i FACTURA_RELACIONADA es mostren només com a dades llegades quan calgui; '
                + 'no són la font econòmica canònica ni s’han d’editar directament.'
            );
        body.append(notice);

        appendInvoices(body, response.invoices || []);
        appendRectificationLinks(body, response.invoices || []);
        appendDocuments(body, response.invoices || []);
        appendPayments(body, response.payments || []);
        appendFundMovements(body, response.fund_movements || []);
        appendCredits(body, response.credits || []);
        appendIncidents(body, response.incidents || []);

        panel.append(body);

        var anchor = $('#resultats-cerca');
        if (anchor.length) {
            anchor.append(panel);
        }
    }

    function summaryCards(summary) {
        var row = $('<div>').addClass('row g-2');
        [
            ['Facturat', summary.facturat],
            ['Cobrat assignat', summary.cobrat_assignat],
            ['Pendent', summary.pendent_calculat],
            ['Saldo disponible', summary.saldo_disponible]
        ].forEach(function (item) {
            var col = $('<div>').addClass('col-6 col-xl-3');
            var card = $('<div>').addClass('border rounded p-3 h-100');
            card.append($('<div>').addClass('small text-muted').text(item[0]));
            card.append($('<div>').addClass('fs-5 fw-semibold').text(money(item[1])));
            col.append(card);
            row.append(col);
        });

        return row;
    }

    function appendInvoices(parent, entries) {
        var rows = [];
        entries.forEach(function (entry) {
            var invoice = entry.invoice || {};
            rows.push({
                numero: invoice.num_visible || invoice.uuid_factura || '',
                tipus: invoice.tipus_factura || '',
                abans: Number(invoice.emesa_abans_cobrament || 0) === 1 ? 'Sí' : 'No',
                cobrament: invoice.estat_cobrament || '',
                aeat: invoice.estat_aeat || '',
                total: invoice.totals ? money(invoice.totals.total) : '',
                documents: String((entry.documents || []).length)
            });
        });

        appendTable(parent, 'Factures normals i rectificatives', rows, [
            ['numero', 'Factura'],
            ['tipus', 'Tipus'],
            ['abans', 'Abans de cobrament'],
            ['cobrament', 'Cobrament'],
            ['aeat', 'AEAT'],
            ['total', 'Total'],
            ['documents', 'Documents']
        ]);
    }

    function appendRectificationLinks(parent, entries) {
        var seen = {};
        var rows = [];

        entries.forEach(function (entry) {
            (entry.rectifications || []).forEach(function (link) {
                var rectUuid = String(link.uuid_factura_rectificativa || '');
                var origUuid = String(link.uuid_factura_rectificada || '');
                var key = rectUuid + '|' + origUuid;

                if (!rectUuid || !origUuid || seen[key]) {
                    return;
                }
                seen[key] = true;

                rows.push({
                    original: link.rectificada_num_visible || origUuid,
                    rectificativa: link.rectificativa_num_visible || rectUuid,
                    mode: link.mode_rectificacio || '',
                    motiu: link.motiu || ''
                });
            });
        });

        appendTable(parent, 'Relació original ↔ rectificatives', rows, [
            ['original', 'Original'],
            ['rectificativa', 'Rectificativa'],
            ['mode', 'Mode'],
            ['motiu', 'Motiu']
        ]);
    }

    function appendDocuments(parent, entries) {
        var documents = [];

        entries.forEach(function (entry) {
            var invoice = entry.invoice || {};
            var invoiceLabel = invoice.num_visible || invoice.uuid_factura || 'Factura';

            (entry.documents || []).forEach(function (documentRow) {
                documents.push({
                    invoice: invoiceLabel,
                    id: parseInt(documentRow.id, 10),
                    tipus: documentRow.tipus || '',
                    estat: documentRow.estat || '',
                    created_at: documentRow.created_at || ''
                });
            });
        });

        var wrapper = $('<div>').addClass('mt-4');
        wrapper.append($('<h6>').text('Documents PDF / QR / XML'));

        if (!documents.length) {
            wrapper.append($('<div>').addClass('text-muted small').text('Sense documents registrats.'));
            parent.append(wrapper);
            return;
        }

        var table = $('<table>').addClass('table table-sm align-middle mb-0');
        table.append(
            $('<thead>').append(
                $('<tr>')
                    .append($('<th>').text('Factura'))
                    .append($('<th>').text('Tipus'))
                    .append($('<th>').text('Estat'))
                    .append($('<th>').text('Data'))
                    .append($('<th>').text('Acció'))
            )
        );

        var tbody = $('<tbody>');
        documents.forEach(function (row) {
            var button = $('<button>')
                .attr('type', 'button')
                .addClass('btn btn-sm btn-outline-primary')
                .text('Descarrega');

            if (!Number.isInteger(row.id) || row.id <= 0) {
                button.prop('disabled', true);
            } else {
                button.on('click', function () {
                    downloadDocument(row.id);
                });
            }

            tbody.append(
                $('<tr>')
                    .append($('<td>').text(row.invoice))
                    .append($('<td>').text(row.tipus))
                    .append($('<td>').text(row.estat))
                    .append($('<td>').text(row.created_at))
                    .append($('<td>').append(button))
            );
        });

        table.append(tbody);
        wrapper.append($('<div>').addClass('table-responsive').append(table));
        parent.append(wrapper);
    }

    function downloadDocument(documentId) {
        if (typeof mostrarModalLoading === 'function') {
            mostrarModalLoading();
        }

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
                var message = 'No s’ha pogut descarregar el document.';
                if (response.status === 403) message = 'No tens autorització per descarregar aquest document.';
                if (response.status === 409) message = 'El document no supera la comprovació d’integritat.';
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

            if (typeof amagarLoadingModal === 'function') {
                amagarLoadingModal();
            }
        }).catch(function (error) {
            if (typeof amagarLoadingModal === 'function') {
                amagarLoadingModal();
            }
            showError(error.message || 'No s’ha pogut descarregar el document.');
        });
    }

    function appendPayments(parent, rows) {
        var projected = rows.map(function (row) {
            return {
                date: row.data_moviment || '',
                type: row.tipus_moviment || '',
                method: row.metode || '',
                amount: money(row.import),
                state: row.estat || ''
            };
        });

        appendTable(parent, 'Moviments de cobrament i devolució', projected, [
            ['date', 'Data'],
            ['type', 'Moviment'],
            ['method', 'Mètode'],
            ['amount', 'Import'],
            ['state', 'Estat']
        ]);
    }

    function appendFundMovements(parent, rows) {
        var projected = rows.map(function (row) {
            var enrollment = '';
            if (row.id_insc_origen) enrollment += 'Origen ' + row.id_insc_origen;
            if (row.id_insc_desti) enrollment += (enrollment ? ' → ' : '') + 'Destí ' + row.id_insc_desti;
            if (!enrollment && (row.origin_in_scope || row.destination_in_scope)) {
                enrollment = 'Moviment amb inscripció relacionada';
            }

            return {
                date: row.created_at || '',
                type: row.movement_type || '',
                enrollment: enrollment,
                amount: money(row.import)
            };
        });

        appendTable(parent, 'Moviments entre inscripcions / compensacions', projected, [
            ['date', 'Data'],
            ['type', 'Tipus'],
            ['enrollment', 'Inscripció'],
            ['amount', 'Import']
        ]);
    }

    function appendCredits(parent, rows) {
        var projected = rows.map(function (row) {
            return {
                state: row.ESTAT || '',
                original: money(row.IMPORT_ORIGINAL),
                available: money(row.IMPORT_DISPONIBLE),
                review: row.REVIEW_AFTER || ''
            };
        });

        appendTable(parent, 'Saldo', projected, [
            ['state', 'Estat'],
            ['original', 'Original'],
            ['available', 'Disponible'],
            ['review', 'Revisió']
        ]);
    }

    function appendIncidents(parent, rows) {
        var projected = rows.map(function (row) {
            return {
                type: row.TIPUS_INCIDENCIA || '',
                severity: row.SEVERITY || '',
                state: row.ESTAT || '',
                date: row.CREATED_AT || ''
            };
        });

        appendTable(parent, 'Incidències relacionades', projected, [
            ['type', 'Tipus'],
            ['severity', 'Severitat'],
            ['state', 'Estat'],
            ['date', 'Data']
        ]);
    }

    function appendTable(parent, title, rows, columns) {
        var wrapper = $('<div>').addClass('mt-4');
        wrapper.append($('<h6>').text(title));

        if (!rows.length) {
            wrapper.append($('<div>').addClass('text-muted small').text('Sense moviments registrats.'));
            parent.append(wrapper);
            return;
        }

        var table = $('<table>').addClass('table table-sm align-middle mb-0');
        var head = $('<tr>');
        columns.forEach(function (column) {
            head.append($('<th>').text(column[1]));
        });
        table.append($('<thead>').append(head));

        var body = $('<tbody>');
        rows.forEach(function (row) {
            var tr = $('<tr>');
            columns.forEach(function (column) {
                tr.append($('<td>').text(row[column[0]] == null ? '' : String(row[column[0]])));
            });
            body.append(tr);
        });

        table.append(body);
        wrapper.append($('<div>').addClass('table-responsive').append(table));
        parent.append(wrapper);
    }

    function renderUnavailable(message) {
        removePanel();
        var panel = $('<div>')
            .attr('id', 'uc042-sif-economic-panel')
            .addClass('alert alert-warning mt-4')
            .text(message);
        $('#resultats-cerca').append(panel);
    }

    function removePanel() {
        $('#uc042-sif-economic-panel').remove();
    }

    function money(value) {
        var parsed = Number(value || 0);
        if (!Number.isFinite(parsed)) {
            return String(value || '');
        }

        return parsed.toLocaleString('ca-ES', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' €';
    }

    function showError(message) {
        if (typeof afegirHeaderModalError === 'function'
            && typeof afegirTextModalError === 'function'
            && typeof mostrarModalError === 'function') {
            afegirHeaderModalError('Alerta');
            afegirTextModalError(message);
            mostrarModalError();
            return;
        }

        window.alert(message);
    }
})(window, jQuery);
