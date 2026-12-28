/* INTRANET-DEV DRAFT: read-only SIF UI. Release requires Comvive byte parity,
 * server authorization/CSRF and authenticated HTTP acceptance; flags remain OFF. */
(function (window, $) {
    'use strict';

    var endpoint = window.location.origin + '/ajax/alumnes/sifSituacioEconomica.php';
    var documentEndpoint = window.location.origin + '/ajax/alumnes/sifDocument.php';

    var version = 0, pendingRead = null;
    function invalidate() {
        version += 1;
        if (pendingRead && pendingRead.readyState !== 4) pendingRead.abort();
        pendingRead = null;
        removePanel();
    }
    $(document).on('prisma:alumne:invalidated', invalidate);
    $(document).on('prisma:alumne:loaded', function () {
        invalidate();
        var idInsc = firstEnrollmentIdFromDom();
        if (!idInsc) {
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
        $('#resultats-cerca .cns-academic-enrollment').each(function () {
            var match = /^info-academic-([1-9][0-9]{0,9})$/.exec(String(this.id || ''));
            if (match && Number(match[1]) <= 2147483647) {
                result = Number(match[1]);
                return false;
            }
        });
        return result;
    }

    function loadEconomicPosition(idInsc) {
        var requestVersion = ++version;
        if (pendingRead && pendingRead.readyState !== 4) pendingRead.abort();
        renderUnavailable('Consultant la situació econòmica de l’alumne…', null, true);
        function retry(message) {
            renderUnavailable(message, function () {
                if (requestVersion === version && firstEnrollmentIdFromDom() === idInsc) loadEconomicPosition(idInsc);
            });
        }
        pendingRead = $.ajax({
            url: endpoint,
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            timeout: 15000,
            global: false,
            data: JSON.stringify({ id_insc: idInsc }),
            headers: { 'X-CSRF-Token': $('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || '' }
        }).done(function (response) {
            if (requestVersion !== version) return;
            if (response && response.resolution === 'FEATURE_DISABLED') {
                renderUnavailable(
                    'La lectura econòmica SIF està desactivada en aquest entorn. ' +
                    'Els camps econòmics legacy continuen bloquejats per evitar un fallback no canònic.'
                );
                return;
            }
            if (!validResponse(response, idInsc)) {
                retry('No s’ha pogut acreditar la situació econòmica SIF.');
                return;
            }
            removePanel();
            render(response);
        }).fail(function (jqXHR, reason) {
            if (requestVersion !== version || reason === 'abort') return;
            var failure = jqXHR.responseJSON || {};
            var reference = typeof failure.reference === 'string' && /^[a-f0-9]{16}$/.test(failure.reference)
                ? ' Referència: ' + failure.reference : '';
            if (jqXHR.status === 401) {
                renderUnavailable('La sessió o l’autorització de la consulta ja no és vàlida. Recarrega la pàgina i comprova la sessió.' + reference);
                return;
            }
            if (jqXHR.status === 403) {
                renderUnavailable((failure.error === 'SIF_ROLE_DENIED'
                    ? 'No tens permís de lectura de Consulta alumne a la intranet.'
                    : 'No tens autorització per consultar la situació econòmica SIF.') + reference);
                return;
            }
            if (jqXHR.status === 409) {
                renderUnavailable('El SIF ha detectat una discrepància en les dades de la situació econòmica. Cal revisar-la abans de tornar a consultar.' + reference);
                return;
            }
            if (jqXHR.status === 503 && failure.error === 'FEATURE_NOT_READY') {
                renderUnavailable('La consulta de la situació econòmica SIF no està habilitada en aquest entorn.' + reference);
                return;
            }
            if ([400,404,405,413,415,422].indexOf(jqXHR.status) !== -1) {
                renderUnavailable('No s’ha pogut validar la sol·licitud de situació econòmica. Comprova la fitxa.' + reference);
                return;
            }
            retry('La situació econòmica SIF no està disponible.' + reference);
        });
    }

    function record(value) {
        return value !== null && typeof value === 'object' && !Array.isArray(value);
    }

    function rows(value) {
        return Array.isArray(value) && value.every(record);
    }

    function validResponse(response, idInsc) {
        return record(response) && response.ok === true && response.read_only === true &&
            ['FULL', 'MINIMAL'].indexOf(response.projection) !== -1 &&
            record(response.person) && response.person.anchor_enrollment_id === idInsc &&
            record(response.summary) && record(response.pending_review) &&
            ['invoices', 'invoice_rectifications', 'payments', 'payment_allocations', 'fund_movements']
                .every(function (key) { return rows(response[key]); }) &&
            response.invoices.every(function (entry) {
                return record(entry.invoice) && rows(entry.documents);
            }) &&
            ['payment_transactions', 'payment_actions', 'reconciliation_items', 'credit_balances', 'ledger_integrity']
                .every(function (key) { return rows(response.pending_review[key]); });
    }

    function render(response) {
        var summary = response.summary;
        var panel = $('<section>')
            .attr('id', 'uc042-sif-economic-panel')
            .addClass('card v12-reader-panel');

        var header = $('<div>').addClass('card-header d-flex justify-content-between align-items-center');
        header.append($('<strong>').text('Situació econòmica SIF · conjunt de matrícules autoritzat'));
        header.append($('<span>').addClass('v12-reader-scope').text(response.projection === 'FULL' ? 'Només lectura · font canònica' : 'Lectura limitada · font canònica'));
        panel.append(header);

        var body = $('<div>').addClass('card-body');
        body.append(summaryCards(summary));
        body.append(
            $('<div>').addClass('alert alert-secondary mt-3').text(
                'Imports del conjunt retornat pel SIF, no atribuïbles automàticament a la matrícula seleccionada. '
                + 'Els pendents de factura no equivalen a tot el deute de matrícula. No es mostra disponibilitat de diners.'
            )
        );

        appendInvoices(body, response.invoices);
        appendRectificationLinks(body, response.invoice_rectifications);
        appendDocuments(body, response.invoices);
        appendPayments(body, response.payments);
        appendAllocations(body, response.payment_allocations);
        appendFundMovements(body, response.fund_movements);
        appendPendingReview(body, response.pending_review);

        panel.append(body);
        $('#resultats-cerca').append(panel);
    }

    function summaryCards(summary) {
        var row = $('<div>').addClass('row g-2');
        [
            ['Cobrament confirmat', summary.confirmed_charge_total],
            ['Pendent de factures', summary.invoice_outstanding_total],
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
                abans: String(invoice.emesa_abans_cobrament) === '1' ? 'Sí' : String(invoice.emesa_abans_cobrament) === '0' ? 'No' : '—',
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

    // The existing UC042 read gate and authenticated PDF handler also serve #2007.
    if (window.PrismaCourseChange) window.PrismaCourseChange.pdf = downloadDocument;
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
                idpag: row.IDPAG || '',
                amount: money(row.IMPORT),
                state: row.ESTAT || ''
            };
        }), [
            ['date', 'Data'],
            ['type', 'Moviment'],
            ['method', 'Mètode'],
            ['idpag', 'IDPAG'],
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

    function appendPendingReview(parent, pending) {
        var rows = [
            { type: 'Pagaments pendents', count: count(pending.payment_transactions) },
            { type: 'Accions de pagament', count: count(pending.payment_actions) },
            { type: 'Reconciliacions', count: count(pending.reconciliation_items) },
            { type: 'Crèdits pendents de revisió', count: count(pending.credit_balances) },
            { type: 'Integritat del ledger', count: count(pending.ledger_integrity) }
        ].filter(function (row) { return row.count > 0; });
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
        if (typeof value !== 'number' && (typeof value !== 'string' || !/^-?\d+(?:\.\d{1,2})?$/.test(value))) {
            return '—';
        }
        var number = Number(value);
        if (!Number.isFinite(number)) {
            return '—';
        }
        return number.toLocaleString('ca-ES', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' €';
    }

    function renderUnavailable(message, retry, loading) {
        removePanel();
        var panel = $('<section>').attr('id', 'uc042-sif-economic-panel').addClass('card v12-reader-panel');
        panel.append($('<div>').addClass('card-header').append($('<strong>').text('Situació econòmica SIF')));
        var body = $('<div>').addClass('card-body').attr('aria-live', 'polite');
        body.append($('<div>').addClass(loading ? 'v12-reader-status' : 'v12-reader-status v12-reader-warning').attr('role', 'status').text(message));
        if (retry) {
            body.append($('<button>').attr('type', 'button').addClass('btn btn-sm btn-outline-primary v12-reader-retry')
                .text('Torna a consultar').on('click', retry));
        }
        panel.append(body);
        $('#resultats-cerca').append(panel);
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

