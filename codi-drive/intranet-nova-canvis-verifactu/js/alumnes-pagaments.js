let urlPagina = window.location.pathname.split('?')[0];
let path = window.location.origin.replace(/\/$/, "") + "/ajax/";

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

function sifAjaxJson(url, payload, options) {
    const settings = $.extend({
        url: url,
        method: "POST",
        contentType: "application/json; charset=utf-8",
        data: JSON.stringify(payload || {}),
        dataType: "json"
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
        '<form class="sif-payment-form" data-uuid="' + sifEscape(uuid) +
        '" data-num-visible="' + sifEscape(data.invoice.num_visible || '') +
        '" data-flow-variant="' + sifEscape(data.flow_variant || 'CURS') +
        '" data-command="' + sifEscape(commandId) + '">' +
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
        '<label class="sif-reference-label">ID operació bancària</label>' +
        '<input type="text" class="form-control sif-reference" maxlength="80">' +
        '<small class="form-text text-muted sif-reference-help">' +
        'Per transferència, copia l’identificador únic de l’extracte o export bancari.' +
        '</small>' +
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
        '<button type="button" class="btn btn-outline-secondary sif-route-reallocate">Reassignar/repartir (UC-105)</button>' +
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

function registerUc022Transfer($form, payload) {
    const uuid = $form.data('uuid');
    const numVisible = String($form.data('num-visible') || '').trim();
    const $result = $form.siblings('.sif-payment-result');

    if (!numVisible) {
        sifShowError('La factura SIF no té número visible i no es pot registrar la transferència UC-022.');
        return $.Deferred().reject().promise();
    }

    return $.ajax({
        url: path + "alumnes/obtenirTokenPagamentSif.php",
        method: "GET",
        dataType: "json",
        cache: false
    }).then(function (tokenResponse) {
        if (!tokenResponse || tokenResponse.ok !== true || !tokenResponse.csrf_token) {
            const rejected = $.Deferred();
            rejected.reject({
                responseJSON: {
                    error: "No s'ha pogut obtenir el token CSRF de pagaments."
                }
            });
            return rejected.promise();
        }

        return $.ajax({
            url: path + "alumnes/registrarTransferenciaSif.php",
            method: "POST",
            contentType: "application/json; charset=utf-8",
            dataType: "json",
            headers: {
                "X-CSRF-Token": tokenResponse.csrf_token
            },
            data: JSON.stringify({
                num_fact: numVisible,
                amount: payload.amount,
                movement_date: payload.movement_date,
                bank: payload.bank,
                external_bank_event_id: payload.reference,
                notes: payload.notes
            })
        });
    }).done(function (response) {
        if (response && response.status === 'PENDING_RETRY') {
            $result.html(
                '<div class="alert alert-warning">' +
                '<strong>Cobrament registrat al SIF.</strong> La projecció operativa ha quedat pendent de reintent. ' +
                'No tornis a crear el cobrament: reutilitza el mateix banc i ID d’operació.' +
                '</div>'
            );
            return;
        }

        if (!response || response.ok !== true
            || (response.status !== 'CREATED' && response.status !== 'REUSED')
        ) {
            $result.html(
                '<div class="alert alert-danger">' +
                sifEscape((response && response.error) || "El SIF no ha registrat la transferència.") +
                '</div>'
            );
            return;
        }

        sifShowSuccess(
            response.status === 'REUSED'
                ? 'La transferència ja existia i s’ha reutilitzat idempotentment.'
                : 'Transferència registrada al ledger SIF.'
        );

        $form.data('command', sifUuidV4());
        loadWorkspace(uuid, $form.closest('.sif-payment-workspace'));
    }).fail(function (xhr) {
        const response = (xhr && xhr.responseJSON) || {};
        sifShowError(
            response.status === 'CONFLICT'
                ? (response.error || "Aquest ID bancari ja està relacionat amb un altre cobrament.")
                : (response.error || "No s'ha pogut registrar la transferència.")
        );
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

    const flowVariant = String($form.data('flow-variant') || 'CURS').toUpperCase();
    const usesUc022 = flowVariant === 'CURS' || flowVariant === 'EMPRESA_RESPONSABLE';

    if (method === 'TRANSFERENCIA'
        && !payload.is_installment
        && !payload.is_claim
        && usesUc022
    ) {
        return registerUc022Transfer($form, payload);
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
    url: path + "mostrarMain.php",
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
        const method = $(this).val();
        const isTransfer = method === 'TRANSFERENCIA';

        $form.find('.sif-credit-group').toggle(method === 'COMPENSACIO');
        $form.find('.sif-reference-label').text(
            isTransfer ? 'ID operació bancària' : 'Referència'
        );
        $form.find('.sif-reference')
            .attr('maxlength', isTransfer ? 80 : 120);
        $form.find('.sif-reference-help')
            .text(
                isTransfer
                    ? 'Per transferència, copia l’identificador únic de l’extracte o export bancari.'
                    : 'Utilitza una referència externa estable per evitar cobraments duplicats.'
            );
    });

    $('#resultats-cerca').on('submit', '.sif-payment-form', function (event) {
        event.preventDefault();
        registerWorkspacePayment($(this));
    });

    $('#resultats-cerca').on('click', '.sif-route-reallocate', function () {
        const $form = $(this).closest('.sif-payment-form');
        const $result = $form.siblings('.sif-payment-result');
        $result.html(
            '<div class="alert alert-warning">' +
            '<strong>UC-105.</strong> La reassignació/repartiment no crea un nou cobrament: ' +
            'ha de conservar el mateix UUID_PAYMENT i generar la traça d’assignacions corresponent. ' +
            'La mutació queda bloquejada fins que el servei UC-105 estigui complet.' +
            '</div>'
        );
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
