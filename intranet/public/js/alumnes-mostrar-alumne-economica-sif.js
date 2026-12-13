/* INTRANET-DEV DRAFT: read-only SIF UI. Release requires Comvive byte parity,
 * server authorization/CSRF and authenticated HTTP acceptance; flags remain OFF. */
(function (window, $) {
    'use strict';

    var endpoint = window.location.origin + '/ajax/alumnes/sifSituacioEconomica.php';
    var documentEndpoint = window.location.origin + '/ajax/alumnes/sifDocument.php';

    $(document).on('prisma:alumne:loaded', function () {
        var idInsc = firstEnrollmentIdFromDom();
        if (!idInsc) {
            removePanel();
            renderUnavailable('No s’ha pogut determinar una inscripció d’ancoratge per consultar el SIF.');
            return;
        }
        loadEconomicPosition(idInsc);
    });

    document.addEventListener('click', function (event) {
        var edit = event.target && event.target.closest
            ? event.target.closest('#dades-pagament .editar-apartat, #dades-pagament .save-result, #dades-pagament .send-result')
            : null;
        if (!edit) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        showError(
            'A_PAGAR, PAGAMENT, IDPAG i FACTURA_RELACIONADA són resum llegat. '
            + 'Els canvis econòmics s’han de fer des del flux SIF corresponent.'
        );
    }, true);

    function firstEnrollmentIdFromDom() {
        var result = 0;
        $('#resultats-cerca .tipus').each(function () {
            var parts = String($(this).attr('id') || '').split('-');
            var candidate = parseInt(parts[1], 10);
            if (Number.isInteger(candidate) && candidate > 0) {
                result = candidate;
                return false;
            }
        });
        return result;
    }

    function loadEconomicPosition(idInsc) {
        removePanel();
        $.ajax({
            url: endpoint,
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            data: JSON.stringify({ id_insc: idInsc }),
            headers: { 'X-CSRF-Token': $('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || '' }
        }).done(function (response) {
            if (response && response.resolution === 'FEATURE_DISABLED') {
                renderUnavailable(
                    'La lectura econòmica SIF està desactivada en aquest entorn. ' +
                    'Els camps econòmics legacy continuen bloquejats per evitar un fallback no canònic.'
                );
                return;
            }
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
        header.append($('<span>').addClass('badge bg-success').text('Només lectura · font canònica'));
        panel.append(header);

        var body = $('<div>').addClass('card-body');
        body.append(summaryCards(summary));
        body.append(
            $('<div>').addClass('alert alert-secondary mt-3').text(
                'La consulta agrega factures, cobraments, assignacions, moviments entre inscripcions i saldo. '
                + 'Els camps econòmics llegats no són l’autoritat canònica ni s’han d’editar directament.'
            )
        );

        appendInvoices(body, response.invoices || []);
        appendRectificationLinks(body, response.invoice_rectifications || []);
        appendDocuments(body, response.invoices || []);
        appendPayments(body, response.payments || []);
        appendAllocations(body, response.payment_allocations || []);
        appendFundMovements(body, response.fund_movements || []);
        appendCredits(body, response.credit_balances || []);
        appendPendingReview(body, response.pending_review || {});

        panel.append(body);
        $('#resultats-cerca').append(panel);
    }

    function summaryCards(summary) {
        var row = $('<div>').addClass('row g-2');
        [
            ['Cobrament confirmat', summary.confirmed_charge_total],
            ['Pendent de factures', summary.invoice_outstanding_total],
            ['Saldo disponible', summary.active_credit],
            ['Fons d’inscripcions', summary.enrollment_fund_available],
            ['Compensacions', summary.compensation_total],
            ['Devolucions', summary.refund_total]
        ].forEach(function (item) {
            var col = $('<div>').addClass('col-6 col-xl-4');
            var card = $('<div>').addClass('border rounded p-3 h-100');
            card.append($('<div>').addClass('small text-muted').text(item[0]));
            card.append($('<div>').addClass('fs-5 fw-semibold').text(money(item[1])));
            col.append(card);
            row.append(col);
        });
        return row;
    }

    function appendInvoices(parent, entries) {
        appendTable(parent, 'Factures normals i rectificatives', entries.map(function (entry) {
            var invoice = entry.invoice || {};
            return {
                numero: invoice.num_visible || invoice.uuid_factura || '',
                tipus: invoice.tipus_factura || '',
                abans: Number(invoice.emesa_abans_cobrament || 0) === 1 ? 'Sí' : 'No',
                cobrament: invoice.estat_cobrament || '',
                aeat: invoice.estat_aeat_factura || invoice.estat_aeat || '',
                total: invoice.totals ? money(invoice.totals.total) : '—'
            };
        }), [
            ['numero', 'Factura'],
            ['tipus', 'Tipus'],
            ['abans', 'Abans de cobrament'],
            ['cobrament', 'Cobrament'],
            ['aeat', 'AEAT'],
            ['total', 'Total']
        ]);
    }

    function appendRectificationLinks(parent, links) {
        var seen = {};
        var rows = [];
        links.forEach(function (link) {
            var rectUuid = String(link.UUID_FACTURA_RECTIFICATIVA || '');
            var origUuid = String(link.UUID_FACTURA_RECTIFICADA || '');
            var key = rectUuid + '|' + origUuid;
            if (!rectUuid || !origUuid || seen[key]) {
                return;
            }
            seen[key] = true;
            rows.push({
                original: link.RECTIFICADA_NUM_VISIBLE || origUuid,
                rectificativa: link.RECTIFICATIVA_NUM_VISIBLE || rectUuid,
                data: link.CREATED_AT || ''
            });
        });
        appendTable(parent, 'Relació original ↔ rectificatives', rows, [
            ['original', 'Original'],
            ['rectificativa', 'Rectificativa'],
            ['data', 'Data']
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
                    id: parseInt(documentRow.ID || documentRow.id, 10),
                    tipus: documentRow.TIPUS || documentRow.tipus || '',
                    estat: documentRow.ESTAT || documentRow.estat || '',
                    created_at: documentRow.CREATED_AT || documentRow.created_at || ''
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
                button.on('click', function () { downloadDocument(row.id); });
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
            headers: { 'Content-Type': 'application/json; charset=utf-8' },
            body: JSON.stringify({ document_id: documentId })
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
                return { blob: blob, filename: filename };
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
            hideLoading();
        }).catch(function (error) {
            hideLoading();
            showError(error.message || 'No s’ha pogut descarregar el document.');
        });
    }

    function appendPayments(parent, rows) {
        appendTable(parent, 'Moviments de cobrament i devolució', rows.map(function (row) {
            return {
                date: row.DATA_MOVIMENT || '',
                type: row.TIPUS_MOVIMENT || '',
                method: row.METODE || '',
                amount: money(row.IMPORT),
                state: row.ESTAT || ''
            };
        }), [
            ['date', 'Data'],
            ['type', 'Moviment'],
            ['method', 'Mètode'],
            ['amount', 'Import'],
            ['state', 'Estat']
        ]);
    }

    function appendAllocations(parent, rows) {
        appendTable(parent, 'Assignacions a factura', rows.map(function (row) {
            return {
                payment: row.UUID_PAYMENT || '',
                invoice: row.UUID_FACTURA || '',
                amount: money(row.IMPORT_ASSIGNAT),
                type: row.TIPUS_ASSIGNACIO || ''
            };
        }), [
            ['payment', 'Pagament'],
            ['invoice', 'Factura'],
            ['amount', 'Assignat'],
            ['type', 'Tipus']
        ]);
    }

    function appendFundMovements(parent, rows) {
        appendTable(parent, 'Moviments entre inscripcions / compensacions', rows.map(function (row) {
            var enrollment = '';
            if (row.ID_INSC_ORIGEN) enrollment += 'Origen ' + row.ID_INSC_ORIGEN;
            if (row.ID_INSC_DESTI) enrollment += (enrollment ? ' → ' : '') + 'Destí ' + row.ID_INSC_DESTI;
            return {
                date: row.CREATED_AT || '',
                type: row.MOVEMENT_TYPE || '',
                enrollment: enrollment,
                amount: money(row.IMPORT)
            };
        }), [
            ['date', 'Data'],
            ['type', 'Tipus'],
            ['enrollment', 'Inscripció'],
            ['amount', 'Import']
        ]);
    }

    function appendCredits(parent, rows) {
        appendTable(parent, 'Saldo', rows.map(function (row) {
            return {
                state: row.ESTAT || '',
                original: money(row.IMPORT_ORIGINAL),
                available: money(row.IMPORT_DISPONIBLE),
                review: row.REVIEW_AFTER || ''
            };
        }), [
            ['state', 'Estat'],
            ['original', 'Original'],
            ['available', 'Disponible'],
            ['review', 'Revisió']
        ]);
    }

    function appendPendingReview(parent, pending) {
        var rows = [
            { type: 'Pagaments pendents', count: count(pending.payment_transactions) },
            { type: 'Accions de pagament', count: count(pending.payment_actions) },
            { type: 'Reconciliacions', count: count(pending.reconciliation_items) },
            { type: 'Saldos en revisió', count: count(pending.credit_balances) },
            { type: 'Integritat del ledger', count: count(pending.ledger_integrity) }
        ].filter(function (row) { return row.count > 0; });
        if (pending.credit_attribution_requires_review === true) {
            rows.push({ type: 'Titularitat de saldos pendent de verificació per Facturació', count: '—' });
        }
        appendTable(parent, 'Pendent / revisió', rows, [
            ['type', 'Àrea'],
            ['count', 'Elements']
        ]);
    }

    function count(value) {
        return Array.isArray(value) ? value.length : 0;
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
        var headerRow = $('<tr>');
        columns.forEach(function (column) {
            headerRow.append($('<th>').text(column[1]));
        });
        table.append($('<thead>').append(headerRow));

        var tbody = $('<tbody>');
        rows.forEach(function (row) {
            var tr = $('<tr>');
            columns.forEach(function (column) {
                tr.append($('<td>').text(row[column[0]] == null ? '' : row[column[0]]));
            });
            tbody.append(tr);
        });

        table.append(tbody);
        wrapper.append($('<div>').addClass('table-responsive').append(table));
        parent.append(wrapper);
    }

    function money(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }
        var number = Number(value);
        if (!Number.isFinite(number)) {
            return String(value);
        }
        return number.toLocaleString('ca-ES', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' €';
    }

    function renderUnavailable(message) {
        removePanel();
        $('#resultats-cerca').append(
            $('<section>')
                .attr('id', 'uc042-sif-economic-panel')
                .addClass('alert alert-warning mt-4 mb-4')
                .text(message)
        );
    }

    function removePanel() {
        $('#uc042-sif-economic-panel').remove();
    }

    function hideLoading() {
        if (typeof amagarLoadingModal === 'function') {
            amagarLoadingModal();
        }
    }

    function showError(message) {
        if (typeof afegirHeaderModalError === 'function' && typeof mostrarModalError === 'function') {
            afegirHeaderModalError(message);
            mostrarModalError();
            return;
        }
        window.alert(message);
    }
}(window, window.jQuery));
