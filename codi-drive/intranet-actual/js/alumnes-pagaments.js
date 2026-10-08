let urlPagina = window.location.pathname.split('?')[0];
let path = "https://intranet.prisma.cat/ajax/";

$(document).bind("ajaxSend", function () {
    mostrarModalLoading();
}).bind("ajaxComplete", function () {
    amagarLoadingModal();
});

function sifUuidV4() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(bytes, function (byte) {
        return byte.toString(16).padStart(2, '0');
    }).join('');

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20)
    ].join('-');
}

function sifEscape(value) {
    return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
}

function sifMoney(value) {
    const amount = Number(String(value === undefined ? '0' : value).replace(',', '.'));
    return Number.isFinite(amount) ? amount.toFixed(2) + ' €' : '—';
}

function sifTodayLocal() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return year + '-' + month + '-' + day;
}

function sifCsrfToken() {
    return String(
        $('meta[name="csrf-token-alumnes-pagaments"]').attr('content') || ''
    ).trim();
}

function sifAjaxJson(url, payload, options) {
    const csrfToken = sifCsrfToken();
    if (!csrfToken) {
        return $.Deferred().reject({
            responseJSON: { error: 'Token CSRF de pagaments absent.' }
        }).promise();
    }

    const settings = $.extend({
        url: url,
        method: "POST",
        contentType: "application/json; charset=utf-8",
        data: JSON.stringify(payload || {}),
        dataType: "json",
        headers: {
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-Token": csrfToken
        }
    }, options || {});

    return $.ajax(settings);
}

function sifShowError(message) {
    afegirHeaderModalError("Alerta");
    afegirTextModalError(sifEscape(message || "S'ha produït un error"));
    mostrarModalError();
}

function sifShowSuccess(message) {
    afegirHeaderModalSuccess("Operació registrada");
    afegirTextModalSuccess(sifEscape(message || "El SIF ha registrat l'operació."));
    mostrarModalSuccess();
}

function sifStatusBadge(label, value, successValues) {
    const normalized = String(value === undefined || value === null ? '' : value).toUpperCase();
    const success = (successValues || []).indexOf(normalized) !== -1;
    const css = success ? 'badge-success' : 'badge-secondary';

    return '<span class="badge ' + css + ' mr-2 mb-1">' +
        sifEscape(label) + ': ' + sifEscape(value || '—') + '</span>';
}

function renderSearchResults(response) {
    const $target = $('#resultats-cerca');
    $target.empty().show();

    if (!response || response.ok !== true) {
        $target.html('<div class="alert alert-danger">No s’ha pogut consultar el SIF.</div>');
        return;
    }

    const results = Array.isArray(response.results) ? response.results : [];
    if (results.length === 0) {
        $target.html(
            '<div class="alert alert-warning">' +
            '<strong>Factura SIF existent: NO.</strong><br>' +
            'No es pot registrar cap cobrament des d’aquesta pantalla fins que el flux d’origen ' +
            '(curs, grup, pack, regal, USOC, empresa/responsable o reclamació) prepari l’emissió fiscal. ' +
            'Quan correspongui emetre factura i cobrar alhora, el servidor haurà d’executar ' +
            '<code>issueInvoice()</code> amb <code>payment</code> dins la mateixa operació idempotent.' +
            '</div>'
        );
        return;
    }

    let html = '<div class="mb-3">' +
        '<strong>Resultats SIF:</strong> ' + results.length +
        '</div>';

    if (response.has_more === true) {
        html += '<div class="alert alert-warning">' +
            'La consulta té més resultats dels mostrats. Afina el criteri de cerca abans de registrar cap cobrament.' +
            '</div>';
    }

    html += '<div class="row">';

    results.forEach(function (invoice) {
        const beforePayment = Number(invoice.emesa_abans_cobrament || 0) === 1;
        html += '<div class="col-12 mb-3">' +
            '<div class="card border">' +
            '<div class="card-body">' +
            '<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start">' +
            '<div>' +
            '<h5 class="mb-2">' + sifEscape(invoice.num_visible || invoice.uuid_factura) + '</h5>' +
            '<div class="mb-2">' +
            '<span class="badge badge-success mr-2">Factura SIF existent: SÍ</span>' +
            '<span class="badge ' + (beforePayment ? 'badge-warning' : 'badge-info') + '">' +
            'Emesa abans del cobrament: ' + (beforePayment ? 'SÍ' : 'NO') +
            '</span>' +
            '</div>' +
            '<div>' +
            sifStatusBadge('Cobrament', invoice.estat_cobrament, ['PAID']) +
            sifStatusBadge('AEAT', invoice.estat_aeat, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'ACEPTADO', 'ACEPTADOCONERRORES']) +
            '</div>' +
            '<div class="mt-2"><strong>Total:</strong> ' +
            sifMoney(invoice.totals && invoice.totals.total) + '</div>' +
            '<div class="form-check mt-2">' +
            '<input type="checkbox" class="form-check-input sif-bank-allocation-select" ' +
            'id="bank-select-' + sifEscape(invoice.uuid_factura) + '" ' +
            'data-uuid="' + sifEscape(invoice.uuid_factura) + '" ' +
            'data-number="' + sifEscape(invoice.num_visible || '') + '">' +
            '<label class="form-check-label" for="bank-select-' +
            sifEscape(invoice.uuid_factura) + '">Incloure en repartiment bancari UC-105</label>' +
            '</div>' +
            '</div>' +
            '<button type="button" class="btn btn-primary mt-3 mt-lg-0 sif-payment-open" ' +
            'data-uuid="' + sifEscape(invoice.uuid_factura) + '">' +
            'Obrir situació econòmica' +
            '</button>' +
            '</div>' +
            '<div class="sif-payment-workspace mt-3" data-workspace="' +
            sifEscape(invoice.uuid_factura) + '"></div>' +
            '</div></div></div>';
    });

    html += '</div>';
    $target.html(html);
}

function paymentRowsHtml(payments) {
    if (!Array.isArray(payments) || payments.length === 0) {
        return '<div class="text-muted">Encara no hi ha moviments assignats a aquesta factura.</div>';
    }

    let html = '<div class="table-responsive"><table class="table table-sm table-striped">' +
        '<thead><tr>' +
        '<th>Data</th><th>Moviment</th><th>Mètode</th><th>Banc</th><th>Import assignat</th><th>Assignació</th><th>Referència</th>' +
        '</tr></thead><tbody>';

    payments.forEach(function (payment) {
        html += '<tr>' +
            '<td>' + sifEscape(payment.DATA_MOVIMENT || '—') + '</td>' +
            '<td>' + sifEscape(payment.TIPUS_MOVIMENT || '—') + '</td>' +
            '<td>' + sifEscape(payment.METODE || '—') + '</td>' +
            '<td>' + sifEscape(payment.BANK_NAME || '—') + '</td>' +
            '<td>' + sifMoney(payment.IMPORT_ASSIGNAT) + '</td>' +
            '<td>' + sifEscape(payment.TIPUS_ASSIGNACIO || '—') + '</td>' +
            '<td>' + sifEscape(payment.REFERENCIA_BANCARIA || payment.DS_ORDER || '—') + '</td>' +
            '</tr>';
    });

    return html + '</tbody></table></div>';
}

function renderWorkspace($target, data) {
    if (!data || data.ok !== true || !data.invoice) {
        $target.html('<div class="alert alert-danger">No s’ha pogut carregar el detall SIF.</div>');
        return;
    }

    const beforePayment = data.invoice_before_payment === true;
    const financial = data.financial || {};
    const uuid = data.invoice.uuid_factura;
    const commandId = sifUuidV4();
    const today = sifTodayLocal();
    const enrollmentIds = Array.isArray(data.enrollment_ids)
        ? data.enrollment_ids.map(Number).filter(function (id) { return Number.isInteger(id) && id > 0; })
        : [];

    let warning = '';
    if (beforePayment) {
        warning =
            '<div class="alert alert-warning">' +
            '<strong>Factura emesa abans del cobrament.</strong> Aquesta pantalla només pot registrar ' +
            'el cobrament contra <strong>aquesta mateixa factura</strong> mitjançant <code>registerPayment()</code>. ' +
            'No s’emetrà cap factura nova.' +
            '</div>';
    }

    const html =
        '<div class="border rounded p-3 bg-light">' +
        '<div class="d-flex flex-wrap mb-2">' +
        '<span class="badge badge-success mr-2 mb-1">Factura SIF existent: SÍ</span>' +
        '<span class="badge ' + (beforePayment ? 'badge-warning' : 'badge-info') + ' mb-1">' +
        'Emesa abans del cobrament: ' + (beforePayment ? 'SÍ' : 'NO') +
        '</span>' +
        '</div>' +
        warning +
        '<div class="row mb-3">' +
        '<div class="col-md-3"><strong>Total</strong><br>' + sifMoney(financial.total) + '</div>' +
        '<div class="col-md-3"><strong>Cobrat/compensat</strong><br>' + sifMoney(financial.paid) + '</div>' +
        '<div class="col-md-3"><strong>Pendent</strong><br>' + sifMoney(financial.outstanding) + '</div>' +
        '<div class="col-md-3"><strong>Flux</strong><br>' + sifEscape(data.flow_variant || 'CURS') + '</div>' +
        '</div>' +
        '<h6>Cronologia de moviments</h6>' +
        paymentRowsHtml(data.payments) +
        '<hr>' +
        '<form class="sif-payment-form" data-uuid="' + sifEscape(uuid) + '" data-command="' + sifEscape(commandId) + '">' +
        '<div class="form-row">' +
        '<div class="form-group col-md-2">' +
        '<label>Import</label>' +
        '<input type="number" min="0.01" step="0.01" class="form-control sif-amount" ' +
        'value="' + sifEscape(financial.outstanding || '') + '" required>' +
        '</div>' +
        '<div class="form-group col-md-2">' +
        '<label>Data</label>' +
        '<input type="date" class="form-control sif-date" value="' + today + '" required>' +
        '</div>' +
        '<div class="form-group col-md-3">' +
        '<label>Mètode</label>' +
        '<select class="form-control sif-method">' +
        '<option value="TRANSFERENCIA">Transferència</option>' +
        '<option value="MANUAL">Manual</option>' +
        '<option value="COMPENSACIO">Compensació / saldo</option>' +
        '</select>' +
        '</div>' +
        '<div class="form-group col-md-2">' +
        '<label>Banc</label>' +
        '<input type="text" class="form-control sif-bank" maxlength="120">' +
        '</div>' +
        '<div class="form-group col-md-3">' +
        '<label>Referència</label>' +
        '<input type="text" class="form-control sif-reference" maxlength="120">' +
        '</div>' +
        '</div>' +
        '<div class="form-row">' +
        '<div class="form-group col-md-6 sif-credit-group" style="display:none">' +
        '<label>UUID del saldo SIF</label>' +
        '<input type="text" class="form-control sif-credit" maxlength="36" ' +
        'placeholder="Selecciona/indica el credit_balance a compensar">' +
        '</div>' +
        '<div class="form-group col-md-6">' +
        '<label>Observacions</label>' +
        '<input type="text" class="form-control sif-notes" maxlength="500">' +
        '</div>' +
        '</div>' +
        '<div class="form-row">' +
        '<div class="form-group col-md-3 form-check ml-1">' +
        '<input type="checkbox" class="form-check-input sif-installment" id="installment-' + sifEscape(uuid) + '"' +
        (enrollmentIds.length === 0 ? ' disabled' : '') + '>' +
        '<label class="form-check-label" for="installment-' + sifEscape(uuid) + '">Pagament parcial / fracció (UC-23)</label>' +
        (enrollmentIds.length === 0
            ? '<small class="form-text text-muted">No hi ha cap inscripció SIF resolta per aquesta factura.</small>'
            : '') +
        '</div>' +
        (enrollmentIds.length > 1
            ? '<div class="form-group col-md-3 sif-installment-enrollment-group" style="display:none">' +
              '<label>Inscripció del fraccionament</label>' +
              '<select class="form-control sif-installment-enrollment">' +
              '<option value="">Selecciona...</option>' +
              enrollmentIds.map(function (id) {
                  return '<option value="' + sifEscape(id) + '">#' + sifEscape(id) + '</option>';
              }).join('') +
              '</select></div>'
            : '') +
        '<div class="form-group col-md-3 form-check ml-1">' +
        '<input type="checkbox" class="form-check-input sif-claim" id="claim-' + sifEscape(uuid) + '">' +
        '<label class="form-check-label" for="claim-' + sifEscape(uuid) + '">Cobrament de reclamació (UC-24)</label>' +
        '</div>' +
        '</div>' +
        '<div class="alert alert-secondary small">' +
        'L’excés d’import es deriva a UC-104 i no s’imputa artificialment. ' +
        'La reassignació o repartiment d’un cobrament existent correspon a UC-105 i conserva el mateix <code>UUID_PAYMENT</code>.' +
        '</div>' +
        '<button type="submit" class="btn btn-success sif-register-payment">Registrar cobrament al SIF</button> ' +
        '<button type="button" class="btn btn-outline-secondary sif-route-reallocate">Repartir ingrés bancari (UC-105)</button>' +
        '</form>' +
        '<div class="sif-payment-result mt-3"></div>' +
        '</div>';

    $target.html(html);
}

function loadWorkspace(uuid, $target) {
    return sifAjaxJson(path + "alumnes/mostrarModalInfoPag.php", {
        uuid_factura: uuid
    }).done(function (response) {
        renderWorkspace($target, response);
    }).fail(function (xhr) {
        const response = xhr.responseJSON || {};
        sifShowError(response.error || "No s'ha pogut carregar la situació econòmica.");
    });
}

function registerWorkspacePayment($form) {
    const uuid = $form.data('uuid');
    const method = $form.find('.sif-method').val();
    const payload = {
        action: 'REGISTER_PAYMENT',
        uuid_factura: uuid,
        command_id: $form.data('command'),
        amount: $form.find('.sif-amount').val(),
        movement_date: $form.find('.sif-date').val(),
        method: method,
        bank: $form.find('.sif-bank').val().trim(),
        reference: $form.find('.sif-reference').val().trim(),
        notes: $form.find('.sif-notes').val().trim(),
        is_installment: $form.find('.sif-installment').is(':checked'),
        is_claim: $form.find('.sif-claim').is(':checked')
    };

    if (method === 'TRANSFERENCIA' && !payload.bank) {
        sifShowError('Cal indicar el banc de la transferència.');
        return $.Deferred().reject().promise();
    }
    if ((method === 'TRANSFERENCIA' || method === 'MANUAL') && !payload.reference) {
        sifShowError('Cal indicar una referència externa estable per evitar cobraments duplicats.');
        return $.Deferred().reject().promise();
    }

    if (payload.is_installment) {
        const $enrollment = $form.find('.sif-installment-enrollment');
        if ($enrollment.length > 0) {
            payload.inscription_id = Number($enrollment.val() || 0);
            if (!payload.inscription_id) {
                sifShowError('Selecciona la inscripció associada al pagament fraccionat.');
                return $.Deferred().reject().promise();
            }
        }
    }

    if (method === 'COMPENSACIO') {
        payload.uuid_credit = $form.find('.sif-credit').val().trim();
    }

    return sifAjaxJson(path + "alumnes/efectuarPagament.php", payload)
        .done(function (response) {
            const $result = $form.siblings('.sif-payment-result');

            if (response && response.mutation_performed === false) {
                let text = '<div class="alert alert-warning"><strong>' +
                    sifEscape(response.route || response.resolution || 'Revisió requerida') +
                    '.</strong> ' + sifEscape(response.reason || '') + '</div>';

                if (response.details && response.details.excess) {
                    text += '<div class="alert alert-info">Excés detectat: <strong>' +
                        sifMoney(response.details.excess) + '</strong>. Cal resoldre’l pel flux UC-104.</div>';
                }
                $result.html(text);
                return;
            }

            if (!response || response.ok !== true) {
                $result.html('<div class="alert alert-danger">' +
                    sifEscape((response && response.error) || "El SIF no ha registrat el cobrament.") +
                    '</div>');
                return;
            }

            sifShowSuccess(
                response.idempotency_reused === true
                    ? 'El cobrament ja existia i s’ha reutilitzat idempotentment.'
                    : 'Cobrament registrat al ledger SIF.'
            );

            $form.data('command', sifUuidV4());
            const $workspace = $form.closest('.sif-payment-workspace');
            loadWorkspace(uuid, $workspace);
        })
        .fail(function (xhr) {
            const response = xhr.responseJSON || {};
            sifShowError(response.error || "No s'ha pogut registrar el cobrament.");
        });
}

function selectedBankReceiptInvoices(currentUuid) {
    const selected = [];

    $('.sif-bank-allocation-select:checked').each(function () {
        const uuid = String($(this).data('uuid') || '').trim().toLowerCase();
        if (uuid && selected.indexOf(uuid) === -1) {
            selected.push(uuid);
        }
    });

    const current = String(currentUuid || '').trim().toLowerCase();
    if (current && selected.indexOf(current) === -1) {
        selected.push(current);
        $('.sif-bank-allocation-select[data-uuid="' + current + '"]').prop('checked', true);
    }

    return selected;
}

function loadBankReceiptEditor($form, $result) {
    const currentUuid = String($form.data('uuid') || '').trim().toLowerCase();
    const uuids = selectedBankReceiptInvoices(currentUuid);

    if (uuids.length < 2) {
        sifShowError(
            'Selecciona com a mínim dues factures SIF amb “Incloure en repartiment bancari UC-105”.'
        );
        return $.Deferred().reject().promise();
    }

    const requests = uuids.map(function (uuid) {
        return sifAjaxJson(path + "alumnes/mostrarModalInfoPag.php", {
            uuid_factura: uuid
        }).then(function (response) {
            return { uuid: uuid, response: response };
        });
    });

    return $.when.apply($, requests).done(function () {
        const resolved = Array.prototype.slice.call(arguments);
        const rows = [];
        let total = 0;

        resolved.forEach(function (entry) {
            if (!entry || !entry.response || entry.response.ok !== true) {
                return;
            }

            const data = entry.response;
            const invoice = data.invoice || {};
            const pending = Number(
                String((data.financial || {}).outstanding || '0').replace(',', '.')
            );
            if (!Number.isFinite(pending) || pending <= 0) {
                return;
            }

            total += pending;
            rows.push({
                uuid: entry.uuid,
                number: invoice.num_visible || entry.uuid,
                pending: pending
            });
        });

        if (rows.length < 2) {
            sifShowError(
                'No hi ha almenys dues factures seleccionades amb saldo pendent positiu.'
            );
            return;
        }

        const date = $form.find('.sif-date').val() || sifTodayLocal();
        const bank = $form.find('.sif-bank').val().trim();
        const reference = $form.find('.sif-reference').val().trim();

        let html =
            '<form class="sif-bank-receipt-form border rounded p-3 mt-3">' +
            '<h6>UC-105 · Repartir un únic ingrés bancari</h6>' +
            '<div class="alert alert-info small">' +
            'Es crearà <strong>un sol payment_transaction</strong> amb una assignació per factura. ' +
            'La referència ha d’identificar l’ingrés real verificat al banc.' +
            '</div>' +
            '<div class="form-row">' +
            '<div class="form-group col-md-3"><label>Tipus d’identificador</label>' +
            '<select class="form-control sif-bank-receipt-type">' +
            '<option value="BANK_REFERENCE">Referència bancària</option>' +
            '<option value="PROVIDER_REF">ID extern del proveïdor</option>' +
            '</select></div>' +
            '<div class="form-group col-md-3"><label>Identificador extern</label>' +
            '<input type="text" maxlength="120" class="form-control sif-bank-receipt-id" ' +
            'value="' + sifEscape(reference) + '" required></div>' +
            '<div class="form-group col-md-3"><label>Banc</label>' +
            '<input type="text" maxlength="120" class="form-control sif-bank-receipt-bank" ' +
            'value="' + sifEscape(bank) + '"></div>' +
            '<div class="form-group col-md-3"><label>Data</label>' +
            '<input type="date" class="form-control sif-bank-receipt-date" ' +
            'value="' + sifEscape(date) + '" required></div>' +
            '</div>' +
            '<div class="table-responsive"><table class="table table-sm">' +
            '<thead><tr><th>Factura</th><th>Pendent</th><th>Import a assignar</th></tr></thead><tbody>';

        rows.forEach(function (row) {
            html +=
                '<tr class="sif-bank-receipt-row" data-uuid="' + sifEscape(row.uuid) + '">' +
                '<td>' + sifEscape(row.number) + '</td>' +
                '<td>' + sifMoney(row.pending) + '</td>' +
                '<td><input type="number" min="0.01" max="' + row.pending.toFixed(2) +
                '" step="0.01" class="form-control form-control-sm sif-bank-receipt-allocation" ' +
                'value="' + row.pending.toFixed(2) + '" required></td>' +
                '</tr>';
        });

        html +=
            '</tbody></table></div>' +
            '<div class="form-row align-items-end">' +
            '<div class="form-group col-md-4"><label>Import total de l’ingrés</label>' +
            '<input type="text" readonly class="form-control sif-bank-receipt-total" ' +
            'value="' + total.toFixed(2) + '"></div>' +
            '<div class="form-group col-md-8"><label>Observacions</label>' +
            '<input type="text" maxlength="500" class="form-control sif-bank-receipt-notes"></div>' +
            '</div>' +
            '<button type="submit" class="btn btn-success">Registrar ingrés i repartiment</button>' +
            '</form>';

        $result.html(html);
    }).fail(function (xhr) {
        const response = (xhr && xhr.responseJSON) || {};
        sifShowError(response.error || 'No s’han pogut carregar totes les factures seleccionades.');
    });
}

function registerBankReceipt($editor) {
    const allocations = [];
    let total = 0;

    $editor.find('.sif-bank-receipt-row').each(function () {
        const uuid = String($(this).data('uuid') || '').trim().toLowerCase();
        const amount = Number(
            String($(this).find('.sif-bank-receipt-allocation').val() || '').replace(',', '.')
        );
        if (!uuid || !Number.isFinite(amount) || amount <= 0) {
            return;
        }
        total += amount;
        allocations.push({
            uuid_factura: uuid,
            amount: amount.toFixed(2)
        });
    });

    if (allocations.length < 2) {
        sifShowError('UC-105 requereix almenys dues factures amb import positiu.');
        return $.Deferred().reject().promise();
    }

    const receiptId = $editor.find('.sif-bank-receipt-id').val().trim();
    if (!receiptId) {
        sifShowError('Cal indicar la referència o identificador extern de l’ingrés.');
        return $.Deferred().reject().promise();
    }

    const payload = {
        external_receipt_type: $editor.find('.sif-bank-receipt-type').val(),
        external_receipt_id: receiptId,
        amount: total.toFixed(2),
        movement_date: $editor.find('.sif-bank-receipt-date').val(),
        bank: $editor.find('.sif-bank-receipt-bank').val().trim(),
        notes: $editor.find('.sif-bank-receipt-notes').val().trim(),
        allocations: allocations
    };

    return sifAjaxJson(path + "alumnes/registerBankReceipt.php", payload)
        .done(function (response) {
            if (!response || response.ok !== true) {
                sifShowError(
                    (response && response.error) ||
                    'El SIF no ha registrat el repartiment bancari.'
                );
                return;
            }

            sifShowSuccess(
                response.idempotency_reused === true
                    ? 'L’ingrés bancari ja existia i s’ha reconciliat sense duplicar-lo.'
                    : 'Ingrés bancari registrat amb ' +
                      String(response.allocation_count || allocations.length) +
                      ' assignacions.'
            );

            allocations.forEach(function (allocation) {
                const $workspace = $('[data-workspace="' + allocation.uuid_factura + '"]');
                if ($workspace.length) {
                    loadWorkspace(allocation.uuid_factura, $workspace);
                }
            });
        })
        .fail(function (xhr) {
            const response = xhr.responseJSON || {};
            sifShowError(
                response.error || 'No s’ha pogut registrar el repartiment bancari.'
            );
        });
}

function renderReconciliation(response) {
    const $target = $('#pagaments-tpv');
    if (!response || response.ok !== true) {
        $target.html('<div class="alert alert-danger">No s’ha pogut conciliar el fitxer TPV.</div>').show();
        return;
    }

    const summary = response.summary || {};
    let html =
        '<div class="alert alert-info">' +
        '<strong>Conciliació SIF ' + sifEscape(response.uuid_run || '') + '</strong><br>' +
        'Coincidències: ' + sifEscape(summary.matched || 0) + ' · ' +
        'Pendents: ' + sifEscape(summary.pending || 0) + ' · ' +
        'Conflictes: ' + sifEscape(summary.conflicts || 0) + ' · ' +
        'Sense notificació Redsys: ' + sifEscape(summary.missing_source || 0) + '.<br>' +
        '<strong>Aquest procés no crea factures ni cobraments.</strong>' +
        '</div>';

    const items = Array.isArray(response.items) ? response.items : [];
    if (items.length > 0) {
        html += '<div class="table-responsive"><table class="table table-sm">' +
            '<thead><tr><th>DS_ORDER</th><th>Resultat</th><th>Diferència</th><th>Resolució</th></tr></thead><tbody>';

        items.forEach(function (item) {
            html += '<tr>' +
                '<td>' + sifEscape(item.SOURCE_REFERENCE || '—') + '</td>' +
                '<td>' + sifEscape(item.RESULT || '—') + '</td>' +
                '<td>' + sifEscape(item.DIFFERENCE_CODE || '—') + '</td>' +
                '<td>' + sifEscape(item.RESOLUTION_ACTION || '—') + '</td>' +
                '</tr>';
        });

        html += '</tbody></table></div>';
    }

    const ignored = Array.isArray(response.ignored_rows) ? response.ignored_rows : [];
    if (ignored.length > 0) {
        html += '<div class="alert alert-secondary">' + ignored.length +
            ' files s’han ignorat perquè no eren conciliables o no estaven autoritzades.</div>';
    }

    $target.html(html).show();
}

var requestMain = $.ajax({
    url: "https://intranet.prisma.cat/ajax/mostrarMain.php",
    method: "GET",
    data: { url: urlPagina },
    dataType: "html"
});

requestMain.done(function (message) {
    $('.mainpanel').html(message);

    $('#pagaments').on('click', '.tipusInsc', function () {
        $('.tipusInsc').removeClass('marcat');
        $(this).addClass('marcat');
    });

    $('#pagaments').on('keyup', 'input', function (event) {
        if (event.keyCode === 13) {
            $('#cercar-pagament').trigger('click');
        }
    });

    $('#pagaments').on('click', '#cercar-pagament', function () {
        const payload = {
            dni: ($('#dni').val() || '').trim(),
            codi_regal: ($('#codi-regal').val() || '').trim(),
            num_fact: ($('#num-fact').val() || '').trim()
        };

        const count = [payload.dni, payload.codi_regal, payload.num_fact]
            .filter(function (value) { return value !== ''; }).length;

        if (count !== 1) {
            sifShowError(
                count === 0
                    ? 'Has d’indicar DNI/NIF, codi regal o número de factura.'
                    : 'Només pots utilitzar un criteri de cerca alhora.'
            );
            return;
        }

        sifAjaxJson(path + "alumnes/buscarInfomacioPagament.php", payload)
            .done(renderSearchResults)
            .fail(function (xhr) {
                const response = xhr.responseJSON || {};
                sifShowError(response.error || "No s'ha pogut fer la cerca.");
            });
    });

    $('#resultats-cerca').on('change', '.sif-installment', function () {
        const $form = $(this).closest('.sif-payment-form');
        $form.find('.sif-installment-enrollment-group').toggle($(this).is(':checked'));
    });

    $('#resultats-cerca').on('click', '.sif-payment-open', function () {
        const uuid = $(this).data('uuid');
        const $workspace = $('[data-workspace="' + uuid + '"]');
        loadWorkspace(uuid, $workspace);
    });

    $('#resultats-cerca').on('change', '.sif-method', function () {
        const $form = $(this).closest('.sif-payment-form');
        $form.find('.sif-credit-group').toggle($(this).val() === 'COMPENSACIO');
    });

    $('#resultats-cerca').on('submit', '.sif-payment-form', function (event) {
        event.preventDefault();
        registerWorkspacePayment($(this));
    });

    $('#resultats-cerca').on('click', '.sif-route-reallocate', function () {
        const $form = $(this).closest('.sif-payment-form');
        const $result = $form.siblings('.sif-payment-result');
        loadBankReceiptEditor($form, $result);
    });

    $('#resultats-cerca').on('submit', '.sif-bank-receipt-form', function (event) {
        event.preventDefault();
        registerBankReceipt($(this));
    });

    $('#analisis-tpv').on('submit', '#formTPV', function (event) {
        event.preventDefault();
        const input = $('#fitxer-tpv')[0];

        if (!input || !input.files || !input.files[0]) {
            sifShowError('No has seleccionat cap fitxer TPV.');
            return false;
        }

        const data = new FormData();
        data.append('fitxer-tpv', input.files[0]);

        $.ajax({
            url: path + "alumnes/analitzarFitxerTPV.php",
            method: "POST",
            contentType: false,
            data: data,
            dataType: "json",
            processData: false
        }).done(renderReconciliation).fail(function (xhr) {
            const response = xhr.responseJSON || {};
            sifShowError(response.error || "No s'ha pogut conciliar el fitxer TPV.");
        });

        return false;
    });
});

requestMain.fail(function (jqXHR, textStatus, errorThrown) {
    errorFunction(
        jqXHR,
        textStatus,
        errorThrown,
        "Hi ha hagut un error en carregar la pantalla de pagaments: "
    );
});
