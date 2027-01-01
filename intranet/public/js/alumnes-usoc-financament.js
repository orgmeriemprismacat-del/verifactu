(function () {
    'use strict';

    const endpoint = '/ajax/alumnes/usocFinancament.php';
    let canManage = false;
    if (typeof window !== 'undefined' && window.PrismaFiscalProvince) {
        const controls=['cp','country','province'].map(key=>document.getElementById('usoc-billing-'+key));
        if (controls.every(Boolean)) window.PrismaFiscalProvince.bind(...controls);
    }

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token-usoc-financament"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function field(id) {
        return ($('#' + id).val() || '').toString().trim();
    }

    function money(value) {
        const match = /^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/.exec(String(value));
        return match ? match[1] + '.' + (match[2] || '').padEnd(2, '0') : '—';
    }

    function showAlert(type, message) {
        $('#usoc-alert')
            .removeClass('d-none alert-success alert-danger alert-warning alert-info')
            .addClass('alert-' + type)
            .text(message);
    }

    function hideAlert() {
        $('#usoc-alert').addClass('d-none').text('');
    }

    function statusBadge(status) {
        const value = (status || 'Sense carregar').toString();
        const badge = $('#usoc-status-badge');
        badge.removeClass('badge-secondary badge-warning badge-info badge-success badge-danger');
        if (value === 'FINANCING_RECONCILED') badge.addClass('badge-success');
        else if (value === 'REVIEW_REQUIRED') badge.addClass('badge-danger');
        else if (value === 'ENTITY_PARTIAL') badge.addClass('badge-warning');
        else if (value === 'ENTITY_INVOICED' || value === 'PENDING_ENTITY_INVOICE') badge.addClass('badge-info');
        else badge.addClass('badge-secondary');
        badge.text(value);
    }

    function applyCapabilities(capabilities) {
        canManage = !!(capabilities && capabilities.manage === true);

        $('#usoc-reconciliar, #usoc-emetre-entitat, #usoc-registrar-cobrament, #usoc-lifecycle-preview, #usoc-lifecycle-operation')
            .prop('disabled', !canManage);

        $('#usoc-financament')
            .find('#usoc-student-uuid, #usoc-student-input-amount, #usoc-entity-input-amount, #usoc-billing-name, #usoc-billing-nif, #usoc-billing-email, #usoc-billing-address, #usoc-billing-cp, #usoc-billing-city, #usoc-billing-province, #usoc-billing-country, #usoc-payment-uuid, #usoc-payment-amount, #usoc-payment-date, #usoc-payment-reference, #usoc-payment-method, #usoc-payment-bank, #usoc-payment-notes')
            .prop('disabled', !canManage);

        if (!canManage) {
            showAlert('info', 'Consulta només lectura. No tens rol de gestió USOC.');
        }
    }

    function renderCase(data) {
        if (!data || (data.ID_INSC && String(data.ID_INSC)!==field('usoc-id-insc'))
            || (data.IDPAG && String(data.IDPAG)!==field('usoc-idpag'))) return;
        $('#usoc-student-invoice').text(data.UUID_STUDENT_INVOICE || '—');
        $('#usoc-student-amount').text(data.STUDENT_AMOUNT ? money(data.STUDENT_AMOUNT) + ' €' : '—');
        $('#usoc-student-status').text(data.STUDENT_PAYMENT_STATUS || '—');
        $('#usoc-entity-invoice').text(data.UUID_ENTITY_INVOICE || '—');
        $('#usoc-entity-amount').text(data.ENTITY_AMOUNT ? money(data.ENTITY_AMOUNT) + ' €' : '—');
        $('#usoc-entity-status').text(data.ENTITY_PAYMENT_STATUS || '—');
        $('#usoc-case-status').text(data.STATUS || '—');
        $('#usoc-correlation').text(data.CORRELATION_ID || '—');
        statusBadge(data.STATUS || '');

        if (data.UUID_STUDENT_INVOICE) $('#usoc-student-uuid').val(data.UUID_STUDENT_INVOICE);
        if (data.STUDENT_AMOUNT) $('#usoc-student-input-amount').val(money(data.STUDENT_AMOUNT));
        if (data.ENTITY_AMOUNT) $('#usoc-entity-input-amount').val(money(data.ENTITY_AMOUNT));
        if (data.UUID_ENTITY_INVOICE) $('#usoc-payment-uuid').val(data.UUID_ENTITY_INVOICE);

    }

    function post(action, payload) {
        hideAlert();
        const data = Object.assign({}, payload || {}, {
            action: action,
            csrfToken: csrfToken()
        });

        return $.ajax({
            url: endpoint,
            method: 'POST',
            data: data,
            dataType: 'json'
        });
    }

    function identity() {
        return {
            id_insc: field('usoc-id-insc'),
            idpag: field('usoc-idpag')
        };
    }

    $('#usoc-consultar').on('click', function () {
        post('view', identity())
            .done(function (response) {
                if (response.ok && response.case) {
                    applyCapabilities(response.capabilities || {});
                    renderCase(response.case);
                    if (canManage) {
                        showAlert('success', 'Expedient USOC carregat.');
                    }
                } else {
                    showAlert('danger', response.error || 'No s’ha pogut carregar l’expedient.');
                }
            })
            .fail(function (xhr) {
                showAlert('danger', xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error consultant l’expedient USOC.');
            });
    });

    function renderLifecyclePlan(plan) {
        const container = $('#usoc-lifecycle-result');
        container.empty().removeClass('d-none');

        if (!plan || !plan.requires_usoc_orchestration) {
            container.append(
                $('<div>').addClass('alert alert-info mb-0')
                    .text('No hi ha un expedient USOC SIF que requereixi orquestració específica.')
            );
            return;
        }

        container.append(
            $('<div>').addClass('alert alert-warning')
                .text('Aquest és un pla de revisió. No executa rectificatives ni devolucions.')
        );

        const table = $('<table>').addClass('table table-sm table-bordered align-middle');
        const head = $('<thead>').append(
            $('<tr>')
                .append($('<th>').text('Pagador'))
                .append($('<th>').text('Factura'))
                .append($('<th>').text('Acció factura'))
                .append($('<th>').text('Net cobrat'))
                .append($('<th>').text('Màxim retornable'))
                .append($('<th>').text('Acció econòmica'))
        );
        const body = $('<tbody>');

        (plan.actions || []).forEach(function (action) {
            body.append(
                $('<tr>')
                    .append($('<td>').text(action.payer_role || '—'))
                    .append($('<td>').addClass('text-break').text(action.invoice_uuid || '—'))
                    .append($('<td>').text(action.invoice_action || '—'))
                    .append($('<td>').text((action.net_paid || '0.00') + ' €'))
                    .append($('<td>').text((action.max_refundable || '0.00') + ' €'))
                    .append($('<td>').text(action.economic_action || '—'))
            );
        });

        table.append(head).append(body);
        container.append(table);
    }

    $('#usoc-lifecycle-preview').on('click', function () {
        if (!canManage) {
            showAlert('danger', 'No tens permisos per planificar operacions USOC.');
            return;
        }

        const id = identity();
        post('lifecycle_plan', {
            id_insc: id.id_insc,
            idpag: id.idpag,
            operation: field('usoc-lifecycle-operation')
        })
            .done(function (response) {
                if (response.ok && response.plan) {
                    renderLifecyclePlan(response.plan);
                    showAlert('info', 'Pla USOC calculat. Encara no s’ha executat cap canvi fiscal ni econòmic.');
                } else {
                    showAlert('danger', response.error || 'No s’ha pogut calcular el pla USOC.');
                }
            })
            .fail(function (xhr) {
                showAlert(
                    'danger',
                    xhr.responseJSON && xhr.responseJSON.error
                        ? xhr.responseJSON.error
                        : 'Error calculant el pla de canvi/baixa USOC.'
                );
            });
    });

    $('#usoc-reconciliar').on('click', function () {
        if (!canManage) {
            showAlert('danger', 'No tens permisos per modificar aquest expedient USOC.');
            return;
        }
        post('reconcile', identity())
            .done(function (response) {
                if (response.ok && response.case) {
                    renderCase(response.case);
                    showAlert('success', 'Expedient reconciliat.');
                } else {
                    showAlert('danger', response.error || 'No s’ha pogut reconciliar.');
                }
            })
            .fail(function (xhr) {
                showAlert('danger', xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error reconciliant l’expedient.');
            });
    });

    $('#usoc-emetre-entitat').on('click', function () {
        if (!canManage) {
            showAlert('danger', 'No tens permisos per modificar aquest expedient USOC.');
            return;
        }
        const id = identity();
        const payload = {
            id_insc: id.id_insc,
            idpag: id.idpag,
            student_invoice_uuid: field('usoc-student-uuid'),
            student_amount: field('usoc-student-input-amount'),
            amount: field('usoc-entity-input-amount'),
            billing_name: field('usoc-billing-name'),
            billing_nif: field('usoc-billing-nif'),
            billing_email: field('usoc-billing-email'),
            billing_address: field('usoc-billing-address'),
            billing_cp: field('usoc-billing-cp'),
            billing_city: field('usoc-billing-city'),
            billing_province: field('usoc-billing-province'),
            billing_country: field('usoc-billing-country') || 'ES'
        };

        post('issue_entity_invoice', payload)
            .done(function (response) {
                if (response.ok && response.invoice) {
                    if (response.invoice.usoc_case) renderCase(response.invoice.usoc_case);
                    if (response.invoice.uuid_factura) $('#usoc-payment-uuid').val(response.invoice.uuid_factura);
                    showAlert('success', 'Factura USOC emesa correctament.');
                } else {
                    showAlert('danger', response.error || 'No s’ha pogut emetre la factura USOC.');
                }
            })
            .fail(function (xhr) {
                showAlert('danger', xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error emetent la factura USOC.');
            });
    });

    $('#usoc-registrar-cobrament').on('click', function () {
        if (!canManage) {
            showAlert('danger', 'No tens permisos per modificar aquest expedient USOC.');
            return;
        }
        post('register_entity_payment', {
            uuid_entity_invoice: field('usoc-payment-uuid'),
            amount: field('usoc-payment-amount'),
            movement_date: field('usoc-payment-date'),
            reference: field('usoc-payment-reference'),
            method: field('usoc-payment-method'),
            bank: field('usoc-payment-bank'),
            notes: field('usoc-payment-notes')
        })
            .done(function (response) {
                if (response.ok && response.payment) {
                    if (response.payment.usoc_case) renderCase(response.payment.usoc_case);
                    showAlert(
                        response.payment.reconciliation_pending ? 'warning' : 'success',
                        response.payment.reconciliation_pending
                            ? 'Cobrament registrat. Utilitza Reconciliar; no tornis a registrar el cobrament.'
                            : 'Cobrament registrat i expedient reconciliat.'
                    );
                } else {
                    showAlert('danger', response.error || 'No s’ha pogut registrar el cobrament.');
                }
            })
            .fail(function (xhr) {
                showAlert('danger', xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error registrant el cobrament USOC.');
            });
    });
})();