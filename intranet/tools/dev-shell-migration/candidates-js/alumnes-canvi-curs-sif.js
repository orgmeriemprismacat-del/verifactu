/* SOURCE RECONCILIATION CANDIDATE alumnes-canvi-curs-sif.js: historical Git blob c3549ab4262395b801cc4c04f16023514c938b78.
 * PRIVATE REVIEW ONLY: not served; business endpoints, CSRF, session and server byte parity NOT validated.
 * DO NOT copy into public/js until backend/HTTP gates pass. */
(function ($) {
    'use strict';

    var state = {
        standardTargetAmount: null,
        preview: null,
        previewFingerprint: null,
        serverPreviewFingerprint: null,
        allowConfirmationClick: false
    };

    function normalizedMoney(value) {
        var text = String(value == null ? '' : value).trim().replace(',', '.');
        if (!/^\d+(?:\.\d{1,2})?$/.test(text)) {
            return null;
        }
        return Number.parseFloat(text).toFixed(2);
    }

    function currentValue(selector) {
        var element = $(selector);
        if (!element.length) {
            return '';
        }
        return element.is('input,textarea,select') ? element.val() : element.text();
    }

    function packMarked() {
        return /(?:^|\s)PACK\|[0-9]+/i.test(String(currentValue('#obs-canvi-curs-actual')));
    }

    function ensureEnhancement() {
        var price = $('#apagar-nou-registre');
        if (!price.length) {
            return;
        }

        if (state.standardTargetAmount === null) {
            state.standardTargetAmount = normalizedMoney(price.val());
        }

        if ($('#uc071-sif-preview').length) {
            syncManualPriceUi();
            return;
        }

        var host = price.closest('.form-group');
        if (!host.length) {
            host = price.parent();
        }

        var block = $('<div>', {
            id: 'uc071-sif-preview',
            'class': 'mt-3 border rounded p-3 bg-light'
        });

        block.append(
            $('<div>', {'class': 'small text-muted mb-1'}).text('Preu calculat del curs'),
            $('<div>', {'class': 'mb-2'}).append(
                $('<strong>', {id: 'uc071-preu-estandard'}).text(state.standardTargetAmount || '—'),
                document.createTextNode(' €')
            ),
            $('<div>', {id: 'uc071-preu-manual-wrap', 'class': 'd-none mb-3'}).append(
                $('<label>', {'for': 'uc071-motiu-preu-manual', 'class': 'form-label fw-bold'})
                    .text('Motiu de modificació manual del preu'),
                $('<textarea>', {
                    id: 'uc071-motiu-preu-manual',
                    'class': 'form-control',
                    rows: 2,
                    maxlength: 500,
                    placeholder: 'Indica per què el preu final no és el preu calculat.'
                })
            ),
            $('<div>', {id: 'uc071-preview-status', 'class': 'small text-muted'})
                .text('La classificació fiscal i econòmica es calcularà abans de confirmar.')
        );

        block.append($('<div>', {id:'uc071-pack-fee-wrap','class':'mb-2 d-none'}).append(
            $('<label>', {'for':'uc071-pack-responsibility','class':'form-label'}).text('Responsabilitat del canvi'),
            $('<select>', {id:'uc071-pack-responsibility','class':'form-select'}).append(
                $('<option>', {value:'UNSPECIFIED'}).text('Pendent de determinar'),
                $('<option>', {value:'STUDENT'}).text('Alumne/a'),
                $('<option>', {value:'PRISMA'}).text('PrisMa')
            ),
            $('<label>', {'class':'mt-2'}).append(
                $('<input>', {id:'uc071-pack-fee-requested',type:'checkbox',disabled:true}),
                document.createTextNode(' Aplicar despeses de gestió (tarifa del curs d’origen)')
            )
        ));
        host.after(block);
        $('#uc071-pack-responsibility').on('change', function () {
            var student = $(this).val() === 'STUDENT';
            $('#uc071-pack-fee-requested').prop('disabled', !student);
            if (!student) $('#uc071-pack-fee-requested').prop('checked', false);
            invalidatePreview();
        });
        $('#uc071-pack-fee-requested').on('change', invalidatePreview);

        $('#uc071-motiu-preu-manual').on('input', invalidatePreview);
        price.on('input', function () {
            syncManualPriceUi();
            invalidatePreview();
        });

        var paid = $('#pagat-nou-registre');
        paid.prop('readonly', true)
            .attr('aria-readonly', 'true')
            .attr('title', 'El pagat es rellegeix del SIF o del llegat servidor i no es pot editar com a preu.');
        if (!$('#uc071-pagat-help').length) {
            paid.after(
                $('<div>', {
                    id: 'uc071-pagat-help',
                    'class': 'form-text'
                }).text('Import ja pagat: dada econòmica de lectura. No es modifica des del canvi de curs.')
            );
        }

        $('#despeses-registre').on('input change', invalidatePreview);
        $('#motiu-canvi').on('input change', invalidatePreview);

        syncManualPriceUi();
    }

    function setStandardTargetAmount(value) {
        var normalized = normalizedMoney(value);
        if (normalized === null) {
            return;
        }

        state.standardTargetAmount = normalized;
        state.preview = null;
        state.previewFingerprint = null;
        state.serverPreviewFingerprint = null;

        ensureEnhancement();
        $('#uc071-preu-estandard').text(normalized);
        syncManualPriceUi();
    }

    function syncManualPriceUi() {
        var pack = packMarked();
        $('#uc071-pack-fee-wrap').toggleClass('d-none', !pack);
        if (pack) {
            $('#apagar-nou-registre,#despeses-registre').prop('readonly', true);
            $('#uc071-preu-manual-wrap').addClass('d-none');
            return;
        }
        var effective = normalizedMoney($('#apagar-nou-registre').val());
        var standard = state.standardTargetAmount;
        var manual = effective !== null && standard !== null && effective !== standard;

        $('#uc071-preu-manual-wrap').toggleClass('d-none', !manual);
        $('#apagar-nou-registre').attr('data-uc071-pricing-mode', manual ? 'MANUAL' : 'STANDARD');

        if (!manual) {
            $('#uc071-motiu-preu-manual').val('');
        }
    }

    function invalidatePreview() {
        state.preview = null;
        state.previewFingerprint = null;
        state.serverPreviewFingerprint = null;
        $('#uc071-preview-status')
            .removeClass('text-danger text-success')
            .addClass('text-muted')
            .text('Cal recalcular la previsualització abans de confirmar.');
    }

    function payload() {
        ensureEnhancement();

        var original = normalizedMoney(currentValue('#apagar-canvi-curs-actual'));
        var standard = state.standardTargetAmount || normalizedMoney($('#apagar-nou-registre').val());
        var proposed = normalizedMoney($('#apagar-nou-registre').val());
        var paid = normalizedMoney($('#pagat-nou-registre').val());
        var fee = normalizedMoney($('#despeses-registre').val());

        return {
            source_enrollment_id: String(currentValue('#id-canvi-curs-actual')).trim(),
            source_course: String(currentValue('#curs-canvi-curs-actual')).trim(),
            target_edition: {
                year: String(currentValue('#dades-canvi-any .element-selected')).trim(),
                month: String(currentValue('#dades-canvi-mes .element-selected')).trim(),
                course: String(currentValue('#dades-canvi-curs .element-selected')).trim()
            },
            fee_requested: packMarked() && $('#uc071-pack-fee-requested').is(':checked'),
            change_responsibility: packMarked() ? String($('#uc071-pack-responsibility').val() || 'UNSPECIFIED') : 'UNSPECIFIED',
            target_course: String(currentValue('#dades-canvi-curs .element-selected')).trim(),
            original_amount: original,
            standard_target_amount: standard,
            proposed_target_amount: proposed,
            paid_amount: paid,
            management_fee: fee,
            manual_price_reason: String($('#uc071-motiu-preu-manual').val() || '').trim(),
            excess_resolution: String($('#uc071-excess-resolution').val() || '').trim(),
            compensation_amount: normalizedMoney($('#uc071-compensation-amount').val() || '0') || '0.00',
            uuid_credit: String($('#uc071-credit-uuid').val() || '').trim(),
            refund_confirmed: $('#uc071-refund-confirmed').is(':checked'),
            refund_method: String($('#uc071-refund-method').val() || '').trim(),
            refund_reference: String($('#uc071-refund-reference').val() || '').trim(),
            refund_movement_date: String($('#uc071-refund-date').val() || '').trim(),
            refund_bank: String($('#uc071-refund-bank').val() || '').trim()
        };
    }

    function fingerprint(data) {
        return JSON.stringify(data);
    }

    function validateBeforePreview(data) {
        if (!/^\d+$/.test(data.source_enrollment_id) || Number(data.source_enrollment_id) <= 0) {
            return 'No s\'ha pogut identificar la inscripció origen.';
        }
        if (!data.source_course || !data.target_course) {
            return 'Cal escollir correctament el curs origen i el curs de destinació.';
        }
        if (packMarked()) {
            if (!/^\d{4}$/.test(data.target_edition.year) || !data.target_edition.month || !data.target_edition.course) {
                return 'Cal escollir any, mes i curs de destí del PACK.';
            }
            return null;
        }
        if (data.original_amount === null || data.standard_target_amount === null
            || data.proposed_target_amount === null || data.paid_amount === null
            || data.management_fee === null) {
            return 'Hi ha imports amb un format no vàlid.';
        }
        if (data.proposed_target_amount !== data.standard_target_amount && !data.manual_price_reason) {
            return 'Has modificat el preu calculat. Cal indicar el motiu del preu manual.';
        }
        if (data.excess_resolution === 'REFUND') {
            if (data.refund_confirmed !== true) {
                return 'Per registrar una devolució cal confirmar que el retorn extern ja s’ha executat.';
            }
            if (!data.refund_method || !data.refund_reference || !data.refund_movement_date) {
                return 'La devolució requereix mètode, referència i data del moviment.';
            }
            if (data.refund_method === 'TRANSFERENCIA' && !data.refund_bank) {
                return 'Una devolució per transferència requereix identificar el banc.';
            }
            if (data.refund_method === 'REDSYS') {
                return 'Una devolució Redsys necessita evidència autoritativa del proveïdor i no es pot crear des d’aquest formulari.';
            }
        }
        return null;
    }

    function fiscalLabel(code) {
        switch (code) {
            case 'NONE':
                return 'Sense rectificació';
            case 'RECTIFY_DIFFERENCE':
                return 'Rectificar per diferència';
            case 'RECTIFY_AND_REISSUE':
                return 'Rectificar factura anterior i emetre una factura nova';
            case 'REVIEW_REQUIRED':
                return 'Revisió fiscal necessària';
            default:
                return code || 'Pendent';
        }
    }

    function economicLabel(impact) {
        switch (impact.economic_decision) {
            case 'AMOUNT_DUE':
                return 'Queden ' + impact.amount_due + ' € pendents de cobrar';
            case 'EXCESS_TO_RESOLVE':
                return 'Hi ha ' + impact.excess_amount + ' € a favor del pagador: cal decidir retorn, saldo o altra resolució';
            case 'NONE':
                return 'No hi ha diferència econòmica pendent';
            default:
                return impact.economic_decision || 'Pendent';
        }
    }

    function priceRelationLabel(code) {
        if (code === 'HIGHER') {
            return 'El preu final és superior';
        }
        if (code === 'LOWER') {
            return 'El preu final és inferior';
        }
        return 'El preu final és el mateix';
    }

    function renderPackPreview(result) {
        function edition(item) {
            return item.month + '/' + item.year + ' · ' + (item.title || item.course) + ' (' + item.hours + ' h)';
        }
        var status = $('#uc071-preview-status').empty().removeClass('text-muted text-danger text-success');
        $('#uc071-economic-resolution').remove();
        status.append($('<div>', {'class':'fw-bold mb-2'}).text('Previsualització comercial del PACK'),
            $('<div>').text('Origen: ' + edition(result.source)),
            $('<div>').text('Destí: ' + edition(result.target)));
        var table = $('<table>', {'class':'table table-sm mt-2'}).append(
            $('<thead>').append($('<tr>').append(
                $('<th>').text('Curs abans / després'), $('<th>').text('Abans'), $('<th>').text('Després')
            ))
        );
        var body = $('<tbody>');
        (result.lines || []).forEach(function (line) {
            body.append($('<tr>').append(
                $('<td>').text(edition(line.before_edition) + (line.replaced ? ' → ' + edition(line.after_edition) : '')),
                $('<td>').text(line.a_pagar_before + ' €'), $('<td>').text(line.a_pagar_after + ' €')
            ));
        });
        table.append(body);
        var funds = result.web_projection || {};
        var fee = result.management_fee || {};
        status.append(table,
            $('<div>').text('Total PACK: ' + result.total_before + ' € → ' + result.total_after + ' €'),
            $('<div>').text('Despeses de gestió: ' + (fee.amount || '0.00') + ' €'),
            $('<div>').text('Total previst: ' + result.total_after_including_fee + ' €'),
            $('<div>').text('Pagat segons WEB (pendent de conciliació): ' + funds.paid_before + ' €'),
            $('<div>').text('Pendent previst: ' + funds.potential_pending_including_fee + ' € · Excés potencial: ' + funds.potential_excess_including_fee + ' €'),
            $('<div>', {'class':'alert alert-warning mt-2 mb-0'}).text('Només previsualització. Cal conciliació SIF, disponibilitat, permisos i confirmació de l’executor abans de fer el canvi. No s’ha creat cap saldo ni devolució.')
        );
    }

    function renderPreview(result) {
        if (result.kind === 'PACK') {
            renderPackPreview(result);
            return;
        }
        var impact = result.impact || {};
        var sourceFunds = result.source_funds || {};
        var status = $('#uc071-preview-status');
        status.empty().removeClass('text-muted text-danger').addClass('text-success');

        var list = $('<div>', {'class': 'uc071-preview-result'});
        list.append(
            $('<div>', {'class': 'fw-bold mb-2'}).text('Previsualització SIF del canvi'),
            $('<div>').text('Curs origen: ' + (result.source_course || '—')),
            $('<div>').text('Curs destí: ' + (result.target_course || '—')),
            $('<div>').text('Preu origen: ' + (impact.original_amount || '—') + ' €'),
            $('<div>').text('Preu calculat destí: ' + (impact.standard_target_amount || '—') + ' €'),
            $('<div>').text('Preu final destí: ' + (impact.effective_target_amount || '—') + ' €'
                + (impact.pricing_mode === 'MANUAL' ? ' · preu manual justificat' : '')),
            $('<div>').text('Despeses: ' + (impact.management_fee || '0.00') + ' €'),
            $('<div>').text('Total previst: ' + (impact.target_total || '—') + ' €'),
            $('<div>').text('Situació de preu: ' + priceRelationLabel(impact.price_relation)),
            $('<div>', {'class': 'mt-2 fw-bold'}).text('Tractament fiscal proposat: ' + fiscalLabel(impact.fiscal_decision)),
            $('<div>').text('Impacte econòmic: ' + economicLabel(impact)),
            $('<div>', {'class': 'mt-2'}).text(
                'Fons origen esperats: '
                + (sourceFunds.expected_source_funds || impact.paid_amount || '0.00')
                + ' € · ledger: '
                + (sourceFunds.ledger_available || '0.00')
                + ' €'
            )
        );

        var invoices = Array.isArray(result.invoices) ? result.invoices : [];
        if (invoices.length) {
            var invoiceBox = $('<div>', {'class': 'mt-2'});
            invoiceBox.append($('<div>', {'class': 'fw-bold'}).text('Factures existents'));
            invoices.forEach(function (invoice) {
                var suffix = invoice.before_payment ? ' · emesa abans de cobrament' : '';
                invoiceBox.append(
                    $('<div>').text(
                        (invoice.num_visible || invoice.uuid_factura)
                        + ' · cobrat ' + (invoice.paid_amount || '0.00') + ' €'
                        + ' · ' + (invoice.estat_cobrament || '—')
                        + suffix
                    )
                );
            });
            list.append(invoiceBox);
        }

        var balance = result.balance || {};
        list.append(
            $('<div>', {'class': 'mt-2'}).text('Saldo disponible: ' + (balance.available || '0.00') + ' €'),
            $('<div>').text('Diferència després del cobrat: ' + (impact.difference || '0.00') + ' €'),
            $('<div>').text('Acció econòmica: ' + (impact.economic_action || impact.economic_decision || '—')),
            $('<div>').text('Acció fiscal prevista: ' + (impact.fiscal_action || impact.fiscal_decision || '—'))
        );

        var discounts = Array.isArray(result.discounts) ? result.discounts : [];
        if (discounts.length) {
            list.append(
                $('<div>').text('Descomptes: ' + discounts.map(function (d) {
                    return (d.label || d.type || 'descompte') + (d.status ? ' (' + d.status + ')' : '');
                }).join(' · '))
            );
        }

        $('#uc071-economic-resolution').remove();
        var resolution = $('<div>', {id: 'uc071-economic-resolution', 'class': 'mt-3'});
        if (impact.economic_decision === 'EXCESS_TO_RESOLVE') {
            var excessSelect = $('<select>', {
                id: 'uc071-excess-resolution',
                'class': 'form-select'
            }).append(
                $('<option>', {value: ''}).text('Cal decidir…')
            );
            if (result.invoice_resolution === 'ONE') {
                excessSelect.append(
                    $('<option>', {value: 'REFUND'}).text('Devolució')
                );
            }
            excessSelect.append(
                $('<option>', {value: 'CREDIT'}).text('Crear saldo')
            );

            resolution.append(
                $('<label>', {'for': 'uc071-excess-resolution', 'class': 'form-label fw-bold'})
                    .text('Resolució de l’excés'),
                excessSelect,
                $('<div>', {id: 'uc071-refund-evidence', 'class': 'mt-2'}).append(
                    $('<div>', {'class': 'small fw-bold mb-1'})
                        .text('Evidència del retorn extern (obligatòria si esculls Devolució)'),
                    $('<select>', {id: 'uc071-refund-method', 'class': 'form-select mb-2'}).append(
                        $('<option>', {value: ''}).text('Mètode del retorn…'),
                        $('<option>', {value: 'TRANSFERENCIA'}).text('Transferència bancària'),
                        $('<option>', {value: 'MANUAL'}).text('Manual (evidència operativa)')
                    ),
                    $('<input>', {
                        id: 'uc071-refund-reference',
                        type: 'text',
                        maxlength: 180,
                        placeholder: 'Referència externa / operació',
                        'class': 'form-control mb-2'
                    }),
                    $('<input>', {
                        id: 'uc071-refund-date',
                        type: 'date',
                        'class': 'form-control mb-2'
                    }),
                    $('<input>', {
                        id: 'uc071-refund-bank',
                        type: 'text',
                        maxlength: 180,
                        placeholder: 'Banc (opcional)',
                        'class': 'form-control mb-2'
                    }),
                    $('<label>', {'class': 'd-flex align-items-center gap-2'}).append(
                        $('<input>', {id: 'uc071-refund-confirmed', type: 'checkbox'}),
                        $('<span>').text('Confirmo que el retorn extern ja s’ha executat')
                    )
                )
            );
        }
        if (impact.economic_decision === 'EXCESS_TO_RESOLVE'
            && result.invoice_resolution !== 'ONE') {
            resolution.append(
                $('<div>', {'class': 'alert alert-warning mt-2 mb-0'})
                    .text('Sense una factura SIF única, l’excés es pot convertir en saldo però no registrar com a devolució des d’aquest flux.')
            );
        }

        var available = Number.parseFloat(balance.available || '0');
        var due = Number.parseFloat(impact.amount_due || '0');
        if (available > 0 && due > 0 && result.invoice_resolution === 'ONE') {
            var creditSelect = $('<select>', {id: 'uc071-credit-uuid', 'class': 'form-select mb-2'}).append(
                $('<option>', {value: ''}).text('Sense compensació')
            );
            (balance.credits || []).forEach(function (credit) {
                creditSelect.append(
                    $('<option>', {value: credit.UUID_CREDIT})
                        .text(credit.UUID_CREDIT + ' · ' + credit.IMPORT_DISPONIBLE + ' €')
                );
            });
            resolution.append(
                $('<label>', {'for': 'uc071-credit-uuid', 'class': 'form-label fw-bold mt-2'})
                    .text('Saldo a compensar'),
                creditSelect,
                $('<input>', {
                    id: 'uc071-compensation-amount',
                    type: 'number',
                    min: '0',
                    step: '0.01',
                    max: Math.min(available, due).toFixed(2),
                    value: '0.00',
                    'class': 'form-control'
                })
            );
        }
        if (available > 0 && due > 0 && result.invoice_resolution !== 'ONE') {
            resolution.append(
                $('<div>', {'class': 'alert alert-warning mt-2 mb-0'})
                    .text('Hi ha saldo disponible, però no es pot compensar en aquest canvi fins que existeixi un context de factura SIF únic i traçable.')
            );
        }
        if (resolution.children().length) {
            list.append(resolution);
        }
        if (result.invoice_resolution === 'MULTIPLE') {
            list.append(
                $('<div>', {'class': 'text-danger fw-bold mt-2'})
                    .text('Hi ha més d’una factura SIF relacionada. No es permet confirmar automàticament.')
            );
        }

        if (sourceFunds.provenance === 'LEDGER_PAYMENT_MISMATCH') {
            list.append(
                $('<div>', {'class': 'alert alert-danger mt-2 mb-0'})
                    .text('El ledger SIF de la inscripció no coincideix amb l’import pagat confirmat. Cal reconciliar els fons abans de fer el canvi.')
            );
        } else if (sourceFunds.provenance === 'SIF_INVOICE_ATTRIBUTION_REVIEW') {
            list.append(
                $('<div>', {'class': 'alert alert-danger mt-2 mb-0'})
                    .text('La factura SIF no permet atribuir inequívocament els cobraments a aquesta inscripció. Cal revisar o completar el ledger abans de confirmar.')
            );
        } else if (sourceFunds.provenance === 'REVIEW_REQUIRED') {
            list.append(
                $('<div>', {'class': 'alert alert-danger mt-2 mb-0'})
                    .text('L’import pagat no té una procedència SIF/ledger suficientment acreditada per executar el canvi.')
            );
        }

        list.append(
            $('<div>', {'class': 'small text-muted mt-2'})
                .text('Aquesta previsualització no registra cap cobrament, devolució ni rectificativa.')
        );

        status.append(list);

        if (impact.paid_amount && normalizedMoney(impact.paid_amount) !== null) {
            $('#pagat-nou-registre').val(impact.paid_amount);

            var targetTotal = normalizedMoney(impact.target_total);
            var paidAmount = normalizedMoney(impact.paid_amount);
            if (targetTotal !== null && paidAmount !== null) {
                $('#pendent-nou-registre').val(
                    (Number.parseFloat(targetTotal) - Number.parseFloat(paidAmount)).toFixed(2)
                );
            }
        }
    }

    function renderError(message) {
        $('#uc071-preview-status')
            .empty()
            .removeClass('text-muted text-success')
            .addClass('text-danger')
            .text(message);
    }

    function requestPreview(data) {
        return $.ajax({
            url: path + 'alumnes/sifCanviCursPreview.php',
            method: 'POST',
            data: JSON.stringify(data),
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            global: false,
            headers: {
                'X-CSRF-Token': $('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || ''
            }
        }).then(function (result) {
            if (!result || result.ok !== true) {
                return $.Deferred().reject({responseJSON: result}).promise();
            }

            renderPreview(result);
            $('#uc071-excess-resolution').val(data.excess_resolution || '');
            $('#uc071-credit-uuid').val(data.uuid_credit || '');
            if ($('#uc071-compensation-amount').length) {
                $('#uc071-compensation-amount').val(data.compensation_amount || '0.00');
            }
            $('#uc071-refund-method').val(data.refund_method || '');
            $('#uc071-refund-reference').val(data.refund_reference || '');
            $('#uc071-refund-date').val(data.refund_movement_date || '');
            $('#uc071-refund-bank').val(data.refund_bank || '');
            $('#uc071-refund-confirmed').prop('checked', data.refund_confirmed === true);
            state.preview = result;
            state.previewFingerprint = fingerprint(payload());
            state.serverPreviewFingerprint = result.preview_fingerprint || null;
            return result;
        });
    }

    function appendPreviewToConfirmation(result) {
        var body = $('#modalConfirmacioCanvi .modal-body');
        if (!body.length || !result || !result.impact) {
            return;
        }

        var impact = result.impact;
        var plan = result.economic_plan || {};
        body.empty();

        var box = $('<div>', {
            id: 'uc071-confirmacio-sif',
            'class': 'uc071-confirmacio-sif'
        });
        box.append(
            $('<h5>', {'class': 'mb-3'}).text('Confirmació SIF del canvi de curs'),
            $('<div>').text('Curs origen: ' + (result.source_course || '—')),
            $('<div>').text('Curs destí: ' + (result.target_course || '—')),
            $('<div>').text('Preu origen: ' + (impact.original_amount || '—') + ' €'),
            $('<div>').text('Preu destí: ' + (impact.effective_target_amount || '—') + ' €'),
            $('<div>').text('Despeses: ' + (impact.management_fee || '0.00') + ' €'),
            $('<div>').text('Cobrat real: ' + (impact.paid_amount || '0.00') + ' €'),
            $('<div>').text('Saldo disponible: ' + (((result.balance || {}).available) || '0.00') + ' €'),
            $('<div>').text('Diferència: ' + (impact.difference || '0.00') + ' €'),
            $('<hr>'),
            $('<div>', {'class': 'fw-bold'}).text('Acció econòmica: ' + (plan.action || impact.economic_action || '—')),
            $('<div>', {'class': 'fw-bold'}).text('Acció fiscal prevista: ' + fiscalLabel(impact.fiscal_action || impact.fiscal_decision))
        );

        var invoices = Array.isArray(result.invoices) ? result.invoices : [];
        if (invoices.length) {
            var invoiceBlock = $('<div>', {'class': 'mt-3'});
            invoiceBlock.append($('<div>', {'class': 'fw-bold'}).text('Factures existents'));
            invoices.forEach(function (invoice) {
                invoiceBlock.append(
                    $('<div>', {'class': 'small'}).text(
                        (invoice.num_visible || invoice.uuid_factura)
                        + ' · cobrat ' + (invoice.paid_amount || '0.00') + ' €'
                        + ' · ' + (invoice.estat_cobrament || '—')
                        + (invoice.before_payment ? ' · factura abans de cobrament' : '')
                    )
                );
            });
            box.append(invoiceBlock);
        }

        var discounts = Array.isArray(result.discounts) ? result.discounts : [];
        if (discounts.length) {
            box.append(
                $('<div>', {'class': 'mt-2'}).text(
                    'Descomptes: ' + discounts.map(function (d) {
                        return (d.label || d.type || 'descompte')
                            + (d.amount ? ' · ' + d.amount + ' €' : '');
                    }).join(' · ')
                )
            );
        }

        box.append(
            $('<div>', {'class': 'alert alert-warning mt-3 mb-0'})
                .text('Ordre executable: confirmació → event → efecte fiscal si cal → execució econòmica UC-006 → acadèmic/Moodle → comunicacions. Si fiscal o economia queden pendents, no es modifica ni la inscripció origen ni Moodle.')
        );
        body.append(box);
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('#modalCanviCurs .save-result');
        if (!button) {
            return;
        }

        if (state.allowConfirmationClick) {
            state.allowConfirmationClick = false;
            return;
        }

        var data = payload();
        var error = validateBeforePreview(data);

        event.preventDefault();
        event.stopImmediatePropagation();

        if (error) {
            renderError(error);
            return;
        }

        var currentFingerprint = fingerprint(data);
        var ready = state.preview
            && state.previewFingerprint === currentFingerprint
            && state.preview.can_confirm === true;

        var proceed = function (result) {
            if (result.kind === 'PACK') {
                return; // commercial preview is intentionally never confirmation
            }
            if (!result.can_confirm) {
                renderError('El canvi necessita revisió abans de poder-se confirmar.');
                return;
            }

            state.allowConfirmationClick = true;
            $(button).trigger('click');
            window.setTimeout(function () {
                appendPreviewToConfirmation(result);
            }, 0);
        };

        if (ready) {
            proceed(state.preview);
            return;
        }

        $('#uc071-preview-status')
            .removeClass('text-danger text-success')
            .addClass('text-muted')
            .text('Calculant impacte fiscal i econòmic…');

        requestPreview(data)
            .done(proceed)
            .fail(function (xhr) {
                var response = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                renderError(response && response.error
                    ? response.error
                    : 'No s\'ha pogut validar el canvi amb el SIF. No s\'executarà el canvi.');
            });
    }, true);

    $.ajaxPrefilter(function (options, originalOptions) {
        if (!options.url || options.url.indexOf('realitzarCanviCurs_CanviCurs.php') === -1) {
            return;
        }

        var data = payload();
        if (packMarked() || (state.preview && state.preview.kind === 'PACK')) {
            // Do not hand PACK to the candidate individual legacy executor.
            options.beforeSend = function () { return false; };
            return;
        }
        var impact = state.preview && state.preview.impact ? state.preview.impact : {};

        var extra = {
            csrfToken: $('meta[name="csrf-token-alumnes-lifecycle"]').attr('content') || '',
            pendent: currentValue('#pendent-nou-registre'),
            sif_source_course: data.source_course,
            sif_original_amount: data.original_amount,
            sif_standard_target_amount: data.standard_target_amount,
            sif_manual_price_reason: data.manual_price_reason,
            sif_expected_fiscal_decision: impact.fiscal_decision || '',
            sif_expected_economic_decision: impact.economic_decision || '',
            sif_preview_fingerprint: state.serverPreviewFingerprint || '',
            sif_excess_resolution: String($('#uc071-excess-resolution').val() || ''),
            sif_compensation_amount: normalizedMoney($('#uc071-compensation-amount').val() || '0') || '0.00',
            sif_uuid_credit: String($('#uc071-credit-uuid').val() || ''),
            sif_refund_confirmed: $('#uc071-refund-confirmed').is(':checked') ? '1' : '0',
            sif_refund_method: String($('#uc071-refund-method').val() || ''),
            sif_refund_reference: String($('#uc071-refund-reference').val() || ''),
            sif_refund_movement_date: String($('#uc071-refund-date').val() || ''),
            sif_refund_bank: String($('#uc071-refund-bank').val() || '')
        };

        options.type = 'POST';
        options.method = 'POST';

        if (typeof options.data === 'string') {
            var suffix = $.param(extra);
            options.data = options.data
                ? options.data + '&' + suffix
                : suffix;
        } else {
            options.data = $.extend({}, originalOptions.data || options.data || {}, extra);
        }
    });

    $(document).ajaxComplete(function (_event, _xhr, settings) {
        if (settings && settings.url && settings.url.indexOf('mostrarModalCanviCurs.php') !== -1) {
            window.setTimeout(function () {
                state.standardTargetAmount = normalizedMoney($('#apagar-nou-registre').val());
                state.preview = null;
                state.previewFingerprint = null;
        state.serverPreviewFingerprint = null;
                ensureEnhancement();
            }, 0);
        }

        if (settings && settings.url && settings.url.indexOf('buscarPreuAPagar_modalCanviCurs.php') !== -1) {
            window.setTimeout(function () {
                setStandardTargetAmount($('#apagar-nou-registre').val());
            }, 0);
        }
    });
})(jQuery);
