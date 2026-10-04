(function () {
    'use strict';

    var endpoint = '/ajax/alumnes/sifSituacioEconomica.php';
    var documentEndpoint = '/ajax/alumnes/sifDocument.php';
    var panelId = 'situacio-economica-sif';
    var activeEnrollmentId = null;
    var requestSequence = 0;

    document.addEventListener('click', routeInvoiceConsultationToSif, true);
    document.addEventListener('click', blockLegacyEconomicMutation, true);
    document.addEventListener('DOMContentLoaded', start);

    if (document.readyState !== 'loading') {
        start();
    }

    function start() {
        discoverStudent();
        lockLegacyPaymentSection();

        var root = document.getElementById('resultats-cerca') || document.body;
        if (!root || root.__uc042EconomyObserver) {
            return;
        }

        root.__uc042EconomyObserver = true;
        new MutationObserver(function () {
            discoverStudent();
            lockLegacyPaymentSection();
        }).observe(root, {
            childList: true,
            subtree: true
        });
    }

    function discoverStudent() {
        var idElement = document.getElementById('id-cercat');
        if (!idElement) {
            return;
        }

        var value = valueOf(idElement);
        var idInsc = parseInt(value, 10);
        if (!Number.isInteger(idInsc) || idInsc <= 0 || idInsc === activeEnrollmentId) {
            return;
        }

        activeEnrollmentId = idInsc;
        loadEconomy(idInsc);
    }

    function loadEconomy(idInsc) {
        var sequence = ++requestSequence;
        var panel = ensurePanel();
        if (!panel) {
            return;
        }

        panel.innerHTML =
            '<div class="d-flex align-items-center justify-content-center py-4">' +
                '<div class="spinner-border spinner-border-sm me-2" role="status"></div>' +
                '<span>Carregant situació econòmica canònica del SIF…</span>' +
            '</div>';

        fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json; charset=utf-8',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                id_insc: idInsc
            })
        }).then(function (response) {
            return response.json().catch(function () {
                return {
                    ok: false,
                    error: 'Resposta no vàlida del servei econòmic SIF'
                };
            }).then(function (payload) {
                return {
                    status: response.status,
                    payload: payload
                };
            });
        }).then(function (result) {
            if (sequence !== requestSequence) {
                return;
            }

            if (result.payload && result.payload.resolution === 'FEATURE_DISABLED') {
                panel.innerHTML =
                    '<div class="alert alert-secondary mb-0">' +
                    'La nova consulta econòmica SIF està desactivada en aquest entorn.' +
                    '</div>';
                return;
            }

            if (result.status >= 400 || !result.payload || result.payload.ok !== true) {
                throw new Error(
                    result.payload && result.payload.error
                        ? result.payload.error
                        : 'No s\'ha pogut consultar la situació econòmica SIF'
                );
            }

            render(panel, result.payload);
        }).catch(function (error) {
            if (sequence !== requestSequence) {
                return;
            }

            panel.innerHTML =
                '<div class="alert alert-danger mb-0">' +
                    '<strong>Economia SIF no disponible.</strong> ' +
                    escapeHtml(error.message || 'Error desconegut') +
                    '<br><small>No es fa fallback a A_PAGAR/PAGAMENT/IDPAG com a veritat econòmica.</small>' +
                '</div>';
        });
    }

    function ensurePanel() {
        var existing = document.getElementById(panelId);
        if (existing) {
            return existing;
        }

        var personal = document.getElementById('dades-personals');
        if (!personal || !personal.parentNode) {
            return null;
        }

        var wrapper = document.createElement('section');
        wrapper.id = panelId;
        wrapper.className = 'w-100 px-2 px-lg-4 my-4';
        personal.parentNode.insertBefore(wrapper, personal.nextSibling);
        return wrapper;
    }

    function normalizeCanonicalData(data) {
        data = data && typeof data === 'object' ? data : {};
        if (data.read_model_version) return data;
        var outstandingByInvoice = {};
        (Array.isArray(data.invoice_outstanding) ? data.invoice_outstanding : []).forEach(function (row) {
            outstandingByInvoice[String(row.uuid_factura || '')] = row;
        });
        var rectificationsByInvoice = {};
        (Array.isArray(data.invoice_rectifications) ? data.invoice_rectifications : []).forEach(function (row) {
            var original = String(row.UUID_FACTURA_RECTIFICADA || '');
            var rectification = String(row.UUID_FACTURA_RECTIFICATIVA || '');
            var projected = {
                rectified_uuid: original,
                rectified_number: row.RECTIFICADA_NUM_VISIBLE || original,
                rectification_uuid: rectification,
                rectification_number: row.RECTIFICATIVA_NUM_VISIBLE || rectification
            };
            if (original) (rectificationsByInvoice[original] = rectificationsByInvoice[original] || []).push(projected);
            if (rectification) (rectificationsByInvoice[rectification] = rectificationsByInvoice[rectification] || []).push(projected);
        });
        var invoices = (Array.isArray(data.invoices) ? data.invoices : []).map(function (view) {
            var invoice = view && view.invoice ? view.invoice : {};
            var uuid = String(invoice.uuid_factura || '');
            var outstanding = outstandingByInvoice[uuid] || {};
            var fiscal = view && view.fiscal_record ? view.fiscal_record : {};
            var qrUrl = fiscal.QR_URL || fiscal.VERIFACTU_QR_URL || fiscal.qr_url || '';
            return {
                uuid_factura: uuid,
                num_visible: invoice.num_visible || uuid,
                invoice_type: invoice.tipus_factura || '',
                total: invoice.totals && invoice.totals.total !== undefined ? invoice.totals.total : 0,
                allocated_net: outstanding.net_allocated !== undefined ? outstanding.net_allocated : 0,
                pending: outstanding.outstanding !== undefined ? outstanding.outstanding : 0,
                payment_status: invoice.estat_cobrament || '',
                aeat_status: invoice.estat_aeat_registre || invoice.estat_aeat || '',
                issued_before_payment: invoice.is_before_payment === true || Number(invoice.emesa_abans_cobrament || 0) === 1,
                rectifications: rectificationsByInvoice[uuid] || [],
                documents: (Array.isArray(view.documents) ? view.documents : []).map(function (document) {
                    return { document_id: document.ID, type: document.TIPUS || 'DOC' };
                }),
                qr: qrUrl ? { url: qrUrl } : null
            };
        });
        var summary = data.summary || {};
        var invoicedNet = invoices.reduce(function (total, invoice) { return total + Number(invoice.total || 0); }, 0);
        var pendingReview = data.pending_review || {};
        var incidents = [];
        [
            ['PAYMENT_TRANSACTION', pendingReview.payment_transactions],
            ['PAYMENT_ACTION', pendingReview.payment_actions],
            ['RECONCILIATION', pendingReview.reconciliation_items],
            ['CREDIT_BALANCE', pendingReview.credit_balances],
            ['LEDGER_INTEGRITY', pendingReview.ledger_integrity]
        ].forEach(function (group) {
            var rows = Array.isArray(group[1]) ? group[1] : [];
            if (rows.length) incidents.push({
                created_at: '', type: group[0], severity: 'REVIEW', status: 'PENDING',
                resource_type: group[0], resource_id: '',
                details: String(rows.length) + ' element(s) pendent(s) de revisió'
            });
        });
        return {
            ok: data.ok === true,
            read_only: data.read_only === true,
            read_model_version: 'STUDENT-ECONOMIC-READ-CANONICAL',
            summary: {
                invoiced_net: invoicedNet,
                collected_net: summary.confirmed_charge_total || 0,
                pending: summary.invoice_outstanding_total === null ? 0 : (summary.invoice_outstanding_total || 0),
                credit_available: summary.active_credit || 0,
                invoice_count: invoices.length,
                issued_before_payment_count: invoices.filter(function (invoice) { return invoice.issued_before_payment; }).length,
                rectification_count: Array.isArray(data.invoice_rectifications) ? data.invoice_rectifications.length : 0
            },
            enrollments: (Array.isArray(data.enrollments) ? data.enrollments : []).map(function (row) {
                return {
                    id: row.ID, type: row.PERFIL || row.TIPUS || '',
                    year: row.ANY || row.ANY_EDICIO || '', month: row.MES || row.MES_EDICIO || '',
                    course: row.CURS || row.NOM_CURS || '', group: row.GRUP || '',
                    status: row.INSC_CURS || row.ESTAT || '', enrolled_at: row.DATA_INSC || row.CREATED_AT || ''
                };
            }),
            invoices: invoices,
            payments: (Array.isArray(data.payments) ? data.payments : []).map(function (row) {
                return { movement_date: row.DATA_MOVIMENT || row.CREATED_AT || '', movement_type: row.TIPUS_MOVIMENT || '',
                    method: row.METODE || row.METHOD || '', amount: row.IMPORT || 0, status: row.ESTAT || '',
                    provider_ref: row.PROVIDER_REF || '', bank_reference: row.BANK_REFERENCE || '', ds_order: row.DS_ORDER || '' };
            }),
            payment_allocations: (Array.isArray(data.payment_allocations) ? data.payment_allocations : []).map(function (row) {
                return { uuid_factura: row.UUID_FACTURA || '', movement_type: row.TIPUS_MOVIMENT || '',
                    amount: row.IMPORT_ASSIGNAT || 0, allocation_type: row.TIPUS_ASSIGNACIO || '', created_at: row.CREATED_AT || '' };
            }),
            fund_movements: (Array.isArray(data.fund_movements) ? data.fund_movements : []).map(function (row) {
                return { created_at: row.CREATED_AT || '', movement_type: row.MOVEMENT_TYPE || '',
                    origin_enrollment_id: row.ID_INSC_ORIGEN, destination_enrollment_id: row.ID_INSC_DESTI,
                    amount: row.IMPORT || 0, operation_uuid: row.UUID_OPERATION || '', uuid_movement: row.UUID_MOVEMENT || '' };
            }),
            credits: (Array.isArray(data.credit_balances) ? data.credit_balances : []).map(function (row) {
                return { created_at: row.CREATED_AT || '', source_type: row.SOURCE_TYPE || '',
                    original_amount: row.IMPORT_ORIGINAL || 0, available_amount: row.IMPORT_DISPONIBLE || 0,
                    status: row.ESTAT || '', review_after: row.REVIEW_AFTER || '' };
            }),
            incidents: incidents
        };
    }

    function render(panel, data) {
        data = normalizeCanonicalData(data);
        var summary = data.summary || {};
        var invoices = Array.isArray(data.invoices) ? data.invoices : [];
        var payments = Array.isArray(data.payments) ? data.payments : [];
        var allocations = Array.isArray(data.payment_allocations) ? data.payment_allocations : [];
        var funds = Array.isArray(data.fund_movements) ? data.fund_movements : [];
        var credits = Array.isArray(data.credits) ? data.credits : [];
        var incidents = Array.isArray(data.incidents) ? data.incidents : [];
        var enrollments = Array.isArray(data.enrollments) ? data.enrollments : [];

        panel.innerHTML =
            '<div class="card border-primary">' +
                '<div class="card-header bg-white d-flex flex-column flex-lg-row justify-content-between gap-2">' +
                    '<div>' +
                        '<h4 class="mb-1">Situació econòmica · SIF</h4>' +
                        '<div class="text-muted small">' +
                            'Read model ' + escapeHtml(data.read_model_version || '') +
                            ' · només lectura · fonts canòniques fiscals i de cobrament' +
                        '</div>' +
                    '</div>' +
                    '<span class="badge text-bg-primary align-self-lg-center">CANÒNIC SIF</span>' +
                '</div>' +
                '<div class="card-body">' +
                    '<div class="alert alert-warning py-2">' +
                        '<strong>Important:</strong> A_PAGAR, PAGAMENT, IDPAG, FACTURA_RELACIONADA, DATA PAG i forma_pagament ' +
                        'queden fora del càlcul econòmic i no són editables des de Mostrar alumne.' +
                    '</div>' +
                    summaryCards(summary) +
                    actionBoundary() +
                    enrollmentSection(enrollments) +
                    invoiceSection(invoices) +
                    movementSection(payments, allocations, funds) +
                    creditSection(credits) +
                    incidentSection(incidents) +
                '</div>' +
            '</div>';

        panel.addEventListener('click', function (event) {
            var button = event.target.closest('[data-sif-document-id]');
            if (!button) {
                return;
            }

            event.preventDefault();
            var documentId = parseInt(button.getAttribute('data-sif-document-id'), 10);
            if (Number.isInteger(documentId) && documentId > 0) {
                downloadDocument(documentId, button);
            }
        });
    }

    function summaryCards(summary) {
        var cards = [
            ['Facturat net', money(summary.invoiced_net)],
            ['Cobrat net', money(summary.collected_net)],
            ['Pendent', money(summary.pending)],
            ['Saldo disponible', money(summary.credit_available)]
        ];

        return '<div class="row g-2 mb-3">' + cards.map(function (card) {
            return '<div class="col-6 col-xl-3">' +
                '<div class="border rounded p-3 h-100">' +
                    '<div class="small text-muted">' + escapeHtml(card[0]) + '</div>' +
                    '<div class="fs-4 fw-semibold">' + escapeHtml(card[1]) + '</div>' +
                '</div>' +
            '</div>';
        }).join('') + '</div>' +
        '<div class="small text-muted mb-3">' +
            'Factures: ' + number(summary.invoice_count) +
            ' · abans de cobrament: ' + number(summary.issued_before_payment_count) +
            ' · rectificatives: ' + number(summary.rectification_count) +
        '</div>';
    }

    function actionBoundary() {
        return '<div class="border rounded p-3 mb-3">' +
            '<div class="fw-semibold mb-2">Accions econòmiques</div>' +
            '<div class="small">' +
                'La fitxa és de consulta. Canvi de curs, baixa, cobrament, devolució, ús de saldo i rectificació ' +
                'han d\'entrar pels seus fluxos SIF amb preview/confirmació i idempotència; aquesta vista no escriu cap camp legacy.' +
            '</div>' +
        '</div>';
    }

    function enrollmentSection(rows) {
        if (!rows.length) {
            return details('Inscripcions vinculades', '<div class="text-muted">Sense inscripcions.</div>', false);
        }

        var body = '<div class="table-responsive"><table class="table table-sm align-middle">' +
            '<thead><tr><th>ID</th><th>Tipus</th><th>Edició</th><th>Grup</th><th>Estat</th><th>Data</th></tr></thead><tbody>';

        rows.forEach(function (row) {
            body += '<tr>' +
                '<td>' + number(row.id) + '</td>' +
                '<td>' + escapeHtml(row.type || '') + '</td>' +
                '<td>' + escapeHtml(joinCourse(row)) + '</td>' +
                '<td>' + escapeHtml(row.group || '') + '</td>' +
                '<td>' + escapeHtml(row.status || '') + '</td>' +
                '<td>' + escapeHtml(row.enrolled_at || '') + '</td>' +
            '</tr>';
        });

        body += '</tbody></table></div>';
        return details('Inscripcions vinculades (' + rows.length + ')', body, false);
    }

    function invoiceSection(rows) {
        if (!rows.length) {
            return details('Factures', '<div class="text-muted">No hi ha factures SIF vinculades a aquestes inscripcions.</div>', true);
        }

        var body = '<div class="table-responsive"><table class="table table-sm align-middle">' +
            '<thead><tr>' +
                '<th>Factura</th><th>Tipus</th><th>Total</th><th>Cobrat assignat</th><th>Pendent</th>' +
                '<th>Cobrament</th><th>AEAT</th><th>Relacions</th><th>Documents</th><th></th>' +
            '</tr></thead><tbody>';

        rows.forEach(function (invoice) {
            var flags = invoice.issued_before_payment
                ? '<span class="badge text-bg-warning ms-1">ABANS COBRAMENT</span>'
                : '';
            var relations = renderRectificationRelations(invoice.rectifications || []);
            var documents = renderDocuments(invoice.documents || []);
            var qr = invoice.qr && invoice.qr.url
                ? '<a class="btn btn-sm btn-outline-secondary ms-1" target="_blank" rel="noopener noreferrer" href="' +
                    escapeAttribute(invoice.qr.url) + '">QR AEAT</a>'
                : '';

            body += '<tr>' +
                '<td><strong>' + escapeHtml(invoice.num_visible || '') + '</strong>' + flags + '</td>' +
                '<td>' + escapeHtml(invoice.invoice_type || '') + '</td>' +
                '<td>' + escapeHtml(money(invoice.total)) + '</td>' +
                '<td>' + escapeHtml(money(invoice.allocated_net)) + '</td>' +
                '<td>' + escapeHtml(money(invoice.pending)) + '</td>' +
                '<td>' + badge(invoice.payment_status) + '</td>' +
                '<td>' + badge(invoice.aeat_status) + '</td>' +
                '<td>' + relations + '</td>' +
                '<td>' + documents + qr + '</td>' +
                '<td><a class="btn btn-sm btn-outline-primary" href="/alumnes/factura/#/uuid/' +
                    encodeURIComponent(invoice.uuid_factura || '') + '">Obrir SIF</a></td>' +
            '</tr>';
        });

        body += '</tbody></table></div>';
        return details('Factures SIF (' + rows.length + ')', body, true);
    }

    function movementSection(payments, allocations, funds) {
        var body = '';

        body += '<h6>Transaccions de cobrament</h6>';
        if (!payments.length) {
            body += '<div class="text-muted mb-3">Sense payment_transaction relacionats.</div>';
        } else {
            body += '<div class="table-responsive mb-3"><table class="table table-sm">' +
                '<thead><tr><th>Data</th><th>Tipus</th><th>Mètode</th><th>Import</th><th>Estat</th><th>Referència</th></tr></thead><tbody>';
            payments.forEach(function (payment) {
                body += '<tr>' +
                    '<td>' + escapeHtml(payment.movement_date || '') + '</td>' +
                    '<td>' + escapeHtml(payment.movement_type || '') + '</td>' +
                    '<td>' + escapeHtml(payment.method || '') + '</td>' +
                    '<td>' + escapeHtml(money(payment.amount)) + '</td>' +
                    '<td>' + badge(payment.status) + '</td>' +
                    '<td>' + escapeHtml(payment.provider_ref || payment.bank_reference || payment.ds_order || '') + '</td>' +
                '</tr>';
            });
            body += '</tbody></table></div>';
        }

        body += '<h6>Assignacions a factura</h6>';
        if (!allocations.length) {
            body += '<div class="text-muted mb-3">Sense payment_allocation relacionats.</div>';
        } else {
            body += '<div class="table-responsive mb-3"><table class="table table-sm">' +
                '<thead><tr><th>Factura</th><th>Moviment</th><th>Import</th><th>Tipus assignació</th><th>Data</th></tr></thead><tbody>';
            allocations.forEach(function (allocation) {
                body += '<tr>' +
                    '<td>' + shortUuid(allocation.uuid_factura) + '</td>' +
                    '<td>' + escapeHtml(allocation.movement_type || '') + '</td>' +
                    '<td>' + escapeHtml(money(allocation.amount)) + '</td>' +
                    '<td>' + escapeHtml(allocation.allocation_type || '') + '</td>' +
                    '<td>' + escapeHtml(allocation.created_at || '') + '</td>' +
                '</tr>';
            });
            body += '</tbody></table></div>';
        }

        body += '<h6>Ledger per inscripció</h6>';
        if (!funds.length) {
            body += '<div class="text-muted">Sense enrollment_fund_movement relacionats.</div>';
        } else {
            body += '<div class="table-responsive"><table class="table table-sm">' +
                '<thead><tr><th>Data</th><th>Tipus</th><th>Origen</th><th>Destí</th><th>Import</th><th>Operació</th></tr></thead><tbody>';
            funds.forEach(function (movement) {
                body += '<tr>' +
                    '<td>' + escapeHtml(movement.created_at || '') + '</td>' +
                    '<td>' + escapeHtml(movement.movement_type || '') + '</td>' +
                    '<td>' + numberOrDash(movement.origin_enrollment_id) + '</td>' +
                    '<td>' + numberOrDash(movement.destination_enrollment_id) + '</td>' +
                    '<td>' + escapeHtml(money(movement.amount)) + '</td>' +
                    '<td>' + shortUuid(movement.operation_uuid || movement.uuid_movement) + '</td>' +
                '</tr>';
            });
            body += '</tbody></table></div>';
        }

        return details('Moviments econòmics (' + (payments.length + funds.length) + ')', body, false);
    }

    function creditSection(rows) {
        if (!rows.length) {
            return details('Saldo disponible', '<div class="text-muted">No hi ha credit_balance relacionat.</div>', false);
        }

        var body = '<div class="table-responsive"><table class="table table-sm">' +
            '<thead><tr><th>Creat</th><th>Origen</th><th>Original</th><th>Disponible</th><th>Estat</th><th>Revisió</th></tr></thead><tbody>';

        rows.forEach(function (credit) {
            body += '<tr>' +
                '<td>' + escapeHtml(credit.created_at || '') + '</td>' +
                '<td>' + escapeHtml(credit.source_type || '') + '</td>' +
                '<td>' + escapeHtml(money(credit.original_amount)) + '</td>' +
                '<td><strong>' + escapeHtml(money(credit.available_amount)) + '</strong></td>' +
                '<td>' + badge(credit.status) + '</td>' +
                '<td>' + escapeHtml(credit.review_after || '') + '</td>' +
            '</tr>';
        });

        body += '</tbody></table></div>';
        return details('Saldo / credit_balance (' + rows.length + ')', body, false);
    }

    function incidentSection(rows) {
        if (!rows.length) {
            return details('Incidències relacionades', '<div class="text-muted">Sense incidències SIF relacionades.</div>', false);
        }

        var body = '<div class="table-responsive"><table class="table table-sm">' +
            '<thead><tr><th>Data</th><th>Tipus</th><th>Severitat</th><th>Estat</th><th>Recurs</th><th>Detall</th></tr></thead><tbody>';

        rows.forEach(function (incident) {
            body += '<tr>' +
                '<td>' + escapeHtml(incident.created_at || '') + '</td>' +
                '<td>' + escapeHtml(incident.type || '') + '</td>' +
                '<td>' + badge(incident.severity) + '</td>' +
                '<td>' + badge(incident.status) + '</td>' +
                '<td>' + escapeHtml((incident.resource_type || '') + ' ' + (incident.resource_id || '')) + '</td>' +
                '<td>' + escapeHtml(incident.details || '') + '</td>' +
            '</tr>';
        });

        body += '</tbody></table></div>';
        return details('Incidències relacionades (' + rows.length + ')', body, false);
    }

    function details(title, body, open) {
        return '<details class="border rounded p-3 mb-3"' + (open ? ' open' : '') + '>' +
            '<summary class="fw-semibold">' + escapeHtml(title) + '</summary>' +
            '<div class="pt-3">' + body + '</div>' +
        '</details>';
    }

    function renderRectificationRelations(rows) {
        if (!rows.length) {
            return '<span class="text-muted">—</span>';
        }

        return rows.map(function (row) {
            return '<div class="small">' +
                escapeHtml(row.rectified_number || shortUuid(row.rectified_uuid)) +
                ' → ' +
                escapeHtml(row.rectification_number || shortUuid(row.rectification_uuid)) +
            '</div>';
        }).join('');
    }

    function renderDocuments(rows) {
        if (!rows.length) {
            return '<span class="text-muted">—</span>';
        }

        return rows.map(function (document) {
            return '<button type="button" class="btn btn-sm btn-outline-secondary me-1 mb-1" ' +
                'data-sif-document-id="' + number(document.document_id) + '">' +
                escapeHtml(document.type || 'DOC') +
            '</button>';
        }).join('');
    }

    function downloadDocument(documentId, button) {
        var previous = button.disabled;
        button.disabled = true;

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
                return response.json().catch(function () {
                    return {};
                }).then(function (payload) {
                    throw new Error(payload.error || 'No s\'ha pogut descarregar el document');
                });
            }

            var disposition = response.headers.get('Content-Disposition') || '';
            var match = disposition.match(/filename="?([^";]+)"?/i);
            var filename = match ? match[1] : 'factura-document-' + documentId;

            return response.blob().then(function (blob) {
                var url = window.URL.createObjectURL(blob);
                var link = document.createElement('a');
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(url);
            });
        }).catch(function (error) {
            window.alert(error.message || 'No s\'ha pogut descarregar el document');
        }).finally(function () {
            button.disabled = previous;
        });
    }

    function routeInvoiceConsultationToSif(event) {
        var target = event.target && event.target.closest
            ? event.target.closest('.cns-factura')
            : null;

        if (!target) {
            return;
        }

        var parts = String(target.id || '').split('-');
        var idInsc = parts.length > 1 ? parseInt(parts[1], 10) : 0;
        if (!Number.isInteger(idInsc) || idInsc <= 0) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();

        activeEnrollmentId = idInsc;
        loadEconomy(idInsc);

        window.setTimeout(function () {
            var panel = document.getElementById(panelId);
            if (panel && typeof panel.scrollIntoView === 'function') {
                panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }, 100);
    }

    function blockLegacyEconomicMutation(event) {
        var target = event.target && event.target.closest
            ? event.target.closest(
                '#dades-pagament .editar-apartat,' +
                '#dades-pagament .save-result,' +
                '#dades-pagament .send-result'
            )
            : null;

        if (!target) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();

        window.alert(
            'Els camps econòmics legacy són només informatius. ' +
            'Utilitza el flux SIF corresponent per registrar cobraments, devolucions, saldo o rectificacions.'
        );
    }

    function lockLegacyPaymentSection() {
        var section = document.getElementById('dades-pagament');
        if (!section) {
            return;
        }

        section.querySelectorAll('.editar-apartat, .save-result, .send-result').forEach(function (control) {
            control.style.display = 'none';
            control.setAttribute('aria-hidden', 'true');
        });

        section.querySelectorAll('input, select, textarea').forEach(function (control) {
            control.disabled = true;
        });

        if (!section.querySelector('[data-uc042-legacy-warning]')) {
            var warning = document.createElement('div');
            warning.setAttribute('data-uc042-legacy-warning', '1');
            warning.className = 'alert alert-warning py-2 mx-2';
            warning.innerHTML =
                '<strong>Dades legacy no canòniques.</strong> ' +
                'A_PAGAR, PAGAMENT, IDPAG, FACTURA_RELACIONADA i camps associats no es poden editar aquí. ' +
                'Consulta la situació econòmica SIF de la fitxa.';
            section.insertBefore(warning, section.firstChild);
        }
    }

    function badge(value) {
        value = value === null || value === undefined ? '' : String(value);
        return '<span class="badge text-bg-light border">' + escapeHtml(value || '—') + '</span>';
    }

    function joinCourse(row) {
        return [row.year, row.month, row.course].filter(function (value) {
            return value !== null && value !== undefined && String(value) !== '';
        }).join(' / ');
    }

    function shortUuid(value) {
        value = value === null || value === undefined ? '' : String(value);
        if (!value) {
            return '—';
        }
        return escapeHtml(value.length > 13 ? value.slice(0, 8) + '…' + value.slice(-4) : value);
    }

    function money(value) {
        var numberValue = Number(value || 0);
        if (!Number.isFinite(numberValue)) {
            return '0,00 €';
        }

        return numberValue.toLocaleString('ca-ES', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' €';
    }

    function number(value) {
        var n = parseInt(value, 10);
        return Number.isInteger(n) ? String(n) : '0';
    }

    function numberOrDash(value) {
        var n = parseInt(value, 10);
        return Number.isInteger(n) ? String(n) : '—';
    }

    function valueOf(element) {
        if ('value' in element && element.value !== undefined && element.value !== '') {
            return String(element.value).trim();
        }

        return String(element.textContent || '').trim();
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function escapeAttribute(value) {
        return escapeHtml(value).replace(/\`/g, '&#096;');
    }
})();
